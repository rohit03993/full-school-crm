<?php

namespace App\Providers;

use App\Ai\Homework\GeminiHomeworkTextImprover;
use App\Ai\Homework\HomeworkTextImprover;
use App\Ai\Homework\MissingHomeworkTextImprover;
use App\Ai\Homework\OpenAiHomeworkTextImprover;
use App\Livewire\WhatsAppInboxThread;
use App\Http\Responses\LogoutResponse;
use App\Enums\LicenseFeature;
use App\Models\Setting;
use App\Models\Student;
use App\Services\HomeworkAssignmentService;
use App\Support\CrmLivewireErrors;
use App\Support\CrmPagination;
use App\Support\FeatureGate;
use App\Support\SiteContent;
use App\Services\StaffDailySessionService;
use App\Services\StaffLoginSessionService;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use App\Support\IndianMobileNumber;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LogoutResponseContract::class, LogoutResponse::class);

        $this->app->bind(HomeworkTextImprover::class, function (): HomeworkTextImprover {
            return match ((string) config('ai.provider', 'gemini')) {
                'gemini' => app(GeminiHomeworkTextImprover::class),
                'openai' => app(OpenAiHomeworkTextImprover::class),
                default => app(MissingHomeworkTextImprover::class, [
                    'provider' => (string) config('ai.provider'),
                ]),
            };
        });
    }

    public function boot(): void
    {
        // Before the session cookie is read: idle 2 hours must not delete staff OTP login.
        app(StaffDailySessionService::class)->applyWorkingDayLifetime();

        $this->configureLoginRateLimiters();

        CrmLivewireErrors::register();

        Livewire::component('whatsapp-inbox-thread', WhatsAppInboxThread::class);

        Event::listen(Login::class, function (Login $event): void {
            app(StaffLoginSessionService::class)->handleLoginEvent($event);
            app(StaffDailySessionService::class)->startFromLoginEvent($event);
        });
        Event::listen(Logout::class, function (Logout $event): void {
            app(StaffLoginSessionService::class)->handleLogoutEvent($event);
        });

        // A queue worker lives for many jobs; settings saved meanwhile must be seen by the next job.
        Queue::before(function (): void {
            Setting::flushValueCache();
        });

        try {
            app(\App\Services\FaceVerify\FaceVerifyPlatformService::class)->applyConfiguredOverrides();
        } catch (\Throwable) {
            // Settings table may not exist during early migrate.
        }

        Table::configureUsing(function (Table $table): void {
            $table
                ->paginationPageOptions(CrmPagination::perPageOptions())
                ->defaultPaginationPageOption(CrmPagination::PER_PAGE);
        });

        View::composer([
            'layouts.public',
            'public.*',
            'components.public.*',
            'portal.*',
            'staff.*',
        ], function ($view): void {
            $view->with('institute', SiteContent::institute());
        });

        View::composer('layouts.portal', function ($view): void {
            $portalNav = [
                'homeworkBadge' => 0,
                'hasEnrollment' => false,
                'hasAdmission' => false,
                'showFees' => FeatureGate::enabled(LicenseFeature::Fees),
                'showHomework' => FeatureGate::enabled(LicenseFeature::Homework),
                'showTopics' => FeatureGate::enabled(LicenseFeature::TeacherTracking),
                'showMarks' => FeatureGate::enabled(LicenseFeature::Marks)
                    || FeatureGate::enabled(LicenseFeature::Results),
                'showAttendance' => FeatureGate::enabled(LicenseFeature::Attendance),
                'showAdmissions' => FeatureGate::enabled(LicenseFeature::Admissions),
                'student' => null,
                'linkedChildren' => [],
                'activeStudentId' => null,
            ];

            if (session()->has('student_portal_id')) {
                $student = Student::query()
                    ->with('activeEnrollment.course')
                    ->find(session('student_portal_id'));

                if ($student) {
                    $portalNav['hasEnrollment'] = $student->activeEnrollment !== null;
                    $portalNav['hasAdmission'] = $portalNav['showAdmissions']
                        && $student->admissions()->exists();
                    $portalNav['homeworkBadge'] = $portalNav['showHomework']
                        ? app(HomeworkAssignmentService::class)->unviewedCountForStudent($student)
                        : 0;
                    $portalNav['activeStudentId'] = $student->id;
                    $portalNav['student'] = [
                        'name' => $student->name,
                        'initials' => $student->initials(),
                        'subtitle' => $student->activeEnrollment?->enrollment_number
                            ? \App\Support\StudentLabels::rollNumberLabel().' · '.$student->activeEnrollment->enrollment_number
                            : $student->mobile,
                    ];

                    $loginMobile = (string) session('portal_login_mobile', '');
                    if ($loginMobile !== '') {
                        $portalNav['linkedChildren'] = app(\App\Services\StudentAuthService::class)
                            ->findStudentsByLoginMobile($loginMobile)
                            ->map(fn (Student $child): array => [
                                'id' => $child->id,
                                'name' => $child->name,
                                'initials' => $child->initials(),
                                'subtitle' => $child->activeEnrollment?->enrollment_number
                                    ? \App\Support\StudentLabels::rollNumberLabel().' · '.$child->activeEnrollment->enrollment_number
                                    : ($child->mobile ?? ''),
                            ])
                            ->values()
                            ->all();
                    }
                }
            }

            $view->with('portalNav', $portalNav);
        });
    }

    /**
     * Office-Wi-Fi-safe login & OTP rate limiters:
     * - Generous per-IP ceilings so 20-30+ staff/parents on the same campus Wi-Fi never collide.
     * - Strict per-mobile limits so individual accounts stay fully protected against OTP bombing & brute force.
     */
    protected function configureLoginRateLimiters(): void
    {
        RateLimiter::for('login-otp-send', function (Request $request): array {
            $ip = (string) $request->ip();
            $mobile = IndianMobileNumber::normalize((string) $request->input('mobile', ''));
            $isPortal = $request->routeIs('portal.*');

            $onLimit = function (Request $req) use ($isPortal) {
                $message = 'Too many login code requests right now. Please wait a minute and try again.';

                if ($req->expectsJson()) {
                    return response()->json(['message' => $message], 429);
                }

                $redirect = back()->withInput($req->only('mobile'))->withErrors(['mobile' => $message]);

                return $isPortal ? $redirect->with('login_tab', 'otp') : $redirect;
            };

            $limits = [
                Limit::perMinute(60)->by('otp-send-ip:'.$ip)->response($onLimit),
            ];

            if ($mobile !== null) {
                $limits[] = Limit::perMinute(3)->by('otp-send-mobile:'.$mobile)->response($onLimit);
            }

            return $limits;
        });

        RateLimiter::for('login-otp-verify', function (Request $request): array {
            $ip = (string) $request->ip();
            $mobile = IndianMobileNumber::normalize((string) $request->input('mobile', ''));
            $isPortal = $request->routeIs('portal.*');

            $onLimit = function (Request $req) use ($isPortal, $mobile) {
                $message = 'Too many verification attempts right now. Please wait a minute and try again.';

                if ($req->expectsJson()) {
                    return response()->json(['message' => $message], 429);
                }

                $redirect = back()
                    ->withInput($req->only('mobile'))
                    ->with('otp_sent', true)
                    ->with('otp_mobile', $mobile ?? $req->input('mobile'))
                    ->withErrors(['otp' => $message]);

                return $isPortal ? $redirect->with('login_tab', 'otp') : $redirect;
            };

            $limits = [
                Limit::perMinute(100)->by('otp-verify-ip:'.$ip)->response($onLimit),
            ];

            if ($mobile !== null) {
                $limits[] = Limit::perMinute(10)->by('otp-verify-mobile:'.$mobile)->response($onLimit);
            }

            return $limits;
        });

        RateLimiter::for('portal-password-login', function (Request $request): Limit {
            $ip = (string) $request->ip();

            return Limit::perMinute(100)
                ->by('portal-login-ip:'.$ip)
                ->response(function (Request $req) {
                    $message = 'Too many login attempts from this network right now. Please wait a minute and try again.';

                    if ($req->expectsJson()) {
                        return response()->json(['message' => $message], 429);
                    }

                    return back()
                        ->withInput($req->only('mobile'))
                        ->with('login_tab', 'password')
                        ->withErrors(['mobile' => $message]);
                });
        });
    }
}

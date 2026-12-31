<?php

use App\Http\Middleware\EnsureAttendanceDisplayToken;
use App\Http\Middleware\EnsureLicenseFeature;
use App\Http\Middleware\EnsureStudentPortalAuth;
use App\Http\Middleware\SecurityHeaders;
use App\Support\CrmLivewireErrors;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            require __DIR__.'/../routes/biometric.php';
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES', '127.0.0.1,::1');

        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $middleware->trustProxies(
                at: trim($trustedProxies) === '*'
                    ? '*'
                    : array_values(array_filter(array_map('trim', explode(',', $trustedProxies)))),
            );
        }

        $middleware->append(SecurityHeaders::class);

        $middleware->validateCsrfTokens(except: [
            'webhooks/meta/whatsapp',
            'api/v1/campaign/t1/api/v2',
            'campaign/t1/api/v2',
            'api/face-verify/approve',
            'api/face-verify/camera-punch',
            'api/call-intelligence/result',
            'iclock/*',
            'iclock',
        ]);

        $middleware->alias([
            'student.portal' => EnsureStudentPortalAuth::class,
            'license.feature' => EnsureLicenseFeature::class,
            'attendance.display' => EnsureAttendanceDisplayToken::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('staff:end-daily-sessions')->everyMinute()->withoutOverlapping();
        $schedule->command('crm:cleanup')->dailyAt('03:00');
        $schedule->command('crm:backup')->dailyAt((string) config('crm-backup.schedule_at', '02:15'));
        $schedule->command('crm:process-late-fees')->dailyAt('00:30');
        $schedule->command('crm:send-fee-reminders')->everyMinute()->withoutOverlapping();
        $schedule->command('crm:send-occasion-wishes')->everyMinute()->withoutOverlapping();
        $schedule->command('crm:send-push-followup-digest')->dailyAt('08:30');
        $schedule->command('crm:send-push-followup-reminders')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('crm:escalate-stale-leads')->dailyAt('10:00');
        $schedule->command('crm:escalate-stale-leads')->dailyAt('16:00');
        $schedule->command('attendance:process-punches')->everyMinute()->withoutOverlapping();
        $schedule->command('attendance:auto-out')->everyMinute()->withoutOverlapping();
        $schedule->command('face-verify:sweep')->everyMinute()->withoutOverlapping();
        $schedule->command('crm:process-queue')->everyMinute()->withoutOverlapping();
        $schedule->command('whatsapp:process-pending')->everyMinute()->withoutOverlapping();
        $schedule->command('whatsapp:send-flow-nudges')->everyTenMinutes()->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->header('X-Livewire') && ! $request->header('X-Livewire-Navigate')) {
                return null;
            }

            if ($exception instanceof AuthenticationException || $exception instanceof ValidationException) {
                return null;
            }

            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            return response(CrmLivewireErrors::messageFor($exception), $status)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        });
    })->create();

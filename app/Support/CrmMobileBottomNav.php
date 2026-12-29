<?php

namespace App\Support;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Filament\Pages\AllCasesPage;
use App\Filament\Pages\AttendancePage;
use App\Filament\Pages\CallQueuePage;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FeesDashboardPage;
use App\Filament\Pages\FollowUpsPage;
use App\Filament\Pages\HomeworkCheckPage;
use App\Filament\Pages\MyLeadsPage;
use App\Filament\Pages\MyMeetingsPage;
use App\Filament\Pages\ParentFeeNoticesPage;
use App\Filament\Pages\StudentFollowUpsPage;
use App\Filament\Pages\StudentSearchPage;
use App\Filament\Pages\SubmitHomeworkPage;
use App\Filament\Pages\WhatsAppInboxPage;
use App\Filament\Resources\Admissions\AdmissionResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\HomeworkAssignments\HomeworkAssignmentResource;
use App\Filament\Resources\Students\StudentResource;
use App\Filament\Resources\WhatsAppCampaigns\WhatsAppCampaignResource;
use App\Models\User;
use App\Services\CallQueueService;
use Illuminate\Support\Facades\Auth;

final class CrmMobileBottomNav
{
    /**
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    public static function tabs(?User $user, string $currentPath): array
    {
        if (! $user?->is_active) {
            return [];
        }

        $dueCount = CrmNavBadges::followUpsDue();
        $studentDueCount = StudentFollowUpsPage::canAccess() ? CrmNavBadges::studentFollowUpsDue($user) : 0;

        $tabs = match (self::profileFor($user)) {
            'calling' => self::callingTabs($currentPath, $dueCount, $studentDueCount),
            'academic' => self::academicTabs($user, $currentPath),
            'hybrid' => self::hybridTabs($currentPath, $dueCount),
            'finance' => self::financeTabs($user, $currentPath, $studentDueCount),
            'messaging' => self::messagingTabs($user, $currentPath),
            'admissions' => self::admissionsTabs($user, $currentPath, $studentDueCount),
            default => self::defaultTabs($user, $currentPath, $dueCount),
        };

        return array_values(array_filter(
            $tabs,
            fn (array $tab): bool => ($tab['visible'] ?? true) && filled($tab['url'] ?? null),
        ));
    }

    private static function profileFor(User $user): string
    {
        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return 'default';
        }

        $jobs = CrmAccess::jobRoleNamesFor($user);
        $counsellor = in_array(StaffJobRole::Counsellor->value, $jobs, true);
        $academic = in_array(StaffJobRole::AcademicCoordinator->value, $jobs, true)
            || in_array(StaffJobRole::Teacher->value, $jobs, true);

        if ($counsellor && $academic) {
            return 'hybrid';
        }

        if ($counsellor && FeatureGate::enabled(LicenseFeature::Calls)) {
            return 'calling';
        }

        if ($academic) {
            return 'academic';
        }

        $finance = in_array(StaffJobRole::Accountant->value, $jobs, true)
            || in_array(StaffJobRole::FeeAdjuster->value, $jobs, true);

        if ($finance) {
            return 'finance';
        }

        $messaging = count(array_intersect(
            $jobs,
            array_map(fn (StaffJobRole $role): string => $role->value, StaffJobRole::whatsappRoles()),
        )) > 0;

        if ($messaging) {
            return 'messaging';
        }

        if (in_array(StaffJobRole::AdmissionOfficer->value, $jobs, true)) {
            return 'admissions';
        }

        return 'default';
    }

    /**
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function defaultTabs(User $user, string $currentPath, int $dueCount): array
    {
        return [
            self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
            self::tab('Search', StudentSearchPage::getUrl(), 'heroicon-o-magnifying-glass', $currentPath, 'student-search-page', visible: StudentSearchPage::canAccess()),
            self::tab('Leads', EnquiryResource::getUrl('index'), 'heroicon-o-inbox-stack', $currentPath, 'enquiries', visible: FeatureGate::enabled(LicenseFeature::Enquiries) && EnquiryResource::canAccess()),
            self::tab('Follow-ups', FollowUpsPage::getUrl(), 'heroicon-o-bell-alert', $currentPath, 'follow-ups-page', badge: $dueCount > 0 ? $dueCount : null, visible: FeatureGate::enabled(LicenseFeature::Enquiries) && FollowUpsPage::canAccess()),
            self::callOrCasesTab($user, $currentPath),
        ];
    }

    /**
     * Mobile-first bottom bar for Accountants and Fee Adjusters.
     *
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function financeTabs(User $user, string $currentPath, int $studentDueCount): array
    {
        $canStudentFollowUps = StudentFollowUpsPage::canAccess();

        return [
            self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
            $canStudentFollowUps
                ? self::tab('Follow-ups', StudentFollowUpsPage::getUrl(), 'heroicon-o-phone-arrow-up-right', $currentPath, 'student-follow-ups', badge: $studentDueCount > 0 ? $studentDueCount : null, visible: true)
                : self::tab('Search', StudentSearchPage::getUrl(), 'heroicon-o-magnifying-glass', $currentPath, 'student-search-page', visible: StudentSearchPage::canAccess()),
            self::tab('Fees', FeesDashboardPage::getUrl(), 'heroicon-o-banknotes', $currentPath, 'fees-dashboard', visible: FeesDashboardPage::canAccess()),
            self::tab('Students', StudentResource::getUrl('index'), 'heroicon-o-users', $currentPath, 'students', visible: StudentResource::canAccess()),
            self::callOrCasesTab($user, $currentPath),
        ];
    }

    /**
     * Mobile-first bottom bar for WhatsApp & Messaging Coordinators.
     *
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function messagingTabs(User $user, string $currentPath): array
    {
        $canNotices = ParentFeeNoticesPage::canAccess();
        $canCampaigns = WhatsAppCampaignResource::canAccess();

        return [
            self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
            self::tab('Inbox', WhatsAppInboxPage::getUrl(), 'heroicon-o-chat-bubble-left-right', $currentPath, 'whatsapp-inbox', visible: WhatsAppInboxPage::canAccess()),
            self::tab('Search', StudentSearchPage::getUrl(), 'heroicon-o-magnifying-glass', $currentPath, 'student-search-page', visible: StudentSearchPage::canAccess()),
            $canNotices
                ? self::tab('Notices', ParentFeeNoticesPage::getUrl(), 'heroicon-o-bell-alert', $currentPath, 'parent-fee-notices', visible: true)
                : self::tab('Campaigns', WhatsAppCampaignResource::getUrl('index'), 'heroicon-o-megaphone', $currentPath, 'whats-app-campaigns', visible: $canCampaigns),
            self::callOrCasesTab($user, $currentPath),
        ];
    }

    /**
     * Mobile-first bottom bar for Admission Officers.
     *
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function admissionsTabs(User $user, string $currentPath, int $studentDueCount): array
    {
        $canStudentFollowUps = StudentFollowUpsPage::canAccess();

        return [
            self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
            $canStudentFollowUps
                ? self::tab('Follow-ups', StudentFollowUpsPage::getUrl(), 'heroicon-o-phone-arrow-up-right', $currentPath, 'student-follow-ups', badge: $studentDueCount > 0 ? $studentDueCount : null, visible: true)
                : self::tab('Search', StudentSearchPage::getUrl(), 'heroicon-o-magnifying-glass', $currentPath, 'student-search-page', visible: StudentSearchPage::canAccess()),
            self::tab('Admissions', AdmissionResource::getUrl('index'), 'heroicon-o-clipboard-document-check', $currentPath, 'admissions', visible: AdmissionResource::canAccess()),
            self::tab('Students', StudentResource::getUrl('index'), 'heroicon-o-users', $currentPath, 'students', visible: StudentResource::canAccess()),
            self::callOrCasesTab($user, $currentPath),
        ];
    }

    /**
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function callingTabs(string $currentPath, int $dueCount, int $studentDueCount): array
    {
        $leftToday = 0;
        $staff = Auth::user();

        if ($staff && CallQueuePage::canAccess()) {
            $leftToday = app(CallQueueService::class)->dueQueueCount($staff);
        }

        return [
            self::tab('Calls', CallQueuePage::getUrl(), 'heroicon-o-phone', $currentPath, 'call-queue-page', badge: $leftToday > 0 ? $leftToday : null, visible: CallQueuePage::canAccess()),
            self::tab('My Leads', MyLeadsPage::getUrl(), 'heroicon-o-user-group', $currentPath, 'my-leads-page', visible: MyLeadsPage::canAccess()),
            self::tab('Follow-ups', FollowUpsPage::getUrl(), 'heroicon-o-bell-alert', $currentPath, 'follow-ups-page', badge: $dueCount > 0 ? $dueCount : null, visible: FeatureGate::enabled(LicenseFeature::Enquiries)),
            self::tab('Stu. calls', StudentFollowUpsPage::getUrl(), 'heroicon-o-phone-arrow-up-right', $currentPath, 'student-follow-ups', badge: $studentDueCount > 0 ? $studentDueCount : null, visible: StudentFollowUpsPage::canAccess()),
        ];
    }

    /**
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function academicTabs(User $user, string $currentPath): array
    {
        $jobs = CrmAccess::jobRoleNamesFor($user);
        $isTeacher = in_array(StaffJobRole::Teacher->value, $jobs, true);

        if ($isTeacher) {
            return [
                self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
                self::tab('Give homework', SubmitHomeworkPage::getUrl(), 'heroicon-o-pencil-square', $currentPath, 'submit-homework-page', visible: SubmitHomeworkPage::canAccess()),
                self::tab('Check homework', HomeworkCheckPage::getUrl(), 'heroicon-o-clipboard-document-check', $currentPath, 'homework-check-page', visible: HomeworkCheckPage::canAccess()),
                self::tab('Attendance', AttendancePage::getUrl(), 'heroicon-o-calendar-days', $currentPath, 'attendance-page', visible: AttendancePage::canAccess()),
                self::callOrCasesTab($user, $currentPath),
            ];
        }

        return [
            self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
            self::tab('Search', StudentSearchPage::getUrl(), 'heroicon-o-magnifying-glass', $currentPath, 'student-search-page'),
            self::tab('Attendance', AttendancePage::getUrl(), 'heroicon-o-calendar-days', $currentPath, 'attendance-page', visible: AttendancePage::canAccess()),
            self::tab('Homework', HomeworkAssignmentResource::getUrl('index'), 'heroicon-o-book-open', $currentPath, 'homework-assignments', visible: HomeworkAssignmentResource::canAccess()),
            self::callOrCasesTab($user, $currentPath),
        ];
    }

    /**
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}>
     */
    private static function hybridTabs(string $currentPath, int $dueCount): array
    {
        return [
            self::tab('Home', Dashboard::getUrl(), 'heroicon-o-home', $currentPath, isHome: true),
            self::tab('Leads', MyLeadsPage::getUrl(), 'heroicon-o-user-group', $currentPath, 'my-leads-page', visible: MyLeadsPage::canAccess()),
            self::tab('Calls', CallQueuePage::getUrl(), 'heroicon-o-phone', $currentPath, 'call-queue-page', visible: CallQueuePage::canAccess()),
            self::tab('Attend', AttendancePage::getUrl(), 'heroicon-o-calendar-days', $currentPath, 'attendance-page', visible: AttendancePage::canAccess()),
            self::tab('Follow-ups', FollowUpsPage::getUrl(), 'heroicon-o-bell-alert', $currentPath, 'follow-ups-page', badge: $dueCount > 0 ? $dueCount : null, visible: FeatureGate::enabled(LicenseFeature::Enquiries)),
        ];
    }

    /**
     * One bottom slot. Callers keep Calls. Super Admin and everyone who cannot call get Cases.
     *
     * @return array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}
     */
    private static function callOrCasesTab(User $user, string $currentPath): array
    {
        $canCall = ! $user->hasRole(RoleName::SuperAdmin->value) && CallQueuePage::canAccess();

        if ($canCall) {
            return self::tab('Calls', CallQueuePage::getUrl(), 'heroicon-o-phone', $currentPath, 'call-queue-page');
        }

        $cases = self::casesTab($user, $currentPath);

        if ($cases['visible'] || ! CallQueuePage::canAccess()) {
            return $cases;
        }

        return self::tab('Calls', CallQueuePage::getUrl(), 'heroicon-o-phone', $currentPath, 'call-queue-page');
    }

    /**
     * Super Admin opens every case. Other staff open their own cases.
     *
     * @return array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}
     */
    private static function casesTab(User $user, string $currentPath): array
    {
        $super = $user->hasRole(RoleName::SuperAdmin->value);
        $visible = FeatureGate::enabled(LicenseFeature::Cases) && (
            $super || CrmAccess::can($user, CrmPermission::CasesView)
        );

        if ($super) {
            return self::tab('Cases', AllCasesPage::getUrl(), 'heroicon-o-rectangle-stack', $currentPath, 'all-cases-page', visible: $visible);
        }

        return self::tab(
            'Cases',
            MyMeetingsPage::getUrl(['tab' => 'my_cases']),
            'heroicon-o-rectangle-stack',
            $currentPath,
            'my-meetings-page',
            visible: $visible,
        );
    }

    /**
     * @return array{label: string, url: string, icon: string, active: bool, badge: ?int, visible: bool}
     */
    private static function tab(
        string $label,
        string $url,
        string $icon,
        string $currentPath,
        ?string $pathNeedle = null,
        bool $isHome = false,
        ?int $badge = null,
        bool $visible = true,
    ): array {
        $active = $isHome
            ? ($currentPath === 'admin' || str_ends_with($currentPath, '/admin'))
            : ($pathNeedle !== null && str_contains($currentPath, $pathNeedle));

        return [
            'label' => $label,
            'url' => $url,
            'icon' => $icon,
            'active' => $active,
            'badge' => $badge,
            'visible' => $visible,
        ];
    }
}

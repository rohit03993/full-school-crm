<?php

namespace App\Support;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\StudentCaseStatus;
use App\Enums\StudentStatus;
use App\Enums\VisitMeetingAssignmentStatus;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppTemplateAudience;
use App\Models\Student;
use App\Models\User;

class CrmAccess
{
    public static function can(?User $user, CrmPermission|string $permission): bool
    {
        if (! $user?->is_active) {
            return false;
        }

        $permission = $permission instanceof CrmPermission ? $permission->value : $permission;

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        try {
            return $user->hasPermissionTo($permission);
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            return false;
        }
    }

    public static function canAny(?User $user, CrmPermission|string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::can($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Queue exam-marks WhatsApp from the mark sheet. Coordinators publish marks;
     * messaging staff already have bulk campaigns. Teachers who only enter marks cannot send.
     */
    public static function canSendExamMarksWhatsApp(?User $user): bool
    {
        return self::canAny(
            $user,
            CrmPermission::MarksPublish,
            CrmPermission::WhatsappCampaigns,
        );
    }

    /**
     * WhatsApp rupee cost is only for the admin role. Staff may see how many messages went.
     */
    public static function canSeeMessageCost(?User $user): bool
    {
        return (bool) $user?->is_active && $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * Super Admin, accountant (collect / finance stats), or anyone with fee-structure access.
     */
    public static function canViewFees(?User $user): bool
    {
        return self::canAny(
            $user,
            CrmPermission::FeesCollect,
            CrmPermission::FeesAdjustStructure,
            CrmPermission::DashboardFinanceStats,
        );
    }

    /**
     * See the student Calls tab, last-call box, and call rows on the activity timeline.
     * Counsellor and Admission officer have this. Teacher / Faculty does not.
     */
    public static function canViewCallLog(?User $user): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Calls)) {
            return false;
        }

        return self::can($user, CrmPermission::LeadsCall);
    }

    /**
     * See student/parent mobile numbers and use Dial / tel: / call-bar.
     * Super Admin always can. Other staff need the direct staff checkbox, not a job role.
     */
    public static function canViewStudentMobile(?User $user): bool
    {
        return self::can($user, CrmPermission::StudentsViewMobile);
    }

    /**
     * True when a staff member has ONLY the Counsellor job role (not combined with
     * Academic Coordinator, Admission Officer, Accountant, Teacher, Messaging, etc.).
     * Leads-only counsellors work assigned leads & calling — they cannot browse
     * existing enrolled students unless another student-facing role is also granted.
     */
    public static function isLeadsOnlyCounsellor(?User $user): bool
    {
        if (! $user?->is_active || $user->hasRole(RoleName::SuperAdmin->value)) {
            return false;
        }

        return self::jobRoleNamesFor($user) === [StaffJobRole::Counsellor->value];
    }

    /**
     * Access to the existing enrolled-students directory, enrolled call logs, and enrolled follow-ups.
     * Denied to Leads-only Counsellors; automatically granted once combined with Academic Coordinator,
     * Admission Officer, Accountant, Teacher, Messaging, or Super Admin.
     */
    public static function canAccessEnrolledStudents(?User $user): bool
    {
        if (! self::can($user, CrmPermission::StudentsView)) {
            return false;
        }

        return ! self::isLeadsOnlyCounsellor($user);
    }

    /**
     * Initiate a phone call to a student/lead (either directly when mobile visibility is ON,
     * or via Secure Click-to-Dial when mobile numbers are Hidden).
     * When a Student is provided and mobile visibility is OFF, enforces ownership so staff
     * can only dial leads/meetings/cases actually assigned to them (or if they have LeadsViewAll).
     */
    public static function canDialStudent(?User $user, ?Student $student = null): bool
    {
        if (! $user?->is_active || ! FeatureGate::enabled(LicenseFeature::Calls)) {
            return false;
        }

        if ($student instanceof Student
            && self::isLeadsOnlyCounsellor($user)
            && ! app(\App\Services\BatchStaffAssignmentService::class)->canViewStudent($user, $student)) {
            return false;
        }

        if (self::canViewStudentMobile($user)) {
            return true;
        }

        if (! self::can($user, CrmPermission::LeadsCall)) {
            return false;
        }

        if (! $student instanceof Student) {
            return true;
        }

        $isEnrolled = $student->status === StudentStatus::Enrolled
            || $student->activeEnrollment()->exists();

        if (! $isEnrolled) {
            $assignedLead = $student->enquiries()
                ->where('meeting_with_user_id', $user->id)
                ->whereNotNull('calling_assigned_at')
                ->where(function ($statusQuery): void {
                    $statusQuery->whereNull('latest_visit_status')
                        ->orWhereNotIn('latest_visit_status', VisitStatus::terminalValues());
                })
                ->exists();

            if ($assignedLead) {
                return true;
            }
        }

        $assignedMeeting = \App\Models\VisitMeetingAssignment::query()
            ->where('student_id', $student->id)
            ->where('assigned_to_user_id', $user->id)
            ->where('status', VisitMeetingAssignmentStatus::Open)
            ->exists();

        if ($assignedMeeting) {
            return true;
        }

        return \App\Models\StudentCase::query()
            ->where('student_id', $student->id)
            ->where('current_assignee_user_id', $user->id)
            ->where('status', StudentCaseStatus::Open)
            ->exists();
    }

    /**
     * Direct grant only. Job roles do not include this permission.
     */
    public static function hasDirectStudentMobileVisibility(User $user): bool
    {
        return $user->getDirectPermissions()
            ->contains('name', CrmPermission::StudentsViewMobile->value);
    }

    /**
     * Turn the staff "see student mobile" checkbox on or off.
     * Stored on the user, so role sync does not add or remove it.
     */
    public static function setStudentMobileVisibility(User $user, bool $allowed): void
    {
        $name = CrmPermission::StudentsViewMobile->value;

        \Spatie\Permission\Models\Permission::findOrCreate($name, 'web');

        if ($allowed) {
            if (! $user->hasDirectPermission($name)) {
                $user->givePermissionTo($name);
            }

            return;
        }

        if ($user->hasDirectPermission($name)) {
            $user->revokePermissionTo($name);
        }
    }

    /**
     * Visible label for a student mobile. When denied: "Hidden" (never the real digits).
     */
    public static function studentMobileLabel(?User $user, ?string $mobile): string
    {
        if (! filled($mobile)) {
            return '—';
        }

        return self::canViewStudentMobile($user) ? (string) $mobile : 'Hidden';
    }

    public static function hasPanelAccess(?User $user): bool
    {
        if (! $user?->is_active) {
            return false;
        }

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        if ($user->hasRole(RoleName::Staff->value)) {
            return true;
        }

        return $user->hasAnyRole(StaffJobRole::values());
    }

    /**
     * @return list<string>
     */
    public static function jobRoleNamesFor(User $user): array
    {
        return $user->roles
            ->pluck('name')
            ->filter(fn (string $name): bool => StaffJobRole::tryFrom($name) !== null)
            ->values()
            ->all();
    }

    /**
     * Which CRM template scope a user manages/views based on their job roles.
     * - SuperAdmin or staff with both Marketing + Academic roles: Both
     * - Marketing-only staff (Counsellor / AdmissionOfficer): Marketing
     * - Academic/Student-only staff (AcademicCoordinator, Teacher, Accountant, Messaging, etc.): Academics
     */
    public static function whatsAppTemplateAudienceFor(?User $user): WhatsAppTemplateAudience
    {
        if (! $user?->is_active || $user->hasRole(RoleName::SuperAdmin->value)) {
            return WhatsAppTemplateAudience::Both;
        }

        $roles = self::jobRoleNamesFor($user);

        $marketingRoles = [
            StaffJobRole::Counsellor->value,
            StaffJobRole::AdmissionOfficer->value,
        ];
        $academicRoles = [
            StaffJobRole::AcademicCoordinator->value,
            StaffJobRole::Teacher->value,
            StaffJobRole::Accountant->value,
            StaffJobRole::FeeAdjuster->value,
            StaffJobRole::WhatsappBulkCampaigns->value,
            StaffJobRole::WhatsappFeeNotices->value,
            StaffJobRole::MessagingCoordinator->value,
        ];

        $hasMarketing = count(array_intersect($roles, $marketingRoles)) > 0;
        $hasAcademics = count(array_intersect($roles, $academicRoles)) > 0;

        if ($hasMarketing && ! $hasAcademics) {
            return WhatsAppTemplateAudience::Marketing;
        }

        if ($hasAcademics && ! $hasMarketing) {
            return WhatsAppTemplateAudience::Academics;
        }

        return WhatsAppTemplateAudience::Both;
    }

    /**
     * @return array<string, string>
     */
    public static function whatsAppTemplateAudienceOptionsFor(?User $user): array
    {
        $scope = self::whatsAppTemplateAudienceFor($user);

        return match ($scope) {
            WhatsAppTemplateAudience::Marketing => [
                WhatsAppTemplateAudience::Marketing->value => WhatsAppTemplateAudience::Marketing->label(),
                WhatsAppTemplateAudience::Both->value => WhatsAppTemplateAudience::Both->label(),
            ],
            WhatsAppTemplateAudience::Academics => [
                WhatsAppTemplateAudience::Academics->value => WhatsAppTemplateAudience::Academics->label(),
                WhatsAppTemplateAudience::Both->value => WhatsAppTemplateAudience::Both->label(),
            ],
            WhatsAppTemplateAudience::Both => WhatsAppTemplateAudience::options(),
        };
    }
}

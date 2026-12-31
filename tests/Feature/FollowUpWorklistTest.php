<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\FollowUpsPage;
use App\Filament\Pages\StudentFollowUpsPage;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Services\CrmPermissionSyncService;
use App\Services\EnquiryService;
use App\Services\FollowUpWorklistService;
use App\Services\LeadAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FollowUpWorklistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CrmPermissionSyncService::class)->sync();
    }

    public function test_due_and_overdue_includes_past_and_today_follow_ups(): void
    {
        $staff = $this->createCounsellorUser();
        $admin = $this->createSuperAdminUser();
        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Follow Up Student',
            'mobile' => '9000000001',
            'discussion_summary' => 'Initial visit.',
            'visit_status' => VisitStatus::FollowUpRequired->value,
        ], $staff, LeadSource::WalkIn);

        Visit::query()->create([
            'student_id' => $enquiry->student_id,
            'enquiry_id' => $enquiry->id,
            'visit_date' => today()->subDays(3),
            'staff_user_id' => $staff->id,
            'discussion_summary' => 'Overdue follow-up visit.',
            'next_follow_up_date' => today()->subDay(),
            'status' => VisitStatus::FollowUpRequired,
        ]);

        Visit::query()->create([
            'student_id' => $enquiry->student_id,
            'enquiry_id' => $enquiry->id,
            'visit_date' => today(),
            'staff_user_id' => $staff->id,
            'discussion_summary' => 'Due today visit.',
            'next_follow_up_date' => today(),
            'status' => VisitStatus::FollowUpRequired,
        ]);

        Visit::query()->create([
            'student_id' => $enquiry->student_id,
            'enquiry_id' => $enquiry->id,
            'visit_date' => today(),
            'staff_user_id' => $staff->id,
            'discussion_summary' => 'Upcoming visit.',
            'next_follow_up_date' => today()->addDays(3),
            'status' => VisitStatus::FollowUpRequired,
        ]);

        $worklist = app(FollowUpWorklistService::class);

        $this->assertCount(2, $worklist->dueAndOverdue($admin));
        $this->assertSame(2, $worklist->dueCount($admin));
        $this->assertCount(1, $worklist->upcoming($admin));
    }

    public function test_call_follow_ups_are_included_in_worklist(): void
    {
        $staff = $this->createCounsellorUser();
        $admin = $this->createSuperAdminUser();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Call Follow Up Student',
            'mobile' => '9000000003',
            'discussion_summary' => 'Needs callback.',
            'visit_status' => VisitStatus::FollowUpRequired->value,
        ], $staff, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($enquiry, $staff, $admin);

        Student::query()->whereKey($enquiry->student_id)->update([
            'next_call_followup_at' => today()->subDay(),
            'total_calls' => 1,
        ]);

        $worklist = app(FollowUpWorklistService::class);

        $this->assertCount(1, $worklist->dueCallFollowUps($admin));
        $this->assertSame(1, $worklist->dueCallFollowUpCount($admin));
        $this->assertSame(1, $worklist->totalDueCount($admin));
        $this->assertCount(1, $worklist->dueCallFollowUps($staff));
    }

    public function test_visits_without_follow_up_date_are_excluded(): void
    {
        $staff = $this->createCounsellorUser();
        $admin = $this->createSuperAdminUser();

        app(EnquiryService::class)->create([
            'name' => 'No Follow Up',
            'mobile' => '9000000002',
            'discussion_summary' => 'No follow-up scheduled.',
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        $worklist = app(FollowUpWorklistService::class);

        $this->assertCount(0, $worklist->dueAndOverdue($admin));
        $this->assertSame(0, $worklist->dueCount($admin));
    }

    public function test_phone_call_mirror_visits_are_excluded_from_visit_follow_ups(): void
    {
        $staff = $this->createCounsellorUser();
        $admin = $this->createSuperAdminUser();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Phone Mirror Student',
            'mobile' => '9000000004',
            'discussion_summary' => 'Initial walk-in.',
            'visit_status' => VisitStatus::FollowUpRequired->value,
        ], $staff, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($enquiry, $staff, $admin);

        Visit::query()->create([
            'student_id' => $enquiry->student_id,
            'enquiry_id' => $enquiry->id,
            'visit_date' => today(),
            'staff_user_id' => $staff->id,
            'discussion_summary' => 'Callback notes from telecaller.',
            'remarks' => 'Outgoing call',
            'next_follow_up_date' => today()->addDay(),
            'status' => VisitStatus::FollowUpRequired,
        ]);

        Student::query()->whereKey($enquiry->student_id)->update([
            'next_call_followup_at' => today()->addDay(),
        ]);

        $worklist = app(FollowUpWorklistService::class);

        $this->assertCount(0, $worklist->upcoming($admin));
        $this->assertCount(1, $worklist->upcomingCallFollowUps($admin));
    }

    public function test_staff_only_sees_own_visit_follow_ups(): void
    {
        $staffA = $this->createCounsellorUser('Staff A');
        $staffB = $this->createCounsellorUser('Staff B');

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Visit Follow Up',
            'mobile' => '9000000101',
            'discussion_summary' => 'Needs visit follow-up.',
            'visit_status' => VisitStatus::FollowUpRequired->value,
        ], $staffA, LeadSource::WalkIn);

        Visit::query()->create([
            'student_id' => $enquiry->student_id,
            'enquiry_id' => $enquiry->id,
            'visit_date' => today(),
            'staff_user_id' => $staffA->id,
            'discussion_summary' => 'Follow-up due today.',
            'next_follow_up_date' => today(),
            'status' => VisitStatus::FollowUpRequired,
        ]);

        $worklist = app(FollowUpWorklistService::class);

        $this->assertCount(1, $worklist->dueAndOverdue($staffA));
        $this->assertCount(0, $worklist->dueAndOverdue($staffB));
    }

    public function test_staff_only_sees_assigned_call_follow_ups(): void
    {
        $admin = $this->createSuperAdminUser();
        $staffA = $this->createCounsellorUser('Staff A');
        $staffB = $this->createCounsellorUser('Staff B');

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Assigned Callback',
            'mobile' => '9000000102',
            'discussion_summary' => 'Callback assigned to staff A.',
            'visit_status' => VisitStatus::FollowUpRequired->value,
        ], $staffA, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($enquiry, $staffA, $admin);

        Student::query()->whereKey($enquiry->student_id)->update([
            'next_call_followup_at' => today(),
            'total_calls' => 1,
        ]);

        $worklist = app(FollowUpWorklistService::class);

        $this->assertCount(1, $worklist->dueCallFollowUps($staffA));
        $this->assertCount(0, $worklist->dueCallFollowUps($staffB));
        $this->assertCount(1, $worklist->dueCallFollowUps($admin));
        $this->assertSame(1, $worklist->totalDueCount($staffA));
        $this->assertSame(0, $worklist->totalDueCount($staffB));
    }

    public function test_lead_and_student_follow_ups_are_strictly_separated_into_their_own_pages(): void
    {
        $admin = $this->createSuperAdminUser();
        $staff = $this->createCounsellorUser('Khushi');

        // 1. Open lead with due callback
        $leadEnquiry = app(EnquiryService::class)->create([
            'name' => 'Open Lead Prospect',
            'mobile' => '9000000201',
            'discussion_summary' => 'Lead callback needed.',
            'visit_status' => VisitStatus::FollowUpRequired->value,
        ], $staff, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($leadEnquiry, $staff, $admin);
        Student::query()->whereKey($leadEnquiry->student_id)->update([
            'next_call_followup_at' => today()->subDay(),
            'total_calls' => 1,
        ]);

        // 2. Enrolled student with due callback (like Naitik Sharma)
        $course = Course::query()->create([
            'name' => 'Class 12',
            'code' => 'CLS-12-SEP',
            'programme_category' => 'school',
            'duration' => 1,
            'duration_type' => 'years',
            'fee' => 50000,
            'status' => CourseStatus::Active,
        ]);
        $session = AcademicSession::query()->create([
            'name' => '2026-27',
            'code' => '2026-27-SEP',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
            'is_active' => true,
        ]);
        $enrolledStudent = Student::query()->create([
            'name' => 'Naitik Sharma',
            'mobile' => '9445191678',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enrolled,
            'next_call_followup_at' => today()->subDays(10),
            'total_calls' => 1,
        ]);
        $enrolledEnquiry = Enquiry::query()->create([
            'student_id' => $enrolledStudent->id,
            'enquiry_number' => 'ENQ-SEP-001',
            'course_id' => $course->id,
            'lead_source' => LeadSource::DirectAdmission,
            'latest_visit_status' => VisitStatus::Joined,
        ]);
        $admission = Admission::query()->create([
            'student_id' => $enrolledStudent->id,
            'enquiry_id' => $enrolledEnquiry->id,
            'admission_number' => 'ADM-SEP-001',
            'course_fee' => 50000,
            'discount_amount' => 0,
            'net_fee' => 50000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);
        Enrollment::query()->create([
            'student_id' => $enrolledStudent->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'enrollment_number' => 'ROLL-9001',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        $worklist = app(FollowUpWorklistService::class);
        $this->assertSame(1, $worklist->leadDueCount($admin));
        $this->assertSame(1, $worklist->studentDueCount($admin));

        $this->actingAs($admin);
        $this->assertSame('1', FollowUpsPage::getNavigationBadge());
        $this->assertSame('1', StudentFollowUpsPage::getNavigationBadge());

        // Lead follow-ups page shows ONLY Open Lead Prospect, NEVER Naitik Sharma
        Livewire::actingAs($admin)
            ->test(FollowUpsPage::class)
            ->assertOk()
            ->assertSee('Open Lead Prospect')
            ->assertDontSee('Naitik Sharma');

        // Student follow-ups page shows ONLY Naitik Sharma, NEVER Open Lead Prospect
        Livewire::actingAs($admin)
            ->test(StudentFollowUpsPage::class)
            ->assertOk()
            ->assertSee('Naitik Sharma')
            ->assertDontSee('Open Lead Prospect');
    }

    public function test_accountant_with_multiple_roles_sees_student_followups_on_mobile_and_dashboard(): void
    {
        $accountant = User::factory()->create(['is_active' => true, 'name' => 'Accounts Multi']);
        $accountant->assignRole([
            StaffJobRole::Accountant->value,
            StaffJobRole::Counsellor->value,
        ]);

        $course = Course::query()->create([
            'name' => 'Class 11',
            'code' => 'CLS-11-ACC',
            'programme_category' => 'school',
            'duration' => 1,
            'duration_type' => 'years',
            'fee' => 45000,
            'status' => CourseStatus::Active,
        ]);
        $session = AcademicSession::query()->create([
            'name' => '2026-27',
            'code' => '2026-27-ACC',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
            'is_active' => true,
        ]);
        $student = Student::query()->create([
            'name' => 'Aarav Enrolled',
            'mobile' => '9876543210',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enrolled,
            'next_call_followup_at' => today(),
            'total_calls' => 1,
        ]);
        $enquiry = Enquiry::query()->create([
            'student_id' => $student->id,
            'enquiry_number' => 'ENQ-ACC-001',
            'course_id' => $course->id,
            'lead_source' => LeadSource::DirectAdmission,
            'latest_visit_status' => VisitStatus::Joined,
        ]);
        $admission = Admission::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry->id,
            'admission_number' => 'ADM-ACC-001',
            'course_fee' => 45000,
            'discount_amount' => 0,
            'net_fee' => 45000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);
        Enrollment::query()->create([
            'student_id' => $student->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'enrollment_number' => 'ROLL-9002',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        \App\Models\StudentCall::query()->create([
            'student_id' => $student->id,
            'user_id' => $accountant->id,
            'call_status' => \App\Enums\CallStatus::Connected,
            'call_direction' => \App\Enums\CallDirection::Outgoing,
            'next_followup_at' => today(),
            'called_at' => now()->subHour(),
        ]);

        $this->actingAs($accountant);

        $snapshot = app(\App\Services\DashboardOpsService::class)->attentionSnapshot(null, $accountant);
        $this->assertSame(1, $snapshot['student_follow_ups_due']);

        Livewire::actingAs($accountant)
            ->test(\App\Filament\Widgets\DashboardAttentionWidget::class)
            ->assertOk()
            ->assertSee('Student follow-ups');

        $tabs = \App\Support\CrmMobileBottomNav::tabs($accountant, 'admin');
        $studentTab = collect($tabs)->firstWhere('url', StudentFollowUpsPage::getUrl());
        $this->assertNotNull($studentTab);
        $this->assertSame(1, $studentTab['badge']);

        $accountantOnly = User::factory()->create(['is_active' => true, 'name' => 'Accounts Only']);
        $accountantOnly->assignRole(StaffJobRole::Accountant->value);
        $this->actingAs($accountantOnly);

        $financeTabs = \App\Support\CrmMobileBottomNav::tabs($accountantOnly, 'admin');
        $financeStudentTab = collect($financeTabs)->firstWhere('url', StudentFollowUpsPage::getUrl());
        $this->assertNotNull($financeStudentTab);
        $this->assertSame('Follow-ups', $financeStudentTab['label']);
    }

    public function test_two_staff_can_have_independent_followups_on_same_enrolled_student(): void
    {
        $accountant = User::factory()->create(['is_active' => true, 'name' => 'Accountant One']);
        $accountant->assignRole(StaffJobRole::Accountant->value);

        $coordinator = User::factory()->create(['is_active' => true, 'name' => 'Coordinator One']);
        $coordinator->assignRole(StaffJobRole::AcademicCoordinator->value);

        $course = Course::query()->create([
            'name' => 'Class 12',
            'code' => 'CLS-12-MULTI',
            'programme_category' => 'school',
            'duration' => 1,
            'duration_type' => 'years',
            'fee' => 50000,
            'status' => CourseStatus::Active,
        ]);
        $session = AcademicSession::query()->create([
            'name' => '2026-27',
            'code' => '2026-27-MULTI',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
            'is_active' => true,
        ]);
        $student = Student::query()->create([
            'name' => 'Shared Enrolled Student',
            'mobile' => '9876543299',
            'portal_password' => 'secret',
            'status' => StudentStatus::Enrolled,
        ]);
        $enquiry = Enquiry::query()->create([
            'student_id' => $student->id,
            'enquiry_number' => 'ENQ-MULTI-001',
            'course_id' => $course->id,
            'lead_source' => LeadSource::DirectAdmission,
            'latest_visit_status' => VisitStatus::Joined,
        ]);
        $admission = Admission::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry->id,
            'admission_number' => 'ADM-MULTI-001',
            'course_fee' => 50000,
            'discount_amount' => 0,
            'net_fee' => 50000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);
        Enrollment::query()->create([
            'student_id' => $student->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'enrollment_number' => 'ROLL-9009',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        $callLog = app(\App\Services\CallLogService::class);

        // Accountant schedules a fee follow-up for tomorrow
        $callLog->logForEnrolledStudent($student->fresh(), $accountant, [
            'call_connected' => true,
            'who_answered' => 'father',
            'call_purpose' => \App\Enums\EnrolledCallPurpose::FeeQuery->value,
            'call_notes' => 'Father asked to call tomorrow for installment.',
            'next_followup_at' => now()->addDay()->setTime(11, 0)->toDateTimeString(),
        ]);

        // Coordinator later logs an attendance call without any follow-up date
        $callLog->logForEnrolledStudent($student->fresh(), $coordinator, [
            'call_connected' => true,
            'who_answered' => 'mother',
            'call_purpose' => \App\Enums\EnrolledCallPurpose::Attendance->value,
            'call_notes' => 'Informed mother about morning attendance.',
        ]);

        $worklist = app(FollowUpWorklistService::class);

        // Accountant STILL sees her upcoming follow-up even though Coordinator logged a newer call!
        $this->assertSame(1, $worklist->upcomingEnrolledCallFollowUpsCount($accountant));
        $this->assertSame(0, $worklist->upcomingEnrolledCallFollowUpsCount($coordinator));
    }

    protected function createCounsellorUser(string $name = 'Counsellor'): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $name]);
        $user->assignRole(StaffJobRole::Counsellor->value);

        return $user;
    }

    protected function createSuperAdminUser(): User
    {
        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);

        $user = User::factory()->create(['is_active' => true, 'name' => 'Super Admin']);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }
}

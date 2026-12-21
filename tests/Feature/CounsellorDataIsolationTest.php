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
use App\Filament\Pages\CallQueuePage;
use App\Filament\Pages\StudentCallsPage;
use App\Filament\Pages\StudentFollowUpsPage;
use App\Filament\Pages\StudentProfilePage;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\BatchStaffAssignmentService;
use App\Services\CallLogService;
use App\Services\CrmPermissionSyncService;
use App\Services\EnquiryService;
use App\Services\LeadAssignmentService;
use App\Services\StudentSearchService;
use App\Services\VisitMeetingAssignmentService;
use App\Support\CrmAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CounsellorDataIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CrmPermissionSyncService::class)->sync();
    }

    public function test_counsellor_only_cannot_browse_enrolled_students_or_other_callers_leads(): void
    {
        $admin = $this->createAdmin();
        $counsellorA = $this->createRoleStaff('Counsellor A', [StaffJobRole::Counsellor->value]);
        $counsellorB = $this->createRoleStaff('Counsellor B', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();

        $ownLead = app(EnquiryService::class)->create([
            'name' => 'Own Lead Alpha',
            'mobile' => '9876550001',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $otherLead = app(EnquiryService::class)->create([
            'name' => 'Other Lead Beta',
            'mobile' => '9876550002',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $enrolled = $this->createEnrolledStudent($admin, $course, 'Enrolled Student Gamma', '9876550003');

        app(LeadAssignmentService::class)->assignForCalling($ownLead, $counsellorA, $admin);
        app(LeadAssignmentService::class)->assignForCalling($otherLead, $counsellorB, $admin);

        $this->assertTrue(CrmAccess::isLeadsOnlyCounsellor($counsellorA));
        $this->assertFalse(CrmAccess::canAccessEnrolledStudents($counsellorA));

        $this->actingAs($counsellorA);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Cannot access Students directory, Student Call Log, Student Follow-ups, or Global Search
        $this->assertFalse(StudentResource::canAccess());
        $this->assertFalse(StudentResource::canViewAny());
        $this->assertFalse(StudentResource::canGloballySearch());
        $this->assertFalse(StudentCallsPage::canAccess());
        $this->assertFalse(StudentFollowUpsPage::canAccess());

        // Ownership checks: CAN view own lead, CANNOT view other lead or enrolled student
        $access = app(BatchStaffAssignmentService::class);
        $this->assertTrue($access->canViewStudent($counsellorA, $ownLead->student));
        $this->assertFalse($access->canViewStudent($counsellorA, $otherLead->student));
        $this->assertFalse($access->canViewStudent($counsellorA, $enrolled));

        // Direct StudentProfilePage access returns 403 for enrolled student and other caller's lead
        Livewire::test(StudentProfilePage::class, ['record' => $enrolled])->assertForbidden();
        Livewire::test(StudentProfilePage::class, ['record' => $otherLead->student])->assertForbidden();

        // Direct StudentProfilePage access works cleanly for own assigned lead
        Livewire::test(StudentProfilePage::class, ['record' => $ownLead->student])->assertSuccessful();

        // Mobile search STILL works for own lead (Point 4 preserved), while hiding enrolled student
        $search = app(StudentSearchService::class);
        $this->assertSame(
            StudentSearchService::OUTCOME_FOUND,
            $search->search('9876550001', null, null, null, $counsellorA)['outcome'],
        );
        $this->assertSame(
            StudentSearchService::OUTCOME_NOT_FOUND,
            $search->search('9876550003', null, null, null, $counsellorA)['outcome'],
        );

        // CallLogService blocks logging calls on enrolled student or other caller's lead
        $blockedOther = false;
        try {
            app(CallLogService::class)->log($otherLead->student->fresh(), $counsellorA, [
                'call_connected' => false,
                'call_status' => 'no_answer',
            ]);
        } catch (ValidationException) {
            $blockedOther = true;
        }
        $this->assertTrue($blockedOther, 'Counsellor A must not be able to log calls on Counsellor B lead');

        $blockedEnrolled = false;
        try {
            app(CallLogService::class)->log($enrolled->fresh(), $counsellorA, [
                'call_connected' => false,
                'call_status' => 'no_answer',
            ]);
        } catch (ValidationException) {
            $blockedEnrolled = true;
        }
        $this->assertTrue($blockedEnrolled, 'Counsellor-only must not be able to log calls on enrolled student');

        // CallQueuePage::selectQueueLead ignores IDs outside the caller's due queue
        Livewire::test(CallQueuePage::class)
            ->assertSet('currentStudentId', $ownLead->student_id)
            ->call('selectQueueLead', $enrolled->id)
            ->assertSet('currentStudentId', $ownLead->student_id)
            ->call('selectQueueLead', $otherLead->student_id)
            ->assertSet('currentStudentId', $ownLead->student_id);
    }

    public function test_counsellor_combined_with_academic_coordinator_gets_enrolled_student_access(): void
    {
        $admin = $this->createAdmin();
        $combined = $this->createRoleStaff('Counsellor Plus Academic', [
            StaffJobRole::Counsellor->value,
            StaffJobRole::AcademicCoordinator->value,
        ]);
        $course = $this->createCourse();
        $enrolled = $this->createEnrolledStudent($admin, $course, 'Enrolled Access Student', '9876550010');

        $this->assertFalse(CrmAccess::isLeadsOnlyCounsellor($combined));
        $this->assertTrue(CrmAccess::canAccessEnrolledStudents($combined));

        $this->actingAs($combined);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertTrue(StudentResource::canAccess());
        $this->assertTrue(StudentCallsPage::canAccess());
        $this->assertTrue(StudentFollowUpsPage::canAccess());
        $this->assertTrue(app(BatchStaffAssignmentService::class)->canViewStudent($combined, $enrolled));
    }

    public function test_counsellor_can_view_enrolled_student_only_when_explicitly_assigned_an_open_meeting(): void
    {
        $admin = $this->createAdmin();
        $counsellor = $this->createRoleStaff('Meeting Counsellor', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();
        $enrolled = $this->createEnrolledStudent($admin, $course, 'Parent Walkin Student', '9876550020');

        $this->assertFalse(app(BatchStaffAssignmentService::class)->canViewStudent($counsellor, $enrolled));

        app(VisitMeetingAssignmentService::class)->assign(
            $enrolled,
            $enrolled->enquiries()->latest()->first(),
            $counsellor,
            $admin,
            'Parent at front desk requesting meeting with counsellor.',
        );

        $this->assertTrue(app(BatchStaffAssignmentService::class)->canViewStudent($counsellor, $enrolled));
    }

    protected function createAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Super Admin']);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function createRoleStaff(string $name, array $roles): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $name]);
        $user->syncRoles($roles);

        return $user->fresh();
    }

    protected function createCourse(): Course
    {
        return Course::query()->create([
            'name' => 'NEET Batch '.uniqid(),
            'code' => 'ISO-'.uniqid(),
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 85000,
            'status' => CourseStatus::Active,
        ]);
    }

    protected function createEnrolledStudent(User $admin, Course $course, string $name, string $mobile): \App\Models\Student
    {
        $enquiry = app(EnquiryService::class)->create([
            'name' => $name,
            'mobile' => $mobile,
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Joined->value,
        ], $admin, LeadSource::WalkIn);

        $student = $enquiry->student;

        $admission = Admission::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry->id,
            'admission_number' => 'ADM-ISO-'.$student->id,
            'course_fee' => 85000,
            'discount_amount' => 0,
            'net_fee' => 85000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);

        Enrollment::query()->create([
            'student_id' => $student->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'enrollment_number' => 'ENR-ISO-'.$student->id,
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        $student->update(['status' => StudentStatus::Enrolled]);

        return $student->fresh(['activeEnrollment']);
    }
}

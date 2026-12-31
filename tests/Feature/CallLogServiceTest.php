<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\CallStatus;
use App\Enums\CampusVisitPurpose;
use App\Enums\CourseStatus;
use App\Enums\EnrolledCallPurpose;
use App\Enums\EnrollmentStatus;
use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Services\CallLogService;
use App\Services\EnquiryService;
use App\Services\StudentCaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CallLogServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_connected_call_is_logged_with_staff_name(): void
    {
        $staff = $this->createStaffUser();
        $student = $this->createLeadStudent($staff);

        $call = app(CallLogService::class)->log($student, $staff, [
            'call_connected' => true,
            'call_direction' => 'outgoing',
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Interested->value,
            'call_notes' => 'Interested in Class 12 admission next month.',
            'next_followup_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
        ]);

        $student->refresh();

        $this->assertSame($staff->id, $call->user_id);
        $this->assertSame(CallStatus::Connected, $call->call_status);
        $this->assertSame(1, $student->total_calls);
        $this->assertNotNull($student->last_call_at);
        $this->assertDatabaseMissing('visits', [
            'student_id' => $student->id,
            'remarks' => 'Outgoing call',
        ]);
    }

    public function test_lead_call_updates_enquiry_visit_status(): void
    {
        $staff = $this->createStaffUser();
        $student = $this->createLeadStudent($staff);
        $enquiry = $student->enquiries()->latest()->firstOrFail();

        $this->assertSame(VisitStatus::Interested, $enquiry->latest_visit_status);

        app(CallLogService::class)->log($student, $staff, [
            'call_connected' => true,
            'who_answered' => 'student',
            'visit_status' => VisitStatus::AdmissionReady->value,
            'call_notes' => 'Ready for admission after campus visit discussion.',
            'next_followup_at' => now()->addDays(1)->format('Y-m-d H:i:s'),
        ]);

        $enquiry->refresh();

        $this->assertSame(VisitStatus::AdmissionReady, $enquiry->latest_visit_status);
    }

    public function test_enrolled_profile_call_does_not_update_enquiry_visit_status(): void
    {
        $staff = $this->createStaffUser();
        [$student, $enquiry] = $this->createEnrolledStudentWithEnquiry($staff);

        $this->assertSame(VisitStatus::Interested, $enquiry->latest_visit_status);
        $this->assertTrue(app(CallLogService::class)->isEnrolledCallContext($student));

        $call = app(CallLogService::class)->log($student->fresh(['activeEnrollment']), $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'call_purpose' => EnrolledCallPurpose::FeeQuery->value,
            'call_notes' => 'Discussed pending fee installment with parent on phone.',
        ]);

        $enquiry->refresh();
        $student->refresh();

        $this->assertSame(VisitStatus::Interested, $enquiry->latest_visit_status);
        $this->assertSame(EnrolledCallPurpose::FeeQuery, $call->call_purpose);
        $this->assertSame([EnrolledCallPurpose::FeeQuery->value], $call->tags);
        $this->assertNull($call->visit_status_changed_to);
        $this->assertNull($call->enquiry_id);
        $this->assertSame(1, $student->total_calls);
    }

    public function test_enrolled_callback_saves_follow_up_without_changing_the_lead(): void
    {
        $staff = $this->createStaffUser();
        [$student, $enquiry] = $this->createEnrolledStudentWithEnquiry($staff);

        $call = app(CallLogService::class)->logForEnrolledStudent($student->fresh(['activeEnrollment']), $staff, [
            'call_connected' => true,
            'who_answered' => 'mother',
            'call_purpose' => EnrolledCallPurpose::CallbackNeeded->value,
            'call_notes' => 'Parent asked for a callback tomorrow about documents.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $enquiry->refresh();
        $student->refresh();

        $this->assertSame(VisitStatus::Interested, $enquiry->latest_visit_status);
        $this->assertSame(EnrolledCallPurpose::CallbackNeeded, $call->call_purpose);
        $this->assertNotNull($call->next_followup_at);
        $this->assertNotNull($student->next_call_followup_at);

        $open = app(CallLogService::class)->logForEnrolledStudent($student->fresh(['activeEnrollment']), $staff, [
            'call_connected' => true,
            'who_answered' => 'mother',
            'call_purpose' => EnrolledCallPurpose::CallbackNeeded->value,
            'call_notes' => 'Parent will call the office, so no date was set.',
        ]);

        $this->assertNull($open->next_followup_at);
        $this->assertNull($student->fresh()->next_call_followup_at);
    }

    public function test_enrolled_not_connected_call_requires_and_saves_purpose(): void
    {
        $staff = $this->createStaffUser();
        [$student] = $this->createEnrolledStudentWithEnquiry($staff);

        $this->expectException(ValidationException::class);

        app(CallLogService::class)->logForEnrolledStudent($student->fresh(['activeEnrollment']), $staff, [
            'call_connected' => false,
            'call_status' => CallStatus::NoAnswer->value,
        ]);
    }

    public function test_enrolled_not_connected_attendance_purpose_is_saved(): void
    {
        $staff = $this->createStaffUser();
        [$student] = $this->createEnrolledStudentWithEnquiry($staff);

        $call = app(CallLogService::class)->logForEnrolledStudent($student->fresh(['activeEnrollment']), $staff, [
            'call_connected' => false,
            'call_status' => CallStatus::NoAnswer->value,
            'call_purpose' => EnrolledCallPurpose::Attendance->value,
        ]);

        $this->assertSame(CallStatus::NoAnswer, $call->call_status);
        $this->assertSame(EnrolledCallPurpose::Attendance, $call->call_purpose);
        $this->assertSame([EnrolledCallPurpose::Attendance->value], $call->tags);
        $this->assertNull($call->who_answered);
        $this->assertNull($call->next_followup_at);
        $this->assertNull($student->fresh()->next_call_followup_at);
    }

    public function test_case_call_still_skips_lead_pipeline(): void
    {
        $staff = $this->createStaffUser();
        $assignee = $this->createStaffUser('Accounts');
        [$student, $enquiry] = $this->createEnrolledStudentWithEnquiry($staff);

        $case = app(StudentCaseService::class)->open(
            $student->fresh(['activeEnrollment']),
            CampusVisitPurpose::Fees,
            'Fee query case',
            null,
            $assignee,
            $staff,
            'Please call parent.',
        );

        $call = app(CallLogService::class)->logForCase($case, $assignee, [
            'call_connected' => true,
            'who_answered' => 'father',
            'call_notes' => 'Explained fee balance and next installment date.',
        ]);

        $enquiry->refresh();

        $this->assertSame($case->id, $call->student_case_id);
        $this->assertSame(VisitStatus::Interested, $enquiry->latest_visit_status);
        $this->assertNull($call->visit_status_changed_to);
        $this->assertNull($call->call_purpose);
    }

    public function test_five_not_connected_calls_block_student_and_mark_unreachable(): void
    {
        $staff = $this->createStaffUser();
        $student = $this->createLeadStudent($staff);
        $service = app(CallLogService::class);

        foreach (['no_answer', 'busy', 'switched_off', 'not_reachable'] as $status) {
            $service->log($student->fresh(), $staff, [
                'call_connected' => false,
                'call_status' => $status,
            ]);
        }

        // Still callable after 4 failed attempts
        $student->refresh();
        $this->assertFalse($student->is_call_blocked);
        $this->assertSame(4, $student->total_calls);
        $this->assertTrue($student->isCallable());

        // 5th failed attempt blocks the lead and marks it Unreachable
        $service->log($student->fresh(), $staff, [
            'call_connected' => false,
            'call_status' => 'no_answer',
        ]);

        $student->refresh();
        $enquiry = $student->enquiries()->latest()->firstOrFail();

        $this->assertTrue($student->is_call_blocked);
        $this->assertSame('max_not_connected_attempts', $student->call_blocked_reason);
        $this->assertSame(5, $student->total_calls);
        $this->assertFalse($student->isCallable());
        $this->assertSame(VisitStatus::Unreachable, $enquiry->latest_visit_status);
        $this->assertNull($student->next_call_followup_at);
    }

    public function test_enrolled_call_without_followup_preserves_existing_followup_and_does_not_block(): void
    {
        $staff = $this->createStaffUser();
        [$student] = $this->createEnrolledStudentWithEnquiry($staff);
        $service = app(CallLogService::class);

        $scheduled = now()->addDays(2)->setTime(14, 30);

        $service->log($student->fresh(), $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'call_purpose' => EnrolledCallPurpose::FeeQuery->value,
            'call_notes' => 'Parent requested callback on fee installment.',
            'next_followup_at' => $scheduled->toDateTimeString(),
        ]);

        // Subsequent 5 unanswered enrolled calls should neither wipe the scheduled follow-up nor block the enrolled student.
        for ($i = 1; $i <= 5; $i++) {
            $service->log($student->fresh(), $staff, [
                'call_connected' => false,
                'call_status' => 'no_answer',
                'call_purpose' => EnrolledCallPurpose::FeeQuery->value,
            ]);
        }

        $student->refresh();
        $this->assertFalse($student->is_call_blocked);
        $this->assertNotNull($student->next_call_followup_at);
        $this->assertSame($scheduled->format('Y-m-d H:i'), $student->next_call_followup_at->format('Y-m-d H:i'));
    }

    public function test_lead_call_rejects_backdated_followup_even_when_not_connected(): void
    {
        $staff = $this->createStaffUser();
        $student = $this->createLeadStudent($staff);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(CallLogService::class)->log($student, $staff, [
            'call_connected' => false,
            'call_status' => 'no_answer',
            'next_followup_at' => now()->subDay()->toDateTimeString(),
        ]);
    }

    public function test_not_interested_call_stores_lost_reason_for_breakdown(): void
    {
        $staff = $this->createStaffUser();
        $student = $this->createLeadStudent($staff);

        $call = app(CallLogService::class)->log($student, $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::NotInterested->value,
            'lost_reason' => \App\Enums\LostReason::FeeTooHigh->value,
            'call_notes' => 'Parent felt annual fee is beyond budget.',
        ]);

        $this->assertSame(\App\Enums\LostReason::FeeTooHigh, $call->lost_reason);
        $this->assertSame(\App\Enums\LostReason::FeeTooHigh, $student->enquiries()->latest()->firstOrFail()->lost_reason);

        $breakdown = app(\App\Services\LeadsCallingDashboardService::class)->lostReasonBreakdown(null, null);
        $this->assertNotEmpty($breakdown);
        $this->assertSame('fee_too_high', $breakdown[0]['reason']);
        $this->assertSame(1, $breakdown[0]['count']);
    }

    protected function createStaffUser(string $name = 'Telecaller One'): User
    {
        Role::query()->firstOrCreate(['name' => RoleName::Staff->value, 'guard_name' => 'web']);

        $user = User::factory()->create(['is_active' => true, 'name' => $name]);
        $user->assignRole(RoleName::Staff->value);

        return $user;
    }

    protected function createLeadStudent(User $staff): Student
    {
        $course = Course::query()->create([
            'name' => 'Class 12 Commerce',
            'code' => 'C12-CALL',
            'programme_category' => 'school',
            'duration' => 1,
            'duration_type' => 'years',
            'fee' => 120000,
            'status' => CourseStatus::Active,
        ]);

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Call Test Student',
            'mobile' => '9811223344',
            'course_id' => $course->id,
            'meeting_with_user_id' => $staff->id,
        ], $staff, LeadSource::WalkIn);

        return $enquiry->student;
    }

    /**
     * @return array{0: Student, 1: Enquiry}
     */
    protected function createEnrolledStudentWithEnquiry(User $staff): array
    {
        $course = Course::query()->create([
            'name' => 'Class 10',
            'code' => 'C10-ENR-'.uniqid(),
            'programme_category' => 'school',
            'duration' => 1,
            'duration_type' => 'years',
            'fee' => 80000,
            'status' => CourseStatus::Active,
        ]);

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Enrolled Call Student',
            'mobile' => '9811002299',
            'course_id' => $course->id,
            'meeting_with_user_id' => $staff->id,
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        $student = $enquiry->student;

        $admission = Admission::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry->id,
            'admission_number' => 'ADM-CALL-'.$student->id,
            'course_fee' => 80000,
            'discount_amount' => 0,
            'net_fee' => 80000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);

        Enrollment::query()->create([
            'student_id' => $student->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'enrollment_number' => 'ENR-CALL-'.$student->id,
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        $student->update(['status' => StudentStatus::Enrolled]);

        return [$student->fresh(['activeEnrollment']), $enquiry->fresh()];
    }
}

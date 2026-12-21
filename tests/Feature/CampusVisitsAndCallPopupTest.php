<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\CampusVisitPurpose;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\StudentProfilePage;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Services\EnquiryService;
use App\Services\InstituteVisitsService;
use App\Services\VisitService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CampusVisitsAndCallPopupTest extends TestCase
{
    use RefreshDatabase;

    protected function createAdminAndCourse(): array
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::SuperAdmin->value);

        $course = Course::query()->create([
            'name' => 'JEE Class 12',
            'code' => 'JEE-CV-12',
            'duration' => 12,
            'duration_type' => 'months',
            'base_fee' => 50000,
            'status' => CourseStatus::Active->value,
        ]);

        return [$admin, $course];
    }

    public function test_campus_visits_exclude_central_team_website_digital_imports_and_phone_calls(): void
    {
        [$admin, $course] = $this->createAdminAndCourse();
        $enquiries = app(EnquiryService::class);
        $visits = app(InstituteVisitsService::class);

        // 1. Central Team / LeadSquared synced lead -> MUST NOT count as campus visit
        $enquiries->create([
            'name' => 'Central Team Lead',
            'mobile' => '9810001001',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
            'discussion_summary' => 'Synced from Central Team',
            'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'lsq-101',
        ], null, LeadSource::LeadSquared);

        // 2. Website enquiry -> MUST NOT count as campus visit
        $enquiries->create([
            'name' => 'Website Lead',
            'mobile' => '9810001002',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
        ], null, LeadSource::Website);

        // 3. Staff-entered digital lead (Facebook/Google/Instagram) -> MUST NOT count as campus visit
        $digitalEnquiry = $enquiries->create([
            'name' => 'Facebook Lead',
            'mobile' => '9810001003',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
            'discussion_summary' => 'Instagram DM enquiry',
        ], $admin, LeadSource::Instagram);

        // 4. Phone call mirror visit -> MUST NOT count as campus visit
        Visit::query()->create([
            'student_id' => $digitalEnquiry->student_id,
            'enquiry_id' => $digitalEnquiry->id,
            'visit_date' => now()->toDateString(),
            'staff_user_id' => $admin->id,
            'discussion_summary' => 'Called lead on phone',
            'remarks' => 'Outgoing call',
            'status' => VisitStatus::Interested,
        ]);

        // 5. WhatsApp click ad / inchat form lead -> MUST NOT count as campus visit
        Visit::query()->create([
            'student_id' => $digitalEnquiry->student_id,
            'enquiry_id' => $digitalEnquiry->id,
            'visit_date' => now()->toDateString(),
            'staff_user_id' => null,
            'discussion_summary' => 'WhatsApp ad lead',
            'remarks' => 'whatsapp_ad:wamid123',
            'status' => VisitStatus::FollowUpRequired,
            'campus_purpose' => CampusVisitPurpose::General,
        ]);

        // Zero real campus visits so far!
        $today = Carbon::today();
        $statsBefore = $visits->stats($today, $today);
        $this->assertSame(0, $statsBefore['total_visits']);

        // 6. Now add 1 real Walk-in enquiry + 1 manually added visit -> MUST count = 2
        $walkIn = $enquiries->create([
            'name' => 'Real Walk-In Visitor',
            'mobile' => '9810001004',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
            'discussion_summary' => 'Walked into reception',
        ], $admin, LeadSource::WalkIn);

        app(VisitService::class)->add(
            Student::query()->findOrFail($digitalEnquiry->student_id),
            $digitalEnquiry,
            [
                'visit_date' => now()->toDateString(),
                'discussion_summary' => 'Came to campus for counselling',
                'status' => VisitStatus::Interested->value,
            ],
            $admin,
        );

        $statsAfter = $visits->stats($today, $today);
        $this->assertSame(2, $statsAfter['total_visits']);
        $this->assertSame(2, $statsAfter['unique_students']);
        $this->assertSame(2, $statsAfter['first_time_visitors']);
    }

    public function test_open_pending_call_log_opens_modal_for_enrolled_and_lead_without_resetting_open_form(): void
    {
        [$admin, $course] = $this->createAdminAndCourse();

        $session = AcademicSession::query()->create([
            'name' => '2026-27',
            'code' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);

        $leadEnquiry = app(EnquiryService::class)->create([
            'name' => 'Lead Student',
            'mobile' => '9810002001',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
        ], $admin, LeadSource::WalkIn);

        $enrolledEnquiry = app(EnquiryService::class)->create([
            'name' => 'Enrolled Student',
            'mobile' => '9810002002',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
        ], $admin, LeadSource::WalkIn);

        $enrolledStudent = Student::query()->findOrFail($enrolledEnquiry->student_id);
        $enrolledStudent->update(['status' => StudentStatus::Enrolled]);

        $admission = Admission::query()->create([
            'student_id' => $enrolledStudent->id,
            'enquiry_id' => $enrolledEnquiry->id,
            'admission_number' => 'ADM-CALL-2',
            'course_fee' => 50000,
            'discount_amount' => 0,
            'status' => AdmissionStatus::Approved->value,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);

        Enrollment::query()->create([
            'student_id' => $enrolledStudent->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'academic_session_id' => $session->id,
            'enrollment_number' => 'ROLL-CALL-2',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled->value,
            'is_active' => true,
        ]);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $leadStudent = Student::query()->findOrFail($leadEnquiry->student_id);

        // Lead profile opens modal via pending call event, and a duplicate focus event does not wipe typed notes
        Livewire::test(StudentProfilePage::class, ['record' => $leadStudent])
            ->dispatch('open-pending-call-log', studentId: (int) $leadStudent->id, durationMinutes: 1, durationSeconds: 20)
            ->assertSet('showLogCallModal', true)
            ->assertSet('logCallContext', 'lead')
            ->assertSee('Log call result')
            ->set('logCallForm.call_notes', 'Spoke with parent about fee plan')
            ->dispatch('open-pending-call-log', studentId: (int) $leadStudent->id, durationMinutes: 2, durationSeconds: 5)
            ->assertSet('logCallForm.call_notes', 'Spoke with parent about fee plan');

        // Enrolled student profile opens enrolled service call modal and walks step-by-step to save
        Livewire::test(StudentProfilePage::class, ['record' => $enrolledStudent->fresh(['activeEnrollment'])])
            ->dispatch('open-pending-call-log', studentId: (int) $enrolledStudent->id, durationMinutes: 0, durationSeconds: 45)
            ->assertSet('showLogCallModal', true)
            ->assertSet('logCallContext', 'enrolled')
            ->assertSet('logCallStep', 'direction')
            ->assertSee('Log student call')
            ->assertSee('What type of call was this?')
            ->call('pickCallDirection', 'outgoing')
            ->assertSet('logCallStep', 'connected')
            ->assertSee('Outgoing')
            ->call('pickCallConnected', '1')
            ->assertSet('logCallStep', 'who')
            ->assertSee('Connected')
            ->call('pickWhoAnswered', 'father')
            ->assertSet('logCallStep', 'purpose')
            ->assertSee('Father')
            ->call('pickCallPurpose', 'attendance')
            ->assertSet('logCallStep', 'notes')
            ->assertSee('Attendance')
            // Short note blocks advancing with a clear inline error
            ->set('logCallForm.call_notes', 'short')
            ->call('nextLogCallStep')
            ->assertSet('logCallStep', 'notes')
            ->assertSee('at least 10 characters')
            // Valid note advances to final step, tests 2-tap day + time slot picker, and saves cleanly
            ->set('logCallForm.call_notes', 'Spoke with father about attendance regularity this week.')
            ->call('nextLogCallStep')
            ->assertSet('logCallStep', 'followup')
            ->assertSee('Schedule next follow-up?')
            ->call('pickFollowUpDate', now()->addDay()->toDateString())
            ->call('pickFollowUpTime', '16:00')
            ->assertSet('logCallForm.next_followup_at', now()->addDay()->toDateString().'T16:00')
            ->assertSee('04:00 PM')
            ->call('clearFollowUp')
            ->assertSet('logCallForm.next_followup_at', null)
            ->call('submitLogCall')
            ->assertSet('showLogCallModal', false);

        $this->assertDatabaseHas('student_calls', [
            'student_id' => $enrolledStudent->id,
            'who_answered' => 'father',
            'call_notes' => 'Spoke with father about attendance regularity this week.',
        ]);
    }
}

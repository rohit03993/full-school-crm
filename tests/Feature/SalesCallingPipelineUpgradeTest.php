<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\CallStatus;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LeadSource;
use App\Enums\ProfilePhase;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\StudentProfilePage;
use App\Filament\Resources\Admissions\AdmissionResource;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Services\CallLogService;
use App\Services\CallQueueService;
use App\Services\EnquiryService;
use App\Services\LeadAssignmentService;
use App\Services\LeadTimelineService;
use App\Support\CrmBackLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesCallingPipelineUpgradeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        Role::query()->firstOrCreate(['name' => RoleName::Staff->value, 'guard_name' => 'web']);
    }

    public function test_visits_tab_excludes_phone_calls_and_central_team_sync_notes(): void
    {
        $admin = $this->createAdmin();
        $course = $this->createCourse();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Khushbu Sharma',
            'mobile' => '9876500111',
            'course_id' => $course->id,
            'discussion_summary' => 'Synced from Central Team.',
            'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'prospect-1',
        ], null, LeadSource::LeadSquared);

        $student = $enquiry->student;

        app(CallLogService::class)->log($student, $admin, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::FollowUpRequired->value,
            'call_notes' => 'Father asked for details on NEET batch.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        // Zero physical visits recorded — campusVisitsForStudent must be empty!
        $campusVisits = app(LeadTimelineService::class)->campusVisitsForStudent($student->fresh());
        $this->assertCount(0, $campusVisits);

        // Now add one real physical campus visit
        Visit::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry->id,
            'visit_date' => now()->toDateString(),
            'staff_user_id' => $admin->id,
            'discussion_summary' => 'Parent visited campus desk and met counsellor.',
            'status' => VisitStatus::Interested,
        ]);

        $campusVisitsAfter = app(LeadTimelineService::class)->campusVisitsForStudent($student->fresh());
        $this->assertCount(1, $campusVisitsAfter);
        $this->assertSame('Visit #1', $campusVisitsAfter->first()['label']);
        $this->assertStringContainsString('Parent visited campus desk', $campusVisitsAfter->first()['summary']);
    }

    public function test_back_link_routes_leads_to_all_leads_and_enrolled_students_to_all_students(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);

        $leadStudent = Student::query()->create([
            'name' => 'Lead Student',
            'mobile' => '9876500222',
            'status' => StudentStatus::Enquiry,
        ]);

        $leadBack = CrmBackLink::forStudentProfile($leadStudent, ProfilePhase::Lead);
        $this->assertNotNull($leadBack);
        $this->assertSame(EnquiryResource::getUrl('index'), $leadBack['url']);

        $admissionBack = CrmBackLink::forStudentProfile($leadStudent, ProfilePhase::Admission);
        $this->assertNotNull($admissionBack);
        $this->assertSame(AdmissionResource::getUrl('index'), $admissionBack['url']);

        $enrolledStudent = Student::query()->create([
            'name' => 'Enrolled Student',
            'mobile' => '9876500223',
            'status' => StudentStatus::Enrolled,
        ]);

        $enrolledBack = CrmBackLink::forStudentProfile($enrolledStudent, ProfilePhase::Enrolled);
        $this->assertNotNull($enrolledBack);
        $this->assertSame(StudentResource::getUrl('index'), $enrolledBack['url']);
    }

    public function test_non_walkin_leads_default_to_not_called_and_walkin_defaults_to_interested(): void
    {
        $staff = $this->createStaff();
        $course = $this->createCourse();

        $websiteEnquiry = app(EnquiryService::class)->create([
            'name' => 'Website Lead',
            'mobile' => '9876500331',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $this->assertSame(VisitStatus::NotCalled, $websiteEnquiry->latest_visit_status);

        $centralTeamEnquiry = app(EnquiryService::class)->create([
            'name' => 'Central Team Lead',
            'mobile' => '9876500332',
            'course_id' => $course->id,
        ], null, LeadSource::LeadSquared);

        $this->assertSame(VisitStatus::NotCalled, $centralTeamEnquiry->latest_visit_status);

        $walkInEnquiry = app(EnquiryService::class)->create([
            'name' => 'Walk-in Lead',
            'mobile' => '9876500333',
            'course_id' => $course->id,
        ], $staff, LeadSource::WalkIn);

        $this->assertSame(VisitStatus::Interested, $walkInEnquiry->latest_visit_status);
    }

    public function test_backfill_migration_updates_only_uncalled_non_walkin_leads(): void
    {
        $staff = $this->createStaff();
        $course = $this->createCourse();

        // Untouched Central Team lead previously saved as "interested"
        $untouched = app(EnquiryService::class)->create([
            'name' => 'Untouched Lead',
            'mobile' => '9876500441',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
            'remarks' => Visit::LEADSQUARED_SYNC_REMARKS_PREFIX.'old-1',
        ], null, LeadSource::LeadSquared);

        // Already-called lead marked "interested" — MUST remain "interested"
        $called = app(EnquiryService::class)->create([
            'name' => 'Called Lead',
            'mobile' => '9876500442',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
        ], null, LeadSource::LeadSquared);

        app(CallLogService::class)->log($called->student, $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Interested->value,
            'call_notes' => 'Father confirmed genuine interest in JEE batch.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        // Walk-in lead — MUST remain "interested"
        $walkIn = app(EnquiryService::class)->create([
            'name' => 'Walk-in Visitor',
            'mobile' => '9876500443',
            'course_id' => $course->id,
            'visit_status' => VisitStatus::Interested->value,
        ], $staff, LeadSource::WalkIn);

        $migration = require database_path('migrations/2026_12_21_150000_backfill_uncalled_leads_status.php');
        $migration->up();

        $this->assertSame(VisitStatus::NotCalled, $untouched->fresh()->latest_visit_status);
        $this->assertSame(VisitStatus::Interested, $called->fresh()->latest_visit_status);
        $this->assertSame(VisitStatus::Interested, $walkIn->fresh()->latest_visit_status);
    }

    public function test_same_day_callback_moves_from_scheduled_to_due_when_time_arrives(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 11, 0, 0));

        try {
            $staff = $this->createStaff();
            $course = $this->createCourse();

            $enquiry = app(EnquiryService::class)->create([
                'name' => 'Same Day Callback Lead',
                'mobile' => '9876500551',
                'course_id' => $course->id,
            ], null, LeadSource::Website);

            app(LeadAssignmentService::class)->assignForCalling($enquiry, $staff, $staff);

            $student = $enquiry->student->fresh();
            $queue = app(CallQueueService::class);

            // Parent says "Busy right now, call me at 2:00 PM today"
            app(CallLogService::class)->log($student, $staff, [
                'call_connected' => false,
                'call_status' => CallStatus::Busy->value,
                'next_followup_at' => Carbon::create(2026, 12, 21, 14, 0, 0)->format('Y-m-d H:i:s'),
            ]);

            // At 11:05 AM: NOT in Due queue yet, IS in Scheduled queue!
            Carbon::setTestNow(Carbon::create(2026, 12, 21, 11, 5, 0));
            $this->assertSame(0, $queue->dueQueueCount($staff));
            $this->assertSame(1, $queue->scheduledQueueCount($staff));

            // At 2:05 PM same day: MUST return to Due queue immediately!
            Carbon::setTestNow(Carbon::create(2026, 12, 21, 14, 5, 0));
            $this->assertSame(1, $queue->dueQueueCount($staff));
            $this->assertSame(0, $queue->scheduledQueueCount($staff));
            $this->assertTrue($queue->dueQueue($staff)->contains('id', $student->id));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_closed_lost_leads_move_out_of_open_pipeline_and_reopen_restores_them(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createStaff();
        $course = $this->createCourse();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Unreachable Then Reopened',
            'mobile' => '9876500661',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->assignForCalling($enquiry, $staff, $admin);
        $student = $enquiry->student->fresh();
        $callLog = app(CallLogService::class);
        $queue = app(CallQueueService::class);

        // 5 failed attempts -> Unreachable + Closed/Lost
        foreach (['no_answer', 'busy', 'switched_off', 'not_reachable', 'no_answer'] as $status) {
            $callLog->log($student->fresh(), $staff, [
                'call_connected' => false,
                'call_status' => $status,
            ]);
        }

        $this->assertSame(VisitStatus::Unreachable, $enquiry->fresh()->latest_visit_status);
        $this->assertSame(0, Enquiry::query()->openPipelineLeads()->whereKey($enquiry->id)->count());
        $this->assertSame(1, Enquiry::query()->closedLostLeads()->whereKey($enquiry->id)->count());
        $this->assertSame(0, $queue->dueQueueCount($staff));

        // Admin reopens the lead
        $callLog->reopenLead($student->fresh(), $admin, 'Parent called back on office landline.');

        $student->refresh();
        $enquiry->refresh();

        $this->assertFalse($student->is_call_blocked);
        $this->assertSame(VisitStatus::NotCalled, $enquiry->latest_visit_status);
        $this->assertSame(1, Enquiry::query()->openPipelineLeads()->whereKey($enquiry->id)->count());
        $this->assertSame(0, Enquiry::query()->closedLostLeads()->whereKey($enquiry->id)->count());
        $this->assertSame(0, $callLog->failedAttemptsSinceReopen($student));
        $this->assertSame(1, $queue->dueQueueCount($staff));

        // Can log a fresh missed call without immediately re-blocking (5 fresh attempts!)
        Carbon::setTestNow(now()->addMinute());
        try {
            $callLog->log($student->fresh(), $staff, [
                'call_connected' => false,
                'call_status' => CallStatus::NoAnswer->value,
            ]);
            $this->assertFalse($student->fresh()->is_call_blocked);
            $this->assertSame(1, $callLog->failedAttemptsSinceReopen($student->fresh()));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_visit_scheduled_status_and_wizard_skip_followup_on_dead_leads(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);
        $course = $this->createCourse();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Wizard Test Lead',
            'mobile' => '9876500771',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $student = $enquiry->student;

        // 1) Visit Scheduled keeps followup step and sets suggested follow-up
        $component = Livewire::test(StudentProfilePage::class, ['record' => $student])
            ->call('openLogCallModal')
            ->call('pickCallDirection', 'outgoing')
            ->call('pickCallConnected', '1')
            ->call('pickWhoAnswered', 'father')
            ->call('pickVisitStatus', VisitStatus::VisitScheduled->value);

        $this->assertContains('followup', $component->instance()->logCallSteps());
        $this->assertNotEmpty($component->get('logCallForm.next_followup_at'));

        // 2) Not Interested skips followup step cleanly
        $component->call('pickVisitStatus', VisitStatus::NotInterested->value);
        $this->assertNotContains('followup', $component->instance()->logCallSteps());
        $this->assertNull($component->get('logCallForm.next_followup_at'));

        // 3) Wrong Number skips followup step cleanly
        $component
            ->call('pickCallConnected', '0')
            ->call('pickCallStatus', CallStatus::WrongNumber->value);
        $this->assertNotContains('followup', $component->instance()->logCallSteps());

        // 4) Callable outcomes exclude NotCalled and Unreachable
        $callableValues = array_map(fn (VisitStatus $s): string => $s->value, VisitStatus::callableOutcomes());
        $this->assertContains(VisitStatus::VisitScheduled->value, $callableValues);
        $this->assertNotContains(VisitStatus::NotCalled->value, $callableValues);
        $this->assertNotContains(VisitStatus::Unreachable->value, $callableValues);
    }

    protected function createAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Admin Tester']);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }

    protected function createStaff(): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Telecaller Tester']);
        $user->assignRole(RoleName::Staff->value);

        return $user;
    }

    protected function createCourse(): Course
    {
        return Course::query()->create([
            'name' => 'NEET Target '.uniqid(),
            'code' => 'NEET-'.uniqid(),
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 95000,
            'status' => CourseStatus::Active,
        ]);
    }
}

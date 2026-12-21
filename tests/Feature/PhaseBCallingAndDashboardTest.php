<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\CallStatus;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\CallQueuePage;
use App\Filament\Pages\LeadsCallingDashboardPage;
use App\Filament\Pages\MyLeadsPage;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\Visit;
use App\Services\CallLogService;
use App\Services\EnquiryService;
use App\Services\FollowUpWorklistService;
use App\Services\LeadAssignmentService;
use App\Services\LeadsCallingDashboardService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PhaseBCallingAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        Role::query()->firstOrCreate(['name' => RoleName::Staff->value, 'guard_name' => 'web']);
    }

    public function test_call_queue_one_tap_missed_call_logs_schedules_retry_and_advances(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createStaff('Dialer Priya');
        $course = $this->createCourse();

        $leadA = app(EnquiryService::class)->create([
            'name' => 'First Ring Lead',
            'mobile' => '9876540001',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $leadB = app(EnquiryService::class)->create([
            'name' => 'Second Ring Lead',
            'mobile' => '9876540002',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->distributeRoundRobin([$leadA, $leadB], [$caller], $admin);

        $this->actingAs($caller);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(CallQueuePage::class)
            ->assertOk()
            ->assertSee('First Ring Lead')
            ->assertSee('0/5')
            ->assertSee('No Answer')
            ->call('quickLogMissedCall', CallStatus::Busy->value);

        // Lead A is logged as Busy (+2h retry) and queue auto-advances to Lead B
        $leadA->student->refresh();
        $this->assertSame(1, $leadA->student->total_calls);
        $this->assertSame(CallStatus::Busy, $leadA->student->last_call_status);
        $this->assertNotNull($leadA->student->next_call_followup_at);

        $component->assertSee('Second Ring Lead');
    }

    public function test_leads_calling_dashboard_funnel_channel_roi_visits_booked_and_converted_lists(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createStaff('Counsellor Aman');
        $course = $this->createCourse();

        // Lead 1: Website -> Visit Scheduled
        $visitBookedLead = app(EnquiryService::class)->create([
            'name' => 'Aarav Visit Booked',
            'mobile' => '9876540101',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        // Lead 2: Central Team -> Connected -> Campus Visited -> Converted (Enrolled)
        $convertedLead = app(EnquiryService::class)->create([
            'name' => 'Ananya Converted',
            'mobile' => '9876540102',
            'course_id' => $course->id,
        ], null, LeadSource::LeadSquared);

        // Lead 3: Website -> Not Interested (Closed / Lost)
        $lostLead = app(EnquiryService::class)->create([
            'name' => 'Rohan Not Interested',
            'mobile' => '9876540103',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->distributeRoundRobin(
            [$visitBookedLead, $convertedLead, $lostLead],
            [$caller],
            $admin,
        );

        app(CallLogService::class)->log($visitBookedLead->student->fresh(), $caller, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::VisitScheduled->value,
            'duration_minutes' => 2,
            'duration_seconds' => 15,
            'call_notes' => 'Father confirmed campus visit tomorrow morning.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        app(CallLogService::class)->log($convertedLead->student->fresh(), $caller, [
            'call_connected' => true,
            'who_answered' => 'mother',
            'visit_status' => VisitStatus::AdmissionReady->value,
            'duration_minutes' => 4,
            'duration_seconds' => 0,
            'call_notes' => 'Mother ready to enroll after scholarship discussion.',
            'next_followup_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        Visit::query()->create([
            'student_id' => $convertedLead->student_id,
            'enquiry_id' => $convertedLead->id,
            'visit_date' => now()->toDateString(),
            'staff_user_id' => $admin->id,
            'discussion_summary' => 'Campus visit completed.',
            'status' => VisitStatus::Joined,
        ]);

        $admission = Admission::query()->create([
            'student_id' => $convertedLead->student_id,
            'enquiry_id' => $convertedLead->id,
            'admission_number' => 'ADM-PHB-1',
            'course_fee' => 90000,
            'discount_amount' => 0,
            'net_fee' => 90000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);

        Enrollment::query()->create([
            'student_id' => $convertedLead->student_id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'enrollment_number' => 'ENR-PHB-1',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        $convertedLead->student->update(['status' => StudentStatus::Enrolled]);
        $convertedLead->update(['latest_visit_status' => VisitStatus::Joined]);

        app(CallLogService::class)->log($lostLead->student->fresh(), $caller, [
            'call_connected' => true,
            'who_answered' => 'student',
            'visit_status' => VisitStatus::NotInterested->value,
            'call_notes' => 'Student decided not to join coaching.',
        ]);

        $service = app(LeadsCallingDashboardService::class);
        $range = $service->resolveDateRange('30d');
        $funnel = $service->funnel($range['from'], $range['to']);

        $this->assertSame(3, $funnel['total_leads']);
        $this->assertSame(3, $funnel['contacted']);
        $this->assertSame(3, $funnel['connected']);
        $this->assertSame(1, $funnel['visit_booked']);
        $this->assertSame(1, $funnel['campus_visited']);
        $this->assertSame(1, $funnel['converted']);
        $this->assertSame(1, $funnel['closed_lost']);

        $sources = collect($service->sourceBreakdown($range['from'], $range['to']))->keyBy('source');
        $this->assertSame(2, $sources[LeadSource::Website->value]['leads']);
        $this->assertSame(1, $sources[LeadSource::Website->value]['visit_booked']);
        $this->assertSame(1, $sources[LeadSource::LeadSquared->value]['converted']);
        $this->assertSame(100, $sources[LeadSource::LeadSquared->value]['conversion_rate']);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(LeadsCallingDashboardPage::class)
            ->assertOk()
            ->assertSee('Marketing Channel ROI')
            ->assertSee('Calling Team Leaderboard')
            ->call('setActiveSection', 'visits_booked')
            ->assertSee('Aarav Visit Booked')
            ->assertDontSee('Ananya Converted')
            ->call('setActiveSection', 'converted')
            ->assertSee('Ananya Converted')
            ->assertSee('ENR-PHB-1')
            ->assertDontSee('Rohan Not Interested');
    }

    public function test_sla_aging_detects_stale_leads_and_one_click_reclaim_returns_them_to_unassigned(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createStaff('Busy Caller');
        $course = $this->createCourse();

        // Untouched lead assigned 36 hours ago
        $staleUntouched = app(EnquiryService::class)->create([
            'name' => 'Stale Untouched Lead',
            'mobile' => '9876540201',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        // Fresh lead assigned 2 hours ago (should NOT be reclaimed!)
        $freshLead = app(EnquiryService::class)->create([
            'name' => 'Fresh Recent Lead',
            'mobile' => '9876540202',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->distributeRoundRobin([$staleUntouched, $freshLead], [$caller], $admin);

        $staleUntouched->forceFill(['calling_assigned_at' => now()->subHours(36)])->save();
        $freshLead->forceFill(['calling_assigned_at' => now()->subHours(2)])->save();

        $service = app(LeadsCallingDashboardService::class);
        $sla = $service->slaSummary();

        $this->assertSame(1, $sla['untouched_total']);
        $this->assertSame(0, $sla['overdue_total']);
        $this->assertCount(1, $sla['by_caller']);
        $this->assertSame($caller->id, $sla['by_caller'][0]['user_id']);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(LeadsCallingDashboardPage::class)
            ->assertOk()
            ->assertSee('SLA Alert')
            ->call('reclaimLeads', 'untouched', $caller->id);

        // Stale lead is back to Unassigned, fresh lead remains assigned to caller
        $this->assertNull($staleUntouched->fresh()->calling_assigned_at);
        $this->assertNull($staleUntouched->fresh()->meeting_with_user_id);
        $this->assertNotNull($freshLead->fresh()->calling_assigned_at);
        $this->assertSame($caller->id, $freshLead->fresh()->meeting_with_user_id);
    }

    public function test_calling_desk_polish_jump_to_lead_caller_load_and_followup_sync(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 11, 0, 0));

        try {
            $admin = $this->createAdmin();
            $caller = $this->createStaff('Priya Desk');
            $course = $this->createCourse();

            $lead1 = app(EnquiryService::class)->create([
                'name' => 'Alpha Lead',
                'mobile' => '9876540301',
                'course_id' => $course->id,
            ], null, LeadSource::Website);

            $lead2 = app(EnquiryService::class)->create([
                'name' => 'Beta Jump Target',
                'mobile' => '9876540302',
                'course_id' => $course->id,
            ], null, LeadSource::Website);

            app(LeadAssignmentService::class)->distributeRoundRobin([$lead1, $lead2], [$caller], $admin);

            // 1) Manager caller picker shows live workload
            $loadOptions = LeadAssignmentService::activeStaffOptionsWithLoad();
            $this->assertArrayHasKey($caller->id, $loadOptions);
            $this->assertStringContainsString('2 open · 2 uncalled', $loadOptions[$caller->id]);

            // 2) Telecaller can jump directly to Beta Lead from Up Next & log without tel: lock
            $this->actingAs($caller);
            Filament::setCurrentPanel(Filament::getPanel('admin'));

            Livewire::test(CallQueuePage::class)
                ->assertOk()
                ->assertSee('Log call result')
                ->assertSee('Beta Jump Target')
                ->call('selectQueueLead', $lead2->student_id)
                ->assertSet('currentStudentId', $lead2->student_id);

            // 3) Same-day callback for 5:00 PM today goes to Upcoming (not Due) in FollowUpWorklistService
            app(CallLogService::class)->log($lead1->student->fresh(), $caller, [
                'call_connected' => false,
                'call_status' => CallStatus::Busy->value,
                'next_followup_at' => Carbon::create(2026, 12, 21, 17, 0, 0)->format('Y-m-d H:i:s'),
            ]);

            $worklist = app(FollowUpWorklistService::class);
            Carbon::setTestNow(Carbon::create(2026, 12, 21, 11, 5, 0));
            $this->assertSame(0, $worklist->dueCallFollowUpCount($caller));
            $this->assertSame(1, $worklist->upcomingCallFollowUpsCount($caller));

            // At 5:05 PM same day -> moves into Due
            Carbon::setTestNow(Carbon::create(2026, 12, 21, 17, 5, 0));
            $this->assertSame(1, $worklist->dueCallFollowUpCount($caller));
            $this->assertSame(0, $worklist->upcomingCallFollowUpsCount($caller));

            // 4) My Call List shows Start Call Queue CTA & Attempted (1/5 · Busy) badge
            Livewire::test(MyLeadsPage::class)
                ->assertOk()
                ->assertSee('Start Call Queue')
                ->assertSee('Attempted (1/5 · Busy)');

            // 5) Closed/Lost lead visit follow-up is excluded from Lead Follow-ups
            Visit::query()->create([
                'student_id' => $lead2->student_id,
                'enquiry_id' => $lead2->id,
                'visit_date' => '2026-12-21',
                'staff_user_id' => $caller->id,
                'discussion_summary' => 'Old walk-in follow-up',
                'next_follow_up_date' => '2026-12-21',
                'status' => VisitStatus::FollowUpRequired,
            ]);
            $this->assertSame(1, $worklist->dueLeadVisitsCount($caller));

            app(CallLogService::class)->log($lead2->student->fresh(), $caller, [
                'call_connected' => true,
                'who_answered' => 'father',
                'visit_status' => VisitStatus::NotInterested->value,
                'call_notes' => 'Not interested in joining anymore.',
            ]);
            $this->assertSame(0, $worklist->dueLeadVisitsCount($caller));
        } finally {
            Carbon::setTestNow();
        }
    }

    protected function createAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Marketing Head']);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }

    protected function createStaff(string $name): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => $name]);
        $user->assignRole(RoleName::Staff->value);

        return $user;
    }

    protected function createCourse(): Course
    {
        return Course::query()->create([
            'name' => 'NEET Dropper '.uniqid(),
            'code' => 'NEETD-'.uniqid(),
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 95000,
            'status' => CourseStatus::Active,
        ]);
    }
}

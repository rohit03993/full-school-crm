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
use App\Filament\Pages\CallReportPage;
use App\Models\Admission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\Visit;
use App\Services\CallLogService;
use App\Services\CallReportService;
use App\Services\EnquiryService;
use App\Services\LeadAssignmentService;
use App\Services\MyLeadsService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PhaseACallingOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        Role::query()->firstOrCreate(['name' => RoleName::Staff->value, 'guard_name' => 'web']);
    }

    public function test_round_robin_splits_evenly_respects_cap_and_sends_one_summary_notification_per_caller(): void
    {
        $admin = $this->createAdmin();
        $callerA = $this->createStaff('Anjali');
        $callerB = $this->createStaff('Priya');
        $callerC = $this->createStaff('Rahul');
        $course = $this->createCourse();

        $enquiries = [];
        for ($i = 1; $i <= 10; $i++) {
            $enquiries[] = app(EnquiryService::class)->create([
                'name' => 'Lead '.$i,
                'mobile' => '98765100'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'course_id' => $course->id,
            ], null, LeadSource::Website);
        }

        // Cap at 2 per caller -> 6 assigned (2 each), 4 left unassigned
        $result = app(LeadAssignmentService::class)->distributeRoundRobin(
            $enquiries,
            [$callerA, $callerB, $callerC],
            $admin,
            'Round robin test',
            limitPerStaff: 2,
        );

        $this->assertSame(6, $result['total']);
        $this->assertSame(2, $result['per_staff'][$callerA->id]['count']);
        $this->assertSame(2, $result['per_staff'][$callerB->id]['count']);
        $this->assertSame(2, $result['per_staff'][$callerC->id]['count']);

        // 4 remaining leads stay unassigned
        $remaining = collect($enquiries)->filter(fn ($e): bool => $e->fresh()->calling_assigned_at === null);
        $this->assertCount(4, $remaining);

        // Exactly 1 summary notification per caller (NOT 2 each!)
        foreach ([$callerA, $callerB, $callerC] as $caller) {
            $notifCount = DB::table('notifications')
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $caller->id)
                ->count();
            $this->assertSame(1, $notifCount, "Expected 1 summary notification for {$caller->name}");
        }
    }

    public function test_my_leads_excludes_closed_and_enrolled_from_active_and_surfaces_them_in_closed_filter(): void
    {
        $admin = $this->createAdmin();
        $staff = $this->createStaff('Caller Clean');
        $course = $this->createCourse();

        $openLead = app(EnquiryService::class)->create([
            'name' => 'Active Open Lead',
            'mobile' => '9876520001',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $closedLead = app(EnquiryService::class)->create([
            'name' => 'Closed Not Interested Lead',
            'mobile' => '9876520002',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $enrolledLead = app(EnquiryService::class)->create([
            'name' => 'Converted Student',
            'mobile' => '9876520003',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->distributeRoundRobin(
            [$openLead, $closedLead, $enrolledLead],
            [$staff],
            $admin,
        );

        // Close second lead via call
        app(CallLogService::class)->log($closedLead->student->fresh(), $staff, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::NotInterested->value,
            'call_notes' => 'Parent joined another institute nearby.',
        ]);

        // Enroll third lead
        $admission = Admission::query()->create([
            'student_id' => $enrolledLead->student_id,
            'enquiry_id' => $enrolledLead->id,
            'admission_number' => 'ADM-PH-A-1',
            'course_fee' => 80000,
            'discount_amount' => 0,
            'net_fee' => 80000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);

        Enrollment::query()->create([
            'student_id' => $enrolledLead->student_id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'enrollment_number' => 'ENR-PH-A-1',
            'enrolled_at' => now(),
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
        ]);

        $enrolledLead->student->update(['status' => StudentStatus::Enrolled]);
        MyLeadsService::flushStatsCache($staff->id);

        $myLeads = app(MyLeadsService::class);
        $stats = $myLeads->stats($staff);

        $this->assertSame(1, $stats['total']);
        $this->assertSame(1, $stats['uncalled']);
        $this->assertSame(2, $stats['closed']);

        $activeList = $myLeads->leads($staff, calledFilter: 'all');
        $this->assertCount(1, $activeList);
        $this->assertSame($openLead->id, $activeList->first()->id);

        $closedList = $myLeads->leads($staff, calledFilter: 'closed');
        $this->assertCount(2, $closedList);
        $this->assertTrue($closedList->pluck('id')->contains($closedLead->id));
        $this->assertTrue($closedList->pluck('id')->contains($enrolledLead->id));
    }

    public function test_call_report_tracks_talk_time_speed_to_lead_visits_and_admissions(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 10, 0, 0));

        try {
            $admin = $this->createAdmin();
            $caller = $this->createStaff('Top Telecaller');
            $course = $this->createCourse();

            $enquiry = app(EnquiryService::class)->create([
                'name' => 'Converted Prospect',
                'mobile' => '9876530001',
                'course_id' => $course->id,
            ], null, LeadSource::Website);

            // Assigned at 10:00 AM
            app(LeadAssignmentService::class)->assignForCalling($enquiry, $caller, $admin);

            // Caller dials 20 minutes later at 10:20 AM, talks for 3m 30s (210s), books a campus visit
            Carbon::setTestNow(Carbon::create(2026, 12, 21, 10, 20, 0));
            app(CallLogService::class)->log($enquiry->student->fresh(), $caller, [
                'call_connected' => true,
                'who_answered' => 'father',
                'visit_status' => VisitStatus::VisitScheduled->value,
                'duration_minutes' => 3,
                'duration_seconds' => 30,
                'call_notes' => 'Father booked campus visit for tomorrow afternoon.',
                'next_followup_at' => Carbon::create(2026, 12, 22, 11, 0, 0)->format('Y-m-d H:i:s'),
            ]);

            // Student actually visits campus and enrolls
            Visit::query()->create([
                'student_id' => $enquiry->student_id,
                'enquiry_id' => $enquiry->id,
                'visit_date' => '2026-12-21',
                'staff_user_id' => $admin->id,
                'discussion_summary' => 'Visited campus with father for counselling.',
                'status' => VisitStatus::AdmissionReady,
            ]);

            $admission = Admission::query()->create([
                'student_id' => $enquiry->student_id,
                'enquiry_id' => $enquiry->id,
                'admission_number' => 'ADM-KPI-1',
                'course_fee' => 95000,
                'discount_amount' => 0,
                'net_fee' => 95000,
                'use_installment_plan' => false,
                'status' => AdmissionStatus::Approved,
                'approved_at' => now(),
                'submitted_at' => now(),
            ]);

            Enrollment::query()->create([
                'student_id' => $enquiry->student_id,
                'admission_id' => $admission->id,
                'course_id' => $course->id,
                'enrollment_number' => 'ENR-KPI-1',
                'enrolled_at' => now(),
                'status' => EnrollmentStatus::Enrolled,
                'is_active' => true,
            ]);

            $report = app(CallReportService::class);
            $filters = $report->normalizeFilters([
                'from' => '2026-12-21',
                'to' => '2026-12-21',
            ], $admin);

            $summary = $report->summary($filters, $admin);
            $this->assertSame(210, $summary['talk_seconds']);
            $this->assertSame('3m 30s', $summary['talk_time_label']);
            $this->assertSame(1, $summary['visit_scheduled']);

            $board = $report->callerProductivity($filters, $admin);
            $row = collect($board)->firstWhere('user_id', $caller->id);

            $this->assertNotNull($row);
            $this->assertSame(210, $row['talk_seconds']);
            $this->assertSame('3m 30s', $row['talk_time_label']);
            $this->assertSame('3m 30s', $row['avg_talk_label']);
            $this->assertSame(20, $row['avg_speed_to_lead_minutes']);
            $this->assertSame('20m', $row['speed_to_lead_label']);
            $this->assertSame(1, $row['visit_scheduled']);
            $this->assertSame(1, $row['campus_visits']);
            $this->assertSame(1, $row['admissions']);

            // Verify drilldowns work for all 3 new clickable metrics
            $this->assertSame(1, $report->callerMetricList($caller->id, 'visit_scheduled', $filters, $admin)['total']);
            $this->assertSame(1, $report->callerMetricList($caller->id, 'campus_visits', $filters, $admin)['total']);
            $this->assertSame(1, $report->callerMetricList($caller->id, 'admissions', $filters, $admin)['total']);

            // Verify CallReportPage renders the new KPI columns cleanly
            $this->actingAs($admin);
            Filament::setCurrentPanel(Filament::getPanel('admin'));

            Livewire::test(CallReportPage::class)
                ->assertSuccessful()
                ->assertSee('Talk time')
                ->assertSee('Speed to lead')
                ->assertSee('Visits booked')
                ->assertSee('Admissions')
                ->assertSee('3m 30s')
                ->assertSee('20m');
        } finally {
            Carbon::setTestNow();
        }
    }

    protected function createAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true, 'name' => 'Admin Manager']);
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
            'name' => 'JEE Foundation '.uniqid(),
            'code' => 'JEE-'.uniqid(),
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 90000,
            'status' => CourseStatus::Active,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\AdmissionStatus;
use App\Enums\BatchStatus;
use App\Enums\CallStatus;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\HomeworkAssignmentStatus;
use App\Enums\HomeworkContentType;
use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\StudentStatus;
use App\Enums\VisitStatus;
use App\Filament\Pages\CallReportPage;
use App\Filament\Pages\StudentSearchPage;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\HomeworkAssignment;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\User;
use App\Services\CallLogService;
use App\Services\CallQueueService;
use App\Services\CallReportService;
use App\Services\CrmPermissionSyncService;
use App\Services\EnquiryService;
use App\Services\FollowUpWorklistService;
use App\Services\LeadAssignmentService;
use App\Services\LeadsCallingDashboardService;
use App\Services\MyLeadsService;
use App\Services\SecureDialService;
use App\Services\StudentSearchService;
use App\Support\CrmAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class DeepAuditHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(CrmPermissionSyncService::class)->sync();
    }

    public function test_call_report_drilldown_masks_mobile_in_livewire_state_and_hides_enrolled_profile_links_for_counsellor_only(): void
    {
        $admin = $this->createAdmin();
        $counsellor = $this->createRoleStaff('Masked Caller', [StaffJobRole::Counsellor->value]);
        CrmAccess::setStudentMobileVisibility($counsellor, false);
        $course = $this->createCourse();

        // Lead that later converted into an enrolled student (calling_assigned_at still present)
        $convertedEnquiry = app(EnquiryService::class)->create([
            'name' => 'Converted Student',
            'mobile' => '9876100001',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($convertedEnquiry, $counsellor, $admin);

        // Log a call before conversion
        app(CallLogService::class)->log($convertedEnquiry->student->fresh(), $counsellor, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Interested->value,
            'call_notes' => 'Father interested and will visit tomorrow.',
            'next_followup_at' => now()->addDay()->toDateTimeString(),
        ]);

        // Enroll the student
        $this->enrollExistingLead($admin, $course, $convertedEnquiry->student->fresh(), $convertedEnquiry->id);

        $this->actingAs($counsellor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(CallReportPage::class)
            ->call('openCallerDetail', $counsellor->id, 'admissions');

        $detailRows = $component->get('detailRows');
        $this->assertCount(1, $detailRows);
        $this->assertSame('', $detailRows[0]['mobile'], 'Raw mobile must never be serialized into Livewire detailRows when masked');
        $this->assertSame('', $detailRows[0]['url'], 'Counsellor-only must not receive a 403 profile URL for enrolled admissions');
        $this->assertFalse($detailRows[0]['can_view_profile']);
    }

    public function test_secure_dial_blocks_counsellor_from_dialling_converted_or_closed_assigned_leads(): void
    {
        $admin = $this->createAdmin();
        $counsellor = $this->createRoleStaff('Dial Caller', [StaffJobRole::Counsellor->value]);
        CrmAccess::setStudentMobileVisibility($counsellor, false);
        $course = $this->createCourse();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Soon Enrolled Lead',
            'mobile' => '9876100002',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($enquiry, $counsellor, $admin);

        // Callable while still an active open lead
        $this->assertTrue(CrmAccess::canDialStudent($counsellor, $enquiry->student->fresh()));

        // Convert to enrolled student (calling_assigned_at stays on enquiry)
        $this->enrollExistingLead($admin, $course, $enquiry->student->fresh(), $enquiry->id);

        $this->assertFalse(CrmAccess::canDialStudent($counsellor, $enquiry->student->fresh()));

        $blocked = false;
        try {
            app(SecureDialService::class)->authorizeAndBuildDialPayload($counsellor, $enquiry->student->fresh());
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'SecureDialService must refuse to dial an enrolled student for a Leads-only counsellor');
    }

    public function test_find_student_prevents_counsellor_only_from_overwriting_enrolled_or_other_caller_lead(): void
    {
        $admin = $this->createAdmin();
        $counsellorA = $this->createRoleStaff('Counsellor A', [StaffJobRole::Counsellor->value]);
        $counsellorB = $this->createRoleStaff('Counsellor B', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();

        $otherLead = app(EnquiryService::class)->create([
            'name' => 'Other Caller Lead',
            'mobile' => '9876100003',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($otherLead, $counsellorB, $admin);

        $enrolledEnquiry = app(EnquiryService::class)->create([
            'name' => 'Existing Enrolled',
            'mobile' => '9876100004',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        $this->enrollExistingLead($admin, $course, $enrolledEnquiry->student->fresh(), $enrolledEnquiry->id);

        $searchService = app(StudentSearchService::class);
        $this->assertSame(
            ['type' => 'enrolled', 'assigned_to' => null],
            $searchService->describeHiddenMobileMatch('9876100004', $counsellorA),
        );
        $this->assertSame(
            ['type' => 'other_lead', 'assigned_to' => 'Counsellor B'],
            $searchService->describeHiddenMobileMatch('9876100003', $counsellorA),
        );
        $this->assertNull($searchService->describeHiddenMobileMatch('9876100004', $admin));

        $this->actingAs($counsellorA);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Searching enrolled mobile must NOT open New Walk-In Enquiry form
        Livewire::test(StudentSearchPage::class)
            ->set('search.mobile', '9876100004')
            ->call('performSearch')
            ->assertSet('showEnquiryForm', false);

        // Searching another caller's lead mobile must NOT open New Walk-In Enquiry form
        Livewire::test(StudentSearchPage::class)
            ->set('search.mobile', '9876100003')
            ->call('performSearch')
            ->assertSet('showEnquiryForm', false);

        // Brand-new mobile STILL opens New Walk-In Enquiry form normally
        Livewire::test(StudentSearchPage::class)
            ->set('search.mobile', '9876100099')
            ->call('performSearch')
            ->assertSet('showEnquiryForm', true);
    }

    public function test_homework_download_controller_blocks_counsellor_only(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('homework/sample.pdf', '%PDF-1.4 sample');

        $admin = $this->createAdmin();
        $counsellor = $this->createRoleStaff('Leads Counsellor', [StaffJobRole::Counsellor->value]);
        $coordinator = $this->createRoleStaff('Academic Coord', [StaffJobRole::AcademicCoordinator->value]);
        $course = $this->createCourse();

        $session = AcademicSession::query()->create([
            'name' => '2026-27',
            'code' => '2026-27',
            'starts_on' => '2026-04-01',
            'ends_on' => '2027-03-31',
            'is_current' => true,
        ]);

        $batch = Batch::query()->create([
            'academic_session_id' => $session->id,
            'course_id' => $course->id,
            'name' => 'Class 11 A',
            'status' => BatchStatus::Active,
        ]);

        $homework = HomeworkAssignment::query()->create([
            'batch_id' => $batch->id,
            'created_by_user_id' => $admin->id,
            'title' => 'Physics Sheet 1',
            'description' => 'Complete chapter 1 problems.',
            'homework_date' => today(),
            'content_type' => HomeworkContentType::Pdf,
            'status' => HomeworkAssignmentStatus::Approved,
            'file_path' => 'homework/sample.pdf',
        ]);

        // Counsellor-only gets 403
        $this->actingAs($counsellor)
            ->get(route('admin.homework.download', $homework))
            ->assertForbidden();

        // Academic Coordinator with HomeworkManage gets 200
        $this->actingAs($coordinator)
            ->get(route('admin.homework.download', $homework))
            ->assertOk();
    }

    public function test_fresh_website_or_walkin_enquiry_unblocks_previously_closed_lead(): void
    {
        $admin = $this->createAdmin();
        $counsellor = $this->createRoleStaff('Caller Unblock', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();

        $enquiry = app(EnquiryService::class)->create([
            'name' => 'Returning Parent',
            'mobile' => '9876100005',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($enquiry, $counsellor, $admin);

        // Mark Not Interested -> permanently blocks calling
        app(CallLogService::class)->log($enquiry->student->fresh(), $counsellor, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::NotInterested->value,
            'call_notes' => 'Not interested this month, will decide later.',
        ]);

        $student = $enquiry->student->fresh();
        $this->assertTrue($student->is_call_blocked);

        // Two months later, the parent submits a fresh Website Form enquiry
        $form = \App\Models\WebsiteForm::query()->create([
            'name' => 'Contact Form',
            'slug' => 'contact-reopen-test',
            'status' => \App\Enums\WebsiteFormStatus::Active,
            'name_field' => 'student_name',
            'mobile_field' => 'phone',
        ]);

        app(\App\Services\WebsiteFormIntakeService::class)->accept($form, [
            'student_name' => 'Returning Parent',
            'phone' => '9876100005',
        ]);

        $student->refresh();
        $this->assertFalse($student->is_call_blocked, 'Fresh website form re-inquiry must unblock previously closed lead');
        $this->assertNotNull($student->custom_data['lead_reopened_at'] ?? null);
        $this->assertSame(VisitStatus::NotCalled, $enquiry->fresh()->latest_visit_status);

        // Also verify campus visit added via VisitService::add() unblocks a previously closed lead
        app(CallLogService::class)->log($student->fresh(), $counsellor, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::NotInterested->value,
            'call_notes' => 'Not ready yet, maybe next semester.',
        ]);
        $this->assertTrue($student->fresh()->is_call_blocked);

        app(\App\Services\VisitService::class)->add($student->fresh(), $enquiry->fresh(), [
            'visit_date' => today()->toDateString(),
            'discussion_summary' => 'Walked into campus and wants to join next batch.',
            'status' => VisitStatus::Interested->value,
        ], $admin);

        $this->assertFalse($student->fresh()->is_call_blocked, 'Adding an active campus visit must unblock previously closed lead');
    }

    public function test_joined_lead_is_excluded_from_active_tabs_and_reassigned_closed_lead_reopens(): void
    {
        $admin = $this->createAdmin();
        $callerA = $this->createRoleStaff('Caller A', [StaffJobRole::Counsellor->value]);
        $callerB = $this->createRoleStaff('Caller B', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();

        // 1. Joined lead must ONLY appear in Closed/Converted, NEVER in Active or Call Queue
        $joinedEnquiry = app(EnquiryService::class)->create([
            'name' => 'Joined Before Approval',
            'mobile' => '9876100006',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($joinedEnquiry, $callerA, $admin);

        app(CallLogService::class)->log($joinedEnquiry->student->fresh(), $callerA, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Joined->value,
            'call_notes' => 'Parent confirmed joining and fee payment today.',
        ]);

        $myLeads = app(MyLeadsService::class);
        $this->assertSame(0, $myLeads->countBaseQuery($callerA)->count(), 'Joined lead must NOT stay in Active leads');
        $this->assertSame(1, $myLeads->closedCountBaseQuery($callerA)->count(), 'Joined lead must appear in Closed / Converted');
        $this->assertSame(0, app(CallQueueService::class)->dueQueueCount($callerA));
        $this->assertSame(0, app(FollowUpWorklistService::class)->dueCallFollowUpCount($callerA));

        // 2. Reassigning a Closed / Lost lead to Caller B auto-reopens it so Caller B sees it in Call Queue
        $lostEnquiry = app(EnquiryService::class)->create([
            'name' => 'Reassigned Lost Lead',
            'mobile' => '9876100007',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($lostEnquiry, $callerA, $admin);

        app(CallLogService::class)->log($lostEnquiry->student->fresh(), $callerA, [
            'call_connected' => true,
            'who_answered' => 'student',
            'visit_status' => VisitStatus::NotInterested->value,
            'call_notes' => 'Not interested right now due to school exams.',
        ]);

        $this->assertTrue($lostEnquiry->student->fresh()->is_call_blocked);

        app(LeadAssignmentService::class)->assignForCalling(
            $lostEnquiry->fresh(),
            $callerB,
            $admin,
            'Try again after exams with scholarship offer',
        );

        $this->assertFalse($lostEnquiry->student->fresh()->is_call_blocked);
        $this->assertSame(1, app(CallQueueService::class)->dueQueueCount($callerB));
    }

    public function test_leads_calling_dashboard_grouped_source_breakdown_and_waiting_drilldown_sync(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createRoleStaff('Sync Caller', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();

        $webLead = app(EnquiryService::class)->create([
            'name' => 'Web Prospect',
            'mobile' => '9876100008',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        $walkinLead = app(EnquiryService::class)->create([
            'name' => 'Walkin Prospect',
            'mobile' => '9876100009',
            'course_id' => $course->id,
        ], $admin, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($webLead, $caller, $admin);

        // Simulate same-day callback that is already due (called 2h ago, callback scheduled 1h ago)
        $student = $webLead->student->fresh();
        $student->forceFill([
            'total_calls' => 1,
            'last_call_at' => now()->subHours(2),
            'next_call_followup_at' => now()->subHour(),
        ])->save();

        // Both callerProductivity('waiting') and callerMetricList('waiting') must agree = 1
        $report = app(CallReportService::class);
        $filters = $report->normalizeFilters([], $admin);
        $productivity = collect($report->callerProductivity($filters, $admin))->firstWhere('user_id', $caller->id);
        $drilldown = $report->callerMetricList($caller->id, 'waiting', $filters, $admin);

        $this->assertSame(1, $productivity['waiting']);
        $this->assertSame(1, $drilldown['total']);

        // Grouped sourceBreakdown must return both Website and Walk-in accurately
        $dashboard = app(LeadsCallingDashboardService::class);
        $sources = collect($dashboard->sourceBreakdown(null, null))->keyBy('source');

        $this->assertSame(1, $sources[LeadSource::Website->value]['leads'] ?? 0);
        $this->assertSame(1, $sources[LeadSource::WalkIn->value]['leads'] ?? 0);
        $this->assertSame(1, $sources[LeadSource::WalkIn->value]['campus_visited'] ?? 0);
        $this->assertSame(0, $sources[LeadSource::Website->value]['campus_visited'] ?? 0);
    }

    public function test_all_leads_assigned_tab_and_report_service_mobile_masking(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createRoleStaff('Caller Radha', [StaffJobRole::Counsellor->value]);
        $callerTwo = $this->createRoleStaff('Caller Shaina', [StaffJobRole::Counsellor->value]);
        $accountant = $this->createRoleStaff('Masked Accountant', [StaffJobRole::Accountant->value]);
        CrmAccess::setStudentMobileVisibility($accountant, false);
        $course = $this->createCourse();

        $unassignedLead = app(EnquiryService::class)->create([
            'name' => 'Unassigned Lead One',
            'mobile' => '9876100021',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        $assignedLead = app(EnquiryService::class)->create([
            'name' => 'Assigned Lead Parul',
            'mobile' => '9876100022',
            'course_id' => $course->id,
        ], $admin, LeadSource::WalkIn);

        $assignedLeadTwo = app(EnquiryService::class)->create([
            'name' => 'Assigned Lead Nitesh',
            'mobile' => '9876100023',
            'course_id' => $course->id,
        ], $admin, LeadSource::WalkIn);

        app(LeadAssignmentService::class)->assignForCalling($assignedLead, $caller, $admin);
        app(LeadAssignmentService::class)->assignForCalling($assignedLeadTwo, $callerTwo, $admin);

        \App\Filament\Resources\Enquiries\Pages\ListEnquiries::flushTabCountsCache();

        // Assigned tab shows ONLY assigned leads, renders 1-click telecaller pills, and filters cleanly on click
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(\App\Filament\Resources\Enquiries\Pages\ListEnquiries::class)
            ->assertOk()
            ->assertSee('View Assigned')
            ->set('activeTab', 'assigned')
            ->assertSee('All Callers')
            ->assertSee('Caller Radha')
            ->assertSee('Caller Shaina')
            ->assertSee('Assigned Lead Parul')
            ->assertSee('Assigned Lead Nitesh')
            ->assertDontSee('Unassigned Lead One')
            ->assertActionHidden('assignFilteredForCalling')
            ->call('selectAssignedCaller', $caller->id)
            ->assertSee('Assigned Lead Parul')
            ->assertDontSee('Assigned Lead Nitesh')
            ->call('selectAssignedCaller', null)
            ->assertSee('Assigned Lead Parul')
            ->assertSee('Assigned Lead Nitesh');

        // Unassigned tab shows ONLY unassigned leads (and clears caller filter automatically)
        Livewire::test(\App\Filament\Resources\Enquiries\Pages\ListEnquiries::class)
            ->set('activeTab', 'assigned')
            ->call('selectAssignedCaller', $caller->id)
            ->set('activeTab', 'unassigned')
            ->assertSee('Unassigned Lead One')
            ->assertDontSee('Assigned Lead Parul');

        // ReportService masks mobile numbers for staff with can_view_student_mobile = OFF
        $this->actingAs($accountant);
        $maskedReport = app(\App\Services\ReportService::class)->generate(\App\Enums\ReportType::Enquiries, [
            'date_from' => today()->toDateString(),
            'date_to' => today()->toDateString(),
        ]);
        $mobilesMasked = array_column($maskedReport['rows'], 3);
        $this->assertNotEmpty($mobilesMasked);
        $this->assertSame(['Hidden'], array_values(array_unique($mobilesMasked)));

        // Super Admin still receives full mobile numbers in reports
        $this->actingAs($admin);
        $adminReport = app(\App\Services\ReportService::class)->generate(\App\Enums\ReportType::Enquiries, [
            'date_from' => today()->toDateString(),
            'date_to' => today()->toDateString(),
        ]);
        $mobilesAdmin = array_column($adminReport['rows'], 3);
        $this->assertContains('9876100021', $mobilesAdmin);
        $this->assertContains('9876100022', $mobilesAdmin);
    }

    public function test_leads_calling_leaderboard_and_call_report_exclude_enrolled_student_academic_callers(): void
    {
        $admin = $this->createAdmin();
        $leadCaller = $this->createRoleStaff('Lead Caller Radha', [StaffJobRole::Counsellor->value]);
        $academicCaller = $this->createRoleStaff('Academic Khushi', [StaffJobRole::AcademicCoordinator->value]);
        $course = $this->createCourse();

        // Lead called by Radha
        $leadEnquiry = app(EnquiryService::class)->create([
            'name' => 'Prospect Student',
            'mobile' => '9876100051',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($leadEnquiry, $leadCaller, $admin);
        app(CallLogService::class)->log($leadEnquiry->student->fresh(), $leadCaller, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::Interested->value,
            'call_notes' => 'Discussed batch timings and syllabus.',
            'next_followup_at' => now()->addDay()->toDateTimeString(),
        ]);

        // Enrolled student called by Academic Khushi (attendance service call)
        $enrolledEnquiry = app(EnquiryService::class)->create([
            'name' => 'Existing Enrolled Kid',
            'mobile' => '9876100052',
            'course_id' => $course->id,
        ], $admin, LeadSource::WalkIn);
        $this->enrollExistingLead($admin, $course, $enrolledEnquiry->student->fresh(), $enrolledEnquiry->id);

        app(CallLogService::class)->logForEnrolledStudent($enrolledEnquiry->student->fresh(['activeEnrollment']), $academicCaller, [
            'call_connected' => true,
            'who_answered' => 'mother',
            'call_purpose' => \App\Enums\EnrolledCallPurpose::Attendance->value,
            'call_notes' => 'Checked absence for morning physics class.',
        ]);

        // 1. Leads & Calling Command Center must ONLY show Lead Caller Radha, NEVER Academic Khushi
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(\App\Filament\Pages\LeadsCallingDashboardPage::class)
            ->assertOk()
            ->assertSee('Lead Caller Radha')
            ->assertDontSee('Academic Khushi');

        // 2. Call Report defaults to Lead Calls Only -> shows Radha, hides Khushi; switching to Enrolled shows Khushi
        Livewire::test(CallReportPage::class)
            ->assertOk()
            ->assertSet('callScope', 'leads')
            ->assertSee('Lead Caller Radha')
            ->assertDontSee('Academic Khushi')
            ->call('setCallScope', 'enrolled')
            ->assertSee('Academic Khushi')
            ->assertDontSee('Lead Caller Radha');
    }

    public function test_calling_desk_six_operational_fixes_work_end_to_end(): void
    {
        $admin = $this->createAdmin();
        $caller = $this->createRoleStaff('Power Caller', [StaffJobRole::Counsellor->value]);
        $course = $this->createCourse();

        // Freeze time to 14:30 today so we deterministically test Today follow-up picker & evening clamping
        $this->travelTo(today()->setTime(14, 30));

        $lead1 = app(EnquiryService::class)->create([
            'name' => 'Lead One Overdue',
            'mobile' => '9876100061',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        $lead2 = app(EnquiryService::class)->create([
            'name' => 'Lead Two Fresh',
            'mobile' => '9876100062',
            'course_id' => $course->id,
        ], null, LeadSource::Website);

        app(LeadAssignmentService::class)->assignForCalling($lead1, $caller, $admin);
        app(LeadAssignmentService::class)->assignForCalling($lead2, $caller, $admin);

        // Make lead1 strictly overdue (< today) while lead2 is uncalled (due now, not overdue)
        $lead1->student->forceFill([
            'total_calls' => 1,
            'last_call_at' => now()->subDays(2),
            'next_call_followup_at' => now()->subDay(),
        ])->save();

        // Enrolled call by same user must NOT count in Lead Call Queue todayStats
        $enrolledEnq = app(EnquiryService::class)->create([
            'name' => 'Enrolled Kid Excluded',
            'mobile' => '9876100063',
            'course_id' => $course->id,
        ], $admin, LeadSource::WalkIn);
        $this->enrollExistingLead($admin, $course, $enrolledEnq->student->fresh(), $enrolledEnq->id);
        app(CallLogService::class)->logForEnrolledStudent($enrolledEnq->student->fresh(['activeEnrollment']), $caller, [
            'call_connected' => true,
            'who_answered' => 'father',
            'call_purpose' => \App\Enums\EnrolledCallPurpose::FeeQuery->value,
            'call_notes' => 'Enrolled fee reminder call today.',
        ]);

        // 5. todayStats separates overdue_count (1) from queue_count (2) and excludes enrolled calls (calls_today = 0)
        $stats = app(CallQueueService::class)->todayStats($caller);
        $this->assertSame(0, $stats['calls_today']);
        $this->assertSame(2, $stats['queue_count']);
        $this->assertSame(1, $stats['overdue_count']);

        // 1. skipLead cycles cleanly and wraps back to first lead instead of showing empty queue
        $this->actingAs($caller);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $queueComponent = Livewire::test(\App\Filament\Pages\CallQueuePage::class)
            ->assertOk();
        $firstId = $queueComponent->get('currentStudentId');
        $this->assertNotNull($firstId);

        $queueComponent->call('skipLead');
        $secondId = $queueComponent->get('currentStudentId');
        $this->assertNotSame($firstId, $secondId);

        // Wrapping past the last lead returns to the first lead (never clears to null while leads remain)
        $queueComponent->call('skipLead');
        $this->assertSame($firstId, $queueComponent->get('currentStudentId'));

        // 3. Picking Today after pre-filled 10:00 AM at 14:30 shifts automatically to a future time (> now)
        $queueComponent
            ->call('openLogCallModal')
            ->set('logCallForm.next_followup_at', now()->addDay()->format('Y-m-d').'T10:00')
            ->call('pickFollowUpDate', now()->toDateString());
        $picked = \Illuminate\Support\Carbon::parse((string) $queueComponent->get('logCallForm.next_followup_at'));
        $this->assertTrue($picked->isFuture(), 'Picking Today at 14:30 must never keep a past 10:00 AM slot');

        // 6. 1-tap Wrong Number closes lead cleanly to NotInterested + is_call_blocked and advances queue
        $targetWrongId = (int) $queueComponent->get('currentStudentId');
        $queueComponent->call('quickLogMissedCall', CallStatus::WrongNumber->value);
        $wrongStudent = Student::query()->findOrFail($targetWrongId);
        $this->assertTrue($wrongStudent->is_call_blocked);
        $this->assertSame(VisitStatus::NotInterested, $wrongStudent->enquiries()->latest()->first()?->latest_visit_status);

        // 2. PostCallWhatsAppService skips auto-WhatsApp when outcome is NotInterested
        \App\Models\Setting::setValue('whatsapp.postcall_autosend_enabled', '1');
        $notIntLead = app(EnquiryService::class)->create([
            'name' => 'Not Interested Parent',
            'mobile' => '9876100064',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($notIntLead, $caller, $admin);
        $closedCall = app(CallLogService::class)->log($notIntLead->student->fresh(), $caller, [
            'call_connected' => true,
            'who_answered' => 'father',
            'visit_status' => VisitStatus::NotInterested->value,
            'call_notes' => 'Father clearly said not interested this year.',
        ]);
        $this->assertSame(\App\Enums\WhatsAppAutoStatus::Skipped, $closedCall->fresh()->whatsapp_auto_status);
        $this->assertSame(0, \App\Models\WhatsAppCampaign::query()->count());

        // 4. Busy (+2h) at 19:15 clamps to 09:00 next morning instead of 21:15
        $this->travelTo(today()->setTime(19, 15));
        $eveningLead = app(EnquiryService::class)->create([
            'name' => 'Evening Busy Lead',
            'mobile' => '9876100065',
            'course_id' => $course->id,
        ], null, LeadSource::Website);
        app(LeadAssignmentService::class)->assignForCalling($eveningLead, $caller, $admin);
        $busyCall = app(CallLogService::class)->log($eveningLead->student->fresh(), $caller, [
            'call_connected' => false,
            'call_status' => CallStatus::Busy->value,
        ]);
        $this->assertSame(today()->addDay()->setTime(9, 0)->format('Y-m-d H:i'), $busyCall->next_followup_at?->format('Y-m-d H:i'));

        $this->travelBack();
    }

    protected function createAdmin(): User
    {
        $user = User::factory()->create(['name' => 'Admin User', 'is_active' => true]);
        $user->assignRole(RoleName::SuperAdmin->value);

        return $user;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function createRoleStaff(string $name, array $roles): User
    {
        $user = User::factory()->create(['name' => $name, 'is_active' => true]);
        $user->syncRoles($roles);

        return $user;
    }

    protected function createCourse(): Course
    {
        return Course::query()->create([
            'name' => 'JEE Foundation '.uniqid(),
            'code' => 'AUD-'.uniqid(),
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 50000,
            'status' => CourseStatus::Active,
        ]);
    }

    protected function enrollExistingLead(User $admin, Course $course, Student $student, int $enquiryId): void
    {
        $admission = Admission::query()->create([
            'admission_number' => 'ADM-AUD-'.$student->id.'-'.random_int(100, 999),
            'student_id' => $student->id,
            'enquiry_id' => $enquiryId,
            'course_fee' => 50000,
            'discount_amount' => 0,
            'net_fee' => 50000,
            'use_installment_plan' => false,
            'status' => AdmissionStatus::Approved,
            'approved_by_user_id' => $admin->id,
            'approved_at' => now(),
            'submitted_at' => now(),
        ]);

        Enrollment::query()->create([
            'enrollment_number' => 'ENR-AUD-'.$student->id.'-'.random_int(100, 999),
            'student_id' => $student->id,
            'admission_id' => $admission->id,
            'course_id' => $course->id,
            'status' => EnrollmentStatus::Enrolled,
            'is_active' => true,
            'enrolled_at' => now(),
        ]);

        $student->update(['status' => StudentStatus::Enrolled]);
    }
}

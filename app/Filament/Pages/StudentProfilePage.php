<?php

namespace App\Filament\Pages;

use App\Enums\CallStatus;
use App\Enums\BatchStatus;
use App\Enums\CampusVisitPurpose;
use App\Enums\CertificateType;
use App\Enums\LeadSource;
use App\Models\ActivityAttendance;
use App\Models\ActivityType;
use App\Enums\CrmPermission;
use App\Enums\DocumentType;
use App\Enums\FeeMiscChargeAdjustmentType;
use App\Enums\InactiveReason;
use App\Enums\LicenseFeature;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Enums\OccasionWishType;
use App\Enums\WhatsAppMessageSource;
use App\Services\OccasionWishService;
use App\Services\SectionCoursePlanService;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use App\Support\StudentExamMarksMatrix;
use App\Support\WhatsAppSendUi;
use App\Support\CrmPagination;
use App\Models\Attendance;
use App\Models\Batch;
use App\Filament\Concerns\HandlesCloseMeetingModal;
use App\Filament\Concerns\HandlesLogCallModal;
use App\Filament\Forms\AdjustFeeStructureFormSchema;
use App\Filament\Forms\AdmissionFeePlanFormSchema;
use App\Filament\Forms\AddPaymentFormSchema;
use App\Filament\Forms\ConvertToAdmissionFormSchema;
use App\Filament\Forms\EnquiryFormSchema;
use App\Filament\Forms\StudentProfileFormSchema;
use App\Models\Admission;
use App\Models\CallRecording;
use App\Models\Document;
use App\Models\Enquiry;
use App\Models\FeeMiscChargeAdjustmentRequest;
use App\Models\FeePenalty;
use App\Models\Payment;
use App\Models\PaymentCancellationRequest;
use App\Models\Student;
use App\Models\StudentCall;
use App\Models\StudentCase;
use App\Models\StudentCertificate;
use App\Models\StudentConductRecord;
use App\Models\ParentFeeNotice;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Services\ActivityAttendanceService;
use App\Services\AdmissionFeePlanService;
use App\Services\AdmissionService;
use App\Services\AttendanceService;
use App\Services\ReportPdfService;
use App\Services\ReportService;
use App\Enums\ReportType;
use App\Services\BatchService;
use App\Services\BatchStaffAssignmentService;
use App\Services\CallIntelligence\CallIntelligenceClient;
use App\Services\CallLogService;
use App\Services\ConvertToAdmissionPresenter;
use App\Services\CourseFeeSyncService;
use App\Services\DocumentService;
use App\Services\EnquiryService;
use App\Services\EnrollmentPlacementService;
use App\Services\EnrollmentRollNumberService;
use App\Services\FeeDiscountHistoryService;
use App\Services\FeeInstallmentService;
use App\Services\FeeMiscChargeAdjustmentService;
use App\Services\FeeMiscChargeService;
use App\Services\FeeStructureService;
use App\Services\HomeworkCheckService;
use App\Services\HomeworkSubmissionService;
use App\Services\IdCardService;
use App\Services\LeadAssignmentService;
use App\Services\PaymentService;
use App\Services\PaymentCancellationService;
use App\Services\PenaltyCalculationService;
use App\Services\ReceiptService;
use App\Services\StorageCleanupService;
use App\Services\StudentCaseService;
use App\Services\ActivityMarksWhatsAppService;
use App\Services\StudentExamMarksWriter;
use App\Services\CertificateService;
use App\Services\StudentConductService;
use App\Services\StudentDropService;
use App\Support\ConductTypeOptions;
use App\Services\StudentCounterService;
use App\Services\StudentProfileDeleteService;
use App\Services\StudentMobileService;
use App\Services\StudentUpdateService;
use App\Services\MetaWhatsAppInboxService;
use App\Services\WhatsAppCampusVisitFlowService;
use App\Services\WhatsAppInchatFormService;
use App\Services\StudentWhatsAppThreadService;
use App\Services\ParentFeeNoticeService;
use App\Services\WhatsAppProviderResolver;
use App\Support\StudentWhatsAppThreadItem;
use App\Support\StudentWhatsAppTemplateComposer;
use App\Services\FaceVerify\FaceVerifyClient;
use App\Services\VisitMeetingAssignmentService;
use App\Services\MetaWhatsAppMediaService;
use App\Services\WhatsAppCampaignService;
use App\Services\FeeReminderWhatsAppService;
use App\Services\WhatsAppTemplateCatalog;
use App\Support\FeePlanCalculator;
use App\Support\FeePlanSubmissionGuard;
use App\Support\CrmHint;
use App\Support\InstituteProfile;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class StudentProfilePage extends Page
{
    use HandlesCloseMeetingModal;
    use HandlesLogCallModal;
    use WithFileUploads;

    protected static ?string $slug = 'students/{record}';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return CrmAccess::can(Auth::user(), CrmPermission::StudentsView);
    }

    public Student $record;

    public string $profileTab = 'overview';

    public ?string $activitySubTab = null;

    public bool $visitsTabLoaded = false;

    public bool $callsTabLoaded = false;

    public bool $casesTabLoaded = false;

    public bool $certificatesTabLoaded = false;

    public bool $conductTabLoaded = false;

    public bool $showReportStudent = false;

    public bool $parentUpdatesTabLoaded = false;

    public bool $messagesTabLoaded = false;

    public bool $admissionTabLoaded = false;

    public bool $documentsTabLoaded = false;

    public bool $feesTabLoaded = false;

    public bool $receiptsTabLoaded = false;

    public bool $attendanceTabLoaded = false;

    public bool $homeworkTabLoaded = false;

    public bool $topicsTabLoaded = false;

    /** @var list<array<string, mixed>> */
    public array $sectionTopicGroups = [];

    public bool $activityTimelineLoaded = false;

    /**
     * @var list<array<string, mixed>>
     */
    public array $activityTimeline = [];

    public bool $activityTimelineHasMore = false;

    public int $activityTimelineLimit = 40;

    /**
     * @var array<int, bool>
     */
    public array $activityTabLoaded = [];

    public bool $showIdCardPreview = false;

    public ?Batch $activeBatch = null;

  /**
     * @var Collection<int, Attendance>
     */
    public Collection $attendanceRecords;

    public ?float $attendancePercentage = null;

    /** @var array{percentage: float, present_days: int, leave_days: int, credited_days: int, expected_days: int, absent_days?: int, period_label: string, scope?: string, from?: string, to?: string}|null */
    public ?array $attendanceSummary = null;

    public string $attendanceMonth = '';

    public int $attendancePage = 1;

    public int $attendanceTotal = 0;

    public int $attendanceLastPage = 1;

    public string $paymentsMonth = '';

    public int $paymentsPage = 1;

    public int $paymentsTotal = 0;

    public int $paymentsLastPage = 1;

    /**
     * @var array<int, Collection<int, ActivityAttendance>>
     */
    public array $activityRecords = [];

    /**
     * @var Collection<int, Visit>
     */
    public Collection $visits;

    /**
     * @var array<int, int>
     */
    public array $visitSequenceById = [];

    /**
     * @var \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public \Illuminate\Support\Collection $leadTimeline;

    /**
     * @var Collection<int, StudentCall>
     */
    public Collection $calls;

    /**
     * @var Collection<int, CallRecording>
     */
    public Collection $callRecordings;

    public mixed $callAudio = null;

    public string $callAudioDirection = 'outgoing';

    /**
     * @var Collection<int, StudentCase>
     */
    public Collection $cases;

    /**
     * @var Collection<int, StudentCertificate>
     */
    public Collection $certificates;

    /**
     * @var Collection<int, StudentConductRecord>
     */
    public Collection $conductRecords;

    public string $conductRecordedOn = '';

    public string $conductTypeKey = '';

    public string $conductFineChoice = 'without_fine';

    public string $conductAmount = '';

    public string $conductNote = '';

    /**
     * @var Collection<int, ParentFeeNotice>
     */
    public Collection $parentFeeNotices;

    public string $profileCertificateType = '';

    public string $profileCertificateRemarks = '';

    public ?int $expandedCaseId = null;

    public string $caseTransferNote = '';

    public ?int $caseTransferAssigneeId = null;

    public string $caseClosingNote = '';

    public bool $showOpenCaseForm = false;

    public ?string $openCaseType = null;

    public string $openCaseTitle = '';

    public string $openCaseSummary = '';

    public ?int $openCaseAssigneeId = null;

    public string $openCaseHandoffNote = '';

    public string $caseUpdateBody = '';

    public string $caseActionPanel = '';

    public ?int $editingCaseNoteId = null;

    public string $editingCaseNoteBody = '';

    public bool $showEditCaseForm = false;

    public string $editCaseTitle = '';

    public string $editCaseSummary = '';

    public string $editCaseClosingNote = '';

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $openCaseBanners = [];

    /**
     * @var array<int, array{key: string, source: string, direction: string, body: string, status: string, statusLabel: string, at: ?string, at_label: ?string, templateName: ?string, provider: ?string}>
     */
    public array $messageThread = [];

    public string $metaReplyText = '';

    public ?string $sendInchatFormId = null;

    public ?TemporaryUploadedFile $metaReplyAttachment = null;

    public bool $showMetaReplyAttachment = false;

    public bool $metaSessionOpen = false;

    public bool $metaRoutingActive = false;

    public string $whatsappProviderLabel = 'Meta WhatsApp';

    /**
     * @var list<array<string, mixed>>
     */
    public array $homeworkDays = [];

    public int $homeworkNotDoneThisWeek = 0;

    public ?int $sendWhatsAppTemplateId = null;

    public ?TemporaryUploadedFile $sendWhatsAppHeaderFile = null;

    public ?string $sendWhatsAppTemplateHeaderFormat = null;

    /** @var array<int, string> */
    public array $sendWhatsAppTemplateParams = [];

    /** @var list<array{index: int, label: string, hint: string, placeholder: string}> */
    public array $sendWhatsAppTemplateFields = [];

    public int $sendWhatsAppTemplateParamCount = 0;

    public ?string $sendWhatsAppTemplatePreview = null;

    public ?string $sendWhatsAppSelectedTemplateName = null;

    public ?string $examMarksEditGroupKey = null;

    /** @var array<string, mixed> */
    public array $examMarksDraft = [];

  /**
     * @var Collection<int, Document>
     */
    public Collection $documents;

    /**
     * @var Collection<int, Payment>
     */
    public Collection $payments;

    /**
     * @var Collection<int, \App\Models\FeeInstallment>
     */
    public Collection $installments;

    /**
     * @var Collection<int, \App\Models\FeeStructureHistory>
     */
    public Collection $feeStructureHistory;

    public ?Admission $activeAdmission = null;

    public ?string $tenthBoard = null;

    public ?string $tenthPercentage = null;

    public ?string $twelfthBoard = null;

    public ?string $twelfthPercentage = null;

    public ?string $graduation = null;

    public ?string $graduationPercentage = null;

    public ?string $discountAmount = null;

    public bool $useInstallmentPlan = false;

    /** @var array<int, array{label: string, amount: string}> */
    public array $miscFees = [];

    /** @var array<int, array{label: string, amount: string, due_date: ?string}> */
    public array $installmentPlan = [];

    /**
     * @var Collection<int, \App\Models\FeePenalty>
     */
    public Collection $penalties;

    public ?TemporaryUploadedFile $uploadPhoto = null;

    public ?TemporaryUploadedFile $uploadAadhaar = null;

    public ?TemporaryUploadedFile $uploadMarksheet = null;

    public ?TemporaryUploadedFile $uploadSignature = null;

    public string $returnRemarks = '';

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $cachedProfileSummary = null;

    /**
     * @var Collection<int, ActivityType>|null
     */
    protected ?Collection $cachedEnabledActivityTypes = null;

    public function mount(Student $record): void
    {
        abort_unless(
            app(BatchStaffAssignmentService::class)->canViewStudent(Auth::user(), $record),
            403,
        );

        $this->record = $record->load([
            'enquiries.course',
            'enquiries.meetingWith',
            'activeEnrollment.course',
            'activeEnrollment.feeStructure',
            'activeEnrollment.admission.enquiry',
            'activeBatchStudent.batch.trainer',
            'lastCall.staff',
        ])->loadCount([
            'calls as not_connected_attempts_count' => fn ($query) => $query->whereIn(
                'call_status',
                CallStatus::notConnectedValues(),
            ),
        ]);

        $this->visits = new Collection;
        $this->leadTimeline = collect();
        $this->calls = new Collection;
        $this->callRecordings = new Collection;
        $this->cases = new Collection;
        $this->certificates = new Collection;
        $this->conductRecords = new Collection;
        $this->conductRecordedOn = now()->toDateString();
        $this->parentFeeNotices = new Collection;
        $this->profileCertificateType = CertificateType::Bonafide->value;
        $this->openCaseBanners = [];
        $this->messageThread = [];
        $this->homeworkDays = [];
        $this->documents = new Collection;
        $this->payments = new Collection;
        $this->installments = new Collection;
        $this->feeStructureHistory = new Collection;
        $this->penalties = new Collection;
        $this->attendanceRecords = new Collection;
        $this->activityRecords = [];
        $this->attendanceMonth = now()->format('Y-m');
        $this->attendancePage = 1;
        $this->paymentsMonth = '';
        $this->paymentsPage = 1;

        $tab = request()->query('tab');

        if ($tab === 'admission') {
            $tab = 'documents';
        }

        if (is_string($tab)) {
            if (str_starts_with($tab, 'activity_')) {
                $this->profileTab = 'activities';
                $this->activitySubTab = substr($tab, strlen('activity_'));
            } elseif (in_array($tab, $this->validProfileTabs(), true)) {
                $this->profileTab = $tab;
            }

            $this->updatedProfileTab();
        }

        $caseId = request()->query('case');

        if (is_numeric($caseId)) {
            $this->expandedCaseId = (int) $caseId;

            if (in_array('cases', $this->validProfileTabs(), true)) {
                $this->profileTab = 'cases';
                $this->loadCasesTab();
            }
        }

        if (! in_array($this->profileTab, $this->validProfileTabs(), true)) {
            $this->profileTab = 'overview';
        }

        if ($this->profileTab === 'overview') {
            $this->loadOverviewTab();
        }

        $this->syncCatalogCourseFeeIfNeeded();

        if (
            request()->boolean('collect')
            && $this->profileTab === 'fees'
            && $this->userCan(CrmPermission::FeesCollect)
        ) {
            $this->loadFeesTab();
            $feeStructure = $this->record->activeEnrollment?->feeStructure;

            if ($feeStructure) {
                $feeStructure->loadMissing('installments');
                $next = app(\App\Services\FeeInstallmentService::class)
                    ->firstPayableInstallment($feeStructure);

                $this->mountAction('addPayment', [
                    'miscChargeId' => null,
                    'installmentId' => $next?->id,
                ]);
            }
        }
    }

    public static function getRoutePath(Panel $panel): string
    {
        return '/students/{record}';
    }

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getHeader(): ?\Illuminate\Contracts\View\View
    {
        return view('filament.pages.partials.student-profile-no-page-header');
    }

    public function getSubheading(): ?string
    {
        if ($this->record->activeEnrollment !== null) {
            return null;
        }

        return CrmHint::text('students.profile');
    }

    public function sendBirthdayWish(): void
    {
        $result = app(OccasionWishService::class)->sendOne(
            OccasionWishType::StudentBirthday->value,
            'student:'.$this->record->id,
            now(),
            Auth::user(),
        );

        $notification = Notification::make()->title($result['message']);

        if ($result['ok']) {
            $notification->success();
        } else {
            $notification->warning();
        }

        $notification->send();
    }

    public function updatedProfileTab(): void
    {
        if ($this->profileTab !== 'messages') {
            $this->showMetaReplyAttachment = false;
            $this->metaReplyAttachment = null;
        }

        if (str_starts_with($this->profileTab, 'activity_')) {
            $this->activitySubTab = substr($this->profileTab, strlen('activity_'));
            $this->profileTab = 'activities';
        }

        if (! in_array($this->profileTab, $this->validProfileTabs(), true)) {
            $this->profileTab = 'overview';
        }

        if ($this->profileTab === 'activities') {
            $this->ensureActivitySubTabSelected();

            return;
        }

        match ($this->profileTab) {
            'overview' => $this->loadOverviewTab(),
            'visits' => $this->loadVisitsTab(),
            'calls' => $this->loadCallsTab(),
            'cases' => $this->loadCasesTab(),
            'certificates' => $this->loadCertificatesTab(),
            'parent_updates' => $this->loadParentUpdatesTab(),
            'messages' => $this->loadMessagesTab(),
            'documents' => $this->loadDocumentsTab(),
            'fees' => $this->loadFeesTab(),
            'receipts' => $this->loadReceiptsTab(),
            'attendance' => $this->loadAttendanceTab(),
            'homework' => $this->loadHomeworkTab(),
            'topics' => $this->loadTopicsTab(),
            default => null,
        };
    }

    public function loadOverviewTab(): void
    {
        if ($this->activityTimelineLoaded) {
            return;
        }

        $this->activityTimelineLoaded = true;

        $result = app(\App\Services\StudentActivityTimelineService::class)
            ->forStudent($this->record, Auth::user(), $this->activityTimelineLimit);

        $this->activityTimeline = collect($result['items'])
            ->map(function (array $item): array {
                /** @var \Illuminate\Support\Carbon $at */
                $at = $item['occurred_at'];

                return [
                    'id' => $item['id'],
                    'type' => $item['type'],
                    'category' => $item['category'],
                    'title' => $item['title'],
                    'summary' => $item['summary'],
                    'detail' => $item['detail'],
                    'staff_name' => $item['staff_name'],
                    'tab' => $item['tab'],
                    'occurred_at' => $at->toIso8601String(),
                    'occurred_at_label' => $at->format('h:i A'),
                    'occurred_date' => $at->toDateString(),
                    'occurred_date_label' => $at->format('d M Y'),
                ];
            })
            ->all();
        $this->activityTimelineHasMore = $result['has_more'];
    }

    public function loadMoreActivityTimeline(): void
    {
        $this->activityTimelineLimit = min(200, $this->activityTimelineLimit + 40);
        $this->activityTimelineLoaded = false;
        $this->loadOverviewTab();
    }

    public function openActivityTimelineTab(?string $tab): void
    {
        if ($tab === 'conduct') {
            $this->openReportStudent();

            return;
        }

        if (! filled($tab) || $tab === 'overview') {
            return;
        }

        if (! in_array($tab, $this->validProfileTabs(), true)) {
            return;
        }

        $this->profileTab = $tab;
        $this->updatedProfileTab();
    }

    public function loadTopicsTab(): void
    {
        if ($this->topicsTabLoaded) {
            return;
        }

        $this->topicsTabLoaded = true;
        $this->sectionTopicGroups = app(SectionCoursePlanService::class)->finalTopicsForStudent($this->record);
    }

    protected function studentHasFinalTopics(): bool
    {
        return app(SectionCoursePlanService::class)->studentHasFinalTopics($this->record);
    }

    /**
     * @return array<int, string>
     */
    protected function validProfileTabs(): array
    {
        $tabs = ['overview'];

        if (! $this->viewerIsClassTeacherOnly()) {
            $tabs[] = 'documents';
        }

        if ($this->licensed(LicenseFeature::Enquiries) && ! $this->viewerIsClassTeacherOnly()) {
            $tabs[] = 'visits';
        }

        if ($this->userCanViewCallLog()) {
            $tabs[] = 'calls';
        }

        if ($this->record->activeEnrollment !== null
            && $this->licensed(LicenseFeature::Cases)
            && $this->userCan(CrmPermission::CasesView)
            && ! $this->viewerIsClassTeacherOnly()) {
            $tabs[] = 'cases';
        }

        if ($this->record->activeEnrollment !== null
            && $this->licensed(LicenseFeature::Certificates)
            && $this->userCan(CrmPermission::CertificatesView)) {
            $tabs[] = 'certificates';
        }

        if ($this->licensed(LicenseFeature::WhatsApp)) {
            if ($this->userCan(CrmPermission::WhatsappFeeNotices)) {
                $tabs[] = 'parent_updates';
            }

            if ($this->userCanAny(
                CrmPermission::WhatsappInbox,
                CrmPermission::WhatsappOps,
                CrmPermission::WhatsappCampaigns,
            )) {
                $tabs[] = 'messages';
            }
        }

        if ($this->licensed(LicenseFeature::Fees)
            && $this->record->activeEnrollment !== null
            && $this->userCanViewFees()) {
            $tabs[] = 'fees';
            $tabs[] = 'receipts';
        }

        if ($this->licensed(LicenseFeature::Attendance) && $this->record->activeEnrollment !== null) {
            $tabs[] = 'attendance';
        }

        if ($this->licensed(LicenseFeature::Homework) && $this->record->activeBatchStudent !== null) {
            $tabs[] = 'homework';
        }

        if ($this->licensed(LicenseFeature::TeacherTracking) && $this->studentHasFinalTopics()) {
            $tabs[] = 'topics';
        }

        if ($this->licensed(LicenseFeature::Marks)
            && $this->record->activeEnrollment !== null
            && $this->enabledActivityTypes()->isNotEmpty()) {
            $tabs[] = 'activities';
        }

        return $tabs;
    }

    protected function licensed(LicenseFeature $feature): bool
    {
        return FeatureGate::enabled($feature);
    }

    public function selectActivitySubTab(string $slug): void
    {
        $this->activitySubTab = $slug;
        $this->ensureActivitySubTabSelected();
    }

    protected function ensureActivitySubTabSelected(): void
    {
        $types = $this->enabledActivityTypes();

        if ($types->isEmpty()) {
            return;
        }

        if (blank($this->activitySubTab) || $types->firstWhere('slug', $this->activitySubTab) === null) {
            $this->activitySubTab = $types->first()->slug;
        }

        $type = $types->firstWhere('slug', $this->activitySubTab);

        if ($type) {
            $this->loadActivityTab($type->id);
        }
    }

    public function startExamMarksEdit(string $groupKey): void
    {
        abort_unless($this->canEditExamMarks(), 403);

        $row = $this->examMarksRow($groupKey);

        if (! $row) {
            Notification::make()->title('Exam not found')->warning()->send();

            return;
        }

        if ($row['marks_locked'] ?? false) {
            Notification::make()
                ->title('Marks are locked')
                ->body('Unlock this exam on Exams → View sheet before editing.')
                ->warning()
                ->send();

            return;
        }

        $draft = [];

        foreach ($row['exam_subjects'] as $subject) {
            $marks = $row['scores'][$subject]['marks'] ?? null;
            $draft[$subject] = $marks === null ? '' : (string) $marks;
        }

        $this->examMarksEditGroupKey = $groupKey;
        $this->examMarksDraft = $draft;
    }

    public function cancelExamMarksEdit(): void
    {
        $this->examMarksEditGroupKey = null;
        $this->examMarksDraft = [];
    }

    public function saveExamMarks(StudentExamMarksWriter $writer): void
    {
        abort_unless($this->canEditExamMarks(), 403);

        $groupKey = (string) ($this->examMarksEditGroupKey ?? '');

        if ($groupKey === '') {
            Notification::make()->title('Choose an exam to edit')->warning()->send();

            return;
        }

        try {
            $saved = $writer->saveForStudent(
                $this->record,
                $groupKey,
                $this->examMarksDraft,
                Auth::user(),
            );
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not save marks')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Check the scores and try again.')
                ->danger()
                ->send();

            return;
        }

        $this->cancelExamMarksEdit();
        $this->activityTabLoaded = [];
        $this->ensureActivitySubTabSelected();

        Notification::make()
            ->title($saved > 0 ? 'Marks saved' : 'No papers changed')
            ->body('Only this student’s scores were updated. Other students are unchanged.')
            ->success()
            ->send();
    }

    protected function canEditExamMarks(): bool
    {
        return $this->licensed(LicenseFeature::Marks)
            && $this->userCan(CrmPermission::AcademicsManage)
            && $this->record->status !== StudentStatus::Dropped;
    }

    protected function canSendExamMarksWhatsApp(): bool
    {
        return $this->licensed(LicenseFeature::WhatsApp)
            && $this->licensed(LicenseFeature::Marks)
            && CrmAccess::canSendExamMarksWhatsApp(Auth::user())
            && $this->record->activeEnrollment !== null
            && $this->record->status !== StudentStatus::Dropped
            && filled($this->record->mobile);
    }

    public function confirmSendExamMarksWhatsApp(string $groupKey): void
    {
        abort_unless($this->canSendExamMarksWhatsApp(), 403);

        $this->mountAction('sendExamMarksWhatsApp', ['groupKey' => $groupKey]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{heading: string, submit: string, description: string}
     */
    protected function examMarksWhatsAppModalCopy(array $arguments): array
    {
        return app(ActivityMarksWhatsAppService::class)
            ->confirmCopyForStudent($this->record, (string) ($arguments['groupKey'] ?? ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function examMarksRow(string $groupKey): ?array
    {
        $types = $this->enabledActivityTypes();
        $type = $types->firstWhere('slug', $this->activitySubTab) ?? $types->first();

        if (! $type || ! $type->supportsScoring()) {
            return null;
        }

        foreach (StudentExamMarksMatrix::forStudent($this->record, $type->id)['rows'] as $row) {
            if ((string) ($row['group_key'] ?? '') === $groupKey) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, ActivityType>
     */
    protected function enabledActivityTypes(): Collection
    {
        return $this->cachedEnabledActivityTypes ??= ActivityType::scoringTypes();
    }

    /**
     * @return array<string, mixed>
     */
    protected function profileSummary(): array
    {
        if ($this->cachedProfileSummary === null) {
            $this->cachedProfileSummary = app(StudentCounterService::class)->profile($this->record);
            $this->cachedProfileSummary['calling_assignment'] = $this->userCanViewCallLog()
                ? app(LeadAssignmentService::class)->profileCallingAssignment($this->record, Auth::user())
                : null;
            $this->cachedProfileSummary['meeting_assignment'] = app(VisitMeetingAssignmentService::class)
                ->profileMeetingAssignment($this->record, Auth::user());
            $this->cachedProfileSummary['open_cases'] = app(StudentCaseService::class)
                ->overviewBanners($this->record, Auth::user());

            if (! $this->userCanViewCallLog()) {
                $this->cachedProfileSummary['items'] = array_values(array_filter(
                    $this->cachedProfileSummary['items'] ?? [],
                    fn (array $item): bool => ($item['tab'] ?? null) !== 'calls' && ($item['label'] ?? '') !== 'Calls',
                ));
            }
        }

        return $this->cachedProfileSummary;
    }

    public function loadActivityTab(int $activityTypeId): void
    {
        if ($this->activityTabLoaded[$activityTypeId] ?? false) {
            return;
        }

        $this->activityTabLoaded[$activityTypeId] = true;

        $type = $this->enabledActivityTypes()->firstWhere('id', $activityTypeId);

        $service = app(ActivityAttendanceService::class);

        $this->activityRecords[$activityTypeId] = $type && ! $type->supportsScoring()
            ? $service->recordsForStudent($this->record, $activityTypeId)
            : $service->presentRecordsForStudent($this->record, $activityTypeId);
    }

    public function loadVisitsTab(): void
    {
        if ($this->visitsTabLoaded) {
            return;
        }

        $this->visitsTabLoaded = true;

        $timelineService = app(\App\Services\LeadTimelineService::class);

        $this->visitSequenceById = $timelineService->visitSequenceMap($this->record);
        $this->leadTimeline = $timelineService->campusVisitsForStudent($this->record);
    }

    public function reopenClosedLead(): void
    {
        if (! CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign)) {
            Notification::make()
                ->title('Permission required')
                ->body('Only managers or super admins can reopen a closed lead.')
                ->warning()
                ->send();

            return;
        }

        $actor = Auth::user();

        if (! $actor instanceof User) {
            return;
        }

        app(CallLogService::class)->reopenLead($this->record, $actor);
        \App\Filament\Resources\Enquiries\Pages\ListEnquiries::flushTabCountsCache();
        $this->refreshRecord();

        Notification::make()
            ->title('Lead reopened')
            ->body('Calling has been unblocked and this lead is back in the active leads list.')
            ->success()
            ->send();
    }

    public function loadCasesTab(): void
    {
        if ($this->casesTabLoaded) {
            return;
        }

        $this->casesTabLoaded = true;

        $this->cases = app(StudentCaseService::class)->forStudent($this->record);
        $this->openCaseBanners = app(StudentCaseService::class)->overviewBanners($this->record, Auth::user());
    }

    public function toggleCase(int $caseId): void
    {
        $this->expandedCaseId = $this->expandedCaseId === $caseId ? null : $caseId;
        $this->caseTransferNote = '';
        $this->caseTransferAssigneeId = null;
        $this->caseClosingNote = '';
        $this->caseUpdateBody = '';
        $this->caseActionPanel = '';
        $this->editingCaseNoteId = null;
        $this->editingCaseNoteBody = '';
        $this->showEditCaseForm = false;
    }

    public function openCaseAction(int $caseId, string $panel): void
    {
        if (! in_array($panel, ['note', 'transfer', 'close'], true)) {
            return;
        }

        if ($this->expandedCaseId === $caseId && $this->caseActionPanel === $panel) {
            $this->caseActionPanel = '';

            return;
        }

        $this->expandedCaseId = $caseId;
        $this->caseActionPanel = $panel;
    }

    public function openOpenCaseForm(): void
    {
        $cases = app(StudentCaseService::class);

        if (! $cases->canOpenAsAdmin(Auth::user(), $this->record)) {
            Notification::make()
                ->title('Not allowed')
                ->body('You do not have permission to open a case.')
                ->warning()
                ->send();

            return;
        }

        $this->openCaseType = CampusVisitPurpose::General->value;
        $this->openCaseTitle = '';
        $this->openCaseSummary = '';
        $this->openCaseAssigneeId = Auth::id();
        $this->openCaseHandoffNote = '';
        $this->showOpenCaseForm = true;
    }

    public function cancelOpenCaseForm(): void
    {
        $this->showOpenCaseForm = false;
    }

    public function submitOpenCase(StudentCaseService $cases): void
    {
        if (! $cases->canOpenAsAdmin(Auth::user(), $this->record)) {
            Notification::make()
                ->title('Not allowed')
                ->body('You do not have permission to open a case.')
                ->warning()
                ->send();

            return;
        }

        $caseType = CampusVisitPurpose::tryFrom((string) $this->openCaseType);
        $assignee = User::query()->find((int) $this->openCaseAssigneeId);

        if (! $caseType || ! $assignee) {
            Notification::make()
                ->title('Missing details')
                ->body('Select a case type and staff assignee.')
                ->warning()
                ->send();

            return;
        }

        try {
            $case = $cases->open(
                $this->record->fresh(['activeEnrollment']),
                $caseType,
                $this->openCaseTitle,
                filled($this->openCaseSummary) ? $this->openCaseSummary : null,
                $assignee,
                Auth::user(),
                filled($this->openCaseHandoffNote) ? $this->openCaseHandoffNote : null,
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not open case')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                ->danger()
                ->send();

            return;
        }

        $this->showOpenCaseForm = false;
        $this->invalidateCasesTab();
        $this->expandedCaseId = $case->id;

        Notification::make()
            ->title('Case opened')
            ->body("{$case->case_number} assigned to {$assignee->name}.")
            ->success()
            ->send();
    }

    public function submitCaseTransfer(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();
        $assignee = User::query()->findOrFail((int) $this->caseTransferAssigneeId);

        try {
            $cases->transfer($case, $assignee, Auth::user(), $this->caseTransferNote);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not transfer case')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                ->danger()
                ->send();

            return;
        }

        $this->caseActionPanel = '';
        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title($cases->canReassignAsAdmin($case, Auth::user()) && ! $cases->isCurrentAssignee($case, Auth::user())
                ? 'Case reassigned'
                : 'Case transferred')
            ->body("Assigned to {$assignee->name}.")
            ->success()
            ->send();
    }

    public function submitCaseClose(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        try {
            $cases->close($case, Auth::user(), $this->caseClosingNote);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not close case')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                ->danger()
                ->send();

            return;
        }

        $this->caseActionPanel = '';
        $this->invalidateCasesTab();
        $this->expandedCaseId = null;

        Notification::make()
            ->title('Case closed')
            ->success()
            ->send();
    }

    public function submitCaseUpdate(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        try {
            $cases->addUpdate($case, Auth::user(), $this->caseUpdateBody);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not save the note')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the note.')
                ->danger()
                ->send();

            return;
        }

        $this->caseUpdateBody = '';
        $this->caseActionPanel = '';
        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Meeting note saved')
            ->body('The case stays open.')
            ->success()
            ->send();
    }

    public function startEditCase(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        if (! $cases->canEditDetails($case, Auth::user())) {
            Notification::make()
                ->title('Not allowed')
                ->body('You cannot edit this case.')
                ->warning()
                ->send();

            return;
        }

        $this->editCaseTitle = $case->title;
        $this->editCaseSummary = (string) ($case->summary ?? '');
        $this->editCaseClosingNote = (string) ($case->closing_note ?? '');
        $this->showEditCaseForm = true;
        $this->expandedCaseId = $caseId;
    }

    public function cancelEditCase(): void
    {
        $this->showEditCaseForm = false;
    }

    public function submitEditCase(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        try {
            $cases->updateDetails(
                $case,
                Auth::user(),
                $this->editCaseTitle,
                $this->editCaseSummary,
                $this->editCaseClosingNote,
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not save the case')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                ->danger()
                ->send();

            return;
        }

        $this->showEditCaseForm = false;
        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Case updated')
            ->body('The trail shows the old words and the new words.')
            ->success()
            ->send();
    }

    public function submitCaseEditRequest(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        try {
            $cases->requestEdit(
                $case,
                Auth::user(),
                $this->editCaseTitle,
                $this->editCaseSummary,
                $this->editCaseClosingNote,
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not send the edit')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                ->danger()
                ->send();

            return;
        }

        $this->showEditCaseForm = false;
        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Edit sent to admin')
            ->body('The case text stays as it is until admin approves it.')
            ->success()
            ->send();
    }

    public function acceptCaseRevision(int $caseId, int $revisionId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();
        $revision = $case->revisions()->whereKey($revisionId)->firstOrFail();

        try {
            $cases->acceptRevision($revision, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not approve the edit')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please try again.')
                ->danger()
                ->send();

            return;
        }

        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Edit approved')
            ->body('The case now uses the new words.')
            ->success()
            ->send();
    }

    public function rejectCaseRevision(int $caseId, int $revisionId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();
        $revision = $case->revisions()->whereKey($revisionId)->firstOrFail();

        try {
            $cases->rejectRevision($revision, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not reject the edit')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please try again.')
                ->danger()
                ->send();

            return;
        }

        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Edit rejected')
            ->body('The case text was not changed.')
            ->success()
            ->send();
    }

    public function fillEarlierClosingNote(int $caseId): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();
        $note = $case->notes()->where('kind', \App\Models\StudentCaseNote::KIND_REOPEN)->latest('id')->first();

        if (! $note) {
            return;
        }

        $this->caseClosingNote = $note->body;
        $this->expandedCaseId = $caseId;
    }

    public function startCaseNoteEdit(int $caseId, int $noteId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();
        $note = $case->notes()->whereKey($noteId)->firstOrFail();

        if (! $cases->canEditNote($case, $note, Auth::user())) {
            Notification::make()
                ->title('Not allowed')
                ->body('You cannot edit this note.')
                ->warning()
                ->send();

            return;
        }

        $this->editingCaseNoteId = $note->id;
        $this->editingCaseNoteBody = $note->body;
        $this->expandedCaseId = $caseId;
    }

    public function cancelCaseNoteEdit(): void
    {
        $this->editingCaseNoteId = null;
        $this->editingCaseNoteBody = '';
    }

    public function submitCaseNoteEdit(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();
        $note = $case->notes()->whereKey((int) $this->editingCaseNoteId)->firstOrFail();

        try {
            $cases->updateNote($note, Auth::user(), $this->editingCaseNoteBody);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not save the note')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the note.')
                ->danger()
                ->send();

            return;
        }

        $this->cancelCaseNoteEdit();
        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Note updated')
            ->success()
            ->send();
    }

    public function submitCaseReopen(int $caseId, StudentCaseService $cases): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        try {
            $cases->reopen($case, Auth::user());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not reopen the case')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Please try again.')
                ->danger()
                ->send();

            return;
        }

        $this->invalidateCasesTab();
        $this->expandedCaseId = $caseId;

        Notification::make()
            ->title('Case reopened')
            ->body('The earlier closing note is kept in the case trail.')
            ->success()
            ->send();
    }

    public function openLogCallForCase(int $caseId): void
    {
        $case = StudentCase::query()->whereKey($caseId)->where('student_id', $this->record->id)->firstOrFail();

        if (! $case->isOpen()) {
            Notification::make()
                ->title('Case is closed')
                ->warning()
                ->send();

            return;
        }

        if (! app(StudentCaseService::class)->canLogCall($case, Auth::user())) {
            Notification::make()
                ->title('Not assigned to this case')
                ->body('Only '.$case->currentAssignee?->name.' can log calls, transfer, or close this case.')
                ->warning()
                ->send();

            return;
        }

        $this->logCallStudentCaseId = $case->id;
        $this->openLogCallModal();
    }

    protected function invalidateCasesTab(): void
    {
        $this->casesTabLoaded = false;
        $this->cachedProfileSummary = null;
        $this->loadCasesTab();
    }

    public function loadCallsTab(): void
    {
        abort_unless($this->userCanViewCallLog(), 403);

        if ($this->callsTabLoaded) {
            return;
        }

        $this->callsTabLoaded = true;
        $this->calls = $this->record->calls()
            ->with(['staff', 'enquiry.course', 'studentCase'])
            ->orderByDesc('called_at')
            ->orderByDesc('id')
            ->limit(CrmPagination::PER_PAGE)
            ->get();

        $this->refreshCallRecordings();
    }

    public function refreshCallRecordings(?CallIntelligenceClient $client = null): void
    {
        abort_unless($this->userCanViewCallLog(), 403);

        $client ??= app(CallIntelligenceClient::class);
        $this->callRecordings = $this->record->callRecordings()->latest()->limit(20)->get();

        if ($client->enabled()) {
            foreach ($this->callRecordings as $recording) {
                if ($recording->isPending()) {
                    $client->refresh($recording);
                }
            }

            $this->callRecordings = $this->record->callRecordings()->latest()->limit(20)->get();
        }
    }

    public function uploadCallRecording(CallIntelligenceClient $client): void
    {
        abort_unless($this->userCanViewCallLog(), 403);
        abort_unless($client->enabled(), 403);

        $this->validate([
            'callAudio' => ['required', 'file', 'max:102400'],
            'callAudioDirection' => ['required', 'in:outgoing,incoming'],
        ]);

        try {
            $client->upload($this->record, $this->callAudio, $this->callAudioDirection);
            $this->callAudio = null;
            $this->refreshCallRecordings($client);
            Notification::make()
                ->title('Recording uploaded')
                ->body('Processing continues in the background. This page will update.')
                ->success()
                ->send();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title('Upload failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function retryCallRecording(int $recordingId, CallIntelligenceClient $client): void
    {
        abort_unless($this->userCanViewCallLog(), 403);

        $recording = $this->record->callRecordings()->whereKey($recordingId)->firstOrFail();

        try {
            $client->retry($recording);
            $this->refreshCallRecordings($client);
            Notification::make()->title('Retry started')->success()->send();
        } catch (\Throwable $exception) {
            Notification::make()
                ->title('Retry failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function loadCertificatesTab(): void
    {
        if ($this->certificatesTabLoaded) {
            return;
        }

        $this->certificatesTabLoaded = true;
        $this->certificates = $this->record->certificates()
            ->with(['issuedBy', 'enrollment'])
            ->orderByDesc('issued_on')
            ->orderByDesc('id')
            ->limit(CrmPagination::PER_PAGE)
            ->get();
    }

    public function loadConductTab(): void
    {
        if ($this->conductTabLoaded) {
            return;
        }

        $this->conductTabLoaded = true;
        $this->conductRecords = $this->record->conductRecords()
            ->with('recordedBy')
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->limit(30)
            ->get();
    }

    public function openReportStudent(): void
    {
        if (! app(StudentConductService::class)->canRecordStudent(Auth::user(), $this->record)) {
            return;
        }

        $this->showReportStudent = true;
        $this->loadConductTab();
    }

    public function closeReportStudent(): void
    {
        $this->showReportStudent = false;
    }

    public function saveConductRecord(): void
    {
        $staff = Auth::user();

        if (! $staff instanceof User) {
            return;
        }

        try {
            app(StudentConductService::class)->store($this->record, $staff, [
                'recorded_on' => $this->conductRecordedOn,
                'type_keys' => $this->conductTypeKey !== '' ? [$this->conductTypeKey] : [],
                'fine_choice' => $this->conductFineChoice,
                'amount' => $this->conductAmount,
                'note' => $this->conductNote,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()
                ->title(collect($e->errors())->flatten()->first() ?: 'Could not save the conduct record.')
                ->danger()
                ->send();

            return;
        }

        $this->conductTypeKey = '';
        $this->conductFineChoice = 'without_fine';
        $this->conductAmount = '';
        $this->conductNote = '';
        $this->conductRecordedOn = now()->toDateString();
        $this->conductTabLoaded = false;
        $this->activityTimelineLoaded = false;
        $this->loadConductTab();

        Notification::make()
            ->title('Report saved')
            ->body('The parent message waits until Super Admin or Academic coordinator approves it.')
            ->success()
            ->send();
    }

    public function deleteConductRecord(int $recordId): void
    {
        $staff = Auth::user();

        if (! $staff instanceof User) {
            return;
        }

        $record = $this->record->conductRecords()->whereKey($recordId)->first();

        if (! $record) {
            Notification::make()->title('Report was not found.')->danger()->send();

            return;
        }

        try {
            app(StudentConductService::class)->delete($record, $staff);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()
                ->title(collect($e->errors())->flatten()->first() ?: 'Could not remove the report.')
                ->danger()
                ->send();

            return;
        }

        $this->conductTabLoaded = false;
        $this->activityTimelineLoaded = false;
        $this->loadConductTab();

        Notification::make()->title('Report removed')->success()->send();
    }

    public function loadParentUpdatesTab(): void
    {
        if ($this->parentUpdatesTabLoaded) {
            return;
        }

        $this->parentUpdatesTabLoaded = true;
        $this->parentFeeNotices = app(ParentFeeNoticeService::class)->noticesForStudent($this->record);
    }

    public function issueProfileCertificate(): void
    {
        if (! $this->licensed(LicenseFeature::Certificates)
            || ! $this->userCan(CrmPermission::CertificatesIssue)) {
            Notification::make()->title('You cannot issue certificates.')->danger()->send();

            return;
        }

        $this->validate([
            'profileCertificateType' => 'required|in:'.implode(',', array_column(CertificateType::cases(), 'value')),
            'profileCertificateRemarks' => 'nullable|string|max:1000',
        ]);

        try {
            $certificate = app(CertificateService::class)->issue(
                $this->record,
                CertificateType::from($this->profileCertificateType),
                Auth::user(),
                ['remarks' => $this->profileCertificateRemarks],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            Notification::make()
                ->title(collect($e->errors())->flatten()->first() ?: 'Could not issue certificate.')
                ->danger()
                ->send();

            return;
        }

        $this->profileCertificateRemarks = '';
        $this->certificatesTabLoaded = false;
        $this->loadCertificatesTab();

        Notification::make()
            ->title('Certificate issued')
            ->body($certificate->type->label().' · '.$certificate->serial_number)
            ->success()
            ->send();
    }

    public function updatedSendWhatsAppTemplateId(): void
    {
        $this->refreshWhatsAppTemplateComposer();
    }

    public function updatedSendWhatsAppTemplateParams($value, $key = null): void
    {
        $this->refreshWhatsAppTemplatePreview();
    }

    protected function refreshWhatsAppTemplateComposer(): void
    {
        $this->sendWhatsAppTemplateFields = [];
        $this->sendWhatsAppTemplateParams = [];
        $this->sendWhatsAppTemplateParamCount = 0;
        $this->sendWhatsAppTemplatePreview = null;
        $this->sendWhatsAppSelectedTemplateName = null;
        $this->sendWhatsAppHeaderFile = null;
        $this->sendWhatsAppTemplateHeaderFormat = null;

        if (! $this->sendWhatsAppTemplateId) {
            return;
        }

        $template = app(WhatsAppTemplateCatalog::class)->findSelectableTemplate(
            (int) $this->sendWhatsAppTemplateId,
            \App\Enums\WhatsAppTemplateAudience::forStudent($this->record),
        );

        if (! $template) {
            return;
        }

        $this->sendWhatsAppTemplateHeaderFormat = app(WhatsAppTemplateCatalog::class)->headerFormatForName((string) $template->name);

        $compose = app(StudentWhatsAppTemplateComposer::class)->compose(
            $template,
            $this->record,
            Auth::user(),
        );

        $this->sendWhatsAppTemplateFields = $compose['fields'];
        $this->sendWhatsAppTemplateParams = $compose['defaults'];
        $this->sendWhatsAppTemplateParamCount = $compose['param_count'];
        $this->sendWhatsAppTemplatePreview = $compose['preview_body'];
        $this->sendWhatsAppSelectedTemplateName = $compose['template_name'];
    }

    public function selectQuickPickTemplate(int $templateId): void
    {
        $this->sendWhatsAppTemplateId = $templateId;
        $this->updatedSendWhatsAppTemplateId();
    }

    protected function refreshWhatsAppTemplatePreview(): void
    {
        if (! $this->sendWhatsAppTemplateId) {
            $this->sendWhatsAppTemplatePreview = null;

            return;
        }

        $template = app(WhatsAppTemplateCatalog::class)->findSelectableTemplate(
            (int) $this->sendWhatsAppTemplateId,
            \App\Enums\WhatsAppTemplateAudience::forStudent($this->record),
        );

        if (! $template) {
            return;
        }

        $this->sendWhatsAppTemplatePreview = app(StudentWhatsAppTemplateComposer::class)->preview(
            $template,
            $this->sendWhatsAppTemplateParams,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function whatsAppMessagesViewData(): array
    {
        try {
            $catalog = app(WhatsAppTemplateCatalog::class);

            return [
                'record' => $this->record,
                'messagesTabLoaded' => $this->messagesTabLoaded,
                'messageThread' => $this->messageThread,
                'metaSessionOpen' => $this->metaSessionOpen,
                'metaRoutingActive' => $this->metaRoutingActive,
                'whatsappProviderLabel' => $this->whatsappProviderLabel,
                'metaReplyText' => $this->metaReplyText,
                'showMetaReplyAttachment' => $this->showMetaReplyAttachment,
                'metaReplyAttachment' => $this->metaReplyAttachment,
                'waTemplates' => $catalog->selectableTemplates(\App\Enums\WhatsAppTemplateAudience::forStudent($this->record)),
                'waTemplateSyncHint' => $this->whatsAppTemplateSyncHint($catalog),
                'sendWhatsAppTemplateId' => $this->sendWhatsAppTemplateId,
                'sendWhatsAppTemplateFields' => $this->sendWhatsAppTemplateFields,
                'sendWhatsAppTemplateParamCount' => $this->sendWhatsAppTemplateParamCount,
                'sendWhatsAppTemplatePreview' => $this->sendWhatsAppTemplatePreview,
                'sendWhatsAppSelectedTemplateName' => $this->sendWhatsAppSelectedTemplateName,
                'sendWhatsAppTemplateHeaderFormat' => $this->sendWhatsAppTemplateHeaderFormat,
                'sendWhatsAppHeaderFile' => $this->sendWhatsAppHeaderFile,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'record' => $this->record,
                'messagesTabLoaded' => true,
                'messageThread' => [],
                'metaSessionOpen' => false,
                'metaRoutingActive' => false,
                'whatsappProviderLabel' => 'Unavailable',
                'metaReplyText' => $this->metaReplyText,
                'showMetaReplyAttachment' => false,
                'metaReplyAttachment' => null,
                'waTemplates' => collect(),
                'waTemplateSyncHint' => null,
                'sendWhatsAppTemplateId' => null,
                'sendWhatsAppTemplateFields' => [],
                'sendWhatsAppTemplateParamCount' => 0,
                'sendWhatsAppTemplatePreview' => null,
                'sendWhatsAppSelectedTemplateName' => null,
                'sendWhatsAppTemplateHeaderFormat' => null,
                'sendWhatsAppHeaderFile' => null,
            ];
        }
    }

    public function enableMetaReplyAttachment(): void
    {
        $this->showMetaReplyAttachment = true;
    }

    public function refreshThreadMedia(): void
    {
        if ($this->profileTab !== 'messages' || ! $this->messagesTabLoaded) {
            return;
        }

        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();
    }

    protected function whatsAppTemplateSyncHint(WhatsAppTemplateCatalog $catalog): ?string
    {
        if (! $this->metaRoutingActive) {
            return null;
        }

        $orphaned = $catalog->orphanedLocalTemplateNames();

        if ($orphaned === []) {
            return null;
        }

        return 'Only Meta-synced templates can be sent. Templates like «'
            .implode('», «', array_slice($orphaned, 0, 3))
            .'» are from an old import — open Connection & Setup and click Sync templates.';
    }

    public function loadMessagesTab(): void
    {
        if ($this->profileTab !== 'messages' || $this->messagesTabLoaded) {
            return;
        }

        $this->messagesTabLoaded = true;

        try {
            $threadService = app(StudentWhatsAppThreadService::class);
            $resolver = app(WhatsAppProviderResolver::class);

            $this->messageThread = $threadService->threadForStudent($this->record)
                ->map(fn (StudentWhatsAppThreadItem $item): array => $item->toArray())
                ->values()
                ->all();
            $this->metaSessionOpen = $threadService->sessionOpenForStudent($this->record);
            $this->metaRoutingActive = $resolver->isMetaActive();
            $this->whatsappProviderLabel = $resolver->activeProviderLabel();
        } catch (\Throwable $exception) {
            report($exception);

            $this->messageThread = [];
            $this->metaSessionOpen = false;
            $this->metaRoutingActive = false;
            $this->whatsappProviderLabel = 'Unavailable';
        }
    }

    public function sendMetaReply(): void
    {
        if (! $this->licensed(LicenseFeature::WhatsApp)) {
            Notification::make()->title('WhatsApp module is not enabled')->warning()->send();

            return;
        }

        $result = app(MetaWhatsAppInboxService::class)->sendReply(
            $this->record,
            $this->metaReplyText,
            Auth::user(),
        );

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send reply')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->metaReplyText = '';
        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();

        Notification::make()
            ->title('Reply sent')
            ->body('Your message was delivered via Meta WhatsApp.')
            ->success()
            ->send();
    }

    public function sendCampusVisitForm(): void
    {
        if (! $this->licensed(LicenseFeature::WhatsApp) || blank($this->record->mobile)) {
            return;
        }

        $result = app(WhatsAppCampusVisitFlowService::class)->sendForm(
            (string) $this->record->mobile,
            Auth::user(),
            $this->record->id,
            WhatsAppMessageSource::Profile,
        );

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send the visit form')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();

        Notification::make()
            ->title('Visit form sent')
            ->success()
            ->send();
    }

    public function sendChatForm(int $formId): void
    {
        $this->sendInchatFormId = (string) $formId;
        $this->sendSelectedInchatForm();
    }

    public function sendSelectedInchatForm(): void
    {
        $formId = (int) $this->sendInchatFormId;

        if (! $this->licensed(LicenseFeature::WhatsApp) || blank($this->record->mobile) || $formId < 1) {
            Notification::make()->title('Choose a form')->warning()->send();

            return;
        }

        $forms = app(WhatsAppInchatFormService::class);
        $form = $forms->formForChat($this->record, $formId);

        if (! $form) {
            Notification::make()
                ->title('Could not send the form')
                ->body('This form is not for this chat.')
                ->danger()
                ->send();

            return;
        }

        $result = $forms->sendForm(
            $form,
            (string) $this->record->mobile,
            Auth::user(),
            $this->record->id,
            WhatsAppMessageSource::Profile,
        );

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send the form')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->sendInchatFormId = null;
        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();

        Notification::make()
            ->title('Form sent')
            ->success()
            ->send();
    }

    public function sendMetaMedia(): void
    {
        if (! $this->licensed(LicenseFeature::WhatsApp)) {
            Notification::make()->title('WhatsApp module is not enabled')->warning()->send();

            return;
        }

        if (! $this->metaReplyAttachment) {
            Notification::make()->title('Choose a file first')->warning()->send();

            return;
        }

        $result = app(MetaWhatsAppInboxService::class)->sendMedia(
            $this->record,
            $this->metaReplyAttachment,
            $this->metaReplyText,
            Auth::user(),
        );

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send attachment')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->metaReplyText = '';
        $this->metaReplyAttachment = null;
        $this->showMetaReplyAttachment = false;
        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();

        Notification::make()
            ->title('Attachment sent')
            ->body('Your file was delivered via Meta WhatsApp.')
            ->success()
            ->send();
    }

    public function sendWhatsAppMessage(): void
    {
        if ($this->record->status === StudentStatus::Dropped) {
            Notification::make()
                ->title('Student is inactive')
                ->body('WhatsApp stays locked until this student is made active.')
                ->warning()
                ->send();

            return;
        }

        if (! $this->licensed(LicenseFeature::WhatsApp)) {
            Notification::make()
                ->title('WhatsApp module is not enabled')
                ->warning()
                ->send();

            return;
        }

        if (! $this->sendWhatsAppTemplateId) {
            Notification::make()
                ->title('Choose a template')
                ->warning()
                ->send();

            return;
        }

        if (blank($this->record->mobile)) {
            Notification::make()
                ->title('No mobile number')
                ->body('Add a mobile number before sending WhatsApp.')
                ->warning()
                ->send();

            return;
        }

        $template = app(WhatsAppTemplateCatalog::class)->findSelectableTemplate(
            (int) $this->sendWhatsAppTemplateId,
            \App\Enums\WhatsAppTemplateAudience::forStudent($this->record),
        );

        if (! $template) {
            Notification::make()
                ->title('Template not available')
                ->body('This template is not synced for Meta. Open Connection & Setup and click Sync templates.')
                ->danger()
                ->send();

            return;
        }

        if ($this->sendWhatsAppTemplateParamCount > 0) {
            for ($i = 0; $i < $this->sendWhatsAppTemplateParamCount; $i++) {
                if (blank($this->sendWhatsAppTemplateParams[$i] ?? null)) {
                    $label = $this->sendWhatsAppTemplateFields[$i]['label'] ?? ('Parameter '.($i + 1));

                    Notification::make()
                        ->title('Fill all template fields')
                        ->body('Enter a value for «'.$label.'» before sending.')
                        ->warning()
                        ->send();

                    return;
                }
            }
        }

        $preparedHeader = app(MetaWhatsAppMediaService::class)->headerMediaForTemplateSend(
            $this->sendWhatsAppHeaderFile,
            $this->sendWhatsAppTemplateHeaderFormat,
        );

        if (($preparedHeader['status'] ?? '') !== 'success') {
            Notification::make()
                ->title('Choose the template file')
                ->body((string) ($preparedHeader['error'] ?? 'Choose a photo or video before sending.'))
                ->warning()
                ->send();

            return;
        }

        $recipient = app(WhatsAppCampaignService::class)->sendSingle(
            $this->record,
            $template,
            Auth::user(),
            $this->sendWhatsAppTemplateParams,
            wait: false,
            headerMedia: $preparedHeader['header'] ?? null,
        );

        Notification::make()
            ->title('WhatsApp queued')
            ->body('Opening send progress. Do not click Send again.')
            ->success()
            ->send();

        if ($url = WhatsAppSendUi::campaignViewUrl($recipient->whatsapp_campaign_id)) {
            $this->redirect($url);

            return;
        }

        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();
        $this->sendWhatsAppTemplateId = null;
        $this->sendWhatsAppHeaderFile = null;
        $this->refreshWhatsAppTemplateComposer();
    }

    public function loadAdmissionTab(): void
    {
        if ($this->admissionTabLoaded) {
            return;
        }

        $this->admissionTabLoaded = true;
        $this->activeAdmission = $this->record->admissions()
            ->with(['student', 'enquiry.course', 'documents', 'enrollment', 'miscFees', 'installmentPlans', 'discountSetBy', 'discountEntries.grantedBy'])
            ->latest()
            ->first();

        if ($this->activeAdmission) {
            $this->tenthBoard = $this->activeAdmission->tenth_board;
            $this->tenthPercentage = $this->activeAdmission->tenth_percentage;
            $this->twelfthBoard = $this->activeAdmission->twelfth_board;
            $this->twelfthPercentage = $this->activeAdmission->twelfth_percentage;
            $this->graduation = $this->activeAdmission->graduation;
            $this->graduationPercentage = $this->activeAdmission->graduation_percentage;
            $this->discountAmount = (string) ($this->activeAdmission->discount_amount ?? 0);
            $this->useInstallmentPlan = (bool) $this->activeAdmission->use_installment_plan;
            $this->miscFees = $this->activeAdmission->miscFees->map(fn ($row): array => [
                'label' => $row->label,
                'amount' => (string) $row->amount,
            ])->values()->all();
            $this->installmentPlan = $this->activeAdmission->installmentPlans->map(fn ($row): array => [
                'label' => $row->label,
                'amount' => (string) $row->amount,
                'due_date' => $row->due_date?->toDateString(),
            ])->values()->all();
        }
    }

    public function addMiscFeeRow(): void
    {
        $this->miscFees[] = ['label' => '', 'amount' => ''];
    }

    public function removeMiscFeeRow(int $index): void
    {
        unset($this->miscFees[$index]);
        $this->miscFees = array_values($this->miscFees);
    }

    public function addInstallmentRow(): void
    {
        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        $this->installmentPlan[] = FeePlanCalculator::newInstallmentRow(
            $this->installmentPlan,
            $netFee,
            count($this->installmentPlan),
        );
    }

    public function removeInstallmentRow(int $index): void
    {
        unset($this->installmentPlan[$index]);
        $this->installmentPlan = FeePlanCalculator::renumberGeneratedLabels(
            array_values($this->installmentPlan),
        );
    }

    public function updatedInstallmentPlan(mixed $value, ?string $key = null): void
    {
        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        if (is_string($key) && str_ends_with($key, '.due_date')) {
            $this->installmentPlan = FeePlanCalculator::renumberGeneratedLabels($this->installmentPlan);

            return;
        }

        if (is_string($key) && str_ends_with($key, '.amount')) {
            $this->installmentPlan = FeePlanCalculator::autoFillSingleEmptyRow(
                $this->installmentPlan,
                $netFee,
                self::rowKeyFromUpdatedKey($key),
            );
        }
    }

    /**
     * Row key from a Livewire update path such as "1.amount".
     */
    protected static function rowKeyFromUpdatedKey(string $key): int|string|null
    {
        $segments = explode('.', $key);
        array_pop($segments);
        $rowKey = array_pop($segments);

        if ($rowKey === null || $rowKey === '') {
            return null;
        }

        return ctype_digit($rowKey) ? (int) $rowKey : $rowKey;
    }

    public function suggestInstallmentPlan(): void
    {
        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);
        $course = $this->activeAdmission?->enquiry?->course;

        if ($course) {
            $course->loadMissing('installmentTemplates');
            $templatePlan = FeePlanCalculator::planFromCourseTemplates($course, $netFee);

            if ($templatePlan !== []) {
                $this->installmentPlan = $templatePlan;
                $this->useInstallmentPlan = true;

                return;
            }
        }

        $this->installmentPlan = FeePlanCalculator::defaultTwoPartPlan($netFee);
        $this->useInstallmentPlan = true;
    }

    public function fillInstallmentBalance(): void
    {
        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        if ($this->installmentPlan === []) {
            $this->installmentPlan = [FeePlanCalculator::singleFullFeeRow($netFee)];

            return;
        }

        $this->installmentPlan = FeePlanCalculator::fillBalanceOnLastRow($this->installmentPlan, $netFee);
    }

    public function updatedUseInstallmentPlan(bool $value): void
    {
        if (! $value) {
            return;
        }

        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        if ($this->installmentPlan === [] && $netFee > 0) {
            $course = $this->activeAdmission?->enquiry?->course;

            if ($course) {
                $course->loadMissing('installmentTemplates');
                $templatePlan = FeePlanCalculator::planFromCourseTemplates($course, $netFee);

                if ($templatePlan !== []) {
                    $this->installmentPlan = $templatePlan;

                    return;
                }
            }

            $this->installmentPlan = [FeePlanCalculator::singleFullFeeRow($netFee)];
        }
    }

    public function getAdmissionInstallmentSummaryProperty(): string
    {
        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        return FeePlanCalculator::formatSummary($netFee, $this->installmentPlan);
    }

    public function getAdmissionInstallmentWarningProperty(): ?string
    {
        if (! $this->useInstallmentPlan) {
            return null;
        }

        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        return FeePlanCalculator::unallocatedWarningMessage($netFee, $this->installmentPlan);
    }

    public function getCanSaveAdmissionFeePlanProperty(): bool
    {
        if (! $this->useInstallmentPlan) {
            return true;
        }

        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = FeePlanCalculator::sumAmounts($this->miscFees);
        $netFee = max(0, $courseFee - $discount + $miscTotal);

        if ($netFee <= 0) {
            return true;
        }

        return FeePlanCalculator::isFullyAllocated($netFee, $this->installmentPlan);
    }

    public function getAdmissionCourseFeeZeroProperty(): bool
    {
        return (float) ($this->activeAdmission?->course_fee ?? 0) <= 0;
    }

    public function getAdmissionNetFeeProperty(): string
    {
        $courseFee = (float) ($this->activeAdmission?->course_fee ?? 0);
        $discount = max(0, (float) ($this->discountAmount ?? 0));
        $miscTotal = round(collect($this->miscFees)->sum(fn (array $row): float => (float) ($row['amount'] ?? 0)), 2);

        return number_format(max(0, $courseFee - $discount + $miscTotal), 2);
    }

    protected function userCan(CrmPermission $permission): bool
    {
        return CrmAccess::can(Auth::user(), $permission);
    }

    protected function viewerIsClassTeacherOnly(): bool
    {
        return app(BatchStaffAssignmentService::class)
            ->shouldLimitToAssignedClasses(Auth::user());
    }

    protected function userCanAny(CrmPermission ...$permissions): bool
    {
        return CrmAccess::canAny(Auth::user(), ...$permissions);
    }

    protected function userCanViewFees(): bool
    {
        return CrmAccess::canViewFees(Auth::user());
    }

    protected function userCanViewCallLog(): bool
    {
        return CrmAccess::canViewCallLog(Auth::user());
    }

    public function getCanManageAdmissionFeePlanProperty(): bool
    {
        if (! $this->licensed(LicenseFeature::Fees) || ! $this->userCan(CrmPermission::FeesAdjustStructure)) {
            return false;
        }

        $admission = $this->activeAdmission ?? $this->record->admissions()
            ->whereDoesntHave('enrollment')
            ->latest()
            ->first();

        return (bool) $admission?->canAdjustFees();
    }

    public function saveAdmissionFeePlan(AdmissionService $admissions): void
    {
        abort_unless($this->canManageAdmissionFeePlan, 403);
        $this->loadAdmissionTab();

        if (! $this->activeAdmission?->canAdjustFees()) {
            return;
        }

        $this->validate([
            'discountAmount' => ['required', 'numeric', 'min:0'],
            'useInstallmentPlan' => ['boolean'],
            'miscFees' => ['array'],
            'miscFees.*.label' => ['nullable', 'string', 'max:100'],
            'miscFees.*.amount' => ['nullable', 'numeric', 'min:0'],
            'installmentPlan' => ['array'],
            'installmentPlan.*.label' => ['nullable', 'string', 'max:100'],
            'installmentPlan.*.amount' => ['nullable', 'numeric', 'min:0'],
            'installmentPlan.*.due_date' => ['nullable', 'date'],
        ]);

        try {
            $this->activeAdmission = $admissions->updateFeePlan($this->activeAdmission, [
                'discount_amount' => (float) $this->discountAmount,
                'use_installment_plan' => $this->useInstallmentPlan,
                'misc_fees' => $this->miscFees,
                'installment_plan' => $this->useInstallmentPlan ? $this->installmentPlan : [],
            ], Auth::user());
        } catch (ValidationException $exception) {
            throw $exception;
        }

        Notification::make()
            ->title('Fee plan saved')
            ->body('Net fee is now ₹'.$this->admissionNetFee.'.')
            ->success()
            ->send();
    }

    /** @deprecated Use saveAdmissionFeePlan */
    public function saveAdmissionDiscount(AdmissionService $admissions): void
    {
        $this->saveAdmissionFeePlan($admissions);
    }

    public function loadDocumentsTab(): void
    {
        if ($this->licensed(LicenseFeature::Admissions)) {
            $this->loadAdmissionTab();
        }

        if ($this->documentsTabLoaded) {
            return;
        }

        $this->documentsTabLoaded = true;

        $admissionIds = $this->record->admissions()->pluck('id');

        $this->documents = Document::query()
            ->where('documentable_type', Admission::class)
            ->whereIn('documentable_id', $admissionIds)
            ->latest()
            ->get();
    }

    public function loadFeesTab(): void
    {
        abort_unless($this->userCanViewFees(), 403);

        if ($this->feesTabLoaded) {
            return;
        }

        try {
            $this->syncCatalogCourseFeeIfNeeded();
            $this->record->loadMissing(array_merge([
                'activeEnrollment.course',
                'activeEnrollment.feeStructure.installments',
                'activeEnrollment.feeStructure.penalties.feeInstallment',
                'activeEnrollment.feeStructure.discountSetBy',
                'activeEnrollment.feeStructure.discountEntries.grantedBy',
                'activeEnrollment.feeStructure.setBy',
                'activeEnrollment.feeStructure.history.changedBy',
            ], $this->miscChargesEagerLoadPaths()));
            $feeStructure = $this->record->activeEnrollment?->feeStructure;

            $this->installments = $feeStructure
                ? $feeStructure->installments
                    ->sortBy(fn (\App\Models\FeeInstallment $row): array => [
                        $row->due_date?->timestamp ?? PHP_INT_MAX,
                        $row->sort_order,
                        $row->id,
                    ])
                    ->values()
                : new Collection;
            $this->penalties = $feeStructure?->penalties ?? new Collection;
            $this->feeStructureHistory = $feeStructure
                ? $feeStructure->history()->with('changedBy')->orderByDesc('changed_at')->limit(20)->get()
                : new Collection;
            $this->loadPayments();
            $this->feesTabLoaded = true;
        } catch (\Throwable $exception) {
            $this->feesTabLoaded = false;

            Notification::make()
                ->title('Could not load fees tab')
                ->body(\App\Support\CrmLivewireErrors::messageFor($exception))
                ->danger()
                ->persistent()
                ->send();

            report($exception);
        }
    }

    public function openPayMiscCharge(int $chargeId): void
    {
        if ($this->record->status === StudentStatus::Dropped) {
            return;
        }

        $this->mountAction('addPayment', ['miscChargeId' => $chargeId]);
    }

    public function openPayInstallment(int $installmentId): void
    {
        abort_unless($this->userCan(CrmPermission::FeesCollect), 403);

        if ($this->record->status === StudentStatus::Dropped) {
            return;
        }

        $this->mountAction('addPayment', [
            'miscChargeId' => null,
            'installmentId' => $installmentId,
        ]);
    }

    public function openRequestPaymentCancel(int $paymentId): void
    {
        abort_unless($this->userCanRequestPaymentCancellation(), 403);

        $this->mountAction('requestPaymentCancel', ['paymentId' => $paymentId]);
    }

    /**
     * Mount-only action opened from the payment history row on the fees tab.
     * Filament v5 treats hidden actions as disabled and refuses to mount them,
     * so this must be resolved by method name instead of living in getHeaderActions().
     */
    public function requestPaymentCancelAction(): Action
    {
        return Action::make('requestPaymentCancel')
            ->label('Request cancel')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Request payment cancellation')
            ->modalDescription(function (array $arguments): string {
                $payment = Payment::query()->find((int) ($arguments['paymentId'] ?? 0));

                return $payment
                    ? 'Super Admin will review cancellation of '.$payment->receipt_number.' · ₹'.number_format((float) $payment->amount, 0).'. The payment stays on record as cancelled.'
                    : 'Super Admin will review this cancellation.';
            })
            ->modalSubmitActionLabel('Send to admin')
            ->modalWidth('lg')
            ->arguments(['paymentId' => null])
            ->form([
                Textarea::make('reason')
                    ->label('Why cancel this payment?')
                    ->placeholder('e.g. Wrong amount entered by mistake')
                    ->rows(3)
                    ->required()
                    ->minLength(3)
                    ->maxLength(500),
            ])
            ->action(function (array $data, array $arguments, PaymentCancellationService $cancellations): void {
                $this->submitPaymentCancellationRequest(
                    (int) ($arguments['paymentId'] ?? 0),
                    (string) ($data['reason'] ?? ''),
                    $cancellations,
                );
            });
    }

    public function submitMiscChargeAdjustmentRequest(
        int $chargeId,
        string $type,
        ?float $discountAmount,
        string $reason,
        FeeMiscChargeService $miscCharges,
        FeeMiscChargeAdjustmentService $adjustments,
    ): void {
        abort_unless($this->userCanRequestMiscAdjustment(), 403);

        $reason = trim($reason);

        if ($reason === '') {
            Notification::make()
                ->title('Reason required')
                ->body('Enter why this discount or waive-off is needed.')
                ->warning()
                ->send();

            return;
        }

        $charge = $miscCharges->resolveForStudent($this->record, $chargeId);

        try {
            $adjustmentType = FeeMiscChargeAdjustmentType::from($type);
            $adjustments->submitRequest($charge, Auth::user(), $adjustmentType, $discountAmount, $reason);

            $this->feesTabLoaded = false;
            $this->loadFeesTab();

            Notification::make()
                ->title('Request sent to admin')
                ->body('Super Admin will review your '.$adjustmentType->label().' request.')
                ->success()
                ->send();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not submit request')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }

    public function submitPaymentCancellationRequest(
        int $paymentId,
        string $reason,
        PaymentCancellationService $cancellations,
    ): void {
        abort_unless($this->userCanRequestPaymentCancellation(), 403);

        $reason = trim($reason);

        if ($reason === '') {
            Notification::make()
                ->title('Reason required')
                ->body('Enter why this payment should be cancelled.')
                ->warning()
                ->send();

            return;
        }

        $payment = Payment::query()
            ->whereKey($paymentId)
            ->where('student_id', $this->record->id)
            ->firstOrFail();

        try {
            $cancellations->submitRequest($payment, Auth::user(), $reason);

            $this->feesTabLoaded = false;
            $this->receiptsTabLoaded = false;
            $this->loadFeesTab();

            Notification::make()
                ->title('Cancel request sent')
                ->body('Super Admin will review cancellation of '.$payment->receipt_number.'.')
                ->success()
                ->send();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            Notification::make()
                ->title('Could not submit request')
                ->body(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }

    protected function userCanRequestPaymentCancellation(): bool
    {
        if (! PaymentCancellationRequest::schemaReady()) {
            return false;
        }

        if ($this->userIsSuperAdmin()) {
            return true;
        }

        return $this->userCan(CrmPermission::FeesCollect)
            || $this->userCan(CrmPermission::FeesAdjustStructure);
    }

    protected function latestActivePaymentId(): ?int
    {
        $feeStructure = $this->record->activeEnrollment?->feeStructure;

        if (! $feeStructure) {
            return null;
        }

        $id = Payment::query()
            ->active()
            ->where('fee_structure_id', $feeStructure->id)
            ->orderByDesc('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    protected function userCanRequestMiscAdjustment(): bool
    {
        if (! FeeMiscChargeAdjustmentRequest::schemaReady()) {
            return false;
        }

        if ($this->userIsSuperAdmin()) {
            return true;
        }

        return $this->userCan(CrmPermission::FeesWaivePenalty)
            || $this->userCan(CrmPermission::FeesAdjustStructure);
    }

    /**
     * @return list<string>
     */
    protected function miscChargesEagerLoadPaths(): array
    {
        if (FeeMiscChargeAdjustmentRequest::schemaReady()) {
            return ['activeEnrollment.feeStructure.miscCharges.adjustmentRequests.requestedBy'];
        }

        return ['activeEnrollment.feeStructure.miscCharges'];
    }

    protected function userIsSuperAdmin(): bool
    {
        return Auth::user()?->hasRole(RoleName::SuperAdmin->value) ?? false;
    }

    public function loadReceiptsTab(): void
    {
        abort_unless($this->userCanViewFees(), 403);

        if ($this->receiptsTabLoaded) {
            return;
        }

        $this->receiptsTabLoaded = true;
        $this->loadPayments();
    }

    protected function loadPayments(): void
    {
        $query = Payment::query()
            ->where('student_id', $this->record->id)
            ->with([
                'addedBy.staffProfile',
                'feeStructure.enrollment.course',
                'feeInstallment',
                'feeMiscCharge',
                'cancelledBy',
                'pendingCancellationRequest',
            ]);

        if (filled($this->paymentsMonth) && preg_match('/^\d{4}-\d{2}$/', $this->paymentsMonth)) {
            $start = \Illuminate\Support\Carbon::createFromFormat('Y-m', $this->paymentsMonth)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $query->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()]);
        }

        $this->paymentsTotal = (clone $query)->count();
        $perPage = CrmPagination::PER_PAGE;
        $this->paymentsLastPage = max(1, (int) ceil($this->paymentsTotal / $perPage));
        $this->paymentsPage = min(max(1, $this->paymentsPage), $this->paymentsLastPage);

        $this->payments = $query
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->forPage($this->paymentsPage, $perPage)
            ->get();
    }

    public function updatedPaymentsMonth(): void
    {
        $this->paymentsPage = 1;
        if ($this->feesTabLoaded || $this->receiptsTabLoaded) {
            $this->loadPayments();
        }
    }

    public function previousPaymentsPage(): void
    {
        $this->paymentsPage = max(1, $this->paymentsPage - 1);
        $this->loadPayments();
    }

    public function nextPaymentsPage(): void
    {
        $this->paymentsPage = min($this->paymentsLastPage, $this->paymentsPage + 1);
        $this->loadPayments();
    }

    public function loadAttendanceTab(): void
    {
        if (! $this->attendanceTabLoaded) {
            $this->attendanceTabLoaded = true;
            $this->cachedProfileSummary = null;
        }

        $this->refreshAttendanceTab();
    }

    public function updatedAttendanceMonth(): void
    {
        $this->attendancePage = 1;
        if ($this->attendanceTabLoaded) {
            $this->refreshAttendanceTab();
        }
    }

    public function previousAttendancePage(): void
    {
        $this->attendancePage = max(1, $this->attendancePage - 1);
        $this->refreshAttendanceTab();
    }

    public function nextAttendancePage(): void
    {
        $this->attendancePage = min($this->attendanceLastPage, $this->attendancePage + 1);
        $this->refreshAttendanceTab();
    }

    protected function refreshAttendanceTab(): void
    {
        $this->record->loadMissing(['activeBatchStudent.batch.trainer']);
        $this->activeBatch = $this->record->activeBatchStudent?->batch;

        if (! $this->activeBatch) {
            $this->attendanceRecords = new Collection;
            $this->attendancePercentage = null;
            $this->attendanceSummary = null;
            $this->attendanceTotal = 0;
            $this->attendanceLastPage = 1;

            return;
        }

        if (! filled($this->attendanceMonth) || ! preg_match('/^\d{4}-\d{2}$/', $this->attendanceMonth)) {
            $this->attendanceMonth = now()->format('Y-m');
        }

        $monthStart = \Illuminate\Support\Carbon::createFromFormat('Y-m', $this->attendanceMonth)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $query = Attendance::query()
            ->where('batch_id', $this->activeBatch->id)
            ->where('student_id', $this->record->id)
            ->whereBetween('attendance_date', [$monthStart->toDateString(), $monthEnd->toDateString()]);

        $this->attendanceTotal = (clone $query)->count();
        $perPage = CrmPagination::PER_PAGE;
        $this->attendanceLastPage = max(1, (int) ceil($this->attendanceTotal / $perPage));
        $this->attendancePage = min(max(1, $this->attendancePage), $this->attendanceLastPage);

        $this->attendanceRecords = $query
            ->with('markedBy:id,name')
            ->orderByDesc('attendance_date')
            ->forPage($this->attendancePage, $perPage)
            ->get();

        $this->attendanceSummary = app(AttendanceService::class)
            ->summaryForStudentInMonth($this->record, $this->attendanceMonth);
        $this->attendancePercentage = $this->attendanceSummary['percentage'] ?? null;
    }

    public function downloadAttendanceMonthPdf(ReportService $reports, ReportPdfService $pdf): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($this->userCan(CrmPermission::StudentsView), 403);

        if (! filled($this->attendanceMonth) || ! preg_match('/^\d{4}-\d{2}$/', $this->attendanceMonth)) {
            $this->attendanceMonth = now()->format('Y-m');
        }

        $from = \Illuminate\Support\Carbon::createFromFormat('Y-m', $this->attendanceMonth)->startOfMonth();
        $to = $from->copy()->endOfMonth();
        if ($to->isFuture()) {
            $to = now();
        }

        $data = $reports->generate(ReportType::AttendanceByStudent, [
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'student_id' => $this->record->id,
        ]);

        $summary = app(AttendanceService::class)->summaryForStudentInMonth($this->record, $this->attendanceMonth);
        if ($summary) {
            $data['title'] .= ' · '.$summary['percentage'].'% ('.$summary['credited_days'].'/'.$summary['expected_days'].' working days)';
        }

        $filename = 'attendance-'.$this->record->id.'-'.$this->attendanceMonth.'.pdf';

        return response()->streamDownload(
            fn () => print $pdf->generate($data),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function loadHomeworkTab(): void
    {
        if ($this->homeworkTabLoaded) {
            return;
        }

        $this->homeworkTabLoaded = true;
        $this->homeworkNotDoneThisWeek = app(HomeworkCheckService::class)
            ->notDoneCountThisWeek((int) $this->record->id);
        $this->homeworkDays = app(HomeworkSubmissionService::class)
            ->profileDaysForStudent($this->record);
    }

    public function openIdCardPreview(): void
    {
        if (! $this->record->activeEnrollment?->hasIdCard()) {
            return;
        }

        $this->showIdCardPreview = true;
    }

    public function closeIdCardPreview(): void
    {
        $this->showIdCardPreview = false;
    }

    public function generateIdCard(IdCardService $idCards): void
    {
        $enrollment = $this->record->activeEnrollment;

        if (! $enrollment?->canGenerateIdCard()) {
            Notification::make()
                ->title('ID card unavailable')
                ->body('At least one payment is required before generating an ID card.')
                ->warning()
                ->send();

            return;
        }

        $idCards->generateForEnrollment($enrollment, Auth::user());
        $this->refreshRecord();

        Notification::make()
            ->title('ID card generated')
            ->body("PDF ready for {$enrollment->enrollment_number}.")
            ->success()
            ->send();
    }

    public function regenerateIdCard(IdCardService $idCards): void
    {
        abort_unless($this->userCan(CrmPermission::StudentsEdit), 403);

        $enrollment = $this->record->activeEnrollment;

        if (! $enrollment) {
            return;
        }

        $idCards->generateForEnrollment($enrollment, Auth::user(), regenerate: true);
        $this->refreshRecord();

        Notification::make()
            ->title('ID card regenerated')
            ->body('Latest student photo and details applied.')
            ->success()
            ->send();
    }

    public function generateReceipt(int $paymentId, ReceiptService $receipts): void
    {
        abort_unless($this->userCan(CrmPermission::FeesCollect), 403);

        $payment = Payment::query()
            ->where('student_id', $this->record->id)
            ->findOrFail($paymentId);

        if ($payment->hasReceiptPdf()) {
            return;
        }

        $receipts->generateForPayment($payment, Auth::user());

        $this->feesTabLoaded = false;
        $this->receiptsTabLoaded = false;
        $this->updatedProfileTab();

        Notification::make()
            ->title('Receipt generated')
            ->body("PDF ready for {$payment->receipt_number}.")
            ->success()
            ->send();
    }

    public function regenerateReceipt(int $paymentId, ReceiptService $receipts): void
    {
        abort_unless($this->userCan(CrmPermission::FeesAdjustStructure), 403);

        $payment = Payment::query()
            ->where('student_id', $this->record->id)
            ->findOrFail($paymentId);

        $receipts->generateForPayment($payment, Auth::user(), regenerate: true);

        $this->feesTabLoaded = false;
        $this->receiptsTabLoaded = false;
        $this->updatedProfileTab();

        Notification::make()
            ->title('Receipt regenerated')
            ->body("Previous PDF removed. Latest copy ready for {$payment->receipt_number}.")
            ->success()
            ->send();
    }

    public function submitAdmissionForm(AdmissionService $admissions): void
    {
        $this->loadAdmissionTab();

        if (! $this->activeAdmission) {
            return;
        }

        $this->validate([
            'discountAmount' => ['nullable', 'numeric', 'min:0'],
            'uploadPhoto' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp'],
            'uploadAadhaar' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
            'uploadMarksheet' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
            'uploadSignature' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
        ]);

        try {
            $admissions->submitForm(
                $this->activeAdmission,
                [
                    'tenth_board' => $this->tenthBoard,
                    'tenth_percentage' => $this->tenthPercentage,
                    'twelfth_board' => $this->twelfthBoard,
                    'twelfth_percentage' => $this->twelfthPercentage,
                    'graduation' => $this->graduation,
                    'graduation_percentage' => $this->graduationPercentage,
                ],
                array_filter([
                    'photo' => $this->uploadPhoto,
                    'aadhaar' => $this->uploadAadhaar,
                    'marksheet' => $this->uploadMarksheet,
                    'signature' => $this->uploadSignature,
                ]),
                Auth::user(),
                $this->activeAdmission->canAdjustFees() ? (float) ($this->discountAmount ?? 0) : null,
            );
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $this->resetAdmissionUploads();
        app(StorageCleanupService::class)->pruneLivewireTempFiles(0);

        $this->refreshRecord();
        $this->admissionTabLoaded = false;
        $this->documentsTabLoaded = false;
        $this->loadAdmissionTab();

        Notification::make()
            ->title('Admission form submitted')
            ->body('Status updated to verification pending.')
            ->success()
            ->send();
    }

    protected function resetAdmissionUploads(): void
    {
        $this->uploadPhoto = null;
        $this->uploadAadhaar = null;
        $this->uploadMarksheet = null;
        $this->uploadSignature = null;
    }

    public function approveAdmission(AdmissionService $admissions): void
    {
        $this->loadAdmissionTab();

        if (! $this->activeAdmission) {
            return;
        }

        abort_unless(Auth::user()?->can('approve', $this->activeAdmission), 403);

        $enrollment = $admissions->approve($this->activeAdmission, Auth::user());

        $this->refreshRecord();
        $this->admissionTabLoaded = false;
        $this->feesTabLoaded = false;
        $this->loadAdmissionTab();
        $this->profileTab = 'fees';
        $this->loadFeesTab();

        Notification::make()
            ->title('Admission approved')
            ->body('Roll No. '.$enrollment->enrollment_number.' created. Set up fees in the Fees tab.')
            ->success()
            ->send();
    }

    public function returnAdmission(AdmissionService $admissions): void
    {
        $this->validate([
            'returnRemarks' => ['required', 'string', 'max:1000'],
        ]);

        $this->loadAdmissionTab();

        if (! $this->activeAdmission) {
            return;
        }

        abort_unless(Auth::user()?->can('returnForCorrection', $this->activeAdmission), 403);

        $admissions->returnForCorrection($this->activeAdmission, Auth::user(), $this->returnRemarks);

        $this->returnRemarks = '';
        $this->refreshRecord();
        $this->admissionTabLoaded = false;
        $this->loadAdmissionTab();

        Notification::make()
            ->title('Admission returned')
            ->body('Student can correct and resubmit the form.')
            ->warning()
            ->send();
    }

    protected function resolveAdmissionForDocuments(): ?Admission
    {
        $admission = $this->record->activeEnrollment?->admission
            ?? $this->record->admissions()->latest()->first();

        $admission?->load('documents');

        return $admission;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function saveEditedStudentProfile(
        array $data,
        StudentUpdateService $studentUpdates,
        EnrollmentPlacementService $placement,
        EnrollmentRollNumberService $rollNumbers,
        DocumentService $documents,
        IdCardService $idCards,
    ): void {
        $regenerateIdCard = (bool) ($data['regenerate_id_card'] ?? false);
        unset($data['regenerate_id_card']);

        $schoolName = array_key_exists('lead_school_name', $data) ? (string) ($data['lead_school_name'] ?? '') : null;
        $className = array_key_exists('lead_class_name', $data) ? (string) ($data['lead_class_name'] ?? '') : null;
        unset($data['lead_school_name'], $data['lead_class_name']);

        $documentFields = [
            'photo' => DocumentType::Photo,
            'aadhaar' => DocumentType::Aadhaar,
            'marksheet' => DocumentType::Marksheet,
            'signature' => DocumentType::Signature,
        ];

        $photoUpdated = false;
        $documentsUpdated = false;
        $admission = $this->resolveAdmissionForDocuments();

        if ($admission) {
            foreach ($documentFields as $field => $type) {
                if (filled($data[$field] ?? null)) {
                    $documents->storeFromFilamentUpload(
                        $admission,
                        $type,
                        $data[$field],
                        Auth::user(),
                    );
                    $documentsUpdated = true;

                    if ($field === 'photo') {
                        $photoUpdated = true;
                    }
                }

                unset($data[$field]);
            }

            if ($documentsUpdated) {
                app(StorageCleanupService::class)->pruneLivewireTempFiles(0);
                $this->documentsTabLoaded = false;
            }
        }

        $rollNumber = $data['enrollment_number'] ?? null;
        $courseId = isset($data['course_id']) ? (int) $data['course_id'] : null;
        $batchId = filled($data['batch_id'] ?? null) ? (int) $data['batch_id'] : null;
        $currentBatchId = $this->record->activeBatchStudent?->batch_id;
        unset($data['enrollment_number'], $data['course_id'], $data['batch_id']);

        $this->record = $studentUpdates->update($this->record, $data, Auth::user());

        if ($schoolName !== null || $className !== null) {
            $enquiry = $this->record->enquiries()->latest('id')->first();

            if ($enquiry instanceof \App\Models\Enquiry) {
                app(\App\Services\LeadBulkImportService::class)->assignLabels(
                    $enquiry,
                    $schoolName ?? '',
                    $className ?? '',
                );
            }
        }

        $enrollment = $this->record->activeEnrollment;
        $rollNumberChanged = false;
        $idCardRegenerated = false;
        $placementChanged = false;

        if ($enrollment && $courseId && $courseId !== (int) $enrollment->course_id) {
            $placement->updateCourse($enrollment, $courseId, Auth::user());
            $placementChanged = true;
            $enrollment = $this->record->fresh()->activeEnrollment;
        }

        if ($enrollment && $batchId && $batchId !== (int) $currentBatchId) {
            $placement->updateBatch($this->record->fresh(), $batchId, Auth::user());
            $placementChanged = true;
        }

        if ($enrollment && filled($rollNumber)) {
            $normalized = strtoupper(trim($rollNumber));

            if ($normalized !== $enrollment->enrollment_number) {
                $rollNumbers->update($enrollment, $normalized, Auth::user());
                $rollNumberChanged = true;
            }
        }

        if ($photoUpdated && $regenerateIdCard && $enrollment?->hasIdCard() && $enrollment->canGenerateIdCard()) {
            $idCards->generateForEnrollment($enrollment, Auth::user(), regenerate: true);
            $idCardRegenerated = true;
        }

        if ($photoUpdated || $documentsUpdated || $rollNumberChanged || $placementChanged) {
            $this->refreshRecord();
        }

        if ($placementChanged) {
            $this->feesTabLoaded = false;
            $this->attendanceTabLoaded = false;
        }

        $body = match (true) {
            $idCardRegenerated && $rollNumberChanged => 'Profile, documents, and roll number saved. ID card regenerated with the new photo.',
            $idCardRegenerated => 'Profile and documents saved. ID card regenerated with the new photo.',
            $rollNumberChanged && $photoUpdated => 'Profile, photo, and roll number saved successfully.',
            $rollNumberChanged => 'Profile and roll number saved successfully.',
            $placementChanged && $photoUpdated => 'Profile, class/batch, and photo saved successfully.',
            $placementChanged => 'Profile and class/batch saved successfully.',
            $photoUpdated => 'Photo updated. Turn on “Regenerate ID card” to refresh the PDF, or use Regenerate on the profile.',
            $documentsUpdated => 'Documents updated successfully.',
            default => 'Profile details saved successfully.',
        };

        Notification::make()
            ->title('Student updated')
            ->body($body)
            ->success()
            ->send();
    }

    protected function refreshRecord(): void
    {
        $this->record->refresh()->load([
            'enquiries.course',
            'activeEnrollment.course',
            'activeEnrollment.feeStructure',
            'activeEnrollment.admission.enquiry',
            'activeBatchStudent.batch.trainer',
            'latestDrop.batch.trainer',
            'latestDrop.droppedBy',
            'latestDrop.reactivatedBy',
        ]);

        $this->cachedProfileSummary = null;
    }

    protected function showInactiveStatusOnTimeline(): void
    {
        $this->profileTab = 'overview';
        $this->activityTimelineLoaded = false;
        $this->loadOverviewTab();
    }

    protected function syncCatalogCourseFeeIfNeeded(): bool
    {
        if (! $this->userCan(CrmPermission::FeesAdjustStructure)) {
            return false;
        }

        $enrollment = $this->record->activeEnrollment;

        if (! $enrollment?->feeStructure || ! $enrollment->course) {
            return false;
        }

        $synced = app(CourseFeeSyncService::class)->syncToCatalogIfNeeded(
            $enrollment->feeStructure,
            $enrollment->course,
            Auth::user(),
        );

        if (! $synced) {
            return false;
        }

        $this->record->load(array_merge([
            'activeEnrollment.course',
            'activeEnrollment.feeStructure.installments',
        ], $this->miscChargesEagerLoadPaths()));
        $this->cachedProfileSummary = null;

        return true;
    }

    protected function resolveVisitEnquiry(array $data): ?Enquiry
    {
        if (isset($data['enquiry_id'])) {
            return Enquiry::query()->find($data['enquiry_id']);
        }

        return $this->record->enquiries->first()
            ?? $this->record->activeEnrollment?->admission?->enquiry;
    }

    protected function getHeaderActions(): array
    {
        $isEnrolled = $this->record->activeEnrollment !== null;
        $primaryNames = $isEnrolled
            ? ['addPayment', 'reportStudent', 'editStudent']
            : ['addVisit', 'convertToAdmission', 'addPayment', 'editStudent'];

        $primary = [];
        $more = [];

        foreach ($this->studentProfileHeaderActionDefinitions() as $action) {
            if (in_array($action->getName(), $primaryNames, true)) {
                $primary[] = $action;

                continue;
            }

            $more[] = $action;
        }

        usort($primary, function (Action $a, Action $b) use ($primaryNames): int {
            return array_search($a->getName(), $primaryNames, true) <=> array_search($b->getName(), $primaryNames, true);
        });

        if ($more !== []) {
            $primary[] = ActionGroup::make($more)
                ->label('More')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->button()
                ->outlined()
                ->color('gray')
                ->dropdownPlacement('bottom-end')
                ->extraAttributes(['class' => 'fi-student-profile-more']);
        }

        return $primary;
    }

    /**
     * Compact in-card actions. Header actions stay registered so Filament modals still mount.
     *
     * @return array{primary: list<array{name: string, label: string, short: string, tone: string}>, more: list<array{name: string, label: string, danger: bool}>}
     */
    public function studentProfileDeskToolbar(): array
    {
        $primary = [];
        $more = [];

        foreach ($this->getHeaderActions() as $action) {
            if ($action instanceof ActionGroup) {
                foreach ($action->getFlatActions() as $child) {
                    if ($child->isHidden() || $child->getName() === 'sendExamMarksWhatsApp') {
                        continue;
                    }

                    $more[] = [
                        'name' => $child->getName(),
                        'label' => (string) $child->getLabel(),
                        'danger' => in_array($child->getName(), ['dropStudent', 'deleteStudent'], true),
                        'success' => $child->getName() === 'reinstateStudent',
                    ];
                }

                continue;
            }

            if ($action->isHidden() || $action->getName() === 'sendExamMarksWhatsApp') {
                continue;
            }

            $name = $action->getName();
            $label = (string) $action->getLabel();
            $primary[] = [
                'name' => $name,
                'label' => $label,
                'short' => match ($name) {
                    'addPayment' => 'Pay',
                    'reportStudent' => 'Report',
                    'editStudent' => 'Edit',
                    'addVisit' => 'Visit',
                    'convertToAdmission' => 'Admit',
                    default => $label,
                },
                'tone' => match ($name) {
                    'addPayment' => 'success',
                    'reportStudent' => 'warning',
                    'addVisit', 'convertToAdmission' => 'primary',
                    default => 'gray',
                },
                'click' => $name === 'reportStudent' ? 'openReportStudent' : null,
                'count' => $name === 'reportStudent'
                    ? app(StudentConductService::class)->countForStudent($this->record)
                    : null,
            ];
        }

        return [
            'primary' => $primary,
            'more' => $more,
        ];
    }

    /**
     * @return list<Action>
     */
    protected function studentProfileHeaderActionDefinitions(): array
    {
        return [
            Action::make('sendFeeReminder')
                ->label('Send fee reminder')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->button()
                ->color('warning')
                ->outlined()
                ->extraAttributes(WhatsAppSendUi::loadingAttributes())
                ->modalHeading('Send fee reminder on WhatsApp?')
                ->modalDescription(function (): string {
                    $preview = app(FeeReminderWhatsAppService::class)->previewForStudent($this->record);

                    if (! $preview) {
                        return 'No pending installment with a due date. Nothing will be sent.';
                    }

                    $mobile = $preview['mobile'] ?: 'no mobile on file';
                    $stage = \App\Enums\FeeReminderStage::tryFrom((string) $preview['stage'])?->label() ?? $preview['stage'];

                    return "To: {$mobile}\nStudent installment: {$preview['installment_label']}\nAmount: ₹{$preview['pending_amount']}\nDue: {$preview['due_date']}\nTemplate stage: {$stage}\n\nThis sends immediately (does not wait for the daily job).";
                })
                ->modalSubmitActionLabel('Send now')
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        $result = app(FeeReminderWhatsAppService::class)->sendManual(
                            $this->record,
                            Auth::user(),
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->title('Could not send fee reminder')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'Check WhatsApp automations and the parent mobile.')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Fee reminder queued')
                        ->body('Opening send progress. Do not click Send again.')
                        ->success()
                        ->send();

                    if ($url = WhatsAppSendUi::campaignViewUrl($result['campaign_id'] ?? null)) {
                        $this->redirect($url);
                    }
                })
                ->visible(fn (): bool => $this->profileTab === 'fees'
                    && $this->licensed(LicenseFeature::WhatsApp)
                    && $this->userCan(CrmPermission::FeesCollect)
                    && $this->record->activeEnrollment?->feeStructure !== null
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('sendExamMarksWhatsApp')
                ->label('Send marks on WhatsApp')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('success')
                ->extraAttributes(WhatsAppSendUi::loadingAttributes())
                ->requiresConfirmation()
                ->modalHeading(fn (array $arguments): string => $this->examMarksWhatsAppModalCopy($arguments)['heading'])
                ->modalSubmitActionLabel(fn (array $arguments): string => $this->examMarksWhatsAppModalCopy($arguments)['submit'])
                ->arguments(['groupKey' => null])
                ->modalDescription(fn (array $arguments): string => $this->examMarksWhatsAppModalCopy($arguments)['description'])
                ->action(function (array $arguments): void {
                    abort_unless($this->canSendExamMarksWhatsApp(), 403);

                    $groupKey = (string) ($arguments['groupKey'] ?? '');
                    $row = $this->examMarksRow($groupKey);
                    $service = app(ActivityMarksWhatsAppService::class);
                    $templateId = $service->resolveTemplateId();

                    if ($templateId === null) {
                        Notification::make()
                            ->title('Exam marks template not set')
                            ->body('Pick test_marks on WhatsApp → Automations → Exam marks, then try again.')
                            ->warning()
                            ->send();

                        return;
                    }

                    if (! $row || ! ($row['appeared'] ?? false)) {
                        Notification::make()
                            ->title('No marks for this test')
                            ->body('Save marks for this student first, then send WhatsApp.')
                            ->warning()
                            ->send();

                        return;
                    }

                    if (blank($this->record->mobile)) {
                        Notification::make()
                            ->title('No mobile number')
                            ->body('Add a parent mobile before sending.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        $date = $row['date'] ?? null;
                        $campaign = $service->queueMarksCampaign(
                            Auth::user(),
                            $templateId,
                            $groupKey,
                            (string) $row['label'],
                            $date instanceof \Illuminate\Support\Carbon ? $date->toDateString() : now()->toDateString(),
                            $this->record->id,
                        );
                    } catch (\Throwable $exception) {
                        Notification::make()
                            ->title('Could not queue WhatsApp')
                            ->body($exception instanceof \InvalidArgumentException || $exception instanceof \RuntimeException
                                ? $exception->getMessage()
                                : 'Check WhatsApp setup and that this student has a mobile number.')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('WhatsApp queued')
                        ->body('Opening send progress for this student. Do not click Send again.')
                        ->success()
                        ->send();

                    if ($url = WhatsAppSendUi::campaignViewUrl($campaign->id)) {
                        $this->redirect($url);
                    }
                })
                ->visible(fn (): bool => $this->canSendExamMarksWhatsApp()),
            Action::make('addVisit')
                ->label('Add Visit')
                ->icon('heroicon-o-plus-circle')
                ->button()
                ->color('primary')
                ->modalHeading('Add Visit')
                ->form(fn (): array => EnquiryFormSchema::addVisitFormFields(
                    $this->record->enquiries,
                    $this->record->activeEnrollment !== null,
                ))
                ->action(function (array $data): void {
                    $enquiry = $this->resolveVisitEnquiry($data);

                    if (! $enquiry) {
                        Notification::make()
                            ->title('No enquiry found')
                            ->body('Add an enquiry for this student before logging a visit.')
                            ->warning()
                            ->send();

                        return;
                    }

                    try {
                        app(VisitMeetingAssignmentService::class)->assignFromFormData(
                            $this->record,
                            $enquiry,
                            Auth::user(),
                            $data,
                        );
                    } catch (\Illuminate\Validation\ValidationException $exception) {
                        Notification::make()
                            ->title('Could not add visit')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                            ->danger()
                            ->send();

                        return;
                    }

                    $this->refreshRecord();

                    Notification::make()
                        ->title('Visit added')
                        ->body('Staff assigned with your handoff notes.')
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->licensed(LicenseFeature::Enquiries)
                    && $this->userCan(CrmPermission::LeadsCall)
                    && ($this->record->enquiries->isNotEmpty() || $this->record->activeEnrollment !== null)
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('addEnquiry')
                ->label('Add Enquiry')
                ->icon('heroicon-o-document-plus')
                ->button()
                ->color('primary')
                ->outlined()
                ->form(EnquiryFormSchema::forExistingStudent(Auth::id()))
                ->action(function (array $data) {
                    app(EnquiryService::class)->createForExistingStudent(
                        $this->record,
                        $data,
                        Auth::user(),
                        LeadSource::WalkIn,
                    );

                    $this->refreshRecord();

                    Notification::make()
                        ->title('Enquiry added')
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->licensed(LicenseFeature::Enquiries)
                    && $this->userCan(CrmPermission::LeadsCall)
                    && $this->record->enquiries()->doesntExist()
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('convertToAdmission')
                ->label('Convert to Admission')
                ->icon('heroicon-o-arrow-right-circle')
                ->button()
                ->color('primary')
                ->modalHeading('Convert to Admission')
                ->modalDescription(function (ConvertToAdmissionPresenter $presenter): string {
                    return $presenter->modalDescription(
                        $presenter->convertibleEnquiries($this->record),
                    );
                })
                ->fillForm(function (ConvertToAdmissionPresenter $presenter): array {
                    $convertible = $presenter->convertibleEnquiries($this->record);

                    return ConvertToAdmissionFormSchema::initialState($convertible, $presenter);
                })
                ->form(function (ConvertToAdmissionPresenter $presenter): array {
                    $convertible = $presenter->convertibleEnquiries($this->record);

                    if ($convertible->isEmpty()) {
                        return [];
                    }

                    return ConvertToAdmissionFormSchema::fields($convertible, $presenter);
                })
                ->before(function (array $data, Action $action): void {
                    if (! ConvertToAdmissionFormSchema::canSubmit($data)) {
                        $courseId = (int) ($data['course_id'] ?? 0);
                        $course = \App\Models\Course::query()->find($courseId);

                        if (! $course || ! InstituteProfile::isEnrollableCourseId($courseId)) {
                            Notification::make()
                                ->title('No section for this class')
                                ->body('Add a section under Academics → Classes for the current school year, or pick a listed programme.')
                                ->danger()
                                ->send();
                        } elseif ((float) $course->fee <= 0) {
                            Notification::make()
                                ->title('Course fee not set')
                                ->body('Update the fee for this class under Academics → Classes before converting.')
                                ->danger()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Select a course')
                                ->body('Choose the programme for admission before submitting.')
                                ->warning()
                                ->send();
                        }

                        $action->halt();
                    }
                })
                ->action(function (array $data, ConvertToAdmissionPresenter $presenter, AdmissionService $admissions): void {
                    $convertible = $presenter->convertibleEnquiries($this->record);

                    if ($convertible->isEmpty()) {
                        return;
                    }

                    $enquiryId = $data['enquiry_id'] ?? $presenter->defaultEnquiryId($convertible);
                    $enquiry = Enquiry::query()->findOrFail($enquiryId);

                    $admission = $admissions->convert(
                        $this->record,
                        $enquiry,
                        Auth::user(),
                        [
                            'course_id' => (int) $data['course_id'],
                        ],
                    );

                    $this->refreshRecord();
                    $this->profileTab = 'documents';
                    $this->admissionTabLoaded = false;
                    $this->documentsTabLoaded = false;
                    $this->loadDocumentsTab();

                    Notification::make()
                        ->title('Converted to admission')
                        ->body("Admission {$admission->admission_number} for {$admission->enquiry?->course?->name}. Set fees via Adjust Fees after approval.")
                        ->success()
                        ->send();
                })
                ->visible(fn (ConvertToAdmissionPresenter $presenter): bool => $this->licensed(LicenseFeature::Admissions)
                    && $this->userCan(CrmPermission::AdmissionsView)
                    && $presenter->convertibleEnquiries($this->record)->isNotEmpty()
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('setAdmissionFeePlan')
                ->label('Set fee plan')
                ->icon('heroicon-o-banknotes')
                ->button()
                ->color('warning')
                ->outlined()
                ->modalHeading('Admission fee plan')
                ->modalDescription('Set discount, misc charges, and installments before approval. Amounts must total the net fee.')
                ->modalWidth('2xl')
                ->fillForm(function (): array {
                    $this->loadAdmissionTab();
                    $admission = $this->activeAdmission ?? $this->record->admissions()
                        ->whereDoesntHave('enrollment')
                        ->with(['enquiry.course', 'miscFees', 'installmentPlans'])
                        ->latest()
                        ->first();

                    if (! $admission) {
                        return [];
                    }

                    return AdmissionFeePlanFormSchema::initialStateForAdmission($admission);
                })
                ->form(function (): array {
                    $this->loadAdmissionTab();
                    $admission = $this->activeAdmission ?? $this->record->admissions()
                        ->whereDoesntHave('enrollment')
                        ->with(['enquiry.course', 'miscFees', 'installmentPlans'])
                        ->latest()
                        ->first();

                    if (! $admission) {
                        return [];
                    }

                    return AdmissionFeePlanFormSchema::fieldsForAdmission($admission);
                })
                ->extraModalFooterActions([
                    Action::make('fillAdmissionInstallmentBalance')
                        ->label('Fill balance on last row')
                        ->color('gray')
                        ->action(function (Action $action): void {
                            $livewire = $action->getLivewire();
                            $mounted = $livewire->mountedActionsData[0] ?? [];

                            if (! is_array($mounted)) {
                                return;
                            }

                            $net = AdmissionFeePlanFormSchema::resolveNetFeeFromArray($mounted);
                            $plan = $mounted['installment_plan'] ?? [];

                            if ($plan === [] || $net <= 0) {
                                return;
                            }

                            $livewire->mountedActionsData[0]['installment_plan'] = FeePlanCalculator::fillBalanceOnLastRow($plan, $net);
                            $livewire->mountedActionsData[0]['use_installment_plan'] = true;
                        }),
                ])
                ->modalSubmitAction(function (Action $action): Action {
                    return $action
                        ->label('Save fee plan')
                        ->disabled(function (): bool {
                            $mounted = $this->mountedActionsData[0] ?? [];

                            if (! is_array($mounted)) {
                                return true;
                            }

                            if ((float) ($this->activeAdmission?->course_fee ?? $this->record->admissions()->latest()->value('course_fee') ?? 0) <= 0) {
                                return true;
                            }

                            return ! FeePlanSubmissionGuard::canSubmitConvert($mounted);
                        });
                })
                ->before(function (array $data, Action $action): void {
                    FeePlanSubmissionGuard::assertConvertable($data, $action);
                })
                ->action(function (array $data, AdmissionService $admissions): void {
                    abort_unless($this->canManageAdmissionFeePlan, 403);
                    $this->loadAdmissionTab();

                    if (! $this->activeAdmission) {
                        return;
                    }

                    $this->activeAdmission = $admissions->updateFeePlan($this->activeAdmission, $data, Auth::user());
                    $this->admissionTabLoaded = false;
                    $this->loadAdmissionTab();

                    Notification::make()
                        ->title('Fee plan saved')
                        ->body('Net fee is now ₹'.$this->admissionNetFee.'.')
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->canManageAdmissionFeePlan
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('assignBatch')
                ->label('Assign Batch')
                ->icon('heroicon-o-user-group')
                ->button()
                ->color('gray')
                ->outlined()
                ->form([
                    Select::make('batch_id')
                        ->label('Batch')
                        ->options(function (): array {
                            $courseId = $this->record->activeEnrollment?->course_id;

                            if (! $courseId) {
                                return [];
                            }

                            return Batch::query()
                                ->where('status', BatchStatus::Active)
                                ->where('course_id', $courseId)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->default(fn (): ?int => $this->record->activeBatchStudent?->batch_id)
                        ->searchable()
                        ->required()
                        ->native(false)
                        ->helperText('Only one active batch per student. Assigning a new batch deactivates the previous one.'),
                ])
                ->action(function (array $data, BatchService $batches): void {
                    abort_unless($this->userCan(CrmPermission::AcademicsManage), 403);

                    $batch = Batch::query()->findOrFail($data['batch_id']);
                    $batches->assign($this->record, $batch, Auth::user());

                    $this->refreshRecord();
                    $this->attendanceTabLoaded = false;
                    $this->loadAttendanceTab();

                    Notification::make()
                        ->title('Batch assigned')
                        ->body("{$this->record->name} is now in {$batch->name}.")
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->userCan(CrmPermission::AcademicsManage)
                    && $this->record->activeEnrollment !== null
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('reportStudent')
                ->label('Report student')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('warning')
                ->button()
                ->action(function (): void {
                    $this->openReportStudent();
                })
                ->visible(fn (): bool => app(StudentConductService::class)->canRecordStudent(Auth::user(), $this->record)),
            Action::make('reinstateStudent')
                ->label('Make active')
                ->icon('heroicon-o-user-plus')
                ->color('success')
                ->button()
                ->modalHeading('Make this student active again?')
                ->modalDescription('They go back to the old class. They show again in class attendance, new homework, and campaigns.')
                ->modalSubmitActionLabel('Make active')
                ->action(function (): void {
                    app(StudentDropService::class)->reinstate($this->record, Auth::user());

                    $this->refreshRecord();
                    $this->showInactiveStatusOnTimeline();

                    Notification::make()
                        ->title('Student is active')
                        ->body($this->record->name.' is back in the class.')
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->record->status === StudentStatus::Dropped
                    && app(StudentDropService::class)->canDrop(Auth::user())),
            Action::make('dropStudent')
                ->label('Make inactive')
                ->icon('heroicon-o-user-minus')
                ->color('danger')
                ->button()
                ->modalHeading('Mark this student inactive?')
                ->modalDescription('They leave the live class list, class attendance, and new homework. Pick the date and time this starts. Old records from before that moment stay on this page.')
                ->modalSubmitActionLabel('Make inactive')
                ->form([
                    DateTimePicker::make('inactive_at')
                        ->label('Inactive from')
                        ->default(fn () => now())
                        ->required()
                        ->seconds(false)
                        ->native(false)
                        ->maxDate(now())
                        ->helperText('Opens as today and the current time. You can choose an earlier date and time.'),
                    Select::make('reason_type')
                        ->label('Reason')
                        ->options(InactiveReason::options())
                        ->required()
                        ->live()
                        ->native(false),
                    Select::make('course_subject_id')
                        ->label('Subject')
                        ->options(fn (): array => app(StudentDropService::class)->subjectChoices($this->record))
                        ->visible(fn (Get $get): bool => $get('reason_type') === InactiveReason::Academics->value)
                        ->required(fn (Get $get): bool => $get('reason_type') === InactiveReason::Academics->value)
                        ->live()
                        ->searchable()
                        ->native(false)
                        ->helperText('Subjects from this student’s class.'),
                    Placeholder::make('subject_teacher_name')
                        ->label('Subject teacher')
                        ->visible(fn (Get $get): bool => $get('reason_type') === InactiveReason::Academics->value && filled($get('course_subject_id')))
                        ->content(fn (Get $get): string => app(StudentDropService::class)->subjectTeacherLabel(
                            $this->record,
                            (int) $get('course_subject_id'),
                        )),
                    Textarea::make('reason')
                        ->label(fn (Get $get): string => $get('reason_type') === InactiveReason::Other->value
                            ? 'Write the reason'
                            : 'Brief summary')
                        ->required()
                        ->minLength(10)
                        ->maxLength(1000)
                        ->rows(3)
                        ->helperText(fn (Get $get): string => $get('reason_type') === InactiveReason::Other->value
                            ? 'Write the full reason in a few words.'
                            : 'A few words on what happened. This is saved with the reason you picked.'),
                ])
                ->action(function (array $data): void {
                    app(StudentDropService::class)->drop(
                        $this->record,
                        Auth::user(),
                        (string) ($data['reason'] ?? ''),
                        $data['inactive_at'] ?? null,
                        (string) ($data['reason_type'] ?? ''),
                        filled($data['course_subject_id'] ?? null) ? (int) $data['course_subject_id'] : null,
                    );

                    $this->refreshRecord();
                    $this->showInactiveStatusOnTimeline();

                    Notification::make()
                        ->title('Student marked inactive')
                        ->body($this->record->name.' is marked Inactive. The old class name stays on this page.')
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->record->status === StudentStatus::Enrolled
                    && $this->record->activeEnrollment !== null
                    && app(StudentDropService::class)->canDrop(Auth::user())),
            Action::make('addPayment')
                ->label('Add Payment')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->button()
                ->modalHeading('Add payment')
                ->modalWidth('lg')
                ->arguments(['miscChargeId' => null, 'installmentId' => null])
                ->form(function (array $arguments): array {
                    $feeStructure = $this->record->activeEnrollment?->feeStructure;

                    if (! $feeStructure) {
                        return [];
                    }

                    $miscChargeId = filled($arguments['miscChargeId'] ?? null)
                        ? (int) $arguments['miscChargeId']
                        : null;
                    $installmentId = filled($arguments['installmentId'] ?? null)
                        ? (int) $arguments['installmentId']
                        : null;

                    return AddPaymentFormSchema::fields($feeStructure, $miscChargeId, $installmentId);
                })
                ->action(function (array $data, array $arguments, PaymentService $payments): void {
                    abort_unless($this->userCan(CrmPermission::FeesCollect), 403);

                    $feeStructure = $this->record->activeEnrollment?->feeStructure;

                    if (! $feeStructure) {
                        return;
                    }

                    $proof = $data['proof_image'] ?? null;

                    if (is_array($proof)) {
                        $proof = $proof[0] ?? null;
                    }

                    $payment = ($data['payment_target'] ?? 'tuition') === 'misc'
                        ? $payments->addMisc(
                            $feeStructure,
                            $this->record,
                            app(FeeMiscChargeService::class)->resolveForStudent(
                                $this->record,
                                (int) ($data['fee_misc_charge_id'] ?? $arguments['miscChargeId'] ?? 0),
                            ),
                            $data,
                            (string) $proof,
                            Auth::user(),
                        )
                        : $payments->add(
                            $feeStructure,
                            $this->record,
                            $data,
                            (string) $proof,
                            Auth::user(),
                        );

                    app(StorageCleanupService::class)->pruneLivewireTempFiles(0);

                    $this->refreshRecord();
                    $this->feesTabLoaded = false;
                    $this->receiptsTabLoaded = false;
                    $this->profileTab = 'fees';
                    $this->loadFeesTab();
                    $this->refreshRecord();

                    $body = "Receipt {$payment->receipt_number} · ₹".number_format((float) $payment->amount, 0).' · PDF generated';
                    $isMiscPayment = ($data['payment_target'] ?? 'tuition') === 'misc';

                    if ($payment->shortfallSummary()) {
                        $body .= ' · '.$payment->shortfallSummary();
                    }

                    if (! $isMiscPayment && Payment::query()->active()->where('fee_structure_id', $feeStructure->id)->whereNull('fee_misc_charge_id')->count() === 1) {
                        $body .= ' · ID card generated';
                    }

                    Notification::make()
                        ->title($isMiscPayment ? 'Misc payment recorded' : 'Payment recorded')
                        ->body($body)
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->licensed(LicenseFeature::Fees)
                    && $this->userCan(CrmPermission::FeesCollect)
                    && $this->record->activeEnrollment?->feeStructure !== null
                    && (float) ($this->record->activeEnrollment->feeStructure->totalCollectiblePending() ?? 0) > 0
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('adjustFees')
                ->label('Adjust Fees')
                ->icon('heroicon-o-calculator')
                ->color('warning')
                ->button()
                ->modalHeading('Adjust fee structure')
                ->modalDescription('Change discount, add misc charges, or reschedule installments. Reason is only needed when discount changes.')
                ->modalWidth('2xl')
                ->fillForm(function (): array {
                    $feeStructure = $this->record->activeEnrollment?->feeStructure;

                    if (! $feeStructure) {
                        return [];
                    }

                    return AdjustFeeStructureFormSchema::initialState($feeStructure);
                })
                ->form(function (): array {
                    $feeStructure = $this->record->activeEnrollment?->feeStructure;

                    if (! $feeStructure) {
                        return [];
                    }

                    return AdjustFeeStructureFormSchema::fields($feeStructure);
                })
                ->extraModalFooterActions([
                    Action::make('fillAdjustInstallmentBalance')
                        ->label('Fill balance on last row')
                        ->color('gray')
                        ->action(function (Action $action): void {
                            $livewire = $action->getLivewire();
                            $mounted = $livewire->mountedActionsData[0] ?? [];
                            $feeStructure = $livewire->record->activeEnrollment?->feeStructure;

                            if (! is_array($mounted) || ! $feeStructure) {
                                return;
                            }

                            $feeStructure->loadMissing('miscCharges');
                            $miscTotal = $feeStructure->miscChargesTotal();
                            $target = AdjustFeeStructureFormSchema::scheduleTargetFromMounted(
                                $feeStructure,
                                $mounted,
                                $miscTotal,
                            );
                            $plan = $mounted['installment_plan'] ?? [];

                            if ($plan === []) {
                                return;
                            }

                            $livewire->mountedActionsData[0]['installment_plan'] = FeePlanCalculator::fillBalanceOnLastRow($plan, $target);
                            $livewire->mountedActionsData[0]['reschedule_installments'] = true;
                        }),
                ])
                ->modalSubmitAction(function (Action $action): Action {
                    return $action
                        ->label('Save fee changes')
                        ->disabled(function (): bool {
                            $mounted = $this->mountedActionsData[0] ?? [];
                            $feeStructure = $this->record->activeEnrollment?->feeStructure;

                            if (! is_array($mounted) || ! $feeStructure) {
                                return false;
                            }

                            return ! FeePlanSubmissionGuard::canSubmitAdjustFees($mounted, $feeStructure);
                        });
                })
                ->before(function (array $data, Action $action): void {
                    $feeStructure = $this->record->activeEnrollment?->feeStructure;

                    if ($feeStructure) {
                        FeePlanSubmissionGuard::assertAdjustFees($data, $feeStructure, $action);
                    }
                })
                ->action(function (array $data, FeeStructureService $fees, FeeMiscChargeService $miscCharges): void {
                    abort_unless($this->userCan(CrmPermission::FeesAdjustStructure), 403);

                    $feeStructure = $this->record->activeEnrollment?->feeStructure;

                    if (! $feeStructure) {
                        return;
                    }

                    $newMiscCharges = AdjustFeeStructureFormSchema::resolveNewMiscCharges($data);

                    $fees->updateByAdmin(
                        $feeStructure,
                        AdjustFeeStructureFormSchema::resolveForSave($feeStructure, $data),
                        Auth::user(),
                    );

                    foreach ($newMiscCharges as $row) {
                        $miscCharges->addSeparateCharge(
                            $feeStructure,
                            $row['label'],
                            $row['amount'],
                            $row['due_date'],
                            Auth::user(),
                        );
                    }

                    $this->refreshRecord();
                    $this->feesTabLoaded = false;
                    $this->loadFeesTab();

                    $body = 'Fee structure saved.';

                    if ($newMiscCharges !== []) {
                        $body = count($newMiscCharges) === 1
                            ? '1 misc charge added. Student can pay it via Add Payment.'
                            : count($newMiscCharges).' misc charges added. Student can pay them via Add Payment.';
                    }

                    Notification::make()
                        ->title('Fees updated')
                        ->body($body)
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => $this->licensed(LicenseFeature::Fees)
                    && $this->userCan(CrmPermission::FeesAdjustStructure)
                    && $this->record->activeEnrollment?->feeStructure !== null
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('editStudent')
                ->label('Edit')
                ->icon('heroicon-o-pencil-square')
                ->button()
                ->color('gray')
                ->outlined()
                ->modalHeading('Edit student details')
                ->modalWidth('2xl')
                ->form(function (): array {
                    $admission = $this->resolveAdmissionForDocuments();
                    $fields = StudentProfileFormSchema::forEdit(
                        $this->record->activeEnrollment !== null,
                        $this->record->id,
                        $admission,
                        $this->record->activeEnrollment?->hasIdCard() ?? false,
                        $this->record->activeEnrollment,
                    );

                    if ($this->record->activeEnrollment === null) {
                        $fields[] = TextInput::make('lead_school_name')
                            ->label('Current school')
                            ->maxLength(255);
                        $fields[] = TextInput::make('lead_class_name')
                            ->label('Class')
                            ->maxLength(50);
                    }

                    return $fields;
                })
                ->fillForm(function (): array {
                    $enquiry = $this->record->enquiries()->with(['schoolTag', 'classTag'])->latest('id')->first();

                    return [
                    'name' => $this->record->name,
                    'father_name' => $this->record->father_name,
                    'date_of_birth' => $this->record->date_of_birth,
                    'gender' => $this->record->gender?->value,
                    'mobile' => CrmAccess::canViewStudentMobile(Auth::user()) ? $this->record->mobile : null,
                    'alternate_mobile' => CrmAccess::canViewStudentMobile(Auth::user()) ? $this->record->alternate_mobile : null,
                    'address' => $this->record->address,
                    'city' => $this->record->city,
                    'state' => $this->record->state,
                    'pincode' => $this->record->pincode,
                    'category' => $this->record->category?->value,
                    'course_id' => $this->record->activeEnrollment?->course_id,
                    'batch_id' => $this->record->activeBatchStudent?->batch_id,
                    'enrollment_number' => $this->record->activeEnrollment?->enrollment_number,
                    'custom_data' => $this->record->custom_data ?? [],
                    'lead_school_name' => $enquiry?->schoolTag?->name,
                    'lead_class_name' => $enquiry?->classTag?->name,
                    ];
                })
                ->action(function (
                    array $data,
                    StudentUpdateService $studentUpdates,
                    EnrollmentPlacementService $placement,
                    EnrollmentRollNumberService $rollNumbers,
                    DocumentService $documents,
                    IdCardService $idCards,
                ): void {
                    try {
                        $this->saveEditedStudentProfile(
                            $data,
                            $studentUpdates,
                            $placement,
                            $rollNumbers,
                            $documents,
                            $idCards,
                        );
                    } catch (\Illuminate\Validation\ValidationException $exception) {
                        Notification::make()
                            ->title('Could not save profile')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'Please check the form.')
                            ->danger()
                            ->send();
                    } catch (\Illuminate\Database\QueryException $exception) {
                        report($exception);

                        $duplicateMobile = str_contains(strtolower($exception->getMessage()), 'students_mobile_unique')
                            || (str_contains(strtolower($exception->getMessage()), 'duplicate')
                                && str_contains(strtolower($exception->getMessage()), 'mobile'));

                        Notification::make()
                            ->title('Could not save profile')
                            ->body($duplicateMobile
                                ? 'This mobile is already registered to another student.'
                                : 'Something went wrong while saving. Please try again.')
                            ->danger()
                            ->send();
                    } catch (\Throwable $exception) {
                        report($exception);

                        Notification::make()
                            ->title('Could not save profile')
                            ->body('Something went wrong while saving. Please try again.')
                            ->danger()
                            ->send();
                    }
                })
                ->visible(fn (): bool => $this->userCan(CrmPermission::StudentsEdit)
                    && $this->record->status !== StudentStatus::Dropped),
            Action::make('pullFacePhoto')
                ->label('Face Photo')
                ->icon('heroicon-o-camera')
                ->button()
                ->color('gray')
                ->outlined()
                ->requiresConfirmation()
                ->modalHeading('Pull enrollment photo from Face Platform')
                ->modalDescription('This will download the face enrollment photo from the attendance kiosk and set it as the student\'s profile photo.')
                ->action(function (): void {
                    $enrollment = $this->record->activeEnrollment;

                    if (! $enrollment) {
                        Notification::make()->title('No active enrollment')->warning()->send();

                        return;
                    }

                    $client = app(FaceVerifyClient::class);

                    try {
                        $jpeg = $client->getStudentPhoto($enrollment->enrollment_number);
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Face API error')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    if ($jpeg === null || $jpeg === '') {
                        Notification::make()
                            ->title('No face photo available')
                            ->body('This student has not enrolled their face on the kiosk yet.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $tmpPath = tempnam(sys_get_temp_dir(), 'face_') . '.jpg';
                    file_put_contents($tmpPath, $jpeg);

                    $uploaded = new \Illuminate\Http\UploadedFile($tmpPath, 'face-enrollment.jpg', 'image/jpeg', null, true);

                    $admission = $enrollment->admission;

                    if (! $admission) {
                        @unlink($tmpPath);
                        Notification::make()->title('No admission found for active enrollment')->warning()->send();

                        return;
                    }

                    try {
                        app(DocumentService::class)->store($admission, DocumentType::Photo, $uploaded, Auth::user());
                    } catch (\Throwable $e) {
                        @unlink($tmpPath);
                        Notification::make()
                            ->title('Could not save photo')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }

                    @unlink($tmpPath);
                    $this->refreshRecord();

                    Notification::make()
                        ->title('Face photo saved')
                        ->body('The kiosk enrollment photo is now the student\'s profile photo.')
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => (bool) config('face_verify.enabled', false)
                    && $this->record->activeEnrollment !== null
                    && $this->record->status !== StudentStatus::Dropped
                    && $this->userCan(CrmPermission::StudentsEdit)),
            Action::make('deleteStudent')
                ->label('Delete Student')
                ->icon('heroicon-o-trash')
                ->button()
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Permanently delete '.$this->record->name.'?')
                ->modalDescription(function (): string {
                    $mobile = filled($this->record->mobile)
                        ? CrmAccess::studentMobileLabel(Auth::user(), $this->record->mobile)
                        : 'no mobile on file';

                    return 'This permanently removes the student profile, enquiries, admissions, enrollments, fees, payments, attendance, and related records. '
                        .'The mobile number ('.$mobile.') will be freed for reuse. This cannot be undone.';
                })
                ->modalSubmitActionLabel('Yes, delete permanently')
                ->action(function (StudentProfileDeleteService $deletes): void {
                    $name = $this->record->name;
                    $mobile = $this->record->mobile;

                    try {
                        $deletes->delete($this->record, Auth::user());
                    } catch (\Illuminate\Validation\ValidationException $exception) {
                        Notification::make()
                            ->title('Could not delete student')
                            ->body(collect($exception->errors())->flatten()->first() ?? 'Only Super Admin can delete students.')
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Student deleted')
                        ->body(
                            filled($mobile)
                                ? $name.' was permanently deleted. Mobile '.$mobile.' is free to use again.'
                                : $name.' was permanently deleted.'
                        )
                        ->success()
                        ->send();

                    $this->redirect(StudentSearchPage::getUrl());
                })
                ->visible(fn (): bool => $this->userIsSuperAdmin()),
        ];
    }

    protected function pendingCallMatchesStudent(int $studentId): bool
    {
        return (int) $this->record->id === $studentId;
    }

    protected function logCallTargetStudent(): ?Student
    {
        return $this->record;
    }

    protected function studentForCloseMeeting(): Student
    {
        return $this->record;
    }

    protected function afterMeetingClosed(): void
    {
        $this->refreshRecord();
        $this->visitsTabLoaded = false;
        $this->casesTabLoaded = false;
        $this->cachedProfileSummary = null;
        $this->loadVisitsTab();
        $this->loadCasesTab();
    }

    public function submitLogCall(CallLogService $callLog): void
    {
        $wasCaseCall = (bool) $this->logCallStudentCaseId;

        if (! $this->persistLogCall($this->record, $callLog)) {
            return;
        }

        $this->showLogCallModal = false;
        $this->resetLogCallForm();
        $this->refreshRecord();
        $this->callsTabLoaded = false;
        $this->visitsTabLoaded = false;
        $this->casesTabLoaded = false;
        $this->cachedProfileSummary = null;
        $this->loadCallsTab();
        $this->loadVisitsTab();
        $this->loadCasesTab();
        $this->profileTab = $wasCaseCall ? 'cases' : 'calls';

        Notification::make()
            ->title('Call logged')
            ->body('Call saved under your name in the Calls tab.')
            ->success()
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->extraAttributes(['class' => 'fi-student-profile-page'])
            ->components([
            View::make('filament.pages.partials.student-profile-report-modal')
                ->viewData(fn (): array => [
                    'showReportStudent' => $this->showReportStudent,
                    'record' => $this->record,
                    'studentName' => $this->record->name,
                    'reportCount' => app(StudentConductService::class)->countForStudent($this->record),
                    'conductTabLoaded' => $this->conductTabLoaded,
                    'conductRecords' => $this->conductRecords,
                    'conductTypeOptions' => ConductTypeOptions::formOptions(),
                    'conductFineChoice' => $this->conductFineChoice,
                    'canDeleteConduct' => $this->record->status !== StudentStatus::Dropped
                        && app(StudentConductService::class)->canDelete(Auth::user()),
                ]),
            View::make('filament.pages.partials.close-meeting-modal')
                ->viewData(fn (): array => [
                    'showCloseMeetingModal' => $this->showCloseMeetingModal,
                    'isEnrolledStudent' => $this->record->activeEnrollment !== null,
                    'campusOutcomeOptions' => $this->closeMeetingCampusOutcomeOptions(),
                    'visitStatusOptions' => $this->closeMeetingVisitStatusOptions(),
                    'callingStaffOptions' => $this->closeMeetingCallingStaffOptions(),
                    'closeMeetingStatus' => $this->closeMeetingStatus,
                    'closeMeetingCallingMode' => $this->closeMeetingCallingMode,
                    'closeMeetingResolutionMode' => $this->closeMeetingResolutionMode,
                    'closeMeetingExistingCaseId' => $this->closeMeetingExistingCaseId,
                    'caseTypeOptions' => $this->closeMeetingCaseTypeOptions(),
                    'openCasesForMeeting' => $this->showCloseMeetingModal && $this->record->activeEnrollment
                        ? StudentCase::query()
                            ->where('student_id', $this->record->id)
                            ->where('status', \App\Enums\StudentCaseStatus::Open)
                            ->orderByDesc('opened_at')
                            ->get(['id', 'case_number', 'title'])
                        : collect(),
                ]),
            View::make('filament.pages.partials.log-call-modal')
                ->viewData(fn (): array => [
                    'showLogCallModal' => $this->showLogCallModal,
                    'logCallForm' => $this->logCallForm,
                    'logCallContext' => $this->logCallContext,
                    'logCallStep' => $this->logCallStep,
                    'logCallSteps' => $this->logCallSteps(),
                    'logCallStepError' => $this->logCallStepError,
                    'showCustomFollowUpDate' => $this->showCustomFollowUpDate,
                    'showCustomFollowUpTime' => $this->showCustomFollowUpTime,
                    'logCallModalMode' => $this->logCallStudentCaseId ? 'case' : 'profile',
                    'logCallLeadName' => $this->record->name,
                    'logCallLeadPhone' => CrmAccess::canViewStudentMobile(Auth::user())
                        ? $this->record->mobile
                        : null,
                    'logCallCaseNumber' => $this->logCallStudentCaseId
                        ? StudentCase::query()->find($this->logCallStudentCaseId)?->case_number
                        : null,
                ]),
            View::make('filament.pages.partials.student-id-card-preview-modal')
                ->viewData(fn (): array => [
                    'record' => $this->record,
                    'showIdCardPreview' => $this->showIdCardPreview,
                ]),
            View::make('filament.pages.partials.student-profile-header')
                ->viewData(fn (): array => [
                    'record' => $this->record,
                    'profile' => $this->profileSummary(),
                    'siblings' => app(StudentMobileService::class)
                        ->siblingsOf($this->record)
                        ->filter(fn (Student $sibling): bool => app(BatchStaffAssignmentService::class)->canViewStudent(Auth::user(), $sibling))
                        ->values(),
                ]),
            Tabs::make('Student Profile')
                ->livewireProperty('profileTab')
                ->scrollable()
                ->extraAttributes(['class' => 'fi-student-profile-tabs'])
                ->tabs([
                    'overview' => Tab::make('Overview')
                        ->icon('heroicon-o-squares-2x2')
                        ->schema([
                            View::make('filament.pages.partials.student-profile-overview')
                                ->viewData(fn (): array => [
                                    'record' => $this->record,
                                    'enquiries' => $this->record->enquiries,
                                    'profile' => $this->profileSummary(),
                                    'activityTimeline' => $this->activityTimeline,
                                    'activityTimelineHasMore' => $this->activityTimelineHasMore,
                                    'activityTimelineLoaded' => $this->activityTimelineLoaded,
                                ]),
                        ]),
                    'visits' => Tab::make('Visits')
                        ->icon('heroicon-o-calendar-days')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::Enquiries)
                            && ! $this->viewerIsClassTeacherOnly())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-visits')
                                ->viewData(fn (): array => [
                                    'visitsTabLoaded' => $this->visitsTabLoaded,
                                    'leadTimeline' => $this->leadTimeline,
                                    'record' => $this->record,
                                    'canAddVisit' => $this->licensed(LicenseFeature::Enquiries)
                                        && $this->userCan(CrmPermission::LeadsCall)
                                        && ($this->record->enquiries->isNotEmpty() || $this->record->activeEnrollment !== null)
                                        && $this->record->status !== StudentStatus::Dropped,
                                ]),
                        ]),
                    'calls' => Tab::make('Calls')
                        ->icon('heroicon-o-phone')
                        ->visible(fn (): bool => $this->userCanViewCallLog())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-calls')
                                ->viewData(fn (): array => [
                                    'callsTabLoaded' => $this->callsTabLoaded,
                                    'calls' => $this->calls,
                                    'callRecordings' => $this->callRecordings,
                                    'callAudio' => $this->callAudio,
                                    'callAudioDirection' => $this->callAudioDirection,
                                    'callIntelligenceEnabled' => app(CallIntelligenceClient::class)->enabled(),
                                ]),
                        ]),
                    'cases' => Tab::make('Cases')
                        ->icon('heroicon-o-briefcase')
                        ->badge(fn (): ?string => $this->record->activeEnrollment && $this->userCan(CrmPermission::CasesView)
                            ? (string) app(StudentCaseService::class)->openCountForStudent($this->record) ?: null
                            : null)
                        ->visible(fn (): bool => $this->record->activeEnrollment !== null
                            && $this->licensed(LicenseFeature::Cases)
                            && $this->userCan(CrmPermission::CasesView)
                            && ! $this->viewerIsClassTeacherOnly())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-cases')
                                ->viewData(fn (): array => [
                                    'casesTabLoaded' => $this->casesTabLoaded,
                                    'cases' => $this->cases,
                                    'expandedCaseId' => $this->expandedCaseId,
                                    'caseTransferNote' => $this->caseTransferNote,
                                    'caseTransferAssigneeId' => $this->caseTransferAssigneeId,
                                    'caseClosingNote' => $this->caseClosingNote,
                                    'staffOptions' => StudentCaseService::activeStaffOptions(),
                                    'caseService' => app(StudentCaseService::class),
                                    'viewer' => Auth::user(),
                                    'canOpenCaseAsAdmin' => $this->record->status !== StudentStatus::Dropped
                                        && app(StudentCaseService::class)->canOpenAsAdmin(Auth::user(), $this->record),
                                    'showOpenCaseForm' => $this->showOpenCaseForm,
                                    'openCaseType' => $this->openCaseType,
                                    'openCaseTitle' => $this->openCaseTitle,
                                    'openCaseSummary' => $this->openCaseSummary,
                                    'openCaseAssigneeId' => $this->openCaseAssigneeId,
                                    'openCaseHandoffNote' => $this->openCaseHandoffNote,
                                    'caseUpdateBody' => $this->caseUpdateBody,
                                    'caseActionPanel' => $this->caseActionPanel,
                                    'editingCaseNoteId' => $this->editingCaseNoteId,
                                    'editingCaseNoteBody' => $this->editingCaseNoteBody,
                                    'showEditCaseForm' => $this->showEditCaseForm,
                                    'editCaseTitle' => $this->editCaseTitle,
                                    'editCaseSummary' => $this->editCaseSummary,
                                    'editCaseClosingNote' => $this->editCaseClosingNote,
                                    'caseTypeOptions' => CampusVisitPurpose::options(),
                                ]),
                        ]),
                    'certificates' => Tab::make('Certificates')
                        ->icon('heroicon-o-document-check')
                        ->visible(fn (): bool => $this->record->activeEnrollment !== null
                            && $this->licensed(LicenseFeature::Certificates)
                            && $this->userCan(CrmPermission::CertificatesView))
                        ->schema([
                            View::make('filament.pages.partials.student-profile-certificates')
                                ->viewData(fn (): array => [
                                    'certificatesTabLoaded' => $this->certificatesTabLoaded,
                                    'certificates' => $this->certificates,
                                    'canIssue' => $this->record->status !== StudentStatus::Dropped
                                        && $this->userCan(CrmPermission::CertificatesIssue),
                                    'typeOptions' => CertificateType::options(),
                                    'profileCertificateType' => $this->profileCertificateType,
                                    'profileCertificateRemarks' => $this->profileCertificateRemarks,
                                ]),
                        ]),
                    'parent_updates' => Tab::make('Parent updates')
                        ->icon('heroicon-o-bell-alert')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::WhatsApp)
                            && $this->userCan(CrmPermission::WhatsappFeeNotices))
                        ->schema([
                            View::make('filament.pages.partials.student-profile-parent-updates')
                                ->viewData(fn (): array => [
                                    'parentUpdatesTabLoaded' => $this->parentUpdatesTabLoaded,
                                    'parentFeeNotices' => $this->parentFeeNotices,
                                ]),
                        ]),
                    'messages' => Tab::make('Messages')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::WhatsApp)
                            && $this->userCanAny(
                                CrmPermission::WhatsappInbox,
                                CrmPermission::WhatsappOps,
                                CrmPermission::WhatsappCampaigns,
                            ))
                        ->schema([
                            View::make('filament.pages.partials.student-profile-messages')
                                ->viewData(fn (): array => $this->whatsAppMessagesViewData()),
                        ]),
                    'documents' => Tab::make('Documents')
                        ->icon('heroicon-o-folder')
                        ->visible(fn (): bool => ! $this->viewerIsClassTeacherOnly())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-documents')
                                ->viewData(fn (): array => [
                                    'showAdmissionSection' => $this->licensed(LicenseFeature::Admissions),
                                    'admissionTabLoaded' => $this->admissionTabLoaded,
                                    'activeAdmission' => $this->activeAdmission,
                                    'record' => $this->record,
                                    'documentsTabLoaded' => $this->documentsTabLoaded,
                                    'documents' => $this->documents,
                                ]),
                        ]),
                    'fees' => Tab::make('Fees')
                        ->icon('heroicon-o-banknotes')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::Fees)
                            && $this->record->activeEnrollment !== null
                            && $this->userCanViewFees())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-fees')
                                ->viewData(fn (): array => [
                                    'record' => $this->record->loadMissing(array_merge([
                                        'activeEnrollment.course',
                                        'activeEnrollment.feeStructure.installments',
                                    ], $this->miscChargesEagerLoadPaths())),
                                    'feesTabLoaded' => $this->feesTabLoaded,
                                    'payments' => $this->payments,
                                    'paymentsMonth' => $this->paymentsMonth,
                                    'paymentsPage' => $this->paymentsPage,
                                    'paymentsTotal' => $this->paymentsTotal,
                                    'paymentsLastPage' => $this->paymentsLastPage,
                                    'paymentsPerPage' => CrmPagination::PER_PAGE,
                                    'installments' => $this->installments,
                                    'nextInstallment' => $this->record->activeEnrollment?->feeStructure
                                        ? app(\App\Services\FeeInstallmentService::class)
                                            ->firstPayableInstallment($this->record->activeEnrollment->feeStructure)
                                        : null,
                                    'penalties' => $this->penalties,
                                    'feeStructureHistory' => $this->feeStructureHistory,
                                    'canCollectFees' => $this->userCan(CrmPermission::FeesCollect),
                                    'canRequestMiscAdjustment' => $this->userCanRequestMiscAdjustment(),
                                    'canRequestPaymentCancellation' => $this->record->status !== StudentStatus::Dropped
                                        && $this->userCanRequestPaymentCancellation(),
                                    'latestActivePaymentId' => $this->latestActivePaymentId(),
                                    'paymentCancellationsUrl' => PaymentCancellationRequestsPage::getUrl(),
                                    'adjustmentsUrl' => MiscChargeAdjustmentRequestsPage::getUrl(),
                                    'canReviewMiscAdjustments' => $this->userIsSuperAdmin(),
                                    'canReviewPaymentCancellations' => $this->userIsSuperAdmin(),
                                    'discountSummary' => app(FeeDiscountHistoryService::class)->studentSummary($this->record),
                                    'discountTimeline' => app(FeeDiscountHistoryService::class)->studentTimeline($this->record),
                                ]),
                        ]),
                    'receipts' => Tab::make('Receipts')
                        ->icon('heroicon-o-receipt-percent')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::Fees)
                            && $this->record->activeEnrollment !== null
                            && $this->userCanViewFees())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-receipts')
                                ->viewData(fn (): array => [
                                    'receiptsTabLoaded' => $this->receiptsTabLoaded,
                                    'payments' => $this->payments,
                                    'canCollectFees' => $this->userCan(CrmPermission::FeesCollect),
                                    'canAdjustFees' => $this->userCan(CrmPermission::FeesAdjustStructure),
                                ]),
                        ]),
                    'attendance' => Tab::make('Attendance')
                        ->icon('heroicon-o-clipboard-document-check')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::Attendance)
                            && $this->record->activeEnrollment !== null)
                        ->schema([
                            View::make('filament.pages.partials.student-profile-attendance')
                                ->viewData(fn (): array => [
                                    'attendanceTabLoaded' => $this->attendanceTabLoaded,
                                    'activeBatch' => $this->activeBatch,
                                    'attendanceRecords' => $this->attendanceRecords,
                                    'attendancePercentage' => $this->attendancePercentage,
                                    'attendanceSummary' => $this->attendanceSummary,
                                    'attendanceMonth' => $this->attendanceMonth,
                                    'attendancePage' => $this->attendancePage,
                                    'attendanceTotal' => $this->attendanceTotal,
                                    'attendanceLastPage' => $this->attendanceLastPage,
                                    'attendancePerPage' => CrmPagination::PER_PAGE,
                                    'student' => $this->record,
                                ]),
                        ]),
                    'homework' => Tab::make('Homework')
                        ->icon('heroicon-o-book-open')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::Homework)
                            && $this->record->activeBatchStudent !== null)
                        ->schema([
                            View::make('filament.pages.partials.student-profile-homework')
                                ->viewData(fn (): array => [
                                    'homeworkTabLoaded' => $this->homeworkTabLoaded,
                                    'notDoneThisWeek' => $this->homeworkNotDoneThisWeek,
                                    'days' => $this->homeworkDays,
                                ]),
                        ]),
                    'topics' => Tab::make('Topics')
                        ->icon('heroicon-o-queue-list')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::TeacherTracking)
                            && $this->studentHasFinalTopics())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-topics')
                                ->viewData(fn (): array => [
                                    'topicsTabLoaded' => $this->topicsTabLoaded,
                                    'groups' => $this->sectionTopicGroups,
                                ]),
                        ]),
                    'activities' => Tab::make('Exams')
                        ->icon('heroicon-o-academic-cap')
                        ->visible(fn (): bool => $this->licensed(LicenseFeature::Marks)
                            && $this->record->activeEnrollment !== null
                            && $this->enabledActivityTypes()->isNotEmpty())
                        ->schema([
                            View::make('filament.pages.partials.student-profile-activities-hub')
                                ->viewData(fn (): array => [
                                    'activityTypes' => $this->enabledActivityTypes(),
                                    'selectedSlug' => $this->activitySubTab,
                                    'loaded' => $this->activityTabLoaded,
                                    'records' => $this->activityRecords,
                                    'student' => $this->record,
                                    'canEditExamMarks' => $this->canEditExamMarks(),
                                    'canSendExamMarksWhatsApp' => $this->canSendExamMarksWhatsApp(),
                                    'examMarksEditGroupKey' => $this->examMarksEditGroupKey,
                                    'examMarksDraft' => $this->examMarksDraft,
                                ]),
                        ]),
                ]),
        ]);
    }
}

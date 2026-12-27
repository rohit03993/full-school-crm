<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ConfirmsDuplicateExamSend;
use App\Enums\BatchStatus;
use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use App\Exports\ActivityMarksImportTemplateExport;
use App\Models\AcademicSession;
use App\Models\ActivityType;
use App\Models\Batch;
use App\Models\WhatsAppTemplate;
use App\Services\ActivityMarksBulkImportService;
use App\Services\ExamWindowService;
use App\Services\ActivityMarksImportColumnMapper;
use App\Services\ActivityMarksWhatsAppService;
use App\Services\StudentImportFileReader;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\ExamSubjectCatalog;
use App\Support\WhatsAppSendUi;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

class BulkActivityMarksImportPage extends Page
{
    use ConfirmsDuplicateExamSend;
    use WithFileUploads;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::uploadMarksExcel();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::uploadMarksExcel();
    }

    protected static ?int $navigationSort = 55;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_ACADEMICS;

    public function getSubheading(): ?string
    {
        if ($this->isLockedToExistingExam()) {
            return 'Only students in this file are overwritten.';
        }

        return 'Name, date, then the file.';
    }

    public int $step = 1;

    public ?int $academicSessionId = null;

    public ?int $activityTypeId = null;

    public string $testName = '';

    public ?string $sessionDate = null;

    public float $defaultMaxMarks = 100;

    public bool $limitToBatch = false;

    public ?int $batchId = null;

    public ?TemporaryUploadedFile $uploadFile = null;

    public string $storedFilePath = '';

    public string $originalFilename = '';

    /**
     * @var list<string|null>
     */
    public array $fileHeaders = [];

    /**
     * @var list<list<string|null>>
     */
    public array $fileRows = [];

    /**
     * @var array{roll_column: int|null, subject_columns: list<int>}
     */
    public array $columnMapping = [
        'roll_column' => null,
        'subject_columns' => [],
    ];

    /**
     * @var array<int, string>
     */
    public array $subjectLabels = [];

    /**
     * @var array<int, float|int|string>
     */
    public array $subjectMaxMarks = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $previewPayload = null;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $importResult = null;

    public ?int $whatsappTemplateId = null;

    public ?string $importError = null;

    public bool $updatingExistingExam = false;

    public ?string $existingTestKey = null;

    public function mount(): void
    {
        $this->academicSessionId = AcademicSession::current()?->id;
        $this->sessionDate = request()->query('date', now()->toDateString());
        $this->updatingExistingExam = request()->boolean('existing');
        $existingKey = trim((string) request()->query('test_key', ''));
        $this->existingTestKey = $existingKey !== '' && ! str_contains($existingKey, '|')
            ? $existingKey
            : null;

        if (filled(request()->query('test_name'))) {
            $this->testName = (string) request()->query('test_name');
        }

        $activityTypeId = request()->integer('activity_type_id');

        if ($activityTypeId > 0) {
            $this->activityTypeId = $activityTypeId;
        }

        $batchId = request()->integer('batch_id');

        if ($batchId > 0) {
            $this->batchId = $batchId;
            $this->limitToBatch = true;
        }

        $this->whatsappTemplateId = app(ActivityMarksWhatsAppService::class)->defaultTemplate()?->id;
    }

    /**
     * @param  array<string, scalar|null>  $params
     */
    public static function urlForTest(
        string $testName,
        ?int $activityTypeId = null,
        ?int $batchId = null,
        ?string $sessionDate = null,
        ?string $existingTestKey = null,
    ): string {
        $params = array_filter([
            'test_name' => $testName,
            'activity_type_id' => $activityTypeId,
            'batch_id' => $batchId,
            'date' => $sessionDate,
            'existing' => 1,
            'test_key' => ($existingTestKey !== null && $existingTestKey !== '' && ! str_contains($existingTestKey, '|'))
                ? $existingTestKey
                : null,
        ], fn (mixed $value): bool => filled($value));

        $base = static::getUrl();

        return $params === [] ? $base : $base.'?'.http_build_query($params);
    }

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Marks)) {
            return false;
        }

        if (! CrmAccess::can(Auth::user(), CrmPermission::MarksImport)) {
            return false;
        }

        return app(ExamWindowService::class)->assignedSubjectScope(Auth::user()) === null;
    }

    public function isLockedToExistingExam(): bool
    {
        return $this->updatingExistingExam && filled($this->existingTestKey);
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        return Excel::download(
            new ActivityMarksImportTemplateExport,
            'marks-import-template.xlsx',
        );
    }

    public function parseFileAndContinue(
        StudentImportFileReader $reader,
        ActivityMarksImportColumnMapper $mapper,
    ): void {
        $rules = [
            'activityTypeId' => 'required|exists:activity_types,id',
            'testName' => 'required|string|max:255',
            'sessionDate' => 'required|date',
            'defaultMaxMarks' => 'required|numeric|min:1|max:9999',
            'uploadFile' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ];

        if ($this->limitToBatch) {
            $rules['batchId'] = 'required|exists:batches,id';
        }

        $this->validate($rules);

        $activityType = ActivityType::query()->find($this->activityTypeId);

        if (! $activityType) {
            Notification::make()
                ->title('Exam type not found')
                ->body('The selected exam type is no longer available.')
                ->warning()
                ->send();

            return;
        }

        if (! $activityType->supportsScoring()) {
            Notification::make()
                ->title('Exam type cannot record marks')
                ->body('Choose a type with marks enabled, or create one with “Records marks & scores”.')
                ->danger()
                ->send();

            return;
        }

        if ($this->storedFilePath) {
            $reader->deleteStoredFile($this->storedFilePath);
        }

        $parsed = $reader->storeAndParse($this->uploadFile, detectMarksHeaderRow: true);

        $this->storedFilePath = $parsed['path'];
        $this->originalFilename = $this->uploadFile->getClientOriginalName();
        $this->fileHeaders = $parsed['headers'];
        $this->fileRows = $parsed['rows'];
        $this->columnMapping = $mapper->guess($this->fileHeaders);
        $this->normalizeColumnMapping();
        $this->syncSubjectMappingFromFile();
        $this->previewPayload = null;
        $this->importResult = null;
        $this->importError = null;
        $this->uploadFile = null;
        $this->step = 2;
    }

    public function buildPreview(ActivityMarksBulkImportService $importService): void
    {
        $this->normalizeColumnMapping();
        $this->syncSubjectMappingFromFile();

        $missing = app(ActivityMarksImportColumnMapper::class)->missingRequiredFields($this->columnMapping);

        if ($missing !== []) {
            Notification::make()
                ->title('Column mapping incomplete')
                ->body('Map: '.implode(', ', $missing))
                ->danger()
                ->send();

            return;
        }

        $this->previewPayload = $importService->buildPreview(
            $this->fileHeaders,
            $this->fileRows,
            $this->columnMapping,
            $this->academicSessionId,
            $this->limitToBatch ? $this->batchId : null,
            $this->defaultMaxMarks,
            $this->subjectMaxMarks,
            $this->subjectLabels,
        );

        $this->step = 3;
    }

    public function runImport(ActivityMarksBulkImportService $importService): void
    {
        if (! is_array($this->previewPayload)) {
            Notification::make()
                ->title('Preview missing')
                ->body('Go back and preview the file again before importing.')
                ->warning()
                ->send();

            return;
        }

        if (($this->previewPayload['ready_count'] ?? 0) === 0) {
            Notification::make()
                ->title('Nothing to import')
                ->body('Fix validation errors in the preview first.')
                ->warning()
                ->send();

            return;
        }

        try {
            $activityType = ActivityType::query()->find($this->activityTypeId);

            if (! $activityType) {
                Notification::make()
                    ->title('Exam type not found')
                    ->body('The selected exam type is no longer available.')
                    ->warning()
                    ->send();

                return;
            }

            $this->importResult = $importService->import(
                Auth::user(),
                $activityType,
                $this->testName,
                (string) $this->sessionDate,
                $this->defaultMaxMarks,
                $this->previewPayload['rows'],
                $this->previewPayload['subject_max_marks'] ?? [],
                $this->existingTestKey,
                $this->previewPayload['subject_practical_meta'] ?? [],
            );

            $this->step = 4;
            $this->previewPayload = null;
            $this->fileRows = [];
            $this->fileHeaders = [];

            Notification::make()
                ->title('Marks imported')
                ->body(($this->importResult['marks_saved'] ?? 0).' mark(s) saved for '.($this->importResult['students'] ?? 0).' student(s).')
                ->success()
                ->duration(10000)
                ->send();
        } catch (\Throwable $exception) {
            report($exception);

            $this->importError = config('app.debug')
                ? $exception->getMessage()
                : 'Import failed. Check the file and try again.';

            Notification::make()
                ->title('Import failed')
                ->body($this->importError)
                ->danger()
                ->persistent()
                ->send();
        }
    }

    public function queueWhatsAppCampaign(ActivityMarksWhatsAppService $marksWhatsApp): void
    {
        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)
            || ! CrmAccess::canSendExamMarksWhatsApp(Auth::user())) {
            Notification::make()
                ->title('You cannot send exam marks on WhatsApp')
                ->warning()
                ->send();

            return;
        }

        $templateId = $marksWhatsApp->resolveTemplateId($this->whatsappTemplateId);

        if ($templateId === null) {
            Notification::make()
                ->title('Exam marks template not set')
                ->body('Pick test_marks on WhatsApp → Automations → Exam marks, then try again.')
                ->warning()
                ->send();

            return;
        }

        if (! is_array($this->importResult) || blank($this->importResult['test_key'] ?? null)) {
            Notification::make()
                ->title('Import result missing')
                ->body('Import marks first, then send WhatsApp messages.')
                ->warning()
                ->send();

            return;
        }

        try {
            $campaign = $marksWhatsApp->queueMarksCampaign(
                Auth::user(),
                $templateId,
                (string) $this->importResult['test_key'],
                (string) $this->importResult['test_name'],
                (string) $this->importResult['session_date'],
            );

            Notification::make()
                ->title('WhatsApp queued')
                ->body('Opening send progress. Keep this tab open — do not click Send again.')
                ->success()
                ->duration(8000)
                ->send();

            if ($url = WhatsAppSendUi::campaignViewUrl($campaign->id)) {
                $this->redirect($url);
            }
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Could not queue campaign')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }

    public function startOver(StudentImportFileReader $reader): void
    {
        $reader->deleteStoredFile($this->storedFilePath);

        $this->reset([
            'step',
            'uploadFile',
            'storedFilePath',
            'originalFilename',
            'fileHeaders',
            'fileRows',
            'columnMapping',
            'subjectMaxMarks',
            'subjectLabels',
            'previewPayload',
            'importResult',
            'importError',
            'whatsappTemplateId',
            'testName',
            'limitToBatch',
            'batchId',
        ]);

        $this->step = 1;
        $this->defaultMaxMarks = 100;
        $this->academicSessionId = AcademicSession::current()?->id;
        $this->sessionDate = now()->toDateString();
        $this->columnMapping = [
            'roll_column' => null,
            'subject_columns' => [],
        ];
        $this->subjectMaxMarks = [];
    }

    public function updatedColumnMapping(): void
    {
        $this->normalizeColumnMapping();
        $this->syncSubjectMappingFromFile();
    }

    /**
     * Keep roll column 0 valid (Laravel filled(0) is false) and drop it from subject ticks.
     */
    protected function normalizeColumnMapping(): void
    {
        $roll = $this->columnMapping['roll_column'] ?? null;
        $this->columnMapping['roll_column'] = ($roll === null || $roll === '')
            ? null
            : (int) $roll;

        $subjects = array_values(array_unique(array_map(
            'intval',
            $this->columnMapping['subject_columns'] ?? [],
        )));
        $rollColumn = $this->columnMapping['roll_column'];

        if ($rollColumn !== null) {
            $subjects = array_values(array_filter(
                $subjects,
                fn (int $index): bool => $index !== $rollColumn,
            ));
        }

        $this->columnMapping['subject_columns'] = $subjects;
    }

    protected function syncSubjectMappingFromFile(): void
    {
        $this->syncSubjectLabelsFromMapping();
        $this->syncSubjectMaxMarksFromMapping();
    }

    protected function syncSubjectLabelsFromMapping(): void
    {
        $activeColumns = array_map('intval', $this->columnMapping['subject_columns'] ?? []);
        $labels = [];

        foreach ($activeColumns as $columnIndex) {
            $existing = trim((string) ($this->subjectLabels[$columnIndex] ?? $this->subjectLabels[(string) $columnIndex] ?? ''));
            $resolved = ExamSubjectCatalog::resolveLabelAndPart($this->fileHeaders[$columnIndex] ?? null);
            $labels[$columnIndex] = $existing !== ''
                ? $existing
                : match ($resolved['part']) {
                    'theory' => $resolved['subject'].' Theory',
                    'practical' => $resolved['subject'].' Practical',
                    default => $resolved['subject'],
                };
        }

        $this->subjectLabels = $labels;
    }

    protected function syncSubjectMaxMarksFromMapping(): void
    {
        $activeColumns = array_map('intval', $this->columnMapping['subject_columns'] ?? []);
        $defaults = ExamSubjectCatalog::defaultMaxMarksForColumns(
            $this->fileHeaders,
            $activeColumns,
            $this->defaultMaxMarks,
        );

        foreach ($defaults as $columnIndex => $maxMarks) {
            if (! array_key_exists($columnIndex, $this->subjectMaxMarks)
                && ! array_key_exists((string) $columnIndex, $this->subjectMaxMarks)) {
                $this->subjectMaxMarks[$columnIndex] = $maxMarks;
            }
        }

        $activeColumns = array_map('intval', $this->columnMapping['subject_columns'] ?? []);

        $this->subjectMaxMarks = collect($this->subjectMaxMarks)
            ->filter(fn (mixed $value, int|string $key): bool => in_array((int) $key, $activeColumns, true))
            ->mapWithKeys(fn (mixed $value, int|string $key): array => [(int) $key => (float) $value])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function sessionOptions(): array
    {
        return AcademicSession::query()
            ->where('is_active', true)
            ->orderByDesc('starts_on')
            ->get()
            ->mapWithKeys(fn (AcademicSession $session): array => [$session->id => $session->selectLabel()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function activityTypeOptions(): array
    {
        return ActivityType::query()
            ->enabled()
            ->ordered()
            ->get()
            ->filter(fn (ActivityType $type): bool => $type->supportsScoring())
            ->mapWithKeys(fn (ActivityType $type): array => [$type->id => $type->name])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function batchOptions(): array
    {
        return Batch::query()
            ->where('status', BatchStatus::Active)
            ->with('course')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Batch $batch): array => [$batch->id => $batch->selectLabel()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function whatsappTemplateOptions(): array
    {
        return WhatsAppTemplate::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.bulk-activity-marks-import')
                ->viewData(fn (): array => [
                    'step' => $this->step,
                    'limitToBatch' => $this->limitToBatch,
                    'sessionOptions' => $this->sessionOptions(),
                    'activityTypeOptions' => $this->activityTypeOptions(),
                    'batchOptions' => $this->batchOptions(),
                    'whatsappTemplateOptions' => $this->whatsappTemplateOptions(),
                    'defaultMarksTemplateName' => app(ActivityMarksWhatsAppService::class)->defaultTemplateName(),
                    'examMarksAutomationsUrl' => ManageWhatsAppSettings::getUrl(['automation' => 'exam-marks']),
                    'canSendWhatsApp' => FeatureGate::enabled(LicenseFeature::WhatsApp)
                        && CrmAccess::canSendExamMarksWhatsApp(Auth::user()),
                    'showDuplicateExamWarning' => $this->showDuplicateExamWarning,
                    'sendReportUrl' => ParentMessageSendsPage::canAccess()
                        ? ParentMessageSendsPage::getUrl()
                        : null,
                    'whatsappSendHistory' => filled($this->importResult['test_key'] ?? null)
                        ? app(ActivityMarksWhatsAppService::class)->classSheetSendHistory((string) $this->importResult['test_key'])
                        : [
                            'eligible_now' => 0,
                            'has_prior_class_send' => false,
                            'button_label' => 'Queue WhatsApp to all students with marks',
                            'sends' => [],
                        ],
                    'fileHeaders' => $this->fileHeaders,
                    'columnMapping' => $this->columnMapping,
                    'subjectMaxMarks' => $this->subjectMaxMarks,
                    'subjectLabels' => $this->subjectLabels,
                    'previewPayload' => $this->previewPayload,
                    'importResult' => $this->importResult,
                    'uploadFileName' => $this->uploadFile?->getClientOriginalName(),
                    'maxRows' => StudentImportFileReader::MAX_ROWS,
                    'importError' => $this->importError,
                    'updatingExistingExam' => $this->updatingExistingExam,
                    'lockExamIdentity' => $this->isLockedToExistingExam(),
                    'existingTestKey' => $this->existingTestKey,
                    'testName' => $this->testName,
                    'sessionDate' => $this->sessionDate,
                    'activityTypeId' => $this->activityTypeId,
                    'defaultMaxMarks' => $this->defaultMaxMarks,
                ]),
        ]);
    }
}

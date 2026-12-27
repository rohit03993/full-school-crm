<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\RoleName;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use App\Models\LeadImport;
use App\Models\User;
use App\Services\LeadBulkColumnMapper;
use App\Services\LeadBulkImportService;
use App\Services\StudentImportFileReader;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\LeadBulkImportFields;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

class BulkLeadImportPage extends Page
{
    use RequiresCrmPermission;
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $slug = 'bulk-upload-leads';

    protected static ?int $navigationSort = 50;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public int $step = 1;

    public ?TemporaryUploadedFile $uploadFile = null;

    public string $originalFilename = '';

    public string $sourceName = '';

    public int $rowCount = 0;

    public bool $hitRowLimit = false;

    /**
     * @var list<string|null>
     */
    public array $fileHeaders = [];

    /**
     * @var list<list<string|null>>
     */
    public array $sampleRows = [];

    public string $pendingPath = '';

    /**
     * @var array<int, string>
     */
    public array $columnMapping = [];

    public ?int $leadImportId = null;

    public bool $isImporting = false;

    public ?string $importError = null;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::LeadsImport;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::Enquiries;
    }

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::bulkUploadLeads();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::bulkUploadLeads();
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('leads.bulk_upload');
    }

    public static function getNavigationTooltip(): ?string
    {
        return CrmHint::navigationTooltip('leads.bulk_upload');
    }

    public function parseFile(
        StudentImportFileReader $reader,
        LeadBulkColumnMapper $mapper,
    ): void {
        $this->validate([
            'uploadFile' => 'required|file|mimes:csv,txt,xlsx,xls|max:51200',
        ]);

        @set_time_limit(180);

        $parsed = $reader->storeAndParse($this->uploadFile, false, LeadBulkImportService::MAX_ROWS);
        $reader->deleteStoredFile($parsed['path']);
        $this->deletePendingFile();

        $this->originalFilename = $this->uploadFile->getClientOriginalName();

        if (trim($this->sourceName) === '') {
            $this->sourceName = pathinfo($this->originalFilename, PATHINFO_FILENAME);
        }
        $this->fileHeaders = $parsed['headers'];
        $this->pendingPath = 'lead-bulk-imports/pending-'.bin2hex(random_bytes(8)).'.jsonl';
        $lines = [];

        foreach ($parsed['rows'] as $row) {
            $lines[] = json_encode(array_values($row), JSON_UNESCAPED_UNICODE);
        }

        Storage::disk('local')->put($this->pendingPath, implode("\n", $lines));

        $this->rowCount = count($parsed['rows']);
        $this->hitRowLimit = $this->rowCount >= LeadBulkImportService::MAX_ROWS;
        $this->sampleRows = array_slice($parsed['rows'], 0, 5);
        $this->columnMapping = $mapper->guess($this->fileHeaders);
        $this->leadImportId = null;
        $this->importError = null;
        $this->isImporting = false;
        $this->uploadFile = null;
        $this->step = 2;
    }

    public function startImport(LeadBulkColumnMapper $mapper, LeadBulkImportService $imports): void
    {
        $this->sourceName = trim($this->sourceName);

        if ($this->sourceName === '') {
            Notification::make()
                ->title('Name this Excel source')
                ->body('Give this file a source name, such as Agra School List. Later you can filter All leads by that name.')
                ->danger()
                ->send();

            return;
        }

        $missing = $mapper->missingRequired($this->columnMapping);

        if ($missing !== []) {
            Notification::make()
                ->title('Choose the required columns')
                ->body('Map: '.collect($missing)->map(fn (string $field): string => LeadBulkImportFields::labels()[$field])->join(', '))
                ->danger()
                ->send();

            return;
        }

        if ($this->pendingPath === '' || ! Storage::disk('local')->exists($this->pendingPath)) {
            Notification::make()
                ->title('Upload the file again')
                ->body('The rows are no longer on this page.')
                ->warning()
                ->send();

            $this->step = 1;

            return;
        }

        @set_time_limit(180);

        $import = $imports->begin(
            Auth::user(),
            $this->originalFilename !== '' ? $this->originalFilename : 'school-list.xlsx',
            $imports->mapRows($this->readPendingRows(), $this->columnMapping, $this->fileHeaders),
            $this->sourceName,
        );

        $this->deletePendingFile();
        $this->sampleRows = [];
        $this->leadImportId = $import->id;
        $this->isImporting = true;
        $this->importError = null;
        $this->step = 3;

        $this->js('setTimeout(() => $wire.processChunk(), 80)');
    }

    public function processChunk(LeadBulkImportService $imports): void
    {
        $import = $this->currentImport();

        $staff = Auth::user();

        if (! $import instanceof LeadImport || ! $staff) {
            $this->isImporting = false;

            return;
        }

        @set_time_limit(120);

        try {
            $started = microtime(true);
            $done = false;

            do {
                $result = $imports->processNextChunk($import->fresh(), $staff);
                $import->refresh();
                $done = $result['done'] || $import->isFinished();
            } while (! $done && (microtime(true) - $started) < 20);

            if ($done) {
                $this->isImporting = false;
                $this->step = 4;

                Notification::make()
                    ->title('Upload finished')
                    ->body($import->created_count.' new lead(s) saved under Leads.')
                    ->success()
                    ->send();

                return;
            }

            $this->js('setTimeout(() => $wire.processChunk(), 60)');
        } catch (\Throwable $exception) {
            report($exception);

            $import->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);

            $this->isImporting = false;
            $this->importError = 'The upload stopped. Leads already saved are still in All leads. You can upload the file again. A number that is already a lead is skipped.';
        }
    }

    public function startOver(): void
    {
        $this->deletePendingFile();

        $this->reset([
            'step',
            'uploadFile',
            'originalFilename',
            'sourceName',
            'rowCount',
            'hitRowLimit',
            'fileHeaders',
            'sampleRows',
            'pendingPath',
            'columnMapping',
            'leadImportId',
            'isImporting',
            'importError',
        ]);

        $this->step = 1;
    }

    public function importProgressPercent(): int
    {
        $import = $this->currentImport();

        if (! $import instanceof LeadImport || $import->total_rows === 0) {
            return 0;
        }

        return (int) min(100, floor(($import->processed_rows / $import->total_rows) * 100));
    }

    public function leadsUrl(): string
    {
        return EnquiryResource::getUrl('index');
    }

    public function removeUncalledFromImport(int $importId): void
    {
        $actor = Auth::user();
        $import = LeadImport::query()->find($importId);

        if (! $actor instanceof User || ! $import instanceof LeadImport) {
            return;
        }

        if (! $actor->hasRole(RoleName::SuperAdmin->value)) {
            return;
        }

        $result = app(UncalledExcelLeadDeleteService::class)->deleteImport($actor, $import);

        Notification::make()
            ->title($result['removed'] > 0 ? 'Excel leads removed' : 'No Excel leads removed')
            ->body($result['removed'].' leads from '.$import->original_filename.' were removed. '.$result['kept'].' stayed because a call was already logged, or the child has joined.')
            ->success()
            ->send();
    }

    /**
     * @return list<LeadImport>
     */
    protected function recentImportsForAdmin(): array
    {
        $actor = Auth::user();

        if (! $actor instanceof User || ! $actor->hasRole(RoleName::SuperAdmin->value)) {
            return [];
        }

        return LeadImport::query()
            ->latest()
            ->limit(8)
            ->get()
            ->each(function (LeadImport $import): void {
                $import->setAttribute(
                    'linked_leads',
                    Enquiry::query()->where('lead_import_id', $import->id)->count(),
                );
            })
            ->all();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.partials.bulk-lead-import')
                ->viewData(fn (): array => [
                    'step' => $this->step,
                    'originalFilename' => $this->originalFilename,
                    'sourceName' => $this->sourceName,
                    'rowCount' => $this->rowCount,
                    'hitRowLimit' => $this->hitRowLimit,
                    'fileHeaders' => $this->fileHeaders,
                    'sampleRows' => $this->sampleRows,
                    'columnMapping' => $this->columnMapping,
                    'fieldLabels' => LeadBulkImportFields::labels(),
                    'isImporting' => $this->isImporting,
                    'import' => $this->currentImport(),
                    'importError' => $this->importError,
                    'progress' => $this->importProgressPercent(),
                    'leadsUrl' => $this->leadsUrl(),
                    'canRemoveUploads' => Auth::user() instanceof User && Auth::user()->hasRole(RoleName::SuperAdmin->value),
                    'recentImports' => $this->recentImportsForAdmin(),
                    'schoolMapped' => in_array(LeadBulkImportFields::SCHOOL, $this->columnMapping, true),
                    'classMapped' => in_array(LeadBulkImportFields::CLASS_NAME, $this->columnMapping, true),
                    'addressMapped' => in_array(LeadBulkImportFields::ADDRESS, $this->columnMapping, true),
                    'extraMapped' => in_array(LeadBulkImportFields::EXTRA, $this->columnMapping, true),
                ]),
        ]);
    }

    protected function currentImport(): ?LeadImport
    {
        if ($this->leadImportId === null) {
            return null;
        }

        return LeadImport::query()->find($this->leadImportId);
    }

    /**
     * @return list<list<string|null>>
     */
    protected function readPendingRows(): array
    {
        $absolute = Storage::disk('local')->path($this->pendingPath);
        $rows = [];
        $handle = fopen($absolute, 'rb');

        if ($handle === false) {
            return [];
        }

        try {
            while (($buffer = fgets($handle)) !== false) {
                if (trim($buffer) === '') {
                    continue;
                }

                $decoded = json_decode($buffer, true);

                if (is_array($decoded)) {
                    $rows[] = $decoded;
                }
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    protected function deletePendingFile(): void
    {
        if ($this->pendingPath !== '') {
            Storage::disk('local')->delete($this->pendingPath);
            $this->pendingPath = '';
        }
    }
}

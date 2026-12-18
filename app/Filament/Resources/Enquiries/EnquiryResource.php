<?php

namespace App\Filament\Resources\Enquiries;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\VisitStatus;
use App\Filament\Pages\StudentProfilePage;
use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Filament\Support\CrmTable;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\User;
use App\Services\LeadAssignmentService;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\CrmAccess;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\MeetingForOptions;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class EnquiryResource extends Resource
{
    use RequiresCrmPermission;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::LeadsViewAll;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::Enquiries;
    }

    protected static ?string $model = Enquiry::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $navigationLabel = null;

    protected static ?string $modelLabel = 'Lead';

    protected static ?string $pluralModelLabel = 'Leads';

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::leads();
    }

    protected static ?string $recordTitleAttribute = 'enquiry_number';

    protected static ?int $navigationSort = 20;

    protected static string | UnitEnum | null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public static function getNavigationTooltip(): ?string
    {
        return CrmHint::navigationTooltip('enquiries.list');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->activeLeads()
            ->with(['student', 'course', 'meetingWith', 'websiteForm', 'schoolTag', 'classTag']);
    }

    public static function table(Table $table): Table
    {
        return CrmTable::configure($table)
            ->searchPlaceholder('Name, father, mobile, or enquiry no.')
            ->columns([
                TextColumn::make('enquiry_number')
                    ->label('Enquiry No.')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->color('primary'),
                TextColumn::make('student.name')
                    ->label('Student')
                    ->searchable(query: function (Builder $query, string $search): void {
                        $term = '%'.addcslashes(trim($search), '%_\\').'%';
                        $digits = preg_replace('/\D+/', '', $search) ?? '';

                        $query->where(function (Builder $inner) use ($term, $digits): void {
                            $inner->where('enquiry_number', 'like', $term)
                                ->orWhereHas('student', function (Builder $student) use ($term, $digits): void {
                                    $student->where('name', 'like', $term)
                                        ->orWhere('father_name', 'like', $term);

                                    if (strlen($digits) >= 4) {
                                        $student->orWhere('mobile', 'like', '%'.$digits.'%')
                                            ->orWhere('alternate_mobile', 'like', '%'.$digits.'%');
                                    }
                                });
                        });
                    })
                    ->sortable()
                    ->url(fn (Enquiry $record): ?string => $record->student_id
                        ? StudentProfilePage::getUrl(['record' => $record->student_id])
                        : null)
                    ->color('primary')
                    ->description(fn (Enquiry $record): string => \App\Support\CrmAccess::studentMobileLabel(
                        auth()->user(),
                        $record->student?->mobile,
                    )),
                TextColumn::make('schoolTag.name')
                    ->label('School')
                    ->placeholder('—')
                    ->badge()
                    ->color('info')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('classTag.name')
                    ->label('Class')
                    ->placeholder('—')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('course.name')
                    ->label('Course')
                    ->placeholder('Not decided')
                    ->limit(30)
                    ->toggleable(),
                TextColumn::make('websiteForm.name')
                    ->label('Form')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lead_source')
                    ->label('Source')
                    ->badge()
                    ->color(fn (LeadSource $state): string => match ($state) {
                        LeadSource::Website => 'success',
                        LeadSource::WalkIn => 'info',
                        LeadSource::DirectAdmission => 'warning',
                        LeadSource::BulkImport => 'gray',
                        LeadSource::SchoolList => 'info',
                        LeadSource::WhatsAppAd => 'info',
                        LeadSource::LeadSquared => 'primary',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (LeadSource $state): string => $state->label())
                    ->description(fn (Enquiry $record): ?string => $record->lead_source !== LeadSource::LeadSquared && filled($record->leadsquared_prospect_id)
                        ? 'Also on LeadSquared'
                        : null),
                TextColumn::make('meeting_for')
                    ->label('Meeting for')
                    ->badge()
                    ->color('info')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (?string $state): string => MeetingForOptions::label($state))
                    ->description(fn (Enquiry $record): ?string => $record->lead_source?->value === 'walk_in'
                        ? 'Walk-in'
                        : ($record->lead_source?->value === 'website' ? 'Website' : null)),
                TextColumn::make('latest_visit_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (?VisitStatus $state): string => match ($state) {
                        VisitStatus::Interested => 'success',
                        VisitStatus::FollowUpRequired => 'warning',
                        VisitStatus::AdmissionReady => 'info',
                        VisitStatus::NotInterested => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (?VisitStatus $state): string => $state?->label() ?? '—'),
                TextColumn::make('meetingWith.name')
                    ->label('Assigned to')
                    ->placeholder('Not assigned')
                    ->description(fn (Enquiry $record): ?string => $record->calling_assigned_at
                        ? $record->calling_assigned_at->format('d M Y')
                        : null),
                TextColumn::make('created_at')
                    ->label('Submitted')
                    ->since()
                    ->sortable()
                    ->dateTimeTooltip('d M Y, h:i A'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('assigned_for_calling')
                    ->label('Assigned for calling')
                    ->placeholder('All leads')
                    ->trueLabel('Assigned')
                    ->falseLabel('Not assigned')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('calling_assigned_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('calling_assigned_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('latest_visit_status')
                    ->label('Visit status')
                    ->options(collect(VisitStatus::cases())
                        ->mapWithKeys(fn (VisitStatus $status): array => [$status->value => $status->label()])
                        ->all()),
                TernaryFilter::make('has_school')
                    ->label('School name')
                    ->placeholder('All')
                    ->trueLabel('Has a school')
                    ->falseLabel('No school')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('lead_school_tag_id'),
                        false: fn (Builder $query): Builder => $query->whereNull('lead_school_tag_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('lead_school_tag_id')
                    ->label('School')
                    ->options(fn (): array => LeadTag::query()
                        ->where('kind', LeadTagKind::School->value)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),
                Filter::make('student_name')
                    ->label('Student name')
                    ->schema([
                        TextInput::make('name')->label('Student name'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['name'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->where('name', 'like', '%'.addcslashes(trim((string) $data['name']), '%_\\').'%'),
                        ),
                    )),
                Filter::make('father_name')
                    ->label('Father name')
                    ->schema([
                        TextInput::make('father_name')->label('Father name'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['father_name'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->where('father_name', 'like', '%'.addcslashes(trim((string) $data['father_name']), '%_\\').'%'),
                        ),
                    )),
                Filter::make('student_mobile')
                    ->label('Mobile')
                    ->schema([
                        TextInput::make('mobile')->label('Mobile'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $digits = preg_replace('/\D+/', '', (string) ($data['mobile'] ?? '')) ?? '';

                        if (strlen($digits) < 4) {
                            return $query;
                        }

                        return $query->whereHas('student', function (Builder $student) use ($digits): void {
                            $student->where('mobile', 'like', '%'.$digits.'%')
                                ->orWhere('alternate_mobile', 'like', '%'.$digits.'%');
                        });
                    }),
                SelectFilter::make('course_id')
                    ->label('Course')
                    ->relationship('course', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('lead_class_tag_id')
                    ->label('Class')
                    ->options(function (): array {
                        return LeadTag::query()
                            ->where('kind', LeadTagKind::ClassName->value)
                            ->get()
                            ->sortBy(fn (LeadTag $tag): string => ctype_digit($tag->name)
                                ? str_pad($tag->name, 2, '0', STR_PAD_LEFT)
                                : $tag->name)
                            ->mapWithKeys(fn (LeadTag $tag): array => [$tag->id => $tag->name])
                            ->all();
                    })
                    ->searchable(),
                SelectFilter::make('meeting_with_user_id')
                    ->label('Assigned staff')
                    ->options(fn (): array => LeadAssignmentService::activeStaffOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $inner): Builder => $inner
                            ->where('meeting_with_user_id', $data['value'])
                            ->whereNotNull('calling_assigned_at'),
                    )),
                SelectFilter::make('website_form_id')
                    ->label('Website form')
                    ->relationship('websiteForm', 'name'),
                SelectFilter::make('lead_source')
                    ->label('Source')
                    ->options(collect(LeadSource::cases())
                        ->mapWithKeys(fn (LeadSource $source): array => [$source->value => $source->label()])
                        ->all()),
                TernaryFilter::make('on_leadsquared')
                    ->label('On LeadSquared')
                    ->placeholder('All leads')
                    ->trueLabel('Present on LeadSquared')
                    ->falseLabel('Not on LeadSquared')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where(function (Builder $inner): void {
                            $inner->where('lead_source', LeadSource::LeadSquared->value)
                                ->orWhereNotNull('leadsquared_prospect_id');
                        }),
                        false: fn (Builder $query): Builder => $query
                            ->where('lead_source', '!=', LeadSource::LeadSquared->value)
                            ->whereNull('leadsquared_prospect_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('meeting_for')
                    ->label('Meeting for')
                    ->options(MeetingForOptions::formOptions()),
                Filter::make('created_at')
                    ->label('Date')
                    ->schema([
                        DatePicker::make('from')
                            ->label('From')
                            ->native(false),
                        DatePicker::make('until')
                            ->label('Until')
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = Indicator::make(
                                'From '.Carbon::parse($data['from'])->format('d M Y'),
                            )->removeField('from');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = Indicator::make(
                                'Until '.Carbon::parse($data['until'])->format('d M Y'),
                            )->removeField('until');
                        }

                        return $indicators;
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkAssignForCalling')
                        ->label('Assign for calling')
                        ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                        ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign))
                        ->form([
                            Select::make('staff_user_id')
                                ->label('Staff')
                                ->options(fn (): array => LeadAssignmentService::activeStaffOptions())
                                ->searchable()
                                ->required()
                                ->native(false),
                            Textarea::make('calling_handoff_note')
                                ->label('Handoff note')
                                ->rows(3)
                                ->helperText('Required when reassigning leads that are already assigned for calling.'),
                        ])
                        ->action(function (Collection $records, array $data, LeadAssignmentService $assignments): void {
                            $staff = User::query()->findOrFail($data['staff_user_id']);
                            $count = $assignments->assignManyForCalling(
                                $records,
                                $staff,
                                Auth::user(),
                                $data['calling_handoff_note'] ?? null,
                            );

                            Notification::make()
                                ->title('Leads assigned')
                                ->body("{$count} lead(s) assigned to {$staff->name} for calling.")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('bulkUnassignCalling')
                        ->label('Unassign from calling')
                        ->icon(Heroicon::OutlinedPhoneXMark)
                        ->color('gray')
                        ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign))
                        ->requiresConfirmation()
                        ->modalHeading('Unassign selected leads')
                        ->modalDescription('Staff will no longer see these leads under Assigned to Call.')
                        ->action(function (Collection $records, LeadAssignmentService $assignments): void {
                            $count = $assignments->clearManyCallingAssignments($records);

                            Notification::make()
                                ->title('Leads unassigned')
                                ->body("{$count} lead(s) removed from calling queues.")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deleteTheseLeads')
                        ->label('Delete these leads')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->visible(fn (): bool => app(UncalledExcelLeadDeleteService::class)->isSuperAdmin(Auth::user()))
                        ->requiresConfirmation()
                        ->modalHeading('Delete these leads')
                        ->modalDescription('Every selected lead will be removed. Website, Excel, and office leads are included. A child who has joined, has fees, or has attendance stays.')
                        ->modalSubmitActionLabel('Delete these leads')
                        ->action(function (Collection $records): void {
                            $actor = Auth::user();

                            if (! $actor instanceof User) {
                                return;
                            }

                            $result = app(UncalledExcelLeadDeleteService::class)->deleteLeadIds(
                                $actor,
                                $records->pluck('id')->all(),
                                'Selected leads',
                            );

                            $notice = app(UncalledExcelLeadDeleteService::class)->leadResultNotice($result['removed'], $result['kept']);

                            $notification = Notification::make()
                                ->title($notice['title'])
                                ->body($notice['body']);

                            ($notice['warning'] ? $notification->warning() : $notification->success())->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->recordActions([
                Action::make('assignForCalling')
                    ->label('Assign')
                    ->modalHeading('Assign for calling')
                    ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                    ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign))
                    ->form([
                        Select::make('staff_user_id')
                            ->label('Staff')
                            ->options(fn (): array => LeadAssignmentService::activeStaffOptions())
                            ->default(fn (Enquiry $record): ?int => $record->meeting_with_user_id)
                            ->searchable()
                            ->required()
                            ->native(false),
                        Textarea::make('calling_handoff_note')
                            ->label('Handoff note')
                            ->rows(3)
                            ->helperText('Required when reassigning to another staff member.'),
                    ])
                    ->action(function (Enquiry $record, array $data, LeadAssignmentService $assignments): void {
                        $staff = User::query()->findOrFail($data['staff_user_id']);
                        $assignments->assignForCalling(
                            $record,
                            $staff,
                            Auth::user(),
                            $data['calling_handoff_note'] ?? null,
                        );
                    }),
                Action::make('clearCallingAssignment')
                    ->label('Unassign')
                    ->icon(Heroicon::OutlinedPhoneXMark)
                    ->color('gray')
                    ->visible(fn (Enquiry $record): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign)
                        && $record->calling_assigned_at !== null)
                    ->requiresConfirmation()
                    ->action(fn (Enquiry $record, LeadAssignmentService $assignments) => $assignments->clearCallingAssignment($record)),
            ])
            ->recordUrl(
                fn (Enquiry $record): string => StudentProfilePage::getUrl(['record' => $record->student_id]),
            )
            ->emptyStateHeading('No leads yet')
            ->emptyStateDescription('Active prospects appear here. Once enrolled, they move to All Students; visit history stays in Visit Log.')
            ->emptyStateIcon(Heroicon::OutlinedInbox);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEnquiries::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}

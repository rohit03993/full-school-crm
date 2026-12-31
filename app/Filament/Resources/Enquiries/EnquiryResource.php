<?php

namespace App\Filament\Resources\Enquiries;

use App\Enums\CallStatus;
use App\Enums\CrmPermission;
use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\LicenseFeature;
use App\Enums\VisitStatus;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Filament\Pages\StudentProfilePage;
use App\Filament\Resources\Enquiries\Pages\ListEnquiries;
use App\Filament\Support\CrmTable;
use App\Models\Enquiry;
use App\Models\LeadImport;
use App\Models\LeadTag;
use App\Models\Student;
use App\Models\User;
use App\Services\CallLogService;
use App\Services\LeadAssignmentService;
use App\Services\UncalledExcelLeadDeleteService;
use App\Support\CrmAccess;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\CrmPagination;
use App\Support\LeadClassName;
use App\Support\MeetingForOptions;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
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

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public static function getNavigationTooltip(): ?string
    {
        return CrmHint::navigationTooltip('enquiries.list');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->activeLeads()
            ->with([
                'student' => fn ($q) => $q->withCount([
                    'calls as not_connected_attempts_count' => fn ($c) => $c->whereIn(
                        'call_status',
                        CallStatus::notConnectedValues(),
                    ),
                ]),
                'course',
                'meetingWith',
                'websiteForm',
                'schoolTag',
                'classTag',
                'leadImport',
            ]);
    }

    public static function table(Table $table): Table
    {
        return CrmTable::configure($table)
            ->paginationPageOptions(CrmPagination::leadPerPageOptions())
            ->defaultPaginationPageOption(CrmPagination::LEADS_PER_PAGE)
            ->searchPlaceholder('Name, mobile, father, address, school, class, or enquiry no.')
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
                                ->orWhere('leadsquared_meta', 'like', $term)
                                ->orWhereHas('student', function (Builder $student) use ($term, $digits): void {
                                    $student->where('name', 'like', $term)
                                        ->orWhere('father_name', 'like', $term)
                                        ->orWhere('city', 'like', $term)
                                        ->orWhere('address', 'like', $term)
                                        ->orWhere('email', 'like', $term);

                                    if (strlen($digits) >= 4) {
                                        $student->orWhere('mobile', 'like', '%'.$digits.'%')
                                            ->orWhere('alternate_mobile', 'like', '%'.$digits.'%');
                                    }
                                })
                                ->orWhere('excel_source_name', 'like', $term)
                                ->orWhereHas('schoolTag', fn (Builder $school): Builder => $school->where('name', 'like', $term))
                                ->orWhereHas('classTag', fn (Builder $class): Builder => $class->where('name', 'like', $term))
                                ->orWhereHas('meetingWith', fn (Builder $staff): Builder => $staff->where('name', 'like', $term));
                        });
                    })
                    ->sortable()
                    ->url(fn (Enquiry $record): ?string => $record->student_id
                        ? StudentProfilePage::getUrl(['record' => $record->student_id])
                        : null)
                    ->color('primary')
                    ->description(function (Enquiry $record): string {
                        $mobile = CrmAccess::studentMobileLabel(
                            auth()->user(),
                            $record->student?->mobile,
                        );
                        $city = trim((string) ($record->student?->city ?: ($record->leadsquared_meta['city'] ?? '')));

                        $bits = array_filter([$mobile, $city]);

                        return implode(' · ', $bits);
                    }),
                TextColumn::make('schoolTag.name')
                    ->label('School')
                    ->placeholder('—')
                    ->badge()
                    ->color('info')
                    ->toggleable(isToggledHiddenByDefault: ! self::leadColumnHasValue('school')),
                TextColumn::make('classTag.name')
                    ->label('Class')
                    ->placeholder('—')
                    ->badge()
                    ->state(fn (Enquiry $record): string => $record->leadClassLabel())
                    ->toggleable(isToggledHiddenByDefault: ! self::leadColumnHasValue('class')),
                TextColumn::make('student.city')
                    ->label('City')
                    ->state(fn (Enquiry $record): ?string => $record->student?->city ?: ($record->leadsquared_meta['city'] ?? null))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: ! self::leadColumnHasValue('city')),
                TextColumn::make('student.state')
                    ->label('State')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.father_name')
                    ->label('Father Name')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: ! self::leadColumnHasValue('father')),
                TextColumn::make('student.address')
                    ->label('Address')
                    ->placeholder('—')
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: ! self::leadColumnHasValue('address')),
                TextColumn::make('student.email')
                    ->label('Email')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('student.alternate_mobile')
                    ->label('Alt. Mobile')
                    ->formatStateUsing(fn (?string $state): string => CrmAccess::studentMobileLabel(auth()->user(), $state))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_stream')
                    ->label('Stream')
                    ->state(fn (Enquiry $record): ?string => filled($record->leadsquared_meta['stream'] ?? null)
                        ? strtoupper((string) $record->leadsquared_meta['stream'])
                        : null)
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_contact_source')
                    ->label('Contact Source')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['contact_source'] ?? $record->leadsquared_meta['contact_origin'] ?? null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_utm_source')
                    ->label('UTM Source')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['utm_source'] ?? null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_stage')
                    ->label('Contact Stage')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['contact_stage'] ?? null)
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_score')
                    ->label('Score')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['contact_score'] ?? null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_owner')
                    ->label('Owner')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['owner'] ?? null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_contact_number')
                    ->label('Contact #')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['contact_number'] ?? null)
                    ->fontFamily('mono')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_intent')
                    ->label('Intent / AI')
                    ->state(function (Enquiry $record): ?string {
                        $meta = is_array($record->leadsquared_meta) ? $record->leadsquared_meta : [];
                        $bits = array_filter([
                            $meta['intent'] ?? null,
                            filled($meta['intent_score'] ?? null) ? 'Score '.$meta['intent_score'] : null,
                        ]);

                        return $bits === [] ? null : implode(' · ', $bits);
                    })
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_page_view')
                    ->label('Synced View')
                    ->state(fn (Enquiry $record): ?string => $record->leadsquared_meta['page_view'] ?? null)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('meta_extra_columns')
                    ->label('Other Columns')
                    ->state(function (Enquiry $record): ?string {
                        $extra = $record->leadsquared_meta['extra_columns'] ?? null;
                        if (! is_array($extra) || $extra === []) {
                            return null;
                        }
                        $parts = [];
                        foreach (array_slice($extra, 0, 4, true) as $k => $v) {
                            $parts[] = $k.': '.$v;
                        }

                        return implode(' · ', $parts);
                    })
                    ->limit(60)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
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
                    ->formatStateUsing(function (LeadSource $state, Enquiry $record): string {
                        if ($state === LeadSource::SchoolList && filled($record->excel_source_name)) {
                            return (string) $record->excel_source_name;
                        }

                        return $state->label();
                    })
                    ->description(fn (Enquiry $record): ?string => self::formatSourceSubtitle($record)),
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
                    ->color(function (?VisitStatus $state, Enquiry $record): string {
                        if (self::isUnconnectedAttemptLead($state, $record)) {
                            return 'warning';
                        }

                        return match ($state) {
                            VisitStatus::Interested => 'success',
                            VisitStatus::FollowUpRequired => 'warning',
                            VisitStatus::VisitScheduled => 'primary',
                            VisitStatus::AdmissionReady => 'info',
                            VisitStatus::NotInterested, VisitStatus::Unreachable => 'danger',
                            VisitStatus::NotCalled => 'gray',
                            default => 'gray',
                        };
                    })
                    ->formatStateUsing(function (?VisitStatus $state, Enquiry $record): string {
                        if (self::isUnconnectedAttemptLead($state, $record)) {
                            $attempts = self::currentFailedAttemptCount($record);

                            return 'Attempted ('.$attempts.'/'.CallLogService::MAX_NOT_CONNECTED_ATTEMPTS.')';
                        }

                        return $state?->label() ?? 'Not Called Yet';
                    })
                    ->description(function (Enquiry $record): ?string {
                        if (self::isUnconnectedAttemptLead($record->latest_visit_status, $record)) {
                            return $record->student?->last_call_status?->label();
                        }

                        return null;
                    }),
                TextColumn::make('meetingWith.name')
                    ->label('Assigned to')
                    ->placeholder('Not assigned')
                    ->description(fn (Enquiry $record): ?string => $record->calling_assigned_at
                        ? $record->calling_assigned_at->format('d M Y')
                        : null),
                TextColumn::make('lead_created_at')
                    ->label('Date Created')
                    ->state(fn (Enquiry $record): ?Carbon => $record->leadsquared_created_at ?? $record->created_at)
                    ->formatStateUsing(fn (?Carbon $state): string => $state ? $state->format('d M Y, h:i A') : '—')
                    ->description(function (Enquiry $record): ?string {
                        $dt = $record->leadsquared_created_at ?? $record->created_at;

                        return $dt?->diffForHumans();
                    })
                    ->tooltip(fn (Enquiry $record): ?string => ($record->leadsquared_created_at ?? $record->created_at)?->format('d M Y, h:i A'))
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $dir = strtolower($direction) === 'asc' ? 'asc' : 'desc';

                        return $query
                            ->orderByRaw('COALESCE(enquiries.leadsquared_created_at, enquiries.created_at) '.$dir)
                            ->orderBy('enquiries.id', $dir);
                    })
                    ->toggleable(),
                TextColumn::make('last_activity_at')
                    ->label('Last Modified')
                    ->state(fn (Enquiry $record): ?Carbon => $record->leadsquared_modified_at ?? $record->created_at)
                    ->formatStateUsing(fn (?Carbon $state): string => $state ? $state->format('d M, h:i A') : '—')
                    ->description(function (Enquiry $record): ?string {
                        if ($record->leadsquared_modified_at !== null) {
                            return 'Modified · '.$record->leadsquared_modified_at->diffForHumans();
                        }

                        return $record->created_at?->diffForHumans();
                    })
                    ->tooltip(fn (Enquiry $record): ?string => ($record->leadsquared_modified_at ?? $record->created_at)?->format('d M Y, h:i A'))
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $dir = strtolower($direction) === 'asc' ? 'asc' : 'desc';

                        return $query
                            ->orderByRaw('COALESCE(enquiries.leadsquared_modified_at, enquiries.created_at) '.$dir)
                            ->orderBy('enquiries.id', $dir);
                    }),
            ])
            ->defaultSort('last_activity_at', 'desc')
            ->filters([
                SelectFilter::make('lead_source')
                    ->label('Source')
                    ->native(false)
                    ->options(collect(LeadSource::cases())
                        ->mapWithKeys(fn (LeadSource $source): array => [$source->value => $source->label()])
                        ->all()),
                SelectFilter::make('excel_source_name')
                    ->label('Excel source')
                    ->native(false)
                    ->searchable()
                    ->options(fn (): array => self::excelSourceOptions()),
                TernaryFilter::make('assigned_for_calling')
                    ->label('Assigned for calling')
                    ->native(false)
                    ->placeholder('All leads')
                    ->trueLabel('Assigned')
                    ->falseLabel('Not assigned')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('calling_assigned_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('calling_assigned_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('central_team_stream')
                    ->label('Stream (Central Team)')
                    ->options(fn (): array => self::distinctMetaOptions('stream', ['JEE', 'NEET', 'Foundation']))
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $inner): Builder => self::whereJsonFieldEquals($inner, 'stream', (string) $data['value']),
                    )),
                SelectFilter::make('lead_class_tag_id')
                    ->label('Class')
                    ->native(false)
                    ->options(fn (): array => self::classFilterOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $inner): Builder => self::constrainToClass($inner, (string) $data['value']),
                    )),
                SelectFilter::make('city')
                    ->label('City')
                    ->options(fn (): array => self::distinctCityOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->whereRaw('LOWER(city) = ?', [mb_strtolower(trim((string) $data['value']))]),
                        ),
                    )),
                SelectFilter::make('central_team_sub_source')
                    ->label('Sub-source / UTM')
                    ->options(fn (): array => self::distinctSubSourceOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        function (Builder $inner) use ($data): Builder {
                            $val = (string) $data['value'];

                            return $inner->where(function (Builder $or) use ($val): void {
                                self::whereJsonFieldEquals($or, 'contact_source', $val, 'or');
                                self::whereJsonFieldEquals($or, 'utm_source', $val, 'or');
                                self::whereJsonFieldEquals($or, 'source_campaign', $val, 'or');
                            });
                        },
                    )),
                Filter::make('lead_created_at')
                    ->label('Date created')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        DatePicker::make('from')
                            ->label('Created from')
                            ->placeholder('Start date')
                            ->native(false),
                        DatePicker::make('until')
                            ->label('Created until')
                            ->placeholder('End date')
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereRaw(
                                    'DATE(COALESCE(enquiries.leadsquared_created_at, enquiries.created_at)) >= ?',
                                    [Carbon::parse($date)->toDateString()],
                                ),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereRaw(
                                    'DATE(COALESCE(enquiries.leadsquared_created_at, enquiries.created_at)) <= ?',
                                    [Carbon::parse($date)->toDateString()],
                                ),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = Indicator::make(
                                'Created from '.Carbon::parse($data['from'])->format('d M Y'),
                            )->removeField('from');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = Indicator::make(
                                'Created until '.Carbon::parse($data['until'])->format('d M Y'),
                            )->removeField('until');
                        }

                        return $indicators;
                    }),
                Filter::make('modified_at')
                    ->label('Last modified / activity date')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        DatePicker::make('from')
                            ->label('Modified from')
                            ->placeholder('Start date')
                            ->native(false),
                        DatePicker::make('until')
                            ->label('Modified until')
                            ->placeholder('End date')
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereRaw(
                                    'DATE(COALESCE(enquiries.leadsquared_modified_at, enquiries.created_at)) >= ?',
                                    [Carbon::parse($date)->toDateString()],
                                ),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereRaw(
                                    'DATE(COALESCE(enquiries.leadsquared_modified_at, enquiries.created_at)) <= ?',
                                    [Carbon::parse($date)->toDateString()],
                                ),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if (filled($data['from'] ?? null)) {
                            $indicators[] = Indicator::make(
                                'Modified from '.Carbon::parse($data['from'])->format('d M Y'),
                            )->removeField('from');
                        }

                        if (filled($data['until'] ?? null)) {
                            $indicators[] = Indicator::make(
                                'Modified until '.Carbon::parse($data['until'])->format('d M Y'),
                            )->removeField('until');
                        }

                        return $indicators;
                    }),
                SelectFilter::make('latest_visit_status')
                    ->label('Visit status')
                    ->native(false)
                    ->options(collect(VisitStatus::cases())
                        ->mapWithKeys(fn (VisitStatus $status): array => [$status->value => $status->label()])
                        ->all()),
                TernaryFilter::make('on_leadsquared')
                    ->label('Central Team')
                    ->native(false)
                    ->placeholder('All leads')
                    ->trueLabel('From / synced with Central Team')
                    ->falseLabel('Not from Central Team')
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
                TernaryFilter::make('has_school')
                    ->label('School availability')
                    ->native(false)
                    ->placeholder('All leads')
                    ->trueLabel('Has a school')
                    ->falseLabel('No school')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('lead_school_tag_id'),
                        false: fn (Builder $query): Builder => $query->whereNull('lead_school_tag_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('lead_school_tag_id')
                    ->label('School')
                    ->options(fn (): array => self::schoolFilterOptions())
                    ->searchable(),
                Filter::make('student_name')
                    ->label('Student name')
                    ->schema([
                        TextInput::make('name')
                            ->label('Student name')
                            ->placeholder('Type student name…'),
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
                        TextInput::make('father_name')
                            ->label('Father name')
                            ->placeholder('Type father name…'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['father_name'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->where('father_name', 'like', '%'.addcslashes(trim((string) $data['father_name']), '%_\\').'%'),
                        ),
                    )),
                Filter::make('student_address')
                    ->label('Address')
                    ->schema([
                        TextInput::make('address')
                            ->label('Address')
                            ->placeholder('Type address, area, or city…'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['address'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->where('address', 'like', '%'.addcslashes(trim((string) $data['address']), '%_\\').'%'),
                        ),
                    )),
                Filter::make('student_email')
                    ->label('Email')
                    ->schema([
                        TextInput::make('email')
                            ->label('Email')
                            ->placeholder('Type email…'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['email'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->where('email', 'like', '%'.addcslashes(trim((string) $data['email']), '%_\\').'%'),
                        ),
                    )),
                SelectFilter::make('student_state')
                    ->label('State')
                    ->options(fn (): array => self::distinctStudentOptions('state'))
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->whereRaw('LOWER(state) = ?', [mb_strtolower(trim((string) $data['value']))]),
                        ),
                    )),
                Filter::make('student_pincode')
                    ->label('Pincode')
                    ->schema([
                        TextInput::make('pincode')
                            ->label('Pincode')
                            ->placeholder('Type pincode…'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['pincode'] ?? null),
                        fn (Builder $inner): Builder => $inner->whereHas(
                            'student',
                            fn (Builder $student): Builder => $student->where('pincode', 'like', '%'.addcslashes(trim((string) $data['pincode']), '%_\\').'%'),
                        ),
                    )),
                Filter::make('student_mobile')
                    ->label('Mobile')
                    ->schema([
                        TextInput::make('mobile')
                            ->label('Mobile number')
                            ->placeholder('Any 4+ digits'),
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
                SelectFilter::make('website_form_id')
                    ->label('Website form')
                    ->native(false)
                    ->relationship('websiteForm', 'name'),
                SelectFilter::make('meeting_for')
                    ->label('Meeting for')
                    ->native(false)
                    ->options(MeetingForOptions::formOptions()),
            ])
            ->filtersFormWidth(Width::TwoExtraLarge)
            ->filtersFormColumns(1)
            ->filtersTriggerAction(fn (Action $action): Action => $action
                ->button()
                ->label('Filters')
                ->icon(Heroicon::OutlinedFunnel)
                ->color('gray')
                ->slideOver()
                ->stickyModalHeader()
                ->stickyModalFooter()
                ->modalHeading('Filter Leads')
                ->modalDescription('These filters use lead details only: class, school, Excel source, address, calling, and status.')
                ->modalIcon(Heroicon::OutlinedFunnel)
                ->modalIconColor('primary'))
            ->filtersFormSchema(fn (array $filters): array => [
                Section::make('Lead details')
                    ->description('Class 8, VIII, and eight are the same class.')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        $filters['lead_class_tag_id'],
                        $filters['lead_school_tag_id'],
                        $filters['excel_source_name'],
                        $filters['student_address'],
                        $filters['city'],
                        $filters['student_name'],
                        $filters['father_name'],
                        $filters['student_mobile'],
                        $filters['student_email'],
                        $filters['student_state'],
                        $filters['student_pincode'],
                        $filters['has_school'],
                    ]),
                Section::make('Calling & Source')
                    ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                    ->compact()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        $filters['assigned_for_calling'],
                        $filters['meeting_with_user_id'],
                        $filters['lead_source'],
                        $filters['latest_visit_status'],
                        $filters['website_form_id'],
                        $filters['meeting_for'],
                    ]),
                Section::make('Central Team')
                    ->description('Use these only for Central Team leads.')
                    ->icon(Heroicon::OutlinedFunnel)
                    ->compact()
                    ->collapsed()
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        $filters['on_leadsquared'],
                        $filters['central_team_stream'],
                        $filters['central_team_sub_source'],
                    ]),
                Section::make('Date Ranges')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->compact()
                    ->columns(1)
                    ->schema([
                        $filters['lead_created_at'],
                        $filters['modified_at'],
                    ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkAssignForCalling')
                        ->label('Assign for calling')
                        ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                        ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign))
                        ->form([
                            Select::make('staff_user_ids')
                                ->label('Caller(s)')
                                ->helperText('Pick 1 caller or multiple callers to split selected leads evenly (Round-Robin).')
                                ->options(fn (): array => LeadAssignmentService::activeStaffOptionsWithLoad())
                                ->multiple()
                                ->searchable()
                                ->required()
                                ->native(false),
                            Textarea::make('calling_handoff_note')
                                ->label('Handoff note')
                                ->rows(3)
                                ->helperText('Required when reassigning leads that are already assigned for calling.'),
                        ])
                        ->action(function (Collection $records, array $data, LeadAssignmentService $assignments): void {
                            $staffIds = collect($data['staff_user_ids'] ?? [])
                                ->map(fn ($id): int => (int) $id)
                                ->filter()
                                ->unique()
                                ->values()
                                ->all();

                            $staffMembers = User::query()
                                ->whereIn('id', $staffIds)
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->get()
                                ->all();

                            $result = $assignments->distributeRoundRobin(
                                $records,
                                $staffMembers,
                                Auth::user(),
                                $data['calling_handoff_note'] ?? null,
                            );

                            $breakdown = collect($result['per_staff'])
                                ->map(fn (array $entry): string => $entry['user']->name.' ('.$entry['count'].')')
                                ->implode(', ');

                            Notification::make()
                                ->title('Leads assigned')
                                ->body(number_format($result['total']).' lead(s) assigned: '.$breakdown.'.')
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
                    BulkAction::make('bulkReopenLeads')
                        ->label('Reopen for calling')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->color('success')
                        ->visible(fn (): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign))
                        ->requiresConfirmation()
                        ->modalHeading('Reopen selected closed leads?')
                        ->modalDescription('Unblocks calling and moves selected closed/lost leads back to Active Leads.')
                        ->modalSubmitActionLabel('Reopen leads')
                        ->action(function (Collection $records): void {
                            $actor = Auth::user();

                            if (! $actor instanceof User) {
                                return;
                            }

                            $callLog = app(CallLogService::class);
                            $reopened = 0;

                            foreach ($records as $record) {
                                if (! $record instanceof Enquiry || ! $record->student) {
                                    continue;
                                }

                                if ($record->latest_visit_status?->isClosed() || $record->student->is_call_blocked) {
                                    $callLog->reopenLead($record->student, $actor, 'Bulk reopened from All Leads');
                                    $reopened++;
                                }
                            }

                            ListEnquiries::flushTabCountsCache();

                            Notification::make()
                                ->title($reopened > 0 ? "{$reopened} lead(s) reopened" : 'No closed leads selected')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->recordActions([
                Action::make('reopenLead')
                    ->label('Reopen')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('success')
                    ->visible(fn (Enquiry $record): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign)
                        && ($record->latest_visit_status?->isClosed() || (bool) $record->student?->is_call_blocked))
                    ->requiresConfirmation()
                    ->modalHeading('Reopen closed lead?')
                    ->modalDescription('This unblocks calling and moves the lead back to Active Leads so telecallers can follow up again.')
                    ->modalSubmitActionLabel('Reopen lead')
                    ->action(function (Enquiry $record): void {
                        $actor = Auth::user();

                        if (! $actor instanceof User || ! $record->student) {
                            return;
                        }

                        app(CallLogService::class)->reopenLead($record->student, $actor);
                        ListEnquiries::flushTabCountsCache();

                        Notification::make()
                            ->title('Lead reopened')
                            ->body($record->student->name.' is back in Active Leads.')
                            ->success()
                            ->send();
                    }),
                Action::make('assignForCalling')
                    ->label('Assign')
                    ->modalHeading('Assign for calling')
                    ->icon(Heroicon::OutlinedPhoneArrowUpRight)
                    ->visible(fn (Enquiry $record): bool => CrmAccess::can(Auth::user(), CrmPermission::LeadsReassign)
                        && ! ($record->latest_visit_status?->isClosed() || (bool) $record->student?->is_call_blocked))
                    ->form([
                        Select::make('staff_user_id')
                            ->label('Staff')
                            ->options(fn (): array => LeadAssignmentService::activeStaffOptionsWithLoad())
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
                        $staff = User::query()->find($data['staff_user_id']);

                        if (! $staff) {
                            Notification::make()
                                ->title('Staff member not found')
                                ->body('The selected staff member is no longer available.')
                                ->warning()
                                ->send();

                            return;
                        }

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

    protected static function isUnconnectedAttemptLead(?VisitStatus $state, Enquiry $record): bool
    {
        if ($state !== null && $state !== VisitStatus::NotCalled) {
            return false;
        }

        $student = $record->student;

        if (! $student || $student->is_call_blocked || (int) $student->total_calls <= 0) {
            return false;
        }

        if ($student->last_call_status === null || $student->last_call_status->isConnected()) {
            return false;
        }

        return self::currentFailedAttemptCount($record) > 0;
    }

    protected static function currentFailedAttemptCount(Enquiry $record): int
    {
        $student = $record->student;

        if (! $student) {
            return 0;
        }

        $hasReopenMarker = is_array($student->custom_data)
            && filled($student->custom_data['lead_reopened_at'] ?? null);

        $count = $hasReopenMarker
            ? app(CallLogService::class)->failedAttemptsSinceReopen($student)
            : (int) ($student->not_connected_attempts_count ?? 0);

        return min(CallLogService::MAX_NOT_CONNECTED_ATTEMPTS, max(0, $count));
    }

    protected static function formatSourceSubtitle(Enquiry $record): ?string
    {
        $meta = is_array($record->leadsquared_meta) ? $record->leadsquared_meta : [];
        $subBits = [];

        if ($record->lead_source !== LeadSource::LeadSquared && filled($record->leadsquared_prospect_id)) {
            $subBits[] = 'Also with Central Team';
        }

        $subSource = trim((string) ($meta['contact_source'] ?? $meta['utm_source'] ?? $meta['source_campaign'] ?? ''));

        if ($subSource !== '') {
            $subBits[] = $subSource;
        }

        return $subBits === [] ? null : implode(' · ', $subBits);
    }

    public static function whereJsonFieldEquals(Builder $query, string $key, string $value, string $boolean = 'and'): Builder
    {
        $driver = $query->getConnection()->getDriverName();
        $normalized = mb_strtolower(trim($value));

        $expr = $driver === 'sqlite'
            ? "LOWER(COALESCE(json_extract(enquiries.leadsquared_meta, '$.{$key}'), '')) = ?"
            : "LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(enquiries.leadsquared_meta, '$.{$key}')), '')) = ?";

        return $query->whereRaw($expr, [$normalized], $boolean);
    }

    /**
     * @param  list<string>  $defaults
     * @return array<string, string>
     */
    public static function distinctMetaOptions(string $key, array $defaults = []): array
    {
        $values = collect($defaults);

        Enquiry::query()
            ->activeLeads()
            ->whereNotNull('leadsquared_meta')
            ->select('leadsquared_meta')
            ->limit(1000)
            ->pluck('leadsquared_meta')
            ->each(function ($meta) use ($key, &$values): void {
                if (is_array($meta) && filled($meta[$key] ?? null)) {
                    $values->push(trim((string) $meta[$key]));
                }
            });

        return $values
            ->filter(fn ($v): bool => trim((string) $v) !== '')
            ->unique(fn ($v): string => mb_strtolower((string) $v))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn ($v): array => [(string) $v => (string) $v])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected static function distinctSubSourceOptions(): array
    {
        $values = collect();

        Enquiry::query()
            ->activeLeads()
            ->whereNotNull('leadsquared_meta')
            ->select('leadsquared_meta')
            ->limit(1000)
            ->pluck('leadsquared_meta')
            ->each(function ($meta) use (&$values): void {
                if (! is_array($meta)) {
                    return;
                }

                foreach (['contact_source', 'utm_source', 'source_campaign'] as $field) {
                    if (filled($meta[$field] ?? null)) {
                        $values->push(trim((string) $meta[$field]));
                    }
                }
            });

        return $values
            ->filter(fn ($v): bool => trim((string) $v) !== '')
            ->unique(fn ($v): string => mb_strtolower((string) $v))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn ($v): array => [(string) $v => (string) $v])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function distinctCityOptions(): array
    {
        return Student::query()
            ->whereHas('enquiries', fn (Builder $q): Builder => $q->activeLeads())
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->limit(300)
            ->pluck('city')
            ->mapWithKeys(fn ($city): array => [trim((string) $city) => trim((string) $city)])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected static function distinctStudentOptions(string $column): array
    {
        return Student::query()
            ->whereHas('enquiries', fn (Builder $q): Builder => $q->activeLeads())
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->limit(300)
            ->pluck($column)
            ->mapWithKeys(fn ($value): array => [trim((string) $value) => trim((string) $value)])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected static function excelSourceOptions(): array
    {
        $fromLeads = Enquiry::query()
            ->activeLeads()
            ->whereNotNull('excel_source_name')
            ->where('excel_source_name', '!=', '')
            ->distinct()
            ->orderBy('excel_source_name')
            ->pluck('excel_source_name');

        $fromImports = LeadImport::query()
            ->whereNotNull('source_name')
            ->where('source_name', '!=', '')
            ->orderBy('source_name')
            ->pluck('source_name');

        return $fromLeads
            ->merge($fromImports)
            ->map(fn ($name): string => trim((string) $name))
            ->filter()
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (string $name): array => [$name => $name])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    /**
     * @return array<int, string>
     */
    public static function schoolFilterOptions(?Builder $leadQuery = null): array
    {
        $leadQuery ??= Enquiry::query()->activeLeads();

        $ids = (clone $leadQuery)
            ->whereNotNull('lead_school_tag_id')
            ->distinct()
            ->pluck('lead_school_tag_id')
            ->filter()
            ->all();

        if ($ids === []) {
            return [];
        }

        return LeadTag::query()
            ->where('kind', LeadTagKind::School->value)
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function classFilterOptions(?Builder $leadQuery = null): array
    {
        $leadQuery ??= Enquiry::query()->activeLeads();
        $options = [];

        $tagIds = (clone $leadQuery)
            ->whereNotNull('lead_class_tag_id')
            ->distinct()
            ->pluck('lead_class_tag_id')
            ->filter()
            ->all();

        if ($tagIds !== []) {
            foreach (LeadTag::query()->where('kind', LeadTagKind::ClassName->value)->whereIn('id', $tagIds)->get() as $tag) {
                $key = LeadClassName::normalize($tag->name);

                if ($key !== '') {
                    $options[$key] = LeadClassName::display($tag->name);
                }
            }
        }

        (clone $leadQuery)
            ->whereNotNull('leadsquared_meta')
            ->select('leadsquared_meta')
            ->limit(1000)
            ->pluck('leadsquared_meta')
            ->each(function ($meta) use (&$options): void {
                if (! is_array($meta) || blank($meta['current_class'] ?? null)) {
                    return;
                }

                $key = LeadClassName::normalize((string) $meta['current_class']);

                if ($key !== '') {
                    $options[$key] = LeadClassName::display((string) $meta['current_class']);
                }
            });

        uksort($options, fn (string $left, string $right): int => LeadClassName::sortKey($left) <=> LeadClassName::sortKey($right));

        return $options;
    }

    public static function constrainToClass(Builder $query, string $selected): Builder
    {
        $normalized = LeadClassName::normalize($selected);

        if (ctype_digit($selected) && ! LeadClassName::isClassNumber($selected)) {
            $tag = LeadTag::query()->find((int) $selected);
            $normalized = LeadClassName::normalize($tag?->name);
        }

        if ($normalized === '') {
            return $query;
        }

        $tagIds = LeadTag::query()
            ->where('kind', LeadTagKind::ClassName->value)
            ->get()
            ->filter(fn (LeadTag $tag): bool => LeadClassName::normalize($tag->name) === $normalized)
            ->pluck('id')
            ->all();

        $variants = array_map(
            fn (string $value): string => mb_strtolower($value),
            LeadClassName::variants($normalized),
        );

        return $query->where(function (Builder $inner) use ($tagIds, $variants): void {
            if ($tagIds !== []) {
                $inner->orWhereIn('lead_class_tag_id', $tagIds);
            }

            foreach ($variants as $variant) {
                self::whereJsonFieldEquals($inner, 'current_class', $variant, 'or');
            }
        });
    }

    protected static function leadColumnHasValue(string $column): bool
    {
        return match ($column) {
            'school' => Enquiry::query()->activeLeads()->whereNotNull('lead_school_tag_id')->exists(),
            'class' => Enquiry::query()->activeLeads()->whereNotNull('lead_class_tag_id')->exists(),
            'father' => Student::query()
                ->whereHas('enquiries', fn (Builder $query): Builder => $query->activeLeads())
                ->whereNotNull('father_name')
                ->where('father_name', '!=', '')
                ->exists(),
            'address' => Student::query()
                ->whereHas('enquiries', fn (Builder $query): Builder => $query->activeLeads())
                ->whereNotNull('address')
                ->where('address', '!=', '')
                ->exists(),
            'city' => Student::query()
                ->whereHas('enquiries', fn (Builder $query): Builder => $query->activeLeads())
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->exists(),
            default => false,
        };
    }
}

<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LeadSource;
use App\Enums\LeadTagKind;
use App\Enums\LicenseFeature;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppAudienceType;
use App\Enums\WhatsAppTemplateAudience;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\WhatsAppCampaign;
use App\Models\WhatsAppTemplate;
use App\Services\MetaWhatsAppCostEstimator;
use App\Services\MetaWhatsAppMediaService;
use App\Services\WhatsAppCampaignService;
use App\Services\WhatsAppTemplateCatalog;
use App\Support\CrmAccess;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\FeatureGate;
use App\Support\LeadClassName;
use App\Support\WhatsAppCampaignFormHelper;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\WithFileUploads;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class LeadWhatsAppCampaignsPage extends Page
{
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $slug = 'lead-campaigns';

    protected static ?int $navigationSort = 23;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Enquiries) || ! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            return false;
        }

        return self::userCanSendLeadCampaigns();
    }

    public static function userCanSendLeadCampaigns(): bool
    {
        $user = Auth::user();

        if (! $user?->is_active) {
            return false;
        }

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return in_array(StaffJobRole::AdmissionOfficer->value, CrmAccess::jobRoleNamesFor($user), true);
    }

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::leadCampaigns();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::leadCampaigns();
    }

    public function getSubheading(): ?string
    {
        return 'Send one approved WhatsApp template to open leads. Choose a school, a class, selected leads, or particular numbers.';
    }

    public function mount(): void
    {
        $this->form->fill([
            'name' => WhatsAppCampaignFormHelper::generateDefaultName(),
            'lead_scope' => 'all',
            'send_immediately' => true,
        ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('1. Message')
                ->description('Bulk lead messages use a Meta-approved template.')
                ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                ->schema([
                    TextInput::make('name')
                        ->label('Campaign name')
                        ->required()
                        ->maxLength(255),
                    Select::make('whatsapp_template_id')
                        ->label('WhatsApp template')
                        ->options(fn (): array => app(WhatsAppTemplateCatalog::class)->selectableTemplateOptions(WhatsAppTemplateAudience::Marketing))
                        ->searchable()
                        ->preload()
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set): void {
                            $set('campaign_variables', WhatsAppCampaignFormHelper::defaultCampaignVariables(
                                filled($state) ? (int) $state : null,
                            ));
                            $set('campaign_header_file', null);
                        }),
                    Placeholder::make('template_preview_card')
                        ->label('')
                        ->content(fn (Get $get): HtmlString => WhatsAppCampaignFormHelper::renderTemplatePreviewCard(
                            filled($get('whatsapp_template_id')) ? (int) $get('whatsapp_template_id') : null,
                        ))
                        ->visible(fn (Get $get): bool => filled($get('whatsapp_template_id')))
                        ->columnSpanFull(),
                    FileUpload::make('campaign_header_file')
                        ->label(fn (Get $get): string => match ($this->headerFormat($get('whatsapp_template_id'))) {
                            'VIDEO' => 'Video for this send',
                            'DOCUMENT' => 'PDF for this send',
                            default => 'Image for this send',
                        })
                        ->helperText(fn (Get $get): string => match ($this->headerFormat($get('whatsapp_template_id'))) {
                            'VIDEO' => 'This template needs a video. Choose one MP4. The same video goes to every lead in this send.',
                            'DOCUMENT' => 'This template needs a PDF. Choose one PDF. The same PDF goes to every lead in this send.',
                            default => 'This template needs an image. Choose one JPG or PNG. The same image goes to every lead in this send.',
                        })
                        ->disk('local')
                        ->directory('whatsapp-campaign-headers')
                        ->visibility('private')
                        ->acceptedFileTypes(fn (Get $get): array => match ($this->headerFormat($get('whatsapp_template_id'))) {
                            'VIDEO' => ['video/mp4'],
                            'DOCUMENT' => ['application/pdf'],
                            default => ['image/jpeg', 'image/png'],
                        })
                        ->maxSize(fn (Get $get): int => match ($this->headerFormat($get('whatsapp_template_id'))) {
                            'VIDEO' => 16384,
                            'DOCUMENT' => 102400,
                            default => 5120,
                        })
                        ->visible(fn (Get $get): bool => in_array($this->headerFormat($get('whatsapp_template_id')), ['IMAGE', 'VIDEO', 'DOCUMENT'], true))
                        ->required(fn (Get $get): bool => in_array($this->headerFormat($get('whatsapp_template_id')), ['IMAGE', 'VIDEO', 'DOCUMENT'], true))
                        ->dehydrated(false)
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Section::make('2. Which leads')
                ->description('Target open leads by source, stream, city, status, school, class, or specific numbers.')
                ->icon(Heroicon::OutlinedFunnel)
                ->schema([
                    Select::make('lead_source')
                        ->label('Lead source')
                        ->options(fn (): array => $this->activeLeadSourceOptionsWithCounts())
                        ->searchable()
                        ->native(false)
                        ->placeholder('All active sources')
                        ->live(),
                    Select::make('lead_excel_source')
                        ->label('Excel source')
                        ->options(fn (): array => $this->excelSourceOptionsWithCounts())
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->placeholder('All uploaded Excels')
                        ->live(),
                    Select::make('lead_stream')
                        ->label('Stream')
                        ->options(fn (): array => EnquiryResource::distinctMetaOptions('stream', ['JEE', 'NEET', 'Foundation']))
                        ->searchable()
                        ->native(false)
                        ->placeholder('All streams')
                        ->live(),
                    Select::make('lead_city')
                        ->label('City')
                        ->options(fn (): array => EnquiryResource::distinctCityOptions())
                        ->searchable()
                        ->native(false)
                        ->placeholder('All cities')
                        ->live(),
                    Select::make('lead_visit_status')
                        ->label('Lead status')
                        ->options(fn (): array => collect([
                            VisitStatus::NotCalled,
                            VisitStatus::Interested,
                            VisitStatus::FollowUpRequired,
                            VisitStatus::VisitScheduled,
                            VisitStatus::AdmissionReady,
                        ])->mapWithKeys(fn (VisitStatus $s): array => [$s->value => $s->label()])->all())
                        ->native(false)
                        ->placeholder('All open statuses')
                        ->live(),
                    Select::make('lead_school_tag_id')
                        ->label('School')
                        ->options(fn (Get $get): array => $this->schoolOptionsWithCounts($get))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->placeholder('All schools')
                        ->live()
                        ->afterStateUpdated(fn (callable $set): mixed => $set('lead_class', [])),
                    Select::make('lead_class')
                        ->label('Class')
                        ->options(fn (Get $get): array => $this->classOptionsWithCounts($get))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->placeholder('All classes')
                        ->live(),
                    Select::make('lead_scope')
                        ->label('Send to')
                        ->options([
                            'all' => 'All matching leads',
                            'selected' => 'Selected leads',
                            'numbers' => 'Particular numbers',
                        ])
                        ->required()
                        ->native(false)
                        ->live()
                        ->columnSpanFull(),
                    Select::make('enquiry_ids')
                        ->label('Selected leads')
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->options(fn (Get $get): array => $this->leadOptions($get))
                        ->visible(fn (Get $get): bool => $get('lead_scope') === 'selected')
                        ->required(fn (Get $get): bool => $get('lead_scope') === 'selected')
                        ->live()
                        ->columnSpanFull(),
                    Textarea::make('lead_mobiles')
                        ->label('Mobile numbers')
                        ->placeholder('One number per line')
                        ->rows(4)
                        ->helperText('Only numbers that already belong to an open lead in this list are used.')
                        ->visible(fn (Get $get): bool => $get('lead_scope') === 'numbers')
                        ->required(fn (Get $get): bool => $get('lead_scope') === 'numbers')
                        ->live(onBlur: true)
                        ->columnSpanFull(),
                    Placeholder::make('lead_count')
                        ->label('')
                        ->content(fn (Get $get): HtmlString => $this->estimateHtml($get))
                        ->columnSpanFull(),
                ])
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3]),
            Section::make('3. Template details')
                ->description('Fill the fields below once. They apply to every lead in this campaign.')
                ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->schema(fn (Get $get): array => WhatsAppCampaignFormHelper::messageDetailFields(
                    filled($get('whatsapp_template_id')) ? (int) $get('whatsapp_template_id') : null,
                ))
                ->key(fn (Get $get): string => 'lead-message-details-'.($get('whatsapp_template_id') ?? 'none'))
                ->visible(fn (Get $get): bool => filled($get('whatsapp_template_id')))
                ->columns(2),
            Section::make('4. Send')
                ->description('Start sending immediately or save as a draft to review first.')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->schema([
                    Toggle::make('send_immediately')
                        ->label('Send immediately')
                        ->default(true)
                        ->inline(false),
                ]),
        ]);
    }

    public function send(WhatsAppCampaignService $campaigns): void
    {
        abort_unless(self::canAccess(), 403);

        $data = $this->form->getState();
        $templateId = (int) ($data['whatsapp_template_id'] ?? 0);

        if ($templateId < 1 || ! app(WhatsAppTemplateCatalog::class)->findSelectableTemplate($templateId, WhatsAppTemplateAudience::Marketing)) {
            throw ValidationException::withMessages([
                'data.whatsapp_template_id' => 'Choose an active Marketing template.',
            ]);
        }

        $payload = $this->campaignPayload($data);

        if ($campaigns->estimateAudienceCount($payload) < 1) {
            Notification::make()
                ->title('No leads to message')
                ->body('No open lead with a mobile number matches this school, class, or number list.')
                ->warning()
                ->send();

            return;
        }

        $variables = is_array($payload['campaign_variables'] ?? null) ? $payload['campaign_variables'] : [];
        $manual = collect($data['template_manual_params'] ?? [])
            ->filter(fn ($value): bool => filled($value))
            ->all();

        if ($manual !== []) {
            $variables['_manual'] = $manual;
        }

        if (filled($variables['date'] ?? null)) {
            $variables['date'] = Carbon::parse($variables['date'])->format('d M Y');
        }

        if (filled($variables['time'] ?? null)) {
            $variables['time'] = Carbon::parse($variables['time'])->format('g:i A');
        }

        $header = $this->headerFileForCampaign($data['whatsapp_template_id'] ?? null);

        if ($header !== null) {
            $variables['_header'] = $header;
        }

        $payload['campaign_variables'] = $variables;

        $campaign = $campaigns->createCampaign($payload, Auth::user());

        if ((bool) ($data['send_immediately'] ?? true)) {
            try {
                $campaigns->queueCampaign($campaign, Auth::user(), wait: false);
                Notification::make()
                    ->title('Lead campaign started')
                    ->body($campaign->total_recipients.' lead(s) will receive this message.')
                    ->success()
                    ->send();
            } catch (\RuntimeException $exception) {
                Notification::make()
                    ->title('Campaign saved but not sent')
                    ->body($exception->getMessage())
                    ->danger()
                    ->send();
            }
        } else {
            Notification::make()
                ->title('Lead campaign saved')
                ->body('Open it from the list below when you are ready to send.')
                ->success()
                ->send();
        }

        $this->redirect(LeadWhatsAppCampaignViewPage::getUrl(['campaign' => $campaign->id]));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('leadCampaignForm')
                ->livewireSubmitHandler('send')
                ->footer([
                    Actions::make([
                        Action::make('send')
                            ->label('Send to leads')
                            ->submit('send'),
                    ]),
                ]),
            View::make('filament.pages.partials.lead-whatsapp-campaigns')
                ->viewData(fn (): array => [
                    'campaigns' => $this->recentCampaigns(),
                ]),
        ]);
    }

    public function canSendAllLeads(): bool
    {
        return self::userCanSendAllLeads();
    }

    public static function userCanSendAllLeads(): bool
    {
        return CrmAccess::can(Auth::user(), CrmPermission::LeadsViewAll);
    }

    /**
     * @return array<int, string>
     */
    protected function schoolOptionsWithCounts(Get $get): array
    {
        $query = $this->visibleLeadQuery();

        $classes = array_values(array_filter(array_map(
            fn (mixed $v): string => trim((string) $v),
            is_array($get('lead_class')) ? $get('lead_class') : (filled($get('lead_class')) ? [$get('lead_class')] : []),
        )));

        if ($classes !== []) {
            $query->where(function ($inner) use ($classes): void {
                foreach ($classes as $classValue) {
                    $inner->orWhere(function ($sub) use ($classValue): void {
                        EnquiryResource::constrainToClass($sub, $classValue);
                    });
                }
            });
        }

        $counts = (clone $query)
            ->whereNotNull('lead_school_tag_id')
            ->selectRaw('lead_school_tag_id, count(*) as lead_count')
            ->groupBy('lead_school_tag_id')
            ->pluck('lead_count', 'lead_school_tag_id');

        if ($counts->isEmpty()) {
            return [];
        }

        return LeadTag::query()
            ->where('kind', LeadTagKind::School->value)
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get()
            ->mapWithKeys(function (LeadTag $tag) use ($counts): array {
                $count = (int) ($counts[$tag->id] ?? 0);

                return [$tag->id => $tag->name.' ('.$count.' lead'.($count === 1 ? '' : 's').')'];
            })
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function classOptionsWithCounts(Get $get): array
    {
        $query = $this->visibleLeadQuery();

        $schoolIds = WhatsAppCampaignService::idList($get('lead_school_tag_id'));

        if ($schoolIds !== []) {
            $query->whereIn('lead_school_tag_id', $schoolIds);
        }

        $tagNames = LeadTag::query()
            ->where('kind', LeadTagKind::ClassName->value)
            ->pluck('name', 'id');

        $counts = [];

        $query->toBase()
            ->select(['lead_class_tag_id', 'leadsquared_meta'])
            ->get()
            ->each(function (object $row) use (&$counts, $tagNames): void {
                $classVal = filled($row->lead_class_tag_id ?? null)
                    ? ($tagNames[(int) $row->lead_class_tag_id] ?? null)
                    : null;

                if ($classVal === null && filled($row->leadsquared_meta ?? null)) {
                    $meta = is_string($row->leadsquared_meta)
                        ? json_decode($row->leadsquared_meta, true)
                        : (array) $row->leadsquared_meta;
                    if (is_array($meta) && filled($meta['current_class'] ?? null)) {
                        $classVal = trim((string) $meta['current_class']);
                    }
                }

                $key = LeadClassName::normalize((string) $classVal);

                if ($key === '') {
                    return;
                }

                $counts[$key] = ($counts[$key] ?? 0) + 1;
            });

        uksort($counts, fn (string $left, string $right): int => LeadClassName::sortKey($left) <=> LeadClassName::sortKey($right));

        $options = [];

        foreach ($counts as $key => $count) {
            $options[$key] = LeadClassName::display($key).' ('.$count.' lead'.($count === 1 ? '' : 's').')';
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    protected function leadOptions(Get $get): array
    {
        $viewer = Auth::user();

        return $this->visibleLeadQuery($get)
            ->with(['student', 'schoolTag', 'classTag'])
            ->latest('id')
            ->limit(300)
            ->get()
            ->mapWithKeys(function (Enquiry $enquiry) use ($viewer): array {
                $name = $enquiry->student?->name ?? 'Lead';
                $mobile = filled($enquiry->student?->mobile)
                    ? CrmAccess::studentMobileLabel($viewer, $enquiry->student->mobile)
                    : 'No mobile';
                $class = $enquiry->leadClassLabel();

                return [$enquiry->id => trim($name.' · '.$mobile.' · '.$class)];
            })
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function activeLeadSourceOptionsWithCounts(): array
    {
        $counts = $this->visibleLeadQuery()
            ->whereNotNull('lead_source')
            ->selectRaw('lead_source, COUNT(*) as lead_count')
            ->groupBy('lead_source')
            ->pluck('lead_count', 'lead_source')
            ->all();

        $options = [];

        foreach (LeadSource::cases() as $source) {
            if ($source->isSystemEnrollment()) {
                continue;
            }

            $count = (int) ($counts[$source->value] ?? 0);
            if ($count > 0) {
                $options[$source->value] = $source->label().' ('.$count.')';
            }
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    protected function excelSourceOptionsWithCounts(): array
    {
        return $this->visibleLeadQuery()
            ->whereNotNull('excel_source_name')
            ->where('excel_source_name', '!=', '')
            ->selectRaw('excel_source_name, COUNT(*) as lead_count')
            ->groupBy('excel_source_name')
            ->orderBy('excel_source_name')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (string) $row->excel_source_name => (string) $row->excel_source_name.' ('.(int) $row->lead_count.')',
            ])
            ->all();
    }

    protected function visibleLeadQuery(?Get $get = null)
    {
        $query = Enquiry::query()->openPipelineLeads();

        if (! $this->canSendAllLeads()) {
            $query->where('meeting_with_user_id', Auth::id())
                ->whereNotNull('calling_assigned_at');
        }

        if ($get !== null) {
            if (filled($get('lead_source'))) {
                $sourceVal = (string) $get('lead_source');
                if ($sourceVal === LeadSource::LeadSquared->value) {
                    $query->where(function ($inner) use ($sourceVal): void {
                        $inner->where('lead_source', $sourceVal)
                            ->orWhereNotNull('leadsquared_prospect_id');
                    });
                } else {
                    $query->where('lead_source', $sourceVal);
                }
            }

            $excelSources = array_values(array_filter(array_map(
                fn (mixed $v): string => trim((string) $v),
                is_array($get('lead_excel_source')) ? $get('lead_excel_source') : (filled($get('lead_excel_source')) ? [$get('lead_excel_source')] : []),
            )));

            if ($excelSources !== []) {
                $query->whereIn('excel_source_name', $excelSources);
            }

            if (filled($get('lead_stream'))) {
                EnquiryResource::whereJsonFieldEquals($query, 'stream', (string) $get('lead_stream'));
            }

            if (filled($get('lead_city'))) {
                $city = mb_strtolower(trim((string) $get('lead_city')));
                $query->whereHas(
                    'student',
                    fn ($student) => $student->whereRaw('LOWER(city) = ?', [$city]),
                );
            }

            if (filled($get('lead_visit_status'))) {
                $statusVal = (string) $get('lead_visit_status');
                if ($statusVal === VisitStatus::NotCalled->value) {
                    $query->where(function ($inner) use ($statusVal): void {
                        $inner->whereNull('latest_visit_status')
                            ->orWhere('latest_visit_status', $statusVal);
                    });
                } else {
                    $query->where('latest_visit_status', $statusVal);
                }
            }

            $schoolIds = WhatsAppCampaignService::idList($get('lead_school_tag_id'));

            if ($schoolIds !== []) {
                $query->whereIn('lead_school_tag_id', $schoolIds);
            }

            $classes = array_values(array_filter(array_map(
                fn (mixed $v): string => trim((string) $v),
                is_array($get('lead_class')) ? $get('lead_class') : (filled($get('lead_class')) ? [$get('lead_class')] : []),
            )));

            if ($classes !== []) {
                $query->where(function ($inner) use ($classes): void {
                    foreach ($classes as $classValue) {
                        $inner->orWhere(function ($sub) use ($classValue): void {
                            EnquiryResource::constrainToClass($sub, $classValue);
                        });
                    }
                });
            }
        }

        return $query;
    }

    protected function estimateHtml(Get $get): HtmlString
    {
        $count = app(WhatsAppCampaignService::class)->estimateAudienceCount($this->campaignPayload([
            'whatsapp_template_id' => $get('whatsapp_template_id') ?: 0,
            'lead_source' => $get('lead_source'),
            'lead_excel_source' => $get('lead_excel_source'),
            'lead_stream' => $get('lead_stream'),
            'lead_city' => $get('lead_city'),
            'lead_visit_status' => $get('lead_visit_status'),
            'lead_school_tag_id' => $get('lead_school_tag_id'),
            'lead_class' => $get('lead_class'),
            'lead_scope' => $get('lead_scope'),
            'enquiry_ids' => $get('enquiry_ids'),
            'lead_mobiles' => $get('lead_mobiles'),
        ]));

        $tone = $count > 0
            ? 'border-amber-200/90 bg-gradient-to-r from-amber-50 to-orange-50/60 text-slate-800 dark:border-amber-500/20 dark:from-amber-500/10 dark:to-orange-500/10 dark:text-slate-100'
            : 'border-dashed border-slate-300 bg-slate-50 text-slate-500 dark:border-white/15 dark:bg-white/5 dark:text-slate-400';

        $numTone = $count > 0
            ? 'text-amber-700 dark:text-amber-300'
            : 'text-slate-500 dark:text-slate-400';

        $sub = $count > 0
            ? '<p class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">Only open leads with a valid mobile number are included.</p>'
            : '<p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Adjust your filters or selection above to match leads.</p>';

        $costHtml = '';
        $templateId = $get('whatsapp_template_id');
        if ($count > 0 && filled($templateId) && CrmAccess::canSeeMessageCost(Auth::user())) {
            $template = WhatsAppTemplate::query()->find((int) $templateId);
            if ($template) {
                $estimate = app(MetaWhatsAppCostEstimator::class)->estimateForTemplate(
                    (string) $template->name,
                    data_get($template->provider_meta, 'meta_language'),
                );
                $unitCost = (float) ($estimate['cost_inr'] ?? 0);
                $totalCost = round($unitCost * $count, 2);
                $categoryLabel = (string) ($estimate['category_label'] ?? 'Template');
                $costHtml = '<div class="mt-2 inline-flex flex-wrap items-center gap-2 rounded-lg bg-white/80 px-3 py-1.5 text-xs font-medium text-slate-700 ring-1 ring-amber-200/80 dark:bg-slate-900/60 dark:text-slate-200 dark:ring-amber-500/30">'
                    .'<span>Est. cost: <strong class="tabular-nums text-slate-950 dark:text-white">&#8377;'.number_format($totalCost, 2).'</strong></span>'
                    .'<span class="text-slate-400">·</span>'
                    .'<span class="tabular-nums text-slate-500 dark:text-slate-400">&#8377;'.number_format($unitCost, 2).'/msg ('.e($categoryLabel).')</span>'
                    .'</div>';
            }
        }

        return new HtmlString(
            '<div class="rounded-xl border px-4 py-3 '.$tone.'">'
            .'<p class="text-sm"><strong class="text-2xl tabular-nums '.$numTone.'">'.$count.'</strong>'
            .' lead'.($count === 1 ? '' : 's').' will receive this message</p>'
            .$sub
            .$costHtml
            .'</div>'
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function campaignPayload(array $data): array
    {
        $scope = (string) ($data['lead_scope'] ?? 'all');

        return [
            'name' => (string) ($data['name'] ?? WhatsAppCampaignFormHelper::generateDefaultName()),
            'whatsapp_template_id' => (int) ($data['whatsapp_template_id'] ?? 0),
            'audience_type' => WhatsAppAudienceType::Leads->value,
            'lead_scope' => $scope,
            'lead_source' => $data['lead_source'] ?? null,
            'lead_excel_source' => $data['lead_excel_source'] ?? null,
            'lead_stream' => $data['lead_stream'] ?? null,
            'lead_city' => $data['lead_city'] ?? null,
            'lead_visit_status' => $data['lead_visit_status'] ?? null,
            'lead_school_tag_id' => $data['lead_school_tag_id'] ?? null,
            'lead_class' => $data['lead_class'] ?? null,
            'enquiry_ids' => $scope === 'selected' ? ($data['enquiry_ids'] ?? []) : [],
            'lead_mobiles' => $scope === 'numbers' ? ($data['lead_mobiles'] ?? '') : '',
            'assigned_staff_id' => $this->canSendAllLeads() ? null : Auth::id(),
            'campaign_variables' => is_array($data['campaign_variables'] ?? null) ? $data['campaign_variables'] : [],
        ];
    }

    protected function headerFormat(mixed $templateId): ?string
    {
        if (! filled($templateId)) {
            return null;
        }

        $name = \App\Models\WhatsAppTemplate::query()->whereKey((int) $templateId)->value('name');

        return is_string($name) && $name !== ''
            ? app(WhatsAppTemplateCatalog::class)->headerFormatForName($name)
            : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function headerFileForCampaign(mixed $templateId): ?array
    {
        $format = $this->headerFormat($templateId);

        if (! in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            return null;
        }

        $fileState = data_get($this->form->getRawState(), 'campaign_header_file');

        if (is_array($fileState)) {
            $fileState = $fileState[array_key_first($fileState)] ?? null;
        }

        $media = app(MetaWhatsAppMediaService::class);
        $prepared = $fileState instanceof UploadedFile
            ? $media->headerMediaForTemplateSend($fileState, (string) $format)
            : $media->headerMediaForStoredFile(is_string($fileState) ? $fileState : null, (string) $format);

        $header = is_array($prepared['header'] ?? null) ? $prepared['header'] : null;

        if (($prepared['status'] ?? '') !== 'success' || blank($header['id'] ?? null)) {
            throw ValidationException::withMessages([
                'campaign_header_file' => (string) ($prepared['error'] ?? 'Choose a file for this template before sending.'),
            ]);
        }

        return [
            'type' => strtolower((string) ($header['type'] ?? '')),
            'id' => (string) $header['id'],
            'path' => $header['path'] ?? null,
            'mime' => $header['mime'] ?? null,
            'filename' => $header['filename'] ?? null,
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, WhatsAppCampaign>
     */
    protected function recentCampaigns()
    {
        $query = WhatsAppCampaign::query()
            ->with('template')
            ->where('audience_type', WhatsAppAudienceType::Leads->value)
            ->latest('id')
            ->limit(20);

        if (! $this->canSendAllLeads()) {
            $query->where('created_by', Auth::id());
        }

        return $query->get();
    }
}

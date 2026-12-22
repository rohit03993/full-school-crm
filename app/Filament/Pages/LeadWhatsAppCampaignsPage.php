<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LeadTagKind;
use App\Enums\LicenseFeature;
use App\Enums\RoleName;
use App\Enums\StaffJobRole;
use App\Enums\WhatsAppAudienceType;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Models\Enquiry;
use App\Models\LeadTag;
use App\Models\WhatsAppCampaign;
use App\Services\MetaWhatsAppMediaService;
use App\Services\WhatsAppCampaignService;
use App\Services\WhatsAppTemplateCatalog;
use App\Support\CrmAccess;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\FeatureGate;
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

    protected static ?int $navigationSort = 22;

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
                ->schema([
                    TextInput::make('name')
                        ->label('Campaign name')
                        ->required()
                        ->maxLength(255),
                    Select::make('whatsapp_template_id')
                        ->label('WhatsApp template')
                        ->options(fn (): array => app(WhatsAppTemplateCatalog::class)->selectableTemplateOptions())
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
                        ->label('File for this send')
                        ->disk('local')
                        ->directory('whatsapp-campaign-headers')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'video/mp4', 'application/pdf'])
                        ->maxSize(16384)
                        ->visible(fn (Get $get): bool => in_array($this->headerFormat($get('whatsapp_template_id')), ['IMAGE', 'VIDEO', 'DOCUMENT'], true))
                        ->required(fn (Get $get): bool => in_array($this->headerFormat($get('whatsapp_template_id')), ['IMAGE', 'VIDEO', 'DOCUMENT'], true))
                        ->dehydrated(false)
                        ->columnSpanFull(),
                ]),
            Section::make('2. Which leads')
                ->description('School and class use the values saved on the lead.')
                ->schema([
                    Select::make('lead_school_tag_id')
                        ->label('School')
                        ->options(fn (): array => $this->schoolOptions())
                        ->searchable()
                        ->native(false)
                        ->placeholder('All schools')
                        ->live(),
                    Select::make('lead_class')
                        ->label('Class')
                        ->options(fn (): array => EnquiryResource::classFilterOptions())
                        ->searchable()
                        ->native(false)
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
                        ->live(),
                    Select::make('enquiry_ids')
                        ->label('Selected leads')
                        ->multiple()
                        ->searchable()
                        ->options(fn (Get $get): array => $this->leadOptions($get))
                        ->visible(fn (Get $get): bool => $get('lead_scope') === 'selected')
                        ->required(fn (Get $get): bool => $get('lead_scope') === 'selected')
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
                ->columns(2),
            Section::make('3. Template details')
                ->schema(fn (Get $get): array => WhatsAppCampaignFormHelper::messageDetailFields(
                    filled($get('whatsapp_template_id')) ? (int) $get('whatsapp_template_id') : null,
                ))
                ->visible(fn (Get $get): bool => filled($get('whatsapp_template_id')))
                ->columns(2),
            Section::make('4. Send')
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
    protected function schoolOptions(): array
    {
        $query = LeadTag::query()
            ->where('kind', LeadTagKind::School->value)
            ->orderBy('name');

        if (! $this->canSendAllLeads()) {
            $ids = $this->visibleLeadQuery()->whereNotNull('lead_school_tag_id')->pluck('lead_school_tag_id');
            $query->whereIn('id', $ids);
        }

        return $query->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    protected function leadOptions(Get $get): array
    {
        return $this->visibleLeadQuery($get)
            ->with(['student', 'schoolTag', 'classTag'])
            ->latest('id')
            ->limit(300)
            ->get()
            ->mapWithKeys(function (Enquiry $enquiry): array {
                $name = $enquiry->student?->name ?? 'Lead';
                $mobile = $enquiry->student?->mobile ?: 'No mobile';
                $class = $enquiry->leadClassLabel();

                return [$enquiry->id => trim($name.' · '.$mobile.' · '.$class)];
            })
            ->all();
    }

    protected function visibleLeadQuery(?Get $get = null)
    {
        $query = Enquiry::query()->openPipelineLeads();

        if (! $this->canSendAllLeads()) {
            $query->where('meeting_with_user_id', Auth::id())
                ->whereNotNull('calling_assigned_at');
        }

        if ($get !== null && filled($get('lead_school_tag_id'))) {
            $query->where('lead_school_tag_id', (int) $get('lead_school_tag_id'));
        }

        if ($get !== null && filled($get('lead_class'))) {
            EnquiryResource::constrainToClass($query, (string) $get('lead_class'));
        }

        return $query;
    }

    protected function estimateHtml(Get $get): HtmlString
    {
        $count = app(WhatsAppCampaignService::class)->estimateAudienceCount($this->campaignPayload([
            'whatsapp_template_id' => $get('whatsapp_template_id') ?: 0,
            'lead_school_tag_id' => $get('lead_school_tag_id'),
            'lead_class' => $get('lead_class'),
            'lead_scope' => $get('lead_scope'),
            'enquiry_ids' => $get('enquiry_ids'),
            'lead_mobiles' => $get('lead_mobiles'),
        ]));

        return new HtmlString(
            '<div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-slate-800">'
            .'<strong class="text-2xl tabular-nums text-amber-800">'.$count.'</strong>'
            .' lead'.($count === 1 ? '' : 's').' will receive this message'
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

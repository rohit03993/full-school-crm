<?php

namespace App\Filament\Resources\WebsiteForms;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\WebsiteFormStatus;
use App\Enums\WhatsAppLiveCampaignStatus;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Filament\Resources\WebsiteForms\Pages\CreateWebsiteForm;
use App\Filament\Resources\WebsiteForms\Pages\EditWebsiteForm;
use App\Filament\Resources\WebsiteForms\Pages\ListWebsiteForms;
use App\Filament\Support\CrmTable;
use App\Models\WebsiteForm;
use App\Models\WhatsAppLiveCampaign;
use App\Support\CrmNavigation;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

class WebsiteFormResource extends Resource
{
    use RequiresCrmPermission;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::SettingsManage;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::Enquiries;
    }

    protected static ?string $model = WebsiteForm::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'Website forms';

    protected static ?string $modelLabel = 'Website form';

    protected static ?string $pluralModelLabel = 'Website forms';

    protected static ?int $navigationSort = 52;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_LEADS;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('keys')
            ->withCount('enquiries');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Form')
                ->description('Approve the form, then copy its link. Put that link on any website, message, or poster. The Contact page row is the enquiry form on the school website. Edit that row to change its questions and WhatsApp message.')
                ->schema([
                    TextInput::make('name')
                        ->required()
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->helperText(fn (?WebsiteForm $record): string => $record?->is_contact_page === true
                            ? 'This name is only for the Website forms list. Parents still see the Contact page.'
                            : 'Shown as the title of the public form.'),
                    TextInput::make('slug')
                        ->helperText('Used in the link. Leave blank to build it from the name. For the Horizon scholarship page, use scholarship.')
                        ->maxLength(120)
                        ->alphaDash()
                        ->unique(ignoreRecord: true)
                        ->hidden(fn (?WebsiteForm $record): bool => $record?->is_contact_page === true),
                    TextInput::make('website_url')
                        ->label('Website address')
                        ->url()
                        ->maxLength(255)
                        ->hidden(fn (?WebsiteForm $record): bool => $record?->is_contact_page === true)
                        ->helperText('Optional. Parents can go back to this page after they register.'),
                    Hidden::make('name_field')->default('name'),
                    Hidden::make('mobile_field')->default('mobile'),
                    Hidden::make('parent_field'),
                    TextInput::make('student_label')
                        ->label('Student\'s name')
                        ->required()
                        ->maxLength(80)
                        ->default('What is the student\'s name?')
                        ->helperText('Always on the form. The answer is saved as the student.'),
                    Toggle::make('ask_parent')
                        ->label('Ask for the guardian\'s name')
                        ->default(true)
                        ->live(),
                    TextInput::make('parent_label')
                        ->label('Guardian\'s name')
                        ->maxLength(80)
                        ->default('Guardian\'s name?')
                        ->required(fn (Get $get): bool => (bool) $get('ask_parent'))
                        ->visible(fn (Get $get): bool => (bool) $get('ask_parent'))
                        ->helperText('The answer is saved as the guardian on the lead.'),
                    TextInput::make('mobile_label')
                        ->label('WhatsApp number')
                        ->required()
                        ->maxLength(80)
                        ->default('WhatsApp number?')
                        ->helperText('Always on the form. The answer is saved as the mobile.'),
                    Toggle::make('asks_one_by_one')
                        ->label('Ask one question at a time')
                        ->default(false)
                        ->visible(fn (?WebsiteForm $record): bool => $record?->is_contact_page !== true)
                        ->helperText('Off keeps every question on one page. On shows one question, then the next.'),
                    Repeater::make('questions')
                        ->label('Other questions')
                        ->schema([
                            Hidden::make('key'),
                            TextInput::make('label')
                                ->label('Question')
                                ->required()
                                ->maxLength(80),
                            TagsInput::make('options')
                                ->label('Choices')
                                ->placeholder('Type a choice, then press Enter')
                                ->helperText('Leave empty when the parent should type the answer. Name the question City and leave choices empty to show every Uttar Pradesh city, with Agra selected.'),
                        ])
                        ->addActionLabel('Add question')
                        ->reorderable()
                        ->maxItems(12)
                        ->defaultItems(0)
                        ->itemLabel(fn (array $state): ?string => filled($state['label'] ?? null) ? (string) $state['label'] : 'New question')
                        ->columnSpanFull(),
                ]),
            Section::make('WhatsApp reply')
                ->description('Off until you turn it on. The first message must be an approved template on a live campaign. The lead is still saved if WhatsApp fails.')
                ->schema([
                    Toggle::make('whatsapp_enabled')
                        ->label('Send WhatsApp when a lead arrives')
                        ->default(false)
                        ->live(),
                    Select::make('whatsapp_live_campaign_id')
                        ->label('Live campaign')
                        ->options(fn (): array => WhatsAppLiveCampaign::query()
                            ->where('status', WhatsAppLiveCampaignStatus::Live)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->visible(fn (Get $get): bool => (bool) $get('whatsapp_enabled')),
                    Textarea::make('template_fields_text')
                        ->label('Template blanks')
                        ->rows(4)
                        ->helperText('One website field per line, in the same order as the template blanks. Leave blank to send the student name as the first blank.')
                        ->visible(fn (Get $get): bool => (bool) $get('whatsapp_enabled')),
                ]),
            Section::make('Give this to the website')
                ->description('Approve the form, generate a key, and copy this block. A new website uses this same address pattern. No further CRM code change is required.')
                ->visibleOn('edit')
                ->schema([
                    Placeholder::make('public_link')
                        ->label('Form link')
                        ->content(function (?WebsiteForm $record): HtmlString {
                            if ($record === null) {
                                return new HtmlString('');
                            }

                            $note = $record->isActive()
                                ? 'Open this when the visitor should fill the form on the CRM.'
                                : 'Approve the form before sharing this link.';

                            return new HtmlString(
                                '<code>'.e($record->publicUrl()).'</code><br><span>'.e($note).'</span>'
                            );
                        }),
                    Placeholder::make('endpoint')
                        ->label('API address')
                        ->visible(fn (?WebsiteForm $record): bool => $record?->is_contact_page !== true)
                        ->content(function (?WebsiteForm $record): HtmlString {
                            if ($record === null) {
                                return new HtmlString('');
                            }

                            $key = $record->currentKey()?->key_prefix
                                ? 'A key is active. Generate a new key to replace it. The full key is shown only once.'
                                : 'No key yet. Click Generate API key and copy it once.';

                            return new HtmlString(
                                '<div class="space-y-2 text-sm">'
                                .'<p><strong>POST</strong> <code>'.e($record->endpointUrl()).'</code></p>'
                                .'<p>'.e($key).'</p>'
                                .'<pre class="overflow-x-auto rounded-lg bg-gray-950 p-3 text-xs text-gray-100">'
                                .e($record->apiExample())
                                .'</pre></div>'
                            );
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return CrmTable::configure($table)
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('public_url')
                    ->label('Link')
                    ->state(fn (WebsiteForm $record): string => $record->publicUrl())
                    ->copyable()
                    ->limit(40),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (WebsiteFormStatus $state): string => $state->label())
                    ->color(fn (WebsiteFormStatus $state): string => $state === WebsiteFormStatus::Active ? 'success' : 'gray'),
                IconColumn::make('whatsapp_enabled')
                    ->label('WhatsApp')
                    ->boolean(),
                TextColumn::make('enquiries_count')
                    ->label('Leads')
                    ->sortable(),
                TextColumn::make('key_prefix')
                    ->label('Key')
                    ->state(fn (WebsiteForm $record): ?string => $record->currentKey()?->key_prefix)
                    ->placeholder('None'),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWebsiteForms::route('/'),
            'create' => CreateWebsiteForm::route('/create'),
            'edit' => EditWebsiteForm::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareFormData(array $data): array
    {
        if (blank($data['slug'] ?? null) && filled($data['name'] ?? null)) {
            $data['slug'] = str((string) $data['name'])->slug()->toString();
        }

        $lines = preg_split('/\r\n|\r|\n/', (string) ($data['template_fields_text'] ?? '')) ?: [];
        $data['template_fields'] = array_values(array_filter(array_map(
            fn (string $line): string => trim($line),
            $lines,
        )));
        unset($data['template_fields_text']);

        $data['website_url'] = filled($data['website_url'] ?? null) ? trim((string) $data['website_url']) : null;
        $data['asks_one_by_one'] = (bool) ($data['asks_one_by_one'] ?? false);
        $data['name_field'] = filled($data['name_field'] ?? null) ? trim((string) $data['name_field']) : 'name';
        $data['mobile_field'] = filled($data['mobile_field'] ?? null) ? trim((string) $data['mobile_field']) : 'mobile';

        if (array_key_exists('ask_parent', $data)) {
            $data['parent_field'] = $data['ask_parent']
                ? (filled($data['parent_field'] ?? null) ? trim((string) $data['parent_field']) : 'parent_name')
                : null;
            unset($data['ask_parent']);
        } else {
            $data['parent_field'] = filled($data['parent_field'] ?? null) ? trim((string) $data['parent_field']) : null;
        }

        $data['question_labels'] = [
            'student' => filled($data['student_label'] ?? null) ? trim((string) $data['student_label']) : 'What is the student\'s name?',
            'parent' => filled($data['parent_label'] ?? null) ? trim((string) $data['parent_label']) : 'Guardian\'s name?',
            'mobile' => filled($data['mobile_label'] ?? null) ? trim((string) $data['mobile_label']) : 'WhatsApp number?',
        ];
        unset($data['student_label'], $data['parent_label'], $data['mobile_label']);

        $reserved = array_filter([
            $data['name_field'],
            $data['mobile_field'],
            (string) ($data['parent_field'] ?? ''),
            'apiKey',
            'fields',
        ]);
        $data['extra_fields'] = WebsiteForm::questionsFromRows(
            is_array($data['questions'] ?? null) ? $data['questions'] : [],
            $reserved,
        );
        unset($data['questions']);

        if (empty($data['whatsapp_enabled'])) {
            $data['whatsapp_enabled'] = false;
            $data['whatsapp_live_campaign_id'] = null;
            $data['template_fields'] = [];
        }

        return $data;
    }
}

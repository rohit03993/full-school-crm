<?php

namespace App\Filament\Resources\MetaWhatsAppTemplates;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\WhatsAppTemplateAudience;
use App\Support\CrmAccess;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Filament\Resources\MetaWhatsAppTemplates\Pages\CreateMetaWhatsAppTemplate;
use App\Filament\Resources\MetaWhatsAppTemplates\Pages\EditMetaWhatsAppTemplate;
use App\Filament\Resources\MetaWhatsAppTemplates\Pages\ListMetaWhatsAppTemplates;
use App\Filament\Support\CrmTable;
use App\Models\MetaWhatsAppTemplate;
use App\Models\WhatsAppTemplate;
use App\Services\MetaWhatsAppTemplateDeleteService;
use App\Services\WhatsAppTemplateParamResolver;
use App\Support\CrmMenuLabels;
use App\Support\CombinedHomeworkWhatsAppTemplate;
use App\Support\CrmNavigation;
use App\Support\FeeReminderWhatsAppTemplate;
use App\Support\HomeworkNotDoneWhatsAppTemplate;
use App\Support\HomeworkShareWhatsAppTemplate;
use App\Support\LoginOtpWhatsAppTemplate;
use App\Support\OccasionWishWhatsAppTemplate;
use App\Support\StaffPunchWhatsAppTemplate;
use App\Support\StudentPunchWhatsAppTemplate;
use App\Support\TestMarksWhatsAppTemplate;
use App\Support\MetaWhatsAppTemplateBuilder;
use App\Support\MetaWhatsAppTemplateVariableHelper;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Notifications\Notification;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use UnitEnum;

class MetaWhatsAppTemplateResource extends Resource
{
    use RequiresCrmPermission;

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::WhatsappOps;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::WhatsApp;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?string $model = MetaWhatsAppTemplate::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = null;

    protected static ?string $modelLabel = 'WhatsApp Template';

    protected static ?string $pluralModelLabel = 'WhatsApp Templates';

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::whatsAppTemplates();
    }

    protected static ?int $navigationSort = 15;

    protected static string|UnitEnum|null $navigationGroup = CrmNavigation::GROUP_META_WHATSAPP;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Submit to Meta')
                ->description('Creates a template on your WhatsApp Business account. Meta usually approves within minutes to 24 hours — click Sync on the list page to refresh status.')
                ->schema(static::createFormSchema())
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record === null),
            Section::make('Template details')
                ->description('Changing the message words sends them to WhatsApp for approval again. The name stays the same. Sending pauses until the status is Approved. Mapping and Active do not ask WhatsApp again.')
                ->schema(static::editFormSchema())
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null),
        ]);
    }

    /**
     * @return list<\Filament\Forms\Components\Component>
     */
    protected static function createFormSchema(): array
    {
        return [
            Placeholder::make('fee_reminder_copy_guide')
                ->hiddenLabel()
                ->content(new HtmlString(
                    '<div class="space-y-2">'
                    .'<div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm dark:border-white/10 dark:bg-white/5">'
                    .'<p class="font-bold text-gray-950 dark:text-white">Any template (generic)</p>'
                    .'<p class="mt-1 text-xs text-gray-600 dark:text-gray-300">'
                    .'Use <code class="text-xs">{{1}}</code>, <code class="text-xs">{{2}}</code>, … in the body. Each number then asks which CRM field it is (student name, class, father name) and a sample word for Meta.'
                    .'</p></div>'
                    .'<div class="rounded-xl border border-amber-200/70 bg-amber-50/50 px-4 py-3 text-sm dark:border-amber-500/20 dark:bg-amber-500/5">'
                    .'<p class="font-bold text-gray-950 dark:text-white">Known CRM presets (optional)</p>'
                    .'<p class="mt-1 text-xs text-gray-600 dark:text-gray-300">'
                    .'Name <code class="text-xs">'.e(FeeReminderWhatsAppTemplate::UPCOMING_NAME).'</code>, <code class="text-xs">'.e(FeeReminderWhatsAppTemplate::DUE_NAME).'</code>, <code class="text-xs">'.e(FeeReminderWhatsAppTemplate::OVERDUE_NAME).'</code> (or <code class="text-xs">'.e(FeeReminderWhatsAppTemplate::NAME).'</code>), <code class="text-xs">'.e(StudentPunchWhatsAppTemplate::IN_NAME).'</code> / <code class="text-xs">'.e(StudentPunchWhatsAppTemplate::OUT_NAME).'</code> (or <code class="text-xs">manual_in</code> / <code class="text-xs">manual_out</code>), <code class="text-xs">'.e(StudentPunchWhatsAppTemplate::ABSENT_NAME).'</code>, <code class="text-xs">'.e(HomeworkNotDoneWhatsAppTemplate::NAME).'</code>, <code class="text-xs">'.e(HomeworkShareWhatsAppTemplate::NAME).'</code> / <code class="text-xs">homework_update</code>, <code class="text-xs">'.e(CombinedHomeworkWhatsAppTemplate::NAME).'</code>, <code class="text-xs">'.e(StaffPunchWhatsAppTemplate::IN_NAME).'</code> / <code class="text-xs">'.e(StaffPunchWhatsAppTemplate::OUT_NAME).'</code>, <code class="text-xs">'.e(TestMarksWhatsAppTemplate::NAME).'</code>, <code class="text-xs">'.e(LoginOtpWhatsAppTemplate::NAME).'</code>, <code class="text-xs">'.e(OccasionWishWhatsAppTemplate::STUDENT_BIRTHDAY_NAME).'</code>, <code class="text-xs">'.e(OccasionWishWhatsAppTemplate::STAFF_BIRTHDAY_NAME).'</code>, <code class="text-xs">'.e(OccasionWishWhatsAppTemplate::STAFF_ANNIVERSARY_NAME).'</code>, or <code class="text-xs">'.e(OccasionWishWhatsAppTemplate::DAILY_REPORT_NAME).'</code>, leave body blank and blur the name — body + samples auto-fill. <strong>login_otp</strong> is submitted as Authentication (Copy code), not Utility.'
                    .'</p></div></div>'
                ))
                ->columnSpanFull(),
            TextInput::make('name')
                ->label('Template name')
                ->required()
                ->maxLength(64)
                ->helperText('Custom names are fine. Presets: '.FeeReminderWhatsAppTemplate::UPCOMING_NAME.', '.StudentPunchWhatsAppTemplate::IN_NAME.', '.StudentPunchWhatsAppTemplate::OUT_NAME.', '.StudentPunchWhatsAppTemplate::ABSENT_NAME.', '.HomeworkNotDoneWhatsAppTemplate::NAME.', '.HomeworkShareWhatsAppTemplate::NAME.', '.CombinedHomeworkWhatsAppTemplate::NAME.', '.StaffPunchWhatsAppTemplate::IN_NAME.', '.StaffPunchWhatsAppTemplate::OUT_NAME.', '.TestMarksWhatsAppTemplate::NAME.', '.LoginOtpWhatsAppTemplate::NAME.', '.OccasionWishWhatsAppTemplate::STUDENT_BIRTHDAY_NAME.', '.OccasionWishWhatsAppTemplate::STAFF_BIRTHDAY_NAME.', '.OccasionWishWhatsAppTemplate::STAFF_ANNIVERSARY_NAME.', '.OccasionWishWhatsAppTemplate::DAILY_REPORT_NAME)
                ->live(onBlur: true)
                ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                    $normalized = MetaWhatsAppTemplateBuilder::normalizeName((string) $state);
                    $set('name', $normalized);

                    if ($preset = FeeReminderWhatsAppTemplate::formPresetForName($normalized)) {
                        $set('category', $preset['category']);
                        $set('body_text', $preset['body_text']);
                        $set('body_variable_samples', $preset['body_variable_samples']);

                        return;
                    }

                    if (HomeworkNotDoneWhatsAppTemplate::looksLikeName($normalized)) {
                        $set('category', HomeworkNotDoneWhatsAppTemplate::CATEGORY);
                        $set('body_text', HomeworkNotDoneWhatsAppTemplate::BODY);
                        $set('body_variable_samples', HomeworkNotDoneWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (\App\Support\StudentReportWhatsAppTemplate::looksLikeName($normalized)) {
                        $set('category', \App\Support\StudentReportWhatsAppTemplate::CATEGORY);
                        $set('body_text', \App\Support\StudentReportWhatsAppTemplate::BODY);
                        $set('body_variable_samples', \App\Support\StudentReportWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (CombinedHomeworkWhatsAppTemplate::looksLikeName($normalized)) {
                        $set('category', CombinedHomeworkWhatsAppTemplate::CATEGORY);
                        $set('body_text', CombinedHomeworkWhatsAppTemplate::BODY);
                        $set('body_variable_samples', CombinedHomeworkWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (HomeworkShareWhatsAppTemplate::looksLikeName($normalized)) {
                        $set('category', HomeworkShareWhatsAppTemplate::CATEGORY);
                        $set('body_text', HomeworkShareWhatsAppTemplate::BODY);
                        $set('body_variable_samples', HomeworkShareWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (OccasionWishWhatsAppTemplate::looksLikeStudentBirthday($normalized)) {
                        $set('category', OccasionWishWhatsAppTemplate::CATEGORY);
                        $set('body_text', OccasionWishWhatsAppTemplate::STUDENT_BIRTHDAY_BODY);
                        $set('body_variable_samples', OccasionWishWhatsAppTemplate::sampleRows(OccasionWishWhatsAppTemplate::wishVariables()));

                        return;
                    }

                    if (OccasionWishWhatsAppTemplate::looksLikeStaffBirthday($normalized)) {
                        $set('category', OccasionWishWhatsAppTemplate::CATEGORY);
                        $set('body_text', OccasionWishWhatsAppTemplate::STAFF_BIRTHDAY_BODY);
                        $set('body_variable_samples', OccasionWishWhatsAppTemplate::sampleRows(OccasionWishWhatsAppTemplate::wishVariables()));

                        return;
                    }

                    if (OccasionWishWhatsAppTemplate::looksLikeStaffAnniversary($normalized)) {
                        $set('category', OccasionWishWhatsAppTemplate::CATEGORY);
                        $set('body_text', OccasionWishWhatsAppTemplate::STAFF_ANNIVERSARY_BODY);
                        $set('body_variable_samples', OccasionWishWhatsAppTemplate::sampleRows(OccasionWishWhatsAppTemplate::wishVariables()));

                        return;
                    }

                    if (OccasionWishWhatsAppTemplate::looksLikeDailyReport($normalized)) {
                        $set('category', OccasionWishWhatsAppTemplate::CATEGORY);
                        $set('body_text', OccasionWishWhatsAppTemplate::DAILY_REPORT_BODY);
                        $set('body_variable_samples', OccasionWishWhatsAppTemplate::sampleRows(OccasionWishWhatsAppTemplate::reportVariables()));

                        return;
                    }

                    if (StudentPunchWhatsAppTemplate::looksLikeAbsentName($normalized)) {
                        $set('category', StudentPunchWhatsAppTemplate::CATEGORY);
                        $set('body_text', StudentPunchWhatsAppTemplate::ABSENT_BODY);
                        $set('body_variable_samples', StudentPunchWhatsAppTemplate::sampleRows(StudentPunchWhatsAppTemplate::absentVariables()));

                        return;
                    }

                    if (StudentPunchWhatsAppTemplate::looksLikeInName($normalized)) {
                        $set('category', StudentPunchWhatsAppTemplate::CATEGORY);
                        $set('body_text', StudentPunchWhatsAppTemplate::IN_BODY);
                        $set('body_variable_samples', StudentPunchWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (StudentPunchWhatsAppTemplate::looksLikeOutName($normalized)) {
                        $set('category', StudentPunchWhatsAppTemplate::CATEGORY);
                        $set('body_text', StudentPunchWhatsAppTemplate::OUT_BODY);
                        $set('body_variable_samples', StudentPunchWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (StaffPunchWhatsAppTemplate::looksLikeInName($normalized)) {
                        $set('category', StaffPunchWhatsAppTemplate::CATEGORY);
                        $set('body_text', StaffPunchWhatsAppTemplate::IN_BODY);
                        $set('body_variable_samples', StaffPunchWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (StaffPunchWhatsAppTemplate::looksLikeOutName($normalized)) {
                        $set('category', StaffPunchWhatsAppTemplate::CATEGORY);
                        $set('body_text', StaffPunchWhatsAppTemplate::OUT_BODY);
                        $set('body_variable_samples', StaffPunchWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (TestMarksWhatsAppTemplate::looksLikeName($normalized)) {
                        $set('category', TestMarksWhatsAppTemplate::CATEGORY);
                        $set('body_text', TestMarksWhatsAppTemplate::BODY);
                        $set('body_variable_samples', TestMarksWhatsAppTemplate::sampleRows());

                        return;
                    }

                    if (LoginOtpWhatsAppTemplate::looksLikeName($normalized)) {
                        $set('category', LoginOtpWhatsAppTemplate::CATEGORY);
                        $set('body_text', LoginOtpWhatsAppTemplate::BODY);
                        $set('body_variable_samples', LoginOtpWhatsAppTemplate::sampleRows());
                        $set('allow_category_change', false);

                        return;
                    }

                    if (filled(trim((string) $get('body_text')))) {
                        $set(
                            'body_variable_samples',
                            MetaWhatsAppTemplateVariableHelper::syncRowsFromBody(
                                (string) $get('body_text'),
                                $get('body_variable_samples') ?? [],
                                $normalized,
                            ),
                        );
                    }
                }),
            Select::make('language')
                ->options([
                    'en' => 'English (en)',
                    'en_US' => 'English US (en_US)',
                    'hi' => 'Hindi (hi)',
                ])
                ->default('en')
                ->required(),
            Select::make('category')
                ->options([
                    'UTILITY' => 'Utility',
                    'MARKETING' => 'Marketing',
                    'AUTHENTICATION' => 'Authentication (OTP)',
                ])
                ->default('UTILITY')
                ->required()
                ->live()
                ->helperText('Authentication is required for login OTP. CRM submits Meta’s Copy code OTP template — not a custom Utility body.'),
            Select::make('crm_audience')
                ->label('Who can use this template in CRM?')
                ->options(fn (): array => CrmAccess::whatsAppTemplateAudienceOptionsFor(Auth::user()))
                ->default(fn (): string => CrmAccess::whatsAppTemplateAudienceFor(Auth::user())->value)
                ->required()
                ->native(false)
                ->helperText('CRM-only filter: Marketing shows only to counselors/leads; Academics shows only to student/parent teams. Meta does not see this setting.'),
            TextInput::make('crm_label')
                ->label('Friendly CRM display name (optional)')
                ->maxLength(120)
                ->placeholder('e.g. Scholarship Thank You or JEE Main Last Date')
                ->helperText('Shown to staff in dropdowns and quick-pick buttons instead of the snake_case Meta name.'),
            Toggle::make('is_quick_pick')
                ->label('Pin as 1-click Quick-Pick chip')
                ->default(false)
                ->helperText('Shows as a 1-click shortcut button above the template dropdown on Lead/Student profiles and WhatsApp Inbox.'),
            Select::make('header_format')
                ->label('Header')
                ->options([
                    'NONE' => 'No header',
                    'TEXT' => 'Text',
                    'IMAGE' => 'Image',
                    'VIDEO' => 'Video',
                    'DOCUMENT' => 'PDF',
                ])
                ->default('NONE')
                ->live()
                ->helperText('A photo, video, or PDF is a sample for Meta’s review. The file you send later can be a different one.')
                ->visible(fn (Get $get): bool => ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category'))),
            TextInput::make('header_text')
                ->label('Header text')
                ->maxLength(60)
                ->helperText('Plain text only — no variables.')
                ->visible(fn (Get $get): bool => $get('header_format') === 'TEXT'
                    && ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category'))),
            FileUpload::make('header_sample')
                ->label(fn (Get $get): string => match ($get('header_format')) {
                    'VIDEO' => 'Sample video',
                    'DOCUMENT' => 'Sample PDF',
                    default => 'Sample image',
                })
                ->helperText(fn (Get $get): string => match ($get('header_format')) {
                    'VIDEO' => 'MP4, up to 16 MB. Meta uses this only to approve the template.',
                    'DOCUMENT' => 'PDF, up to 100 MB. Meta uses this only to approve the template.',
                    default => 'JPG or PNG, up to 5 MB. Meta uses this only to approve the template.',
                })
                ->disk('local')
                ->directory('whatsapp-template-samples')
                ->visibility('private')
                ->required(fn (Get $get): bool => in_array($get('header_format'), ['IMAGE', 'VIDEO', 'DOCUMENT'], true))
                ->acceptedFileTypes(fn (Get $get): array => match ($get('header_format')) {
                    'VIDEO' => ['video/mp4'],
                    'DOCUMENT' => ['application/pdf'],
                    default => ['image/jpeg', 'image/png'],
                })
                ->maxSize(fn (Get $get): int => match ($get('header_format')) {
                    'VIDEO' => 16384,
                    'DOCUMENT' => 102400,
                    default => 5120,
                })
                ->visible(fn (Get $get): bool => in_array($get('header_format'), ['IMAGE', 'VIDEO', 'DOCUMENT'], true)
                    && ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category')))
                ->columnSpanFull(),
            Textarea::make('body_text')
                ->label('Message body')
                ->required(fn (Get $get): bool => ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category')))
                ->rows(8)
                ->helperText(fn (Get $get): string => MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category'))
                    ? 'Preview only. Create submits an Authentication Copy-code OTP template to Meta (fixed OTP text + Copy code button).'
                    : 'Type {{1}}, {{2}}, … A dropdown appears for each one. Choose student name, class, father name, and so on. The sample line under it is only for Meta approval.')
                ->live(debounce: 400)
                ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                    $set(
                        'body_variable_samples',
                        MetaWhatsAppTemplateVariableHelper::syncRowsFromBody(
                            (string) $state,
                            $get('body_variable_samples') ?? [],
                            (string) $get('name'),
                        ),
                    );
                })
                ->columnSpanFull(),
            Section::make('Template variables')
                ->description('For each {{n}}, choose the CRM field the message should use. Then type a sample word so Meta can approve the template.')
                ->schema([
                    Repeater::make('body_variable_samples')
                        ->label('')
                        ->schema([
                            TextInput::make('index')
                                ->hidden()
                                ->dehydrated(),
                            TextInput::make('label')
                                ->hidden()
                                ->dehydrated(),
                            Select::make('source')
                                ->label(fn (Get $get): string => '{{'.$get('index').'}} — CRM field')
                                ->options(WhatsAppTemplateParamResolver::sourceOptions())
                                ->searchable()
                                ->placeholder('Student name, class, father name…')
                                ->required(fn (Get $get): bool => (string) $get('../../category') !== 'AUTHENTICATION')
                                ->visible(fn (Get $get): bool => (string) $get('../../category') !== 'AUTHENTICATION'),
                            TextInput::make('example')
                                ->label(fn (Get $get): string => '{{'.$get('index').'}} — sample for Meta')
                                ->helperText('A short example only. Meta does not use this as the live student data.')
                                ->required()
                                ->maxLength(256)
                                ->live(onBlur: true),
                        ])
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->columnSpanFull(),
                    Placeholder::make('body_preview')
                        ->label('Preview with sample values')
                        ->content(function (Get $get): HtmlString {
                            $preview = MetaWhatsAppTemplateVariableHelper::previewBody(
                                (string) $get('body_text'),
                                $get('body_variable_samples') ?? [],
                            );

                            return new HtmlString(
                                '<div class="whitespace-pre-wrap rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-800 dark:border-white/10 dark:bg-white/5 dark:text-gray-100">'
                                .e($preview)
                                .'</div>'
                            );
                        })
                        ->columnSpanFull(),
                ])
                ->visible(fn (Get $get): bool => MetaWhatsAppTemplateVariableHelper::variableCount((string) $get('body_text')) > 0)
                ->columnSpanFull(),
            TextInput::make('footer_text')
                ->label('Footer (optional)')
                ->maxLength(60)
                ->visible(fn (Get $get): bool => ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category'))),
            Section::make('Buttons')
                ->description('Optional. Leave this empty and the template is sent the same way as today. A quick reply uses the same word as a chat trigger, for example Admission.')
                ->schema([
                    Repeater::make('template_buttons')
                        ->label('Buttons')
                        ->schema([
                            Select::make('type')
                                ->label('What the button does')
                                ->options([
                                    'QUICK_REPLY' => 'Quick reply — parent taps, and the chat can start',
                                    'URL' => 'Website link',
                                    'PHONE_NUMBER' => 'Call button',
                                ])
                                ->default('QUICK_REPLY')
                                ->required()
                                ->live(),
                            TextInput::make('text')
                                ->label('Label on the button')
                                ->required()
                                ->maxLength(25)
                                ->helperText('Up to 25 characters. For a quick reply, use the chat trigger word, such as Admission.'),
                            TextInput::make('url')
                                ->label('Website')
                                ->placeholder('https://')
                                ->maxLength(2000)
                                ->url()
                                ->visible(fn (Get $get): bool => $get('type') === 'URL')
                                ->required(fn (Get $get): bool => $get('type') === 'URL')
                                ->helperText('A full https link. The same link is used every time this template is sent.'),
                            TextInput::make('phone_number')
                                ->label('Phone number')
                                ->maxLength(20)
                                ->placeholder('919876543210')
                                ->visible(fn (Get $get): bool => $get('type') === 'PHONE_NUMBER')
                                ->required(fn (Get $get): bool => $get('type') === 'PHONE_NUMBER')
                                ->helperText('Country code plus number. A 10-digit Indian mobile is saved as 91 plus those digits.'),
                        ])
                        ->defaultItems(0)
                        ->maxItems(10)
                        ->addActionLabel('Add a button')
                        ->columnSpanFull(),
                ])
                ->visible(fn (Get $get): bool => ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category')))
                ->columnSpanFull(),
            Toggle::make('allow_category_change')
                ->label('Allow Meta to recategorize')
                ->default(true)
                ->visible(fn (Get $get): bool => ! MetaWhatsAppTemplateBuilder::isAuthenticationOtp((string) $get('name'), (string) $get('category')))
                ->helperText('Recommended — Meta may adjust UTILITY vs MARKETING during review.'),
        ];
    }

    /**
     * @return list<\Filament\Forms\Components\Component>
     */
    protected static function editFormSchema(): array
    {
        return [
            Placeholder::make('status_display')
                ->label('Status')
                ->content(fn (?MetaWhatsAppTemplate $record): HtmlString => $record === null ? new HtmlString('') : new HtmlString(
                    '<span class="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset '
                    .match (strtoupper($record->status)) {
                        'APPROVED' => 'bg-success-50 text-success-700 ring-success-600/20',
                        'PENDING' => 'bg-warning-50 text-warning-700 ring-warning-600/20',
                        'REJECTED' => 'bg-danger-50 text-danger-700 ring-danger-600/20',
                        default => 'bg-gray-50 text-gray-700 ring-gray-500/20',
                    }
                    .'">'.e($record->status).'</span>'
                )),
            Placeholder::make('category_display')
                ->label('Category')
                ->content(fn (?MetaWhatsAppTemplate $record): string => $record !== null && $record->approvedCategoryLabel() !== ''
                    ? $record->approvedCategoryLabel()
                    : 'Click Sync from Meta on the list to load this.'),
            Placeholder::make('buttons_display')
                ->label('Buttons')
                ->content(fn (?MetaWhatsAppTemplate $record): string => $record === null ? '' : MetaWhatsAppTemplateBuilder::buttonSummary(
                    is_array($record->components) ? $record->components : [],
                ))
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && MetaWhatsAppTemplateBuilder::buttonSummary(
                    is_array($record->components) ? $record->components : [],
                ) !== '')
                ->columnSpanFull(),
            TextInput::make('name')
                ->disabled(),
            TextInput::make('language')
                ->disabled(),
            Placeholder::make('wording_lock_reason')
                ->hiddenLabel()
                ->content(fn (?MetaWhatsAppTemplate $record): string => (string) ($record?->wordingLockReason() ?? ''))
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && $record->wordingLockReason() !== null)
                ->columnSpanFull(),
            Textarea::make('body')
                ->label('Message body')
                ->disabled()
                ->dehydrated(false)
                ->rows(4)
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && $record->wordingLockReason() !== null)
                ->columnSpanFull(),
            FileUpload::make('header_sample')
                ->label(fn (?MetaWhatsAppTemplate $record): string => match ($record?->mediaHeaderFormat()) {
                    'VIDEO' => 'Sample video (required only if changing wording)',
                    'DOCUMENT' => 'Sample PDF (required only if changing wording)',
                    default => 'Sample image (required only if changing wording)',
                })
                ->helperText('Meta requires a fresh sample photo/video/PDF whenever you revise a media-header template, so your header stays intact. Leave empty if you are only changing CRM settings or Active status.')
                ->disk('local')
                ->directory('whatsapp-template-samples')
                ->visibility('private')
                ->required(fn (?MetaWhatsAppTemplate $record, Get $get): bool => $record !== null
                    && $record->mediaHeaderFormat() !== null
                    && (bool) $get('send_wording_for_approval'))
                ->acceptedFileTypes(fn (?MetaWhatsAppTemplate $record): array => match ($record?->mediaHeaderFormat()) {
                    'VIDEO' => ['video/mp4'],
                    'DOCUMENT' => ['application/pdf'],
                    default => ['image/jpeg', 'image/png'],
                })
                ->maxSize(fn (?MetaWhatsAppTemplate $record): int => match ($record?->mediaHeaderFormat()) {
                    'VIDEO' => 16384,
                    'DOCUMENT' => 102400,
                    default => 5120,
                })
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null
                    && $record->wordingLockReason() === null
                    && $record->mediaHeaderFormat() !== null)
                ->columnSpanFull(),
            Textarea::make('body_text')
                ->label('Message body')
                ->required()
                ->rows(8)
                ->helperText('Change the words, fill the sample line for each {{n}}, turn on the approval switch, then save. WhatsApp must approve the new words. Until then this template cannot be sent.')
                ->live(debounce: 400)
                ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                    $set(
                        'body_variable_samples',
                        MetaWhatsAppTemplateVariableHelper::syncRowsFromBody(
                            (string) $state,
                            $get('body_variable_samples') ?? [],
                            (string) $get('name'),
                        ),
                    );
                })
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && $record->wordingLockReason() === null)
                ->columnSpanFull(),
            Section::make('Template variables')
                ->description('For each {{n}}, choose the CRM field. The sample word is only for WhatsApp approval.')
                ->schema([
                    Repeater::make('body_variable_samples')
                        ->label('')
                        ->schema([
                            TextInput::make('index')
                                ->hidden()
                                ->dehydrated(),
                            TextInput::make('label')
                                ->hidden()
                                ->dehydrated(),
                            Select::make('source')
                                ->label(fn (Get $get): string => '{{'.$get('index').'}} — CRM field')
                                ->options(WhatsAppTemplateParamResolver::sourceOptions())
                                ->searchable()
                                ->placeholder('Student name, class, father name…')
                                ->required(),
                            TextInput::make('example')
                                ->label(fn (Get $get): string => '{{'.$get('index').'}} — sample for WhatsApp')
                                ->helperText('A short example only. WhatsApp does not use this as the live student data.')
                                ->required()
                                ->maxLength(256),
                        ])
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->columnSpanFull(),
                    Placeholder::make('body_preview')
                        ->label('Preview with sample values')
                        ->content(function (Get $get): HtmlString {
                            $preview = MetaWhatsAppTemplateVariableHelper::previewBody(
                                (string) $get('body_text'),
                                $get('body_variable_samples') ?? [],
                            );

                            return new HtmlString(
                                '<div class="whitespace-pre-wrap rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-800 dark:border-white/10 dark:bg-white/5 dark:text-gray-100">'
                                .e($preview)
                                .'</div>'
                            );
                        })
                        ->columnSpanFull(),
                ])
                ->visible(fn (?MetaWhatsAppTemplate $record, Get $get): bool => $record !== null
                    && $record->wordingLockReason() === null
                    && MetaWhatsAppTemplateVariableHelper::variableCount((string) $get('body_text')) > 0)
                ->columnSpanFull(),
            Toggle::make('send_wording_for_approval')
                ->label('Send the new words to WhatsApp for approval')
                ->helperText('Leave this off when you only change the CRM field or the Active switch. Turn it on only when the message text changed.')
                ->default(false)
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && $record->wordingLockReason() === null),
            Repeater::make('param_mapping_rows')
                ->label('Parameter mapping')
                ->helperText('Maps {{1}}, {{2}}, … to student data when sending campaigns and profile messages.')
                ->schema([
                    Select::make('source')
                        ->label('Data source')
                        ->options(WhatsAppTemplateParamResolver::sourceOptions())
                        ->searchable()
                        ->required(),
                ])
                ->defaultItems(0)
                ->maxItems(10)
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && $record->wordingLockReason() !== null && (int) $record->param_count > 0)
                ->columnSpanFull(),
            Toggle::make('is_active')
                ->label('Active for sending')
                ->helperText('Only approved templates can be sent. Turn off to hide from campaign pickers.')
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null && strtoupper($record->status) === 'APPROVED'),
            Select::make('crm_audience')
                ->label('Who can use this template in CRM?')
                ->options(fn (): array => CrmAccess::whatsAppTemplateAudienceOptionsFor(Auth::user()))
                ->default(fn (): string => CrmAccess::whatsAppTemplateAudienceFor(Auth::user())->value)
                ->required()
                ->native(false)
                ->helperText('Filter template visibility in CRM: Marketing shows only to counselors/leads; Academics shows only to student/parent teams. Does not ask Meta for approval.'),
            TextInput::make('crm_label')
                ->label('Friendly CRM display name (optional)')
                ->maxLength(120)
                ->placeholder('e.g. Scholarship Thank You or JEE Main Last Date')
                ->helperText('Shown to staff in dropdowns and quick-pick buttons instead of the snake_case Meta name. Does not ask Meta for approval.'),
            Toggle::make('is_quick_pick')
                ->label('Pin as 1-click Quick-Pick chip')
                ->helperText('Shows as a 1-click shortcut button above the template dropdown on Lead/Student profiles and WhatsApp Inbox.'),
            SchemaView::make('filament.pages.partials.meta-template-button-clicks')
                ->visible(fn (?MetaWhatsAppTemplate $record): bool => $record !== null)
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return CrmTable::configure($table)
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->description(fn (MetaWhatsAppTemplate $record): ?string => filled($record->crm_label) ? (string) $record->crm_label : null)
                    ->sortable(),
                TextColumn::make('language')
                    ->label('Lang')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match (strtoupper($state)) {
                        'APPROVED' => 'success',
                        'PENDING' => 'warning',
                        'REJECTED' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('provider_meta.category')
                    ->label('Category')
                    ->badge()
                    ->placeholder('Sync to see')
                    ->formatStateUsing(fn (?string $state, MetaWhatsAppTemplate $record): string => $record->approvedCategoryLabel())
                    ->color(fn (?string $state): string => match (strtoupper((string) $state)) {
                        'MARKETING' => 'warning',
                        'UTILITY' => 'info',
                        'AUTHENTICATION' => 'gray',
                        default => 'gray',
                    })
                    ->tooltip(fn (MetaWhatsAppTemplate $record): string => $record->approvedCategoryHint()),
                TextColumn::make('param_count')
                    ->label('Params')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->sortable(),
                TextColumn::make('body')
                    ->limit(32)
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Made')
                    ->dateTime('d M Y H:i')
                    ->timezone(config('app.timezone'))
                    ->sortable(),
                TextColumn::make('createdBy.name')
                    ->label('Made by')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->placeholder('Not recorded'),
                IconColumn::make('is_active')
                    ->boolean()
                    ->label('Active'),
                TextColumn::make('crm_audience')
                    ->label('Team')
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $state instanceof WhatsAppTemplateAudience
                        ? $state->shortLabel()
                        : WhatsAppTemplateAudience::tryFrom((string) $state)?->shortLabel() ?? 'Both')
                    ->color(fn (mixed $state): string => $state instanceof WhatsAppTemplateAudience
                        ? $state->color()
                        : WhatsAppTemplateAudience::tryFrom((string) $state)?->color() ?? 'gray')
                    ->sortable(),
                IconColumn::make('is_quick_pick')
                    ->boolean()
                    ->label('Pinned'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'APPROVED' => 'Approved',
                        'PENDING' => 'Pending',
                        'REJECTED' => 'Rejected',
                    ]),
                SelectFilter::make('crm_audience')
                    ->label('Team')
                    ->options(WhatsAppTemplateAudience::options()),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make(),
                static::deleteTemplateAction(),
            ])
            ->toolbarActions([
                BulkAction::make('setCrmAudience')
                    ->label('Set team')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->form([
                        Select::make('crm_audience')
                            ->label('Who can use selected templates?')
                            ->options(fn (): array => CrmAccess::whatsAppTemplateAudienceOptionsFor(Auth::user()))
                            ->required()
                            ->native(false),
                    ])
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data): void {
                        $audience = (string) ($data['crm_audience'] ?? WhatsAppTemplateAudience::Both->value);
                        foreach ($records as $record) {
                            /** @var MetaWhatsAppTemplate $record */
                            $record->update(['crm_audience' => $audience]);
                            static::mirrorMappingsToWhatsAppTemplate($record->refresh());
                        }
                        Notification::make()
                            ->success()
                            ->title('Team updated for '.$records->count().' template(s)')
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('setQuickPick')
                    ->label('Pin / Unpin quick-pick')
                    ->icon(Heroicon::OutlinedBolt)
                    ->form([
                        Toggle::make('is_quick_pick')
                            ->label('Pin as 1-click Quick-Pick chip')
                            ->default(true),
                    ])
                    ->action(function (\Illuminate\Database\Eloquent\Collection $records, array $data): void {
                        $pinned = (bool) ($data['is_quick_pick'] ?? false);
                        foreach ($records as $record) {
                            /** @var MetaWhatsAppTemplate $record */
                            $record->update(['is_quick_pick' => $pinned]);
                            static::mirrorMappingsToWhatsAppTemplate($record->refresh());
                        }
                        Notification::make()
                            ->success()
                            ->title(($pinned ? 'Pinned ' : 'Unpinned ').$records->count().' template(s)')
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function deleteTemplateAction(): Action
    {
        return Action::make('deleteTemplate')
            ->label('Delete')
            ->tooltip('Delete template')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Delete this WhatsApp template?')
            ->modalDescription(fn (MetaWhatsAppTemplate $record): string => app(MetaWhatsAppTemplateDeleteService::class)->confirmText($record))
            ->modalSubmitActionLabel('Delete from WhatsApp')
            ->successNotification(
                Notification::make()
                    ->success()
                    ->title('Template removed from WhatsApp')
                    ->body('Messages already sent stay. This name cannot be used again for 30 days.')
            )
            ->successRedirectUrl(fn (): string => static::getUrl('index'))
            ->action(function (MetaWhatsAppTemplate $record, Action $action): void {
                try {
                    app(MetaWhatsAppTemplateDeleteService::class)->delete($record);
                } catch (InvalidArgumentException $exception) {
                    Notification::make()
                        ->title('Could not delete template')
                        ->body($exception->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();
                }
            });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeCreateFormData(array $data): array
    {
        $samples = $data['body_variable_samples'] ?? [];

        if (is_array($samples) && $samples !== []) {
            $data['body_examples'] = MetaWhatsAppTemplateVariableHelper::rowsToExamplesList($samples);
            // Keep CSV for older callers / logs; prefer body_examples when submitting.
            $data['body_examples_csv'] = MetaWhatsAppTemplateVariableHelper::rowsToExamplesCsv($samples);

            $mappings = collect($samples)
                ->filter(fn (mixed $row): bool => is_array($row))
                ->sortBy(fn (array $row): int => (int) ($row['index'] ?? 0))
                ->map(fn (array $row): ?string => filled($row['source'] ?? null) ? (string) $row['source'] : null)
                ->values()
                ->all();

            if ($mappings !== [] && ! in_array(null, $mappings, true)) {
                $data['param_mappings'] = $mappings;
            }
        }

        unset($data['body_variable_samples']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeMappings(array $data): array
    {
        $rows = $data['param_mapping_rows'] ?? [];
        $mappings = collect($rows)
            ->pluck('source')
            ->filter()
            ->values()
            ->all();

        $data['param_mappings'] = $mappings;
        unset($data['param_mapping_rows']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function expandMappings(array $data): array
    {
        $data['param_mapping_rows'] = collect($data['param_mappings'] ?? [])
            ->map(fn (?string $source): array => ['source' => $source])
            ->values()
            ->all();

        return $data;
    }

    public static function mirrorMappingsToWhatsAppTemplate(MetaWhatsAppTemplate $record): void
    {
        if (strtoupper($record->status) !== 'APPROVED') {
            return;
        }

        WhatsAppTemplate::query()->updateOrCreate(
            ['name' => $record->name],
            [
                'description' => 'Synced from Meta ('.$record->language.')',
                'param_count' => (int) $record->param_count,
                'body' => $record->body,
                'param_mappings' => $record->param_mappings,
                'provider_meta' => array_merge(
                    $record->provider_meta ?? [],
                    ['meta_language' => $record->language, 'source' => 'meta'],
                ),
                'is_active' => (bool) $record->is_active,
                'crm_audience' => $record->crm_audience?->value ?? 'both',
                'crm_label' => filled($record->crm_label) ? trim((string) $record->crm_label) : null,
                'is_quick_pick' => (bool) $record->is_quick_pick,
                'synced_at' => now(),
            ],
        );
    }

    /**
     * @return list<array{index: int, label: string, example: string, source: string}>
     */
    public static function sampleRowsForEdit(MetaWhatsAppTemplate $record): array
    {
        $order = MetaWhatsAppTemplateBuilder::positionalPlaceholderOrder((string) $record->body);
        $examples = static::bodyExamplesFromComponents(is_array($record->components) ? $record->components : []);
        $mappings = array_values($record->param_mappings ?? []);
        $rows = [];

        foreach ($order as $position => $index) {
            $rows[] = [
                'index' => $index,
                'label' => MetaWhatsAppTemplateVariableHelper::labelForIndex($index),
                'example' => $examples[$position] ?? MetaWhatsAppTemplateVariableHelper::defaultSampleForIndex($index),
                'source' => (string) ($mappings[$index - 1] ?? $mappings[$position] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @return list<string>
     */
    public static function bodyExamplesFromComponents(array $components): array
    {
        foreach ($components as $component) {
            if (! is_array($component) || strtoupper((string) ($component['type'] ?? '')) !== 'BODY') {
                continue;
            }

            $examples = $component['example']['body_text'][0] ?? [];

            if (! is_array($examples)) {
                return [];
            }

            return array_values(array_map(
                static fn (mixed $value): string => trim((string) $value),
                $examples,
            ));
        }

        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('createdBy');
        $scope = CrmAccess::whatsAppTemplateAudienceFor(Auth::user());

        if ($scope !== WhatsAppTemplateAudience::Both) {
            $query->whereIn('crm_audience', $scope->allowedValues());
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMetaWhatsAppTemplates::route('/'),
            'create' => CreateMetaWhatsAppTemplate::route('/create'),
            'edit' => EditMetaWhatsAppTemplate::route('/{record}/edit'),
        ];
    }
}

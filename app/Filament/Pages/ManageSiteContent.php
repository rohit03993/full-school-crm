<?php

namespace App\Filament\Pages;

use App\Enums\RoleName;
use App\Enums\LicenseFeature;
use App\Support\FeatureGate;
use App\Services\SiteContentService;
use App\Services\SiteImageService;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\CrmNavigation;
use App\Support\SiteLogo;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\CanUseDatabaseTransactions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class ManageSiteContent extends Page
{
    use CanUseDatabaseTransactions;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = null;

    protected static ?string $title = null;

    public static function getNavigationLabel(): string
    {
        return CrmMenuLabels::websiteContent();
    }

    public function getTitle(): string
    {
        return CrmMenuLabels::websiteContent();
    }

    protected static ?int $navigationSort = 10;

    protected static string | UnitEnum | null $navigationGroup = CrmNavigation::GROUP_WEBSITE;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Website)) {
            return false;
        }

        return Auth::user()?->hasRole(RoleName::SuperAdmin->value) ?? false;
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('setup.site_content');
    }

    public function mount(SiteContentService $siteContent): void
    {
        $this->form->fill($siteContent->getFormData());
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            CrmHint::placeholder('setup.site_content'),
            Tabs::make('Site Content')
                ->tabs([
                    Tab::make('Branding')
                        ->icon(Heroicon::OutlinedPhoto)
                        ->schema([
                            Section::make('Logo & Favicon')
                                ->description('Pick the logo shape for the website header. The favicon is the square mark used in the browser tab and as the installed-app icon.')
                                ->schema([
                                    Select::make('logo_shape')
                                        ->label('Logo shape')
                                        ->options(SiteLogo::shapeOptions())
                                        ->default(SiteLogo::DEFAULT_SHAPE)
                                        ->selectablePlaceholder(false)
                                        ->live()
                                        ->helperText('Choose "Square / circular" for a round crest or emblem so it is not squeezed into a wide strip.')
                                        ->columnSpanFull(),
                                    Toggle::make('logo_show_name')
                                        ->label('Show institute name beside the logo')
                                        ->default(true)
                                        ->visible(fn (Get $get): bool => SiteLogo::isSquare($get('logo_shape')))
                                        ->dehydrated()
                                        ->helperText('Keep this on for a plain crest or seal with no wording in it. Turn it off if your logo already contains the institute name, otherwise the name appears twice.')
                                        ->columnSpanFull(),
                                    Placeholder::make('logo_frame_hint')
                                        ->label('Header logo frame')
                                        ->content(fn (Get $get): string => SiteLogo::isSquare($get('logo_shape'))
                                            ? 'Square crop ('.SiteLogo::SQUARE_ASPECT_RATIO.', '.SiteLogo::SQUARE_EXPORT_SIZE.'×'.SiteLogo::SQUARE_EXPORT_SIZE.' px). Upload, then use the crop editor: zoom out so the full crest is visible, centre it, and save.'
                                            : 'Wide crop ('.SiteLogo::ASPECT_RATIO.', '.SiteLogo::DISPLAY_MAX_WIDTH.'×'.SiteLogo::DISPLAY_HEIGHT.' px on site). Upload, then use the crop editor: zoom out so the full logo is visible, drag to position, and save.')
                                        ->columnSpanFull(),
                                    $this->logoUpload(),
                                    $this->imageUpload('favicon', 'Favicon / App icon', 'site/favicon')
                                        ->imageEditorAspectRatioOptions(['1:1' => 'Square'])
                                        ->helperText('Square PNG (ideally 512×512). Used for the browser tab icon and the home-screen icon when someone installs the website, Admin, or Portal as an app. If empty, the website logo is used instead.'),
                                ])
                                ->columns(2),
                            Section::make('Institute Name')
                                ->schema([
                                    TextInput::make('name')->required()->maxLength(255),
                                    TextInput::make('tagline')->required()->maxLength(255),
                                    TextInput::make('established')->label('Established Year')->maxLength(10),
                                    TextInput::make('number_prefix')
                                        ->label('Record ID prefix')
                                        ->maxLength(12)
                                        ->placeholder('CRM')
                                        ->helperText(CrmHint::field('record_prefix')),
                                ]),
                        ]),
                    Tab::make('Contact')
                        ->icon(Heroicon::OutlinedPhone)
                        ->schema([
                            TextInput::make('phone')->tel()->required(),
                            TextInput::make('whatsapp')->label('WhatsApp Number (digits only)'),
                            TextInput::make('email')->email()->required(),
                            Textarea::make('address')->rows(2)->columnSpanFull(),
                            TextInput::make('city'),
                            TextInput::make('hours')->label('Office Hours'),
                            Section::make('Online enquiry form')
                                ->description('These course and class names appear on the Contact page. Add a row, change a name, or remove a row, then save. Leave the list empty to use classes that are already shown on the website.')
                                ->schema([
                                    Repeater::make('enquiry_class_options')
                                        ->label('Course / Class')
                                        ->schema([
                                            TextInput::make('name')
                                                ->label('Course or class')
                                                ->required()
                                                ->maxLength(100),
                                        ])
                                        ->addActionLabel('Add course or class')
                                        ->reorderable()
                                        ->defaultItems(0)
                                        ->columnSpanFull(),
                                ])
                                ->columnSpanFull(),
                        ])
                        ->columns(2),
                    Tab::make('Hero')
                        ->icon(Heroicon::OutlinedSparkles)
                        ->schema([
                            TextInput::make('hero_title')->label('Hero Title')->required()->columnSpanFull(),
                            Textarea::make('hero_subtitle')->label('Hero Subtitle')->rows(3)->columnSpanFull(),
                            Section::make('Hero Images')
                                ->schema([
                                    $this->imageUpload('hero_main_image', 'Main Background', 'site/hero'),
                                    $this->imageUpload('hero_accent_one', 'Accent Image 1', 'site/hero'),
                                    $this->imageUpload('hero_accent_two', 'Accent Image 2', 'site/hero'),
                                ])
                                ->columns(3),
                        ]),
                    Tab::make('About')
                        ->icon(Heroicon::OutlinedInformationCircle)
                        ->schema([
                            Textarea::make('about')->rows(6)->columnSpanFull(),
                            $this->imageUpload('about_image', 'About Section Image', 'site/about'),
                        ]),
                    Tab::make('Statistics')
                        ->icon(Heroicon::OutlinedChartBar)
                        ->schema([
                            Repeater::make('highlights')
                                ->label('Homepage Stats')
                                ->schema([
                                    TextInput::make('value')->required()->maxLength(20),
                                    TextInput::make('label')->required()->maxLength(100),
                                ])
                                ->columns(2)
                                ->defaultItems(4)
                                ->minItems(1)
                                ->maxItems(6)
                                ->reorderable()
                                ->columnSpanFull(),
                        ]),
                    Tab::make('Home Page')
                        ->icon(Heroicon::OutlinedHomeModern)
                        ->schema([
                            Section::make('About section')
                                ->schema([
                                    TextInput::make('home_about_eyebrow')->label('Eyebrow label')->maxLength(80),
                                    TextInput::make('home_about_title')->label('Heading')->maxLength(255)->columnSpanFull(),
                                    Repeater::make('home_about_points')
                                        ->label('Bullet points')
                                        ->schema([
                                            TextInput::make('text')->required()->maxLength(255),
                                        ])
                                        ->defaultItems(3)
                                        ->columnSpanFull(),
                                    TextInput::make('home_about_cta')->label('Link text')->maxLength(120),
                                ])
                                ->columns(2),
                            Section::make('Courses section')
                                ->schema([
                                    Toggle::make('home_show_courses_section')
                                        ->label('Show programmes section on homepage')
                                        ->helperText('Individual courses still need “Show on public website” enabled under Academics → Courses.')
                                        ->default(true)
                                        ->columnSpanFull(),
                                    TextInput::make('home_courses_eyebrow')->label('Eyebrow label')->maxLength(80),
                                    TextInput::make('home_courses_title')->label('Heading')->maxLength(255)->columnSpanFull(),
                                    Textarea::make('home_courses_subtitle')->label('Subtitle')->rows(2)->columnSpanFull(),
                                ])
                                ->columns(2),
                            Section::make('Bottom call to action')
                                ->schema([
                                    TextInput::make('home_cta_title')->label('Heading')->maxLength(255)->columnSpanFull(),
                                    Textarea::make('home_cta_subtitle')->label('Subtitle')->rows(2)->columnSpanFull(),
                                ]),
                            Section::make('Hero highlights')
                                ->schema([
                                    Repeater::make('hero_stats')
                                        ->label('Hero stat blocks')
                                        ->schema([
                                            TextInput::make('title')->required()->maxLength(40),
                                            TextInput::make('subtitle')->required()->maxLength(80),
                                        ])
                                        ->columns(2)
                                        ->defaultItems(3)
                                        ->minItems(1)
                                        ->maxItems(4)
                                        ->columnSpanFull(),
                                ]),
                        ]),
                    Tab::make('Gallery')
                        ->icon(Heroicon::OutlinedRectangleGroup)
                        ->schema([
                            Repeater::make('gallery_items')
                                ->label('Gallery Images')
                                ->schema([
                                    Hidden::make('id'),
                                    FileUpload::make('image_path')
                                        ->label('Image')
                                        ->required()
                                        ->image()
                                        ->maxSize(SiteImageService::MAX_KILOBYTES)
                                        ->imageEditor()
                                        ->imageEditorAspectRatioOptions([
                                            null => 'Free crop',
                                            '16:9' => '16:9',
                                            '4:3' => '4:3',
                                            '1:1' => 'Square',
                                        ])
                                        ->disk(SiteImageService::DISK)
                                        ->directory('site/gallery')
                                        ->visibility('public')
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                        ->helperText('Max 350 KB. Removing the image deletes it from the server on save.')
                                        ->columnSpanFull(),
                                    TextInput::make('caption')->required()->maxLength(120),
                                    TextInput::make('alt')->label('Alt Text')->required()->maxLength(255),
                                    Select::make('span_class')
                                        ->label('Layout Size')
                                        ->options([
                                            '' => 'Standard',
                                            'sm:col-span-2 sm:min-h-[280px] lg:col-span-2 lg:row-span-2' => 'Large (featured)',
                                            'sm:col-span-2 sm:min-h-[240px] lg:col-span-2' => 'Wide',
                                        ])
                                        ->native(false),
                                ])
                                ->columns(2)
                                ->reorderable()
                                ->collapsible()
                                ->itemLabel(fn (array $state): ?string => $state['caption'] ?? 'New image')
                                ->columnSpanFull(),
                        ]),
                    Tab::make('Social')
                        ->icon(Heroicon::OutlinedShare)
                        ->schema([
                            TextInput::make('social_facebook')->label('Facebook URL')->url(),
                            TextInput::make('social_instagram')->label('Instagram URL')->url(),
                            TextInput::make('social_youtube')->label('YouTube URL')->url(),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }

    protected function logoUpload(): FileUpload
    {
        return FileUpload::make('logo')
            ->label('Institute Logo')
            ->image()
            ->maxSize(SiteImageService::MAX_KILOBYTES)
            ->imageEditor()
            ->imageEditorMode(2)
            ->imageEditorViewportWidth(fn (Get $get): int => SiteLogo::isSquare($get('logo_shape'))
                ? SiteLogo::SQUARE_EXPORT_SIZE
                : SiteLogo::EXPORT_WIDTH)
            ->imageEditorViewportHeight(fn (Get $get): int => SiteLogo::isSquare($get('logo_shape'))
                ? SiteLogo::SQUARE_EXPORT_SIZE
                : SiteLogo::EXPORT_HEIGHT)
            ->imageEditorAspectRatioOptions([
                SiteLogo::ASPECT_RATIO => 'Wide banner ('.SiteLogo::ASPECT_RATIO.')',
                SiteLogo::SQUARE_ASPECT_RATIO => 'Square / circular ('.SiteLogo::SQUARE_ASPECT_RATIO.')',
            ])
            ->imageEditorEmptyFillColor('#ffffff')
            ->disk(SiteImageService::DISK)
            ->directory('site/logo')
            ->visibility('public')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->helperText('Only for the website header. After upload, open the editor: pinch/zoom out, then drag the image inside the frame. Pick the crop ratio that matches the shape you selected above.')
            ->columnSpanFull();
    }

    protected function imageUpload(string $name, string $label, string $directory): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->image()
            ->maxSize(SiteImageService::MAX_KILOBYTES)
            ->imageEditor()
            ->imageEditorAspectRatioOptions([
                null => 'Free crop',
                '16:9' => '16:9',
                '4:3' => '4:3',
                '1:1' => 'Square',
            ])
            ->disk(SiteImageService::DISK)
            ->directory($directory)
            ->visibility('public')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
            ->helperText('Max 350 KB. Replace or clear to upload a new image — old file is removed on save.');
    }

    public function save(SiteContentService $siteContent): void
    {
        $data = $this->form->getState();
        $siteContent->save($data);

        Notification::make()
            ->title('Website content saved')
            ->body('Changes are live on the public site.')
            ->success()
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
        ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make([
                    Action::make('save')
                        ->label('Save Website Content')
                        ->submit('save')
                        ->keyBindings(['mod+s']),
                ]),
            ]);
    }
}

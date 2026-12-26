<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Models\ActivityType;
use App\Models\Batch;
use App\Models\CourseSubject;
use App\Services\ExamWindowService;
use App\Support\BatchSelectOptions;
use App\Support\CrmAccess;
use App\Support\CrmHint;
use App\Support\CrmMenuLabels;
use App\Support\FeatureGate;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class CreateExamWindowPage extends Page
{
    use CanUseDatabaseTransactions;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = null;

    protected static ?string $slug = 'create-exam-window';

    public function getTitle(): string
    {
        return CrmMenuLabels::createExam();
    }

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        if (! FeatureGate::enabled(LicenseFeature::Marks)) {
            return false;
        }

        return CrmAccess::can(Auth::user(), CrmPermission::AcademicsManage);
    }

    public function getSubheading(): ?string
    {
        return CrmHint::text('exam_windows.create');
    }

    public function mount(): void
    {
        $this->form->fill([
            'session_date' => now()->toDateString(),
            'open_immediately' => true,
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Back to '.CrmMenuLabels::examResults())
                ->url(\App\Filament\Resources\ActivitySessions\ActivitySessionResource::getUrl('index'))
                ->color('gray'),
        ];
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Placeholder::make('intro')
                ->label('')
                ->content(new HtmlString(
                    '<p class="text-sm text-gray-600 dark:text-gray-400">'
                    .'Pick a <strong>section</strong> and exam details. Subject rows are taken from the programme — one mark-entry sheet per subject.'
                    .'</p>'
                ))
                ->columnSpanFull(),
            Section::make('Exam details')
                ->schema([
                    Select::make('batch_id')
                        ->label('Class / section')
                        ->options(fn (): array => BatchSelectOptions::activeOptions())
                        ->searchable()
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $batchId = (int) ($state ?? 0);
                            if ($batchId <= 0) {
                                $set('subject_configs', []);

                                return;
                            }

                            $batch = Batch::query()->with('subjects')->find($batchId);
                            $subjects = $batch?->subjects?->filter(fn (CourseSubject $s): bool => $s->is_active) ?? collect();

                            $set('subject_configs', $subjects->map(fn (CourseSubject $s): array => [
                                'course_subject_id' => $s->id,
                                'subject_name' => $s->displayLabel(),
                                'has_practical' => false,
                                'max_marks' => max(1, (int) ($s->default_max_marks ?? 100)),
                                'theory_max_marks' => 70,
                                'practical_max_marks' => 30,
                            ])->values()->all());
                        }),
                    Select::make('activity_type_id')
                        ->label('Exam type')
                        ->options(fn (): array => ActivityType::query()
                            ->enabled()
                            ->ordered()
                            ->get()
                            ->filter(fn (ActivityType $type): bool => $type->supportsScoring())
                            ->mapWithKeys(fn (ActivityType $type): array => [$type->id => $type->name])
                            ->all())
                        ->required()
                        ->native(false),
                    TextInput::make('test_name')
                        ->label('Exam name')
                        ->placeholder('e.g. Unit Test 1, Half Yearly')
                        ->required()
                        ->maxLength(120),
                    DatePicker::make('session_date')
                        ->label('Exam date')
                        ->required()
                        ->native(false)
                        ->default(now()),
                    Toggle::make('open_immediately')
                        ->label('Open for teachers immediately')
                        ->default(true)
                        ->helperText('When on, subject teachers can enter marks right away. When off, stays as draft until you open it.'),
                    Textarea::make('remarks')
                        ->label('Notes for staff')
                        ->rows(2)
                        ->columnSpanFull(),
                    Repeater::make('subject_configs')
                        ->label('Subjects & Max Marks (toggle Practical only where needed)')
                        ->schema([
                            Hidden::make('course_subject_id'),
                            TextInput::make('subject_name')
                                ->label('Subject')
                                ->disabled()
                                ->dehydrated(false),
                            Toggle::make('has_practical')
                                ->label('Has practical?')
                                ->live()
                                ->default(false),
                            TextInput::make('max_marks')
                                ->label('Total max marks')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(9999)
                                ->required()
                                ->visible(fn (Get $get): bool => ! (bool) $get('has_practical')),
                            TextInput::make('theory_max_marks')
                                ->label('Theory max')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(9999)
                                ->required()
                                ->live()
                                ->visible(fn (Get $get): bool => (bool) $get('has_practical')),
                            TextInput::make('practical_max_marks')
                                ->label('Practical max')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(9999)
                                ->required()
                                ->live()
                                ->visible(fn (Get $get): bool => (bool) $get('has_practical')),
                            Placeholder::make('practical_total')
                                ->label('Total')
                                ->content(fn (Get $get): string => (string) ((int) ($get('theory_max_marks') ?? 0) + (int) ($get('practical_max_marks') ?? 0)))
                                ->visible(fn (Get $get): bool => (bool) $get('has_practical')),
                        ])
                        ->columns(4)
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->visible(fn (Get $get): bool => filled($get('subject_configs')))
                        ->columnSpanFull(),
                    Placeholder::make('subjects_preview')
                        ->label('Subjects for this section')
                        ->content(function (Get $get): string {
                            $batchId = (int) ($get('batch_id') ?? 0);

                            if ($batchId <= 0) {
                                return 'Select a class / section above to load its subjects automatically.';
                            }

                            return 'No active subjects found for this section — open Edit section and select its subjects first.';
                        })
                        ->visible(fn (Get $get): bool => blank($get('subject_configs')))
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public function save(): void
    {
        try {
            $window = app(ExamWindowService::class)->create($this->form->getState(), Auth::user());
        } catch (ValidationException $exception) {
            Notification::make()
                ->title('Could not create exam')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Check the form.')
                ->danger()
                ->send();

            throw $exception;
        }

        Notification::make()
            ->title('Exam created')
            ->body("{$window->test_name} is ready with {$window->subjects->count()} subject(s). Teachers can enter marks.")
            ->success()
            ->send();

        $this->redirect(ExamWindowPage::getUrl(['window' => $window->id]));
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
                        ->label('Create exam')
                        ->icon(Heroicon::OutlinedPlus)
                        ->submit('save'),
                ]),
            ]);
    }
}

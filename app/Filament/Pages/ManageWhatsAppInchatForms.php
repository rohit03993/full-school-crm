<?php

namespace App\Filament\Pages;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Enums\WhatsAppInchatAudience;
use App\Enums\WhatsAppInchatFieldType;
use App\Filament\Concerns\RequiresCrmPermission;
use App\Enums\WhatsAppMessageSource;
use App\Models\MetaWhatsAppTemplate;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Visit;
use App\Models\WhatsAppChatSession;
use App\Models\WhatsAppInchatForm;
use App\Support\WhatsAppCampusVisitFlowJson;
use App\Services\MetaWhatsAppService;
use App\Services\WhatsAppChatPathService;
use App\Support\MetaWhatsAppTemplateParser;
use App\Support\WhatsAppOutboundBlanks;
use App\Services\WhatsAppFlowReplyList;
use App\Services\WhatsAppFlowService;
use App\Services\WhatsAppInchatFormService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageWhatsAppInchatForms extends Page
{
    use RequiresCrmPermission;
    use WithFileUploads;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static ?string $slug = 'whatsapp-inchat-forms';

    protected static ?string $title = 'Flow builder';

    protected static string|UnitEnum|null $navigationGroup = null;

    public ?int $editingId = null;

    public string $flowName = '';

    public string $flowWord = '';

    public string $flowKeywords = '';

    public string $flowStream = '';

    public ?int $flowAssignUserId = null;

    public bool $flowNudgeEnabled = false;

    public int $flowNudgeMinutes = 30;

    public string $flowNudgeMessage = '';

    public bool $flowWelcomeFallback = false;

    public string $builderView = 'canvas';

    public string $canvasSelectedNode = 'trigger';

    public bool $canvasDrawerOpen = false;

    /** @var array<string, array{x: int, y: int}> */
    public array $canvasLayout = [];

    public string $flowButton = 'Open';

    public bool $editingChat = false;

    public string $chatWelcome = '';

    public string $chatThanks = '';

    public string $chatFallback = '';

    /** Which button the phone preview is showing. 0 is the first button. */
    public int $previewButton = 0;

    /** Which later button is open, such as 1 or 1.0. Empty means only the first step is open. */
    public string $previewNest = '';

    /**
     * Buttons on the chat that is open for editing.
     *
     * @var list<array<string, mixed>>
     */
    public array $chatButtons = [];

    /**
     * Questions on the flow that is open for editing.
     *
     * @var list<array{id: int|null, field_type: string, label: string, is_required: bool, choices: string, show_when: string}>
     */
    public array $flowQuestions = [];

    public string $editingName = '';

    public bool $showEditor = false;

    public bool $editingVisit = false;

    /** Empty means the flow list. campus or form_12 means that flow is open. */
    public string $openFlowKey = '';

    /** all, on, or off. Filters the flow list only. */
    public string $listFilter = 'all';

    public string $replySearch = '';

    /** @var array<string, string> */
    public array $sendTemplateIds = [];

    /** @var array<string, array<int, string>> */
    public array $sendBlankSources = [];

    /** @var array<string, array<int, string>> */
    public array $sendBlankText = [];

    public string $visitCourseLabel = 'Course';

    public string $visitDateLabel = 'Visit date';

    public string $visitNoteLabel = 'Note';

    public string $visitButton = 'Finish';

    public bool $visitNoteRequired = false;

    public ?string $lastAutoSavedAt = null;

    public bool $showSimulatorModal = false;

    public bool $showGuideModal = false;

    /** @var list<array{from: string, text: string, badges: list<string>}> */
    public array $simMessages = [];

    public string $simInput = '';

    public ?string $simActiveButtonPath = null;

    public int $simQuestionIndex = 0;

    public bool $simDone = false;

    /** @var list<array{title: string, path: string}> */
    public array $simButtons = [];

    /** @var list<string> */
    public array $simChoices = [];

    /** @var list<array<string, mixed>> */
    public array $simFlowButtons = [];

    public string $simFlowName = '';

    public string $simFlowThanks = '';

    public string $simFlowFallback = '';

    protected static function requiredCrmPermission(): CrmPermission
    {
        return CrmPermission::WhatsappSettings;
    }

    protected static function requiredLicenseFeature(): ?LicenseFeature
    {
        return LicenseFeature::WhatsApp;
    }

    public function mount(): void
    {
        $this->showEditor = false;
        $this->editingId = null;
        $this->fillBuilder($this->freshBuilder());
        $this->retireCampusVisit();
        $this->ensureAdmissionChat();
    }

    public function startNewFlow(): void
    {
        $this->openFlowKey = '';
        $this->editingVisit = false;
        $this->editingChat = true;
        $this->builderView = 'canvas';
        $this->editingId = null;
        $this->editingName = '';
        $this->showEditor = true;
        $this->resetToBlankFlow();
        $this->focusEditor();
    }

    public function loadCoachingSample(): void
    {
        $this->canvasLayout = [];
        $this->fillChat($this->admissionChatState());
        $this->canvasSelectedNode = 'welcome';
        $this->canvasDrawerOpen = false;
    }

    public function openFlow(string $key): void
    {
        $this->openFlowKey = $key;
        $this->replySearch = '';
        $this->closeFlowEditor();
    }

    public function backToFlows(): void
    {
        $this->openFlowKey = '';
        $this->replySearch = '';
        $this->closeFlowEditor();
    }

    public function editFlow(int $formId, WhatsAppInchatFormService $forms): void
    {
        $form = WhatsAppInchatForm::query()->with(['fields', 'chatButtons.questions'])->find($formId);

        if (! $form) {
            Notification::make()->title('That flow was not found')->warning()->send();

            return;
        }

        $this->openFlowKey = 'form_'.$form->id;
        $this->editingVisit = false;
        $this->editingId = $form->id;
        $this->editingName = $form->name;
        $this->showEditor = true;

        if ($form->isChat()) {
            $this->editingChat = true;
            $this->builderView = 'canvas';
            $this->canvasSelectedNode = 'trigger';
            $this->canvasDrawerOpen = false;
            $this->fillChat($forms->chatState($form));
        } else {
            $this->editingChat = false;
            $this->fillBuilder($forms->formState($form));
        }

        $this->focusEditor();
    }

    public function updatedChatButtons(mixed $value, ?string $key = null): void
    {
        if (! is_string($key) || $key === '') {
            return;
        }

        if (str_ends_with($key, '.action') && $value === 'menu') {
            $base = substr($key, 0, -strlen('action'));

            if (! is_array(data_get($this->chatButtons, $base.'buttons'))) {
                data_set($this->chatButtons, $base.'buttons', []);
            }

            return;
        }

        if (! str_ends_with($key, '.field_type')) {
            return;
        }

        data_set($this->chatButtons, substr($key, 0, -strlen('field_type')).'saves_as', 'reply');
    }

    public function addChatButton(): void
    {
        if (count($this->chatButtons) >= 10) {
            Notification::make()->title('WhatsApp allows up to 10 options per message')->warning()->send();

            return;
        }

        $button = $this->blankChatButton();
        $button['title'] = 'Option '.(count($this->chatButtons) + 1);
        $this->chatButtons[] = $button;
    }

    public function removeChatButton(int $index): void
    {
        if (! isset($this->chatButtons[$index])) {
            return;
        }

        if (count($this->chatButtons) <= 1) {
            Notification::make()->title('Welcome Message needs at least 1 option.')->warning()->send();

            return;
        }

        unset($this->chatButtons[$index]);
        $this->chatButtons = array_values($this->chatButtons);

        if ($this->previewButton >= count($this->chatButtons)) {
            $this->previewButton = max(0, count($this->chatButtons) - 1);
        }

        $this->canvasSelectedNode = 'welcome';
        $this->canvasDrawerOpen = false;
    }

    public function previewChatButton(int $index): void
    {
        if (! isset($this->chatButtons[$index])) {
            return;
        }

        $this->previewButton = $this->previewButton === $index ? -1 : $index;
        $this->previewNest = '';
    }

    public function previewNext(string $path): void
    {
        $path = trim($path, '.');

        if ($path === '') {
            return;
        }

        if ($this->previewNest === $path) {
            $this->previewNest = str_contains($path, '.')
                ? substr($path, 0, (int) strrpos($path, '.'))
                : '';

            return;
        }

        $this->previewNest = $path;
    }

    public function addNextButton(string $path): void
    {
        $path = trim($path, '.');
        $depth = 1 + substr_count($path, '.buttons.');

        if ($depth >= 5) {
            Notification::make()->title('This is the last step. It cannot open more buttons.')->warning()->send();

            return;
        }

        $buttons = data_get($this->chatButtons, $path.'.buttons', []);

        if (! is_array($buttons)) {
            $buttons = [];
        }

        if (count($buttons) >= 10) {
            Notification::make()->title('WhatsApp allows up to 10 options here')->warning()->send();

            return;
        }

        $button = $this->blankChatButton();
        $button['title'] = 'Sub '.(count($buttons) + 1);
        $buttons[] = $button;
        data_set($this->chatButtons, $path.'.buttons', array_values($buttons));
    }

    public function removeNextButton(string $path, int $index): void
    {
        $path = trim($path, '.');
        $buttons = data_get($this->chatButtons, $path.'.buttons', []);

        if (! is_array($buttons) || ! isset($buttons[$index])) {
            return;
        }

        if (count($buttons) <= 1) {
            Notification::make()
                ->title('A Sub-Menu needs at least 1 option')
                ->body('Change the parent button action to "Ask questions" or "Office handoff" instead.')
                ->warning()
                ->send();

            return;
        }

        unset($buttons[$index]);
        data_set($this->chatButtons, $path.'.buttons', array_values($buttons));

        $this->canvasSelectedNode = 'btn_'.str_replace('.buttons.', '_', $path);
        $this->canvasDrawerOpen = false;
    }

    public function clearButtonFile(string $path, string $kind): void
    {
        if (! in_array($kind, ['image', 'document', 'video'], true)) {
            return;
        }

        data_set($this->chatButtons, $path.'.'.$kind.'_clear', true);
        data_set($this->chatButtons, $path.'.'.$kind.'_name', '');
        data_set($this->chatButtons, $path.'.'.$kind.'_file', null);
    }

    public function addChatQuestion(int|string $buttonPath): void
    {
        $path = (string) $buttonPath;
        $questions = data_get($this->chatButtons, $path.'.questions');

        if (! is_array($questions)) {
            if (! is_array(data_get($this->chatButtons, $path))) {
                return;
            }

            $questions = [];
        }

        if (count($questions) >= 20) {
            Notification::make()->title('A button can have up to 20 questions')->warning()->send();

            return;
        }

        $questions[] = $this->blankChatQuestion();
        data_set($this->chatButtons, $path.'.questions', $questions);
    }

    public function addLeadQuestion(int|string $buttonPath, string $savesAs): void
    {
        $presets = [
            'child_name' => ["Student's full name", 'short_text'],
            'father_name' => ["Father's name", 'short_text'],
            'mobile' => ['10-digit mobile number', 'mobile'],
            'date_of_birth' => ['Date of birth', 'date'],
            'course' => ['Which course?', 'course_list'],
        ];
        $path = (string) $buttonPath;

        if (! isset($presets[$savesAs]) || ! is_array(data_get($this->chatButtons, $path))) {
            return;
        }

        $questions = data_get($this->chatButtons, $path.'.questions');
        $questions = is_array($questions) ? $questions : [];

        foreach ($questions as $question) {
            if (($question['saves_as'] ?? '') === $savesAs) {
                return;
            }
        }

        if (count($questions) >= 20) {
            Notification::make()->title('A button can have up to 20 questions')->warning()->send();

            return;
        }

        $question = $this->blankChatQuestion();
        $question['label'] = $presets[$savesAs][0];
        $question['field_type'] = $presets[$savesAs][1];
        $question['saves_as'] = $savesAs;
        $question['is_required'] = true;
        $questions[] = $question;
        data_set($this->chatButtons, $path.'.questions', $questions);
    }

    public function removeChatQuestion(int|string $buttonPath, int $questionIndex): void
    {
        $path = (string) $buttonPath.'.questions';
        $questions = data_get($this->chatButtons, $path);

        if (! is_array($questions) || ! isset($questions[$questionIndex])) {
            return;
        }

        unset($questions[$questionIndex]);
        data_set($this->chatButtons, $path, array_values($questions));
    }

    public function addQuestion(): void
    {
        if (count($this->flowQuestions) >= 8) {
            Notification::make()->title('A form can have up to 8 questions')->warning()->send();

            return;
        }

        $this->flowQuestions[] = $this->blankQuestion();
    }

    public function removeQuestion(int $index): void
    {
        if (! isset($this->flowQuestions[$index]) || count($this->flowQuestions) <= 1) {
            return;
        }

        unset($this->flowQuestions[$index]);
        $this->flowQuestions = array_values($this->flowQuestions);
    }

    public function moveQuestion(int $index, int $direction): void
    {
        $target = $index + $direction;

        if (! isset($this->flowQuestions[$index], $this->flowQuestions[$target])) {
            return;
        }

        $current = $this->flowQuestions[$index];
        $this->flowQuestions[$index] = $this->flowQuestions[$target];
        $this->flowQuestions[$target] = $current;
    }

    public function builderBack(): void
    {
        $this->showEditor = false;
        $this->editingVisit = false;
        $this->editingChat = false;

        if ($this->editingId === null) {
            $this->openFlowKey = '';
        }
    }

    public function editVisit(): void
    {
        $copy = WhatsAppCampusVisitFlowJson::copy();
        $this->openFlowKey = 'campus';
        $this->showEditor = false;
        $this->editingId = null;
        $this->editingVisit = true;
        $this->visitCourseLabel = $copy['course_label'];
        $this->visitDateLabel = $copy['date_label'];
        $this->visitNoteLabel = $copy['note_label'];
        $this->visitButton = $copy['button_label'];
        $this->visitNoteRequired = $copy['note_required'];
        $this->focusEditor();
    }

    public function saveVisit(WhatsAppFlowService $flows): void
    {
        WhatsAppCampusVisitFlowJson::saveCopy([
            'course_label' => $this->visitCourseLabel,
            'date_label' => $this->visitDateLabel,
            'note_label' => $this->visitNoteLabel,
            'button_label' => $this->visitButton,
            'note_required' => $this->visitNoteRequired,
        ]);

        $result = $flows->publishCampusVisit();

        if (($result['status'] ?? '') !== 'success') {
            Notification::make()
                ->title('Words saved here')
                ->body((string) ($result['error'] ?? 'WhatsApp did not update the visit form yet.'))
                ->danger()
                ->send();

            return;
        }

        $this->editingVisit = false;

        Notification::make()
            ->title('Campus visit updated')
            ->body('The new words are on WhatsApp. Old visit replies stay in the list.')
            ->success()
            ->send();
    }

    public function setVisitEnabled(bool $on): void
    {
        WhatsAppCampusVisitFlowJson::saveCopy(['enabled' => $on]);

        Notification::make()
            ->title($on ? 'Campus visit is on' : 'Campus visit is off')
            ->body($on
                ? 'The word visit opens the form again.'
                : 'The word visit does nothing now. Old replies stay.')
            ->success()
            ->send();
    }

    public function setFlowEnabled(int $formId, bool $on): void
    {
        $form = WhatsAppInchatForm::query()->find($formId);

        if (! $form) {
            Notification::make()->title('That flow was not found')->warning()->send();

            return;
        }

        $form->update(['enabled' => $on]);

        Notification::make()
            ->title($on ? $form->name.' is on' : $form->name.' is off')
            ->body($on
                ? 'The word opens this form again.'
                : 'The word does nothing now. Replies and leads stay.')
            ->success()
            ->send();
    }

    public function clearFlowReplies(int $formId, WhatsAppInchatFormService $forms): void
    {
        $form = WhatsAppInchatForm::query()->find($formId);

        if (! $form) {
            return;
        }

        $deleted = $forms->clearRepliesAndSessions($form);

        Notification::make()
            ->title('Replies deleted')
            ->body($deleted.' '.($deleted === 1 ? 'reply' : 'replies').' cleared. You can now delete this flow.')
            ->success()
            ->send();
    }

    public function deleteFlow(int $formId, WhatsAppInchatFormService $forms): void
    {
        $form = WhatsAppInchatForm::query()->find($formId);

        if (! $form) {
            Notification::make()->title('That flow was not found')->warning()->send();

            return;
        }

        $result = $forms->deleteIfUnused($form);

        if (($result['status'] ?? '') !== 'success') {
            Notification::make()
                ->title('This flow was not deleted')
                ->body((string) ($result['error'] ?? 'Turn it off instead.'))
                ->warning()
                ->send();

            return;
        }

        if ($this->editingId === $formId) {
            $this->closeFlowEditor();
        }

        $this->openFlowKey = '';
        $this->replySearch = '';

        Notification::make()
            ->title('Flow deleted')
            ->body('The word '.$result['word'].' can be used on a new flow.')
            ->success()
            ->send();
    }

    public function closeFlowEditor(): void
    {
        $this->showEditor = false;
        $this->editingVisit = false;
        $this->editingChat = false;
        $this->editingId = null;
        $this->editingName = '';
    }

    protected function focusEditor(): void
    {
        $this->js('document.getElementById("flow-editor")?.scrollIntoView({block:"start"})');
    }

    public function publishVisit(WhatsAppFlowService $flows): void
    {
        $result = $flows->publishCampusVisit();

        if (($result['status'] ?? '') !== 'success') {
            Notification::make()
                ->title('Could not publish the visit form')
                ->body((string) ($result['error'] ?? 'WhatsApp did not publish the visit form.'))
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Visit form published')
            ->body('Staff can send it from the chat. A parent can also open it by typing visit.')
            ->success()
            ->send();
    }

    public function save(WhatsAppInchatFormService $forms): void
    {
        if ($this->editingChat) {
            $this->storeChat($forms, false);

            return;
        }

        $saved = $this->store($forms);

        if (! $saved) {
            return;
        }

        Notification::make()
            ->title('Form saved')
            ->body('Saved here only. Press Save and publish when it should open on WhatsApp.')
            ->success()
            ->send();
    }

    public function publish(WhatsAppInchatFormService $forms): void
    {
        if ($this->editingChat) {
            $this->storeChat($forms, true);

            return;
        }

        $saved = $this->store($forms);

        if (! $saved) {
            return;
        }

        $result = $forms->publish($saved);

        $this->editingId = $saved->id;
        $this->fillBuilder($forms->formState($saved->fresh(['fields'])));

        if (($result['status'] ?? '') !== 'success') {
            Notification::make()
                ->title('Could not publish')
                ->body((string) ($result['error'] ?? 'WhatsApp did not publish this form.'))
                ->danger()
                ->send();

            return;
        }

        $this->showEditor = false;

        Notification::make()
            ->title('Form published')
            ->body('Parents can open it by typing the word.')
            ->success()
            ->send();
    }

    /**
     * Campus visit and every saved flow, in one list.
     *
     * @return list<array{key: string, id: int, name: string, word: string, state: string, on: bool, count: int, kind: string, questions: int, asks: string, tree: list<array{title: string, children: list<string>}>}>
     */
    public function flowCards(): array
    {
        $list = app(WhatsAppFlowReplyList::class);
        $cards = [];

        $forms = WhatsAppInchatForm::query()->with(['fields', 'chatButtons.questions'])->orderBy('name')->get();

        foreach ($forms as $form) {
            $isChat = $form->isChat();
            $roots = $isChat
                ? $form->chatButtons->whereNull('parent_id')->sortBy('sort')->take(3)
                : collect();
            $labels = $isChat
                ? $roots->pluck('title')->filter(fn ($label): bool => filled($label))->values()->all()
                : $form->fields->pluck('label')->filter(fn ($label): bool => filled($label))->take(3)->all();
            $tree = [];

            foreach ($roots as $root) {
                $title = trim((string) $root->title);

                if ($title === '') {
                    continue;
                }

                $tree[] = [
                    'title' => $title,
                    'children' => $form->chatButtons
                        ->where('parent_id', $root->id)
                        ->sortBy('sort')
                        ->pluck('title')
                        ->filter(fn ($label): bool => filled($label))
                        ->take(3)
                        ->values()
                        ->all(),
                ];
            }

            $questionCount = $isChat
                ? (int) $form->chatButtons->sum(fn ($button): int => $button->questions->count())
                : $form->fields->count();

            $cards[] = [
                'key' => 'form_'.$form->id,
                'id' => (int) $form->id,
                'name' => $form->name,
                'word' => $form->trigger_word,
                'state' => ! $form->enabled ? 'Off' : ($isChat ? ($form->status === 'published' ? 'Live' : 'Draft') : $form->stateLabel()),
                'on' => (bool) $form->enabled,
                'count' => $list->count($form->name),
                'kind' => $isChat ? 'chat' : 'form',
                'questions' => $questionCount,
                'asks' => $labels === [] ? ($isChat ? 'No buttons yet' : 'No questions yet') : implode(' · ', $labels),
                'tree' => $tree,
            ];
        }

        return $cards;
    }

    /**
     * @return array{flowKey: string, rows: list<array<string, mixed>>, count: int, unfinished: list<array<string, mixed>>, unfinishedCount: int, templates: list<array{id: int, label: string}>}
     */
    public function openReplyView(): array
    {
        $card = collect($this->flowCards())->firstWhere('key', $this->openFlowKey);
        $flow = $card === null ? '' : ($card['kind'] === 'visit' ? 'campus' : $card['name']);
        $list = app(WhatsAppFlowReplyList::class);

        return [
            'flowKey' => $this->openFlowKey,
            'rows' => $flow === '' ? [] : $list->rows($flow, 100, $this->replySearch),
            'count' => $flow === '' ? 0 : $list->count($flow, $this->replySearch),
            'unfinished' => $flow === '' ? [] : $list->unfinished($flow, 100, $this->replySearch),
            'unfinishedCount' => $flow === '' ? 0 : $list->unfinishedCount($flow, $this->replySearch),
            'templates' => $this->plainTemplates(),
            'chosenTemplateId' => (string) ($this->sendTemplateIds[$this->openFlowKey] ?? ''),
            'blankSources' => $this->sendBlankSources[$this->openFlowKey] ?? [],
            'blankText' => $this->sendBlankText[$this->openFlowKey] ?? [],
        ];
    }

    /**
     * Approved templates with no photo header. Blanks are filled on this page.
     *
     * @return list<array{id: int, label: string, blanks: list<string>}>
     */
    public function plainTemplates(): array
    {
        return WhatsAppOutboundBlanks::templates();
    }

    public function sendReplyTemplate(string $flowKey): void
    {
        $templateId = (int) ($this->sendTemplateIds[$flowKey] ?? 0);
        $template = $templateId > 0 ? MetaWhatsAppTemplate::query()->find($templateId) : null;

        if (! $template || WhatsAppOutboundBlanks::needsFile($template)) {
            Notification::make()->title('Choose a template')->warning()->send();

            return;
        }

        $parsed = MetaWhatsAppTemplateParser::parse(is_array($template->components) ? $template->components : []);
        $sources = $this->sendBlankSources[$flowKey] ?? [];
        $texts = $this->sendBlankText[$flowKey] ?? [];

        if (! WhatsAppOutboundBlanks::textsAreFilled($parsed['body_variables'], $sources, $texts)) {
            Notification::make()->title('Fill every blank that uses the same words')->warning()->send();

            return;
        }

        $pack = $this->openReplyView();
        $people = [];

        if (($pack['flowKey'] ?? '') !== $flowKey) {
            Notification::make()->title('Open that flow first')->warning()->send();

            return;
        }

        foreach ($pack['rows'] ?? [] as $row) {
            $mobile = trim((string) ($row['mobile'] ?? ''));

            if ($mobile === '' || isset($people[$mobile])) {
                continue;
            }

            $people[$mobile] = $row['student_id'] ?? null;
        }

        if ($people === []) {
            Notification::make()->title('No numbers in this list')->warning()->send();

            return;
        }

        $meta = app(MetaWhatsAppService::class);
        $sent = 0;
        $failed = 0;

        foreach (array_slice($people, 0, 40, true) as $mobile => $studentId) {
            $personName = $studentId ? (string) Student::query()->whereKey($studentId)->value('name') : '';
            $values = WhatsAppOutboundBlanks::values($parsed['body_variables'], $sources, $texts, $personName);
            $result = $meta->sendTemplate(
                (string) $mobile,
                $template->name,
                $values,
                filled($template->language) ? (string) $template->language : 'en',
                count($values),
                [
                    'student_id' => $studentId,
                    'message_source' => WhatsAppMessageSource::Campaign->value,
                ],
            );

            if (($result['status'] ?? '') === 'success') {
                $sent++;
            } else {
                $failed++;
            }
        }

        $notice = Notification::make()
            ->title($sent.' sent'.($failed > 0 ? ', '.$failed.' failed' : ''))
            ->body('Each number is used once. A blank set to a name uses that person\'s name.');

        if ($sent === 0) {
            $notice->danger();
        } else {
            $notice->success();
        }

        $notice->send();
    }

    public function content(Schema $schema): Schema
    {
        $components = [
            View::make('filament.pages.partials.whatsapp-inchat-forms-list')
                ->viewData(fn (): array => [
                    'part' => 'flows',
                    'cards' => $this->flowCards(),
                    'openKey' => $this->openFlowKey,
                    'listFilter' => $this->listFilter,
                    'editingVisit' => $this->editingVisit,
                    'showBuilder' => $this->showEditor && ! $this->editingVisit && ! $this->editingChat,
                    'showChatBuilder' => $this->showEditor && $this->editingChat,
                    'chatButtons' => $this->chatButtons,
                    'chatWelcome' => $this->chatWelcome,
                    'chatThanks' => $this->chatThanks,
                    'chatFallback' => $this->chatFallback,
                    'previewButton' => $this->previewButton,
                    'previewNest' => $this->previewNest,
                    'flowName' => $this->flowName,
                    'flowWord' => $this->flowWord,
                    'flowKeywords' => $this->flowKeywords,
                    'flowStream' => $this->flowStream,
                    'flowAssignUserId' => $this->flowAssignUserId,
                    'flowNudgeEnabled' => $this->flowNudgeEnabled,
                    'flowNudgeMinutes' => $this->flowNudgeMinutes,
                    'flowNudgeMessage' => $this->flowNudgeMessage,
                    'flowWelcomeFallback' => $this->flowWelcomeFallback,
                    'builderView' => $this->builderView,
                    'canvasSelectedNode' => $this->canvasSelectedNode,
                    'canvasDrawerOpen' => $this->canvasDrawerOpen,
                    'canvasLayout' => $this->canvasLayout,
                    'funnelStats' => $this->editingId ? app(WhatsAppFlowReplyList::class)->funnelStats($this->editingId) : null,
                    'counselorOptions' => \App\Models\User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
                    'availableTargetFlows' => WhatsAppInchatForm::query()
                        ->where('kind', 'chat')
                        ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))
                        ->orderBy('name')
                        ->get(['id', 'name', 'trigger_word', 'status'])
                        ->map(fn (WhatsAppInchatForm $f): array => [
                            'id' => (int) $f->id,
                            'name' => (string) $f->name,
                            'trigger_word' => (string) $f->trigger_word,
                            'status' => (string) $f->status,
                        ])
                        ->all(),
                    'flowButton' => $this->flowButton,
                    'questions' => $this->flowQuestions,
                    'editingId' => $this->editingId,
                    'lastAutoSavedAt' => $this->lastAutoSavedAt,
                    'showGuideModal' => $this->showGuideModal,
                    'showSimulatorModal' => $this->showSimulatorModal,
                    'simMessages' => $this->simMessages,
                    'simButtons' => $this->simButtons,
                    'simChoices' => $this->simChoices,
                    'simDone' => $this->simDone,
                    'simFlowName' => $this->simFlowName,
                    'simInput' => $this->simInput,
                ]),
        ];

        if ($this->openFlowKey !== '' && ! $this->showEditor) {
            $components[] = View::make('filament.pages.partials.whatsapp-flow-replies')
                ->viewData(fn (): array => $this->openReplyView());
        }

        return $schema->components($components);
    }

    /**
     * @return array{name: string, trigger_word: string, button_label: string, fields: list<array<string, mixed>>}
     */
    protected function freshBuilder(): array
    {
        return [
            'name' => '',
            'trigger_word' => '',
            'button_label' => 'Open',
            'fields' => [
                [
                    'id' => null,
                    'field_type' => WhatsAppInchatFieldType::ShortText->value,
                    'label' => 'Your name',
                    'is_required' => true,
                    'choices' => '',
                    'show_when' => '',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function fillBuilder(array $state): void
    {
        $this->flowName = (string) ($state['name'] ?? '');
        $this->flowWord = (string) ($state['trigger_word'] ?? '');
        $this->flowButton = (string) ($state['button_label'] ?? 'Open');
        $fields = is_array($state['fields'] ?? null) ? array_values($state['fields']) : [];
        $ready = [];

        foreach ($fields as $row) {
            if (! is_array($row)) {
                continue;
            }

            $row['key'] = (string) ($row['key'] ?? $row['id'] ?? uniqid('q', true));
            $row['show_when'] = (string) ($row['show_when'] ?? '');
            $row['choices'] = (string) ($row['choices'] ?? '');
            $ready[] = $row;
        }

        $this->flowQuestions = $ready !== [] ? $ready : [$this->blankQuestion()];
    }

    /**
     * @return array{id: null, field_type: string, label: string, is_required: bool, choices: string, show_when: string}
     */
    protected function blankQuestion(): array
    {
        return [
            'key' => uniqid('q', true),
            'id' => null,
            'field_type' => WhatsAppInchatFieldType::ShortText->value,
            'label' => '',
            'is_required' => false,
            'choices' => '',
            'show_when' => '',
        ];
    }

    protected function store(WhatsAppInchatFormService $forms): ?WhatsAppInchatForm
    {
        $existing = $this->editingId
            ? WhatsAppInchatForm::query()->find($this->editingId)
            : null;
        $state = [
            'name' => $this->flowName,
            'trigger_word' => $this->flowWord,
            'button_label' => $this->flowButton,
            'fields' => $this->flowQuestions,
            'audience' => $existing?->audience->value ?? WhatsAppInchatAudience::EducationLead->value,
            'enabled' => $existing?->enabled ?? true,
        ];
        $result = $forms->save($state, $this->editingId);

        if (($result['status'] ?? '') !== 'success' || ! isset($result['form'])) {
            Notification::make()
                ->title('Could not save')
                ->body((string) ($result['error'] ?? 'Check the form and try again.'))
                ->danger()
                ->send();

            return null;
        }

        $this->editingId = $result['form']->id;
        $this->editingName = $result['form']->name;
        $this->openFlowKey = 'form_'.$result['form']->id;
        $this->fillBuilder($forms->formState($result['form']));

        return $result['form'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function freshChat(): array
    {
        return $this->admissionChatState();
    }

    /**
     * @return array<string, mixed>
     */
    protected function admissionChatState(): array
    {
        return [
            'name' => 'Admission enquiry',
            'trigger_word' => 'admission',
            'welcome_message' => 'Which course do you want?',
            'thanks_message' => 'Thank you. We have received your details.',
            'fallback_message' => 'Please tap one of the buttons.',
            'buttons' => [
                $this->courseMenu('IIT-JEE', ['Class 11', 'Class 12', 'Dropper'], 'Choose a class.'),
                $this->courseMenu('NEET', ['Class 11', 'Class 12', 'Dropper'], 'Choose a class.'),
                $this->courseMenu('Class 12 Boards', ['Offline', 'Online', 'Both'], 'How do you want to study?'),
            ],
        ];
    }

    /**
     * @param  list<string>  $classes
     * @return array<string, mixed>
     */
    protected function courseMenu(string $title, array $classes, string $message): array
    {
        return [
            'title' => $title,
            'action' => 'menu',
            'handoff_message' => '',
            'menu_message' => $message,
            'image_path' => '',
            'image_name' => '',
            'document_path' => '',
            'document_name' => '',
            'buttons' => array_map(fn (string $class): array => $this->classButton($class), $classes),
            'questions' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function classButton(string $title): array
    {
        return [
            'title' => $title,
            'action' => 'questions',
            'handoff_message' => '',
            'menu_message' => '',
            'image_path' => '',
            'image_name' => '',
            'document_path' => '',
            'document_name' => '',
            'buttons' => [],
            'questions' => [[
                'label' => 'Your name',
                'field_type' => 'short_text',
                'saves_as' => 'child_name',
                'is_required' => true,
                'choices' => '',
            ]],
        ];
    }

    protected function retireCampusVisit(): void
    {
        if (Setting::getValue('whatsapp.campus_visit_retired', false)) {
            return;
        }

        WhatsAppCampusVisitFlowJson::saveCopy(['enabled' => false]);
        Visit::query()
            ->where(function ($query): void {
                $query->where('remarks', 'like', 'whatsapp_flow:%')
                    ->orWhere('remarks', 'WhatsApp campus visit');
            })
            ->delete();
        Setting::setValue('whatsapp.campus_visit_retired', true, 'whatsapp');
    }

    protected function ensureAdmissionChat(): void
    {
        if (WhatsAppInchatForm::query()->where('kind', 'chat')->exists()) {
            return;
        }

        app(WhatsAppInchatFormService::class)->saveChat($this->admissionChatState(), null, false);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function setBuilderView(string $view): void
    {
        $this->builderView = $view === 'canvas' ? 'canvas' : 'steps';
    }

    public function selectCanvasNode(string $nodeId, ?int $buttonIndex = null, bool $openDrawer = true): void
    {
        $this->canvasSelectedNode = $nodeId;
        $this->canvasDrawerOpen = $openDrawer;

        if ($buttonIndex !== null) {
            $this->previewButton = max(0, $buttonIndex);
            $this->previewNest = '';
        }
    }

    public function openTargetFlow(int $targetId, WhatsAppInchatFormService $forms): void
    {
        // Auto-save current edits before jumping so changes are never silently lost.
        if (trim($this->flowWord) !== '' && trim($this->flowName) !== '' && trim($this->chatWelcome) !== '' && trim($this->chatThanks) !== '') {
            $this->storeChat($forms, false);
        }

        $this->editFlow($targetId, $forms);
    }

    public function closeCanvasDrawer(): void
    {
        $this->canvasDrawerOpen = false;
    }

    public function moveChatQuestion(int|string $buttonPath, int $questionIndex, int $direction): void
    {
        $path = trim((string) $buttonPath, '.').'.questions';
        $questions = data_get($this->chatButtons, $path, []);

        if (! is_array($questions) || ! isset($questions[$questionIndex])) {
            return;
        }

        $target = $questionIndex + $direction;

        if (! isset($questions[$target])) {
            return;
        }

        [$questions[$questionIndex], $questions[$target]] = [$questions[$target], $questions[$questionIndex]];
        data_set($this->chatButtons, $path, array_values($questions));
    }

    /**
     * @param  array<string, array{x: int, y: int}>  $positions
     */
    public function updateCanvasPositions(array $positions): void
    {
        $clean = [];

        foreach ($positions as $id => $pos) {
            if (! is_string($id) || ! is_array($pos)) {
                continue;
            }

            $clean[$id] = [
                'x' => max(12, (int) ($pos['x'] ?? 12)),
                'y' => max(12, (int) ($pos['y'] ?? 12)),
            ];
        }

        $this->canvasLayout = $clean;
    }

    public function resetCanvasLayout(): void
    {
        $this->canvasLayout = [];
    }

    public function resetToBlankFlow(): void
    {
        $this->flowName = 'New WhatsApp flow';
        $this->flowWord = '';
        $this->flowKeywords = '';
        $this->flowStream = '';
        $this->flowAssignUserId = null;
        $this->flowNudgeEnabled = false;
        $this->flowWelcomeFallback = false;
        $this->chatWelcome = 'Hello! How can we help you today?';
        $this->chatThanks = 'Thank you! Our team will contact you shortly.';
        $this->chatFallback = 'Please tap one of the options above.';
        $this->canvasLayout = [];

        $first = $this->blankChatButton();
        $first['title'] = 'Option 1';
        $first['action'] = 'questions';
        $first['questions'] = [[
            'key' => uniqid('cq', true),
            'label' => 'Your name?',
            'field_type' => 'short_text',
            'saves_as' => 'child_name',
            'is_required' => true,
            'choices' => '',
        ]];

        $second = $this->blankChatButton();
        $second['title'] = 'Talk to office';
        $second['action'] = 'handoff';

        $this->chatButtons = [$first, $second];
        $this->previewButton = 0;
        $this->previewNest = '';
        $this->canvasSelectedNode = 'trigger';
        $this->canvasDrawerOpen = true;
    }

    public function addCanvasBlock(string $action): void
    {
        $action = in_array($action, ['questions', 'menu', 'handoff'], true) ? $action : 'questions';

        // If a sub-menu button is currently selected and has room, add a child block under it.
        if (preg_match('/^btn_(\d+)$/', $this->canvasSelectedNode, $m)) {
            $bIdx = (int) $m[1];
            if (($this->chatButtons[$bIdx]['action'] ?? '') === 'menu') {
                $children = is_array($this->chatButtons[$bIdx]['buttons'] ?? null) ? $this->chatButtons[$bIdx]['buttons'] : [];
                if (count($children) < 10) {
                    $this->appendSubButtonBlock($bIdx, $action);

                    return;
                }
            }
        }

        if (count($this->chatButtons) >= 10) {
            // Auto-place into the first Sub-Menu with available space so + Add Block works smoothly.
            foreach ($this->chatButtons as $bIdx => $btn) {
                if (($btn['action'] ?? '') === 'menu' && count($btn['buttons'] ?? []) < 10) {
                    $this->appendSubButtonBlock($bIdx, $action);

                    return;
                }
            }

            Notification::make()
                ->title('All 10 top-level options and sub-menus are full')
                ->body('Change a button to "Open the next buttons" (Sub-Menu) or delete an unused option.')
                ->warning()
                ->send();

            return;
        }

        $newBtn = $this->blankChatButton();
        $newBtn['action'] = $action;
        $newBtn['title'] = match ($action) {
            'menu' => 'Courses',
            'handoff' => 'Talk to office',
            default => 'Option '.(count($this->chatButtons) + 1),
        };
        if ($action === 'menu') {
            $newBtn['menu_message'] = 'Choose an option:';
            $newBtn['buttons'] = [$this->blankChatButton()];
        }
        $this->chatButtons[] = $newBtn;
        $newIdx = count($this->chatButtons) - 1;
        $this->previewButton = $newIdx;
        $this->canvasSelectedNode = 'btn_'.$newIdx;
        $this->canvasDrawerOpen = true;
    }

    protected function appendSubButtonBlock(int $parentIndex, string $action): void
    {
        $children = is_array($this->chatButtons[$parentIndex]['buttons'] ?? null)
            ? $this->chatButtons[$parentIndex]['buttons']
            : [];
        $newBtn = $this->blankChatButton();
        $newBtn['action'] = $action;
        $newBtn['title'] = match ($action) {
            'menu' => 'More options',
            'handoff' => 'Talk to office',
            default => 'Option '.(count($children) + 1),
        };
        if ($action === 'menu') {
            $newBtn['menu_message'] = 'Choose an option:';
            $newBtn['buttons'] = [$this->blankChatButton()];
        }
        $children[] = $newBtn;
        $this->chatButtons[$parentIndex]['buttons'] = array_values($children);
        $this->previewButton = $parentIndex;
        $this->canvasSelectedNode = 'btn_'.$parentIndex.'_'.(count($children) - 1);
        $this->canvasDrawerOpen = true;
    }

    public function connectCanvasWire(string $fromId, string $toId): void
    {
        if ($fromId === $toId) {
            return;
        }

        $fromPath = $this->canvasNodeToButtonPath($fromId);
        if ($fromPath === null) {
            return;
        }

        if ($toId === 'ending') {
            data_set($this->chatButtons, $fromPath.'.action', 'questions');
            if ((array) data_get($this->chatButtons, $fromPath.'.questions', []) === []) {
                data_set($this->chatButtons, $fromPath.'.questions', [$this->blankChatQuestion()]);
            }
            $this->canvasSelectedNode = $fromId;

            return;
        }

        $toPath = $this->canvasNodeToButtonPath($toId);
        if ($toPath === null) {
            return;
        }

        $targetAction = (string) data_get($this->chatButtons, $toPath.'.action', 'questions');
        data_set($this->chatButtons, $fromPath.'.action', $targetAction);

        if ($targetAction === 'questions') {
            $qs = data_get($this->chatButtons, $toPath.'.questions', []);
            data_set($this->chatButtons, $fromPath.'.questions', $qs !== [] ? $qs : [$this->blankChatQuestion()]);
        } elseif ($targetAction === 'handoff') {
            data_set($this->chatButtons, $fromPath.'.handoff_message', (string) data_get($this->chatButtons, $toPath.'.handoff_message', 'Please wait. The office will reply in this chat.'));
        } elseif ($targetAction === 'menu') {
            data_set($this->chatButtons, $fromPath.'.menu_message', (string) data_get($this->chatButtons, $toPath.'.menu_message', 'Choose an option:'));
        }

        $this->canvasSelectedNode = $fromId;
    }

    public function disconnectCanvasWire(string $fromId, string $toId): void
    {
        $fromPath = $this->canvasNodeToButtonPath($fromId);
        if ($fromPath === null) {
            return;
        }

        if ($toId === 'ending') {
            data_set($this->chatButtons, $fromPath.'.action', 'handoff');
            if (trim((string) data_get($this->chatButtons, $fromPath.'.handoff_message', '')) === '') {
                data_set($this->chatButtons, $fromPath.'.handoff_message', 'Thank you! Our team will contact you shortly.');
            }
            $this->canvasSelectedNode = $fromId;
        }
    }

    protected function canvasNodeToButtonPath(string $nodeId): ?string
    {
        if (preg_match('/^btn_(\d+)_(\d+)$/', $nodeId, $m)) {
            $bIdx = (int) $m[1];
            $cIdx = (int) $m[2];

            return isset($this->chatButtons[$bIdx]['buttons'][$cIdx]) ? $bIdx.'.buttons.'.$cIdx : null;
        }

        if (preg_match('/^btn_(\d+)$/', $nodeId, $m)) {
            $bIdx = (int) $m[1];

            return isset($this->chatButtons[$bIdx]) ? (string) $bIdx : null;
        }

        return null;
    }

    public function openButtonFromCanvas(int $index): void
    {
        $this->previewButton = max(0, $index);
        $this->previewNest = '';
        $this->builderView = 'steps';
    }

    protected function fillChat(array $state): void
    {
        $this->flowName = (string) ($state['name'] ?? '');
        $this->flowWord = (string) ($state['trigger_word'] ?? '');
        $this->flowKeywords = (string) ($state['trigger_keywords'] ?? '');
        $this->flowStream = (string) ($state['default_stream'] ?? '');
        $this->flowAssignUserId = filled($state['assign_to_user_id'] ?? null) ? (int) $state['assign_to_user_id'] : null;
        $this->flowNudgeEnabled = (bool) ($state['nudge_enabled'] ?? false);
        $this->flowNudgeMinutes = (int) ($state['nudge_delay_minutes'] ?? 30);
        $this->flowNudgeMessage = (string) ($state['nudge_message'] ?? '');
        $this->canvasLayout = is_array($state['canvas_layout'] ?? null) ? $state['canvas_layout'] : [];
        $this->flowWelcomeFallback = (bool) ($state['is_welcome_fallback'] ?? false);
        $this->chatWelcome = (string) ($state['welcome_message'] ?? '');
        $this->chatThanks = (string) ($state['thanks_message'] ?? '');
        $this->chatFallback = (string) ($state['fallback_message'] ?? '');
        $buttons = [];

        foreach (is_array($state['buttons'] ?? null) ? $state['buttons'] : [] as $button) {
            if (! is_array($button)) {
                continue;
            }

            $buttons[] = $this->chatButtonFromState($button);
        }

        $this->chatButtons = $buttons !== [] ? $buttons : [$this->blankChatButton()];
        $this->previewButton = 0;
        $this->previewNest = '';
    }

    /**
     * @param  array<string, mixed>  $button
     * @return array<string, mixed>
     */
    protected function chatButtonFromState(array $button): array
    {
        $questions = [];

        foreach (is_array($button['questions'] ?? null) ? $button['questions'] : [] as $question) {
            if (! is_array($question)) {
                continue;
            }

            $question['key'] = (string) ($question['key'] ?? $question['id'] ?? uniqid('cq', true));
            $question['choices'] = (string) ($question['choices'] ?? '');
            $question['saves_as'] = (string) ($question['saves_as'] ?? 'reply');
            $questions[] = $question;
        }

        $children = [];

        foreach (is_array($button['buttons'] ?? null) ? $button['buttons'] : [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            $children[] = $this->chatButtonFromState($child);
        }

        $button['key'] = (string) ($button['key'] ?? $button['id'] ?? uniqid('cb', true));
        $button['questions'] = $questions;
        $button['buttons'] = $children;
        $button['menu_message'] = (string) ($button['menu_message'] ?? '');
        $button['target_form_id'] = filled($button['target_form_id'] ?? null) ? (int) $button['target_form_id'] : null;
        $button['handoff_message'] = (string) ($button['handoff_message'] ?? '');
        $button['image_path'] = (string) ($button['image_path'] ?? '');
        $button['video_path'] = (string) ($button['video_path'] ?? '');
        $button['video_name'] = (string) ($button['video_name'] ?? '');
        $button['location_name'] = (string) ($button['location_name'] ?? '');
        $button['location_address'] = (string) ($button['location_address'] ?? '');
        $button['location_lat'] = (string) ($button['location_lat'] ?? '');
        $button['location_lng'] = (string) ($button['location_lng'] ?? '');
        $button['image_name'] = (string) ($button['image_name'] ?? '');
        $button['document_path'] = (string) ($button['document_path'] ?? '');
        $button['document_name'] = (string) ($button['document_name'] ?? '');

        return $button;
    }

    /**
     * @return array<string, mixed>
     */
    protected function blankChatButton(): array
    {
        return [
            'key' => uniqid('cb', true),
            'title' => '',
            'action' => 'questions',
            'target_form_id' => null,
            'handoff_message' => 'Please wait. The office will reply in this chat.',
            'menu_message' => '',
            'image_path' => '',
            'image_name' => '',
            'document_path' => '',
            'document_name' => '',
            'buttons' => [],
            'questions' => [$this->blankChatQuestion()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function blankChatQuestion(): array
    {
        return [
            'key' => uniqid('cq', true),
            'label' => '',
            'field_type' => 'short_text',
            'saves_as' => 'reply',
            'is_required' => false,
            'choices' => '',
            'condition_rules' => [],
        ];
    }

    public function addQuestionConditionRule(string $buttonPath, int $questionIndex): void
    {
        $path = trim($buttonPath, '.').'.questions.'.$questionIndex.'.condition_rules';
        $rules = data_get($this->chatButtons, $path, []);
        $rules = is_array($rules) ? array_values($rules) : [];

        if (count($rules) >= 5) {
            Notification::make()->title('Up to 5 rules per question')->warning()->send();

            return;
        }

        $rules[] = [
            'operator' => 'gte',
            'value' => '',
            'target_type' => 'reply_message',
            'reply_message' => '',
            'target_form_id' => null,
        ];
        data_set($this->chatButtons, $path, $rules);
    }

    public function removeQuestionConditionRule(string $buttonPath, int $questionIndex, int $ruleIndex): void
    {
        $path = trim($buttonPath, '.').'.questions.'.$questionIndex.'.condition_rules';
        $rules = data_get($this->chatButtons, $path, []);

        if (! is_array($rules) || ! isset($rules[$ruleIndex])) {
            return;
        }

        unset($rules[$ruleIndex]);
        data_set($this->chatButtons, $path, array_values($rules));
    }

    /**
     * Per-button tap & completion counts for canvas node badges.
     *
     * @return array<int, array{taps: int, done: int}>
     */
    public function buttonStats(): array
    {
        if (! $this->editingId) {
            return [];
        }

        return WhatsAppChatSession::query()
            ->where('whatsapp_inchat_form_id', $this->editingId)
            ->whereNotNull('whatsapp_chat_button_id')
            ->selectRaw("whatsapp_chat_button_id, COUNT(*) as taps, SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as done")
            ->groupBy('whatsapp_chat_button_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->whatsapp_chat_button_id => [
                    'taps' => (int) $row->taps,
                    'done' => (int) $row->done,
                ],
            ])
            ->all();
    }

    public function autoSaveDraft(): void
    {
        if (! $this->showEditor || ! $this->editingChat || $this->editingId === null) {
            return;
        }

        if (trim($this->flowName) === '' || trim($this->flowWord) === '') {
            return;
        }

        $existing = WhatsAppInchatForm::query()->find($this->editingId);

        if (! $existing) {
            return;
        }

        $result = app(WhatsAppInchatFormService::class)->saveChat(
            $this->chatPayload($existing->enabled),
            $this->editingId,
            false,
        );

        if (($result['status'] ?? '') === 'success') {
            $this->lastAutoSavedAt = now()->format('H:i:s');
        }
    }

    public function openSimulator(): void
    {
        $this->showSimulatorModal = true;
        $this->simMessages = [];
        $this->simInput = '';
        $this->simActiveButtonPath = null;
        $this->simQuestionIndex = 0;
        $this->simDone = false;
        $this->simChoices = [];
        $this->simFlowButtons = $this->chatButtons;
        $this->simFlowName = trim($this->flowName) !== '' ? $this->flowName : 'Draft Flow';
        $this->simFlowThanks = trim($this->chatThanks) !== '' ? $this->chatThanks : 'Thank you! Our team will reach out shortly.';
        $this->simFlowFallback = trim($this->chatFallback) !== '' ? $this->chatFallback : 'Please tap one of the options above.';
        $this->simPostMenu($this->chatWelcome !== '' ? $this->chatWelcome : 'Hello! How can we help you today?', $this->simFlowButtons, '');
    }

    public function closeSimulator(): void
    {
        $this->showSimulatorModal = false;
    }

    public function openGuide(): void
    {
        $this->showGuideModal = true;
    }

    public function closeGuide(): void
    {
        $this->showGuideModal = false;
    }

    /**
     * Detect if the current trigger word or keywords overlap with another flow.
     *
     * @return list<array{id: int, name: string, trigger_word: string, matched_on: string, status: string}>
     */
    public function findTriggerConflicts(): array
    {
        $word = mb_strtolower(trim($this->flowWord));
        $keywords = collect(preg_split('/[\n,;]+/', mb_strtolower($this->flowKeywords)) ?: [])
            ->map(fn (string $k): string => trim($k))
            ->filter(fn (string $k): bool => $k !== '')
            ->values()
            ->all();

        if ($word === '' && $keywords === []) {
            return [];
        }

        $others = WhatsAppInchatForm::query()
            ->where('kind', 'chat')
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))
            ->get(['id', 'name', 'trigger_word', 'trigger_keywords', 'status']);

        $conflicts = [];

        foreach ($others as $other) {
            $otherWord = mb_strtolower(trim((string) $other->trigger_word));
            $otherKeywords = collect(preg_split('/[\n,;]+/', mb_strtolower((string) ($other->trigger_keywords ?? ''))) ?: [])
                ->map(fn (string $k): string => trim($k))
                ->filter(fn (string $k): bool => $k !== '')
                ->values()
                ->all();
            $otherTerms = array_values(array_unique(array_filter(array_merge([$otherWord], $otherKeywords))));

            $matchedOn = [];
            if ($word !== '' && in_array($word, $otherTerms, true)) {
                $matchedOn[] = $word;
            }
            foreach ($keywords as $kw) {
                if (in_array($kw, $otherTerms, true)) {
                    $matchedOn[] = $kw;
                }
            }

            if ($matchedOn !== []) {
                $conflicts[] = [
                    'id' => (int) $other->id,
                    'name' => (string) $other->name,
                    'trigger_word' => (string) $other->trigger_word,
                    'matched_on' => implode(', ', array_unique($matchedOn)),
                    'status' => (string) $other->status,
                ];
            }
        }

        return $conflicts;
    }

    /**
     * Suggest existing flows that match a button title (e.g. "IIT JEE" -> "JEE Foundation 2027").
     *
     * @return list<array{id: int, name: string, trigger_word: string, status: string}>
     */
    public function matchingFlowsForButton(string $title): array
    {
        $clean = trim(preg_replace('/[^a-z0-9\s]+/', ' ', mb_strtolower($title)) ?? '');

        if (mb_strlen($clean) < 3) {
            return [];
        }

        $tokens = array_values(array_filter(
            explode(' ', $clean),
            fn (string $t): bool => mb_strlen($t) >= 3 && ! in_array($t, ['the', 'and', 'for', 'with', 'flow', 'info', 'more', 'talk'], true),
        ));

        if ($tokens === []) {
            return [];
        }

        $others = WhatsAppInchatForm::query()
            ->where('kind', 'chat')
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId))
            ->get(['id', 'name', 'trigger_word', 'trigger_keywords', 'status']);

        $matches = [];

        foreach ($others as $other) {
            $haystack = trim(preg_replace(
                '/[^a-z0-9\s]+/',
                ' ',
                mb_strtolower($other->name.' '.$other->trigger_word.' '.($other->trigger_keywords ?? '')),
            ) ?? '');

            $fullMatched = str_contains($haystack, $clean);
            $tokenHits = 0;
            foreach ($tokens as $tok) {
                if (str_contains($haystack, $tok)) {
                    $tokenHits++;
                }
            }

            if ($fullMatched || $tokenHits >= max(1, count($tokens))) {
                $matches[] = [
                    'id' => (int) $other->id,
                    'name' => (string) $other->name,
                    'trigger_word' => (string) $other->trigger_word,
                    'status' => (string) $other->status,
                ];
            }

            if (count($matches) >= 2) {
                break;
            }
        }

        return $matches;
    }

    public function connectButtonToFlow(string $buttonPath, int $targetFormId): void
    {
        $target = WhatsAppInchatForm::query()->find($targetFormId);

        if (! $target) {
            return;
        }

        $path = trim($buttonPath, '.');
        data_set($this->chatButtons, $path.'.action', 'jump_flow');
        data_set($this->chatButtons, $path.'.target_form_id', $target->id);

        Notification::make()
            ->title('Connected to '.$target->name)
            ->body('When a parent taps this button, they will jump straight into '.$target->name.'.')
            ->success()
            ->send();
    }

    public function applyLocationToAllButtons(string $sourcePath): void
    {
        $src = data_get($this->chatButtons, trim($sourcePath, '.'));

        if (! is_array($src)) {
            return;
        }

        $name = trim((string) ($src['location_name'] ?? ''));
        $address = trim((string) ($src['location_address'] ?? ''));
        $lat = trim((string) ($src['location_lat'] ?? ''));
        $lng = trim((string) ($src['location_lng'] ?? ''));

        if ($name === '' || $lat === '' || $lng === '') {
            Notification::make()
                ->title('Enter Place name, Latitude, and Longitude first')
                ->warning()
                ->send();

            return;
        }

        $apply = static function (array &$buttons) use (&$apply, $name, $address, $lat, $lng): void {
            foreach ($buttons as &$btn) {
                if (! is_array($btn)) {
                    continue;
                }

                $btn['location_name'] = $name;
                $btn['location_address'] = $address;
                $btn['location_lat'] = $lat;
                $btn['location_lng'] = $lng;

                if (is_array($btn['buttons'] ?? null) && $btn['buttons'] !== []) {
                    $apply($btn['buttons']);
                }
            }
        };

        $buttons = $this->chatButtons;
        $apply($buttons);
        $this->chatButtons = $buttons;

        Notification::make()
            ->title('Campus location applied to all options')
            ->success()
            ->send();
    }

    public function copyQuestionsToSiblings(string $sourcePath): void
    {
        $cleanPath = trim($sourcePath, '.');
        $src = data_get($this->chatButtons, $cleanPath);

        if (! is_array($src) || empty($src['questions']) || ! is_array($src['questions'])) {
            return;
        }

        $parts = explode('.', $cleanPath);
        $selfIndex = array_pop($parts);
        $parentPath = implode('.', $parts);
        $siblings = $parentPath === '' ? $this->chatButtons : data_get($this->chatButtons, $parentPath, []);

        if (! is_array($siblings)) {
            return;
        }

        $copiedTo = 0;

        foreach ($siblings as $idx => $sibling) {
            if ((string) $idx === (string) $selfIndex || ! is_array($sibling)) {
                continue;
            }

            if (($sibling['action'] ?? 'questions') !== 'questions') {
                continue;
            }

            $cloned = [];
            foreach ($src['questions'] as $q) {
                if (! is_array($q)) {
                    continue;
                }
                $q['key'] = uniqid('cq', true);
                unset($q['id']);
                $cloned[] = $q;
            }

            $siblings[$idx]['questions'] = $cloned;
            $copiedTo++;
        }

        if ($parentPath === '') {
            $this->chatButtons = $siblings;
        } else {
            data_set($this->chatButtons, $parentPath, $siblings);
        }

        Notification::make()
            ->title($copiedTo > 0 ? 'Copied questions to '.$copiedTo.' sibling '.($copiedTo === 1 ? 'option' : 'options') : 'No other Ask-Questions options here')
            ->success()
            ->send();
    }

    public function simTapOption(string $path): void
    {
        if ($this->simDone) {
            return;
        }

        $btn = data_get($this->simFlowButtons, $path);

        if (! is_array($btn)) {
            return;
        }

        $title = trim((string) ($btn['title'] ?? 'Option'));
        $this->simMessages[] = ['from' => 'user', 'text' => $title, 'badges' => []];
        $this->simButtons = [];

        $badges = [];
        if (filled($btn['image_name'] ?? null) || ! empty($btn['image_file'])) {
            $badges[] = 'Photo';
        }
        if (filled($btn['video_name'] ?? null) || ! empty($btn['video_file'])) {
            $badges[] = 'Video';
        }
        if (filled($btn['document_name'] ?? null) || ! empty($btn['document_file'])) {
            $badges[] = 'PDF';
        }
        if (filled($btn['location_name'] ?? null) && filled($btn['location_lat'] ?? null)) {
            $badges[] = 'Location: '.$btn['location_name'];
        }

        $action = (string) ($btn['action'] ?? 'questions');

        if ($action === 'menu') {
            $children = is_array($btn['buttons'] ?? null) ? $btn['buttons'] : [];
            $menuMsg = trim((string) ($btn['menu_message'] ?? '')) ?: 'Choose an option:';
            if ($badges !== []) {
                $this->simMessages[] = ['from' => 'bot', 'text' => 'Attachments sent.', 'badges' => $badges];
            }
            $this->simPostMenu($menuMsg, $children, $path.'.buttons');

            return;
        }

        if ($action === 'handoff') {
            $msg = trim((string) ($btn['handoff_message'] ?? '')) ?: 'Please wait. The office will reply in this chat.';
            $this->simMessages[] = ['from' => 'bot', 'text' => $msg, 'badges' => $badges];
            $this->simDone = true;

            return;
        }

        if ($action === 'jump_flow') {
            $target = ! empty($btn['target_form_id'])
                ? WhatsAppInchatForm::query()->with('chatButtons.questions')->find((int) $btn['target_form_id'])
                : null;

            if (! $target) {
                $this->simMessages[] = ['from' => 'bot', 'text' => 'Target flow not found or not selected yet.', 'badges' => $badges];
                $this->simDone = true;

                return;
            }

            $state = app(WhatsAppInchatFormService::class)->chatState($target);
            $this->simMessages[] = ['from' => 'bot', 'text' => 'Jumped to flow: '.$target->name, 'badges' => $badges];
            $this->simFlowButtons = is_array($state['buttons'] ?? null) ? $state['buttons'] : [];
            $this->simFlowName = $target->name;
            $this->simFlowThanks = (string) ($state['thanks_message'] ?? 'Thank you!');
            $this->simFlowFallback = (string) ($state['fallback_message'] ?? 'Please tap an option.');
            $this->simPostMenu((string) ($state['welcome_message'] ?? 'Welcome!'), $this->simFlowButtons, '');

            return;
        }

        $this->simActiveButtonPath = $path;
        $this->simQuestionIndex = 0;

        if ($badges !== []) {
            $this->simMessages[] = ['from' => 'bot', 'text' => 'Attachments sent.', 'badges' => $badges];
        }

        $this->simAskCurrentQuestion();
    }

    public function simTapChoice(string $choice): void
    {
        $this->simInput = $choice;
        $this->simSendText();
    }

    public function simSendText(): void
    {
        $text = trim($this->simInput);
        $this->simInput = '';

        if ($text === '' || $this->simDone) {
            return;
        }

        if ($this->simActiveButtonPath !== null) {
            $this->simMessages[] = ['from' => 'user', 'text' => $text, 'badges' => []];
            $this->simButtons = [];
            $questions = data_get($this->simFlowButtons, $this->simActiveButtonPath.'.questions', []);
            $current = is_array($questions) ? ($questions[$this->simQuestionIndex] ?? null) : null;

            if (is_array($current)) {
                $qType = (string) ($current['field_type'] ?? 'short_text');

                if ($qType === 'mobile') {
                    $digits = preg_replace('/\D+/', '', $text) ?? '';
                    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                        $digits = substr($digits, 2);
                    }
                    if (strlen($digits) !== 10) {
                        $this->simMessages[] = ['from' => 'bot', 'text' => 'Please enter a valid 10-digit mobile number.', 'badges' => ['Validation']];
                        $this->simAskCurrentQuestion();

                        return;
                    }
                } elseif ($qType === 'choices' && filled($current['choices'] ?? null)) {
                    $choices = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $current['choices']) ?: [])));
                    if ($choices !== []) {
                        $matchedChoice = false;
                        foreach ($choices as $cIdx => $choice) {
                            if (mb_strtolower($text) === mb_strtolower($choice) || $text === (string) ($cIdx + 1)) {
                                $matchedChoice = true;
                                break;
                            }
                        }
                        if (! $matchedChoice) {
                            $this->simMessages[] = ['from' => 'bot', 'text' => 'Please choose one of: '.implode(', ', $choices), 'badges' => ['Validation']];
                            $this->simAskCurrentQuestion();

                            return;
                        }
                    }
                }
            }

            if (is_array($current) && is_array($current['condition_rules'] ?? null) && $current['condition_rules'] !== []) {
                $matched = app(WhatsAppChatPathService::class)->matchConditionRule($current['condition_rules'], $text);

                if ($matched !== null) {
                    $ruleBadge = 'Rule matched: '.$matched['operator'].' '.$matched['value'];
                    $reply = trim((string) ($matched['reply_message'] ?? ''));

                    if (($matched['target_type'] ?? 'reply_message') === 'jump_flow' && ! empty($matched['target_form_id'])) {
                        $target = WhatsAppInchatForm::query()->with('chatButtons.questions')->find((int) $matched['target_form_id']);
                        if ($target) {
                            $this->simMessages[] = ['from' => 'bot', 'text' => $reply !== '' ? $reply : ('Jumped to flow: '.$target->name), 'badges' => [$ruleBadge]];
                            $state = app(WhatsAppInchatFormService::class)->chatState($target);
                            $this->simActiveButtonPath = null;
                            $this->simFlowButtons = is_array($state['buttons'] ?? null) ? $state['buttons'] : [];
                            $this->simFlowThanks = (string) ($state['thanks_message'] ?? 'Thank you!');
                            $this->simFlowFallback = (string) ($state['fallback_message'] ?? 'Please tap an option.');
                            $this->simPostMenu((string) ($state['welcome_message'] ?? 'Welcome!'), $this->simFlowButtons, '');

                            return;
                        }
                    }

                    $this->simMessages[] = ['from' => 'bot', 'text' => $reply !== '' ? $reply : $this->simFlowThanks, 'badges' => [$ruleBadge]];
                    $this->simActiveButtonPath = null;
                    $this->simDone = true;

                    return;
                }
            }

            $this->simQuestionIndex++;
            $this->simAskCurrentQuestion();

            return;
        }

        foreach ($this->simButtons as $btn) {
            if (mb_strtolower($btn['title']) === mb_strtolower($text)) {
                $this->simTapOption($btn['path']);

                return;
            }
        }

        $this->simMessages[] = ['from' => 'user', 'text' => $text, 'badges' => []];
        $this->simMessages[] = ['from' => 'bot', 'text' => $this->simFlowFallback, 'badges' => []];
    }

    /**
     * @param  array<int, array<string, mixed>>  $buttons
     */
    protected function simPostMenu(string $body, array $buttons, string $prefix): void
    {
        $opts = [];
        foreach (array_values($buttons) as $idx => $b) {
            if (! is_array($b)) {
                continue;
            }
            $opts[] = [
                'title' => trim((string) ($b['title'] ?? 'Option '.($idx + 1))) ?: 'Option '.($idx + 1),
                'path' => $prefix !== '' ? $prefix.'.'.$idx : (string) $idx,
            ];
        }
        $this->simButtons = $opts;
        $this->simChoices = [];
        $modeBadge = count($opts) >= 4 ? ['Interactive List ('.count($opts).')'] : [];
        $this->simMessages[] = ['from' => 'bot', 'text' => $body, 'badges' => $modeBadge];
    }

    protected function simAskCurrentQuestion(): void
    {
        $questions = data_get($this->simFlowButtons, $this->simActiveButtonPath.'.questions', []);
        $q = is_array($questions) ? ($questions[$this->simQuestionIndex] ?? null) : null;

        if (! is_array($q)) {
            $this->simMessages[] = ['from' => 'bot', 'text' => $this->simFlowThanks, 'badges' => ['Lead Saved']];
            $this->simActiveButtonPath = null;
            $this->simChoices = [];
            $this->simDone = true;

            return;
        }

        $label = trim((string) ($q['label'] ?? 'Question '.($this->simQuestionIndex + 1)));
        $prefix = 'Q'.($this->simQuestionIndex + 1).'/'.count($questions).': ';
        $this->simChoices = [];
        if (($q['field_type'] ?? '') === 'choices' && filled($q['choices'] ?? null)) {
            $this->simChoices = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $q['choices']) ?: [])));
        }
        $this->simMessages[] = ['from' => 'bot', 'text' => $prefix.$label, 'badges' => []];
    }

    /**
     * @return array<string, mixed>
     */
    protected function chatPayload(bool $enabled): array
    {
        return [
            'name' => $this->flowName,
            'trigger_word' => $this->flowWord,
            'trigger_keywords' => $this->flowKeywords,
            'default_stream' => $this->flowStream,
            'assign_to_user_id' => $this->flowAssignUserId,
            'nudge_enabled' => $this->flowNudgeEnabled,
            'nudge_delay_minutes' => $this->flowNudgeMinutes,
            'nudge_message' => $this->flowNudgeMessage,
            'canvas_layout' => $this->canvasLayout,
            'is_welcome_fallback' => $this->flowWelcomeFallback,
            'welcome_message' => $this->chatWelcome,
            'thanks_message' => $this->chatThanks,
            'fallback_message' => $this->chatFallback,
            'buttons' => $this->storedButtonFiles($this->chatButtons),
            'enabled' => $enabled,
        ];
    }

    protected function storeChat(WhatsAppInchatFormService $forms, bool $publish): void
    {
        $existing = $this->editingId
            ? WhatsAppInchatForm::query()->find($this->editingId)
            : null;
        $result = $forms->saveChat($this->chatPayload($existing?->enabled ?? true), $this->editingId, $publish);

        if (($result['status'] ?? '') !== 'success' || ! isset($result['form'])) {
            Notification::make()
                ->title('Could not save')
                ->body((string) ($result['error'] ?? 'Check the chat and try again.'))
                ->danger()
                ->send();

            return;
        }

        $this->editingId = $result['form']->id;
        $this->editingName = $result['form']->name;
        $this->openFlowKey = 'form_'.$result['form']->id;
        $this->fillChat($forms->chatState($result['form']));

        if ($publish) {
            $this->showEditor = false;
            $this->editingChat = false;
        }

        $live = $result['form']->status === 'published';

        Notification::make()
            ->title($publish ? 'Chat is on' : ($live ? 'Chat updated' : 'Chat saved'))
            ->body($live
                ? 'A parent can open it by typing the word.'
                : 'Saved here only. Press Put this on WhatsApp when parents should use it.')
            ->success()
            ->send();
    }

    /**
     * @param  list<mixed>  $buttons
     * @return list<array<string, mixed>>
     */
    protected function storedButtonFiles(array $buttons): array
    {
        $ready = [];

        foreach ($buttons as $button) {
            if (! is_array($button)) {
                continue;
            }

            $button = $this->storeOneButtonFile($button, 'image', ['jpg', 'jpeg', 'png'], 5 * 1024 * 1024);
            $button = $this->storeOneButtonFile($button, 'video', ['mp4'], 16 * 1024 * 1024);
            $button = $this->storeOneButtonFile($button, 'document', ['pdf'], 12 * 1024 * 1024);
            $button['buttons'] = $this->storedButtonFiles(is_array($button['buttons'] ?? null) ? $button['buttons'] : []);
            $ready[] = $button;
        }

        return $ready;
    }

    /**
     * @param  array<string, mixed>  $button
     * @param  list<string>  $extensions
     * @return array<string, mixed>
     */
    protected function storeOneButtonFile(array $button, string $kind, array $extensions, int $maxBytes): array
    {
        $fileKey = $kind.'_file';
        $pathKey = $kind.'_path';
        $nameKey = $kind.'_name';
        $oldPath = $this->safeFlowPath($button[$pathKey] ?? null);
        $upload = $button[$fileKey] ?? null;
        unset($button[$fileKey]);

        if ($upload instanceof TemporaryUploadedFile) {
            $extension = strtolower($upload->getClientOriginalExtension());
            $title = trim((string) ($button['title'] ?? 'This button'));
            $title = $title !== '' ? $title : 'This button';

            if (! in_array($extension, $extensions, true) || (int) $upload->getSize() > $maxBytes) {
                Notification::make()
                    ->title(match ($kind) {
                        'image' => 'Use a JPG or PNG up to 5 MB',
                        'video' => 'Use an MP4 video up to 16 MB',
                        default => 'Use a PDF up to 12 MB',
                    })
                    ->body($title)
                    ->warning()
                    ->send();
            } else {
                $stored = $upload->storeAs('whatsapp-chat-flow', uniqid($kind, true).'.'.$extension, 'local');

                if (is_string($stored) && $stored !== '') {
                    if ($oldPath !== null && $oldPath !== $stored) {
                        $this->deleteFlowFile($oldPath);
                    }

                    $button[$pathKey] = $stored;
                    $button[$nameKey] = mb_substr($upload->getClientOriginalName(), 0, 120);
                    unset($button[$kind.'_clear']);

                    return $button;
                }
            }
        }

        if (! empty($button[$kind.'_clear'])) {
            $this->deleteFlowFile($oldPath);
            $button[$pathKey] = null;
            $button[$nameKey] = null;
        } else {
            $button[$pathKey] = $oldPath;
            $button[$nameKey] = $oldPath !== null ? mb_substr(trim((string) ($button[$nameKey] ?? '')), 0, 120) : null;
        }

        unset($button[$kind.'_clear']);

        return $button;
    }

    protected function safeFlowPath(mixed $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', trim((string) $path)), '/');

        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, 'whatsapp-chat-flow/')) {
            return null;
        }

        return $path;
    }

    protected function deleteFlowFile(?string $path): void
    {
        if ($path !== null && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }
}

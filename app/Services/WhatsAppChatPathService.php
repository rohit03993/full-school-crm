<?php

namespace App\Services;

use App\Enums\CourseStatus;
use App\Enums\CrmPermission;
use App\Enums\Gender;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\RoleName;
use App\Enums\WhatsAppMessageSource;
use App\Enums\WhatsAppSendActor;
use App\Filament\Pages\WhatsAppInboxPage;
use App\Models\Course;
use App\Models\User;
use App\Models\WhatsAppChatButton;
use App\Models\WhatsAppChatQuestion;
use App\Models\WhatsAppChatSession;
use App\Models\WhatsAppInchatForm;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class WhatsAppChatPathService
{
    public function __construct(
        protected MetaWhatsAppService $meta,
        protected MetaWhatsAppMediaService $media,
        protected MetaWhatsAppMessageLogger $logger,
        protected StudentWhatsAppThreadService $thread,
        protected WhatsAppProviderResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array<string, mixed>  $message
     */
    public function handleInbound(string $phone, array $parsed, array $message, ?string $wamid): bool
    {
        try {
            $storedPhone = $this->thread->normalizePhoneForStorage($phone);

            if ($storedPhone === '') {
                return false;
            }

            $buttonId = trim((string) (
                data_get($message, 'interactive.button_reply.id')
                ?: data_get($message, 'interactive.list_reply.id', '')
            ));

            if ($buttonId !== '') {
                return $this->onButton($storedPhone, $buttonId, $wamid);
            }

            if (($parsed['message_type'] ?? '') === 'button') {
                $label = trim((string) data_get($message, 'button.text', ''));

                if ($label === '') {
                    $label = trim((string) ($parsed['body_preview'] ?? ''));
                }

                return $this->onTemplateQuickReply($storedPhone, $label);
            }

            if (($parsed['message_type'] ?? '') !== 'text') {
                return false;
            }

            $text = trim((string) ($parsed['body_preview'] ?? ''));
            $word = app(WhatsAppInchatFormService::class)->normalizeWord($text);
            $session = $this->openSession($storedPhone);

            if ($session && $session->status === 'waiting_answer') {
                $this->acceptAnswer($session, $text, $wamid);

                return true;
            }

            if ($word !== '' && $word !== 'visit' && $this->metaFormUsesWord($word)) {
                return false;
            }

            $chat = $word !== '' ? $this->chatForWord($word) : null;

            if (! $chat && $text !== '') {
                $chat = $this->chatForMessage($text);
            }

            if ($chat) {
                $this->begin($storedPhone, $chat);

                return true;
            }

            if ($session && $session->status === 'waiting_button') {
                $this->sendText($storedPhone, (string) $session->form?->fallback_message, $session->form);

                return true;
            }

            if (! $session) {
                $welcome = $this->welcomeFallbackForPhone($storedPhone);
                if ($welcome) {
                    $this->begin($storedPhone, $welcome);

                    return true;
                }
            }

            return false;
        } catch (\Throwable $exception) {
            Log::error('WhatsApp chat path failed', [
                'phone' => $phone,
                'wamid' => $wamid,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    protected function onButton(string $phone, string $buttonId, ?string $wamid): bool
    {
        if (str_starts_with($buttonId, 'chatbtn:')) {
            $button = WhatsAppChatButton::query()->with(['form', 'questions'])->find((int) substr($buttonId, 8));

            if (! $button || ! $button->form || ! $this->chatIsLive($button->form)) {
                return false;
            }

            $session = $this->openSession($phone) ?? $this->makeSession($phone, $button->form);
            $this->startButton($session, $button, $wamid);

            return true;
        }

        if (! str_starts_with($buttonId, 'chatopt:')) {
            return false;
        }

        $parts = explode(':', $buttonId);
        $questionId = (int) ($parts[1] ?? 0);
        $choiceIndex = (int) ($parts[2] ?? -1);
        $session = $this->openSession($phone);

        if (! $session || $session->status !== 'waiting_answer') {
            return false;
        }

        $question = $this->currentQuestion($session);

        if (! $question || $question->id !== $questionId) {
            return true;
        }

        $choice = $question->choices[$choiceIndex] ?? null;

        if (! filled($choice)) {
            $this->ask($session, $question, 'Please tap one of the options.');

            return true;
        }

        $this->storeAndAdvance($session, $question, (string) $choice, $wamid);

        return true;
    }

    /**
     * A tap on a template quick-reply button. The label is treated like the word the parent typed.
     */
    protected function onTemplateQuickReply(string $phone, string $label): bool
    {
        $word = app(WhatsAppInchatFormService::class)->normalizeWord($label);

        if ($word === '' || $word === '[button]') {
            return false;
        }

        $session = $this->openSession($phone);

        if ($session && $session->status === 'waiting_answer') {
            return true;
        }

        if ($word === 'visit' || $this->metaFormUsesWord($word)) {
            return false;
        }

        $chat = $this->chatForWord($word);

        if (! $chat) {
            return false;
        }

        $this->begin($phone, $chat);

        return true;
    }

    protected function begin(string $phone, WhatsAppInchatForm $form): void
    {
        WhatsAppChatSession::query()
            ->where('phone', $phone)
            ->whereIn('status', ['waiting_button', 'waiting_answer'])
            ->update(['status' => 'done']);

        $form->load('rootButtons');
        $session = $this->makeSession($phone, $form);
        $buttons = [];

        foreach ($form->rootButtons as $button) {
            $buttons[] = [
                'id' => 'chatbtn:'.$button->id,
                'title' => $button->title,
            ];
        }

        $sent = $this->sendButtons($phone, (string) $form->welcome_message, $buttons, $form);

        if (! $sent) {
            $session->delete();
        }
    }

    protected function startButton(WhatsAppChatSession $session, WhatsAppChatButton $button, ?string $wamid): void
    {
        $path = [];

        foreach (is_array($session->answers) ? $session->answers : [] as $row) {
            if (is_array($row) && ($row['saves_as'] ?? '') === 'path') {
                $path[] = $row;
            }
        }

        $path[] = [
            'label' => 'Chose',
            'value' => $button->title,
            'field_type' => 'path',
            'saves_as' => 'path',
        ];

        $session->fill([
            'whatsapp_inchat_form_id' => $button->whatsapp_inchat_form_id,
            'whatsapp_chat_button_id' => $button->id,
            'question_index' => 0,
            'answers' => $path,
        ]);

        $this->sendButtonFiles($session->phone, $button);

        if ($button->action === 'jump_flow') {
            $target = $button->targetForm;

            if (! $target) {
                $normalizedTitle = app(WhatsAppInchatFormService::class)->normalizeWord((string) $button->title);
                if ($normalizedTitle !== '') {
                    $target = WhatsAppInchatForm::query()
                        ->where('kind', 'chat')
                        ->where('enabled', true)
                        ->where('status', 'published')
                        ->where('trigger_word', $normalizedTitle)
                        ->first();
                }
            }

            if ($target && $target->id !== $button->whatsapp_inchat_form_id && $this->chatIsLive($target)) {
                $this->begin($session->phone, $target);

                return;
            }

            $session->status = 'handoff';
            $session->save();
            $this->tellOffice($session);
            $this->sendText($session->phone, 'Please wait. The office will reply in this chat.', $button->form);

            return;
        }

        if ($button->action === 'handoff') {
            $session->status = 'handoff';
            $session->save();
            $this->tellOffice($session);
            $this->sendText($session->phone, (string) $button->handoff_message, $button->form);

            return;
        }

        if ($button->action === 'menu') {
            $button->load('children');
            $session->status = 'waiting_button';
            $session->save();
            $next = [];

            foreach ($button->children as $child) {
                $next[] = [
                    'id' => 'chatbtn:'.$child->id,
                    'title' => $child->title,
                ];
            }

            $message = trim((string) $button->menu_message);
            $this->sendButtons(
                $session->phone,
                $message !== '' ? $message : 'Choose one.',
                $next,
                $button->form,
            );

            return;
        }

        $button->load('questions');

        if ($button->questions->isEmpty()) {
            $session->status = 'done';
            $session->save();
            $this->finish($session, $wamid);

            return;
        }

        $session->status = 'waiting_answer';
        $session->save();
        $this->ask($session, $button->questions->first());
    }

    protected function acceptAnswer(WhatsAppChatSession $session, string $text, ?string $wamid): void
    {
        $question = $this->currentQuestion($session);

        if (! $question) {
            $session->update(['status' => 'done']);
            $this->sendText($session->phone, 'Please type the word again.', $session->form);

            return;
        }

        $checked = $this->checkedAnswer($question, $text);

        if ($checked['ok'] !== true) {
            $this->ask($session, $question, (string) $checked['error']);

            return;
        }

        $this->storeAndAdvance($session, $question, (string) $checked['value'], $wamid);
    }

    protected function storeAndAdvance(WhatsAppChatSession $session, WhatsAppChatQuestion $question, string $value, ?string $wamid): void
    {
        $answers = is_array($session->answers) ? $session->answers : [];
        $answers[] = [
            'label' => $question->label,
            'value' => $value,
            'field_type' => $question->field_type,
            'saves_as' => (string) ($question->saves_as ?: 'reply'),
        ];
        $session->answers = $answers;
        $session->question_index = $session->question_index + 1;

        if (is_array($question->condition_rules) && $question->condition_rules !== []) {
            $matched = $this->matchConditionRule($question->condition_rules, $value);

            if ($matched !== null) {
                $session->status = 'done';
                $session->save();
                $this->finish($session, $wamid, false);

                $replyMsg = trim((string) ($matched['reply_message'] ?? ''));

                if (($matched['target_type'] ?? 'reply_message') === 'jump_flow' && ! empty($matched['target_form_id'])) {
                    $targetForm = WhatsAppInchatForm::query()->find((int) $matched['target_form_id']);

                    if ($targetForm && $this->chatIsLive($targetForm)) {
                        if ($replyMsg !== '') {
                            $this->sendText($session->phone, $replyMsg, $session->form);
                        }

                        $this->begin($session->phone, $targetForm);

                        return;
                    }
                }

                $this->sendText(
                    $session->phone,
                    $replyMsg !== '' ? $replyMsg : (string) ($session->form?->thanks_message ?? ''),
                    $session->form,
                );

                return;
            }
        }

        $next = $this->currentQuestion($session);

        if ($next) {
            $session->save();
            $this->ask($session, $next);

            return;
        }

        $session->status = 'done';
        $session->save();
        $this->finish($session, $wamid);
    }

    protected function finish(WhatsAppChatSession $session, ?string $wamid, bool $sendThankYou = true): void
    {
        $session->load(['form', 'button']);
        $form = $session->form;

        if (! $form) {
            return;
        }

        $lines = [];
        $sawPath = false;
        $childName = '';
        $fatherName = '';
        $dateOfBirth = null;
        $gender = null;
        $courseId = null;

        foreach (is_array($session->answers) ? $session->answers : [] as $answer) {
            if (! is_array($answer)) {
                continue;
            }

            $savesAs = (string) ($answer['saves_as'] ?? 'reply');
            $value = trim((string) ($answer['value'] ?? ''));

            if ($savesAs === 'path') {
                $sawPath = true;

                if ($value !== '') {
                    $lines[] = 'Chose: '.$value;
                }

                continue;
            }

            $lines[] = ($answer['label'] ?? 'Answer').': '.($answer['value'] ?? '');

            if ($value === '') {
                continue;
            }

            if ($savesAs === 'child_name' || ($childName === '' && $savesAs === 'reply' && ($answer['field_type'] ?? '') === 'short_text')) {
                $childName = $value;
            }

            if ($savesAs === 'father_name') {
                $fatherName = $value;
            }

            if ($savesAs === 'date_of_birth') {
                $dateOfBirth = $value;
            }

            if ($savesAs === 'gender') {
                $gender = match (mb_strtolower($value)) {
                    'male', 'boy', 'm' => Gender::Male->value,
                    'female', 'girl', 'f' => Gender::Female->value,
                    default => Gender::Other->value,
                };
            }

            if ($savesAs === 'course' || ($answer['field_type'] ?? '') === 'course_list') {
                $courseId = Course::query()->where('status', CourseStatus::Active->value)->whereRaw('LOWER(name) = ?', [mb_strtolower($value)])->value('id');
                $courseId = $courseId ? (int) $courseId : null;
            }
        }

        if (! $sawPath) {
            array_unshift($lines, 'Button: '.($session->button?->title ?? ''));
        }

        app(WhatsAppInchatFormService::class)->recordChatLead(
            $session->phone,
            $form,
            $form->name."\n".implode("\n", $lines),
            $childName,
            $courseId,
            $wamid,
            $fatherName,
            $dateOfBirth,
            $gender,
        );

        if ($sendThankYou) {
            $this->sendText($session->phone, (string) $form->thanks_message, $form);
        }
    }

    /**
     * Evaluate value-based conditional rules against an answer and return the first matching rule.
     *
     * @param  array<int, mixed>  $rules
     * @return array<string, mixed>|null
     */
    public function matchConditionRule(array $rules, string $value): ?array
    {
        $trimmed = trim($value);
        $lower = mb_strtolower($trimmed);
        $numericAnswer = is_numeric(str_replace(['%', ','], '', $trimmed))
            ? (float) str_replace(['%', ','], '', $trimmed)
            : null;

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $op = (string) ($rule['operator'] ?? '');
            $targetRaw = trim((string) ($rule['value'] ?? ''));

            if ($op === '' || $targetRaw === '') {
                continue;
            }

            $targetLower = mb_strtolower($targetRaw);
            $targetNum = is_numeric(str_replace(['%', ','], '', $targetRaw))
                ? (float) str_replace(['%', ','], '', $targetRaw)
                : null;

            $matched = match ($op) {
                'gte' => $numericAnswer !== null && $targetNum !== null && $numericAnswer >= $targetNum,
                'lte' => $numericAnswer !== null && $targetNum !== null && $numericAnswer <= $targetNum,
                'gt' => $numericAnswer !== null && $targetNum !== null && $numericAnswer > $targetNum,
                'lt' => $numericAnswer !== null && $targetNum !== null && $numericAnswer < $targetNum,
                'eq' => ($numericAnswer !== null && $targetNum !== null)
                    ? abs($numericAnswer - $targetNum) < 0.0001
                    : $lower === $targetLower,
                'contains' => str_contains($lower, $targetLower),
                'not_contains' => ! str_contains($lower, $targetLower),
                default => false,
            };

            if ($matched) {
                return $rule;
            }
        }

        return null;
    }

    protected function ask(WhatsAppChatSession $session, WhatsAppChatQuestion $question, ?string $error = null): void
    {
        $body = trim(($error ? $error."\n" : '').$question->label);

        if ($question->field_type === 'choices') {
            $choices = array_values(array_filter(
                array_map(fn (mixed $c): string => trim((string) $c), $question->choices ?? []),
                fn (string $c): bool => $c !== '',
            ));

            $items = [];
            foreach ($choices as $index => $choice) {
                $items[] = [
                    'id' => 'chatopt:'.$question->id.':'.$index,
                    'title' => $choice,
                ];
            }

            if (count($items) > 3) {
                $this->sendList($session->phone, $body, 'Choose option', $items, $session->form);
            } else {
                $this->sendButtons($session->phone, $body, $items, $session->form);
            }

            return;
        }

        if ($question->field_type === 'course_list') {
            $names = Course::query()
                ->where('status', CourseStatus::Active->value)
                ->orderBy('name')
                ->limit(10)
                ->pluck('name')
                ->all();
            $body .= $names === [] ? '' : "\n".implode("\n", $names);
        }

        if ($question->field_type === 'mobile') {
            $body .= "\nSend a 10 digit mobile number.";
        }

        if ($question->field_type === 'date') {
            $body .= "\nSend the date as 15-08-2012.";
        }

        $this->sendText($session->phone, $body, $session->form);
    }

    /**
     * @return array{ok: bool, value?: string, error?: string}
     */
    protected function checkedAnswer(WhatsAppChatQuestion $question, string $text): array
    {
        $value = trim($text);

        if ($question->is_required && $value === '') {
            return ['ok' => false, 'error' => 'Please answer this question.'];
        }

        if ($value === '') {
            return ['ok' => true, 'value' => ''];
        }

        if ($question->field_type === 'mobile') {
            $digits = preg_replace('/\D+/', '', $value) ?? '';

            if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                $digits = substr($digits, 2);
            }

            if (strlen($digits) !== 10) {
                return ['ok' => false, 'error' => 'Please send a 10 digit mobile number.'];
            }

            return ['ok' => true, 'value' => $digits];
        }

        if ($question->field_type === 'choices') {
            foreach ($question->choices ?? [] as $choice) {
                if (mb_strtolower((string) $choice) === mb_strtolower($value)) {
                    return ['ok' => true, 'value' => (string) $choice];
                }
            }

            return ['ok' => false, 'error' => 'Please tap one of the options.'];
        }

        if ($question->field_type === 'date') {
            $date = $this->parsedDate($value);

            if ($date === null) {
                return ['ok' => false, 'error' => 'Please send a real date, like 15-08-2012.'];
            }

            return ['ok' => true, 'value' => $date];
        }

        if ($question->field_type === 'course_list') {
            $name = Course::query()
                ->where('status', CourseStatus::Active->value)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($value)])
                ->value('name');

            if (! filled($name)) {
                return ['ok' => false, 'error' => 'Please reply with a course name from the list.'];
            }

            return ['ok' => true, 'value' => (string) $name];
        }

        return ['ok' => true, 'value' => mb_substr($value, 0, 500)];
    }

    protected function parsedDate(string $value): ?string
    {
        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'd.m.Y', 'd-m-y', 'd/m/y'] as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $value);
            $errors = \DateTime::getLastErrors();

            if (! $date || (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))) {
                continue;
            }

            if ($date > new \DateTime('today') || $date < new \DateTime('1950-01-01')) {
                return null;
            }

            return $date->format('Y-m-d');
        }

        return null;
    }

    protected function tellOffice(WhatsAppChatSession $session): void
    {
        try {
            $staff = User::query()
                ->where('is_active', true)
                ->role(RoleName::SuperAdmin->value)
                ->get();

            try {
                $inboxStaff = User::query()
                    ->where('is_active', true)
                    ->permission(CrmPermission::WhatsappInbox->value)
                    ->get();
                $staff = $staff->merge($inboxStaff)->unique('id');
            } catch (\Throwable) {
                // The inbox permission row may not exist yet.
            }

            if ($staff->isEmpty()) {
                return;
            }

            $formName = $session->form?->name ?: 'A WhatsApp chat';
            $notification = Notification::make()
                ->title('A parent is waiting for the office')
                ->body($formName.'. Open the WhatsApp inbox and reply in that chat.');

            try {
                $notification->actions([
                    Action::make('openInbox')
                        ->label('Open inbox')
                        ->url(WhatsAppInboxPage::getUrl()),
                ]);
            } catch (\Throwable) {
                // The page address is optional. The bell still shows.
            }

            $notification->sendToDatabase($staff);
        } catch (\Throwable $exception) {
            Log::warning('WhatsApp office notice was not saved', [
                'phone' => $session->phone,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    protected function currentQuestion(WhatsAppChatSession $session): ?WhatsAppChatQuestion
    {
        $button = $session->button;

        if (! $button) {
            return null;
        }

        $button->load('questions');

        return $button->questions->values()->get($session->question_index);
    }

    protected function openSession(string $phone): ?WhatsAppChatSession
    {
        $session = WhatsAppChatSession::query()
            ->with(['form', 'button.questions'])
            ->where('phone', $phone)
            ->whereIn('status', ['waiting_button', 'waiting_answer'])
            ->latest('id')
            ->first();

        if ($session && $session->updated_at && $session->updated_at->lt(now()->subHours(24))) {
            $session->update(['status' => 'done']);

            return null;
        }

        return $session;
    }

    protected function makeSession(string $phone, WhatsAppInchatForm $form): WhatsAppChatSession
    {
        return WhatsAppChatSession::query()->create([
            'phone' => $phone,
            'whatsapp_inchat_form_id' => $form->id,
            'status' => 'waiting_button',
            'question_index' => 0,
            'answers' => [],
        ]);
    }

    protected function chatForWord(string $word): ?WhatsAppInchatForm
    {
        $form = WhatsAppInchatForm::query()
            ->where('kind', 'chat')
            ->where('enabled', true)
            ->where('status', 'published')
            ->where('trigger_word', $word)
            ->first();

        return $form && $this->chatIsLive($form) ? $form : null;
    }

    protected function chatForMessage(string $text): ?WhatsAppInchatForm
    {
        $needleText = ' '.mb_strtolower(preg_replace('/\s+/', ' ', trim($text)) ?? '').' ';

        if (trim($needleText) === '') {
            return null;
        }

        $candidates = WhatsAppInchatForm::query()
            ->where('kind', 'chat')
            ->where('enabled', true)
            ->where('status', 'published')
            ->whereNotNull('trigger_keywords')
            ->where('trigger_keywords', '!=', '')
            ->orderBy('id')
            ->get();

        foreach ($candidates as $form) {
            $keywords = array_filter(array_map(
                fn (string $kw): string => mb_strtolower(trim($kw)),
                explode(',', (string) $form->trigger_keywords),
            ));

            foreach ($keywords as $keyword) {
                if ($keyword === '') {
                    continue;
                }

                $pattern = '/(?<![a-z0-9])'.preg_quote($keyword, '/').'(?![a-z0-9])/iu';

                if (preg_match($pattern, $needleText) === 1) {
                    return $form;
                }
            }
        }

        return null;
    }

    protected function welcomeFallbackForPhone(string $phone): ?WhatsAppInchatForm
    {
        $form = WhatsAppInchatForm::query()
            ->where('kind', 'chat')
            ->where('enabled', true)
            ->where('status', 'published')
            ->where('is_welcome_fallback', true)
            ->first();

        if (! $form) {
            return null;
        }

        $recentSession = WhatsAppChatSession::query()
            ->where('phone', $phone)
            ->where('updated_at', '>=', now()->subHours(24))
            ->exists();

        return $recentSession ? null : $form;
    }

    protected function chatIsLive(WhatsAppInchatForm $form): bool
    {
        return $form->isChat() && $form->enabled && $form->status === 'published';
    }

    protected function metaFormUsesWord(string $word): bool
    {
        return WhatsAppInchatForm::query()
            ->where('enabled', true)
            ->where('status', 'published')
            ->whereNotNull('flow_id')
            ->where('trigger_word', $word)
            ->exists();
    }

    /**
     * @param  list<array{id: string, title: string}>  $buttons
     */
    protected function sendButtons(string $phone, string $body, array $buttons, ?WhatsAppInchatForm $form): bool
    {
        if (! $this->canSend($phone)) {
            return false;
        }

        if (count($buttons) > 3) {
            return $this->sendList($phone, $body, 'Choose an option', array_slice($buttons, 0, 10), $form);
        }

        $result = $this->meta->sendReplyButtons($phone, $body, $buttons);

        if (($result['status'] ?? '') !== 'success') {
            Log::warning('WhatsApp chat buttons were not sent', [
                'phone' => $phone,
                'error' => $result['error'] ?? null,
            ]);

            return false;
        }

        $this->logOutbound($phone, $result['message_id'] ?? null, $body, $form);

        return true;
    }

    /**
     * @param  list<array{id: string, title: string}>  $rows
     */
    protected function sendList(string $phone, string $body, string $buttonLabel, array $rows, ?WhatsAppInchatForm $form): bool
    {
        if (! $this->canSend($phone)) {
            return false;
        }

        $result = $this->meta->sendInteractiveList($phone, $body, $buttonLabel, $rows);

        if (($result['status'] ?? '') !== 'success') {
            Log::warning('WhatsApp chat list was not sent', [
                'phone' => $phone,
                'error' => $result['error'] ?? null,
            ]);

            return false;
        }

        $this->logOutbound($phone, $result['message_id'] ?? null, $body, $form);

        return true;
    }

    protected function sendText(string $phone, string $body, ?WhatsAppInchatForm $form): bool
    {
        $body = trim($body);

        if ($body === '' || ! $this->canSend($phone)) {
            return false;
        }

        $result = $this->meta->sendText($phone, $body);

        if (($result['status'] ?? '') !== 'success') {
            Log::warning('WhatsApp chat text was not sent', [
                'phone' => $phone,
                'error' => $result['error'] ?? null,
            ]);

            return false;
        }

        $this->logOutbound($phone, $result['message_id'] ?? null, $body, $form);

        return true;
    }

    protected function sendButtonFiles(string $phone, WhatsAppChatButton $button): void
    {
        $this->sendStoredChatFile($phone, $button->image_path, $button->image_name, 'image', $button->form);
        $this->sendStoredChatFile($phone, $button->video_path, $button->video_name, 'video', $button->form);
        $this->sendStoredChatFile($phone, $button->document_path, $button->document_name, 'document', $button->form);
        $this->sendButtonLocation($phone, $button);
    }

    protected function sendButtonLocation(string $phone, WhatsAppChatButton $button): void
    {
        if ($button->location_lat === null || $button->location_lng === null || ! $this->canSend($phone)) {
            return;
        }

        $result = $this->meta->sendLocation(
            $phone,
            (float) $button->location_lat,
            (float) $button->location_lng,
            $button->location_name,
            $button->location_address,
        );

        if (($result['status'] ?? '') !== 'success') {
            Log::warning('WhatsApp chat location was not sent', [
                'phone' => $phone,
                'error' => $result['error'] ?? null,
            ]);

            return;
        }

        $this->logOutbound($phone, $result['message_id'] ?? null, 'Location: '.($button->location_name ?: $button->location_lat.','.$button->location_lng), $button->form);
    }

    protected function sendStoredChatFile(string $phone, ?string $path, ?string $name, string $kind, ?WhatsAppInchatForm $form): void
    {
        $path = ltrim(str_replace('\\', '/', trim((string) $path)), '/');

        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, 'whatsapp-chat-flow/')) {
            return;
        }

        if (! $this->canSend($phone) || ! Storage::disk('local')->exists($path)) {
            return;
        }

        $absolute = Storage::disk('local')->path($path);
        $filename = trim((string) $name) !== '' ? trim((string) $name) : basename($absolute);
        $mime = $kind === 'image' ? 'image/jpeg' : 'application/pdf';

        if (str_ends_with(strtolower($filename), '.png')) {
            $mime = 'image/png';
        }

        $upload = $this->media->uploadOutboundFile(new UploadedFile($absolute, $filename, $mime, null, true));

        if (($upload['status'] ?? '') !== 'success' || ($upload['message_type'] ?? '') !== $kind || blank($upload['media_id'] ?? null)) {
            Log::warning('WhatsApp chat file was not sent', [
                'phone' => $phone,
                'path' => $path,
                'error' => $upload['error'] ?? null,
            ]);

            return;
        }

        $result = $this->meta->sendMedia(
            $phone,
            $kind,
            (string) $upload['media_id'],
            null,
            $kind === 'document' ? $filename : null,
        );

        if (($result['status'] ?? '') !== 'success') {
            Log::warning('WhatsApp chat file was not sent', [
                'phone' => $phone,
                'path' => $path,
                'error' => $result['error'] ?? null,
            ]);

            return;
        }

        $this->logOutbound($phone, $result['message_id'] ?? null, $filename, $form);
    }

    protected function canSend(string $phone): bool
    {
        return $this->resolver->isMetaActive() && $this->thread->sessionOpenForPhone($phone);
    }

    public function sendDropOffNudges(): int
    {
        $sessions = WhatsAppChatSession::query()
            ->with('form')
            ->whereIn('status', ['waiting_button', 'waiting_answer'])
            ->whereNull('nudged_at')
            ->whereHas('form', function ($query): void {
                $query->where('kind', 'chat')
                    ->where('enabled', true)
                    ->where('status', 'published')
                    ->where('nudge_enabled', true);
            })
            ->limit(100)
            ->get();

        $sentCount = 0;

        foreach ($sessions as $session) {
            $form = $session->form;
            if (! $form) {
                continue;
            }

            $delay = max(5, (int) ($form->nudge_delay_minutes ?: 30));
            if ($session->updated_at === null || $session->updated_at->gt(now()->subMinutes($delay))) {
                continue;
            }

            try {
                if (! $this->canSend((string) $session->phone)) {
                    $session->forceFill(['nudged_at' => now()])->save();

                    continue;
                }

                $message = trim((string) ($form->nudge_message ?? ''));
                if ($message === '') {
                    $message = 'Hi! Still looking for details? Tap an option above or reply to continue.';
                }

                if ($this->sendText((string) $session->phone, $message, $form)) {
                    $sentCount++;
                }

                $session->forceFill(['nudged_at' => now()])->save();
            } catch (\Throwable $exception) {
                Log::warning('WhatsApp flow nudge failed', [
                    'session_id' => $session->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $sentCount;
    }

    protected function logOutbound(string $phone, ?string $wamid, string $body, ?WhatsAppInchatForm $form): void
    {
        $this->logger->recordOutboundText(
            $phone,
            $wamid,
            $body,
            MetaWhatsAppMessageStatus::Sent,
            $form ? 'chat:'.$form->id : 'WhatsApp chat',
            null,
            null,
            [
                'message_source' => WhatsAppMessageSource::Automation->value,
                'send_actor' => WhatsAppSendActor::Automatic->value,
            ],
        );
    }
}

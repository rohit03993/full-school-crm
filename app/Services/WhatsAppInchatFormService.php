<?php

namespace App\Services;

use App\Enums\CampusVisitPurpose;
use App\Enums\Gender;
use App\Enums\LeadSource;
use App\Enums\LicenseFeature;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\VisitStatus;
use App\Enums\WhatsAppInchatAudience;
use App\Enums\WhatsAppInchatFieldType;
use App\Enums\WhatsAppMessageSource;
use App\Enums\WhatsAppSendActor;
use App\Models\Course;
use App\Models\Enquiry;
use App\Models\MetaWhatsAppMessage;
use App\Models\Student;
use App\Models\User;
use App\Models\Visit;
use App\Models\WhatsAppChatButton;
use App\Models\WhatsAppChatQuestion;
use App\Models\WhatsAppInchatForm;
use App\Models\WhatsAppInchatFormField;
use App\Support\CrmCacheInvalidator;
use App\Support\DefaultCourse;
use App\Support\FeatureGate;
use App\Support\MetaWhatsAppInboundMessageParser;
use App\Support\WhatsAppCampusVisitFlowJson;
use App\Support\WhatsAppInchatFlowJson;
use App\Support\WhatsAppInboxBodyPreview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class WhatsAppInchatFormService
{
    public function __construct(
        protected WhatsAppFlowService $flows,
        protected MetaWhatsAppService $meta,
        protected MetaWhatsAppMessageLogger $logger,
        protected StudentWhatsAppThreadService $thread,
        protected WhatsAppProviderResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $state
     * @return array{status: string, form?: WhatsAppInchatForm, error?: string}
     */
    public function save(array $state, ?int $formId = null): array
    {
        $name = trim((string) ($state['name'] ?? ''));
        $audience = WhatsAppInchatAudience::tryFrom((string) ($state['audience'] ?? ''));
        $word = $this->normalizeWord((string) ($state['trigger_word'] ?? ''));
        $button = trim((string) ($state['button_label'] ?? ''));
        $button = $button !== '' ? mb_substr($button, 0, 20) : 'Open form';
        $fields = is_array($state['fields'] ?? null) ? $state['fields'] : [];

        if ($name === '') {
            return ['status' => 'failed', 'error' => 'Type a name for the form.'];
        }

        if ($audience === null) {
            return ['status' => 'failed', 'error' => 'Choose who this form is for.'];
        }

        if ($word === '' || ! preg_match('/^[a-z0-9][a-z0-9 _,-]{0,79}$/', $word)) {
            return ['status' => 'failed', 'error' => 'Enter a trigger word or phrase using letters, numbers, and spaces.'];
        }

        if ($word === 'visit') {
            return ['status' => 'failed', 'error' => 'The word visit is already used by the campus visit form.'];
        }

        if ($fields === []) {
            return ['status' => 'failed', 'error' => 'Add at least one question.'];
        }

        if (count($fields) > 8) {
            return ['status' => 'failed', 'error' => 'A form can have up to 8 questions.'];
        }

        $duplicate = WhatsAppInchatForm::query()
            ->where('audience', $audience->value)
            ->where('trigger_word', $word)
            ->when($formId, fn ($query) => $query->where('id', '!=', $formId))
            ->exists();

        if ($duplicate) {
            return ['status' => 'failed', 'error' => 'This word is already used for that group.'];
        }

        $prepared = $this->prepareFields($fields);

        if ($prepared === []) {
            return ['status' => 'failed', 'error' => 'Add at least one question with a label.'];
        }

        $form = DB::transaction(function () use ($formId, $name, $audience, $word, $button, $state, $prepared): WhatsAppInchatForm {
            $form = $formId ? WhatsAppInchatForm::query()->find($formId) : null;

            if (! $form) {
                $form = new WhatsAppInchatForm;
            }

            $wasPublished = $form->exists && $form->status === 'published';

            $form->fill([
                'name' => mb_substr($name, 0, 80),
                'audience' => $audience,
                'trigger_word' => $word,
                'button_label' => $button,
                'enabled' => ! empty($state['enabled']),
                'needs_republish' => $wasPublished,
            ]);
            $form->save();

            $keep = [];

            foreach ($prepared as $index => $row) {
                $field = null;

                if (filled($row['id'])) {
                    $field = $form->fields()->whereKey((int) $row['id'])->first();
                }

                if (! $field) {
                    $field = new WhatsAppInchatFormField([
                        'whatsapp_inchat_form_id' => $form->id,
                    ]);
                }

                $field->fill([
                    'sort' => $index,
                    'field_type' => $row['field_type'],
                    'label' => $row['label'],
                    'is_required' => $row['is_required'],
                    'choices' => $row['choices'],
                    'show_when' => $row['show_when'],
                ]);
                $field->save();
                $keep[] = $field->id;
            }

            $form->fields()->whereNotIn('id', $keep)->delete();

            return $form->fresh(['fields']);
        });

        return ['status' => 'success', 'form' => $form];
    }

    /**
     * Remove a flow only when nobody has finished it. The trigger word is then free.
     *
     * @return array{status: string, word?: string, error?: string}
     */
    public function clearRepliesAndSessions(WhatsAppInchatForm $form): int
    {
        $deleted = app(WhatsAppFlowReplyList::class)->deleteForFlow($form->name);
        \App\Models\WhatsAppChatSession::query()
            ->where('whatsapp_inchat_form_id', $form->id)
            ->delete();

        return $deleted;
    }

    public function deleteIfUnused(WhatsAppInchatForm $form): array
    {
        if (app(WhatsAppFlowReplyList::class)->count($form->name) > 0) {
            return ['status' => 'failed', 'error' => 'This flow has replies. Turn it off instead. The replies stay.'];
        }

        $word = $form->trigger_word;
        $form->delete();

        return ['status' => 'success', 'word' => $word];
    }

    /**
     * @return array{status: string, error?: string, flow_id?: string}
     */
    public function publish(WhatsAppInchatForm $form): array
    {
        $form->load('fields');

        if ($form->fields->isEmpty()) {
            return ['status' => 'failed', 'error' => 'Add at least one question before publishing.'];
        }

        if (blank($form->flow_token)) {
            $form->forceFill(['flow_token' => 'form_'.$form->id])->save();
        }

        $result = $this->flows->publishNamedFlow(
            'inchat_'.$form->id,
            WhatsAppInchatFlowJson::encoded($form),
            $form->flow_id,
        );

        if (($result['status'] ?? '') !== 'success') {
            return $result;
        }

        $form->update([
            'flow_id' => $result['flow_id'],
            'status' => 'published',
            'needs_republish' => false,
            'published_at' => now(),
        ]);

        return ['status' => 'success', 'flow_id' => (string) $result['flow_id']];
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array<string, mixed>  $message
     */
    public function handleInbound(string $phone, array $parsed, array $message, ?string $wamid, ?MetaWhatsAppMessage $record = null): void
    {
        try {
            $response = MetaWhatsAppInboundMessageParser::flowResponse($message);

            if ($response !== null) {
                $this->saveFinishedForm($phone, $response, $wamid, $record);

                return;
            }

            if (app(WhatsAppChatPathService::class)->handleInbound($phone, $parsed, $message, $wamid)) {
                return;
            }

            if (! in_array((string) ($parsed['message_type'] ?? ''), ['text', 'button'], true)) {
                return;
            }

            $word = $this->normalizeWord((string) ($parsed['body_preview'] ?? ''));

            if ($word === '' || $word === 'visit') {
                return;
            }

            $form = $this->formForWord($phone, $word);

            if (! $form) {
                return;
            }

            $student = $this->studentForPhone($phone);
            $this->sendForm($form, $phone, null, $student?->id, WhatsAppMessageSource::Automation);
        } catch (\Throwable $exception) {
            Log::error('WhatsApp in-chat form failed', [
                'phone' => $phone,
                'wamid' => $wamid,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{status: string, error?: string, message_id?: string}
     */
    public function sendForm(
        WhatsAppInchatForm $form,
        string $phone,
        ?User $sender = null,
        ?int $studentId = null,
        WhatsAppMessageSource $source = WhatsAppMessageSource::Inbox,
    ): array {
        if (! $this->resolver->isMetaActive()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not enabled. Open Connection & Setup and turn on WhatsApp.'];
        }

        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            return ['status' => 'failed', 'error' => 'WhatsApp module is not enabled.'];
        }

        if (! $form->enabled || $form->status !== 'published' || blank($form->flow_id)) {
            return ['status' => 'failed', 'error' => 'This form is not published yet.'];
        }

        $phone = $this->thread->normalizePhoneForStorage($phone);

        if ($phone === '') {
            return ['status' => 'failed', 'error' => 'No mobile number for this chat.'];
        }

        if (! $this->thread->sessionOpenForPhone($phone, $studentId)) {
            return [
                'status' => 'failed',
                'error' => 'The 24-hour reply window is closed. Ask them to message you first.',
            ];
        }

        $result = $this->flows->sendInteractiveFlow(
            $phone,
            (string) $form->flow_id,
            (string) $form->flow_token,
            WhatsAppInchatFlowJson::SCREEN_ID,
            $form->name,
            'Tap the button, answer the questions, then tap Finish.',
            $form->button_label,
        );

        if (($result['status'] ?? '') === 'success') {
            $this->logger->recordOutboundText(
                $phone,
                $result['message_id'] ?? null,
                $form->name,
                MetaWhatsAppMessageStatus::Sent,
                'In-chat form',
                is_array($result['response'] ?? null) ? $result['response'] : null,
                $studentId,
                [
                    'message_source' => $source->value,
                    'sent_by_user_id' => $sender?->id,
                    'send_actor' => $sender ? WhatsAppSendActor::Staff->value : WhatsAppSendActor::Automatic->value,
                ],
            );
        }

        return $result;
    }

    /**
     * @return array<int|string, string>
     */
    public function optionsForChat(?Student $student): array
    {
        $audiences = [WhatsAppInchatAudience::Anyone->value];

        if ($student && $student->activeEnrollment()->exists()) {
            $audiences[] = WhatsAppInchatAudience::ExistingStudent->value;
        } elseif ($student && $student->enquiries()->exists()) {
            $audiences[] = WhatsAppInchatAudience::VisitingLead->value;
            $audiences[] = WhatsAppInchatAudience::EducationLead->value;
        } else {
            $audiences[] = WhatsAppInchatAudience::EducationLead->value;
        }

        return WhatsAppInchatForm::query()
            ->where('enabled', true)
            ->where('status', 'published')
            ->whereNotNull('flow_id')
            ->whereIn('audience', $audiences)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (WhatsAppInchatForm $form): array => [
                $form->id => $form->name.' ('.$form->trigger_word.')',
            ])
            ->all();
    }

    public function formForChat(?Student $student, int $formId): ?WhatsAppInchatForm
    {
        if (! array_key_exists($formId, $this->optionsForChat($student))) {
            return null;
        }

        return WhatsAppInchatForm::query()->find($formId);
    }

    /**
     * @return list<array{id: int, name: string, audience: string, trigger_word: string, state: string, enabled: bool}>
     */
    public function listRows(): array
    {
        return WhatsAppInchatForm::query()
            ->orderBy('name')
            ->get()
            ->map(fn (WhatsAppInchatForm $form): array => [
                'id' => $form->id,
                'name' => $form->name,
                'audience' => $form->audience->label(),
                'trigger_word' => $form->trigger_word,
                'state' => $form->enabled ? $form->stateLabel() : 'Off',
                'enabled' => $form->enabled,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function formState(WhatsAppInchatForm $form): array
    {
        $form->load('fields');

        return [
            'name' => $form->name,
            'audience' => $form->audience->value,
            'trigger_word' => $form->trigger_word,
            'button_label' => $form->button_label,
            'enabled' => $form->enabled,
            'fields' => $form->fields->map(fn (WhatsAppInchatFormField $field): array => [
                'id' => $field->id,
                'field_type' => $field->field_type->value,
                'label' => $field->label,
                'is_required' => $field->is_required,
                'choices' => implode("\n", $field->choices ?? []),
                'show_when' => (string) ($field->show_when ?? ''),
            ])->all(),
        ];
    }

    public function normalizeWord(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', mb_strtolower(trim($text))) ?? '';

        return trim($text, " \t\n\r\0\x0B.!?");
    }

    protected function formForWord(string $phone, string $word): ?WhatsAppInchatForm
    {
        $student = $this->studentForPhone($phone);
        $audience = WhatsAppInchatAudience::Anyone;

        if ($student && $student->activeEnrollment()->exists()) {
            $audience = WhatsAppInchatAudience::ExistingStudent;
        } elseif ($student && Enquiry::query()->where('student_id', $student->id)->exists()) {
            $audience = WhatsAppInchatAudience::VisitingLead;
        }

        if ($audience !== WhatsAppInchatAudience::ExistingStudent) {
            $educationLead = $this->publishedForm($word, WhatsAppInchatAudience::EducationLead);

            if ($educationLead) {
                return $educationLead;
            }
        }

        $specific = $this->publishedForm($word, $audience);

        if ($specific || $audience === WhatsAppInchatAudience::Anyone) {
            return $specific;
        }

        return $this->publishedForm($word, WhatsAppInchatAudience::Anyone);
    }

    protected function publishedForm(string $word, WhatsAppInchatAudience $audience): ?WhatsAppInchatForm
    {
        return WhatsAppInchatForm::query()
            ->where('enabled', true)
            ->where('status', 'published')
            ->whereNotNull('flow_id')
            ->where('trigger_word', $word)
            ->where('audience', $audience->value)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function saveFinishedForm(string $phone, array $response, ?string $wamid, ?MetaWhatsAppMessage $record): void
    {
        $token = trim((string) ($response['flow_token'] ?? ''));

        if ($token === '' || $token === WhatsAppCampusVisitFlowJson::FLOW_TOKEN) {
            return;
        }

        $form = WhatsAppInchatForm::query()->where('flow_token', $token)->first();

        if (! $form) {
            return;
        }

        $form->load('fields');
        $summary = $this->summary($form, $response);
        $student = $this->studentForPhone($phone);

        if ($record) {
            $record->update([
                'body_preview' => WhatsAppInboxBodyPreview::clip($summary),
            ]);
        }

        if ($form->audience === WhatsAppInchatAudience::EducationLead) {
            $this->recordEducationLead($phone, $form, $response, $summary, $wamid);
        }

        if (filled($wamid) && MetaWhatsAppMessage::query()->where('status_detail', 'inchat:'.$wamid)->exists()) {
            return;
        }

        $this->sendConfirmation($phone, $student, $form, $wamid);
    }

    protected function sendConfirmation(string $phone, ?Student $student, WhatsAppInchatForm $form, ?string $wamid): void
    {
        if (! $this->resolver->isMetaActive()) {
            return;
        }

        $text = 'Thank you. We have received your '.$form->name.'.';
        $result = $this->meta->sendText($phone, $text);

        if (($result['status'] ?? '') !== 'success') {
            Log::warning('WhatsApp in-chat form confirmation failed', [
                'phone' => $phone,
                'error' => $result['error'] ?? null,
            ]);

            return;
        }

        $this->logger->recordOutboundText(
            $phone,
            $result['message_id'] ?? null,
            $text,
            MetaWhatsAppMessageStatus::Sent,
            filled($wamid) ? 'inchat:'.$wamid : 'In-chat form reply',
            is_array($result['response'] ?? null) ? $result['response'] : null,
            $student?->id,
            [
                'message_source' => WhatsAppMessageSource::Automation->value,
                'send_actor' => WhatsAppSendActor::Automatic->value,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function summary(WhatsAppInchatForm $form, array $response): string
    {
        $lines = [$form->name];

        foreach ($form->fields as $field) {
            $value = $this->displayAnswer($field, $response[$field->answerKey()] ?? '');
            $lines[] = $field->label.': '.($value !== '' ? $value : '—');
        }

        return implode("\n", $lines);
    }

    protected function displayAnswer(WhatsAppInchatFormField $field, mixed $raw): string
    {
        if (is_array($raw)) {
            $raw = implode(', ', array_filter(array_map(
                fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '',
                $raw,
            ), fn (string $item): bool => $item !== ''));
        }

        $value = is_scalar($raw) ? trim((string) $raw) : '';

        if ($value === '') {
            return '';
        }

        if ($field->field_type === WhatsAppInchatFieldType::CourseList) {
            if ($value === 'general') {
                return 'General';
            }

            if (ctype_digit($value)) {
                $name = Course::query()->whereKey((int) $value)->value('name');

                return filled($name) ? (string) $name : $value;
            }
        }

        if ($field->field_type === WhatsAppInchatFieldType::Choices && str_starts_with($value, 'c') && ctype_digit(substr($value, 1))) {
            $index = (int) substr($value, 1);
            $choice = $field->choices[$index] ?? null;

            if (filled($choice)) {
                return (string) $choice;
            }
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function recordEducationLead(string $phone, WhatsAppInchatForm $form, array $response, string $summary, ?string $wamid): void
    {
        $marker = filled($wamid) ? 'whatsapp_lead:'.$wamid : null;

        if ($marker && Visit::query()->where('remarks', $marker)->exists()) {
            return;
        }

        $student = $this->studentForPhone($phone);

        if ($student && $student->activeEnrollment()->exists()) {
            return;
        }

        $enquiry = $student
            ? Enquiry::query()->where('student_id', $student->id)->latest('id')->first()
            : null;

        if ($enquiry && $student) {
            $this->addLeadAnswers($student, $enquiry, $summary, $marker);

            return;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $tenDigit = strlen($digits) === 12 && str_starts_with($digits, '91')
            ? substr($digits, 2)
            : $digits;

        try {
            app(EnquiryService::class)->create([
                'name' => $this->childName($form, $response),
                'father_name' => 'Not given',
                'date_of_birth' => '2000-01-01',
                'gender' => Gender::Other->value,
                'mobile' => $tenDigit,
                'course_id' => $this->courseIdFromAnswers($form, $response),
                'discussion_summary' => $summary."\nDate of birth was not collected on WhatsApp. Please update the student.",
                'remarks' => $marker,
                'visit_status' => VisitStatus::FollowUpRequired->value,
            ], null, LeadSource::WhatsApp);
        } catch (ValidationException $exception) {
            Log::warning('WhatsApp education lead was not saved', [
                'phone' => $phone,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function recordChatLead(string $phone, WhatsAppInchatForm $form, string $summary, string $childName, ?int $courseId, ?string $wamid, ?string $fatherName = null, ?string $dateOfBirth = null, ?string $gender = null): void
    {
        $marker = filled($wamid) ? 'whatsapp_lead:'.$wamid : 'whatsapp_lead:'.substr(sha1($phone.'|'.$summary), 0, 24);

        if (Visit::query()->where('remarks', $marker)->exists()) {
            return;
        }

        $student = $this->studentForPhone($phone);
        $enquiry = $student
            ? Enquiry::query()->where('student_id', $student->id)->latest('id')->first()
            : null;

        if ($student && ($enquiry || $student->activeEnrollment()->exists())) {
            $this->addLeadAnswers($student, $enquiry, $summary, $marker);
            $this->applyFlowLeadDefaults($enquiry, $form);

            return;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $tenDigit = strlen($digits) === 12 && str_starts_with($digits, '91')
            ? substr($digits, 2)
            : $digits;
        $name = trim($childName) !== '' ? mb_substr(trim($childName), 0, 120) : 'WhatsApp lead';
        $father = trim((string) $fatherName);
        $father = $father !== '' ? mb_substr($father, 0, 120) : 'Not given';
        $bornOn = filled($dateOfBirth) ? (string) $dateOfBirth : '2000-01-01';
        $genderValue = in_array($gender, [Gender::Male->value, Gender::Female->value, Gender::Other->value], true)
            ? (string) $gender
            : Gender::Other->value;
        $gaps = [];

        if ($father === 'Not given') {
            $gaps[] = 'Father name was not collected on WhatsApp.';
        }

        if ($bornOn === '2000-01-01') {
            $gaps[] = 'Date of birth was not collected on WhatsApp.';
        }

        $gapNote = $gaps === [] ? '' : "\n".implode(' ', $gaps).' Please update the student.';

        try {
            $created = app(EnquiryService::class)->create([
                'name' => $name,
                'father_name' => $father,
                'date_of_birth' => $bornOn,
                'gender' => $genderValue,
                'mobile' => $tenDigit,
                'course_id' => $courseId ?: DefaultCourse::undecided()->id,
                'discussion_summary' => $summary.$gapNote,
                'remarks' => $marker,
                'visit_status' => VisitStatus::FollowUpRequired->value,
            ], null, LeadSource::WhatsApp);

            $createdEnquiry = $created instanceof Enquiry
                ? $created
                : ($created instanceof Visit ? $created->enquiry : null);

            if (! $createdEnquiry && $tenDigit !== '') {
                $createdStudent = $this->studentForPhone($phone);
                $createdEnquiry = $createdStudent
                    ? Enquiry::query()->where('student_id', $createdStudent->id)->latest('id')->first()
                    : null;
            }

            $this->applyFlowLeadDefaults($createdEnquiry, $form);
        } catch (ValidationException $exception) {
            $student = $this->studentForPhone($phone);

            if ($student) {
                $enquiry = Enquiry::query()->where('student_id', $student->id)->latest('id')->first();
                $this->addLeadAnswers($student, $enquiry, $summary, $marker);
                $this->applyFlowLeadDefaults($enquiry, $form);

                return;
            }

            Log::warning('WhatsApp chat lead was not saved', [
                'phone' => $phone,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    protected function applyFlowLeadDefaults(?Enquiry $enquiry, WhatsAppInchatForm $form): void
    {
        if (! $enquiry) {
            return;
        }

        $updates = [];

        if (filled($form->default_stream)) {
            $meta = is_array($enquiry->leadsquared_meta) ? $enquiry->leadsquared_meta : [];
            if (blank($meta['stream'] ?? null)) {
                $meta['stream'] = trim((string) $form->default_stream);
                $updates['leadsquared_meta'] = $meta;
            }
        }

        if (filled($form->assign_to_user_id) && blank($enquiry->meeting_with_user_id)) {
            $updates['meeting_with_user_id'] = (int) $form->assign_to_user_id;
            $updates['calling_assigned_at'] = now();
        }

        if ($updates !== []) {
            $enquiry->forceFill($updates)->save();
        }
    }

    protected function addLeadAnswers(Student $student, ?Enquiry $enquiry, string $summary, ?string $marker): void
    {
        Visit::query()->create([
            'student_id' => $student->id,
            'enquiry_id' => $enquiry?->id,
            'visit_date' => now()->toDateString(),
            'discussion_summary' => $summary,
            'remarks' => $marker,
            'status' => VisitStatus::FollowUpRequired,
            'campus_purpose' => CampusVisitPurpose::General,
        ]);

        if (! $enquiry) {
            CrmCacheInvalidator::afterVisitOrFollowUpChange();

            return;
        }

        $enquiry->update([
            'latest_visit_status' => VisitStatus::FollowUpRequired,
        ]);

        CrmCacheInvalidator::afterVisitOrFollowUpChange($enquiry->meeting_with_user_id);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function childName(WhatsAppInchatForm $form, array $response): string
    {
        foreach ($form->fields as $field) {
            if ($field->field_type !== WhatsAppInchatFieldType::ShortText) {
                continue;
            }

            $value = $this->displayAnswer($field, $response[$field->answerKey()] ?? '');

            if ($value !== '') {
                return mb_substr($value, 0, 120);
            }
        }

        return 'WhatsApp lead';
    }

    /**
     * @param  array<string, mixed>  $response
     */
    protected function courseIdFromAnswers(WhatsAppInchatForm $form, array $response): int
    {
        foreach ($form->fields as $field) {
            if ($field->field_type !== WhatsAppInchatFieldType::CourseList) {
                continue;
            }

            $value = trim((string) ($response[$field->answerKey()] ?? ''));

            if (ctype_digit($value) && Course::query()->whereKey((int) $value)->exists()) {
                return (int) $value;
            }
        }

        return DefaultCourse::undecided()->id;
    }

    protected function studentForPhone(string $phone): ?Student
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        $tenDigit = strlen($digits) === 12 && str_starts_with($digits, '91')
            ? substr($digits, 2)
            : $digits;
        $withCode = strlen($tenDigit) === 10 ? '91'.$tenDigit : $digits;

        return Student::query()
            ->where(function ($query) use ($tenDigit, $withCode): void {
                $query->where('mobile', $tenDigit)
                    ->orWhere('mobile', $withCode)
                    ->orWhere('alternate_mobile', $tenDigit)
                    ->orWhere('alternate_mobile', $withCode);
            })
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array{id: ?int, field_type: WhatsAppInchatFieldType, label: string, is_required: bool, choices: ?list<string>, show_when: ?string}>
     */
    /**
     * @param  array<string, mixed>  $state
     * @return array{status: string, form?: WhatsAppInchatForm, error?: string}
     */
    public function saveChat(array $state, ?int $formId = null, bool $publish = false): array
    {
        $name = trim((string) ($state['name'] ?? ''));
        $word = $this->normalizeWord((string) ($state['trigger_word'] ?? ''));
        $welcome = trim((string) ($state['welcome_message'] ?? ''));
        $thanks = trim((string) ($state['thanks_message'] ?? ''));
        $fallback = trim((string) ($state['fallback_message'] ?? ''));
        $buttons = is_array($state['buttons'] ?? null) ? $state['buttons'] : [];

        if ($name === '') {
            return ['status' => 'failed', 'error' => 'Type a name for the chat.'];
        }

        if ($word === '' || ! preg_match('/^[a-z0-9][a-z0-9 _,-]{0,79}$/', $word)) {
            return ['status' => 'failed', 'error' => 'Enter a trigger word or phrase using letters, numbers, and spaces.'];
        }

        if ($word === 'visit') {
            return ['status' => 'failed', 'error' => 'The word visit is already used by the campus visit form.'];
        }

        if ($welcome === '') {
            return ['status' => 'failed', 'error' => 'Type the first message the parent sees.'];
        }

        if ($thanks === '') {
            return ['status' => 'failed', 'error' => 'Type the thank-you message.'];
        }

        if ($fallback === '') {
            return ['status' => 'failed', 'error' => 'Type the message for a reply that is not a button.'];
        }

        $preparedButtons = $this->prepareChatButtons($buttons);

        if (($preparedButtons['error'] ?? '') !== '') {
            return ['status' => 'failed', 'error' => (string) $preparedButtons['error']];
        }

        $prepared = $preparedButtons['buttons'];

        if ($prepared === []) {
            return ['status' => 'failed', 'error' => 'Add at least one button.'];
        }

        $existing = $formId ? WhatsAppInchatForm::query()->find($formId) : null;

        if ($existing && ! $existing->isChat()) {
            return ['status' => 'failed', 'error' => 'This flow is a question form. Open a chat to change these buttons.'];
        }

        $duplicate = WhatsAppInchatForm::query()
            ->where('trigger_word', $word)
            ->when($formId, fn ($query) => $query->where('id', '!=', $formId))
            ->exists();

        if ($duplicate) {
            return ['status' => 'failed', 'error' => 'This word is already used.'];
        }

        $form = DB::transaction(function () use ($existing, $name, $word, $welcome, $thanks, $fallback, $prepared, $publish, $state): WhatsAppInchatForm {
            $form = $existing ?? new WhatsAppInchatForm;
            $wasPublished = $form->exists && $form->status === 'published';

            $form->fill([
                'name' => mb_substr($name, 0, 80),
                'kind' => 'chat',
                'audience' => WhatsAppInchatAudience::EducationLead,
                'trigger_word' => $word,
                'trigger_keywords' => filled($state['trigger_keywords'] ?? null) ? trim((string) $state['trigger_keywords']) : null,
                'button_label' => 'Open',
                'welcome_message' => mb_substr($welcome, 0, 500),
                'thanks_message' => mb_substr($thanks, 0, 300),
                'fallback_message' => mb_substr($fallback, 0, 300),
                'default_stream' => filled($state['default_stream'] ?? null) ? trim((string) $state['default_stream']) : null,
                'assign_to_user_id' => filled($state['assign_to_user_id'] ?? null) ? (int) $state['assign_to_user_id'] : null,
                'nudge_enabled' => ! empty($state['nudge_enabled']),
                'nudge_delay_minutes' => max(5, min(1440, (int) ($state['nudge_delay_minutes'] ?? 30))),
                'nudge_message' => filled($state['nudge_message'] ?? null) ? mb_substr(trim((string) $state['nudge_message']), 0, 300) : null,
                'canvas_layout' => is_array($state['canvas_layout'] ?? null) ? $state['canvas_layout'] : $form->canvas_layout,
                'is_welcome_fallback' => ! empty($state['is_welcome_fallback']),
                'enabled' => array_key_exists('enabled', $state) ? ! empty($state['enabled']) : ($form->exists ? $form->enabled : true),
                'status' => $publish || $wasPublished ? 'published' : 'draft',
                'needs_republish' => false,
                'published_at' => $publish || $wasPublished ? ($form->published_at ?? now()) : null,
            ]);
            $form->save();

            if ($form->is_welcome_fallback) {
                WhatsAppInchatForm::query()
                    ->where('id', '!=', $form->id)
                    ->where('is_welcome_fallback', true)
                    ->update(['is_welcome_fallback' => false]);
            }
            WhatsAppChatButton::query()
                ->where('whatsapp_inchat_form_id', $form->id)
                ->update(['parent_id' => null]);
            $form->chatButtons()->delete();
            $this->storeChatButtons($form, $prepared, null);

            return $form->fresh(['chatButtons.questions']);
        });

        return ['status' => 'success', 'form' => $form];
    }

    /**
     * @return array<string, mixed>
     */
    public function chatState(WhatsAppInchatForm $form): array
    {
        $form->load('chatButtons.questions');
        $grouped = $form->chatButtons->groupBy(
            fn (WhatsAppChatButton $button): int => (int) ($button->parent_id ?? 0),
        );
        $map = function (int $parentId) use (&$map, $grouped): array {
            return $grouped->get($parentId, collect())->map(function (WhatsAppChatButton $button) use ($map): array {
                return [
                    'id' => $button->id,
                    'title' => $button->title,
                    'action' => $button->action,
                    'target_form_id' => $button->target_form_id ? (int) $button->target_form_id : null,
                    'handoff_message' => (string) $button->handoff_message,
                    'menu_message' => (string) $button->menu_message,
                    'image_path' => (string) $button->image_path,
                    'image_name' => (string) $button->image_name,
                    'document_path' => (string) $button->document_path,
                    'document_name' => (string) $button->document_name,
                    'video_path' => (string) $button->video_path,
                    'video_name' => (string) $button->video_name,
                    'location_name' => (string) ($button->location_name ?? ''),
                    'location_address' => (string) ($button->location_address ?? ''),
                    'location_lat' => $button->location_lat !== null ? (string) $button->location_lat : '',
                    'location_lng' => $button->location_lng !== null ? (string) $button->location_lng : '',
                    'questions' => $button->questions->map(fn (WhatsAppChatQuestion $question): array => [
                        'id' => $question->id,
                        'label' => $question->label,
                        'field_type' => $question->field_type,
                        'saves_as' => (string) ($question->saves_as ?: 'reply'),
                        'is_required' => $question->is_required,
                        'choices' => implode("\n", $question->choices ?? []),
                        'condition_rules' => array_values(is_array($question->condition_rules) ? $question->condition_rules : []),
                    ])->all(),
                    'buttons' => $map((int) $button->id),
                ];
            })->all();
        };

        return [
            'name' => $form->name,
            'trigger_word' => $form->trigger_word,
            'trigger_keywords' => (string) ($form->trigger_keywords ?? ''),
            'welcome_message' => (string) $form->welcome_message,
            'thanks_message' => (string) $form->thanks_message,
            'fallback_message' => (string) $form->fallback_message,
            'default_stream' => (string) ($form->default_stream ?? ''),
            'assign_to_user_id' => $form->assign_to_user_id ? (int) $form->assign_to_user_id : null,
            'nudge_enabled' => (bool) $form->nudge_enabled,
            'nudge_delay_minutes' => (int) ($form->nudge_delay_minutes ?: 30),
            'nudge_message' => (string) ($form->nudge_message ?? ''),
            'canvas_layout' => is_array($form->canvas_layout) ? $form->canvas_layout : [],
            'is_welcome_fallback' => (bool) $form->is_welcome_fallback,
            'buttons' => $map(0),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $buttons
     */
    protected function storeChatButtons(WhatsAppInchatForm $form, array $buttons, ?int $parentId): void
    {
        foreach ($buttons as $index => $button) {
            $saved = $form->chatButtons()->create([
                'parent_id' => $parentId,
                'sort' => $index,
                'title' => $button['title'],
                'action' => $button['action'],
                'target_form_id' => $button['target_form_id'] ?? null,
                'handoff_message' => $button['handoff_message'],
                'menu_message' => $button['menu_message'],
                'image_path' => $button['image_path'],
                'image_name' => $button['image_name'],
                'document_path' => $button['document_path'],
                'document_name' => $button['document_name'],
                'video_path' => $button['video_path'],
                'video_name' => $button['video_name'],
                'location_name' => $button['location_name'],
                'location_address' => $button['location_address'],
                'location_lat' => $button['location_lat'],
                'location_lng' => $button['location_lng'],
            ]);

            foreach ($button['questions'] as $questionIndex => $question) {
                $saved->questions()->create([
                    'sort' => $questionIndex,
                    'field_type' => $question['field_type'],
                    'label' => $question['label'],
                    'saves_as' => $question['saves_as'],
                    'is_required' => $question['is_required'],
                    'choices' => $question['choices'],
                    'condition_rules' => $question['condition_rules'] !== [] ? $question['condition_rules'] : null,
                ]);
            }

            $this->storeChatButtons($form, $button['buttons'], (int) $saved->id);
        }
    }

    /**
     * @param  list<mixed>  $buttons
     * @return array{buttons: list<array{title: string, action: string, handoff_message: ?string, questions: list<array{field_type: string, label: string, saves_as: string, is_required: bool, choices: ?array}>}>, error: string}
     */
    protected function prepareChatButtons(array $buttons, int $depth = 1): array
    {
        $prepared = [];
        $titles = [];
        $leadNames = [
            'child_name' => "the child's name",
            'father_name' => "the father's name",
            'date_of_birth' => 'the date of birth',
            'gender' => 'the gender',
            'course' => 'the course',
        ];
        $allowedSaves = [
            'short_text' => ['reply', 'child_name', 'father_name'],
            'date' => ['reply', 'date_of_birth'],
            'course_list' => ['reply', 'course'],
            'choices' => ['reply', 'gender'],
            'note' => ['reply'],
            'mobile' => ['reply'],
        ];

        if ($depth > 5) {
            return ['buttons' => [], 'error' => 'A chain can be 5 buttons deep.'];
        }

        foreach ($buttons as $button) {
            if (! is_array($button) || count($prepared) >= 10) {
                continue;
            }

            $title = mb_substr(trim((string) ($button['title'] ?? '')), 0, 20);
            $action = (string) ($button['action'] ?? 'questions');

            if (! in_array($action, ['handoff', 'questions', 'menu', 'jump_flow'], true)) {
                $action = 'questions';
            }

            if ($title === '' || isset($titles[mb_strtolower($title)])) {
                continue;
            }

            $titles[mb_strtolower($title)] = true;
            $questions = [];
            $children = [];
            $usedLeadFields = [];
            $menuMessage = null;

            if ($action === 'menu') {
                if ($depth >= 5) {
                    return [
                        'buttons' => [],
                        'error' => 'The '.$title.' button is the last step. It can ask a question or tell the office.',
                    ];
                }

                $next = $this->prepareChatButtons(
                    is_array($button['buttons'] ?? null) ? $button['buttons'] : [],
                    $depth + 1,
                );

                if (($next['error'] ?? '') !== '') {
                    return $next;
                }

                if ($next['buttons'] === []) {
                    return [
                        'buttons' => [],
                        'error' => 'Add the next buttons under '.$title.'.',
                    ];
                }

                $children = $next['buttons'];
                $typed = trim((string) ($button['menu_message'] ?? ''));
                $menuMessage = mb_substr($typed !== '' ? $typed : 'Choose one.', 0, 500);
            } elseif ($action === 'questions') {
                foreach (is_array($button['questions'] ?? null) ? $button['questions'] : [] as $question) {
                    if (! is_array($question) || count($questions) >= 20) {
                        continue;
                    }

                    $type = (string) ($question['field_type'] ?? 'short_text');

                    if (! isset($allowedSaves[$type])) {
                        $type = 'short_text';
                    }

                    $label = mb_substr(trim((string) ($question['label'] ?? '')), 0, 80);

                    if ($label === '') {
                        continue;
                    }

                    $savesAs = (string) ($question['saves_as'] ?? 'reply');

                    if (! in_array($savesAs, $allowedSaves[$type], true)) {
                        $savesAs = 'reply';
                    }

                    if ($savesAs !== 'reply' && isset($usedLeadFields[$savesAs])) {
                        return [
                            'buttons' => [],
                            'error' => 'The '.$title.' button uses '.$leadNames[$savesAs].' on more than one question.',
                        ];
                    }

                    if ($savesAs !== 'reply') {
                        $usedLeadFields[$savesAs] = true;
                    }

                    $choices = null;

                    if ($type === 'choices') {
                        $choices = collect(preg_split('/\r\n|\r|\n/', (string) ($question['choices'] ?? '')) ?: [])
                            ->map(fn (string $choice): string => mb_substr(trim($choice), 0, 20))
                            ->filter(fn (string $choice): bool => $choice !== '')
                            ->unique()
                            ->values()
                            ->take(3)
                            ->all();

                        if ($choices === [] && $savesAs === 'gender') {
                            $choices = ['Male', 'Female', 'Other'];
                        }

                        if ($choices === []) {
                            continue;
                        }
                    }

                    $conditionRules = [];
                    $allowedOps = ['gte', 'lte', 'gt', 'lt', 'eq', 'contains', 'not_contains'];

                    foreach (is_array($question['condition_rules'] ?? null) ? $question['condition_rules'] : [] as $rule) {
                        if (! is_array($rule)) {
                            continue;
                        }

                        $op = (string) ($rule['operator'] ?? '');
                        $val = trim((string) ($rule['value'] ?? ''));

                        if (! in_array($op, $allowedOps, true) || $val === '') {
                            continue;
                        }

                        $targetType = in_array((string) ($rule['target_type'] ?? 'reply_message'), ['reply_message', 'jump_flow'], true)
                            ? (string) $rule['target_type']
                            : 'reply_message';
                        $replyMsg = mb_substr(trim((string) ($rule['reply_message'] ?? '')), 0, 500);
                        $targetFormId = ! empty($rule['target_form_id']) ? (int) $rule['target_form_id'] : null;

                        if ($targetType === 'reply_message' && $replyMsg === '') {
                            continue;
                        }

                        if ($targetType === 'jump_flow' && ! $targetFormId) {
                            continue;
                        }

                        $conditionRules[] = [
                            'operator' => $op,
                            'value' => mb_substr($val, 0, 100),
                            'target_type' => $targetType,
                            'reply_message' => $replyMsg,
                            'target_form_id' => $targetFormId,
                        ];
                    }

                    $questions[] = [
                        'field_type' => $type,
                        'label' => $label,
                        'saves_as' => $savesAs,
                        'is_required' => $savesAs !== 'reply' || ! empty($question['is_required']),
                        'choices' => $choices,
                        'condition_rules' => $conditionRules,
                    ];
                }
            }

            $handoff = trim((string) ($button['handoff_message'] ?? ''));
            $targetFormId = null;

            if ($action === 'jump_flow') {
                $rawTarget = $button['target_form_id'] ?? null;
                $targetFormId = is_numeric($rawTarget) && (int) $rawTarget > 0 ? (int) $rawTarget : null;

                if ($targetFormId === null) {
                    $normalizedTitle = $this->normalizeWord($title);
                    if ($normalizedTitle !== '') {
                        $matchedId = WhatsAppInchatForm::query()
                            ->where('kind', 'chat')
                            ->where('trigger_word', $normalizedTitle)
                            ->value('id');
                        $targetFormId = $matchedId ? (int) $matchedId : null;
                    }
                }
            }

            $prepared[] = [
                'title' => $title,
                'action' => $action,
                'target_form_id' => $targetFormId,
                'handoff_message' => $action === 'handoff'
                    ? mb_substr($handoff !== '' ? $handoff : 'Please wait. The office will reply in this chat.', 0, 300)
                    : null,
                'menu_message' => $menuMessage,
                'image_path' => $imagePath = $this->keptChatFile($button['image_path'] ?? null),
                'image_name' => $imagePath ? $this->keptChatFileName($button['image_name'] ?? null) : null,
                'document_path' => $documentPath = $this->keptChatFile($button['document_path'] ?? null),
                'document_name' => $documentPath ? $this->keptChatFileName($button['document_name'] ?? null) : null,
                'video_path' => $videoPath = $this->keptChatFile($button['video_path'] ?? null),
                'video_name' => $videoPath ? $this->keptChatFileName($button['video_name'] ?? null) : null,
                'location_name' => filled($button['location_name'] ?? null) ? mb_substr(trim((string) $button['location_name']), 0, 120) : null,
                'location_address' => filled($button['location_address'] ?? null) ? mb_substr(trim((string) $button['location_address']), 0, 255) : null,
                'location_lat' => is_numeric($button['location_lat'] ?? null) ? (float) $button['location_lat'] : null,
                'location_lng' => is_numeric($button['location_lng'] ?? null) ? (float) $button['location_lng'] : null,
                'questions' => $questions,
                'buttons' => $children,
            ];
        }

        return ['buttons' => $prepared, 'error' => ''];
    }

    protected function keptChatFile(mixed $path): ?string
    {
        $path = ltrim(str_replace('\\', '/', trim((string) $path)), '/');

        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, 'whatsapp-chat-flow/')) {
            return null;
        }

        return $path;
    }

    protected function keptChatFileName(mixed $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : mb_substr($name, 0, 120);
    }

    protected function prepareFields(array $fields): array
    {
        $prepared = [];

        foreach ($fields as $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = WhatsAppInchatFieldType::tryFrom((string) ($row['field_type'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));

            if ($type === null || $label === '') {
                continue;
            }

            $choices = null;

            if ($type === WhatsAppInchatFieldType::Choices) {
                $choices = collect(preg_split('/\r\n|\r|\n/', (string) ($row['choices'] ?? '')) ?: [])
                    ->map(fn (string $choice): string => mb_substr(trim($choice), 0, 30))
                    ->filter(fn (string $choice): bool => $choice !== '')
                    ->unique()
                    ->values()
                    ->take(20)
                    ->all();

                if ($choices === []) {
                    continue;
                }
            }

            $showWhen = trim((string) ($row['show_when'] ?? ''));
            if (! preg_match('/^.+\|c\d+$/', $showWhen) || str_starts_with($showWhen, $label.'|')) {
                $showWhen = '';
            }

            $prepared[] = [
                'id' => filled($row['id'] ?? null) ? (int) $row['id'] : null,
                'field_type' => $type,
                'label' => mb_substr($label, 0, 80),
                'is_required' => ! empty($row['is_required']),
                'choices' => $choices,
                'show_when' => $showWhen !== '' ? mb_substr($showWhen, 0, 160) : null,
            ];
        }

        return $prepared;
    }
}

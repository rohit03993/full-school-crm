<?php

namespace App\Filament\Concerns;

use App\Enums\LicenseFeature;
use App\Enums\WhatsAppMessageSource;
use App\Models\Student;
use App\Services\MetaWhatsAppInboxService;
use App\Services\WhatsAppCampusVisitFlowService;
use App\Services\WhatsAppInchatFormService;
use App\Services\MetaWhatsAppMediaService;
use App\Support\StudentWhatsAppTemplateComposer;
use App\Services\StudentWhatsAppThreadService;
use App\Services\WhatsAppCampaignService;
use App\Services\WhatsAppProviderResolver;
use App\Services\WhatsAppTemplateCatalog;
use App\Support\FeatureGate;
use App\Support\StudentWhatsAppThreadItem;
use App\Support\WhatsAppSendUi;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

trait InteractsWithStudentWhatsAppInbox
{
    public bool $messagesTabLoaded = false;

    /** @var list<array<string, mixed>> */
    public array $messageThread = [];

    public string $metaReplyText = '';

    /** @var array{wamid: string, sender: string, body: string}|null */
    public ?array $replyingToMessage = null;

    public ?string $sendInchatFormId = null;

    public ?TemporaryUploadedFile $metaReplyAttachment = null;

    public bool $showMetaReplyAttachment = false;

    public bool $metaSessionOpen = false;

    public bool $metaRoutingActive = false;

    public string $whatsappProviderLabel = '';

    public ?int $sendWhatsAppTemplateId = null;

    public ?TemporaryUploadedFile $sendWhatsAppHeaderFile = null;

    public ?string $sendWhatsAppTemplateHeaderFormat = null;

    /** @var list<string|null> */
    public array $sendWhatsAppTemplateParams = [];

    /** @var list<array<string, mixed>> */
    public array $sendWhatsAppTemplateFields = [];

    public int $sendWhatsAppTemplateParamCount = 0;

    public ?string $sendWhatsAppTemplatePreview = null;

    public ?string $sendWhatsAppSelectedTemplateName = null;

    abstract protected function whatsAppMessageStudent(): ?Student;

    protected function whatsAppInboxPhone(): ?string
    {
        return null;
    }

    public function setReplyToMessage(string $wamid, string $sender, string $body): void
    {
        $wamid = trim($wamid);

        if ($wamid === '') {
            return;
        }

        $this->replyingToMessage = [
            'wamid' => $wamid,
            'sender' => trim($sender) !== '' ? trim($sender) : 'Message',
            'body' => \Illuminate\Support\Str::limit(trim($body), 140),
        ];
    }

    public function clearReplyToMessage(): void
    {
        $this->replyingToMessage = null;
    }

    protected function initializeWhatsAppInboxState(): void
    {
        $this->messageThread = [];
        $this->replyingToMessage = null;
    }

    public function updatedMetaReplyText(): void
    {
        $this->afterWhatsAppComposerChanged();
    }

    public function updatedSendWhatsAppTemplateId(): void
    {
        $this->refreshWhatsAppTemplateComposer();
        $this->afterWhatsAppComposerChanged();
    }

    protected function afterWhatsAppComposerChanged(): void
    {
    }

    public function updatedSendWhatsAppTemplateParams($value, $key = null): void
    {
        $this->refreshWhatsAppTemplatePreview();
    }

    protected function refreshWhatsAppTemplateComposer(): void
    {
        $student = $this->whatsAppMessageStudent();

        $this->sendWhatsAppTemplateFields = [];
        $this->sendWhatsAppTemplateParams = [];
        $this->sendWhatsAppTemplateParamCount = 0;
        $this->sendWhatsAppTemplatePreview = null;
        $this->sendWhatsAppSelectedTemplateName = null;
        $this->sendWhatsAppHeaderFile = null;
        $this->sendWhatsAppTemplateHeaderFormat = null;

        if (! $this->sendWhatsAppTemplateId || ! $student) {
            return;
        }

        $template = app(WhatsAppTemplateCatalog::class)->findSelectableTemplate(
            (int) $this->sendWhatsAppTemplateId,
            \App\Enums\WhatsAppTemplateAudience::forStudent($student),
        );

        if (! $template) {
            return;
        }

        $this->sendWhatsAppTemplateHeaderFormat = app(WhatsAppTemplateCatalog::class)->headerFormatForName((string) $template->name);

        $compose = app(StudentWhatsAppTemplateComposer::class)->compose(
            $template,
            $student,
            Auth::user(),
        );

        $this->sendWhatsAppTemplateFields = $compose['fields'];
        $this->sendWhatsAppTemplateParams = $compose['defaults'];
        $this->sendWhatsAppTemplateParamCount = $compose['param_count'];
        $this->sendWhatsAppTemplatePreview = $compose['preview_body'];
        $this->sendWhatsAppSelectedTemplateName = $compose['template_name'];
    }

    public function selectQuickPickTemplate(int $templateId): void
    {
        $this->sendWhatsAppTemplateId = $templateId;
        $this->updatedSendWhatsAppTemplateId();
    }

    public function clearWhatsAppTemplate(): void
    {
        $this->sendWhatsAppTemplateId = null;
        $this->refreshWhatsAppTemplateComposer();
        $this->afterWhatsAppComposerChanged();
    }

    protected function refreshWhatsAppTemplatePreview(): void
    {
        if (! $this->sendWhatsAppTemplateId) {
            $this->sendWhatsAppTemplatePreview = null;

            return;
        }

        $student = $this->whatsAppMessageStudent();
        $template = app(WhatsAppTemplateCatalog::class)->findSelectableTemplate(
            (int) $this->sendWhatsAppTemplateId,
            $student ? \App\Enums\WhatsAppTemplateAudience::forStudent($student) : null,
        );

        if (! $template) {
            return;
        }

        $this->sendWhatsAppTemplatePreview = app(StudentWhatsAppTemplateComposer::class)->preview(
            $template,
            $this->sendWhatsAppTemplateParams,
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function whatsAppMessagesViewData(): array
    {
        try {
            $student = $this->whatsAppMessageStudent();
            $catalog = app(WhatsAppTemplateCatalog::class);

            return [
                'record' => $student,
                'chatPhone' => $this->whatsAppInboxPhone() ?: $student?->mobile,
                'compactInbox' => $this->whatsAppInboxCompactLayout(),
                'messagesTabLoaded' => $this->messagesTabLoaded,
                'messageThread' => $this->messageThread,
                'metaSessionOpen' => $this->metaSessionOpen,
                'metaRoutingActive' => $this->metaRoutingActive,
                'whatsappProviderLabel' => $this->whatsappProviderLabel,
                'metaReplyText' => $this->metaReplyText,
                'showMetaReplyAttachment' => $this->showMetaReplyAttachment,
                'metaReplyAttachment' => $this->metaReplyAttachment,
                'waTemplates' => $student
                    ? $catalog->selectableTemplates(\App\Enums\WhatsAppTemplateAudience::forStudent($student))
                    : collect(),
                'waTemplateSyncHint' => $student ? $this->whatsAppTemplateSyncHint($catalog) : null,
                'sendWhatsAppTemplateId' => $this->sendWhatsAppTemplateId,
                'sendWhatsAppTemplateFields' => $this->sendWhatsAppTemplateFields,
                'sendWhatsAppTemplateParamCount' => $this->sendWhatsAppTemplateParamCount,
                'sendWhatsAppTemplatePreview' => $this->sendWhatsAppTemplatePreview,
                'sendWhatsAppSelectedTemplateName' => $this->sendWhatsAppSelectedTemplateName,
                'sendWhatsAppTemplateHeaderFormat' => $this->sendWhatsAppTemplateHeaderFormat,
                'sendWhatsAppHeaderFile' => $this->sendWhatsAppHeaderFile,
            ];
        } catch (\Throwable $exception) {
            report($exception);

            return [
                'record' => $this->whatsAppMessageStudent(),
                'chatPhone' => $this->whatsAppInboxPhone(),
                'compactInbox' => $this->whatsAppInboxCompactLayout(),
                'messagesTabLoaded' => true,
                'messageThread' => [],
                'metaSessionOpen' => false,
                'metaRoutingActive' => false,
                'whatsappProviderLabel' => 'Unavailable',
                'metaReplyText' => $this->metaReplyText,
                'showMetaReplyAttachment' => false,
                'metaReplyAttachment' => null,
                'waTemplates' => collect(),
                'waTemplateSyncHint' => null,
                'sendWhatsAppTemplateId' => null,
                'sendWhatsAppTemplateFields' => [],
                'sendWhatsAppTemplateParamCount' => 0,
                'sendWhatsAppTemplatePreview' => null,
                'sendWhatsAppSelectedTemplateName' => null,
                'sendWhatsAppTemplateHeaderFormat' => null,
                'sendWhatsAppHeaderFile' => null,
            ];
        }
    }

    protected function whatsAppTemplateSyncHint(WhatsAppTemplateCatalog $catalog): ?string
    {
        if (! $this->metaRoutingActive) {
            return null;
        }

        $orphaned = $catalog->orphanedLocalTemplateNames();

        if ($orphaned === []) {
            return null;
        }

        return 'Only Meta-synced templates can be sent. Templates like «'
            .implode('», «', array_slice($orphaned, 0, 3))
            .'» are from an old import — open Connection & Setup and click Sync templates.';
    }

    public function enableMetaReplyAttachment(): void
    {
        $this->showMetaReplyAttachment = true;
        $this->afterWhatsAppComposerChanged();
    }

    public function clearMetaReplyAttachment(): void
    {
        $this->metaReplyAttachment = null;
        $this->showMetaReplyAttachment = false;
        $this->afterWhatsAppComposerChanged();
    }

    public function refreshThreadMedia(): void
    {
        if (! $this->messagesTabLoaded) {
            return;
        }

        $student = $this->whatsAppMessageStudent();
        $phone = $this->whatsAppInboxPhone();

        if ($student || filled($phone)) {
            app(StudentWhatsAppThreadService::class)->downloadNextPendingMedia($student, $phone);
        }

        $this->messagesTabLoaded = false;
        $this->loadMessagesTab();
    }

    public function loadMessagesTab(): void
    {
        $student = $this->whatsAppMessageStudent();
        $phone = $this->whatsAppInboxPhone();

        if ($this->messagesTabLoaded || (! $student && blank($phone))) {
            return;
        }

        $this->messagesTabLoaded = true;

        try {
            $threadService = app(StudentWhatsAppThreadService::class);
            $resolver = app(WhatsAppProviderResolver::class);

            if ($student) {
                $this->messageThread = $threadService->threadForStudent($student, downloadPendingMedia: false)
                    ->map(fn (StudentWhatsAppThreadItem $item): array => $item->toArray())
                    ->values()
                    ->all();
                $this->metaSessionOpen = $threadService->sessionOpenForStudent($student);
            } else {
                $this->messageThread = $threadService->threadForPhone((string) $phone, downloadPendingMedia: false)
                    ->map(fn (StudentWhatsAppThreadItem $item): array => $item->toArray())
                    ->values()
                    ->all();
                $this->metaSessionOpen = $threadService->sessionOpenForPhone((string) $phone);
            }

            $this->metaRoutingActive = $resolver->isMetaActive();
            $this->whatsappProviderLabel = $resolver->activeProviderLabel();
        } catch (\Throwable $exception) {
            report($exception);

            $this->messageThread = [];
            $this->metaSessionOpen = false;
            $this->metaRoutingActive = false;
            $this->whatsappProviderLabel = 'Unavailable';
        }
    }

    protected function resetMessagesTab(): void
    {
        $this->messagesTabLoaded = false;
        $this->messageThread = [];
        $this->metaReplyText = '';
        $this->replyingToMessage = null;
        $this->metaReplyAttachment = null;
        $this->showMetaReplyAttachment = false;
        $this->sendWhatsAppTemplateId = null;
        $this->refreshWhatsAppTemplateComposer();
        $this->afterWhatsAppComposerChanged();
    }

    public function sendMetaReply(): void
    {
        $student = $this->whatsAppMessageStudent();
        $phone = $this->whatsAppInboxPhone() ?: $student?->mobile;

        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            Notification::make()->title('WhatsApp module is not enabled')->warning()->send();

            return;
        }

        if (blank($phone)) {
            return;
        }

        $inbox = app(MetaWhatsAppInboxService::class);
        $result = $student
            ? $inbox->sendReply($student, $this->metaReplyText, Auth::user(), WhatsAppMessageSource::Inbox, $this->replyingToMessage)
            : $inbox->sendReplyToPhone((string) $phone, $this->metaReplyText, Auth::user(), WhatsAppMessageSource::Inbox, null, $this->replyingToMessage);

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send reply')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->metaReplyText = '';
        $this->resetMessagesTab();
        $this->loadMessagesTab();
        $this->afterWhatsAppMessageSent();

        Notification::make()
            ->title('Reply sent')
            ->body('Your message was delivered via Meta WhatsApp.')
            ->success()
            ->send();
    }

    public function sendCampusVisitForm(): void
    {
        $student = $this->whatsAppMessageStudent();
        $phone = $this->whatsAppInboxPhone() ?: $student?->mobile;

        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            Notification::make()->title('WhatsApp module is not enabled')->warning()->send();

            return;
        }

        if (blank($phone)) {
            return;
        }

        $result = app(WhatsAppCampusVisitFlowService::class)->sendForm(
            (string) $phone,
            Auth::user(),
            $student?->id,
            WhatsAppMessageSource::Inbox,
        );

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send the visit form')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->resetMessagesTab();
        $this->loadMessagesTab();
        $this->afterWhatsAppMessageSent();

        Notification::make()
            ->title('Visit form sent')
            ->body('The parent can tap Book visit in the chat.')
            ->success()
            ->send();
    }

    public function sendChatForm(int $formId): void
    {
        $this->sendInchatFormId = (string) $formId;
        $this->sendSelectedInchatForm();
    }

    public function sendSelectedInchatForm(): void
    {
        $student = $this->whatsAppMessageStudent();
        $phone = $this->whatsAppInboxPhone() ?: $student?->mobile;
        $formId = (int) $this->sendInchatFormId;

        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            Notification::make()->title('WhatsApp module is not enabled')->warning()->send();

            return;
        }

        if (blank($phone) || $formId < 1) {
            Notification::make()->title('Choose a form')->warning()->send();

            return;
        }

        $forms = app(WhatsAppInchatFormService::class);
        $form = $forms->formForChat($student, $formId);

        if (! $form) {
            Notification::make()
                ->title('Could not send the form')
                ->body('This form is not for this chat.')
                ->danger()
                ->send();

            return;
        }

        $result = $forms->sendForm(
            $form,
            (string) $phone,
            Auth::user(),
            $student?->id,
            WhatsAppMessageSource::Inbox,
        );

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send the form')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->sendInchatFormId = null;
        $this->resetMessagesTab();
        $this->loadMessagesTab();
        $this->afterWhatsAppMessageSent();

        Notification::make()
            ->title('Form sent')
            ->body('The parent can tap the button in the chat.')
            ->success()
            ->send();
    }

    public function sendMetaMedia(): void
    {
        $student = $this->whatsAppMessageStudent();
        $phone = $this->whatsAppInboxPhone() ?: $student?->mobile;

        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            Notification::make()->title('WhatsApp module is not enabled')->warning()->send();

            return;
        }

        if (blank($phone) || ! $this->metaReplyAttachment) {
            Notification::make()->title('Choose a file first')->warning()->send();

            return;
        }

        $inbox = app(MetaWhatsAppInboxService::class);
        $result = $student
            ? $inbox->sendMedia($student, $this->metaReplyAttachment, $this->metaReplyText, Auth::user(), WhatsAppMessageSource::Inbox, $this->replyingToMessage)
            : $inbox->sendMediaToPhone((string) $phone, $this->metaReplyAttachment, $this->metaReplyText, Auth::user(), WhatsAppMessageSource::Inbox, null, $this->replyingToMessage);

        if ($result['status'] !== 'success') {
            Notification::make()
                ->title('Could not send attachment')
                ->body((string) ($result['error'] ?? 'Unknown error'))
                ->danger()
                ->send();

            return;
        }

        $this->metaReplyText = '';
        $this->replyingToMessage = null;
        $this->metaReplyAttachment = null;
        $this->resetMessagesTab();
        $this->loadMessagesTab();
        $this->afterWhatsAppMessageSent();

        Notification::make()
            ->title('Attachment sent')
            ->body('Your file was delivered via Meta WhatsApp.')
            ->success()
            ->send();
    }

    public function sendWhatsAppMessage(): void
    {
        $student = $this->whatsAppMessageStudent();

        if (! FeatureGate::enabled(LicenseFeature::WhatsApp)) {
            Notification::make()
                ->title('WhatsApp module is not enabled')
                ->warning()
                ->send();

            return;
        }

        if (! $student) {
            return;
        }

        if (! $this->sendWhatsAppTemplateId) {
            Notification::make()
                ->title('Choose a template')
                ->warning()
                ->send();

            return;
        }

        if (blank($student->mobile)) {
            Notification::make()
                ->title('No mobile number')
                ->body('Add a mobile number before sending WhatsApp.')
                ->warning()
                ->send();

            return;
        }

        $template = app(WhatsAppTemplateCatalog::class)->findSelectableTemplate(
            (int) $this->sendWhatsAppTemplateId,
            \App\Enums\WhatsAppTemplateAudience::forStudent($student),
        );

        if (! $template) {
            Notification::make()
                ->title('Template not available')
                ->body('This template is not synced for Meta. Open Connection & Setup and click Sync templates.')
                ->danger()
                ->send();

            return;
        }

        if ($this->sendWhatsAppTemplateParamCount > 0) {
            for ($i = 0; $i < $this->sendWhatsAppTemplateParamCount; $i++) {
                if (blank($this->sendWhatsAppTemplateParams[$i] ?? null)) {
                    $label = $this->sendWhatsAppTemplateFields[$i]['label'] ?? ('Parameter '.($i + 1));

                    Notification::make()
                        ->title('Fill all template fields')
                        ->body('Enter a value for «'.$label.'» before sending.')
                        ->warning()
                        ->send();

                    return;
                }
            }
        }

        $preparedHeader = app(MetaWhatsAppMediaService::class)->headerMediaForTemplateSend(
            $this->sendWhatsAppHeaderFile,
            $this->sendWhatsAppTemplateHeaderFormat,
        );

        if (($preparedHeader['status'] ?? '') !== 'success') {
            Notification::make()
                ->title('Choose the template file')
                ->body((string) ($preparedHeader['error'] ?? 'Choose a photo or video before sending.'))
                ->warning()
                ->send();

            return;
        }

        $recipient = app(WhatsAppCampaignService::class)->sendSingle(
            $student,
            $template,
            Auth::user(),
            $this->sendWhatsAppTemplateParams,
            wait: false,
            headerMedia: $preparedHeader['header'] ?? null,
        );

        Notification::make()
            ->title('WhatsApp queued')
            ->body('Opening send progress. Do not click Send again.')
            ->success()
            ->send();

        if ($url = WhatsAppSendUi::campaignViewUrl($recipient->whatsapp_campaign_id)) {
            $this->redirect($url);

            return;
        }

        $this->resetMessagesTab();
        $this->loadMessagesTab();
        $this->afterWhatsAppMessageSent();
    }

    protected function afterWhatsAppMessageSent(): void
    {
        //
    }

    protected function whatsAppInboxCompactLayout(): bool
    {
        return false;
    }
}

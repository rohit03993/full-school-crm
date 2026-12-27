<?php

namespace App\Services;

use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\WhatsAppMessageSource;
use App\Enums\WhatsAppSendActor;
use App\Models\Student;
use App\Models\User;
use App\Support\MetaWhatsAppInboundMessageParser;
use Illuminate\Http\UploadedFile;

class MetaWhatsAppInboxService
{
    public function __construct(
        protected MetaWhatsAppService $meta,
        protected MetaWhatsAppMessageLogger $logger,
        protected StudentWhatsAppThreadService $thread,
        protected WhatsAppProviderResolver $resolver,
        protected MetaWhatsAppMediaService $media,
    ) {}

    /**
     * @param  array{wamid?: string, sender?: string, body?: string}|null  $replyTo
     * @return array{status: string, error?: string, message_id?: string}
     */
    public function sendReply(
        Student $student,
        string $text,
        ?User $sender = null,
        WhatsAppMessageSource $source = WhatsAppMessageSource::Profile,
        ?array $replyTo = null,
    ): array {
        $locked = app(StudentRecordGuard::class)->denialMessage($student);

        if ($locked) {
            return ['status' => 'failed', 'error' => $locked];
        }

        if (blank($student->mobile)) {
            return ['status' => 'failed', 'error' => 'Student has no mobile number.'];
        }

        return $this->sendReplyToPhone(
            (string) $student->mobile,
            $text,
            $sender,
            $source,
            $student->id,
            $replyTo,
        );
    }

    /**
     * @param  array{wamid?: string, sender?: string, body?: string}|null  $replyTo
     * @return array{status: string, error?: string, message_id?: string}
     */
    public function sendReplyToPhone(
        string $phone,
        string $text,
        ?User $sender = null,
        WhatsAppMessageSource $source = WhatsAppMessageSource::Inbox,
        ?int $studentId = null,
        ?array $replyTo = null,
    ): array {
        if (! $this->resolver->isMetaActive()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not enabled. Open Connection & Setup and turn on WhatsApp.'];
        }

        $phone = $this->thread->normalizePhoneForStorage($phone);
        $text = trim($text);

        if ($phone === '') {
            return ['status' => 'failed', 'error' => 'No mobile number for this chat.'];
        }

        if ($text === '') {
            return ['status' => 'failed', 'error' => 'Message text is required.'];
        }

        if (! $this->thread->sessionOpenForPhone($phone, $studentId)) {
            return [
                'status' => 'failed',
                'error' => 'The 24-hour reply window is closed. Ask them to message you first, or send an approved template.',
            ];
        }

        $replyToWamid = filled($replyTo['wamid'] ?? null) ? (string) $replyTo['wamid'] : null;
        $result = $this->meta->sendText($phone, $text, $replyToWamid);

        if ($result['status'] === 'success') {
            $logPayload = is_array($result['response'] ?? null) ? $result['response'] : [];
            if ($replyToWamid !== null) {
                $logPayload['crm_reply_to'] = [
                    'wamid' => $replyToWamid,
                    'sender' => (string) ($replyTo['sender'] ?? 'Message'),
                    'body' => (string) ($replyTo['body'] ?? ''),
                ];
            }

            $this->logger->recordOutboundText(
                $phone,
                $result['message_id'] ?? null,
                $text,
                MetaWhatsAppMessageStatus::Sent,
                $sender?->name ? 'Reply by '.$sender->name : 'Session reply',
                $logPayload !== [] ? $logPayload : null,
                $studentId,
                $this->staffLogContext($source, $sender),
            );
        }

        return $result;
    }

    /**
     * @param  array{wamid?: string, sender?: string, body?: string}|null  $replyTo
     * @return array{status: string, error?: string, message_id?: string}
     */
    public function sendMedia(
        Student $student,
        UploadedFile $file,
        ?string $caption = null,
        ?User $sender = null,
        WhatsAppMessageSource $source = WhatsAppMessageSource::Profile,
        ?array $replyTo = null,
    ): array {
        if (blank($student->mobile)) {
            return ['status' => 'failed', 'error' => 'Student has no mobile number.'];
        }

        return $this->sendMediaToPhone(
            (string) $student->mobile,
            $file,
            $caption,
            $sender,
            $source,
            $student->id,
            $replyTo,
        );
    }

    /**
     * @param  array{wamid?: string, sender?: string, body?: string}|null  $replyTo
     * @return array{status: string, error?: string, message_id?: string}
     */
    public function sendMediaToPhone(
        string $phone,
        UploadedFile $file,
        ?string $caption = null,
        ?User $sender = null,
        WhatsAppMessageSource $source = WhatsAppMessageSource::Inbox,
        ?int $studentId = null,
        ?array $replyTo = null,
    ): array {
        if (! $this->resolver->isMetaActive()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not enabled. Open Connection & Setup and turn on WhatsApp.'];
        }

        $phone = $this->thread->normalizePhoneForStorage($phone);

        if ($phone === '') {
            return ['status' => 'failed', 'error' => 'No mobile number for this chat.'];
        }

        if (! $this->thread->sessionOpenForPhone($phone, $studentId)) {
            return [
                'status' => 'failed',
                'error' => 'The 24-hour reply window is closed. Ask them to message you first, or send an approved template.',
            ];
        }

        $upload = $this->media->uploadOutboundFile($file);

        if ($upload['status'] !== 'success' || blank($upload['media_id'] ?? null)) {
            return ['status' => 'failed', 'error' => (string) ($upload['error'] ?? 'Could not upload file to WhatsApp.')];
        }

        $messageType = (string) ($upload['message_type'] ?? 'document');
        $caption = trim((string) $caption);
        $filename = $file->getClientOriginalName();

        $replyToWamid = filled($replyTo['wamid'] ?? null) ? (string) $replyTo['wamid'] : null;

        $result = $this->meta->sendMedia(
            $phone,
            $messageType,
            (string) $upload['media_id'],
            $caption !== '' ? $caption : null,
            $messageType === 'document' ? $filename : null,
            $replyToWamid,
        );

        if ($result['status'] !== 'success') {
            return $result;
        }

        $preview = MetaWhatsAppInboundMessageParser::previewLabel(
            $messageType,
            null,
            $caption !== '' ? $caption : null,
        );

        $logPayload = is_array($result['response'] ?? null) ? $result['response'] : [];
        if ($replyToWamid !== null) {
            $logPayload['crm_reply_to'] = [
                'wamid' => $replyToWamid,
                'sender' => (string) ($replyTo['sender'] ?? 'Message'),
                'body' => (string) ($replyTo['body'] ?? ''),
            ];
        }

        $logged = $this->logger->recordOutboundMedia(
            $phone,
            $result['message_id'] ?? null,
            [
                'body_preview' => $preview,
                'message_type' => $messageType,
                'media_id' => $upload['media_id'],
                'media_mime_type' => $upload['mime_type'] ?? $file->getMimeType(),
                'media_filename' => $filename,
                'caption' => $caption !== '' ? $caption : null,
            ],
            MetaWhatsAppMessageStatus::Sent,
            $sender?->name ? 'Media by '.$sender->name : 'Session media reply',
            $logPayload !== [] ? $logPayload : null,
            $studentId,
            $this->staffLogContext($source, $sender),
        );

        $this->media->storeOutboundCopy($logged, $file);

        return $result;
    }

    /**
     * @return array{message_source: string, send_actor: string, sent_by_user_id?: int}
     */
    protected function staffLogContext(WhatsAppMessageSource $source, ?User $sender): array
    {
        $context = [
            'message_source' => $source->value,
            'send_actor' => WhatsAppSendActor::Staff->value,
        ];

        if ($sender?->id) {
            $context['sent_by_user_id'] = $sender->id;
        }

        return $context;
    }
}

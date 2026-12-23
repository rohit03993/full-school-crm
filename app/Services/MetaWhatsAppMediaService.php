<?php

namespace App\Services;

use App\Models\MetaWhatsAppMessage;
use App\Support\MetaWhatsAppInboundMessageParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class MetaWhatsAppMediaService
{
    public const DISK = 'local';

    public const DIRECTORY = 'whatsapp-media';

    public function __construct(
        protected MetaWhatsAppService $meta,
    ) {}

    public function mediaUrl(MetaWhatsAppMessage $message): ?string
    {
        if (! filled($message->media_path)) {
            return null;
        }

        if (! Storage::disk(self::DISK)->exists((string) $message->media_path)) {
            return null;
        }

        try {
            return route('admin.whatsapp-messages.media', ['message' => $message->id]);
        } catch (\Throwable $exception) {
            Log::warning('Meta WhatsApp media route unavailable', [
                'message_id' => $message->id,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    public function prepareForThreadDisplay(MetaWhatsAppMessage $message): MetaWhatsAppMessage
    {
        if (! Schema::hasColumn('meta_whatsapp_messages', 'message_type')) {
            return $message;
        }

        return $this->hydrateMediaFieldsFromPayload($message);
    }

    public function ensureStored(MetaWhatsAppMessage $message): MetaWhatsAppMessage
    {
        $message = $this->hydrateMediaFieldsFromPayload($message);

        if (! MetaWhatsAppInboundMessageParser::isMediaType((string) ($message->message_type ?? 'text'))) {
            return $message;
        }

        if (filled($message->media_path) && Storage::disk(self::DISK)->exists((string) $message->media_path)) {
            return $message;
        }

        if (blank($message->media_id)) {
            $message->media_id = $this->mediaIdFromPayload($message);
        }

        if (blank($message->media_id)) {
            return $message;
        }

        return $this->downloadInboundMedia($message) ?? $message;
    }

    public function hydrateMediaFieldsFromPayload(MetaWhatsAppMessage $message): MetaWhatsAppMessage
    {
        if (! Schema::hasColumn('meta_whatsapp_messages', 'message_type')) {
            return $message;
        }

        if (filled($message->media_path) && Storage::disk(self::DISK)->exists((string) $message->media_path)) {
            return $message;
        }

        $payload = is_array($message->payload) ? $message->payload : [];

        if ($payload === [] || blank($payload['type'] ?? null)) {
            return $message;
        }

        $parsed = MetaWhatsAppInboundMessageParser::parse($payload);

        if (! MetaWhatsAppInboundMessageParser::isMediaType($parsed['message_type'])) {
            return $message;
        }

        $updates = [];

        if ((string) ($message->message_type ?? 'text') !== $parsed['message_type']) {
            $updates['message_type'] = $parsed['message_type'];
        }

        if (blank($message->media_id) && filled($parsed['media_id'])) {
            $updates['media_id'] = $parsed['media_id'];
        }

        if (blank($message->media_mime_type) && filled($parsed['media_mime_type'])) {
            $updates['media_mime_type'] = $parsed['media_mime_type'];
        }

        if (blank($message->media_filename) && filled($parsed['media_filename'])) {
            $updates['media_filename'] = $parsed['media_filename'];
        }

        if (blank($message->caption) && filled($parsed['caption'])) {
            $updates['caption'] = $parsed['caption'];
        }

        if (MetaWhatsAppInboundMessageParser::isPlaceholderPreview((string) ($message->body_preview ?? ''))
            && filled($parsed['body_preview'])) {
            $updates['body_preview'] = $parsed['body_preview'];
        }

        if ($updates === []) {
            return $message;
        }

        try {
            $message->update($updates);
        } catch (\Throwable $exception) {
            Log::warning('Meta WhatsApp media metadata hydrate failed', [
                'message_id' => $message->id,
                'error' => $exception->getMessage(),
            ]);

            return $message;
        }

        return $message->fresh() ?? $message;
    }

    public function needsMediaDownload(MetaWhatsAppMessage $message): bool
    {
        if (! Schema::hasColumn('meta_whatsapp_messages', 'message_type')) {
            return false;
        }

        $message = $this->hydrateMediaFieldsFromPayload($message);

        if (filled($message->media_path) && Storage::disk(self::DISK)->exists((string) $message->media_path)) {
            return false;
        }

        if (! MetaWhatsAppInboundMessageParser::isMediaType((string) ($message->message_type ?? 'text'))) {
            return false;
        }

        return filled($message->media_id) || filled($this->mediaIdFromPayload($message));
    }

    /**
     * Download missing inbound media for messages already in the thread (AiSensy-style lazy fetch).
     *
     * @param  iterable<MetaWhatsAppMessage>  $messages
     */
    public function syncPendingDownloads(iterable $messages, int $limit = 10, int $timeoutSeconds = 12, bool $allowShortTimeout = false): int
    {
        if (! $this->meta->isConfigured()) {
            return 0;
        }

        $synced = 0;

        foreach ($messages as $message) {
            if ($synced >= $limit) {
                break;
            }

            if (! $message instanceof MetaWhatsAppMessage) {
                continue;
            }

            if (! $this->needsMediaDownload($message)) {
                continue;
            }

            $message = $this->hydrateMediaFieldsFromPayload($message);

            $mediaId = (string) ($message->media_id ?: $this->mediaIdFromPayload($message) ?: '');

            if ($mediaId === '') {
                continue;
            }

            if (blank($message->media_id)) {
                $message->update(['media_id' => $mediaId]);
                $message = $message->fresh() ?? $message;
            }

            if ($this->downloadInboundMedia($message, $timeoutSeconds, $allowShortTimeout) !== null) {
                $synced++;
            }
        }

        return $synced;
    }

    public function downloadInboundMedia(MetaWhatsAppMessage $message, int $timeoutSeconds = 30, bool $allowShortTimeout = false): ?MetaWhatsAppMessage
    {
        $mediaId = (string) ($message->media_id ?? '');

        if ($mediaId === '' || ! $this->meta->isConfigured()) {
            return null;
        }

        if (filled($message->media_path) && Storage::disk(self::DISK)->exists((string) $message->media_path)) {
            return $message;
        }

        try {
            $metaResponse = Http::timeout($timeoutSeconds)
                ->withToken((string) $this->meta->accessToken())
                ->acceptJson()
                ->get($this->meta->graphUrl($mediaId));

            if (! $metaResponse->successful()) {
                Log::warning('Meta WhatsApp media metadata fetch failed', [
                    'message_id' => $message->id,
                    'media_id' => $mediaId,
                    'status' => $metaResponse->status(),
                ]);

                return null;
            }

            $downloadUrl = (string) data_get($metaResponse->json(), 'url', '');
            $mimeType = (string) data_get($metaResponse->json(), 'mime_type', (string) ($message->media_mime_type ?? ''));

            if ($downloadUrl === '') {
                return null;
            }

            $binaryTimeout = $allowShortTimeout ? max(1, $timeoutSeconds) : max($timeoutSeconds, 20);

            $binaryResponse = Http::timeout($binaryTimeout)
                ->withToken((string) $this->meta->accessToken())
                ->get($downloadUrl);

            if (! $binaryResponse->successful()) {
                Log::warning('Meta WhatsApp media download failed', [
                    'message_id' => $message->id,
                    'media_id' => $mediaId,
                    'status' => $binaryResponse->status(),
                ]);

                return null;
            }

            $extension = $this->extensionForMime($mimeType, (string) ($message->message_type ?? 'file'));
            $filename = $this->buildStoredFilename($message, $extension);
            $path = self::DIRECTORY.'/'.$filename;

            if (! Storage::disk(self::DISK)->exists(self::DIRECTORY)) {
                Storage::disk(self::DISK)->makeDirectory(self::DIRECTORY);
            }

            if (! Storage::disk(self::DISK)->put($path, $binaryResponse->body())) {
                Log::warning('Meta WhatsApp media storage write failed', [
                    'message_id' => $message->id,
                    'media_id' => $mediaId,
                    'path' => $path,
                ]);

                return null;
            }

            $message->update([
                'media_id' => $mediaId,
                'media_path' => $path,
                'media_mime_type' => $mimeType !== '' ? $mimeType : $message->media_mime_type,
                'media_filename' => $message->media_filename ?: basename($path),
            ]);

            return $message->fresh();
        } catch (\Throwable $exception) {
            Log::warning('Meta WhatsApp media download exception', [
                'message_id' => $message->id,
                'media_id' => $mediaId,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array{status: string, media_id?: string, error?: string}
     */
    public function uploadOutboundFile(UploadedFile $file, bool $alreadyNormalized = false): array
    {
        if (! $this->meta->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured.'];
        }

        $mimeType = $this->mimeTypeForUpload($file);
        $messageType = $this->messageTypeForMime($mimeType);

        if ($messageType === null) {
            return ['status' => 'failed', 'error' => 'Unsupported file type. Send an image, video, PDF, or document.'];
        }

        $cleanupPath = null;
        $targetFile = $file;

        if ($messageType === 'video' && ! $alreadyNormalized) {
            $normalized = $this->normalizeVideoForWhatsApp($file);
            $targetFile = $normalized['file'];
            $cleanupPath = $normalized['cleanup'];
            $mimeType = $this->mimeTypeForUpload($targetFile);
        }

        if (! $this->isWithinSizeLimit($targetFile, $messageType)) {
            if ($cleanupPath !== null) {
                @unlink($cleanupPath);
            }

            return ['status' => 'failed', 'error' => 'File is too large for WhatsApp.'];
        }

        try {
            $bytes = $this->readUploadedFileBytes($targetFile);

            if ($bytes === null) {
                return ['status' => 'failed', 'error' => 'Could not read the uploaded file. Try choosing it again.'];
            }

            $response = Http::timeout(60)
                ->withToken((string) $this->meta->accessToken())
                ->attach('file', $bytes, $targetFile->getClientOriginalName(), ['Content-Type' => $mimeType])
                ->post($this->meta->graphUrl($this->meta->phoneNumberId().'/media'), [
                    'messaging_product' => 'whatsapp',
                    'type' => $mimeType,
                ]);

            $data = $response->json();
            $mediaId = data_get($data, 'id');

            if ($response->successful() && is_string($mediaId) && $mediaId !== '') {
                return ['status' => 'success', 'media_id' => $mediaId, 'message_type' => $messageType, 'mime_type' => $mimeType];
            }

            return [
                'status' => 'failed',
                'error' => $this->meta->parseApiError($data, $response->body()),
            ];
        } catch (\Throwable $exception) {
            Log::error('Meta WhatsApp media upload exception', ['error' => $exception->getMessage()]);

            return ['status' => 'failed', 'error' => $exception->getMessage()];
        } finally {
            if ($cleanupPath !== null) {
                @unlink($cleanupPath);
            }
        }
    }

    /**
     * Same as headerMediaForTemplateSend(), for a photo, video, or PDF already stored by the campaign form.
     *
     * @return array{status: string, header?: array{type: string, id: string, path?: string, mime?: string, filename?: string}|null, error?: string}
     */
    public function headerMediaForStoredFile(?string $relativePath, string $headerFormat, string $disk = 'local'): array
    {
        $relativePath = ltrim(trim((string) $relativePath), '/');
        $format = strtoupper(trim($headerFormat));

        if ($relativePath === '' || ! Storage::disk($disk)->exists($relativePath)) {
            return ['status' => 'failed', 'error' => $this->missingHeaderFileMessage($format)];
        }

        $absolute = Storage::disk($disk)->path($relativePath);
        $uploaded = new UploadedFile(
            $absolute,
            basename($absolute),
            $this->mimeForStoredHeader($absolute, $format),
            null,
            true,
        );

        return $this->headerMediaForTemplateSend($uploaded, $format);
    }

    /**
     * Turn the file chosen on a send screen into the header Meta expects.
     * A word template returns no header. An image or video template must have a file.
     *
     * @return array{status: string, header?: array{type: string, id: string, path?: string, mime?: string, filename?: string}|null, error?: string}
     */
    public function headerMediaForTemplateSend(?UploadedFile $file, ?string $headerFormat): array
    {
        $format = strtoupper(trim((string) $headerFormat));

        if (! in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            return ['status' => 'success', 'header' => null];
        }

        $expectedType = match ($format) {
            'VIDEO' => 'video',
            'DOCUMENT' => 'document',
            default => 'image',
        };

        if (! $file) {
            return ['status' => 'failed', 'error' => $this->missingHeaderFileMessage($format)];
        }

        $cleanupPath = null;
        $targetFile = $file;

        if ($expectedType === 'video') {
            $normalized = $this->normalizeVideoForWhatsApp($file);
            $targetFile = $normalized['file'];
            $cleanupPath = $normalized['cleanup'];
        }

        try {
            $stored = $this->storeHeaderCopy($targetFile, $expectedType);

            if ($stored === null) {
                return ['status' => 'failed', 'error' => 'The file could not be saved for the chat history. Choose it again.'];
            }

            $upload = $this->uploadOutboundFile($targetFile, true);

            if (($upload['status'] ?? '') !== 'success' || blank($upload['media_id'] ?? null)) {
                Storage::disk(self::DISK)->delete($stored['path']);

                return [
                    'status' => 'failed',
                    'error' => (string) ($upload['error'] ?? 'WhatsApp could not accept the file.'),
                ];
            }

            $uploadedType = (string) ($upload['message_type'] ?? '');

            if ($uploadedType !== $expectedType) {
                Storage::disk(self::DISK)->delete($stored['path']);

                return ['status' => 'failed', 'error' => 'This template needs '.$this->headerKind($format).'. The chosen file is a different type.'];
            }

            return [
                'status' => 'success',
                'header' => [
                    'type' => $expectedType,
                    'id' => (string) $upload['media_id'],
                    ...$stored,
                ],
            ];
        } finally {
            if ($cleanupPath !== null) {
                @unlink($cleanupPath);
            }
        }
    }

    /**
     * Normalize MP4 videos to H.264 (yuv420p) + AAC + faststart when ffmpeg is installed,
     * so HEVC/10-bit phone/Canva exports play reliably on WhatsApp Web, Android, and iOS.
     *
     * @return array{file: UploadedFile, cleanup: ?string}
     */
    protected function normalizeVideoForWhatsApp(UploadedFile $file): array
    {
        $sourcePath = $file->getRealPath();

        if (! is_string($sourcePath) || $sourcePath === '' || ! is_readable($sourcePath)) {
            return ['file' => $file, 'cleanup' => null];
        }

        try {
            $check = new Process(['ffmpeg', '-version']);
            $check->setTimeout(5);
            $check->run();

            if (! $check->isSuccessful()) {
                return ['file' => $file, 'cleanup' => null];
            }

            $isH264Yuv420 = false;
            $probe = new Process([
                'ffprobe', '-v', 'error', '-select_streams', 'v:0',
                '-show_entries', 'stream=codec_name,pix_fmt',
                '-of', 'default=noprint_wrappers=1:nokey=1', $sourcePath,
            ]);
            $probe->setTimeout(10);
            $probe->run();

            if ($probe->isSuccessful()) {
                $lines = array_values(array_filter(array_map('trim', explode("\n", $probe->getOutput()))));
                $isH264Yuv420 = ($lines[0] ?? '') === 'h264' && ($lines[1] ?? '') === 'yuv420p';
            }

            $tempOut = tempnam(sys_get_temp_dir(), 'wa_vid_').'.mp4';

            $args = $isH264Yuv420
                ? ['ffmpeg', '-y', '-i', $sourcePath, '-c', 'copy', '-movflags', '+faststart', $tempOut]
                : ['ffmpeg', '-y', '-i', $sourcePath, '-c:v', 'libx264', '-preset', 'fast', '-crf', '23', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $tempOut];

            $convert = new Process($args);
            $convert->setTimeout(90);
            $convert->run();

            if (! $convert->isSuccessful() || ! is_file($tempOut) || filesize($tempOut) === 0 || filesize($tempOut) > 16 * 1024 * 1024) {
                @unlink($tempOut);

                Log::warning('Meta WhatsApp video normalization skipped; using original file', [
                    'filename' => $file->getClientOriginalName(),
                    'exit_code' => $convert->getExitCode(),
                ]);

                return ['file' => $file, 'cleanup' => null];
            }

            $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'video';

            return [
                'file' => new UploadedFile($tempOut, $baseName.'.mp4', 'video/mp4', null, true),
                'cleanup' => $tempOut,
            ];
        } catch (\Throwable $exception) {
            Log::warning('Meta WhatsApp video normalization failed; using original file', [
                'error' => $exception->getMessage(),
            ]);

            return ['file' => $file, 'cleanup' => null];
        }
    }

    /**
     * Keep a copy of the template photo or video on the school server.
     * The inbox reads this copy when someone opens the old chat.
     *
     * @return array{path: string, mime: string, filename: string}|null
     */
    public function storeHeaderCopy(UploadedFile $file, string $messageType): ?array
    {
        $bytes = $this->readUploadedFileBytes($file);

        if ($bytes === null || $bytes === '') {
            return null;
        }

        if (! Storage::disk(self::DISK)->exists(self::DIRECTORY)) {
            Storage::disk(self::DISK)->makeDirectory(self::DIRECTORY);
        }

        $extension = $file->getClientOriginalExtension() ?: $this->extensionForMime((string) $file->getMimeType(), $messageType);
        $path = self::DIRECTORY.'/header-'.Str::random(16).'.'.$extension;
        Storage::disk(self::DISK)->put($path, $bytes);

        return [
            'path' => $path,
            'mime' => (string) ($file->getMimeType() ?: ''),
            'filename' => $file->getClientOriginalName(),
        ];
    }

    public function storeOutboundCopy(MetaWhatsAppMessage $message, UploadedFile $file): void
    {
        $bytes = $this->readUploadedFileBytes($file);

        if ($bytes === null) {
            Log::warning('Meta WhatsApp outbound media copy skipped — could not read upload', [
                'message_id' => $message->id,
            ]);

            return;
        }

        if (! Storage::disk(self::DISK)->exists(self::DIRECTORY)) {
            Storage::disk(self::DISK)->makeDirectory(self::DIRECTORY);
        }

        $extension = $file->getClientOriginalExtension() ?: $this->extensionForMime((string) $file->getMimeType(), (string) $message->message_type);
        $path = self::DIRECTORY.'/out-'.$message->id.'-'.Str::random(8).'.'.$extension;

        Storage::disk(self::DISK)->put($path, $bytes);

        $message->update([
            'media_path' => $path,
            'media_mime_type' => (string) ($file->getMimeType() ?: $message->media_mime_type),
            'media_filename' => $file->getClientOriginalName(),
        ]);
    }

    protected function readUploadedFileBytes(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();

        if (is_string($path) && $path !== '' && is_readable($path)) {
            $contents = file_get_contents($path);

            return $contents === false ? null : $contents;
        }

        return null;
    }

    protected function mediaIdFromPayload(MetaWhatsAppMessage $message): ?string
    {
        $payload = is_array($message->payload) ? $message->payload : [];
        $type = (string) ($message->message_type ?? '');

        if ($type === '' || $type === 'text') {
            $type = (string) ($payload['type'] ?? '');
        }

        if ($type === '') {
            return null;
        }

        $mediaId = (string) data_get($payload, "{$type}.id", '');

        return $mediaId !== '' ? $mediaId : null;
    }

    protected function buildStoredFilename(MetaWhatsAppMessage $message, string $extension): string
    {
        $base = 'in-'.$message->id;

        if (filled($message->media_filename)) {
            $slug = Str::slug(pathinfo((string) $message->media_filename, PATHINFO_FILENAME));

            if ($slug !== '') {
                $base .= '-'.$slug;
            }
        }

        return $base.'-'.Str::random(6).'.'.$extension;
    }

    protected function extensionForMime(string $mimeType, string $messageType): string
    {
        return match (true) {
            str_contains($mimeType, 'jpeg') => 'jpg',
            str_contains($mimeType, 'png') => 'png',
            str_contains($mimeType, 'webp') => 'webp',
            str_contains($mimeType, 'gif') => 'gif',
            str_contains($mimeType, 'mp4') => 'mp4',
            str_contains($mimeType, 'mpeg') => 'mp3',
            str_contains($mimeType, 'ogg') => 'ogg',
            str_contains($mimeType, 'pdf') => 'pdf',
            $messageType === 'sticker' => 'webp',
            $messageType === 'video' => 'mp4',
            $messageType === 'audio' => 'ogg',
            $messageType === 'image' => 'jpg',
            default => 'bin',
        };
    }

    protected function mimeTypeForUpload(UploadedFile $file): string
    {
        $guessed = strtolower(trim((string) ($file->getMimeType() ?: '')));
        $client = $this->knownHeaderMime(strtolower(trim($file->getClientMimeType())));

        if ($guessed === 'image/jpg' || $guessed === 'application/mp4') {
            $guessed = $guessed === 'image/jpg' ? 'image/jpeg' : 'video/mp4';
        }

        $knownGuess = $this->knownHeaderMime($guessed);

        if ($knownGuess !== null) {
            return $knownGuess;
        }

        if ($client !== null && ($guessed === '' || $guessed === 'application/octet-stream')) {
            return $client;
        }

        return $guessed !== '' ? $guessed : 'application/octet-stream';
    }

    protected function mimeForStoredHeader(string $absolutePath, string $headerFormat): string
    {
        $detected = mime_content_type($absolutePath);

        if (is_string($detected)) {
            $known = $this->knownHeaderMime(strtolower($detected));

            if ($known !== null) {
                return $known;
            }
        }

        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'mp4' => 'video/mp4',
            'pdf' => 'application/pdf',
            default => match (strtoupper($headerFormat)) {
                'VIDEO' => 'video/mp4',
                'DOCUMENT' => 'application/pdf',
                default => 'image/jpeg',
            },
        };
    }

    protected function knownHeaderMime(string $mime): ?string
    {
        return match ($mime) {
            'image/jpeg', 'image/jpg', 'image/png', 'video/mp4', 'application/pdf' => $mime === 'image/jpg' ? 'image/jpeg' : $mime,
            default => null,
        };
    }

    protected function missingHeaderFileMessage(string $headerFormat): string
    {
        return match (strtoupper(trim($headerFormat))) {
            'VIDEO' => 'Choose a video for this template before sending.',
            'DOCUMENT' => 'Choose a PDF for this template before sending.',
            default => 'Choose an image for this template before sending.',
        };
    }

    protected function headerKind(string $headerFormat): string
    {
        return match (strtoupper(trim($headerFormat))) {
            'VIDEO' => 'a video',
            'DOCUMENT' => 'a PDF',
            default => 'an image',
        };
    }

    protected function messageTypeForMime(string $mimeType): ?string
    {
        if (str_starts_with($mimeType, 'image/')) {
            return 'image';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        if (str_starts_with($mimeType, 'audio/')) {
            return 'audio';
        }

        return 'document';
    }

    protected function isWithinSizeLimit(UploadedFile $file, string $messageType): bool
    {
        $bytes = (int) $file->getSize();

        return match ($messageType) {
            'image' => $bytes <= 5 * 1024 * 1024,
            'video' => $bytes <= 16 * 1024 * 1024,
            'audio' => $bytes <= 16 * 1024 * 1024,
            default => $bytes <= 100 * 1024 * 1024,
        };
    }
}

@php
    $messageType = (string) ($message['messageType'] ?? 'text');
    $mediaUrl = $message['mediaUrl'] ?? null;
    $caption = trim((string) ($message['caption'] ?? ''));
    $body = trim((string) ($message['body'] ?? ''));
    $replyTo = is_array($message['replyTo'] ?? null) ? $message['replyTo'] : null;
    $showBody = $body !== '' && ! in_array($messageType, ['reaction'], true);
    $showCaption = $caption !== '' && $caption !== $body && in_array($messageType, ['image', 'video', 'document'], true);
    $downloadName = $message['mediaFilename']
        ?? match ($messageType) {
            'image', 'sticker' => 'whatsapp-photo.jpg',
            'video' => 'whatsapp-video.mp4',
            'audio' => 'whatsapp-audio.ogg',
            default => 'whatsapp-file',
        };
@endphp

@if ($replyTo && filled($replyTo['body'] ?? null))
    <div class="mb-1.5 rounded-lg border-s-4 border-emerald-500 bg-black/5 px-2.5 py-1.5 text-xs dark:bg-white/10">
        <p class="font-semibold text-emerald-700 dark:text-emerald-300">{{ $replyTo['sender'] ?? 'Message' }}</p>
        <p class="line-clamp-2 text-slate-600 dark:text-slate-300">{{ $replyTo['body'] }}</p>
    </div>
@endif

@if ($messageType === 'image' || $messageType === 'sticker')
    @if ($mediaUrl)
        <div class="crm-wa-bubble__media">
            <button type="button" class="crm-wa-bubble__media-trigger js-media-preview-trigger" data-crm-preview-image="{{ $mediaUrl }}" data-crm-preview-title="{{ $messageType === 'sticker' ? 'Sticker' : 'Photo' }}">
                <img src="{{ $mediaUrl }}" alt="{{ $messageType === 'sticker' ? 'Sticker' : 'Photo' }}" class="crm-wa-bubble__image" loading="lazy" />
            </button>
            <a
                href="{{ $mediaUrl }}"
                download="{{ $downloadName }}"
                target="_blank"
                rel="noopener"
                class="crm-wa-bubble__download"
            >
                <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-3.5 w-3.5" />
                Download
            </a>
        </div>
    @elseif ($message['mediaPending'] ?? false)
        <div class="crm-wa-bubble__media-pending">
            <div class="crm-wa-bubble__media-pending-icon" aria-hidden="true">📷</div>
            <p class="crm-wa-bubble__media-pending-label">Loading photo…</p>
        </div>
    @else
        <p class="crm-wa-bubble__media-fallback">{{ $body !== '' ? $body : '📷 Photo' }}</p>
    @endif
@elseif ($messageType === 'video')
    @if ($mediaUrl)
        <div class="crm-wa-bubble__media" x-data="{ videoModalOpen: false }">
            <video src="{{ $mediaUrl }}" class="crm-wa-bubble__video" controls playsinline preload="metadata"></video>
            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    x-on:click="videoModalOpen = true"
                    class="crm-wa-bubble__download"
                >
                    <x-filament::icon icon="heroicon-o-play-circle" class="h-3.5 w-3.5" />
                    View larger
                </button>
                <a
                    href="{{ $mediaUrl }}"
                    download="{{ $downloadName }}"
                    target="_blank"
                    rel="noopener"
                    class="crm-wa-bubble__download"
                >
                    <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-3.5 w-3.5" />
                    Download
                </a>
            </div>
            <div
                x-show="videoModalOpen"
                x-cloak
                x-on:keydown.escape.window="videoModalOpen = false"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 p-4 backdrop-blur-xs"
            >
                <div x-on:click.outside="videoModalOpen = false" class="relative w-full max-w-3xl overflow-hidden rounded-2xl bg-black shadow-2xl">
                    <button
                        type="button"
                        x-on:click="videoModalOpen = false"
                        class="absolute end-3 top-3 z-10 inline-flex h-8 w-8 items-center justify-center rounded-full bg-black/60 text-white hover:bg-black"
                        aria-label="Close video"
                    >✕</button>
                    <video src="{{ $mediaUrl }}" class="max-h-[82vh] w-full" controls playsinline preload="metadata"></video>
                </div>
            </div>
        </div>
    @elseif ($message['mediaPending'] ?? false)
        <div class="crm-wa-bubble__media-pending">
            <div class="crm-wa-bubble__media-pending-icon" aria-hidden="true">🎬</div>
            <p class="crm-wa-bubble__media-pending-label">Loading video…</p>
        </div>
    @else
        <p class="crm-wa-bubble__media-fallback">{{ $body !== '' ? $body : '🎬 Video' }}</p>
    @endif
@elseif ($messageType === 'audio')
    @if ($mediaUrl)
        <div class="crm-wa-bubble__media">
            <audio src="{{ $mediaUrl }}" class="crm-wa-bubble__audio" controls preload="metadata"></audio>
            <a
                href="{{ $mediaUrl }}"
                download="{{ $downloadName }}"
                target="_blank"
                rel="noopener"
                class="crm-wa-bubble__download"
            >
                <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-3.5 w-3.5" />
                Download
            </a>
        </div>
    @elseif ($message['mediaPending'] ?? false)
        <div class="crm-wa-bubble__media-pending">
            <div class="crm-wa-bubble__media-pending-icon" aria-hidden="true">🎤</div>
            <p class="crm-wa-bubble__media-pending-label">Loading voice note…</p>
        </div>
    @else
        <p class="crm-wa-bubble__media-fallback">{{ $body !== '' ? $body : '🎤 Voice message' }}</p>
    @endif
@elseif ($messageType === 'document')
    @if ($mediaUrl)
        <div class="crm-wa-bubble__media">
            <a href="{{ $mediaUrl }}" target="_blank" rel="noopener" class="crm-wa-bubble__document">
                <x-filament::icon icon="heroicon-o-document-text" class="crm-wa-bubble__document-icon" />
                <span class="crm-wa-bubble__document-name">{{ $message['mediaFilename'] ?? 'Document' }}</span>
                <span class="crm-wa-bubble__document-action">View in browser</span>
            </a>
            <a
                href="{{ $mediaUrl }}"
                download="{{ $downloadName }}"
                target="_blank"
                rel="noopener"
                class="crm-wa-bubble__download"
            >
                <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-3.5 w-3.5" />
                Download
            </a>
        </div>
    @elseif ($message['mediaPending'] ?? false)
        <div class="crm-wa-bubble__media-pending">
            <div class="crm-wa-bubble__media-pending-icon" aria-hidden="true">📄</div>
            <p class="crm-wa-bubble__media-pending-label">Loading file…</p>
        </div>
    @else
        <p class="crm-wa-bubble__media-fallback">{{ $body !== '' ? $body : '📄 Document' }}</p>
    @endif
@elseif ($messageType === 'location' && filled($message['locationUrl'] ?? null))
    <a href="{{ $message['locationUrl'] }}" target="_blank" rel="noopener" class="crm-wa-bubble__location">
        <x-filament::icon icon="heroicon-o-map-pin" class="crm-wa-bubble__location-icon" />
        <span>{{ $body !== '' ? $body : '📍 Location' }}</span>
    </a>
@elseif ($messageType === 'reaction')
    @php
        $reactionEmoji = trim((string) preg_replace('/\breaction\b/i', '', $body));
    @endphp
    <div class="inline-flex items-center gap-1.5 rounded-full bg-slate-100/90 px-3 py-1 dark:bg-white/10">
        <span class="text-lg leading-none">{{ $reactionEmoji !== '' ? $reactionEmoji : '👍' }}</span>
        <span class="text-xs font-medium text-slate-600 dark:text-slate-300">Reacted</span>
    </div>
@endif

@php
    $linkifyBody = static function (string $text): string {
        $escaped = e($text);
        $parts = preg_split('/(https?:\/\/[^\s<>"\']+)/i', $escaped, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $escaped;
        }

        $formatted = '';

        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $formatted .= '<a href="'.$part.'" target="_blank" rel="noopener noreferrer" class="underline decoration-emerald-600/60 underline-offset-2 text-emerald-700 hover:text-emerald-900 dark:text-emerald-300 dark:hover:text-emerald-200 break-all">'.$part.'</a>';
                continue;
            }

            $segment = preg_replace('/\*([^*\n]+)\*/', '<strong>$1</strong>', $part) ?? $part;
            $segment = preg_replace('/(?<!\w)_([^_\n]+)_(?!\w)/', '<em>$1</em>', $segment) ?? $segment;
            $segment = preg_replace('/~([^~\n]+)~/', '<del>$1</del>', $segment) ?? $segment;
            $formatted .= $segment;
        }

        return $formatted;
    };
@endphp

@if ($showCaption)
    <p class="crm-wa-bubble__caption">{!! $linkifyBody($caption) !!}</p>
@endif

@if ($showBody && ! in_array($messageType, ['image', 'video', 'audio', 'document', 'sticker'], true))
    <p class="crm-wa-bubble__body">{!! $linkifyBody($body) !!}</p>
@elseif ($showBody && in_array($messageType, ['image', 'video', 'document'], true) && $caption === '' && ! str_starts_with($body, '📷') && ! str_starts_with($body, '🎬') && ! str_starts_with($body, '📄'))
    <p class="crm-wa-bubble__caption">{!! $linkifyBody($body) !!}</p>
@endif

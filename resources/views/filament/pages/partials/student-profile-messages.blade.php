<div
    @class(['crm-wa-inbox', 'crm-wa-inbox--compact' => $compactInbox ?? false])
    @if ($compactInbox ?? false)
        wire:loading.remove
        wire:target="openChatFromList,openChat"
    @endif
>
    @php
        $lastThreadKey = $messageThread === []
            ? 'empty'
            : ($messageThread[array_key_last($messageThread)]['key'] ?? 'empty');
        $hasPendingMedia = collect($messageThread)->contains(
            fn (array $message): bool => (bool) ($message['mediaPending'] ?? false),
        );
        $replyFieldId = ($compactInbox ?? false) ? 'wa-quick-reply-inbox' : 'wa-quick-reply-profile';
        $templateFieldId = ($compactInbox ?? false) ? 'wa-template-select-inbox' : 'wa-template-select-profile';
        $attachmentFieldId = ($compactInbox ?? false) ? 'wa-quick-attachment-inbox' : 'wa-quick-attachment-profile';
        $canSendTemplates = (bool) $record && $waTemplates->isNotEmpty();
        $canComposeReply = ($metaRoutingActive ?? false) && ($metaSessionOpen ?? false);
        if ($record && $record->status === \App\Enums\StudentStatus::Dropped) {
            $canSendTemplates = false;
            $canComposeReply = false;
        }
        $hasAttachment = filled($metaReplyAttachment ?? null);
        $attachmentName = $hasAttachment
            ? (method_exists($metaReplyAttachment, 'getClientOriginalName')
                ? $metaReplyAttachment->getClientOriginalName()
                : 'Selected file')
            : null;
    @endphp

    @unless ($compactInbox ?? false)
    <header class="crm-wa-inbox__toolbar">
        <div class="crm-wa-inbox__toolbar-main">
            <div class="crm-wa-inbox__toolbar-copy">
                <p class="crm-wa-inbox__title">WhatsApp with parent</p>
                <p class="crm-wa-inbox__subtitle">
                    <span class="crm-wa-inbox__phone">
                        @if (\App\Support\CrmAccess::canViewStudentMobile(auth()->user()))
                            {{ $record?->mobile ?? $chatPhone ?? 'No mobile on file' }}
                        @else
                            {{ filled($record?->mobile) || filled($chatPhone ?? null) ? 'Hidden' : 'No mobile on file' }}
                        @endif
                    </span>
                </p>
            </div>
            @if ($metaRoutingActive)
                <span @class([
                    'crm-wa-pill',
                    'crm-wa-pill--open' => $metaSessionOpen,
                    'crm-wa-pill--closed' => ! $metaSessionOpen,
                ])>
                    {{ $metaSessionOpen ? '24h window open' : 'Templates only' }}
                </span>
            @endif
        </div>
        @if ($metaRoutingActive && $metaSessionOpen)
            <p class="crm-wa-inbox__hint crm-wa-inbox__hint--success">
                Parent messaged recently — type a reply below, attach a file, or send a template.
            </p>
        @elseif ($metaRoutingActive && ! $metaSessionOpen)
            <p class="crm-wa-inbox__hint crm-wa-inbox__hint--banner">
                Outside the 24-hour window — send an approved <strong>template</strong> until the parent messages again.
            </p>
        @endif
        @if (filled($waTemplateSyncHint))
            <p class="crm-wa-inbox__hint crm-wa-inbox__hint--banner">{{ $waTemplateSyncHint }}</p>
        @endif
    </header>
    @endunless

    <div @class(['crm-wa-inbox__layout', 'crm-wa-inbox__layout--compact' => $compactInbox ?? false])>
        <section
            class="crm-wa-inbox__thread"
            wire:key="wa-thread-{{ count($messageThread) }}-{{ $lastThreadKey }}"
            @if ($hasPendingMedia)
                wire:poll.8s="refreshThreadMedia"
            @endif
            aria-label="WhatsApp conversation"
        >
            @unless ($compactInbox ?? false)
            <div class="crm-wa-inbox__thread-head">
                <h3 class="crm-wa-inbox__thread-title">Conversation</h3>
                <p class="crm-wa-inbox__thread-meta">{{ count($messageThread) }} messages</p>
            </div>
            @endunless

            @if (! $messagesTabLoaded)
                <p class="crm-wa-inbox__hint crm-wa-inbox__hint--center">Loading…</p>
            @elseif ($messageThread === [])
                <div class="crm-wa-inbox__empty">
                    <p class="font-medium text-gray-700 dark:text-gray-200">No messages yet</p>
                    <p class="crm-wa-inbox__hint">Sends and parent replies appear here.</p>
                </div>
            @else
                <div
                    class="crm-wa-chat relative"
                    x-data="{
                        showScrollDown: false,
                        showThreadSearch: false,
                        threadSearch: '',
                        checkScroll() {
                            this.showScrollDown = (this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight) > 140;
                        },
                        scrollToBottom() {
                            this.$el.scrollTo({ top: this.$el.scrollHeight, behavior: 'smooth' });
                        }
                    }"
                    x-on:wa-toggle-thread-search.window="showThreadSearch = ! showThreadSearch; if (! showThreadSearch) { threadSearch = ''; } else { $nextTick(() => $refs.threadSearchInput?.focus()); }"
                    x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight; checkScroll(); })"
                    x-on:scroll.passive="checkScroll()"
                >
                    <div
                        x-show="showThreadSearch"
                        x-cloak
                        class="sticky top-0 z-20 mb-2 flex items-center gap-2 rounded-xl border border-slate-200 bg-white/95 px-3 py-1.5 shadow-sm backdrop-blur-xs dark:border-white/10 dark:bg-slate-900/95"
                    >
                        <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-4 w-4 text-slate-400" />
                        <input
                            x-ref="threadSearchInput"
                            type="search"
                            x-model="threadSearch"
                            placeholder="Search messages in this chat…"
                            class="w-full border-0 bg-transparent p-0 text-xs text-slate-800 placeholder-slate-400 focus:ring-0 dark:text-slate-100"
                        />
                        <button
                            type="button"
                            x-on:click="showThreadSearch = false; threadSearch = ''"
                            class="text-xs font-semibold text-slate-500 hover:text-slate-800 dark:text-slate-400"
                        >✕</button>
                    </div>
                    @php
                        $lastDateGroup = null;
                    @endphp
                    @foreach ($messageThread as $message)
                        @php
                            $msgAt = filled($message['at'] ?? null)
                                ? \Carbon\Carbon::parse($message['at'])->timezone(config('app.timezone'))
                                : null;
                            $dateGroupKey = $msgAt?->toDateString();
                            $dateGroupLabel = $msgAt
                                ? ($msgAt->isToday() ? 'Today' : ($msgAt->isYesterday() ? 'Yesterday' : $msgAt->format('d M Y')))
                                : null;
                            $msgTimeLabel = $msgAt?->format('h:i A') ?? ($message['at_label'] ?? '');
                            $msgStatus = strtolower((string) ($message['status'] ?? ''));
                            $isOutbound = ($message['direction'] ?? '') === 'outbound';
                        @endphp
                        @if ($dateGroupLabel !== null && $dateGroupKey !== $lastDateGroup)
                            @php $lastDateGroup = $dateGroupKey; @endphp
                            <div class="my-2 flex justify-center">
                                <span class="rounded-full bg-white/90 px-3 py-1 text-[11px] font-semibold text-slate-600 shadow-xs ring-1 ring-slate-200/80 dark:bg-slate-800/90 dark:text-slate-300 dark:ring-white/10">
                                    {{ $dateGroupLabel }}
                                </span>
                            </div>
                        @endif
                        @php
                            $msgSearchHaystack = strtolower(trim(($message['body'] ?? '').' '.($message['caption'] ?? '')));
                            $replyWamid = (string) ($message['wamid'] ?? '');
                            $replySender = $message['senderLabel'] ?? ($isOutbound ? 'You' : 'Parent');
                            $replySnippet = trim((string) ($message['caption'] ?: ($message['body'] ?? '')));
                        @endphp
                        <div
                            x-show="threadSearch.trim() === '' || {{ \Illuminate\Support\Js::from($msgSearchHaystack) }}.includes(threadSearch.trim().toLowerCase())"
                            @class([
                                'crm-wa-bubble group relative',
                                'crm-wa-bubble--in' => ($message['direction'] ?? '') === 'inbound',
                                'crm-wa-bubble--out' => $isOutbound,
                                'crm-wa-bubble--failed' => $msgStatus === 'failed',
                            ])
                        >
                            @if ($isOutbound && filled($message['senderLabel'] ?? null) && ($message['senderLabel'] ?? '') !== 'You')
                                <div class="crm-wa-bubble__meta">
                                    <span>{{ $message['senderLabel'] }}</span>
                                </div>
                            @endif
                            @include('filament.pages.partials.whatsapp-message-bubble', ['message' => $message])
                            @if (! empty($message['errorMessage']))
                                <p class="crm-wa-bubble__error">{{ $message['errorMessage'] }}</p>
                            @endif
                            <div class="crm-wa-bubble__footer flex items-center justify-end gap-1.5">
                                @if ($canComposeReply && $replyWamid !== '')
                                    <button
                                        type="button"
                                        wire:click="setReplyToMessage({{ \Illuminate\Support\Js::from($replyWamid) }}, {{ \Illuminate\Support\Js::from($replySender) }}, {{ \Illuminate\Support\Js::from($replySnippet !== '' ? $replySnippet : 'Media message') }})"
                                        x-on:click="$nextTick(() => document.getElementById('{{ $replyFieldId }}')?.focus())"
                                        class="me-auto inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[10px] font-semibold text-slate-500 transition hover:bg-black/5 hover:text-emerald-700 dark:text-slate-400 dark:hover:bg-white/10 dark:hover:text-emerald-300"
                                        title="Reply to this message"
                                        aria-label="Reply to this message"
                                    >
                                        <span>↩</span>
                                        <span>Reply</span>
                                    </button>
                                @endif
                                <span class="text-[10px] text-slate-500 dark:text-slate-400">{{ $msgTimeLabel }}</span>
                                @if ($isOutbound)
                                    <span
                                        title="{{ $message['statusLabel'] ?? '' }}"
                                        @class([
                                            'inline-flex items-center text-[11px] font-bold leading-none',
                                            'text-sky-600 dark:text-sky-400' => $msgStatus === 'read',
                                            'text-slate-500 dark:text-slate-400' => in_array($msgStatus, ['sent', 'delivered'], true),
                                            'text-amber-600 dark:text-amber-400' => in_array($msgStatus, ['pending', 'processing', 'queued'], true),
                                            'text-rose-600 dark:text-rose-400' => $msgStatus === 'failed',
                                        ])
                                    >
                                        @if ($msgStatus === 'read' || $msgStatus === 'delivered')
                                            ✓✓
                                        @elseif ($msgStatus === 'sent')
                                            ✓
                                        @elseif ($msgStatus === 'failed')
                                            ! {{ $message['statusLabel'] ?? 'Failed' }}
                                        @else
                                            ◷
                                        @endif
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    <button
                        type="button"
                        x-show="showScrollDown"
                        x-transition
                        x-on:click="scrollToBottom()"
                        class="sticky bottom-3 ms-auto flex h-9 w-9 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-700 shadow-md transition hover:bg-slate-50 dark:border-white/10 dark:bg-slate-800 dark:text-slate-200"
                        title="Scroll to latest message"
                        aria-label="Scroll to latest message"
                    >
                        <x-filament::icon icon="heroicon-m-chevron-down" class="h-5 w-5" />
                    </button>
                </div>
            @endif
        </section>

        <footer
            class="crm-wa-inbox__compose"
            aria-label="Send messages"
            x-data="{ templateModalOpen: @js((bool) $sendWhatsAppTemplateId), templateSearch: '' }"
            x-on:keydown.escape.window="templateModalOpen = false"
        >
            @if (blank($record?->mobile) && blank($chatPhone ?? null))
                <p class="crm-wa-inbox__hint crm-wa-inbox__hint--danger">Add a mobile number on the student profile first.</p>
            @else
                @if ($canSendTemplates)
                    @php
                        $quickPickTemplates = $waTemplates->where('is_quick_pick', true)->take(6);
                        $selectedTemplateObj = $sendWhatsAppTemplateId
                            ? $waTemplates->firstWhere('id', (int) $sendWhatsAppTemplateId)
                            : null;
                        $selectedTemplateLabel = $selectedTemplateObj
                            ? (method_exists($selectedTemplateObj, 'displayLabel') ? $selectedTemplateObj->displayLabel() : ($selectedTemplateObj->crm_label ?? $selectedTemplateObj->name))
                            : null;
                    @endphp

                    @if (! $canComposeReply)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/90 px-3 py-2.5 dark:border-white/10 dark:bg-slate-900/90">
                            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                                <span class="text-xs font-medium text-slate-600 dark:text-slate-300">
                                    Outside 24h window — send a template:
                                </span>
                                @if ($quickPickTemplates->isNotEmpty() && ! $selectedTemplateLabel)
                                    @foreach ($quickPickTemplates->take(3) as $quickTpl)
                                        <button
                                            type="button"
                                            x-on:click="templateModalOpen = true"
                                            wire:click="selectQuickPickTemplate({{ $quickTpl->id }})"
                                            class="inline-flex items-center rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:border-amber-400 hover:bg-amber-50/60 dark:border-white/15 dark:bg-slate-800 dark:text-slate-200"
                                        >
                                            {{ method_exists($quickTpl, 'displayLabel') ? $quickTpl->displayLabel() : ($quickTpl->crm_label ?? $quickTpl->name) }}
                                        </button>
                                    @endforeach
                                @endif
                            </div>

                            @if ($selectedTemplateLabel)
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        x-on:click="templateModalOpen = true"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/20 dark:text-amber-100"
                                    >
                                        <span class="max-w-[12rem] truncate">{{ $selectedTemplateLabel }}</span>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="clearWhatsAppTemplate"
                                        x-on:click="templateModalOpen = false"
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-slate-200 bg-white text-xs text-slate-600 hover:bg-slate-100 dark:border-white/15 dark:bg-slate-800 dark:text-slate-300"
                                        title="Clear selected template"
                                    >
                                        ✕
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="sendWhatsAppMessage"
                                        wire:loading.attr="disabled"
                                        wire:target="sendWhatsAppMessage,sendWhatsAppHeaderFile"
                                        class="crm-wa-inbox__send-btn crm-wa-inbox__send-btn--template"
                                    >
                                        <span wire:loading.remove wire:target="sendWhatsAppMessage">Send template</span>
                                        <span wire:loading wire:target="sendWhatsAppMessage">Sending…</span>
                                    </button>
                                </div>
                            @else
                                <button
                                    type="button"
                                    x-on:click="templateModalOpen = true"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-semibold text-slate-950 shadow-xs transition hover:bg-amber-400"
                                >
                                    <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4" />
                                    <span>Choose template</span>
                                </button>
                            @endif
                        </div>
                    @endif

                    <div
                        x-show="templateModalOpen"
                        x-cloak
                        x-transition.opacity
                        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[1px]"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Send WhatsApp Template"
                    >
                        <div
                            x-on:click.outside="templateModalOpen = false"
                            class="flex max-h-[85vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-white/10 dark:bg-slate-900"
                        >
                            <div class="flex items-center justify-between gap-3 border-b border-slate-200/80 px-5 py-3.5 dark:border-white/10">
                                <div class="flex items-center gap-2">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-300">
                                        <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4" />
                                    </span>
                                    <div>
                                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Send WhatsApp Template</h3>
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                            {{ $canComposeReply ? 'Approved Meta templates' : 'Required outside the 24-hour window' }}
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    x-on:click="templateModalOpen = false"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-white/10"
                                    aria-label="Close template picker"
                                >
                                    ✕
                                </button>
                            </div>

                            <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-5">
                                @if (filled($waTemplateSyncHint))
                                    <p class="crm-wa-inbox__hint crm-wa-inbox__hint--banner">{{ $waTemplateSyncHint }}</p>
                                @endif

                                @if ($selectedTemplateLabel)
                                    <div class="flex items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50/80 px-3.5 py-2.5 dark:border-amber-500/40 dark:bg-amber-500/15">
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">Selected template</p>
                                            <p class="truncate text-sm font-bold text-amber-950 dark:text-amber-100">{{ $selectedTemplateLabel }}</p>
                                        </div>
                                        <button
                                            type="button"
                                            wire:click="clearWhatsAppTemplate"
                                            class="inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-white px-2.5 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-slate-800 dark:text-amber-200"
                                        >
                                            ✕ Change / Clear
                                        </button>
                                    </div>
                                @else
                                    @if ($quickPickTemplates->isNotEmpty())
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Quick pick:</span>
                                            @foreach ($quickPickTemplates as $quickTpl)
                                                <button
                                                    type="button"
                                                    wire:click="selectQuickPickTemplate({{ $quickTpl->id }})"
                                                    class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 dark:border-white/15 dark:bg-slate-800 dark:text-slate-200"
                                                >
                                                    {{ method_exists($quickTpl, 'displayLabel') ? $quickTpl->displayLabel() : ($quickTpl->crm_label ?? $quickTpl->name) }}
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="relative">
                                        <input
                                            id="{{ $templateFieldId }}"
                                            type="search"
                                            x-model="templateSearch"
                                            placeholder="Search approved templates by name…"
                                            class="crm-wa-inbox__input w-full pe-16"
                                            autocomplete="off"
                                        />
                                        <span wire:loading wire:target="selectQuickPickTemplate,sendWhatsAppTemplateId,clearWhatsAppTemplate" class="absolute end-3 top-1/2 -translate-y-1/2 text-[11px] font-medium text-amber-600">Loading…</span>
                                    </div>

                                    <div class="max-h-64 divide-y divide-slate-100 overflow-y-auto rounded-xl border border-slate-200/80 dark:divide-white/5 dark:border-white/10">
                                        @foreach ($waTemplates as $template)
                                            @php
                                                $tplLabel = method_exists($template, 'displayLabel') ? $template->displayLabel() : ($template->crm_label ?? $template->name);
                                                $tplSearchText = strtolower($tplLabel.' '.$template->name);
                                            @endphp
                                            <button
                                                type="button"
                                                x-show="templateSearch.trim() === '' || {{ \Illuminate\Support\Js::from($tplSearchText) }}.includes(templateSearch.trim().toLowerCase())"
                                                x-on:click="templateSearch = ''"
                                                wire:click="selectQuickPickTemplate({{ (int) $template->id }})"
                                                class="flex w-full items-center justify-between gap-3 px-3.5 py-2.5 text-left text-xs transition hover:bg-amber-50/60 dark:hover:bg-white/5"
                                            >
                                                <span class="min-w-0 truncate font-medium text-slate-800 dark:text-slate-100">{{ $tplLabel }}</span>
                                                @if ((int) $template->param_count > 0)
                                                    <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                                        {{ (int) $template->param_count }} {{ (int) $template->param_count === 1 ? 'var' : 'vars' }}
                                                    </span>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($sendWhatsAppTemplateId)
                                    @if (in_array($sendWhatsAppTemplateHeaderFormat ?? null, ['IMAGE', 'VIDEO', 'DOCUMENT'], true))
                                        <div class="crm-wa-inbox__field">
                                            <label class="crm-wa-inbox__label" for="wa-header-{{ ($compactInbox ?? false) ? 'inbox' : 'profile' }}">
                                                @if (($sendWhatsAppTemplateHeaderFormat ?? '') === 'VIDEO')
                                                    Video for this send
                                                @elseif (($sendWhatsAppTemplateHeaderFormat ?? '') === 'DOCUMENT')
                                                    PDF for this send
                                                @else
                                                    Image for this send
                                                @endif
                                                <span class="crm-wa-inbox__required" aria-hidden="true">*</span>
                                            </label>
                                            <input
                                                id="wa-header-{{ ($compactInbox ?? false) ? 'inbox' : 'profile' }}"
                                                type="file"
                                                wire:model="sendWhatsAppHeaderFile"
                                                @if (($sendWhatsAppTemplateHeaderFormat ?? '') === 'VIDEO')
                                                    accept="video/mp4"
                                                @elseif (($sendWhatsAppTemplateHeaderFormat ?? '') === 'DOCUMENT')
                                                    accept="application/pdf"
                                                @else
                                                    accept="image/jpeg,image/png"
                                                @endif
                                                class="crm-wa-inbox__input"
                                                required
                                            />
                                            <p class="crm-wa-inbox__hint" wire:loading wire:target="sendWhatsAppHeaderFile">Uploading the file…</p>
                                            @if ($sendWhatsAppHeaderFile)
                                                <p class="crm-wa-inbox__hint">{{ $sendWhatsAppHeaderFile->getClientOriginalName() }}</p>
                                            @else
                                                <p class="crm-wa-inbox__hint">This file is the one the parent receives. It can be different from the sample used to approve the template.</p>
                                            @endif
                                        </div>
                                    @endif

                                    @if ($sendWhatsAppTemplateParamCount > 0)
                                        <div class="crm-wa-inbox__param-grid">
                                            @foreach ($sendWhatsAppTemplateFields as $field)
                                                <div class="crm-wa-inbox__field crm-wa-inbox__field--param" wire:key="wa-param-{{ $field['index'] }}">
                                                    <label class="crm-wa-inbox__label" for="wa-param-{{ ($compactInbox ?? false) ? 'inbox' : 'profile' }}-{{ $field['index'] }}">
                                                        {{ $field['label'] }}
                                                        <span class="crm-wa-inbox__required" aria-hidden="true">*</span>
                                                    </label>
                                                    <input
                                                        id="wa-param-{{ ($compactInbox ?? false) ? 'inbox' : 'profile' }}-{{ $field['index'] }}"
                                                        type="text"
                                                        wire:model.live="sendWhatsAppTemplateParams.{{ $field['index'] }}"
                                                        placeholder="{{ $field['placeholder'] }}"
                                                        class="crm-wa-inbox__input"
                                                        required
                                                    />
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if (filled($sendWhatsAppTemplatePreview))
                                        <div class="crm-wa-inbox__preview crm-wa-inbox__preview--muted">
                                            <p class="crm-wa-inbox__preview-body">{{ $sendWhatsAppTemplatePreview }}</p>
                                        </div>
                                    @endif
                                @endif
                            </div>

                            @if ($sendWhatsAppTemplateId)
                                <div class="flex items-center justify-end gap-2 border-t border-slate-200/80 bg-slate-50 px-5 py-3 dark:border-white/10 dark:bg-slate-950/60">
                                    <button
                                        type="button"
                                        wire:click="clearWhatsAppTemplate"
                                        x-on:click="templateModalOpen = false"
                                        class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-slate-800 dark:text-slate-200"
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="sendWhatsAppMessage"
                                        wire:loading.attr="disabled"
                                        wire:target="sendWhatsAppMessage,sendWhatsAppHeaderFile"
                                        x-on:click="templateModalOpen = false"
                                        class="crm-wa-inbox__send-btn crm-wa-inbox__send-btn--template"
                                    >
                                        <span wire:loading.remove wire:target="sendWhatsAppMessage">Send template</span>
                                        <span wire:loading wire:target="sendWhatsAppMessage">Queuing…</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @elseif (! $record && filled($chatPhone ?? null))
                    <p class="crm-wa-inbox__hint crm-wa-inbox__hint--banner">
                        Templates need a linked student or lead. You can still reply{{ $canComposeReply ? ' and share files' : '' }} while the 24-hour window is open.
                    </p>
                @elseif ($record && $waTemplates->isEmpty())
                    <p class="crm-wa-inbox__hint">
                        No templates synced.
                        Open <strong>{{ \App\Support\CrmNavigation::whatsAppMenu('Connection & Setup') }}</strong> → <strong>Sync templates</strong>.
                    </p>
                @endif

                @if ($canComposeReply)
                    @php
                        $visitFormReady = filled(app(\App\Services\WhatsAppFlowService::class)->savedFlowId())
                            && \App\Support\WhatsAppCampusVisitFlowJson::enabled();
                        $inchatFormOptions = app(\App\Services\WhatsAppInchatFormService::class)
                            ->optionsForChat($record ?? null);
                        $flowBuilderUrl = \App\Filament\Pages\ManageWhatsAppInchatForms::canAccess()
                            ? \App\Filament\Pages\ManageWhatsAppInchatForms::getUrl()
                            : null;
                    @endphp
                    <section class="crm-wa-inbox__composer crm-wa-inbox__composer--reply" aria-label="Quick reply">
                        @if (filled($replyingToMessage ?? null))
                            <div class="mb-2 flex items-center justify-between gap-2 rounded-xl border-s-4 border-emerald-500 bg-emerald-50/80 px-3 py-2 text-xs dark:bg-emerald-950/40">
                                <div class="min-w-0">
                                    <p class="font-semibold text-emerald-800 dark:text-emerald-300">
                                        Replying to {{ $replyingToMessage['sender'] ?? 'Message' }}
                                    </p>
                                    <p class="truncate text-slate-600 dark:text-slate-300">{{ $replyingToMessage['body'] ?? '' }}</p>
                                </div>
                                <button
                                    type="button"
                                    wire:click="clearReplyToMessage"
                                    class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-slate-500 hover:bg-black/5 hover:text-slate-800 dark:text-slate-300 dark:hover:bg-white/10"
                                    title="Cancel reply"
                                    aria-label="Cancel reply"
                                >
                                    ✕
                                </button>
                            </div>
                        @endif

                        @if ($hasAttachment)
                            <div class="crm-wa-inbox__attach-chip">
                                <x-filament::icon icon="heroicon-o-paper-clip" class="h-4 w-4 shrink-0" />
                                <span class="crm-wa-inbox__attach-chip-name" title="{{ $attachmentName }}">{{ $attachmentName }}</span>
                                <span wire:loading wire:target="metaReplyAttachment" class="crm-wa-inbox__hint crm-wa-inbox__hint--inline">Uploading…</span>
                                <button
                                    type="button"
                                    wire:click="clearMetaReplyAttachment"
                                    class="crm-wa-inbox__attach-chip-remove"
                                    title="Remove attachment"
                                >
                                    <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
                                </button>
                            </div>
                        @endif

                        <div class="crm-wa-inbox__reply-bar">
                            <label
                                for="{{ $attachmentFieldId }}"
                                class="crm-wa-inbox__icon-btn"
                                title="Attach photo, video, or file"
                            >
                                <x-filament::icon icon="heroicon-o-paper-clip" class="h-5 w-5" />
                                <span class="sr-only">Attach file</span>
                                <input
                                    id="{{ $attachmentFieldId }}"
                                    type="file"
                                    wire:model="metaReplyAttachment"
                                    accept="image/*,video/*,audio/*,.pdf,.doc,.docx"
                                    class="sr-only"
                                />
                            </label>

                            @if ($canSendTemplates)
                                <button
                                    type="button"
                                    x-on:click="templateModalOpen = true"
                                    class="crm-wa-inbox__icon-btn"
                                    title="Send approved template"
                                >
                                    <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" />
                                    <span class="sr-only">Send template</span>
                                </button>
                            @endif

                            <style>summary.crm-wa-inbox__icon-btn::-webkit-details-marker{display:none}</style>
                            <details class="flex shrink-0 flex-col-reverse">
                                <summary class="crm-wa-inbox__icon-btn" title="Send a form" style="list-style: none;">
                                    <x-filament::icon icon="heroicon-o-queue-list" class="h-5 w-5" />
                                    <span class="sr-only">Send a form</span>
                                </summary>
                                <div class="mb-1 w-52 overflow-hidden rounded-xl border border-gray-200 bg-white py-1 shadow-lg dark:border-white/10 dark:bg-gray-900">
                                    @if ($visitFormReady)
                                        <button
                                            type="button"
                                            wire:click="sendCampusVisitForm"
                                            wire:loading.attr="disabled"
                                            wire:target="sendCampusVisitForm"
                                            class="block w-full px-3 py-2 text-left text-sm text-gray-800 hover:bg-gray-50 dark:text-gray-100 dark:hover:bg-white/5"
                                        >
                                            Campus visit
                                        </button>
                                    @endif
                                    @foreach ($inchatFormOptions as $formId => $formLabel)
                                        <button
                                            type="button"
                                            wire:click="sendChatForm({{ (int) $formId }})"
                                            wire:loading.attr="disabled"
                                            wire:target="sendChatForm"
                                            class="block w-full px-3 py-2 text-left text-sm text-gray-800 hover:bg-gray-50 dark:text-gray-100 dark:hover:bg-white/5"
                                        >
                                            {{ $formLabel }}
                                        </button>
                                    @endforeach
                                    @if (! $visitFormReady && $inchatFormOptions === [])
                                        <p class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">No form is published yet.</p>
                                        @if ($flowBuilderUrl)
                                            <a href="{{ $flowBuilderUrl }}" class="block px-3 py-2 text-sm font-medium text-primary-600 hover:bg-gray-50 dark:text-primary-300 dark:hover:bg-white/5">Open Flow builder</a>
                                        @endif
                                    @endif
                                </div>
                            </details>

                            <div
                                class="relative flex shrink-0"
                                x-data="{ openEmoji: false }"
                                x-on:click.outside="openEmoji = false"
                            >
                                <button
                                    type="button"
                                    x-on:click="openEmoji = ! openEmoji"
                                    class="crm-wa-inbox__icon-btn"
                                    title="Insert emoji"
                                >
                                    <x-filament::icon icon="heroicon-o-face-smile" class="h-5 w-5" />
                                    <span class="sr-only">Insert emoji</span>
                                </button>
                                <div
                                    x-show="openEmoji"
                                    x-transition
                                    class="absolute bottom-11 start-0 z-30 grid w-56 grid-cols-6 gap-1 rounded-xl border border-gray-200 bg-white p-2 shadow-lg dark:border-white/10 dark:bg-gray-900"
                                >
                                    @foreach (['👍', '🙏', '😊', '✅', '📞', '📍', '📄', '🎓', '⏰', '👋', '🎉', '❤️'] as $emoji)
                                        <button
                                            type="button"
                                            x-on:click="
                                                const ta = document.getElementById('{{ $replyFieldId }}');
                                                if (ta) {
                                                    const pos = ta.selectionStart ?? ta.value.length;
                                                    ta.value = ta.value.slice(0, pos) + '{{ $emoji }}' + ta.value.slice(pos);
                                                    ta.dispatchEvent(new Event('input', { bubbles: true }));
                                                    ta.focus();
                                                }
                                                openEmoji = false;
                                            "
                                            class="flex h-8 w-8 items-center justify-center rounded-lg text-lg hover:bg-slate-100 dark:hover:bg-white/10"
                                        >{{ $emoji }}</button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="crm-wa-inbox__field crm-wa-inbox__field--reply">
                                <label class="crm-wa-inbox__label sr-only" for="{{ $replyFieldId }}">Message</label>
                                <textarea
                                    id="{{ $replyFieldId }}"
                                    wire:model="metaReplyText"
                                    rows="1"
                                    x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 120) + 'px';"
                                    x-on:keydown.enter="
                                        if (! $event.shiftKey) {
                                            $event.preventDefault();
                                            if ({{ $hasAttachment ? 'true' : 'false' }}) {
                                                $wire.sendMetaMedia();
                                            } else if ($el.value.trim() !== '') {
                                                $wire.sendMetaReply();
                                                $el.style.height = 'auto';
                                            }
                                        }
                                    "
                                    class="crm-wa-inbox__textarea crm-wa-inbox__textarea--reply"
                                    placeholder="{{ $hasAttachment ? 'Add a caption (optional)…' : 'Type a message (Enter to send, Shift+Enter for new line)…' }}"
                                ></textarea>
                            </div>

                            @if ($hasAttachment)
                                <button
                                    type="button"
                                    wire:click="sendMetaMedia"
                                    wire:loading.attr="disabled"
                                    wire:target="sendMetaMedia,metaReplyAttachment"
                                    class="crm-wa-inbox__send-btn crm-wa-inbox__send-btn--reply crm-wa-inbox__send-btn--icon"
                                    title="Send attachment"
                                >
                                    <span wire:loading.remove wire:target="sendMetaMedia,metaReplyAttachment">
                                        <x-filament::icon icon="heroicon-o-paper-airplane" class="h-5 w-5" />
                                    </span>
                                    <span wire:loading wire:target="sendMetaMedia,metaReplyAttachment">…</span>
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="sendMetaReply"
                                    wire:loading.attr="disabled"
                                    wire:target="sendMetaReply"
                                    class="crm-wa-inbox__send-btn crm-wa-inbox__send-btn--reply crm-wa-inbox__send-btn--icon"
                                    title="Send reply"
                                >
                                    <span wire:loading.remove wire:target="sendMetaReply">
                                        <x-filament::icon icon="heroicon-o-paper-airplane" class="h-5 w-5" />
                                    </span>
                                    <span wire:loading wire:target="sendMetaReply">…</span>
                                </button>
                            @endif
                        </div>
                    </section>
                @endif
            @endif
        </footer>
    </div>
</div>

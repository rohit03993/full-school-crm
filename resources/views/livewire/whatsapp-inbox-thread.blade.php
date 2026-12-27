<section
    class="crm-wa-global-inbox__chat"
    aria-label="Selected conversation"
    x-data="{ showContactInfo: false, switching: false, switchingName: '' }"
    x-on:wa-switching-chat.window="switching = true; switchingName = ($event.detail?.name || 'chat'); showContactInfo = false"
    x-on:whatsapp-chat-opened.window="switching = false"
    x-on:whatsapp-chat-closed.window="switching = false"
    @if ($chatOpen) wire:poll.10s.visible="pollThread" @endif
>
    <div x-show="switching" x-cloak class="flex min-h-0 flex-1 flex-col bg-[#f4f6f9] dark:bg-slate-950">
        <div class="flex items-center gap-3 border-b border-slate-200/80 bg-white px-4 py-3 dark:border-white/10 dark:bg-slate-900">
            <div class="h-10 w-10 shrink-0 animate-pulse rounded-full bg-emerald-100 dark:bg-emerald-500/20"></div>
            <div class="flex-1 space-y-1">
                <p class="text-sm font-semibold text-slate-900 dark:text-white" x-text="'Opening ' + switchingName + '…'">Opening chat…</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Loading messages…</p>
            </div>
        </div>
        <div class="flex-1 space-y-3 p-5">
            <div class="crm-skeleton h-14 w-3/5 rounded-2xl"></div>
            <div class="crm-skeleton ms-auto h-12 w-1/2 rounded-2xl"></div>
            <div class="crm-skeleton h-16 w-2/3 rounded-2xl"></div>
        </div>
    </div>

    <div wire:loading.flex wire:target="openChatFromList,openChat" x-show="! switching" class="flex min-h-0 flex-1 flex-col bg-[#f4f6f9] dark:bg-slate-950">
        <div class="flex items-center gap-3 border-b border-slate-200/80 bg-white px-4 py-3 dark:border-white/10 dark:bg-slate-900">
            <div class="crm-skeleton h-10 w-10 shrink-0 rounded-full"></div>
            <div class="flex-1 space-y-2">
                <div class="crm-skeleton h-3.5 w-36"></div>
                <div class="crm-skeleton h-2.5 w-24"></div>
            </div>
        </div>
        <div class="flex-1 space-y-3 p-5">
            <div class="crm-skeleton h-14 w-3/5 rounded-2xl"></div>
            <div class="crm-skeleton ms-auto h-12 w-1/2 rounded-2xl"></div>
            <div class="crm-skeleton h-16 w-2/3 rounded-2xl"></div>
        </div>
    </div>

    @if (! $chatOpen)
        <div wire:loading.remove wire:target="openChatFromList,openChat" x-show="! switching" class="crm-wa-global-inbox__placeholder crm-wa-global-inbox__placeholder--desktop">
            <div class="flex h-16 w-16 items-center justify-center rounded-3xl bg-emerald-500/15 text-emerald-700 ring-1 ring-emerald-500/25 dark:text-emerald-300">
                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-8 w-8" />
            </div>
            <p class="mt-4 text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">Select a chat</p>
            <p class="mt-1.5 max-w-sm text-sm leading-relaxed text-slate-500 dark:text-slate-400">
                Pick a conversation from the left to read messages, view profile details, or reply within the 24-hour window.
            </p>
        </div>
    @else
            @php
                $chatContact = $chatContact ?? \App\Support\WhatsAppInboxContact::unknown();
                $headerName = $chatContact->isLinked()
                    ? $chatContact->displayName
                    : ($chatStudent?->name ?? 'Unknown contact');
                $headerTags = $chatContact->tagLabels();
                $headerInitial = strtoupper(substr($headerName, 0, 1));
            @endphp
            <div wire:loading.remove wire:target="openChatFromList,openChat" x-show="! switching" class="crm-wa-global-inbox__chat-head">
                <button
                    type="button"
                    wire:click="clearConversation"
                    class="crm-wa-global-inbox__back"
                    aria-label="Back to chats"
                >
                    <x-filament::icon icon="heroicon-m-chevron-left" class="h-5 w-5" />
                </button>

                <span class="crm-wa-global-inbox__chat-avatar" aria-hidden="true">{{ $headerInitial }}</span>

                <div class="crm-wa-global-inbox__chat-head-main">
                    <p class="crm-wa-global-inbox__chat-name">
                        <span class="crm-wa-global-inbox__chat-name-text" title="{{ $headerName }}">{{ $headerName }}</span>
                        @foreach ($headerTags as $tag)
                            <span @class([
                                'crm-wa-contact-tag',
                                'crm-wa-contact-tag--staff' => $tag === 'Staff',
                                'crm-wa-contact-tag--student' => $tag === 'Student',
                                'crm-wa-contact-tag--lead' => $tag === 'Lead',
                            ])>{{ $tag }}</span>
                        @endforeach
                    </p>
                    <p class="crm-wa-global-inbox__chat-phone">
                        @if (\App\Support\CrmAccess::canViewStudentMobile(auth()->user()))
                            {{ $chatStudent?->mobile ?? $selectedPhone }}
                        @else
                            Hidden
                        @endif
                        @if ($metaRoutingActive ?? false)
                            · {{ ($metaSessionOpen ?? false) ? '24h open' : 'Templates only' }}
                        @endif
                        @if (filled($adHeadline ?? null))
                            · Came from an ad: {{ $adHeadline }}
                        @endif
                    </p>
                    @if (count($chatContact->students ?? []) > 1)
                        <p class="crm-wa-global-inbox__chat-phone">
                            Siblings:
                            @foreach ($chatContact->students as $sibling)
                                <a href="{{ \App\Filament\Pages\StudentProfilePage::getUrl(['record' => $sibling->id]) }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ $sibling->name }}</a>@if (! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                    @if (($seenBy ?? []) !== [])
                        <p class="crm-wa-global-inbox__chat-phone crm-wa-global-inbox__seen">
                            {{ collect(array_slice($seenBy, 0, 3))->pluck('label')->implode(' · ') }}
                            @if (count($seenBy) > 3)
                                · and {{ count($seenBy) - 3 }} more
                            @endif
                        </p>
                    @endif
                </div>

                @if ($chatStudent)
                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            x-on:click="window.dispatchEvent(new CustomEvent('wa-toggle-thread-search'))"
                            class="crm-wa-global-inbox__profile-link crm-wa-global-inbox__profile-link--muted"
                            title="Search in this chat"
                            aria-label="Search in this chat"
                        >
                            🔍
                        </button>
                        <button
                            type="button"
                            x-on:click="showContactInfo = ! showContactInfo"
                            class="crm-wa-global-inbox__profile-link crm-wa-global-inbox__profile-link--muted"
                            title="Quick contact details"
                        >
                            <span x-text="showContactInfo ? 'Hide info' : 'Info'">Info</span>
                        </button>
                        <a
                            href="{{ \App\Filament\Pages\StudentProfilePage::getUrl(['record' => $chatStudent->id]).'?tab=messages' }}"
                            class="crm-wa-global-inbox__profile-link"
                        >
                            Profile
                        </a>
                    </div>
                @elseif (($chatContact->kind->value ?? '') === 'staff')
                    <span class="crm-wa-global-inbox__profile-link crm-wa-global-inbox__profile-link--muted">
                        Staff
                    </span>
                @else
                    <a
                        href="{{ \App\Filament\Resources\Students\StudentResource::getUrl('index').'?action=addStudent' }}"
                        class="crm-wa-global-inbox__profile-link"
                    >
                        Add
                    </a>
                @endif
            </div>

            @if ($chatStudent)
                @php
                    $infoEnquiry = $chatStudent->latestEnquiry;
                    $infoCourse = $chatStudent->activeEnrollment?->course?->name ?? $infoEnquiry?->course?->name;
                    $infoLeadStatus = $infoEnquiry?->latest_visit_status?->label();
                    $infoCounselor = $infoEnquiry?->meetingWith?->name;
                @endphp
                <div
                    x-show="showContactInfo"
                    x-transition
                    wire:loading.remove
                    wire:target="openChatFromList,openChat"
                    class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 bg-slate-50/95 px-4 py-2.5 text-xs text-slate-700 dark:border-white/10 dark:bg-slate-900/90 dark:text-slate-300"
                >
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1.5">
                        <div>
                            <span class="font-medium text-slate-500 dark:text-slate-400">Status:</span>
                            <span class="font-semibold text-slate-900 dark:text-white">{{ $infoLeadStatus ?? $chatStudent->status?->label() ?? '—' }}</span>
                        </div>
                        @if (filled($infoCourse))
                            <div>
                                <span class="font-medium text-slate-500 dark:text-slate-400">Class / Course:</span>
                                <span class="font-semibold text-slate-900 dark:text-white">{{ $infoCourse }}</span>
                            </div>
                        @endif
                        @if (filled($infoCounselor))
                            <div>
                                <span class="font-medium text-slate-500 dark:text-slate-400">Assigned to:</span>
                                <span class="font-semibold text-slate-900 dark:text-white">{{ $infoCounselor }}</span>
                            </div>
                        @endif
                    </div>
                    <a
                        href="{{ \App\Filament\Pages\StudentProfilePage::getUrl(['record' => $chatStudent->id]) }}"
                        class="font-semibold text-primary-600 hover:underline dark:text-primary-400"
                    >
                        Open full profile →
                    </a>
                </div>
            @endif

            @if ($messagesViewData)
                <div x-show="! switching" class="flex min-h-0 flex-1 flex-col">
                    @include('filament.pages.partials.student-profile-messages', $messagesViewData)
                </div>
            @else
                <div wire:loading.remove wire:target="openChatFromList,openChat" x-show="! switching" class="crm-wa-global-inbox__placeholder">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Loading conversation…</p>
                </div>
            @endif
    @endif
</section>

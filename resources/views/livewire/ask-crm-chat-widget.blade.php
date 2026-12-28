<div
    class="crm-ask"
    x-on:taskbook-ai-toggle.window="toggleInstant()"
    x-data="{
        isOpen: @entangle('open'),
        pendingQuestion: '',
        listening: false,
        micHint: '',
        supportsVoice: typeof window !== 'undefined' && ('SpeechRecognition' in window || 'webkitSpeechRecognition' in window),
        startVoice() {
            const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (! SR || this.listening) return;
            this.micHint = '';
            const rec = new SR();
            rec.lang = 'en-IN';
            rec.interimResults = false;
            rec.maxAlternatives = 1;
            this.listening = true;
            rec.onresult = (e) => {
                const transcript = e.results?.[0]?.[0]?.transcript?.trim();
                if (transcript && $refs.widgetInput) {
                    $refs.widgetInput.value = transcript;
                    $refs.widgetForm?.requestSubmit();
                }
            };
            rec.onerror = (e) => {
                this.listening = false;
                if (e?.error === 'not-allowed' || e?.error === 'service-not-allowed') {
                    this.micHint = 'Allow microphone access in your browser bar to use voice.';
                    setTimeout(() => { this.micHint = ''; }, 3500);
                }
            };
            rec.onend = () => { this.listening = false; };
            try { rec.start(); } catch (_) { this.listening = false; }
        },
        toggleInstant() {
            this.isOpen = ! this.isOpen;
            if (this.isOpen) {
                $nextTick(() => {
                    const box = document.getElementById('ask-crm-messages');
                    if (box) box.scrollTop = box.scrollHeight;
                    $refs.widgetInput?.focus();
                });
            }
        }
    }"
>
    <div
        x-show="isOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-3 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 scale-95"
        wire:key="ask-crm-panel"
        class="crm-ask__panel"
    >
        {{-- Header --}}
        <div class="flex items-center justify-between gap-2 bg-gradient-to-r from-slate-900 via-slate-900 to-slate-800 px-4 py-3 text-white">
            <div class="flex min-w-0 items-center gap-2.5">
                <div class="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-sm">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                        <path d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z" opacity=".85"/>
                    </svg>
                    <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-slate-900 bg-emerald-400"></span>
                </div>
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold tracking-tight text-white">TaskBook AI</p>
                    <p class="truncate text-[11px] text-slate-300">
                        @if ($lastStudentName)
                            Focused: <span class="font-semibold text-amber-300">{{ $lastStudentName }}</span>
                        @else
                            Online · Smart CRM Assistant
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                @if ($lastStudentName)
                    <button
                        type="button"
                        wire:click="clearStudentContext"
                        wire:loading.attr="disabled"
                        wire:target="clearStudentContext"
                        class="rounded-full border border-white/20 bg-white/10 px-2.5 py-1 text-[10px] font-semibold text-white transition hover:bg-white/20"
                        title="Switch student"
                    >
                        Switch
                    </button>
                @endif
                @if (count($messages) > 1)
                    <button
                        type="button"
                        wire:click="clearChat"
                        wire:loading.attr="disabled"
                        wire:target="clearChat"
                        class="rounded-full border border-white/20 bg-white/10 px-2.5 py-1 text-[10px] font-semibold text-white transition hover:bg-white/20"
                        title="Start a new chat"
                    >
                        New
                    </button>
                @endif
                <button
                    type="button"
                    x-on:click="isOpen = false"
                    class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-300 transition hover:bg-white/10 hover:text-white"
                    title="Minimize"
                    aria-label="Minimize TaskBook AI"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M5 12h14"/></svg>
                </button>
                <button
                    type="button"
                    wire:click="close"
                    x-on:click="isOpen = false"
                    class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-300 transition hover:bg-rose-500/20 hover:text-rose-200"
                    title="End chat session"
                    aria-label="End chat and close session"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        {{-- Messages --}}
        <div
            id="ask-crm-messages"
            x-on:ask-crm-scroll-bottom.window="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
            class="flex flex-1 flex-col gap-2.5 overflow-y-auto bg-slate-50 p-3.5 dark:bg-slate-950"
        >
            @foreach ($messages as $index => $item)
                @php
                    $isUser = $item['role'] === 'user';
                    $rawText = (string) ($item['text'] ?? '');
                    $chunks = preg_split('/(\[[^\]]+\]\([^)]+\))/', $rawText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
                @endphp
                <div
                    wire:key="ask-crm-w-msg-{{ $index }}"
                    class="flex items-end gap-2 {{ $isUser ? 'justify-end' : 'justify-start' }}"
                >
                    @unless ($isUser)
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-xs">
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                            </svg>
                        </span>
                    @endunless
                    <div @class([
                        'max-w-[84%] rounded-2xl px-3.5 py-2.5 text-[13px] leading-relaxed shadow-xs',
                        'rounded-br-sm bg-gradient-to-br from-amber-500 to-orange-500 font-medium text-white' => $isUser,
                        'rounded-bl-sm border border-slate-200/90 bg-white text-slate-800 dark:border-white/10 dark:bg-slate-900 dark:text-slate-100' => ! $isUser,
                    ])>
                        @foreach ($chunks as $chunk)
                            @if (preg_match('/^\[(.+)\]\((.+)\)$/', $chunk, $link) && preg_match('#^(/|https?://)#i', trim($link[2])))
                                <a href="{{ trim($link[2]) }}" target="_blank" rel="noopener noreferrer" class="font-bold underline {{ $isUser ? 'text-white' : 'text-amber-700 dark:text-amber-300' }}">{{ $link[1] }}</a>
                            @else
                                @php
                                    $part = e($chunk);
                                    $part = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $part) ?? $part;
                                    $part = preg_replace('/`([^`\n]+)`/', '<code class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-800 dark:bg-slate-800 dark:text-amber-200">$1</code>', $part) ?? $part;
                                    $part = nl2br($part);
                                @endphp
                                {!! $part !!}
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach

            <template x-if="pendingQuestion !== ''">
                <div class="flex justify-end">
                    <div class="max-w-[84%] rounded-2xl rounded-br-sm bg-gradient-to-br from-amber-500 to-orange-500 px-3.5 py-2.5 text-[13px] font-medium leading-relaxed text-white shadow-xs" x-text="pendingQuestion"></div>
                </div>
            </template>

            {{-- Use wire:loading.flex (no inline display:flex!) so it stays hidden when idle --}}
            <div wire:loading.flex wire:target="send,askExample" class="items-end gap-2">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-xs">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                    </svg>
                </span>
                <div class="flex items-center gap-1.5 rounded-2xl rounded-bl-sm border border-slate-200/90 bg-white px-3.5 py-3 shadow-xs dark:border-white/10 dark:bg-slate-900">
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.3s]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.15s]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500"></span>
                </div>
            </div>
        </div>

        {{-- Quick chips & Composer --}}
        <div class="border-t border-slate-200/80 bg-white p-3 dark:border-white/10 dark:bg-slate-900">
            <template x-if="micHint !== ''">
                <p class="mb-2 rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-medium text-rose-700" x-text="micHint"></p>
            </template>

            <div class="mb-2 flex flex-wrap gap-1.5">
                <button type="button" wire:click="askExample('Tell me about my tasks')" wire:loading.attr="disabled" wire:target="send,askExample" class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-900 transition hover:bg-amber-100">My tasks</button>
                <button type="button" wire:click="askExample('Attendance summary yesterday')" wire:loading.attr="disabled" wire:target="send,askExample" class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-900 transition hover:bg-amber-100">Attendance</button>
                @if ($canAskFees)
                    <button type="button" wire:click="askExample('How much fee was collected today?')" wire:loading.attr="disabled" wire:target="send,askExample" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:border-amber-300 hover:bg-amber-50">Fees</button>
                @endif
                @if ($canAskHomework)
                    <button type="button" wire:click="askExample('Pending homework today')" wire:loading.attr="disabled" wire:target="send,askExample" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:border-amber-300 hover:bg-amber-50">Homework</button>
                @endif
                <button type="button" wire:click="askExample('Show recent exams and top scorers')" wire:loading.attr="disabled" wire:target="send,askExample" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:border-amber-300 hover:bg-amber-50">Exams</button>
            </div>

            <form
                x-ref="widgetForm"
                x-on:submit.prevent="
                    const q = ($refs.widgetInput?.value || '').trim();
                    if (! q) return;
                    pendingQuestion = q;
                    $refs.widgetInput.value = '';
                    $wire.set('message', q, false);
                    $wire.send().finally(() => { pendingQuestion = ''; });
                "
                class="flex items-center gap-1.5 rounded-2xl border border-slate-200 bg-slate-50 p-1 transition focus-within:border-amber-500 focus-within:bg-white focus-within:ring-2 focus-within:ring-amber-500/20 dark:border-white/10 dark:bg-slate-800"
            >
                <input
                    x-ref="widgetInput"
                    type="text"
                    placeholder="Ask TaskBook AI anything…"
                    autocomplete="off"
                    class="min-w-0 flex-1 border-0 bg-transparent px-2.5 py-1.5 text-[13px] text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-0 dark:text-white"
                />
                <button
                    type="button"
                    x-show="supportsVoice"
                    x-on:click="startVoice()"
                    :title="listening ? 'Listening…' : 'Speak your question'"
                    :class="listening ? 'bg-rose-500 text-white animate-pulse' : 'text-slate-500 hover:bg-slate-200/70 dark:text-slate-300'"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl transition"
                    aria-label="Voice input"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                        <line x1="12" y1="19" x2="12" y2="23"/>
                        <line x1="8" y1="23" x2="16" y2="23"/>
                    </svg>
                </button>
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="send,askExample"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-amber-500 to-orange-500 text-white shadow-xs transition hover:opacity-95 disabled:opacity-60"
                    aria-label="Send"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 5l7 7-7 7"/>
                    </svg>
                </button>
            </form>
        </div>
    </div>

    {{-- Aesthetic circular AI launcher tucked in bottom-right --}}
    <button
        type="button"
        x-on:click="toggleInstant()"
        class="crm-ask__launcher"
        :title="isOpen ? 'Minimize TaskBook AI' : 'TaskBook AI'"
        :aria-label="isOpen ? 'Minimize TaskBook AI' : 'Open TaskBook AI'"
    >
        <svg x-show="!isOpen" class="h-5 w-5 text-amber-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
            <path d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z" opacity=".9"/>
        </svg>
        <svg x-show="isOpen" x-cloak class="h-5 w-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
        </svg>
        <span x-show="!isOpen" class="absolute right-0.5 top-0.5 h-2.5 w-2.5 rounded-full border-2 border-slate-900 bg-emerald-400"></span>
    </button>
</div>

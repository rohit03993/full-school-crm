<x-filament-panels::page>
    <div
        class="mx-auto my-2 flex h-[35rem] max-h-[calc(100dvh-11rem)] w-full max-w-xl flex-col overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-xl shadow-slate-200/60 dark:border-white/10 dark:bg-slate-900 dark:shadow-none"
        x-data="{
            pendingQuestion: '',
            copiedIndex: null,
            listening: false,
            supportsVoice: typeof window !== 'undefined' && ('SpeechRecognition' in window || 'webkitSpeechRecognition' in window),
            startVoice() {
                const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
                if (! SR || this.listening) return;
                const rec = new SR();
                rec.lang = 'en-IN';
                rec.interimResults = false;
                rec.maxAlternatives = 1;
                this.listening = true;
                rec.onresult = (e) => {
                    const transcript = e.results?.[0]?.[0]?.transcript?.trim();
                    if (transcript && $refs.askInput) {
                        $refs.askInput.value = transcript;
                        $refs.askForm?.requestSubmit();
                    }
                };
                rec.onerror = () => { this.listening = false; };
                rec.onend = () => { this.listening = false; };
                rec.start();
            }
        }"
        x-on:ask-crm-done.window="pendingQuestion = ''"
    >
        {{-- Chatbot Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 bg-gradient-to-r from-slate-900 via-slate-900 to-slate-800 px-5 py-3.5 text-white">
            <div class="flex items-center gap-3">
                <div class="relative flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-sm">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                        <path d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z" opacity=".85"/>
                    </svg>
                    <span class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-slate-900 bg-emerald-400" title="Online"></span>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-bold tracking-tight text-white">TaskBook AI</h2>
                        <span class="rounded-full bg-amber-500/20 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-amber-300 ring-1 ring-amber-400/30">{{ $roleBadge ?? 'Staff Mode' }}</span>
                    </div>
                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-300">
                        @if ($lastStudentName)
                            <span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            <span>Chatting about <strong class="text-amber-300">{{ $lastStudentName }}</strong></span>
                        @else
                            <span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            <span>Online · Scoped to your assigned classes &amp; permissions</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if ($lastStudentName)
                    <button
                        type="button"
                        wire:click="clearStudentContext"
                        class="inline-flex items-center gap-1 rounded-full border border-white/35 bg-white/15 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-white/25"
                    >
                        <span>⇄</span>
                        <span>Switch student</span>
                    </button>
                @endif
                @if (count($messages) > 1)
                    <button
                        type="button"
                        wire:click="clearChat"
                        class="inline-flex items-center gap-1 rounded-full border border-white/35 bg-white/15 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-white/25"
                    >
                        <span>↺</span>
                        <span>New chat</span>
                    </button>
                @endif
            </div>
        </div>

        {{-- Chat Canvas --}}
        <div
            class="flex-1 space-y-4 overflow-y-auto bg-gradient-to-b from-slate-50 to-slate-100/70 p-4 sm:p-6 dark:from-slate-950 dark:to-slate-900"
            x-data
            x-effect="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
        >
            @foreach ($messages as $msgIndex => $item)
                @php
                    $isUser = ($item['role'] ?? '') === 'user';
                    $rawText = (string) ($item['text'] ?? '');
                    $escaped = e($rawText);
                    $escaped = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
                    $escaped = preg_replace('/`([^`\n]+)`/', '<code class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-800 dark:bg-slate-800 dark:text-amber-200">$1</code>', $escaped) ?? $escaped;
                    $formattedText = preg_replace_callback(
                        '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
                        fn (array $m): string => '<a href="'.$m[2].'" class="mt-1.5 inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-950 transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/20 dark:text-amber-100">'.$m[1].' →</a>',
                        $escaped,
                    ) ?? $escaped;
                @endphp

                <div class="group flex items-end gap-2.5 {{ $isUser ? 'justify-end' : 'justify-start' }}">
                    @unless ($isUser)
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-xs">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                            </svg>
                        </div>
                    @endunless

                    <div class="flex max-w-[82%] flex-col {{ $isUser ? 'items-end' : 'items-start' }}">
                        <div @class([
                            'rounded-2xl px-4 py-3 text-sm leading-relaxed whitespace-pre-line shadow-xs',
                            'rounded-br-sm bg-gradient-to-br from-amber-500 to-amber-600 font-medium text-white shadow-amber-500/20' => $isUser,
                            'rounded-bl-sm border border-slate-200/90 bg-white text-slate-800 dark:border-white/10 dark:bg-slate-900 dark:text-slate-100' => ! $isUser,
                        ])>{!! $formattedText !!}</div>

                        @unless ($isUser)
                            <div class="mt-1 flex items-center gap-2 px-1 opacity-0 transition-opacity group-hover:opacity-100">
                                <button
                                    type="button"
                                    x-on:click="navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($rawText) }}); copiedIndex = {{ $msgIndex }}; setTimeout(() => { if (copiedIndex === {{ $msgIndex }}) copiedIndex = null }, 1500)"
                                    class="text-[11px] font-medium text-slate-400 transition hover:text-amber-600 dark:hover:text-amber-400"
                                >
                                    <span x-show="copiedIndex !== {{ $msgIndex }}">Copy</span>
                                    <span x-show="copiedIndex === {{ $msgIndex }}" class="text-emerald-600 dark:text-emerald-400">Copied ✓</span>
                                </button>
                            </div>
                        @endunless
                    </div>
                </div>
            @endforeach

            {{-- Starter Prompt Cards when chat is fresh --}}
            @if (count($messages) <= 1)
                <div class="mt-2 grid grid-cols-1 gap-2.5 pl-10 sm:grid-cols-2">
                    @php
                        $starterCards = [
                            ['icon' => '📊', 'title' => 'Attendance Summary', 'prompt' => ($suggestions[1] ?? 'Attendance summary yesterday')],
                            ['icon' => '📝', 'title' => 'Homework & Classes', 'prompt' => ($suggestions[3] ?? 'Pending homework today')],
                            ['icon' => '🏆', 'title' => 'Exams & Toppers', 'prompt' => 'Show recent exams and top scorers'],
                            ['icon' => '✅', 'title' => 'My Tasks & Follow-ups', 'prompt' => ($suggestions[2] ?? 'Tell me about my tasks')],
                        ];
                    @endphp
                    @foreach ($starterCards as $card)
                        <button
                            type="button"
                            wire:click="askExample({{ \Illuminate\Support\Js::from($card['prompt']) }})"
                            wire:loading.attr="disabled"
                            class="flex items-start gap-3 rounded-2xl border border-slate-200/90 bg-white/90 p-3 text-left shadow-xs transition hover:-translate-y-0.5 hover:border-amber-400 hover:bg-amber-50/50 dark:border-white/10 dark:bg-slate-900/90 dark:hover:border-amber-500/50"
                        >
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-500/10 text-base">{{ $card['icon'] }}</span>
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-800 dark:text-slate-100">{{ $card['title'] }}</div>
                                <div class="mt-0.5 truncate text-[11px] text-slate-500 dark:text-slate-400">{{ $card['prompt'] }}</div>
                            </div>
                        </button>
                    @endforeach
                </div>
            @endif

            {{-- Optimistic pending user bubble --}}
            <template x-if="pendingQuestion !== ''">
                <div class="flex items-end justify-end gap-2.5">
                    <div class="max-w-[82%] rounded-2xl rounded-br-sm bg-gradient-to-br from-amber-500 to-amber-600 px-4 py-3 text-sm font-medium text-white shadow-xs shadow-amber-500/20 whitespace-pre-line" x-text="pendingQuestion"></div>
                </div>
            </template>

            {{-- Animated 3-dot Chatbot Typing Indicator --}}
            <div wire:loading.flex wire:target="send,askExample" class="items-end gap-2.5">
                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-xs">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                    </svg>
                </div>
                <div class="flex items-center gap-1.5 rounded-2xl rounded-bl-sm border border-slate-200/90 bg-white px-4 py-3.5 shadow-xs dark:border-white/10 dark:bg-slate-900">
                    <span class="h-2 w-2 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.3s]"></span>
                    <span class="h-2 w-2 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.15s]"></span>
                    <span class="h-2 w-2 animate-bounce rounded-full bg-amber-500"></span>
                </div>
            </div>
        </div>

        {{-- Chatbot Footer & Composer --}}
        <div class="border-t border-slate-200/80 bg-white px-4 py-3.5 sm:px-5 dark:border-white/10 dark:bg-slate-900">
            <div class="mb-2.5 flex flex-wrap gap-1.5">
                @foreach (($suggestions ?: ['Tell me about my tasks', 'Attendance summary yesterday', 'Pending homework today']) as $promptChip)
                    <button
                        type="button"
                        wire:click="askExample({{ \Illuminate\Support\Js::from($promptChip) }})"
                        wire:loading.attr="disabled"
                        class="rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-[11px] font-semibold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 hover:text-amber-900 dark:border-white/10 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-amber-500/50"
                    >
                        {{ $promptChip }}
                    </button>
                @endforeach
            </div>

            <form
                x-ref="askForm"
                x-on:submit.prevent="
                    const q = ($refs.askInput?.value || '').trim();
                    if (! q) return;
                    pendingQuestion = q;
                    $refs.askInput.value = '';
                    $wire.set('message', q, false);
                    $wire.send().finally(() => { pendingQuestion = ''; });
                "
                class="flex items-center gap-2 rounded-2xl border border-slate-200 bg-slate-50 p-1.5 transition focus-within:border-amber-500 focus-within:bg-white focus-within:ring-2 focus-within:ring-amber-500/20 dark:border-white/10 dark:bg-slate-800 dark:focus-within:bg-slate-900"
            >
                <input
                    x-ref="askInput"
                    type="text"
                    placeholder="Ask TaskBook AI anything — student attendance, fees, marks, homework, or tasks…"
                    class="w-full border-0 bg-transparent px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-0 dark:text-white"
                    autocomplete="off"
                />
                <button
                    type="button"
                    x-show="supportsVoice"
                    x-on:click="startVoice()"
                    :title="listening ? 'Listening…' : 'Speak your question'"
                    :class="listening ? 'bg-rose-500 text-white animate-pulse' : 'text-slate-500 hover:bg-slate-200/70 dark:text-slate-300 dark:hover:bg-slate-700'"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl transition"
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
                    class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 px-4 text-sm font-semibold text-white shadow-xs transition hover:from-amber-600 hover:to-orange-600 disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="send,askExample">Send ↑</span>
                    <span wire:loading wire:target="send,askExample">…</span>
                </button>
            </form>
        </div>
    </div>
</x-filament-panels::page>

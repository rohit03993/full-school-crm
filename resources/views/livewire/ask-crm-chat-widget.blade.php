<div
    class="crm-ask"
    x-on:taskbook-ai-toggle.window="toggleInstant()"
    x-data="{
        isOpen: @entangle('open'),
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
                if (transcript && $refs.widgetInput) {
                    $refs.widgetInput.value = transcript;
                    $refs.widgetForm?.requestSubmit();
                }
            };
            rec.onerror = () => { this.listening = false; };
            rec.onend = () => { this.listening = false; };
            rec.start();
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
        <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.8rem 0.95rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;">
            <div style="display:flex;align-items:center;gap:0.6rem;min-width:0;">
                <div style="position:relative;display:flex;align-items:center;justify-content:center;width:2.1rem;height:2.1rem;border-radius:0.75rem;background:rgba(255,255,255,0.22);font-size:1rem;flex-shrink:0;">
                    <span>✨</span>
                    <span style="position:absolute;bottom:-1px;right:-1px;width:8px;height:8px;border-radius:999px;background:#34d399;border:2px solid #f59e0b;"></span>
                </div>
                <div style="min-width:0;">
                    <p style="margin:0;font-size:0.875rem;font-weight:700;letter-spacing:-0.01em;">TaskBook AI</p>
                    <p style="margin:0;font-size:0.7rem;opacity:.92;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                        @if ($lastStudentName)
                            Focused: {{ $lastStudentName }}
                        @else
                            Online · Ready to help
                        @endif
                    </p>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:0.25rem;flex-shrink:0;">
                @if ($lastStudentName)
                    <button
                        type="button"
                        wire:click="clearStudentContext"
                        wire:loading.attr="disabled"
                        wire:target="clearStudentContext"
                        style="border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.15);color:#fff;padding:0.22rem 0.45rem;border-radius:999px;font-size:0.65rem;font-weight:700;cursor:pointer;"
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
                        style="border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.15);color:#fff;padding:0.22rem 0.45rem;border-radius:999px;font-size:0.65rem;font-weight:700;cursor:pointer;"
                        title="Start a new chat"
                    >
                        New
                    </button>
                @endif
                <button
                    type="button"
                    x-on:click="isOpen = false"
                    style="border:0;background:rgba(255,255,255,.15);color:#fff;width:1.65rem;height:1.65rem;border-radius:0.5rem;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:0.85rem;font-weight:700;"
                    title="Minimize"
                    aria-label="Minimize TaskBook AI"
                >
                    −
                </button>
                <button
                    type="button"
                    wire:click="close"
                    x-on:click="isOpen = false"
                    style="border:0;background:rgba(255,255,255,.15);color:#fff;width:1.65rem;height:1.65rem;border-radius:0.5rem;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:0.75rem;"
                    title="End chat session"
                    aria-label="End chat and close session"
                >
                    ✕
                </button>
            </div>
        </div>

        {{-- Messages --}}
        <div
            id="ask-crm-messages"
            x-on:ask-crm-scroll-bottom.window="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
            style="flex:1;overflow-y:auto;padding:0.85rem;display:flex;flex-direction:column;gap:0.65rem;background:linear-gradient(180deg,#f8fafc,#f1f5f9);"
        >
            @foreach ($messages as $index => $item)
                @php
                    $isUser = $item['role'] === 'user';
                    $rawText = (string) ($item['text'] ?? '');
                    $chunks = preg_split('/(\[[^\]]+\]\([^)]+\))/', $rawText, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
                @endphp
                <div
                    wire:key="ask-crm-w-msg-{{ $index }}"
                    style="display:flex;align-items:flex-end;gap:0.4rem;justify-content:{{ $isUser ? 'flex-end' : 'flex-start' }};"
                >
                    @unless ($isUser)
                        <span style="width:1.5rem;height:1.5rem;border-radius:0.55rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;display:flex;align-items:center;justify-content:center;font-size:0.65rem;flex-shrink:0;">✨</span>
                    @endunless
                    <div style="max-width:85%;border-radius:1rem;{{ $isUser ? 'border-bottom-right-radius:0.25rem;' : 'border-bottom-left-radius:0.25rem;' }}padding:0.6rem 0.8rem;font-size:0.8125rem;line-height:1.45;white-space:normal;background:{{ $isUser ? 'linear-gradient(135deg,#f59e0b,#d97706)' : '#fff' }};color:{{ $isUser ? '#fff' : '#0f172a' }};border:{{ $isUser ? '0' : '1px solid #e2e8f0' }};box-shadow:0 1px 2px rgba(15,23,42,0.05);">
                        @foreach ($chunks as $chunk)
                            @if (preg_match('/^\[(.+)\]\((.+)\)$/', $chunk, $link) && preg_match('#^(/|https?://)#i', trim($link[2])))
                                <a href="{{ trim($link[2]) }}" target="_blank" rel="noopener noreferrer" style="color:{{ $isUser ? '#fff' : '#b45309' }};font-weight:700;text-decoration:underline;">{{ $link[1] }}</a>
                            @else
                                @php
                                    $part = e($chunk);
                                    $part = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $part) ?? $part;
                                    $part = preg_replace('/`([^`\n]+)`/', '<code style="background:#f1f5f9;padding:1px 5px;border-radius:4px;font-size:0.75rem;font-weight:600;color:#0f172a;">$1</code>', $part) ?? $part;
                                    $part = nl2br($part);
                                @endphp
                                {!! $part !!}
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach

            <template x-if="pendingQuestion !== ''">
                <div style="display:flex;justify-content:flex-end;">
                    <div style="max-width:85%;border-radius:1rem;border-bottom-right-radius:0.25rem;padding:0.6rem 0.8rem;font-size:0.8125rem;line-height:1.45;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;box-shadow:0 1px 2px rgba(15,23,42,0.05);" x-text="pendingQuestion"></div>
                </div>
            </template>

            <div wire:loading wire:target="send,askExample" style="display:flex;align-items:flex-end;gap:0.4rem;justify-content:flex-start;">
                <span style="width:1.5rem;height:1.5rem;border-radius:0.55rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;display:flex;align-items:center;justify-content:center;font-size:0.65rem;flex-shrink:0;">✨</span>
                <div style="border-radius:1rem;border-bottom-left-radius:0.25rem;padding:0.6rem 0.85rem;font-size:0.8125rem;background:#fff;border:1px solid #e2e8f0;color:#64748b;display:flex;align-items:center;gap:4px;">
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.3s]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.15s]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500"></span>
                </div>
            </div>
        </div>

        {{-- Quick chips & Composer --}}
        <div style="border-top:1px solid #e2e8f0;padding:0.65rem 0.75rem;background:#fff;">
            <div style="display:flex;flex-wrap:wrap;gap:0.35rem;margin-bottom:0.5rem;">
                <button type="button" wire:click="askExample('Tell me about my tasks')" wire:loading.attr="disabled" wire:target="send,askExample" style="border:1px solid #fde68a;border-radius:999px;background:#fffbeb;color:#92400e;padding:0.2rem 0.55rem;font-size:0.65rem;font-weight:700;cursor:pointer;">My tasks</button>
                <button type="button" wire:click="askExample('Attendance summary yesterday')" wire:loading.attr="disabled" wire:target="send,askExample" style="border:1px solid #fde68a;border-radius:999px;background:#fffbeb;color:#92400e;padding:0.2rem 0.55rem;font-size:0.65rem;font-weight:700;cursor:pointer;">Attendance</button>
                @if ($canAskFees)
                    <button type="button" wire:click="askExample('How much fee was collected today?')" wire:loading.attr="disabled" wire:target="send,askExample" style="border:1px solid #e2e8f0;border-radius:999px;background:#f8fafc;color:#334155;padding:0.2rem 0.55rem;font-size:0.65rem;font-weight:700;cursor:pointer;">Fees</button>
                @endif
                @if ($canAskHomework)
                    <button type="button" wire:click="askExample('Pending homework today')" wire:loading.attr="disabled" wire:target="send,askExample" style="border:1px solid #e2e8f0;border-radius:999px;background:#f8fafc;color:#334155;padding:0.2rem 0.55rem;font-size:0.65rem;font-weight:700;cursor:pointer;">Homework</button>
                @endif
                <button type="button" wire:click="askExample('Show recent exams and top scorers')" wire:loading.attr="disabled" wire:target="send,askExample" style="border:1px solid #e2e8f0;border-radius:999px;background:#f8fafc;color:#334155;padding:0.2rem 0.55rem;font-size:0.65rem;font-weight:700;cursor:pointer;">Exams</button>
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
                style="display:flex;align-items:center;gap:0.4rem;border:1px solid #e2e8f0;border-radius:1rem;padding:0.25rem 0.25rem 0.25rem 0.65rem;background:#f8fafc;"
            >
                <input
                    x-ref="widgetInput"
                    type="text"
                    placeholder="Ask TaskBook AI anything…"
                    autocomplete="off"
                    style="flex:1;min-width:0;border:0;background:transparent;padding:0.4rem 0.25rem;font-size:0.85rem;color:#0f172a;outline:none;"
                />
                <button
                    type="button"
                    x-show="supportsVoice"
                    x-on:click="startVoice()"
                    :title="listening ? 'Listening…' : 'Speak your question'"
                    :style="listening ? 'height:2.1rem;width:2.1rem;border:0;border-radius:0.75rem;background:#ef4444;color:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:0.9rem;' : 'height:2.1rem;width:2.1rem;border:0;border-radius:0.75rem;background:transparent;color:#64748b;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:0.95rem;'"
                    aria-label="Voice input"
                >
                    🎙️
                </button>
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="send,askExample"
                    style="height:2.15rem;width:2.15rem;border:0;border-radius:0.75rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;"
                    aria-label="Send"
                >
                    ↑
                </button>
            </form>
        </div>
    </div>

    {{-- Compact round FAB on desktop; opens instantly on click --}}
    <button
        type="button"
        x-on:click="toggleInstant()"
        class="crm-ask__launcher"
        :title="isOpen ? 'Minimize TaskBook AI' : 'TaskBook AI'"
        :aria-label="isOpen ? 'Minimize TaskBook AI' : 'Open TaskBook AI'"
    >
        <span x-show="!isOpen" aria-hidden="true" style="font-size:1.1rem;line-height:1;">✨</span>
        <span x-show="isOpen" x-cloak aria-hidden="true" style="font-size:0.95rem;line-height:1;">✕</span>
        <span x-show="!isOpen" style="position:absolute;top:2px;right:2px;width:9px;height:9px;border-radius:999px;background:#34d399;border:2px solid #fff;"></span>
    </button>
</div>

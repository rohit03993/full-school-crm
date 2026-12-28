<div class="crm-ask">
    @if ($open)
        <div wire:key="ask-crm-panel" class="crm-ask__panel" style="border-radius:1.25rem;overflow:hidden;box-shadow:0 20px 45px -12px rgba(15,23,42,0.28);">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:0.5rem;padding:0.75rem 0.9rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;">
                <div style="display:flex;align-items:center;gap:0.55rem;min-width:0;">
                    <div style="position:relative;display:flex;align-items:center;justify-content:center;width:2rem;height:2rem;border-radius:0.75rem;background:rgba(255,255,255,0.22);font-size:0.95rem;flex-shrink:0;">
                        <span>✨</span>
                        <span style="position:absolute;bottom:-1px;right:-1px;width:8px;height:8px;border-radius:999px;background:#34d399;border:2px solid #f59e0b;"></span>
                    </div>
                    <div style="min-width:0;">
                        <p style="margin:0;font-size:0.875rem;font-weight:700;letter-spacing:-0.01em;">TaskBook AI</p>
                        <p style="margin:0;font-size:0.7rem;opacity:.92;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            @if ($lastStudentName)
                                Chatting about: {{ $lastStudentName }}
                            @else
                                Online · Ask about students, fees, marks
                            @endif
                        </p>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:0.25rem;flex-shrink:0;">
                    @if (count($messages) > 1)
                        <button
                            type="button"
                            wire:click="clearChat"
                            wire:loading.attr="disabled"
                            wire:target="clearChat"
                            style="border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.15);color:#fff;padding:0.25rem 0.5rem;border-radius:999px;font-size:0.65rem;font-weight:700;cursor:pointer;"
                            title="Clear chat history and start fresh"
                        >
                            New chat
                        </button>
                    @endif
                    @if ($lastStudentName)
                        <button
                            type="button"
                            wire:click="clearStudentContext"
                            wire:loading.attr="disabled"
                            wire:target="clearStudentContext"
                            style="border:1px solid rgba(255,255,255,.45);background:rgba(255,255,255,.15);color:#fff;padding:0.25rem 0.5rem;border-radius:999px;font-size:0.65rem;font-weight:700;cursor:pointer;"
                            title="Clear student context and ask about someone else"
                        >
                            Switch
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="close"
                        style="border:0;background:rgba(255,255,255,.12);color:#fff;width:1.65rem;height:1.65rem;border-radius:0.5rem;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:0.8rem;"
                        aria-label="End chat and close session"
                    >
                        ✕
                    </button>
                </div>
            </div>

            <div
                id="ask-crm-messages"
                x-data
                x-on:ask-crm-scroll-bottom.window="$el.scrollTop = $el.scrollHeight"
                style="flex:1;overflow-y:auto;padding:0.85rem;display:flex;flex-direction:column;gap:0.65rem;background:linear-gradient(180deg,#f8fafc,#f1f5f9);"
            >
                @foreach ($messages as $index => $item)
                    @php
                        $isUser = $item['role'] === 'user';
                        $chunks = preg_split('/(\[[^\]]+\]\([^)]+\))/', (string) ($item['text'] ?? ''), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
                    @endphp
                    <div
                        wire:key="ask-crm-w-msg-{{ $index }}"
                        style="display:flex;align-items:flex-end;gap:0.4rem;justify-content:{{ $isUser ? 'flex-end' : 'flex-start' }};"
                    >
                        @unless ($isUser)
                            <span style="width:1.5rem;height:1.5rem;border-radius:0.55rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;display:flex;align-items:center;justify-content:center;font-size:0.65rem;flex-shrink:0;">✨</span>
                        @endunless
                        <div style="max-width:86%;border-radius:1rem;{{ $isUser ? 'border-bottom-right-radius:0.25rem;' : 'border-bottom-left-radius:0.25rem;' }}padding:0.6rem 0.8rem;font-size:0.8125rem;line-height:1.45;white-space:normal;background:{{ $isUser ? 'linear-gradient(135deg,#f59e0b,#d97706)' : '#fff' }};color:{{ $isUser ? '#fff' : '#0f172a' }};border:{{ $isUser ? '0' : '1px solid #e2e8f0' }};box-shadow:0 1px 2px rgba(15,23,42,0.05);">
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

                @if ($isSending)
                    <div wire:key="ask-crm-typing" style="display:flex;align-items:flex-end;gap:0.4rem;justify-content:flex-start;">
                        <span style="width:1.5rem;height:1.5rem;border-radius:0.55rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;display:flex;align-items:center;justify-content:center;font-size:0.65rem;flex-shrink:0;">✨</span>
                        <div style="border-radius:1rem;border-bottom-left-radius:0.25rem;padding:0.6rem 0.85rem;font-size:0.8125rem;background:#fff;border:1px solid #e2e8f0;color:#64748b;">
                            Thinking…
                        </div>
                    </div>
                @endif
            </div>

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

                <form wire:submit="send" style="display:flex;align-items:center;gap:0.45rem;border:1px solid #e2e8f0;border-radius:1rem;padding:0.25rem 0.25rem 0.25rem 0.6rem;background:#f8fafc;">
                    <input
                        type="text"
                        wire:model="message"
                        placeholder="Ask TaskBook AI anything…"
                        wire:loading.attr="disabled"
                        wire:target="send,askExample"
                        autocomplete="off"
                        style="flex:1;border:0;background:transparent;padding:0.4rem 0.25rem;font-size:0.85rem;color:#0f172a;outline:none;"
                    />
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="send,askExample"
                        style="height:2.15rem;width:2.15rem;border:0;border-radius:0.75rem;background:linear-gradient(135deg,#f59e0b,#ea580c);color:#fff;font-weight:700;cursor:pointer;opacity:{{ $isSending ? '0.6' : '1' }};display:flex;align-items:center;justify-content:center;"
                        aria-label="Send"
                    >
                        ↑
                    </button>
                </form>
            </div>
        </div>
    @endif

    {{-- Compact round FAB on desktop; hidden on phones/tablets where bottom nav handles it --}}
    <button
        type="button"
        wire:click="toggle"
        class="crm-ask__launcher"
        title="{{ $open ? 'Close TaskBook AI' : ($hasActiveSession ? 'Resume TaskBook AI' : 'TaskBook AI') }}"
        aria-label="{{ $open ? 'Close TaskBook AI' : ($hasActiveSession ? 'Resume TaskBook AI chat' : 'Open TaskBook AI') }}"
    >
        @if ($open)
            <span aria-hidden="true" style="font-size:0.95rem;line-height:1;">✕</span>
        @else
            <span aria-hidden="true" style="font-size:1.1rem;line-height:1;">✨</span>
            <span style="position:absolute;top:2px;right:2px;width:9px;height:9px;border-radius:999px;background:#34d399;border:2px solid #fff;"></span>
        @endif
    </button>
</div>

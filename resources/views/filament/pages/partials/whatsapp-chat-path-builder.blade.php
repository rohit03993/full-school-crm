@php
    $buttons = $chatButtons ?? [];
    $previewWord = trim((string) ($flowWord ?? ''));
@endphp

<div class="crm-flow__topbar" @if($editingId ?? null) wire:poll.30s="autoSaveDraft" @endif>
    <div class="crm-flow__topbar-left">
        <button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
        <h2 class="crm-flow__topbar-title">{{ trim((string) ($flowName ?? '')) !== '' ? $flowName : 'New WhatsApp flow' }}</h2>
        @if ($previewWord !== '')
            <span class="crm-flow__chip">{{ $previewWord }}</span>
        @endif
        @if ($lastAutoSavedAt ?? null)
            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">Auto-saved {{ $lastAutoSavedAt }}</span>
        @endif
    </div>
    <div class="crm-flow__actions">
        <button type="button" wire:click="openGuide" class="crm-flow__ghost">
            ? Guide
        </button>
        <button type="button" wire:click="openSimulator" class="crm-flow__ghost">
            Test Chat
        </button>
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost">
            <span wire:loading.remove wire:target="save">Save draft</span>
            <span wire:loading wire:target="save">Saving…</span>
        </button>
        <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish" class="crm-flow__btn">
            <span wire:loading.remove wire:target="publish">Put this on WhatsApp</span>
            <span wire:loading wire:target="publish">Turning on…</span>
        </button>
    </div>
</div>

@if (is_array($funnelStats ?? null) && (($funnelStats['started'] ?? 0) > 0))
    <div style="display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:0.65rem; margin-bottom:0.85rem; padding:0.75rem 0.9rem; border-radius:0.9rem; border:1px solid #e2e8f0; background:#f8fafc;">
        <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#64748b;">Started</div><div style="font-size:1.15rem; font-weight:800; color:#0f172a;">{{ $funnelStats['started'] }}</div></div>
        <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#64748b;">Tapped Button</div><div style="font-size:1.15rem; font-weight:800; color:#0f172a;">{{ $funnelStats['engaged'] }}</div></div>
        <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#047857;">Completed</div><div style="font-size:1.15rem; font-weight:800; color:#047857;">{{ $funnelStats['completed'] }} ({{ $funnelStats['conversion_rate'] }}%)</div></div>
        <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#b45309;">Handoffs</div><div style="font-size:1.15rem; font-weight:800; color:#b45309;">{{ $funnelStats['handoff'] }}</div></div>
    </div>
@endif

@include('filament.pages.partials.whatsapp-chat-canvas', ['buttons' => $buttons, 'buttonStats' => $this->buttonStats(), 'triggerConflicts' => $this->findTriggerConflicts()])

@if ($showGuideModal ?? false)
    <div style="position:fixed; inset:0; z-index:9999; display:flex; align-items:center; justify-content:center; background:rgba(15,23,42,0.55); padding:16px;" wire:click.self="closeGuide">
        <div style="width:100%; max-width:580px; overflow:hidden; border-radius:16px; border:1px solid #e2e8f0; background:#ffffff; box-shadow:0 25px 50px -12px rgba(15,23,42,0.35);">
            <div style="display:flex; align-items:center; justify-content:space-between; border-bottom:1px solid #e2e8f0; background:#f8fafc; padding:14px 20px;">
                <div>
                    <h3 style="margin:0; font-size:15px; font-weight:700; color:#0f172a;">How WhatsApp Flow Builder Works</h3>
                    <p style="margin:2px 0 0; font-size:11px; color:#64748b;">Quick 4-step guide for creating coaching &amp; admission flows</p>
                </div>
                <button type="button" wire:click="closeGuide" style="border:0; border-radius:8px; background:#e2e8f0; padding:4px 10px; font-size:12px; font-weight:700; color:#334155; cursor:pointer;">✕</button>
            </div>
            <div style="max-height:70vh; overflow-y:auto; padding:20px; font-size:12px; color:#334155; display:flex; flex-direction:column; gap:12px;">
                <div style="border-radius:12px; border:1px solid #e2e8f0; background:#f8fafc; padding:12px;">
                    <div style="font-weight:700; color:#0f172a;">Step 1 · When Parent Sends (Trigger)</div>
                    <p style="margin:4px 0 0; color:#475569;">Set a short <strong>Trigger word</strong> (e.g. <code>jee2027</code>) and optional <strong>Or contains</strong> keywords (e.g. <code>iit jee, coaching fees</code>). If a parent sends any of those words, this flow starts automatically. If another flow already uses that word, you'll see a live warning.</p>
                </div>
                <div style="border-radius:12px; border:1px solid #bfdbfe; background:#eff6ff; padding:12px;">
                    <div style="font-weight:700; color:#172554;">Step 2 · Bot Sends Welcome + Options</div>
                    <p style="margin:4px 0 0; color:#475569;">Write your welcome message and add up to <strong>10 options</strong>. WhatsApp automatically shows <strong>Reply Buttons</strong> for 1–3 options and an <strong>Interactive List</strong> for 4–10 options.</p>
                </div>
                <div style="border-radius:12px; border:1px solid #a7f3d0; background:#ecfdf5; padding:12px;">
                    <div style="font-weight:700; color:#064e3b;">Step 3 · What Each Button Does</div>
                    <ul style="margin:6px 0 0; padding-left:18px; color:#475569; display:flex; flex-direction:column; gap:4px;">
                        <li><strong>Ask questions &amp; save lead:</strong> Asks up to 20 questions one-by-one (with optional <em>If / Else Rules</em> for marks/city) and saves a Lead in CRM.</li>
                        <li><strong>Open sub-buttons:</strong> Opens a nested menu (e.g. <em>IIT-JEE → Class 11 / Class 12 / Dropper</em>).</li>
                        <li><strong>Office handoff:</strong> Sends a reply and hands the chat to your team.</li>
                        <li><strong>Jump to another Flow:</strong> Connects directly to another flow (e.g. reuse your <em>JEE Foundation</em> flow from multiple menus).</li>
                    </ul>
                </div>
                <div style="border-radius:12px; border:1px solid #fde68a; background:#fffbeb; padding:12px;">
                    <div style="font-weight:700; color:#78350f;">Step 4 · Test, Publish &amp; Idle Nudge</div>
                    <p style="margin:4px 0 0; color:#475569;">Click <strong>Test Chat</strong> anytime to dry-run the flow in a phone preview, use <strong>Settings &amp; Idle Reminder</strong> to tag Lead Stream / Counselor / Nudge, and click <strong>Put this on WhatsApp</strong> to make it live.</p>
                </div>
            </div>
            <div style="border-top:1px solid #e2e8f0; background:#f8fafc; padding:12px 20px; text-align:right;">
                <button type="button" wire:click="closeGuide" style="border:0; border-radius:10px; background:#0f172a; padding:8px 18px; font-size:12px; font-weight:700; color:#ffffff; cursor:pointer;">Got it</button>
            </div>
        </div>
    </div>
@endif

@if ($showSimulatorModal ?? false)
    <div style="position:fixed; inset:0; z-index:9999; display:flex; align-items:center; justify-content:center; background:rgba(15,23,42,0.55); padding:16px;" wire:click.self="closeSimulator">
        <div style="display:flex; height:580px; width:100%; max-width:390px; flex-direction:column; overflow:hidden; border-radius:24px; border:1px solid #cbd5e1; background:#efeae2; box-shadow:0 25px 50px -12px rgba(15,23,42,0.35);">
            <div style="display:flex; align-items:center; justify-content:space-between; background:#075e54; padding:12px 16px; color:#ffffff;">
                <div style="min-width:0;">
                    <div style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:14px; font-weight:700;">{{ $simFlowName }}</div>
                    <div style="font-size:10px; color:#d1fae5;">In-Browser Flow Simulator (dry-run)</div>
                </div>
                <div style="display:flex; align-items:center; gap:8px;">
                    <button type="button" wire:click="openSimulator" style="border:0; border-radius:8px; background:rgba(255,255,255,0.18); padding:4px 10px; font-size:11px; font-weight:600; color:#fff; cursor:pointer;">Reset</button>
                    <button type="button" wire:click="closeSimulator" style="border:0; border-radius:8px; background:rgba(255,255,255,0.18); padding:4px 10px; font-size:11px; font-weight:600; color:#fff; cursor:pointer;">✕</button>
                </div>
            </div>

            <div style="flex:1; overflow-y:auto; padding:12px; display:flex; flex-direction:column; gap:10px;">
                @foreach ($simMessages as $msg)
                    <div style="display:flex; justify-content:{{ $msg['from'] === 'user' ? 'flex-end' : 'flex-start' }};">
                        <div style="max-width:85%; border-radius:16px; padding:8px 12px; font-size:12px; box-shadow:0 1px 2px rgba(0,0,0,0.08); background:{{ $msg['from'] === 'user' ? '#d9fdd3' : '#ffffff' }}; color:#0f172a;">
                            <div style="white-space:pre-line;">{{ $msg['text'] }}</div>
                            @if (! empty($msg['badges']))
                                <div style="margin-top:6px; display:flex; flex-wrap:wrap; gap:4px;">
                                    @foreach ($msg['badges'] as $badge)
                                        <span style="border-radius:4px; background:#fef3c7; padding:2px 6px; font-size:10px; font-weight:600; color:#92400e;">{{ $badge }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach

                @if (! empty($simButtons))
                    <div style="display:flex; flex-direction:column; gap:6px; padding-top:4px;">
                        @foreach ($simButtons as $sBtn)
                            <button
                                type="button"
                                wire:click="simTapOption('{{ $sBtn['path'] }}')"
                                style="display:block; width:100%; border-radius:12px; border:1px solid #6ee7b7; background:#ffffff; padding:8px 12px; text-align:center; font-size:12px; font-weight:600; color:#075e54; cursor:pointer;"
                            >
                                {{ $sBtn['title'] }}
                            </button>
                        @endforeach
                    </div>
                @endif
                @if (! empty($simChoices))
                    <div style="display:flex; flex-wrap:wrap; gap:6px; padding-top:4px;">
                        @foreach ($simChoices as $choice)
                            <button
                                type="button"
                                wire:click="simTapChoice({{ \Illuminate\Support\Js::from($choice) }})"
                                style="border-radius:9999px; border:1px solid #6ee7b7; background:#ffffff; padding:6px 12px; font-size:11.5px; font-weight:600; color:#075e54; cursor:pointer;"
                            >
                                {{ $choice }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <form wire:submit="simSendText" style="display:flex; align-items:center; gap:8px; border-top:1px solid #e2e8f0; background:#ffffff; padding:10px 12px;">
                <input
                    type="text"
                    wire:model="simInput"
                    @disabled($simDone ?? false)
                    placeholder="{{ ($simDone ?? false) ? 'Simulation finished — click Reset' : 'Type an answer or option…' }}"
                    style="flex:1; border-radius:9999px; border:1px solid #cbd5e1; background:#f8fafc; padding:6px 12px; font-size:12px;"
                />
                <button type="submit" @disabled($simDone ?? false) style="border:0; border-radius:9999px; background:#075e54; padding:6px 14px; font-size:12px; font-weight:700; color:#ffffff; cursor:pointer;">
                    Send
                </button>
            </form>
        </div>
    </div>
@endif

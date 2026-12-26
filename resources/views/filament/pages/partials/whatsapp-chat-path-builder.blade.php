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

@include('filament.pages.partials.whatsapp-chat-canvas', ['buttons' => $buttons, 'buttonStats' => $this->buttonStats()])

@if ($showSimulatorModal ?? false)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
        <div class="flex h-[580px] w-full max-w-sm flex-col overflow-hidden rounded-3xl border border-slate-300 bg-[#efeae2] shadow-2xl">
            <div class="flex items-center justify-between bg-[#075e54] px-4 py-3 text-white">
                <div class="min-w-0">
                    <div class="truncate text-sm font-bold">{{ $simFlowName }}</div>
                    <div class="text-[10px] text-emerald-100">In-Browser Flow Simulator (dry-run)</div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="openSimulator" class="rounded-lg bg-white/15 px-2.5 py-1 text-[11px] font-semibold hover:bg-white/25">Reset</button>
                    <button type="button" wire:click="closeSimulator" class="rounded-lg bg-white/15 px-2.5 py-1 text-[11px] font-semibold hover:bg-white/25">✕</button>
                </div>
            </div>

            <div class="flex-1 space-y-2.5 overflow-y-auto p-3">
                @foreach ($simMessages as $msg)
                    <div class="flex {{ $msg['from'] === 'user' ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[85%] rounded-2xl px-3 py-2 text-xs shadow-xs {{ $msg['from'] === 'user' ? 'bg-[#d9fdd3] text-slate-900' : 'bg-white text-slate-800' }}">
                            <div class="whitespace-pre-line">{{ $msg['text'] }}</div>
                            @if (! empty($msg['badges']))
                                <div class="mt-1.5 flex flex-wrap gap-1">
                                    @foreach ($msg['badges'] as $badge)
                                        <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800">{{ $badge }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach

                @if (! empty($simButtons))
                    <div class="space-y-1.5 pt-1">
                        @foreach ($simButtons as $sBtn)
                            <button
                                type="button"
                                wire:click="simTapOption('{{ $sBtn['path'] }}')"
                                class="block w-full rounded-xl border border-emerald-300 bg-white px-3 py-2 text-center text-xs font-semibold text-[#075e54] shadow-xs transition hover:bg-emerald-50"
                            >
                                {{ $sBtn['title'] }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <form wire:submit="simSendText" class="flex items-center gap-2 border-t border-slate-200 bg-white px-3 py-2.5">
                <input
                    type="text"
                    wire:model="simInput"
                    @disabled($simDone ?? false)
                    placeholder="{{ ($simDone ?? false) ? 'Simulation finished — click Reset' : 'Type an answer or option…' }}"
                    class="flex-1 rounded-full border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs focus:border-emerald-500 focus:outline-none"
                />
                <button type="submit" @disabled($simDone ?? false) class="rounded-full bg-[#075e54] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#064e46] disabled:opacity-50">
                    Send
                </button>
            </form>
        </div>
    </div>
@endif

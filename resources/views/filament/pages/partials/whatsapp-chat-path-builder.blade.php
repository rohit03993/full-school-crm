@php
    $buttons = $chatButtons ?? [];
    $previewWord = trim((string) ($flowWord ?? ''));
@endphp

<div class="crm-flow__topbar">
    <div class="crm-flow__topbar-left">
        <button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
        <h2 class="crm-flow__topbar-title">{{ trim((string) ($flowName ?? '')) !== '' ? $flowName : 'New WhatsApp flow' }}</h2>
        @if ($previewWord !== '')
            <span class="crm-flow__chip">{{ $previewWord }}</span>
        @endif
    </div>
    <div class="crm-flow__actions">
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost">
            <span wire:loading.remove wire:target="save">Save here only</span>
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

@include('filament.pages.partials.whatsapp-chat-canvas', ['buttons' => $buttons])

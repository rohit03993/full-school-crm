@php
    $tiles = $tiles ?? [];
@endphp

<x-filament-widgets::widget>
    @if ($tiles !== [])
        <div class="crm-ops-strip" @if (! empty($poll)) wire:poll.{{ $poll }}.visible @endif>
            <div class="crm-ops-strip__head">
                <div>
                    <p class="crm-ops-strip__heading">{{ $heading }}</p>
                    @if (! empty($subheading))
                        <p class="crm-ops-strip__sub">{{ $subheading }}</p>
                    @endif
                </div>
            </div>

            <div class="crm-ops-strip__grid">
                @foreach ($tiles as $tile)
                    @php
                        $tag = filled($tile['url'] ?? null) ? 'a' : 'div';
                        $icon = $tile['icon'] ?? null;
                    @endphp
                    <{{ $tag }}
                        class="crm-ops-stat crm-ops-stat--{{ $tile['tone'] ?? 'neutral' }}"
                        @if (filled($tile['url'] ?? null)) href="{{ $tile['url'] }}" wire:navigate @endif
                        @if (filled($tile['meta'] ?? null)) title="{{ $tile['meta'] }}" @endif
                    >
                        <div class="crm-ops-stat__top">
                            @if (filled($icon))
                                <span class="crm-ops-stat__icon">
                                    <x-filament::icon :icon="$icon" class="h-4 w-4" />
                                </span>
                            @endif
                            @if (filled($tile['url'] ?? null))
                                <x-filament::icon icon="heroicon-m-arrow-up-right" class="ms-auto h-3.5 w-3.5 text-slate-400" />
                            @endif
                        </div>
                        <div class="min-w-0">
                            <span class="crm-ops-stat__value block">{{ $tile['value'] }}</span>
                            <span class="crm-ops-stat__label mt-1 block">{{ $tile['label'] }}</span>
                            @if (filled($tile['meta'] ?? null))
                                <span class="crm-ops-stat__meta mt-0.5 block">{{ $tile['meta'] }}</span>
                            @endif
                        </div>
                    </{{ $tag }}>
                @endforeach
            </div>
        </div>
    @endif
</x-filament-widgets::widget>

@php
    $tones = [
        'rose' => 'border-rose-200/90 bg-gradient-to-br from-rose-50/70 to-white dark:border-rose-500/20 dark:from-rose-500/10 dark:to-slate-900',
        'amber' => 'border-amber-200/90 bg-gradient-to-br from-amber-50/80 to-white dark:border-amber-500/20 dark:from-amber-500/10 dark:to-slate-900',
        'violet' => 'border-violet-200/90 bg-gradient-to-br from-violet-50/70 to-white dark:border-violet-500/20 dark:from-violet-500/10 dark:to-slate-900',
    ];
    $badges = [
        'rose' => 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-200',
        'amber' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200',
        'violet' => 'bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200',
    ];
    $groupIcons = [
        'rose' => 'heroicon-o-cake',
        'amber' => 'heroicon-o-sparkles',
        'violet' => 'heroicon-o-gift',
    ];
@endphp

<x-filament-widgets::widget>
    <section class="crm-ops-strip">
        <div class="crm-ops-strip__head">
            <div class="flex items-center gap-2.5">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                    <x-filament::icon icon="heroicon-o-cake" class="h-4 w-4" />
                </span>
                <div>
                    <p class="crm-ops-strip__heading">Today's special days</p>
                    <p class="crm-ops-strip__sub">{{ $dateLabel }} · Tap a name to open the profile</p>
                </div>
            </div>
            @if (filled($wishesUrl))
                <a href="{{ $wishesUrl }}" wire:navigate class="inline-flex min-h-8 shrink-0 items-center gap-1 rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800 ring-1 ring-amber-500/25 transition hover:bg-amber-100 dark:bg-amber-500/15 dark:text-amber-300">
                    Next 7 days
                    <x-filament::icon icon="heroicon-m-arrow-right" class="h-3.5 w-3.5" />
                </a>
            @endif
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            @foreach ($groups as $group)
                <div @class(['flex flex-col rounded-2xl border p-3.5', $tones[$group['tone']]])>
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span @class(['flex h-7 w-7 shrink-0 items-center justify-center rounded-lg', $badges[$group['tone']]])>
                                <x-filament::icon :icon="$groupIcons[$group['tone']] ?? 'heroicon-o-sparkles'" class="h-4 w-4" />
                            </span>
                            <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $group['label'] }}</p>
                        </div>
                        <span @class(['inline-flex min-w-7 items-center justify-center rounded-full px-2 py-0.5 text-xs font-extrabold tabular-nums', $badges[$group['tone']]])>
                            {{ count($group['people']) }}
                        </span>
                    </div>

                    @if ($group['people'] === [])
                        <p class="mt-3 px-1 text-xs font-medium text-slate-400 dark:text-slate-500">None today</p>
                    @else
                        <ul class="mt-2.5 max-h-72 space-y-1.5 overflow-y-auto">
                            @foreach ($group['people'] as $person)
                                <li>
                                    @if (filled($person['url']))
                                        <a
                                            href="{{ $person['url'] }}"
                                            wire:navigate
                                            class="flex min-h-11 flex-col justify-center rounded-xl border border-slate-200/60 bg-white/90 px-3 py-2 text-sm font-semibold text-slate-950 shadow-2xs transition hover:border-amber-400/50 hover:bg-white dark:border-white/10 dark:bg-white/[0.04] dark:text-white dark:hover:bg-white/10"
                                        >
                                            <span class="truncate">{{ $person['name'] }}</span>
                                            @if (filled($person['place'] ?? null))
                                                <span class="truncate text-xs font-normal text-slate-500 dark:text-slate-400">{{ $person['place'] }}</span>
                                            @endif
                                            <span class="mt-0.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-300">{{ $person['message'] }}</span>
                                        </a>
                                    @else
                                        <span class="flex min-h-11 flex-col justify-center rounded-xl border border-slate-200/60 bg-white/90 px-3 py-2 text-sm font-semibold text-slate-950 dark:border-white/10 dark:bg-white/[0.04] dark:text-white">
                                            <span class="truncate">{{ $person['name'] }}</span>
                                            @if (filled($person['place'] ?? null))
                                                <span class="truncate text-xs font-normal text-slate-500 dark:text-slate-400">{{ $person['place'] }}</span>
                                            @endif
                                            <span class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ $person['message'] }}</span>
                                        </span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>

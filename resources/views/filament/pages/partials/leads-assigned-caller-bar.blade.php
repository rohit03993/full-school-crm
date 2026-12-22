@if (($totalAssigned ?? 0) > 0 && ($callers ?? []) !== [])
    <div class="mb-3 flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200/80 bg-white px-3.5 py-2.5 shadow-2xs dark:border-white/10 dark:bg-gray-900">
        <span class="mr-1 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
            Telecaller:
        </span>

        <button
            type="button"
            wire:click="selectAssignedCaller(null)"
            @class([
                'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition',
                'bg-slate-900 text-white shadow-2xs dark:bg-amber-500 dark:text-slate-950' => $selectedCallerId === null,
                'bg-slate-100 text-slate-700 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10' => $selectedCallerId !== null,
            ])
        >
            <span>All Callers</span>
            <span @class([
                'rounded-full px-1.5 py-0.5 text-[11px] font-bold tabular-nums',
                'bg-white/20 text-white dark:bg-slate-950/20 dark:text-slate-950' => $selectedCallerId === null,
                'bg-white text-slate-700 dark:bg-white/10 dark:text-slate-200' => $selectedCallerId !== null,
            ])>{{ number_format($totalAssigned) }}</span>
        </button>

        @foreach ($callers as $caller)
            @php
                $isActive = $selectedCallerId === (int) $caller['id'];
            @endphp
            <button
                type="button"
                wire:click="selectAssignedCaller({{ (int) $caller['id'] }})"
                @class([
                    'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition',
                    'bg-amber-500 text-white shadow-2xs' => $isActive,
                    'bg-slate-100 text-slate-700 hover:bg-amber-50 hover:text-amber-800 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-amber-500/15 dark:hover:text-amber-300' => ! $isActive,
                ])
            >
                <span>{{ $caller['name'] }}</span>
                <span @class([
                    'rounded-full px-1.5 py-0.5 text-[11px] font-bold tabular-nums',
                    'bg-white/25 text-white' => $isActive,
                    'bg-white text-slate-700 dark:bg-white/10 dark:text-slate-200' => ! $isActive,
                ])>{{ number_format($caller['count']) }}</span>
            </button>
        @endforeach
    </div>
@endif

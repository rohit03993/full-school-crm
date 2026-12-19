@if (($alreadyStudentsCount ?? 0) > 0)
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200/80 bg-amber-50/60 px-3.5 py-2 text-xs text-slate-700">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="font-bold text-slate-900">Total Leads: {{ number_format($openLeadsCount + $alreadyStudentsCount) }}</span>
            <span class="text-slate-400">·</span>
            <span><strong>{{ number_format($openLeadsCount) }}</strong> open leads to call below</span>
            <span class="text-slate-400">·</span>
            <span class="font-medium text-emerald-700"><strong>{{ number_format($alreadyStudentsCount) }}</strong> already enrolled students</span>
            @if (($duplicatesCount ?? 0) > 0)
                <span class="text-slate-400">·</span>
                <span class="font-medium text-sky-700"><strong>{{ number_format($duplicatesCount) }}</strong> duplicate / repeat matches</span>
            @endif
        </div>
        <button
            type="button"
            wire:click="$set('activeTab', 'already_students')"
            class="shrink-0 font-semibold text-amber-800 hover:underline"
        >
            View Already Students →
        </button>
    </div>
@endif

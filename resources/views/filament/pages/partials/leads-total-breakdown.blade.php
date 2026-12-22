@if (($alreadyStudentsCount ?? 0) > 0 || ($closedLostCount ?? 0) > 0 || ($assignedCount ?? 0) > 0)
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200/80 bg-amber-50/60 px-3.5 py-2 text-xs text-slate-700">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span class="font-bold text-slate-900">Total Leads: {{ number_format($openLeadsCount + ($closedLostCount ?? 0) + ($alreadyStudentsCount ?? 0)) }}</span>
            <span class="text-slate-400">·</span>
            <span><strong>{{ number_format($unassignedCount ?? $openLeadsCount) }}</strong> unassigned</span>
            @if (($assignedCount ?? 0) > 0)
                <span class="text-slate-400">·</span>
                <span class="font-medium text-sky-700"><strong>{{ number_format($assignedCount) }}</strong> assigned for calling</span>
            @endif
            @if (($closedLostCount ?? 0) > 0)
                <span class="text-slate-400">·</span>
                <span class="font-medium text-rose-700"><strong>{{ number_format($closedLostCount) }}</strong> closed / lost</span>
            @endif
            @if (($alreadyStudentsCount ?? 0) > 0)
                <span class="text-slate-400">·</span>
                <span class="font-medium text-emerald-700"><strong>{{ number_format($alreadyStudentsCount) }}</strong> already enrolled students</span>
            @endif
            @if (($duplicatesCount ?? 0) > 0)
                <span class="text-slate-400">·</span>
                <span class="font-medium text-sky-700"><strong>{{ number_format($duplicatesCount) }}</strong> duplicate / repeat matches</span>
            @endif
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-3">
            @if (($assignedCount ?? 0) > 0)
                <button
                    type="button"
                    wire:click="$set('activeTab', 'assigned')"
                    class="font-semibold text-sky-700 hover:underline"
                >
                    View Assigned →
                </button>
            @endif
            @if (($closedLostCount ?? 0) > 0)
                <button
                    type="button"
                    wire:click="$set('activeTab', 'closed_lost')"
                    class="font-semibold text-rose-700 hover:underline"
                >
                    View Closed / Lost →
                </button>
            @endif
            @if (($alreadyStudentsCount ?? 0) > 0)
                <button
                    type="button"
                    wire:click="$set('activeTab', 'already_students')"
                    class="font-semibold text-amber-800 hover:underline"
                >
                    View Already Students →
                </button>
            @endif
        </div>
    </div>
@endif

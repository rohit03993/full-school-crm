<div>
    @if (! $visitsTabLoaded)
        <p class="text-sm text-gray-500 dark:text-gray-400">Loading campus visits…</p>
    @else
        @if ($leadTimeline->isEmpty())
            <div class="rounded-2xl border border-dashed border-gray-200 bg-gray-50/70 px-5 py-7 text-center dark:border-white/10 dark:bg-white/[0.02]">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">No campus visits recorded yet</p>
                <p class="mx-auto mt-1 max-w-md text-xs text-gray-500 dark:text-gray-400">
                    Phone calls and synced enquiries are kept in the Calls and Overview tabs. Only in-person campus visits appear here.
                </p>
                @if ($canAddVisit ?? false)
                    <button
                        type="button"
                        wire:click="mountAction('addVisit')"
                        class="mt-4 inline-flex min-h-9 items-center gap-1.5 rounded-full bg-amber-500 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-amber-400"
                    >
                        + Record Campus Visit
                    </button>
                @endif
            </div>
        @else
            <div>
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Campus visits</h3>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">In-person campus visits only, newest first. Phone calls are in the Calls tab.</p>
                <div class="mt-3 space-y-2">
                    @foreach ($leadTimeline as $item)
                        <div class="rounded-xl bg-white px-4 py-3 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-gray-950 dark:text-white">{{ $item['label'] }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ $item['occurred_at']->format('d M Y') }}
                                        @if ($item['staff_name'])
                                            · {{ $item['staff_name'] }}
                                        @endif
                                    </p>
                                </div>
                                @if ($item['status_label'])
                                    <span class="shrink-0 rounded-full bg-primary-50 px-2 py-0.5 text-[10px] font-semibold text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                                        {{ $item['status_label'] }}
                                    </span>
                                @endif
                            </div>
                            <p class="mt-2 text-sm leading-relaxed text-gray-700 dark:text-gray-300">{{ $item['summary'] }}</p>
                            @if ($item['detail'])
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $item['detail'] }}</p>
                            @endif
                            @if ($item['follow_up_at'])
                                <p class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                                    Follow-up: {{ $item['follow_up_at']->format('d M Y') }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
</div>

@php
    use App\Enums\CallDirection;
    use App\Enums\CallQuickTag;
    use App\Enums\CallStatus;
    use App\Enums\VisitStatus;
    use App\Enums\WhoAnswered;
@endphp

<div class="mx-auto max-w-lg space-y-4 pb-24 lg:max-w-2xl lg:pb-6">
    @if ($showDayList ?? false)
        @php
            $phoneLead = $currentLead;
            $phoneTotal = count($todayList ?? []);
            $phonePlace = 1;
            foreach (($todayList ?? []) as $phoneIndex => $phoneRow) {
                if ((int) ($phoneRow['id'] ?? 0) === (int) ($phoneLead['id'] ?? 0)) {
                    $phonePlace = $phoneIndex + 1;
                    break;
                }
            }
            $phoneLabel = $phoneLead['day_label'] ?? (
                ! empty($phoneLead['is_new_today']) ? 'New' : (
                    ! empty($phoneLead['is_overdue']) ? 'Overdue' : (
                        ! empty($phoneLead['is_due_today']) ? 'Due today' : 'Not called'
                    )
                )
            );
            $phoneChip = match ($phoneLabel) {
                'New' => 'bg-sky-100 text-sky-800',
                'Overdue' => 'bg-red-100 text-red-800',
                'Due today' => 'bg-amber-100 text-amber-900',
                default => 'bg-gray-100 text-gray-700',
            };
        @endphp
        <div class="space-y-3 rounded-3xl bg-slate-100 p-3 pb-24 lg:hidden dark:bg-white/5">
            {{-- Mobile 3-Tile KPI Strip --}}
            <div class="grid grid-cols-3 gap-2">
                <div class="rounded-2xl bg-white px-3 py-2.5 shadow-2xs ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Left</p>
                    <p class="mt-0.5 text-lg font-extrabold tabular-nums text-slate-950 dark:text-white">{{ $stats['queue_count'] ?? 0 }}</p>
                    <p class="text-[10px] font-semibold {{ ($stats['overdue_count'] ?? 0) > 0 ? 'text-rose-600' : 'text-slate-500' }}">{{ $stats['overdue_count'] ?? 0 }} overdue</p>
                </div>
                <div class="rounded-2xl bg-white px-3 py-2.5 shadow-2xs ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Calls</p>
                    <p class="mt-0.5 text-lg font-extrabold tabular-nums text-sky-700 dark:text-sky-400">{{ $stats['calls_today'] ?? 0 }}</p>
                    <p class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">{{ $stats['unique_today'] ?? 0 }} unique</p>
                </div>
                <div class="rounded-2xl bg-white px-3 py-2.5 shadow-2xs ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Pickup</p>
                    <p class="mt-0.5 text-lg font-extrabold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $stats['connect_rate_today'] ?? 0 }}%</p>
                    <p class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">{{ $stats['talk_time_today'] ?? '0s' }} talk</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                <div class="flex items-center gap-1.5">
                    @foreach ([
                        'all' => 'All ('.($allTodayCount ?? $phoneTotal).')',
                        'overdue' => 'Overdue ('.($stats['overdue_count'] ?? 0).')',
                        'new' => 'New',
                    ] as $fKey => $fLabel)
                        <button
                            type="button"
                            wire:click="setMobileFilter('{{ $fKey }}')"
                            @class([
                                'rounded-full px-2.5 py-1 text-[11px] font-bold transition',
                                'bg-slate-900 text-white dark:bg-amber-500 dark:text-slate-950' => ($mobileFilter ?? 'all') === $fKey,
                                'bg-white text-slate-600 ring-1 ring-slate-200 dark:bg-gray-900 dark:text-slate-300 dark:ring-white/10' => ($mobileFilter ?? 'all') !== $fKey,
                            ])
                        >
                            {{ $fLabel }}
                        </button>
                    @endforeach
                </div>
                <p class="text-xs font-bold text-slate-700 dark:text-gray-200">
                    @if ($phoneTotal > 0 && ! ($dayListPassed ?? false))
                        {{ $phonePlace }} / {{ $phoneTotal }}
                    @endif
                </p>
            </div>

            @if ($phoneTotal === 0)
                <div class="rounded-3xl border border-dashed border-gray-300 bg-white px-6 py-14 text-center dark:border-white/20 dark:bg-gray-900">
                    <p class="text-lg font-semibold text-gray-950 dark:text-white">All done for today</p>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">No assigned leads are due for calling right now.</p>
                </div>
            @elseif ($dayListPassed ?? false)
                <div class="rounded-3xl bg-white px-6 py-14 text-center shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <p class="text-lg font-semibold text-gray-950 dark:text-white">You have seen everyone</p>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Skipped people are still in today's list.</p>
                    <button type="button" wire:click="restartDayList" class="mt-5 inline-flex min-h-12 items-center justify-center rounded-xl bg-gray-950 px-5 text-base font-bold text-white">
                        Back to the first person
                    </button>
                </div>
            @else
                <div class="overflow-hidden rounded-3xl bg-white shadow-md ring-1 ring-slate-200 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-center justify-between gap-3 bg-slate-900 px-4 py-3">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-200">Now calling</p>
                        <span class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold uppercase {{ $phoneChip }}">{{ $phoneLabel }}</span>
                    </div>
                    <div class="space-y-4 px-4 py-5">
                        <div>
                            <h2 class="text-2xl font-bold leading-tight text-slate-950 dark:text-white">{{ $phoneLead['name'] }}</h2>
                            @if ($phoneLead['father_name'])
                                <p class="mt-1 text-sm text-slate-500">Parent: {{ $phoneLead['father_name'] }}</p>
                            @endif
                            <p class="mt-1 text-sm font-medium text-slate-600 dark:text-gray-300">{{ $phoneLead['course'] }} · {{ $phoneLead['status_label'] }}</p>
                            @if (filled($phoneLead['source_label'] ?? null) || filled($phoneLead['context_line'] ?? null))
                                <div class="mt-2 flex flex-wrap gap-1.5 text-[11px] font-semibold">
                                    @if (filled($phoneLead['source_label'] ?? null))
                                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-amber-800 ring-1 ring-amber-200">{{ $phoneLead['source_label'] }}</span>
                                    @endif
                                    @if (filled($phoneLead['context_line'] ?? null))
                                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-700">{{ $phoneLead['context_line'] }}</span>
                                    @endif
                                </div>
                            @endif
                            <p class="mt-3 rounded-2xl bg-emerald-50 px-3 py-3 text-center text-2xl font-bold tracking-wide text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-200">
                                {{ $phoneLead['mobile_display'] }}
                                @if (! ($phoneLead['can_view_mobile'] ?? false) && ($phoneLead['can_dial'] ?? false))
                                    <span class="mt-1 block text-[11px] font-semibold uppercase tracking-wide text-emerald-700/80">Protected · Tap Call to dial directly</span>
                                @endif
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div class="rounded-2xl bg-rose-50 px-3 py-2 ring-1 ring-rose-100 dark:bg-rose-500/10 dark:ring-rose-500/20">
                                <p class="text-[11px] font-semibold uppercase text-rose-700">Failed tries</p>
                                <p class="text-base font-bold text-rose-950 dark:text-rose-100">{{ $phoneLead['not_connected_attempts_count'] }}/{{ $phoneLead['max_not_connected_attempts'] ?? 5 }}</p>
                            </div>
                            @if (! empty($phoneLead['is_due_today']) && filled($phoneLead['next_followup_time'] ?? null))
                                <div class="rounded-2xl bg-amber-50 px-3 py-2 dark:bg-amber-500/10">
                                    <p class="text-[11px] font-semibold uppercase text-amber-700">Call at</p>
                                    <p class="text-base font-bold text-amber-950 dark:text-amber-100">{{ $phoneLead['next_followup_time'] }}</p>
                                </div>
                            @elseif (! empty($phoneLead['is_overdue']) && filled($phoneLead['next_followup_at'] ?? null))
                                <div class="rounded-2xl bg-red-50 px-3 py-2 dark:bg-red-500/10">
                                    <p class="text-[11px] font-semibold uppercase text-red-700">Was due</p>
                                    <p class="text-sm font-bold text-red-950 dark:text-red-100">{{ $phoneLead['next_followup_at'] }}</p>
                                </div>
                            @else
                                <div class="rounded-2xl bg-sky-50 px-3 py-2 ring-1 ring-sky-100 dark:bg-sky-500/10 dark:ring-sky-500/20">
                                    <p class="text-[11px] font-semibold uppercase text-sky-700">Calls so far</p>
                                    <p class="text-base font-bold text-sky-950 dark:text-sky-100">{{ $phoneLead['total_calls'] }}</p>
                                </div>
                            @endif
                        </div>

                        @if ($phoneLead['calling_handoff_note'])
                            <div class="rounded-2xl border border-amber-200 bg-amber-50 px-3 py-2 dark:border-amber-500/30 dark:bg-amber-500/10">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-amber-700">Note for this call</p>
                                <p class="mt-1 text-sm font-medium text-amber-950 dark:text-amber-100">{{ $phoneLead['calling_handoff_note'] }}</p>
                            </div>
                        @endif

                        @if (filled($phoneLead['last_call_notes'] ?? null))
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-white/10 dark:bg-white/5">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                    Last call @if (filled($phoneLead['last_call_at'] ?? null)) · {{ $phoneLead['last_call_at'] }} @endif
                                </p>
                                <p class="mt-0.5 line-clamp-2 text-xs font-medium text-slate-700 dark:text-slate-200">{{ $phoneLead['last_call_notes'] }}</p>
                            </div>
                        @elseif (filled($phoneLead['enquiry_summary'] ?? null) || filled($phoneLead['follow_up_reason'] ?? null))
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 px-3 py-2 dark:border-white/10 dark:bg-white/5">
                                <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">Enquiry details</p>
                                <p class="mt-0.5 line-clamp-2 text-xs font-medium text-slate-700 dark:text-slate-200">{{ $phoneLead['follow_up_reason'] ?? $phoneLead['enquiry_summary'] }}</p>
                            </div>
                        @endif

                        @php
                            $canDirectDial = ($phoneLead['can_view_mobile'] ?? false) && filled($phoneLead['mobile_raw'] ?? null);
                            $canSecureDial = ! $canDirectDial && ($phoneLead['can_dial'] ?? false);
                            $phoneId = (int) $phoneLead['id'];
                        @endphp
                        <div
                            wire:key="phone-call-actions-{{ $phoneId }}"
                            class="grid grid-cols-2 gap-2"
                        >
                            @if ($canDirectDial)
                                <button
                                    type="button"
                                    onclick="sessionStorage.setItem('crmCallStartedFor', '{{ $phoneId }}'); window.dispatchEvent(new CustomEvent('crm-call-started', { detail: '{{ $phoneId }}' })); window.CrmPendingCall.start({{ $phoneLead['id'] }}, @js($phoneLead['name']), @js($phoneLead['mobile_display']), @js('tel:+91'.substr($phoneLead['mobile_raw'], -10)), {{ (int) ($phoneLead['not_connected_attempts_count'] ?? 0) }})"
                                    class="col-span-2 inline-flex min-h-14 items-center justify-center rounded-2xl bg-emerald-600 text-lg font-bold text-white"
                                >
                                    Call
                                </button>
                            @elseif ($canSecureDial)
                                <button
                                    type="button"
                                    wire:click="initiateSecureDial({{ $phoneId }})"
                                    wire:loading.attr="disabled"
                                    class="col-span-2 inline-flex min-h-14 items-center justify-center gap-2 rounded-2xl bg-emerald-600 text-lg font-bold text-white"
                                >
                                    Call (Protected)
                                </button>
                            @endif
                            <button type="button" wire:click="openLogCallModal" class="inline-flex min-h-12 items-center justify-center rounded-2xl border border-sky-200 bg-sky-50 text-sm font-bold text-sky-900">
                                Log result
                            </button>
                            <button type="button" wire:click="skipToNextDayLead" onclick="sessionStorage.removeItem('crmCallStartedFor')" class="inline-flex min-h-12 items-center justify-center rounded-2xl bg-gray-950 text-sm font-bold text-white">
                                Skip
                            </button>
                        </div>

                        {{-- 1-Tap Fast Missed Call Strip (Mobile) --}}
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-2.5 dark:border-white/10 dark:bg-white/[0.03]">
                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">1-tap missed call (auto-schedules retry)</p>
                            <div class="mt-2 grid grid-cols-2 gap-1.5">
                                @foreach ([
                                    'no_answer' => 'No Answer',
                                    'busy' => 'Busy (+2h)',
                                    'switched_off' => 'Switched Off',
                                    'not_reachable' => 'Not Reachable',
                                ] as $missVal => $missLabel)
                                    <button
                                        type="button"
                                        wire:click="quickLogMissedCall('{{ $missVal }}')"
                                        wire:loading.attr="disabled"
                                        class="min-h-10 touch-manipulation rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 hover:text-amber-900 active:scale-[0.98]"
                                    >
                                        {{ $missLabel }}
                                    </button>
                                @endforeach
                                <button
                                    type="button"
                                    wire:click="quickLogMissedCall('wrong_number')"
                                    wire:confirm="Mark this lead as Wrong Number and move to Closed / Lost?"
                                    wire:loading.attr="disabled"
                                    class="col-span-2 min-h-10 touch-manipulation rounded-xl border border-rose-200 bg-rose-50/70 px-2.5 py-1.5 text-xs font-semibold text-rose-700 transition hover:border-rose-400 hover:bg-rose-100 active:scale-[0.98]"
                                >
                                    Wrong Number (Close Lead)
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center justify-center gap-4 text-sm font-semibold">
                            <a href="{{ $phoneLead['profile_url'] }}" class="text-primary-600">Open full profile</a>
                            @if (filled($phoneLead['whatsapp_url'] ?? null))
                                <span class="text-slate-300">·</span>
                                <a href="{{ $phoneLead['whatsapp_url'] }}" class="text-emerald-700">WhatsApp chat</a>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-gray-900 dark:ring-white/10">
                    <div class="border-b border-slate-100 bg-slate-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Past calls</p>
                    </div>
                    @if (($recentCalls ?? []) === [])
                        <p class="px-4 py-4 text-sm text-gray-500">No past calls yet.</p>
                    @else
                        <div class="divide-y divide-gray-100 dark:divide-white/10">
                            @foreach ($recentCalls as $past)
                                <div class="px-4 py-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold {{ ($past['connected'] ?? false) ? 'text-emerald-700' : 'text-gray-900 dark:text-white' }}">{{ $past['status'] }}</p>
                                        <p class="shrink-0 text-xs text-gray-500">{{ $past['when'] }}</p>
                                    </div>
                                    @if ($past['by'])
                                        <p class="mt-0.5 text-xs text-gray-500">By {{ $past['by'] }}</p>
                                    @endif
                                    @if ($past['notes'])
                                        <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ $past['notes'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if ($phoneTotal > 1)
                    <details class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-gray-900 dark:ring-white/10">
                        <summary class="cursor-pointer list-none bg-slate-50 px-4 py-3 text-xs font-bold uppercase tracking-wide text-slate-600 dark:bg-white/5 dark:text-slate-300">
                            Jump to another lead ({{ $phoneTotal - 1 }} waiting) ▾
                        </summary>
                        <div class="max-h-60 divide-y divide-gray-100 overflow-y-auto dark:divide-white/10">
                            @foreach (collect($todayList ?? [])->where('id', '!=', $phoneLead['id'])->take(15) as $jumpLead)
                                <button
                                    type="button"
                                    wire:click="selectQueueLead({{ (int) $jumpLead['id'] }})"
                                    class="flex w-full items-center justify-between gap-2 px-4 py-2.5 text-left hover:bg-slate-50 dark:hover:bg-white/5"
                                >
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-gray-900 dark:text-white">{{ $jumpLead['name'] }}</p>
                                        <p class="truncate text-[11px] text-gray-500">{{ $jumpLead['course'] }} · {{ $jumpLead['follow_up_queue_label'] ?? $jumpLead['status_label'] }}</p>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800">Call</span>
                                </button>
                            @endforeach
                        </div>
                    </details>
                @endif

                {{-- Sticky Thumb-Zone Action Bar (Mobile) --}}
                <div class="fixed inset-x-0 bottom-16 z-30 border-t border-slate-200/90 bg-white/95 px-3 py-2 shadow-lg backdrop-blur-md lg:hidden dark:border-white/10 dark:bg-gray-900/95">
                    <div class="mx-auto flex max-w-lg items-center gap-2">
                        @if ($canDirectDial)
                            <button
                                type="button"
                                onclick="sessionStorage.setItem('crmCallStartedFor', '{{ $phoneId }}'); window.dispatchEvent(new CustomEvent('crm-call-started', { detail: '{{ $phoneId }}' })); window.CrmPendingCall.start({{ $phoneLead['id'] }}, @js($phoneLead['name']), @js($phoneLead['mobile_display']), @js('tel:+91'.substr($phoneLead['mobile_raw'], -10)), {{ (int) ($phoneLead['not_connected_attempts_count'] ?? 0) }})"
                                class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-emerald-600 px-3 text-sm font-bold text-white shadow-2xs active:scale-[0.98]"
                            >
                                Call
                            </button>
                        @elseif ($canSecureDial)
                            <button
                                type="button"
                                wire:click="initiateSecureDial({{ $phoneId }})"
                                wire:loading.attr="disabled"
                                class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-emerald-600 px-3 text-sm font-bold text-white shadow-2xs active:scale-[0.98]"
                            >
                                Call
                            </button>
                        @endif
                        <button
                            type="button"
                            wire:click="openLogCallModal"
                            class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-sky-600 px-3 text-sm font-bold text-white shadow-2xs active:scale-[0.98]"
                        >
                            Log result
                        </button>
                        <button
                            type="button"
                            wire:click="skipToNextDayLead"
                            onclick="sessionStorage.removeItem('crmCallStartedFor')"
                            class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-bold text-white active:scale-[0.98] dark:bg-slate-700"
                        >
                            Skip
                        </button>
                    </div>
                </div>
            @endif
        </div>
    @endif

    <div @class(['space-y-4', 'hidden lg:block' => $showDayList ?? false])>
    @php
        $callsTodayCount = (int) ($stats['calls_today'] ?? 0);
        $dueNowCount = (int) ($stats['queue_count'] ?? 0);
        $dayTotalWorkload = $callsTodayCount + $dueNowCount;
        $dayProgressPct = $dayTotalWorkload > 0 ? min(100, (int) round(($callsTodayCount / $dayTotalWorkload) * 100)) : ($callsTodayCount > 0 ? 100 : 0);
        $upNextLeads = collect($todayList ?? [])
            ->filter(fn (array $row): bool => (int) ($row['id'] ?? 0) !== (int) ($currentLead['id'] ?? 0))
            ->take(8)
            ->values();
    @endphp

    @if ($dayTotalWorkload > 0)
        <div class="rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center justify-between text-xs font-semibold">
                <span class="text-slate-700 dark:text-slate-200">Today's calling progress</span>
                <span class="tabular-nums text-amber-700 dark:text-amber-400">{{ $callsTodayCount }} called · {{ $dueNowCount }} due left ({{ $dayProgressPct }}%)</span>
            </div>
            <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                <div class="h-full rounded-full bg-emerald-500 transition-all duration-300" style="width: {{ $dayProgressPct }}%"></div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
        @foreach ([
            ['label' => 'Calls today', 'value' => ($stats['calls_today'] ?? 0).' ('.($stats['unique_today'] ?? 0).' uniq)', 'danger' => false],
            ['label' => 'Connected', 'value' => ($stats['connected_today'] ?? 0).' ('.($stats['connect_rate_today'] ?? 0).'%)', 'danger' => false],
            ['label' => 'Talk time', 'value' => $stats['talk_time_today'] ?? '0s', 'danger' => false],
            ['label' => 'Due now', 'value' => $stats['queue_count'] ?? 0, 'danger' => false],
            ['label' => 'Overdue', 'value' => $stats['overdue_count'] ?? 0, 'danger' => ($stats['overdue_count'] ?? 0) > 0],
            ['label' => 'Scheduled', 'value' => $stats['scheduled_count'] ?? 0, 'danger' => false],
        ] as $stat)
            <div class="rounded-xl bg-white px-3 py-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $stat['label'] }}</p>
                <p @class([
                    'mt-1 text-2xl font-bold tabular-nums',
                    'text-rose-600 dark:text-rose-400' => $stat['danger'],
                    'text-gray-950 dark:text-white' => ! $stat['danger'],
                ])>{{ $stat['value'] }}</p>
            </div>
        @endforeach
    </div>

    @if (! $currentLead)
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center dark:border-white/20 dark:bg-gray-900">
            <p class="text-lg font-semibold text-gray-950 dark:text-white">All done for today</p>
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">No assigned leads are due for calling right now.</p>
        </div>
    @else
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="border-b border-gray-100 bg-gradient-to-r from-primary-500/10 to-transparent px-4 py-3 dark:border-white/10 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-primary-700 dark:text-primary-300">Due now</p>
                @if ($currentLead['is_overdue'])
                    <span class="mt-1 inline-flex rounded-full bg-danger-100 px-2 py-0.5 text-[10px] font-bold uppercase text-danger-700 dark:bg-danger-500/15 dark:text-danger-300">Overdue</span>
                @elseif ($currentLead['is_due_today'])
                    <span class="mt-1 inline-flex rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-bold uppercase text-warning-800 dark:bg-warning-500/15 dark:text-warning-300">Due today</span>
                @endif
            </div>

            <div class="space-y-4 px-4 py-5 sm:px-6">
                <div>
                    <h2 class="text-xl font-bold text-gray-950 dark:text-white">{{ $currentLead['name'] }}</h2>
                    @if ($currentLead['father_name'])
                        <p class="text-sm text-gray-500 dark:text-gray-400">Parent: {{ $currentLead['father_name'] }}</p>
                    @endif
                    <p class="mt-2 font-mono text-lg font-bold text-primary-600 dark:text-primary-400">
                        {{ $currentLead['mobile_display'] }}
                        @if (! ($currentLead['can_view_mobile'] ?? false) && ($currentLead['can_dial'] ?? false))
                            <span class="ml-1.5 inline-flex align-middle rounded-full bg-emerald-50 px-2 py-0.5 font-sans text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-200">Protected · Dial-only</span>
                        @endif
                    </p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $currentLead['course'] }} · {{ $currentLead['status_label'] }}</p>
                    @if (filled($currentLead['source_label'] ?? null) || filled($currentLead['context_line'] ?? null))
                        <div class="mt-2 flex flex-wrap gap-1.5 text-xs font-semibold">
                            @if (filled($currentLead['source_label'] ?? null))
                                <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-amber-800 ring-1 ring-amber-200">{{ $currentLead['source_label'] }}</span>
                            @endif
                            @if (filled($currentLead['context_line'] ?? null))
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-700 dark:bg-white/10 dark:text-slate-200">{{ $currentLead['context_line'] }}</span>
                            @endif
                        </div>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                        <dt class="text-xs text-gray-500 dark:text-gray-400">Total calls</dt>
                        <dd class="font-semibold text-gray-950 dark:text-white">{{ $currentLead['total_calls'] }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                        <dt class="text-xs text-gray-500 dark:text-gray-400">Failed tries</dt>
                        <dd class="font-semibold text-gray-950 dark:text-white">{{ $currentLead['not_connected_attempts_count'] }}/{{ $currentLead['max_not_connected_attempts'] ?? 5 }}</dd>
                    </div>
                    @if ($currentLead['last_call_at'])
                        <div class="col-span-2 rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Last call</dt>
                            <dd class="font-medium text-gray-950 dark:text-white">{{ $currentLead['last_call_at'] }}</dd>
                        </div>
                    @endif
                    @if ($currentLead['assigned_by_name'])
                        <div class="col-span-2 rounded-lg bg-sky-50 px-3 py-2 dark:bg-sky-500/10">
                            <dt class="text-xs text-sky-700 dark:text-sky-300">Assigned for calling</dt>
                            <dd class="font-medium text-sky-900 dark:text-sky-200">
                                By {{ $currentLead['assigned_by_name'] }}
                                @if ($currentLead['assigned_at_label'])
                                    · {{ $currentLead['assigned_at_label'] }}
                                @endif
                            </dd>
                        </div>
                    @endif
                    @if ($currentLead['calling_handoff_note'])
                        <div class="col-span-2 rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Handoff note</dt>
                            <dd class="text-gray-700 dark:text-gray-300">{{ $currentLead['calling_handoff_note'] }}</dd>
                        </div>
                    @endif
                    @if ($currentLead['follow_up_queue_label'])
                        <div class="col-span-2 rounded-lg bg-amber-50 px-3 py-2 dark:bg-amber-500/10">
                            <dt class="text-xs text-amber-700 dark:text-amber-300">Queue status</dt>
                            <dd class="font-medium text-amber-900 dark:text-amber-200">{{ $currentLead['follow_up_queue_label'] }}</dd>
                        </div>
                    @endif
                    @if ($currentLead['next_followup_at'])
                        <div class="col-span-2 rounded-lg bg-amber-50 px-3 py-2 dark:bg-amber-500/10">
                            <dt class="text-xs text-amber-700 dark:text-amber-300">Follow-up</dt>
                            <dd class="font-medium text-amber-900 dark:text-amber-200">{{ $currentLead['next_followup_at'] }}</dd>
                        </div>
                    @endif
                    @if ($currentLead['last_call_notes'])
                        <div class="col-span-2 rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">Last notes</dt>
                            <dd class="text-gray-700 dark:text-gray-300">{{ $currentLead['last_call_notes'] }}</dd>
                        </div>
                    @endif
                </dl>

                @php
                    $deskDirectDial = ($currentLead['can_view_mobile'] ?? false) && filled($currentLead['mobile_raw'] ?? null);
                    $deskSecureDial = ! $deskDirectDial && ($currentLead['can_dial'] ?? false);
                    $deskId = (int) $currentLead['id'];
                @endphp
                <div
                    wire:key="desk-call-actions-{{ $deskId }}"
                    class="flex flex-col gap-2 sm:flex-row"
                >
                    @if ($deskDirectDial)
                        <button
                            type="button"
                            onclick="sessionStorage.setItem('crmCallStartedFor', '{{ $deskId }}'); window.dispatchEvent(new CustomEvent('crm-call-started', { detail: '{{ $deskId }}' })); window.CrmPendingCall.start({{ $currentLead['id'] }}, @js($currentLead['name']), @js($currentLead['mobile_display']), @js('tel:+91'.substr($currentLead['mobile_raw'], -10)), {{ (int) ($currentLead['not_connected_attempts_count'] ?? 0) }})"
                            class="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3.5 text-base font-bold text-white shadow-sm hover:bg-emerald-500"
                        >
                            Call Now
                        </button>
                    @elseif ($deskSecureDial)
                        <button
                            type="button"
                            wire:click="initiateSecureDial({{ $deskId }})"
                            wire:loading.attr="disabled"
                            class="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3.5 text-base font-bold text-white shadow-sm hover:bg-emerald-500"
                        >
                            Call Now (Protected)
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="openLogCallModal"
                        class="inline-flex flex-1 items-center justify-center rounded-xl border border-amber-300 bg-amber-50 px-4 py-3.5 text-base font-bold text-amber-950 shadow-2xs transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25"
                    >
                        Log call result
                    </button>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">On mobile, tap <strong>Call Now</strong> (log opens automatically when you return). On desktop/office phone, click <strong>Log call result</strong> directly or use a 1-tap missed call button below.</p>

                {{-- 1-Tap Fast Missed Call Strip (Desktop) --}}
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                    <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">1-tap fast missed call (logs &amp; advances to next lead)</p>
                    <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-5">
                        @foreach ([
                            'no_answer' => 'No Answer',
                            'busy' => 'Busy (+2h)',
                            'switched_off' => 'Switched Off',
                            'not_reachable' => 'Not Reachable',
                        ] as $missVal => $missLabel)
                            <button
                                type="button"
                                wire:click="quickLogMissedCall('{{ $missVal }}')"
                                wire:loading.attr="disabled"
                                class="min-h-10 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 hover:text-amber-900 dark:border-white/10 dark:bg-gray-900 dark:text-slate-200"
                            >
                                {{ $missLabel }}
                            </button>
                        @endforeach
                        <button
                            type="button"
                            wire:click="quickLogMissedCall('wrong_number')"
                            wire:confirm="Mark this lead as Wrong Number and move to Closed / Lost?"
                            wire:loading.attr="disabled"
                            class="col-span-2 min-h-10 rounded-xl border border-rose-200 bg-rose-50/70 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:border-rose-400 hover:bg-rose-100 sm:col-span-1 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                        >
                            Wrong Number
                        </button>
                    </div>
                </div>

                @if (($recentCalls ?? []) !== [])
                    <div class="rounded-xl border border-slate-200/80 bg-white p-3 dark:border-white/10 dark:bg-white/[0.02]">
                        <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Recent call history</p>
                        <div class="mt-2 divide-y divide-slate-100 dark:divide-white/10">
                            @foreach (array_slice($recentCalls, 0, 3) as $past)
                                <div class="py-1.5 first:pt-0 last:pb-0">
                                    <div class="flex items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold {{ ($past['connected'] ?? false) ? 'text-emerald-700' : 'text-slate-700 dark:text-slate-200' }}">{{ $past['status'] }}@if ($past['by']) · {{ $past['by'] }}@endif</span>
                                        <span class="text-slate-400">{{ $past['when'] }}</span>
                                    </div>
                                    @if ($past['notes'])
                                        <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">{{ $past['notes'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-4">
                    <button type="button" wire:click="skipLead" class="text-sm font-semibold text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white">
                        Skip to next →
                    </button>
                    <a href="{{ $currentLead['profile_url'] }}" class="text-sm font-semibold text-primary-600 hover:text-primary-500 dark:text-primary-400">
                        Open full profile
                    </a>
                    @if (filled($currentLead['whatsapp_url'] ?? null))
                        <a href="{{ $currentLead['whatsapp_url'] }}" class="text-sm font-semibold text-emerald-700 hover:text-emerald-600 dark:text-emerald-400">
                            WhatsApp chat →
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($upNextLeads->isNotEmpty())
        <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="border-b border-gray-100 px-4 py-3 dark:border-white/10 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-700 dark:text-slate-300">Up next in your queue ({{ $upNextLeads->count() }} shown)</p>
                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Tap any lead to jump straight to them without skipping one by one.</p>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($upNextLeads as $upNext)
                    <div class="flex items-center justify-between gap-3 px-4 py-2.5 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $upNext['name'] }}</span>
                                @if (! empty($upNext['is_overdue']))
                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">Overdue</span>
                                @elseif (! empty($upNext['is_due_today']))
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Due today</span>
                                @elseif ((int) ($upNext['total_calls'] ?? 0) === 0)
                                    <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-bold text-sky-800">New</span>
                                @endif
                            </div>
                            <p class="truncate text-xs text-gray-500 dark:text-gray-400">
                                {{ $upNext['course'] }} · {{ $upNext['mobile_display'] }}
                                @if (($upNext['not_connected_attempts_count'] ?? 0) > 0)
                                    · {{ $upNext['not_connected_attempts_count'] }}/{{ $upNext['max_not_connected_attempts'] ?? 5 }} tries
                                @endif
                            </p>
                        </div>
                        <button
                            type="button"
                            wire:click="selectQueueLead({{ (int) $upNext['id'] }})"
                            class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 transition hover:bg-amber-100 hover:text-amber-900 dark:bg-white/10 dark:text-slate-200"
                        >
                            Jump to →
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if (($scheduledLeads ?? collect())->isNotEmpty())
        <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="border-b border-gray-100 px-4 py-3 dark:border-white/10 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-300">Scheduled follow-ups</p>
                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">These appear in your due queue on the follow-up date.</p>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($scheduledLeads as $lead)
                    <div class="flex items-start justify-between gap-3 px-4 py-3 sm:px-6">
                        <div>
                            <a href="{{ $lead['profile_url'] }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ $lead['name'] }}</a>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $lead['course'] }} · {{ $lead['mobile_display'] }}</p>
                            <p class="mt-1 text-xs font-medium text-sky-700 dark:text-sky-300">{{ $lead['follow_up_queue_label'] }}</p>
                        </div>
                        <div class="text-right text-xs text-gray-500 dark:text-gray-400">
                            {{ $lead['next_followup_date'] }}<br>
                            {{ $lead['next_followup_time'] }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    </div>

    @include('filament.pages.partials.log-call-modal', [
        'showLogCallModal' => $showLogCallModal,
        'logCallForm' => $logCallForm,
        'logCallContext' => $logCallContext ?? 'lead',
        'logCallStep' => $logCallStep ?? 'direction',
        'logCallSteps' => $logCallSteps ?? ['direction', 'connected', 'who', 'visit_status', 'notes', 'followup'],
        'logCallStepError' => $logCallStepError ?? null,
        'showCustomFollowUpDate' => $showCustomFollowUpDate ?? false,
        'showCustomFollowUpTime' => $showCustomFollowUpTime ?? false,
        'logCallModalMode' => $logCallModalMode ?? 'queue',
        'logCallLeadName' => $logCallLeadName ?? null,
        'logCallLeadPhone' => $logCallLeadPhone ?? null,
    ])
</div>

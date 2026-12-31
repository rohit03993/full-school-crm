@php
    $slaStuckTotal = (int) (($sla['untouched_total'] ?? 0) + ($sla['overdue_total'] ?? 0));
    $visitBookedTotal = (int) ($visitBooked['total'] ?? 0);
    $convertedTotal = (int) ($converted['total'] ?? 0);
@endphp

<div class="w-full space-y-4 pb-24 lg:pb-8">
    {{-- Date Range Filter Bar --}}
    <div class="flex flex-col gap-3 rounded-2xl bg-white p-3.5 shadow-sm ring-1 ring-slate-200/80 sm:flex-row sm:items-center sm:justify-between dark:bg-gray-900 dark:ring-white/10">
        <div class="flex flex-nowrap items-center gap-1.5 overflow-x-auto pb-1 sm:flex-wrap sm:overflow-visible sm:pb-0">
            @foreach ([
                'today' => 'Today',
                'yesterday' => 'Yesterday',
                '7d' => '7 Days',
                '30d' => '30 Days',
                'month' => 'This Month',
                'all' => 'All Time',
                'custom' => 'Custom',
            ] as $presetKey => $presetLabel)
                <button
                    type="button"
                    wire:click="setDatePreset('{{ $presetKey }}')"
                    @class([
                        'shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-xs font-semibold transition',
                        'bg-amber-500 text-white shadow-2xs' => $datePreset === $presetKey,
                        'bg-slate-100 text-slate-700 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10' => $datePreset !== $presetKey,
                    ])
                >
                    {{ $presetLabel }}
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @if (! empty($importOptions))
                <select wire:model.live="importId" class="fi-crm-input min-h-9 max-w-[220px] rounded-xl text-xs font-medium" aria-label="Filter by import batch">
                    <option value="">All batches / sources</option>
                    @foreach ($importOptions as $impId => $impName)
                        <option value="{{ $impId }}">{{ \Illuminate\Support\Str::limit($impName, 28) }}</option>
                    @endforeach
                </select>
            @endif
            @if ($datePreset === 'custom')
                <input type="date" wire:model.live="customFrom" class="fi-crm-input min-h-9 rounded-xl text-xs" aria-label="From date" />
                <span class="text-xs text-slate-400">to</span>
                <input type="date" wire:model.live="customTo" class="fi-crm-input min-h-9 rounded-xl text-xs" aria-label="To date" />
            @else
                <span class="inline-flex items-center rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-white/5 dark:text-slate-300">{{ $rangeLabel }}</span>
            @endif
        </div>
    </div>

    {{-- SLA Risk Alert Banner --}}
    @if ($slaStuckTotal > 0)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-rose-200 bg-rose-50/80 px-4 py-3 text-xs text-rose-900 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="inline-flex items-center rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">SLA Alert</span>
                @if (($sla['untouched_total'] ?? 0) > 0)
                    <span><strong>{{ number_format($sla['untouched_total']) }}</strong> assigned lead(s) untouched &gt; {{ $sla['untouched_hours'] }}h</span>
                @endif
                @if (($sla['overdue_total'] ?? 0) > 0)
                    <span>· <strong>{{ number_format($sla['overdue_total']) }}</strong> follow-up(s) overdue &gt; {{ $sla['overdue_hours'] }}h</span>
                @endif
            </div>
            <button
                type="button"
                wire:click="setActiveSection('sla_risk')"
                class="shrink-0 rounded-full bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-2xs transition hover:bg-rose-500"
            >
                Inspect &amp; Reclaim →
            </button>
        </div>
    @endif

    {{-- Section Navigation Tabs --}}
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3 dark:border-white/10">
        @foreach ([
            ['key' => 'overview', 'label' => 'Funnel & Channel ROI', 'badge' => null, 'badgeClass' => ''],
            ['key' => 'visits_booked', 'label' => 'All Live Visits Booked', 'badge' => $visitBookedTotal, 'badgeClass' => 'bg-amber-100 text-amber-800'],
            ['key' => 'converted', 'label' => 'Enrolled in Period', 'badge' => $convertedTotal, 'badgeClass' => 'bg-emerald-100 text-emerald-800'],
            ['key' => 'sla_risk', 'label' => 'SLA Risk & Reclaim', 'badge' => $slaStuckTotal, 'badgeClass' => $slaStuckTotal > 0 ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-600'],
        ] as $tab)
            <button
                type="button"
                wire:click="setActiveSection('{{ $tab['key'] }}')"
                @class([
                    'inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-bold transition sm:text-sm',
                    'bg-slate-900 text-white shadow-sm dark:bg-amber-500 dark:text-slate-950' => $activeSection === $tab['key'],
                    'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-gray-900 dark:text-slate-300 dark:ring-white/10' => $activeSection !== $tab['key'],
                ])
            >
                <span>{{ $tab['label'] }}</span>
                @if ($tab['badge'] !== null)
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums {{ $activeSection === $tab['key'] ? 'bg-white/20 text-white dark:bg-slate-950/20 dark:text-slate-950' : $tab['badgeClass'] }}">
                        {{ number_format($tab['badge']) }}
                    </span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- SECTION 1: FUNNEL & CHANNEL ROI + TEAM LEADERBOARD --}}
    @if ($activeSection === 'overview')
        {{-- Conversion Funnel Strip --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                ['label' => 'Total Leads', 'value' => $funnel['total_leads'], 'sub' => number_format($funnel['unassigned']).' unassigned →', 'accent' => 'border-t-slate-500', 'tone' => 'text-slate-950 dark:text-white', 'click' => null, 'href' => $allLeadsUrl ? $allLeadsUrl.'?activeTab=unassigned' : null],
                ['label' => 'Contacted', 'value' => $funnel['contacted'], 'sub' => $funnel['contacted_pct'].'% dialed', 'accent' => 'border-t-sky-500', 'tone' => 'text-sky-700 dark:text-sky-400', 'click' => null, 'href' => null],
                ['label' => 'Connected', 'value' => $funnel['connected'], 'sub' => $funnel['connect_rate_pct'].'% pickup rate', 'accent' => 'border-t-indigo-500', 'tone' => 'text-indigo-700 dark:text-indigo-400', 'click' => null, 'href' => null],
                ['label' => 'Visits Booked', 'value' => $funnel['visit_booked'], 'sub' => 'Cohort · View all →', 'accent' => 'border-t-amber-500', 'tone' => 'text-amber-700 dark:text-amber-400', 'click' => 'visits_booked', 'href' => null],
                ['label' => 'Campus Visited', 'value' => $funnel['campus_visited'], 'sub' => $funnel['visit_showup_pct'].'% show-up', 'accent' => 'border-t-purple-500', 'tone' => 'text-purple-700 dark:text-purple-400', 'click' => null, 'href' => null],
                ['label' => 'Converted', 'value' => $funnel['converted'], 'sub' => $funnel['conversion_pct'].'% of cohort · View →', 'accent' => 'border-t-emerald-500', 'tone' => 'text-emerald-700 dark:text-emerald-400', 'click' => 'converted', 'href' => null],
            ] as $card)
                @if ($card['href'])
                    <a
                        href="{{ $card['href'] }}"
                        @class([
                            'block rounded-2xl border-t-2 bg-white px-4 py-3.5 shadow-sm ring-1 ring-slate-200/70 transition hover:ring-amber-400 dark:bg-gray-900 dark:ring-white/10',
                            $card['accent'],
                        ])
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $card['label'] }}</p>
                        <p class="mt-1.5 text-2xl font-extrabold tabular-nums {{ $card['tone'] }}">{{ number_format($card['value']) }}</p>
                        <p class="mt-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300">{{ $card['sub'] }}</p>
                    </a>
                @else
                    <div
                        @if ($card['click']) wire:click="setActiveSection('{{ $card['click'] }}')" role="button" tabindex="0" @endif
                        @class([
                            'rounded-2xl border-t-2 bg-white px-4 py-3.5 shadow-sm ring-1 ring-slate-200/70 dark:bg-gray-900 dark:ring-white/10',
                            $card['accent'],
                            'cursor-pointer transition hover:ring-amber-400' => $card['click'] !== null,
                        ])
                    >
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $card['label'] }}</p>
                        <p class="mt-1.5 text-2xl font-extrabold tabular-nums {{ $card['tone'] }}">{{ number_format($card['value']) }}</p>
                        <p class="mt-0.5 text-[11px] font-semibold text-slate-500 dark:text-slate-400">{{ $card['sub'] }}</p>
                    </div>
                @endif
            @endforeach
        </div>

        @if (! empty($lostReasons))
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Lost Reason Breakdown (Not Interested)</h3>
                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ number_format($funnel['closed_lost'] ?? 0) }} total closed/lost</span>
                </div>
                <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($lostReasons as $lr)
                        <div class="flex items-center justify-between rounded-xl bg-rose-50/60 px-3 py-2 ring-1 ring-rose-200/60 dark:bg-rose-500/10 dark:ring-rose-500/20">
                            <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $lr['label'] }}</span>
                            <span class="text-xs font-bold text-rose-700 dark:text-rose-300">{{ $lr['count'] }} ({{ $lr['pct'] }}%)</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Pipeline Snapshot Pills --}}
        <div class="flex flex-wrap items-center gap-2 rounded-2xl bg-slate-50 px-4 py-2.5 text-xs text-slate-700 ring-1 ring-slate-200/70 dark:bg-white/[0.03] dark:text-slate-300 dark:ring-white/10">
            <span class="font-bold text-slate-900 dark:text-white">Pipeline snapshot:</span>
            <a href="{{ $allLeadsUrl ? $allLeadsUrl.'?activeTab=open' : '#' }}" class="rounded-full bg-white px-2.5 py-0.5 font-semibold ring-1 ring-slate-200 transition hover:ring-amber-400 dark:bg-gray-900 dark:ring-white/10">Not called: <strong>{{ number_format($funnel['not_called']) }}</strong> →</a>
            <a href="{{ $allLeadsUrl ? $allLeadsUrl.'?activeTab=open' : '#' }}" class="rounded-full bg-sky-50 px-2.5 py-0.5 font-semibold text-sky-800 ring-1 ring-sky-200 transition hover:ring-sky-400">Active nurture (Interested / Follow-up / Ready): <strong>{{ number_format($funnel['in_progress']) }}</strong> →</a>
            <a href="{{ $allLeadsUrl ? $allLeadsUrl.'?activeTab=closed_lost' : '#' }}" class="rounded-full bg-rose-50 px-2.5 py-0.5 font-semibold text-rose-800 ring-1 ring-rose-200 transition hover:ring-rose-400">Closed / Lost: <strong>{{ number_format($funnel['closed_lost']) }}</strong> →</a>
        </div>

        {{-- Marketing Channel / Source ROI Table --}}
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
            <div class="border-b border-slate-100 px-4 py-3.5 sm:px-5 dark:border-white/10">
                <h2 class="text-base font-bold text-slate-950 dark:text-white">Marketing Channel ROI</h2>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Compare which lead sources convert best into connected calls, campus visits, and enrolled admissions.</p>
            </div>

            @if ($sources === [])
                <p class="px-5 py-8 text-sm text-slate-500">No leads found for {{ $rangeLabel }}.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-white/10">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                            <tr>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Channel / Source</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Leads</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Contacted</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Connected (%)</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Visits Booked</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Campus Visited</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Converted</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Conv %</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Closed / Lost</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                            @foreach ($sources as $row)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                                    <td class="whitespace-nowrap px-4 py-3 font-bold text-slate-900 dark:text-white">{{ $row['label'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-white">{{ number_format($row['leads']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700 dark:text-slate-300">{{ number_format($row['contacted']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-indigo-700 dark:text-indigo-300">{{ number_format($row['connected']) }} <span class="text-xs text-slate-400">({{ $row['connect_rate'] }}%)</span></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-amber-700 dark:text-amber-300">{{ number_format($row['visit_booked']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-sky-700 dark:text-sky-300">{{ number_format($row['campus_visited']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($row['converted']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <span @class([
                                            'inline-flex rounded-full px-2 py-0.5 text-xs font-bold tabular-nums',
                                            'bg-emerald-50 text-emerald-700' => $row['conversion_rate'] >= 10,
                                            'bg-amber-50 text-amber-700' => $row['conversion_rate'] > 0 && $row['conversion_rate'] < 10,
                                            'bg-slate-100 text-slate-500' => $row['conversion_rate'] === 0,
                                        ])>{{ $row['conversion_rate'] }}%</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-rose-600 dark:text-rose-400">{{ number_format($row['closed_lost']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Team Calling Leaderboard --}}
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3.5 sm:px-5 dark:border-white/10">
                <div>
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Calling Team Leaderboard (Leads Only)</h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Auto-detected lead telecallers only — enrolled student &amp; academic calls are tracked separately under Students → Student call log.</p>
                </div>
                @if ($callReportUrl)
                    <a href="{{ $callReportUrl }}" class="text-xs font-semibold text-amber-700 hover:underline">Open full Call Report →</a>
                @endif
            </div>

            @if ($teamBoard === [])
                <p class="px-5 py-8 text-sm text-slate-500">No calling activity recorded in this period.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-white/10">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                            <tr>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Caller</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Calls</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Connected</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Talk Time</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Speed to Lead</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Visits Booked</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Campus Visits</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Admissions</th>
                                <th class="whitespace-nowrap px-4 py-3 text-right">Still to Call</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                            @foreach ($teamBoard as $caller)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                                    <td class="whitespace-nowrap px-4 py-3 font-bold text-slate-900 dark:text-white">{{ $caller['name'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">{{ number_format($caller['calls']) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($caller['connected']) }} <span class="text-xs text-slate-400">({{ $caller['connected_rate'] }}%)</span></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-indigo-700 dark:text-indigo-300">{{ $caller['talk_time_label'] ?? '0m' }} <span class="block text-[11px] text-slate-400">Avg {{ $caller['avg_talk_label'] ?? '—' }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">{{ $caller['speed_to_lead_label'] ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-amber-700 dark:text-amber-300">{{ number_format($caller['visit_scheduled'] ?? 0) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-sky-700 dark:text-sky-300">{{ number_format($caller['campus_visits'] ?? 0) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-bold tabular-nums text-emerald-700 dark:text-emerald-400">{{ number_format($caller['admissions'] ?? 0) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-amber-700 dark:text-amber-400">{{ number_format($caller['waiting']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- SECTION 2: VISITS BOOKED --}}
    @if ($activeSection === 'visits_booked')
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-col gap-3 border-b border-slate-100 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5 dark:border-white/10">
                <div>
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Leads with Campus Visit Booked ({{ number_format($visitBookedTotal) }})</h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Open leads marked <strong>Visit Scheduled</strong> — track upcoming visits and follow up on no-shows.</p>
                </div>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, mobile, enquiry no." class="fi-crm-input min-h-10 w-full sm:w-64" />
            </div>

            @if (($visitBooked['rows'] ?? []) === [])
                <p class="px-5 py-10 text-center text-sm text-slate-500">No leads currently have status Visit Scheduled.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-white/10">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                            <tr>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Lead</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Class</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Source</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Scheduled / Follow-up</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Assigned Caller</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Last Call Note</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                            @foreach ($visitBooked['rows'] as $row)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <a href="{{ $row['profile_url'] }}" class="font-bold text-primary-600 hover:underline">{{ $row['name'] }}</a>
                                        <p class="text-xs text-slate-500">{{ \App\Support\CrmAccess::studentMobileLabel(auth()->user(), $row['mobile']) }} · <span class="font-mono">{{ $row['enquiry_number'] }}</span></p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-700 dark:text-slate-300">{{ $row['course'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3"><span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">{{ $row['source'] }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span class="font-semibold {{ $row['is_overdue'] ? 'text-rose-600' : 'text-slate-900 dark:text-white' }}">{{ $row['scheduled_at'] }}</span>
                                        @if ($row['is_overdue'])
                                            <span class="ml-1 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700">Overdue</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-700 dark:text-slate-300">{{ $row['caller'] }}</td>
                                    <td class="max-w-xs truncate px-4 py-3 text-xs text-slate-600 dark:text-slate-400">{{ $row['last_notes'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- SECTION 3: CONVERTED STUDENTS --}}
    @if ($activeSection === 'converted')
        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-col gap-3 border-b border-slate-100 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5 dark:border-white/10">
                <div>
                    <h2 class="text-base font-bold text-slate-950 dark:text-white">Converted Leads → Enrolled Students ({{ number_format($convertedTotal) }})</h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Leads who successfully converted into enrolled admissions during {{ $rangeLabel }}.</p>
                </div>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, mobile, enquiry no." class="fi-crm-input min-h-10 w-full sm:w-64" />
            </div>

            @if (($converted['rows'] ?? []) === [])
                <p class="px-5 py-10 text-center text-sm text-slate-500">No lead-to-admission conversions in {{ $rangeLabel }}.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-white/10">
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-slate-400">
                            <tr>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Student</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Enrollment #</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Course / Batch</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Lead Source</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Worked By</th>
                                <th class="whitespace-nowrap px-4 py-3 text-left">Converted On</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                            @foreach ($converted['rows'] as $row)
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <a href="{{ $row['profile_url'] }}" class="font-bold text-emerald-700 hover:underline dark:text-emerald-400">{{ $row['name'] }}</a>
                                        <p class="text-xs text-slate-500">{{ \App\Support\CrmAccess::studentMobileLabel(auth()->user(), $row['mobile']) }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-bold text-slate-800 dark:text-slate-200">{{ $row['enrollment_number'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-700 dark:text-slate-300">
                                        {{ $row['course'] }}
                                        @if ($row['batch'])
                                            <span class="block text-xs text-slate-400">{{ $row['batch'] }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3"><span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">{{ $row['source'] }}</span></td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-700 dark:text-slate-300">{{ $row['caller'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-400">{{ $row['enrolled_at'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- SECTION 4: SLA RISK & 1-CLICK RECLAIM --}}
    @if ($activeSection === 'sla_risk')
        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-950 dark:text-white">SLA Aging &amp; Stale Lead Reclaim</h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Assigned leads sitting untouched &gt; {{ $sla['untouched_hours'] }}h or with overdue callbacks &gt; {{ $sla['overdue_hours'] }}h. Reclaim returns them to Unassigned so you can Round-Robin them to available callers.
                        </p>
                    </div>
                    @if ($canReassign && $slaStuckTotal > 0)
                        <div class="flex flex-wrap gap-2">
                            @if (($sla['untouched_total'] ?? 0) > 0)
                                <button
                                    type="button"
                                    wire:click="reclaimLeads('untouched')"
                                    wire:confirm="Reclaim all {{ $sla['untouched_total'] }} untouched lead(s) back to Unassigned?"
                                    class="rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition hover:bg-amber-400"
                                >
                                    Reclaim All Untouched ({{ number_format($sla['untouched_total']) }})
                                </button>
                            @endif
                            @if (($sla['overdue_total'] ?? 0) > 0)
                                <button
                                    type="button"
                                    wire:click="reclaimLeads('overdue')"
                                    wire:confirm="Reclaim all {{ $sla['overdue_total'] }} overdue lead(s) back to Unassigned?"
                                    class="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition hover:bg-rose-500"
                                >
                                    Reclaim All Overdue ({{ number_format($sla['overdue_total']) }})
                                </button>
                            @endif
                        </div>
                    @endif
                </div>

                @if (($sla['by_caller'] ?? []) === [])
                    <p class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800">All clear — zero assigned leads are sitting past SLA thresholds right now.</p>
                @else
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($sla['by_caller'] as $entry)
                            <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 dark:border-white/10 dark:bg-white/[0.03]">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="font-bold text-slate-900 dark:text-white">{{ $entry['name'] }}</p>
                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-bold text-rose-800">{{ number_format($entry['total_stuck']) }} stuck</span>
                                </div>
                                <div class="mt-2 flex gap-3 text-xs text-slate-600 dark:text-slate-300">
                                    <button type="button" wire:click="setSlaView('untouched', {{ $entry['user_id'] }})" class="hover:underline">Untouched: <strong>{{ $entry['untouched'] }}</strong></button>
                                    <button type="button" wire:click="setSlaView('overdue', {{ $entry['user_id'] }})" class="hover:underline">Overdue: <strong>{{ $entry['overdue'] }}</strong></button>
                                </div>
                                @if ($canReassign)
                                    <div class="mt-3 flex flex-wrap gap-1.5">
                                        @if ($entry['untouched'] > 0)
                                            <button
                                                type="button"
                                                wire:click="reclaimLeads('untouched', {{ $entry['user_id'] }})"
                                                wire:confirm="Reclaim {{ $entry['untouched'] }} untouched lead(s) from {{ $entry['name'] }}?"
                                                class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-300 hover:bg-amber-50"
                                            >
                                                Reclaim untouched
                                            </button>
                                        @endif
                                        @if ($entry['overdue'] > 0)
                                            <button
                                                type="button"
                                                wire:click="reclaimLeads('overdue', {{ $entry['user_id'] }})"
                                                wire:confirm="Reclaim {{ $entry['overdue'] }} overdue lead(s) from {{ $entry['name'] }}?"
                                                class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-semibold text-rose-700 ring-1 ring-rose-300 hover:bg-rose-50"
                                            >
                                                Reclaim overdue
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($slaLeads !== [])
                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/80 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 dark:border-white/10">
                        <div class="flex gap-2">
                            <button type="button" wire:click="setSlaView('untouched', {{ $slaStaffId ?? 'null' }})" @class(['rounded-full px-3 py-1 text-xs font-bold', 'bg-amber-500 text-white' => $slaMode === 'untouched', 'bg-slate-100 text-slate-600' => $slaMode !== 'untouched'])>Untouched &gt; {{ $sla['untouched_hours'] }}h</button>
                            <button type="button" wire:click="setSlaView('overdue', {{ $slaStaffId ?? 'null' }})" @class(['rounded-full px-3 py-1 text-xs font-bold', 'bg-rose-600 text-white' => $slaMode === 'overdue', 'bg-slate-100 text-slate-600' => $slaMode !== 'overdue'])>Overdue &gt; {{ $sla['overdue_hours'] }}h</button>
                            @if ($slaStaffId !== null)
                                <button type="button" wire:click="setSlaView('{{ $slaMode }}', null)" class="text-xs font-semibold text-primary-600 hover:underline">Show all callers</button>
                            @endif
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-white/10">
                            <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-white/5">
                                <tr>
                                    <th class="whitespace-nowrap px-4 py-3 text-left">Lead</th>
                                    <th class="whitespace-nowrap px-4 py-3 text-left">Class</th>
                                    <th class="whitespace-nowrap px-4 py-3 text-left">Source</th>
                                    <th class="whitespace-nowrap px-4 py-3 text-left">Assigned Caller</th>
                                    <th class="whitespace-nowrap px-4 py-3 text-left">{{ $slaMode === 'overdue' ? 'Overdue Since' : 'Assigned Since' }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                                @foreach ($slaLeads as $row)
                                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                                        <td class="whitespace-nowrap px-4 py-3">
                                            <a href="{{ $row['profile_url'] }}" class="font-bold text-primary-600 hover:underline">{{ $row['name'] }}</a>
                                            <p class="text-xs text-slate-500">{{ \App\Support\CrmAccess::studentMobileLabel(auth()->user(), $row['mobile']) }}</p>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-slate-700 dark:text-slate-300">{{ $row['course'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-600">{{ $row['source'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $row['caller'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 font-semibold text-rose-600">{{ $slaMode === 'overdue' ? ($row['due_at'] ?? '—') : ($row['assigned_at'] ?? '—') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>

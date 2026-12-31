@php
    use App\Filament\Pages\StudentProfilePage;
@endphp

<div class="w-full space-y-4 pb-24 lg:pb-6">
    {{-- Call Scope Toggle (defaults to Lead Calls Only so enrolled/academic calls stay separate) --}}
    @if (\App\Support\CrmAccess::canAccessEnrolledStudents(auth()->user()))
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-white px-4 py-2.5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach ([
                    'leads' => 'Lead Calls Only',
                    'enrolled' => 'Enrolled Student Calls',
                    'all' => 'All Calls',
                ] as $scopeKey => $scopeLabel)
                    <button
                        type="button"
                        wire:click="setCallScope('{{ $scopeKey }}')"
                        @class([
                            'rounded-full px-3 py-1.5 text-xs font-bold transition',
                            'bg-amber-500 text-white shadow-2xs' => ($callScope ?? 'leads') === $scopeKey,
                            'bg-slate-100 text-slate-700 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10' => ($callScope ?? 'leads') !== $scopeKey,
                        ])
                    >
                        {{ $scopeLabel }}
                    </button>
                @endforeach
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                @if (($callScope ?? 'leads') === 'leads')
                    Showing auto-detected lead telecallers only (enrolled student calls excluded).
                @elseif (($callScope ?? 'leads') === 'enrolled')
                    Showing enrolled student / academic service calls only.
                @else
                    Showing both lead calls and enrolled student service calls.
                @endif
            </p>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([
            ['label' => 'Total calls', 'value' => $summary['total'] ?? 0, 'sub' => null, 'tone' => '', 'accent' => 'border-t-slate-400'],
            ['label' => 'Connected', 'value' => $summary['connected'] ?? 0, 'sub' => null, 'tone' => 'text-emerald-700 dark:text-emerald-400', 'accent' => 'border-t-emerald-500'],
            ['label' => 'Not connected', 'value' => $summary['not_connected'] ?? 0, 'sub' => null, 'tone' => 'text-danger-600 dark:text-danger-400', 'accent' => 'border-t-rose-500'],
            ['label' => 'Talk time', 'value' => $summary['talk_time_label'] ?? '0s', 'sub' => 'Avg '.($summary['avg_talk_label'] ?? '—'), 'tone' => 'text-indigo-700 dark:text-indigo-400', 'accent' => 'border-t-indigo-500'],
            ['label' => 'New calls', 'value' => $summary['new_calls'] ?? 0, 'sub' => null, 'tone' => 'text-primary-700 dark:text-primary-400', 'accent' => 'border-t-sky-500'],
            ['label' => 'Follow-up calls', 'value' => $summary['followup_calls'] ?? 0, 'sub' => ($summary['visit_scheduled'] ?? 0) > 0 ? ($summary['visit_scheduled'].' visits booked') : null, 'tone' => 'text-amber-700 dark:text-amber-400', 'accent' => 'border-t-amber-500'],
        ] as $stat)
            <div @class(['rounded-2xl border-t-2 bg-white px-4 py-3.5 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10', $stat['accent']])>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ $stat['label'] }}</p>
                <p @class(['mt-1.5 text-2xl font-extrabold tabular-nums text-slate-950 dark:text-white', $stat['tone']])>{{ $stat['value'] }}</p>
                @if (filled($stat['sub']))
                    <p class="mt-0.5 text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ $stat['sub'] }}</p>
                @endif
            </div>
        @endforeach
    </div>

    <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        @php
            $todayStr = today()->toDateString();
            $yesterdayStr = today()->subDay()->toDateString();
            $activePreset = match (true) {
                $dateFrom === $todayStr && $dateTo === $todayStr => 'today',
                $dateFrom === $yesterdayStr && $dateTo === $yesterdayStr => 'yesterday',
                $dateFrom === today()->subDays(6)->toDateString() && $dateTo === $todayStr => '7d',
                $dateFrom === today()->subDays(29)->toDateString() && $dateTo === $todayStr => '30d',
                $dateFrom === today()->startOfMonth()->toDateString() && $dateTo === $todayStr => 'month',
                default => 'custom',
            };
        @endphp
        <div class="mb-3 flex flex-wrap items-center gap-1.5">
            @foreach ([
                'today' => 'Today',
                'yesterday' => 'Yesterday',
                '7d' => '7 Days',
                '30d' => '30 Days',
                'month' => 'This Month',
            ] as $presetKey => $presetLabel)
                <button
                    type="button"
                    wire:click="setDatePreset('{{ $presetKey }}')"
                    @class([
                        'rounded-full px-3 py-1 text-xs font-semibold transition',
                        'bg-amber-500 text-white shadow-2xs' => $activePreset === $presetKey,
                        'bg-slate-100 text-slate-700 hover:bg-slate-200/80 dark:bg-white/5 dark:text-slate-300 dark:hover:bg-white/10' => $activePreset !== $presetKey,
                    ])
                >
                    {{ $presetLabel }}
                </button>
            @endforeach
        </div>
        <div class="fi-crm-form grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">From</label>
                <input type="date" wire:model.live="dateFrom" class="fi-crm-input mt-2 block w-full" />
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">To</label>
                <input type="date" wire:model.live="dateTo" class="fi-crm-input mt-2 block w-full" />
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Connection</label>
                <x-crm.select wire:model.live="connectionFilter" class="mt-2">
                    <option value="all">All</option>
                    <option value="connected">Connected</option>
                    <option value="not_connected">Not connected</option>
                </x-crm.select>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Call type</label>
                <x-crm.select wire:model.live="callTypeFilter" class="mt-2">
                    <option value="all">All</option>
                    <option value="new">New (first-ever)</option>
                    <option value="followup">Follow-up</option>
                </x-crm.select>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Purpose</label>
                <x-crm.select wire:model.live="purposeFilter" class="mt-2">
                    <option value="">Any</option>
                    @foreach ($purposeOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-crm.select>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Not connected reason</label>
                <x-crm.select wire:model.live="callStatusFilter" class="mt-2">
                    <option value="">Any</option>
                    @foreach ($notConnectedOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-crm.select>
            </div>
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Visit status set to</label>
                <x-crm.select wire:model.live="visitStatusFilter" class="mt-2">
                    <option value="">Any</option>
                    @foreach ($visitStatusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-crm.select>
            </div>
            @if ($canViewAllStaff)
                <div>
                    <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Staff</label>
                    <x-crm.select wire:model.live="staffUserId" class="mt-2">
                        <option value="">All staff</option>
                        @foreach ($staffOptions as $staff)
                            <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                        @endforeach
                    </x-crm.select>
                </div>
            @endif
            <div @class(['sm:col-span-2' => ! $canViewAllStaff, 'lg:col-span-2' => $canViewAllStaff])>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400">Search student</label>
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Name, mobile, parent name"
                    class="fi-crm-input mt-2 block w-full"
                />
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Export uses the filters above
                @if (($summary['total'] ?? 0) > 0)
                    · <span class="font-semibold text-gray-700 dark:text-gray-200">{{ $summary['total'] }}</span> row(s)
                @endif
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50 dark:text-gray-300 dark:ring-white/10 dark:hover:bg-white/5"
                >
                    Reset filters
                </button>
                <button
                    type="button"
                    wire:click="exportCsv"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-500"
                >
                    Export CSV
                    @if (($summary['total'] ?? 0) > 0)
                        <span class="rounded-md bg-white/20 px-1.5 py-0.5 text-[11px] tabular-nums">{{ $summary['total'] }}</span>
                    @endif
                </button>
            </div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-100 px-4 py-4 dark:border-white/10 sm:px-5">
            <div>
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ $canViewAllStaff ? 'Caller productivity' : 'Your calling work' }}
                </h2>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    Calls and results use {{ \Illuminate\Support\Carbon::parse($dateFrom)->format('d M') }} – {{ \Illuminate\Support\Carbon::parse($dateTo)->format('d M Y') }}.
                    Assigned and still to call are leads right now. Lead follow-ups and student follow-ups are kept apart.
                    @if ($canViewAllStaff)
                        Select a caller to open their calls.
                    @endif
                </p>
            </div>
            @if ($canViewAllStaff && filled($staffUserId))
                <button
                    type="button"
                    wire:click="showCaller({{ (int) $staffUserId }})"
                    class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50 dark:text-gray-300 dark:ring-white/10 dark:hover:bg-white/5"
                >
                    Show every caller
                </button>
            @endif
        </div>

        @if (($callers ?? []) === [])
            <p class="px-4 py-8 text-sm text-gray-500 dark:text-gray-400 sm:px-5">No assigned leads and no calls in these dates.</p>
        @else
            <style>
                .caller-board-table { display: none; }
                .caller-board-cards { display: block; }
                @media (min-width: 1024px) {
                    .caller-board-table { display: block; }
                    .caller-board-cards { display: none; }
                }
            </style>
            <div class="caller-board-table overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach (['Caller', 'Assigned', 'Still to call', 'Lead follow-ups', 'Student follow-ups', 'Calls', 'Connected', 'Talk time', 'Speed to lead', 'Visits booked', 'Campus visits', 'Admissions', 'Interested', 'Admission ready', 'Not interested'] as $heading)
                                <th @class([
                                    'px-3.5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400',
                                    'whitespace-nowrap text-left' => $heading === 'Caller',
                                    'whitespace-nowrap text-right' => $heading !== 'Caller',
                                ])>{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($callers as $caller)
                            @php
                                $speedMins = $caller['avg_speed_to_lead_minutes'] ?? null;
                                $speedTone = $speedMins === null
                                    ? 'text-gray-400'
                                    : ($speedMins <= 30
                                        ? 'text-emerald-700 dark:text-emerald-400'
                                        : ($speedMins <= 240 ? 'text-amber-700 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400'));
                            @endphp
                            <tr @class([
                                'transition',
                                'bg-primary-50/80 dark:bg-primary-500/10' => (int) ($staffUserId ?? 0) === (int) $caller['user_id'],
                            ])>
                                <td class="whitespace-nowrap px-3.5 py-3">
                                    @if ($canViewAllStaff)
                                        <button type="button" wire:click="showCaller({{ (int) $caller['user_id'] }})" class="text-left text-sm font-semibold text-gray-950 hover:text-primary-700 dark:text-white">{{ $caller['name'] }}</button>
                                    @else
                                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $caller['name'] }}</p>
                                    @endif
                                    @if (($caller['active_days'] ?? 0) > 0)
                                        <p class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $caller['active_days'] }}d · {{ $caller['calls_per_day'] ?? 0 }}/day
                                            @if (filled($caller['active_window_label'] ?? null))
                                                · {{ $caller['active_window_label'] }}
                                            @endif
                                        </p>
                                    @endif
                                </td>
                                @foreach ([
                                    'assigned' => ['value' => $caller['assigned'], 'class' => 'text-gray-950 dark:text-white', 'sub' => null, 'subMetric' => null],
                                    'waiting' => ['value' => $caller['waiting'], 'class' => $caller['waiting'] > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-gray-950 dark:text-white', 'sub' => null, 'subMetric' => null],
                                    'followups_due' => ['value' => $caller['followups_due'], 'class' => $caller['followups_due'] > 0 ? 'text-danger-600 dark:text-danger-400' : 'text-gray-950 dark:text-white', 'sub' => ($caller['followups_upcoming'] ?? 0) > 0 ? ($caller['followups_upcoming'].' next 7d') : null, 'subMetric' => 'followups_upcoming'],
                                    'student_followups_due' => ['value' => $caller['student_followups_due'], 'class' => $caller['student_followups_due'] > 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-gray-950 dark:text-white', 'sub' => ($caller['student_followups_upcoming'] ?? 0) > 0 ? ($caller['student_followups_upcoming'].' next 7d') : null, 'subMetric' => 'student_followups_upcoming'],
                                    'calls' => ['value' => $caller['calls'], 'class' => 'text-gray-950 dark:text-white', 'sub' => ($caller['unique_leads'] ?? 0) > 0 ? ($caller['unique_leads'].' unique') : null, 'subMetric' => null],
                                ] as $metric => $cell)
                                    <td class="px-3.5 py-3 text-right">
                                        <button
                                            type="button"
                                            wire:click="openCallerDetail({{ (int) $caller['user_id'] }}, '{{ $metric }}')"
                                            @disabled((int) $cell['value'] === 0)
                                            @class([
                                                'text-sm font-semibold tabular-nums',
                                                $cell['class'],
                                                'hover:underline' => (int) $cell['value'] > 0,
                                                'cursor-default' => (int) $cell['value'] === 0,
                                            ])
                                        >{{ number_format($cell['value']) }}</button>
                                        @if (filled($cell['sub']))
                                            @if (filled($cell['subMetric']))
                                                <button
                                                    type="button"
                                                    wire:click="openCallerDetail({{ (int) $caller['user_id'] }}, '{{ $cell['subMetric'] }}')"
                                                    class="mt-0.5 block w-full text-right text-[11px] font-medium tabular-nums text-sky-700 hover:underline dark:text-sky-400"
                                                >{{ $cell['sub'] }}</button>
                                            @else
                                                <p class="mt-0.5 text-[11px] tabular-nums text-gray-500 dark:text-gray-400">{{ $cell['sub'] }}</p>
                                            @endif
                                        @endif
                                    </td>
                                @endforeach
                                <td class="px-3.5 py-3 text-right">
                                    <button
                                        type="button"
                                        wire:click="openCallerDetail({{ (int) $caller['user_id'] }}, 'connected')"
                                        @disabled((int) $caller['connected'] === 0)
                                        @class([
                                            'text-sm font-semibold tabular-nums text-emerald-700 dark:text-emerald-400',
                                            'hover:underline' => (int) $caller['connected'] > 0,
                                        ])
                                    >{{ number_format($caller['connected']) }}</button>
                                    <div class="ml-auto mt-1 h-1.5 w-14 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ (int) $caller['connected_rate'] }}%"></div>
                                    </div>
                                    <p class="mt-0.5 text-[11px] tabular-nums text-gray-500 dark:text-gray-400">{{ (int) $caller['connected_rate'] }}%</p>
                                </td>
                                <td class="whitespace-nowrap px-3.5 py-3 text-right">
                                    <p class="text-sm font-semibold tabular-nums text-indigo-700 dark:text-indigo-300">{{ $caller['talk_time_label'] ?? '0m' }}</p>
                                    <p class="mt-0.5 text-[11px] tabular-nums text-gray-500 dark:text-gray-400">Avg {{ $caller['avg_talk_label'] ?? '—' }}</p>
                                    @if (($caller['short_connected_calls'] ?? 0) >= 3)
                                        <p class="mt-0.5 text-[10px] font-semibold text-amber-600" title="Connected calls under 15 seconds">{{ $caller['short_connected_calls'] }} short ({{ $caller['very_short_pct'] ?? 0 }}%)</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3.5 py-3 text-right">
                                    <span @class(['text-sm font-semibold tabular-nums', $speedTone])>{{ $caller['speed_to_lead_label'] ?? '—' }}</span>
                                </td>
                                @foreach ([
                                    'visit_scheduled' => ['value' => $caller['visit_scheduled'] ?? 0, 'class' => 'text-amber-700 dark:text-amber-300', 'sub' => null],
                                    'campus_visits' => ['value' => $caller['campus_visits'] ?? 0, 'class' => 'text-sky-700 dark:text-sky-300', 'sub' => ($caller['visit_scheduled'] ?? 0) > 0 ? (($caller['show_up_pct'] ?? 0).'% show-up') : null],
                                    'admissions' => ['value' => $caller['admissions'] ?? 0, 'class' => 'text-emerald-700 dark:text-emerald-400', 'sub' => null],
                                    'interested' => ['value' => $caller['interested'], 'class' => 'text-gray-800 dark:text-gray-100', 'sub' => null],
                                    'admission_ready' => ['value' => $caller['admission_ready'], 'class' => 'text-primary-700 dark:text-primary-300', 'sub' => null],
                                    'not_interested' => ['value' => $caller['not_interested'], 'class' => 'text-gray-600 dark:text-gray-300', 'sub' => ($caller['unreachable'] ?? 0) > 0 ? ('+'.($caller['unreachable']).' unreach') : null],
                                ] as $metric => $cell)
                                    <td class="px-3.5 py-3 text-right">
                                        <button
                                            type="button"
                                            wire:click="openCallerDetail({{ (int) $caller['user_id'] }}, '{{ $metric }}')"
                                            @disabled((int) $cell['value'] === 0)
                                            @class(['text-sm font-semibold tabular-nums', $cell['class'], 'hover:underline' => (int) $cell['value'] > 0])
                                        >{{ number_format($cell['value']) }}</button>
                                        @if (filled($cell['sub']))
                                            <p class="mt-0.5 text-[10px] tabular-nums text-gray-500 dark:text-gray-400">{{ $cell['sub'] }}</p>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="caller-board-cards space-y-3 p-3">
                @foreach ($callers as $caller)
                    <div
                        @class([
                            'w-full rounded-xl p-3 text-left ring-1',
                            'bg-primary-50 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-400/30' => (int) ($staffUserId ?? 0) === (int) $caller['user_id'],
                            'bg-gray-50 ring-gray-200 dark:bg-white/5 dark:ring-white/10' => (int) ($staffUserId ?? 0) !== (int) $caller['user_id'],
                        ])
                    >
                        @if ($canViewAllStaff)
                            <button type="button" wire:click="showCaller({{ (int) $caller['user_id'] }})" class="text-left text-sm font-semibold text-gray-950 dark:text-white">{{ $caller['name'] }}</button>
                        @else
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $caller['name'] }}</p>
                        @endif
                        @if (($caller['active_days'] ?? 0) > 0)
                            <p class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">{{ $caller['active_days'] }}d active · {{ $caller['calls_per_day'] ?? 0 }} calls/day</p>
                        @endif
                        <div class="mt-2 flex flex-wrap gap-1.5 text-[11px] font-semibold">
                            <span class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-indigo-700">Talk: {{ $caller['talk_time_label'] ?? '0m' }} (avg {{ $caller['avg_talk_label'] ?? '—' }})</span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-700">Speed: {{ $caller['speed_to_lead_label'] ?? '—' }}</span>
                            @if (($caller['short_connected_calls'] ?? 0) >= 3)
                                <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-amber-700">{{ $caller['short_connected_calls'] }} short ({{ $caller['very_short_pct'] ?? 0 }}%)</span>
                            @endif
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-xs">
                            @foreach ([
                                'assigned' => 'Assigned',
                                'waiting' => 'Still to call',
                                'followups_due' => 'Lead follow-ups',
                                'student_followups_due' => 'Student follow-ups',
                                'calls' => 'Calls',
                                'connected' => 'Connected',
                                'visit_scheduled' => 'Visits booked',
                                'campus_visits' => 'Campus visits',
                                'admissions' => 'Admissions',
                                'interested' => 'Interested',
                                'admission_ready' => 'Admission ready',
                                'not_interested' => 'Not interested',
                            ] as $metric => $label)
                                <div>
                                    <dt class="text-gray-500">{{ $label }}</dt>
                                    <dd>
                                        <button type="button" wire:click.stop="openCallerDetail({{ (int) $caller['user_id'] }}, '{{ $metric }}')" class="font-semibold text-gray-950 dark:text-white">
                                            {{ number_format($caller[$metric] ?? 0) }}@if ($metric === 'connected') · {{ (int) $caller['connected_rate'] }}%@elseif ($metric === 'calls' && ($caller['unique_leads'] ?? 0) > 0) ({{ $caller['unique_leads'] }} uniq)@endif
                                        </button>
                                        @if ($metric === 'followups_due' && ($caller['followups_upcoming'] ?? 0) > 0)
                                            <button type="button" wire:click.stop="openCallerDetail({{ (int) $caller['user_id'] }}, 'followups_upcoming')" class="ml-1 text-[11px] font-medium text-sky-700 hover:underline">
                                                +{{ $caller['followups_upcoming'] }} 7d
                                            </button>
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @if ($detailOpen ?? false)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-gray-950/50 p-4 sm:items-center" wire:click.self="closeCallerDetail">
            <div class="flex max-h-[min(80dvh,36rem)] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-white/10">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Students</p>
                        <h3 class="mt-0.5 text-base font-semibold text-gray-950 dark:text-white">{{ $detailTitle }}</h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            @if (($detailTotal ?? 0) > count($detailRows ?? []))
                                Showing {{ count($detailRows ?? []) }} of {{ number_format($detailTotal) }} students
                            @else
                                {{ number_format($detailTotal ?? 0) }} {{ ($detailTotal ?? 0) === 1 ? 'student' : 'students' }}
                            @endif
                        </p>
                    </div>
                    <button type="button" wire:click="closeCallerDetail" class="rounded-lg px-3 py-1.5 text-sm font-semibold text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50 dark:text-gray-300 dark:ring-white/15 dark:hover:bg-white/5">Close</button>
                </div>
                <ul class="divide-y divide-gray-100 overflow-y-auto dark:divide-white/10">
                    @forelse ($detailRows ?? [] as $row)
                        @php
                            $who = collect([$row['father'] ?? '', $row['school'] ?? ''])->filter(fn ($part) => filled($part))->implode(' · ');
                        @endphp
                        <li>
                            @if (filled($row['url'] ?? null))
                                <a href="{{ $row['url'] }}" class="flex items-center justify-between gap-4 px-5 py-3.5 hover:bg-gray-50 dark:hover:bg-white/5">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</span>
                                        @if ($who !== '')
                                            <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">{{ $who }}</span>
                                        @endif
                                        <span class="mt-0.5 block text-xs text-gray-700 dark:text-gray-300">
                                            <x-crm.student-mobile :mobile="$row['mobile'] ?? null" />
                                        </span>
                                    </span>
                                    @if (filled($row['meta'] ?? null))
                                        <span class="max-w-[11rem] shrink-0 rounded-full bg-gray-100 px-2.5 py-1 text-right text-[11px] font-semibold leading-4 text-gray-700 dark:bg-white/10 dark:text-gray-200">{{ $row['meta'] }}</span>
                                    @endif
                                </a>
                            @else
                                <div class="flex items-center justify-between gap-4 px-5 py-3.5">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</span>
                                        @if ($who !== '')
                                            <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">{{ $who }}</span>
                                        @endif
                                        <span class="mt-0.5 block text-xs text-gray-700 dark:text-gray-300">
                                            <x-crm.student-mobile :mobile="$row['mobile'] ?? null" />
                                        </span>
                                    </span>
                                    @if (filled($row['meta'] ?? null))
                                        <span class="max-w-[11rem] shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-right text-[11px] font-semibold leading-4 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300">{{ $row['meta'] }}</span>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-10 text-center text-sm text-gray-500">No students in this list.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    @endif

    <div class="fi-section overflow-hidden rounded-xl shadow-sm ring-1 ring-gray-950/5 dark:ring-white/10">
        @if (! $calls || $calls->isEmpty())
            <div class="px-4 py-10 text-center sm:px-6">
                <p class="text-sm text-gray-500 dark:text-gray-400">No calls match these filters.</p>
            </div>
        @else
            <x-crm.responsive-table>
                <table class="min-w-full divide-y divide-gray-100 dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">When</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Student</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Caller</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Status</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Type</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Purpose</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Notes</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($calls as $call)
                            @php
                                $isNew = (int) ($firstCallIds[$call->student_id] ?? 0) === (int) $call->id;
                                $canViewCallStudent = $call->student !== null
                                    && app(\App\Services\BatchStaffAssignmentService::class)->canViewStudent(auth()->user(), $call->student);
                            @endphp
                            <tr class="hover:bg-gray-50/80 dark:hover:bg-white/5">
                                <td class="whitespace-nowrap px-4 py-3" data-label="When">
                                    <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $call->called_at?->format('d M Y, h:i A') }}</p>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $call->call_direction->label() }}</p>
                                </td>
                                <td class="crm-responsive-table__title px-4 py-3" data-label="">
                                    @if ($canViewCallStudent)
                                        <x-crm.person-name
                                            :student-id="$call->student_id"
                                            :name="$call->student?->name ?? '—'"
                                            class="text-sm"
                                        />
                                    @else
                                        <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $call->student?->name ?? '—' }}</span>
                                    @endif
                                    <p class="text-xs text-gray-500 dark:text-gray-400"><x-crm.student-mobile :mobile="$call->student?->mobile" /></p>
                                    @if ($call->enquiry && $call->enquiry->leadClassLabel() !== '—')
                                        <p class="mt-0.5 text-xs text-gray-400">{{ $call->enquiry->leadClassLabel() }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300" data-label="Caller">
                                    {{ $call->staff?->name ?? '—' }}
                                </td>
                                <td class="px-4 py-3" data-label="Status">
                                    <span @class([
                                        'inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold',
                                        'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' => $call->call_status->isConnected(),
                                        'bg-danger-100 text-danger-800 dark:bg-danger-500/15 dark:text-danger-300' => ! $call->call_status->isConnected(),
                                    ])>
                                        {{ $call->call_status->label() }}
                                    </span>
                                    @if ($call->visit_status_changed_to)
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $call->visit_status_changed_to->label() }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3" data-label="Type">
                                    <span @class([
                                        'inline-flex rounded-md px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide',
                                        'bg-primary-500/10 text-primary-700 dark:text-primary-300' => $isNew,
                                        'bg-amber-500/10 text-amber-800 dark:text-amber-300' => ! $isNew,
                                    ])>
                                        {{ $isNew ? 'New' : 'Follow-up' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3" data-label="Purpose">
                                    @if ($call->call_purpose)
                                        <span class="inline-flex rounded-md bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-800 dark:bg-white/10 dark:text-gray-200">
                                            {{ $call->call_purpose->label() }}
                                        </span>
                                    @else
                                        <span class="text-sm text-gray-400 dark:text-gray-500">—</span>
                                    @endif
                                </td>
                                <td class="crm-responsive-table__wide px-4 py-3 text-sm text-gray-600 dark:text-gray-300" data-label="Notes">
                                    {{ $call->call_notes ? \Illuminate\Support\Str::limit($call->call_notes, 80) : '—' }}
                                </td>
                                <td class="crm-responsive-table__actions whitespace-nowrap px-4 py-3 text-right" data-label="">
                                    @if ($call->student_id && $canViewCallStudent)
                                        <a
                                            href="{{ StudentProfilePage::getUrl(['record' => $call->student_id, 'tab' => 'calls']) }}"
                                            class="inline-flex items-center rounded-lg bg-primary-50 px-2.5 py-1.5 text-xs font-semibold text-primary-700 ring-1 ring-primary-200 hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/30"
                                        >
                                            Profile
                                        </a>
                                    @elseif ($call->student_id)
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                            Converted
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-crm.responsive-table>

            @if ($calls->hasPages())
                <div class="border-t border-gray-100 px-4 py-3 dark:border-white/10">
                    {{ $calls->links() }}
                </div>
            @endif
        @endif
    </div>
</div>

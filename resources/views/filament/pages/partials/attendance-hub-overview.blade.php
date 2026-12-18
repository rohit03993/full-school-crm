{{-- Attendance hub: overview + class-wise + unified feed + desk cards --}}
@php
    $studentAttPct = ((int) ($overview['students_expected'] ?? 0)) > 0
        ? min(100, (int) round(((int) ($overview['students_present'] ?? 0) / (int) $overview['students_expected']) * 100))
        : 0;
    $staffAttPct = ((int) ($overview['staff_expected'] ?? 0)) > 0
        ? min(100, (int) round(((int) ($overview['staff_present'] ?? 0) / (int) $overview['staff_expected']) * 100))
        : 0;
@endphp
<div class="space-y-5">
    {{-- Totals: Students present + Staff present only --}}
    <div class="crm-att-hub-overview overflow-visible rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-slate-900">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-4 py-3 dark:border-white/10 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h3 class="text-sm font-bold text-slate-950 dark:text-white">
                    @if (($overview['date'] ?? '') === now()->toDateString())
                        Today’s overview
                    @else
                        Overview for {{ $overview['date_label'] }}
                    @endif
                </h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Biometric &amp; manual attendance combined</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input
                    type="date"
                    wire:model.live="overviewDate"
                    x-on:click="$el.showPicker && $el.showPicker()"
                    aria-label="Overview date"
                    class="h-9 w-[10rem] cursor-pointer rounded-xl border-0 bg-slate-100 px-3 text-xs font-semibold text-slate-800 ring-1 ring-slate-900/10 focus:ring-2 focus:ring-amber-500 dark:bg-white/10 dark:text-slate-100 dark:ring-white/15"
                />
                <div class="inline-flex rounded-xl bg-slate-100 p-0.5 ring-1 ring-slate-900/[0.06] dark:bg-white/10 dark:ring-white/15" role="group" aria-label="Who to show">
                    @foreach (['all' => 'All', 'student' => 'Students', 'staff' => 'Staff'] as $value => $label)
                        <button
                            type="button"
                            wire:click="setFeedType('{{ $value }}')"
                            @class([
                                'min-h-8 touch-manipulation rounded-lg px-3 py-1 text-xs font-semibold transition',
                                'bg-white text-slate-950 shadow-xs dark:bg-slate-800 dark:text-white' => $feedType === $value,
                                'text-slate-600 hover:text-slate-900 dark:text-slate-300' => $feedType !== $value,
                            ])
                        >{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>
        <div @class([
            'grid divide-y divide-slate-100 dark:divide-white/10 sm:divide-x sm:divide-y-0',
            'grid-cols-1 sm:grid-cols-2' => $feedType === 'all',
            'grid-cols-1' => $feedType !== 'all',
        ])>
            @if ($feedType !== 'staff')
            <div class="crm-att-hub-overview__cell px-4 py-3.5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Students present</p>
                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold tabular-nums text-emerald-700 ring-1 ring-emerald-500/20 dark:bg-emerald-500/15 dark:text-emerald-300">{{ $studentAttPct }}%</span>
                </div>
                <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950 dark:text-white">
                    {{ $overview['students_present'] }}
                    <span class="text-sm font-medium text-slate-400">/ {{ $overview['students_expected'] }}</span>
                </p>
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                    <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-emerald-400 transition-all duration-300" style="width: {{ $studentAttPct }}%"></div>
                </div>
                <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                    <span class="inline-flex items-center rounded-md bg-rose-50 px-2 py-0.5 font-semibold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                        Absent {{ $overview['students_absent'] }}
                    </span>
                    <button
                        type="button"
                        wire:click="openOverviewList('leave')"
                        class="inline-flex touch-manipulation items-center rounded-md bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 transition hover:bg-amber-100 disabled:cursor-default disabled:opacity-65 dark:bg-amber-500/15 dark:text-amber-300"
                        @disabled($overview['students_leave'] < 1)
                    >Leave {{ $overview['students_leave'] }}</button>
                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 font-medium text-slate-600 dark:bg-white/10 dark:text-slate-300">
                        Auto {{ $overview['students_auto_marked'] }}
                    </span>
                    <button
                        type="button"
                        wire:click="openOverviewList('manual')"
                        class="inline-flex touch-manipulation items-center rounded-md bg-slate-100 px-2 py-0.5 font-semibold text-slate-700 transition hover:bg-slate-200 disabled:cursor-default disabled:opacity-65 dark:bg-white/10 dark:text-slate-200"
                        @disabled($overview['students_manual_marked'] < 1)
                    >Manual {{ $overview['students_manual_marked'] }}</button>
                </div>
            </div>
            @endif
            @if ($feedType !== 'student')
            <div class="crm-att-hub-overview__cell px-4 py-3.5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400">Staff present</p>
                    <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-bold tabular-nums text-sky-700 ring-1 ring-sky-500/20 dark:bg-sky-500/15 dark:text-sky-300">{{ $staffAttPct }}%</span>
                </div>
                <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950 dark:text-white">
                    {{ $overview['staff_present'] }}
                    <span class="text-sm font-medium text-slate-400">/ {{ $overview['staff_expected'] }}</span>
                </p>
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
                    <div class="h-full rounded-full bg-gradient-to-r from-sky-500 to-sky-400 transition-all duration-300" style="width: {{ $staffAttPct }}%"></div>
                </div>
                <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                    <span class="inline-flex items-center rounded-md bg-rose-50 px-2 py-0.5 font-semibold text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">
                        Absent {{ $overview['staff_absent'] }}
                    </span>
                    <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">
                        Leave {{ $overview['staff_leave'] }}
                    </span>
                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 font-medium text-slate-600 dark:bg-white/10 dark:text-slate-300">
                        Unmarked {{ $overview['staff_unmarked'] }}
                    </span>
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- Class-wise --}}
    @if ($feedType !== 'staff' && count($overview['class_rows']) > 0)
        <div class="crm-att-hub-classes overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="border-b border-gray-100 px-3 py-2.5 dark:border-white/10 sm:px-4 sm:py-3">
                <h3 class="text-sm font-bold text-gray-950 dark:text-white">Class-wise (students)</h3>
                <p class="text-xs text-gray-500">Tap Present, Absent, or Leave to see names. From Absent you can mark Present or Leave. Mark present asks for the time and whether to message the parent.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-att-hub-classes__table min-w-full text-left text-sm">
                    <thead class="bg-gray-50 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:bg-white/5 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-1.5 sm:px-4">Class</th>
                            <th class="px-2 py-1.5 text-center sm:px-3">Present</th>
                            <th class="px-2 py-1.5 text-center sm:px-3">Absent</th>
                            <th class="px-2 py-1.5 text-center sm:px-3">Leave</th>
                            <th class="px-2 py-1.5 text-center sm:px-3">Expected</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($overview['class_rows'] as $row)
                            <tr wire:key="class-{{ $row['batch_id'] }}" class="crm-att-hub-classes__row">
                                <td class="px-3 py-1.5 text-xs font-medium text-gray-950 sm:px-4 sm:text-sm dark:text-white">{{ $row['name'] }}</td>
                                <td class="px-2 py-1.5 text-center sm:px-3">
                                    <button
                                        type="button"
                                        wire:click="openClassDrill({{ $row['batch_id'] }}, 'present')"
                                        class="crm-att-hub-classes__count crm-att-hub-classes__count--present"
                                        @disabled($row['present'] < 1)
                                    >{{ $row['present'] }}</button>
                                </td>
                                <td class="px-2 py-1.5 text-center sm:px-3">
                                    <button
                                        type="button"
                                        wire:click="openClassDrill({{ $row['batch_id'] }}, 'absent')"
                                        class="crm-att-hub-classes__count crm-att-hub-classes__count--absent"
                                        @disabled($row['absent'] < 1)
                                    >{{ $row['absent'] }}</button>
                                </td>
                                <td class="px-2 py-1.5 text-center sm:px-3">
                                    <button
                                        type="button"
                                        wire:click="openClassDrill({{ $row['batch_id'] }}, 'leave')"
                                        class="crm-att-hub-classes__count bg-amber-50 text-amber-800 ring-1 ring-amber-200 hover:bg-amber-100 disabled:bg-transparent disabled:text-amber-700/70 disabled:ring-0 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30 dark:hover:bg-amber-500/20 dark:disabled:bg-transparent dark:disabled:text-amber-300/70"
                                        @disabled($row['leave'] < 1)
                                    >{{ $row['leave'] }}</button>
                                </td>
                                <td class="px-2 py-1.5 text-center text-gray-500 sm:px-3">{{ $row['expected'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if (! empty($classDrill))
        <div
            class="crm-att-hub-drill fixed inset-0 z-50 flex items-end justify-center bg-gray-950/50 p-0 sm:items-center sm:p-4"
            wire:key="class-drill-{{ $classDrill['batch_id'] }}-{{ $classDrill['bucket'] }}"
            role="dialog"
            aria-modal="true"
            aria-labelledby="crm-att-hub-drill-title"
        >
            <button type="button" class="absolute inset-0 cursor-default" wire:click="closeClassDrill" aria-label="Close"></button>
            <div class="relative flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-2xl bg-white shadow-xl dark:bg-gray-900 sm:rounded-2xl">
                <div class="flex shrink-0 items-start justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-white/10">
                    <div class="min-w-0">
                        <p id="crm-att-hub-drill-title" class="text-sm font-bold text-gray-950 dark:text-white">
                            {{ match ($classDrill['bucket']) { 'present' => 'Present', 'leave' => 'Leave', default => 'Absent' } }}
                            · {{ $classDrill['batch_name'] }}
                        </p>
                        <p class="text-xs text-gray-500">{{ $classDrill['date_label'] }} · {{ count($classDrill['students']) }} student{{ count($classDrill['students']) === 1 ? '' : 's' }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeClassDrill"
                        class="rounded-lg px-2 py-1 text-sm font-semibold text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10"
                    >Close</button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                    @if ($classDrill['students'] === [])
                        <p class="px-4 py-10 text-center text-sm text-gray-500">No students in this list.</p>
                    @else
                        <ul class="divide-y divide-gray-100 dark:divide-white/10">
                            @foreach ($classDrill['students'] as $student)
                                <li class="px-4 py-3" wire:key="drill-student-{{ $student['id'] }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <x-crm.person-name
                                                :student-id="$student['id']"
                                                :name="$student['name']"
                                                class="truncate block"
                                            />
                                            <p class="text-xs text-gray-500">
                                                @if ($student['roll'])
                                                    Roll {{ $student['roll'] }} ·
                                                @endif
                                                {{ $student['status_label'] }}
                                            </p>
                                            @if (($classDrill['bucket'] ?? '') === 'leave')
                                                <p class="mt-0.5 text-[11px] leading-snug text-sky-800 dark:text-sky-200">
                                                    @if (filled($student['leave_reason'] ?? null))
                                                        <span class="font-semibold">Reason</span>
                                                        · {{ $student['leave_reason'] }}
                                                    @else
                                                        No leave reason recorded
                                                    @endif
                                                </p>
                                            @endif
                                            @if (($classDrill['bucket'] ?? '') === 'absent')
                                                <div class="mt-0.5 text-[11px] leading-snug">
                                                    @if (($student['attendance_calls'] ?? []) === [])
                                                        <p class="text-gray-500 dark:text-gray-400">No attendance call made yet</p>
                                                    @else
                                                        <ul class="space-y-0.5">
                                                            @foreach ($student['attendance_calls'] as $call)
                                                                <li>
                                                                    <p class="text-sky-800 dark:text-sky-200">
                                                                        @if ($call['connected'] ?? false)
                                                                            <span class="font-semibold">Attendance call</span>
                                                                        @else
                                                                            <span class="font-semibold">Call made, not connected</span>
                                                                        @endif
                                                                        · {{ $call['at'] }}
                                                                        · {{ $call['staff'] }}
                                                                        · {{ $call['status'] }}
                                                                    </p>
                                                                    @if (filled($call['who'] ?? null) || filled($call['notes'] ?? null))
                                                                        <p class="text-gray-500 dark:text-gray-400">
                                                                            @if (filled($call['who'] ?? null))
                                                                                Spoke to: {{ $call['who'] }}
                                                                            @endif
                                                                            @if (filled($call['who'] ?? null) && filled($call['notes'] ?? null))
                                                                                ·
                                                                            @endif
                                                                            @if (filled($call['notes'] ?? null))
                                                                                {{ $call['notes'] }}
                                                                            @endif
                                                                        </p>
                                                                    @endif
                                                                </li>
                                                            @endforeach
                                                        </ul>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        @if ($student['can_mark'])
                                            <div class="flex shrink-0 flex-col items-end gap-1.5">
                                                <button
                                                    type="button"
                                                    wire:click="startHubPresent({{ $student['id'] }})"
                                                    class="rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30"
                                                >Mark present</button>
                                                <button
                                                    type="button"
                                                    wire:click="startLeaveMark({{ $student['id'] }})"
                                                    class="rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-200 hover:bg-amber-100 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30"
                                                >Mark leave</button>
                                            </div>
                                        @endif
                                    </div>

                                    @if ($presentStudentId === $student['id'])
                                        <div class="mt-3 space-y-2 rounded-xl bg-gray-50 p-3 dark:bg-white/5">
                                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500">Arrival time</label>
                                            <input
                                                type="time"
                                                wire:model.live="presentTime"
                                                class="fi-crm-input block w-full text-sm"
                                            />
                                            <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200">
                                                <input type="checkbox" wire:model.live="presentNotify" class="mt-0.5 rounded border-gray-300" />
                                                <span>Send parent message for this time</span>
                                            </label>
                                            <div class="flex gap-2">
                                                <button
                                                    type="button"
                                                    wire:click="confirmHubPresent"
                                                    wire:loading.attr="disabled"
                                                    class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-60"
                                                >Confirm present</button>
                                                <button
                                                    type="button"
                                                    wire:click="cancelHubPresent"
                                                    class="rounded-lg px-3 py-1.5 text-xs font-semibold text-gray-600 hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-white/10"
                                                >Cancel</button>
                                            </div>
                                        </div>
                                    @endif

                                    @if ($leaveStudentId === $student['id'])
                                        <div class="mt-3 space-y-2 rounded-xl bg-gray-50 p-3 dark:bg-white/5">
                                            <div class="grid grid-cols-2 gap-2">
                                                <div>
                                                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500">From</label>
                                                    <input
                                                        type="date"
                                                        wire:model.live="leaveFromDate"
                                                        min="{{ now()->subDays(\App\Services\Punch\ManualBatchAttendanceService::LEAVE_BACKDATE_DAYS)->toDateString() }}"
                                                        class="fi-crm-input mt-1 block w-full text-sm"
                                                    />
                                                </div>
                                                <div>
                                                    <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500">To</label>
                                                    <input
                                                        type="date"
                                                        wire:model.live="leaveToDate"
                                                        min="{{ $leaveFromDate ?: now()->toDateString() }}"
                                                        class="fi-crm-input mt-1 block w-full text-sm"
                                                    />
                                                </div>
                                            </div>
                                            <p class="text-[11px] text-gray-500">Same or different days — max 14 days, From up to 7 days back. Student stays on Leave for each day in this range.</p>
                                            <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500">Leave reason</label>
                                            <select wire:model="leaveReasonTag" class="fi-crm-input block w-full text-sm">
                                                @foreach ($leaveTags as $tag)
                                                    <option value="{{ $tag }}">{{ $tag }}</option>
                                                @endforeach
                                            </select>
                                            <input
                                                type="text"
                                                wire:model="leaveReasonCustom"
                                                placeholder="Optional note"
                                                class="fi-crm-input block w-full text-sm"
                                            />
                                            <div class="flex gap-2">
                                                <button
                                                    type="button"
                                                    wire:click="confirmHubLeave"
                                                    class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-500"
                                                >Save leave</button>
                                                <button
                                                    type="button"
                                                    wire:click="cancelLeaveMark"
                                                    class="rounded-lg px-3 py-1.5 text-xs font-semibold text-gray-600 hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-white/10"
                                                >Cancel</button>
                                            </div>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if (! empty($overviewList))
        <div
            class="crm-att-hub-drill fixed inset-0 z-50 flex items-end justify-center bg-gray-950/50 p-0 sm:items-center sm:p-4"
            wire:key="overview-list-{{ $overviewList['kind'] }}"
            role="dialog"
            aria-modal="true"
            aria-labelledby="crm-att-hub-overview-list-title"
        >
            <button type="button" class="absolute inset-0 cursor-default" wire:click="closeOverviewList" aria-label="Close"></button>
            <div class="relative flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-2xl bg-white shadow-xl dark:bg-gray-900 sm:rounded-2xl">
                <div class="flex shrink-0 items-start justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-white/10">
                    <div class="min-w-0">
                        <p id="crm-att-hub-overview-list-title" class="text-sm font-bold text-gray-950 dark:text-white">
                            {{ $overviewList['title'] }}
                        </p>
                        <p class="text-xs text-gray-500">{{ $overviewList['date_label'] }} · {{ count($overviewList['students']) }} student{{ count($overviewList['students']) === 1 ? '' : 's' }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeOverviewList"
                        class="rounded-lg px-2 py-1 text-sm font-semibold text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10"
                    >Close</button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                    @if ($overviewList['students'] === [])
                        <p class="px-4 py-10 text-center text-sm text-gray-500">No students in this list.</p>
                    @else
                        <ul class="divide-y divide-gray-100 dark:divide-white/10">
                            @foreach ($overviewList['students'] as $student)
                                <li class="px-4 py-3" wire:key="overview-list-student-{{ $overviewList['kind'] }}-{{ $student['id'] }}-{{ $loop->index }}">
                                    <x-crm.person-name
                                        :student-id="$student['id']"
                                        :name="$student['name']"
                                        class="truncate block"
                                    />
                                    <p class="text-xs text-gray-500">
                                        {{ $student['class'] }}
                                        @if ($student['roll'])
                                            · Roll {{ $student['roll'] }}
                                        @endif
                                        · {{ $student['status_label'] }}
                                    </p>
                                    @if (($overviewList['kind'] ?? '') === 'leave')
                                        <p class="mt-0.5 text-[11px] leading-snug text-sky-800 dark:text-sky-200">
                                            @if (filled($student['leave_reason'] ?? null))
                                                <span class="font-semibold">Reason</span>
                                                · {{ $student['leave_reason'] }}
                                            @else
                                                No leave reason recorded
                                            @endif
                                        </p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Unified feed --}}
    <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="border-b border-gray-100 px-4 py-3 dark:border-white/10">
            <h3 class="text-sm font-bold text-gray-950 dark:text-white">Attendance log</h3>
            <p class="text-xs text-gray-500">
                @if ($feedType === 'staff')
                    Staff · Manual vs auto
                @elseif ($feedType === 'student')
                    Students · Manual vs auto · WhatsApp on punches
                @else
                    Students and staff together · Manual vs auto · WhatsApp on student punches
                @endif
            </p>
        </div>

        @if ($feed->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="text-base font-semibold text-gray-950 dark:text-white">No attendance rows for this date</p>
                <p class="mt-1 text-sm text-gray-500">Pick another date, or mark via live punches / manual batch / staff desk below.</p>
            </div>
        @else
            <div class="hidden grid-cols-12 gap-2 border-b border-gray-100 bg-gray-50 px-4 py-2 text-[10px] font-bold uppercase tracking-wider text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400 sm:grid">
                <div class="col-span-2">Type</div>
                <div class="col-span-3">Name</div>
                <div class="col-span-2">Status</div>
                <div class="col-span-2">Channel</div>
                <div class="col-span-1">In</div>
                <div class="col-span-1">Out</div>
                <div class="col-span-1">WhatsApp</div>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($feed as $row)
                    @php
                        $feedKey = 'feed-'.$row['kind'].'-'.$loop->index.'-'.$row['name'];
                    @endphp

                    {{-- Mobile: compact two-column row --}}
                    <div class="crm-att-hub-feed__row sm:hidden px-3 py-2.5" wire:key="{{ $feedKey }}-m">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2">
                                    <span @class([
                                        'inline-flex shrink-0 rounded px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white',
                                        'bg-amber-500' => $row['kind'] === 'student',
                                        'bg-sky-600' => $row['kind'] === 'staff',
                                    ])>{{ $row['kind'] === 'student' ? 'Stu' : 'Staff' }}</span>
                                    @if (($row['kind'] ?? '') === 'student')
                                        <x-crm.person-name
                                            :student-id="$row['student_id'] ?? null"
                                            :name="$row['name']"
                                            class="truncate text-sm"
                                        />
                                    @else
                                        <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</p>
                                    @endif
                                </div>
                                <p class="mt-0.5 truncate text-[11px] text-gray-500">{{ $row['detail'] }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p @class([
                                    'text-sm font-semibold',
                                    'text-emerald-700 dark:text-emerald-300' => ($row['status_value'] ?? '') === 'present',
                                    'text-rose-700 dark:text-rose-300' => ($row['status_value'] ?? '') === 'absent',
                                    'text-amber-700 dark:text-amber-300' => ($row['status_value'] ?? '') === 'leave',
                                ])>{{ $row['status'] }}</p>
                                <p class="text-[11px] tabular-nums text-gray-600 dark:text-gray-300">
                                    {{ $row['in_at'] ?? '—' }}
                                    @if (! empty($row['out_at']) && $row['out_at'] !== '—')
                                        · {{ $row['out_at'] }}
                                    @endif
                                </p>
                            </div>
                        </div>
                        <p class="mt-1 truncate text-[11px] text-gray-500">
                            {{ $row['channel'] }}
                            @if (! empty($row['source']))
                                · {{ $row['source'] }}
                            @endif
                            · WA {{ $row['whatsapp'] }}
                        </p>
                    </div>

                    {{-- Desktop: existing columns --}}
                    <div class="hidden grid-cols-12 items-center gap-2 px-4 py-3 sm:grid" wire:key="{{ $feedKey }}-d">
                        <div class="col-span-2">
                            <span @class([
                                'inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold text-white',
                                'bg-amber-500' => $row['kind'] === 'student',
                                'bg-sky-600' => $row['kind'] === 'staff',
                            ])>{{ $row['kind_label'] }}</span>
                        </div>
                        <div class="col-span-3">
                            @if (($row['kind'] ?? '') === 'student')
                                <x-crm.person-name
                                    :student-id="$row['student_id'] ?? null"
                                    :name="$row['name']"
                                />
                            @else
                                <p class="font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</p>
                            @endif
                            <p class="text-xs text-gray-500">{{ $row['detail'] }}</p>
                        </div>
                        <div class="col-span-2">
                            <span @class([
                                'text-sm font-semibold',
                                'text-emerald-700 dark:text-emerald-300' => ($row['status_value'] ?? '') === 'present',
                                'text-rose-700 dark:text-rose-300' => ($row['status_value'] ?? '') === 'absent',
                                'text-amber-700 dark:text-amber-300' => ($row['status_value'] ?? '') === 'leave',
                            ])>{{ $row['status'] }}</span>
                        </div>
                        <div class="col-span-2">
                            <p class="text-sm text-gray-800 dark:text-gray-200">{{ $row['channel'] }}</p>
                            <p class="text-[11px] text-gray-500">{{ $row['source'] }}</p>
                        </div>
                        <div class="col-span-1 text-sm text-gray-700 dark:text-gray-300">{{ $row['in_at'] ?? '—' }}</div>
                        <div class="col-span-1 text-sm text-gray-700 dark:text-gray-300">{{ $row['out_at'] ?? '—' }}</div>
                        <div class="col-span-1 text-sm text-gray-700 dark:text-gray-300">{{ $row['whatsapp'] }}</div>
                    </div>
                @endforeach
            </div>
            <div class="border-t border-gray-100 px-4 py-3 dark:border-white/10">
                {{ $feed->links() }}
            </div>
        @endif
    </div>

    {{-- Desk cards (existing tools) --}}
    <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="flex flex-col gap-1">
            <h2 class="text-base font-bold text-gray-950 dark:text-white">Attendance desk</h2>
            <p class="text-sm text-gray-600 dark:text-gray-300">Mark students and staff from here. Same ADMS machine and Face app — the PIN decides who is who.</p>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as $card)
            @continue($feedType === 'staff' && ($card['badge'] ?? '') === 'Students')
            @continue($feedType === 'student' && ($card['badge'] ?? '') === 'Staff')
            <a
                href="{{ $card['url'] }}"
                @class([
                    'group rounded-2xl border p-5 transition hover:-translate-y-0.5 hover:shadow-md',
                    'border-primary-200 bg-primary-50 hover:border-primary-300 dark:border-primary-500/30 dark:bg-primary-500/10' => ($card['tone'] ?? null) === 'primary',
                    'border-gray-200 bg-white hover:border-amber-300 dark:border-white/10 dark:bg-gray-900' => ($card['tone'] ?? null) !== 'primary',
                ])
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        @if (! empty($card['badge']))
                            <span @class([
                                'inline-flex rounded-full px-2.5 py-1 text-xs font-bold text-white',
                                'bg-primary-600' => ($card['tone'] ?? null) === 'primary',
                                'bg-amber-500' => ($card['tone'] ?? null) !== 'primary',
                            ])>{{ $card['badge'] }}</span>
                        @endif
                        <h3 @class([
                            'text-base font-bold text-gray-950 dark:text-white',
                            'mt-3' => ! empty($card['badge']),
                        ])>{{ $card['title'] }}</h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $card['description'] }}</p>
                    </div>
                    <span @class([
                        'text-xl transition group-hover:translate-x-1',
                        'text-primary-600 dark:text-primary-400' => ($card['tone'] ?? null) === 'primary',
                        'text-amber-600 dark:text-amber-400' => ($card['tone'] ?? null) !== 'primary',
                    ])>→</span>
                </div>
            </a>
        @endforeach
    </div>

    <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
        <strong class="text-gray-900 dark:text-white">Setup:</strong> Student Roll No. and Staff ID must be unique. Put the same code on the ADMS machine and Face app. Missing Staff IDs → Admin → Staff → Assign missing Staff IDs, then Sync to Face API. Parent WhatsApp on punch still follows WhatsApp → Automations.
    </div>
</div>

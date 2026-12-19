@php
    use App\Filament\Pages\StudentProfilePage;
    use App\Support\CrmAccess;
@endphp

<div class="space-y-4">
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Already Students (Enrolled / Dropped / Completed / Admission) Found in Leads</h3>
                <p class="mt-0.5 text-xs text-slate-500">
                    These people already have a student or admission record in your CRM, so they are kept out of sales calling lists. Click any row to open their Student Profile directly.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-xs font-semibold">
                    @foreach (['all' => 'All', 'central_team' => 'Central Team', 'other' => 'Other Sources'] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('alreadyStudentsSource', '{{ $key }}')"
                            @class([
                                'rounded-lg px-2.5 py-1.5 transition',
                                'bg-amber-500 text-white shadow-xs' => ($alreadyStudentsSource ?? 'all') === $key,
                                'text-slate-600 hover:text-slate-900' => ($alreadyStudentsSource ?? 'all') !== $key,
                            ])
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <input
                    type="search"
                    wire:model.live.debounce.300ms="alreadyStudentsSearch"
                    placeholder="Search name, roll no., mobile..."
                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 focus:border-amber-500 focus:outline-none sm:w-56"
                />
            </div>
        </div>
    </div>

    @if ($rows->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center">
            <p class="text-sm font-semibold text-slate-800">No enrolled students matched this filter</p>
            <p class="mt-1 text-xs text-slate-500">When a lead's mobile matches an already enrolled student, they appear here automatically with their Student ID.</p>
        </div>
    @else
        {{-- Desktop Table --}}
        <div class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs lg:block">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50/80 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Student ID / Roll No.</th>
                            <th class="px-4 py-3">Student</th>
                            <th class="px-4 py-3">Course / Batch</th>
                            <th class="px-4 py-3">CRM Status</th>
                            <th class="px-4 py-3">Matched From</th>
                            <th class="px-4 py-3">Last Activity</th>
                            <th class="px-4 py-3 text-right">Profile</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $row)
                            @php
                                $profileUrl = StudentProfilePage::getUrl(['record' => $row['student_id']]);
                            @endphp
                            <tr class="transition hover:bg-amber-50/40">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <a href="{{ $profileUrl }}" class="font-mono text-xs font-bold text-amber-700 hover:underline">
                                        {{ $row['roll_no'] }}
                                    </a>
                                    <div class="text-[11px] text-slate-400">ID #{{ $row['student_id'] }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <a href="{{ $profileUrl }}" class="font-semibold text-slate-900 hover:text-amber-700">
                                        {{ $row['name'] }}
                                    </a>
                                    <div class="text-xs text-slate-500">
                                        {{ CrmAccess::studentMobileLabel(auth()->user(), $row['mobile']) }}
                                        @if (filled($row['city']))
                                            · {{ $row['city'] }}
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-700">
                                    <div class="font-medium text-slate-900">{{ $row['course'] }}</div>
                                    @if (filled($row['batch']))
                                        <div class="text-slate-500">{{ $row['batch'] }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span @class([
                                        'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1',
                                        'bg-emerald-50 text-emerald-700 ring-emerald-600/20' => ($row['status_tone'] ?? 'emerald') === 'emerald',
                                        'bg-rose-50 text-rose-700 ring-rose-600/20' => ($row['status_tone'] ?? '') === 'rose',
                                        'bg-sky-50 text-sky-700 ring-sky-600/20' => ($row['status_tone'] ?? '') === 'sky',
                                    ])>
                                        {{ $row['status_label'] ?? 'Already Enrolled' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($row['sources'] as $src)
                                            <span @class([
                                                'inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1',
                                                'bg-amber-50 text-amber-800 ring-amber-600/20' => $src === 'Central Team',
                                                'bg-sky-50 text-sky-700 ring-sky-600/20' => $src !== 'Central Team',
                                            ])>
                                                {{ $src }}
                                            </span>
                                        @endforeach
                                    </div>
                                    @if (filled($row['sub_source']))
                                        <div class="mt-0.5 text-[11px] text-slate-500">{{ $row['sub_source'] }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-600">
                                    {{ $row['matched_at_label'] ?: '—' }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a
                                        href="{{ $profileUrl }}"
                                        class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 hover:text-amber-800"
                                    >
                                        Open Profile →
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Mobile / Tablet / Zoomed Cards --}}
        <div class="space-y-2.5 lg:hidden">
            @foreach ($rows as $row)
                @php
                    $profileUrl = StudentProfilePage::getUrl(['record' => $row['student_id']]);
                @endphp
                <a href="{{ $profileUrl }}" class="block rounded-2xl border border-slate-200 bg-white p-3.5 shadow-xs transition active:bg-amber-50/40">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900">{{ $row['name'] }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                <span class="font-mono font-semibold text-amber-700">{{ $row['roll_no'] }}</span>
                                · {{ CrmAccess::studentMobileLabel(auth()->user(), $row['mobile']) }}
                            </p>
                        </div>
                        <span @class([
                            'shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1',
                            'bg-emerald-50 text-emerald-700 ring-emerald-600/20' => ($row['status_tone'] ?? 'emerald') === 'emerald',
                            'bg-rose-50 text-rose-700 ring-rose-600/20' => ($row['status_tone'] ?? '') === 'rose',
                            'bg-sky-50 text-sky-700 ring-sky-600/20' => ($row['status_tone'] ?? '') === 'sky',
                        ])>
                            {{ $row['status_label'] ?? 'Enrolled' }}
                        </span>
                    </div>
                    <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                        <span>{{ $row['course'] }}@if (filled($row['batch'])) · {{ $row['batch'] }}@endif</span>
                        <div class="flex flex-wrap gap-1">
                            @foreach ($row['sources'] as $src)
                                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">{{ $src }}</span>
                            @endforeach
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        @if ($total > $perPage)
            <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs text-slate-600">
                <span>Showing {{ $from }}–{{ $to }} of {{ number_format($total) }} enrolled students</span>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        wire:click="prevAlreadyStudentsPage"
                        @disabled($page <= 1)
                        class="rounded-lg border border-slate-200 px-3 py-1 font-semibold text-slate-700 disabled:opacity-40"
                    >
                        Previous
                    </button>
                    <button
                        type="button"
                        wire:click="nextAlreadyStudentsPage"
                        @disabled($to >= $total)
                        class="rounded-lg border border-slate-200 px-3 py-1 font-semibold text-slate-700 disabled:opacity-40"
                    >
                        Next
                    </button>
                </div>
            </div>
        @endif
    @endif
</div>

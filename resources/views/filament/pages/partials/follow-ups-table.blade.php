@php
    use App\Filament\Pages\StudentProfilePage;
@endphp

<div class="fi-section fi-follow-up-block max-w-full overflow-x-clip rounded-xl shadow-sm ring-1 ring-gray-950/5 dark:ring-white/10">
    <div class="fi-follow-up-block__head border-b border-gray-100 px-4 py-4 sm:px-6 dark:border-white/10">
        <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ $title }}</h3>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $description }}</p>
        @if (($total ?? 0) > ($shown ?? 0))
            <p class="mt-2 text-xs font-medium text-amber-700 dark:text-amber-300">
                Showing first {{ $shown }} of {{ $total }}.
            </p>
        @endif
    </div>

    @if ($visits->isEmpty())
        <div class="px-4 py-8 text-center sm:px-6">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $empty }}</p>
        </div>
    @else
        <x-crm.responsive-table>
            <table class="min-w-full divide-y divide-gray-100 dark:divide-white/10">
                <thead class="bg-gray-50 dark:bg-white/5">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Follow-up</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Student</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ ($showLeadClass ?? true) ? 'Class' : 'Course' }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Visit</th>
                        @if ($canViewAllFollowUps ?? false)
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Staff</th>
                        @endif
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @foreach ($visits as $visit)
                        @php
                            $followUpDate = $visit->next_follow_up_date;
                            $isOverdue = $followUpDate?->isPast() && ! $followUpDate?->isToday();
                            $isDueToday = $followUpDate?->isToday();
                        @endphp
                        <tr class="hover:bg-gray-50/80 dark:hover:bg-white/5">
                            <td class="whitespace-nowrap px-4 py-3" data-label="Follow-up">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $followUpDate?->format('d M Y') }}</p>
                                <p @class([
                                    'mt-0.5 text-xs font-medium',
                                    'text-danger-600 dark:text-danger-400' => $isOverdue,
                                    'text-warning-600 dark:text-warning-400' => $isDueToday,
                                    'text-gray-500 dark:text-gray-400' => ! $isOverdue && ! $isDueToday,
                                ])>{{ $worklist->followUpStatusLabel($followUpDate) }}</p>
                            </td>
                            <td class="crm-responsive-table__title px-4 py-3" data-label="">
                                <x-crm.person-name
                                    :student-id="$visit->student_id"
                                    :name="$visit->student?->name ?? '—'"
                                    class="text-sm"
                                />
                                <p class="text-xs text-gray-500 dark:text-gray-400"><x-crm.student-mobile :mobile="$visit->student?->mobile" /></p>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300" data-label="{{ ($showLeadClass ?? true) ? 'Class' : 'Course' }}">
                                {{ ($showLeadClass ?? true)
                                    ? ($visit->enquiry?->leadClassLabel() ?? '—')
                                    : ($visit->student?->activeEnrollment?->course?->name ?? $visit->enquiry?->course?->name ?? '—') }}
                            </td>
                            <td class="px-4 py-3" data-label="Visit">
                                <p class="text-sm text-gray-700 dark:text-gray-300">{{ $visit->visit_date?->format('d M Y') ?? '—' }}</p>
                                @if ($visit->status)
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $visit->status->label() }}</p>
                                @endif
                            </td>
                            @if ($canViewAllFollowUps ?? false)
                                <td class="px-4 py-3" data-label="Staff">
                                    @if ($visit->staff?->name)
                                        <span class="inline-flex items-center rounded-full bg-primary-50 px-2.5 py-1 text-xs font-semibold text-primary-800 ring-1 ring-primary-200 dark:bg-primary-500/10 dark:text-primary-200 dark:ring-primary-500/30">
                                            {{ $visit->staff->name }}
                                        </span>
                                    @else
                                        <span class="text-sm text-gray-500 dark:text-gray-400">—</span>
                                    @endif
                                </td>
                            @endif
                            <td class="crm-responsive-table__actions whitespace-nowrap px-4 py-3 text-right" data-label="">
                                @if ($visit->student_id)
                                    <a
                                        href="{{ StudentProfilePage::getUrl(['record' => $visit->student_id]) }}"
                                        class="inline-flex items-center rounded-lg bg-primary-50 px-2.5 py-1.5 text-xs font-semibold text-primary-700 ring-1 ring-primary-200 hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/30"
                                    >
                                        Open profile
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-crm.responsive-table>
    @endif
</div>

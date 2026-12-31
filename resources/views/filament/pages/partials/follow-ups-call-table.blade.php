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

    @if ($students->isEmpty())
        <div class="px-4 py-8 text-center sm:px-6">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $empty }}</p>
        </div>
    @else
        <x-crm.responsive-table>
            <table class="min-w-full divide-y divide-gray-100 dark:divide-white/10">
                <thead class="bg-gray-50 dark:bg-white/5">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Callback</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Student</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ ($assigneeFromLastCall ?? false) ? 'Course' : 'Class' }}</th>
                        @if ($canViewAllFollowUps ?? false)
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Assigned to</th>
                        @endif
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Last call</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @foreach ($students as $student)
                        @php
                            $followUpAt = $student->next_call_followup_at;
                            $isOverdue = $followUpAt?->isPast() && ! $followUpAt?->isToday();
                            $isDueToday = $followUpAt?->isToday();
                            $enquiry = $student->enquiries->first();
                            $courseName = ($assigneeFromLastCall ?? false)
                                ? ($student->activeEnrollment?->course?->name ?? $enquiry?->leadClassLabel())
                                : $enquiry?->leadClassLabel();
                        @endphp
                        <tr class="hover:bg-gray-50/80 dark:hover:bg-white/5">
                            <td class="crm-responsive-table__wide whitespace-nowrap px-4 py-3" data-label="Callback">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $followUpAt?->format('d M Y, h:i A') }}</p>
                                <p @class([
                                    'mt-0.5 text-xs font-medium',
                                    'text-danger-600 dark:text-danger-400' => $isOverdue,
                                    'text-warning-600 dark:text-warning-400' => $isDueToday,
                                    'text-gray-500 dark:text-gray-400' => ! $isOverdue && ! $isDueToday,
                                ])>{{ $worklist->followUpStatusLabel($followUpAt) }}</p>
                            </td>
                            <td class="crm-responsive-table__title px-4 py-3" data-label="">
                                <x-crm.person-name
                                    :student-id="$student->id"
                                    :name="$student->name"
                                    class="text-sm"
                                />
                                <p class="text-xs text-gray-500 dark:text-gray-400"><x-crm.student-mobile :mobile="$student->mobile" /></p>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700 dark:text-gray-300" data-label="{{ ($assigneeFromLastCall ?? false) ? 'Course' : 'Class' }}">
                                {{ $courseName ?? '—' }}
                            </td>
                            @if ($canViewAllFollowUps ?? false)
                                @php
                                    $assigneeName = ($assigneeFromLastCall ?? false)
                                        ? $student->lastCall?->staff?->name
                                        : $worklist->callFollowUpAssigneeName($student);
                                @endphp
                                <td class="px-4 py-3" data-label="Assigned to">
                                    @if ($assigneeName)
                                        <span class="inline-flex items-center rounded-full bg-primary-50 px-2.5 py-1 text-xs font-semibold text-primary-800 ring-1 ring-primary-200 dark:bg-primary-500/10 dark:text-primary-200 dark:ring-primary-500/30">
                                            {{ $assigneeName }}
                                        </span>
                                    @else
                                        <span class="text-sm text-gray-500 dark:text-gray-400">Unassigned</span>
                                    @endif
                                </td>
                            @endif
                            <td class="px-4 py-3" data-label="Last call">
                                @if ($student->last_call_at)
                                    <p class="text-sm text-gray-700 dark:text-gray-300">{{ $student->last_call_at->format('d M Y') }}</p>
                                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $student->last_call_status?->label() ?? '—' }}
                                        @if ($student->lastCall?->staff)
                                            · {{ $student->lastCall->staff->name }}
                                        @endif
                                    </p>
                                @else
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Not called</p>
                                @endif
                            </td>
                            <td class="crm-responsive-table__actions whitespace-nowrap px-4 py-3 text-right" data-label="">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if (\App\Support\CrmAccess::canViewStudentMobile(auth()->user()) && filled($student->dialableMobile()))
                                        <a
                                            href="tel:+91{{ substr($student->dialableMobile(), -10) }}"
                                            class="inline-flex items-center rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500"
                                        >
                                            Call
                                        </a>
                                    @endif
                                    <a
                                        href="{{ StudentProfilePage::getUrl(['record' => $student->id]) }}"
                                        class="inline-flex items-center rounded-lg bg-primary-50 px-2.5 py-1.5 text-xs font-semibold text-primary-700 ring-1 ring-primary-200 hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:ring-primary-500/30"
                                    >
                                        Open profile
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-crm.responsive-table>
    @endif
</div>

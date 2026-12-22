@php
    use App\Filament\Pages\CallQueuePage;
    use App\Filament\Pages\StudentProfilePage;
    use App\Services\CallLogService;
@endphp

<div class="w-full space-y-3 pb-24 lg:space-y-4 lg:pb-6">
    @if (CallQueuePage::canAccess() && (($stats['due_call_followups'] ?? 0) > 0 || ($stats['uncalled'] ?? 0) > 0))
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 shadow-sm dark:border-emerald-500/25 dark:bg-emerald-500/10">
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-emerald-800 dark:text-emerald-300">Ready to dial</p>
                <p class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-white">
                    {{ number_format($stats['due_call_followups'] ?? 0) }} lead(s) due in your calling queue right now.
                </p>
            </div>
            <a
                href="{{ CallQueuePage::getUrl() }}"
                class="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-full bg-emerald-600 px-4 py-2 text-xs font-bold text-white shadow-2xs transition hover:bg-emerald-500 sm:text-sm"
            >
                Start Call Queue →
            </a>
        </div>
    @endif

    <x-crm.stat-tiles :stats="[
        ['label' => 'Active', 'value' => $stats['total'] ?? 0, 'tone' => 'primary'],
        ['label' => 'Uncalled', 'value' => $stats['uncalled'] ?? 0, 'tone' => 'success'],
        ['label' => 'Called', 'value' => $stats['called'] ?? 0, 'tone' => 'info'],
        ['label' => 'Due calls', 'value' => $stats['due_call_followups'] ?? 0, 'tone' => 'warning'],
    ]" />

    <div class="fi-my-lead-panel rounded-2xl bg-white p-3 shadow-sm ring-1 ring-gray-950/[0.06] sm:p-4 dark:bg-gray-900 dark:ring-white/10">
        <input
            type="search"
            wire:model.live.debounce.300ms="search"
            placeholder="Search name, mobile, enquiry no."
            aria-label="Search my leads"
            class="fi-crm-input block min-h-11 w-full"
        />

        <div class="mt-3 flex flex-wrap gap-2">
            @foreach ([
                'all' => 'Active ('.($stats['total'] ?? 0).')',
                'uncalled' => 'Uncalled ('.($stats['uncalled'] ?? 0).')',
                'called' => 'Called ('.($stats['called'] ?? 0).')',
                'closed' => 'Closed / Converted ('.($stats['closed'] ?? 0).')',
            ] as $value => $label)
                <button
                    type="button"
                    wire:click="$set('calledFilter', '{{ $value }}')"
                    @class(['crm-chip', 'crm-chip--active' => $calledFilter === $value])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($leads === null || $leads->isEmpty())
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center dark:border-white/20 dark:bg-gray-900">
            <p class="text-lg font-semibold text-gray-950 dark:text-white">No assigned leads</p>
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                @if (filled($search) || $calledFilter !== 'all')
                    Try clearing filters or search a different term.
                @else
                    When admin assigns leads to you for calling, they appear here.
                @endif
            </p>
        </div>
    @else
        <div class="space-y-2">
            @foreach ($leads as $enquiry)
                @php
                    $student = $enquiry->student;
                    $canOpenProfile = $student !== null
                        && app(\App\Services\BatchStaffAssignmentService::class)->canViewStudent(auth()->user(), $student);
                    $isEnrolledLead = $student !== null && ($student->status === \App\Enums\StudentStatus::Enrolled || $student->activeEnrollment !== null);
                @endphp
                @if ($canOpenProfile)
                    <a
                        href="{{ StudentProfilePage::getUrl(['record' => $student->id]) }}"
                        class="fi-my-lead-card group flex w-full touch-manipulation items-center gap-3 rounded-2xl bg-white p-3.5 ring-1 ring-gray-950/[0.06] transition hover:ring-primary-400/50 active:scale-[0.99] dark:bg-gray-900 dark:ring-white/10 sm:gap-4 sm:p-4"
                    >
                @else
                    <div
                        class="fi-my-lead-card flex w-full items-center gap-3 rounded-2xl bg-white p-3.5 ring-1 ring-gray-950/[0.06] dark:bg-gray-900 dark:ring-white/10 sm:gap-4 sm:p-4"
                    >
                @endif
                    <x-crm.avatar :name="$student?->name" class="!h-12 !w-12 !text-base" />

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <p class="truncate text-base font-bold text-gray-950 dark:text-white">
                                {{ $student?->name ?? 'Unknown' }}
                            </p>
                            @if ($isEnrolledLead)
                                <x-crm.badge tone="success">Converted · Enrolled</x-crm.badge>
                            @elseif ($student && (int) $student->total_calls === 0)
                                <x-crm.badge tone="success">Uncalled</x-crm.badge>
                            @elseif ($student && ! $student->is_call_blocked && $student->last_call_status && ! $student->last_call_status->isConnected())
                                @php
                                    $tries = min(CallLogService::MAX_NOT_CONNECTED_ATTEMPTS, max(1, (int) ($student->not_connected_attempts_count ?? 1)));
                                @endphp
                                <x-crm.badge tone="warning">Attempted ({{ $tries }}/{{ CallLogService::MAX_NOT_CONNECTED_ATTEMPTS }} · {{ $student->last_call_status->label() }})</x-crm.badge>
                            @endif
                            @if ($student?->next_call_followup_at && ! $isEnrolledLead)
                                @if ($student->next_call_followup_at->isPast())
                                    <x-crm.badge tone="danger">Overdue · {{ $student->next_call_followup_at->format('d M, h:i A') }}</x-crm.badge>
                                @elseif ($student->next_call_followup_at->isToday())
                                    <x-crm.badge tone="info">Today · {{ $student->next_call_followup_at->format('h:i A') }}</x-crm.badge>
                                @else
                                    <x-crm.badge tone="gray">Next · {{ $student->next_call_followup_at->format('d M, h:i A') }}</x-crm.badge>
                                @endif
                            @endif
                        </div>

                        <p class="mt-1 text-sm font-semibold tracking-wide text-primary-600 dark:text-primary-400">
                            {{ \App\Support\CrmAccess::studentMobileLabel(auth()->user(), $student?->mobile) }}
                        </p>

                        <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="font-mono font-semibold text-gray-700 dark:text-gray-300">{{ $enquiry->enquiry_number }}</span>
                            @if ($enquiry->leadClassLabel() !== '—')
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span class="truncate">{{ $enquiry->leadClassLabel() }}</span>
                            @endif
                            @if ($enquiry->schoolTag?->name)
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span class="truncate">{{ $enquiry->schoolTag->name }}</span>
                            @endif
                            @if ($enquiry->latest_visit_status)
                                <span class="text-gray-300 dark:text-gray-600">·</span>
                                <span>{{ $enquiry->latest_visit_status->label() }}</span>
                            @endif
                        </div>

                        @if ($student)
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                Assigned by {{ $enquiry->callingAssignedBy?->name ?? 'Staff' }}
                                @if ($enquiry->calling_assigned_at)
                                    · {{ $enquiry->calling_assigned_at->format('d M Y, h:i A') }}
                                @endif
                            </p>
                            @if (filled($enquiry->calling_handoff_note))
                                <p class="mt-1 text-xs leading-relaxed text-gray-600 dark:text-gray-300">
                                    Handoff: {{ \Illuminate\Support\Str::limit($enquiry->calling_handoff_note, 120) }}
                                </p>
                            @endif
                            @include('filament.pages.partials.student-last-call-summary', ['record' => $student, 'compact' => true])
                        @endif
                    </div>

                    @if ($canOpenProfile)
                        <x-filament::icon
                            icon="heroicon-m-chevron-right"
                            class="h-5 w-5 shrink-0 text-gray-300 group-hover:text-primary-500 dark:text-gray-600"
                        />
                    @endif
                @if ($canOpenProfile)
                    </a>
                @else
                    </div>
                @endif
            @endforeach
        </div>

        @if ($leads->hasPages())
            <div class="pt-2">
                {{ $leads->links() }}
            </div>
        @endif
    @endif
</div>

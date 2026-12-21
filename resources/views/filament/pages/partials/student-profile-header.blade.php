@php
    use App\Enums\ProfilePhase;

    $status = $record->status;
    $phase = $profile['phase'];
@endphp

<div class="fi-student-profile-shell">
    @include('filament.pages.partials.student-profile-back', ['record' => $record, 'phase' => $phase])
    @include('filament.pages.partials.student-birthday-banner', ['record' => $record])

    @if (($phase === ProfilePhase::Enrolled || $phase === ProfilePhase::ActiveStudent) && ($profile['dossier'] ?? null))
        @include('filament.pages.partials.student-profile-header-dossier', [
            'record' => $record,
            'profile' => $profile,
        ])
    @else
        @php
            $items = $profile['items'];
            $leadSources = $profile['lead_sources'];
            $columnCount = min(count($items), 6);
            $highlightLabels = collect(['Website', 'Walk-in'])
                ->merge(collect(\App\Support\MeetingForOptions::active())->pluck('label'))
                ->all();
        @endphp

        <div class="overflow-visible rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="px-3 py-3 sm:px-6 sm:py-5">
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                    <div class="min-w-0 flex-1">
                        <h2 class="min-w-0 truncate text-lg font-bold text-gray-950 sm:text-xl dark:text-white">{{ $record->name }}</h2>
                        @if ($phase->isLeadStage() && filled($leadSources['current_school'] ?? null))
                            <p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">{{ $leadSources['current_school'] }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Current school
                                @if (filled($leadSources['current_class'] ?? null))
                                    · Class {{ $leadSources['current_class'] }}
                                @endif
                            </p>
                        @endif
                        <div class="mt-1 flex items-center gap-2">
                            <x-crm.student-mobile :mobile="$record->mobile" class="text-sm font-semibold text-primary-600 dark:text-primary-400 sm:text-base" />
                            @include('filament.pages.partials.student-call-button', ['record' => $record, 'hideOnMobile' => true])
                        </div>
                        @if ($record->activeEnrollment)
                            <p class="mt-1 truncate text-sm text-gray-500 dark:text-gray-400">
                                <span class="font-mono">{{ $record->activeEnrollment->enrollment_number }}</span>
                            </p>
                        @endif

                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center rounded-full bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                                {{ $status->label() }}
                            </span>
                            @if (($leadSources['latest_source'] ?? null) === \App\Enums\LeadSource::LeadSquared)
                                <span class="inline-flex items-center rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-600/20">
                                    Central Team
                                </span>
                            @endif
                            @include('filament.pages.partials.student-sibling-links', ['siblings' => $siblings ?? collect()])
                        </div>

                        @if (($leadSources['website_count'] ?? 0) > 0 || ($leadSources['walk_in_count'] ?? 0) > 0)
                            <div class="mt-3">
                                @include('filament.pages.partials.lead-source-badges', ['leadSources' => $leadSources])
                            </div>
                        @endif

                        @if (($leadSources['latest_source']?->value ?? null) !== 'school_list')
                            @include('filament.pages.partials.lead-intent-highlight', ['leadSources' => $leadSources])
                        @endif

                        @if (! empty(array_filter($leadSources['meeting_for_counts'] ?? [])))
                            <div class="mt-3">
                                @include('filament.pages.partials.meeting-for-badges', ['leadSources' => $leadSources])
                            </div>
                        @endif

                        @if (($leadSources['website_count'] ?? 0) > 0 || ($leadSources['walk_in_count'] ?? 0) > 0)
                            <p class="mt-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                                {{ $leadSources['headline'] }}
                            </p>
                            @if (filled($leadSources['detail'] ?? null))
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $leadSources['detail'] }}
                                </p>
                            @endif
                        @endif

                        @if ($phase->isLeadStage())
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                Lead profile — counts match campus visits, calls, and enquiries in the timeline
                            </p>
                        @elseif ($phase === ProfilePhase::Admission)
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                Admission in progress — complete form in the Admission tab
                            </p>
                        @endif

                        @include('filament.pages.partials.student-calling-assignment-banner', [
                            'callingAssignment' => $profile['calling_assignment'] ?? null,
                        ])

                        @include('filament.pages.partials.student-meeting-assignment-banner', [
                            'meetingAssignment' => $profile['meeting_assignment'] ?? null,
                        ])

                        @include('filament.pages.partials.student-last-call-summary', ['record' => $record])

                        @php
                            $latestLeadStatus = $record->enquiries->sortByDesc('id')->first()?->latest_visit_status;
                            $isClosedLead = $phase->isLeadStage() && ($record->is_call_blocked || $latestLeadStatus?->isClosed());
                        @endphp
                        @if ($isClosedLead)
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-rose-200 bg-rose-50/80 px-3.5 py-2.5 text-xs text-rose-900 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                                <div>
                                    <p class="font-bold">
                                        @if ($latestLeadStatus === \App\Enums\VisitStatus::Unreachable || $record->call_blocked_reason === 'max_not_connected_attempts')
                                            Closed — Unreachable ({{ \App\Services\CallLogService::MAX_NOT_CONNECTED_ATTEMPTS }} failed call attempts)
                                        @else
                                            Closed — Marked Not Interested
                                        @endif
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-rose-700 dark:text-rose-300">
                                        Hidden from the active call queue and listed under Closed / Lost.
                                    </p>
                                </div>
                                @if (\App\Support\CrmAccess::can(auth()->user(), \App\Enums\CrmPermission::LeadsReassign))
                                    <button
                                        type="button"
                                        wire:click="reopenClosedLead"
                                        wire:confirm="Reopen this lead and move it back to Active Leads?"
                                        class="inline-flex min-h-8 shrink-0 items-center rounded-full bg-emerald-600 px-3.5 py-1 text-xs font-semibold text-white shadow-2xs transition hover:bg-emerald-500"
                                    >
                                        Reopen Lead
                                    </button>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="fi-student-profile-desk-actions-slot w-full min-w-0 border-t border-gray-100 pt-2.5 dark:border-white/10 sm:w-auto sm:border-0 sm:pt-0">
                        @include('filament.pages.partials.student-profile-desk-actions')
                    </div>
                </div>
            </div>

            <div @class([
                'grid gap-1.5 border-t border-gray-100 px-3 py-2 sm:gap-3 sm:px-6 sm:py-4 dark:border-white/10',
                'grid-cols-2' => $columnCount <= 2,
                'grid-cols-2 sm:grid-cols-3' => $columnCount === 3,
                'grid-cols-2 sm:grid-cols-4' => $columnCount === 4,
                'grid-cols-2 sm:grid-cols-3 lg:grid-cols-6' => $columnCount >= 5,
            ])>
                @foreach ($items as $counter)
                    @php
                        $tab = filled($counter['tab'] ?? null) ? (string) $counter['tab'] : null;
                    @endphp
                    <div @class([
                        'rounded-xl px-3 py-2.5',
                        'bg-emerald-500/10 ring-1 ring-emerald-500/15 dark:bg-emerald-500/5' => $counter['label'] === 'Website',
                        'bg-sky-500/10 ring-1 ring-sky-500/15 dark:bg-sky-500/5' => $counter['label'] === 'Walk-in',
                        'bg-gray-50 dark:bg-white/5' => ! in_array($counter['label'], $highlightLabels, true),
                        'cursor-pointer transition hover:bg-gray-100 dark:hover:bg-white/10' => $tab !== null,
                    ])
                        @if ($tab) wire:click="openActivityTimelineTab(@js($tab))" role="button" tabindex="0" @endif
                    >
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 sm:text-xs dark:text-gray-400">{{ $counter['label'] }}</p>
                        <p @class([
                            'mt-0.5 truncate text-base font-bold sm:text-lg',
                            'text-emerald-700 dark:text-emerald-400' => $counter['label'] === 'Website',
                            'text-sky-800 dark:text-sky-400' => $counter['label'] === 'Walk-in',
                            'text-gray-950 dark:text-white' => ! in_array($counter['label'], $highlightLabels, true),
                        ])>{{ $counter['value'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>

@include('filament.pages.partials.student-profile-mobile-call-bar', ['record' => $record])

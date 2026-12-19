@php
    /** @var \App\Services\FollowUpWorklistService $worklist */
@endphp

<div class="space-y-5 pb-24 lg:pb-6">
    @if ($canViewAllFollowUps ?? false)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-sky-200/80 bg-sky-50/90 px-4 py-3.5 text-sm text-sky-900 shadow-2xs dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-100">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">
                    <x-filament::icon icon="heroicon-o-bell-alert" class="h-4 w-4" />
                </span>
                <div>
                    <p class="font-bold">Lead follow-ups only</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-sky-800 dark:text-sky-200">
                        Open leads pending with staff shown in each row. Enrolled students are kept completely separate under <strong>Students → Student follow-ups</strong>.
                    </p>
                </div>
            </div>

            @if (filled($studentFollowUpsUrl ?? null) && ($studentDueCount ?? 0) > 0)
                <a
                    href="{{ $studentFollowUpsUrl }}"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-white px-3 py-1.5 text-xs font-semibold text-sky-800 ring-1 ring-sky-200 transition hover:bg-sky-100"
                >
                    <span>Student follow-ups</span>
                    <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[11px] font-bold text-amber-800">{{ $studentDueCount }}</span>
                </a>
            @endif
        </div>
    @endif

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Lead callbacks — due & overdue',
        'description' => 'Open leads with a scheduled callback on or before today.',
        'students' => $dueCallFollowUps,
        'empty' => 'No lead callbacks due right now.',
        'worklist' => $worklist,
        'shown' => $dueCallFollowUps->count(),
        'total' => $dueCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])

    @include('filament.pages.partials.follow-ups-table', [
        'title' => 'Lead visit follow-ups — due & overdue',
        'description' => 'Open lead visits with a follow-up date on or before today.',
        'visits' => $dueVisits,
        'empty' => 'No lead visit follow-ups due right now.',
        'worklist' => $worklist,
        'shown' => $dueVisits->count(),
        'total' => $dueVisitsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Lead callbacks — upcoming (next 7 days)',
        'description' => 'Scheduled lead calls so counsellors can plan ahead.',
        'students' => $upcomingCallFollowUps,
        'empty' => 'No lead callbacks scheduled for the next week.',
        'worklist' => $worklist,
        'shown' => $upcomingCallFollowUps->count(),
        'total' => $upcomingCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])

    @include('filament.pages.partials.follow-ups-table', [
        'title' => 'Lead visit follow-ups — upcoming (next 7 days)',
        'description' => 'Scheduled lead visit follow-ups for the next 7 days.',
        'visits' => $upcomingVisits,
        'empty' => 'No lead visit follow-ups scheduled for the next week.',
        'worklist' => $worklist,
        'shown' => $upcomingVisits->count(),
        'total' => $upcomingVisitsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])
</div>

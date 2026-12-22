@php
    /** @var \App\Services\FollowUpWorklistService $worklist */
@endphp

<div class="space-y-5 pb-24 lg:pb-6">
    @if ($canViewAllFollowUps ?? false)
        <div class="flex items-start gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/80 px-4 py-3.5 text-sm text-emerald-950 shadow-2xs dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100">
            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">
                <x-filament::icon icon="heroicon-o-academic-cap" class="h-4 w-4" />
            </span>
            <div>
                <p class="font-bold">Enrolled student follow-ups</p>
                <p class="mt-0.5 text-xs leading-relaxed text-emerald-800 dark:text-emerald-200">
                    Scheduled service callbacks and parent follow-ups for already enrolled students — completely separate from Leads.
                </p>
            </div>
        </div>
    @endif

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Student callbacks — due & overdue',
        'description' => 'Enrolled students with a scheduled service/parent callback on or before today.',
        'students' => $dueEnrolledCallFollowUps,
        'empty' => 'No enrolled student callbacks due right now.',
        'worklist' => $worklist,
        'shown' => $dueEnrolledCallFollowUps->count(),
        'total' => $dueEnrolledCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
        'assigneeFromLastCall' => true,
    ])

    @if ($dueEnrolledVisitsTotal > 0)
        @include('filament.pages.partials.follow-ups-table', [
            'title' => 'Student visit follow-ups — due & overdue',
            'description' => 'Enrolled students with a scheduled campus visit follow-up on or before today.',
            'visits' => $dueEnrolledVisits,
            'empty' => 'No enrolled student visit follow-ups due right now.',
            'worklist' => $worklist,
            'shown' => $dueEnrolledVisits->count(),
            'total' => $dueEnrolledVisitsTotal,
            'listLimit' => $listLimit,
            'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
            'showLeadClass' => false,
        ])
    @endif

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Student callbacks — upcoming (next 7 days)',
        'description' => 'Scheduled student callbacks for the next 7 days.',
        'students' => $upcomingEnrolledCallFollowUps,
        'empty' => 'No enrolled student callbacks scheduled for the next week.',
        'worklist' => $worklist,
        'shown' => $upcomingEnrolledCallFollowUps->count(),
        'total' => $upcomingEnrolledCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
        'assigneeFromLastCall' => true,
    ])

    @if ($upcomingEnrolledVisitsTotal > 0)
        @include('filament.pages.partials.follow-ups-table', [
            'title' => 'Student visit follow-ups — upcoming (next 7 days)',
            'description' => 'Scheduled campus visit follow-ups for enrolled students.',
            'visits' => $upcomingEnrolledVisits,
            'empty' => 'No enrolled student visit follow-ups scheduled for the next week.',
            'worklist' => $worklist,
            'shown' => $upcomingEnrolledVisits->count(),
            'total' => $upcomingEnrolledVisitsTotal,
            'listLimit' => $listLimit,
            'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
            'showLeadClass' => false,
        ])
    @endif
</div>

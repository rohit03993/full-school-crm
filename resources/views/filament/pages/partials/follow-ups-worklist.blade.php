@php
    /** @var \App\Services\FollowUpWorklistService $worklist */
@endphp

<div class="space-y-5 pb-24 lg:pb-6">
    @if ($canViewAllFollowUps ?? false)
        <div class="flex items-start gap-3 rounded-2xl border border-sky-200/80 bg-sky-50/90 px-4 py-3.5 text-sm text-sky-900 shadow-2xs dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-100">
            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">
                <x-filament::icon icon="heroicon-o-bell-alert" class="h-4 w-4" />
            </span>
            <div>
                <p class="font-bold">Institute-wide follow-ups</p>
                <p class="mt-0.5 text-xs leading-relaxed text-sky-800 dark:text-sky-200">These are pending with the staff shown in each row — follow up with them if needed.</p>
            </div>
        </div>
    @endif

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Lead callbacks — due & overdue',
        'description' => 'Leads with a scheduled call on or before today. These stay out of the student call list.',
        'students' => $dueCallFollowUps,
        'empty' => 'No call callbacks due right now.',
        'worklist' => $worklist,
        'shown' => $dueCallFollowUps->count(),
        'total' => $dueCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Student callbacks — due & overdue',
        'description' => 'Enrolled students with a scheduled call on or before today. These stay out of the lead queue.',
        'students' => $dueEnrolledCallFollowUps,
        'empty' => 'No student callbacks due right now.',
        'worklist' => $worklist,
        'shown' => $dueEnrolledCallFollowUps->count(),
        'total' => $dueEnrolledCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
        'assigneeFromLastCall' => true,
    ])

    @include('filament.pages.partials.follow-ups-table', [
        'title' => 'Visit follow-ups — due & overdue',
        'description' => 'Visits with a follow-up date on or before today.',
        'visits' => $dueVisits,
        'empty' => 'No visit follow-ups due right now.',
        'worklist' => $worklist,
        'shown' => $dueVisits->count(),
        'total' => $dueVisitsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Lead callbacks — upcoming (next 7 days)',
        'description' => 'Scheduled lead calls so staff can plan ahead.',
        'students' => $upcomingCallFollowUps,
        'empty' => 'No call callbacks scheduled for the next week.',
        'worklist' => $worklist,
        'shown' => $upcomingCallFollowUps->count(),
        'total' => $upcomingCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])

    @include('filament.pages.partials.follow-ups-call-table', [
        'title' => 'Student callbacks — upcoming (next 7 days)',
        'description' => 'Scheduled student calls so staff can plan ahead.',
        'students' => $upcomingEnrolledCallFollowUps,
        'empty' => 'No student callbacks scheduled for the next week.',
        'worklist' => $worklist,
        'shown' => $upcomingEnrolledCallFollowUps->count(),
        'total' => $upcomingEnrolledCallFollowUpsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
        'assigneeFromLastCall' => true,
    ])

    @include('filament.pages.partials.follow-ups-table', [
        'title' => 'Visit follow-ups — upcoming (next 7 days)',
        'description' => 'Scheduled visit follow-ups so staff can plan ahead.',
        'visits' => $upcomingVisits,
        'empty' => 'No visit follow-ups scheduled for the next week.',
        'worklist' => $worklist,
        'shown' => $upcomingVisits->count(),
        'total' => $upcomingVisitsTotal,
        'listLimit' => $listLimit,
        'canViewAllFollowUps' => $canViewAllFollowUps ?? false,
    ])
</div>

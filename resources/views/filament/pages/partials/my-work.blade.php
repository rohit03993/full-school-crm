@php
    use App\Filament\Pages\MyLeadsPage;
@endphp

<div class="w-full space-y-4 pb-24 lg:pb-6">
  <div class="inline-flex max-w-full flex-nowrap gap-1 overflow-x-auto rounded-2xl border border-slate-200/80 bg-slate-100/90 p-1 dark:border-white/10 dark:bg-white/[0.06]">
    @if ($canAllCasesTab)
      <button
        type="button"
        wire:click="switchWorkTab('all_cases')"
        @class([
          'inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition touch-manipulation',
          'bg-slate-900 text-white shadow-xs dark:bg-amber-400 dark:text-slate-950' => $workTab === 'all_cases',
          'text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/10' => $workTab !== 'all_cases',
        ])
      >
        All cases
        @if (($allCaseStats['open'] ?? 0) > 0)
          <span @class([
            'rounded-full px-1.5 py-0.5 text-[10px] font-extrabold tabular-nums',
            'bg-amber-400 text-slate-950 dark:bg-slate-950/20 dark:text-slate-950' => $workTab === 'all_cases',
            'bg-slate-200 text-slate-700 dark:bg-white/15 dark:text-slate-200' => $workTab !== 'all_cases',
          ])>{{ $allCaseStats['open'] }}</span>
        @endif
      </button>
    @endif

    @if ($canMeetingsTab ?? true)
    <button
      type="button"
      wire:click="switchWorkTab('meetings')"
      @class([
        'inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition touch-manipulation',
        'bg-slate-900 text-white shadow-xs dark:bg-amber-400 dark:text-slate-950' => $workTab === 'meetings',
        'text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/10' => $workTab !== 'meetings',
      ])
    >
      My meetings
      @if (($stats['open'] ?? 0) > 0)
        <span @class([
          'rounded-full px-1.5 py-0.5 text-[10px] font-extrabold tabular-nums',
          'bg-amber-400 text-slate-950 dark:bg-slate-950/20 dark:text-slate-950' => $workTab === 'meetings',
          'bg-slate-200 text-slate-700 dark:bg-white/15 dark:text-slate-200' => $workTab !== 'meetings',
        ])>{{ $stats['open'] }}</span>
      @endif
    </button>
    @endif

    @if ($canMyCasesTab)
      <button
        type="button"
        wire:click="switchWorkTab('my_cases')"
        @class([
          'inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition touch-manipulation',
          'bg-slate-900 text-white shadow-xs dark:bg-amber-400 dark:text-slate-950' => $workTab === 'my_cases',
          'text-slate-600 hover:bg-white/70 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-white/10' => $workTab !== 'my_cases',
        ])
      >
        My cases
        @if (($caseStats['open'] ?? 0) > 0)
          <span @class([
            'rounded-full px-1.5 py-0.5 text-[10px] font-extrabold tabular-nums',
            'bg-amber-400 text-slate-950 dark:bg-slate-950/20 dark:text-slate-950' => $workTab === 'my_cases',
            'bg-slate-200 text-slate-700 dark:bg-white/15 dark:text-slate-200' => $workTab !== 'my_cases',
          ])>{{ $caseStats['open'] }}</span>
        @endif
      </button>
    @endif
  </div>

  @if ($workTab === 'all_cases')
    @include('filament.pages.partials.all-cases', [
      'cases' => $allCases,
      'caseTypeOptions' => $caseTypeOptions,
      'staffOptions' => $staffOptions,
      'stats' => $allCaseStats,
      'embedded' => true,
    ])
  @elseif ($workTab === 'meetings')
    @if (($callStats['uncalled'] ?? 0) > 0 || ($callStats['due_call_followups'] ?? 0) > 0)
      <a
        href="{{ MyLeadsPage::getUrl() }}"
        class="flex items-center justify-between gap-3 rounded-xl border border-primary-200/80 bg-primary-50/80 px-4 py-3 shadow-sm transition hover:border-primary-300 hover:bg-primary-50 dark:border-primary-500/25 dark:bg-primary-500/10"
      >
        <div>
          <p class="text-[10px] font-bold uppercase tracking-wider text-primary-800 dark:text-primary-300">Assigned to call</p>
          <p class="mt-0.5 text-sm font-semibold text-gray-950 dark:text-white">
            {{ $callStats['uncalled'] ?? 0 }} uncalled lead{{ ($callStats['uncalled'] ?? 0) === 1 ? '' : 's' }}
            @if (($callStats['due_call_followups'] ?? 0) > 0)
              · {{ $callStats['due_call_followups'] }} due follow-up{{ ($callStats['due_call_followups'] ?? 0) === 1 ? '' : 's' }}
            @endif
          </p>
        </div>
        <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" />
      </a>
    @endif

    @include('filament.pages.partials.my-meetings-list', [
      'meetings' => $meetings,
      'search' => $search,
      'statusFilter' => $statusFilter,
      'stats' => $stats,
    ])
  @else
    @include('filament.pages.partials.my-cases', [
      'cases' => $myCases,
      'caseTypeOptions' => $caseTypeOptions,
      'stats' => $caseStats,
      'embedded' => true,
    ])
  @endif
</div>

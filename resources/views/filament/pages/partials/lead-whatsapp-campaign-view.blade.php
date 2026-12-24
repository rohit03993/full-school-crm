<div wire:poll.5s="refreshProgress" class="space-y-4 pb-24 lg:pb-6">
  @php
    $total = max(0, (int) $campaign->total_recipients);
    $sent = max(0, (int) $campaign->sent_count);
    $failed = max(0, (int) $campaign->failed_count);
    $pending = max(0, $total - $sent - $failed);
    $pct = $total > 0 ? (int) min(100, round((($sent + $failed) / $total) * 100)) : 0;
    $stats = [
      ['label' => 'Leads', 'value' => $total, 'tone' => 'primary'],
      ['label' => 'Sent', 'value' => $sent, 'tone' => 'success'],
      ['label' => 'Failed', 'value' => $failed, 'tone' => 'warning'],
      ['label' => 'Pending', 'value' => $pending, 'tone' => 'warning'],
    ];
    if (\App\Support\CrmAccess::canSeeMessageCost(auth()->user())) {
      $stats[] = ['label' => 'Est. Cost', 'value' => '₹'.number_format((float) $campaign->estimated_total_cost_inr, 2), 'tone' => 'primary'];
    }
  @endphp

  <x-crm.stat-tiles :stats="$stats" />

  @if ($total > 0)
    <div class="rounded-2xl border border-slate-200/80 bg-white px-4 py-3 shadow-xs dark:border-white/10 dark:bg-slate-900">
      <div class="mb-1.5 flex items-center justify-between text-xs font-medium text-slate-600 dark:text-slate-300">
        <span>Delivery progress</span>
        <span class="tabular-nums font-semibold">{{ $pct }}% ({{ $sent + $failed }} / {{ $total }})</span>
      </div>
      <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-white/10">
        <div class="h-full rounded-full bg-emerald-500 transition-all duration-300" style="width: {{ $pct }}%"></div>
      </div>
    </div>
  @endif

  <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-slate-900">
    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Template</p>
    <p class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ $campaign->template?->name ?? '—' }}</p>
    @if (filled($campaign->template?->body))
      <p class="mt-2 whitespace-pre-wrap text-sm text-slate-700 dark:text-slate-300">{{ $campaign->template->body }}</p>
    @endif
  </div>

  @php
    $recipientRows = $recipients ?? $campaign->recipients;
    $activeFilter = $recipientFilter ?? 'all';
  @endphp

  <div class="flex flex-wrap items-center justify-between gap-2">
    <div class="flex flex-wrap items-center gap-1.5">
      @foreach (['all' => 'All', 'failed' => 'Failed', 'pending' => 'Pending', 'sent' => 'Sent'] as $filterKey => $filterLabel)
        <button
          type="button"
          wire:click="setRecipientFilter('{{ $filterKey }}')"
          class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $activeFilter === $filterKey ? 'border-amber-500 bg-amber-50 text-amber-800 dark:border-amber-400 dark:bg-amber-500/20 dark:text-amber-200' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-white/10 dark:bg-slate-900 dark:text-slate-300' }}"
        >
          {{ $filterLabel }}
        </button>
      @endforeach
    </div>
    @if ($total > 100)
      <p class="text-xs text-slate-500 dark:text-slate-400">Showing up to 100 leads — use the status filters to inspect Failed or Pending.</p>
    @endif
  </div>

  @if ($recipientRows->isEmpty())
    <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center dark:border-white/20 dark:bg-slate-900">
      <p class="text-base font-semibold text-slate-950 dark:text-white">No leads match this filter</p>
    </div>
  @else
    <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs dark:border-white/10 dark:bg-slate-900">
      <x-crm.responsive-table>
        <table class="min-w-full divide-y divide-slate-100 dark:divide-white/10">
          <thead class="bg-slate-50 dark:bg-white/5">
            <tr>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Lead</th>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Mobile</th>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 bg-white dark:divide-white/10 dark:bg-slate-900">
            @foreach ($recipientRows as $recipient)
              @php
                $status = $recipient->status?->value ?? 'pending';
                $tone = match ($status) {
                    'sent' => 'success',
                    'failed' => 'danger',
                    'processing' => 'warning',
                    default => 'gray',
                };
              @endphp
              <tr class="hover:bg-slate-50/80 dark:hover:bg-white/5">
                <td class="crm-responsive-table__title px-4 py-3" data-label="">
                  <div class="flex items-start gap-3">
                    <x-crm.avatar :name="$recipient->student?->name" class="lg:hidden" />
                    <p class="text-sm font-semibold text-slate-950 dark:text-white">{{ $recipient->student?->name ?? 'Lead' }}</p>
                  </div>
                </td>
                <td class="px-4 py-3 text-sm text-slate-700 dark:text-slate-300" data-label="Mobile">
                  <x-crm.student-mobile :mobile="$recipient->phone" />
                </td>
                <td class="px-4 py-3" data-label="Status">
                  <x-crm.badge :tone="$tone">{{ $recipient->status?->label() ?? 'Pending' }}</x-crm.badge>
                  @if ($status === 'failed' && filled($recipient->error_message))
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $recipient->error_message }}</p>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </x-crm.responsive-table>
    </div>
  @endif

  @livewire(\App\Livewire\WhatsAppButtonClicksPanel::class, ['campaignId' => $campaign->id], key('lead-campaign-clicks-'.$campaign->id))
</div>

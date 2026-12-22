<div wire:poll.5s="refreshProgress" class="space-y-4 pb-24 lg:pb-6">
  <x-crm.stat-tiles :stats="[
    ['label' => 'Leads', 'value' => $campaign->total_recipients, 'tone' => 'primary'],
    ['label' => 'Sent', 'value' => $campaign->sent_count, 'tone' => 'success'],
    ['label' => 'Failed', 'value' => $campaign->failed_count, 'tone' => 'warning'],
    ['label' => 'Pending', 'value' => max(0, (int) $campaign->total_recipients - (int) $campaign->sent_count - (int) $campaign->failed_count), 'tone' => 'warning'],
  ]" />

  <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-white/10 dark:bg-slate-900">
    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Template</p>
    <p class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ $campaign->template?->name ?? '—' }}</p>
    @if (filled($campaign->template?->body))
      <p class="mt-2 whitespace-pre-wrap text-sm text-slate-700 dark:text-slate-300">{{ $campaign->template->body }}</p>
    @endif
  </div>

  @if ($campaign->recipients->isEmpty())
    <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center dark:border-white/20 dark:bg-slate-900">
      <p class="text-base font-semibold text-slate-950 dark:text-white">No leads in this campaign</p>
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
            @foreach ($campaign->recipients as $recipient)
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
</div>

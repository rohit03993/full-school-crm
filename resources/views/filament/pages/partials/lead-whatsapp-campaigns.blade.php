@php
    use App\Filament\Pages\LeadWhatsAppCampaignViewPage;
    use App\Support\CrmAccess;
    $showCost = CrmAccess::canSeeMessageCost(auth()->user());
@endphp

<div class="mt-6 space-y-3">
  <div class="flex items-center justify-between px-1">
    <div class="flex items-center gap-2">
      <p class="text-xs font-semibold uppercase tracking-[0.06em] text-slate-600 dark:text-slate-300">Recent lead campaigns</p>
      @if ($campaigns->isNotEmpty())
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-slate-600 dark:bg-white/10 dark:text-slate-300">{{ $campaigns->count() }}</span>
      @endif
    </div>
    <p class="text-[11px] text-slate-400 dark:text-slate-500">Newest first</p>
  </div>

  @if ($campaigns->isEmpty())
    <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center dark:border-white/20 dark:bg-slate-900">
      <p class="text-base font-semibold text-slate-950 dark:text-white">No lead campaigns yet</p>
      <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Choose a template and the leads above, then send.</p>
    </div>
  @else
    <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs dark:border-white/10 dark:bg-slate-900">
      <x-crm.responsive-table>
        <table class="min-w-full divide-y divide-slate-100 dark:divide-white/10">
          <thead class="bg-slate-50 dark:bg-white/5">
            <tr>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Campaign</th>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Template</th>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Status</th>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Leads</th>
              <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Sent</th>
              @if ($showCost)
                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Cost</th>
              @endif
              <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 bg-white dark:divide-white/10 dark:bg-slate-900">
            @foreach ($campaigns as $campaign)
              @php
                $status = $campaign->status?->value ?? 'draft';
                $tone = match ($status) {
                    'completed' => 'success',
                    'paused' => 'danger',
                    'running', 'queued' => 'warning',
                    default => 'gray',
                };
              @endphp
              <tr class="hover:bg-slate-50/80 dark:hover:bg-white/5">
                <td class="crm-responsive-table__title px-4 py-3" data-label="">
                  <p class="text-sm font-semibold text-slate-950 dark:text-white">{{ $campaign->name }}</p>
                  <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $campaign->created_at?->format('d M Y, h:i A') }}</p>
                </td>
                <td class="px-4 py-3 text-sm text-slate-700 dark:text-slate-300" data-label="Template">
                  {{ $campaign->template?->name ?? '—' }}
                </td>
                <td class="px-4 py-3" data-label="Status">
                  <x-crm.badge :tone="$tone">{{ $campaign->status?->label() ?? 'Draft' }}</x-crm.badge>
                </td>
                <td class="px-4 py-3 text-sm tabular-nums text-slate-700 dark:text-slate-300" data-label="Leads">
                  {{ $campaign->total_recipients }}
                </td>
                <td class="px-4 py-3 text-sm tabular-nums text-emerald-700 dark:text-emerald-400" data-label="Sent">
                  {{ $campaign->sent_count }}
                </td>
                @if ($showCost)
                  <td class="px-4 py-3 text-sm tabular-nums text-slate-700 dark:text-slate-300" data-label="Cost">
                    &#8377;{{ number_format((float) $campaign->estimated_total_cost_inr, 2) }}
                  </td>
                @endif
                <td class="crm-responsive-table__actions px-4 py-3 text-right" data-label="">
                  <a
                    href="{{ LeadWhatsAppCampaignViewPage::getUrl(['campaign' => $campaign->id]) }}"
                    class="inline-flex min-h-10 items-center justify-center rounded-xl bg-amber-500 px-3 text-sm font-semibold text-white hover:bg-amber-600"
                  >
                    Open
                  </a>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </x-crm.responsive-table>
    </div>
  @endif
</div>

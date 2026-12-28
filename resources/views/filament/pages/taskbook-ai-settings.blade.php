<x-filament-panels::page>
    @php
        $summary = $this->summaryData();
    @endphp

    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-white/10 dark:bg-slate-900">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Gemini AI Engine</h2>
                    @if ($summary['aiEnabled'])
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300">Active (Tool Calling)</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-300">Rule Fallback Mode</span>
                    @endif
                </div>
                <p class="text-xs text-slate-600 dark:text-slate-400">
                    Model: <code class="font-semibold">{{ $summary['model'] }}</code>
                    · API Key: <strong>{{ $summary['hasApiKey'] ? 'Configured' : 'Missing' }}</strong>
                    · Flag (<code>ASK_CRM_USE_AI</code>): <strong>{{ $summary['useAiFlag'] ? 'true' : 'false' }}</strong>
                </p>
            </div>

            <button
                type="button"
                wire:click="testGeminiConnection"
                wire:loading.attr="disabled"
                class="rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 shadow-xs transition hover:bg-amber-400"
            >
                <span wire:loading.remove wire:target="testGeminiConnection">Test Gemini Connection</span>
                <span wire:loading wire:target="testGeminiConnection">Testing…</span>
            </button>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            @foreach ([
                ['title' => 'Today', 'data' => $summary['today']],
                ['title' => 'This Month', 'data' => $summary['month']],
                ['title' => 'All Time', 'data' => $summary['allTime']],
            ] as $card)
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-white/10 dark:bg-slate-900">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $card['title'] }}</p>
                    <p class="mt-2 text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">
                        ₹{{ number_format($card['data']['cost_inr'], 2) }}
                    </p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        ${{ number_format($card['data']['cost_usd'], 4) }} USD · {{ number_format($card['data']['requests']) }} AI calls
                    </p>
                    <div class="mt-3 flex flex-wrap gap-3 border-t border-slate-100 pt-2.5 text-[11px] text-slate-600 dark:border-white/10 dark:text-slate-300">
                        <span>Total: <strong>{{ number_format($card['data']['total_tokens']) }}</strong></span>
                        <span>In: {{ number_format($card['data']['input_tokens']) }}</span>
                        <span>Out: {{ number_format($card['data']['output_tokens']) }}</span>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-white/10 dark:bg-slate-900">
            <div class="border-b border-slate-200 px-5 py-3.5 dark:border-white/10">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Recent AI Usage Log</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Tracks prompt + output tokens and estimated cost per AI call.</p>
            </div>

            @if (! $summary['tableExists'])
                <div class="p-6 text-center text-xs text-amber-700 dark:text-amber-300">
                    Run <code>php artisan migrate</code> on the server to enable AI token &amp; cost logging.
                </div>
            @elseif ($summary['recentLogs']->isEmpty())
                <div class="p-6 text-center text-xs text-slate-500 dark:text-slate-400">
                    No AI token usage recorded yet. Enable <code>ASK_CRM_USE_AI=true</code> and ask a question in TaskBook AI.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                            <tr>
                                <th class="px-4 py-2.5">Who</th>
                                <th class="px-4 py-2.5">Question</th>
                                <th class="px-4 py-2.5">Model / Mode</th>
                                <th class="px-4 py-2.5 text-right">Tokens (In / Out)</th>
                                <th class="px-4 py-2.5 text-right">Est. Cost</th>
                                <th class="px-4 py-2.5 text-right">Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach ($summary['recentLogs'] as $log)
                                <tr>
                                    <td class="px-4 py-2.5">
                                        <span class="font-semibold text-slate-900 dark:text-white">{{ $log->actor_label ?? 'User' }}</span>
                                        <span class="ms-1 rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium uppercase text-slate-600 dark:bg-white/10 dark:text-slate-300">{{ $log->actor_type }}</span>
                                    </td>
                                    <td class="max-w-xs truncate px-4 py-2.5 text-slate-600 dark:text-slate-300" title="{{ $log->question_preview }}">
                                        {{ $log->question_preview ?: '—' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-slate-500 dark:text-slate-400">
                                        {{ $log->model }} · {{ $log->operation }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right tabular-nums text-slate-700 dark:text-slate-200">
                                        <strong>{{ number_format($log->total_tokens) }}</strong>
                                        <span class="text-[10px] text-slate-400">({{ number_format($log->input_tokens) }} / {{ number_format($log->output_tokens) }})</span>
                                    </td>
                                    <td class="px-4 py-2.5 text-right tabular-nums font-semibold text-slate-900 dark:text-white">
                                        ₹{{ number_format($log->estimated_cost_inr, 3) }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right text-slate-500 dark:text-slate-400">
                                        {{ $log->created_at?->format('d M, h:i A') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>

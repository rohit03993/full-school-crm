@php
    $days = $this->days();
    $total = array_sum(array_map(fn (array $day): int => count($day['people']), $days));
    $badges = [
        'rose' => 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-200',
        'amber' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-200',
        'violet' => 'bg-violet-50 text-violet-700 dark:bg-violet-500/10 dark:text-violet-300',
    ];
    $missingTemplates = $this->missingTemplates();
@endphp

<div class="space-y-4">
    <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#0f172a] via-[#162544] to-[#0f172a] p-5 text-white shadow-md ring-1 ring-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-300">Next 7 days</p>
                <p class="mt-1 text-lg font-extrabold tracking-tight text-white">{{ $this->rangeLabel() }} · {{ $total }} {{ $total === 1 ? 'person' : 'people' }}</p>
            </div>
        </div>
        <p class="mt-2 max-w-3xl text-xs leading-relaxed text-slate-300 sm:text-sm">Student birthdays, staff birthdays, and staff anniversaries. Today is first. Tap a name to open the profile. Each wish uses its own WhatsApp template.</p>
        @if ($missingTemplates !== [])
            <p class="mt-3 rounded-xl border border-amber-400/30 bg-amber-400/10 px-3.5 py-2 text-xs font-medium text-amber-200 sm:text-sm">Before sending, pick these templates in WhatsApp settings: {{ implode(', ', $missingTemplates) }}.</p>
        @endif
    </section>

    @if ($days === [])
        <section class="rounded-2xl bg-white px-5 py-12 text-center shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <p class="text-sm font-medium text-slate-500 dark:text-slate-400">No birthdays or anniversaries in the next 7 days.</p>
        </section>
    @else
        @foreach ($days as $day)
            <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200/80 bg-slate-50/90 px-5 py-3 dark:border-white/10 dark:bg-white/[0.03]">
                    <p class="text-sm font-bold text-slate-900 dark:text-white">{{ $day['label'] }}</p>
                    @if ($day['is_today'])
                        <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wide text-rose-800 dark:bg-rose-500/15 dark:text-rose-200">Today</span>
                    @endif
                </div>
                <ul class="divide-y divide-slate-200/80 dark:divide-white/10">
                    @foreach ($day['people'] as $person)
                        <li class="flex flex-col gap-3 px-5 py-3.5 transition hover:bg-amber-50/30 sm:flex-row sm:items-center sm:justify-between dark:hover:bg-white/[0.02]">
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-xs font-extrabold text-slate-700 dark:bg-white/10 dark:text-slate-200">
                                    {{ strtoupper(mb_substr((string) $person['name'], 0, 2)) }}
                                </span>
                                <div class="min-w-0">
                                    @if (filled($person['url']))
                                        <a href="{{ $person['url'] }}" wire:navigate class="block truncate text-sm font-bold text-slate-950 hover:text-amber-700 hover:underline dark:text-white dark:hover:text-amber-300">
                                            {{ $person['name'] }}
                                        </a>
                                    @else
                                        <span class="block truncate text-sm font-bold text-slate-950 dark:text-white">{{ $person['name'] }}</span>
                                    @endif
                                    @if (filled($person['place'] ?? null))
                                        <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $person['place'] }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-2.5 sm:justify-end">
                                <span @class(['inline-flex shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold', $badges[$person['tone']]])>
                                    {{ $person['occasion'] }}
                                </span>
                                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ $person['message'] }}</span>
                                @if ($person['can_send'])
                                    <button
                                        type="button"
                                        wire:click="sendMessage('{{ $person['occasion_key'] }}', '{{ $person['recipient_key'] }}')"
                                        wire:loading.attr="disabled"
                                        class="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-rose-500"
                                    >
                                        Send message
                                    </button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
</div>

<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                Button Clicks &amp; Responses
            </h3>
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                Tracks Quick Reply button taps from WhatsApp with exact numbers.
            </p>
        </div>

        <button
            type="button"
            wire:click="exportCsv"
            class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-white/15 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
        >
            Export CSV
        </button>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        <button
            type="button"
            wire:click="setButtonFilter('all')"
            class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium transition {{ $buttonFilter === 'all' ? 'border-amber-500 bg-amber-50 text-amber-800 dark:border-amber-400 dark:bg-amber-500/15 dark:text-amber-300' : 'border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100 dark:border-white/10 dark:bg-white/5 dark:text-gray-300' }}"
        >
            <span>All clicks</span>
            <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-gray-800 dark:bg-gray-900 dark:text-gray-100">
                {{ number_format($summary['total_clicks']) }}
            </span>
        </button>

        @foreach ($summary['buttons'] as $button)
            <button
                type="button"
                wire:click="setButtonFilter(@js($button['label']))"
                class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium transition {{ $buttonFilter === $button['label'] ? 'border-amber-500 bg-amber-50 text-amber-800 dark:border-amber-400 dark:bg-amber-500/15 dark:text-amber-300' : 'border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100 dark:border-white/10 dark:bg-white/5 dark:text-gray-300' }}"
            >
                <span>{{ $button['label'] }}</span>
                <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-gray-800 dark:bg-gray-900 dark:text-gray-100">
                    {{ number_format($button['count']) }}@if ($summary['total_sent'] > 0) · {{ $button['percent'] }}%@endif
                </span>
            </button>
        @endforeach

        @if ($summary['total_sent'] > 0)
            <span class="ml-auto text-xs text-gray-500 dark:text-gray-400">
                Sent: <strong class="text-gray-800 dark:text-gray-200">{{ number_format($summary['total_sent']) }}</strong>
                · No reply: <strong class="text-gray-800 dark:text-gray-200">{{ number_format($summary['no_reply']) }}</strong>
            </span>
        @endif
    </div>

    <div class="mt-4">
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ $canSeeMobile ? 'Search by name or mobile number...' : 'Search by name...' }}"
            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm text-gray-900 placeholder-gray-400 focus:border-amber-500 focus:outline-none dark:border-white/15 dark:bg-gray-800 dark:text-white sm:max-w-xs"
        />
    </div>

    <div class="mt-3 overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-left text-sm dark:divide-white/10">
            <thead>
                <tr class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <th class="py-2 pr-4">Name</th>
                    <th class="py-2 pr-4">Mobile</th>
                    <th class="py-2 pr-4">Button Clicked</th>
                    @if ($campaignId === null)
                        <th class="py-2 pr-4">Campaign</th>
                    @endif
                    <th class="py-2">Clicked At</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($clicks as $click)
                    <tr>
                        <td class="py-2.5 pr-4 font-medium text-gray-900 dark:text-white">
                            @if ($click->student)
                                {{ $click->student->name }}
                            @else
                                <span class="text-gray-500 dark:text-gray-400">Unknown contact</span>
                            @endif
                        </td>
                        <td class="py-2.5 pr-4 font-mono text-xs text-gray-700 dark:text-gray-300">
                            {{ $canSeeMobile ? $click->phone : 'Hidden' }}
                        </td>
                        <td class="py-2.5 pr-4">
                            <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-500/15 dark:text-emerald-300">
                                {{ $click->button_text }}
                            </span>
                        </td>
                        @if ($campaignId === null)
                            <td class="py-2.5 pr-4 text-xs text-gray-600 dark:text-gray-400">
                                {{ $click->campaign?->name ?? 'Direct / Inbox' }}
                            </td>
                        @endif
                        <td class="py-2.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ $click->clicked_at?->timezone(config('app.timezone', 'Asia/Kolkata'))->format('d M Y, h:i A') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $campaignId === null ? 5 : 4 }}" class="py-6 text-center text-xs text-gray-500 dark:text-gray-400">
                            No Quick Reply button clicks recorded yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

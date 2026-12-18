@if (! $report)
    <div class="rounded-xl bg-gray-50 px-4 py-10 text-center text-sm text-gray-500 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10">
        Loading report…
    </div>
@else
    @php
        $totalRows = count($report['rows']);
        $previewRows = $paginatedRows ?? collect();
        $percentColumn = $report['percent_column'] ?? null;
        $percentTone = function (int $index, mixed $cell) use ($percentColumn): ?string {
            if ($percentColumn === null || $index !== $percentColumn || ! is_numeric($cell)) {
                return null;
            }

            $value = (float) $cell;

            if ($value < 75) {
                return 'low';
            }

            if ($value < 90) {
                return 'mid';
            }

            return 'high';
        };
    @endphp

    <div class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-base font-bold text-gray-950 dark:text-white">{{ $report['title'] }}</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Generated {{ $report['generated_at'] }} · {{ $totalRows }} row(s)
                    @if ($totalRows > 0 && $previewRows->hasPages())
                        · Showing {{ $previewRows->firstItem() }}–{{ $previewRows->lastItem() }}
                    @endif
                </p>
                @if ($percentColumn !== null)
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        <span class="font-semibold text-red-600 dark:text-red-400">Red</span> is under 75%.
                        <span class="font-semibold text-amber-600 dark:text-amber-400">Amber</span> is 75% to 89%.
                        <span class="font-semibold text-green-600 dark:text-green-400">Green</span> is 90% and above.
                    </p>
                @endif
            </div>
            @if ($canExport)
                <div class="flex flex-wrap gap-2">
                    <x-filament::button wire:click="exportExcel" size="sm" color="primary" icon="heroicon-o-table-cells" class="touch-manipulation">
                        Export Excel
                    </x-filament::button>
                    <x-filament::button wire:click="exportCsv" size="sm" color="gray" icon="heroicon-o-arrow-down-tray" class="touch-manipulation">
                        Export CSV
                    </x-filament::button>
                    <x-filament::button wire:click="exportPdf" size="sm" color="success" icon="heroicon-o-document-arrow-down" class="touch-manipulation">
                        Export PDF
                    </x-filament::button>
                </div>
            @endif
        </div>

        <p class="fi-crm-scroll-hint hidden md:block">Swipe horizontally to view all columns on desktop.</p>

        <div class="space-y-2 md:hidden">
            @forelse ($previewRows as $row)
                <div class="rounded-xl bg-white p-3 ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-white/10">
                    @foreach ($report['columns'] as $colIndex => $column)
                        <div @class([
                            'flex items-start justify-between gap-3 py-1.5 text-sm',
                            'border-b border-gray-100 pb-2 mb-1 font-semibold text-gray-950 dark:border-white/10 dark:text-white' => $colIndex === 0,
                        ])>
                            @php $tone = $percentTone($colIndex, $row[$colIndex] ?? null); @endphp
                            <span class="shrink-0 text-[10px] font-semibold uppercase tracking-wide text-gray-500">{{ $column }}</span>
                            <span @class([
                                'text-right',
                                'text-gray-700 dark:text-gray-300' => $tone === null,
                                'font-semibold text-red-600 dark:text-red-400' => $tone === 'low',
                                'font-semibold text-amber-600 dark:text-amber-400' => $tone === 'mid',
                                'font-semibold text-green-600 dark:text-green-400' => $tone === 'high',
                            ])>{{ $row[$colIndex] ?? '—' }}</span>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="rounded-xl bg-gray-50 px-4 py-8 text-center text-sm text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    No records match this report. Try clearing optional filters or widening the date range.
                </p>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto rounded-2xl bg-white shadow-sm ring-1 ring-gray-200 md:block dark:bg-gray-900 dark:ring-white/10">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">
                    <tr>
                        @foreach ($report['columns'] as $column)
                            <th class="px-5 py-3.5 whitespace-nowrap">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/80 dark:divide-white/10">
                    @forelse ($previewRows as $row)
                        <tr class="bg-white dark:bg-gray-900">
                            @foreach ($row as $colIndex => $cell)
                                @php $tone = $percentTone($colIndex, $cell); @endphp
                                <td @class([
                                    'px-5 py-3.5',
                                    'text-gray-700 dark:text-gray-300' => $tone === null,
                                    'font-semibold text-red-600 dark:text-red-400' => $tone === 'low',
                                    'font-semibold text-amber-600 dark:text-amber-400' => $tone === 'mid',
                                    'font-semibold text-green-600 dark:text-green-400' => $tone === 'high',
                                ])>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($report['columns']) }}" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                                No records match this report. Try clearing optional filters or widening the date range.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($previewRows->hasPages())
            <div class="rounded-xl bg-white px-4 py-3 ring-1 ring-gray-200 dark:bg-gray-900 dark:ring-white/10">
                {{ $previewRows->links() }}
            </div>
        @endif
    </div>
@endif

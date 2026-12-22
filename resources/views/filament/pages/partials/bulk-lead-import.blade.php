@php
    $steps = [
        1 => 'Upload',
        2 => 'Check columns',
        3 => 'Save leads',
    ];
    $shownStep = ($step ?? 1) >= 4 ? 3 : ($step ?? 1);
@endphp

<div class="mx-auto max-w-5xl space-y-6 pb-24 lg:pb-8">
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ($steps as $number => $label)
            <div @class([
                'rounded-xl border px-4 py-3',
                'border-primary-300 bg-primary-50 dark:border-primary-500/40 dark:bg-primary-500/10' => $shownStep === $number,
                'border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900' => $shownStep !== $number,
            ])>
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Step {{ $number }}</p>
                <p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</p>
            </div>
        @endforeach
    </div>

    @if (($canRemoveUploads ?? false) && ($recentImports ?? []) !== [])
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">Uploaded Excel files</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Super Admin can remove the leads from a wrong file when nobody has called them yet.</p>
            <ul class="mt-4 divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($recentImports as $file)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $file->source_name ?: $file->original_filename }}</p>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                {{ $file->original_filename }}
                                · {{ $file->created_at?->format('d M Y, h:i A') }}
                                · {{ number_format($file->created_count) }} new leads
                            </p>
                        </div>
                        @if ((int) ($file->linked_leads ?? 0) > 0)
                            <button
                                type="button"
                                wire:click="removeUncalledFromImport({{ (int) $file->id }})"
                                wire:confirm="Remove every lead from this file that has not been called. Leads that already have a call stay."
                                class="rounded-lg px-3 py-2 text-sm font-semibold text-danger-700 ring-1 ring-danger-200 hover:bg-danger-50 dark:text-danger-300 dark:ring-danger-500/30 dark:hover:bg-danger-500/10"
                            >
                                Remove uncalled leads
                            </button>
                        @else
                            <p class="max-w-xs text-xs text-gray-500 dark:text-gray-400">This file is not linked to each lead. Use Remove uncalled Excel leads on All leads.</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (filled($importError ?? null))
        <div class="rounded-xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-800 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-200">
            {{ $importError }}
        </div>
    @endif

    @if (($step ?? 1) === 1)
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Upload the marketing Excel</h2>
            <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
                One file can hold many schools. Put the school in its own column and the class in its own column.
                Address, city, and other known columns are saved on the lead. A leftover useful column is kept as extra detail.
                The people are saved as leads. They do not appear in All Students.
            </p>

            <div class="mt-5">
                <label class="text-sm font-semibold text-gray-950 dark:text-white" for="lead-excel-source-name">Excel source name</label>
                <input
                    id="lead-excel-source-name"
                    type="text"
                    wire:model="sourceName"
                    maxlength="120"
                    placeholder="Example: Agra School List December"
                    class="mt-2 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-950 dark:text-white"
                />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">This name is saved on every lead from this file. Later you can filter All leads by this source.</p>
            </div>

            <div class="mt-5 rounded-xl border border-dashed border-gray-300 bg-gray-50 p-4 dark:border-white/15 dark:bg-white/5">
                <input
                    type="file"
                    wire:model="uploadFile"
                    accept=".xlsx,.xls,.csv,.txt"
                    class="block w-full text-sm text-gray-700 file:mr-4 file:rounded-lg file:border-0 file:bg-primary-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-primary-500 dark:text-gray-200"
                />
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Excel or CSV, up to 20 MB. About 10,000 rows in one file.</p>
                <div wire:loading wire:target="uploadFile" class="mt-2 text-sm text-primary-700 dark:text-primary-300">Reading the file…</div>
            </div>

            <div class="mt-5 flex justify-end">
                <button
                    type="button"
                    wire:click="parseFile"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-500 disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="parseFile">Read columns</span>
                    <span wire:loading wire:target="parseFile">Reading…</span>
                </button>
            </div>
        </div>
    @endif

    @if (($step ?? 1) === 2)
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $originalFilename }}</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ number_format($rowCount) }} rows. Check the columns, then save.</p>
                    <div class="mt-3">
                        <label class="text-sm font-semibold text-gray-950 dark:text-white" for="lead-excel-source-name-check">Excel source name</label>
                        <input
                            id="lead-excel-source-name-check"
                            type="text"
                            wire:model="sourceName"
                            maxlength="120"
                            class="mt-2 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-950 dark:text-white"
                        />
                    </div>
                </div>
                <button type="button" wire:click="startOver" class="text-sm font-medium text-gray-600 underline dark:text-gray-300">Choose another file</button>
            </div>

            @if ($hitRowLimit)
                <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                    This file is larger than {{ number_format(\App\Services\LeadBulkImportService::MAX_ROWS) }} student rows. The first {{ number_format(\App\Services\LeadBulkImportService::MAX_ROWS) }} are ready here. Put the rest in a second file. The same school name still joins the same filter.
                </p>
            @endif

            <div class="mt-4 flex flex-wrap gap-2">
                <span @class([
                    'rounded-full px-3 py-1 text-xs font-semibold',
                    'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-300' => $schoolMapped,
                    'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-200' => ! $schoolMapped,
                ])>{{ $schoolMapped ? 'School column found' : 'No school column — leads are saved without a school' }}</span>
                <span @class([
                    'rounded-full px-3 py-1 text-xs font-semibold',
                    'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-300' => $classMapped,
                    'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-200' => ! $classMapped,
                ])>{{ $classMapped ? 'Class column found' : 'Class column not found — optional' }}</span>
                <span @class([
                    'rounded-full px-3 py-1 text-xs font-semibold',
                    'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-300' => $addressMapped ?? false,
                    'bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-200' => ! ($addressMapped ?? false),
                ])>{{ ($addressMapped ?? false) ? 'Address column found' : 'Address column not found — optional' }}</span>
                @if ($extraMapped ?? false)
                    <span class="rounded-full bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">Extra detail columns will be kept</span>
                @endif
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-white/10">
                            <th class="px-3 py-2 font-medium text-gray-500">Excel column</th>
                            <th class="px-3 py-2 font-medium text-gray-500">Example</th>
                            <th class="px-3 py-2 font-medium text-gray-500">Save as</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fileHeaders as $index => $header)
                            <tr @class([
                                'border-b border-gray-100 dark:border-white/5',
                                'bg-amber-50/70 dark:bg-amber-500/5' => ($columnMapping[$index] ?? '') === 'skip',
                            ])>
                                <td class="px-3 py-3 font-medium text-gray-950 dark:text-white">{{ $header ?: 'Column '.($index + 1) }}</td>
                                <td class="px-3 py-3 text-gray-600 dark:text-gray-300">{{ $sampleRows[0][$index] ?? '—' }}</td>
                                <td class="px-3 py-3">
                                    <select
                                        wire:model="columnMapping.{{ $index }}"
                                        class="w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-950 dark:text-white"
                                    >
                                        @foreach ($fieldLabels as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($sampleRows !== [])
                <h3 class="mt-6 text-sm font-semibold text-gray-950 dark:text-white">First rows</h3>
                <div class="mt-2 overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach ($fileHeaders as $header)
                                    <th class="px-3 py-2 font-medium text-gray-500">{{ $header ?: '—' }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sampleRows as $sample)
                                <tr class="border-t border-gray-100 dark:border-white/5">
                                    @foreach ($fileHeaders as $index => $header)
                                        <td class="px-3 py-2 text-gray-700 dark:text-gray-200">{{ $sample[$index] ?? '' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="mt-6 flex justify-end">
                <button
                    type="button"
                    wire:click="startImport"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-500 disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="startImport">Save as leads</span>
                    <span wire:loading wire:target="startImport">Starting…</span>
                </button>
            </div>
        </div>
    @endif

    @if (($isImporting ?? false) && ($step ?? 1) === 3)
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Saving leads</h2>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                {{ number_format($import?->processed_rows ?? 0) }} of {{ number_format($import?->total_rows ?? $rowCount) }} rows
            </p>
            <div class="mt-4 h-2.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                <div class="h-full rounded-full bg-primary-600 transition-all" style="width: {{ max(4, $progress ?? 0) }}%"></div>
            </div>
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">A large file moves in big steps. Keep this tab open.</p>
        </div>
    @endif

    @if (($step ?? 1) === 4 && $import)
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Upload finished</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $import->original_filename }}</p>

            <div class="mt-5 grid gap-3 sm:grid-cols-4">
                <div class="rounded-xl bg-primary-50 px-4 py-3 dark:bg-primary-500/10">
                    <p class="text-2xl font-semibold text-primary-700 dark:text-primary-300">{{ number_format($import->created_count) }}</p>
                    <p class="text-xs text-primary-800 dark:text-primary-200">New leads</p>
                </div>
                <div class="rounded-xl bg-gray-50 px-4 py-3 dark:bg-white/5">
                    <p class="text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format($import->skipped_existing_lead) }}</p>
                    <p class="text-xs text-gray-600 dark:text-gray-300">Already a lead</p>
                </div>
                <div class="rounded-xl bg-gray-50 px-4 py-3 dark:bg-white/5">
                    <p class="text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format($import->skipped_enrolled) }}</p>
                    <p class="text-xs text-gray-600 dark:text-gray-300">Already a student</p>
                </div>
                <div class="rounded-xl bg-gray-50 px-4 py-3 dark:bg-white/5">
                    <p class="text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format($import->skipped_invalid) }}</p>
                    <p class="text-xs text-gray-600 dark:text-gray-300">Could not read</p>
                </div>
            </div>

            <div class="mt-6" x-data="{ q: '' }">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Schools in this file</h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ count($import->school_counts ?? []) }} schools. The same spelling is one school. Open a lead and press Edit to correct a name.</p>
                    </div>
                    <input
                        x-model="q"
                        type="search"
                        placeholder="Find a school"
                        class="w-full rounded-lg border-gray-300 text-sm sm:w-64 dark:border-white/10 dark:bg-gray-950 dark:text-white"
                    />
                </div>
                <ul class="mt-3 max-h-80 divide-y divide-gray-100 overflow-y-auto rounded-xl border border-gray-200 dark:divide-white/5 dark:border-white/10">
                    @forelse (collect($import->school_counts ?? [])->sortDesc() as $school => $count)
                        <li
                            data-school="{{ mb_strtolower((string) $school) }}"
                            x-show="q === '' || $el.dataset.school.includes(q.toLowerCase())"
                            class="flex items-center justify-between gap-3 px-3 py-2 text-sm"
                        >
                            <span class="text-gray-800 dark:text-gray-100">{{ $school }}</span>
                            <span class="shrink-0 font-semibold text-gray-950 dark:text-white">{{ number_format($count) }}</span>
                        </li>
                    @empty
                        <li class="px-3 py-2 text-sm text-gray-500">No new school rows.</li>
                    @endforelse
                </ul>
            </div>

            <div class="mt-6">
                <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Classes</h3>
                @if (($import->class_counts ?? []) === [])
                    <p class="mt-2 rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-600 dark:border-white/10 dark:text-gray-300">This Excel had no Class column, so class was left empty.</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100 rounded-xl border border-gray-200 dark:divide-white/5 dark:border-white/10">
                        @foreach (collect($import->class_counts ?? [])->sortBy(fn ($count, $name): string => ctype_digit((string) $name) ? str_pad((string) $name, 2, '0', STR_PAD_LEFT) : (string) $name) as $className => $count)
                            <li class="flex items-center justify-between px-3 py-2 text-sm">
                                <span class="text-gray-800 dark:text-gray-100">Class {{ $className }}</span>
                                <span class="font-semibold text-gray-950 dark:text-white">{{ number_format($count) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            @php
                $skippedSamples = $import->skipped_samples ?? [];
                $duplicateSamples = array_values(array_filter(
                    $skippedSamples,
                    fn (array $sample): bool => ($sample['kind'] ?? '') === 'duplicate',
                ));
                $invalidSamples = array_values(array_filter(
                    $skippedSamples,
                    fn (array $sample): bool => ($sample['kind'] ?? 'invalid') !== 'duplicate',
                ));
                $duplicateTotal = (int) $import->skipped_existing_lead + (int) $import->skipped_enrolled;
            @endphp

            @if ($duplicateSamples !== [])
                <h3 class="mt-6 text-sm font-semibold text-gray-950 dark:text-white">Duplicate numbers</h3>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ number_format($duplicateTotal) }} skipped.
                    @if ($duplicateTotal > count($duplicateSamples))
                        Showing the first {{ number_format(count($duplicateSamples)) }}.
                    @endif
                    The first row for a number is kept. A later row with that same number is not saved again.
                </p>
                <ul class="mt-2 max-h-80 space-y-1 overflow-y-auto text-sm text-gray-600 dark:text-gray-300">
                    @foreach ($duplicateSamples as $sample)
                        <li>
                            {{ $sample['mobile'] ?? 'Unknown number' }}
                            — {{ $sample['reason'] ?? 'Duplicate number' }}
                            @if (filled($sample['name'] ?? null))
                                ({{ $sample['name'] }})
                            @endif
                            · row {{ $sample['row'] ?? '?' }}
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($invalidSamples !== [])
                <h3 class="mt-6 text-sm font-semibold text-gray-950 dark:text-white">Rows that were not saved</h3>
                <ul class="mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300">
                    @foreach ($invalidSamples as $sample)
                        <li>Row {{ $sample['row'] ?? '?' }}{{ filled($sample['name'] ?? null) ? ' ('.$sample['name'].')' : '' }}: {{ $sample['reason'] ?? 'Skipped' }}</li>
                    @endforeach
                </ul>
            @endif

            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ $leadsUrl }}" class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-500">Open All leads</a>
                @if ($canRemoveUploads ?? false)
                    <button
                        type="button"
                        wire:click="removeUncalledFromImport({{ (int) $import->id }})"
                        wire:confirm="Remove every lead from this file that has not been called. Leads that already have a call stay."
                        class="inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-semibold text-danger-700 ring-1 ring-danger-200 hover:bg-danger-50 dark:text-danger-300 dark:ring-danger-500/30"
                    >
                        Remove uncalled leads from this file
                    </button>
                @endif
                <button type="button" wire:click="startOver" class="inline-flex items-center rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-semibold text-gray-800 dark:border-white/15 dark:text-white">Upload another file</button>
            </div>
        </div>
    @endif
</div>

@php
    $classesWithHomework = collect($classes ?? [])->filter(fn (array $c): bool => ($c['lines'] ?? []) !== [])->values();
    $classesWithoutHomework = collect($classes ?? [])->filter(fn (array $c): bool => ($c['lines'] ?? []) === [])->values();
@endphp

<div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-slate-900">
    <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 px-4 py-4 sm:px-5 dark:border-white/10">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-amber-400 dark:bg-amber-500/15 dark:text-amber-300">
                <x-filament::icon icon="heroicon-o-clipboard-document-check" class="h-4 w-4" />
            </span>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-sm font-extrabold uppercase tracking-[0.08em] text-slate-900 dark:text-white">Every class</p>
                    @if ($classes !== [])
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold tabular-nums text-emerald-700 ring-1 ring-emerald-500/20 dark:bg-emerald-500/15 dark:text-emerald-300">
                            {{ $classesWithHomework->count() }} with homework
                        </span>
                        @if ($classesWithoutHomework->isNotEmpty())
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                {{ $classesWithoutHomework->count() }} none
                            </span>
                        @endif
                    @endif
                </div>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Every class for {{ $dateLabel }}.</p>
                @if ($isToday)
                    <p class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 ring-1 ring-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                        Today's homework can be ticked from tomorrow. Counts stay closed today.
                    </p>
                @endif
            </div>
        </div>
        <label class="block w-full text-xs font-bold uppercase tracking-wider text-slate-500 sm:w-auto dark:text-slate-400">
            Homework day
            <select
                wire:model.live="reportDate"
                class="mt-1 block w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold normal-case tracking-normal text-slate-900 focus:border-amber-500 focus:bg-white focus:ring-2 focus:ring-amber-500/20 sm:min-w-44 dark:border-white/15 dark:bg-slate-950 dark:text-white"
            >
                @forelse ($dates ?? [] as $homeworkDay)
                    <option value="{{ $homeworkDay['value'] }}">{{ $homeworkDay['label'] }}</option>
                @empty
                    <option value="{{ $reportDate ?? '' }}">No homework saved yet</option>
                @endforelse
            </select>
        </label>
    </div>

    @if ($classes === [])
        <p class="px-5 py-8 text-center text-sm text-slate-500 dark:text-slate-400">No active classes.</p>
    @else
        <div class="space-y-4 p-4 sm:p-5">
            @if ($classesWithHomework->isNotEmpty())
                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($classesWithHomework as $class)
                        <section
                            wire:key="hw-check-class-{{ $class['batch_id'] }}"
                            class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white dark:border-white/10 dark:bg-white/[0.02]"
                        >
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 bg-slate-50/90 px-3.5 py-2 dark:border-white/10 dark:bg-white/[0.04]">
                                <p class="truncate text-xs font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-200">{{ $class['label'] }}</p>
                                <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800 dark:bg-amber-500/20 dark:text-amber-300">
                                    {{ count($class['lines']) }} {{ str('subject')->plural(count($class['lines'])) }}
                                </span>
                            </div>
                            <ul class="divide-y divide-slate-100 dark:divide-white/10">
                                @foreach ($class['lines'] as $line)
                                    <li wire:key="hw-check-line-{{ $line['assignment_id'] }}">
                                        @if ($line['counts_open'] && filled($line['check_url']))
                                            <a href="{{ $line['check_url'] }}" class="block px-3.5 py-2.5 transition hover:bg-amber-50/40 dark:hover:bg-white/5" wire:navigate>
                                                @include('filament.pages.partials.homework-check-class-line', ['line' => $line, 'linked' => true])
                                            </a>
                                        @else
                                            <div class="px-3.5 py-2.5">
                                                @include('filament.pages.partials.homework-check-class-line', ['line' => $line, 'linked' => false])
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>
            @endif

            @if ($classesWithoutHomework->isNotEmpty())
                <div>
                    @if ($classesWithHomework->isNotEmpty())
                        <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">No homework assigned</p>
                    @endif
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($classesWithoutHomework as $class)
                            <section
                                wire:key="hw-check-class-{{ $class['batch_id'] }}"
                                class="flex items-center justify-between gap-2 rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2 dark:border-white/10 dark:bg-white/[0.03]"
                            >
                                <p class="min-w-0 truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $class['label'] }}</p>
                                <span class="shrink-0 rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-slate-400 ring-1 ring-slate-200/80 dark:bg-white/5 dark:text-slate-500 dark:ring-white/10">No homework</span>
                            </section>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif
</div>

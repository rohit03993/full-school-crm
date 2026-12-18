{{--
  Shared module hub layout.
  Expected: $heading, $intro, $cards (list of title/description/url/badge?/tone?), $footer?
--}}
<div class="space-y-5">
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#0f172a] via-[#162544] to-[#0f172a] p-5 text-white shadow-md ring-1 ring-slate-800 sm:rounded-3xl sm:p-6">
        <div class="pointer-events-none absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-amber-400 via-amber-500 to-orange-400"></div>
        <div class="pointer-events-none absolute -end-12 -top-16 h-48 w-48 rounded-full bg-amber-400/15 blur-3xl"></div>
        <div class="relative flex flex-col gap-1">
            <h2 class="text-lg font-extrabold tracking-tight text-white sm:text-xl">{{ $heading }}</h2>
            <p class="max-w-2xl text-sm text-slate-300">{{ $intro }}</p>
        </div>
    </div>

    <div class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as $card)
            <a
                href="{{ $card['url'] }}"
                wire:navigate
                @class([
                    'group relative flex flex-col justify-between overflow-hidden rounded-2xl border p-5 shadow-2xs transition duration-150 touch-manipulation hover:-translate-y-0.5 hover:shadow-md active:scale-[0.99]',
                    'border-amber-300/80 bg-gradient-to-br from-amber-50/90 to-white hover:border-amber-400 dark:border-amber-500/30 dark:from-amber-500/10 dark:to-slate-900' => ($card['tone'] ?? null) === 'primary',
                    'border-slate-200/80 bg-white hover:border-amber-400/60 dark:border-white/10 dark:bg-slate-900 dark:hover:border-amber-400/40' => ($card['tone'] ?? null) !== 'primary',
                ])
            >
                <span @class([
                    'pointer-events-none absolute inset-x-5 top-0 h-[2.5px] rounded-b-full',
                    'bg-amber-500' => ($card['tone'] ?? null) === 'primary',
                    'bg-slate-200 transition group-hover:bg-amber-400 dark:bg-white/10' => ($card['tone'] ?? null) !== 'primary',
                ])></span>
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        @if (! empty($card['badge']))
                            <span @class([
                                'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                'bg-slate-900 text-amber-300 dark:bg-amber-400 dark:text-slate-950' => ($card['tone'] ?? null) === 'primary',
                                'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300' => ($card['tone'] ?? null) !== 'primary',
                            ])>{{ $card['badge'] }}</span>
                        @endif
                        <h3 @class([
                            'text-base font-bold text-slate-950 dark:text-white',
                            'mt-2.5' => ! empty($card['badge']),
                        ])>{{ $card['title'] }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ $card['description'] }}</p>
                    </div>
                    <span @class([
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-xl transition duration-150 group-hover:translate-x-0.5',
                        'bg-amber-500/15 text-amber-700 dark:text-amber-300' => ($card['tone'] ?? null) === 'primary',
                        'bg-slate-100 text-slate-500 group-hover:bg-amber-100 group-hover:text-amber-700 dark:bg-white/10 dark:text-slate-300' => ($card['tone'] ?? null) !== 'primary',
                    ])>
                        <x-filament::icon icon="heroicon-m-arrow-right" class="h-4 w-4" />
                    </span>
                </div>
            </a>
        @endforeach
    </div>

    @if (! empty($footer))
        <div class="rounded-2xl border border-slate-200/80 bg-white/80 px-4 py-3 text-sm text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
            {!! $footer !!}
        </div>
    @endif
</div>

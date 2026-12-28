@php
    $tabs = \App\Support\CrmMobileBottomNav::tabs(auth()->user(), trim(request()->path(), '/'));
    $showAskCrm = \App\Livewire\AskCrmChatWidget::canView();

    // Six slots leave ~56px each on a small phone, so labels drop a point to avoid truncating
    $labelSize = (count($tabs) + ($showAskCrm ? 1 : 0)) > 5 ? 'text-[10px]' : 'text-[11px]';
@endphp

@if ($tabs !== [])
    <div class="fi-mobile-bottom-nav lg:hidden">
        {{-- In-flow spacer. Height is set in theme.css so it includes the Android/iPhone home-gesture strip. --}}
        <div class="fi-mobile-bottom-nav__spacer" aria-hidden="true"></div>

        <nav
            class="fi-mobile-bottom-nav__bar fixed inset-x-0 bottom-0 z-30 border-t border-slate-200/80 bg-white/95 shadow-[0_-6px_24px_rgba(15,23,42,0.08)] backdrop-blur-md dark:border-white/10 dark:bg-slate-950/95"
            aria-label="Quick navigation"
        >
            <div class="fi-mobile-bottom-nav__row flex w-full items-stretch justify-around gap-0.5 px-1.5 pt-1">
                @foreach ($tabs as $tab)
                    <a
                        href="{{ $tab['url'] }}"
                        wire:navigate
                        @class([
                            'relative flex min-h-[3.25rem] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-xl px-0.5 transition duration-150 touch-manipulation active:scale-95',
                            'text-amber-700 dark:text-amber-400' => $tab['active'],
                            'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200' => ! $tab['active'],
                        ])
                        @if ($tab['active']) aria-current="page" @endif
                    >
                        <span @class([
                            'relative flex items-center justify-center rounded-full px-3 py-1 transition duration-150',
                            'bg-amber-500/15 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300' => $tab['active'],
                        ])>
                            <x-filament::icon :icon="$tab['icon']" class="h-5 w-5" />
                            @if (($tab['badge'] ?? null) > 0)
                                <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[9px] font-bold text-white ring-2 ring-white dark:ring-slate-950">
                                    {{ $tab['badge'] > 9 ? '9+' : $tab['badge'] }}
                                </span>
                            @endif
                        </span>
                        <span class="flex w-full items-center justify-center truncate text-center leading-tight {{ $labelSize }} {{ $tab['active'] ? 'font-bold' : 'font-medium' }}">{{ $tab['label'] }}</span>
                    </a>
                @endforeach

                @if ($showAskCrm)
                    {{-- Toggles the TaskBook AI widget rendered at the end of the body --}}
                    <button
                        type="button"
                        onclick="window.dispatchEvent(new CustomEvent('taskbook-ai-toggle'))"
                        class="relative flex min-h-[3.25rem] min-w-0 flex-1 touch-manipulation flex-col items-center justify-center gap-0.5 rounded-xl px-0.5 text-amber-700 transition active:scale-95 dark:text-amber-400"
                    >
                        <span class="flex items-center justify-center rounded-full bg-amber-500/15 px-3 py-1">
                            <x-filament::icon icon="heroicon-o-sparkles" class="h-5 w-5" />
                        </span>
                        <span class="w-full truncate text-center font-semibold leading-tight {{ $labelSize }}">TaskBook AI</span>
                    </button>
                @endif
            </div>
        </nav>
    </div>
@endif

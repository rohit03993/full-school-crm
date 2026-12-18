@php
    $back = \App\Support\CrmBackLink::forScopes($scopes ?? []);

    $plain = static function (mixed $value): ?string {
        if ($value instanceof \Illuminate\Contracts\Support\Htmlable) {
            $value = $value->toHtml();
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $text = trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $text !== '' ? $text : null;
    };

    $pageTitle = null;
    $pageHint = null;

    try {
        $livewire = \Livewire\Livewire::current();
    } catch (\Throwable) {
        $livewire = null;
    }

    $skipCompactTitle = $livewire instanceof \App\Filament\Pages\StudentProfilePage;
    $skipPageBack = $livewire instanceof \App\Filament\Pages\WhatsAppInboxPage;

    if ($livewire && ! $skipCompactTitle) {
        try {
            if (method_exists($livewire, 'getHeading')) {
                $pageTitle = $plain($livewire->getHeading());
            }

            if (! filled($pageTitle) && method_exists($livewire, 'getTitle')) {
                $pageTitle = $plain($livewire->getTitle());
            }

            if (method_exists($livewire, 'getSubheading')) {
                $pageHint = $plain($livewire->getSubheading());
            }
        } catch (\Throwable) {
            $pageTitle = null;
            $pageHint = null;
        }
    }
@endphp

@if ($back && ! ($skipPageBack ?? false))
    <div @class(['fi-crm-back', 'fi-crm-back--with-title' => filled($pageTitle)])>
        <div class="fi-crm-back__row">
            <div class="flex min-w-0 flex-1 items-center gap-2.5 sm:gap-3">
                <a
                    href="{{ $back['url'] }}"
                    wire:navigate
                    class="fi-crm-back__link"
                    x-data="{ cameFromCrm: false }"
                    x-init="
                        cameFromCrm = sessionStorage.getItem('crmVisitedPage') === '1';
                        sessionStorage.setItem('crmVisitedPage', '1');
                    "
                    x-on:click="
                        if (cameFromCrm && window.history.length > 1) {
                            $event.preventDefault();
                            window.history.back();
                        }
                    "
                >
                    <span class="fi-crm-back__icon" aria-hidden="true">
                        <x-filament::icon icon="heroicon-m-arrow-left" class="h-3.5 w-3.5" />
                    </span>

                    <span class="fi-crm-back__text">
                        Back
                        <span class="fi-crm-back__target">to {{ $back['label'] }}</span>
                    </span>
                </a>

                @if (filled($pageTitle))
                    <span class="hidden h-5 w-px shrink-0 bg-slate-200 dark:bg-white/15 sm:inline-block" aria-hidden="true"></span>
                    <h1 class="fi-crm-back__title">{{ $pageTitle }}</h1>
                @endif
            </div>

            @if (filled($pageHint))
                <div
                    x-data="{ open: false }"
                    x-on:keydown.escape.window="open = false"
                    x-on:click.outside="open = false"
                    class="relative shrink-0"
                >
                    <button
                        type="button"
                        x-on:click="open = ! open"
                        :aria-expanded="open.toString()"
                        aria-label="Page information"
                        class="inline-flex min-h-8 touch-manipulation items-center gap-1.5 rounded-full border border-slate-200/90 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 shadow-2xs transition hover:border-amber-400/60 hover:bg-amber-50/40 hover:text-slate-900 dark:border-white/10 dark:bg-white/[0.05] dark:text-slate-300 dark:hover:bg-white/10"
                    >
                        <x-filament::icon icon="heroicon-m-information-circle" class="h-4 w-4 text-amber-600 dark:text-amber-400" />
                        <span class="hidden sm:inline">Info</span>
                    </button>

                    <div
                        x-show="open"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                        role="tooltip"
                        class="absolute end-0 top-[calc(100%+0.45rem)] z-[85] w-80 max-w-[calc(100vw-1.5rem)] rounded-2xl border border-slate-200/90 bg-white p-3.5 text-left shadow-xl shadow-slate-900/10 dark:border-white/10 dark:bg-slate-900"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">About this page</p>
                            <button type="button" x-on:click="open = false" class="rounded-md p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/10" aria-label="Close">
                                <x-filament::icon icon="heroicon-m-x-mark" class="h-3.5 w-3.5" />
                            </button>
                        </div>
                        <p class="fi-crm-back__hint mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">{{ $pageHint }}</p>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endif

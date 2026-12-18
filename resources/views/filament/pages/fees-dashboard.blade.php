<x-filament-panels::page>
    <div class="space-y-4">
        <div class="inline-flex flex-wrap gap-1 rounded-2xl border border-slate-200 bg-slate-100/90 p-1.5 dark:border-white/10 dark:bg-slate-900/80">
            <button
                type="button"
                wire:click="setActiveTab('overview')"
                @class([
                    'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition sm:text-sm',
                    'bg-slate-900 text-white shadow-xs dark:bg-amber-400 dark:text-slate-950' => $activeTab === 'overview',
                    'text-slate-600 hover:bg-white/80 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white' => $activeTab !== 'overview',
                ])
            >
                Overview
            </button>
            <button
                type="button"
                wire:click="setActiveTab('ledger')"
                @class([
                    'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition sm:text-sm',
                    'bg-slate-900 text-white shadow-xs dark:bg-amber-400 dark:text-slate-950' => $activeTab === 'ledger',
                    'text-slate-600 hover:bg-white/80 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-white/10 dark:hover:text-white' => $activeTab !== 'ledger',
                ])
            >
                Fee ledger
            </button>
        </div>

        @if ($activeTab === 'overview')
            @include('filament.pages.partials.fees-overview-tab')
        @else
            @include('filament.pages.partials.fees-ledger-tab')
        @endif
    </div>
</x-filament-panels::page>

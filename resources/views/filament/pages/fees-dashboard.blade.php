<x-filament-panels::page>
    <div class="space-y-4">
        <div class="inline-flex flex-wrap gap-1 rounded-2xl border border-slate-200 bg-slate-100/90 p-1.5 dark:border-white/10 dark:bg-slate-900/80">
            <button
                type="button"
                wire:click="setActiveTab('overview')"
                @class([
                    'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition sm:text-sm',
                    'bg-gradient-to-br from-amber-500 to-amber-600 text-white shadow-xs' => $activeTab === 'overview',
                    'text-slate-600 hover:bg-white/80 hover:text-slate-950' => $activeTab !== 'overview',
                ])
            >
                Overview
            </button>
            <button
                type="button"
                wire:click="setActiveTab('ledger')"
                @class([
                    'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition sm:text-sm',
                    'bg-gradient-to-br from-amber-500 to-amber-600 text-white shadow-xs' => $activeTab === 'ledger',
                    'text-slate-600 hover:bg-white/80 hover:text-slate-950' => $activeTab !== 'ledger',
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

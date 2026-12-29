@php
    use App\Enums\LicenseFeature;
    use App\Filament\Pages\AttendancePage;
    use App\Filament\Pages\CallQueuePage;
    use App\Filament\Pages\FeesDashboardPage;
    use App\Filament\Pages\MyLeadsPage;
    use App\Filament\Pages\StudentFollowUpsPage;
    use App\Filament\Pages\StudentSearchPage;
    use App\Filament\Pages\SubmitHomeworkPage;
    use App\Filament\Pages\WhatsAppInboxPage;
    use App\Filament\Resources\Admissions\AdmissionResource;
    use App\Support\FeatureGate;

    $quickItems = [];

    if (auth()->check()) {
        if (StudentSearchPage::canAccess()) {
            $quickItems[] = [
                'label' => 'Find student',
                'hint' => 'Search by name, roll, or mobile',
                'url' => StudentSearchPage::getUrl(),
                'icon' => 'heroicon-o-magnifying-glass',
                'tone' => 'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-200',
            ];
        }

        if (CallQueuePage::canAccess()) {
            $quickItems[] = [
                'label' => 'Call queue',
                'hint' => 'Start calling due leads',
                'url' => CallQueuePage::getUrl(),
                'icon' => 'heroicon-o-phone',
                'tone' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
            ];
        } elseif (MyLeadsPage::canAccess()) {
            $quickItems[] = [
                'label' => 'My leads',
                'hint' => 'Assigned enquiries & follow-ups',
                'url' => MyLeadsPage::getUrl(),
                'icon' => 'heroicon-o-user-group',
                'tone' => 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            ];
        }

        if (AdmissionResource::canAccess()) {
            $quickItems[] = [
                'label' => 'Admissions',
                'hint' => 'Review & approve admissions',
                'url' => AdmissionResource::getUrl('index'),
                'icon' => 'heroicon-o-clipboard-document-check',
                'tone' => 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            ];
        }

        if (AttendancePage::canAccess()) {
            $quickItems[] = [
                'label' => 'Mark attendance',
                'hint' => 'Class register & live punches',
                'url' => AttendancePage::getUrl(),
                'icon' => 'heroicon-o-calendar-days',
                'tone' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
            ];
        }

        if (FeesDashboardPage::canAccess()) {
            $quickItems[] = [
                'label' => 'Fees dashboard',
                'hint' => 'Collections, dues & ledger',
                'url' => FeesDashboardPage::getUrl(),
                'icon' => 'heroicon-o-banknotes',
                'tone' => 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            ];
        }

        if (StudentFollowUpsPage::canAccess()) {
            $studentDue = \App\Support\CrmNavBadges::studentFollowUpsDue(auth()->user());
            $quickItems[] = [
                'label' => 'Student follow-ups',
                'hint' => $studentDue > 0 ? "{$studentDue} enrolled callback(s) due" : 'Enrolled student callbacks',
                'url' => StudentFollowUpsPage::getUrl(),
                'icon' => 'heroicon-o-phone-arrow-up-right',
                'tone' => 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            ];
        }

        if (WhatsAppInboxPage::canAccess()) {
            $quickItems[] = [
                'label' => 'WhatsApp inbox',
                'hint' => 'Reply to parents & leads',
                'url' => WhatsAppInboxPage::getUrl(),
                'icon' => 'heroicon-o-chat-bubble-left-right',
                'tone' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
            ];
        }

        if (SubmitHomeworkPage::canAccess()) {
            $quickItems[] = [
                'label' => 'Give homework',
                'hint' => 'Post today’s class assignment',
                'url' => SubmitHomeworkPage::getUrl(),
                'icon' => 'heroicon-o-pencil-square',
                'tone' => 'bg-violet-500/15 text-violet-700 dark:text-violet-300',
            ];
        }
    }
@endphp

@if ($quickItems !== [])
    <div
        x-data="{ open: false }"
        x-on:keydown.escape.window="open = false"
        x-on:click.outside="open = false"
        class="crm-quick-actions relative"
    >
        <button
            type="button"
            x-on:click="open = ! open"
            :aria-expanded="open.toString()"
            aria-haspopup="menu"
            aria-label="Quick actions"
            class="crm-quick-actions__trigger inline-flex min-h-9 touch-manipulation items-center gap-1.5 rounded-xl bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-slate-800 active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-1 dark:bg-primary-500 dark:text-slate-950 dark:hover:bg-primary-400 sm:px-3"
        >
            <x-filament::icon icon="heroicon-m-plus" class="h-4 w-4 shrink-0" />
            <span class="hidden sm:inline">Quick</span>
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
            role="menu"
            class="crm-quick-actions__panel absolute end-0 top-[calc(100%+0.5rem)] z-[85] w-64 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-xl shadow-slate-900/10 dark:border-white/10 dark:bg-slate-900"
        >
            <div class="flex items-center justify-between px-2.5 py-1.5">
                <span class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Quick actions</span>
                <kbd class="hidden rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-slate-500 dark:bg-white/10 dark:text-slate-400 sm:inline">Ctrl K search</kbd>
            </div>
            <div class="mt-0.5 space-y-0.5">
                @foreach ($quickItems as $item)
                    <a
                        href="{{ $item['url'] }}"
                        wire:navigate
                        x-on:click="open = false"
                        role="menuitem"
                        class="flex touch-manipulation items-center gap-2.5 rounded-xl px-2.5 py-2 transition hover:bg-slate-50 active:scale-[0.99] dark:hover:bg-white/[0.06]"
                    >
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg {{ $item['tone'] }}">
                            <x-filament::icon :icon="$item['icon']" class="h-4 w-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-xs font-semibold text-slate-900 dark:text-white">{{ $item['label'] }}</span>
                            <span class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ $item['hint'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif

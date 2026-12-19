<div class="mx-auto max-w-5xl space-y-6 pb-24 lg:pb-8">
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">New from Central Team</p>
            <p class="mt-2 text-2xl font-bold text-gray-950 dark:text-white">{{ number_format($fromLeadSquaredCount) }}</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Active leads created from Central Team (unassigned by default)</p>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">In Both CRM &amp; Central Team</p>
            <p class="mt-2 text-2xl font-bold text-primary-600 dark:text-primary-400">{{ number_format($overlapCount) }}</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Existing CRM leads noted as also synced with Central Team</p>
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Last Sync</p>
            <p class="mt-2 text-lg font-bold text-gray-950 dark:text-white">
                {{ $lastSyncAt ? $lastSyncAt->diffForHumans() : 'Never yet' }}
            </p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {{ $lastSyncAt ? $lastSyncAt->format('d M Y, h:i A') : 'Connect the Chrome extension below to start syncing' }}
            </p>
        </div>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-2.5">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Chrome Extension Connection</h2>
                    @if ($enabled && $hasKey)
                        <span class="inline-flex items-center rounded-full bg-success-50 px-2.5 py-0.5 text-xs font-semibold text-success-700 ring-1 ring-success-600/20 dark:bg-success-500/10 dark:text-success-300">
                            Active
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-white/10 dark:text-gray-300">
                            Paused
                        </span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                    Sync leads directly from any open LeadSquared Chrome tab (Manage Contacts, Smart Views, Lists, Reports, or Contact Details) tagged as <strong>Central Team</strong>. No LeadSquared password is stored in this CRM.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if (($duplicateCount ?? 0) > 0)
                    <button
                        type="button"
                        wire:click="mergeDuplicates"
                        wire:confirm="Safely merge {{ $duplicateCount }} duplicate Central Team lead(s) sharing the same mobile number? All captured details and calls are preserved."
                        class="inline-flex items-center rounded-lg bg-warning-50 px-3.5 py-2 text-sm font-semibold text-warning-800 ring-1 ring-warning-300 hover:bg-warning-100"
                    >
                        Merge {{ $duplicateCount }} duplicate(s)
                    </button>
                @endif
                <a
                    href="{{ $allLeadsUrl }}"
                    class="inline-flex items-center rounded-lg px-3.5 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 dark:text-gray-200 dark:ring-white/15 dark:hover:bg-white/5"
                >
                    Open All leads
                </a>
                <button
                    type="button"
                    wire:click="toggleEnabled"
                    class="inline-flex items-center rounded-lg px-3.5 py-2 text-sm font-semibold ring-1 {{ $enabled ? 'text-warning-700 ring-warning-300 hover:bg-warning-50 dark:text-warning-300 dark:ring-warning-500/30' : 'bg-primary-600 text-white ring-primary-600 hover:bg-primary-500' }}"
                >
                    {{ $enabled ? 'Pause sync' : 'Enable sync' }}
                </button>
            </div>
        </div>

        <div class="mt-5 grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">1. CRM URL</p>
                <div class="mt-2 flex items-center justify-between gap-2">
                    <code class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $crmBaseUrl }}</code>
                    <button
                        type="button"
                        x-data="{ copied: false }"
                        x-on:click="navigator.clipboard.writeText(@js($crmBaseUrl)); copied = true; setTimeout(() => copied = false, 2000)"
                        class="shrink-0 rounded-md bg-white px-2.5 py-1 text-xs font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-200 dark:ring-white/15"
                    >
                        <span x-show="!copied">Copy</span>
                        <span x-show="copied" x-cloak>Copied!</span>
                    </button>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">2. Sync API Key</p>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        @if ($hasKey)
                            <code class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $keyPreview }}</code>
                            @if ($keyRotatedAt)
                                <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Created {{ $keyRotatedAt->format('d M Y, h:i A') }}</p>
                            @endif
                        @else
                            <p class="text-sm text-gray-600 dark:text-gray-300">No key generated yet</p>
                        @endif
                    </div>
                    <button
                        type="button"
                        wire:click="generateKey"
                        @if ($hasKey)
                            wire:confirm="Generate a new API key? Your Chrome extension will need the new key pasted in."
                        @endif
                        class="shrink-0 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-500"
                    >
                        {{ $hasKey ? 'Rotate key' : 'Generate API key' }}
                    </button>
                </div>
            </div>
        </div>

        @if (filled($freshApiKey))
            <div class="mt-4 rounded-xl border border-success-300 bg-success-50 p-4 dark:border-success-500/40 dark:bg-success-500/10">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-success-800 dark:text-success-300">
                            Copy this key now (shown once)
                        </p>
                        <code class="mt-1 block break-all text-sm font-bold text-success-950 dark:text-white">{{ $freshApiKey }}</code>
                    </div>
                    <button
                        type="button"
                        x-data="{ copied: false }"
                        x-on:click="navigator.clipboard.writeText(@js($freshApiKey)); copied = true; setTimeout(() => copied = false, 2500)"
                        class="shrink-0 rounded-lg bg-success-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-success-600"
                    >
                        <span x-show="!copied">Copy API key</span>
                        <span x-show="copied" x-cloak>Copied!</span>
                    </button>
                </div>
            </div>
        @endif

        <div class="mt-5 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-950/40">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">How to install the Chrome extension (1-time setup)</h3>
                    <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-gray-600 dark:text-gray-300">
                        <li>Click <strong>Download Chrome Extension (.zip)</strong> and extract the folder on the office PC.</li>
                        <li>Open Chrome and go to <code>chrome://extensions</code>, then turn on <strong>Developer mode</strong> (top right).</li>
                        <li>Click <strong>Load unpacked</strong> and select the extracted <code>leadsquared-crm-sync</code> folder.</li>
                        <li>Click the extension icon, paste the <strong>CRM URL</strong> and <strong>Sync API Key</strong> above, click <strong>Save &amp; Test</strong>, and open any LeadSquared page (<strong>Manage Contacts</strong>, <strong>Smart Views</strong>, <strong>Lists</strong>, <strong>Reports</strong>, or <strong>Contact Details</strong>) — it captures all visible columns automatically or on 1 click.</li>
                    </ol>
                </div>
                <a
                    href="{{ $extensionDownloadUrl }}"
                    class="inline-flex shrink-0 items-center rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-800 dark:bg-white dark:text-gray-950 dark:hover:bg-gray-200"
                >
                    Download Chrome Extension (.zip)
                </a>
            </div>
        </div>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Recent Sync History</h2>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
            Every batch pushed from Chrome is logged here. Duplicates are automatically skipped; existing CRM leads receive one note confirming they are on both CRM and Central Team.
        </p>

        @if ($recentRuns->isEmpty())
            <div class="mt-5 rounded-xl border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500 dark:border-white/15 dark:text-gray-400">
                No Central Team syncs received yet.
            </div>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <tr>
                            <th class="py-2.5 pr-4">When</th>
                            <th class="py-2.5 px-3">Received</th>
                            <th class="py-2.5 px-3">New Leads</th>
                            <th class="py-2.5 px-3">Already in CRM</th>
                            <th class="py-2.5 px-3">Already Student</th>
                            <th class="py-2.5 px-3">Up to Date</th>
                            <th class="py-2.5 px-3">Invalid</th>
                            <th class="py-2.5 pl-3">Source</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                        @foreach ($recentRuns as $run)
                            <tr>
                                <td class="py-3 pr-4 whitespace-nowrap">
                                    <div class="font-medium text-gray-900 dark:text-white">{{ $run->created_at?->format('d M Y, h:i A') }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $run->created_at?->diffForHumans() }}</div>
                                </td>
                                <td class="py-3 px-3 font-medium text-gray-900 dark:text-white">{{ $run->received_count }}</td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $run->created_count > 0 ? 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-300' : 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-400' }}">
                                        +{{ $run->created_count }}
                                    </span>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $run->existing_noted_count > 0 ? 'bg-primary-50 text-primary-700 dark:bg-primary-500/15 dark:text-primary-300' : 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-400' }}">
                                        {{ $run->existing_noted_count }}
                                    </span>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $run->enrolled_noted_count > 0 ? 'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-300' : 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-400' }}">
                                        {{ $run->enrolled_noted_count }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-gray-600 dark:text-gray-300">{{ $run->already_synced_count }}</td>
                                <td class="py-3 px-3 text-gray-600 dark:text-gray-300">{{ $run->invalid_count }}</td>
                                <td class="py-3 pl-3 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $run->synced_by_label ?: 'Chrome Extension' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if (! empty($skippedRows))
        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                        Skipped Contacts (Missing / Invalid Phone)
                        <span class="ml-1.5 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-600/20">
                            {{ count($skippedRows) }}
                        </span>
                    </h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                        These LeadSquared contacts had no valid 10-digit Indian mobile number, so they were safely skipped without creating broken leads.
                    </p>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2.5 pr-4">Contact Name</th>
                            <th class="py-2.5 px-3">Phone Value in LeadSquared</th>
                            <th class="py-2.5 px-3">Reason</th>
                            <th class="py-2.5 pl-3">Seen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($skippedRows as $skipped)
                            <tr>
                                <td class="py-2.5 pr-4 font-medium text-gray-900">{{ $skipped['name'] }}</td>
                                <td class="py-2.5 px-3 font-mono text-xs text-gray-600">{{ $skipped['mobile'] }}</td>
                                <td class="py-2.5 px-3 text-xs text-amber-800">{{ $skipped['reason'] }}</td>
                                <td class="py-2.5 pl-3 whitespace-nowrap text-xs text-gray-500">{{ $skipped['when'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

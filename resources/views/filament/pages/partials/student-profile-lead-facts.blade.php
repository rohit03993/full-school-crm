@php
    $latestEnquiry = $enquiries->sortByDesc('id')->first();
    $centralEnquiry = $enquiries->first(fn ($e) => $e->lead_source === \App\Enums\LeadSource::LeadSquared || filled($e->leadsquared_meta) || filled($e->leadsquared_prospect_id));
    $ctMeta = is_array($centralEnquiry?->leadsquared_meta) ? $centralEnquiry->leadsquared_meta : [];
    $ctFields = [];

    if ($centralEnquiry) {
        $createdAtLabel = $centralEnquiry->leadsquared_created_at?->format('d M Y, h:i A')
            ?? ($ctMeta['created_on'] ?? null)
            ?? $centralEnquiry->created_at?->format('d M Y, h:i A');
        $modifiedAtLabel = $centralEnquiry->leadsquared_modified_at?->format('d M Y, h:i A')
            ?? ($ctMeta['modified_on'] ?? null);

        $rawMap = [
            'Date Created' => $createdAtLabel,
            'Last Modified' => $modifiedAtLabel,
            'Stream' => filled($ctMeta['stream'] ?? null) ? strtoupper((string) $ctMeta['stream']) : null,
            'Class' => filled($centralEnquiry->classTag?->name ?? ($ctMeta['current_class'] ?? null))
                ? \App\Support\LeadClassName::display((string) ($centralEnquiry->classTag?->name ?? $ctMeta['current_class']))
                : null,
            'Course' => $ctMeta['course'] ?? null,
            'School' => $centralEnquiry->schoolTag?->name ?? ($ctMeta['school_name'] ?? null),
            'City' => $record->city ?: ($ctMeta['city'] ?? null),
            'State' => $record->state ?: null,
            'Email' => $record->email ?: null,
            'Contact Source' => $ctMeta['contact_source'] ?? null,
            'Origin' => $ctMeta['contact_origin'] ?? null,
            'UTM Source' => $ctMeta['utm_source'] ?? null,
            'Campaign' => $ctMeta['source_campaign'] ?? null,
            'Stage' => $ctMeta['contact_stage'] ?? null,
            'Score' => $ctMeta['contact_score'] ?? null,
            'Owner' => $ctMeta['owner'] ?? null,
            'Contact #' => $ctMeta['contact_number'] ?? null,
            'Scholarship' => $ctMeta['scholarship'] ?? null,
            'Intent' => $ctMeta['intent'] ?? null,
            'Intent Score' => $ctMeta['intent_score'] ?? null,
            'Call Quality' => $ctMeta['call_quality_score'] ?? null,
            'Synced View' => $ctMeta['page_view'] ?? null,
        ];

        foreach ($rawMap as $label => $value) {
            if (filled($value)) {
                $ctFields[$label] = (string) $value;
            }
        }

        if (is_array($ctMeta['extra_columns'] ?? null)) {
            foreach ($ctMeta['extra_columns'] as $extraLabel => $extraValue) {
                if (filled($extraLabel) && filled($extraValue) && ! array_key_exists((string) $extraLabel, $ctFields)) {
                    $ctFields[(string) $extraLabel] = (string) $extraValue;
                }
            }
        }
    }
@endphp

<div class="grid gap-3 lg:grid-cols-2 lg:gap-6">
    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-gray-900 dark:ring-white/10">
        <div class="border-b border-slate-100 px-4 py-3 dark:border-white/10">
            <h3 class="text-sm font-bold text-slate-950 dark:text-white">Contact</h3>
        </div>
        <dl class="grid grid-cols-2 gap-2 px-3 py-3 sm:gap-3 sm:px-4 sm:py-4">
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Name</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ $record->name }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Father name</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ $record->father_name ?: '—' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Mobile</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white"><x-crm.student-mobile :mobile="$record->mobile" /></dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Second mobile</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white"><x-crm.student-mobile :mobile="$record->alternate_mobile" /></dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Current school</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ $latestEnquiry?->schoolTag?->name ?: '—' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Class</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ filled($latestEnquiry?->classTag?->name) ? \App\Support\LeadClassName::normalize($latestEnquiry->classTag->name) : '—' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Email</dt>
                <dd class="mt-1 break-all text-sm font-semibold text-slate-950 dark:text-white">{{ $record->email ?: '—' }}</dd>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Address</dt>
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ collect([$record->address, $record->city, $record->state, $record->pincode])->filter()->implode(', ') ?: '—' }}</dd>
            </div>
        </dl>
    </div>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-gray-900 dark:ring-white/10">
        <div class="border-b border-slate-100 px-4 py-3 dark:border-white/10">
            <h3 class="text-sm font-bold text-slate-950 dark:text-white">Enquiries</h3>
        </div>
        @if ($enquiries->isEmpty())
            <p class="px-4 py-6 text-sm text-gray-500 dark:text-gray-400">No enquiries yet.</p>
        @else
            <div class="divide-y divide-slate-100 dark:divide-white/10">
                @foreach ($enquiries->take(5) as $enquiry)
                    <div class="px-4 py-3">
                        <p class="truncate font-semibold text-slate-950 dark:text-white">{{ $enquiry->course?->name ?? ($enquiry->schoolTag?->name ?: 'Course not selected') }}</p>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-gray-400">
                            {{ $enquiry->enquiry_number }}
                            · {{ $enquiry->latest_visit_status?->label() ?? '—' }}
                        </p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

@if ($centralEnquiry && ($ctFields !== [] || filled($ctMeta['intent_justification'] ?? null) || filled($ctMeta['objection_concern'] ?? null) || ! empty($ctMeta['recent_notes'])))
    <div class="mt-3 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-gray-900 dark:ring-white/10 lg:mt-6">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 dark:border-white/10">
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-bold text-slate-950 dark:text-white">Central Team Details</h3>
                <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-600/20">
                    Central Team
                </span>
            </div>
            @if (filled($ctMeta['last_seen_at'] ?? null))
                <span class="text-xs text-slate-500">
                    Last synced {{ \Illuminate\Support\Carbon::parse($ctMeta['last_seen_at'])->diffForHumans() }}
                </span>
            @endif
        </div>

        @if ($ctFields !== [])
            <dl class="grid grid-cols-2 gap-2 px-3 py-3 sm:grid-cols-3 sm:gap-3 sm:px-4 sm:py-4 lg:grid-cols-4">
                @foreach ($ctFields as $label => $value)
                    <div class="rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
                        <dt class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</dt>
                        <dd class="mt-1 break-words text-xs font-semibold text-slate-950 sm:text-sm dark:text-white">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        @if (filled($ctMeta['intent_justification'] ?? null) || filled($ctMeta['objection_concern'] ?? null) || ! empty($ctMeta['recent_notes']))
            <div class="space-y-2 border-t border-slate-100 px-3 py-3 sm:px-4">
                @if (filled($ctMeta['intent_justification'] ?? null))
                    <div class="rounded-xl bg-amber-50/70 px-3 py-2.5 text-xs text-slate-800 sm:text-sm">
                        <span class="font-semibold text-amber-900">Call Summary:</span>
                        {{ $ctMeta['intent_justification'] }}
                    </div>
                @endif
                @if (filled($ctMeta['objection_concern'] ?? null))
                    <div class="rounded-xl bg-rose-50/70 px-3 py-2.5 text-xs text-slate-800 sm:text-sm">
                        <span class="font-semibold text-rose-900">Objection / Concern:</span>
                        {{ $ctMeta['objection_concern'] }}
                    </div>
                @endif
                @if (! empty($ctMeta['recent_notes']) && is_array($ctMeta['recent_notes']))
                    <div class="rounded-xl bg-slate-50 px-3 py-2.5 text-xs text-slate-700 sm:text-sm">
                        <span class="font-semibold text-slate-900">Central Team Activity:</span>
                        <ul class="mt-1 list-disc space-y-0.5 pl-4">
                            @foreach (array_slice($ctMeta['recent_notes'], 0, 5) as $noteLine)
                                <li>{{ $noteLine }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endif

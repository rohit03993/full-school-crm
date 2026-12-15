@php
    $latestEnquiry = $enquiries->sortByDesc('id')->first();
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
                <dd class="mt-1 text-sm font-semibold text-slate-950 dark:text-white">{{ $latestEnquiry?->classTag?->name ?: '—' }}</dd>
            </div>
            <div class="col-span-2 rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-white/5">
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

@if (($siblings ?? collect())->isNotEmpty())
    <span class="inline-flex max-w-full flex-wrap items-center gap-x-1.5 gap-y-1">
        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-500/15 dark:text-amber-200">Siblings</span>
        @foreach ($siblings as $sibling)
            <a
                href="{{ \App\Filament\Pages\StudentProfilePage::getUrl(['record' => $sibling->id]) }}"
                class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400"
            >{{ $sibling->name }}@if ($sibling->activeEnrollment?->enrollment_number) ({{ $sibling->activeEnrollment->enrollment_number }})@endif</a>@if (! $loop->last)<span class="text-xs text-gray-300">·</span>@endif
        @endforeach
    </span>
@endif

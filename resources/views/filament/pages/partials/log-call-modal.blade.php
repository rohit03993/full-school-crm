@php
    use App\Enums\CallDirection;
    use App\Enums\CallQuickTag;
    use App\Enums\CallStatus;
    use App\Enums\EnrolledCallPurpose;
    use App\Enums\VisitStatus;
    use App\Enums\WhoAnswered;

    $callContext = $logCallContext ?? (($logCallModalMode ?? null) === 'case' ? 'case' : 'lead');
    $isEnrolledCall = $callContext === 'enrolled';
    $isCaseCall = $callContext === 'case';
    $isLeadCall = $callContext === 'lead';
    $connected = (bool) ($logCallForm['call_connected'] ?? true);
    $chipOn = 'border-gray-950 bg-gray-950 text-white dark:border-white dark:bg-white dark:text-gray-950';
    $chipOff = 'border-gray-200 bg-white text-gray-800 dark:border-white/10 dark:bg-white/5 dark:text-gray-100';
@endphp

@if ($showLogCallModal ?? false)
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 sm:items-center sm:p-4" wire:click.self="closeLogCallModal">
        <div class="flex max-h-[100dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl bg-white shadow-xl dark:bg-gray-900 sm:max-h-[90vh] sm:rounded-3xl">
            <div class="shrink-0 border-b border-gray-100 px-4 py-4 dark:border-white/10 sm:px-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-lg font-bold text-gray-950 dark:text-white">
                            @if ($isEnrolledCall)
                                Log student call
                            @else
                                Log call result
                            @endif
                        </h3>
                        @if (filled($logCallLeadName ?? null))
                            <p class="mt-0.5 truncate text-sm text-gray-500 dark:text-gray-400">
                                {{ $logCallLeadName }}
                                @if (filled($logCallLeadPhone ?? null))
                                    · {{ $logCallLeadPhone }}
                                @endif
                            </p>
                        @endif
                        @if ($isCaseCall && filled($logCallCaseNumber ?? null))
                            <p class="mt-1 text-xs font-semibold text-primary-700 dark:text-primary-300">
                                Logging call on case {{ $logCallCaseNumber }}
                            </p>
                        @endif
                        @if ($isEnrolledCall)
                            <p class="mt-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                Enrolled student — service call (not lead pipeline)
                            </p>
                        @endif
                    </div>
                    <button type="button" wire:click="closeLogCallModal" class="inline-flex min-h-11 shrink-0 items-center px-2 text-sm font-semibold text-gray-500">Close</button>
                </div>
            </div>

            <form wire:submit="submitLogCall" class="flex min-h-0 flex-1 flex-col">
                <div class="min-h-0 flex-1 space-y-6 overflow-y-auto px-4 py-4 sm:px-6">
                    <section class="space-y-3">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500">What happened</p>

                        <div class="grid grid-cols-2 gap-2">
                            @foreach (CallDirection::cases() as $direction)
                                <label @class([
                                    'grid min-h-12 cursor-pointer place-items-center rounded-2xl border px-2 text-center text-sm font-bold leading-tight',
                                    $chipOn => ($logCallForm['call_direction'] ?? 'outgoing') === $direction->value,
                                    $chipOff => ($logCallForm['call_direction'] ?? 'outgoing') !== $direction->value,
                                ])>
                                    <input type="radio" class="sr-only" wire:model.live="logCallForm.call_direction" value="{{ $direction->value }}">
                                    {{ $direction->label() }}
                                </label>
                            @endforeach
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" wire:click="$set('logCallForm.call_connected', true)" @class([
                                'min-h-14 rounded-2xl border text-base font-bold',
                                'border-emerald-600 bg-emerald-600 text-white' => $connected,
                                $chipOff => ! $connected,
                            ])>Connected</button>
                            <button type="button" wire:click="$set('logCallForm.call_connected', false)" @class([
                                'min-h-14 rounded-2xl border text-base font-bold',
                                'border-red-600 bg-red-600 text-white' => ! $connected,
                                $chipOff => $connected,
                            ])>Not connected</button>
                        </div>

                        @if (! $connected)
                            <div class="grid grid-cols-2 gap-2">
                                @foreach (CallStatus::notConnectedOptions() as $value => $label)
                                    <label @class([
                                        'grid min-h-12 cursor-pointer place-items-center rounded-2xl border px-2 text-center text-sm font-bold leading-tight',
                                        $chipOn => ($logCallForm['call_status'] ?? null) === $value,
                                        $chipOff => ($logCallForm['call_status'] ?? null) !== $value,
                                    ])>
                                        <input type="radio" class="sr-only" wire:model.live="logCallForm.call_status" value="{{ $value }}" required>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        @else
                            <div>
                                <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-gray-100">Who answered?</p>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach (WhoAnswered::options() as $value => $label)
                                        <label @class([
                                            'grid min-h-12 cursor-pointer place-items-center rounded-2xl border px-2 text-center text-sm font-bold leading-tight',
                                            $chipOn => ($logCallForm['who_answered'] ?? null) === $value,
                                            $chipOff => ($logCallForm['who_answered'] ?? null) !== $value,
                                        ])>
                                            <input type="radio" class="sr-only" wire:model.live="logCallForm.who_answered" value="{{ $value }}" required>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            @if ($isLeadCall)
                                <div>
                                    <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-gray-100">Lead status after call</p>
                                    <div class="grid grid-cols-2 gap-2">
                                        @foreach (VisitStatus::cases() as $status)
                                            <label @class([
                                                'grid min-h-12 cursor-pointer place-items-center rounded-2xl border px-2 text-center text-sm font-bold leading-tight',
                                                $chipOn => ($logCallForm['visit_status'] ?? null) === $status->value,
                                                $chipOff => ($logCallForm['visit_status'] ?? null) !== $status->value,
                                            ])>
                                                <input type="radio" class="sr-only" wire:model.live="logCallForm.visit_status" value="{{ $status->value }}" required>
                                                {{ $status->label() }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endif

                        @if ($isEnrolledCall)
                            <div>
                                <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-gray-100">Call purpose / outcome</p>
                                <div class="grid grid-cols-2 gap-2">
                                    @foreach (EnrolledCallPurpose::options() as $value => $label)
                                        <label @class([
                                            'grid min-h-12 cursor-pointer place-items-center rounded-2xl border px-2 text-center text-sm font-bold leading-tight',
                                            $chipOn => ($logCallForm['call_purpose'] ?? null) === $value,
                                            $chipOff => ($logCallForm['call_purpose'] ?? null) !== $value,
                                        ])>
                                            <input type="radio" class="sr-only" wire:model.live="logCallForm.call_purpose" value="{{ $value }}" required>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </section>

                    <section class="space-y-3">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500">Time and note</p>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-duration-minutes">Minutes</label>
                                <input id="call-duration-minutes" type="number" min="0" max="600" inputmode="numeric" wire:model="logCallForm.duration_minutes" class="fi-crm-input mt-1 min-h-12 text-base" aria-label="Minutes">
                            </div>
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-duration-seconds">Seconds</label>
                                <input id="call-duration-seconds" type="number" min="0" max="59" inputmode="numeric" wire:model="logCallForm.duration_seconds" class="fi-crm-input mt-1 min-h-12 text-base" aria-label="Seconds">
                            </div>
                        </div>
                        <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                            Filled from when you tapped Call until you came back. Change it if the time is wrong. This is not the phone network talk time.
                        </p>

                        <div>
                            <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-notes">Call notes</label>
                            <textarea
                                id="call-notes"
                                wire:model="logCallForm.call_notes"
                                rows="4"
                                class="fi-crm-input mt-1 block min-h-[6.5rem] w-full resize-y text-base"
                                placeholder="What was discussed on the call…"
                                @if ($connected) required minlength="10" @endif
                            ></textarea>
                            @if ($connected)
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">At least 10 characters required.</p>
                            @endif
                        </div>

                        @if ($connected && $isLeadCall)
                            <div>
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">Quick tags</p>
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    @foreach (CallQuickTag::options() as $value => $label)
                                        <label @class([
                                            'grid min-h-11 cursor-pointer place-items-center rounded-2xl border px-2 text-center text-sm font-semibold leading-tight',
                                            $chipOn => in_array($value, $logCallForm['tags'] ?? [], true),
                                            $chipOff => ! in_array($value, $logCallForm['tags'] ?? [], true),
                                        ])>
                                            <input type="checkbox" class="sr-only" wire:model.live="logCallForm.tags" value="{{ $value }}">
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </section>

                    @php
                        $requiresLeadFollowUp = $isLeadCall
                            && $connected
                            && in_array($logCallForm['visit_status'] ?? '', ['interested', 'follow_up_required', 'admission_ready'], true);
                    @endphp
                    @if ($isLeadCall || $isEnrolledCall)
                        <section class="space-y-2">
                            <p class="text-xs font-bold uppercase tracking-wide text-gray-500">Next call</p>
                            <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-next-followup">
                                Next follow-up @if ($requiresLeadFollowUp) <span class="text-danger-600">*</span> @endif
                            </label>
                            <input id="call-next-followup" type="datetime-local" wire:model="logCallForm.next_followup_at" class="mt-1 min-h-12 w-full rounded-2xl border border-gray-200 px-3 text-base text-gray-950 dark:border-white/10 dark:bg-white/5 dark:text-white" @if ($requiresLeadFollowUp) required @endif>
                            @if ($isEnrolledCall)
                                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">Optional. Leave this empty when no call back is needed. A date you pick stays on the student list, not the lead list.</p>
                            @elseif ($requiresLeadFollowUp)
                                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">Required. The lead appears in the call queue on this date, not before.</p>
                            @else
                                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">Optional. The call queue shows this lead on the date you pick.</p>
                            @endif
                        </section>
                    @endif
                </div>

                <div class="shrink-0 flex gap-2 border-t border-gray-100 bg-white px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-white/10 dark:bg-gray-900">
                    <button type="button" wire:click="closeLogCallModal" class="inline-flex min-h-12 flex-1 items-center justify-center rounded-2xl border border-gray-300 text-sm font-bold text-gray-700 dark:border-white/10 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex min-h-12 flex-1 items-center justify-center rounded-2xl bg-gray-950 text-sm font-bold text-white dark:bg-white dark:text-gray-950">
                        @if (($logCallModalMode ?? 'queue') === 'queue')
                            Save & next lead
                        @else
                            Save call log
                        @endif
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

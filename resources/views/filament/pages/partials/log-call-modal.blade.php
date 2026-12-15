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
    $directionChosen = filled($logCallForm['call_direction'] ?? null);
    $rawConnected = $logCallForm['call_connected'] ?? null;
    $connectionChosen = in_array($rawConnected, [true, false, 0, 1, '0', '1'], true);
    $connected = in_array($rawConnected, [true, 1, '1'], true);
    $reasonChosen = filled($logCallForm['call_status'] ?? null);
    $whoChosen = filled($logCallForm['who_answered'] ?? null);
    $statusChosen = filled($logCallForm['visit_status'] ?? null);
    $purposeChosen = filled($logCallForm['call_purpose'] ?? null);
    $showReason = $directionChosen && $connectionChosen && ! $connected;
    $showWho = $directionChosen && $connectionChosen && $connected;
    $showLeadStatus = $showWho && $whoChosen && $isLeadCall;
    $showPurpose = $isEnrolledCall && (($showReason && $reasonChosen) || ($showWho && $whoChosen));
    $detailsReady = false;
    if ($showReason && $reasonChosen && (! $isEnrolledCall || $purposeChosen)) {
        $detailsReady = true;
    }
    if ($showWho && $whoChosen) {
        if ($isLeadCall) {
            $detailsReady = $statusChosen;
        } elseif ($isEnrolledCall) {
            $detailsReady = $purposeChosen;
        } else {
            $detailsReady = true;
        }
    }
    $selectClass = 'mt-1 min-h-14 rounded-2xl border-slate-300 bg-slate-50 text-base font-medium shadow-none dark:border-white/15 dark:bg-white/10';
@endphp

@if ($showLogCallModal ?? false)
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 sm:items-center sm:p-4" wire:click.self="closeLogCallModal">
        <div class="flex max-h-[100dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl bg-slate-50 shadow-xl dark:bg-gray-900 sm:max-h-[90vh] sm:rounded-3xl">
            <div class="shrink-0 border-b border-slate-200 bg-white px-4 py-4 dark:border-white/10 dark:bg-gray-900 sm:px-6">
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
                    <section class="space-y-4 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">What happened</p>

                        <div>
                            <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-direction">Call type</label>
                            <x-crm.select id="call-direction" wire:model.live="logCallForm.call_direction" class="{{ $selectClass }}" required>
                                <option value="">Choose</option>
                                @foreach (CallDirection::cases() as $direction)
                                    <option value="{{ $direction->value }}">{{ $direction->label() }}</option>
                                @endforeach
                            </x-crm.select>
                        </div>

                        @if ($directionChosen)
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-connected">Did the call connect?</label>
                                <x-crm.select id="call-connected" wire:model.live="logCallForm.call_connected" class="{{ $selectClass }}" required>
                                    <option value="">Choose</option>
                                    <option value="1">Connected</option>
                                    <option value="0">Not connected</option>
                                </x-crm.select>
                            </div>
                        @endif

                        @if ($showReason)
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-status">Why did it not connect?</label>
                                <x-crm.select id="call-status" wire:model.live="logCallForm.call_status" class="{{ $selectClass }}" required>
                                    <option value="">Choose</option>
                                    @foreach (CallStatus::notConnectedOptions() as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-crm.select>
                            </div>
                        @endif

                        @if ($showWho)
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-who">Who answered?</label>
                                <x-crm.select id="call-who" wire:model.live="logCallForm.who_answered" class="{{ $selectClass }}" required>
                                    <option value="">Choose</option>
                                    @foreach (WhoAnswered::options() as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-crm.select>
                            </div>
                        @endif

                        @if ($showLeadStatus)
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-lead-status">Lead status after call</label>
                                <x-crm.select id="call-lead-status" wire:model.live="logCallForm.visit_status" class="{{ $selectClass }}" required>
                                    <option value="">Choose</option>
                                    @foreach (VisitStatus::cases() as $status)
                                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                                    @endforeach
                                </x-crm.select>
                            </div>
                        @endif

                        @if ($showPurpose)
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-purpose">Call purpose</label>
                                <x-crm.select id="call-purpose" wire:model.live="logCallForm.call_purpose" class="{{ $selectClass }}" required>
                                    <option value="">Choose</option>
                                    @foreach (EnrolledCallPurpose::options() as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-crm.select>
                            </div>
                        @endif
                    </section>

                    @if ($detailsReady)
                    <section class="space-y-3 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Time and note</p>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="rounded-2xl bg-sky-50 p-3 ring-1 ring-sky-100 dark:bg-sky-500/10 dark:ring-sky-500/20">
                                <label class="text-xs font-bold uppercase tracking-wide text-sky-700" for="call-duration-minutes">Minutes</label>
                                <input id="call-duration-minutes" type="number" min="0" max="600" inputmode="numeric" wire:model="logCallForm.duration_minutes" class="fi-crm-input mt-2 min-h-14 rounded-xl border-sky-200 bg-white text-center text-xl font-bold [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" aria-label="Minutes">
                            </div>
                            <div class="rounded-2xl bg-slate-100 p-3 ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
                                <label class="text-xs font-bold uppercase tracking-wide text-slate-600 dark:text-slate-300" for="call-duration-seconds">Seconds</label>
                                <input id="call-duration-seconds" type="number" min="0" max="59" inputmode="numeric" wire:model="logCallForm.duration_seconds" class="fi-crm-input mt-2 min-h-14 rounded-xl border-slate-300 bg-white text-center text-xl font-bold [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" aria-label="Seconds">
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
                                class="fi-crm-input mt-1 block min-h-[7rem] w-full resize-y rounded-2xl border-slate-300 bg-slate-50 text-base shadow-none dark:border-white/15 dark:bg-white/10"
                                placeholder="What was discussed on the call…"
                                @if ($connected) required minlength="10" @endif
                            ></textarea>
                            @if ($connected)
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">At least 10 characters required.</p>
                            @endif
                        </div>

                        @if ($connected && $isLeadCall)
                            @php
                                $chosenTags = array_values(array_filter(
                                    $logCallForm['tags'] ?? [],
                                    fn (mixed $tag): bool => is_string($tag) && $tag !== '',
                                ));
                                $tagOptions = collect(CallQuickTag::options())
                                    ->reject(fn (string $label, string $value): bool => in_array($value, $chosenTags, true));
                            @endphp
                            <div>
                                <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-tags">Quick tag (optional)</label>
                                @if ($chosenTags !== [])
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($chosenTags as $tag)
                                            <button type="button" wire:click="removeLogCallTag('{{ $tag }}')" class="inline-flex min-h-12 items-center gap-2 rounded-full bg-sky-50 px-3 text-sm font-semibold text-sky-900 ring-1 ring-sky-200 dark:bg-sky-500/15 dark:text-sky-100 dark:ring-sky-500/30">
                                                {{ CallQuickTag::tryFrom($tag)?->label() ?? $tag }}
                                                <span aria-hidden="true">×</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                                @if ($tagOptions->isNotEmpty())
                                    <x-crm.select id="call-tags" wire:model.live="logCallTagPick" class="{{ $selectClass }}">
                                        <option value="">Choose a tag</option>
                                        @foreach ($tagOptions as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </x-crm.select>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Optional. Pick one. It stays above, and you can add another.</p>
                                @else
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">All tags are added. Tap a tag to remove it.</p>
                                @endif
                            </div>
                        @endif
                    </section>

                    @php
                        $requiresLeadFollowUp = $isLeadCall
                            && $connected
                            && in_array($logCallForm['visit_status'] ?? '', ['interested', 'follow_up_required', 'admission_ready'], true);
                    @endphp
                    @if ($isLeadCall || $isEnrolledCall)
                        <section class="space-y-2 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 dark:bg-white/5 dark:ring-white/10">
                            <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Next call</p>
                            <label class="text-sm font-semibold text-gray-800 dark:text-gray-100" for="call-next-followup">
                                Next follow-up @if ($requiresLeadFollowUp) <span class="text-danger-600">*</span> @endif
                            </label>
                            <input id="call-next-followup" type="datetime-local" wire:model="logCallForm.next_followup_at" class="mt-1 min-h-14 w-full rounded-2xl border border-slate-300 bg-slate-50 px-3 text-base font-medium text-slate-950 dark:border-white/15 dark:bg-white/10 dark:text-white" @if ($requiresLeadFollowUp) required @endif>
                            @if ($isEnrolledCall)
                                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">Optional. Leave this empty when no call back is needed. A date you pick stays on the student list, not the lead list.</p>
                            @elseif ($requiresLeadFollowUp)
                                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">Required. The lead appears in the call queue on this date, not before.</p>
                            @else
                                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">Optional. The call queue shows this lead on the date you pick.</p>
                            @endif
                        </section>
                    @endif
                    @endif
                </div>

                <div class="shrink-0 flex gap-2 border-t border-gray-100 bg-white px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] dark:border-white/10 dark:bg-gray-900">
                    <button type="button" wire:click="closeLogCallModal" class="inline-flex min-h-12 flex-1 items-center justify-center rounded-2xl border border-gray-300 text-sm font-bold text-gray-700 dark:border-white/10 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit" class="inline-flex min-h-12 flex-1 items-center justify-center rounded-2xl bg-emerald-600 text-sm font-bold text-white">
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

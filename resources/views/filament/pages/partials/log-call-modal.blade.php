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
@endphp

@if ($showLogCallModal ?? false)
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-2 pt-[max(0.75rem,env(safe-area-inset-top))] sm:items-center sm:p-4" wire:click.self="closeLogCallModal">
        <div class="mb-[max(0.25rem,env(safe-area-inset-bottom))] max-h-[min(90dvh,calc(100dvh-max(0.75rem,env(safe-area-inset-top))-0.75rem))] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-xl dark:bg-gray-900 sm:mb-0 sm:max-h-[90vh] sm:rounded-2xl">
            <div class="sticky top-0 border-b border-gray-100 bg-white px-4 py-4 dark:border-white/10 dark:bg-gray-900 sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-gray-950 dark:text-white">
                            @if ($isEnrolledCall)
                                Log student call
                            @else
                                Log call result
                            @endif
                        </h3>
                        @if (filled($logCallLeadName ?? null))
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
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
                    <button type="button" wire:click="closeLogCallModal" class="shrink-0 text-sm font-semibold text-gray-500">Close</button>
                </div>
            </div>

            <form wire:submit="submitLogCall" class="fi-crm-form space-y-4 px-4 py-4 sm:px-6 sm:py-5">
                <div>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Direction</label>
                    <x-crm.select wire:model="logCallForm.call_direction" class="mt-2">
                        @foreach (CallDirection::cases() as $direction)
                            <option value="{{ $direction->value }}">{{ $direction->label() }}</option>
                        @endforeach
                    </x-crm.select>
                </div>

                <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                    <input type="checkbox" wire:model.live.boolean="logCallForm.call_connected" class="rounded border-gray-300">
                    Call connected
                </label>

                @if (! ($logCallForm['call_connected'] ?? true))
                    <div>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Reason</label>
                        <x-crm.select wire:model="logCallForm.call_status" class="mt-2" required>
                            <option value="">Select…</option>
                            @foreach (CallStatus::notConnectedOptions() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-crm.select>
                    </div>
                @else
                    <div>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Who answered?</label>
                        <x-crm.select wire:model="logCallForm.who_answered" class="mt-2" required>
                            <option value="">Select…</option>
                            @foreach (WhoAnswered::options() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-crm.select>
                    </div>
                    @if ($isLeadCall)
                        <div>
                            <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Lead status after call</label>
                            <x-crm.select wire:model.live="logCallForm.visit_status" class="mt-2" required>
                                <option value="">Select…</option>
                                @foreach (VisitStatus::cases() as $status)
                                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                                @endforeach
                            </x-crm.select>
                        </div>
                    @endif
                @endif

                @if ($isEnrolledCall)
                    <div>
                        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Call purpose / outcome</label>
                        <x-crm.select wire:model.live="logCallForm.call_purpose" class="mt-2" required>
                            <option value="">Select…</option>
                            @foreach (EnrolledCallPurpose::options() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-crm.select>
                    </div>
                @endif

                <div>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Duration</label>
                    <div class="mt-2 grid grid-cols-2 gap-3">
                        <div>
                            <input type="number" min="0" max="600" wire:model="logCallForm.duration_minutes" class="fi-crm-input" aria-label="Minutes">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Minutes</p>
                        </div>
                        <div>
                            <input type="number" min="0" max="59" wire:model="logCallForm.duration_seconds" class="fi-crm-input" aria-label="Seconds">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Seconds</p>
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Auto-filled from when you tapped Call until you returned to log. Edit if needed (not exact phone-network talk time).
                    </p>
                </div>

                <div>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">Call notes</label>
                    <textarea
                        wire:model="logCallForm.call_notes"
                        rows="4"
                        class="fi-crm-input mt-2 block min-h-[6.5rem] w-full resize-y"
                        placeholder="What was discussed on the call…"
                        @if ($logCallForm['call_connected'] ?? true) required minlength="10" @endif
                    ></textarea>
                    @if ($logCallForm['call_connected'] ?? true)
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">At least 10 characters required.</p>
                    @endif
                </div>

                @if (($logCallForm['call_connected'] ?? true) && $isLeadCall)
                    <div>
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-300">Quick tags</p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach (CallQuickTag::options() as $value => $label)
                                <label class="flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                                    <input type="checkbox" wire:model="logCallForm.tags" value="{{ $value }}" class="rounded border-gray-300">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                @php
                    $requiresLeadFollowUp = $isLeadCall
                        && ($logCallForm['call_connected'] ?? true)
                        && in_array($logCallForm['visit_status'] ?? '', ['interested', 'follow_up_required', 'admission_ready'], true);
                @endphp
                @php
                    $requiresStudentFollowUp = $isEnrolledCall
                        && ($logCallForm['call_connected'] ?? true)
                        && ($logCallForm['call_purpose'] ?? '') === 'callback_needed';
                    $hideStudentFollowUp = $isEnrolledCall && ($logCallForm['call_purpose'] ?? '') === 'resolved';
                @endphp
                @if ($isLeadCall || ($isEnrolledCall && ! $hideStudentFollowUp))
                <div>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        Next follow-up @if ($requiresLeadFollowUp || $requiresStudentFollowUp) <span class="text-danger-600">*</span> @endif
                    </label>
                    <input type="datetime-local" wire:model="logCallForm.next_followup_at" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-800" @if ($requiresLeadFollowUp || $requiresStudentFollowUp) required @endif>
                    @if ($isEnrolledCall)
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">This date stays on the student call list. It does not enter the lead queue. A missed call with no date comes back tomorrow.</p>
                    @elseif ($requiresLeadFollowUp)
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Required. The lead appears in the telecaller queue on this date (not before).</p>
                    @else
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Optional. Pick date and time — the call queue shows this lead on that date.</p>
                    @endif
                </div>
                @endif

                <div class="flex gap-2 pt-2">
                    <button type="button" wire:click="closeLogCallModal" class="flex-1 rounded-xl border border-gray-300 px-4 py-3 text-sm font-semibold text-gray-700 dark:border-white/10 dark:text-gray-300">
                        Cancel
                    </button>
                    <button type="submit" class="flex-1 rounded-xl bg-primary-600 px-4 py-3 text-sm font-bold text-white hover:bg-primary-500">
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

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

    $steps = is_array($logCallSteps ?? null) && $logCallSteps !== []
        ? array_values($logCallSteps)
        : ['direction', 'connected', 'who', 'visit_status', 'notes', 'followup'];

    $currentStep = in_array($logCallStep ?? 'direction', $steps, true)
        ? ($logCallStep ?? 'direction')
        : $steps[0];

    $stepIndex = (int) array_search($currentStep, $steps, true);
    $stepNumber = $stepIndex + 1;
    $totalSteps = count($steps);
    $progressPct = max(8, (int) round(($stepNumber / max(1, $totalSteps)) * 100));
    $isFirstStep = $stepIndex === 0;
    $isLastStep = $stepIndex === ($totalSteps - 1);

    $rawConnected = $logCallForm['call_connected'] ?? null;
    $connectionChosen = in_array($rawConnected, [true, false, 0, 1, '0', '1'], true);
    $connected = in_array($rawConnected, [true, 1, '1'], true);

    $directionVal = (string) ($logCallForm['call_direction'] ?? '');
    $reasonVal = (string) ($logCallForm['call_status'] ?? '');
    $whoVal = (string) ($logCallForm['who_answered'] ?? '');
    $visitStatusVal = (string) ($logCallForm['visit_status'] ?? '');
    $purposeVal = (string) ($logCallForm['call_purpose'] ?? '');

    $directionLabel = $directionVal !== '' ? CallDirection::tryFrom($directionVal)?->label() : null;
    $connectedLabel = $connectionChosen ? ($connected ? 'Connected' : 'Not connected') : null;
    $reasonLabel = $reasonVal !== '' ? (CallStatus::notConnectedOptions()[$reasonVal] ?? null) : null;
    $whoLabel = $whoVal !== '' ? (WhoAnswered::options()[$whoVal] ?? null) : null;
    $visitStatusLabel = $visitStatusVal !== '' ? VisitStatus::tryFrom($visitStatusVal)?->label() : null;
    $purposeLabel = $purposeVal !== '' ? (EnrolledCallPurpose::options()[$purposeVal] ?? null) : null;

    $selectedTrail = [];
    if ($directionLabel) {
        $selectedTrail[] = ['step' => 'direction', 'label' => 'Call', 'value' => $directionLabel];
    }
    if ($connectedLabel) {
        $selectedTrail[] = ['step' => 'connected', 'label' => 'Status', 'value' => $connectedLabel, 'tone' => $connected ? 'emerald' : 'amber'];
    }
    if (! $connected && $reasonLabel) {
        $selectedTrail[] = ['step' => 'reason', 'label' => 'Reason', 'value' => $reasonLabel];
    }
    if ($connected && $whoLabel) {
        $selectedTrail[] = ['step' => 'who', 'label' => 'Answered', 'value' => $whoLabel];
    }
    if ($connected && $isLeadCall && $visitStatusLabel) {
        $selectedTrail[] = ['step' => 'visit_status', 'label' => 'Lead', 'value' => $visitStatusLabel];
    }
    if ($isEnrolledCall && $purposeLabel) {
        $selectedTrail[] = ['step' => 'purpose', 'label' => 'Purpose', 'value' => $purposeLabel];
    }
    $mins = $logCallForm['duration_minutes'] ?? null;
    $secs = $logCallForm['duration_seconds'] ?? null;
    if ($currentStep === 'followup' && ($mins !== null || $secs !== null)) {
        $selectedTrail[] = ['step' => 'notes', 'label' => 'Time', 'value' => ((int) ($mins ?? 0)).'m '.((int) ($secs ?? 0)).'s'];
    }

    $currentStepHasAnswer = match ($currentStep) {
        'direction' => $directionVal !== '',
        'connected' => $connectionChosen,
        'reason' => $reasonVal !== '',
        'who' => $whoVal !== '',
        'visit_status' => $visitStatusVal !== '',
        'purpose' => $purposeVal !== '',
        'notes' => true,
        'followup' => true,
        default => false,
    };

    $requiresLeadFollowUp = $isLeadCall
        && $connected
        && in_array($visitStatusVal, ['interested', 'follow_up_required', 'visit_scheduled', 'admission_ready'], true);

    $chosenTags = array_values(array_filter(
        $logCallForm['tags'] ?? [],
        fn (mixed $tag): bool => is_string($tag) && $tag !== '',
    ));
@endphp

@if ($showLogCallModal ?? false)
    <div
        role="dialog"
        aria-modal="true"
        aria-label="{{ $isEnrolledCall ? 'Log student call' : 'Log call result' }}"
        class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 backdrop-blur-[2px] sm:items-center sm:p-4"
        wire:click.self="closeLogCallModal"
    >
        <div class="flex max-h-[96dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl ring-1 ring-slate-200 sm:max-h-[90vh] sm:rounded-3xl">
            {{-- Sticky Top Header + Progress Bar --}}
            <div class="shrink-0 border-b border-slate-100 bg-white px-5 pt-4 pb-3.5 sm:px-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-bold text-slate-950 sm:text-lg">
                                @if ($isEnrolledCall)
                                    Log student call
                                @else
                                    Log call result
                                @endif
                            </h3>
                            @if ($isEnrolledCall)
                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-600/20">
                                    Enrolled · Service call
                                </span>
                            @elseif ($isCaseCall && filled($logCallCaseNumber ?? null))
                                <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800 ring-1 ring-amber-600/20">
                                    Case {{ $logCallCaseNumber }}
                                </span>
                            @endif
                        </div>

                        @if (filled($logCallLeadName ?? null))
                            <p class="mt-0.5 truncate text-xs font-medium text-slate-500 sm:text-sm">
                                {{ $logCallLeadName }}
                                @if (filled($logCallLeadPhone ?? null))
                                    · {{ $logCallLeadPhone }}
                                @endif
                            </p>
                        @endif
                    </div>

                    <button
                        type="button"
                        wire:click="closeLogCallModal"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Typeform-style Progress Indicator --}}
                <div class="mt-3">
                    <div class="flex items-center justify-between text-xs font-semibold">
                        <span class="text-slate-600">{{ $stepNumber }} of {{ $totalSteps }}</span>
                        <span class="text-amber-700">{{ $progressPct }}%</span>
                    </div>
                    <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                        <div
                            class="h-full rounded-full bg-amber-500 transition-all duration-300"
                            style="width: {{ $progressPct }}%"
                        ></div>
                    </div>
                </div>

                {{-- Selected So Far Trail (Tap any chip to jump back and edit) --}}
                @if ($selectedTrail !== [])
                    <div class="mt-3 flex flex-wrap items-center gap-1.5">
                        @foreach ($selectedTrail as $chip)
                            @php
                                $isCurrentChip = $chip['step'] === $currentStep;
                                $chipTone = $chip['tone'] ?? 'default';
                            @endphp
                            <button
                                type="button"
                                wire:click="goToLogCallStep('{{ $chip['step'] }}')"
                                title="Tap to change {{ strtolower($chip['label']) }}"
                                @class([
                                    'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-semibold transition',
                                    'bg-amber-500 text-white shadow-2xs' => $isCurrentChip,
                                    'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 hover:bg-emerald-100' => ! $isCurrentChip && $chipTone === 'emerald',
                                    'bg-amber-50 text-amber-800 ring-1 ring-amber-200 hover:bg-amber-100' => ! $isCurrentChip && $chipTone === 'amber',
                                    'bg-slate-100 text-slate-700 ring-1 ring-slate-200/80 hover:bg-slate-200/70' => ! $isCurrentChip && $chipTone === 'default',
                                ])
                            >
                                <span class="opacity-65">{{ $chip['label'] }}:</span>
                                <span>{{ $chip['value'] }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Focused Single-Question Body --}}
            <form wire:submit="submitLogCall" class="flex min-h-0 flex-1 flex-col">
                <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6 sm:py-6">
                    @if (filled($logCallStepError ?? null))
                        <div class="mb-4 rounded-2xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
                            {{ $logCallStepError }}
                        </div>
                    @endif

                    {{-- STEP 1: Call Direction --}}
                    @if ($currentStep === 'direction')
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                            <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">What type of call was this?</h4>
                            <p class="mt-1 text-xs text-slate-500">Tap an option to continue automatically.</p>

                            <div class="mt-5 grid grid-cols-2 gap-3">
                                @foreach (CallDirection::cases() as $direction)
                                    @php $selected = $directionVal === $direction->value; @endphp
                                    <button
                                        type="button"
                                        wire:click="pickCallDirection('{{ $direction->value }}')"
                                        @class([
                                            'flex min-h-[5.5rem] touch-manipulation flex-col items-center justify-center gap-2 rounded-2xl border-2 px-4 py-4 text-center transition active:scale-[0.98]',
                                            'border-amber-500 bg-amber-50/80 text-amber-950 shadow-sm' => $selected,
                                            'border-slate-200 bg-slate-50/60 text-slate-800 hover:border-amber-400 hover:bg-amber-50/40' => ! $selected,
                                        ])
                                    >
                                        <span @class([
                                            'flex h-10 w-10 items-center justify-center rounded-xl',
                                            'bg-amber-500 text-white' => $selected,
                                            'bg-white text-slate-700 shadow-2xs ring-1 ring-slate-200' => ! $selected,
                                        ])>
                                            @if ($direction === CallDirection::Outgoing)
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 3.75v4.5m0-4.5h-4.5m4.5 0-6 6m3 12c-8.284 0-15-6.716-15-15V4.5A2.25 2.25 0 0 1 4.5 2.25h1.372c.516 0 .966.351 1.091.852l1.106 4.423c.11.44-.054.902-.417 1.173l-1.293.97a1.062 1.062 0 0 0-.38 1.21 12.035 12.035 0 0 0 7.143 7.143c.441.162.928-.004 1.21-.38l.97-1.293a1.125 1.125 0 0 1 1.173-.417l4.423 1.106c.5.125.852.575.852 1.091V19.5a2.25 2.25 0 0 1-2.25 2.25h-2.25Z" />
                                                </svg>
                                            @else
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.25 9.75v-4.5m0 4.5h4.5m-4.5 0 6-6m-3 18c-8.284 0-15-6.716-15-15V4.5A2.25 2.25 0 0 1 4.5 2.25h1.372c.516 0 .966.351 1.091.852l1.106 4.423c.11.44-.054.902-.417 1.173l-1.293.97a1.062 1.062 0 0 0-.38 1.21 12.035 12.035 0 0 0 7.143 7.143c.441.162.928-.004 1.21-.38l.97-1.293a1.125 1.125 0 0 1 1.173-.417l4.423 1.106c.5.125.852.575.852 1.091V19.5a2.25 2.25 0 0 1-2.25 2.25h-2.25Z" />
                                                </svg>
                                            @endif
                                        </span>
                                        <span class="text-sm font-bold">{{ $direction->label() }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                    {{-- STEP 2: Did the call connect? --}}
                    @elseif ($currentStep === 'connected')
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                            <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">Did the call connect?</h4>
                            <p class="mt-1 text-xs text-slate-500">Tap an option to continue automatically.</p>

                            <div class="mt-5 grid grid-cols-2 gap-3">
                                <button
                                    type="button"
                                    wire:click="pickCallConnected('1')"
                                    @class([
                                        'flex min-h-[5.5rem] touch-manipulation flex-col items-center justify-center gap-2 rounded-2xl border-2 px-4 py-4 text-center transition active:scale-[0.98]',
                                        'border-emerald-500 bg-emerald-50 text-emerald-950 shadow-sm' => $connectionChosen && $connected,
                                        'border-slate-200 bg-slate-50/60 text-slate-800 hover:border-emerald-400 hover:bg-emerald-50/40' => ! ($connectionChosen && $connected),
                                    ])
                                >
                                    <span @class([
                                        'flex h-10 w-10 items-center justify-center rounded-xl',
                                        'bg-emerald-600 text-white' => $connectionChosen && $connected,
                                        'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' => ! ($connectionChosen && $connected),
                                    ])>
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </span>
                                    <span class="text-sm font-bold">Connected</span>
                                </button>

                                <button
                                    type="button"
                                    wire:click="pickCallConnected('0')"
                                    @class([
                                        'flex min-h-[5.5rem] touch-manipulation flex-col items-center justify-center gap-2 rounded-2xl border-2 px-4 py-4 text-center transition active:scale-[0.98]',
                                        'border-rose-500 bg-rose-50 text-rose-950 shadow-sm' => $connectionChosen && ! $connected,
                                        'border-slate-200 bg-slate-50/60 text-slate-800 hover:border-rose-400 hover:bg-rose-50/40' => ! ($connectionChosen && ! $connected),
                                    ])
                                >
                                    <span @class([
                                        'flex h-10 w-10 items-center justify-center rounded-xl',
                                        'bg-rose-600 text-white' => $connectionChosen && ! $connected,
                                        'bg-rose-50 text-rose-700 ring-1 ring-rose-200' => ! ($connectionChosen && ! $connected),
                                    ])>
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                        </svg>
                                    </span>
                                    <span class="text-sm font-bold">Not connected</span>
                                </button>
                            </div>
                        </div>

                    {{-- STEP 3A: Why did it not connect? --}}
                    @elseif ($currentStep === 'reason')
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                            <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">Why did it not connect?</h4>
                            <p class="mt-1 text-xs text-slate-500">Tap the reason to move ahead.</p>

                            <div class="mt-5 grid grid-cols-2 gap-2.5">
                                @foreach (CallStatus::notConnectedOptions() as $value => $label)
                                    @php $selected = $reasonVal === $value; @endphp
                                    <button
                                        type="button"
                                        wire:click="pickCallStatus('{{ $value }}')"
                                        @class([
                                            'flex min-h-12 touch-manipulation items-center justify-between gap-2 rounded-2xl border-2 px-3.5 py-3 text-left text-sm font-semibold transition active:scale-[0.98]',
                                            'border-amber-500 bg-amber-50 text-amber-950 shadow-2xs' => $selected,
                                            'border-slate-200 bg-white text-slate-800 hover:border-amber-400 hover:bg-amber-50/40' => ! $selected,
                                        ])
                                    >
                                        <span>{{ $label }}</span>
                                        @if ($selected)
                                            <span class="text-amber-600">✓</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>

                    {{-- STEP 3B: Who answered? --}}
                    @elseif ($currentStep === 'who')
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                            <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">Who answered the call?</h4>
                            <p class="mt-1 text-xs text-slate-500">Tap who you spoke with.</p>

                            <div class="mt-5 grid grid-cols-2 gap-2.5">
                                @foreach (WhoAnswered::options() as $value => $label)
                                    @php $selected = $whoVal === $value; @endphp
                                    <button
                                        type="button"
                                        wire:click="pickWhoAnswered('{{ $value }}')"
                                        @class([
                                            'flex min-h-12 touch-manipulation items-center justify-between gap-2 rounded-2xl border-2 px-3.5 py-3 text-left text-sm font-semibold transition active:scale-[0.98]',
                                            'border-amber-500 bg-amber-50 text-amber-950 shadow-2xs' => $selected,
                                            'border-slate-200 bg-white text-slate-800 hover:border-amber-400 hover:bg-amber-50/40' => ! $selected,
                                        ])
                                    >
                                        <span>{{ $label }}</span>
                                        @if ($selected)
                                            <span class="text-amber-600">✓</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>

                    {{-- STEP 4A: Lead status after call --}}
                    @elseif ($currentStep === 'visit_status')
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                            <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">Lead status after this call?</h4>
                            <p class="mt-1 text-xs text-slate-500">Updates the lead's pipeline stage automatically.</p>

                            <div class="mt-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                @foreach (VisitStatus::callableOutcomes() as $status)
                                    @php $selected = $visitStatusVal === $status->value; @endphp
                                    <button
                                        type="button"
                                        wire:click="pickVisitStatus('{{ $status->value }}')"
                                        @class([
                                            'flex min-h-12 touch-manipulation items-center justify-between gap-2 rounded-2xl border-2 px-4 py-3 text-left text-sm font-semibold transition active:scale-[0.98]',
                                            'border-amber-500 bg-amber-50 text-amber-950 shadow-2xs' => $selected,
                                            'border-slate-200 bg-white text-slate-800 hover:border-amber-400 hover:bg-amber-50/40' => ! $selected,
                                        ])
                                    >
                                        <span>{{ $status->label() }}</span>
                                        @if ($selected)
                                            <span class="text-amber-600">✓</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>

                            @if ($visitStatusVal === VisitStatus::NotInterested->value)
                                @php $lostReasonVal = (string) ($logCallForm['lost_reason'] ?? ''); @endphp
                                <div class="mt-5 rounded-2xl border border-rose-200 bg-rose-50/60 p-3.5">
                                    <p class="text-xs font-bold uppercase tracking-wider text-rose-700">Why not interested?</p>
                                    <div class="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        @foreach (\App\Enums\LostReason::cases() as $lr)
                                            @php $lrSelected = $lostReasonVal === $lr->value; @endphp
                                            <button
                                                type="button"
                                                wire:click="pickLostReason('{{ $lr->value }}')"
                                                @class([
                                                    'flex min-h-10 touch-manipulation items-center justify-between gap-2 rounded-xl border px-3 py-2 text-left text-xs font-semibold transition',
                                                    'border-rose-500 bg-white text-rose-900 shadow-2xs' => $lrSelected,
                                                    'border-rose-200/80 bg-white/80 text-slate-700 hover:border-rose-400' => ! $lrSelected,
                                                ])
                                            >
                                                <span>{{ $lr->label() }}</span>
                                                @if ($lrSelected)
                                                    <span class="text-rose-600">✓</span>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                    {{-- STEP 4B: Enrolled Call Purpose --}}
                    @elseif ($currentStep === 'purpose')
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                            <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">What was the call purpose?</h4>
                            <p class="mt-1 text-xs text-slate-500">Saved under student service calls (never changes lead pipeline).</p>

                            <div class="mt-5 grid grid-cols-2 gap-2.5">
                                @foreach (EnrolledCallPurpose::options() as $value => $label)
                                    @php $selected = $purposeVal === $value; @endphp
                                    <button
                                        type="button"
                                        wire:click="pickCallPurpose('{{ $value }}')"
                                        @class([
                                            'flex min-h-12 touch-manipulation items-center justify-between gap-2 rounded-2xl border-2 px-3.5 py-3 text-left text-sm font-semibold transition active:scale-[0.98]',
                                            'border-amber-500 bg-amber-50 text-amber-950 shadow-2xs' => $selected,
                                            'border-slate-200 bg-white text-slate-800 hover:border-amber-400 hover:bg-amber-50/40' => ! $selected,
                                        ])
                                    >
                                        <span>{{ $label }}</span>
                                        @if ($selected)
                                            <span class="text-amber-600">✓</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>

                    {{-- STEP 5: Duration, Notes & Quick Tags --}}
                    @elseif ($currentStep === 'notes')
                        <div class="space-y-4">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Question {{ $stepNumber }}</p>
                                <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">Call duration &amp; notes</h4>
                                <p class="mt-1 text-xs text-slate-500">
                                    @if ($connected)
                                        Write a quick summary of what was discussed (min. 10 characters).
                                    @else
                                        Add an optional note if needed, then continue.
                                    @endif
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div class="rounded-2xl border border-sky-200/80 bg-sky-50/70 p-3">
                                    <label class="text-[11px] font-bold uppercase tracking-wide text-sky-700" for="call-duration-minutes">Minutes</label>
                                    <input
                                        id="call-duration-minutes"
                                        type="number"
                                        min="0"
                                        max="600"
                                        inputmode="numeric"
                                        wire:model="logCallForm.duration_minutes"
                                        class="fi-crm-input mt-1.5 min-h-12 w-full rounded-xl border border-sky-200 bg-white text-center text-lg font-bold text-slate-950 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                        aria-label="Minutes"
                                    >
                                </div>
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3">
                                    <label class="text-[11px] font-bold uppercase tracking-wide text-slate-600" for="call-duration-seconds">Seconds</label>
                                    <input
                                        id="call-duration-seconds"
                                        type="number"
                                        min="0"
                                        max="59"
                                        inputmode="numeric"
                                        wire:model="logCallForm.duration_seconds"
                                        class="fi-crm-input mt-1.5 min-h-12 w-full rounded-xl border border-slate-200 bg-white text-center text-lg font-bold text-slate-950 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                                        aria-label="Seconds"
                                    >
                                </div>
                            </div>

                            <div>
                                <label class="text-sm font-semibold text-slate-800" for="call-notes">
                                    Call notes @if ($connected) <span class="text-rose-600">*</span> @else <span class="text-xs font-normal text-slate-400">(optional)</span> @endif
                                </label>
                                <textarea
                                    id="call-notes"
                                    wire:model="logCallForm.call_notes"
                                    rows="4"
                                    autofocus
                                    class="fi-crm-input mt-1.5 block min-h-[6.5rem] w-full resize-y rounded-2xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-950 focus:border-amber-500 focus:bg-white focus:outline-none sm:text-base"
                                    placeholder="What was discussed on the call…"
                                    @if ($connected) required minlength="10" @endif
                                ></textarea>
                            </div>

                            @if ($connected && $isLeadCall)
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Quick tags (optional)</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        @foreach (CallQuickTag::options() as $value => $label)
                                            @php $tagOn = in_array($value, $chosenTags, true); @endphp
                                            <button
                                                type="button"
                                                wire:click="toggleLogCallTag('{{ $value }}')"
                                                @class([
                                                    'inline-flex min-h-9 touch-manipulation items-center gap-1.5 rounded-full px-3 text-xs font-semibold transition',
                                                    'bg-amber-500 text-white shadow-2xs' => $tagOn,
                                                    'bg-slate-100 text-slate-700 ring-1 ring-slate-200 hover:bg-amber-50 hover:text-amber-800' => ! $tagOn,
                                                ])
                                            >
                                                <span>{{ $label }}</span>
                                                <span>{{ $tagOn ? '✓' : '+' }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                    {{-- STEP 6: Next Follow-Up (Calendly-style 2-Tap Day + Time Slot Picker) + Final Review --}}
                    @elseif ($currentStep === 'followup')
                        @php
                            $rawFollowUp = trim((string) ($logCallForm['next_followup_at'] ?? ''));
                            $selectedDate = null;
                            $selectedTime = null;
                            $formattedFollowUp = null;
                            $followUpRelative = null;

                            if ($rawFollowUp !== '') {
                                try {
                                    $parsedFollowUp = \Illuminate\Support\Carbon::parse($rawFollowUp);
                                    $selectedDate = $parsedFollowUp->format('Y-m-d');
                                    $selectedTime = $parsedFollowUp->format('H:i');
                                    $formattedFollowUp = $parsedFollowUp->format('D, d M · h:i A');
                                    if ($parsedFollowUp->isToday()) {
                                        $followUpRelative = 'Today';
                                    } elseif ($parsedFollowUp->isTomorrow()) {
                                        $followUpRelative = 'Tomorrow';
                                    } else {
                                        $followUpRelative = $parsedFollowUp->diffForHumans();
                                    }
                                } catch (\Throwable) {
                                }
                            }

                            $quickDays = [
                                ['label' => 'Today', 'sub' => now()->format('d M'), 'value' => now()->toDateString()],
                                ['label' => 'Tomorrow', 'sub' => now()->addDay()->format('d M'), 'value' => now()->addDay()->toDateString()],
                                ['label' => 'In 2 days', 'sub' => now()->addDays(2)->format('d M'), 'value' => now()->addDays(2)->toDateString()],
                                ['label' => 'Next week', 'sub' => now()->addDays(7)->format('d M'), 'value' => now()->addDays(7)->toDateString()],
                            ];
                            $quickDayValues = array_column($quickDays, 'value');
                            $isCustomDateSelected = $selectedDate !== null && ! in_array($selectedDate, $quickDayValues, true);

                            $timeSlots = [
                                ['label' => '10:00 AM', 'value' => '10:00'],
                                ['label' => '11:00 AM', 'value' => '11:00'],
                                ['label' => '12:30 PM', 'value' => '12:30'],
                                ['label' => '02:00 PM', 'value' => '14:00'],
                                ['label' => '04:00 PM', 'value' => '16:00'],
                                ['label' => '05:30 PM', 'value' => '17:30'],
                                ['label' => '07:00 PM', 'value' => '19:00'],
                                ['label' => 'In 2 hrs', 'value' => 'in_2_hours'],
                            ];
                            $timeSlotValues = array_column($timeSlots, 'value');
                            $isCustomTimeSelected = $selectedTime !== null && ! in_array($selectedTime, $timeSlotValues, true);
                        @endphp

                        <div class="space-y-4">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Final step</p>
                                <h4 class="mt-1 text-xl font-bold tracking-tight text-slate-950">Schedule next follow-up?</h4>
                                <p class="mt-1 text-xs text-slate-500">
                                    @if ($isEnrolledCall)
                                        Optional. Leave empty if no callback is needed — any date picked stays on Student Follow-ups.
                                    @elseif ($requiresLeadFollowUp)
                                        Required. Tap a day &amp; time slot (or keep the suggested time below).
                                    @else
                                        Optional. Tap a day &amp; time slot to bring this lead back to the call queue.
                                    @endif
                                </p>
                            </div>

                            {{-- Live Scheduled Preview Banner --}}
                            @if ($formattedFollowUp)
                                <div class="flex items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-3.5 py-2.5">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-2xs">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-xs font-bold text-emerald-950 sm:text-sm">{{ $formattedFollowUp }}</p>
                                            <p class="text-[11px] font-medium text-emerald-700">Scheduled · {{ $followUpRelative }}</p>
                                        </div>
                                    </div>
                                    @if (! $requiresLeadFollowUp)
                                        <button
                                            type="button"
                                            wire:click="clearFollowUp"
                                            class="shrink-0 rounded-full bg-white px-2.5 py-1 text-[11px] font-bold text-rose-700 ring-1 ring-rose-200 transition hover:bg-rose-50"
                                        >
                                            Clear
                                        </button>
                                    @endif
                                </div>
                            @else
                                <div class="flex items-center justify-between gap-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 px-3.5 py-2.5 text-xs font-medium text-slate-500">
                                    <span>
                                        @if ($requiresLeadFollowUp)
                                            Select a day &amp; time slot below <span class="text-rose-600">*</span>
                                        @else
                                            No callback scheduled — tap a day &amp; time below or save directly.
                                        @endif
                                    </span>
                                </div>
                            @endif

                            {{-- 1. Choose Day --}}
                            <div>
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">1. Choose day</span>
                                    <button
                                        type="button"
                                        wire:click="toggleCustomFollowUpDate"
                                        @class([
                                            'text-xs font-semibold transition hover:underline',
                                            'text-amber-700' => ($showCustomFollowUpDate ?? false) || $isCustomDateSelected,
                                            'text-slate-500 hover:text-amber-700' => ! (($showCustomFollowUpDate ?? false) || $isCustomDateSelected),
                                        ])
                                    >
                                        @if ($isCustomDateSelected)
                                            Other date ({{ \Illuminate\Support\Carbon::parse($selectedDate)->format('d M') }})
                                        @else
                                            {{ ($showCustomFollowUpDate ?? false) ? 'Hide calendar' : 'Other date' }}
                                        @endif
                                    </button>
                                </div>

                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @foreach ($quickDays as $day)
                                        @php $daySelected = $selectedDate === $day['value']; @endphp
                                        <button
                                            type="button"
                                            wire:click="pickFollowUpDate('{{ $day['value'] }}')"
                                            @class([
                                                'flex min-h-12 touch-manipulation flex-col items-center justify-center rounded-2xl border-2 px-2 py-2 text-center transition active:scale-[0.98]',
                                                'border-amber-500 bg-amber-50 text-amber-950 shadow-2xs' => $daySelected,
                                                'border-slate-200 bg-white text-slate-800 hover:border-amber-400 hover:bg-amber-50/40' => ! $daySelected,
                                            ])
                                        >
                                            <span class="text-xs font-bold leading-tight">{{ $day['label'] }}</span>
                                            <span @class([
                                                'mt-0.5 text-[11px] font-medium leading-tight',
                                                'text-amber-700' => $daySelected,
                                                'text-slate-500' => ! $daySelected,
                                            ])>{{ $day['sub'] }}</span>
                                        </button>
                                    @endforeach
                                </div>

                                @if (($showCustomFollowUpDate ?? false) || $isCustomDateSelected)
                                    <div class="mt-2">
                                        <input
                                            type="date"
                                            value="{{ $selectedDate ?? now()->addDay()->toDateString() }}"
                                            min="{{ now()->toDateString() }}"
                                            x-on:change="$wire.pickFollowUpDate($event.target.value)"
                                            class="min-h-11 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 text-sm font-semibold text-slate-900 focus:border-amber-500 focus:bg-white focus:outline-none"
                                            aria-label="Custom follow-up date"
                                        >
                                    </div>
                                @endif
                            </div>

                            {{-- 2. Choose Time Slot --}}
                            <div>
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">2. Choose time</span>
                                    <button
                                        type="button"
                                        wire:click="toggleCustomFollowUpTime"
                                        @class([
                                            'text-xs font-semibold transition hover:underline',
                                            'text-amber-700' => ($showCustomFollowUpTime ?? false) || $isCustomTimeSelected,
                                            'text-slate-500 hover:text-amber-700' => ! (($showCustomFollowUpTime ?? false) || $isCustomTimeSelected),
                                        ])
                                    >
                                        @if ($isCustomTimeSelected)
                                            Custom ({{ \Illuminate\Support\Carbon::createFromFormat('H:i', $selectedTime)->format('h:i A') }})
                                        @else
                                            {{ ($showCustomFollowUpTime ?? false) ? 'Hide custom time' : 'Custom time' }}
                                        @endif
                                    </button>
                                </div>

                                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @foreach ($timeSlots as $slot)
                                        @php $slotSelected = $slot['value'] !== 'in_2_hours' && $selectedTime === $slot['value']; @endphp
                                        <button
                                            type="button"
                                            wire:click="pickFollowUpTime('{{ $slot['value'] }}')"
                                            @class([
                                                'inline-flex min-h-10 touch-manipulation items-center justify-center rounded-xl border-2 px-2 py-2 text-xs font-bold transition active:scale-[0.98]',
                                                'border-amber-500 bg-amber-500 text-white shadow-2xs' => $slotSelected,
                                                'border-sky-200 bg-sky-50 text-sky-900 hover:border-sky-400 hover:bg-sky-100' => $slot['value'] === 'in_2_hours',
                                                'border-slate-200 bg-white text-slate-700 hover:border-amber-400 hover:bg-amber-50/40' => ! $slotSelected && $slot['value'] !== 'in_2_hours',
                                            ])
                                        >
                                            {{ $slot['label'] }}
                                        </button>
                                    @endforeach
                                </div>

                                @if (($showCustomFollowUpTime ?? false) || $isCustomTimeSelected)
                                    <div class="mt-2">
                                        <input
                                            type="time"
                                            value="{{ $selectedTime ?? '11:00' }}"
                                            x-on:change="$wire.pickFollowUpTime($event.target.value)"
                                            class="min-h-11 w-full rounded-xl border border-slate-300 bg-slate-50 px-3 text-sm font-semibold text-slate-900 focus:border-amber-500 focus:bg-white focus:outline-none"
                                            aria-label="Custom follow-up time"
                                        >
                                    </div>
                                @endif
                            </div>

                            {{-- Compact Review Card so staff see everything before saving --}}
                            @if (filled($logCallForm['call_notes'] ?? null))
                                <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-3.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Note summary</span>
                                        <button type="button" wire:click="goToLogCallStep('notes')" class="text-xs font-semibold text-amber-700 hover:underline">Edit</button>
                                    </div>
                                    <p class="mt-1 line-clamp-3 text-xs leading-relaxed text-slate-700">{{ $logCallForm['call_notes'] }}</p>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- Sticky Footer Navigation --}}
                <div class="shrink-0 flex items-center gap-2.5 border-t border-slate-100 bg-white px-5 py-3.5 pb-[max(0.875rem,env(safe-area-inset-bottom))] sm:px-6">
                    @if ($isFirstStep)
                        <button
                            type="button"
                            wire:click="closeLogCallModal"
                            class="inline-flex min-h-12 flex-1 items-center justify-center rounded-2xl border border-slate-200 bg-white text-sm font-bold text-slate-700 transition hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                    @else
                        <button
                            type="button"
                            wire:click="prevLogCallStep"
                            class="inline-flex min-h-12 items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white px-5 text-sm font-bold text-slate-700 transition hover:bg-slate-50"
                        >
                            <span aria-hidden="true">←</span>
                            <span>Back</span>
                        </button>
                    @endif

                    @if ($isLastStep)
                        <button
                            type="submit"
                            class="inline-flex min-h-12 flex-1 items-center justify-center rounded-2xl bg-emerald-600 px-5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-500 active:scale-[0.99]"
                        >
                            @if (($logCallModalMode ?? 'queue') === 'queue')
                                Save &amp; next lead
                            @else
                                Save call log
                            @endif
                        </button>
                    @elseif ($currentStepHasAnswer)
                        <button
                            type="button"
                            wire:click="nextLogCallStep"
                            class="inline-flex min-h-12 flex-1 items-center justify-center gap-1.5 rounded-2xl bg-amber-500 px-5 text-sm font-bold text-white shadow-sm transition hover:bg-amber-600 active:scale-[0.99]"
                        >
                            <span>Next</span>
                            <span aria-hidden="true">→</span>
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endif

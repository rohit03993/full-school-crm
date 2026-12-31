@if ($canSendWhatsApp ?? false)
    @php
        $whatsappSendHistory = $whatsappSendHistory ?? [
            'eligible_now' => 0,
            'has_prior_class_send' => false,
            'button_label' => 'Queue WhatsApp to all students with marks',
            'sends' => [],
            'individual_sends' => [],
        ];
        $whatsappSends = $whatsappSendHistory['sends'] ?? [];
        $individualSends = $whatsappSendHistory['individual_sends'] ?? [];
    @endphp
    <div class="mt-6 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <div class="border-b border-gray-100 px-4 py-4 dark:border-white/10 sm:px-6">
            <h3 class="text-base font-bold text-gray-950 dark:text-white">Send marks via WhatsApp</h3>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                Queues the Automations exam-marks template to every student with marks and a mobile number. Publish and PDF do not send this.
            </p>
        </div>

        <div class="grid gap-4 p-4 sm:p-6">
            @if (filled($defaultMarksTemplateName ?? null))
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    Template: <strong>{{ $defaultMarksTemplateName }}</strong>
                    @if (filled($examMarksAutomationsUrl ?? null))
                        —
                        <a href="{{ $examMarksAutomationsUrl }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">Change on Automations → Exam marks</a>
                    @endif
                </p>
            @else
                <p class="text-sm text-danger-700 dark:text-danger-300">
                    No exam-marks template is set.
                    @if (filled($examMarksAutomationsUrl ?? null))
                        <a href="{{ $examMarksAutomationsUrl }}" class="font-semibold underline">Pick test_marks on Automations → Exam marks</a>
                        , or choose one below.
                    @endif
                </p>
                <x-crm.select-input label="WhatsApp template" for="{{ $whatsappTemplateInputId ?? 'wa-template' }}" wire:model="whatsappTemplateId">
                    <option value="">Select template…</option>
                    @foreach ($whatsappTemplateOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </x-crm.select-input>
            @endif

            @if ($whatsappSends !== [] || $individualSends !== [])
                <div class="rounded-xl bg-gray-50 px-3 py-3 text-sm text-gray-700 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Messages sent for this exam</p>
                    <p class="mt-1">
                        Eligible students with marks and mobile numbers:
                        <span class="font-semibold text-gray-950 dark:text-white">{{ $whatsappSendHistory['eligible_now'] }}</span>
                    </p>
                    @if ($whatsappSends !== [])
                        <ul class="mt-2 space-y-1.5">
                            @foreach ($whatsappSends as $send)
                                <li>
                                    <span class="font-semibold text-gray-950 dark:text-white">{{ $send['staff_name'] }}</span>
                                    · {{ $send['at'] }}
                                    · {{ $send['result_line'] }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($individualSends !== [])
                        <p class="mt-2 text-xs font-semibold text-gray-600 dark:text-gray-300">Individual student sends ({{ count($individualSends) }}):</p>
                        <ul class="mt-1 space-y-1 text-xs">
                            @foreach ($individualSends as $send)
                                <li>
                                    <span class="font-semibold text-gray-950 dark:text-white">{{ $send['staff_name'] }}</span>
                                    · {{ $send['name'] ?? 'Student' }}
                                    · {{ $send['at'] }}
                                    · {{ $send['result_line'] }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <button
                type="button"
                @if ($whatsappSendHistory['has_prior_class_send'] ?? false)
                    wire:click="askDuplicateExamSend"
                @else
                    wire:click="queueWhatsAppCampaign"
                @endif
                wire:loading.attr="disabled"
                wire:target="queueWhatsAppCampaign,askDuplicateExamSend,confirmDuplicateExamSend"
                class="justify-self-start rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-500 disabled:cursor-wait disabled:opacity-70"
            >
                <span wire:loading.remove wire:target="queueWhatsAppCampaign,askDuplicateExamSend,confirmDuplicateExamSend">{{ $whatsappSendHistory['button_label'] }}</span>
                <span wire:loading wire:target="queueWhatsAppCampaign,askDuplicateExamSend,confirmDuplicateExamSend">Sending… please wait. Do not click again.</span>
            </button>
            @if (filled($sendReportUrl ?? null))
                <a href="{{ $sendReportUrl }}" class="text-sm font-semibold text-primary-600 hover:underline dark:text-primary-400">Who sent these messages</a>
            @endif
            <p class="text-xs text-gray-500 dark:text-gray-400">
                One click starts the send. Wait until the progress page opens.
            </p>
        </div>
    </div>

    @if ($showDuplicateExamWarning ?? false)
        <div
            class="fixed inset-0 z-50 flex items-end justify-center bg-gray-950/60 p-0 sm:items-center sm:p-6"
            wire:click.self="cancelDuplicateExamSend"
        >
            <div class="w-full max-w-lg overflow-hidden rounded-t-2xl bg-white shadow-2xl dark:bg-gray-900 sm:rounded-2xl">
                <div class="border-b border-amber-100 bg-amber-50 px-4 py-4 dark:border-amber-500/20 dark:bg-amber-500/10 sm:px-5">
                    <h3 class="text-lg font-bold text-gray-950 dark:text-white">These marks were already sent</h3>
                    <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">Sending again is a duplicate. Parents may get the same marks twice. Do not send again unless a parent did not receive it.</p>
                </div>
                <div class="flex flex-wrap gap-2 px-4 py-4 sm:px-5">
                    <button
                        type="button"
                        wire:click="cancelDuplicateExamSend"
                        class="rounded-xl bg-gray-900 px-4 py-3 text-sm font-semibold text-white hover:bg-gray-700 dark:bg-white dark:text-gray-900"
                    >
                        Go back
                    </button>
                    <button
                        type="button"
                        wire:click="confirmDuplicateExamSend"
                        wire:loading.attr="disabled"
                        wire:target="confirmDuplicateExamSend,queueWhatsAppCampaign"
                        class="rounded-xl border border-amber-400 bg-white px-4 py-3 text-sm font-semibold text-amber-800 hover:bg-amber-50 dark:border-amber-500/40 dark:bg-transparent dark:text-amber-200"
                    >
                        <span wire:loading.remove wire:target="confirmDuplicateExamSend,queueWhatsAppCampaign">Send again anyway</span>
                        <span wire:loading wire:target="confirmDuplicateExamSend,queueWhatsAppCampaign">Sending… please wait</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
@endif

@php
    $buttons = $chatButtons ?? [];
    $answerTypes = [
        'short_text' => 'Short answer',
        'note' => 'Longer note',
        'date' => 'A date',
        'mobile' => '10 digit mobile',
        'choices' => 'They pick one',
        'course_list' => 'They pick a course',
    ];
    $saveAsLabels = [
        'reply' => 'Keep it in the chat notes',
        'child_name' => "Child's name on the lead",
        'father_name' => "Father's name on the lead",
        'date_of_birth' => 'Date of birth on the lead',
        'gender' => 'Gender on the lead',
        'course' => 'Course on the lead',
    ];
    $saveAsForType = [
        'short_text' => ['reply', 'child_name', 'father_name'],
        'date' => ['reply', 'date_of_birth'],
        'course_list' => ['reply', 'course'],
        'choices' => ['reply', 'gender'],
    ];
    $leadLabels = [
        'child_name' => "Child's name",
        'father_name' => "Father's name",
        'date_of_birth' => 'Date of birth',
        'gender' => 'Gender',
        'course' => 'Course',
    ];
    $leadFilled = [];
    foreach ($buttons as $button) {
        if (($button['action'] ?? '') === 'handoff') {
            continue;
        }
        foreach ($button['questions'] ?? [] as $question) {
            $savesAs = (string) ($question['saves_as'] ?? 'reply');
            if (isset($leadLabels[$savesAs])) {
                $leadFilled[$savesAs] = $leadLabels[$savesAs];
            }
        }
    }
@endphp

<button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
<div class="crm-flow__work">
    <div style="display:flex; flex-direction:column; gap:0.75rem;">
        <section class="crm-flow__step">
            <span class="crm-flow__step-no">1</span>
            <div>
                <h3>Parent types this word</h3>
                <p>One word, letters and numbers. The word visit already books a campus visit.</p>
                <label>
                    <span class="crm-flow__label">Word</span>
                    <input type="text" wire:model.live.debounce.300ms="flowWord" maxlength="20" placeholder="admission" class="crm-flow__field" />
                </label>
                <label style="display:block; margin-top:0.65rem;">
                    <span class="crm-flow__label">Name on this page</span>
                    <input type="text" wire:model.live.debounce.300ms="flowName" maxlength="80" placeholder="Admission enquiry" class="crm-flow__field" />
                </label>
            </div>
        </section>
        <section class="crm-flow__step">
            <span class="crm-flow__step-no">2</span>
            <div>
                <h3>First message</h3>
                <p>WhatsApp sends this, with the buttons under it.</p>
                <label>
                    <span class="crm-flow__label">Message</span>
                    <textarea wire:model.live.debounce.300ms="chatWelcome" rows="2" maxlength="500" class="crm-flow__field"></textarea>
                </label>
            </div>
        </section>
        @foreach ($buttons as $index => $button)
            <section class="crm-flow__step" wire:key="b-{{ $button['key'] ?? $index }}">
                <span class="crm-flow__step-no">{{ $index + 3 }}</span>
                <div>
                    <h3>Button {{ $index + 1 }}</h3>
                    <label>
                        <span class="crm-flow__label">Button text, up to 20 letters</span>
                        <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $index }}.title" maxlength="20" placeholder="Admission" class="crm-flow__field" />
                    </label>
                    <label style="display:block; margin-top:0.65rem;">
                        <span class="crm-flow__label">When they tap it</span>
                        <select wire:model.live="chatButtons.{{ $index }}.action" class="crm-flow__field">
                            <option value="questions">Ask questions</option>
                            <option value="handoff">Talk to office</option>
                        </select>
                    </label>
                    @if (($button['action'] ?? '') === 'handoff')
                        <label style="display:block; margin-top:0.65rem;">
                            <span class="crm-flow__label">Message, then staff reply in the inbox</span>
                            <textarea wire:model.live.debounce.300ms="chatButtons.{{ $index }}.handoff_message" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                        </label>
                        <p class="crm-flow__locked">Staff get a bell. This button does not create a lead.</p>
                    @else
                        @foreach ($button['questions'] ?? [] as $questionIndex => $question)
                            <div class="crm-flow__question" wire:key="q-{{ $question['key'] ?? $questionIndex }}">
                                <label>
                                    <span class="crm-flow__label">Question {{ $questionIndex + 1 }}</span>
                                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.label" maxlength="80" placeholder="Your name" class="crm-flow__field" />
                                </label>
                                <label style="display:block; margin-top:0.65rem;">
                                    <span class="crm-flow__label">How they answer</span>
                                    <select wire:model.live="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.field_type" class="crm-flow__field">
                                        @foreach ($answerTypes as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                @if (($question['field_type'] ?? '') === 'choices')
                                    <label style="display:block; margin-top:0.65rem;">
                                        <span class="crm-flow__label">Up to 3 options, one on each line</span>
                                        <textarea wire:model.live.debounce.300ms="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.choices" rows="3" class="crm-flow__field" placeholder="{{ ($question['saves_as'] ?? '') === 'gender' ? "Male\nFemale\nOther" : "Class 8\nClass 9" }}"></textarea>
                                    </label>
                                @endif
                                @if (isset($saveAsForType[$question['field_type'] ?? '']))
                                    <label style="display:block; margin-top:0.65rem;">
                                        <span class="crm-flow__label">Where this answer goes</span>
                                        <select wire:model.live="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.saves_as" class="crm-flow__field">
                                            @foreach ($saveAsForType[$question['field_type']] as $savesAs)
                                                <option value="{{ $savesAs }}">{{ $saveAsLabels[$savesAs] }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    @if (($question['saves_as'] ?? 'reply') !== 'reply')
                                        <p class="crm-flow__locked">The parent must answer this. It is written on the lead.</p>
                                    @endif
                                @endif
                                @if (($question['saves_as'] ?? 'reply') === 'reply')
                                    <label class="crm-flow__check">
                                        <input type="checkbox" wire:model.live="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.is_required" />
                                        They must answer this
                                    </label>
                                @endif
                                <div class="crm-flow__row">
                                    <button type="button" class="crm-flow__mini" wire:click="removeChatQuestion({{ $index }}, {{ $questionIndex }})">Remove question</button>
                                </div>
                            </div>
                        @endforeach
                        @php
                            $usedLeadFields = collect($button['questions'] ?? [])->pluck('saves_as')->all();
                        @endphp
                        <div class="crm-flow__row">
                            <button type="button" class="crm-flow__ghost" wire:click="addChatQuestion({{ $index }})" @disabled(count($button['questions'] ?? []) >= 8)>Add a question</button>
                            @if (! in_array('father_name', $usedLeadFields, true))
                                <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion({{ $index }}, 'father_name')" @disabled(count($button['questions'] ?? []) >= 8)>Add father's name</button>
                            @endif
                            @if (! in_array('date_of_birth', $usedLeadFields, true))
                                <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion({{ $index }}, 'date_of_birth')" @disabled(count($button['questions'] ?? []) >= 8)>Add date of birth</button>
                            @endif
                            @if (! in_array('course', $usedLeadFields, true))
                                <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion({{ $index }}, 'course')" @disabled(count($button['questions'] ?? []) >= 8)>Add course</button>
                            @endif
                        </div>
                    @endif
                    @if (count($buttons) > 1)
                        <div class="crm-flow__row">
                            <button type="button" class="crm-flow__mini" wire:click="removeChatButton({{ $index }})">Remove button</button>
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
        <div class="crm-flow__actions">
            <button type="button" class="crm-flow__ghost" wire:click="addChatButton" @disabled(count($buttons) >= 3)>Add a button</button>
            <span class="crm-flow__count">{{ count($buttons) }} of 3 buttons</span>
        </div>
        <section class="crm-flow__step">
            <span class="crm-flow__step-no">{{ count($buttons) + 3 }}</span>
            <div>
                <h3>After the last answer</h3>
                <label>
                    <span class="crm-flow__label">Thank-you message</span>
                    <textarea wire:model.live.debounce.300ms="chatThanks" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                </label>
                <label style="display:block; margin-top:0.65rem;">
                    <span class="crm-flow__label">If they type something else instead of tapping</span>
                    <textarea wire:model.live.debounce.300ms="chatFallback" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                </label>
            </div>
        </section>
        <div class="crm-flow__actions crm-flow__savebar">
            <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish" class="crm-flow__btn">
                <span wire:loading.remove wire:target="publish">Put this on WhatsApp</span>
                <span wire:loading wire:target="publish">Turning on…</span>
            </button>
            <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost">
                <span wire:loading.remove wire:target="save">Save here only</span>
                <span wire:loading wire:target="save">Saving…</span>
            </button>
        </div>
    </div>
    <aside class="crm-flow__preview">
        <div class="crm-flow__phone">
            <p class="crm-flow__phone-title">What the parent sees</p>
            <p class="crm-flow__bubble crm-flow__bubble--them">{{ trim((string) ($flowWord ?? '')) !== '' ? $flowWord : 'their word' }}</p>
            <p class="crm-flow__bubble crm-flow__bubble--us">
                {{ trim((string) ($chatWelcome ?? '')) !== '' ? $chatWelcome : 'First message' }}
                @foreach ($buttons as $button)
                    <small>{{ trim((string) ($button['title'] ?? '')) !== '' ? $button['title'] : 'Button' }}</small>
                @endforeach
            </p>
            @foreach ($buttons as $button)
                @if (($button['action'] ?? '') === 'handoff')
                    @continue
                @endif
                @foreach (array_slice($button['questions'] ?? [], 0, 2) as $question)
                    @if (trim((string) ($question['label'] ?? '')) === '')
                        @continue
                    @endif
                    <p class="crm-flow__bubble crm-flow__bubble--us">{{ $question['label'] }}</p>
                @endforeach
                @break
            @endforeach
            <p class="crm-flow__bubble crm-flow__bubble--us">{{ trim((string) ($chatThanks ?? '')) !== '' ? $chatThanks : 'Thank you' }}</p>
        </div>
        <div class="crm-flow__lead">
            <h3>What the office gets</h3>
            @if ($leadFilled === [])
                <p>The lead name stays “WhatsApp lead” until one answer is marked as the child's name.</p>
            @else
                <ul>
                    @foreach ($leadFilled as $label)
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
            @endif
            <p style="margin-top:0.45rem;">A finished chat is under All leads and on this card. Talk to office only rings the bell.</p>
        </div>
    </aside>
</div>

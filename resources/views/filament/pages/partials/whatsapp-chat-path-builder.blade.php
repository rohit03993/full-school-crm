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
@endphp

@php
    $openIndex = (int) ($previewButton ?? 0);
    $previewIndex = isset($buttons[$openIndex]) ? $openIndex : 0;
    $preview = is_array($buttons[$previewIndex] ?? null) ? $buttons[$previewIndex] : [];
    $previewAction = (string) ($preview['action'] ?? '');
    $previewWord = trim((string) ($flowWord ?? ''));
    $previewWelcome = trim((string) ($chatWelcome ?? ''));
    $previewThanks = trim((string) ($chatThanks ?? ''));
    $previewLead = [];
    if ($previewAction !== 'handoff') {
        foreach (is_array($preview['questions'] ?? null) ? $preview['questions'] : [] as $question) {
            if (! is_array($question)) {
                continue;
            }
            $savesAs = (string) ($question['saves_as'] ?? 'reply');
            if (isset($leadLabels[$savesAs])) {
                $previewLead[$savesAs] = $leadLabels[$savesAs];
            }
        }
    }
@endphp

<button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
<div class="crm-flow__work">
    <div class="crm-map">
        <section class="crm-flow__step">
            <span class="crm-flow__step-no">1</span>
            <div>
                <h3>The word the parent types</h3>
                <div class="crm-map__pair">
                    <label>
                        <span class="crm-flow__label">Word</span>
                        <input type="text" wire:model.live.debounce.300ms="flowWord" maxlength="20" placeholder="admission" class="crm-flow__field" />
                    </label>
                    <label>
                        <span class="crm-flow__label">Name for your team</span>
                        <input type="text" wire:model.live.debounce.300ms="flowName" maxlength="80" placeholder="Admission enquiry" class="crm-flow__field" />
                    </label>
                </div>
                <p class="crm-flow__locked">One word. Use the same word on a template button. Visit is already used. Parents do not see the team name.</p>
            </div>
        </section>
        <div class="crm-map__line"><span>WhatsApp then sends</span></div>
        <section class="crm-flow__step">
            <span class="crm-flow__step-no">2</span>
            <div>
                <h3>First message</h3>
                <label>
                    <span class="crm-flow__label">They see this, then the buttons</span>
                    <textarea wire:model.live.debounce.300ms="chatWelcome" rows="2" maxlength="500" class="crm-flow__field"></textarea>
                </label>
            </div>
        </section>
        <div class="crm-map__line"><span>They tap one button</span></div>
        <div class="crm-map__paths">
            @foreach ($buttons as $index => $button)
                @php
                    $pathTitle = trim((string) ($button['title'] ?? ''));
                    $pathTitle = $pathTitle !== '' ? $pathTitle : 'Button '.($index + 1);
                    $pathOpen = $openIndex === $index;
                    if (($button['action'] ?? '') === 'handoff') {
                        $pathSummary = 'Staff get a bell. This button does not create a lead.';
                    } else {
                        $pathSteps = [];
                        foreach ($button['questions'] ?? [] as $pathQuestion) {
                            $pathLabel = trim((string) ($pathQuestion['label'] ?? ''));
                            if ($pathLabel !== '') {
                                $pathSteps[] = $pathLabel;
                            }
                        }
                        $pathSummary = $pathSteps !== [] ? 'Then '.implode(' → ', $pathSteps) : 'Then a question opens';
                    }
                @endphp
                <section class="crm-map__path {{ $pathOpen ? 'is-on' : '' }}" wire:key="b-{{ $button['key'] ?? $index }}">
                    <button type="button" class="crm-map__acc" wire:click="previewChatButton({{ $index }})">
                        <span class="crm-map__no">{{ $index + 1 }}</span>
                        <span class="crm-map__acc-copy">
                            <strong>If they tap {{ $pathTitle }}</strong>
                            <small>{{ $pathSummary }}</small>
                        </span>
                        <em>{{ $pathOpen ? 'Hide' : 'Open' }}</em>
                    </button>
                    @if ($pathOpen)
                    <div class="crm-map__body">
                        <div class="crm-map__pair">
                            <label>
                                <span class="crm-flow__label">Text on the button, up to 20 letters</span>
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $index }}.title" maxlength="20" placeholder="Admission" class="crm-flow__field" />
                            </label>
                            <label>
                                <span class="crm-flow__label">When they tap it</span>
                                <select wire:model.live="chatButtons.{{ $index }}.action" class="crm-flow__field">
                                    <option value="questions">Ask the next question</option>
                                    <option value="handoff">Tell the office</option>
                                </select>
                            </label>
                        </div>
                    <p class="crm-map__then">Then this opens</p>
                    @if (($button['action'] ?? '') === 'handoff')
                        <label class="crm-map__stack">
                            <span class="crm-flow__label">Message, then staff reply in the inbox</span>
                            <textarea wire:model.live.debounce.300ms="chatButtons.{{ $index }}.handoff_message" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                        </label>
                        <p class="crm-flow__locked">Staff get a bell. This button does not create a lead.</p>
                    @else
                        @foreach ($button['questions'] ?? [] as $questionIndex => $question)
                            @if ($questionIndex > 0)
                                <p class="crm-map__then">Then</p>
                            @endif
                            <div class="crm-flow__question" wire:key="q-{{ $question['key'] ?? $questionIndex }}">
                                <div class="crm-map__qhead">
                                    <strong>Question {{ $questionIndex + 1 }}</strong>
                                    <button type="button" class="crm-flow__mini" wire:click="removeChatQuestion({{ $index }}, {{ $questionIndex }})">Remove question</button>
                                </div>
                                <div class="crm-map__pair">
                                    <label>
                                        <span class="crm-flow__label">What you ask</span>
                                        <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.label" maxlength="80" placeholder="Your name" class="crm-flow__field" />
                                    </label>
                                    <label>
                                        <span class="crm-flow__label">How they answer</span>
                                        <select wire:model.live="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.field_type" class="crm-flow__field">
                                            @foreach ($answerTypes as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                </div>
                                @if (($question['field_type'] ?? '') === 'choices')
                                    <label class="crm-map__stack">
                                        <span class="crm-flow__label">Up to 3 options, one on each line</span>
                                        <textarea wire:model.live.debounce.300ms="chatButtons.{{ $index }}.questions.{{ $questionIndex }}.choices" rows="3" class="crm-flow__field" placeholder="{{ ($question['saves_as'] ?? '') === 'gender' ? "Male\nFemale\nOther" : "Class 8\nClass 9" }}"></textarea>
                                    </label>
                                @endif
                                @if (isset($saveAsForType[$question['field_type'] ?? '']))
                                    <label class="crm-map__stack">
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
                            </div>
                        @endforeach
                        @php
                            $questionCount = count($button['questions'] ?? []);
                            $usedLeadFields = collect($button['questions'] ?? [])->pluck('saves_as')->all();
                        @endphp
                        @if ($questionCount < 8)
                            <div class="crm-map__add">
                                <button type="button" class="crm-flow__ghost" wire:click="addChatQuestion({{ $index }})">Add a question</button>
                                @if (! in_array('father_name', $usedLeadFields, true))
                                    <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion({{ $index }}, 'father_name')">Add father's name</button>
                                @endif
                                @if (! in_array('date_of_birth', $usedLeadFields, true))
                                    <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion({{ $index }}, 'date_of_birth')">Add date of birth</button>
                                @endif
                                @if (! in_array('course', $usedLeadFields, true))
                                    <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion({{ $index }}, 'course')">Add course</button>
                                @endif
                                <span class="crm-flow__count">{{ $questionCount }} of 8</span>
                            </div>
                        @else
                            <p class="crm-map__limit">One button can ask 8 questions. Remove one to add another.</p>
                        @endif
                    @endif
                    @if (($button['action'] ?? '') !== 'handoff')
                        <p class="crm-map__then">After the last answer</p>
                        <div class="crm-map__end">{{ trim((string) ($chatThanks ?? '')) !== '' ? $chatThanks : 'Thank you' }}</div>
                    @endif
                    @if (count($buttons) > 1)
                        <div class="crm-flow__row">
                            <button type="button" class="crm-flow__mini" wire:click="removeChatButton({{ $index }})">Remove button</button>
                        </div>
                    @endif
                    </div>
                    @endif
                </section>
            @endforeach
        </div>
        @if (count($buttons) < 3)
            <div class="crm-map__add">
                <button type="button" class="crm-flow__ghost" wire:click="addChatButton">Add a button</button>
                <span class="crm-flow__count">{{ count($buttons) }} of 3</span>
            </div>
        @else
            <p class="crm-map__limit">WhatsApp allows 3 buttons. Open one and remove it to add a different button.</p>
        @endif
        <div class="crm-map__line"><span>Shared ending</span></div>
        <section class="crm-flow__step">
            <span class="crm-flow__step-no">3</span>
            <div>
                <h3>After the last answer</h3>
                <div class="crm-map__pair">
                    <label>
                        <span class="crm-flow__label">Thank-you message</span>
                        <textarea wire:model.live.debounce.300ms="chatThanks" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                    </label>
                    <label>
                        <span class="crm-flow__label">If they type instead of tapping</span>
                        <textarea wire:model.live.debounce.300ms="chatFallback" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                    </label>
                </div>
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
        <div class="crm-wa">
            <div class="crm-wa__top">
                <span class="crm-wa__dot"></span>
                <div>
                    <strong>School</strong>
                    <small>What the parent sees</small>
                </div>
            </div>
            <div class="crm-wa__chat">
                <p class="crm-wa__msg crm-wa__msg--parent">{{ $previewWord !== '' ? $previewWord : 'their word' }}</p>
                <div class="crm-wa__block">
                    <p class="crm-wa__msg crm-wa__msg--school">{{ $previewWelcome !== '' ? $previewWelcome : 'First message' }}</p>
                    <div class="crm-wa__taps">
                        @foreach ($buttons as $index => $button)
                            <button type="button" wire:click="previewChatButton({{ $index }})" class="{{ $index === $previewIndex ? 'is-on' : '' }}">
                                {{ trim((string) ($button['title'] ?? '')) !== '' ? $button['title'] : 'Button '.($index + 1) }}
                            </button>
                        @endforeach
                    </div>
                </div>
                @if ($previewAction === 'handoff')
                    <p class="crm-wa__msg crm-wa__msg--school">{{ trim((string) ($preview['handoff_message'] ?? '')) !== '' ? $preview['handoff_message'] : 'Please wait. The office will reply in this chat.' }}</p>
                    <p class="crm-wa__msg crm-wa__msg--school">Then the office gets a bell.</p>
                @else
                    @php $shownQuestion = false; @endphp
                    @foreach (is_array($preview['questions'] ?? null) ? $preview['questions'] : [] as $question)
                        @if (trim((string) ($question['label'] ?? '')) === '')
                            @continue
                        @endif
                        @php $shownQuestion = true; @endphp
                        <p class="crm-wa__msg crm-wa__msg--school">{{ $question['label'] }}</p>
                        @if (($question['field_type'] ?? '') === 'choices')
                            @php
                                $choiceLines = array_values(array_filter(array_map(
                                    static fn (string $line): string => trim($line),
                                    preg_split('/\r\n|\r|\n/', (string) ($question['choices'] ?? '')) ?: [],
                                )));
                            @endphp
                            @if ($choiceLines !== [])
                                <div class="crm-wa__block">
                                    <div class="crm-wa__taps crm-wa__taps--quiet">
                                        @foreach (array_slice($choiceLines, 0, 3) as $choice)
                                            <button type="button" tabindex="-1">{{ $choice }}</button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endif
                    @endforeach
                    @if (! $shownQuestion)
                        <p class="crm-wa__msg crm-wa__msg--school">Add a question on the left.</p>
                    @endif
                    <p class="crm-wa__msg crm-wa__msg--school">{{ $previewThanks !== '' ? $previewThanks : 'Thank you' }}</p>
                @endif
            </div>
            <p class="crm-wa__hint">Tap a button to see only that path.</p>
        </div>
        <div class="crm-flow__lead">
            <h3>What the office gets</h3>
            @if ($previewAction === 'handoff')
                <p>Staff get a bell. This button does not create a lead.</p>
            @elseif ($previewLead === [])
                <p>The lead name stays “WhatsApp lead” until one answer is marked as the child's name.</p>
            @else
                <ul>
                    @foreach ($previewLead as $label)
                        <li>{{ $label }}</li>
                    @endforeach
                </ul>
                <p style="margin-top:0.45rem;">These answers are saved on the lead. The button they tapped is written in the note.</p>
            @endif
        </div>
    </aside>
</div>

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
    $previewNest = trim((string) ($previewNest ?? ''));
    $previewChain = [];
    $previewNode = is_array($buttons[$previewIndex] ?? null) ? $buttons[$previewIndex] : [];
    $previewRest = $previewNest;
    $previewPrefix = '';
    while ($previewNode !== []) {
        $previewChain[] = ['node' => $previewNode, 'prefix' => $previewPrefix];
        if (($previewNode['action'] ?? '') !== 'menu' || $previewRest === '') {
            break;
        }
        $previewBits = explode('.', $previewRest, 2);
        $previewChild = (int) ($previewBits[0] ?? 0);
        $previewRest = (string) ($previewBits[1] ?? '');
        $previewChildren = is_array($previewNode['buttons'] ?? null) ? $previewNode['buttons'] : [];
        if (! isset($previewChildren[$previewChild]) || ! is_array($previewChildren[$previewChild])) {
            break;
        }
        $previewPrefix = $previewPrefix === '' ? (string) $previewChild : $previewPrefix.'.'.$previewChild;
        $previewNode = $previewChildren[$previewChild];
    }
    $preview = $previewChain === [] ? [] : $previewChain[array_key_last($previewChain)]['node'];
    $previewAction = (string) ($preview['action'] ?? '');
    $previewMenus = array_values(array_filter(
        $previewChain,
        static fn (array $step): bool => ($step['node']['action'] ?? '') === 'menu',
    ));
    $previewWord = trim((string) ($flowWord ?? ''));
    $previewWelcome = trim((string) ($chatWelcome ?? ''));
    $previewThanks = trim((string) ($chatThanks ?? ''));
    $previewLead = [];
    if ($previewAction === 'questions') {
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

<div class="crm-flow__topbar">
    <div class="crm-flow__topbar-left">
        <button type="button" wire:click="builderBack" class="crm-flow__back">← Back</button>
        <h2 class="crm-flow__topbar-title">{{ trim((string) ($flowName ?? '')) !== '' ? $flowName : 'New WhatsApp flow' }}</h2>
        @if ($previewWord !== '')
            <span class="crm-flow__chip">{{ $previewWord }}</span>
        @endif
    </div>
    <div class="crm-flow__actions">
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost">
            <span wire:loading.remove wire:target="save">Save here only</span>
            <span wire:loading wire:target="save">Saving…</span>
        </button>
        <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish" class="crm-flow__btn">
            <span wire:loading.remove wire:target="publish">Put this on WhatsApp</span>
            <span wire:loading wire:target="publish">Turning on…</span>
        </button>
    </div>
</div>

@if ($previewChain !== [])
    <div class="crm-flow__crumbs" aria-label="Current editing path">
        <span class="crm-flow__crumb-label">Editing path</span>
        <span class="crm-flow__chip">{{ $previewWord !== '' ? $previewWord : 'word' }}</span>
        @foreach ($previewChain as $chainIndex => $chainStep)
            @php
                $crumbTitle = trim((string) ($chainStep['node']['title'] ?? ''));
                $crumbTitle = $crumbTitle !== '' ? $crumbTitle : 'Button';
                $isCurrentCrumb = $chainIndex === array_key_last($previewChain);
            @endphp
            <span class="crm-flow__crumb-sep" aria-hidden="true">→</span>
            @if ($isCurrentCrumb)
                <span class="crm-flow__crumb-btn is-current">{{ $crumbTitle }}</span>
            @elseif ($chainIndex === 0)
                <button type="button" wire:click="previewChatButton({{ $previewIndex }})" class="crm-flow__crumb-btn">{{ $crumbTitle }}</button>
            @else
                <button type="button" wire:click="previewNext('{{ $chainStep['prefix'] }}')" class="crm-flow__crumb-btn">{{ $crumbTitle }}</button>
            @endif
        @endforeach
    </div>
@endif

<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:0.65rem; margin-bottom:0.85rem;">
    <div style="display:inline-flex; padding:0.22rem; border-radius:0.75rem; border:1px solid #cbd5e1; background:#f8fafc;">
        <button
            type="button"
            wire:click="setBuilderView('steps')"
            style="border:0; border-radius:0.55rem; padding:0.38rem 0.85rem; font-size:0.8rem; font-weight:700; cursor:pointer; {{ ($builderView ?? 'steps') === 'steps' ? 'background:#0f172a; color:#fff;' : 'background:transparent; color:#475569;' }}"
        >
            Step-by-Step Editor
        </button>
        <button
            type="button"
            wire:click="setBuilderView('canvas')"
            style="border:0; border-radius:0.55rem; padding:0.38rem 0.85rem; font-size:0.8rem; font-weight:700; cursor:pointer; {{ ($builderView ?? 'steps') === 'canvas' ? 'background:#0f172a; color:#fff;' : 'background:transparent; color:#475569;' }}"
        >
            Visual Canvas (Drag &amp; Drop)
        </button>
    </div>
    <div class="crm-flow__actions">
        <button type="button" wire:click="publish" wire:loading.attr="disabled" wire:target="publish" class="crm-flow__btn" style="padding:0.45rem 0.95rem; font-size:0.82rem;">
            <span wire:loading.remove wire:target="publish">Put this on WhatsApp</span>
            <span wire:loading wire:target="publish">Turning on…</span>
        </button>
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="crm-flow__ghost" style="padding:0.45rem 0.9rem; font-size:0.82rem;">
            <span wire:loading.remove wire:target="save">Save here only</span>
            <span wire:loading wire:target="save">Saving…</span>
        </button>
    </div>
</div>

@if (($builderView ?? 'steps') === 'canvas')
    @include('filament.pages.partials.whatsapp-chat-canvas', ['buttons' => $buttons])
@else
<div class="crm-flow__work">
    <div class="crm-map">
        @if (is_array($funnelStats ?? null) && (($funnelStats['started'] ?? 0) > 0))
            <div style="display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:0.65rem; margin-bottom:0.85rem; padding:0.75rem 0.9rem; border-radius:0.9rem; border:1px solid #e2e8f0; background:#f8fafc;">
                <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#64748b;">Started</div><div style="font-size:1.15rem; font-weight:800; color:#0f172a;">{{ $funnelStats['started'] }}</div></div>
                <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#64748b;">Tapped Button</div><div style="font-size:1.15rem; font-weight:800; color:#0f172a;">{{ $funnelStats['engaged'] }}</div></div>
                <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#047857;">Completed</div><div style="font-size:1.15rem; font-weight:800; color:#047857;">{{ $funnelStats['completed'] }} ({{ $funnelStats['conversion_rate'] }}%)</div></div>
                <div><div style="font-size:0.7rem; font-weight:700; text-transform:uppercase; color:#b45309;">Handoffs</div><div style="font-size:1.15rem; font-weight:800; color:#b45309;">{{ $funnelStats['handoff'] }}</div></div>
            </div>
        @endif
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
                <label style="display:block; margin-top:0.65rem;">
                    <span class="crm-flow__label">Also trigger if message contains (comma-separated, optional)</span>
                    <input type="text" wire:model.live.debounce.300ms="flowKeywords" maxlength="500" placeholder="neet, jee, admission, fees, scholarship" class="crm-flow__field" />
                </label>
                <label style="display:flex; align-items:center; gap:0.5rem; margin-top:0.6rem; cursor:pointer;">
                    <input type="checkbox" wire:model.live="flowWelcomeFallback" />
                    <span class="crm-flow__label" style="margin:0;">Auto-send to brand-new contacts on their first message (24h cooldown)</span>
                </label>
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
                @include('filament.pages.partials.whatsapp-chat-button-node', [
                    'button' => $button,
                    'wire' => (string) $index,
                    'index' => $index,
                    'depth' => 1,
                    'nestPath' => '',
                    'parentWire' => '',
                    'siblingCount' => count($buttons),
                    'open' => $openIndex === $index,
                ])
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
                <div class="crm-map__pair" style="margin-top:0.65rem;">
                    <label>
                        <span class="crm-flow__label">Auto-tag Stream (optional)</span>
                        <input type="text" wire:model.live.debounce.300ms="flowStream" maxlength="60" placeholder="JEE / NEET / Foundation" class="crm-flow__field" />
                    </label>
                    <label>
                        <span class="crm-flow__label">Auto-assign Lead to Counselor (optional)</span>
                        <select wire:model.live="flowAssignUserId" class="crm-flow__field">
                            <option value="">Keep unassigned</option>
                            @foreach (($counselorOptions ?? []) as $uid => $uname)
                                <option value="{{ $uid }}">{{ $uname }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div style="margin-top:0.75rem; padding-top:0.75rem; border-top:1px dashed #cbd5e1;">
                    <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
                        <input type="checkbox" wire:model.live="flowNudgeEnabled" />
                        <span class="crm-flow__label" style="margin:0;">Send 1-time reminder if parent stops mid-flow</span>
                    </label>
                    @if ($flowNudgeEnabled ?? false)
                        <div class="crm-map__pair" style="margin-top:0.55rem;">
                            <label>
                                <span class="crm-flow__label">Wait before reminder</span>
                                <select wire:model.live="flowNudgeMinutes" class="crm-flow__field">
                                    <option value="15">15 minutes</option>
                                    <option value="30">30 minutes (recommended)</option>
                                    <option value="60">1 hour</option>
                                    <option value="120">2 hours</option>
                                </select>
                            </label>
                            <label>
                                <span class="crm-flow__label">Reminder message (optional)</span>
                                <input type="text" wire:model.live.debounce.300ms="flowNudgeMessage" maxlength="300" placeholder="Hi! Still looking for details? Tap an option above or reply to continue." class="crm-flow__field" />
                            </label>
                        </div>
                    @endif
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
                <span class="crm-wa__dot">S</span>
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
                @foreach ($previewMenus as $menuStep)
                    @php
                        $menuNode = $menuStep['node'];
                        $menuPrefix = (string) $menuStep['prefix'];
                        $menuText = trim((string) ($menuNode['menu_message'] ?? ''));
                    @endphp
                    @if (trim((string) ($menuNode['image_name'] ?? '')) !== '')
                        <p class="crm-wa__msg crm-wa__msg--school crm-wa__msg--media">Photo: {{ $menuNode['image_name'] }}</p>
                    @endif
                    @if (trim((string) ($menuNode['document_name'] ?? '')) !== '')
                        <p class="crm-wa__msg crm-wa__msg--school crm-wa__msg--media">PDF: {{ $menuNode['document_name'] }}</p>
                    @endif
                    <p class="crm-wa__msg crm-wa__msg--school">{{ $menuText !== '' ? $menuText : 'Choose one.' }}</p>
                    <div class="crm-wa__block">
                        <div class="crm-wa__taps">
                            @foreach (is_array($menuNode['buttons'] ?? null) ? $menuNode['buttons'] : [] as $childIndex => $child)
                                @php
                                    $childClick = $menuPrefix === '' ? (string) $childIndex : $menuPrefix.'.'.$childIndex;
                                    $childOn = $previewNest === $childClick || str_starts_with($previewNest, $childClick.'.');
                                    $childTitle = trim((string) ($child['title'] ?? ''));
                                @endphp
                                <button type="button" wire:click="previewNext('{{ $childClick }}')" class="{{ $childOn ? 'is-on' : '' }}">
                                    {{ $childTitle !== '' ? $childTitle : 'Button '.($childIndex + 1) }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                @if ($previewAction === 'handoff')
                    @if (trim((string) ($preview['image_name'] ?? '')) !== '')
                        <p class="crm-wa__msg crm-wa__msg--school crm-wa__msg--media">Photo: {{ $preview['image_name'] }}</p>
                    @endif
                    @if (trim((string) ($preview['document_name'] ?? '')) !== '')
                        <p class="crm-wa__msg crm-wa__msg--school crm-wa__msg--media">PDF: {{ $preview['document_name'] }}</p>
                    @endif
                    <p class="crm-wa__msg crm-wa__msg--school">{{ trim((string) ($preview['handoff_message'] ?? '')) !== '' ? $preview['handoff_message'] : 'Please wait. The office will reply in this chat.' }}</p>
                    <p class="crm-wa__msg crm-wa__msg--school">Then the office gets a bell.</p>
                @elseif ($previewAction === 'questions')
                    @if (trim((string) ($preview['image_name'] ?? '')) !== '')
                        <p class="crm-wa__msg crm-wa__msg--school crm-wa__msg--media">Photo: {{ $preview['image_name'] }}</p>
                    @endif
                    @if (trim((string) ($preview['document_name'] ?? '')) !== '')
                        <p class="crm-wa__msg crm-wa__msg--school crm-wa__msg--media">PDF: {{ $preview['document_name'] }}</p>
                    @endif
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
            @elseif ($previewAction === 'menu')
                <p>This tap opens the next buttons. A lead is saved when a later button asks for a name.</p>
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
@endif

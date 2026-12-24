@php
    $pathTitle = trim((string) ($button['title'] ?? ''));
    $pathTitle = $pathTitle !== '' ? $pathTitle : 'Button '.((int) $index + 1);
    $action = (string) ($button['action'] ?? 'questions');
    $children = is_array($button['buttons'] ?? null) ? $button['buttons'] : [];
    if ($action === 'handoff') {
        $pathSummary = 'Staff get a bell. This button does not create a lead.';
    } elseif ($action === 'menu') {
        $childNames = [];
        foreach ($children as $child) {
            $childName = trim((string) ($child['title'] ?? ''));
            if ($childName !== '') {
                $childNames[] = $childName;
            }
        }
        $pathSummary = $childNames !== [] ? 'Then '.implode(', ', $childNames) : 'Then the next buttons';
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
    $fileNotes = [];
    if (trim((string) ($button['image_name'] ?? '')) !== '' && empty($button['image_clear'])) {
        $fileNotes[] = 'Photo';
    }
    if (trim((string) ($button['document_name'] ?? '')) !== '' && empty($button['document_clear'])) {
        $fileNotes[] = 'PDF';
    }
    if (trim((string) ($button['video_name'] ?? '')) !== '' && empty($button['video_clear'])) {
        $fileNotes[] = 'Video';
    }
    if (is_numeric($button['location_lat'] ?? null) && is_numeric($button['location_lng'] ?? null)) {
        $fileNotes[] = 'Location';
    }
    if ($fileNotes !== []) {
        $pathSummary .= ' · '.implode(' · ', $fileNotes);
    }
    $questionCount = count($button['questions'] ?? []);
    $usedLeadFields = collect($button['questions'] ?? [])->pluck('saves_as')->all();
    $kindClass = match ($action) {
        'menu' => 'crm-map__kind--menu',
        'handoff' => 'crm-map__kind--handoff',
        default => 'crm-map__kind--questions',
    };
    $kindLabel = match ($action) {
        'menu' => count($children).' '.(count($children) === 1 ? 'button' : 'buttons'),
        'handoff' => 'Office reply',
        default => $questionCount.' '.($questionCount === 1 ? 'question' : 'questions'),
    };
    $hasImage = trim((string) ($button['image_name'] ?? '')) !== '' && empty($button['image_clear']);
    $hasDoc = trim((string) ($button['document_name'] ?? '')) !== '' && empty($button['document_clear']);
    $hasVideo = trim((string) ($button['video_name'] ?? '')) !== '' && empty($button['video_clear']);
@endphp
<section class="crm-map__path {{ $open ? 'is-on' : '' }}" wire:key="b-{{ $button['key'] ?? $wire }}">
    <button type="button" class="crm-map__acc" @if ($depth === 1) wire:click="previewChatButton({{ (int) $index }})" @else wire:click="previewNext('{{ $nestPath }}')" @endif>
        <span class="crm-map__no">{{ (int) $index + 1 }}</span>
        <span class="crm-map__acc-copy">
            <span class="crm-map__acc-top">
                <strong>If they tap {{ $pathTitle }}</strong>
                <span class="crm-map__kind {{ $kindClass }}">{{ $kindLabel }}</span>
            </span>
            <small>{{ $pathSummary }}</small>
        </span>
        <em>{{ $open ? 'Hide' : 'Open' }}</em>
    </button>
    @if ($open)
        <div class="crm-map__body">
            <div class="crm-map__pair">
                <label>
                    <span class="crm-flow__label">Text on the button, up to 20 letters</span>
                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.title" maxlength="20" placeholder="Admission" class="crm-flow__field" />
                </label>
                <label>
                    <span class="crm-flow__label">When they tap it</span>
                    <select wire:model.live="chatButtons.{{ $wire }}.action" class="crm-flow__field">
                        <option value="questions">Ask the next question</option>
                        <option value="handoff">Tell the office</option>
                        @if ($depth < 5 || $action === 'menu')
                            <option value="menu">Open the next buttons</option>
                        @endif
                    </select>
                </label>
            </div>
            <div class="crm-map__pair crm-map__files">
                <div class="crm-map__filebox {{ $hasImage ? 'has-file' : '' }}">
                    <div class="crm-map__filehead">
                        <span class="crm-flow__label" style="margin-bottom:0;">Photo, JPG or PNG, up to 5 MB</span>
                        @if ($hasImage)
                            <button type="button" class="crm-flow__mini" wire:click="clearButtonFile('{{ $wire }}', 'image')">Remove photo</button>
                        @endif
                    </div>
                    @if ($hasImage)
                        <span class="crm-map__filebadge">{{ $button['image_name'] }}</span>
                    @endif
                    <input type="file" wire:model="chatButtons.{{ $wire }}.image_file" accept="image/jpeg,image/png,.jpg,.jpeg,.png" class="crm-map__fileinput" />
                    <span class="crm-flow__locked" style="margin-top:0;" wire:loading wire:target="chatButtons.{{ $wire }}.image_file">Adding photo…</span>
                </div>
                <div class="crm-map__filebox {{ $hasDoc ? 'has-file' : '' }}">
                    <div class="crm-map__filehead">
                        <span class="crm-flow__label" style="margin-bottom:0;">PDF, up to 12 MB</span>
                        @if ($hasDoc)
                            <button type="button" class="crm-flow__mini" wire:click="clearButtonFile('{{ $wire }}', 'document')">Remove PDF</button>
                        @endif
                    </div>
                    @if ($hasDoc)
                        <span class="crm-map__filebadge">{{ $button['document_name'] }}</span>
                    @endif
                    <input type="file" wire:model="chatButtons.{{ $wire }}.document_file" accept="application/pdf,.pdf" class="crm-map__fileinput" />
                    <span class="crm-flow__locked" style="margin-top:0;" wire:loading wire:target="chatButtons.{{ $wire }}.document_file">Adding PDF…</span>
                </div>
                <div class="crm-map__filebox {{ $hasVideo ? 'has-file' : '' }}">
                    <div class="crm-map__filehead">
                        <span class="crm-flow__label" style="margin-bottom:0;">Video, MP4, up to 16 MB</span>
                        @if ($hasVideo)
                            <button type="button" class="crm-flow__mini" wire:click="clearButtonFile('{{ $wire }}', 'video')">Remove video</button>
                        @endif
                    </div>
                    @if ($hasVideo)
                        <span class="crm-map__filebadge">{{ $button['video_name'] }}</span>
                    @endif
                    <input type="file" wire:model="chatButtons.{{ $wire }}.video_file" accept="video/mp4,.mp4" class="crm-map__fileinput" />
                    <span class="crm-flow__locked" style="margin-top:0;" wire:loading wire:target="chatButtons.{{ $wire }}.video_file">Adding video…</span>
                </div>
            </div>
            <div style="margin-top:0.55rem; padding:0.6rem 0.75rem; border-radius:0.75rem; border:1px dashed #cbd5e1; background:#f8fafc;">
                <span class="crm-flow__label" style="margin-bottom:0.35rem; display:block;">Campus Google Maps Location Pin (optional)</span>
                <div class="crm-map__pair">
                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.location_name" maxlength="120" placeholder="Campus name (e.g. Main Campus)" class="crm-flow__field" />
                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.location_address" maxlength="255" placeholder="Address" class="crm-flow__field" />
                </div>
                <div class="crm-map__pair" style="margin-top:0.4rem;">
                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.location_lat" placeholder="Latitude (e.g. 27.1767)" class="crm-flow__field" />
                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.location_lng" placeholder="Longitude (e.g. 78.0081)" class="crm-flow__field" />
                </div>
            </div>
            @if ($action === 'handoff')
                <label class="crm-map__stack">
                    <span class="crm-flow__label">Message, then staff reply in the inbox</span>
                    <textarea wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.handoff_message" rows="2" maxlength="300" class="crm-flow__field"></textarea>
                </label>
                <p class="crm-flow__locked">Staff get a bell. This button does not create a lead.</p>
            @elseif ($action === 'menu')
                <label class="crm-map__stack">
                    <span class="crm-flow__label">They see this, then the next buttons</span>
                    <textarea wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.menu_message" rows="2" maxlength="500" class="crm-flow__field" placeholder="Choose one."></textarea>
                </label>
                <p class="crm-map__then">Then these buttons</p>
                <div class="crm-map__nest">
                    @foreach ($children as $childIndex => $child)
                        @php
                            $childNest = $nestPath === '' ? (string) $childIndex : $nestPath.'.'.$childIndex;
                            $nestNow = (string) ($previewNest ?? '');
                            $childOpen = $nestNow === $childNest || str_starts_with($nestNow, $childNest.'.');
                        @endphp
                        @include('filament.pages.partials.whatsapp-chat-button-node', [
                            'button' => $child,
                            'wire' => $wire.'.buttons.'.$childIndex,
                            'index' => $childIndex,
                            'depth' => $depth + 1,
                            'nestPath' => $childNest,
                            'parentWire' => $wire,
                            'siblingCount' => count($children),
                            'open' => $childOpen,
                        ])
                    @endforeach
                </div>
                @if (count($children) < 3)
                    <div class="crm-map__add">
                        <button type="button" class="crm-flow__ghost" wire:click="addNextButton('{{ $wire }}')">Add the next button</button>
                        <span class="crm-flow__count">{{ count($children) }} of 3</span>
                    </div>
                @else
                    <p class="crm-map__limit">WhatsApp allows 3 buttons here. Remove one to add a different button.</p>
                @endif
            @else
                <p class="crm-map__then">Then this opens</p>
                @foreach ($button['questions'] ?? [] as $questionIndex => $question)
                    @if ($questionIndex > 0)
                        <p class="crm-map__then">Then</p>
                    @endif
                    <div class="crm-flow__question" wire:key="q-{{ $question['key'] ?? $questionIndex }}-{{ $wire }}">
                        <div class="crm-map__qhead">
                            <strong>Question {{ $questionIndex + 1 }}</strong>
                            <button type="button" class="crm-flow__mini" wire:click="removeChatQuestion('{{ $wire }}', {{ $questionIndex }})">Remove question</button>
                        </div>
                        <div class="crm-map__pair">
                            <label>
                                <span class="crm-flow__label">What you ask</span>
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.questions.{{ $questionIndex }}.label" maxlength="80" placeholder="Your name" class="crm-flow__field" />
                            </label>
                            <label>
                                <span class="crm-flow__label">How they answer</span>
                                <select wire:model.live="chatButtons.{{ $wire }}.questions.{{ $questionIndex }}.field_type" class="crm-flow__field">
                                    @foreach ($answerTypes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        @if (($question['field_type'] ?? '') === 'choices')
                            <label class="crm-map__stack">
                                <span class="crm-flow__label">Up to 3 options, one on each line</span>
                                <textarea wire:model.live.debounce.300ms="chatButtons.{{ $wire }}.questions.{{ $questionIndex }}.choices" rows="3" class="crm-flow__field" placeholder="{{ ($question['saves_as'] ?? '') === 'gender' ? "Male\nFemale\nOther" : "Class 8\nClass 9" }}"></textarea>
                            </label>
                        @endif
                        @if (isset($saveAsForType[$question['field_type'] ?? '']))
                            <label class="crm-map__stack">
                                <span class="crm-flow__label">Where this answer goes</span>
                                <select wire:model.live="chatButtons.{{ $wire }}.questions.{{ $questionIndex }}.saves_as" class="crm-flow__field">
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
                                <input type="checkbox" wire:model.live="chatButtons.{{ $wire }}.questions.{{ $questionIndex }}.is_required" />
                                They must answer this
                            </label>
                        @endif
                    </div>
                @endforeach
                @if ($questionCount < 8)
                    <div class="crm-map__add">
                        <button type="button" class="crm-flow__ghost" wire:click="addChatQuestion('{{ $wire }}')">Add a question</button>
                        @if (! in_array('father_name', $usedLeadFields, true))
                            <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion('{{ $wire }}', 'father_name')">Add father's name</button>
                        @endif
                        @if (! in_array('date_of_birth', $usedLeadFields, true))
                            <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion('{{ $wire }}', 'date_of_birth')">Add date of birth</button>
                        @endif
                        @if (! in_array('course', $usedLeadFields, true))
                            <button type="button" class="crm-flow__ghost" wire:click="addLeadQuestion('{{ $wire }}', 'course')">Add course</button>
                        @endif
                        <span class="crm-flow__count">{{ $questionCount }} of 8</span>
                    </div>
                @else
                    <p class="crm-map__limit">One button can ask 8 questions. Remove one to add another.</p>
                @endif
                <p class="crm-map__then">After the last answer</p>
                <div class="crm-map__end">{{ trim((string) ($chatThanks ?? '')) !== '' ? $chatThanks : 'Thank you' }}</div>
            @endif
            @if ($depth === 1 && $siblingCount > 1)
                <div class="crm-flow__row">
                    <button type="button" class="crm-flow__mini" wire:click="removeChatButton({{ (int) $index }})">Remove button</button>
                </div>
            @elseif ($depth > 1)
                <div class="crm-flow__row">
                    <button type="button" class="crm-flow__mini" wire:click="removeNextButton('{{ $parentWire }}', {{ (int) $index }})">Remove button</button>
                </div>
            @endif
        </div>
    @endif
</section>

@php
    $canvasNodes = [];
    $canvasEdges = [];
    $selectedNode = $canvasSelectedNode ?? 'trigger';

    $currentY = 32;
    $buttonLayouts = [];
    $hasSubMenus = false;

    foreach ($buttons as $bIdx => $btn) {
        $bAction = (string) ($btn['action'] ?? 'questions');
        $children = ($bAction === 'menu' && is_array($btn['buttons'] ?? null)) ? $btn['buttons'] : [];
        if ($children !== []) {
            $hasSubMenus = true;
        }
        $slotHeight = max(1, count($children)) * 114;
        $buttonLayouts[$bIdx] = [
            'topY' => $currentY,
            'midY' => $currentY + (int) (($slotHeight - 114) / 2),
            'children' => $children,
        ];
        $currentY += $slotHeight + 28;
    }

    $totalTreeHeight = max(240, $currentY - 28);
    $centerY = max(100, (int) ($totalTreeHeight / 2) - 40);

    $canvasNodes[] = [
        'id' => 'trigger',
        'kind' => 'trigger',
        'title' => 'Trigger',
        'subtitle' => trim((string) ($flowWord ?? '')) !== '' ? 'Word: '.$flowWord : 'Set trigger word',
        'meta' => array_values(array_filter([
            filled($flowKeywords ?? '') ? 'Contains: '.\Illuminate\Support\Str::limit((string) $flowKeywords, 28) : null,
            ! empty($flowWelcomeFallback) ? 'First-time greeting ON' : null,
        ])),
        'x' => 32,
        'y' => $centerY,
        'buttonIndex' => null,
    ];

    $canvasNodes[] = [
        'id' => 'welcome',
        'kind' => 'welcome',
        'title' => 'Welcome Message',
        'subtitle' => \Illuminate\Support\Str::limit(trim((string) ($chatWelcome ?? '')) ?: 'Type first message…', 56),
        'meta' => [count($buttons).' '.(count($buttons) === 1 ? 'button' : 'buttons')],
        'x' => 300,
        'y' => $centerY,
        'buttonIndex' => null,
    ];
    $canvasEdges[] = ['from' => 'trigger', 'to' => 'welcome', 'color' => '#f59e0b'];

    foreach ($buttons as $bIdx => $btn) {
        $btnId = 'btn_'.$bIdx;
        $layout = $buttonLayouts[$bIdx];
        $bAction = (string) ($btn['action'] ?? 'questions');
        $bTitle = trim((string) ($btn['title'] ?? '')) ?: 'Button '.($bIdx + 1);
        $bMeta = [];

        if (trim((string) ($btn['image_name'] ?? '')) !== '' && empty($btn['image_clear'])) {
            $bMeta[] = 'Photo';
        }
        if (trim((string) ($btn['video_name'] ?? '')) !== '' && empty($btn['video_clear'])) {
            $bMeta[] = 'Video';
        }
        if (trim((string) ($btn['document_name'] ?? '')) !== '' && empty($btn['document_clear'])) {
            $bMeta[] = 'PDF';
        }
        if (is_numeric($btn['location_lat'] ?? null) && is_numeric($btn['location_lng'] ?? null)) {
            $bMeta[] = 'Location';
        }

        if ($bAction === 'handoff') {
            $bSub = 'Office Handoff';
        } elseif ($bAction === 'menu') {
            $bSub = 'Sub-menu ('.count($layout['children']).' buttons)';
        } else {
            $qCount = count($btn['questions'] ?? []);
            $bSub = $qCount.' '.($qCount === 1 ? 'question' : 'questions');
        }

        $canvasNodes[] = [
            'id' => $btnId,
            'kind' => 'button',
            'action' => $bAction,
            'title' => $bTitle,
            'subtitle' => $bSub,
            'meta' => $bMeta,
            'x' => 575,
            'y' => $layout['midY'],
            'buttonIndex' => (int) $bIdx,
        ];
        $canvasEdges[] = ['from' => 'welcome', 'to' => $btnId, 'color' => '#3b82f6'];

        if ($bAction === 'questions') {
            $canvasEdges[] = ['from' => $btnId, 'to' => 'ending', 'color' => '#10b981'];
        } elseif ($bAction === 'menu' && $layout['children'] !== []) {
            foreach ($layout['children'] as $cIdx => $child) {
                $childId = 'btn_'.$bIdx.'_'.$cIdx;
                $cAction = (string) ($child['action'] ?? 'questions');
                $cTitle = trim((string) ($child['title'] ?? '')) ?: 'Sub '.($cIdx + 1);
                $canvasNodes[] = [
                    'id' => $childId,
                    'kind' => 'button',
                    'action' => $cAction,
                    'title' => $cTitle,
                    'subtitle' => $cAction === 'handoff' ? 'Office Handoff' : count($child['questions'] ?? []).' questions',
                    'meta' => [],
                    'x' => 850,
                    'y' => $layout['topY'] + ($cIdx * 114),
                    'buttonIndex' => (int) $bIdx,
                ];
                $canvasEdges[] = ['from' => $btnId, 'to' => $childId, 'color' => '#6366f1'];
                if ($cAction !== 'handoff') {
                    $canvasEdges[] = ['from' => $childId, 'to' => 'ending', 'color' => '#10b981'];
                }
            }
        }
    }

    $endingX = $hasSubMenus ? 1125 : 855;
    $endingMeta = array_values(array_filter([
        filled($flowStream ?? '') ? 'Stream: '.$flowStream : null,
        filled($flowAssignUserId ?? null) ? 'Assign: '.($counselorOptions[$flowAssignUserId] ?? 'Counselor') : null,
        ! empty($flowNudgeEnabled) ? 'Nudge: '.($flowNudgeMinutes ?? 30).'m' : null,
    ]));

    $canvasNodes[] = [
        'id' => 'ending',
        'kind' => 'ending',
        'title' => 'CRM Lead & Ending',
        'subtitle' => \Illuminate\Support\Str::limit(trim((string) ($chatThanks ?? '')) ?: 'Thank-you message…', 52),
        'meta' => $endingMeta,
        'x' => $endingX,
        'y' => $centerY,
        'buttonIndex' => null,
    ];

    $stageWidth = $endingX + 275;
    $stageHeight = max(520, $totalTreeHeight + 80);

    $activeBtnIdx = null;
    if (preg_match('/^btn_(\d+)/', $selectedNode, $m)) {
        $activeBtnIdx = (int) $m[1];
    }
    $activeBtn = ($activeBtnIdx !== null && isset($buttons[$activeBtnIdx])) ? $buttons[$activeBtnIdx] : null;
@endphp

<div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
    <div
        wire:key="canvas-{{ md5(json_encode($canvasNodes)) }}"
        x-data="{
            nodes: @js($canvasNodes),
            edges: @js($canvasEdges),
            zoom: 0.9,
            draggingId: null,
            wasDragged: false,
            dragStartX: 0,
            dragStartY: 0,
            dragOffsetX: 0,
            dragOffsetY: 0,
            selectedId: @js($selectedNode),
            startDrag(id, event) {
                const node = this.nodes.find(n => n.id === id);
                if (!node) return;
                this.selectedId = id;
                this.draggingId = id;
                this.wasDragged = false;
                this.dragStartX = event.clientX;
                this.dragStartY = event.clientY;
                const rect = this.$refs.stage.getBoundingClientRect();
                this.dragOffsetX = (event.clientX - rect.left) / this.zoom - node.x;
                this.dragOffsetY = (event.clientY - rect.top) / this.zoom - node.y;
            },
            onMove(event) {
                if (!this.draggingId) return;
                if (Math.abs(event.clientX - this.dragStartX) > 4 || Math.abs(event.clientY - this.dragStartY) > 4) {
                    this.wasDragged = true;
                }
                const node = this.nodes.find(n => n.id === this.draggingId);
                if (!node) return;
                const rect = this.$refs.stage.getBoundingClientRect();
                node.x = Math.max(12, Math.round((event.clientX - rect.left) / this.zoom - this.dragOffsetX));
                node.y = Math.max(12, Math.round((event.clientY - rect.top) / this.zoom - this.dragOffsetY));
            },
            stopDrag() {
                this.draggingId = null;
            },
            renderEdgesSvg() {
                return this.edges.map(edge => {
                    const a = this.nodes.find(n => n.id === edge.from);
                    const b = this.nodes.find(n => n.id === edge.to);
                    if (!a || !b) return '';
                    const x1 = a.x + 225;
                    const y1 = a.y + 46;
                    const x2 = b.x;
                    const y2 = b.y + 46;
                    const dx = Math.max(45, Math.abs(x2 - x1) * 0.5);
                    const d = `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
                    return `<path d='${d}' fill='none' stroke='${edge.color}' stroke-width='2.5' stroke-linecap='round' opacity='0.85' />`
                        + `<circle cx='${x1}' cy='${y1}' r='4' fill='${edge.color}' />`
                        + `<circle cx='${x2}' cy='${y2}' r='4' fill='${edge.color}' />`;
                }).join('');
            },
            resetPositions() {
                this.nodes = @js($canvasNodes);
                this.zoom = 0.9;
            }
        }"
        @pointermove.window="onMove($event)"
        @pointerup.window="stopDrag()"
        class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-xs lg:col-span-8"
    >
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 py-2.5">
            <div class="flex items-center gap-2">
                <span class="inline-flex h-2 w-2 rounded-full bg-amber-500"></span>
                <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Visual Flow Canvas</span>
                <span class="text-xs text-slate-400">Drag cards · Click any card to edit on the right</span>
            </div>
            <div class="flex items-center gap-1.5">
                <button type="button" @click="zoom = Math.max(0.65, +(zoom - 0.1).toFixed(2))" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">−</button>
                <span class="min-w-12 text-center text-xs font-semibold tabular-nums text-slate-600" x-text="Math.round(zoom * 100) + '%'"></span>
                <button type="button" @click="zoom = Math.min(1.25, +(zoom + 0.1).toFixed(2))" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">+</button>
                <button type="button" @click="resetPositions()" class="ml-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reset</button>
                @if (count($buttons) < 3)
                    <button type="button" wire:click="addChatButton" class="ml-1 rounded-lg bg-amber-500 px-3 py-1 text-xs font-semibold text-white hover:bg-amber-600">+ Add button</button>
                @endif
            </div>
        </div>

        <div class="relative overflow-auto" style="height: 580px; background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 20px 20px;">
            <div
                x-ref="stage"
                class="relative"
                :style="`width: {{ $stageWidth }}px; height: {{ $stageHeight }}px; transform: scale(${zoom}); transform-origin: top left;`"
            >
                <svg class="pointer-events-none absolute inset-0 h-full w-full" x-html="renderEdgesSvg()"></svg>

                <template x-for="node in nodes" :key="node.id">
                    <div
                        @pointerdown="startDrag(node.id, $event)"
                        @click="if (wasDragged) { wasDragged = false; return; } selectedId = node.id; $wire.selectCanvasNode(node.id, node.buttonIndex);"
                        :style="`left: ${node.x}px; top: ${node.y}px; width: 225px;`"
                        :class="{
                            'ring-2 ring-amber-500 shadow-lg': selectedId === node.id,
                            'border-slate-900 bg-slate-900 text-white': node.kind === 'trigger',
                            'border-emerald-300 bg-emerald-50 text-slate-900': node.kind === 'ending',
                            'border-slate-200 bg-white text-slate-900': node.kind === 'welcome' || node.kind === 'button',
                        }"
                        class="absolute cursor-grab active:cursor-grabbing select-none rounded-xl border p-3 shadow-sm transition-shadow hover:shadow-md"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="text-[10px] font-extrabold uppercase tracking-wider"
                                :class="node.kind === 'trigger' ? 'text-amber-400' : (node.kind === 'ending' ? 'text-emerald-700' : 'text-amber-600')"
                                x-text="node.kind === 'trigger' ? 'TRIGGER' : (node.kind === 'welcome' ? 'MESSAGE' : (node.kind === 'ending' ? 'CRM ACTION' : 'BUTTON'))"
                            ></span>
                            <span class="text-[10px] opacity-60">Click to edit</span>
                        </div>
                        <p class="mt-1 truncate text-sm font-bold" x-text="node.title"></p>
                        <p class="mt-0.5 line-clamp-2 text-xs opacity-75" x-text="node.subtitle"></p>
                        <div x-show="node.meta && node.meta.length > 0" class="mt-2 flex flex-wrap gap-1">
                            <template x-for="tag in node.meta" :key="tag">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                    :class="node.kind === 'trigger' ? 'bg-white/15 text-amber-200' : 'bg-slate-100 text-slate-700'"
                                    x-text="tag"
                                ></span>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Right-Side Live Node Inspector --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs lg:col-span-4">
        @if ($selectedNode === 'trigger')
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-600">Edit Node</span>
                    <h3 class="text-sm font-bold text-slate-900">Trigger &amp; Keywords</h3>
                </div>
            </div>
            <div class="mt-3 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Trigger word</label>
                    <input type="text" wire:model.live.debounce.300ms="flowWord" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="admission" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Name for your team</label>
                    <input type="text" wire:model.live.debounce.300ms="flowName" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="Admission enquiry" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Also trigger if message contains</label>
                    <input type="text" wire:model.live.debounce.300ms="flowKeywords" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="neet, jee, fees, scholarship" />
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" wire:model.live="flowWelcomeFallback" class="rounded border-slate-300 text-amber-600" />
                    <span>Auto-send to brand-new contacts (24h cooldown)</span>
                </label>
            </div>
        @elseif ($selectedNode === 'welcome')
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-600">Edit Node</span>
                    <h3 class="text-sm font-bold text-slate-900">Welcome Message</h3>
                </div>
            </div>
            <div class="mt-3 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700">First message</label>
                    <textarea wire:model.live.debounce.300ms="chatWelcome" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="Which course do you want?"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700">If they reply something else</label>
                    <input type="text" wire:model.live.debounce.300ms="chatFallback" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="Please tap one of the buttons above." />
                </div>
                @if (count($buttons) < 3)
                    <button type="button" wire:click="addChatButton" class="w-full rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">
                        + Add another button ({{ count($buttons) }}/3)
                    </button>
                @endif
            </div>
        @elseif ($selectedNode === 'ending')
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Edit Node</span>
                    <h3 class="text-sm font-bold text-slate-900">CRM Lead &amp; Ending</h3>
                </div>
            </div>
            <div class="mt-3 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Thank-you message</label>
                    <textarea wire:model.live.debounce.300ms="chatThanks" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="Thank you! Our team will call you shortly."></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Tag Lead Stream</label>
                    <input type="text" wire:model.live.debounce.300ms="flowStream" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" placeholder="e.g. JEE, NEET, Foundation" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Auto-assign Counselor</label>
                    <select wire:model.live="flowAssignUserId" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                        <option value="">Unassigned (queue)</option>
                        @foreach ($counselorOptions ?? [] as $uid => $uname)
                            <option value="{{ $uid }}">{{ $uname }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" wire:model.live="flowNudgeEnabled" class="rounded border-slate-300 text-amber-600" />
                    <span>Send 1-time drop-off nudge if unfinished</span>
                </label>
            </div>
        @elseif ($activeBtn !== null)
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-blue-600">Edit Button {{ $activeBtnIdx + 1 }}</span>
                    <h3 class="text-sm font-bold text-slate-900">{{ trim((string) ($activeBtn['title'] ?? '')) ?: 'Button '.($activeBtnIdx + 1) }}</h3>
                </div>
                <button type="button" wire:click="openButtonFromCanvas({{ $activeBtnIdx }})" class="rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                    Full editor →
                </button>
            </div>
            <div class="mt-3 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Text on button (up to 20 chars)</label>
                    <input type="text" maxlength="20" wire:model.live.debounce.300ms="chatButtons.{{ $activeBtnIdx }}.title" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700">When they tap it</label>
                    <select wire:model.live="chatButtons.{{ $activeBtnIdx }}.action" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                        <option value="questions">Ask questions and save a lead</option>
                        <option value="menu">Open the next buttons</option>
                        <option value="handoff">Send a message (office handoff)</option>
                    </select>
                </div>

                @if (($activeBtn['action'] ?? 'questions') === 'handoff')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Reply message</label>
                        <textarea wire:model.live.debounce.300ms="chatButtons.{{ $activeBtnIdx }}.handoff_message" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"></textarea>
                    </div>
                @elseif (($activeBtn['action'] ?? 'questions') === 'menu')
                    <div class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                        <p class="font-semibold text-slate-800">Sub-buttons ({{ count($activeBtn['buttons'] ?? []) }})</p>
                        <ul class="mt-1.5 space-y-1">
                            @foreach ($activeBtn['buttons'] ?? [] as $sub)
                                <li class="rounded bg-white px-2 py-1 font-medium text-slate-700 border border-slate-200">{{ $sub['title'] ?? 'Untitled' }}</li>
                            @endforeach
                        </ul>
                        <button type="button" wire:click="openButtonFromCanvas({{ $activeBtnIdx }})" class="mt-2.5 w-full rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                            Edit sub-buttons &amp; media →
                        </button>
                    </div>
                @else
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-700">Questions ({{ count($activeBtn['questions'] ?? []) }})</span>
                            <div class="flex gap-1">
                                <button type="button" wire:click="addLeadQuestion({{ $activeBtnIdx }}, 'child_name')" class="rounded border border-slate-200 px-2 py-0.5 text-[11px] font-medium hover:bg-slate-50">+ Name</button>
                                <button type="button" wire:click="addLeadQuestion({{ $activeBtnIdx }}, 'mobile')" class="rounded border border-slate-200 px-2 py-0.5 text-[11px] font-medium hover:bg-slate-50">+ Mobile</button>
                                <button type="button" wire:click="addChatQuestion({{ $activeBtnIdx }})" class="rounded bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-amber-600">+ Q</button>
                            </div>
                        </div>
                        @foreach ($activeBtn['questions'] ?? [] as $qIdx => $q)
                            <div class="rounded-lg border border-slate-200 bg-slate-50 p-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-500">Q{{ $qIdx + 1 }} · {{ $q['saves_as'] ?? 'reply' }}</span>
                                    <button type="button" wire:click="removeChatQuestion({{ $activeBtnIdx }}, {{ $qIdx }})" class="text-[11px] font-semibold text-rose-600 hover:underline">Remove</button>
                                </div>
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $activeBtnIdx }}.questions.{{ $qIdx }}.label" class="mt-1 w-full rounded border border-slate-300 bg-white px-2 py-1 text-xs" placeholder="Question text..." />
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>

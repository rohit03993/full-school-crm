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

    $mediaTagsFor = static function (array $node): array {
        $tags = [];
        if (trim((string) ($node['image_name'] ?? '')) !== '' && empty($node['image_clear'])) {
            $tags[] = 'Photo';
        }
        if (trim((string) ($node['video_name'] ?? '')) !== '' && empty($node['video_clear'])) {
            $tags[] = 'Video';
        }
        if (trim((string) ($node['document_name'] ?? '')) !== '' && empty($node['document_clear'])) {
            $tags[] = 'PDF';
        }
        if (is_numeric($node['location_lat'] ?? null) && is_numeric($node['location_lng'] ?? null)) {
            $tags[] = 'Location';
        }
        return $tags;
    };

    foreach ($buttons as $bIdx => $btn) {
        $btnId = 'btn_'.$bIdx;
        $layout = $buttonLayouts[$bIdx];
        $bAction = (string) ($btn['action'] ?? 'questions');
        $bTitle = trim((string) ($btn['title'] ?? '')) ?: 'Button '.($bIdx + 1);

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
            'meta' => $mediaTagsFor($btn),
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
                    'subtitle' => $cAction === 'handoff'
                        ? 'Office Handoff'
                        : ($cAction === 'menu' ? 'Sub-menu ('.count($child['buttons'] ?? []).')' : count($child['questions'] ?? []).' questions'),
                    'meta' => $mediaTagsFor($child),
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

    // Resolve any selected button or nested sub-button directly (e.g. btn_0 or btn_0_1)
    $btnPath = null;
    $parentBtnPath = '';
    $parentNodeId = null;
    $btnPosIndex = null;
    $activeBtn = null;
    $activeBtnLabel = '';

    if (preg_match('/^btn_(\d+)(?:_(\d+))?$/', $selectedNode, $m)) {
        $bIdx = (int) $m[1];
        if (isset($m[2])) {
            $cIdx = (int) $m[2];
            if (isset($buttons[$bIdx]['buttons'][$cIdx])) {
                $btnPath = $bIdx.'.buttons.'.$cIdx;
                $parentBtnPath = (string) $bIdx;
                $parentNodeId = 'btn_'.$bIdx;
                $btnPosIndex = $cIdx;
                $activeBtn = $buttons[$bIdx]['buttons'][$cIdx];
                $parentTitle = trim((string) ($buttons[$bIdx]['title'] ?? '')) ?: 'Button '.($bIdx + 1);
                $activeBtnLabel = $parentTitle.' → Sub-button '.($cIdx + 1);
            }
        } elseif (isset($buttons[$bIdx])) {
            $btnPath = (string) $bIdx;
            $btnPosIndex = $bIdx;
            $activeBtn = $buttons[$bIdx];
            $activeBtnLabel = 'Button '.($bIdx + 1);
        }
    }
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

        <div class="relative overflow-auto" style="height: 620px; background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 20px 20px;">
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

    {{-- Right-Side Live Node Inspector (100% self-sufficient, no Step-by-Step dependency) --}}
    <div class="max-h-[675px] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-xs lg:col-span-4">
        @if ($selectedNode === 'trigger')
            <div class="border-b border-slate-100 pb-3">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-600">Edit Node</span>
                <h3 class="text-sm font-bold text-slate-900">Trigger &amp; Keywords</h3>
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
            <div class="border-b border-slate-100 pb-3">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-600">Edit Node</span>
                <h3 class="text-sm font-bold text-slate-900">Welcome Message</h3>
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
            <div class="border-b border-slate-100 pb-3">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Edit Node</span>
                <h3 class="text-sm font-bold text-slate-900">CRM Lead &amp; Ending</h3>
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
                @if ($flowNudgeEnabled ?? false)
                    <div class="grid grid-cols-1 gap-2 rounded-xl bg-slate-50 p-2.5">
                        <select wire:model.live="flowNudgeMinutes" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="15">After 15 minutes</option>
                            <option value="30">After 30 minutes (recommended)</option>
                            <option value="60">After 1 hour</option>
                            <option value="120">After 2 hours</option>
                        </select>
                        <input type="text" wire:model.live.debounce.300ms="flowNudgeMessage" placeholder="Optional nudge message..." class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs" />
                    </div>
                @endif
            </div>
        @elseif ($activeBtn !== null && $btnPath !== null)
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-blue-600">{{ $activeBtnLabel }}</span>
                    <h3 class="text-sm font-bold text-slate-900">{{ trim((string) ($activeBtn['title'] ?? '')) ?: 'Button' }}</h3>
                </div>
                @if ($parentNodeId !== null)
                    <button type="button" wire:click="selectCanvasNode('{{ $parentNodeId }}')" class="rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50">
                        ← Parent
                    </button>
                @endif
            </div>

            <div class="mt-3 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Text on button (up to 20 chars)</label>
                    <input type="text" maxlength="20" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.title" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700">When they tap it</label>
                    <select wire:model.live="chatButtons.{{ $btnPath }}.action" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm">
                        <option value="questions">Ask questions and save a lead</option>
                        <option value="menu">Open the next buttons</option>
                        <option value="handoff">Send a message (office handoff)</option>
                    </select>
                </div>

                @if (($activeBtn['action'] ?? 'questions') === 'handoff')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Reply message</label>
                        <textarea wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.handoff_message" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm"></textarea>
                    </div>
                @elseif (($activeBtn['action'] ?? 'questions') === 'menu')
                    <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700">Prompt above sub-buttons</label>
                            <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.menu_message" placeholder="Choose an option:" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs" />
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <span class="text-xs font-semibold text-slate-800">Sub-buttons ({{ count($activeBtn['buttons'] ?? []) }}/3)</span>
                            @if (count($activeBtn['buttons'] ?? []) < 3)
                                <button type="button" wire:click="addNextButton('{{ $btnPath }}')" class="rounded bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-amber-600">+ Add sub-button</button>
                            @endif
                        </div>
                        <div class="space-y-1.5">
                            @foreach ($activeBtn['buttons'] ?? [] as $cIdx => $sub)
                                <div class="flex items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5">
                                    <button type="button" wire:click="selectCanvasNode('{{ $selectedNode }}_{{ $cIdx }}')" class="flex-1 truncate text-left text-xs font-semibold text-slate-800 hover:text-amber-600">
                                        {{ trim((string) ($sub['title'] ?? '')) ?: 'Sub-button '.($cIdx + 1) }} →
                                    </button>
                                    @if (count($activeBtn['buttons'] ?? []) > 1)
                                        <button type="button" wire:click="removeNextButton('{{ $btnPath }}', {{ $cIdx }})" class="text-[11px] font-semibold text-rose-600 hover:underline">×</button>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-1">
                            <span class="text-xs font-semibold text-slate-700">Questions ({{ count($activeBtn['questions'] ?? []) }})</span>
                            <div class="flex gap-1">
                                <button type="button" wire:click="addLeadQuestion('{{ $btnPath }}', 'child_name')" class="rounded border border-slate-200 px-2 py-0.5 text-[11px] font-medium hover:bg-slate-50">+ Name</button>
                                <button type="button" wire:click="addLeadQuestion('{{ $btnPath }}', 'mobile')" class="rounded border border-slate-200 px-2 py-0.5 text-[11px] font-medium hover:bg-slate-50">+ Mobile</button>
                                <button type="button" wire:click="addChatQuestion('{{ $btnPath }}')" class="rounded bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-amber-600">+ Q</button>
                            </div>
                        </div>
                        @foreach ($activeBtn['questions'] ?? [] as $qIdx => $q)
                            <div class="space-y-1.5 rounded-lg border border-slate-200 bg-slate-50 p-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-bold uppercase text-slate-500">Question {{ $qIdx + 1 }}</span>
                                    <button type="button" wire:click="removeChatQuestion('{{ $btnPath }}', {{ $qIdx }})" class="text-[11px] font-semibold text-rose-600 hover:underline">Remove</button>
                                </div>
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.label" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-xs" placeholder="Question text..." />
                                <div class="grid grid-cols-2 gap-1.5">
                                    <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.saves_as" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">
                                        <option value="child_name">Saves as: Student name</option>
                                        <option value="mobile">Saves as: Mobile</option>
                                        <option value="class_name">Saves as: Class</option>
                                        <option value="city">Saves as: City</option>
                                        <option value="school_name">Saves as: School</option>
                                        <option value="reply">Saves as: Note / Reply</option>
                                    </select>
                                    <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.field_type" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">
                                        <option value="short_text">Text reply</option>
                                        <option value="choices">Buttons / List (up to 10)</option>
                                    </select>
                                </div>
                                @if (($q['field_type'] ?? 'short_text') === 'choices')
                                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.choices" placeholder="Comma-separated options (up to 10)" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Direct Media & Location Pin Attachments inside Inspector --}}
                <details class="rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs">
                    <summary class="cursor-pointer font-semibold text-slate-700">Attachments (Photo, Video, PDF, Location)</summary>
                    <div class="mt-2.5 space-y-2.5">
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600">Photo (JPG/PNG, max 5 MB)</label>
                            <input type="file" accept="image/jpeg,image/png" wire:model="buttonFiles.{{ $btnPath }}.image" class="mt-1 block w-full text-[11px]" />
                            @if (filled($activeBtn['image_name'] ?? null) && empty($activeBtn['image_clear']))
                                <div class="mt-1 flex items-center justify-between text-[11px] text-emerald-700">
                                    <span class="truncate">{{ $activeBtn['image_name'] }}</span>
                                    <button type="button" wire:click="clearButtonFile('{{ $btnPath }}', 'image')" class="text-rose-600 hover:underline">Remove</button>
                                </div>
                            @endif
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600">Video (MP4, max 16 MB)</label>
                            <input type="file" accept="video/mp4" wire:model="buttonFiles.{{ $btnPath }}.video" class="mt-1 block w-full text-[11px]" />
                            @if (filled($activeBtn['video_name'] ?? null) && empty($activeBtn['video_clear']))
                                <div class="mt-1 flex items-center justify-between text-[11px] text-emerald-700">
                                    <span class="truncate">{{ $activeBtn['video_name'] }}</span>
                                    <button type="button" wire:click="clearButtonFile('{{ $btnPath }}', 'video')" class="text-rose-600 hover:underline">Remove</button>
                                </div>
                            @endif
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600">PDF Brochure (max 12 MB)</label>
                            <input type="file" accept="application/pdf" wire:model="buttonFiles.{{ $btnPath }}.document" class="mt-1 block w-full text-[11px]" />
                            @if (filled($activeBtn['document_name'] ?? null) && empty($activeBtn['document_clear']))
                                <div class="mt-1 flex items-center justify-between text-[11px] text-emerald-700">
                                    <span class="truncate">{{ $activeBtn['document_name'] }}</span>
                                    <button type="button" wire:click="clearButtonFile('{{ $btnPath }}', 'document')" class="text-rose-600 hover:underline">Remove</button>
                                </div>
                            @endif
                        </div>
                        <div class="border-t border-slate-200 pt-2">
                            <span class="block text-[11px] font-semibold text-slate-700">Google Maps Location Pin</span>
                            <div class="mt-1 grid grid-cols-2 gap-1.5">
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.location_name" placeholder="Place name" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.location_address" placeholder="Address" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.location_lat" placeholder="Latitude (27.17)" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.location_lng" placeholder="Longitude (78.00)" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                            </div>
                        </div>
                    </div>
                </details>

                @if ($parentNodeId !== null)
                    <button type="button" wire:click="removeNextButton('{{ $parentBtnPath }}', {{ $btnPosIndex }})" class="w-full rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        Delete this sub-button
                    </button>
                @elseif (count($buttons) > 1)
                    <button type="button" wire:click="removeChatButton({{ $btnPosIndex }})" class="w-full rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                        Delete this button
                    </button>
                @endif
            </div>
        @endif
    </div>
</div>

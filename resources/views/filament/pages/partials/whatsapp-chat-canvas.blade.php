@php
    $canvasNodes = [];
    $canvasEdges = [];
    $selectedNode = $canvasSelectedNode ?? 'trigger';
    $drawerOpen = (bool) ($canvasDrawerOpen ?? false);
    $savedLayout = is_array($canvasLayout ?? null) ? $canvasLayout : [];

    $posFor = static function (string $id, int $defaultX, int $defaultY) use ($savedLayout): array {
        if (isset($savedLayout[$id]) && is_array($savedLayout[$id])) {
            return [
                'x' => max(12, (int) ($savedLayout[$id]['x'] ?? $defaultX)),
                'y' => max(12, (int) ($savedLayout[$id]['y'] ?? $defaultY)),
            ];
        }

        return ['x' => $defaultX, 'y' => $defaultY];
    };

    $targetFlowMap = [];
    foreach ($availableTargetFlows ?? [] as $tf) {
        $targetFlowMap[(int) $tf['id']] = $tf;
    }

    $currentY = 28;
    $buttonLayouts = [];
    $hasSubMenus = false;

    foreach ($buttons as $bIdx => $btn) {
        $bAction = (string) ($btn['action'] ?? 'questions');
        $children = ($bAction === 'menu' && is_array($btn['buttons'] ?? null)) ? $btn['buttons'] : [];
        if ($children !== []) {
            $hasSubMenus = true;
        }
        $qShown = $bAction === 'questions' ? min(4, count($btn['questions'] ?? [])) : 0;
        $selfHeight = 205 + ($qShown * 32);
        $slotHeight = max($selfHeight, max(1, count($children)) * 225);
        $buttonLayouts[$bIdx] = [
            'topY' => $currentY,
            'midY' => $currentY + (int) (($slotHeight - $selfHeight) / 2),
            'children' => $children,
        ];
        $currentY += $slotHeight + 28;
    }

    $totalTreeHeight = max(280, $currentY - 28);
    $centerY = max(90, (int) ($totalTreeHeight / 2) - 65);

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

    $trigPos = $posFor('trigger', 28, $centerY);
    $canvasNodes[] = [
        'id' => 'trigger',
        'kind' => 'trigger',
        'header' => '1. When Parent Sends',
        'title' => trim((string) ($flowWord ?? '')) !== '' ? $flowWord : 'Set trigger word or phrase',
        'subtitle' => filled($flowKeywords ?? '') ? 'Or contains: '.\Illuminate\Support\Str::limit((string) $flowKeywords, 34) : 'Click to set trigger word & keywords',
        'items' => ! empty($flowWelcomeFallback) ? [['label' => 'Auto-welcome new contacts (24h)', 'nodeId' => 'trigger']] : [],
        'addAction' => null,
        'addLabel' => null,
        'btnPath' => null,
        'canIn' => false,
        'canOut' => true,
        'meta' => [],
        'x' => $trigPos['x'],
        'y' => $trigPos['y'],
        'buttonIndex' => null,
        'height' => 125,
    ];

    $welcomeItems = [];
    foreach ($buttons as $bIdx => $btn) {
        $welcomeItems[] = [
            'label' => trim((string) ($btn['title'] ?? '')) ?: 'Option '.($bIdx + 1),
            'nodeId' => 'btn_'.$bIdx,
            'buttonIndex' => (int) $bIdx,
        ];
    }

    $welPos = $posFor('welcome', 305, max(28, $centerY - 25));
    $canvasNodes[] = [
        'id' => 'welcome',
        'kind' => 'welcome',
        'header' => '2. Bot Sends Message',
        'title' => 'Welcome + Options',
        'subtitle' => \Illuminate\Support\Str::limit(trim((string) ($chatWelcome ?? '')) ?: 'Type your welcome message…', 70),
        'items' => $welcomeItems,
        'addAction' => count($buttons) < 10 ? 'addChatButton' : null,
        'addLabel' => '+ Add Option ('.count($buttons).'/10)',
        'btnPath' => null,
        'canIn' => true,
        'canOut' => true,
        'meta' => count($buttons) > 3 ? ['Interactive List (4–10)'] : [],
        'x' => $welPos['x'],
        'y' => $welPos['y'],
        'buttonIndex' => null,
        'height' => 135 + (count($welcomeItems) * 32) + (count($buttons) < 10 ? 34 : 0),
    ];
    $canvasEdges[] = ['id' => 'trigger->welcome', 'from' => 'trigger', 'to' => 'welcome', 'color' => '#f59e0b'];

    $buildBranchItems = static function (array $node, string $nodeId): array {
        $action = (string) ($node['action'] ?? 'questions');
        $items = [];
        if ($action === 'menu') {
            foreach ($node['buttons'] ?? [] as $cIdx => $sub) {
                $items[] = [
                    'label' => trim((string) ($sub['title'] ?? '')) ?: 'Sub '.($cIdx + 1),
                    'nodeId' => $nodeId.'_'.$cIdx,
                ];
            }
        } elseif ($action === 'questions') {
            foreach (array_slice($node['questions'] ?? [], 0, 3) as $qIdx => $q) {
                $qLabel = trim((string) ($q['label'] ?? '')) ?: 'Question '.($qIdx + 1);
                $items[] = [
                    'label' => ($qIdx + 1).'. '.\Illuminate\Support\Str::limit($qLabel, 26),
                    'nodeId' => $nodeId,
                ];
            }
            if (count($node['questions'] ?? []) > 3) {
                $items[] = ['label' => '+ '.(count($node['questions'] ?? []) - 3).' more questions', 'nodeId' => $nodeId];
            }
        }
        return $items;
    };

    foreach ($buttons as $bIdx => $btn) {
        $btnId = 'btn_'.$bIdx;
        $layout = $buttonLayouts[$bIdx];
        $bAction = (string) ($btn['action'] ?? 'questions');
        $bTitle = trim((string) ($btn['title'] ?? '')) ?: 'Option '.($bIdx + 1);
        $bItems = $buildBranchItems($btn, $btnId);

        $header = match ($bAction) {
            'menu' => '3. Sub-Menu',
            'handoff' => '3. Office Reply',
            'jump_flow' => '3. Jump to Flow',
            default => '3. Ask Questions',
        };
        $targetFlow = ($bAction === 'jump_flow' && filled($btn['target_form_id'] ?? null))
            ? ($targetFlowMap[(int) $btn['target_form_id']] ?? null)
            : null;
        $sub = match ($bAction) {
            'menu' => \Illuminate\Support\Str::limit(trim((string) ($btn['menu_message'] ?? '')) ?: 'Choose an option:', 42),
            'handoff' => \Illuminate\Support\Str::limit(trim((string) ($btn['handoff_message'] ?? '')) ?: 'Reply sent directly to parent', 46),
            'jump_flow' => $targetFlow ? '→ Opens: '.$targetFlow['name'].' ('.$targetFlow['trigger_word'].')' : 'Click to pick target flow',
            default => count($btn['questions'] ?? []) === 0 ? 'No questions yet — add below' : count($btn['questions'] ?? []).' '.(count($btn['questions'] ?? []) === 1 ? 'question' : 'questions'),
        };

        $addAct = null;
        $addLbl = null;
        if ($bAction === 'menu' && count($btn['buttons'] ?? []) < 10) {
            $addAct = 'addNextButton';
            $addLbl = '+ Add Sub-button';
        } elseif ($bAction === 'questions') {
            $addAct = 'addChatQuestion';
            $addLbl = '+ Add Question';
        }

        $statsMap = is_array($buttonStats ?? null) ? $buttonStats : [];
        $btnStat = isset($btn['id']) ? ($statsMap[(int) $btn['id']] ?? null) : null;
        $btnStatsLabel = ($btnStat && ($btnStat['taps'] ?? 0) > 0)
            ? $btnStat['taps'].' '.($btnStat['taps'] === 1 ? 'tap' : 'taps').' · '.$btnStat['done'].' done'
            : null;

        $btnPos = $posFor($btnId, 590, $layout['midY']);
        $canvasNodes[] = [
            'id' => $btnId,
            'kind' => 'button_'.$bAction,
            'header' => $header,
            'title' => $bTitle,
            'subtitle' => $sub,
            'items' => $bItems,
            'addAction' => $addAct,
            'addLabel' => $addLbl,
            'btnPath' => (string) $bIdx,
            'canIn' => true,
            'canOut' => $bAction === 'menu',
            'statsLabel' => $btnStatsLabel,
            'meta' => $mediaTagsFor($btn),
            'x' => $btnPos['x'],
            'y' => $btnPos['y'],
            'buttonIndex' => (int) $bIdx,
            'height' => 118 + (count($bItems) * 30) + ($addAct ? 32 : 0),
        ];
        $canvasEdges[] = ['id' => 'welcome->'.$btnId, 'from' => 'welcome', 'to' => $btnId, 'color' => '#3b82f6'];

        if ($bAction === 'menu' && $layout['children'] !== []) {
            foreach ($layout['children'] as $cIdx => $child) {
                $childId = 'btn_'.$bIdx.'_'.$cIdx;
                $cAction = (string) ($child['action'] ?? 'questions');
                $cTitle = trim((string) ($child['title'] ?? '')) ?: 'Sub '.($cIdx + 1);
                $cItems = $buildBranchItems($child, $childId);
                $cPath = $bIdx.'.buttons.'.$cIdx;

                $cHeader = match ($cAction) {
                    'menu' => '4. Sub-Menu',
                    'handoff' => '4. Office Reply',
                    'jump_flow' => '4. Jump to Flow',
                    default => '4. Ask Questions',
                };
                $cTarget = ($cAction === 'jump_flow' && filled($child['target_form_id'] ?? null))
                    ? ($targetFlowMap[(int) $child['target_form_id']] ?? null)
                    : null;
                $cSub = match ($cAction) {
                    'handoff' => \Illuminate\Support\Str::limit(trim((string) ($child['handoff_message'] ?? '')) ?: 'Office reply', 40),
                    'jump_flow' => $cTarget ? '→ Opens: '.$cTarget['name'] : 'Select target flow',
                    default => count($child['questions'] ?? []) === 0 ? 'Add questions below' : count($child['questions'] ?? []).' '.(count($child['questions'] ?? []) === 1 ? 'question' : 'questions'),
                };

                $cAddAct = $cAction === 'questions' ? 'addChatQuestion' : null;
                $cAddLbl = $cAction === 'questions' ? '+ Add Question' : null;

                $cStat = isset($child['id']) ? ($statsMap[(int) $child['id']] ?? null) : null;
                $cStatsLabel = ($cStat && ($cStat['taps'] ?? 0) > 0)
                    ? $cStat['taps'].' '.($cStat['taps'] === 1 ? 'tap' : 'taps').' · '.$cStat['done'].' done'
                    : null;

                $childPos = $posFor($childId, 875, $layout['topY'] + ($cIdx * 225));
                $canvasNodes[] = [
                    'id' => $childId,
                    'kind' => 'button_'.$cAction,
                    'header' => $cHeader,
                    'title' => $cTitle,
                    'subtitle' => $cSub,
                    'items' => $cItems,
                    'addAction' => $cAddAct,
                    'addLabel' => $cAddLbl,
                    'btnPath' => $cPath,
                    'canIn' => true,
                    'canOut' => false,
                    'statsLabel' => $cStatsLabel,
                    'meta' => $mediaTagsFor($child),
                    'x' => $childPos['x'],
                    'y' => $childPos['y'],
                    'buttonIndex' => (int) $bIdx,
                    'height' => 112 + (count($cItems) * 28) + ($cAddAct ? 30 : 0),
                ];
                $canvasEdges[] = ['id' => $btnId.'->'.$childId, 'from' => $btnId, 'to' => $childId, 'color' => '#6366f1'];
            }
        }
    }

    $endingX = $hasSubMenus ? 895 : 610;
    $maxX = collect($canvasNodes)->max('x') ?? $endingX;
    $maxBottom = collect($canvasNodes)->map(static fn (array $n): int => (int) $n['y'] + (int) ($n['height'] ?? 160))->max() ?? $totalTreeHeight;
    $stageWidth = max($endingX + 275, $maxX + 290);
    $stageHeight = max(540, $maxBottom + 60);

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
                $parentTitle = trim((string) ($buttons[$bIdx]['title'] ?? '')) ?: 'Option '.($bIdx + 1);
                $activeBtnLabel = $parentTitle.' → Sub-button '.($cIdx + 1);
            }
        } elseif (isset($buttons[$bIdx])) {
            $btnPath = (string) $bIdx;
            $btnPosIndex = $bIdx;
            $activeBtn = $buttons[$bIdx];
            $activeBtnLabel = 'Option '.($bIdx + 1);
        }
    }
@endphp

<style>
    .crm-canvas-split { display: flex; flex-direction: column; width: 100%; }
    .crm-canvas-main { position: relative; min-width: 0; flex: 1 1 0%; }
    .crm-canvas-drawer { display: flex; flex-direction: column; width: 100%; max-height: 660px; background: #fff; border-top: 1px solid #e2e8f0; }
    @media (min-width: 1024px) {
        .crm-canvas-split { flex-direction: row; align-items: stretch; }
        .crm-canvas-drawer { width: 390px; flex-shrink: 0; border-top: 0; border-left: 1px solid #e2e8f0; }
    }
</style>

<div class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-sm">
    {{-- Always-Visible Header Bar (never covered by slide-over drawer) --}}
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 py-2.5">
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">How it works</span>
            <span><strong>1.</strong> Click any card to edit</span>
            <span class="text-slate-300">·</span>
            <span><strong>2.</strong> Use <strong>+ Add</strong> inside cards to grow</span>
            <span class="text-slate-300">·</span>
            <span><strong>3.</strong> Drag <strong>⋮⋮</strong> to arrange</span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" wire:click="selectCanvasNode('ending', null, true)" class="rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-800 hover:bg-emerald-100">
                Settings &amp; Idle Reminder
            </button>
            <button type="button" wire:click="loadCoachingSample" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                Load Sample
            </button>
        </div>
    </div>

    <div class="crm-canvas-split">
        <div
            wire:key="canvas-{{ md5(json_encode($canvasNodes)) }}"
            class="crm-canvas-main"
            x-data="{
            nodes: @js($canvasNodes),
            edges: @js($canvasEdges),
            stageWidth: {{ $stageWidth }},
            stageHeight: {{ $stageHeight }},
            zoom: 0.85,
            draggingId: null,
            panning: false,
            panStartX: 0,
            panStartY: 0,
            panScrollLeft: 0,
            panScrollTop: 0,
            dragStartX: 0,
            dragStartY: 0,
            dragOffsetX: 0,
            dragOffsetY: 0,
            selectedId: @js($selectedNode),
            fitToScreen() {
                const vp = this.$refs.viewport;
                if (!vp || vp.clientWidth <= 0) return;
                const zoomW = (vp.clientWidth - 36) / this.stageWidth;
                const zoomH = (vp.clientHeight - 36) / this.stageHeight;
                this.zoom = Math.min(1, Math.max(0.38, +(Math.min(zoomW, zoomH)).toFixed(2)));
                vp.scrollLeft = 0;
                vp.scrollTop = 0;
            },
            focusSelectedNode() {
                const vp = this.$refs.viewport;
                if (!vp || vp.clientWidth <= 0) return;
                const zoomW = (vp.clientWidth - 36) / this.stageWidth;
                const zoomH = (vp.clientHeight - 36) / this.stageHeight;
                this.zoom = Math.min(1, Math.max(0.78, +(Math.min(zoomW, zoomH)).toFixed(2)));
                const target = this.nodes.find(n => n.id === this.selectedId);
                if (!target) return;
                const targetX = Math.max(0, (target.x * this.zoom) - (vp.clientWidth * 0.32));
                const targetY = Math.max(0, (target.y * this.zoom) - (vp.clientHeight * 0.32));
                vp.scrollTo({ left: targetX, top: targetY, behavior: 'smooth' });
            },
            startDrag(id, event) {
                const node = this.nodes.find(n => n.id === id);
                if (!node) return;
                this.draggingId = id;
                this.dragStartX = event.clientX;
                this.dragStartY = event.clientY;
                const rect = this.$refs.stage.getBoundingClientRect();
                this.dragOffsetX = (event.clientX - rect.left) / this.zoom - node.x;
                this.dragOffsetY = (event.clientY - rect.top) / this.zoom - node.y;
            },
            startPan(event) {
                if (this.draggingId) return;
                this.panning = true;
                this.panStartX = event.clientX;
                this.panStartY = event.clientY;
                this.panScrollLeft = this.$refs.viewport.scrollLeft;
                this.panScrollTop = this.$refs.viewport.scrollTop;
            },
            onMove(event) {
                if ((this.draggingId || this.panning) && event.buttons === 0) {
                    this.stopAll();
                    return;
                }
                if (this.panning) {
                    this.$refs.viewport.scrollLeft = this.panScrollLeft - (event.clientX - this.panStartX);
                    this.$refs.viewport.scrollTop = this.panScrollTop - (event.clientY - this.panStartY);
                    return;
                }
                if (!this.draggingId) return;
                const node = this.nodes.find(n => n.id === this.draggingId);
                if (!node) return;
                const rect = this.$refs.stage.getBoundingClientRect();
                node.x = Math.max(12, Math.round((event.clientX - rect.left) / this.zoom - this.dragOffsetX));
                node.y = Math.max(12, Math.round((event.clientY - rect.top) / this.zoom - this.dragOffsetY));
            },
            stopAll() {
                if (this.draggingId) {
                    const map = {};
                    this.nodes.forEach(n => { map[n.id] = { x: n.x, y: n.y }; });
                    $wire.updateCanvasPositions(map);
                }
                this.draggingId = null;
                this.panning = false;
            },
            triggerInlineAdd(node) {
                if (node.addAction === 'addChatButton') {
                    $wire.addChatButton();
                } else if (node.addAction === 'addNextButton') {
                    $wire.addNextButton(node.btnPath);
                } else if (node.addAction === 'addChatQuestion') {
                    $wire.addChatQuestion(node.btnPath);
                }
            },
            headerClass(kind) {
                if (kind === 'trigger') return 'bg-slate-900 text-amber-400';
                if (kind === 'welcome') return 'bg-blue-600 text-white';
                if (kind === 'button_menu') return 'bg-indigo-600 text-white';
                if (kind === 'button_handoff') return 'bg-amber-600 text-white';
                if (kind === 'button_jump_flow') return 'bg-violet-700 text-white';
                if (kind === 'button_questions') return 'bg-teal-600 text-white';
                return 'bg-slate-700 text-white';
            },
            edgeD(edge) {
                const a = this.nodes.find(n => n.id === edge.from);
                const b = this.nodes.find(n => n.id === edge.to);
                if (!a || !b) return '';
                const x1 = a.x + 236;
                const y1 = a.y + Math.min(72, Math.round((a.height || 130) * 0.45));
                const x2 = b.x;
                const y2 = b.y + 42;
                const dx = Math.max(42, Math.abs(x2 - x1) * 0.5);
                return `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
            },
            resetPositions() {
                $wire.resetCanvasLayout();
            }
        }"
        x-init="$nextTick(() => focusSelectedNode())"
        @pointermove.window="onMove($event)"
        @pointerup.window="stopAll()"
        @pointercancel.window="stopAll()"
        @blur.window="stopAll()"
    >
        {{-- Floating Zoom Controls (Bottom-Left, clear of scrollbar) --}}
        <div class="pointer-events-auto absolute bottom-6 left-4 z-20 flex items-center gap-1 rounded-xl border border-slate-200 bg-white/95 p-1 shadow-md backdrop-blur">
            <button type="button" @click="fitToScreen()" class="rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700 hover:bg-slate-200">Fit</button>
            <button type="button" @click="zoom = Math.max(0.38, +(zoom - 0.1).toFixed(2))" class="rounded-lg px-1.5 py-0.5 text-xs font-bold text-slate-700 hover:bg-slate-100">−</button>
            <span class="min-w-9 text-center text-[11px] font-semibold tabular-nums text-slate-600" x-text="Math.round(zoom * 100) + '%'"></span>
            <button type="button" @click="zoom = Math.min(1.25, +(zoom + 0.1).toFixed(2))" class="rounded-lg px-1.5 py-0.5 text-xs font-bold text-slate-700 hover:bg-slate-100">+</button>
            <button type="button" @click="resetPositions()" class="rounded-lg px-2 py-0.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">Reset</button>
        </div>

        {{-- Full-Width Canvas Viewport --}}
        <div
            x-ref="viewport"
            @pointerdown="startPan($event)"
            class="relative w-full cursor-grab active:cursor-grabbing overflow-auto"
            style="height: 660px; background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 22px 22px;"
        >
            <div
                x-ref="stage"
                class="relative"
                :style="`width: {{ $stageWidth }}px; height: {{ $stageHeight }}px; transform: scale(${zoom}); transform-origin: top left;`"
            >
                <svg class="pointer-events-none absolute inset-0 h-full w-full">
                    @foreach ($canvasEdges as $edge)
                        <path
                            d=""
                            :d="edgeD(@js($edge))"
                            fill="none"
                            stroke="{{ $edge['color'] }}"
                            stroke-width="2.5"
                            stroke-linecap="round"
                            opacity="0.88"
                        />
                    @endforeach
                </svg>

                <template x-for="node in nodes" :key="node.id">
                    <div
                        @click.stop="selectedId = node.id; $wire.selectCanvasNode(node.id, node.buttonIndex, true);"
                        :style="`left: ${node.x}px; top: ${node.y}px; width: 236px;`"
                        :class="selectedId === node.id ? 'ring-2 ring-amber-500 shadow-lg border-amber-400' : 'border-slate-200 shadow-sm hover:shadow-md'"
                        class="absolute cursor-pointer select-none rounded-2xl border bg-white text-slate-900 transition-all"
                    >
                        {{-- Visual Connector Dots --}}
                        <span x-show="node.canIn" class="pointer-events-none absolute -left-1.5 top-10 z-10 h-3 w-3 rounded-full border-2 border-white bg-slate-400 shadow"></span>
                        <span x-show="node.canOut" class="pointer-events-none absolute -right-1.5 top-10 z-10 h-3 w-3 rounded-full border-2 border-white bg-amber-500 shadow"></span>

                        <div class="flex items-center justify-between rounded-t-2xl px-3 py-2" :class="headerClass(node.kind)">
                            <div class="flex items-center gap-1.5">
                                <span
                                    title="Drag to move card"
                                    @pointerdown.stop="startDrag(node.id, $event)"
                                    @click.stop
                                    class="cursor-grab active:cursor-grabbing rounded px-1 py-0.5 text-[11px] font-bold opacity-80 hover:bg-white/20 hover:opacity-100"
                                >⋮⋮</span>
                                <span class="text-[10px] font-extrabold uppercase tracking-wider" x-text="node.header"></span>
                            </div>
                            <span class="rounded bg-white/20 px-1.5 py-0.5 text-[9px] font-bold">Edit</span>
                        </div>

                        <div class="p-3">
                            <p class="truncate text-sm font-bold text-slate-900" x-text="node.title"></p>
                            <p class="mt-0.5 line-clamp-2 text-[11px] leading-snug text-slate-500" x-text="node.subtitle"></p>

                            <div x-show="node.items && node.items.length > 0" class="mt-2 space-y-1">
                                <template x-for="(item, idx) in node.items" :key="idx">
                                    <button
                                        type="button"
                                        @click.stop="selectedId = item.nodeId; $wire.selectCanvasNode(item.nodeId, item.buttonIndex ?? node.buttonIndex, true);"
                                        class="flex w-full items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-left text-[11px] font-semibold text-slate-700 hover:border-amber-400 hover:bg-amber-50"
                                    >
                                        <span class="truncate" x-text="item.label"></span>
                                        <span class="ml-1 text-[10px] text-slate-400">›</span>
                                    </button>
                                </template>
                            </div>

                            <div x-show="node.meta && node.meta.length > 0" class="mt-2 flex flex-wrap gap-1">
                                <template x-for="tag in node.meta" :key="tag">
                                    <span class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800" x-text="tag"></span>
                                </template>
                            </div>

                            <button
                                x-show="node.addAction"
                                type="button"
                                @click.stop="triggerInlineAdd(node)"
                                class="mt-2.5 flex w-full items-center justify-center rounded-lg border border-dashed border-amber-400 bg-amber-50/70 px-2 py-1.5 text-[11px] font-bold text-amber-800 hover:bg-amber-100"
                                x-text="node.addLabel"
                            ></button>

                            <div x-show="node.kind === 'button_questions'" class="mt-2 flex items-center justify-center rounded-md bg-emerald-50 px-2 py-1 text-[10px] font-bold text-emerald-700">
                                ✓ Saves Lead in CRM
                            </div>
                            <div x-show="node.statsLabel" class="mt-1.5 flex items-center justify-center rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700" x-text="node.statsLabel"></div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Side-by-Side Node Editor Drawer (never hides canvas boxes on desktop) --}}
    @if ($drawerOpen)
        <div
            wire:key="drawer-{{ $selectedNode }}-{{ count($buttons) }}-{{ count($activeBtn['buttons'] ?? []) }}"
            class="crm-canvas-drawer"
        >
            <div class="flex items-center justify-between border-b border-slate-200 bg-gradient-to-r from-slate-50 to-white px-5 py-3.5">
                <div class="min-w-0">
                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-amber-800">
                        @if ($selectedNode === 'trigger') Step 1 · Trigger
                        @elseif ($selectedNode === 'welcome') Step 2 · Welcome
                        @elseif ($selectedNode === 'ending') Flow Settings · CRM
                        @else {{ $activeBtnLabel }}
                        @endif
                    </span>
                    <h3 class="mt-1 truncate text-base font-bold text-slate-900">
                        @if ($selectedNode === 'trigger') When Parent Sends
                        @elseif ($selectedNode === 'welcome') Welcome Message &amp; Options
                        @elseif ($selectedNode === 'ending') Lead &amp; Idle Reminder
                        @else {{ trim((string) ($activeBtn['title'] ?? '')) ?: 'Edit Option' }}
                        @endif
                    </h3>
                </div>
                <div class="flex items-center gap-2">
                    @if ($parentNodeId !== null)
                        <button type="button" wire:click="selectCanvasNode('{{ $parentNodeId }}', null, true)" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50">
                            ← Parent
                        </button>
                    @endif
                    <button
                        type="button"
                        wire:click="closeCanvasDrawer"
                        title="Close editor"
                        class="flex h-8 w-8 items-center justify-center rounded-full border border-slate-200 bg-white text-sm font-bold text-slate-500 shadow-2xs transition hover:bg-slate-100 hover:text-slate-800"
                    >
                        ✕
                    </button>
                </div>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto p-5">
                @if ($selectedNode === 'trigger')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Trigger word or phrase (up to 80 chars)</label>
                        <input type="text" maxlength="80" wire:model.blur="flowWord" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. admission or I want admission in IIT JEE" />
                        <p class="mt-1 text-[11px] text-slate-400">Matches when a parent types this exact word/phrase or taps a WhatsApp button with it.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Name for your team</label>
                        <input type="text" maxlength="80" wire:model.blur="flowName" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Admission enquiry" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Also trigger if message contains (comma-separated)</label>
                        <input type="text" maxlength="500" wire:model.blur="flowKeywords" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="neet, jee, fees, scholarship" />
                        <p class="mt-1 text-[11px] text-slate-400">If a parent sends any of these words inside a sentence, this flow starts automatically.</p>
                    </div>
                    @if (! empty($triggerConflicts))
                        <div class="space-y-1.5 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                            <div class="font-bold">Already used in another flow:</div>
                            @foreach ($triggerConflicts as $conflict)
                                <div class="flex items-center justify-between gap-2 rounded-lg bg-white/80 px-2.5 py-1.5 text-[11px]">
                                    <div class="min-w-0">
                                        <span class="font-semibold">{{ $conflict['name'] }}</span>
                                        <span class="text-slate-500">({{ $conflict['trigger_word'] }} · matched: {{ $conflict['matched_on'] }})</span>
                                    </div>
                                    <button type="button" wire:click="editFlow({{ $conflict['id'] }})" class="shrink-0 rounded bg-amber-600 px-2 py-0.5 text-[10px] font-bold text-white hover:bg-amber-700">Open flow</button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                        <input type="checkbox" wire:model.live="flowWelcomeFallback" class="rounded border-slate-300 text-amber-600" />
                        <span>Auto-send to brand-new contacts on their first message (24h cooldown)</span>
                    </label>
                @elseif ($selectedNode === 'welcome')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">First message</label>
                        <textarea wire:model.live.debounce.300ms="chatWelcome" rows="4" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Which course do you want?"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">If they reply something else</label>
                        <input type="text" wire:model.live.debounce.300ms="chatFallback" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Please tap one of the buttons above." />
                    </div>
                    <div class="space-y-2 border-t border-slate-100 pt-3">
                        <div class="rounded-lg border border-blue-100 bg-blue-50/70 px-2.5 py-1.5 text-[11px] text-blue-800">
                            @if (count($buttons) <= 3)
                                <strong>WhatsApp Format:</strong> Reply Buttons (1–3 options). Adding a 4th automatically switches to an Interactive List.
                            @else
                                <strong>WhatsApp Format:</strong> Interactive List Menu (4–10 options).
                            @endif
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-800">Options ({{ count($buttons) }}/10)</span>
                            @if (count($buttons) < 10)
                                <button type="button" wire:click="addChatButton" class="rounded-lg bg-amber-500 px-2.5 py-1 text-xs font-semibold text-white hover:bg-amber-600">+ Add Option</button>
                            @endif
                        </div>
                        @foreach ($buttons as $bIdx => $b)
                            <div class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 p-2">
                                <input type="text" maxlength="20" wire:model.live.debounce.300ms="chatButtons.{{ $bIdx }}.title" class="flex-1 rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium" placeholder="Option {{ $bIdx + 1 }}" />
                                <button type="button" wire:click="selectCanvasNode('btn_{{ $bIdx }}', {{ $bIdx }}, true)" class="rounded bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-slate-800">Edit →</button>
                                @if (count($buttons) > 1)
                                    <button type="button" wire:click="removeChatButton({{ $bIdx }})" title="Delete option" class="rounded px-1.5 py-1 text-xs font-bold text-rose-600 hover:bg-rose-50">×</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @elseif ($selectedNode === 'ending')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Thank-you message</label>
                        <textarea wire:model.live.debounce.300ms="chatThanks" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Thank you! Our team will call you shortly."></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Tag Lead Stream</label>
                        <input type="text" wire:model.live.debounce.300ms="flowStream" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. JEE, NEET, Foundation" />
                        <p class="mt-1 text-[11px] text-slate-400">Automatically tags new leads saved from this flow so counselors can filter by stream.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Auto-assign Counselor</label>
                        <select wire:model.live="flowAssignUserId" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Unassigned (queue)</option>
                            @foreach ($counselorOptions ?? [] as $uid => $uname)
                                <option value="{{ $uid }}">{{ $uname }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[11px] text-slate-400">Assigns completed leads from this flow straight to this staff member.</p>
                    </div>
                    <div x-data="{ nudgeOn: @entangle('flowNudgeEnabled').live }" class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                            <input type="checkbox" x-model="nudgeOn" class="rounded border-slate-300 text-amber-600" />
                            <span>Send 1-time drop-off nudge if unfinished</span>
                        </label>
                        <div x-show="nudgeOn" x-cloak class="mt-2.5 space-y-2">
                            <select wire:model.live="flowNudgeMinutes" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                                <option value="15">After 15 minutes</option>
                                <option value="30">After 30 minutes (recommended)</option>
                                <option value="60">After 1 hour</option>
                                <option value="120">After 2 hours</option>
                            </select>
                            <input type="text" wire:model.blur="flowNudgeMessage" placeholder="Optional nudge message..." class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs" />
                        </div>
                    </div>
                @elseif ($activeBtn !== null && $btnPath !== null)
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Text on button (up to 20 chars)</label>
                        <input type="text" maxlength="20" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.title" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        <p class="mt-1 text-[11px] text-slate-400">WhatsApp allows up to 20 characters on a button label.</p>
                    </div>

                    @php($buttonFlowMatches = ($activeBtn['action'] ?? 'questions') !== 'jump_flow' ? $this->matchingFlowsForButton((string) ($activeBtn['title'] ?? '')) : [])
                    @if ($buttonFlowMatches !== [])
                        <div class="space-y-1.5 rounded-xl border border-indigo-200 bg-indigo-50/70 p-2.5 text-[11px] text-indigo-950">
                            <div class="font-semibold">Existing flow already handles this topic:</div>
                            @foreach ($buttonFlowMatches as $bfMatch)
                                <div class="flex items-center justify-between gap-2 rounded-lg bg-white px-2 py-1.5">
                                    <div class="min-w-0 truncate">
                                        <span class="font-bold">{{ $bfMatch['name'] }}</span>
                                        <span class="text-slate-500">({{ $bfMatch['trigger_word'] }})</span>
                                    </div>
                                    <button type="button" wire:click="connectButtonToFlow('{{ $btnPath }}', {{ $bfMatch['id'] }})" class="shrink-0 rounded-md bg-indigo-600 px-2 py-1 text-[10px] font-bold text-white hover:bg-indigo-700">Connect flow</button>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">When they tap it</label>
                        <select wire:model.live="chatButtons.{{ $btnPath }}.action" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="questions">Ask questions and save a lead</option>
                            <option value="menu">Open the next buttons (Sub-Menu)</option>
                            <option value="jump_flow">Jump to another Flow (connect workflows)</option>
                            <option value="handoff">Send a message (office handoff)</option>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-400">
                            @switch($activeBtn['action'] ?? 'questions')
                                @case('menu') Shows another set of buttons or list options when tapped. @break
                                @case('jump_flow') Hands the parent straight into another flow instead of repeating questions here. @break
                                @case('handoff') Sends one final message and stops the bot so your team can reply. @break
                                @default Asks questions one-by-one on WhatsApp and saves a Lead in CRM.
                            @endswitch
                        </p>
                    </div>

                    @if (($activeBtn['action'] ?? 'questions') === 'jump_flow')
                        <div class="space-y-2.5 rounded-xl border border-violet-200 bg-violet-50/70 p-3">
                            <div>
                                <label class="block text-xs font-semibold text-violet-900">Which flow should open?</label>
                                <select wire:model.live="chatButtons.{{ $btnPath }}.target_form_id" class="mt-1 w-full rounded-lg border border-violet-300 bg-white px-3 py-2 text-xs">
                                    <option value="">Auto-match by button name (same trigger word)</option>
                                    @foreach ($availableTargetFlows ?? [] as $tf)
                                        <option value="{{ $tf['id'] }}">{{ $tf['name'] }} ({{ $tf['trigger_word'] }}) — {{ $tf['status'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @php($selectedTarget = filled($activeBtn['target_form_id'] ?? null) ? ($targetFlowMap[(int) $activeBtn['target_form_id']] ?? null) : null)
                            @if ($selectedTarget && ($selectedTarget['status'] ?? '') !== 'published')
                                <p class="rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] font-medium text-amber-800">
                                    This target flow is still a <strong>Draft</strong>. Publish it too so WhatsApp can open it.
                                </p>
                            @endif
                            @if (filled($activeBtn['target_form_id'] ?? null))
                                <button type="button" wire:click="openTargetFlow({{ (int) $activeBtn['target_form_id'] }})" class="w-full rounded-lg bg-violet-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-violet-800">
                                    Save &amp; open target flow →
                                </button>
                            @endif
                        </div>
                    @elseif (($activeBtn['action'] ?? 'questions') === 'handoff')
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Reply message</label>
                            <textarea wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.handoff_message" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                        </div>
                    @elseif (($activeBtn['action'] ?? 'questions') === 'menu')
                        <div class="space-y-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700">Prompt above sub-buttons</label>
                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.menu_message" placeholder="Choose an option:" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs" />
                            </div>
                            <div class="flex items-center justify-between pt-1">
                                <span class="text-xs font-bold text-slate-800">Sub-buttons ({{ count($activeBtn['buttons'] ?? []) }}/10)</span>
                                @if (count($activeBtn['buttons'] ?? []) < 10)
                                    <button type="button" wire:click="addNextButton('{{ $btnPath }}')" class="rounded-lg bg-amber-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-amber-600">+ Add sub-button</button>
                                @endif
                            </div>
                            <div class="space-y-1.5">
                                @foreach ($activeBtn['buttons'] ?? [] as $cIdx => $sub)
                                    <div class="flex items-center justify-between gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5">
                                        <button type="button" wire:click="selectCanvasNode('{{ $selectedNode }}_{{ $cIdx }}', null, true)" class="flex-1 truncate text-left text-xs font-semibold text-slate-800 hover:text-amber-600">
                                            {{ trim((string) ($sub['title'] ?? '')) ?: 'Sub-button '.($cIdx + 1) }} →
                                        </button>
                                        @if (count($activeBtn['buttons'] ?? []) > 1)
                                            <button type="button" wire:click="removeNextButton('{{ $btnPath }}', {{ $cIdx }})" class="text-xs font-semibold text-rose-600 hover:underline">×</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <div class="space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-1">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-800">Questions ({{ count($activeBtn['questions'] ?? []) }})</span>
                                    <button type="button" wire:click="copyQuestionsToSiblings('{{ $btnPath }}')" title="Copy these questions to other Ask-Questions options in this same menu" class="text-[10px] font-bold text-indigo-700 hover:underline">Copy to siblings</button>
                                </div>
                                <div class="flex flex-wrap gap-1">
                                    <button type="button" wire:click="addLeadQuestion('{{ $btnPath }}', 'child_name')" class="rounded border border-slate-200 px-2 py-0.5 text-[11px] font-medium hover:bg-slate-50">+ Name</button>
                                    <button type="button" wire:click="addLeadQuestion('{{ $btnPath }}', 'mobile')" class="rounded border border-slate-200 px-2 py-0.5 text-[11px] font-medium hover:bg-slate-50">+ Mobile</button>
                                    <button type="button" wire:click="addChatQuestion('{{ $btnPath }}')" class="rounded bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-amber-600">+ Q</button>
                                </div>
                            </div>
                            @foreach ($activeBtn['questions'] ?? [] as $qIdx => $q)
                                <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-bold uppercase text-slate-500">Question {{ $qIdx + 1 }}</span>
                                        <div class="flex items-center gap-2">
                                            @if ($qIdx > 0)
                                                <button type="button" wire:click="moveChatQuestion('{{ $btnPath }}', {{ $qIdx }}, -1)" class="text-[11px] font-bold text-slate-600 hover:text-slate-900">↑</button>
                                            @endif
                                            @if ($qIdx < count($activeBtn['questions'] ?? []) - 1)
                                                <button type="button" wire:click="moveChatQuestion('{{ $btnPath }}', {{ $qIdx }}, 1)" class="text-[11px] font-bold text-slate-600 hover:text-slate-900">↓</button>
                                            @endif
                                            <button type="button" wire:click="removeChatQuestion('{{ $btnPath }}', {{ $qIdx }})" class="text-[11px] font-semibold text-rose-600 hover:underline">Remove</button>
                                        </div>
                                    </div>
                                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.label" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs" placeholder="Question text..." />
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.saves_as" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                            <option value="child_name">Saves as: Student name</option>
                                            <option value="father_name">Saves as: Father's name</option>
                                            <option value="mobile">Saves as: Mobile</option>
                                            <option value="date_of_birth">Saves as: Date of birth</option>
                                            <option value="gender">Saves as: Gender</option>
                                            <option value="course">Saves as: Course</option>
                                            <option value="class_name">Saves as: Class</option>
                                            <option value="city">Saves as: City</option>
                                            <option value="school_name">Saves as: School</option>
                                            <option value="reply">Saves as: Chat notes</option>
                                        </select>
                                        <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.field_type" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-[11px]">
                                            <option value="short_text">Short answer</option>
                                            <option value="note">Longer note</option>
                                            <option value="mobile">10-digit mobile</option>
                                            <option value="date">Date</option>
                                            <option value="choices">Buttons / List (up to 10)</option>
                                            <option value="course_list">Course list</option>
                                        </select>
                                    </div>
                                    @if (($q['field_type'] ?? 'short_text') === 'choices')
                                        <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.choices" placeholder="Comma-separated options (up to 10)" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-[11px]" />
                                    @endif
                                    <label class="flex items-center gap-1.5 text-[11px] text-slate-600">
                                        <input type="checkbox" wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.is_required" class="rounded border-slate-300 text-amber-600" />
                                        <span>Required question</span>
                                    </label>

                                    <div class="mt-1.5 border-t border-slate-200/80 pt-2">
                                        <div class="flex items-center justify-between">
                                            <span class="text-[10px] font-bold uppercase tracking-wide text-slate-500">If / Else Rules</span>
                                            <button type="button" wire:click="addQuestionConditionRule('{{ $btnPath }}', {{ $qIdx }})" class="rounded bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-700 hover:bg-indigo-100">+ Add Rule</button>
                                        </div>
                                        <p class="mt-0.5 text-[10px] text-slate-400">When a rule matches, it saves the lead so far, skips remaining questions, and replies or jumps.</p>
                                        @foreach (($q['condition_rules'] ?? []) as $rIdx => $rule)
                                            <div wire:key="qrule-{{ $btnPath }}-{{ $qIdx }}-{{ $rIdx }}" class="mt-1.5 space-y-1.5 rounded-lg border border-indigo-200 bg-white p-2">
                                                <div class="grid grid-cols-2 gap-1.5">
                                                    <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.condition_rules.{{ $rIdx }}.operator" class="rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                        <option value="gte">Number &gt;=</option>
                                                        <option value="lte">Number &lt;=</option>
                                                        <option value="gt">Number &gt;</option>
                                                        <option value="lt">Number &lt;</option>
                                                        <option value="eq">Equals (=)</option>
                                                        <option value="contains">Contains text</option>
                                                        <option value="not_contains">Does not contain</option>
                                                    </select>
                                                    <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.condition_rules.{{ $rIdx }}.value" placeholder="Value (e.g. 90, Agra)" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                                </div>
                                                <div class="flex items-center gap-1.5">
                                                    <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.condition_rules.{{ $rIdx }}.target_type" class="flex-1 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                        <option value="reply_message">Send custom reply</option>
                                                        <option value="jump_flow">Jump to another Flow</option>
                                                    </select>
                                                    <button type="button" wire:click="removeQuestionConditionRule('{{ $btnPath }}', {{ $qIdx }}, {{ $rIdx }})" class="text-[10px] font-semibold text-rose-600 hover:underline">Remove</button>
                                                </div>
                                                @if (($rule['target_type'] ?? 'reply_message') === 'jump_flow')
                                                    <select wire:model.live="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.condition_rules.{{ $rIdx }}.target_form_id" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-[11px]">
                                                        <option value="">Select target flow…</option>
                                                        @foreach ($availableTargetFlows ?? [] as $tf)
                                                            <option value="{{ $tf['id'] }}">{{ $tf['name'] }} ({{ $tf['trigger_word'] }})</option>
                                                        @endforeach
                                                    </select>
                                                @endif
                                                <input type="text" wire:model.live.debounce.300ms="chatButtons.{{ $btnPath }}.questions.{{ $qIdx }}.condition_rules.{{ $rIdx }}.reply_message" placeholder="Custom message when matched…" class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="space-y-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs">
                        <span class="block font-bold text-slate-800">Attachments (sent when button is tapped)</span>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600">Photo (JPG/PNG, max 5 MB)</label>
                            <input type="file" accept="image/jpeg,image/png" wire:model="chatButtons.{{ $btnPath }}.image_file" class="mt-1 block w-full text-[11px] text-slate-600 file:mr-2 file:rounded-md file:border-0 file:bg-amber-50 file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-amber-800 hover:file:bg-amber-100" />
                            <span wire:loading wire:target="chatButtons.{{ $btnPath }}.image_file" class="mt-1 block text-[11px] text-amber-600">Uploading photo…</span>
                            @if (filled($activeBtn['image_name'] ?? null) && empty($activeBtn['image_clear']))
                                <div class="mt-1 flex items-center justify-between text-[11px] text-emerald-700">
                                    <span class="truncate">Saved: {{ $activeBtn['image_name'] }}</span>
                                    <button type="button" wire:click="clearButtonFile('{{ $btnPath }}', 'image')" class="text-rose-600 hover:underline">Remove</button>
                                </div>
                            @endif
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600">Video (MP4, max 16 MB)</label>
                            <input type="file" accept="video/mp4" wire:model="chatButtons.{{ $btnPath }}.video_file" class="mt-1 block w-full text-[11px] text-slate-600 file:mr-2 file:rounded-md file:border-0 file:bg-amber-50 file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-amber-800 hover:file:bg-amber-100" />
                            <span wire:loading wire:target="chatButtons.{{ $btnPath }}.video_file" class="mt-1 block text-[11px] text-amber-600">Uploading video…</span>
                            @if (filled($activeBtn['video_name'] ?? null) && empty($activeBtn['video_clear']))
                                <div class="mt-1 flex items-center justify-between text-[11px] text-emerald-700">
                                    <span class="truncate">Saved: {{ $activeBtn['video_name'] }}</span>
                                    <button type="button" wire:click="clearButtonFile('{{ $btnPath }}', 'video')" class="text-rose-600 hover:underline">Remove</button>
                                </div>
                            @endif
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600">PDF Brochure (max 12 MB)</label>
                            <input type="file" accept="application/pdf" wire:model="chatButtons.{{ $btnPath }}.document_file" class="mt-1 block w-full text-[11px] text-slate-600 file:mr-2 file:rounded-md file:border-0 file:bg-amber-50 file:px-2.5 file:py-1 file:text-[11px] file:font-semibold file:text-amber-800 hover:file:bg-amber-100" />
                            <span wire:loading wire:target="chatButtons.{{ $btnPath }}.document_file" class="mt-1 block text-[11px] text-amber-600">Uploading PDF…</span>
                            @if (filled($activeBtn['document_name'] ?? null) && empty($activeBtn['document_clear']))
                                <div class="mt-1 flex items-center justify-between text-[11px] text-emerald-700">
                                    <span class="truncate">Saved: {{ $activeBtn['document_name'] }}</span>
                                    <button type="button" wire:click="clearButtonFile('{{ $btnPath }}', 'document')" class="text-rose-600 hover:underline">Remove</button>
                                </div>
                            @endif
                        </div>
                        <div class="border-t border-slate-200 pt-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="block text-[11px] font-semibold text-slate-700">Google Maps Location Pin</span>
                                <button type="button" wire:click="applyLocationToAllButtons('{{ $btnPath }}')" class="text-[10px] font-bold text-indigo-700 hover:underline">Apply to all options</button>
                            </div>
                            <div class="mt-1 grid grid-cols-2 gap-1.5">
                                <input type="text" wire:model.blur="chatButtons.{{ $btnPath }}.location_name" placeholder="Place name" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                <input type="text" wire:model.blur="chatButtons.{{ $btnPath }}.location_address" placeholder="Address" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                <input type="text" wire:model.blur="chatButtons.{{ $btnPath }}.location_lat" placeholder="Latitude (27.17)" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                                <input type="text" wire:model.blur="chatButtons.{{ $btnPath }}.location_lng" placeholder="Longitude (78.00)" class="rounded border border-slate-300 bg-white px-2 py-1 text-[11px]" />
                            </div>
                        </div>
                    </div>

                    @if ($parentNodeId !== null)
                        <button type="button" wire:click="removeNextButton('{{ $parentBtnPath }}', {{ $btnPosIndex }})" class="w-full rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                            Delete this sub-button
                        </button>
                    @elseif (count($buttons) > 1)
                        <button type="button" wire:click="removeChatButton({{ $btnPosIndex }})" class="w-full rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                            Delete this button
                        </button>
                    @endif
                @endif
            </div>

            {{-- Clean Sticky Drawer Footer --}}
            <div class="border-t border-slate-200 bg-slate-50 px-5 py-3">
                <button
                    type="button"
                    wire:click="closeCanvasDrawer"
                    @if ($activeBtn !== null)
                        wire:loading.attr="disabled"
                        wire:target="chatButtons.{{ $btnPath }}.image_file,chatButtons.{{ $btnPath }}.video_file,chatButtons.{{ $btnPath }}.document_file"
                    @endif
                    class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    @if ($activeBtn !== null)
                        <span wire:loading.remove wire:target="chatButtons.{{ $btnPath }}.image_file,chatButtons.{{ $btnPath }}.video_file,chatButtons.{{ $btnPath }}.document_file">Apply &amp; Close</span>
                        <span wire:loading wire:target="chatButtons.{{ $btnPath }}.image_file,chatButtons.{{ $btnPath }}.video_file,chatButtons.{{ $btnPath }}.document_file">Uploading attachment…</span>
                    @else
                        <span>Apply &amp; Close</span>
                    @endif
                </button>
            </div>
        </div>
    @endif
    </div>
</div>

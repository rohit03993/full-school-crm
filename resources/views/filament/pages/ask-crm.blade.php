<x-filament-panels::page>
    <div
        class="mx-auto flex h-[calc(100dvh-13rem)] min-h-[30rem] max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-sm dark:border-white/10 dark:bg-slate-900"
        x-data="{ pendingQuestion: '' }"
        x-on:ask-crm-done.window="pendingQuestion = ''"
    >
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 bg-gradient-to-r from-amber-500 to-amber-600 px-5 py-3.5 text-white dark:border-white/10">
            <div class="flex items-center gap-3">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/20 text-lg">✨</span>
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-bold tracking-tight">TaskBook AI</h2>
                        <span class="rounded-full bg-white/20 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-white">{{ $roleBadge ?? 'Staff Mode' }}</span>
                    </div>
                    <p class="text-xs text-amber-50">
                        @if ($lastStudentName)
                            Focused on: <strong>{{ $lastStudentName }}</strong>
                        @else
                            Scoped to your assigned classes &amp; permissions
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if ($lastStudentName)
                    <button
                        type="button"
                        wire:click="clearStudentContext"
                        class="rounded-full border border-white/40 bg-white/15 px-3 py-1 text-xs font-semibold text-white transition hover:bg-white/25"
                    >
                        Switch student
                    </button>
                @endif
                @if (count($messages) > 1)
                    <button
                        type="button"
                        wire:click="clearChat"
                        class="rounded-full border border-white/40 bg-white/15 px-3 py-1 text-xs font-semibold text-white transition hover:bg-white/25"
                    >
                        Clear chat
                    </button>
                @endif
            </div>
        </div>

        <div
            class="flex-1 space-y-3 overflow-y-auto bg-slate-50/70 p-4 sm:p-5 dark:bg-slate-950/60"
            x-data
            x-effect="$nextTick(() => { $el.scrollTop = $el.scrollHeight })"
        >
            @foreach ($messages as $item)
                @php
                    $isUser = ($item['role'] ?? '') === 'user';
                    $rawText = (string) ($item['text'] ?? '');
                    $escaped = e($rawText);
                    $escaped = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
                    $escaped = preg_replace('/`([^`\n]+)`/', '<code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-800 dark:bg-slate-800 dark:text-amber-200">$1</code>', $escaped) ?? $escaped;
                    $formattedText = preg_replace_callback(
                        '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
                        fn (array $m): string => '<a href="'.$m[2].'" class="mt-1 inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-950 transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/20 dark:text-amber-100">'.$m[1].' →</a>',
                        $escaped,
                    ) ?? $escaped;
                @endphp
                <div class="flex items-end gap-2 {{ $isUser ? 'justify-end' : 'justify-start' }}">
                    @unless ($isUser)
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-xs text-amber-700 dark:text-amber-300">✨</span>
                    @endunless
                    <div @class([
                        'max-w-[85%] rounded-2xl px-4 py-2.5 text-sm leading-relaxed shadow-xs whitespace-pre-line',
                        'rounded-br-sm bg-amber-500 font-medium text-slate-950' => $isUser,
                        'rounded-bl-sm border border-slate-200/80 bg-white text-slate-800 dark:border-white/10 dark:bg-slate-900 dark:text-slate-100' => ! $isUser,
                    ])>{!! $formattedText !!}</div>
                </div>
            @endforeach

            <template x-if="pendingQuestion !== ''">
                <div class="flex items-end justify-end gap-2">
                    <div class="max-w-[85%] rounded-2xl rounded-br-sm bg-amber-500 px-4 py-2.5 text-sm font-medium text-slate-950 shadow-xs whitespace-pre-line" x-text="pendingQuestion"></div>
                </div>
            </template>

            <div wire:loading wire:target="send,askExample" class="flex items-end justify-start gap-2">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-xs text-amber-700 dark:text-amber-300">✨</span>
                <div class="rounded-2xl rounded-bl-sm border border-slate-200/80 bg-white px-4 py-2.5 text-xs font-medium text-slate-500 dark:border-white/10 dark:bg-slate-900 dark:text-slate-400">
                    Thinking…
                </div>
            </div>
        </div>

        <div class="border-t border-slate-200/80 bg-white p-3.5 dark:border-white/10 dark:bg-slate-900">
            <div class="mb-2.5 flex flex-wrap gap-1.5">
                @foreach (($suggestions ?: ['Tell me about my tasks', 'Batch attendance summary', 'Pending homework today']) as $promptChip)
                    <button
                        type="button"
                        wire:click="askExample({{ \Illuminate\Support\Js::from($promptChip) }})"
                        wire:loading.attr="disabled"
                        class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 dark:border-white/10 dark:bg-slate-800 dark:text-slate-300"
                    >
                        {{ $promptChip }}
                    </button>
                @endforeach
            </div>

            <form
                x-on:submit.prevent="
                    const q = ($refs.askInput?.value || '').trim();
                    if (! q) return;
                    pendingQuestion = q;
                    $refs.askInput.value = '';
                    $wire.set('message', q, false);
                    $wire.send().finally(() => { pendingQuestion = ''; });
                "
                class="flex items-center gap-2"
            >
                <input
                    x-ref="askInput"
                    type="text"
                    placeholder="Ask TaskBook AI about a student, attendance, homework, marks, or fees…"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:bg-white focus:ring-amber-500 dark:border-white/10 dark:bg-slate-800 dark:text-white"
                    autocomplete="off"
                />
                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="send,askExample"
                    class="shrink-0 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-semibold text-slate-950 shadow-xs transition hover:bg-amber-400 disabled:opacity-60"
                >
                    <span wire:loading.remove wire:target="send,askExample">Ask</span>
                    <span wire:loading wire:target="send,askExample">…</span>
                </button>
            </form>
        </div>
    </div>
</x-filament-panels::page>

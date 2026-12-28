<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ \App\Services\PwaManifestService::themeColor() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Parent & Student Portal') — {{ $institute['name'] ?? config('app.name') }}</title>

    <x-pwa.head />

    @if (! empty($institute['favicon_url']))
        <link rel="icon" href="{{ $institute['favicon_url'] }}"@if (! empty($institute['favicon_type'])) type="{{ $institute['favicon_type'] }}"@endif>
    @else
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @endif

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700|playfair-display:500,600,700" rel="stylesheet">

    @include('partials.vite-assets', ['assets' => ['resources/css/app.css', 'resources/js/app.js']])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.9/dist/cdn.min.js"></script>
    @stack('head')
</head>
<body class="min-h-screen bg-navy-50 pt-[env(safe-area-inset-top)] text-navy-900 antialiased pb-portal-nav lg:pb-0">
    @if (! $__env->hasSection('hide_bottom_nav'))
        @include('portal.partials.portal-navigation')
    @endif

    <div class="lg:pl-64">
        <header class="sticky top-0 z-40 border-b border-navy-100/80 bg-white/95 shadow-sm backdrop-blur-md supports-[backdrop-filter]:bg-white/80 lg:hidden">
            <div class="mx-auto flex max-w-lg items-center gap-3 px-4 py-3">
                @hasSection('avatar')
                    @yield('avatar')
                @endif

                <div class="min-w-0 flex-1">
                    <p class="truncate text-[11px] font-bold uppercase tracking-wider text-brand-600">
                        @yield('eyebrow', 'Parent & Student')
                    </p>
                    <h1 class="truncate font-display text-lg font-bold leading-tight text-navy-900">
                        @yield('heading')
                    </h1>
                    @hasSection('subheading')
                        <p class="truncate text-xs text-navy-500">@yield('subheading')</p>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    @yield('header_actions')
                </div>
            </div>
        </header>

        <header class="hidden border-b border-navy-100 bg-white px-8 py-6 lg:block">
            <div class="mx-auto max-w-5xl">
                <p class="text-[11px] font-bold uppercase tracking-wider text-brand-600">
                    @yield('eyebrow', 'Parent & Student')
                </p>
                <h1 class="mt-1 font-display text-2xl font-bold text-navy-900">
                    @yield('heading')
                </h1>
                @hasSection('subheading')
                    <p class="mt-1 text-sm text-navy-500">@yield('subheading')</p>
                @endif
            </div>
        </header>

        <main class="mx-auto max-w-lg px-4 py-4 sm:max-w-2xl sm:py-5 lg:max-w-5xl lg:px-8 lg:py-8">
            @if (session('portal_success'))
                <div class="mb-4 flex gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">
                    <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-xs font-bold text-white">✓</span>
                    <p>{{ session('portal_success') }}</p>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    @stack('scripts')

    <script>
        (function () {
            const dashboardPath = @json(parse_url(route('portal.dashboard'), PHP_URL_PATH));
            const validTabs = ['home', 'fees', 'marks', 'admission', 'more'];

            function currentTab() {
                const hash = window.location.hash.replace('#', '');
                return validTabs.includes(hash) ? hash : 'home';
            }

            function setActive() {
                const path = window.location.pathname;
                const onHomework = path.includes('/homework');
                const onDashboard = path === dashboardPath || path === dashboardPath + '/';
                const tab = onDashboard ? currentTab() : null;

                document.querySelectorAll('[data-portal-nav]').forEach(function (link) {
                    const key = link.getAttribute('data-portal-nav');
                    const context = link.getAttribute('data-portal-nav-context');
                    let isActive = false;

                    if (onHomework) {
                        isActive = key === 'homework';
                    } else if (onDashboard) {
                        if (context === 'bottom') {
                            isActive = key === tab || (tab === 'admission' && key === 'more');
                        } else {
                            isActive = key === tab;
                        }
                    }

                    link.classList.toggle('text-brand-700', isActive && context === 'bottom');
                    link.classList.toggle('text-navy-500', ! isActive && context === 'bottom');
                    link.classList.toggle('portal-sidebar-link--active', isActive && context === 'sidebar');
                    link.toggleAttribute('aria-current', isActive ? 'page' : false);

                    if (context !== 'bottom') {
                        return;
                    }

                    let indicator = link.querySelector('[data-nav-indicator]');
                    if (isActive && ! indicator) {
                        indicator = document.createElement('span');
                        indicator.setAttribute('data-nav-indicator', '');
                        indicator.className = 'absolute inset-x-3 bottom-0.5 h-0.5 rounded-full bg-brand-500';
                        indicator.setAttribute('aria-hidden', 'true');
                        link.appendChild(indicator);
                    } else if (! isActive && indicator) {
                        indicator.remove();
                    }
                });
            }

            window.addEventListener('hashchange', setActive);
            document.addEventListener('DOMContentLoaded', setActive);
            document.addEventListener('alpine:initialized', setActive);
            window.portalNavRefresh = setActive;
        })();
    </script>

    @if (session()->has('student_portal_id'))
        <x-pwa.install-prompt />

        <div
            x-data="{
                open: false,
                sending: false,
                listening: false,
                supportsVoice: typeof window !== 'undefined' && ('SpeechRecognition' in window || 'webkitSpeechRecognition' in window),
                input: '',
                suggestions: ['Attendance this month', 'Pending homework', 'Pending fees', 'Latest exam marks'],
                messages: [{ role: 'assistant', text: 'Hi! I am **TaskBook AI**. Ask about your child’s attendance, homework, exam marks, or fee balance.' }],
                formatReply(raw) {
                    const esc = String(raw || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    return esc
                        .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
                        .replace(/`([^`\n]+)`/g, '<code class=&quot;rounded bg-slate-100 px-1 py-0.5 text-[11px] font-semibold&quot;>$1</code>')
                        .replace(/\n/g, '<br>');
                },
                startVoice() {
                    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
                    if (! SR || this.listening) return;
                    const rec = new SR();
                    rec.lang = 'en-IN';
                    rec.interimResults = false;
                    rec.maxAlternatives = 1;
                    this.listening = true;
                    rec.onresult = (e) => {
                        const transcript = e.results?.[0]?.[0]?.transcript?.trim();
                        if (transcript) {
                            this.send(transcript);
                        }
                    };
                    rec.onerror = () => { this.listening = false; };
                    rec.onend = () => { this.listening = false; };
                    rec.start();
                },
                async send(preset = null) {
                    const q = (preset ?? this.input).trim();
                    if (! q || this.sending) return;
                    if (! preset) this.input = '';
                    this.messages.push({ role: 'user', text: q });
                    this.sending = true;
                    this.$nextTick(() => { if (this.$refs.list) this.$refs.list.scrollTop = this.$refs.list.scrollHeight; });
                    try {
                        const res = await fetch('{{ route('portal.taskbook-ai.ask') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ question: q, history: this.messages.slice(-10) })
                        });
                        const data = await res.json();
                        this.messages.push({ role: 'assistant', text: data.reply || 'Sorry, please try again.' });
                        if (Array.isArray(data.suggestions) && data.suggestions.length > 0) {
                            this.suggestions = data.suggestions;
                        }
                    } catch (e) {
                        this.messages.push({ role: 'assistant', text: 'Could not connect right now. Please try again.' });
                    } finally {
                        this.sending = false;
                        this.$nextTick(() => { if (this.$refs.list) this.$refs.list.scrollTop = this.$refs.list.scrollHeight; });
                    }
                }
            }"
            class="fixed bottom-20 end-3.5 z-40 lg:bottom-4 lg:end-4"
        >
            <div
                x-show="open"
                x-cloak
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-3 scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                x-transition:leave-end="opacity-0 translate-y-2 scale-95"
                class="mb-2.5 flex h-[29rem] w-[min(22.5rem,calc(100vw-1.75rem))] flex-col overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-2xl"
            >
                <div class="flex items-center justify-between bg-gradient-to-r from-slate-900 to-slate-800 px-4 py-3 text-white">
                    <div class="flex items-center gap-2.5">
                        <div class="relative flex h-8 w-8 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-xs">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                            </svg>
                            <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-slate-900 bg-emerald-400"></span>
                        </div>
                        <div>
                            <p class="text-sm font-bold leading-tight">TaskBook AI</p>
                            <p class="text-[11px] text-slate-300">Attendance, homework, marks &amp; fees</p>
                        </div>
                    </div>
                    <button type="button" x-on:click="open = false" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-300 transition hover:bg-white/10 hover:text-white" aria-label="Close TaskBook AI">✕</button>
                </div>

                <div x-ref="list" class="flex-1 space-y-2.5 overflow-y-auto bg-gradient-to-b from-slate-50 to-slate-100/70 p-3.5 text-xs">
                    <template x-for="(m, i) in messages" :key="i">
                        <div :class="m.role === 'user' ? 'flex justify-end' : 'flex items-end gap-1.5 justify-start'">
                            <span x-show="m.role !== 'user'" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-amber-400 to-orange-500 text-white">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/></svg>
                            </span>
                            <div
                                :class="m.role === 'user'
                                    ? 'max-w-[85%] whitespace-pre-line rounded-2xl rounded-br-sm bg-gradient-to-br from-amber-500 to-amber-600 px-3 py-2 font-medium text-white shadow-xs'
                                    : 'max-w-[85%] rounded-2xl rounded-bl-sm border border-slate-200 bg-white px-3 py-2 leading-relaxed text-slate-800 shadow-xs'"
                                x-html="m.role === 'user' ? m.text.replace(/</g, '&lt;') : formatReply(m.text)"
                            ></div>
                        </div>
                    </template>
                    <div x-show="sending" class="flex items-end gap-1.5">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-amber-500 to-orange-500 text-[10px] text-white">✨</span>
                        <div class="flex items-center gap-1 rounded-2xl rounded-bl-sm border border-slate-200 bg-white px-3 py-2.5 shadow-xs">
                            <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.3s]"></span>
                            <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500 [animation-delay:-0.15s]"></span>
                            <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-amber-500"></span>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-200 bg-white p-2.5">
                    <div class="mb-2 flex flex-wrap gap-1">
                        <template x-for="(chip, idx) in suggestions" :key="idx">
                            <button type="button" x-on:click="send(chip)" x-text="chip" class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[10px] font-semibold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50"></button>
                        </template>
                    </div>
                    <form x-on:submit.prevent="send()" class="flex items-center gap-1.5 rounded-2xl border border-slate-200 bg-slate-50 p-1 focus-within:border-amber-500 focus-within:bg-white">
                        <input
                            type="text"
                            x-model="input"
                            placeholder="Ask about your child…"
                            class="w-full border-0 bg-transparent px-2.5 py-1.5 text-xs text-slate-900 focus:outline-none"
                        />
                        <button
                            type="button"
                            x-show="supportsVoice"
                            x-on:click="startVoice()"
                            :class="listening ? 'bg-rose-500 text-white animate-pulse' : 'text-slate-500 hover:bg-slate-200/70'"
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl transition"
                            title="Speak your question"
                            aria-label="Voice input"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/></svg>
                        </button>
                        <button type="submit" :disabled="sending" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-gradient-to-r from-amber-500 to-orange-500 text-xs font-bold text-white shadow-xs transition hover:opacity-95 disabled:opacity-50" aria-label="Send">↑</button>
                    </form>
                </div>
            </div>

            <button
                type="button"
                x-on:click="open = ! open"
                class="relative ms-auto flex h-12 w-12 items-center justify-center rounded-full border border-amber-400/40 bg-slate-900 text-white shadow-xl ring-2 ring-amber-400/25 transition hover:scale-105 hover:bg-slate-800 active:scale-95"
                title="TaskBook AI"
                aria-label="TaskBook AI"
            >
                <svg x-show="!open" class="h-5 w-5 text-amber-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 2.5l1.9 5.6L19.5 10l-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5z"/>
                    <path d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2z" opacity=".9"/>
                </svg>
                <svg x-show="open" x-cloak class="h-5 w-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
                <span x-show="!open" class="absolute right-0.5 top-0.5 h-2.5 w-2.5 rounded-full border-2 border-slate-900 bg-emerald-400"></span>
            </button>
        </div>
    @endif
</body>
</html>

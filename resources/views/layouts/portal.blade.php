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
                input: '',
                messages: [{ role: 'assistant', text: 'Hi! I am TaskBook AI. Ask about attendance, homework, exam marks, or fee balance.' }],
                async send(preset = null) {
                    const q = (preset ?? this.input).trim();
                    if (! q || this.sending) return;
                    if (! preset) this.input = '';
                    this.messages.push({ role: 'user', text: q });
                    this.sending = true;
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
                    } catch (e) {
                        this.messages.push({ role: 'assistant', text: 'Could not connect right now. Please try again.' });
                    } finally {
                        this.sending = false;
                        this.$nextTick(() => { if (this.$refs.list) this.$refs.list.scrollTop = this.$refs.list.scrollHeight; });
                    }
                }
            }"
            class="fixed bottom-20 end-4 z-40 lg:bottom-6 lg:end-6"
        >
            <div
                x-show="open"
                x-cloak
                x-transition
                class="mb-3 flex h-[26rem] w-[min(22rem,calc(100vw-2rem))] flex-col overflow-hidden rounded-2xl border border-navy-200 bg-white shadow-2xl"
            >
                <div class="flex items-center justify-between bg-navy-900 px-4 py-3 text-white">
                    <div>
                        <p class="text-sm font-bold">✨ TaskBook AI</p>
                        <p class="text-[11px] text-navy-200">Your child's attendance, homework &amp; fees</p>
                    </div>
                    <button type="button" x-on:click="open = false" class="rounded-lg p-1 text-navy-200 hover:bg-white/10 hover:text-white" aria-label="Close TaskBook AI">✕</button>
                </div>

                <div x-ref="list" class="flex-1 space-y-2.5 overflow-y-auto bg-slate-50 p-3 text-xs">
                    <template x-for="(m, i) in messages" :key="i">
                        <div :class="m.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                            <div
                                :class="m.role === 'user'
                                    ? 'max-w-[85%] whitespace-pre-line rounded-2xl rounded-br-sm bg-brand-500 px-3 py-2 font-medium text-navy-950'
                                    : 'max-w-[85%] whitespace-pre-line rounded-2xl rounded-bl-sm border border-slate-200 bg-white px-3 py-2 text-slate-800'"
                                x-text="m.text"
                            ></div>
                        </div>
                    </template>
                    <div x-show="sending" class="text-[11px] font-medium text-slate-500">Thinking…</div>
                </div>

                <div class="border-t border-slate-200 bg-white p-2.5">
                    <div class="mb-2 flex flex-wrap gap-1">
                        <button type="button" x-on:click="send('Attendance this month')" class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-medium text-slate-700 hover:bg-brand-50">Attendance</button>
                        <button type="button" x-on:click="send('Pending homework')" class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-medium text-slate-700 hover:bg-brand-50">Homework</button>
                        <button type="button" x-on:click="send('Pending fees')" class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-medium text-slate-700 hover:bg-brand-50">Fees</button>
                    </div>
                    <form x-on:submit.prevent="send()" class="flex items-center gap-1.5">
                        <input
                            type="text"
                            x-model="input"
                            placeholder="Ask about your child…"
                            class="w-full rounded-xl border border-slate-200 px-3 py-1.5 text-xs focus:border-brand-500 focus:outline-none"
                        />
                        <button type="submit" :disabled="sending" class="shrink-0 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-bold text-navy-950 hover:bg-brand-400 disabled:opacity-50">Ask</button>
                    </form>
                </div>
            </div>

            <button
                type="button"
                x-on:click="open = ! open"
                class="ms-auto flex items-center gap-2 rounded-full bg-navy-900 px-4 py-2.5 text-xs font-bold text-white shadow-lg ring-2 ring-brand-400/70 transition hover:bg-navy-800"
            >
                <span>✨</span>
                <span>TaskBook AI</span>
            </button>
        </div>
    @endif
</body>
</html>

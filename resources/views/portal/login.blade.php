<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ \App\Services\PwaManifestService::themeColor() }}">
    <title>Parent &amp; Student Portal — {{ $institute['name'] ?? config('app.name') }}</title>

    <x-pwa.head />

    @if (! empty($institute['favicon_url']))
        <link rel="icon" href="{{ $institute['favicon_url'] }}"@if (! empty($institute['favicon_type'])) type="{{ $institute['favicon_type'] }}"@endif>
    @else
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @endif

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,600,700|playfair-display:500,600,700" rel="stylesheet">

    @include('partials.vite-assets', ['assets' => ['resources/css/app.css', 'resources/js/app.js']])
</head>
<body class="min-h-dvh bg-navy-950 text-white antialiased">
    @php
        $otpOnly = (bool) ($otpOnly ?? false);
        $activeTab = in_array($loginTab ?? 'password', ['password', 'otp'], true) ? ($loginTab ?? 'password') : 'password';
        if ($otpOnly && ($otpAvailable ?? false)) {
            $activeTab = 'otp';
        } elseif (! ($otpAvailable ?? false)) {
            $activeTab = 'password';
        }
    @endphp
    <div class="relative flex min-h-dvh flex-col">
        <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
            <div class="absolute -left-20 top-0 h-72 w-72 rounded-full bg-brand-500/15 blur-3xl"></div>
            <div class="absolute -right-16 bottom-10 h-64 w-64 rounded-full bg-brand-400/10 blur-3xl"></div>
        </div>

        <div class="relative mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-8 pb-[max(2rem,env(safe-area-inset-bottom))] sm:py-14">
            <div class="text-center">
                @if (! empty($institute['logo_url']))
                    <img
                        src="{{ $institute['logo_url'] }}"
                        alt=""
                        class="mx-auto mb-4 object-contain {{ \App\Support\SiteLogo::isSquare($institute['logo_shape'] ?? null) ? 'h-20 w-20' : 'h-14 w-auto' }}"
                    >
                @endif
                <p class="text-xs font-bold uppercase tracking-widest text-brand-400">{{ $institute['name'] ?? config('app.name') }}</p>
                <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight sm:text-4xl">Parent &amp; Student</h1>
                <p class="mx-auto mt-3 max-w-xs text-sm leading-relaxed text-navy-300">
                    {{ ($activeTab === 'otp')
                        ? 'Sign in with a 4-digit code sent to your WhatsApp.'
                        : ($loginHint ?? 'Login with mobile and password') }}
                </p>
            </div>

            <div class="mt-7 rounded-[1.75rem] border border-white/10 bg-white p-5 text-navy-900 shadow-2xl shadow-black/30 sm:mt-9 sm:p-7">
                @if (($otpAvailable ?? false) && ! ($otpOnly ?? false))
                    <div class="mb-5 grid grid-cols-2 gap-2 rounded-xl bg-navy-50 p-1">
                        <a href="{{ route('portal.login', ['tab' => 'otp']) }}"
                           class="inline-flex min-h-11 items-center justify-center rounded-lg px-3 py-2 text-center text-sm font-semibold {{ $activeTab === 'otp' ? 'bg-white text-navy-900 shadow' : 'text-navy-500' }}">
                            WhatsApp OTP
                        </a>
                        <a href="{{ route('portal.login', ['tab' => 'password']) }}"
                           class="inline-flex min-h-11 items-center justify-center rounded-lg px-3 py-2 text-center text-sm font-semibold {{ $activeTab === 'password' ? 'bg-white text-navy-900 shadow' : 'text-navy-500' }}">
                            Password
                        </a>
                    </div>
                @endif

                @if ($activeTab === 'otp' && ($otpAvailable ?? false))
                    @if (session('otp_success'))
                        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('otp_success') }}</p>
                    @endif

                    @unless ($otpSent ?? false)
                        <form method="POST" action="{{ route('portal.login.otp.send') }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="login_tab" value="otp">
                            <div>
                                <label for="otp_mobile" class="mb-1.5 block text-sm font-semibold text-navy-800">Mobile number</label>
                                <input type="tel" name="mobile" id="otp_mobile" value="{{ old('mobile', $otpMobile) }}" maxlength="14" required autocomplete="tel"
                                    inputmode="numeric"
                                    class="portal-input min-h-12 text-base" placeholder="10-digit mobile or +91…">
                                @error('mobile')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <button type="submit" class="touch-manipulation min-h-12 w-full rounded-xl bg-brand-500 py-3.5 text-base font-bold text-navy-950 shadow-lg transition hover:bg-brand-400 active:scale-[0.99]">
                                Send 4-digit OTP
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('portal.login.otp.verify') }}" class="space-y-4">
                            @csrf
                            <input type="hidden" name="login_tab" value="otp">
                            <input type="hidden" name="mobile" value="{{ old('mobile', $otpMobile) }}">
                            <p class="text-sm text-navy-600">Code sent to <strong>{{ old('mobile', $otpMobile) }}</strong> on WhatsApp.</p>
                            <div>
                                <label for="otp" class="mb-1.5 block text-sm font-semibold text-navy-800">4-digit OTP</label>
                                <input type="text" name="otp" id="otp" maxlength="4" required autocomplete="one-time-code"
                                    inputmode="numeric" pattern="\d{4}"
                                    class="portal-input min-h-14 tracking-[0.45em] text-center text-2xl font-semibold" placeholder="••••">
                                @error('otp')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <button type="submit" class="touch-manipulation min-h-12 w-full rounded-xl bg-brand-500 py-3.5 text-base font-bold text-navy-950 shadow-lg transition hover:bg-brand-400 active:scale-[0.99]">
                                Verify &amp; sign in
                            </button>
                        </form>
                        <form method="POST" action="{{ route('portal.login.otp.send') }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="mobile" value="{{ old('mobile', $otpMobile) }}">
                            <button type="submit" class="touch-manipulation min-h-11 w-full rounded-xl text-sm font-semibold text-brand-700 hover:bg-brand-50 hover:text-brand-800">Resend OTP</button>
                        </form>
                    @endunless
                @else
                    <form method="POST" action="{{ route('portal.login.submit') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="login_tab" value="password">

                        <div>
                            <label for="mobile" class="mb-1.5 block text-sm font-semibold text-navy-800">Mobile number</label>
                            <input type="tel" name="mobile" id="mobile" value="{{ old('mobile') }}" maxlength="14" required autocomplete="tel"
                                inputmode="numeric"
                                class="portal-input min-h-12 text-base" placeholder="10-digit mobile or +91…">
                            @error('mobile')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label for="password" class="mb-1.5 block text-sm font-semibold text-navy-800">Portal password</label>
                            <div class="relative">
                                <input type="password" name="password" id="password" maxlength="64" required autocomplete="current-password"
                                    class="portal-input min-h-12 pr-12 text-base" placeholder="Institute default password">
                                <button type="button" id="toggle-password" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-1.5 text-navy-400 hover:text-navy-700" aria-label="Show password">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </button>
                            </div>
                            @error('password')<p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>

                        <button type="submit" class="touch-manipulation min-h-12 w-full rounded-xl bg-brand-500 py-3.5 text-base font-bold text-navy-950 shadow-lg transition hover:bg-brand-400 active:scale-[0.99]">
                            Sign in
                        </button>
                    </form>
                @endif
            </div>

            <nav class="mt-6 flex flex-col items-stretch gap-2 text-sm sm:mt-8 sm:flex-row sm:justify-center sm:gap-3">
                <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 font-semibold text-navy-200 transition hover:bg-white/10 hover:text-white">Other login options</a>
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 font-semibold text-navy-200 transition hover:bg-white/10 hover:text-white">← Back to website</a>
            </nav>
        </div>
    </div>

    <script>
        document.getElementById('toggle-password')?.addEventListener('click', function () {
            const input = document.getElementById('password');
            if (!input) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    </script>

    <x-pwa.install-prompt />
</body>
</html>

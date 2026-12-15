@extends('layouts.public')

@section('content')
    <section class="relative overflow-hidden bg-navy-50">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="absolute -left-20 top-0 h-56 w-56 rounded-full bg-brand-200/50 blur-3xl sm:h-72 sm:w-72"></div>
            <div class="absolute -right-16 bottom-0 h-64 w-64 rounded-full bg-navy-200/70 blur-3xl"></div>
        </div>

        <div class="relative mx-auto flex min-h-[calc(100dvh-8.75rem)] w-full max-w-5xl items-center px-4 py-6 sm:min-h-[calc(100dvh-10rem)] sm:px-6 sm:py-10 lg:min-h-[calc(100dvh-11.5rem)] lg:py-14">
            <div class="w-full overflow-hidden rounded-[1.75rem] border border-navy-100 bg-white shadow-xl shadow-navy-900/10 sm:rounded-[2rem]">
                <div class="border-b border-navy-100 bg-gradient-to-br from-white via-white to-brand-50 px-5 py-7 text-center sm:px-10 sm:py-9">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-brand-700">Sign in</p>
                    <h1 class="mt-2 font-display text-[1.75rem] font-bold leading-tight text-navy-900 sm:text-4xl">Login to your account</h1>
                    <p class="mx-auto mt-3 max-w-xl text-sm leading-relaxed text-navy-600 sm:text-base">
                        Choose how you want to sign in — staff use the CRM; students use the portal.
                    </p>

                    @if (session('portal_unavailable'))
                        <p class="mx-auto mt-4 max-w-xl rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-left text-sm leading-relaxed text-amber-900 sm:text-center">
                            {{ session('portal_unavailable') }}
                        </p>
                    @endif
                </div>

                <div class="grid gap-3 p-3 sm:grid-cols-2 sm:gap-5 sm:p-6 lg:p-8">
                    <div class="flex flex-col rounded-2xl border border-navy-100 bg-navy-50/70 p-4 sm:p-5">
                        <a href="{{ route('staff.otp-login') }}" class="group flex flex-1 flex-col rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2">
                            <div class="flex items-start gap-4">
                                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-navy-900 text-brand-300 shadow-sm">
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                                    </svg>
                                </div>
                                <div class="min-w-0 pt-0.5">
                                    <h2 class="text-lg font-bold text-navy-900 sm:text-xl">Staff &amp; Admin</h2>
                                    <p class="mt-1 text-sm leading-relaxed text-navy-600">
                                        CRM login for owners, counsellors, admission staff, accountants, and coordinators.
                                    </p>
                                </div>
                            </div>
                            <span class="mt-5 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-navy-900 px-4 text-center text-sm font-bold text-white transition group-hover:bg-navy-800 group-active:scale-[0.99] sm:mt-auto">
                                WhatsApp OTP →
                            </span>
                        </a>
                        @unless ($otpOnly ?? false)
                            <p class="mt-3 text-center text-sm text-navy-500">
                                Or <a href="{{ $staffLoginUrl }}" class="font-semibold text-brand-700 underline-offset-2 hover:text-brand-800 hover:underline">mobile + password</a>
                            </p>
                        @endunless
                    </div>

                    <div class="flex flex-col rounded-2xl border border-navy-100 bg-white p-4 shadow-sm sm:p-5">
                    <a
                        href="{{ route('portal.login', ['tab' => 'otp']) }}"
                        class="group flex flex-1 flex-col rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
                    >
                        <div class="flex items-start gap-4">
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-100 text-brand-800">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5" />
                                </svg>
                            </div>
                            <div class="min-w-0 pt-0.5">
                                <h2 class="text-lg font-bold text-navy-900 sm:text-xl">Student Portal</h2>
                                <p class="mt-1 text-sm leading-relaxed text-navy-600">
                                    View fees, marks, admission status, receipts, and ID card.
                                </p>
                            </div>
                        </div>
                        <span class="mt-5 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-500 px-4 text-center text-sm font-bold leading-snug text-navy-950 transition group-hover:bg-brand-400 group-active:scale-[0.99] sm:mt-auto">
                            WhatsApp OTP →
                        </span>
                    </a>
                        @unless ($otpOnly ?? false)
                            <p class="mt-3 text-center text-sm text-navy-500">
                                Or <a href="{{ route('portal.login', ['tab' => 'password']) }}" class="font-semibold text-brand-700 underline-offset-2 hover:text-brand-800 hover:underline">mobile + password (not roll number)</a>
                            </p>
                        @endunless
                    </div>
                </div>

                <p class="border-t border-navy-100 px-5 py-4 text-center text-sm text-navy-500">
                    New enquiry?
                    <a href="{{ route('contact') }}" class="font-semibold text-brand-700 underline-offset-2 hover:text-brand-800 hover:underline">Contact us</a>
                </p>
            </div>
        </div>
    </section>
@endsection

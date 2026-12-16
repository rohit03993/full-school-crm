@extends('layouts.public')

@php
    $whatsappUrl = filled($institute['whatsapp'])
        ? 'https://wa.me/'.$institute['whatsapp'].'?text='.urlencode('Hello, I would like to enquire about courses at '.$institute['name'].'.')
        : null;
    $wizardSteps = ['name', 'father_name', 'mobile', 'gender', 'course_choice', 'city'];
    $wizardStart = 'name';
    foreach ($wizardSteps as $wizardStep) {
        if ($errors->has($wizardStep)) {
            $wizardStart = $wizardStep;
            break;
        }
    }
    $inputClass = 'w-full rounded-2xl border border-navy-200 bg-white px-4 py-4 text-lg text-navy-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20';
@endphp

@section('content')
    <section class="bg-navy-950 py-8 text-white sm:py-10">
        <div class="mx-auto max-w-xl px-4 text-center sm:px-6">
            <p class="text-sm font-semibold uppercase tracking-wider text-brand-400">Enquiry</p>
            <h1 class="mt-2 font-display text-3xl font-bold sm:text-4xl">Tell us about the student</h1>
        </div>
    </section>

    <section class="py-8 sm:py-12">
        <div class="mx-auto max-w-xl px-4 sm:px-6">
            @if (session('enquiry_success'))
                <div class="rounded-3xl border border-green-200 bg-green-50 p-6 text-green-900 sm:p-8">
                    <p class="font-display text-2xl font-bold">Thank you, {{ session('enquiry_success.name') }}.</p>
                    <p class="mt-3 text-base">
                        Your enquiry number is
                        <span class="font-mono font-semibold">{{ session('enquiry_success.number') }}</span>.
                    </p>
                    <p class="mt-2 text-sm text-green-800">Our team will contact you on WhatsApp shortly.</p>
                </div>
            @elseif ($enquiriesEnabled ?? true)
                <form id="enquiry-wizard" action="{{ route('contact.enquiry') }}" method="POST" data-start="{{ $wizardStart }}" class="rounded-3xl border border-navy-100 bg-white p-5 shadow-sm sm:p-8">
                    @csrf
                    <p id="enquiry-count" class="text-sm font-semibold text-navy-500">1 of 6</p>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-navy-100" aria-hidden="true">
                        <div id="enquiry-bar" class="h-full rounded-full bg-brand-500" style="width: 16%"></div>
                    </div>

                    <div class="enquiry-step mt-8" data-step="name">
                        <label for="name" class="block font-display text-2xl font-bold text-navy-900">What is the student's name?</label>
                        <input type="text" name="name" id="name" value="{{ old('name') }}" autocomplete="name" required class="{{ $inputClass }} mt-5">
                        <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
                        @error('name')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="enquiry-step mt-8 hidden" data-step="father_name">
                        <label for="father_name" class="block font-display text-2xl font-bold text-navy-900">Guardian's name?</label>
                        <input type="text" name="father_name" id="father_name" value="{{ old('father_name') }}" autocomplete="name" required class="{{ $inputClass }} mt-5">
                        <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
                        @error('father_name')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="enquiry-step mt-8 hidden" data-step="mobile">
                        <label for="mobile" class="block font-display text-2xl font-bold text-navy-900">WhatsApp number?</label>
                        <input type="tel" name="mobile" id="mobile" value="{{ old('mobile') }}" required maxlength="10" inputmode="numeric" autocomplete="tel" placeholder="10-digit number" class="{{ $inputClass }} mt-5">
                        <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
                        @error('mobile')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="enquiry-step mt-8 hidden" data-step="gender">
                        <p class="font-display text-2xl font-bold text-navy-900">Gender?</p>
                        <input type="hidden" name="gender" id="gender" value="{{ old('gender') }}">
                        <div class="mt-5 grid grid-cols-3 gap-3">
                            @foreach (\App\Enums\Gender::cases() as $gender)
                                <button type="button" data-gender="{{ $gender->value }}" class="enquiry-choice min-h-[64px] rounded-2xl border border-navy-200 px-3 py-4 text-base font-semibold text-navy-900">
                                    {{ $gender->label() }}
                                </button>
                            @endforeach
                        </div>
                        <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
                        @error('gender')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="enquiry-step mt-8 hidden" data-step="course_choice">
                        <label for="course_choice" class="block font-display text-2xl font-bold text-navy-900">Which course or class?</label>
                        <select name="course_choice" id="course_choice" required class="{{ $inputClass }} mt-5">
                            <option value="">Select course or class</option>
                            @foreach ($classOptions as $value => $label)
                                <option value="{{ $value }}" @selected((string) old('course_choice') === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
                        @error('course_choice')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="enquiry-step mt-8 hidden" data-step="city">
                        <label for="city" class="block font-display text-2xl font-bold text-navy-900">Which city?</label>
                        <p class="mt-2 text-sm text-navy-500">Agra is already selected. Change it if the student lives in another city of Uttar Pradesh.</p>
                        <select name="city" id="city" required class="{{ $inputClass }} mt-5">
                            @foreach ($cities as $city)
                                <option value="{{ $city }}" @selected(old('city', $defaultCity) === $city)>{{ $city }}</option>
                            @endforeach
                        </select>
                        <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
                        @error('city')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="enquiry-wizard-nav mt-8 flex gap-3">
                        <button type="button" id="enquiry-back" class="hidden min-h-[52px] rounded-2xl border border-navy-200 px-5 text-base font-semibold text-navy-800">
                            Back
                        </button>
                        <button type="button" id="enquiry-next" class="min-h-[52px] flex-1 rounded-2xl bg-brand-500 px-6 text-base font-bold text-navy-950">
                            Next
                        </button>
                        <button type="submit" id="enquiry-submit" class="hidden min-h-[52px] flex-1 rounded-2xl bg-brand-500 px-6 text-base font-bold text-navy-950">
                            Submit enquiry
                        </button>
                    </div>
                    <p class="mt-4 text-center text-xs text-navy-500">
                        By submitting, you agree to be contacted by {{ $institute['name'] }} on WhatsApp.
                    </p>
                </form>
                <noscript>
                    <style>
                        .enquiry-step { display: block !important; }
                    </style>
                </noscript>
                <script>
                    (function () {
                        const form = document.getElementById('enquiry-wizard');
                        if (!form) {
                            return;
                        }

                        const steps = Array.from(form.querySelectorAll('[data-step]'));
                        const count = document.getElementById('enquiry-count');
                        const bar = document.getElementById('enquiry-bar');
                        const back = document.getElementById('enquiry-back');
                        const next = document.getElementById('enquiry-next');
                        const submit = document.getElementById('enquiry-submit');
                        const gender = document.getElementById('gender');
                        let index = Math.max(0, steps.findIndex((step) => step.dataset.step === form.dataset.start));

                        function show(nextIndex) {
                            index = nextIndex;
                            steps.forEach((step, stepIndex) => {
                                step.classList.toggle('hidden', stepIndex !== index);
                            });
                            count.textContent = (index + 1) + ' of ' + steps.length;
                            bar.style.width = Math.round(((index + 1) / steps.length) * 100) + '%';
                            back.classList.toggle('hidden', index === 0);
                            next.classList.toggle('hidden', index === steps.length - 1);
                            submit.classList.toggle('hidden', index !== steps.length - 1);
                            const field = steps[index].querySelector('input, select, button');
                            if (field && field.type !== 'hidden') {
                                field.focus();
                            }
                        }

                        function liveError(step, message) {
                            const box = step.querySelector('.enquiry-live-error');
                            if (!box) {
                                return;
                            }
                            box.textContent = message || '';
                            box.classList.toggle('hidden', !message);
                        }

                        function valid(step) {
                            const key = step.dataset.step;
                            if (key === 'name' && document.getElementById('name').value.trim() === '') {
                                liveError(step, 'Please enter the student\'s name.');
                                return false;
                            }
                            if (key === 'father_name' && document.getElementById('father_name').value.trim() === '') {
                                liveError(step, 'Please enter the guardian\'s name.');
                                return false;
                            }
                            if (key === 'mobile' && !/^[6-9]\d{9}$/.test(document.getElementById('mobile').value.trim())) {
                                liveError(step, 'Please enter a 10-digit WhatsApp number.');
                                return false;
                            }
                            if (key === 'gender' && gender.value === '') {
                                liveError(step, 'Please choose a gender.');
                                return false;
                            }
                            if (key === 'course_choice' && document.getElementById('course_choice').value === '') {
                                liveError(step, 'Please choose a course or class.');
                                return false;
                            }
                            liveError(step, '');
                            return true;
                        }

                        function forward() {
                            if (!valid(steps[index])) {
                                return;
                            }
                            if (index < steps.length - 1) {
                                show(index + 1);
                            }
                        }

                        next.addEventListener('click', forward);
                        back.addEventListener('click', function () {
                            if (index > 0) {
                                show(index - 1);
                            }
                        });
                        form.addEventListener('keydown', function (event) {
                            if (event.key === 'Enter' && event.target.tagName !== 'TEXTAREA' && index < steps.length - 1) {
                                event.preventDefault();
                                forward();
                            }
                        });
                        form.querySelectorAll('[data-gender]').forEach(function (button) {
                            button.addEventListener('click', function () {
                                gender.value = button.dataset.gender;
                                form.querySelectorAll('[data-gender]').forEach(function (choice) {
                                    const selected = choice === button;
                                    choice.classList.toggle('border-brand-500', selected);
                                    choice.classList.toggle('bg-brand-50', selected);
                                });
                                forward();
                            });
                        });
                        document.getElementById('course_choice').addEventListener('change', function () {
                            if (this.value !== '' && steps[index].dataset.step === 'course_choice') {
                                forward();
                            }
                        });
                        document.getElementById('mobile').addEventListener('input', function () {
                            this.value = this.value.replace(/\D/g, '').slice(0, 10);
                            if (/^[6-9]\d{9}$/.test(this.value) && steps[index].dataset.step === 'mobile') {
                                forward();
                            }
                        });

                        if (gender.value !== '') {
                            const chosen = form.querySelector('[data-gender="' + gender.value + '"]');
                            if (chosen) {
                                chosen.classList.add('border-brand-500', 'bg-brand-50');
                            }
                        }

                        show(index);
                    })();
                </script>
            @else
                <div class="rounded-3xl border border-navy-100 bg-white p-6 text-navy-800">
                    <h2 class="font-display text-2xl font-bold">Visit us</h2>
                    <p class="mt-2">Online enquiries are not available at the moment. Please call or visit the campus.</p>
                </div>
            @endif

            <div class="mt-8 rounded-3xl border border-navy-100 bg-navy-50 p-5 text-sm text-navy-700">
                <p class="font-semibold text-navy-900">Visit or call</p>
                <p class="mt-2">
                    <a href="tel:{{ preg_replace('/\s+/', '', $institute['phone']) }}" class="font-semibold text-navy-900">{{ $institute['phone'] }}</a>
                    <span class="px-1 text-navy-300">·</span>
                    <a href="mailto:{{ $institute['email'] }}" class="break-all font-semibold text-navy-900">{{ $institute['email'] }}</a>
                </p>
                <p class="mt-2">{{ $institute['address'] }}@if (filled($institute['city'])) , {{ $institute['city'] }}@endif</p>
                <p class="mt-1">{{ $institute['hours'] }}</p>
                @if ($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-flex min-h-[44px] items-center rounded-xl bg-[#25D366] px-4 font-semibold text-white">WhatsApp Us</a>
                @endif
            </div>
        </div>
    </section>
@endsection

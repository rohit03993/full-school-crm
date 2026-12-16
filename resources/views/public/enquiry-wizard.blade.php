@php
    $inputClass = 'w-full rounded-2xl border border-navy-200 bg-white px-4 py-4 text-lg text-navy-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20';
    $steps = [[
        'id' => 'mobile',
        'preview' => 'WhatsApp',
        'ask' => $form->prompt('mobile'),
        'kind' => 'mobile',
        'name' => 'mobile',
        'value' => (string) old('mobile', ''),
        'error' => $errors->first('mobile'),
        'options' => [],
    ], [
        'id' => 'student',
        'preview' => 'Student',
        'ask' => $form->prompt('student'),
        'kind' => 'text',
        'name' => 'student_name',
        'value' => (string) old('student_name', ''),
        'error' => $errors->first('student_name'),
        'options' => [],
    ]];

    if (filled($form->parent_field)) {
        $steps[] = [
            'id' => 'parent',
            'preview' => 'Guardian',
            'ask' => $form->prompt('parent'),
            'kind' => 'text',
            'name' => 'parent_name',
            'value' => (string) old('parent_name', ''),
            'error' => $errors->first('parent_name'),
            'options' => [],
        ];
    }

    foreach ($form->questions() as $question) {
        $options = $form->choiceOptions($question);
        $kind = 'text';

        if ($options !== []) {
            if (count($options) > 8) {
                $kind = 'search';
            } elseif (count($options) <= 4 && $form->questionKind($question) !== 'city') {
                $kind = 'choice';
            } else {
                $kind = 'select';
            }
        }

        $value = old('answers.'.$question['key']);

        if ($value === null && $form->questionKind($question) === 'city' && in_array(\App\Support\UttarPradeshCities::DEFAULT, $options, true)) {
            $value = \App\Support\UttarPradeshCities::DEFAULT;
        }

        $ask = str_ends_with($question['label'], '?') ? $question['label'] : $question['label'].'?';

        if ($form->questionKind($question) === 'class') {
            $ask = 'Which course or class?';
        }

        if ($form->questionKind($question) === 'city') {
            $ask = 'Which city?';
        }

        $questionKind = $form->questionKind($question);
        $steps[] = [
            'id' => 'q-'.$question['key'],
            'preview' => $question['label'],
            'ask' => $ask,
            'kind' => $kind,
            'question_kind' => $questionKind,
            'name' => 'answers['.$question['key'].']',
            'value' => (string) $value,
            'error' => $errors->first('answers.'.$question['key']),
            'options' => $options,
            'hint' => $questionKind === 'city' ? 'Agra is already selected. Type a city name to find another one.' : '',
        ];
    }

    $start = 0;

    foreach ($steps as $index => $step) {
        if ($step['error'] !== '') {
            $start = $index;
            break;
        }
    }
@endphp

<style>
    [data-picker-list] { max-height: 13rem; margin-top: 0.75rem; overflow-y: auto; border: 1px solid #d9e2ef; border-radius: 1rem; background: #fff; }
    [data-picker-list] button { display: block; width: 100%; border: 0; border-bottom: 1px solid #eef2f7; border-radius: 0; background: #fff; color: #142033; padding: 0.8rem 1rem; text-align: left; font: inherit; font-weight: 650; cursor: pointer; }
    [data-picker-list] button.bg-brand-50 { background: #fff4d6; }
    [data-picker-list] button.hidden, [data-picker-empty].hidden { display: none; }
    .enquiry-preview { margin-top: 0.9rem; padding: 0.15rem 0.9rem 0.2rem; border: 1px solid #e6edf5; border-radius: 1rem; background: #fff; }
    .enquiry-preview[hidden] { display: none; }
    .enquiry-preview-title { margin: 0.7rem 0 0.15rem; font-size: 0.78rem; font-weight: 700; color: #5c6b82; }
    #enquiry-preview-list { max-height: 11rem; overflow-y: auto; }
    .enquiry-chip { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin: 0; padding: 0.62rem 0; border: 0; border-bottom: 1px solid #eef2f7; border-radius: 0; background: transparent; color: #142033; font-size: 0.95rem; line-height: 1.3; }
    .enquiry-chip:last-child { border-bottom: 0; }
    .enquiry-chip span { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #6b7c93; }
    .enquiry-chip strong { display: inline-flex; align-items: center; justify-content: flex-end; gap: 0.4rem; max-width: 68%; font-weight: 700; text-align: right; word-break: break-word; }
    .enquiry-tick { display: inline-flex; width: 1.15rem; height: 1.15rem; flex: 0 0 auto; align-items: center; justify-content: center; border-radius: 999px; background: #16a34a; color: #fff; }
    .enquiry-tick svg { width: 0.72rem; height: 0.72rem; }
    [data-otp-box].is-verified [data-otp-status] { color: #15803d; font-weight: 700; }
    [data-otp-box][hidden] { display: none; }
    @media (max-width: 640px) {
        [data-picker-list] { max-height: 9.5rem; }
        #enquiry-preview-list { max-height: 9.5rem; }
    }
</style>
<form id="enquiry-wizard" action="{{ route('contact.enquiry') }}" method="POST" autocomplete="off" data-start="{{ $start }}" data-otp="{{ ($otpRequired ?? false) ? '1' : '0' }}" data-otp-send="{{ route('api.website-forms.otp', $form->slug) }}" data-otp-check="{{ route('api.website-forms.otp.check', $form->slug) }}" class="rounded-3xl border border-navy-100 bg-white p-5 shadow-sm sm:p-8">
    @csrf
    <p id="enquiry-count" class="text-sm font-semibold text-navy-500">{{ $start + 1 }} of {{ count($steps) }}</p>
    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-navy-100" aria-hidden="true">
        <div id="enquiry-bar" class="h-full rounded-full bg-brand-500" style="width: {{ (int) round((($start + 1) / max(count($steps), 1)) * 100) }}%"></div>
    </div>
    <div id="enquiry-preview" class="enquiry-preview" hidden>
        <p class="enquiry-preview-title">Filled so far</p>
        <div id="enquiry-preview-list"></div>
    </div>

    @foreach ($steps as $index => $step)
        <div class="enquiry-step mt-8 {{ $index === $start ? '' : 'hidden' }}" data-step="{{ $step['id'] }}" data-preview="{{ $step['preview'] }}">
            <p class="font-display text-2xl font-bold text-navy-900">{{ $step['ask'] }}</p>
            @if (($step['hint'] ?? '') !== '')
                <p class="mt-2 text-sm text-navy-500">{{ $step['hint'] }}</p>
            @endif
            @if ($step['kind'] === 'choice')
                <input type="hidden" name="{{ $step['name'] }}" value="{{ $step['value'] }}" data-answer data-kind="choice">
                <div class="mt-5 grid grid-cols-3 gap-3">
                    @foreach ($step['options'] as $option)
                        <button type="button" data-choice="{{ $option }}" class="enquiry-choice min-h-[64px] rounded-2xl border px-3 py-4 text-base font-semibold text-navy-900 {{ $step['value'] === $option ? 'border-brand-500 bg-brand-50' : 'border-navy-200' }}">
                            {{ $option }}
                        </button>
                    @endforeach
                </div>
            @elseif ($step['kind'] === 'search')
                <div class="mt-5" data-picker>
                    <input type="hidden" name="{{ $step['name'] }}" value="{{ $step['value'] }}" data-answer data-kind="select">
                    <input type="text" data-picker-search value="" placeholder="Search city" autocomplete="off" class="{{ $inputClass }}">
                    <div class="mt-3 max-h-52 overflow-y-auto rounded-2xl border border-navy-200" data-picker-list>
                        @foreach ($step['options'] as $option)
                            <button type="button" data-picker-option="{{ $option }}" class="block w-full border-b border-navy-100 px-4 py-3 text-left text-base last:border-b-0 {{ $step['value'] === $option ? 'bg-brand-50 font-semibold text-navy-950' : 'bg-white text-navy-800 hover:bg-navy-50' }}">
                                {{ $option }}
                            </button>
                        @endforeach
                        <p data-picker-empty class="hidden px-4 py-3 text-sm text-navy-500">No city matches that name.</p>
                    </div>
                </div>
            @elseif ($step['kind'] === 'select')
                <select name="{{ $step['name'] }}" data-answer data-kind="select" required class="{{ $inputClass }} mt-5">
                    @if (($step['question_kind'] ?? '') !== 'city')
                        <option value="">Select</option>
                    @endif
                    @foreach ($step['options'] as $option)
                        <option value="{{ $option }}" @selected($step['value'] === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            @else
                <input
                    name="{{ $step['name'] }}"
                    type="{{ $step['kind'] === 'mobile' ? 'tel' : 'text' }}"
                    value="{{ $step['value'] }}"
                    data-answer
                    data-kind="{{ $step['kind'] }}"
                    maxlength="{{ $step['kind'] === 'mobile' ? 10 : 120 }}"
                    @if ($step['kind'] === 'mobile') inputmode="numeric" autocomplete="tel" placeholder="10-digit number" @else autocomplete="off" @endif
                    required
                    class="{{ $inputClass }} mt-5"
                >
                @if ($step['kind'] === 'mobile')
                    <label class="mt-4 flex items-start gap-3 text-sm leading-6 text-navy-700">
                        <input type="checkbox" name="terms" value="1" data-terms class="mt-1 h-5 w-5 shrink-0 rounded border-navy-300 text-brand-500" @checked(old('terms')) required>
                        <span>I agree to the terms and conditions, and to WhatsApp messages from {{ $institute['name'] }}.</span>
                    </label>
                    <div data-otp-box class="mt-4" hidden>
                        <p data-otp-status class="text-sm text-navy-600">Enter the 4-digit code from WhatsApp.</p>
                        <input type="text" data-otp-code inputmode="numeric" maxlength="4" autocomplete="one-time-code" placeholder="4-digit code" class="{{ $inputClass }} mt-3">
                        <button type="button" data-otp-resend class="mt-3 min-h-[44px] text-sm font-semibold text-brand-700">Resend code</button>
                    </div>
                @endif
            @endif
            <p class="enquiry-live-error mt-2 hidden text-sm text-red-600"></p>
            @if ($step['error'] !== '')
                <p class="mt-2 text-sm text-red-600">{{ $step['error'] }}</p>
            @endif
        </div>
    @endforeach

    <div class="mt-8 flex gap-3">
        <button type="button" id="enquiry-back" class="{{ $start === 0 ? 'hidden' : '' }} min-h-[52px] rounded-2xl border border-navy-200 px-5 text-base font-semibold text-navy-800">
            Back
        </button>
        <button type="button" id="enquiry-next" class="{{ $start === count($steps) - 1 ? 'hidden' : '' }} min-h-[52px] flex-1 rounded-2xl bg-brand-500 px-6 text-base font-bold text-navy-950">
            Next
        </button>
        <button type="submit" id="enquiry-submit" class="{{ $start === count($steps) - 1 ? '' : 'hidden' }} min-h-[52px] flex-1 rounded-2xl bg-brand-500 px-6 text-base font-bold text-navy-950">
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
        var form = document.getElementById('enquiry-wizard');
        if (!form) {
            return;
        }
        var steps = Array.prototype.slice.call(form.querySelectorAll('[data-step]'));
        var index = parseInt(form.getAttribute('data-start') || '0', 10);
        var count = document.getElementById('enquiry-count');
        var bar = document.getElementById('enquiry-bar');
        var back = document.getElementById('enquiry-back');
        var next = document.getElementById('enquiry-next');
        var submit = document.getElementById('enquiry-submit');

        function show(nextIndex) {
            index = nextIndex;
            steps.forEach(function (step, stepIndex) {
                step.classList.toggle('hidden', stepIndex !== index);
            });
            count.textContent = (index + 1) + ' of ' + steps.length;
            bar.style.width = Math.round(((index + 1) / steps.length) * 100) + '%';
            back.classList.toggle('hidden', index === 0);
            next.classList.toggle('hidden', index === steps.length - 1);
            submit.classList.toggle('hidden', index !== steps.length - 1);
            var field = steps[index].querySelector('[data-picker-search], input:not([type="hidden"]), select');
            if (field) {
                field.focus();
            }
            var picked = steps[index].querySelector('[data-picker-option].bg-brand-50');
            if (picked) {
                picked.scrollIntoView({ block: 'nearest' });
            }
            preview();
        }

        function escapeHtml(text) {
            return text.replace(/[&<>"']/g, function (char) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char];
            });
        }

        function preview() {
            var box = document.getElementById('enquiry-preview');
            var list = document.getElementById('enquiry-preview-list');
            var rows = [];
            steps.forEach(function (step, stepIndex) {
                if (stepIndex > index) {
                    return;
                }
                var input = step.querySelector('[data-answer]');
                if (!input) {
                    return;
                }
                var value = input.value.trim();
                if (value === '') {
                    return;
                }
                rows.push({
                    label: step.getAttribute('data-preview') || 'Detail',
                    value: value,
                    verified: input.getAttribute('data-kind') === 'mobile' && verifiedFor === value
                });
            });
            if (rows.length === 0) {
                box.hidden = true;
                list.innerHTML = '';
                return;
            }
            box.hidden = false;
            var tick = '<i class="enquiry-tick" aria-label="Verified"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 10.5l3.2 3.2L15 7"/></svg></i>';
            list.innerHTML = rows.map(function (row) {
                return '<p class="enquiry-chip"><span>' + escapeHtml(row.label) + '</span><strong>' + escapeHtml(row.value) + (row.verified ? tick : '') + '</strong></p>';
            }).join('');
        }

        function liveError(step, message) {
            var box = step.querySelector('.enquiry-live-error');
            if (!box) {
                return;
            }
            box.textContent = message || '';
            box.classList.toggle('hidden', !message);
        }

        function valid(step) {
            var input = step.querySelector('[data-answer]');
            if (!input) {
                return true;
            }
            var value = input.value.trim();
            if (input.getAttribute('data-kind') === 'mobile') {
                if (!/^[6-9]\d{9}$/.test(value)) {
                    liveError(step, 'Please enter a 10-digit WhatsApp number.');
                    return false;
                }
                var termsBox = step.querySelector('[data-terms]');
                if (termsBox && !termsBox.checked) {
                    liveError(step, 'Please agree to the terms and conditions.');
                    return false;
                }
                if (otpOn && verifiedFor !== value) {
                    liveError(step, 'Enter the 4-digit code we sent on WhatsApp.');
                    sendCode(value, false);
                    return false;
                }
            } else if (value === '') {
                liveError(step, 'Please answer this question.');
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
            if (event.key !== 'Enter' || event.target.tagName === 'TEXTAREA') {
                return;
            }
            if (event.target.hasAttribute('data-picker-search')) {
                event.preventDefault();
                return;
            }
            if (index < steps.length - 1) {
                event.preventDefault();
                forward();
            }
        });
        form.querySelectorAll('[data-picker]').forEach(function (picker) {
            var hidden = picker.querySelector('[data-answer]');
            var search = picker.querySelector('[data-picker-search]');
            var empty = picker.querySelector('[data-picker-empty]');
            var options = Array.prototype.slice.call(picker.querySelectorAll('[data-picker-option]'));

            function mark(chosen) {
                options.forEach(function (option) {
                    var selected = option === chosen;
                    option.classList.toggle('bg-brand-50', selected);
                    option.classList.toggle('font-semibold', selected);
                    option.classList.toggle('text-navy-950', selected);
                    option.classList.toggle('bg-white', !selected);
                    option.classList.toggle('text-navy-800', !selected);
                });
            }

            function filter(text) {
                var query = text.trim().toLowerCase();
                var shown = 0;
                options.forEach(function (option) {
                    var match = option.textContent.toLowerCase().indexOf(query) !== -1;
                    option.classList.toggle('hidden', !match);
                    if (match) {
                        shown++;
                    }
                });
                if (empty) {
                    empty.classList.toggle('hidden', shown !== 0);
                }
            }

            options.forEach(function (button) {
                button.addEventListener('click', function () {
                    hidden.value = button.getAttribute('data-picker-option');
                    mark(button);
                    search.value = '';
                    filter('');
                    button.scrollIntoView({ block: 'nearest' });
                    preview();
                });
            });
            search.addEventListener('input', function () {
                filter(search.value);
            });
        });
        form.querySelectorAll('[data-choice]').forEach(function (button) {
            button.addEventListener('click', function () {
                var step = button.closest('[data-step]');
                var input = step.querySelector('[data-answer]');
                input.value = button.getAttribute('data-choice');
                step.querySelectorAll('[data-choice]').forEach(function (choice) {
                    var selected = choice === button;
                    choice.classList.toggle('border-brand-500', selected);
                    choice.classList.toggle('bg-brand-50', selected);
                    choice.classList.toggle('border-navy-200', !selected);
                });
                preview();
                forward();
            });
        });
        form.querySelectorAll('[data-answer]').forEach(function (input) {
            input.addEventListener('input', preview);
            input.addEventListener('change', preview);
        });
        form.querySelectorAll('select[data-answer]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.value !== '' && steps[index] === select.closest('[data-step]')) {
                    forward();
                }
            });
        });
        var otpOn = form.getAttribute('data-otp') === '1';
        var verifiedFor = '';
        var sentFor = '';
        var sending = false;
        var mobileInput = form.querySelector('[data-kind="mobile"]');
        var otpBox = form.querySelector('[data-otp-box]');
        var otpStatus = form.querySelector('[data-otp-status]');
        var otpCode = form.querySelector('[data-otp-code]');
        var terms = form.querySelector('[data-terms]');

        function mobileStep() {
            return mobileInput ? mobileInput.closest('[data-step]') : null;
        }

        function showOtpBox(message, verified) {
            if (!otpBox) {
                return;
            }
            otpBox.hidden = false;
            otpBox.classList.toggle('is-verified', !!verified);
            if (otpStatus && message) {
                otpStatus.textContent = message;
            }
        }

        function sendCode(number, force) {
            var step = mobileStep();
            if (!otpOn || !step || sending) {
                return;
            }
            if (!force && sentFor === number) {
                showOtpBox('Enter the 4-digit code from WhatsApp.');
                return;
            }
            if (terms && !terms.checked) {
                liveError(step, 'Please agree to the terms. Then we send the code.');
                return;
            }
            sending = true;
            liveError(step, '');
            fetch(form.getAttribute('data-otp-send'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ phone: number })
            }).then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                });
            }).then(function (result) {
                sending = false;
                if (!result.ok || !result.data.success) {
                    liveError(step, (result.data && result.data.message) || 'Could not send the code.');
                    return;
                }
                sentFor = number;
                if (verifiedFor !== number) {
                    verifiedFor = '';
                }
                showOtpBox('We sent a 4-digit code on WhatsApp.');
                if (otpCode) {
                    otpCode.value = '';
                    otpCode.focus();
                }
            }).catch(function () {
                sending = false;
                liveError(step, 'Could not send the code. Please try again.');
            });
        }

        function checkCode() {
            var step = mobileStep();
            if (!otpOn || !otpCode || !mobileInput || !step) {
                return;
            }
            var code = otpCode.value.replace(/\D/g, '').slice(0, 4);
            otpCode.value = code;
            if (code.length !== 4) {
                return;
            }
            var number = mobileInput.value;
            fetch(form.getAttribute('data-otp-check'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ phone: number, otp: code })
            }).then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                });
            }).then(function (result) {
                if (!result.ok || !result.data.success) {
                    verifiedFor = '';
                    liveError(step, (result.data && result.data.message) || 'That code is not correct.');
                    return;
                }
                verifiedFor = number;
                liveError(step, '');
                showOtpBox('WhatsApp number verified.', true);
                preview();
                if (steps[index] === step) {
                    forward();
                }
            }).catch(function () {
                liveError(step, 'Could not check the code. Please try again.');
            });
        }

        if (mobileInput) {
            mobileInput.addEventListener('input', function () {
                mobileInput.value = mobileInput.value.replace(/\D/g, '').slice(0, 10);
                if (verifiedFor && verifiedFor !== mobileInput.value) {
                    verifiedFor = '';
                    if (otpStatus) {
                        otpStatus.textContent = 'Enter the 4-digit code from WhatsApp.';
                    }
                }
                if (otpOn && /^[6-9]\d{9}$/.test(mobileInput.value)) {
                    sendCode(mobileInput.value, false);
                }
            });
        }
        if (terms) {
            terms.addEventListener('change', function () {
                if (terms.checked && mobileInput && /^[6-9]\d{9}$/.test(mobileInput.value)) {
                    sendCode(mobileInput.value, false);
                }
            });
        }
        if (otpCode) {
            otpCode.addEventListener('input', checkCode);
        }
        var resend = form.querySelector('[data-otp-resend]');
        if (resend && mobileInput) {
            resend.addEventListener('click', function () {
                if (/^[6-9]\d{9}$/.test(mobileInput.value)) {
                    sendCode(mobileInput.value, true);
                }
            });
        }

        show(index);
    })();
</script>

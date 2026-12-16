@php
    $inputClass = 'w-full rounded-2xl border border-navy-200 bg-white px-4 py-4 text-lg text-navy-900 focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20';
    $steps = [[
        'id' => 'student',
        'ask' => "What is the student's name?",
        'kind' => 'text',
        'name' => 'student_name',
        'value' => (string) old('student_name', ''),
        'error' => $errors->first('student_name'),
        'options' => [],
    ]];

    if (filled($form->parent_field)) {
        $steps[] = [
            'id' => 'parent',
            'ask' => "Guardian's name?",
            'kind' => 'text',
            'name' => 'parent_name',
            'value' => (string) old('parent_name', ''),
            'error' => $errors->first('parent_name'),
            'options' => [],
        ];
    }

    $steps[] = [
        'id' => 'mobile',
        'ask' => 'WhatsApp number?',
        'kind' => 'mobile',
        'name' => 'mobile',
        'value' => (string) old('mobile', ''),
        'error' => $errors->first('mobile'),
        'options' => [],
    ];

    foreach ($form->questions() as $question) {
        $options = $form->choiceOptions($question);
        $kind = 'text';

        if ($options !== []) {
            $kind = count($options) <= 4 && $form->questionKind($question) !== 'city' ? 'choice' : 'select';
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
            'ask' => $ask,
            'kind' => $kind,
            'question_kind' => $questionKind,
            'name' => 'answers['.$question['key'].']',
            'value' => (string) $value,
            'error' => $errors->first('answers.'.$question['key']),
            'options' => $options,
            'hint' => $questionKind === 'city' ? 'Agra is already selected. Change it if the student lives in another city of Uttar Pradesh.' : '',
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

<form id="enquiry-wizard" action="{{ route('contact.enquiry') }}" method="POST" data-start="{{ $start }}" class="rounded-3xl border border-navy-100 bg-white p-5 shadow-sm sm:p-8">
    @csrf
    <p id="enquiry-count" class="text-sm font-semibold text-navy-500">{{ $start + 1 }} of {{ count($steps) }}</p>
    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-navy-100" aria-hidden="true">
        <div id="enquiry-bar" class="h-full rounded-full bg-brand-500" style="width: {{ (int) round((($start + 1) / max(count($steps), 1)) * 100) }}%"></div>
    </div>

    @foreach ($steps as $index => $step)
        <div class="enquiry-step mt-8 {{ $index === $start ? '' : 'hidden' }}" data-step="{{ $step['id'] }}">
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
                    @if ($step['kind'] === 'mobile') inputmode="numeric" autocomplete="tel" placeholder="10-digit number" @else autocomplete="name" @endif
                    required
                    class="{{ $inputClass }} mt-5"
                >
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
            var field = steps[index].querySelector('input, select');
            if (field && field.type !== 'hidden') {
                field.focus();
            }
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
            if (event.key === 'Enter' && event.target.tagName !== 'TEXTAREA' && index < steps.length - 1) {
                event.preventDefault();
                forward();
            }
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
                forward();
            });
        });
        form.querySelectorAll('select[data-answer]').forEach(function (select) {
            select.addEventListener('change', function () {
                if (select.value !== '' && steps[index] === select.closest('[data-step]')) {
                    forward();
                }
            });
        });
        form.querySelectorAll('[data-kind="mobile"]').forEach(function (input) {
            input.addEventListener('input', function () {
                input.value = input.value.replace(/\D/g, '').slice(0, 10);
                if (/^[6-9]\d{9}$/.test(input.value) && steps[index] === input.closest('[data-step]')) {
                    forward();
                }
            });
        });

        show(index);
    })();
</script>

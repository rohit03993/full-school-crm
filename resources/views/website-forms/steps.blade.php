@php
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

        $steps[] = [
            'id' => 'q-'.$question['key'],
            'ask' => str_ends_with($question['label'], '?') ? $question['label'] : $question['label'].'?',
            'kind' => $kind,
            'name' => 'answers['.$question['key'].']',
            'value' => (string) $value,
            'error' => $errors->first('answers.'.$question['key']),
            'options' => $options,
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

<noscript><style>.step{display:block !important}.hide{display:inline-flex !important}#step-next{display:none !important}</style></noscript>
<form id="step-form" method="post" action="{{ route('website-forms.store', $form->slug) }}" data-start="{{ $start }}">
    @csrf
    <div class="hp" aria-hidden="true">
        <label>Company <input type="text" name="company" tabindex="-1" autocomplete="off"></label>
    </div>
    <p id="step-count" class="count">1 of {{ count($steps) }}</p>
    <div class="bar" aria-hidden="true"><span id="step-bar" style="width: {{ (int) round(100 / max(count($steps), 1)) }}%"></span></div>

    @foreach ($steps as $index => $step)
        <div class="step {{ $index === $start ? 'is-on' : '' }}" data-step="{{ $step['id'] }}">
            <h2 class="ask">{{ $step['ask'] }}</h2>
            @if ($step['kind'] === 'choice')
                <input type="hidden" name="{{ $step['name'] }}" value="{{ $step['value'] }}" data-answer data-kind="choice">
                <div class="choices">
                    @foreach ($step['options'] as $option)
                        <button type="button" class="choice {{ $step['value'] === $option ? 'is-on' : '' }}" data-choice="{{ $option }}">{{ $option }}</button>
                    @endforeach
                </div>
            @elseif ($step['kind'] === 'select')
                <select name="{{ $step['name'] }}" data-answer data-kind="select" required>
                    <option value="">Select</option>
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
                >
            @endif
            <p class="error live hide"></p>
            @if ($step['error'] !== '')
                <p class="error">{{ $step['error'] }}</p>
            @endif
        </div>
    @endforeach

    <div class="row">
        <button type="button" id="step-back" class="back hide">Back</button>
        <button type="button" id="step-next">Next</button>
        <button type="submit" id="step-submit" class="hide">Submit</button>
    </div>
</form>
<script>
    (function () {
        var form = document.getElementById('step-form');
        if (!form) {
            return;
        }
        var steps = Array.prototype.slice.call(form.querySelectorAll('[data-step]'));
        var index = parseInt(form.getAttribute('data-start') || '0', 10);
        var count = document.getElementById('step-count');
        var bar = document.getElementById('step-bar');
        var back = document.getElementById('step-back');
        var next = document.getElementById('step-next');
        var submit = document.getElementById('step-submit');

        function show(nextIndex) {
            index = nextIndex;
            steps.forEach(function (step, stepIndex) {
                step.classList.toggle('is-on', stepIndex === index);
            });
            count.textContent = (index + 1) + ' of ' + steps.length;
            bar.style.width = Math.round(((index + 1) / steps.length) * 100) + '%';
            back.classList.toggle('hide', index === 0);
            next.classList.toggle('hide', index === steps.length - 1);
            submit.classList.toggle('hide', index !== steps.length - 1);
            var field = steps[index].querySelector('input, select');
            if (field && field.type !== 'hidden') {
                field.focus();
            }
        }

        function liveError(step, message) {
            var box = step.querySelector('.live');
            if (!box) {
                return;
            }
            box.textContent = message || '';
            box.classList.toggle('hide', !message);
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
                    choice.classList.toggle('is-on', choice === button);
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

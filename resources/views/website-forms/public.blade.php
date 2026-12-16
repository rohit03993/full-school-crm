<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $form->name }} — {{ $school }}</title>
    <style>
        body { margin: 0; font-family: "Segoe UI", sans-serif; background: #f4f7fb; color: #142033; }
        main { max-width: 28rem; margin: 2.5rem auto; padding: 1.4rem 1.25rem 1.5rem; background: #fff; border: 1px solid #d9e2ef; border-radius: 12px; }
        .school { margin: 0; color: #5c6b82; font-size: 0.82rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; }
        h1 { margin: 0.35rem 0 0.4rem; font-size: 1.45rem; line-height: 1.2; }
        p { margin: 0 0 1rem; color: #3d4d63; line-height: 1.45; }
        label { display: block; margin-bottom: 0.85rem; font-size: 0.92rem; font-weight: 650; }
        input, select { display: block; width: 100%; margin-top: 0.35rem; box-sizing: border-box; padding: 0.7rem 0.75rem; border: 1px solid #c9d4e3; border-radius: 8px; font: inherit; background: #fff; }
        button, .back { display: inline-flex; align-items: center; justify-content: center; width: 100%; box-sizing: border-box; border: 0; border-radius: 8px; background: #0b3478; color: #fff; padding: 0.8rem 1rem; font: inherit; font-weight: 750; text-decoration: none; cursor: pointer; }
        .back { margin-top: 0.8rem; background: #e8eef7; color: #0b3478; }
        .error { margin: 0.3rem 0 0; color: #9f1239; font-size: 0.82rem; font-weight: 650; }
        .hp { position: absolute; left: -9999px; height: 0; overflow: hidden; }
        .ok { padding: 0.85rem 0.9rem; border-radius: 8px; background: #ecf8f1; color: #14532d; }
        .count { margin: 0 0 0.45rem; color: #5c6b82; font-size: 0.82rem; font-weight: 700; }
        .bar { height: 6px; margin-bottom: 1.1rem; border-radius: 99px; background: #e8eef7; overflow: hidden; }
        .bar span { display: block; height: 100%; background: #0b3478; }
        .step { display: none; }
        .step.is-on { display: block; }
        .ask { margin: 0 0 0.8rem; font-size: 1.35rem; line-height: 1.25; }
        .choices { display: grid; grid-template-columns: 1fr; gap: 0.55rem; }
        .choice { width: 100%; border: 1px solid #c9d4e3; border-radius: 8px; background: #fff; color: #142033; padding: 0.85rem 0.75rem; font: inherit; font-weight: 700; cursor: pointer; }
        .choice.is-on { border-color: #0b3478; background: #e8eef7; }
        .row { display: flex; gap: 0.55rem; margin-top: 1rem; }
        .row button, .row .back { width: auto; flex: 1; margin-top: 0; }
        .hide { display: none; }
        .picker { max-height: 14rem; margin-top: 0.6rem; overflow: auto; border: 1px solid #c9d4e3; border-radius: 8px; background: #fff; }
        .picker button { display: block; width: 100%; margin: 0; border: 0; border-bottom: 1px solid #e8eef7; border-radius: 0; background: #fff; color: #142033; padding: 0.7rem 0.8rem; font-weight: 650; text-align: left; }
        .picker button.is-on { background: #e8eef7; }
        .picker button.hide, .picker .empty.hide { display: none; }
        .picker .empty { margin: 0; padding: 0.7rem 0.8rem; color: #5c6b82; font-size: 0.9rem; }
    </style>
</head>
<body>
<main>
    <p class="school">{{ $school }}</p>
    <h1>{{ $form->name }}</h1>
    @if ($saved)
        <p class="ok">You are registered. The school will contact you on this mobile. There is nothing to pay.</p>
        @if ($form->returnUrl())
            <a class="back" href="{{ $form->returnUrl() }}">Back to the website</a>
        @endif
    @else
        <p>Fill this form once. The school saves the details and contacts you on the mobile number.</p>
        @if ($form->asksOneByOne())
            @include('website-forms.steps')
        @else
        <form method="post" action="{{ route('website-forms.store', $form->slug) }}">
            @csrf
            <div class="hp" aria-hidden="true">
                <label>Company <input type="text" name="company" tabindex="-1" autocomplete="off"></label>
            </div>
            @if (filled($form->parent_field))
                <label>{{ $form->prompt('parent') }}
                    <input name="parent_name" type="text" value="{{ old('parent_name') }}" required maxlength="120" autocomplete="name">
                    @error('parent_name')<span class="error">{{ $message }}</span>@enderror
                </label>
            @endif
            <label>{{ $form->prompt('student') }}
                <input name="student_name" type="text" value="{{ old('student_name') }}" required maxlength="120" autocomplete="name">
                @error('student_name')<span class="error">{{ $message }}</span>@enderror
            </label>
            <label>{{ $form->prompt('mobile') }}
                <input name="mobile" type="tel" inputmode="tel" value="{{ old('mobile') }}" required maxlength="15" autocomplete="tel" placeholder="10-digit mobile">
                @error('mobile')<span class="error">{{ $message }}</span>@enderror
            </label>
            @foreach ($form->questions() as $question)
                <label>{{ $question['label'] }}
                    @if ($question['options'] === [])
                        <input name="answers[{{ $question['key'] }}]" type="text" value="{{ old('answers.'.$question['key']) }}" required maxlength="120">
                    @else
                        <select name="answers[{{ $question['key'] }}]" required>
                            <option value="">Select</option>
                            @foreach ($question['options'] as $option)
                                <option value="{{ $option }}" @selected(old('answers.'.$question['key']) === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @endif
                    @error('answers.'.$question['key'])<span class="error">{{ $message }}</span>@enderror
                </label>
            @endforeach
            <button type="submit">Submit</button>
        </form>
        @endif
    @endif
</main>
</body>
</html>

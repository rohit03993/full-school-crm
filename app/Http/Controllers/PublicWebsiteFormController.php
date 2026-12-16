<?php

namespace App\Http\Controllers;

use App\Models\WebsiteForm;
use App\Services\WebsiteFormIntakeService;
use App\Support\InstituteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PublicWebsiteFormController extends Controller
{
    public function show(string $slug): View
    {
        $form = $this->openForm($slug);

        if ($form === null) {
            return $this->closed();
        }

        return view('website-forms.public', [
            'form' => $form,
            'school' => InstituteSettings::brandName(),
            'saved' => session('saved') === true,
        ]);
    }

    public function store(Request $request, string $slug, WebsiteFormIntakeService $intake): RedirectResponse|View
    {
        $form = $this->openForm($slug);

        if ($form === null) {
            return $this->closed();
        }

        if ($request->filled('company')) {
            return redirect()
                ->route('website-forms.show', $form->slug)
                ->with('saved', true);
        }

        $rules = [
            'student_name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'string', 'max:20'],
        ];
        $attributes = [
            'student_name' => "student's name",
            'mobile' => 'mobile number',
        ];

        if (filled($form->parent_field)) {
            $rules['parent_name'] = ['required', 'string', 'max:120'];
            $attributes['parent_name'] = "parent's name";
        }

        foreach ($form->questions() as $question) {
            $rule = ['required', 'string', 'max:120'];
            $options = $form->choiceOptions($question);

            if ($options !== []) {
                $rule[] = Rule::in($options);
            }

            $rules['answers.'.$question['key']] = $rule;
            $attributes['answers.'.$question['key']] = $question['label'];
        }

        $validated = $request->validate($rules, [
            'mobile.required' => 'Enter a 10-digit mobile number.',
        ], $attributes);

        $payload = [
            $form->name_field => $validated['student_name'],
            $form->mobile_field => $validated['mobile'],
        ];

        if (filled($form->parent_field)) {
            $payload[$form->parent_field] = $validated['parent_name'];
        }

        foreach ($form->questions() as $question) {
            $payload[$question['key']] = $validated['answers'][$question['key']] ?? '';
        }

        try {
            $intake->accept($form, $payload);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $mobileKey = $form->mobile_field;

            if (isset($errors[$mobileKey])) {
                $errors['mobile'] = $errors[$mobileKey];
                unset($errors[$mobileKey]);
            }

            throw ValidationException::withMessages($errors);
        }

        return redirect()
            ->route('website-forms.show', $form->slug)
            ->with('saved', true);
    }

    protected function openForm(string $slug): ?WebsiteForm
    {
        $form = WebsiteForm::query()->with('campaign')->where('slug', $slug)->first();

        return $form?->isActive() === true ? $form : null;
    }

    protected function closed(): View
    {
        return view('website-forms.closed', [
            'school' => InstituteSettings::brandName(),
        ]);
    }
}

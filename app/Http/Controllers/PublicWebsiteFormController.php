<?php

namespace App\Http\Controllers;

use App\Models\WebsiteForm;
use App\Services\WebsiteFormIntakeService;
use App\Support\InstituteSettings;
use App\Support\WebsiteFormAnswers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $validated = $request->validate(WebsiteFormAnswers::rules($form), [
            'mobile.required' => 'Enter a 10-digit mobile number.',
        ], WebsiteFormAnswers::attributes($form));

        $payload = WebsiteFormAnswers::payload($form, $validated);

        try {
            $intake->accept($form, $payload);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $mobileKey = $form->mobile_field;

            if ($mobileKey !== 'mobile' && isset($errors[$mobileKey])) {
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

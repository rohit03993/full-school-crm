<?php

namespace App\Http\Controllers;

use App\Models\WebsiteForm;
use App\Services\WebsiteFormIntakeService;
use App\Support\IndianMobileNumber;
use App\Support\InstituteSettings;
use App\Support\WebsiteFormAnswers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PublicWebsiteFormController extends Controller
{
    public function show(string $slug): View|RedirectResponse
    {
        $form = $this->openForm($slug);

        if ($form === null) {
            return $this->closed();
        }

        if ($form->is_contact_page) {
            return redirect()->route('contact');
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

        // Contact page uses its own WhatsApp OTP-protected /contact route; never allow bypassing it via /f/{slug}.
        if ($form->is_contact_page) {
            return redirect()->route('contact');
        }

        if ($request->filled('company')) {
            return redirect()
                ->route('website-forms.show', $form->slug)
                ->with('saved', true);
        }

        $validated = $request->validate(WebsiteFormAnswers::rules($form), [
            'mobile.required' => 'Enter a 10-digit mobile number.',
        ], WebsiteFormAnswers::attributes($form));

        $normalizedMobile = IndianMobileNumber::normalize((string) ($validated['mobile'] ?? ''));
        if ($normalizedMobile !== null) {
            $limiterKey = 'public-website-form:'.$form->id.':'.$normalizedMobile;

            if (RateLimiter::tooManyAttempts($limiterKey, 3)) {
                throw ValidationException::withMessages([
                    'mobile' => 'Too many submissions for this mobile number. Please wait a few minutes.',
                ]);
            }

            RateLimiter::hit($limiterKey, 900);
        }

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

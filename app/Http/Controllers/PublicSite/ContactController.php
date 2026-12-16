<?php

namespace App\Http\Controllers\PublicSite;

use App\Enums\LicenseFeature;
use App\Http\Controllers\Controller;
use App\Services\WebsiteFormIntakeService;
use App\Support\ContactWebsiteForm;
use App\Support\FeatureGate;
use App\Support\WebsiteFormAnswers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function __invoke(): View
    {
        $form = ContactWebsiteForm::form();

        return view('public.contact', [
            'form' => $form,
            'logoOnly' => true,
            'enquiriesEnabled' => FeatureGate::enabled(LicenseFeature::Enquiries) && $form->isActive(),
        ]);
    }

    public function store(Request $request, WebsiteFormIntakeService $intake): RedirectResponse
    {
        $form = ContactWebsiteForm::form();

        if (! FeatureGate::enabled(LicenseFeature::Enquiries) || ! $form->isActive()) {
            abort(404);
        }

        $validated = $request->validate(WebsiteFormAnswers::rules($form), [
            'mobile.required' => 'Enter a 10-digit WhatsApp number.',
        ], WebsiteFormAnswers::attributes($form));

        try {
            $saved = $intake->accept($form, WebsiteFormAnswers::payload($form, $validated));
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $nameKey = $form->name_field;
            $mobileKey = $form->mobile_field;

            if ($nameKey !== 'student_name' && isset($errors[$nameKey])) {
                $errors['student_name'] = $errors[$nameKey];
                unset($errors[$nameKey]);
            }

            if ($mobileKey !== 'mobile' && isset($errors[$mobileKey])) {
                $errors['mobile'] = $errors[$mobileKey];
                unset($errors[$mobileKey]);
            }

            throw ValidationException::withMessages($errors);
        }

        return redirect()
            ->route('contact')
            ->with('enquiry_success', [
                'number' => $saved['enquiry']->enquiry_number,
                'name' => $saved['enquiry']->student->name,
            ]);
    }
}

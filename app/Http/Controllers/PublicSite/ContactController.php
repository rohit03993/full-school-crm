<?php

namespace App\Http\Controllers\PublicSite;

use App\Enums\LicenseFeature;
use App\Http\Controllers\Controller;
use App\Services\WebsiteFormIntakeService;
use App\Services\WhatsAppOtpService;
use App\Support\ContactWebsiteForm;
use App\Support\FeatureGate;
use App\Support\WebsiteFormAnswers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function __invoke(WhatsAppOtpService $otp): View
    {
        $form = ContactWebsiteForm::form();

        return view('public.contact', [
            'form' => $form,
            'logoOnly' => true,
            'otpRequired' => $otp->isAvailable(),
            'enquiriesEnabled' => FeatureGate::enabled(LicenseFeature::Enquiries) && $form->isActive(),
        ]);
    }

    public function store(Request $request, WebsiteFormIntakeService $intake, WhatsAppOtpService $otp): RedirectResponse
    {
        $form = ContactWebsiteForm::form();

        if (! FeatureGate::enabled(LicenseFeature::Enquiries) || ! $form->isActive()) {
            abort(404);
        }

        $rules = WebsiteFormAnswers::rules($form);
        $rules['terms'] = ['accepted'];

        $validated = $request->validate($rules, [
            'mobile.required' => 'Enter a 10-digit WhatsApp number.',
            'terms.accepted' => 'Please agree to the terms and conditions.',
        ], WebsiteFormAnswers::attributes($form));

        if ($otp->isAvailable() && ! $otp->isVerified((string) $validated['mobile'], WhatsAppOtpService::formPurpose($form->slug))) {
            throw ValidationException::withMessages([
                'mobile' => 'Verify this WhatsApp number with the 4-digit code before you continue.',
            ]);
        }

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

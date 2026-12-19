<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebsiteForm;
use App\Services\WebsiteFormIntakeService;
use App\Services\WebsiteFormKeyService;
use App\Services\WhatsAppOtpService;
use App\Support\IndianMobileNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class WebsiteFormLeadController extends Controller
{
    public function __invoke(
        Request $request,
        string $slug,
        WebsiteFormKeyService $keys,
        WebsiteFormIntakeService $intake,
    ): JsonResponse {
        $form = WebsiteForm::query()->with('campaign')->where('slug', $slug)->first();

        if ($form === null) {
            return response()->json([
                'success' => false,
                'message' => 'Unknown form.',
            ], 404);
        }

        if (! $form->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'This form is not active.',
            ], 403);
        }

        $apiKey = $request->input('apiKey', $request->header('X-Api-Key'));

        if ($keys->match($form, is_string($apiKey) ? $apiKey : null) === null) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid API key.',
            ], 401);
        }

        try {
            $result = $intake->accept($form, $request->all());
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first() ?: 'The form could not be saved.',
                'errors' => $exception->errors(),
            ], 422);
        }

        $submission = $result['submission'];

        return response()->json([
            'success' => true,
            'message' => 'Lead saved.',
            'enquiry_number' => $result['enquiry']->enquiry_number,
            'whatsapp' => $submission->whatsapp_status,
            'whatsapp_error' => $submission->whatsapp_error,
        ], 201);
    }

    public function register(
        Request $request,
        string $slug,
        WebsiteFormKeyService $keys,
        WebsiteFormIntakeService $intake,
        WhatsAppOtpService $otp,
    ): JsonResponse {
        $form = WebsiteForm::query()->with('campaign')->where('slug', $slug)->first();

        if ($form === null) {
            return response()->json([
                'success' => false,
                'message' => 'Unknown form.',
            ], 404);
        }

        if (! $form->isActive()) {
            return response()->json([
                'success' => false,
                'message' => 'This form is not active.',
            ], 403);
        }

        $payload = $request->except(['apiKey']);
        $payload[$form->name_field] = $this->firstFilled($payload, [
            $form->name_field,
            'student_name',
            'name',
        ]);
        $payload[$form->mobile_field] = $this->firstFilled($payload, [
            $form->mobile_field,
            'phone',
            'mobile',
        ]);

        if (filled($form->parent_field)) {
            $payload[$form->parent_field] = $this->firstFilled($payload, [
                $form->parent_field,
                'parent_name',
                'father_name',
            ]);
        }

        $apiKey = $request->input('apiKey', $request->header('X-Api-Key'));
        $hasValidApiKey = is_string($apiKey) && $apiKey !== '' && $keys->match($form, $apiKey) !== null;
        $normalizedMobile = IndianMobileNumber::normalize($payload[$form->mobile_field]);

        if (! $hasValidApiKey) {
            if ($normalizedMobile !== null) {
                $limiterKey = 'website-form-register:'.$form->id.':'.$normalizedMobile;

                if (RateLimiter::tooManyAttempts($limiterKey, 3)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Too many submissions for this mobile number. Please wait a few minutes.',
                    ], 429);
                }

                RateLimiter::hit($limiterKey, 900);
            }

            if ($otp->isAvailable()) {
                if ($normalizedMobile === null || ! $otp->isVerified($normalizedMobile, WhatsAppOtpService::formPurpose($form->slug))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Verify this WhatsApp number with the 4-digit code before submitting.',
                    ], 422);
                }
            }
        }

        try {
            $result = $intake->accept($form, $payload);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first() ?: 'The form could not be saved.',
                'errors' => $exception->errors(),
            ], 422);
        }

        $submission = $result['submission'];

        return response()->json([
            'success' => true,
            'message' => 'Lead saved.',
            'enquiry_number' => $result['enquiry']->enquiry_number,
            'whatsapp' => $submission->whatsapp_status,
            'whatsapp_error' => $submission->whatsapp_error,
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    protected function firstFilled(array $payload, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($payload[$key] ?? ''));

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}

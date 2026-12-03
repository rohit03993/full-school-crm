<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebsiteForm;
use App\Services\WhatsAppOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsiteFormOtpController extends Controller
{
    public function send(Request $request, string $slug, WhatsAppOtpService $otp): JsonResponse
    {
        if ($this->openForm($slug) === null) {
            return response()->json([
                'success' => false,
                'message' => 'This form is not open.',
            ], 404);
        }

        $result = $otp->send((string) $request->input('phone'), WhatsAppOtpService::formPurpose($slug), 'Parent');
        $status = $result['success'] ? 200 : 422;

        return response()->json($result, $status);
    }

    public function check(Request $request, string $slug, WhatsAppOtpService $otp): JsonResponse
    {
        if ($this->openForm($slug) === null) {
            return response()->json([
                'success' => false,
                'message' => 'This form is not open.',
            ], 404);
        }

        $matched = $otp->verify(
            (string) $request->input('phone'),
            WhatsAppOtpService::formPurpose($slug),
            (string) $request->input('otp'),
        );

        if (! $matched) {
            return response()->json([
                'success' => false,
                'message' => 'That code is not correct, or it has expired. Send a new WhatsApp code.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'WhatsApp number verified.',
        ]);
    }

    protected function openForm(string $slug): ?WebsiteForm
    {
        $form = WebsiteForm::query()->where('slug', $slug)->first();

        return $form?->isActive() === true ? $form : null;
    }
}

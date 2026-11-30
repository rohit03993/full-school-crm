<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebsiteForm;
use App\Services\WebsiteFormIntakeService;
use App\Services\WebsiteFormKeyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
}

<?php

namespace App\Http\Controllers\Api;

use App\Enums\LicenseFeature;
use App\Http\Controllers\Controller;
use App\Services\LeadSquaredSyncService;
use App\Services\LeadSquaredSyncSettingsService;
use App\Support\FeatureGate;
use App\Support\InstituteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeadSquaredSyncController extends Controller
{
    public function ping(Request $request, LeadSquaredSyncSettingsService $settings): JsonResponse
    {
        if ($error = $this->authorizeRequest($request, $settings)) {
            return $error;
        }

        return response()->json([
            'success' => true,
            'institute' => InstituteSettings::brandName(),
            'message' => 'Connected to CRM.',
        ]);
    }

    public function sync(
        Request $request,
        LeadSquaredSyncSettingsService $settings,
        LeadSquaredSyncService $sync,
    ): JsonResponse {
        if ($error = $this->authorizeRequest($request, $settings)) {
            return $error;
        }

        $validated = $request->validate([
            'leads' => ['required', 'array', 'min:1', 'max:'.LeadSquaredSyncService::MAX_BATCH_SIZE],
            'leads.*' => ['required', 'array'],
            'source_url' => ['nullable', 'string', 'max:500'],
            'synced_by' => ['nullable', 'string', 'max:120'],
        ]);

        $summary = $sync->syncBatch(
            rows: $validated['leads'],
            sourceUrl: $validated['source_url'] ?? null,
            syncedByLabel: $validated['synced_by'] ?? null,
        );

        $parts = [];

        if ($summary['created'] > 0) {
            $parts[] = $summary['created'].' new';
        }

        if (($summary['updated'] ?? 0) > 0) {
            $parts[] = $summary['updated'].' updated with full details';
        }

        if ($summary['existing_noted'] > 0) {
            $parts[] = $summary['existing_noted'].' already in CRM (note added)';
        }

        if ($summary['enrolled_noted'] > 0) {
            $parts[] = $summary['enrolled_noted'].' existing student (note added)';
        }

        if ($summary['already_synced'] > 0) {
            $parts[] = $summary['already_synced'].' already synced';
        }

        if ($summary['invalid'] > 0) {
            $parts[] = $summary['invalid'].' skipped (no valid mobile)';
        }

        return response()->json([
            'success' => true,
            'message' => $parts === [] ? 'Sync complete.' : 'Sync complete: '.implode(', ', $parts).'.',
            'summary' => $summary,
        ]);
    }

    protected function authorizeRequest(
        Request $request,
        LeadSquaredSyncSettingsService $settings,
    ): ?JsonResponse {
        if (! FeatureGate::enabled(LicenseFeature::Enquiries)) {
            return response()->json([
                'success' => false,
                'message' => 'Leads module is not active for this institute.',
            ], 403);
        }

        if (! $settings->isEnabled()) {
            return response()->json([
                'success' => false,
                'message' => 'Central Team sync is currently disabled in CRM settings.',
            ], 403);
        }

        $providedKey = $this->extractApiKey($request);

        if (! $settings->matchesKey($providedKey)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid Central Team sync API key.',
            ], 401);
        }

        return null;
    }

    protected function extractApiKey(Request $request): ?string
    {
        $headerKey = $request->header('X-Api-Key');

        if (is_string($headerKey) && trim($headerKey) !== '') {
            return trim($headerKey);
        }

        $bearer = $request->bearerToken();

        if (is_string($bearer) && trim($bearer) !== '') {
            return trim($bearer);
        }

        $inputKey = $request->input('apiKey');

        return is_string($inputKey) && trim($inputKey) !== '' ? trim($inputKey) : null;
    }
}

<?php

namespace App\Http\Controllers\StudentPortal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\StudentPortal\Concerns\ResolvesPortalStudent;
use App\Services\AskCrmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskBookAiController extends Controller
{
    use ResolvesPortalStudent;

    public function ask(Request $request, AskCrmService $askCrm): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.text' => ['required_with:history', 'string', 'max:2000'],
        ]);

        $student = $this->portalStudent();
        $history = array_values(array_map(
            fn (array $item): array => [
                'role' => (string) $item['role'],
                'text' => (string) $item['text'],
            ],
            $validated['history'] ?? [],
        ));

        return response()->json(
            $askCrm->askForParent($student, (string) $validated['question'], $history),
        );
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Http\Controllers\Controller;
use App\Services\BatchStaffAssignmentService;
use App\Services\ConsolidatedMarksheetPdfService;
use App\Support\CrmAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConsolidatedMarksheetDownloadController extends Controller
{
    public function download(Request $request, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $user = $request->user();

        abort_unless($user !== null, 403);
        abort_unless(
            CrmAccess::canAny(
                $user,
                CrmPermission::MarksPublish,
                CrmPermission::MarksImport,
                CrmPermission::StudentsView,
            ),
            403,
        );

        $path = trim((string) $request->query('path', ''));

        if (
            $path === ''
            || str_contains($path, '..')
            || str_contains($path, '\\')
            || str_contains($path, "\0")
            || preg_match('#^marksheets/consolidated/([1-9]\d*)/[A-Za-z0-9._-]+\.pdf$#', $path, $matches) !== 1
        ) {
            abort(404);
        }

        $studentId = (int) $matches[1];
        abort_unless($assignments->canViewStudent($user, $studentId), 403);

        $disk = Storage::disk(ConsolidatedMarksheetPdfService::DISK);
        abort_unless($disk->exists($path), 404);

        $baseRoot = realpath($disk->path('marksheets/consolidated'));
        $resolved = realpath($disk->path($path));

        if ($baseRoot === false || $resolved === false || ! str_starts_with($resolved, $baseRoot.DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        $filename = basename($path);

        return $disk->download($path, $filename, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

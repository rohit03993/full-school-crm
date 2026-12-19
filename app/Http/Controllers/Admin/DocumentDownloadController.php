<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Student;
use App\Services\BatchStaffAssignmentService;
use App\Services\DocumentService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentDownloadController extends Controller
{
    public function download(Document $document, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($document, $assignments);
        abort_unless(Storage::disk(DocumentService::DISK)->exists($document->file_path), 404);

        return Storage::disk(DocumentService::DISK)->download(
            $document->file_path,
            $document->original_filename,
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function preview(Document $document, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($document, $assignments);
        abort_unless($document->isPreviewableInBrowser(), 404);
        abort_unless(Storage::disk(DocumentService::DISK)->exists($document->file_path), 404);

        return Storage::disk(DocumentService::DISK)->response(
            $document->file_path,
            $document->original_filename,
            [
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'SAMEORIGIN',
            ],
        );
    }

    protected function authorizeAccess(Document $document, BatchStaffAssignmentService $assignments): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);
        abort_unless(
            CrmAccess::canAny(
                $user,
                CrmPermission::StudentsView,
                CrmPermission::AdmissionsView,
                CrmPermission::AdmissionsApprove,
                CrmPermission::LeadsViewAll,
                CrmPermission::LeadsViewAssigned,
            ),
            403,
        );

        $document->loadMissing('documentable');
        $owner = $document->documentable;

        $studentId = match (true) {
            $owner instanceof Student => (int) $owner->id,
            is_object($owner) && isset($owner->student_id) => (int) $owner->student_id,
            default => 0,
        };

        if ($studentId > 0) {
            abort_unless($assignments->canViewStudent($user, $studentId), 403);
        }
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Services\BatchStaffAssignmentService;
use App\Services\IdCardService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IdCardDownloadController extends Controller
{
    public function preview(Enrollment $enrollment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($enrollment, $assignments);
        abort_unless($enrollment->hasIdCard(), 404);
        abort_unless(Storage::disk(IdCardService::DISK)->exists($enrollment->id_card_path), 404);

        $response = Storage::disk(IdCardService::DISK)->response(
            $enrollment->id_card_path,
            "{$enrollment->enrollment_number}-id-card.pdf",
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );

        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }

    public function download(Enrollment $enrollment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($enrollment, $assignments);
        abort_unless($enrollment->hasIdCard(), 404);
        abort_unless(Storage::disk(IdCardService::DISK)->exists($enrollment->id_card_path), 404);

        return Storage::disk(IdCardService::DISK)->download(
            $enrollment->id_card_path,
            "{$enrollment->enrollment_number}-id-card.pdf",
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    protected function authorizeAccess(Enrollment $enrollment, BatchStaffAssignmentService $assignments): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);
        abort_unless(
            CrmAccess::canAny(
                $user,
                CrmPermission::StudentsView,
                CrmPermission::AdmissionsView,
                CrmPermission::CertificatesView,
            ),
            403,
        );

        if ($enrollment->student_id) {
            abort_unless($assignments->canViewStudent($user, (int) $enrollment->student_id), 403);
        }
    }
}

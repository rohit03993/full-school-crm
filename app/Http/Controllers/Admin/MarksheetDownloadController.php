<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Http\Controllers\Controller;
use App\Models\StudentMarksheet;
use App\Services\BatchStaffAssignmentService;
use App\Services\MarksheetPdfService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarksheetDownloadController extends Controller
{
    public function preview(StudentMarksheet $marksheet, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($marksheet, $assignments);
        abort_unless($marksheet->hasPdf(), 404);
        abort_unless(Storage::disk(MarksheetPdfService::DISK)->exists($marksheet->pdf_path), 404);

        $response = Storage::disk(MarksheetPdfService::DISK)->response(
            $marksheet->pdf_path,
            $this->filename($marksheet),
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );

        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }

    public function download(StudentMarksheet $marksheet, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($marksheet, $assignments);
        abort_unless($marksheet->hasPdf(), 404);
        abort_unless(Storage::disk(MarksheetPdfService::DISK)->exists($marksheet->pdf_path), 404);

        return Storage::disk(MarksheetPdfService::DISK)->download(
            $marksheet->pdf_path,
            $this->filename($marksheet),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    protected function authorizeAccess(StudentMarksheet $marksheet, BatchStaffAssignmentService $assignments): void
    {
        $user = Auth::user();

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

        if ($marksheet->student_id) {
            abort_unless($assignments->canViewStudent($user, (int) $marksheet->student_id), 403);
        }
    }

    protected function filename(StudentMarksheet $marksheet): string
    {
        $marksheet->loadMissing('student');

        $name = str($marksheet->student?->name ?? 'student')->slug('-');

        return "marksheet-{$name}-{$marksheet->formattedSerial()}.pdf";
    }
}

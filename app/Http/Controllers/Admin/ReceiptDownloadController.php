<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\BatchStaffAssignmentService;
use App\Services\ReceiptService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptDownloadController extends Controller
{
    public function preview(Payment $payment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($payment, $assignments);
        abort_unless($payment->hasReceiptPdf(), 404);
        abort_unless(Storage::disk(ReceiptService::DISK)->exists($payment->receipt_path), 404);

        $response = Storage::disk(ReceiptService::DISK)->response(
            $payment->receipt_path,
            "{$payment->receipt_number}.pdf",
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );

        $response->headers->set('Cache-Control', 'private, max-age=3600');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        return $response;
    }

    public function download(Payment $payment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($payment, $assignments);
        abort_unless($payment->hasReceiptPdf(), 404);
        abort_unless(Storage::disk(ReceiptService::DISK)->exists($payment->receipt_path), 404);

        return Storage::disk(ReceiptService::DISK)->download(
            $payment->receipt_path,
            "{$payment->receipt_number}.pdf",
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    protected function authorizeAccess(Payment $payment, BatchStaffAssignmentService $assignments): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);
        abort_unless(CrmAccess::canViewFees($user), 403);

        if ($payment->student_id) {
            abort_unless($assignments->canViewStudent($user, (int) $payment->student_id), 403);
        }
    }
}

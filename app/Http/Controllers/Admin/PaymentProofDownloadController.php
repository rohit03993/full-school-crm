<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\BatchStaffAssignmentService;
use App\Services\PaymentService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentProofDownloadController extends Controller
{
    public function preview(Payment $payment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($payment, $assignments);
        abort_unless($payment->isProofPreviewable(), 404);
        abort_unless(Storage::disk(PaymentService::DISK)->exists($payment->proof_image_path), 404);

        return Storage::disk(PaymentService::DISK)->response(
            $payment->proof_image_path,
            basename($payment->proof_image_path),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }

    public function download(Payment $payment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($payment, $assignments);
        abort_unless(filled($payment->proof_image_path), 404);
        abort_unless(Storage::disk(PaymentService::DISK)->exists($payment->proof_image_path), 404);

        return Storage::disk(PaymentService::DISK)->download(
            $payment->proof_image_path,
            basename($payment->proof_image_path),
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

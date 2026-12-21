<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Http\Controllers\Controller;
use App\Models\HomeworkAssignment;
use App\Services\BatchStaffAssignmentService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HomeworkFileController extends Controller
{
    public function preview(HomeworkAssignment $homeworkAssignment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($homeworkAssignment, $assignments);

        return $homeworkAssignment->inlineFileResponse();
    }

    public function download(HomeworkAssignment $homeworkAssignment, BatchStaffAssignmentService $assignments): StreamedResponse
    {
        $this->authorizeAccess($homeworkAssignment, $assignments);

        return $homeworkAssignment->downloadFileResponse();
    }

    protected function authorizeAccess(HomeworkAssignment $homeworkAssignment, BatchStaffAssignmentService $assignments): void
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);

        if (CrmAccess::can($user, CrmPermission::HomeworkManage)) {
            return;
        }

        abort_unless(
            CrmAccess::canAccessEnrolledStudents($user)
                && $assignments->canAccessClass($user, (int) $homeworkAssignment->batch_id),
            403,
        );
    }
}

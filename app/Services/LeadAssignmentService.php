<?php

namespace App\Services;

use App\Enums\CrmPermission;
use App\Filament\Pages\MyLeadsPage;
use App\Filament\Pages\StudentProfilePage;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Support\CrmAccess;
use App\Support\CrmCacheInvalidator;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LeadAssignmentService
{
    public function assignForCalling(
        Enquiry $enquiry,
        User $staff,
        User $assignedBy,
        ?string $handoffNote = null,
        bool $requireHandoffNote = true,
        bool $notify = true,
        bool $flushCaches = true,
    ): Enquiry {
        if (! $staff->is_active) {
            throw ValidationException::withMessages([
                'staff_user_id' => 'Selected staff account is inactive.',
            ]);
        }

        $handoffNote = filled($handoffNote) ? trim($handoffNote) : null;
        $isReassign = $enquiry->calling_assigned_at !== null
            || ($enquiry->meeting_with_user_id !== null && $enquiry->meeting_with_user_id !== $staff->id);

        if ($requireHandoffNote && $isReassign && blank($handoffNote)) {
            throw ValidationException::withMessages([
                'calling_handoff_note' => 'Add a handoff note when assigning or reassigning for calling.',
            ]);
        }

        $previousStaffId = $enquiry->meeting_with_user_id;

        $enquiry->update([
            'meeting_with_user_id' => $staff->id,
            'calling_assigned_at' => now(),
            'calling_assigned_by_user_id' => $assignedBy->id,
            'calling_handoff_note' => $handoffNote ?? $enquiry->calling_handoff_note,
        ]);

        if ($notify) {
            $this->notifyAssignedStaff($enquiry->fresh(['student']), $staff, $assignedBy);
        }

        if ($flushCaches) {
            $this->flushCaches($previousStaffId, $staff->id);
        }

        return $enquiry->fresh(['meetingWith', 'callingAssignedBy', 'student']);
    }

    public function clearCallingAssignment(Enquiry $enquiry): Enquiry
    {
        $previousStaffId = $enquiry->meeting_with_user_id;

        if ($previousStaffId === null && $enquiry->calling_assigned_at === null) {
            return $enquiry;
        }

        $enquiry->update([
            'meeting_with_user_id' => null,
            'calling_assigned_at' => null,
            'calling_assigned_by_user_id' => null,
            'calling_handoff_note' => null,
        ]);

        $this->flushCaches($previousStaffId);

        return $enquiry->fresh();
    }

    /**
     * @param  iterable<int, Enquiry>  $enquiries
     */
    public function assignManyForCalling(
        iterable $enquiries,
        User $staff,
        User $assignedBy,
        ?string $handoffNote = null,
    ): int {
        $result = $this->distributeRoundRobin(
            $enquiries,
            [$staff],
            $assignedBy,
            $handoffNote,
        );

        return $result['total'];
    }

    /**
     * Evenly distribute enquiries across one or more active callers in round-robin order,
     * with an optional max-leads-per-caller cap. Sends one summary notification per caller
     * instead of spamming one notification per lead.
     *
     * @param  iterable<int, Enquiry>  $enquiries
     * @param  iterable<int, User>  $staffMembers
     * @return array{total: int, per_staff: array<int, array{user: User, count: int}>}
     */
    public function distributeRoundRobin(
        iterable $enquiries,
        iterable $staffMembers,
        User $assignedBy,
        ?string $handoffNote = null,
        ?int $limitPerStaff = null,
        bool $requireHandoffNote = true,
    ): array {
        $callers = collect($staffMembers)
            ->filter(fn ($member): bool => $member instanceof User)
            ->unique('id')
            ->values();

        if ($callers->isEmpty()) {
            throw ValidationException::withMessages([
                'staff_user_ids' => 'Choose at least one active staff member.',
            ]);
        }

        foreach ($callers as $caller) {
            if (! $caller->is_active) {
                throw ValidationException::withMessages([
                    'staff_user_ids' => "Selected staff account ({$caller->name}) is inactive.",
                ]);
            }
        }

        $cap = $limitPerStaff !== null && $limitPerStaff > 0 ? $limitPerStaff : null;
        $callerCount = $callers->count();
        $counts = [];
        foreach ($callers as $caller) {
            $counts[$caller->id] = 0;
        }

        $affectedStaffIds = [];
        $totalAssigned = 0;
        $cursor = 0;
        $lastSingleEnquiryByStaff = [];

        DB::transaction(function () use (
            $enquiries,
            $callers,
            $callerCount,
            $cap,
            $assignedBy,
            $handoffNote,
            $requireHandoffNote,
            &$counts,
            &$affectedStaffIds,
            &$totalAssigned,
            &$cursor,
            &$lastSingleEnquiryByStaff,
        ): void {
            foreach ($enquiries as $enquiry) {
                if (! $enquiry instanceof Enquiry) {
                    continue;
                }

                // Pick next caller in round-robin order who has not reached the per-caller cap.
                $chosen = null;
                for ($attempts = 0; $attempts < $callerCount; $attempts++) {
                    $candidate = $callers[($cursor + $attempts) % $callerCount];
                    if ($cap === null || $counts[$candidate->id] < $cap) {
                        $chosen = $candidate;
                        $cursor = ($cursor + $attempts + 1) % $callerCount;
                        break;
                    }
                }

                if (! $chosen instanceof User) {
                    break;
                }

                $previousStaffId = $enquiry->meeting_with_user_id;

                $updated = $this->assignForCalling(
                    $enquiry,
                    $chosen,
                    $assignedBy,
                    $handoffNote,
                    requireHandoffNote: $requireHandoffNote,
                    notify: false,
                    flushCaches: false,
                );

                $counts[$chosen->id]++;
                $totalAssigned++;
                $lastSingleEnquiryByStaff[$chosen->id] = $updated;

                if ($previousStaffId !== null) {
                    $affectedStaffIds[$previousStaffId] = $previousStaffId;
                }
                $affectedStaffIds[$chosen->id] = $chosen->id;
            }
        });

        $perStaff = [];

        foreach ($callers as $caller) {
            $assignedCount = $counts[$caller->id] ?? 0;

            if ($assignedCount <= 0) {
                continue;
            }

            $perStaff[$caller->id] = [
                'user' => $caller,
                'count' => $assignedCount,
            ];

            if ($assignedCount === 1 && isset($lastSingleEnquiryByStaff[$caller->id])) {
                $this->notifyAssignedStaff($lastSingleEnquiryByStaff[$caller->id], $caller, $assignedBy);
            } else {
                $this->notifyAssignedStaffBatch($assignedCount, $caller, $assignedBy);
            }
        }

        if ($affectedStaffIds !== []) {
            $this->flushCaches(...array_values($affectedStaffIds));
        }

        return [
            'total' => $totalAssigned,
            'per_staff' => $perStaff,
        ];
    }

    /**
     * @param  iterable<int, Enquiry>  $enquiries
     */
    public function clearManyCallingAssignments(iterable $enquiries): int
    {
        $count = 0;

        foreach ($enquiries as $enquiry) {
            if (! $enquiry instanceof Enquiry) {
                continue;
            }

            if ($enquiry->calling_assigned_at === null) {
                continue;
            }

            $this->clearCallingAssignment($enquiry);
            $count++;
        }

        return $count;
    }

    /**
     * Latest calling assignment on this student (for profile banner).
     *
     * @return array{
     *     staff_name: string,
     *     assigned_by_name: string,
     *     assigned_at: \Illuminate\Support\Carbon,
     *     handoff_note: ?string,
     *     is_mine: bool,
     * }|null
     */
    public function profileCallingAssignment(Student $student, ?User $viewer): ?array
    {
        $enquiry = $student->enquiries()
            ->whereNotNull('calling_assigned_at')
            ->with(['meetingWith', 'callingAssignedBy'])
            ->orderByDesc('calling_assigned_at')
            ->first();

        if (! $enquiry) {
            return null;
        }

        $isMine = $viewer && $enquiry->meeting_with_user_id === $viewer->id;
        $isAssigner = $viewer && $enquiry->calling_assigned_by_user_id === $viewer->id;
        $isAdmin = $viewer && CrmAccess::can($viewer, CrmPermission::LeadsViewAll);

        if (! $isMine && ! $isAssigner && ! $isAdmin) {
            return null;
        }

        return [
            'staff_name' => $enquiry->meetingWith?->name ?? 'Staff',
            'assigned_by_name' => $enquiry->callingAssignedBy?->name ?? 'Staff',
            'assigned_at' => $enquiry->calling_assigned_at,
            'handoff_note' => $enquiry->calling_handoff_note,
            'is_mine' => $isMine,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function activeStaffOptions(): array
    {
        return \App\Support\StaffOptions::assignableStaffOptions();
    }

    protected function notifyAssignedStaff(Enquiry $enquiry, User $staff, User $assignedBy): void
    {
        if ($staff->id === $assignedBy->id) {
            return;
        }

        $enquiry->loadMissing('student');

        $studentName = $enquiry->student?->name ?? 'Lead';
        $profileUrl = $enquiry->student_id
            ? StudentProfilePage::getUrl(['record' => $enquiry->student_id])
            : null;

        $notification = Notification::make()
            ->title('Lead assigned for calling')
            ->body("{$assignedBy->name} assigned {$studentName} to you for telecalling.");

        if ($profileUrl) {
            $notification->actions([
                \Filament\Actions\Action::make('view')
                    ->label('Open profile')
                    ->url($profileUrl),
            ]);
        }

        $notification->sendToDatabase($staff);

        try {
            app(WebPushService::class)->notifyLeadAssigned($staff, $studentName, $profileUrl);
        } catch (\Throwable $exception) {
            Log::warning('Lead assign web push failed: '.$exception->getMessage());
        }
    }

    protected function notifyAssignedStaffBatch(int $count, User $staff, User $assignedBy): void
    {
        if ($staff->id === $assignedBy->id || $count <= 0) {
            return;
        }

        $listUrl = null;
        try {
            $listUrl = MyLeadsPage::getUrl();
        } catch (\Throwable) {
            $listUrl = null;
        }

        $label = $count === 1 ? '1 lead' : number_format($count).' leads';

        $notification = Notification::make()
            ->title("{$label} assigned for calling")
            ->body("{$assignedBy->name} assigned {$label} to you for telecalling.");

        if ($listUrl) {
            $notification->actions([
                \Filament\Actions\Action::make('view')
                    ->label('Open call list')
                    ->url($listUrl),
            ]);
        }

        $notification->sendToDatabase($staff);

        try {
            app(WebPushService::class)->notifyLeadAssigned($staff, $label, $listUrl);
        } catch (\Throwable $exception) {
            Log::warning('Lead batch assign web push failed: '.$exception->getMessage());
        }
    }

    protected function flushCaches(?int ...$staffUserIds): void
    {
        foreach (array_filter($staffUserIds) as $staffUserId) {
            MyLeadsService::flushStatsCache($staffUserId);
            CrmCacheInvalidator::afterEnquiryChange($staffUserId);
        }
    }
}

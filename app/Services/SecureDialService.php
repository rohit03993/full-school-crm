<?php

namespace App\Services;

use App\Models\Student;
use App\Models\User;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Server-verified, rate-limited, audited Click-to-Dial service.
 *
 * Allows staff whose "Can see student mobile numbers" permission is OFF to dial
 * assigned leads directly into their phone dialer WITHOUT exposing mobile digits
 * in HTML, tables, CSV exports, or Livewire component payloads.
 */
class SecureDialService
{
    public const MAX_MASKED_DIALS_PER_HOUR = 30;

    public const MAX_MASKED_DIALS_PER_DAY = 180;

    public const REDRAW_GRACE_SECONDS = 300;

    public function __construct(
        protected AuditService $audit,
        protected CallLogService $callLog,
    ) {}

    /**
     * Authorize and produce a single-use dial payload for launching tel: on the caller's device.
     *
     * @return array{
     *     student_id: int,
     *     name: string,
     *     phone_label: string,
     *     tel_url: string,
     *     not_connected_attempts: int,
     *     masked_mode: bool
     * }
     */
    public function authorizeAndBuildDialPayload(User $staff, Student $student): array
    {
        if (! $student->isCallable()) {
            throw ValidationException::withMessages([
                'student' => 'Calling is blocked for this lead.',
            ]);
        }

        $dialable = $student->dialableMobile();

        if (! filled($dialable)) {
            throw ValidationException::withMessages([
                'student' => 'No valid phone number is saved for this record.',
            ]);
        }

        if (! CrmAccess::canDialStudent($staff, $student)) {
            Log::warning('Unauthorized secure dial attempt blocked', [
                'staff_user_id' => $staff->id,
                'student_id' => $student->id,
                'ip' => request()?->ip(),
            ]);

            throw ValidationException::withMessages([
                'student' => 'You can only dial leads or cases assigned to you.',
            ]);
        }

        $canSeeFullNumber = CrmAccess::canViewStudentMobile($staff);
        $maskedMode = ! $canSeeFullNumber;

        if ($maskedMode) {
            $this->enforceMaskedAntiHarvestLimits($staff, $student);
        }

        $this->audit->log(
            action: $maskedMode ? 'Secure Masked Dial Initiated' : 'Dial Initiated',
            auditable: $student,
            newValues: [
                'staff_user_id' => $staff->id,
                'masked_mode' => $maskedMode,
                'ip' => request()?->ip(),
            ],
            user: $staff,
        );

        return [
            'student_id' => (int) $student->id,
            'name' => (string) $student->name,
            'phone_label' => $canSeeFullNumber
                ? '+91'.substr((string) $dialable, -10)
                : 'Hidden',
            'tel_url' => 'tel:+91'.substr((string) $dialable, -10),
            'not_connected_attempts' => $this->callLog->failedAttemptsSinceReopen($student),
            'masked_mode' => $maskedMode,
        ];
    }

    /**
     * Prevents a masked staff user from rapidly clicking "Call Now" across dozens of leads
     * to harvest phone numbers. Re-dialing the same lead within 5 minutes does not consume
     * an extra quota slot.
     */
    protected function enforceMaskedAntiHarvestLimits(User $staff, Student $student): void
    {
        $recentKey = "crm.secure_dial.recent.{$staff->id}.{$student->id}";

        if (Cache::has($recentKey)) {
            return;
        }

        $hourBucket = now()->format('YmdH');
        $dayBucket = now()->format('Ymd');
        $hourKey = "crm.secure_dial.hour.{$staff->id}.{$hourBucket}";
        $dayKey = "crm.secure_dial.day.{$staff->id}.{$dayBucket}";

        $hourCount = (int) Cache::get($hourKey, 0);
        $dayCount = (int) Cache::get($dayKey, 0);

        if ($hourCount >= self::MAX_MASKED_DIALS_PER_HOUR) {
            $this->logRateLimitBreach($staff, $student, 'hourly', $hourCount);

            throw ValidationException::withMessages([
                'dial_limit' => 'Hourly dial safety limit reached ('.self::MAX_MASKED_DIALS_PER_HOUR.'/hour). Please log your pending calls or contact Admin.',
            ]);
        }

        if ($dayCount >= self::MAX_MASKED_DIALS_PER_DAY) {
            $this->logRateLimitBreach($staff, $student, 'daily', $dayCount);

            throw ValidationException::withMessages([
                'dial_limit' => 'Daily dial safety limit reached ('.self::MAX_MASKED_DIALS_PER_DAY.'/day). Contact Admin to extend.',
            ]);
        }

        Cache::put($hourKey, $hourCount + 1, now()->addHours(2));
        Cache::put($dayKey, $dayCount + 1, now()->addDay());
        Cache::put($recentKey, true, self::REDRAW_GRACE_SECONDS);
    }

    protected function logRateLimitBreach(User $staff, Student $student, string $window, int $count): void
    {
        Log::warning('Masked dial anti-harvest limit reached', [
            'staff_user_id' => $staff->id,
            'staff_name' => $staff->name,
            'student_id' => $student->id,
            'window' => $window,
            'count' => $count,
            'ip' => request()?->ip(),
        ]);

        $this->audit->log(
            action: 'Secure Dial Limit Blocked',
            auditable: $student,
            newValues: [
                'staff_user_id' => $staff->id,
                'window' => $window,
                'count' => $count,
                'ip' => request()?->ip(),
            ],
            user: $staff,
        );
    }
}

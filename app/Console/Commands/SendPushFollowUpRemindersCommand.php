<?php

namespace App\Console\Commands;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Models\User;
use App\Services\WebPushService;
use App\Support\CrmAccess;
use App\Support\PushSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendPushFollowUpRemindersCommand extends Command
{
    protected $signature = 'crm:send-push-followup-reminders';

    protected $description = 'Send PWA push reminders when a same-day scheduled callback time arrives';

    public function handle(WebPushService $push): int
    {
        if (! $push->isConfigured() || ! PushSettings::followUpDigestEnabled()) {
            return self::SUCCESS;
        }

        $now = now();
        $windowStart = $now->copy()->subMinutes(15);

        $students = Student::query()
            ->where('is_call_blocked', false)
            ->whereNotNull('next_call_followup_at')
            ->whereDate('next_call_followup_at', $now->toDateString())
            ->where('next_call_followup_at', '<=', $now)
            ->where('next_call_followup_at', '>=', $windowStart)
            ->with([
                'activeEnrollment',
                'lastCall.staff',
                'enquiries' => fn ($q) => $q->whereNotNull('calling_assigned_at')->latest('calling_assigned_at')->limit(1),
                'enquiries.meetingWith',
            ])
            ->get();

        $sent = 0;

        foreach ($students as $student) {
            $followUpAt = $student->next_call_followup_at;

            if (! $followUpAt) {
                continue;
            }

            $dedupeKey = "crm.push.call_reminder.{$student->id}.{$followUpAt->timestamp}";

            if (! Cache::add($dedupeKey, true, $now->copy()->endOfDay())) {
                continue;
            }

            $isEnrolled = $student->activeEnrollment !== null
                || $student->status === StudentStatus::Enrolled;

            if ($isEnrolled) {
                $staff = $student->lastCall?->staff;

                if (! $staff instanceof User || ! $staff->is_active || ! CrmAccess::canAccessEnrolledStudents($staff)) {
                    continue;
                }

                $result = $push->notifyStaffCallReminder(
                    $staff,
                    $student,
                    url('/admin/student-follow-ups'),
                    isEnrolled: true,
                );
                $sent += $result['sent'];
            } else {
                $staff = $student->enquiries->first()?->meetingWith;

                if (! $staff instanceof User || ! $staff->is_active) {
                    continue;
                }

                $result = $push->notifyStaffCallReminder(
                    $staff,
                    $student,
                    url('/admin/call-queue-page'),
                    isEnrolled: false,
                );
                $sent += $result['sent'];
            }
        }

        $this->info("Sent {$sent} exact-time callback reminder push(es).");

        return self::SUCCESS;
    }
}

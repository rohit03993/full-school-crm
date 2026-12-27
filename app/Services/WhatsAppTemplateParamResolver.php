<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\Student;
use App\Models\User;
use App\Models\WhatsAppCampaign;
use App\Support\InstituteSettings;
use Illuminate\Support\Carbon;

class WhatsAppTemplateParamResolver
{
    /**
     * @return array<string, string>
     */
    public static function sourceOptions(): array
    {
        return [
            'manual' => 'Manual text (enter when sending)',
            'student.name' => 'Student / Lead name',
            'student.father_name' => 'Father name',
            'student.mobile' => 'Student mobile',
            'student.enrollment_number' => 'Roll No.',
            'batch.name' => 'Batch name',
            'enrollment.course.name' => 'Course (active enrollment)',
            'course.name' => 'Course (latest enquiry)',
            'institute.name' => 'Institute name',
            'institute.phone' => 'Institute phone',
            'caller.name' => 'Caller / staff name',
            'caller.mobile' => 'Caller mobile',
            'staff.name' => 'Staff name',
            'staff.employee_code' => 'Staff ID / employee code',
            'staff.mobile' => 'Staff mobile',
            'staff.designation' => 'Staff designation',
            'campaign.topic' => 'Announcement topic',
            'campaign.subject' => 'Announcement subject',
            'campaign.date' => 'Announcement date',
            'campaign.time' => 'Announcement time',
            'activity.test_name' => 'Test / exam name',
            'activity.test_date' => 'Test date',
            'activity.marks_summary' => 'All subject marks (combined)',
            'attendance.date' => 'Attendance date',
            'attendance.time' => 'Attendance check-in time',
            'attendance.status' => 'Attendance status (per student)',
            'fee.pending_amount' => 'Pending fee amount (per student)',
            'fee.due_date' => 'Installment due date (per student)',
            'fee.installment_label' => 'Installment label (per student)',
            'fee.days_overdue' => 'Days overdue (per student)',
            'fee.penalty_pending' => 'Pending late fee (per student)',
            'homework.class_section' => 'Homework class / section',
            'homework.subject' => 'Homework subject',
            'homework.topic' => 'Homework topic',
            'homework.date' => 'Homework date',
            'homework.link' => 'Student homework link',
            'report.class' => 'Student report class',
            'report.date' => 'Student report date',
            'report.type' => 'Student report type',
            'report.fine' => 'Student report fine',
            'report.remark' => 'Student report remark',
        ];
    }

    public function resolve(
        string $source,
        Student $student,
        ?User $sender = null,
        ?Enquiry $enquiry = null,
        ?WhatsAppCampaign $campaign = null,
    ): string {
        if (str_starts_with($source, '"') && str_ends_with($source, '"')) {
            return trim($source, '"');
        }

        $enquiry ??= $student->enquiries()->with('course')->latest()->first();
        $institute = InstituteSettings::forDocuments();

        return match ($source) {
            'student.name' => (string) ($student->name ?? ''),
            'student.father_name' => (string) ($student->father_name ?? ''),
            'student.mobile' => (string) ($student->mobile ?? ''),
            'student.enrollment_number' => $this->resolveEnrollmentNumber($student, $campaign),
            'batch.name' => (string) (
                $student->activeBatchStudent?->batch?->name
                ?? $campaign?->batch?->name
                ?? ''
            ),
            'enrollment.course.name' => (string) (
                $student->activeEnrollment?->course?->name
                ?? $campaign?->course?->name
                ?? ''
            ),
            'course.name' => (string) ($enquiry?->course?->name ?? $campaign?->course?->name ?? ''),
            'institute.name' => (string) ($institute['name'] ?? ''),
            'institute.phone' => (string) ($institute['phone'] ?? ''),
            'caller.name' => (string) ($sender?->name ?? ''),
            'caller.mobile' => (string) ($sender?->mobile ?? ''),
            'campaign.topic' => (string) ($campaign?->campaignVariable('topic') ?? ''),
            'campaign.subject' => (string) ($campaign?->campaignVariable('subject') ?? ''),
            'campaign.date' => $this->resolveCampaignDate($campaign),
            'campaign.time' => $this->resolveCampaignTime($campaign),
            'activity.test_name' => (string) ($campaign?->campaignVariable('test_name') ?? ''),
            'activity.test_date' => (string) ($campaign?->campaignVariable('test_date') ?? ''),
            'activity.marks_summary' => $this->resolveStudentMarksSummary($campaign, $student),
            'attendance.date' => $this->resolveAttendanceDate($campaign),
            'attendance.time' => $this->resolveCampaignTime($campaign),
            'attendance.status' => (string) data_get(
                $campaign?->campaign_variables,
                '_student_attendance_status.'.$student->id,
                '',
            ),
            'fee.pending_amount' => (string) data_get($this->studentFeeContext($campaign, $student), 'pending_amount', ''),
            'fee.due_date' => (string) data_get($this->studentFeeContext($campaign, $student), 'due_date', ''),
            'fee.installment_label' => (string) data_get($this->studentFeeContext($campaign, $student), 'installment_label', ''),
            'fee.days_overdue' => (string) data_get($this->studentFeeContext($campaign, $student), 'days_overdue', ''),
            'fee.penalty_pending' => (string) data_get($this->studentFeeContext($campaign, $student), 'penalty_pending', ''),
            'homework.class_section' => (string) ($campaign?->campaignVariable('class_section') ?? ''),
            'homework.subject' => (string) ($campaign?->campaignVariable('subject') ?? ''),
            'homework.topic' => (string) ($campaign?->campaignVariable('topic') ?? ''),
            'homework.date' => (string) ($campaign?->campaignVariable('date_label') ?: $campaign?->campaignVariable('date') ?? ''),
            'homework.link', 'homework.portal_link' => (string) ($campaign?->campaignVariable('homework_link') ?? ''),
            'report.class' => (string) ($campaign?->campaignVariable('report_class') ?? ''),
            'report.date' => (string) ($campaign?->campaignVariable('report_date') ?? ''),
            'report.type' => (string) ($campaign?->campaignVariable('report_type') ?? ''),
            'report.fine' => (string) ($campaign?->campaignVariable('report_fine') ?? ''),
            'report.remark' => (string) ($campaign?->campaignVariable('report_remark') ?? ''),
            default => '',
        };
    }

    /**
     * @param  list<string|null>  $sources
     * @return list<string>
     */
    public function resolveAll(
        array $sources,
        Student $student,
        ?User $sender = null,
        ?Enquiry $enquiry = null,
        ?WhatsAppCampaign $campaign = null,
    ): array {
        $manual = $campaign?->campaignVariable('_manual', []);
        $manual = is_array($manual) ? $manual : [];

        $slotCount = max(count($sources), count($manual));

        if ($slotCount < 1) {
            return [];
        }

        $params = [];

        for ($i = 0; $i < $slotCount; $i++) {
            $source = $sources[$i] ?? null;
            $params[$i] = filled($source)
                ? $this->resolve($source, $student, $sender, $enquiry, $campaign)
                : '';
        }

        foreach ($manual as $index => $value) {
            if (is_array($value)) {
                $value = implode(', ', array_filter(array_map(
                    fn (mixed $item): string => is_scalar($item) ? trim((string) $item) : '',
                    $value,
                ), fn (string $item): bool => $item !== ''));
            }

            if (filled($value)) {
                $params[(int) $index] = is_scalar($value) ? (string) $value : '';
            }
        }

        return array_values($params);
    }

    /**
     * @param  list<string|null>  $sources
     * @return list<string>
     */
    public function resolveAllForStaff(
        array $sources,
        User $staffMember,
        string $employeeCode,
        string $date,
        string $time,
        string $state,
        ?User $sender = null,
    ): array {
        $institute = InstituteSettings::forDocuments();
        $staffMember->loadMissing('staffProfile');
        $params = [];

        foreach (array_values($sources) as $source) {
            if (! filled($source)) {
                $params[] = '';

                continue;
            }

            if (str_starts_with($source, '"') && str_ends_with($source, '"')) {
                $params[] = trim($source, '"');

                continue;
            }

            $params[] = match ($source) {
                'staff.name', 'student.name', 'caller.name' => (string) $staffMember->name,
                'staff.employee_code', 'student.enrollment_number' => $employeeCode,
                'staff.mobile', 'student.mobile' => (string) ($staffMember->staffProfile?->mobile ?: $staffMember->mobile),
                'staff.designation' => (string) ($staffMember->staffProfile?->designation ?? ''),
                'institute.name' => (string) ($institute['name'] ?? ''),
                'institute.phone' => (string) ($institute['phone'] ?? ''),
                'attendance.date' => $this->safeFormatDate($date, 'd M Y'),
                'attendance.time', 'campaign.time' => $time,
                'attendance.status' => $state === 'IN' ? 'Present' : 'Checked out',
                'caller.mobile' => (string) ($sender?->mobile ?? ''),
                default => '',
            };
        }

        return $params;
    }

    /**
     * @param  list<string>  $params
     */
    public function hasResolvableParams(array $params, ?WhatsAppCampaign $campaign = null): bool
    {
        $manual = $campaign?->campaignVariable('_manual', []);

        if (is_array($manual) && collect($manual)->contains(fn (mixed $value): bool => filled($value))) {
            return true;
        }

        return collect($params)->contains(fn (string $value): bool => trim($value) !== '' && $value !== '—');
    }

    /**
     * Fill template body for CRM display (inbox / history). Supports Meta named
     * placeholders ({{student_name}}) and positional ones ({{1}}). Does not change
     * what Meta sends — preview only.
     *
     * Placeholder names are taken from the body text in order (not from possibly
     * stale provider_meta.body_variables), so OUT templates with named bodies still fill.
     *
     * @param  list<string>|array<int, string>  $templateParams
     * @param  list<string>|null  $bodyVariableNames  Unused for replacement; kept for call-site compatibility
     */
    public function buildPreview(?string $body, array $templateParams, ?array $bodyVariableNames = null): ?string
    {
        if (blank($body)) {
            return null;
        }

        $message = (string) $body;
        $params = array_values($templateParams);

        if (preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $message, $matches) === 0) {
            return $message;
        }

        foreach (array_values($matches[1]) as $index => $token) {
            if (! array_key_exists($index, $params)) {
                break;
            }

            $message = $this->replacePreviewPlaceholder($message, (string) $token, (string) $params[$index]);
        }

        return $message;
    }

    protected function replacePreviewPlaceholder(string $message, string $placeholder, string $value): string
    {
        $replacement = str_replace(['\\', '$'], ['\\\\', '\\$'], $value);

        return preg_replace(
            '/\{\{\s*'.preg_quote($placeholder, '/').'\s*\}\}/',
            $replacement,
            $message,
        ) ?? $message;
    }

    protected function resolveCampaignDate(?WhatsAppCampaign $campaign): string
    {
        $explicit = trim((string) ($campaign?->campaignVariable('date') ?? ''));

        if ($explicit !== '') {
            return $explicit;
        }

        $attendanceDate = $campaign?->campaignVariable('attendance_date');

        if (filled($attendanceDate)) {
            return $this->safeFormatDate($attendanceDate, 'Y-m-d');
        }

        return '';
    }

    protected function resolveCampaignTime(?WhatsAppCampaign $campaign): string
    {
        return trim((string) ($campaign?->campaignVariable('time') ?? ''));
    }

    protected function resolveAttendanceDate(?WhatsAppCampaign $campaign): string
    {
        $attendanceDate = $campaign?->campaignVariable('attendance_date');

        if (! filled($attendanceDate)) {
            return '';
        }

        return $this->safeFormatDate($attendanceDate, 'd M Y');
    }

    protected function safeFormatDate(mixed $value, string $format): string
    {
        $raw = is_scalar($value) ? trim((string) $value) : '';

        if ($raw === '') {
            return '';
        }

        try {
            return Carbon::parse($raw)->format($format);
        } catch (\Throwable) {
            return $raw;
        }
    }

    protected function resolveEnrollmentNumber(Student $student, ?WhatsAppCampaign $campaign): string
    {
        $rollsByStudent = $campaign?->campaignVariable('_student_rolls', []);

        if (is_array($rollsByStudent)) {
            $fromCampaign = $rollsByStudent[$student->id]
                ?? $rollsByStudent[(string) $student->id]
                ?? null;

            if (filled($fromCampaign)) {
                return (string) $fromCampaign;
            }
        }

        $fromActive = $student->activeEnrollment?->enrollment_number;

        if (filled($fromActive)) {
            return (string) $fromActive;
        }

        $fromLatest = $student->enrollments()
            ->whereNotNull('enrollment_number')
            ->where('enrollment_number', '!=', '')
            ->latest('id')
            ->value('enrollment_number');

        return filled($fromLatest) ? (string) $fromLatest : '';
    }

    protected function resolveStudentMarksSummary(?WhatsAppCampaign $campaign, Student $student): string
    {
        $marksByStudent = $campaign?->campaignVariable('_student_marks', []);

        if (! is_array($marksByStudent) || $marksByStudent === []) {
            return '';
        }

        $summary = $marksByStudent[$student->id]
            ?? $marksByStudent[(string) $student->id]
            ?? null;

        return filled($summary) ? (string) $summary : '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function studentFeeContext(?WhatsAppCampaign $campaign, Student $student): array
    {
        foreach (['_manual_fee_notice_context', '_student_fee_context'] as $key) {
            $context = $campaign?->campaignVariable($key, []);

            if (! is_array($context)) {
                continue;
            }

            $row = $context[$student->id] ?? $context[(string) $student->id] ?? null;

            if (is_array($row)) {
                return $row;
            }
        }

        return [];
    }
}

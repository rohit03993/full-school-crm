<?php

namespace App\Services;

use App\Enums\CampusVisitPurpose;
use App\Enums\Gender;
use App\Enums\LeadSource;
use App\Enums\LicenseFeature;
use App\Enums\VisitStatus;
use App\Models\Enquiry;
use App\Models\Student;
use App\Models\Visit;
use App\Models\WhatsAppClickAd;
use App\Models\WhatsAppClickAdChat;
use App\Support\DefaultCourse;
use App\Support\FeatureGate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class WhatsAppClickAdLeadService
{
    /**
     * @param  array<string, mixed>  $message
     */
    public function capture(string $phone, array $message, string $profileName = ''): void
    {
        try {
            $this->store($phone, $message, $profileName);
        } catch (\Throwable $exception) {
            Log::warning('WhatsApp ad chat was not saved', [
                'phone' => $phone,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function store(string $phone, array $message, string $profileName): void
    {
        $referral = $message['referral'] ?? null;

        if (! is_array($referral) || ($referral['source_type'] ?? '') !== 'ad') {
            return;
        }

        $wamid = trim((string) ($message['id'] ?? ''));

        if ($wamid === '' || WhatsAppClickAdChat::query()->where('wamid', $wamid)->exists()) {
            return;
        }

        $storedPhone = $this->storedPhone($phone);
        $metaAdId = trim((string) ($referral['source_id'] ?? ''));
        $headline = trim((string) ($referral['headline'] ?? ''));
        $ad = $metaAdId !== ''
            ? WhatsAppClickAd::query()->where('meta_ad_id', $metaAdId)->first()
            : null;

        if ($headline === '' && $ad) {
            $headline = (string) $ad->headline;
        }

        $chat = WhatsAppClickAdChat::query()->create([
            'whatsapp_click_ad_id' => $ad?->id,
            'meta_ad_id' => $metaAdId !== '' ? $metaAdId : null,
            'phone' => $storedPhone,
            'wamid' => $wamid,
            'headline' => $headline !== '' ? mb_substr($headline, 0, 255) : null,
            'created_at' => now(),
        ]);

        if (! FeatureGate::enabled(LicenseFeature::Enquiries)) {
            return;
        }

        $ten = strlen($storedPhone) === 12 && str_starts_with($storedPhone, '91')
            ? substr($storedPhone, 2)
            : $storedPhone;
        $student = $ten !== ''
            ? Student::query()->where('mobile', $ten)->orderByDesc('id')->first()
            : null;
        $summary = $this->summary($headline, (string) data_get($message, 'text.body', ''));
        $marker = 'whatsapp_ad:'.$wamid;

        if ($student) {
            if ($student->activeEnrollment()->exists()) {
                return;
            }

            $enquiry = Enquiry::query()->where('student_id', $student->id)->latest('id')->first();

            if ($enquiry && ! Visit::query()->where('remarks', $marker)->exists()) {
                Visit::query()->create([
                    'student_id' => $student->id,
                    'enquiry_id' => $enquiry->id,
                    'visit_date' => now()->toDateString(),
                    'discussion_summary' => $summary,
                    'remarks' => $marker,
                    'status' => VisitStatus::FollowUpRequired,
                    'campus_purpose' => CampusVisitPurpose::General,
                ]);
                $chat->enquiry_id = $enquiry->id;
                $chat->save();
            }

            return;
        }

        $name = trim($profileName) !== '' ? mb_substr(trim($profileName), 0, 120) : 'WhatsApp ad';

        try {
            $enquiry = app(EnquiryService::class)->create([
                'name' => $name,
                'father_name' => 'Not given',
                'date_of_birth' => '2000-01-01',
                'gender' => Gender::Other->value,
                'mobile' => $ten,
                'course_id' => DefaultCourse::undecided()->id,
                'discussion_summary' => $summary."\n".'Father name and date of birth were not on the ad. Please update the student.',
                'remarks' => $marker,
                'visit_status' => VisitStatus::FollowUpRequired->value,
            ], null, LeadSource::WhatsAppAd);
        } catch (ValidationException $exception) {
            Log::warning('WhatsApp ad lead was not saved', [
                'phone' => $phone,
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        $chat->enquiry_id = $enquiry->id;
        $chat->save();
    }

    protected function summary(string $headline, string $text): string
    {
        $headline = trim($headline);
        $text = trim($text);
        $line = $headline !== ''
            ? 'Came from the WhatsApp ad “'.$headline.'”.'
            : 'Came from a WhatsApp ad.';

        if ($text !== '') {
            $line .= ' First message: '.$text;
        }

        return $line;
    }

    protected function storedPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        return $digits;
    }
}

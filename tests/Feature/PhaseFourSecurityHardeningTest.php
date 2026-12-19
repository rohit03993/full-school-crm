<?php

namespace Tests\Feature;

use App\Enums\BatchStaffRole;
use App\Enums\BatchStatus;
use App\Enums\CourseStatus;
use App\Enums\Gender;
use App\Enums\HomeworkContentType;
use App\Enums\StaffJobRole;
use App\Enums\StudentStatus;
use App\Enums\WebsiteFormStatus;
use App\Models\Batch;
use App\Models\BatchStaffAssignment;
use App\Models\BatchStudent;
use App\Models\BiometricDevice;
use App\Models\Course;
use App\Models\HomeworkAssignment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Models\WebsiteForm;
use App\Services\AskCrmService;
use App\Services\Biometric\BiometricAdmsIngestService;
use App\Services\CallIntelligence\CallIntelligenceSettings;
use App\Services\CrmBackupService;
use App\Services\FaceVerify\FaceVerifyPlatformService;
use App\Services\StudentAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class PhaseFourSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_ask_crm_blocks_batch_restricted_teacher_from_other_batch_student(): void
    {
        Role::query()->firstOrCreate(['name' => StaffJobRole::Teacher->value, 'guard_name' => 'web']);

        $teacher = User::factory()->create(['is_active' => true]);
        $teacher->assignRole(StaffJobRole::Teacher->value);

        $course = Course::query()->create([
            'name' => 'Class 12 JEE',
            'code' => 'C12-JEE',
            'programme_category' => 'coaching',
            'duration' => 12,
            'duration_type' => 'months',
            'fee' => 50000,
            'status' => CourseStatus::Active,
        ]);

        $batchA = Batch::query()->create([
            'course_id' => $course->id,
            'name' => 'Batch A',
            'status' => BatchStatus::Active,
        ]);

        $batchB = Batch::query()->create([
            'course_id' => $course->id,
            'name' => 'Batch B',
            'status' => BatchStatus::Active,
        ]);

        BatchStaffAssignment::query()->create([
            'batch_id' => $batchA->id,
            'user_id' => $teacher->id,
            'role' => BatchStaffRole::LeadTeacher,
        ]);

        $otherStudent = Student::query()->create([
            'name' => 'Rohan Otherbatch',
            'mobile' => '9811223344',
            'status' => StudentStatus::Enrolled,
        ]);

        BatchStudent::query()->create([
            'batch_id' => $batchB->id,
            'student_id' => $otherStudent->id,
            'is_active' => true,
            'assigned_at' => now(),
            'assigned_by_user_id' => $teacher->id,
        ]);

        $result = app(AskCrmService::class)->ask(
            $teacher,
            'attendance of Rohan Otherbatch',
            [],
            $otherStudent->id,
        );

        $this->assertStringContainsString('assigned batches', strtolower($result['reply']));
        $this->assertTrue($result['clear_context']);
    }

    public function test_public_f_route_redirects_contact_page_to_otp_protected_contact_route(): void
    {
        $form = WebsiteForm::query()->create([
            'name' => 'Contact page',
            'slug' => 'contact-page',
            'status' => WebsiteFormStatus::Active,
            'is_contact_page' => true,
            'name_field' => 'student_name',
            'mobile_field' => 'mobile',
            'whatsapp_enabled' => false,
        ]);

        $this->get(route('website-forms.show', $form->slug))
            ->assertRedirect(route('contact'));

        $this->post(route('website-forms.store', $form->slug), [
            'student_name' => 'Bot Bypass',
            'mobile' => '9811223355',
        ])->assertRedirect(route('contact'));
    }

    public function test_student_portal_password_login_locks_out_after_five_wrong_attempts(): void
    {
        Setting::setValue(
            'portal.shared_password_hash',
            app(StudentAuthService::class)->hashPortalPassword('RealPass@2026'),
            'portal',
        );

        Student::query()->create([
            'name' => 'Lockout Student',
            'father_name' => 'Parent',
            'date_of_birth' => '2005-01-01',
            'gender' => Gender::Male,
            'mobile' => '9811223366',
            'status' => StudentStatus::Enrolled,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('portal.login.submit'), [
                'mobile' => '9811223366',
                'password' => 'WrongPass1',
            ])->assertSessionHasErrors('password');
        }

        // 6th attempt even with correct password is locked out
        $this->post(route('portal.login.submit'), [
            'mobile' => '9811223366',
            'password' => 'RealPass@2026',
        ])->assertSessionHasErrors('password');

        $this->assertNull(session('student_portal_id'));
    }

    public function test_call_intelligence_and_face_verify_decrypt_encrypted_and_legacy_plaintext_secrets(): void
    {
        // Encrypted values work
        Setting::setValue('call_intelligence.school_secret', Crypt::encryptString('enc-school-secret'), CallIntelligenceSettings::GROUP);
        Setting::setValue('call_intelligence.callback_secret', 'legacy-plain-callback', CallIntelligenceSettings::GROUP);
        Setting::flushValueCache();

        app(CallIntelligenceSettings::class)->apply();
        $this->assertSame('enc-school-secret', config('call_intelligence.school_secret'));
        $this->assertSame('legacy-plain-callback', config('call_intelligence.callback_secret'));

        // FaceVerify encrypted + legacy plaintext work
        Setting::setValue('face_verify.service_token', Crypt::encryptString('enc-face-token'), FaceVerifyPlatformService::SETTING_GROUP);
        Setting::setValue('face_verify.callback_secret', 'legacy-face-secret', FaceVerifyPlatformService::SETTING_GROUP);
        Setting::flushValueCache();

        app(FaceVerifyPlatformService::class)->applyConfiguredOverrides();
        $this->assertSame('enc-face-token', config('face_verify.service_token'));
        $this->assertSame('legacy-face-secret', config('face_verify.callback_secret'));
    }

    public function test_student_hides_portal_password_and_user_blocks_platform_operator_mass_assignment(): void
    {
        $student = Student::query()->create([
            'name' => 'Hidden Hash Test',
            'mobile' => '9811223377',
            'status' => StudentStatus::Enrolled,
            'portal_password' => 'hashed-secret-value',
        ]);

        $this->assertArrayNotHasKey('portal_password', $student->toArray());

        $user = User::query()->create([
            'name' => 'Mass Assign Attempt',
            'email' => 'massassign@example.test',
            'mobile' => '9811223378',
            'password' => 'Secret1234',
            'is_active' => true,
            'is_platform_operator' => true,
        ]);

        $this->assertFalse($user->fresh()->isPlatformOperator());
    }

    public function test_homework_inline_preview_forces_download_for_svg_and_adds_nosniff_for_pdf(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('homework/evil.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        Storage::disk('public')->put('homework/notes.pdf', '%PDF-1.4 test');

        $svgHw = new HomeworkAssignment([
            'title' => 'SVG Test',
            'content_type' => HomeworkContentType::Image,
            'file_path' => 'homework/evil.svg',
        ]);

        $svgRes = $svgHw->inlineFileResponse();
        $this->assertSame('nosniff', $svgRes->headers->get('X-Content-Type-Options'));
        $this->assertSame('application/octet-stream', $svgRes->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $svgRes->headers->get('Content-Disposition'));

        $pdfHw = new HomeworkAssignment([
            'title' => 'PDF Notes',
            'content_type' => HomeworkContentType::Pdf,
            'file_path' => 'homework/notes.pdf',
        ]);

        $pdfRes = $pdfHw->inlineFileResponse();
        $this->assertSame('nosniff', $pdfRes->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'; sandbox", $pdfRes->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('inline', (string) $pdfRes->headers->get('Content-Disposition'));
    }

    public function test_biometric_ingest_enforces_line_limit_without_crashing(): void
    {
        $device = BiometricDevice::query()->create([
            'name' => 'Gate 1',
            'serial_number' => 'SN-CAP-TEST',
            'is_active' => true,
        ]);

        $junkLines = implode("\n", array_fill(0, BiometricAdmsIngestService::MAX_LINES_PER_REQUEST + 100, 'BADLINE'));
        $stats = app(BiometricAdmsIngestService::class)->ingestAttLog($device, $junkLines);

        $this->assertSame(BiometricAdmsIngestService::MAX_LINES_PER_REQUEST, $stats['errors']);
    }

    public function test_backup_restore_rejects_zip_containing_unix_symlink(): void
    {
        $tmpZip = storage_path('framework/testing/symlink-test-'.uniqid().'.zip');
        File::ensureDirectoryExists(dirname($tmpZip));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('evil-link', '/etc/passwd');
        // Set Unix symlink mode (0120777) in external attributes
        $zip->setExternalAttributesName('evil-link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('symlink');
            app(CrmBackupService::class)->restore($tmpZip, force: true);
        } finally {
            @unlink($tmpZip);
        }
    }

    public function test_vendor_console_optional_ip_allowlist_blocks_unlisted_ip_and_allows_when_empty(): void
    {
        $panelPath = (string) config('license.platform_panel_path', '_vendor-console');

        // Default empty -> allows access (redirects to vendor login or returns 200)
        config(['license.platform_allowed_ips' => '']);
        $openStatus = $this->get('/'.$panelPath.'/login')->getStatusCode();
        $this->assertNotSame(403, $openStatus);

        // Restricted to another IP -> blocks default 127.0.0.1 with 403
        config(['license.platform_allowed_ips' => '203.0.113.10']);
        $this->get('/'.$panelPath.'/login')->assertForbidden();

        // Restricted to 127.0.0.1 -> allows access again
        config(['license.platform_allowed_ips' => '127.0.0.1']);
        $allowedStatus = $this->get('/'.$panelPath.'/login')->getStatusCode();
        $this->assertNotSame(403, $allowedStatus);
    }
}

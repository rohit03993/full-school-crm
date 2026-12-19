<?php

namespace Tests\Feature;

use App\Enums\CrmPermission;
use App\Enums\Gender;
use App\Enums\MetaWhatsAppMessageDirection;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Document;
use App\Models\MetaWhatsAppMessage;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\ConsolidatedMarksheetPdfService;
use App\Services\DocumentService;
use App\Services\MetaWhatsAppMediaService;
use App\Services\MetaWhatsAppService;
use App\Services\StudentAuthService;
use App\Services\WhatsAppOtpService;
use App\Support\ReportCsvExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PhaseOneSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_consolidated_marksheet_blocks_path_traversal_and_unauthorized_staff(): void
    {
        Storage::fake(ConsolidatedMarksheetPdfService::DISK);

        $student = Student::query()->create([
            'name' => 'Consolidated Student',
            'mobile' => '9811000091',
            'status' => StudentStatus::Enrolled,
        ]);

        $validPath = "marksheets/consolidated/{$student->id}/1-term1.pdf";
        Storage::disk(ConsolidatedMarksheetPdfService::DISK)->put('secret-backup.zip', 'zip-data');
        Storage::disk(ConsolidatedMarksheetPdfService::DISK)->put($validPath, '%PDF-1.4');

        $admin = $this->createUserWithRole(RoleName::SuperAdmin->value);
        $plainStaff = User::factory()->create(['is_active' => true]);

        // Unprivileged staff is blocked with 403
        $this->actingAs($plainStaff)
            ->get(route('admin.marksheets.consolidated.download', [
                'path' => $validPath,
            ]))
            ->assertForbidden();

        // Path traversal is rejected even for SuperAdmin
        $this->actingAs($admin)
            ->get(route('admin.marksheets.consolidated.download', [
                'path' => 'marksheets/consolidated/../../secret-backup.zip',
            ]))
            ->assertNotFound();

        // Valid authorized download succeeds with nosniff
        $this->actingAs($admin)
            ->get(route('admin.marksheets.consolidated.download', [
                'path' => $validPath,
            ]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_whatsapp_otp_is_burned_after_five_wrong_attempts(): void
    {
        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.otp_template_name', 'login_otp', 'meta_whatsapp');

        $capturedOtp = null;
        $meta = Mockery::mock(MetaWhatsAppService::class);
        $meta->shouldReceive('isConfigured')->andReturn(true);
        $meta->shouldReceive('defaultLanguage')->andReturn('en');
        $meta->shouldReceive('sendAuthenticationOtp')
            ->once()
            ->andReturnUsing(function (string $phone, string $otp) use (&$capturedOtp) {
                $capturedOtp = $otp;

                return ['status' => 'success', 'message_id' => 'wamid.lockout'];
            });
        $this->app->instance(MetaWhatsAppService::class, $meta);

        $service = app(WhatsAppOtpService::class);
        $result = $service->send('9811000077', WhatsAppOtpService::PURPOSE_STAFF, 'Admin');
        $this->assertTrue($result['success']);
        $this->assertNotNull($capturedOtp);

        $wrong = $capturedOtp === '0000' ? '1111' : '0000';

        for ($i = 0; $i < WhatsAppOtpService::MAX_VERIFY_ATTEMPTS; $i++) {
            $this->assertFalse($service->verify('9811000077', WhatsAppOtpService::PURPOSE_STAFF, $wrong));
        }

        // After 5 wrong guesses, even the real OTP must be rejected (burned)
        $this->assertFalse($service->verify('9811000077', WhatsAppOtpService::PURPOSE_STAFF, (string) $capturedOtp));
    }

    public function test_document_download_requires_student_or_admission_permission(): void
    {
        Storage::fake(DocumentService::DISK);
        Storage::disk(DocumentService::DISK)->put('documents/test-aadhaar.pdf', '%PDF-1.4');

        $student = Student::query()->create([
            'name' => 'Aarav',
            'mobile' => '9811000088',
            'status' => StudentStatus::Enrolled,
        ]);

        $document = Document::query()->create([
            'documentable_type' => Student::class,
            'documentable_id' => $student->id,
            'type' => 'aadhaar',
            'file_path' => 'documents/test-aadhaar.pdf',
            'original_filename' => 'aadhaar.pdf',
        ]);

        $noPermUser = User::factory()->create(['is_active' => true]);

        $this->actingAs($noPermUser)
            ->get(route('admin.documents.download', $document))
            ->assertForbidden();

        $admin = $this->createUserWithRole(RoleName::SuperAdmin->value);

        $this->actingAs($admin)
            ->get(route('admin.documents.download', $document))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_whatsapp_media_enforces_permission_and_prevents_inline_svg_xss(): void
    {
        Storage::fake(MetaWhatsAppMediaService::DISK);
        Storage::disk(MetaWhatsAppMediaService::DISK)->put('whatsapp/evil.svg', '<svg onload="alert(1)"></svg>');
        Storage::disk(MetaWhatsAppMediaService::DISK)->put('whatsapp/photo.jpg', 'jpg-bytes');

        $svgMessage = MetaWhatsAppMessage::query()->create([
            'phone' => '919811000055',
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'message_type' => 'document',
            'media_path' => 'whatsapp/evil.svg',
            'media_filename' => 'evil.svg',
            'media_mime_type' => 'image/svg+xml',
        ]);

        $jpgMessage = MetaWhatsAppMessage::query()->create([
            'phone' => '919811000055',
            'direction' => MetaWhatsAppMessageDirection::Inbound,
            'status' => MetaWhatsAppMessageStatus::Received,
            'message_type' => 'image',
            'media_path' => 'whatsapp/photo.jpg',
            'media_filename' => 'photo.jpg',
            'media_mime_type' => 'image/jpeg',
        ]);

        $noWaStaff = User::factory()->create(['is_active' => true]);

        $this->actingAs($noWaStaff)
            ->get(route('admin.whatsapp-messages.media', $jpgMessage))
            ->assertForbidden();

        Permission::findOrCreate(CrmPermission::WhatsappInbox->value, 'web');
        $waStaff = User::factory()->create(['is_active' => true]);
        $waStaff->givePermissionTo(CrmPermission::WhatsappInbox->value);

        // SVG must NEVER be served inline or with image/svg+xml
        $svgResponse = $this->actingAs($waStaff)
            ->get(route('admin.whatsapp-messages.media', $svgMessage));

        $svgResponse
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringContainsString('attachment', (string) $svgResponse->headers->get('Content-Disposition'));

        // Safe JPEG renders inline with nosniff + sandbox CSP
        $jpgResponse = $this->actingAs($waStaff)
            ->get(route('admin.whatsapp-messages.media', $jpgMessage));

        $jpgResponse
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    public function test_security_headers_are_attached_to_responses(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy');
    }

    public function test_student_portal_login_regenerates_session_id(): void
    {
        Setting::setValue(
            'portal.shared_password_hash',
            app(StudentAuthService::class)->hashPortalPassword('Motion@2026'),
            'portal',
        );

        Student::query()->create([
            'name' => 'Portal Fixation Test',
            'father_name' => 'Parent',
            'date_of_birth' => '2000-05-15',
            'gender' => Gender::Male,
            'mobile' => '9811000044',
            'status' => StudentStatus::Enrolled,
        ]);

        $this->get(route('portal.login'))->assertOk();
        $beforeId = session()->getId();

        $this->post(route('portal.login.submit'), [
            'mobile' => '9811000044',
            'password' => 'Motion@2026',
        ])->assertRedirect(route('portal.dashboard'));

        $this->assertNotSame($beforeId, session()->getId());
    }

    public function test_web_push_blocks_ssrf_endpoints_and_requires_auth_for_unsubscribe(): void
    {
        config([
            'webpush.enabled' => true,
            'webpush.vapid.public_key' => 'BPublicTestKeyxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
            'webpush.vapid.private_key' => 'PrivateTestKeyxxxxxxxxxxxxxxxxxxxxxxx',
        ]);

        $userA = User::factory()->create(['is_active' => true]);
        $userB = User::factory()->create(['is_active' => true]);

        // Localhost / IP SSRF endpoints must be rejected
        $this->actingAs($userA)
            ->postJson(route('pwa.push.subscribe'), [
                'endpoint' => 'http://127.0.0.1:8080/internal',
            ])
            ->assertUnprocessable();

        $this->actingAs($userA)
            ->postJson(route('pwa.push.subscribe'), [
                'endpoint' => 'https://169.254.169.254/latest/meta-data/',
            ])
            ->assertUnprocessable();

        // Save valid FCM endpoint for User A
        $fcmEndpoint = 'https://fcm.googleapis.com/fcm/send/valid-token-a';
        $this->actingAs($userA)
            ->postJson(route('pwa.push.subscribe'), [
                'endpoint' => $fcmEndpoint,
            ])
            ->assertOk();

        // Unauthenticated unsubscribe must be 401
        $this->app['auth']->logout();
        $this->postJson(route('pwa.push.unsubscribe'), [
            'endpoint' => $fcmEndpoint,
        ])->assertUnauthorized();

        // User B cannot delete User A's subscription
        $this->actingAs($userB)
            ->postJson(route('pwa.push.unsubscribe'), [
                'endpoint' => $fcmEndpoint,
            ])
            ->assertOk();

        $this->assertDatabaseHas('push_subscriptions', [
            'user_id' => $userA->id,
            'endpoint' => $fcmEndpoint,
        ]);

        // User A can delete their own subscription
        $this->actingAs($userA)
            ->postJson(route('pwa.push.unsubscribe'), [
                'endpoint' => $fcmEndpoint,
            ])
            ->assertOk();

        $this->assertDatabaseMissing('push_subscriptions', [
            'endpoint' => $fcmEndpoint,
        ]);
    }

    public function test_csv_exporter_neutralizes_formulas_while_preserving_negative_numbers(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://evil.test\",\"Click\")", ReportCsvExporter::sanitizeCell('=HYPERLINK("http://evil.test","Click")'));
        $this->assertSame("'+1+1", ReportCsvExporter::sanitizeCell('+1+1'));
        $this->assertSame("'@SUM(A1:A2)", ReportCsvExporter::sanitizeCell('@SUM(A1:A2)'));
        $this->assertSame("'-CMD|' /C calc'!A0", ReportCsvExporter::sanitizeCell("-CMD|' /C calc'!A0"));
        $this->assertSame('-11', ReportCsvExporter::sanitizeCell('-11'));
        $this->assertSame('-500.25', ReportCsvExporter::sanitizeCell('-500.25'));
        $this->assertSame('Govind Mittal', ReportCsvExporter::sanitizeCell('Govind Mittal'));
    }

    protected function createUserWithRole(string $role): User
    {
        Role::query()->firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }
}

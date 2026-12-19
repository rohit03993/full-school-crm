<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\GoogleDriveBackupService;
use App\Services\StorageCleanupService;
use App\Support\MetaWhatsAppWebhookTrace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhaseFiveCrashProofingTest extends TestCase
{
    use RefreshDatabase;

    public function test_whatsapp_inbound_trace_rotates_when_oversized(): void
    {
        $tmpDir = storage_path('framework/testing/wa-trace-'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $logPath = $tmpDir.'/whatsapp-inbound.log';

        try {
            File::put($logPath, str_repeat('a', 2048));
            MetaWhatsAppWebhookTrace::rotateIfOversized($logPath, 1024);

            $this->assertFileDoesNotExist($logPath);
            $this->assertFileExists($logPath.'.1');

            File::put($logPath, str_repeat('b', 2048));
            MetaWhatsAppWebhookTrace::rotateIfOversized($logPath, 1024);

            $this->assertFileExists($logPath.'.1');
            $this->assertFileExists($logPath.'.2');
            $this->assertSame(str_repeat('b', 2048), File::get($logPath.'.1'));
            $this->assertSame(str_repeat('a', 2048), File::get($logPath.'.2'));
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_google_drive_uses_resumable_chunk_upload_for_files_above_5mb(): void
    {
        config(['crm-backup.gdrive_test_access_token' => 'ya29.test-token']);

        Setting::setValue('backup.gdrive.enabled', '1', 'backup');
        Setting::setValue('backup.gdrive.folder_id', 'folder-resumable', 'backup');
        Setting::setValue('backup.gdrive.oauth_refresh_token', Crypt::encryptString('refresh-token'), 'backup');
        Setting::setValue('backup.gdrive.oauth_email', 'owner@gmail.com', 'backup');
        Setting::flushValueCache();

        $tmpZip = storage_path('framework/testing/large-backup-'.uniqid().'.zip');
        File::ensureDirectoryExists(dirname($tmpZip));

        // Create a 6 MB test file (> 5 MB MULTIPART_MAX_BYTES)
        $handle = fopen($tmpZip, 'wb');
        fwrite($handle, str_repeat('Z', 6 * 1024 * 1024));
        fclose($handle);

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=sess-123' => Http::response([
                'id' => 'drive-large-1',
                'name' => 'large.zip',
                'webViewLink' => 'https://drive.google.com/file/d/drive-large-1/view',
            ], 200),
            'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable*' => Http::response('', 200, [
                'Location' => 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=sess-123',
            ]),
            'https://www.googleapis.com/drive/v3/files*' => Http::response([
                'files' => [],
            ], 200),
        ]);

        try {
            $result = app(GoogleDriveBackupService::class)->uploadBackup($tmpZip, 'large.zip');
            $this->assertSame('drive-large-1', $result['file_id']);

            Http::assertSent(fn ($req) => $req->method() === 'POST' && str_contains($req->url(), 'uploadType=resumable'));
            Http::assertSent(fn ($req) => $req->method() === 'PUT' && $req->hasHeader('Content-Range'));
        } finally {
            @unlink($tmpZip);
        }
    }

    public function test_storage_cleanup_prunes_stale_restore_upload_parts_only(): void
    {
        $dir = storage_path('app/private/.restore-upload');
        File::ensureDirectoryExists($dir);

        $staleFile = $dir.'/stale-test-'.uniqid().'.part';
        $freshFile = $dir.'/fresh-test-'.uniqid().'.part';

        File::put($staleFile, 'old-bytes');
        File::put($freshFile, 'new-bytes');
        touch($staleFile, now()->subHours(48)->getTimestamp());
        touch($freshFile, now()->subMinutes(10)->getTimestamp());

        try {
            $deleted = app(StorageCleanupService::class)->pruneStaleRestoreUploads(24);
            $this->assertGreaterThanOrEqual(1, $deleted);
            $this->assertFileDoesNotExist($staleFile);
            $this->assertFileExists($freshFile);
        } finally {
            @unlink($staleFile);
            @unlink($freshFile);
        }
    }

    public function test_run_whatsapp_campaign_does_not_eager_load_all_recipients_and_mysqldump_uses_result_file(): void
    {
        $campaignCmd = file_get_contents(app_path('Console/Commands/RunWhatsAppCampaign.php'));
        $backupSvc = file_get_contents(app_path('Services/CrmBackupService.php'));

        $this->assertIsString($campaignCmd);
        $this->assertIsString($backupSvc);
        $this->assertStringNotContainsString("'recipients.student.enquiries.course'", $campaignCmd);
        $this->assertStringContainsString("'--result-file='.\$sqlPath", $backupSvc);
    }
}

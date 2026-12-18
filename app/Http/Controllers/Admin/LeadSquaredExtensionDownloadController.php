<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Http\Controllers\Controller;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use Illuminate\Support\Facades\Auth;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class LeadSquaredExtensionDownloadController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        abort_unless(FeatureGate::enabled(LicenseFeature::Enquiries), 403);
        abort_unless(CrmAccess::can(Auth::user(), CrmPermission::LeadsImport), 403);

        $sourceDir = base_path('chrome-extensions/leadsquared-sync');
        abort_unless(is_dir($sourceDir), 404, 'Chrome extension files not found.');
        abort_unless(class_exists(ZipArchive::class), 500, 'PHP Zip extension is required to download the bundle.');

        $tmpZip = tempnam(sys_get_temp_dir(), 'lsq_ext_');
        abort_if($tmpZip === false, 500);

        $zipPath = $tmpZip.'.zip';
        @unlink($tmpZip);

        $zip = new ZipArchive;
        abort_unless($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true, 500);

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $absolutePath = $file->getPathname();
            $relativePath = 'leadsquared-crm-sync/'.str_replace('\\', '/', substr($absolutePath, strlen($sourceDir) + 1));
            $zip->addFile($absolutePath, $relativePath);
        }

        $zip->close();

        return response()
            ->download($zipPath, 'leadsquared-crm-sync-chrome-extension.zip')
            ->deleteFileAfterSend(true);
    }
}

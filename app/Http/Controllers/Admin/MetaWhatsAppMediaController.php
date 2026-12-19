<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Http\Controllers\Controller;
use App\Models\MetaWhatsAppMessage;
use App\Services\MetaWhatsAppMediaService;
use App\Support\CrmAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MetaWhatsAppMediaController extends Controller
{
    /**
     * Strict allowlist of MIME types safe to render inline on the CRM origin.
     * Scriptable types (image/svg+xml, text/html, application/javascript, etc.)
     * are NEVER served inline and are forced to download as application/octet-stream.
     *
     * @var list<string>
     */
    protected const SAFE_INLINE_MIMES = [
        'image/jpeg',
        'image/jpg',
        'image/png',
        'image/webp',
        'image/gif',
        'application/pdf',
        'audio/mpeg',
        'audio/mp3',
        'audio/ogg',
        'audio/mp4',
        'audio/aac',
        'audio/amr',
        'audio/webm',
        'audio/wav',
        'video/mp4',
        'video/webm',
        'video/3gpp',
    ];

    public function show(MetaWhatsAppMessage $message): StreamedResponse
    {
        $user = Auth::user();

        abort_unless($user !== null, 403);
        abort_unless(
            CrmAccess::canAny(
                $user,
                CrmPermission::WhatsappInbox,
                CrmPermission::WhatsappOps,
                CrmPermission::WhatsappCampaigns,
                CrmPermission::WhatsappFeeNotices,
                CrmPermission::MetaWhatsappSettings,
            ),
            403,
        );
        abort_unless(filled($message->media_path), 404);
        abort_unless(Storage::disk(MetaWhatsAppMediaService::DISK)->exists((string) $message->media_path), 404);

        $filename = basename((string) ($message->media_filename ?: (string) $message->media_path));
        $rawMime = strtolower(trim(explode(';', (string) ($message->media_mime_type ?: ''))[0]));

        if (in_array($rawMime, self::SAFE_INLINE_MIMES, true)) {
            return Storage::disk(MetaWhatsAppMediaService::DISK)->response(
                (string) $message->media_path,
                $filename,
                [
                    'Content-Type' => $rawMime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Security-Policy' => "default-src 'none'; sandbox",
                ],
            );
        }

        return Storage::disk(MetaWhatsAppMediaService::DISK)->download(
            (string) $message->media_path,
            $filename,
            [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}

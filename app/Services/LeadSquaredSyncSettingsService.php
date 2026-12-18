<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Carbon;

class LeadSquaredSyncSettingsService
{
    public const GROUP = 'leadsquared';

    public const KEY_ENABLED = 'leadsquared.enabled';

    public const KEY_API_KEY_HASH = 'leadsquared.api_key_hash';

    public const KEY_API_KEY_PREVIEW = 'leadsquared.api_key_preview';

    public const KEY_API_KEY_ROTATED_AT = 'leadsquared.api_key_rotated_at';

    public const KEY_LAST_SYNC_AT = 'leadsquared.last_sync_at';

    public function isEnabled(): bool
    {
        return (string) Setting::getValue(self::KEY_ENABLED, '0') === '1';
    }

    public function setEnabled(bool $enabled): void
    {
        Setting::setValue(self::KEY_ENABLED, $enabled ? '1' : '0', self::GROUP);
    }

    public function hasKey(): bool
    {
        return filled(Setting::getValue(self::KEY_API_KEY_HASH));
    }

    public function keyPreview(): ?string
    {
        $preview = Setting::getValue(self::KEY_API_KEY_PREVIEW);

        return is_string($preview) && trim($preview) !== '' ? $preview : null;
    }

    public function keyRotatedAt(): ?Carbon
    {
        $raw = Setting::getValue(self::KEY_API_KEY_ROTATED_AT);

        return is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;
    }

    public function lastSyncAt(): ?Carbon
    {
        $raw = Setting::getValue(self::KEY_LAST_SYNC_AT);

        return is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;
    }

    public function markSyncedNow(): void
    {
        Setting::setValue(self::KEY_LAST_SYNC_AT, now()->toIso8601String(), self::GROUP);
    }

    public function rotateKey(): string
    {
        $plain = 'lsq_'.bin2hex(random_bytes(20));
        $preview = substr($plain, 0, 8).'••••'.substr($plain, -4);

        Setting::setValue(self::KEY_API_KEY_HASH, hash('sha256', $plain), self::GROUP);
        Setting::setValue(self::KEY_API_KEY_PREVIEW, $preview, self::GROUP);
        Setting::setValue(self::KEY_API_KEY_ROTATED_AT, now()->toIso8601String(), self::GROUP);
        Setting::setValue(self::KEY_ENABLED, '1', self::GROUP);

        return $plain;
    }

    public function matchesKey(?string $plain): bool
    {
        if (! is_string($plain)) {
            return false;
        }

        $plain = trim($plain);

        if ($plain === '') {
            return false;
        }

        $storedHash = Setting::getValue(self::KEY_API_KEY_HASH);

        if (! is_string($storedHash) || $storedHash === '') {
            return false;
        }

        return hash_equals($storedHash, hash('sha256', $plain));
    }
}

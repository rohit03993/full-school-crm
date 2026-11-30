<?php

namespace App\Services;

use App\Models\User;
use App\Models\WebsiteForm;
use App\Models\WebsiteFormKey;
use Illuminate\Support\Str;

class WebsiteFormKeyService
{
    public function issue(WebsiteForm $form, ?User $staff = null): string
    {
        $form->keys()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $plain = 'form.'.Str::uuid().'.'.Str::random(40);

        $form->keys()->create([
            'key_hash' => hash('sha256', $plain),
            'key_prefix' => substr($plain, 0, 14),
            'created_by' => $staff?->id,
        ]);

        return $plain;
    }

    public function match(WebsiteForm $form, ?string $plain): ?WebsiteFormKey
    {
        $plain = trim((string) $plain);

        if ($plain === '') {
            return null;
        }

        $hash = hash('sha256', $plain);

        $key = $form->keys()
            ->whereNull('revoked_at')
            ->where('key_hash', $hash)
            ->first();

        if ($key === null) {
            return null;
        }

        $key->forceFill(['last_used_at' => now()])->save();

        return $key;
    }
}

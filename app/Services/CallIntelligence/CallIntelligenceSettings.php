<?php

namespace App\Services\CallIntelligence;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CallIntelligenceSettings
{
    public const GROUP = 'call_intelligence';

    /** @var list<string> */
    protected const ENCRYPTED_KEYS = ['school_secret', 'callback_secret'];

    public function apply(): void
    {
        if (! $this->tableReady()) {
            return;
        }

        $map = [
            'api_url' => 'call_intelligence.api_url',
            'school_code' => 'call_intelligence.school_code',
            'school_secret' => 'call_intelligence.school_secret',
            'callback_secret' => 'call_intelligence.callback_secret',
        ];

        foreach ($map as $configKey => $settingKey) {
            $value = Setting::getValue($settingKey);

            if (filled($value)) {
                $resolved = in_array($configKey, self::ENCRYPTED_KEYS, true)
                    ? $this->decryptOrPlain((string) $value)
                    : $value;
                config(["call_intelligence.{$configKey}" => $resolved]);
            }
        }

        $enabled = Setting::getValue('call_intelligence.enabled');

        if ($enabled !== null && $enabled !== '') {
            config(['call_intelligence.enabled' => filter_var($enabled, FILTER_VALIDATE_BOOLEAN)]);
        }
    }

    public function enabled(): bool
    {
        $this->apply();

        return (bool) config('call_intelligence.enabled')
            && filled(config('call_intelligence.api_url'))
            && filled(config('call_intelligence.school_code'))
            && filled(config('call_intelligence.school_secret'))
            && filled(config('call_intelligence.callback_secret'));
    }

    public function value(string $key, mixed $default = null): mixed
    {
        $this->apply();

        return config('call_intelligence.'.$key, $default);
    }

    protected function decryptOrPlain(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return $value;
        }
    }

    private function tableReady(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (Throwable) {
            return false;
        }
    }
}

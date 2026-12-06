<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhatsAppAdsFacebookLoginService
{
    public const SESSION_KEY = 'whatsapp_ads_oauth';

    /**
     * Only the permissions needed to read the ad account and the Facebook Page.
     *
     * @var list<string>
     */
    public const SCOPES = [
        'ads_management',
        'ads_read',
        'business_management',
        'pages_show_list',
        'pages_read_engagement',
        'pages_manage_ads',
    ];

    public function __construct(
        protected MetaWhatsAppService $meta,
    ) {}

    public function canStart(): bool
    {
        return filled($this->meta->storedAppId()) && filled($this->meta->appSecret());
    }

    public function redirectUri(): string
    {
        return route('admin.whatsapp-ads.facebook.callback');
    }

    public function hasLogin(): bool
    {
        return $this->token() !== null;
    }

    public function accountName(): string
    {
        return trim((string) Setting::getValue('meta_whatsapp.ads_facebook_name', ''));
    }

    public function token(): ?string
    {
        $stored = Setting::getValue('meta_whatsapp.ads_access_token');

        if (! filled($stored)) {
            return null;
        }

        try {
            $token = trim(Crypt::decryptString((string) $stored));
        } catch (\Throwable) {
            return null;
        }

        if ($token === '' || strlen($token) < 20) {
            return null;
        }

        $expires = (int) Setting::getValue('meta_whatsapp.ads_token_expires_at', 0);

        if ($expires > 0 && $expires <= time()) {
            return null;
        }

        return $token;
    }

    public function authorizationUrl(int $userId): string
    {
        $appId = trim((string) $this->meta->storedAppId());

        if ($appId === '' || ! filled($this->meta->appSecret())) {
            throw new RuntimeException('Save the Meta App ID and App secret in WhatsApp setup first.');
        }

        $verifier = $this->base64Url(random_bytes(32));
        $challenge = $this->base64Url(hash('sha256', $verifier, true));
        $state = bin2hex(random_bytes(32));

        session([
            self::SESSION_KEY => [
                'state' => $state,
                'verifier' => $verifier,
                'user_id' => $userId,
                'expires_at' => now()->addMinutes(10)->getTimestamp(),
            ],
        ]);

        $version = trim((string) config('meta_whatsapp.graph_version', 'v20.0'), '/');
        $query = [
            'client_id' => $appId,
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];

        $configId = $this->loginConfigId();

        if ($configId !== '') {
            $query['config_id'] = $configId;
            $query['override_default_response_type'] = 'true';
        } else {
            $query['scope'] = implode(',', self::SCOPES);
        }

        return 'https://www.facebook.com/'.$version.'/dialog/oauth?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function loginConfigId(): string
    {
        return preg_replace('/\D+/', '', (string) Setting::getValue('meta_whatsapp.ads_login_config_id', '')) ?? '';
    }

    public function handleCallback(string $code, string $state, int $userId): string
    {
        $pending = session(self::SESSION_KEY);
        session()->forget(self::SESSION_KEY);

        if (! is_array($pending)) {
            throw new RuntimeException('Facebook login expired. Press Continue with Facebook again.');
        }

        $expectedState = (string) ($pending['state'] ?? '');
        $verifier = (string) ($pending['verifier'] ?? '');
        $expectedUser = (int) ($pending['user_id'] ?? 0);
        $expiresAt = (int) ($pending['expires_at'] ?? 0);

        if ($expectedState === '' || $verifier === '' || ! hash_equals($expectedState, $state)) {
            throw new RuntimeException('Facebook login did not match this CRM session. Press Continue with Facebook again.');
        }

        if ($expectedUser !== $userId) {
            throw new RuntimeException('This Facebook login was started by a different staff login.');
        }

        if ($expiresAt < time()) {
            throw new RuntimeException('Facebook login expired. Press Continue with Facebook again.');
        }

        $short = $this->exchangeCode($code, $verifier);

        try {
            $long = $this->longLivedToken($short);
        } catch (RuntimeException) {
            $long = $short;
        }
        $checked = $this->debugToken($long);
        $name = $this->facebookName($long);

        Setting::setValue('meta_whatsapp.ads_access_token', Crypt::encryptString($long), 'meta_whatsapp');
        Setting::setValue(
            'meta_whatsapp.ads_token_expires_at',
            (string) ($checked['expires_at'] > 0 ? $checked['expires_at'] : 0),
            'meta_whatsapp',
        );
        Setting::setValue('meta_whatsapp.ads_facebook_name', $name, 'meta_whatsapp');
        Setting::flushValueCache();

        return $name;
    }

    public function disconnect(): void
    {
        Setting::setValue('meta_whatsapp.ads_access_token', '', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ads_token_expires_at', '0', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ads_facebook_name', '', 'meta_whatsapp');
        Setting::flushValueCache();
    }

    protected function exchangeCode(string $code, string $verifier): string
    {
        $response = Http::asForm()
            ->timeout(30)
            ->acceptJson()
            ->post($this->meta->graphUrl('oauth/access_token'), [
                'client_id' => $this->meta->storedAppId(),
                'client_secret' => $this->meta->appSecret(),
                'redirect_uri' => $this->redirectUri(),
                'code' => $code,
                'code_verifier' => $verifier,
            ]);

        $token = (string) $response->json('access_token');

        if (! $response->successful() || strlen($token) < 20) {
            throw new RuntimeException($this->safeMessage($response->json(), 'Facebook did not give a key. Press Continue with Facebook again.'));
        }

        return $token;
    }

    protected function longLivedToken(string $shortToken): string
    {
        $response = Http::asForm()
            ->timeout(30)
            ->acceptJson()
            ->post($this->meta->graphUrl('oauth/access_token'), [
                'grant_type' => 'fb_exchange_token',
                'client_id' => $this->meta->storedAppId(),
                'client_secret' => $this->meta->appSecret(),
                'fb_exchange_token' => $shortToken,
            ]);

        $token = (string) $response->json('access_token');

        if (! $response->successful() || strlen($token) < 20) {
            throw new RuntimeException($this->safeMessage($response->json(), 'Facebook did not give a lasting key. Press Continue with Facebook again.'));
        }

        return $token;
    }

    /**
     * @return array{expires_at: int}
     */
    protected function debugToken(string $token): array
    {
        $appId = (string) $this->meta->storedAppId();
        $secret = (string) $this->meta->appSecret();

        $response = Http::timeout(30)
            ->acceptJson()
            ->get($this->meta->graphUrl('debug_token'), [
                'input_token' => $token,
                'access_token' => $appId.'|'.$secret,
            ]);

        $data = $response->json('data');

        if (! $response->successful() || ! is_array($data) || ($data['is_valid'] ?? false) !== true) {
            throw new RuntimeException('Facebook did not confirm this login. Press Continue with Facebook again.');
        }

        $scopes = array_map('strval', is_array($data['scopes'] ?? null) ? $data['scopes'] : []);
        $missing = array_values(array_diff(self::SCOPES, $scopes));

        if ($missing !== []) {
            throw new RuntimeException('Tick every permission Facebook shows, then press Continue with Facebook again.');
        }

        return [
            'expires_at' => (int) ($data['expires_at'] ?? 0),
        ];
    }

    protected function facebookName(string $token): string
    {
        $response = Http::withToken($token)
            ->timeout(20)
            ->acceptJson()
            ->get($this->meta->graphUrl('me'), ['fields' => 'name']);

        $name = trim((string) $response->json('name'));

        if (! $response->successful() || $name === '') {
            throw new RuntimeException('Facebook did not confirm the account name. Press Continue with Facebook again.');
        }

        return mb_substr($name, 0, 120);
    }

    protected function safeMessage(mixed $json, string $fallback): string
    {
        $message = is_array($json) ? trim((string) (data_get($json, 'error.message') ?: '')) : '';

        if ($message === '' || preg_match('/EAA|access_token|client_secret|code_verifier/i', $message)) {
            return $fallback;
        }

        return mb_substr($message, 0, 180);
    }

    protected function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}

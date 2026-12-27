<?php

namespace App\Services;

use App\Models\MetaWhatsAppMessage;
use App\Models\Setting;
use App\Models\MetaWhatsAppTemplate;
use App\Enums\MetaWhatsAppMessageStatus;
use App\Support\CrmNavigation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaWhatsAppService
{
    public function __construct(
        protected MetaWhatsAppMessageLogger $logger,
    ) {}

    /**
     * @param  list<string>  $bodyParams
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendTemplate(
        string $phone,
        string $templateName,
        array $bodyParams = [],
        string $languageCode = 'en',
        int $expectedParamCount = 0,
        array $logContext = [],
        ?array $headerMedia = null,
    ): array {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        if (blank($templateName)) {
            return ['status' => 'failed', 'error' => 'Template name is required.'];
        }

        $bodyParams = self::normalizeBodyParams($bodyParams, $expectedParamCount);
        $parameterNames = $this->resolveNamedBodyParameterNames($templateName, $languageCode);
        $components = $this->buildBodyComponents($bodyParams, $parameterNames);
        $headerComponent = $this->buildHeaderMediaComponent($headerMedia);

        if ($headerMedia !== null && $headerComponent === null) {
            return ['status' => 'failed', 'error' => 'The photo or video for this template is missing.'];
        }

        if ($headerComponent !== null) {
            array_unshift($components, $headerComponent);
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $languageCode],
            ],
        ];

        if ($components !== []) {
            $payload['template']['components'] = $components;
        }

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        Log::info('Meta WhatsApp template request', [
            'url' => $url,
            'template' => $templateName,
            'destination' => $destination,
            'param_count' => count($bodyParams),
        ]);

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            Log::info('Meta WhatsApp template response', [
                'http_status' => $response->status(),
                'body' => $data,
            ]);

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                $this->logger->recordOutbound(
                    $phone,
                    is_string($messageId) ? $messageId : null,
                    $templateName,
                    $languageCode,
                    $bodyParams,
                    MetaWhatsAppMessageStatus::Sent,
                    null,
                    is_array($data) ? $data : null,
                    $logContext['student_id'] ?? null,
                    null,
                    $this->outboundLogContext($logContext, $headerMedia),
                );

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            $error = $this->parseApiError($data, $response->body());

            $this->logger->recordOutbound(
                $phone,
                null,
                $templateName,
                $languageCode,
                $bodyParams,
                MetaWhatsAppMessageStatus::Failed,
                $error,
                is_array($data) ? $data : null,
                $logContext['student_id'] ?? null,
                null,
                $this->outboundLogContext($logContext, $headerMedia),
            );

            return [
                'status' => 'failed',
                'error' => $error,
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp exception', ['error' => $e->getMessage()]);

            $this->logger->recordOutbound(
                $phone,
                null,
                $templateName,
                $languageCode,
                $bodyParams,
                MetaWhatsAppMessageStatus::Failed,
                $e->getMessage(),
                null,
                $logContext['student_id'] ?? null,
                null,
                $this->outboundLogContext($logContext, $headerMedia),
            );

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * @param  list<string>  $bodyParams
     * @param  list<string>  $parameterNames  Named Meta variables (e.g. student_name). Empty = positional {{1}} {{2}}.
     * @return list<array<string, mixed>>
     */
    public function buildBodyComponents(array $bodyParams, array $parameterNames = []): array
    {
        if ($bodyParams === []) {
            return [];
        }

        $parameters = [];

        foreach (array_values($bodyParams) as $index => $value) {
            $entry = [
                'type' => 'text',
                // Meta #132018: no newlines/tabs; no more than 4 consecutive spaces.
                'text' => self::sanitizeTemplateParamText((string) $value),
            ];

            $name = trim((string) ($parameterNames[$index] ?? ''));

            if ($name !== '' && ! preg_match('/^\d+$/', $name)) {
                $entry['parameter_name'] = $name;
            }

            $parameters[] = $entry;
        }

        return [
            [
                'type' => 'body',
                'parameters' => $parameters,
            ],
        ];
    }

    /**
     * @param  array{type?: string, id?: string}|null  $headerMedia
     * @return array<string, mixed>|null
     */
    public function buildHeaderMediaComponent(?array $headerMedia): ?array
    {
        if ($headerMedia === null) {
            return null;
        }

        $type = strtolower(trim((string) ($headerMedia['type'] ?? '')));
        $id = trim((string) ($headerMedia['id'] ?? ''));

        if (! in_array($type, ['image', 'video', 'document'], true) || $id === '') {
            return null;
        }

        $media = ['id' => $id];

        if ($type === 'document' && filled($headerMedia['filename'] ?? null)) {
            $media['filename'] = (string) $headerMedia['filename'];
        }

        return [
            'type' => 'header',
            'parameters' => [
                [
                    'type' => $type,
                    $type => $media,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $logContext
     * @param  array<string, mixed>|null  $headerMedia
     * @return array<string, mixed>
     */
    protected function outboundLogContext(array $logContext, ?array $headerMedia): array
    {
        if (! is_array($headerMedia) || blank($headerMedia['path'] ?? null)) {
            return $logContext;
        }

        $logContext['header_media_type'] = (string) ($headerMedia['type'] ?? 'image');
        $logContext['header_media_id'] = $headerMedia['id'] ?? null;
        $logContext['header_media_path'] = $headerMedia['path'];
        $logContext['header_media_mime'] = $headerMedia['mime'] ?? null;
        $logContext['header_media_filename'] = $headerMedia['filename'] ?? null;

        return $logContext;
    }

    /**
     * Meta template body params reject newlines/tabs and runs of 5+ spaces (#132018).
     */
    public static function sanitizeTemplateParamText(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = str_replace("\t", ' ', $value);

        // A pipe keeps a multi-line list readable once it is folded onto one line.
        $value = preg_replace('/ *\n+ */', ' | ', $value) ?? $value;
        $value = preg_replace('/ {5,}/', '    ', $value) ?? $value;

        return trim(trim($value), '| ');
    }

    /**
     * Named-parameter templates require `parameter_name` on each body value.
     * Positional templates ({{1}}, {{2}}) return [] and keep the old payload shape.
     *
     * @return list<string>
     */
    public function resolveNamedBodyParameterNames(string $templateName, string $languageCode): array
    {
        $template = MetaWhatsAppTemplate::query()
            ->where('name', $templateName)
            ->where('language', $languageCode)
            ->first();

        if ($template === null) {
            $template = MetaWhatsAppTemplate::query()
                ->where('name', $templateName)
                ->orderByDesc('synced_at')
                ->first();
        }

        $variables = data_get($template?->provider_meta, 'body_variables', []);

        if (! is_array($variables) || $variables === []) {
            return [];
        }

        $names = [];

        foreach ($variables as $variable) {
            $name = trim((string) $variable);

            if ($name === '' || preg_match('/^\d+$/', $name) === 1) {
                return [];
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * @param  list<string>  $bodyParams
     * @return list<string>
     */
    public static function normalizeBodyParams(array $bodyParams, int $expectedParamCount = 0): array
    {
        $params = array_values(array_map(
            fn (mixed $value): string => trim((string) $value),
            $bodyParams,
        ));

        if ($expectedParamCount > 0) {
            $params = array_slice($params, 0, $expectedParamCount);
            $params = array_pad($params, $expectedParamCount, '');
        }

        return array_map(
            function (string $value): string {
                $sanitized = self::sanitizeTemplateParamText($value);

                return $sanitized === '' ? '—' : $sanitized;
            },
            $params,
        );
    }

    /**
     * @return array{status: string, message: string, display_phone_number?: string, verified_name?: string}
     */
    public function validateConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'message' => 'Phone number ID and access token are required.'];
        }

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->get($this->graphUrl($this->phoneNumberId()), [
                    'fields' => 'display_phone_number,verified_name,quality_rating',
                ]);

            $data = $response->json();

            if (! $response->successful() || ! is_array($data)) {
                return [
                    'status' => 'failed',
                    'message' => $this->parseApiError($data, $response->body()),
                ];
            }

            $display = (string) ($data['display_phone_number'] ?? '');
            $verified = (string) ($data['verified_name'] ?? '');

            $message = trim('Connected to Meta.'.($display !== '' ? " Number: {$display}." : '').($verified !== '' ? " Business: {$verified}." : ''));

            return [
                'status' => 'success',
                'message' => $message !== '' ? $message : 'Connected to Meta.',
                'display_phone_number' => $display !== '' ? $display : null,
                'verified_name' => $verified !== '' ? $verified : null,
            ];
        } catch (\Throwable $e) {
            return ['status' => 'failed', 'message' => $e->getMessage()];
        }
    }

    /**
     * Quality colour, connection, and the 24-hour people limit from Meta.
     * The people count is from this CRM, not from Meta.
     *
     * @return array{
     *     ok: bool,
     *     message: string,
     *     display_phone_number: ?string,
     *     verified_name: ?string,
     *     connection_label: ?string,
     *     quality_code: ?string,
     *     quality_label: ?string,
     *     limit_code: ?string,
     *     limit_label: ?string,
     *     people_started: int,
     *     checked_at: ?string
     * }
     */
    public function accountHealth(bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return $this->emptyAccountHealth('WhatsApp is not connected yet. Open WhatsApp setup and save the phone number ID and token.');
        }

        $cacheKey = 'meta-whatsapp-account-health:'.$this->phoneNumberId();

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        $health = $this->fetchAccountHealth();

        if ($health['ok']) {
            Cache::put($cacheKey, $health, now()->addMinutes(10));
        }

        return $health;
    }

    public function forgetAccountHealth(): void
    {
        if (filled($this->phoneNumberId())) {
            Cache::forget('meta-whatsapp-account-health:'.$this->phoneNumberId());
        }
    }

    /**
     * @return array{
     *     ok: bool,
     *     message: string,
     *     display_phone_number: ?string,
     *     verified_name: ?string,
     *     connection_label: ?string,
     *     quality_code: ?string,
     *     quality_label: ?string,
     *     limit_code: ?string,
     *     limit_label: ?string,
     *     people_started: int,
     *     checked_at: ?string
     * }
     */
    protected function fetchAccountHealth(): array
    {
        $fields = 'display_phone_number,verified_name,quality_rating,status,whatsapp_business_manager_messaging_limit';
        $data = $this->phoneNumberFields($fields);

        if ($data === null) {
            $data = $this->phoneNumberFields('display_phone_number,verified_name,quality_rating,status');
        }

        if ($data === null) {
            return $this->emptyAccountHealth('Meta did not return the account status. Check the token in WhatsApp setup, then use Check again.');
        }

        $quality = strtoupper(trim((string) ($data['quality_rating'] ?? '')));
        $limit = strtoupper(trim((string) ($data['whatsapp_business_manager_messaging_limit'] ?? '')));
        $status = strtoupper(trim((string) ($data['status'] ?? '')));

        return [
            'ok' => true,
            'message' => '',
            'display_phone_number' => filled($data['display_phone_number'] ?? null) ? (string) $data['display_phone_number'] : null,
            'verified_name' => filled($data['verified_name'] ?? null) ? (string) $data['verified_name'] : null,
            'connection_label' => $this->connectionLabel($status),
            'quality_code' => $quality !== '' ? $quality : null,
            'quality_label' => $this->qualityLabel($quality),
            'limit_code' => $limit !== '' ? $limit : null,
            'limit_label' => $this->messagingLimitLabel($limit),
            'people_started' => $this->peopleStartedInLastDay(),
            'checked_at' => now()->timezone(config('app.timezone'))->format('d M Y, h:i A'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function phoneNumberFields(string $fields): ?array
    {
        try {
            $response = Http::timeout(12)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->get($this->graphUrl((string) $this->phoneNumberId()), [
                    'fields' => $fields,
                ]);

            $data = $response->json();

            if (! $response->successful() || ! is_array($data) || isset($data['error'])) {
                return null;
            }

            return $data;
        } catch (\Throwable $exception) {
            Log::warning('Meta WhatsApp account status failed: '.$exception->getMessage());

            return null;
        }
    }

    protected function peopleStartedInLastDay(): int
    {
        return (int) MetaWhatsAppMessage::query()
            ->where('direction', 'outbound')
            ->whereNotNull('template_name')
            ->where('template_name', '!=', '')
            ->where('status', '!=', MetaWhatsAppMessageStatus::Failed->value)
            ->where('created_at', '>=', now()->subDay())
            ->distinct()
            ->count('phone');
    }

    protected function qualityLabel(string $code): string
    {
        return match ($code) {
            'GREEN' => 'Good',
            'YELLOW' => 'Falling',
            'RED' => 'Poor',
            'NA', 'UNKNOWN', '' => 'Not rated yet',
            default => $code,
        };
    }

    protected function messagingLimitLabel(string $code): string
    {
        return match ($code) {
            'TIER_50' => '50 people',
            'TIER_250' => '250 people',
            'TIER_1K' => '1,000 people',
            'TIER_2K' => '2,000 people',
            'TIER_10K' => '10,000 people',
            'TIER_100K' => '100,000 people',
            'TIER_UNLIMITED' => 'Unlimited',
            '' => 'Meta did not send a limit',
            default => $code,
        };
    }

    protected function connectionLabel(string $status): string
    {
        return match ($status) {
            'CONNECTED' => 'Connected',
            'FLAGGED' => 'Flagged',
            'RESTRICTED' => 'Restricted',
            'BANNED' => 'Banned',
            'RATE_LIMITED' => 'Rate limited',
            'PENDING' => 'Pending',
            'UNVERIFIED' => 'Not verified',
            'DISCONNECTED' => 'Disconnected',
            '' => 'Unknown',
            default => ucfirst(strtolower(str_replace('_', ' ', $status))),
        };
    }

    /**
     * @return array{
     *     ok: bool,
     *     message: string,
     *     display_phone_number: ?string,
     *     verified_name: ?string,
     *     connection_label: ?string,
     *     quality_code: ?string,
     *     quality_label: ?string,
     *     limit_code: ?string,
     *     limit_label: ?string,
     *     people_started: int,
     *     checked_at: ?string
     * }
     */
    protected function emptyAccountHealth(string $message): array
    {
        return [
            'ok' => false,
            'message' => $message,
            'display_phone_number' => null,
            'verified_name' => null,
            'connection_label' => null,
            'quality_code' => null,
            'quality_label' => null,
            'limit_code' => null,
            'limit_label' => null,
            'people_started' => 0,
            'checked_at' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{status: string, data?: array<string, mixed>, error?: string}
     */
    public function createMessageTemplate(array $body): array
    {
        if (! filled($this->accessToken())) {
            return ['status' => 'failed', 'error' => 'Access token is not configured.'];
        }

        if (blank($this->wabaId())) {
            return ['status' => 'failed', 'error' => 'WhatsApp Business Account ID (WABA) is required to create templates.'];
        }

        try {
            $response = Http::timeout(60)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($this->graphUrl($this->wabaId().'/message_templates'), $body);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                return ['status' => 'success', 'data' => $data];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template create failed', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @return array{status: string, data?: array<string, mixed>, error?: string}
     */
    public function updateMessageTemplate(string $templateId, array $components): array
    {
        if (! filled($this->accessToken())) {
            return ['status' => 'failed', 'error' => 'Access token is not configured.'];
        }

        $templateId = trim($templateId);

        if ($templateId === '') {
            return ['status' => 'failed', 'error' => 'WhatsApp template id is missing.'];
        }

        try {
            $response = Http::timeout(60)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($this->graphUrl($templateId), [
                    'components' => $components,
                ]);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                return ['status' => 'success', 'data' => $data];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template update failed', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * One language only. hsm_id stops WhatsApp from deleting every language of this name.
     *
     * @return array{status: string, data?: array<string, mixed>, error?: string}
     */
    public function deleteMessageTemplate(string $name, string $templateId): array
    {
        if (! filled($this->accessToken())) {
            return ['status' => 'failed', 'error' => 'Access token is not configured.'];
        }

        if (blank($this->wabaId())) {
            return ['status' => 'failed', 'error' => 'WhatsApp Business Account ID (WABA) is required to delete templates.'];
        }

        $name = trim($name);
        $templateId = trim($templateId);

        if ($name === '' || $templateId === '') {
            return ['status' => 'failed', 'error' => 'WhatsApp template name and id are required to delete one template.'];
        }

        try {
            $response = Http::timeout(60)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->delete($this->graphUrl($this->wabaId().'/message_templates').'?'.http_build_query([
                    'name' => $name,
                    'hsm_id' => $templateId,
                ]));

            $data = $response->json();

            if ($response->successful()) {
                return ['status' => 'success', 'data' => is_array($data) ? $data : []];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template delete failed', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{status: string, id?: string, error?: string}
     */
    public function resolveMessageTemplateId(string $name, string $language, ?string $storedId = null): array
    {
        $storedId = trim((string) $storedId);

        if ($storedId !== '') {
            return ['status' => 'success', 'id' => $storedId];
        }

        $fetched = $this->fetchTemplates();

        if ($fetched['status'] !== 'success') {
            return [
                'status' => 'failed',
                'error' => (string) ($fetched['error'] ?? 'Could not read templates from WhatsApp.'),
            ];
        }

        foreach ($fetched['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $sameName = trim((string) ($item['name'] ?? '')) === trim($name);
            $sameLanguage = trim((string) ($item['language'] ?? '')) === trim($language);

            if (! $sameName || ! $sameLanguage) {
                continue;
            }

            $id = trim((string) ($item['id'] ?? ''));

            if ($id !== '') {
                return ['status' => 'success', 'id' => $id];
            }
        }

        return [
            'status' => 'missing',
            'error' => 'This template is not on WhatsApp. Click Sync from Meta, then try again.',
        ];
    }

    /**
     * @return array{status: string, items?: list<array<string, mixed>>, error?: string}
     */
    public function fetchTemplates(): array
    {
        if (! filled($this->accessToken())) {
            return ['status' => 'failed', 'error' => 'Access token is not configured.'];
        }

        if (blank($this->wabaId())) {
            return ['status' => 'failed', 'error' => 'WhatsApp Business Account ID (WABA) is required to sync templates.'];
        }

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->get($this->graphUrl($this->wabaId().'/message_templates'), [
                    'limit' => 100,
                    'fields' => 'id,name,language,status,category,previous_category,rejected_reason,components',
                ]);

            $data = $response->json();

            if (! $response->successful() || ! is_array($data)) {
                return [
                    'status' => 'failed',
                    'error' => $this->parseApiError($data, $response->body()),
                ];
            }

            $items = collect($data['data'] ?? [])
                ->filter(fn (mixed $item): bool => is_array($item))
                ->values()
                ->all();

            return ['status' => 'success', 'items' => $items];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp template fetch failed', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    public function isConfigured(): bool
    {
        return filled($this->phoneNumberId()) && filled($this->accessToken());
    }

    public function hasStoredAccessToken(): bool
    {
        return filled(Setting::getValue('meta_whatsapp.access_token'));
    }

    public function maskedAccessToken(): ?string
    {
        $token = $this->accessToken();

        if (blank($token)) {
            return null;
        }

        $token = trim((string) $token);

        if (strlen($token) <= 12) {
            return str_repeat('•', min(strlen($token), 8));
        }

        return substr($token, 0, 8).'…'.substr($token, -4);
    }

    public function phoneNumberId(): ?string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.phone_number_id');

        if (filled($fromSettings)) {
            return trim((string) $fromSettings);
        }

        $fromEnv = config('meta_whatsapp.phone_number_id');

        return filled($fromEnv) ? trim((string) $fromEnv) : null;
    }

    public function appId(): ?string
    {
        $saved = $this->storedAppId();

        if (filled($saved)) {
            return $saved;
        }

        return $this->discoverAppId();
    }

    public function storedAppId(): ?string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.app_id');

        if (filled($fromSettings)) {
            return trim((string) $fromSettings);
        }

        $fromEnv = config('meta_whatsapp.app_id');

        return filled($fromEnv) ? trim((string) $fromEnv) : null;
    }

    /**
     * The same access token that sends messages also belongs to one Meta app.
     * Meta's token check returns that app id. Save it so the next photo template does not ask again.
     */
    public function discoverAppId(): ?string
    {
        $token = $this->accessToken();

        if (blank($token)) {
            return null;
        }

        try {
            $response = Http::timeout(20)
                ->withToken((string) $token)
                ->acceptJson()
                ->get($this->graphUrl('debug_token'), [
                    'input_token' => $token,
                ]);

            $appId = trim((string) data_get($response->json(), 'data.app_id', ''));

            if (! $response->successful() || $appId === '' || ! ctype_digit($appId)) {
                return null;
            }

            Setting::setValue('meta_whatsapp.app_id', $appId, 'meta_whatsapp');

            return $appId;
        } catch (\Throwable $exception) {
            Log::warning('Meta WhatsApp app id lookup failed', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Upload the sample photo or video Meta reviews when a template is created.
     * The handle is not the file parents receive. Each send uploads its own file later.
     *
     * @return array{status: string, handle?: string, error?: string}
     */
    public function uploadTemplateSample(string $absolutePath, string $mimeType, string $fileName): array
    {
        if (! filled($this->accessToken())) {
            return ['status' => 'failed', 'error' => 'Access token is not configured.'];
        }

        $appId = $this->appId();

        if (blank($appId)) {
            return ['status' => 'failed', 'error' => 'WhatsApp is connected, but Meta did not share the App ID for this token. Open WhatsApp setup, find Meta App ID under Meta webhook, and paste it from Meta → Settings → Basic.'];
        }

        if (! is_file($absolutePath)) {
            return ['status' => 'failed', 'error' => 'The sample file could not be read. Choose it again.'];
        }

        $bytes = file_get_contents($absolutePath);

        if ($bytes === false || $bytes === '') {
            return ['status' => 'failed', 'error' => 'The sample file is empty. Choose it again.'];
        }

        $token = (string) $this->accessToken();

        try {
            $sessionResponse = Http::timeout(60)
                ->withToken($token)
                ->acceptJson()
                ->post($this->graphUrl($appId.'/uploads'), [
                    'file_name' => $fileName,
                    'file_length' => strlen($bytes),
                    'file_type' => $mimeType,
                ]);

            $sessionData = $sessionResponse->json();
            $sessionId = is_array($sessionData) ? trim((string) ($sessionData['id'] ?? '')) : '';

            if (! $sessionResponse->successful() || $sessionId === '') {
                return [
                    'status' => 'failed',
                    'error' => $this->parseApiError($sessionData, $sessionResponse->body()),
                ];
            }

            $uploadResponse = Http::timeout(120)
                ->withHeaders([
                    'Authorization' => 'OAuth '.$token,
                    'file_offset' => '0',
                ])
                ->withBody($bytes, $mimeType)
                ->post($this->graphUrl($sessionId));

            $uploadData = $uploadResponse->json();
            $handle = is_array($uploadData) ? trim((string) ($uploadData['h'] ?? '')) : '';

            if (! $uploadResponse->successful() || $handle === '') {
                return [
                    'status' => 'failed',
                    'error' => $this->parseApiError($uploadData, $uploadResponse->body()),
                ];
            }

            return ['status' => 'success', 'handle' => $handle];
        } catch (\Throwable $exception) {
            Log::error('Meta WhatsApp template sample upload failed', ['error' => $exception->getMessage()]);

            return ['status' => 'failed', 'error' => $exception->getMessage()];
        }
    }

    public function wabaId(): ?string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.waba_id');

        if (filled($fromSettings)) {
            return trim((string) $fromSettings);
        }

        $fromEnv = config('meta_whatsapp.waba_id');

        return filled($fromEnv) ? trim((string) $fromEnv) : null;
    }

    public function defaultLanguage(): string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.default_language');

        if (filled($fromSettings)) {
            return trim((string) $fromSettings);
        }

        return (string) config('meta_whatsapp.default_language', 'en');
    }

    public function verifyToken(): ?string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.verify_token');

        if (filled($fromSettings)) {
            return trim((string) $fromSettings);
        }

        $fromEnv = config('meta_whatsapp.verify_token');

        return filled($fromEnv) ? trim((string) $fromEnv) : null;
    }

    public function appSecret(): ?string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.app_secret');

        if (filled($fromSettings)) {
            return $this->decryptSecret((string) $fromSettings);
        }

        $fromEnv = config('meta_whatsapp.app_secret');

        return filled($fromEnv) ? trim((string) $fromEnv) : null;
    }

    public function webhookUrl(): string
    {
        return url('/webhooks/meta/whatsapp');
    }

    public function accessToken(): ?string
    {
        $fromSettings = Setting::getValue('meta_whatsapp.access_token');

        if (filled($fromSettings)) {
            return $this->decryptSecret((string) $fromSettings);
        }

        $fromEnv = config('meta_whatsapp.access_token');

        return filled($fromEnv) ? trim((string) $fromEnv) : null;
    }

    /**
     * Meta expects digits only with country code (no plus).
     */
    public function destinationE164(string $phone): ?string
    {
        if ($phone === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return $digits;
        }

        return null;
    }

    public function graphUrl(string $path): string
    {
        $version = trim((string) config('meta_whatsapp.graph_version', 'v20.0'), '/');
        $path = ltrim($path, '/');

        return 'https://graph.facebook.com/'.$version.'/'.$path;
    }

    protected function decryptSecret(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return $value;
        }
    }

    /**
     * @param  mixed  $data
     */
    public function parseApiError(mixed $data, string $fallbackBody): string
    {
        if (! is_array($data)) {
            return $fallbackBody !== '' ? $fallbackBody : 'Unknown Meta API error';
        }

        $error = $data['error'] ?? null;

        if (is_array($error)) {
            $message = (string) ($error['message'] ?? '');
            $code = $error['code'] ?? null;
            $subcode = $error['error_subcode'] ?? null;

            $parts = array_filter([
                $message !== '' ? $message : null,
                $code !== null ? '(code '.$code.')' : null,
                $subcode !== null ? '(subcode '.$subcode.')' : null,
            ]);

            $hint = $this->templateSubmitErrorHint($subcode, is_array($error['error_data'] ?? null) ? $error['error_data'] : []);

            if ($parts !== []) {
                $joined = implode(' ', $parts);

                return $hint !== null ? $joined.' '.$hint : $joined;
            }
        }

        if (filled($data['message'] ?? null)) {
            return (string) $data['message'];
        }

        return $fallbackBody !== '' ? $fallbackBody : 'Unknown Meta API error';
    }

    /**
     * @param  array<string, mixed>  $errorData
     */
    private function templateSubmitErrorHint(mixed $subcode, array $errorData): ?string
    {
        $details = trim((string) ($errorData['details'] ?? ''));

        return match ((int) $subcode) {
            2388293 => 'Meta rejected this because the body is too short for that many {{variables}}. Add more fixed words, or use fewer variables. (Not a sample-value problem.)',
            2388299 => 'Meta does not allow a {{variable}} at the very start or end of the body.',
            2388042 => 'Meta rejected this Utility body for OTP. Use the login_otp Authentication preset instead.',
            default => $details !== '' ? $details : null,
        };
    }

    /**
     * Send a login/authentication OTP using an approved Meta template.
     * Optionally includes a button parameter (copy-code / URL button) when enabled in settings.
     *
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendAuthenticationOtp(
        string $phone,
        string $otp,
        string $templateName,
        ?string $languageCode = null,
        ?string $contactName = null,
    ): array {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        $otp = trim($otp);
        $templateName = trim($templateName);

        if ($templateName === '') {
            return ['status' => 'failed', 'error' => 'OTP template name is not set. Save it under WhatsApp setup.'];
        }

        if (! preg_match('/^\d{4,8}$/', $otp)) {
            return ['status' => 'failed', 'error' => 'Invalid OTP format.'];
        }

        $languageCode = trim((string) ($languageCode ?: $this->defaultLanguage())) ?: 'en';
        $includeButton = filter_var(
            Setting::getValue('meta_whatsapp.otp_include_button_param', config('meta_whatsapp.otp_include_button_param', true)),
            FILTER_VALIDATE_BOOLEAN,
        );

        $components = $this->buildBodyComponents([$otp]);

        if ($includeButton) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [
                    ['type' => 'text', 'text' => $otp],
                ],
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $languageCode],
                'components' => $components,
            ],
        ];

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        Log::info('Meta WhatsApp OTP template request', [
            'url' => $url,
            'template' => $templateName,
            'destination' => $destination,
            'contact' => $contactName,
        ]);

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            Log::info('Meta WhatsApp OTP template response', [
                'http_status' => $response->status(),
                'body' => $data,
            ]);

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                $this->logger->recordOutbound(
                    $phone,
                    is_string($messageId) ? $messageId : null,
                    $templateName,
                    $languageCode,
                    [$otp],
                    MetaWhatsAppMessageStatus::Sent,
                    null,
                    $data,
                    null,
                    'OTP login code',
                    [
                        'message_source' => \App\Enums\WhatsAppMessageSource::Automation->value,
                        'send_actor' => \App\Enums\WhatsAppSendActor::System->value,
                        'contact_name' => $contactName,
                    ],
                );

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            $error = $this->parseApiError($data, $response->body());

            $this->logger->recordOutbound(
                $phone,
                null,
                $templateName,
                $languageCode,
                [$otp],
                MetaWhatsAppMessageStatus::Failed,
                $error,
                is_array($data) ? $data : null,
                null,
                'OTP login code',
                [
                    'message_source' => \App\Enums\WhatsAppMessageSource::Automation->value,
                    'send_actor' => \App\Enums\WhatsAppSendActor::System->value,
                ],
            );

            return [
                'status' => 'failed',
                'error' => $error,
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp OTP send failed', [
                'message' => $e->getMessage(),
            ]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendText(string $phone, string $text, ?string $replyToWamid = null): array
    {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        $text = trim($text);

        if ($text === '') {
            return ['status' => 'failed', 'error' => 'Message text is required.'];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => mb_substr($text, 0, 4096),
            ],
        ];

        if (filled($replyToWamid)) {
            $payload['context'] = ['message_id' => trim((string) $replyToWamid)];
        }

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp text exception', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * Up to 3 tap buttons under one message. WhatsApp allows 20 characters on each button.
     *
     * @param  list<array{id: string, title: string}>  $buttons
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendReplyButtons(string $phone, string $body, array $buttons): array
    {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        $body = trim($body);
        $replies = [];

        foreach (array_slice($buttons, 0, 3) as $button) {
            $title = trim((string) ($button['title'] ?? ''));
            $id = trim((string) ($button['id'] ?? ''));

            if ($title === '' || $id === '') {
                continue;
            }

            $replies[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => mb_substr($id, 0, 256),
                    'title' => mb_substr($title, 0, 20),
                ],
            ];
        }

        if ($body === '' || $replies === []) {
            return ['status' => 'failed', 'error' => 'A button message needs text and at least one button.'];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => mb_substr($body, 0, 1024)],
                'action' => ['buttons' => $replies],
            ],
        ];

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp button exception', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * Up to 10 selectable rows in a scrollable WhatsApp interactive list.
     *
     * @param  list<array{id: string, title: string, description?: string}>  $rows
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendInteractiveList(string $phone, string $body, string $buttonLabel, array $rows): array
    {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        $body = trim($body);
        $listRows = [];

        foreach (array_slice($rows, 0, 10) as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $id = trim((string) ($row['id'] ?? ''));

            if ($title === '' || $id === '') {
                continue;
            }

            $item = [
                'id' => mb_substr($id, 0, 200),
                'title' => mb_substr($title, 0, 24),
            ];

            if (filled($row['description'] ?? null)) {
                $item['description'] = mb_substr(trim((string) $row['description']), 0, 72);
            }

            $listRows[] = $item;
        }

        if ($body === '' || $listRows === []) {
            return ['status' => 'failed', 'error' => 'A list message needs text and at least one option.'];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => 'interactive',
            'interactive' => [
                'type' => 'list',
                'body' => ['text' => mb_substr($body, 0, 1024)],
                'action' => [
                    'button' => mb_substr(trim($buttonLabel) !== '' ? trim($buttonLabel) : 'Choose option', 0, 20),
                    'sections' => [[
                        'title' => 'Options',
                        'rows' => $listRows,
                    ]],
                ],
            ],
        ];

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp interactive list exception', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * Send a Google Maps location pin inside an open 24-hour WhatsApp chat.
     *
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendLocation(string $phone, float $latitude, float $longitude, ?string $name = null, ?string $address = null): array
    {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        $location = [
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];

        if (filled($name)) {
            $location['name'] = mb_substr(trim((string) $name), 0, 120);
        }

        if (filled($address)) {
            $location['address'] = mb_substr(trim((string) $address), 0, 255);
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => 'location',
            'location' => $location,
        ];

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        try {
            $response = Http::timeout(30)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp location exception', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array{status: string, response?: mixed, error?: string, message_id?: string}
     */
    public function sendMedia(
        string $phone,
        string $messageType,
        string $mediaId,
        ?string $caption = null,
        ?string $filename = null,
        ?string $replyToWamid = null,
    ): array {
        if (! $this->isConfigured()) {
            return ['status' => 'failed', 'error' => 'WhatsApp is not configured. Open '.CrmNavigation::whatsAppMenu('Connection & Setup').' and save credentials.'];
        }

        $destination = $this->destinationE164($phone);

        if (! $destination) {
            return ['status' => 'failed', 'error' => 'Invalid Indian mobile number.'];
        }

        $messageType = match ($messageType) {
            'image', 'video', 'audio', 'document' => $messageType,
            default => 'document',
        };

        $mediaPayload = ['id' => $mediaId];

        if ($caption !== null && $caption !== '' && in_array($messageType, ['image', 'video', 'document'], true)) {
            $mediaPayload['caption'] = mb_substr($caption, 0, 1024);
        }

        if ($filename !== null && $filename !== '' && $messageType === 'document') {
            $mediaPayload['filename'] = mb_substr($filename, 0, 240);
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $destination,
            'type' => $messageType,
            $messageType => $mediaPayload,
        ];

        if (filled($replyToWamid)) {
            $payload['context'] = ['message_id' => trim((string) $replyToWamid)];
        }

        $url = $this->graphUrl($this->phoneNumberId().'/messages');

        try {
            $response = Http::timeout(60)
                ->withToken((string) $this->accessToken())
                ->acceptJson()
                ->post($url, $payload);

            $data = $response->json();

            if ($response->successful() && is_array($data)) {
                $messageId = data_get($data, 'messages.0.id');

                return [
                    'status' => 'success',
                    'response' => $data,
                    'message_id' => is_string($messageId) ? $messageId : null,
                ];
            }

            return [
                'status' => 'failed',
                'error' => $this->parseApiError($data, $response->body()),
                'response' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Meta WhatsApp media send exception', ['error' => $e->getMessage()]);

            return ['status' => 'failed', 'error' => $e->getMessage()];
        }
    }
}

<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\WhatsAppClickAd;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class WhatsAppClickAdService
{
    public function __construct(
        protected MetaWhatsAppService $meta,
    ) {}

    public function adAccountId(): string
    {
        return $this->digits(Setting::getValue('meta_whatsapp.ad_account_id'));
    }

    public function pageId(): string
    {
        return $this->digits(Setting::getValue('meta_whatsapp.page_id'));
    }

    public function isConnected(): bool
    {
        return $this->adAccountId() !== ''
            && $this->pageId() !== ''
            && filled($this->meta->accessToken());
    }

    /**
     * Read the ad account and Facebook Page from the WhatsApp connection already saved.
     *
     * @return array{
     *     ok: bool,
     *     message: string,
     *     whatsapp_name: string,
     *     phone: string,
     *     ad_accounts: list<array{id: string, name: string, currency: string, ready: bool}>,
     *     pages: list<array{id: string, name: string, linked: bool}>
     * }
     */
    public function discover(): array
    {
        $empty = [
            'ok' => false,
            'message' => '',
            'whatsapp_name' => '',
            'phone' => '',
            'ad_accounts' => [],
            'pages' => [],
        ];

        if (! filled($this->meta->accessToken())) {
            return [
                ...$empty,
                'message' => 'Connect WhatsApp first. Open WhatsApp setup and save the token.',
            ];
        }

        $wabaId = $this->digits(Setting::getValue('meta_whatsapp.waba_id', config('meta_whatsapp.waba_id')));

        if ($wabaId === '') {
            return [
                ...$empty,
                'message' => 'WhatsApp can send messages, but the WhatsApp Business Account ID is empty. Open WhatsApp setup, paste that ID, and save.',
            ];
        }

        try {
            $waba = $this->get($wabaId, ['fields' => 'name,owner_business_info']);
        } catch (RuntimeException $exception) {
            return [
                ...$empty,
                'message' => $this->friendlyAccessMessage($exception->getMessage()),
            ];
        }

        $businessId = $this->digits(data_get($waba, 'owner_business_info.id'));
        $whatsappName = trim((string) ($waba['name'] ?? ''));
        $phone = $this->prettyPhone($this->safePhone());

        if ($businessId === '') {
            return [
                ...$empty,
                'whatsapp_name' => $whatsappName,
                'phone' => $phone,
                'message' => 'Meta did not share the business that owns this WhatsApp number.',
            ];
        }

        $accounts = $this->mergedEdge(
            $businessId.'/owned_ad_accounts',
            $businessId.'/client_ad_accounts',
            'name,account_status,currency',
        );

        if (! $accounts['ok']) {
            return [
                ...$empty,
                'whatsapp_name' => $whatsappName,
                'phone' => $phone,
                'message' => $this->friendlyAccessMessage($accounts['message']),
            ];
        }

        $pages = $this->mergedEdge(
            $businessId.'/owned_pages',
            $businessId.'/client_pages',
            'id,name,whatsapp_business_account{id}',
        );

        if (! $pages['ok']) {
            $pages = $this->mergedEdge(
                $businessId.'/owned_pages',
                $businessId.'/client_pages',
                'id,name',
            );
        }

        $adAccounts = [];

        foreach ($accounts['rows'] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = $this->digits((string) ($row['id'] ?? $row['account_id'] ?? ''));

            if ($id === '' || isset($adAccounts[$id])) {
                continue;
            }

            $adAccounts[$id] = [
                'id' => $id,
                'name' => trim((string) ($row['name'] ?? 'Ad account')) ?: 'Ad account',
                'currency' => strtoupper(trim((string) ($row['currency'] ?? 'INR'))) ?: 'INR',
                'ready' => (int) ($row['account_status'] ?? 0) === 1,
            ];
        }

        $pageChoices = [];

        foreach ($pages['rows'] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = $this->digits((string) ($row['id'] ?? ''));

            if ($id === '' || isset($pageChoices[$id])) {
                continue;
            }

            $linkedId = $this->digits(data_get($row, 'whatsapp_business_account.id'));
            $pageChoices[$id] = [
                'id' => $id,
                'name' => trim((string) ($row['name'] ?? 'Facebook Page')) ?: 'Facebook Page',
                'linked' => $linkedId !== '' && $linkedId === $wabaId,
            ];
        }

        $message = '';

        if ($adAccounts === []) {
            $message = 'No ad account is on this Meta business yet. In Meta Ads Manager, add a payment card to the ad account, then press Look again.';
        } elseif ($pageChoices === []) {
            $message = 'Meta showed the ad account, but no Facebook Page. Link the Page to this WhatsApp number in Meta, then press Look again.';
        }

        return [
            'ok' => $adAccounts !== [] && $pageChoices !== [],
            'message' => $message,
            'whatsapp_name' => $whatsappName,
            'phone' => $phone,
            'ad_accounts' => array_values($adAccounts),
            'pages' => array_values($pageChoices),
        ];
    }

    /**
     * @return array{ok: bool, message: string, account_name?: string, currency?: string}
     */
    public function connect(string $adAccountId, string $pageId): array
    {
        $adAccountId = $this->digits($adAccountId);
        $pageId = $this->digits($pageId);

        if (! filled($this->meta->accessToken())) {
            return ['ok' => false, 'message' => 'Save the WhatsApp token in WhatsApp setup first. Ads use that same token.'];
        }

        if ($adAccountId === '' || $pageId === '') {
            return ['ok' => false, 'message' => 'Enter the ad account ID and the Facebook Page ID.'];
        }

        try {
            $account = $this->get('act_'.$adAccountId, ['fields' => 'name,account_status,currency']);
            $page = $this->get($pageId, ['fields' => 'name']);
        } catch (RuntimeException $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        if ((int) ($account['account_status'] ?? 0) !== 1) {
            return ['ok' => false, 'message' => 'Meta says this ad account is not ready. Open Meta Ads billing and check the card, then try again.'];
        }

        $currency = strtoupper(trim((string) ($account['currency'] ?? 'INR')));
        $accountName = trim((string) ($account['name'] ?? 'Ad account'));
        $pageName = trim((string) ($page['name'] ?? 'Facebook Page'));

        Setting::setValue('meta_whatsapp.ad_account_id', $adAccountId, 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.page_id', $pageId, 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_account_name', $accountName, 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_page_name', $pageName, 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_currency', $currency !== '' ? $currency : 'INR', 'meta_whatsapp');
        Setting::flushValueCache();

        return [
            'ok' => true,
            'message' => 'Connected to '.$accountName.' and the page '.$pageName.'. Meta will charge this ad account.',
            'account_name' => $accountName,
            'currency' => $currency,
        ];
    }

    /**
     * @return list<array{key: string, name: string, region: string}>
     */
    public function searchCities(string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2 || ! $this->isConnected()) {
            return [];
        }

        try {
            $data = $this->get('search', [
                'type' => 'adgeolocation',
                'location_types' => '["city"]',
                'country_code' => 'IN',
                'q' => $query,
                'limit' => 6,
            ]);
        } catch (RuntimeException) {
            return [];
        }

        $choices = [];

        foreach ($data['data'] ?? [] as $row) {
            if (! is_array($row) || ! filled($row['key'] ?? null)) {
                continue;
            }

            $key = preg_replace('/[^A-Za-z0-9:_-]/', '', (string) $row['key']) ?? '';

            if ($key === '') {
                continue;
            }

            $choices[] = [
                'key' => $key,
                'name' => (string) ($row['name'] ?? $key),
                'region' => (string) ($row['region'] ?? ''),
            ];
        }

        return $choices;
    }

    public function sendToMeta(WhatsAppClickAd $ad): WhatsAppClickAd
    {
        if (! $this->isConnected()) {
            return $this->fail($ad, 'Connect the ad account on this page first.');
        }

        try {
            $phone = $this->whatsAppDigits();

            if ($phone === '') {
                return $this->fail($ad, 'WhatsApp setup does not have a phone number yet.');
            }

            $account = $this->adAccountId();

            if (! filled($ad->meta_campaign_id)) {
                $campaign = $this->postJson('act_'.$account.'/campaigns', [
                    'name' => $ad->name,
                    'objective' => 'OUTCOME_ENGAGEMENT',
                    'status' => 'PAUSED',
                    'special_ad_categories' => [],
                    'is_adset_budget_sharing_enabled' => false,
                ]);
                $ad->meta_campaign_id = (string) $campaign['id'];
                $ad->save();
            } else {
                $this->postJson($ad->meta_campaign_id, [
                    'is_adset_budget_sharing_enabled' => false,
                ]);
            }

            if (! filled($ad->meta_adset_id)) {
                $adSet = $this->postJson('act_'.$account.'/adsets', [
                    'name' => $ad->name,
                    'campaign_id' => $ad->meta_campaign_id,
                    'daily_budget' => (string) $ad->daily_budget_minor,
                    'billing_event' => 'IMPRESSIONS',
                    'optimization_goal' => 'CONVERSATIONS',
                    'bid_strategy' => 'LOWEST_COST_WITHOUT_CAP',
                    'destination_type' => 'WHATSAPP',
                    'status' => 'PAUSED',
                    'promoted_object' => [
                        'page_id' => $this->pageId(),
                        'whatsapp_phone_number' => $phone,
                    ],
                    'targeting' => $this->targetingFor($ad),
                ]);
                $ad->meta_adset_id = (string) $adSet['id'];
                $ad->save();
            } else {
                $this->postJson($ad->meta_adset_id, [
                    'name' => $ad->name,
                    'daily_budget' => (string) $ad->daily_budget_minor,
                    'targeting' => $this->targetingFor($ad),
                ]);
            }

            if (! filled($ad->image_hash)) {
                $ad->image_hash = $this->uploadImage($ad);
                $ad->save();
            }

            $replacedCreative = false;

            if (! filled($ad->meta_creative_id)) {
                $replacedCreative = filled($ad->meta_ad_id);
                $creative = $this->postJson('act_'.$account.'/adcreatives', [
                    'name' => $ad->name,
                    'object_story_spec' => [
                        'page_id' => $this->pageId(),
                        'link_data' => [
                            'name' => $ad->headline,
                            'message' => $ad->primary_text,
                            'image_hash' => $ad->image_hash,
                            'link' => 'https://api.whatsapp.com/send',
                            'call_to_action' => [
                                'type' => 'WHATSAPP_MESSAGE',
                                'value' => [
                                    'app_destination' => 'WHATSAPP',
                                ],
                            ],
                            'page_welcome_message' => [
                                'type' => 'VISUAL_EDITOR',
                                'version' => 2,
                                'landing_screen_type' => 'welcome_message',
                                'media_type' => 'text',
                                'text_format' => [
                                    'customer_action_type' => 'autofill_message',
                                    'message' => [
                                        'text' => $ad->welcome_text,
                                        'autofill_message' => [
                                            'content' => $ad->welcome_text,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);
                $ad->meta_creative_id = (string) $creative['id'];
                $ad->save();
            }

            if (! filled($ad->meta_ad_id)) {
                $createdAd = $this->postJson('act_'.$account.'/ads', [
                    'name' => $ad->name,
                    'adset_id' => $ad->meta_adset_id,
                    'creative' => ['creative_id' => $ad->meta_creative_id],
                    'status' => 'PAUSED',
                ]);
                $ad->meta_ad_id = (string) $createdAd['id'];
            } elseif ($replacedCreative) {
                $this->postJson($ad->meta_ad_id, [
                    'creative' => ['creative_id' => $ad->meta_creative_id],
                ]);
            }

            $ad->status = 'paused';
            $ad->last_error = null;
            $ad->save();
        } catch (RuntimeException $exception) {
            return $this->fail($ad, $exception->getMessage());
        }

        return $ad->fresh() ?? $ad;
    }

    public function deleteFromMeta(WhatsAppClickAd $ad): bool
    {
        $id = filled($ad->meta_campaign_id)
            ? (string) $ad->meta_campaign_id
            : (filled($ad->meta_ad_id) ? (string) $ad->meta_ad_id : '');

        if ($id === '' || ! $this->isConnected()) {
            return true;
        }

        $response = Http::withToken($this->graphToken())
            ->timeout(30)
            ->acceptJson()
            ->delete($this->meta->graphUrl($id));

        if ($response->successful() || $response->status() === 404) {
            return true;
        }

        $ad->last_error = $this->errorMessage($response, 'Meta did not delete this ad.');
        $ad->save();

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function targetingFor(WhatsAppClickAd $ad): array
    {
        $geo = filled($ad->city_key)
            ? ['cities' => [['key' => $ad->city_key]]]
            : ['countries' => [$ad->country ?: 'IN']];

        return [
            'geo_locations' => $geo,
            'age_min' => (int) $ad->age_min,
            'age_max' => (int) $ad->age_max,
            'targeting_automation' => [
                'advantage_audience' => 0,
            ],
        ];
    }

    public function setRunning(WhatsAppClickAd $ad, bool $running): WhatsAppClickAd
    {
        if (! filled($ad->meta_ad_id) || ! filled($ad->meta_campaign_id)) {
            return $this->fail($ad, 'This ad is not on Meta yet. Use Try again.');
        }

        $status = $running ? 'ACTIVE' : 'PAUSED';

        try {
            foreach ([$ad->meta_campaign_id, $ad->meta_adset_id, $ad->meta_ad_id] as $id) {
                if (filled($id)) {
                    $this->postJson((string) $id, ['status' => $status]);
                }
            }
        } catch (RuntimeException $exception) {
            return $this->fail($ad, $exception->getMessage());
        }

        $ad->status = $running ? 'active' : 'paused';
        $ad->last_error = null;
        $ad->save();

        return $ad->fresh() ?? $ad;
    }

    public function refreshInsights(WhatsAppClickAd $ad): WhatsAppClickAd
    {
        if (! filled($ad->meta_ad_id)) {
            return $ad;
        }

        try {
            $data = $this->get($ad->meta_ad_id.'/insights', [
                'fields' => 'spend,impressions,clicks',
                'date_preset' => 'maximum',
            ]);
        } catch (RuntimeException $exception) {
            return $this->fail($ad, $exception->getMessage());
        }

        $row = is_array($data['data'][0] ?? null) ? $data['data'][0] : [];
        $ad->spend_amount = round((float) ($row['spend'] ?? 0), 2);
        $ad->impressions = (int) ($row['impressions'] ?? 0);
        $ad->clicks = (int) ($row['clicks'] ?? 0);
        $ad->insights_synced_at = now();
        $ad->last_error = null;
        $ad->save();

        return $ad->fresh() ?? $ad;
    }

    public function currency(): string
    {
        $currency = strtoupper(trim((string) Setting::getValue('meta_whatsapp.ad_currency', 'INR')));

        return $currency !== '' ? $currency : 'INR';
    }

    public function currencyOffset(): int
    {
        return in_array($this->currency(), ['JPY', 'KRW', 'VND'], true) ? 1 : 100;
    }

    protected function whatsAppDigits(): string
    {
        $phoneNumberId = trim((string) Setting::getValue('meta_whatsapp.phone_number_id', config('meta_whatsapp.phone_number_id')));

        if ($phoneNumberId === '') {
            return '';
        }

        $data = $this->get($phoneNumberId, ['fields' => 'display_phone_number'], (string) $this->meta->accessToken());

        return $this->digits((string) ($data['display_phone_number'] ?? ''));
    }

    protected function uploadImage(WhatsAppClickAd $ad): string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($ad->image_path)) {
            throw new RuntimeException('The photo is missing. Create the ad again and choose the photo.');
        }

        $bytes = $disk->get($ad->image_path);
        $name = basename($ad->image_path);

        $response = Http::withToken($this->graphToken())
            ->timeout(60)
            ->attach('filename', $bytes, $name)
            ->post($this->meta->graphUrl('act_'.$this->adAccountId().'/adimages'));

        $json = $response->json();

        foreach (is_array($json) ? ($json['images'] ?? []) : [] as $row) {
            if (is_array($row) && filled($row['hash'] ?? null)) {
                return (string) $row['hash'];
            }
        }

        throw new RuntimeException($this->errorMessage($response, 'Meta did not accept the photo.'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    protected function get(string $path, array $query = [], ?string $token = null): array
    {
        $response = Http::withToken($token !== null && $token !== '' ? $token : $this->graphToken())
            ->timeout(30)
            ->acceptJson()
            ->get($this->meta->graphUrl($path), $query);

        return $this->decoded($response, 'Meta did not answer.');
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    protected function postJson(string $path, array $body): array
    {
        $response = Http::withToken($this->graphToken())
            ->timeout(45)
            ->acceptJson()
            ->asJson()
            ->post($this->meta->graphUrl($path), $body);

        $json = $this->decoded($response, 'Meta did not accept this ad.');

        if (($json['success'] ?? false) === true || filled($json['id'] ?? null)) {
            return $json;
        }

        throw new RuntimeException('Meta did not return an id for this step.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function decoded(Response $response, string $fallback): array
    {
        $json = $response->json();

        if (! $response->successful() || ! is_array($json) || isset($json['error'])) {
            throw new RuntimeException($this->errorMessage($response, $fallback));
        }

        return $json;
    }

    protected function errorMessage(Response $response, string $fallback): string
    {
        $json = $response->json();
        $message = is_array($json)
            ? (string) (data_get($json, 'error.error_user_msg') ?: data_get($json, 'error.message') ?: '')
            : '';

        $message = trim($message);

        return $message !== '' ? $message : $fallback;
    }

    protected function fail(WhatsAppClickAd $ad, string $message): WhatsAppClickAd
    {
        $ad->status = 'error';
        $ad->last_error = $message;
        $ad->save();

        return $ad->fresh() ?? $ad;
    }

    protected function safePhone(): string
    {
        try {
            return $this->whatsAppDigits();
        } catch (RuntimeException) {
            return '';
        }
    }

    protected function prettyPhone(string $digits): string
    {
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return '+91 '.substr($digits, 2, 5).' '.substr($digits, 7);
        }

        return $digits === '' ? '' : '+'.$digits;
    }

    /**
     * @return array{ok: bool, message: string, rows: list<mixed>}
     */
    protected function mergedEdge(string $ownedPath, string $clientPath, string $fields): array
    {
        $owned = $this->edge($ownedPath, $fields);
        $client = $this->edge($clientPath, $fields);

        if (! $owned['ok'] && ! $client['ok']) {
            return [
                'ok' => false,
                'message' => $owned['message'] !== '' ? $owned['message'] : $client['message'],
                'rows' => [],
            ];
        }

        return [
            'ok' => true,
            'message' => '',
            'rows' => array_merge($owned['rows'], $client['rows']),
        ];
    }

    /**
     * @return array{ok: bool, message: string, rows: list<mixed>}
     */
    protected function edge(string $path, string $fields): array
    {
        try {
            $data = $this->get($path, [
                'fields' => $fields,
                'limit' => 50,
            ]);
        } catch (RuntimeException $exception) {
            return [
                'ok' => false,
                'message' => $exception->getMessage(),
                'rows' => [],
            ];
        }

        $rows = $data['data'] ?? [];

        return [
            'ok' => true,
            'message' => '',
            'rows' => is_array($rows) ? array_values($rows) : [],
        ];
    }

    protected function friendlyAccessMessage(string $message): string
    {
        $lower = strtolower($message);

        if (str_contains($lower, 'permission') || str_contains($message, '(#200)') || str_contains($message, '(#10)')) {
            return 'WhatsApp is connected for messages. Meta has not allowed this token to see the ad account yet. In Meta Business settings, open System users, pick the user for this token, and give it the ad account and the Facebook Page. Then press Look again.';
        }

        return $message;
    }

    protected function graphToken(): string
    {
        $facebook = app(WhatsAppAdsFacebookLoginService::class)->token();

        if ($facebook !== null) {
            return $facebook;
        }

        $message = $this->meta->accessToken();

        if (! filled($message)) {
            throw new RuntimeException('Connect Facebook before creating an ad.');
        }

        return (string) $message;
    }

    protected function digits(mixed $value): string
    {
        return preg_replace('/\D+/', '', trim((string) $value)) ?? '';
    }
}

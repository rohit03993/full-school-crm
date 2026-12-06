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
     * @return list<array{key: string, name: string}>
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

            $choices[] = [
                'key' => (string) $row['key'],
                'name' => (string) ($row['name'] ?? $row['key']),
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
                ]);
                $ad->meta_campaign_id = (string) $campaign['id'];
                $ad->save();
            }

            if (! filled($ad->meta_adset_id)) {
                $geo = filled($ad->city_key)
                    ? ['cities' => [['key' => $ad->city_key]]]
                    : ['countries' => [$ad->country ?: 'IN']];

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
                    'targeting' => [
                        'geo_locations' => $geo,
                        'age_min' => (int) $ad->age_min,
                        'age_max' => (int) $ad->age_max,
                        'targeting_automation' => [
                            'advantage_audience' => 0,
                        ],
                    ],
                ]);
                $ad->meta_adset_id = (string) $adSet['id'];
                $ad->save();
            }

            if (! filled($ad->image_hash)) {
                $ad->image_hash = $this->uploadImage($ad);
                $ad->save();
            }

            if (! filled($ad->meta_creative_id)) {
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
            }

            $ad->status = 'paused';
            $ad->last_error = null;
            $ad->save();
        } catch (RuntimeException $exception) {
            return $this->fail($ad, $exception->getMessage());
        }

        return $ad->fresh() ?? $ad;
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

        $data = $this->get($phoneNumberId, ['fields' => 'display_phone_number']);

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

        $response = Http::withToken((string) $this->meta->accessToken())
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
    protected function get(string $path, array $query = []): array
    {
        $response = Http::withToken((string) $this->meta->accessToken())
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
        $response = Http::withToken((string) $this->meta->accessToken())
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

    protected function digits(mixed $value): string
    {
        return preg_replace('/\D+/', '', trim((string) $value)) ?? '';
    }
}

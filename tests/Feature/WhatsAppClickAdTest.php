<?php

namespace Tests\Feature;

use App\Enums\LeadSource;
use App\Enums\RoleName;
use App\Filament\Pages\ManageWhatsAppClickAds;
use App\Models\Enquiry;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppClickAd;
use App\Models\WhatsAppClickAdChat;
use App\Services\WhatsAppClickAdService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppClickAdTest extends TestCase
{
    use RefreshDatabase;

    public function test_connect_saves_an_active_ad_account_and_page(): void
    {
        $this->configureMeta();

        Http::fake([
            'https://graph.facebook.com/v20.0/act_999*' => Http::response([
                'name' => 'Horizon Ads',
                'account_status' => 1,
                'currency' => 'INR',
            ]),
            'https://graph.facebook.com/v20.0/888*' => Http::response([
                'id' => '888',
                'name' => 'Horizon Page',
            ]),
        ]);

        $result = app(WhatsAppClickAdService::class)->connect('act_999', '888');

        $this->assertTrue($result['ok']);
        $this->assertSame('999', Setting::getValue('meta_whatsapp.ad_account_id'));
        $this->assertSame('888', Setting::getValue('meta_whatsapp.page_id'));
        $this->assertSame('INR', Setting::getValue('meta_whatsapp.ad_currency'));
    }

    public function test_a_new_ad_is_sent_to_meta_paused(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.ad_account_id', '999', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.page_id', '888', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_currency', 'INR', 'meta_whatsapp');

        Storage::fake('public');
        Storage::disk('public')->put('whatsapp-ads/one.png', 'png-bytes');

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, '/adimages')) {
                return Http::response(['images' => ['one.png' => ['hash' => 'hash1']]]);
            }

            if (str_contains($url, '/campaigns')) {
                return Http::response(['id' => 'camp1']);
            }

            if (str_contains($url, '/adsets')) {
                return Http::response(['id' => 'set1']);
            }

            if (str_contains($url, '/adcreatives')) {
                return Http::response(['id' => 'cr1']);
            }

            if (str_contains($url, '/ads')) {
                return Http::response(['id' => 'ad1']);
            }

            if (str_contains($url, '1234567890')) {
                return Http::response(['display_phone_number' => '+91 98765 43210']);
            }

            return Http::response(['id' => 'unused']);
        });

        $ad = WhatsAppClickAd::query()->create([
            'name' => 'Class 10 admission',
            'headline' => 'Admissions open',
            'primary_text' => 'Seats are open for the new session.',
            'welcome_text' => 'Hi! I want to know about admission.',
            'image_path' => 'whatsapp-ads/one.png',
            'daily_budget_minor' => 20000,
            'currency' => 'INR',
            'age_min' => 24,
            'age_max' => 55,
            'country' => 'IN',
            'status' => 'paused',
        ]);

        $saved = app(WhatsAppClickAdService::class)->sendToMeta($ad);

        $this->assertSame('paused', $saved->status);
        $this->assertSame('ad1', $saved->meta_ad_id);
        $this->assertNull($saved->last_error);

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/adsets')) {
                return false;
            }

            return data_get($request->data(), 'destination_type') === 'WHATSAPP'
                && data_get($request->data(), 'status') === 'PAUSED'
                && data_get($request->data(), 'billing_event') === 'IMPRESSIONS'
                && data_get($request->data(), 'promoted_object.whatsapp_phone_number') === '919876543210';
        });

        Http::assertSent(function (Request $request): bool {
            if (! str_contains($request->url(), '/campaigns')) {
                return false;
            }

            return data_get($request->data(), 'is_adset_budget_sharing_enabled') === false
                && data_get($request->data(), 'objective') === 'OUTCOME_ENGAGEMENT';
        });
    }

    public function test_try_again_keeps_the_daily_budget_on_this_ad(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.ad_account_id', '999', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.page_id', '888', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_currency', 'INR', 'meta_whatsapp');

        Storage::fake('public');
        Storage::disk('public')->put('whatsapp-ads/one.png', 'png-bytes');

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, '/adimages')) {
                return Http::response(['images' => ['one.png' => ['hash' => 'hash1']]]);
            }

            if (str_contains($url, '/adsets')) {
                return Http::response(['id' => 'set1']);
            }

            if (str_contains($url, '/adcreatives')) {
                return Http::response(['id' => 'cr1']);
            }

            if (str_ends_with($url, '/ads')) {
                return Http::response(['id' => 'ad1']);
            }

            if (str_contains($url, '1234567890')) {
                return Http::response(['display_phone_number' => '+91 98765 43210']);
            }

            if (str_contains($url, 'camp1')) {
                return Http::response(['success' => true]);
            }

            return Http::response(['id' => 'unused']);
        });

        $ad = WhatsAppClickAd::query()->create([
            'name' => 'Motion Ad 1',
            'headline' => 'Awaken Your Potential.',
            'primary_text' => 'Admissions are open.',
            'welcome_text' => 'Hi! I want to know about admission.',
            'image_path' => 'whatsapp-ads/one.png',
            'daily_budget_minor' => 10000,
            'currency' => 'INR',
            'age_min' => 18,
            'age_max' => 65,
            'country' => 'IN',
            'city_key' => '2928514',
            'city_name' => 'Agra',
            'status' => 'error',
            'meta_campaign_id' => 'camp1',
            'last_error' => 'You must specify True or False in the field is_adset_budget_sharing_enabled',
        ]);

        $saved = app(WhatsAppClickAdService::class)->sendToMeta($ad);

        $this->assertSame('paused', $saved->status);
        $this->assertSame('ad1', $saved->meta_ad_id);
        $this->assertNull($saved->last_error);

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), 'camp1')
                && data_get($request->data(), 'is_adset_budget_sharing_enabled') === false;
        });
    }

    public function test_a_chat_from_an_ad_becomes_a_lead(): void
    {
        $this->configureMeta();

        WhatsAppClickAd::query()->create([
            'name' => 'Class 10 admission',
            'headline' => 'Admissions open',
            'primary_text' => 'Seats are open.',
            'welcome_text' => 'Hi',
            'image_path' => 'whatsapp-ads/missing.png',
            'daily_budget_minor' => 20000,
            'currency' => 'INR',
            'status' => 'paused',
            'meta_ad_id' => '120226305854810726',
        ]);

        $this->postWebhook([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'contacts' => [[
                            'wa_id' => '919876503030',
                            'profile' => ['name' => 'Anita Sharma'],
                        ]],
                        'messages' => [[
                            'from' => '919876503030',
                            'id' => 'wamid.AD1',
                            'type' => 'text',
                            'text' => ['body' => 'Can I get more info about this?'],
                            'referral' => [
                                'source_url' => 'https://fb.me/example',
                                'source_id' => '120226305854810726',
                                'source_type' => 'ad',
                                'headline' => 'Admissions open',
                                'ctwa_clid' => 'click-1',
                            ],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $chat = WhatsAppClickAdChat::query()->where('wamid', 'wamid.AD1')->first();
        $this->assertNotNull($chat);
        $this->assertSame('919876503030', $chat->phone);
        $this->assertSame('Admissions open', $chat->headline);

        $enquiry = Enquiry::query()->find($chat->enquiry_id);
        $this->assertNotNull($enquiry);
        $this->assertSame(LeadSource::WhatsAppAd, $enquiry->lead_source);
        $this->assertSame('Anita Sharma', $enquiry->student->name);
    }

    public function test_discover_uses_the_whatsapp_already_connected(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.waba_id', '555', 'meta_whatsapp');

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();

            if (str_contains($url, 'owned_ad_accounts')) {
                return Http::response(['data' => [[
                    'id' => 'act_999',
                    'name' => 'Horizon Ads',
                    'account_status' => 1,
                    'currency' => 'INR',
                ]]]);
            }

            if (str_contains($url, 'owned_pages')) {
                return Http::response(['data' => [[
                    'id' => '888',
                    'name' => 'Horizon School',
                    'whatsapp_business_account' => ['id' => '555'],
                ]]]);
            }

            if (str_contains($url, 'client_ad_accounts') || str_contains($url, 'client_pages')) {
                return Http::response(['data' => []]);
            }

            if (str_contains($url, '1234567890')) {
                return Http::response(['display_phone_number' => '+91 98000 11111']);
            }

            if (str_contains($url, '555')) {
                return Http::response([
                    'id' => '555',
                    'name' => 'Horizon WhatsApp',
                    'owner_business_info' => ['id' => '777', 'name' => 'Horizon'],
                ]);
            }

            return Http::response(['data' => []]);
        });

        $found = app(WhatsAppClickAdService::class)->discover();

        $this->assertTrue($found['ok']);
        $this->assertSame('Horizon Ads', $found['ad_accounts'][0]['name']);
        $this->assertTrue($found['ad_accounts'][0]['ready']);
        $this->assertSame('Horizon School', $found['pages'][0]['name']);
        $this->assertTrue($found['pages'][0]['linked']);
        $this->assertSame('+91 98000 11111', $found['phone']);
    }

    public function test_the_ads_page_lets_you_pick_the_connected_account_by_name(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.waba_id', '555', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ads_access_token', Crypt::encryptString('ads-token-value-1234567890'), 'meta_whatsapp');

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();

            if (str_contains($url, 'owned_ad_accounts')) {
                return Http::response(['data' => [[
                    'id' => 'act_999',
                    'name' => 'Horizon Ads',
                    'account_status' => 1,
                    'currency' => 'INR',
                ]]]);
            }

            if (str_contains($url, 'owned_pages')) {
                return Http::response(['data' => [[
                    'id' => '888',
                    'name' => 'Horizon School',
                    'whatsapp_business_account' => ['id' => '555'],
                ]]]);
            }

            if (str_contains($url, 'client_ad_accounts') || str_contains($url, 'client_pages')) {
                return Http::response(['data' => []]);
            }

            if (str_contains($url, '1234567890')) {
                return Http::response(['display_phone_number' => '+91 98000 11111']);
            }

            if (str_contains($url, '555')) {
                return Http::response([
                    'name' => 'Horizon WhatsApp',
                    'owner_business_info' => ['id' => '777'],
                ]);
            }

            return Http::response(['data' => []]);
        });

        $role = Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);
        $this->actingAs($admin);

        Livewire::test(ManageWhatsAppClickAds::class)
            ->assertSee('WhatsApp is already connected')
            ->assertSee('Horizon Ads')
            ->assertSee('Horizon School')
            ->assertSee('Linked to this WhatsApp')
            ->assertDontSee('Numbers only');
    }

    public function test_the_ads_page_shows_the_connect_form(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.ad_account_id', '999', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.page_id', '888', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_account_name', 'Horizon Ads', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_page_name', 'Horizon Page', 'meta_whatsapp');

        $role = Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);

        $this->actingAs($admin);

        Livewire::test(ManageWhatsAppClickAds::class)
            ->assertSee('Connected. Horizon Ads')
            ->assertSee('New ad')
            ->set('showComposer', true)
            ->assertSee('Save paused ad')
            ->assertSee('Headline')
            ->call('pickCity', '2928514', 'Agra')
            ->assertSet('cityKey', '2928514')
            ->assertSee('Selected: Agra')
            ->call('clearCity')
            ->set('cityChoices', [
                ['key' => '2928514', 'name' => 'Agra', 'region' => 'Uttar Pradesh'],
            ])
            ->call('pickCity', '2928514')
            ->assertSet('cityKey', '2928514')
            ->assertSet('cityName', 'Agra')
            ->assertSet('cityChoices', [])
            ->assertSee('Selected: Agra');
    }

    public function test_an_ad_can_be_edited_and_deleted(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.ad_account_id', '999', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.page_id', '888', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_account_name', 'Horizon Ads', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.ad_page_name', 'Horizon Page', 'meta_whatsapp');

        Storage::fake('public');
        Storage::disk('public')->put('whatsapp-ads/one.png', 'png-bytes');

        Http::fake([
            '*' => Http::response(['success' => true]),
        ]);

        $ad = WhatsAppClickAd::query()->create([
            'name' => 'Motion Ad 1',
            'headline' => 'Awaken Your Potential.',
            'primary_text' => 'Admissions are open.',
            'welcome_text' => 'Hi! I want to know about admission.',
            'image_path' => 'whatsapp-ads/one.png',
            'daily_budget_minor' => 10000,
            'currency' => 'INR',
            'age_min' => 18,
            'age_max' => 65,
            'country' => 'IN',
            'city_key' => '2928514',
            'city_name' => 'Agra',
            'status' => 'error',
            'meta_campaign_id' => 'camp9',
            'last_error' => 'Meta did not take this ad.',
        ]);

        WhatsAppClickAdChat::query()->create([
            'whatsapp_click_ad_id' => $ad->id,
            'phone' => '919876543210',
            'wamid' => 'wamid.motion-ad-1',
            'headline' => 'Awaken Your Potential.',
            'created_at' => now(),
        ]);

        $role = Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);
        $this->actingAs($admin);

        Livewire::test(ManageWhatsAppClickAds::class)
            ->assertSee('Motion Ad 1')
            ->assertDontSee('+91 98765 43210')
            ->call('openAd', $ad->id)
            ->assertSee('Needs a fix')
            ->assertSee('Meta did not take this ad. Press Try again.')
            ->assertSee('Spent')
            ->assertSee('Seen')
            ->assertSee('Taps')
            ->assertSee('Chats')
            ->assertSee('+91 98765 43210')
            ->assertSee('Open chat')
            ->assertSee('Edit')
            ->assertSee('Delete')
            ->call('editAd', $ad->id)
            ->assertSet('editingAdId', $ad->id)
            ->assertSet('name', 'Motion Ad 1')
            ->assertSet('cityName', 'Agra')
            ->assertSet('showComposer', true)
            ->assertSee('Save changes')
            ->assertSee('Leave this empty to keep the current photo.')
            ->call('deleteAd', $ad->id);

        $this->assertDatabaseMissing('whatsapp_click_ads', ['id' => $ad->id]);

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'DELETE' && str_contains($request->url(), 'camp9');
        });
    }

    protected function configureMeta(): void
    {
        config([
            'meta_whatsapp.graph_version' => 'v20.0',
            'meta_whatsapp.phone_number_id' => '1234567890',
            'meta_whatsapp.access_token' => 'meta-test-token',
        ]);

        Setting::setValue('meta_whatsapp.enabled', '1', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.access_token', Crypt::encryptString('meta-test-token'), 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.app_secret', Crypt::encryptString('meta-app-secret'), 'meta_whatsapp');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function postWebhook(array $payload): void
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret');

        $this->call(
            'POST',
            '/webhooks/meta/whatsapp',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
            ],
            $body,
        )->assertOk();
    }
}

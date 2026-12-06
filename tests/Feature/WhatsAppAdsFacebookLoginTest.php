<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\Setting;
use App\Models\User;
use App\Filament\Pages\ManageWhatsAppClickAds;
use App\Services\WhatsAppAdsFacebookLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WhatsAppAdsFacebookLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_facebook_login_url_asks_only_for_ad_permissions_and_hides_the_secret(): void
    {
        $this->configureMeta();
        $admin = $this->admin();

        $url = $this->actingAs($admin)
            ->get(route('admin.whatsapp-ads.facebook.redirect'))
            ->assertRedirect()
            ->headers->get('Location');

        $this->assertIsString($url);
        $this->assertStringContainsString('facebook.com', $url);
        $this->assertStringContainsString('code_challenge_method=S256', $url);
        $this->assertStringContainsString('ads_management', $url);
        $this->assertStringNotContainsString('client_secret', $url);
        $this->assertStringNotContainsString('email', $url);
    }

    public function test_a_configuration_id_replaces_the_permission_list_in_the_login_url(): void
    {
        $this->configureMeta();
        Setting::setValue('meta_whatsapp.ads_login_config_id', '555666', 'meta_whatsapp');
        $admin = $this->admin();

        $url = $this->actingAs($admin)
            ->get(route('admin.whatsapp-ads.facebook.redirect'))
            ->assertRedirect()
            ->headers->get('Location');

        $this->assertIsString($url);
        $this->assertStringContainsString('config_id=555666', $url);
        $this->assertStringNotContainsString('scope=', $url);
        $this->assertStringNotContainsString('ads_management', $url);
    }

    public function test_a_matching_login_saves_an_encrypted_key_and_not_the_password(): void
    {
        $this->configureMeta();
        $admin = $this->admin();
        $state = 'state-fixed-value';
        $verifier = 'verifier-fixed-value';

        Http::fake(function (Request $request) use ($verifier) {
            $url = $request->url();

            if (str_contains($url, 'oauth/access_token') && ($request->data()['grant_type'] ?? null) === 'fb_exchange_token') {
                return Http::response(['access_token' => 'long-token-value-1234567890']);
            }

            if (str_contains($url, 'oauth/access_token')) {
                $this->assertSame($verifier, $request->data()['code_verifier'] ?? null);

                return Http::response(['access_token' => 'short-token-value-1234567890']);
            }

            if (str_contains($url, 'debug_token')) {
                return Http::response(['data' => [
                    'is_valid' => true,
                    'expires_at' => 0,
                    'scopes' => WhatsAppAdsFacebookLoginService::SCOPES,
                ]]);
            }

            if (str_ends_with(parse_url($url, PHP_URL_PATH) ?: '', '/me')) {
                return Http::response(['name' => 'Anita Sharma']);
            }

            return Http::response(['error' => ['message' => 'unexpected']], 500);
        });

        $this->actingAs($admin)
            ->withSession([
                WhatsAppAdsFacebookLoginService::SESSION_KEY => [
                    'state' => $state,
                    'verifier' => $verifier,
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(5)->getTimestamp(),
                ],
            ])
            ->get(route('admin.whatsapp-ads.facebook.callback', [
                'code' => 'one-time-code',
                'state' => $state,
            ]))
            ->assertRedirect();

        $stored = (string) Setting::getValue('meta_whatsapp.ads_access_token');
        $this->assertNotSame('long-token-value-1234567890', $stored);
        $this->assertSame('long-token-value-1234567890', Crypt::decryptString($stored));
        $this->assertSame('Anita Sharma', Setting::getValue('meta_whatsapp.ads_facebook_name'));
        $this->assertNull(session(WhatsAppAdsFacebookLoginService::SESSION_KEY));
    }

    public function test_a_mismatched_login_saves_nothing(): void
    {
        $this->configureMeta();
        $admin = $this->admin();

        Http::fake();

        $this->actingAs($admin)
            ->withSession([
                WhatsAppAdsFacebookLoginService::SESSION_KEY => [
                    'state' => 'expected-state',
                    'verifier' => 'verifier',
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(5)->getTimestamp(),
                ],
            ])
            ->get(route('admin.whatsapp-ads.facebook.callback', [
                'code' => 'one-time-code',
                'state' => 'other-state',
            ]))
            ->assertRedirect();

        Http::assertNothingSent();
        $this->assertTrue(blank(Setting::getValue('meta_whatsapp.ads_access_token')));
    }

    public function test_a_logged_out_callback_drops_the_code(): void
    {
        $this->get(route('admin.whatsapp-ads.facebook.callback', [
            'code' => 'secret-code',
            'state' => 'state',
        ]))->assertRedirect('/admin/login');
    }

    public function test_missing_permissions_are_rejected(): void
    {
        $this->configureMeta();
        $admin = $this->admin();

        Http::fake(function (Request $request) {
            $url = $request->url();

            if (str_contains($url, 'oauth/access_token')) {
                return Http::response(['access_token' => 'long-token-value-1234567890']);
            }

            if (str_contains($url, 'debug_token')) {
                return Http::response(['data' => [
                    'is_valid' => true,
                    'expires_at' => 0,
                    'scopes' => ['public_profile'],
                ]]);
            }

            return Http::response([], 500);
        });

        $this->actingAs($admin)
            ->withSession([
                WhatsAppAdsFacebookLoginService::SESSION_KEY => [
                    'state' => 'expected-state',
                    'verifier' => 'verifier',
                    'user_id' => $admin->id,
                    'expires_at' => now()->addMinutes(5)->getTimestamp(),
                ],
            ])
            ->get(route('admin.whatsapp-ads.facebook.callback', [
                'code' => 'one-time-code',
                'state' => 'expected-state',
            ]))
            ->assertRedirect()
            ->assertSessionHas('whatsapp_ads_facebook_error');

        $this->assertTrue(blank(Setting::getValue('meta_whatsapp.ads_access_token')));
    }

    public function test_the_ads_page_waits_for_facebook_and_does_not_call_meta(): void
    {
        $this->configureMeta();
        $admin = $this->admin();

        Http::fake();

        Livewire::actingAs($admin)
            ->test(ManageWhatsAppClickAds::class)
            ->assertSee('Continue with Facebook')
            ->assertSee('/admin/whatsapp-ads/facebook/callback');

        Http::assertNothingSent();
    }

    public function test_staff_without_whatsapp_setup_cannot_start_facebook_login(): void
    {
        $this->configureMeta();
        $staff = User::factory()->create(['is_active' => true]);

        $this->actingAs($staff)
            ->get(route('admin.whatsapp-ads.facebook.redirect'))
            ->assertForbidden();
    }

    protected function configureMeta(): void
    {
        config([
            'meta_whatsapp.graph_version' => 'v20.0',
            'meta_whatsapp.app_id' => '111',
        ]);

        Setting::setValue('meta_whatsapp.app_id', '111', 'meta_whatsapp');
        Setting::setValue('meta_whatsapp.app_secret', Crypt::encryptString('meta-app-secret'), 'meta_whatsapp');
    }

    protected function admin(): User
    {
        $role = Role::findOrCreate(RoleName::SuperAdmin->value);
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}

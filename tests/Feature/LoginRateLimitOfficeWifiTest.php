<?php

namespace Tests\Feature;

use App\Models\MetaWhatsAppTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoginRateLimitOfficeWifiTest extends TestCase
{
    use RefreshDatabase;

    protected function enableOtp(): void
    {
        Setting::setValue('meta_whatsapp.enabled', '1');
        Setting::setValue('meta_whatsapp.phone_number_id', '1234567890');
        Setting::setValue('meta_whatsapp.access_token', 'test-token');
        Setting::setValue('meta_whatsapp.otp_template_name', 'staff_login_otp');
        Setting::setValue('meta_whatsapp.otp_template_language', 'en');

        MetaWhatsAppTemplate::query()->create([
            'name' => 'staff_login_otp',
            'language' => 'en',
            'category' => 'AUTHENTICATION',
            'status' => 'APPROVED',
            'components' => [],
        ]);

        $counter = 0;
        Http::fake([
            'https://graph.facebook.com/*' => function () use (&$counter) {
                $counter++;

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.test.'.$counter]],
                ], 200);
            },
        ]);
    }

    public function test_twenty_five_staff_on_same_office_wifi_ip_can_request_otp_without_429(): void
    {
        $this->enableOtp();

        for ($i = 1; $i <= 25; $i++) {
            $mobile = '9800000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            User::factory()->create([
                'name' => 'Staff '.$i,
                'mobile' => $mobile,
                'is_active' => true,
            ]);

            $response = $this->withServerVariables(['REMOTE_ADDR' => '106.200.10.50'])
                ->from(route('staff.otp-login'))
                ->post(route('staff.otp-login.send'), ['mobile' => $mobile]);

            $response->assertRedirect(route('staff.otp-login'));
            $response->assertSessionHas('otp_sent', true);
            $response->assertSessionHasNoErrors();
        }
    }

    public function test_single_mobile_is_still_strictly_rate_limited_for_otp_resends(): void
    {
        $this->enableOtp();

        $mobile = '9811112222';
        User::factory()->create([
            'name' => 'Single Staff',
            'mobile' => $mobile,
            'is_active' => true,
        ]);

        // 1st request succeeds
        $first = $this->withServerVariables(['REMOTE_ADDR' => '106.200.10.51'])
            ->from(route('staff.otp-login'))
            ->post(route('staff.otp-login.send'), ['mobile' => $mobile]);
        $first->assertSessionHas('otp_sent', true);

        // 2nd immediate request for the SAME number hits the per-mobile 60s cooldown (friendly error, not 429)
        $second = $this->withServerVariables(['REMOTE_ADDR' => '106.200.10.51'])
            ->from(route('staff.otp-login'))
            ->post(route('staff.otp-login.send'), ['mobile' => $mobile]);
        $second->assertRedirect(route('staff.otp-login'));
        $second->assertSessionHasErrors('mobile');
    }
}

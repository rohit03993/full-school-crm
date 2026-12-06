<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CrmPermission;
use App\Enums\LicenseFeature;
use App\Filament\Pages\ManageWhatsAppClickAds;
use App\Services\AuditService;
use App\Services\WhatsAppAdsFacebookLoginService;
use App\Support\CrmAccess;
use App\Support\FeatureGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WhatsAppAdsFacebookController
{
    public function redirect(Request $request, WhatsAppAdsFacebookLoginService $facebook): RedirectResponse
    {
        if ($request->user() === null) {
            return redirect('/admin/login');
        }

        $this->guard($request);

        try {
            return redirect()->away($facebook->authorizationUrl((int) $request->user()->id));
        } catch (\Throwable $exception) {
            return $this->back($exception->getMessage());
        }
    }

    public function callback(Request $request, WhatsAppAdsFacebookLoginService $facebook, AuditService $audit): RedirectResponse
    {
        if ($request->user() === null) {
            return redirect('/admin/login');
        }

        $this->guard($request);

        if ($request->filled('error')) {
            return $this->back($this->safeFacebookError($request));
        }

        $code = trim((string) $request->string('code'));
        $state = trim((string) $request->string('state'));

        if ($code === '' || $state === '') {
            return $this->back('Facebook login did not finish. Press Continue with Facebook again.');
        }

        try {
            $name = $facebook->handleCallback($code, $state, (int) $request->user()->id);
        } catch (\Throwable $exception) {
            return $this->back($exception->getMessage());
        }

        $audit->log(
            action: 'WhatsApp ads Facebook connected',
            newValues: ['facebook_name' => $name],
            user: $request->user(),
        );

        return redirect()
            ->to(ManageWhatsAppClickAds::getUrl())
            ->with('whatsapp_ads_facebook_success', 'Facebook connected as '.$name.'. Pick the ad account, then press Use this account.');
    }

    protected function guard(Request $request): void
    {
        abort_unless(FeatureGate::enabled(LicenseFeature::WhatsApp), 403);
        abort_unless(CrmAccess::can($request->user(), CrmPermission::MetaWhatsappSettings), 403);
    }

    protected function back(string $message): RedirectResponse
    {
        return redirect()
            ->to(ManageWhatsAppClickAds::getUrl())
            ->with('whatsapp_ads_facebook_error', $message);
    }

    protected function safeFacebookError(Request $request): string
    {
        $error = trim((string) $request->string('error'));

        if ($error === 'access_denied') {
            return 'Facebook login was cancelled. Nothing was saved.';
        }

        $description = strip_tags(trim((string) $request->string('error_description')));

        if ($description === '' || preg_match('/EAA|access_token|client_secret/i', $description)) {
            return 'Facebook login did not finish. Press Continue with Facebook again.';
        }

        return mb_substr($description, 0, 180);
    }
}

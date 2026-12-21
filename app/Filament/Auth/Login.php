<?php

namespace App\Filament\Auth;

use App\Services\WhatsAppOtpService;
use App\Support\IndianMobileNumber;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    /**
     * Scope Filament's 5/min login limiter per (IP + mobile) so 20+ staff sharing
     * an institute office Wi-Fi IP never lock each other out, while each account
     * stays strictly protected against password guessing.
     */
    protected function getRateLimitKey($method, $component = null)
    {
        $mobile = IndianMobileNumber::normalize((string) ($this->data['login'] ?? ''));

        if ($mobile !== null) {
            $component ??= static::class;

            return 'livewire-rate-limiter:'.sha1($component.'|'.$method.'|'.request()->ip().'|'.$mobile);
        }

        return parent::getRateLimitKey($method, $component);
    }
    public function mount(): void
    {
        if (! app(WhatsAppOtpService::class)->passwordLoginAllowed() && ! Filament::auth()->check()) {
            $this->redirect(route('staff.otp-login'));

            return;
        }

        parent::mount();
    }

    public function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema
            ->components([
                $this->getLoginFormComponent(),
                $this->getPasswordFormComponent(),
            ]);
    }

    protected function getLoginFormComponent(): Component
    {
        $otp = app(WhatsAppOtpService::class);
        $otpAvailable = $otp->isAvailable();
        $otpOnly = ! $otp->passwordLoginAllowed();

        $helper = 'Mobile with or without +91. Staff sign in with mobile and password.';

        if ($otpOnly) {
            $helper = 'Password login is off. Use WhatsApp OTP.';
        } elseif ($otpAvailable) {
            $helper = 'Mobile with or without +91. Staff sign in with mobile and password. '
                .'<a href="'.e(route('staff.otp-login')).'" class="underline">Or use WhatsApp OTP</a>.';
        }

        return TextInput::make('login')
            ->label('Mobile number')
            ->required()
            ->autocomplete('username')
            ->autofocus()
            ->tel()
            ->maxLength(14)
            ->placeholder('10-digit mobile or +91…')
            ->helperText(new HtmlString($helper));
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.login' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }

    public function authenticate(): ?\Filament\Auth\Http\Responses\Contracts\LoginResponse
    {
        if (! app(WhatsAppOtpService::class)->passwordLoginAllowed()) {
            throw ValidationException::withMessages([
                'data.login' => 'Password login is disabled. Use WhatsApp OTP.',
            ]);
        }

        // Generous IP-wide safety ceiling (supports 20-30+ staff on shared office Wi-Fi, blocks bot floods).
        $ipKey = 'admin-login-ip:'.request()->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 60)) {
            $seconds = max(1, RateLimiter::availableIn($ipKey));

            throw ValidationException::withMessages([
                'data.login' => "Too many login attempts from this network. Please wait {$seconds} seconds and try again.",
            ]);
        }
        RateLimiter::hit($ipKey, 60);

        $this->data['remember'] = false;

        $response = parent::authenticate();

        $user = auth()->user();

        if (Filament::getCurrentPanel()?->getId() === 'admin' && $user?->isPlatformOperator()) {
            auth()->logout();

            throw ValidationException::withMessages([
                'data.login' => 'Use the vendor console URL to sign in as platform operator.',
            ]);
        }

        if ($user) {
            app(\App\Services\StaffDailySessionService::class)->claimDevice($user, request());
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[\SensitiveParameter] array $data): array
    {
        $login = trim((string) ($data['login'] ?? ''));
        $mobile = \App\Support\IndianMobileNumber::normalize($login);

        if ($mobile === null) {
            throw ValidationException::withMessages([
                'data.login' => 'Enter a valid 10-digit mobile number (with or without +91).',
            ]);
        }

        return [
            'mobile' => $mobile,
            'password' => $data['password'],
        ];
    }
}

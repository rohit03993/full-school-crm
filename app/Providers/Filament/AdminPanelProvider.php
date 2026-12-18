<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Pages\BulkActivityMarksImportPage;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FeesDashboardPage;
use App\Filament\Pages\LicenseExpiredPage;
use App\Filament\Pages\MyAccountPage;
use App\Filament\Pages\TestMarksReviewPage;
use App\Http\Middleware\EnsureInstituteOnboardingComplete;
use App\Http\Middleware\EnsureLicenseActive;
use App\Http\Middleware\LogoutStaffAfterDailyCutoff;
use App\Support\CrmNavigation;
use App\Support\InstituteSettings;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->userMenuItems([
                'profile' => MenuItem::make()
                    ->label('My account')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->url(fn (): string => MyAccountPage::getUrl()),
            ])
            ->brandName(fn (): string => InstituteSettings::brandName())
            ->brandLogo(fn (): ?string => InstituteSettings::panelLogoUrl())
            ->brandLogoHeight(fn (): string => InstituteSettings::panelLogoHeight())
            ->favicon(fn (): ?string => InstituteSettings::panelFaviconUrl())
            ->font('DM Sans')
            ->colors([
                'primary' => Color::Amber,
                'gray' => Color::Slate,
            ])
            ->darkMode(true)
            ->defaultThemeMode(ThemeMode::Light)
            ->spa()
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            ->navigationGroups(CrmNavigation::navigationGroups())
            ->databaseNotifications()
            ->maxContentWidth(Width::Full);

        if (file_exists(public_path('build/manifest.json'))) {
            $panel->viteTheme('resources/css/filament/admin/theme.css');
        }

        return $panel
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                FeesDashboardPage::class,
                BulkActivityMarksImportPage::class,
                TestMarksReviewPage::class,
                MyAccountPage::class,
                LicenseExpiredPage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                EnsureLicenseActive::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                LogoutStaffAfterDailyCutoff::class,
                EnsureInstituteOnboardingComplete::class,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => view('filament.partials.pwa-head')->render()
                    .view('filament.partials.course-plan-colors')->render()
                    .view('filament.partials.livewire-error-reason')->render(),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): string => view('filament.partials.topbar-quick-actions')->render()
                    .view('filament.partials.pwa-topbar-install')->render(),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (array $scopes = []): string => view('filament.partials.page-back-link', ['scopes' => $scopes])->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => Blade::render('<x-crm.media-preview-dialog />')
                    .Blade::render('<x-pwa.install-prompt context="admin" />')
                    .view('filament.partials.mobile-bottom-nav')->render()
                    .view('filament.partials.pending-call-flow')->render()
                    .view('filament.partials.ask-crm-widget')->render(),
            );
    }
}

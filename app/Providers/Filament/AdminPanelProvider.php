<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Pages\Settings;
use App\Http\Middleware\SetLocale;
use App\Services\Languages;
use Awcodes\Curator\CuratorPlugin;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->passwordReset()
            ->profile()
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()])
            // Switching sites opens the other site's admin; you sign in there.
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, function (): string {
                $user = auth()->user();

                if (! $user?->role->managesUsers() || ! $user->hasTwoStepSignIn()) {
                    return '';
                }

                $sites = $user->reachableSites()->orderBy('name')->get();

                return $sites->isEmpty() ? '' : view('filament.site-switcher', ['sites' => $sites])->render();
            })
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => self::languageSwitcher())
            ->renderHook(PanelsRenderHook::SIMPLE_PAGE_START, fn (): string => self::languageSwitcher())
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('pwa', ['manifest' => 'admin-manifest'])->render())
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn (): string => view('filament.settings-link', [
                'url' => Settings::getUrl(),
                'active' => request()->routeIs(Settings::getRouteName()),
            ])->render())
            // The menu order, top to bottom: daily work first. Dashboard sits above the groups and
            // Settings, one page with tabs, below them.
            // Every new screen goes in one of these groups and takes a navigationSort within it.
            ->navigationGroups([
                NavigationGroup::make()->label(fn () => __('Content')),
                NavigationGroup::make()->label(fn () => __('Design')),
                NavigationGroup::make()->label(fn () => __('Store')),
                NavigationGroup::make()->label(fn () => __('Courses')),
                NavigationGroup::make()->label(fn () => __('Memberships')),
                NavigationGroup::make()->label(fn () => __('Ministry')),
                NavigationGroup::make()->label(fn () => __('People')),
                NavigationGroup::make()->label(fn () => __('Connected sites')),
            ])
            // The connected-site screens are hidden without two-step sign-in, so say why.
            ->navigationItems([
                NavigationItem::make('two-step')
                    ->label(fn (): string => __('Turn on two-step sign-in'))
                    ->group(fn (): string => __('Connected sites'))
                    ->icon('heroicon-o-lock-closed')
                    ->url(fn (): string => Filament::getProfileUrl())
                    ->visible(fn (): bool => auth()->user()->role->managesUsers() && ! auth()->user()->hasTwoStepSignIn()),
            ])
            // Built by `npm run build`; the release carries it. A checkout without it still works, unstyled.
            ->when(
                file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')),
                fn (Panel $panel) => $panel->viteTheme('resources/css/filament/admin/theme.css'),
            )
            ->plugin(CuratorPlugin::make())
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetLocale::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private static function languageSwitcher(): string
    {
        $languages = Languages::all();

        return count($languages) > 1 ? view('filament.language-switcher', ['languages' => $languages])->render() : '';
    }
}

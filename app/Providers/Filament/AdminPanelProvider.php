<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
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
            // The menu order, top to bottom: daily work first, setup last. Dashboard sits above the groups.
            // Every new screen goes in one of these groups and takes a navigationSort within it.
            ->navigationGroups(['Content', 'Design', 'Store', 'Courses', 'Memberships', 'Ministry', 'People', 'Connected sites', 'Settings'])
            // The connected-site screens are hidden without two-step sign-in, so say why.
            ->navigationItems([
                NavigationItem::make('Turn on two-step sign-in')
                    ->group('Connected sites')
                    ->icon('heroicon-o-lock-closed')
                    ->url(fn (): string => Filament::getProfileUrl())
                    ->visible(fn (): bool => auth()->user()->role->managesUsers() && ! auth()->user()->hasTwoStepSignIn()),
            ])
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
}

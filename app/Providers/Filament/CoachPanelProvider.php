<?php

namespace App\Providers\Filament;

use App\Models\Sae;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Nagi\FilamentDaisyUiThemes\FilamentDaisyUiThemesPlugin;

class CoachPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('coach')
            ->path('coach')
            ->brandName('Hubs Africa')
            ->brandLogo(fn () => asset('images/logo2.png'))
            ->darkModeBrandLogo(fn () => asset('images/dark_big.png'))
            ->brandLogoHeight('3.5rem')
            ->favicon(asset('favicon/favicon.ico'))
            ->viteTheme('resources/css/filament/coach/theme.css')
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->login()
            ->passwordReset()
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->tenant(Sae::class, slugAttribute: 'slug')
            ->userMenuItems([
                Action::make('switchToSaePanel')
                    ->label('Accéder à l\'Espace SAE')
                    ->icon('heroicon-o-building-office-2')
                    ->url(fn (): ?string => ($tenant = Filament::getTenant()) ? Filament::getPanel('sae')->getUrl($tenant) : null)
                    ->visible(function (): bool {
                        $tenant = Filament::getTenant();
                        $user = auth()->user();

                        return (bool) ($tenant && $user?->canAccessSaePanelFor($tenant));
                    }),
            ])
            ->navigationGroups([
                'Mon accompagnement',
                'Outils & Partages',
                'Aide',
            ])
            ->discoverResources(in: app_path('Filament/Coach/Resources'), for: 'App\Filament\Coach\Resources')
            ->discoverPages(in: app_path('Filament/Coach/Pages'), for: 'App\Filament\Coach\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Coach/Widgets'), for: 'App\Filament\Coach\Widgets')
            ->widgets([])
            ->plugins([
                FilamentDaisyUiThemesPlugin::make()
                    ->allThemes(),
            ])
            ->databaseNotifications()
            // ->databaseNotificationsPolling('120s')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

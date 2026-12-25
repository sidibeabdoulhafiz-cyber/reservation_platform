<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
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
            ->login(\App\Filament\Pages\Auth\Connexion::class)
            ->profile()
            // Double authentification par application (Google Authenticator, etc.). Facultative tant que
            // ADMIN_2FA_OBLIGATOIRE=false : on la rend obligatoire après que chaque admin l'a configurée.
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                isRequired: (bool) config('cotatrans.admin_2fa_obligatoire'),
            )
            // ->register()
            ->brandName('CotaTrans')
            ->brandLogo(fn () => asset('images/logo-horizontal.svg'))
            ->darkModeBrandLogo(fn () => asset('images/logo-horizontal-blanc.svg'))
            ->brandLogoHeight('2.6rem')
            ->favicon(fn () => asset('images/logo-icone.svg'))
            ->colors([
                'primary' => Color::hex('#FB7212'),
                'info' => Color::hex('#0C4173'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->navigationItems([
                \Filament\Navigation\NavigationItem::make('Discussions')->group('Ventes')->sort(4)->icon('heroicon-o-chat-bubble-left-right')
                    ->url(fn (): string => route('controle.discussions'))
                    ->visible(fn (): bool => \App\Support\Discussion::active())
                    ->badge(fn (): ?string => (string) (auth()->user() ? \App\Support\Discussion::nonLusAgent(auth()->user()) : 0) ?: null, 'danger'),
            ])
            ->sidebarCollapsibleOnDesktop()
            // Aperçu modifiable de l'import des départs : chargé dans l'en-tête pour exister avant l'ouverture des fenêtres.
            ->renderHook(\Filament\View\PanelsRenderHook::HEAD_END, fn (): string => '<script src="'.e(asset('js/cotatrans-import-departs.js')).'?v='.@filemtime(public_path('js/cotatrans-import-departs.js')).'"></script>')
            // L'équipe au travail dans le back-office compte comme « en ligne » pour les départs sans agent.
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn (): string => auth()->check() ? view('components.presence')->render() : '')
            ->maxContentWidth('7xl')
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
                \App\Http\Middleware\ExigerCodeEmail::class,
            ]);
    }
}

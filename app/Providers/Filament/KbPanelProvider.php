<?php

namespace App\Providers\Filament;

use App\Support\Documentation\PublicImageRenderer;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Guava\FilamentKnowledgeBase\Plugins\KnowledgeBasePlugin;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;

class KbPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('kb')
            ->path('kb')
            ->viteTheme('resources/css/filament/dashboard/theme.css')
            ->colors([
                'primary' => Color::Blue,
            ])
            ->brandName(generateBrandName())
            ->discoverResources(in: app_path('Filament/Kb/Resources'), for: 'App\Filament\Kb\Resources')
            ->discoverPages(in: app_path('Filament/Kb/Pages'), for: 'App\Filament\Kb\Pages')
            ->discoverWidgets(in: app_path('Filament/Kb/Widgets'), for: 'App\Filament\Kb\Widgets')
            ->widgets([])
            ->plugins([
                KnowledgeBasePlugin::make('resources/kb')
                    ->configureCommonMarkEnvironmentUsing(
                        fn (EnvironmentBuilderInterface $environment) => $environment->addRenderer(Image::class, new PublicImageRenderer, 10),
                    ),
            ])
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

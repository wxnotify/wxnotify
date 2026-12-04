<?php

namespace App\Support\Filament;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use HeliosLive\FilamentFeatureShowcase\FeatureShowcasePlugin;

/**
 * The package renders "What's new" (the full changelog and exact version) on every page, the sign-in,
 * password and MFA pages included. This renders it for signed-in staff only.
 */
class StaffFeatureShowcasePlugin extends FeatureShowcasePlugin
{
    public function register(Panel $panel): void
    {
        $panel->renderHook(
            PanelsRenderHook::BODY_END,
            fn () => Filament::auth()->user()?->is_staff
                ? view('filament-feature-showcase::feature-showcase', [
                    'buttonPosition' => $this->getButtonPosition(),
                    'showButton' => $this->getShowButton(),
                ])
                : '',
        );

        if ($this->getShowSidebarVersion()) {
            $panel->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn () => view('filament-feature-showcase::sidebar-version'),
            );
        }
    }
}

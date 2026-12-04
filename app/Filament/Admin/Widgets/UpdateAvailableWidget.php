<?php

namespace App\Filament\Admin\Widgets;

use App\Settings\UpdateSettings;
use Filament\Widgets\Widget;
use Illuminate\Support\Str;

/**
 * Tells staff that a newer WxNotify release exists, from what releases:check stored.
 * Each admin can dismiss it; it returns for a release newer than the one dismissed.
 */
class UpdateAvailableWidget extends Widget
{
    private const RELEASE_URL_PREFIX = 'https://github.com/wxnotify/wxnotify/';

    private const DISMISSED_KEY = 'dismissed_update_version';

    protected static bool $isLazy = false;

    /** Below -1, the sort of a widget that sets none. */
    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.update-available';

    public static function canView(): bool
    {
        $user = auth()->user();

        if ($user?->is_staff !== true) {
            return false;
        }

        $settings = app(UpdateSettings::class);
        $latest = $settings->latest_release_version;

        // Turning the check off keeps the stored release, so the setting is checked here too.
        if (! $settings->update_check_enabled || $latest === null) {
            return false;
        }

        $dismissed = $user->preferences[self::DISMISSED_KEY] ?? null;

        return version_compare($latest, config('filament-feature-showcase.current'), '>')
            && ($dismissed === null || version_compare($latest, $dismissed, '>'));
    }

    public function dismiss(): void
    {
        $user = auth()->user();
        $latest = app(UpdateSettings::class)->latest_release_version;

        if ($user?->is_staff !== true || $latest === null) {
            return;
        }

        $user->preferences = [...$user->preferences ?? [], self::DISMISSED_KEY => $latest];
        $user->save();
    }

    /**
     * @return array{latest: ?string, current: string, url: ?string}
     */
    protected function getViewData(): array
    {
        $settings = app(UpdateSettings::class);
        $url = $settings->latest_release_url;

        return [
            'latest' => $settings->latest_release_version,
            'current' => config('filament-feature-showcase.current'),
            'url' => Str::startsWith($url, self::RELEASE_URL_PREFIX) ? $url : null,
        ];
    }
}

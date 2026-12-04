<?php

namespace App\Actions\Releases;

use App\Settings\UpdateSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks GitHub for the latest WxNotify release and stores its version and page.
 * The request carries nothing that identifies this install, and anything other
 * than a usable answer keeps what was stored before.
 */
class CheckForNewRelease
{
    private const LATEST_RELEASE_URL = 'https://api.github.com/repos/wxnotify/wxnotify/releases/latest';

    private const RELEASE_PAGE_PREFIX = 'https://github.com/wxnotify/wxnotify/';

    public function __invoke(): void
    {
        try {
            $settings = app(UpdateSettings::class);

            if (! $settings->update_check_enabled) {
                return;
            }

            $response = Http::withUserAgent('WxNotify')
                ->timeout(10)
                ->withoutRedirecting()
                ->get(self::LATEST_RELEASE_URL);

            if (! $response->successful()) {
                return;
            }

            $tag = $response->json('tag_name');
            $url = $response->json('html_url');

            if (! is_string($tag) || preg_match('/^v(\d+\.\d+\.\d+)$/D', $tag, $matches) !== 1) {
                return;
            }

            if (! is_string($url) || ! str_starts_with($url, self::RELEASE_PAGE_PREFIX)) {
                return;
            }

            // Staff may have switched the check off while GitHub was answering; saving writes every property.
            $settings->refresh();
            $settings->latest_release_version = $matches[1];
            $settings->latest_release_url = $url;
            $settings->save();
        } catch (Throwable $e) {
            Log::warning('Release check failed.', ['exception' => $e::class]);
        }
    }
}

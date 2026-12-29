<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** The legal pages this install publishes (wxnotify.legal), and the wording that links them. */
class LegalPages
{
    private const NAMES = [
        'terms_url' => 'Terms of Use',
        'privacy_url' => 'Privacy Policy',
        'disclaimer_url' => 'Disclaimer',
    ];

    public static function published(): bool
    {
        return self::urls() !== [];
    }

    /** $before followed by the published pages as links: "A", "A and B" or "A, B and C". */
    public static function sentence(string $before): HtmlString
    {
        $links = [];

        foreach (self::urls() as $name => $url) {
            $links[] = sprintf('<a href="%s" target="_blank" rel="noopener" class="underline">%s</a>', e($url), e($name));
        }

        $last = array_pop($links);

        return new HtmlString(e($before).' '.($links === [] ? $last : implode(', ', $links).' and '.$last).'.');
    }

    /**
     * @return array<string, string> page name => URL
     */
    private static function urls(): array
    {
        $urls = [];

        foreach (self::NAMES as $key => $name) {
            $url = config("wxnotify.legal.{$key}");

            if (filled($url)) {
                $urls[$name] = $url;
            }
        }

        return $urls;
    }
}

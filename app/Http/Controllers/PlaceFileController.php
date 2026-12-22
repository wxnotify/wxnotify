<?php

namespace App\Http\Controllers;

use App\Actions\PlaceFiles\ManagePlaceFileLinks;
use App\Actions\PlaceFiles\RenderLivePlacefile;
use App\Actions\PlaceFiles\RenderPlacesPlacefile;
use App\Actions\PlaceFiles\RenderSpcMesoscalePlacefile;
use App\Actions\PlaceFiles\RenderSpcOutlookPlacefile;
use App\Actions\PlaceFiles\RenderSpcWatchesPlacefile;
use App\Enums\PlaceFileKind;
use App\Support\ClientIp;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Serves the radar place files. The six public files are identical for everyone, so each is rendered once a
 * minute and marked cacheable for Cloudflare. The two private files sit behind a hashed capability token in the URL
 * (the radar programs cannot log in), are never cached, and answer every token that finds nothing (unknown, old,
 * revoked, the other kind, Live turned off) with the same empty 404; bad tokens are counted against the caller's
 * address and only a bad token is ever refused for it (an owner whose old link is still being polled keeps a
 * working new one). A token is never logged.
 */
class PlaceFileController extends Controller
{
    public const PUBLIC_NAMES = ['spc-day1', 'spc-day2', 'spc-day3', 'spc-day48', 'spc-md', 'spc-watches'];

    private const BAD_TOKEN_LIMIT = 20;

    private const BAD_TOKEN_WINDOW_SECONDS = 600;

    public function index(): View
    {
        // Registers the dashboard panel's colors, fonts and theme for the layout, as the product page does.
        Filament::setCurrentPanel('dashboard');
        Filament::bootCurrentPanel();

        return view('place-files', [
            'files' => collect(self::PUBLIC_NAMES)->mapWithKeys(fn (string $name): array => [$name => route('place-files.public', $name)])->all(),
        ]);
    }

    public function publicFile(string $name): Response
    {
        $text = Cache::remember("place-files:{$name}", 60, fn (): string => match ($name) {
            'spc-md' => app(RenderSpcMesoscalePlacefile::class)(),
            'spc-watches' => app(RenderSpcWatchesPlacefile::class)(),
            default => app(RenderSpcOutlookPlacefile::class)($name),
        });

        return $this->text($text)->header('Cache-Control', 'public, max-age=60, s-maxage=120');
    }

    public function privateFile(Request $request, string $token, string $file): Response
    {
        $kind = PlaceFileKind::from($file);
        $badKey = 'place-files-bad:'.(ClientIp::for($request) ?? $request->ip());

        $user = app(ManagePlaceFileLinks::class)->userFor($token, $kind);

        if ($user === null) {
            if (RateLimiter::tooManyAttempts($badKey, self::BAD_TOKEN_LIMIT)) {
                abort(429);
            }

            RateLimiter::hit($badKey, self::BAD_TOKEN_WINDOW_SECONDS);

            return response('', 404)->header('Cache-Control', 'private, no-store');
        }

        $text = $kind === PlaceFileKind::Places
            ? app(RenderPlacesPlacefile::class)($user)
            : app(RenderLivePlacefile::class)($user);

        return $this->text($text)
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function text(string $text): Response
    {
        return response($text, 200)->header('Content-Type', 'text/plain; charset=utf-8');
    }
}

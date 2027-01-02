<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Maps an NWS office code (the `cwa` that `GET /nws-offices` lists) to the WMO issuing centres (`cccc`) that publish for it.
 */
final class IssuingOffice
{
    /** Offices whose centre code is not "K" or "P" followed by the office code. */
    private const EXCEPTIONS = ['SJU' => ['tjsj'], 'PPG' => ['nstu']];

    /**
     * The offices a product search can be narrowed to.
     *
     * @return list<array{code: string, label: string}>
     */
    public static function options(): array
    {
        return DB::table('cwa_boundaries')->orderBy('cwa')->get(['cwa', 'citystate'])
            ->map(fn (object $row): array => ['code' => $row->cwa, 'label' => "{$row->cwa} — {$row->citystate}"])
            ->all();
    }

    /**
     * @return list<string> lowercase, as `ingested_products.cccc` is stored
     */
    public static function centres(string $wfo): array
    {
        $code = strtolower($wfo);

        return [...(self::EXCEPTIONS[strtoupper($wfo)] ?? []), 'k'.$code, 'p'.$code];
    }

    /**
     * The NWS office code an issuing centre publishes for (KTBW gives TBW), or null for a centre that is not an NWS
     * office's.
     */
    public static function code(string $centre): ?string
    {
        $centre = strtolower($centre);

        foreach (self::EXCEPTIONS as $office => $centres) {
            if (in_array($centre, $centres, true)) {
                return $office;
            }
        }

        return preg_match('/^[kp][a-z]{3}$/', $centre) === 1 ? strtoupper(substr($centre, 1)) : null;
    }
}

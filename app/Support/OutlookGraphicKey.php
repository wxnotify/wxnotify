<?php

namespace App\Support;

use App\Models\IngestedProduct;
use App\Models\Product;

/**
 * Which SPC graphic goes with an outlook product (a GetSpcOutlookGraphic key).
 */
class OutlookGraphicKey
{
    private const KEYS = ['SPC.OUTLOOK' => 'day1', 'DY2' => 'day2', 'DY3' => 'day3', 'D48' => 'day48'];

    /** The outlook texts themselves; the Day 1 areal outline shares their product but has no graphic of its own. */
    private const AWIPS_IDS = ['day1' => 'swody1', 'day2' => 'swody2', 'day3' => 'swody3', 'day48' => 'swod48'];

    public static function for(?Product $product): ?string
    {
        return self::KEYS[$product?->code ?? ''] ?? null;
    }

    public static function forBulletin(IngestedProduct $bulletin): ?string
    {
        $key = self::for($bulletin->product);

        return $key !== null && $bulletin->awipsid === self::AWIPS_IDS[$key] ? $key : null;
    }
}

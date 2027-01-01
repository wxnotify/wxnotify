<?php

namespace App\Http\Controllers;

use App\Enums\OutlookGraphicStatus;
use App\Models\IngestedProduct;
use App\Support\OutlookMapDisk;
use Illuminate\Http\Response;

/**
 * The stored copy of one outlook bulletin's graphic, public like its product page.
 */
class ProductGraphicController extends Controller
{
    public function __invoke(string $slug): Response
    {
        $product = IngestedProduct::with('outlookGraphic')->where('view_slug', $slug)->first();
        $graphic = $product === null || ($product->is_test && app()->isProduction()) ? null : $product->outlookGraphic;

        $bytes = $graphic?->status === OutlookGraphicStatus::Ready ? OutlookMapDisk::disk()->get($graphic->path) : null;

        if ($bytes === null) {
            return response('', 404)->header('Cache-Control', 'public, max-age=60');
        }

        return response($bytes, 200, [
            'Content-Type' => $graphic->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}

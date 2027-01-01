<?php

namespace App\Actions\Products;

use App\Enums\OutlookGraphicStatus;
use App\Models\IngestedProduct;
use App\Models\OutlookGraphic;
use App\Support\OutlookGraphicKey;

/**
 * What a product page says about the product's outlook graphic: where it is, or that it is still to come.
 * Null when there is none to show.
 */
class GetProductGraphic
{
    /** How long a just-received outlook counts as pending before the queue has recorded its graphic. */
    private const UNRECORDED_MINUTES = 5;

    /**
     * Whether a graphic may still appear on a product that shows none yet, so its page must not be cached for
     * good: a queue running behind records the graphic later than the page is first opened.
     */
    public function mayStillArrive(IngestedProduct $product): bool
    {
        return OutlookGraphicKey::forBulletin($product) !== null
            && $product->outlookGraphic === null
            && ! $product->is_test && $product->replay_of_id === null
            && $product->received_at->greaterThan(now()->subMinutes(OutlookGraphic::CHECK_MINUTES));
    }

    /**
     * @return array{url: ?string, animated: bool, pending: bool}|null
     */
    public function __invoke(IngestedProduct $product): ?array
    {
        if (OutlookGraphicKey::forBulletin($product) === null) {
            return null;
        }

        $graphic = $product->outlookGraphic;

        if ($graphic?->status === OutlookGraphicStatus::Ready) {
            $url = $product->viewUrl();

            return $url === null ? null : ['url' => $url.'/graphic', 'animated' => $graphic->mime === 'image/gif', 'pending' => false];
        }

        $pending = $graphic === null
            ? ! $product->is_test && $product->replay_of_id === null && $product->received_at->greaterThan(now()->subMinutes(self::UNRECORDED_MINUTES))
            : $graphic->status === OutlookGraphicStatus::Waiting;

        return $pending ? ['url' => null, 'animated' => false, 'pending' => true] : null;
    }
}

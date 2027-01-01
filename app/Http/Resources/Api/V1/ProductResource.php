<?php

namespace App\Http\Resources\Api\V1;

use App\Actions\Products\BuildReadingText;
use App\Actions\Products\GetProductDetails;
use App\Actions\Products\GetProductGraphic;
use App\Models\DeliveryLog;
use App\Models\IngestedProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One product's page content for the app's Product screen: the same title, headline, text and detail lines as the
 * public View Product page. `text`, `reading_text` and `has_original` come from BuildReadingText, so a CAP alert is
 * never sent as XML.
 *
 * @property IngestedProduct $resource
 */
class ProductResource extends JsonResource
{
    /** How far back to look for the alert subject; a push still being tapped is recent. */
    private const int ALERT_SUBJECT_DAYS = 7;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->resource;

        return [
            'title' => $product->displayTitle(),
            'alert_subject' => $this->alertSubject($request),
            'headline' => BuildReadingText::readableHeadline($product->headline),
            ...app(BuildReadingText::class)($product),
            'is_test' => (bool) $product->is_test,
            'view_url' => $product->viewUrl(),
            'graphic' => app(GetProductGraphic::class)($product),
            'details' => collect(app(GetProductDetails::class)($product))
                ->map(fn (string $value, string $label): array => ['label' => $label, 'value' => $value])
                ->values()
                ->all(),
        ];
    }

    /**
     * The title of the caller's latest alert in the app for this product ("... for Home"), which the app shows
     * when a push tap opens the product. The time limit keeps it a short range of the (user_id, dispatched_at)
     * index: without it, a product that never alerted the caller would read their whole delivery history.
     */
    private function alertSubject(Request $request): ?string
    {
        return DeliveryLog::query()
            ->where('user_id', $request->user()->id)
            ->where('ingested_product_id', $this->resource->id)
            ->where('dispatched_at', '>=', now()->subDays(self::ALERT_SUBJECT_DAYS))
            ->inAppFeed()
            ->where('subject', '!=', '')
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->value('subject');
    }
}

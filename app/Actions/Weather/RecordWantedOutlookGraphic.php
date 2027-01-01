<?php

namespace App\Actions\Weather;

use App\Actions\Pipeline\GenerateViewSlug;
use App\Enums\OutlookGraphicStatus;
use App\Models\IngestedProduct;
use App\Models\OutlookGraphic;
use App\Support\OutlookGraphicKey;

/**
 * Notes that a real outlook text wants SPC's graphic. A newer issuance of the same day ends the wait for an
 * older one, whose picture SPC has by then replaced.
 */
class RecordWantedOutlookGraphic
{
    public function __construct(private GenerateViewSlug $generateViewSlug) {}

    public function __invoke(IngestedProduct $bulletin): void
    {
        $key = $bulletin->is_test || $bulletin->replay_of_id !== null ? null : OutlookGraphicKey::forBulletin($bulletin);

        if ($key === null) {
            return;
        }

        $issuedAt = $this->generateViewSlug->issuedAt($bulletin) ?? $bulletin->received_at;
        $superseded = OutlookGraphic::where('key', $key)->where('issued_at', '>', $issuedAt)->exists();

        OutlookGraphic::firstOrCreate(['ingested_product_id' => $bulletin->id], [
            'key' => $key,
            'status' => $superseded ? OutlookGraphicStatus::GaveUp : OutlookGraphicStatus::Waiting,
            'issued_at' => $issuedAt,
            'alerts_wait_until' => $bulletin->received_at->copy()->addMinutes(OutlookGraphic::ALERTS_WAIT_MINUTES),
            'check_until' => $bulletin->received_at->copy()->addMinutes(OutlookGraphic::CHECK_MINUTES),
        ]);

        OutlookGraphic::where('key', $key)->where('status', OutlookGraphicStatus::Waiting)->where('issued_at', '<', $issuedAt)
            ->update(['status' => OutlookGraphicStatus::GaveUp]);
    }
}

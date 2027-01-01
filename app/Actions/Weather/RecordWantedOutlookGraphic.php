<?php

namespace App\Actions\Weather;

use App\Actions\Pipeline\GenerateViewSlug;
use App\Enums\OutlookGraphicStatus;
use App\Models\IngestedProduct;
use App\Models\OutlookGraphic;
use App\Support\OutlookGraphicKey;
use Carbon\CarbonInterface;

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

        $issuedAt = $this->issuedAt($bulletin);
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

    /**
     * SPC's own issue time (`SPC AC ddhhmm`), which SPC posts the picture after and gives the Day 2 to 8 map
     * data; the header and feed times run a few minutes later. Falls back to the feed's time.
     */
    private function issuedAt(IngestedProduct $bulletin): CarbonInterface
    {
        if (preg_match('/^\s*SPC AC (\d{6})\b/m', (string) $bulletin->text, $stated) === 1) {
            $asIssued = $bulletin->replicate()->forceFill(['wmo_ddhhmm' => $stated[1]]);
            $issuedAt = $this->generateViewSlug->issuedAt($asIssued);

            if ($issuedAt !== null) {
                return $issuedAt;
            }
        }

        return $this->generateViewSlug->issuedAt($bulletin) ?? $bulletin->received_at;
    }
}

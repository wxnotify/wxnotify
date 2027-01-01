<?php

namespace App\Console\Commands;

use App\Actions\Weather\FindOutlookGraphic;
use App\Actions\Weather\ReleaseOutlookGraphicHolds;
use App\Enums\OutlookGraphicStatus;
use App\Models\OutlookGraphic;
use App\Support\OutlookMapDisk;
use Illuminate\Console\Command;
use Throwable;

class CheckOutlookGraphics extends Command
{
    protected $signature = 'outlook:check-graphics';

    protected $description = 'Look for the SPC graphic of each outlook still waiting for one, and send the alerts that waited';

    public function handle(FindOutlookGraphic $find, ReleaseOutlookGraphicHolds $release): int
    {
        // Overdue alerts go first: a slow SPC must not add to their wait.
        $release();

        OutlookGraphic::with('ingestedProduct')->where('status', OutlookGraphicStatus::Waiting)->orderBy('id')->get()
            ->each(function (OutlookGraphic $wanted) use ($find): void {
                try {
                    $this->check($wanted, $find);
                } catch (Throwable $e) {
                    logger()->error('Outlook graphic check failed', ['outlook_graphic_id' => $wanted->id, 'exception' => $e::class]);
                }
            });

        $release();

        return self::SUCCESS;
    }

    private function check(OutlookGraphic $wanted, FindOutlookGraphic $find): void
    {
        if ($wanted->check_until->isPast()) {
            $wanted->update(['status' => OutlookGraphicStatus::GaveUp]);

            return;
        }

        $image = $find($wanted);

        if ($image === null) {
            return;
        }

        $path = "outlook-graphics/{$wanted->id}.".($image['mime'] === 'image/gif' ? 'gif' : 'png');

        if (! OutlookMapDisk::disk()->put($path, $image['bytes'])) {
            logger()->warning('Outlook graphic could not be stored', ['outlook_graphic_id' => $wanted->id]);

            return;
        }

        // A newer issuance may have ended this wait while SPC was answering.
        $stored = OutlookGraphic::whereKey($wanted->id)->where('status', OutlookGraphicStatus::Waiting)
            ->update(['status' => OutlookGraphicStatus::Ready, 'path' => $path, 'mime' => $image['mime']]);

        if ($stored === 0) {
            OutlookMapDisk::disk()->delete($path);
        }
    }
}

<?php

namespace App\Models;

use App\Enums\OutlookGraphicStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SPC's graphic for one outlook text: wanted from the moment the text arrives, then stored, or given up on.
 */
class OutlookGraphic extends Model
{
    /** How long a held alert waits for the graphic, and how long the graphic is looked for, both from the text's arrival. */
    public const ALERTS_WAIT_MINUTES = 20;

    public const CHECK_MINUTES = 140;

    protected $fillable = ['ingested_product_id', 'key', 'status', 'path', 'mime', 'issued_at', 'alerts_wait_until', 'check_until'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OutlookGraphicStatus::class,
            'issued_at' => 'datetime',
            'alerts_wait_until' => 'datetime',
            'check_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<IngestedProduct, $this>
     */
    public function ingestedProduct(): BelongsTo
    {
        return $this->belongsTo(IngestedProduct::class);
    }
}

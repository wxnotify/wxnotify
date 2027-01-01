<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One alert (rule and channel) waiting for its outlook's graphic.
 */
class OutlookGraphicHold extends Model
{
    protected $fillable = ['outlook_graphic_id', 'alert_rule_id', 'notification_channel_id', 'location_id'];

    /**
     * @return BelongsTo<OutlookGraphic, $this>
     */
    public function outlookGraphic(): BelongsTo
    {
        return $this->belongsTo(OutlookGraphic::class);
    }

    /**
     * @return BelongsTo<AlertRule, $this>
     */
    public function alertRule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class);
    }

    /**
     * @return BelongsTo<NotificationChannel, $this>
     */
    public function notificationChannel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class);
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}

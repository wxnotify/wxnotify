<?php

namespace App\Models;

use App\Enums\MonthlyTestResult;
use App\Models\Concerns\BlockedDuringMaintenance;
use Database\Factories\NotificationChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The `unread_push_count` column is unused (the iOS badge is the unread alert count now); it stays only as
 * a deploy/rollback safety and is dropped in a later release. Nothing may read or write it.
 */
#[Fillable(['user_id', 'channel_type', 'label', 'apprise_url', 'config', 'personal_access_token_id', 'device_token_hash'])]
class NotificationChannel extends Model
{
    /** @use HasFactory<NotificationChannelFactory> */
    use BlockedDuringMaintenance, HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        // Deliberately excludes apprise_url and config: they're encrypted columns
        // that can carry webhook secrets/tokens, and activitylog logs the decrypted
        // attribute value into a plain-text properties column.
        return LogOptions::defaults()
            ->logOnly(['user_id', 'channel_type', 'label', 'verified_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return [
            'apprise_url' => 'encrypted',
            'config' => 'encrypted:array',
            'verified_at' => 'datetime',
            'monthly_test_enabled' => 'boolean',
            'monthly_test_enabled_at' => 'datetime',
            'monthly_test_result' => MonthlyTestResult::class,
            'monthly_test_result_at' => 'datetime',
            'confirmation_code_expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Channels that are not dormant phones: dormantReason() in SQL, so change both together.
     *
     * @param  Builder<NotificationChannel>  $query
     */
    #[Scope]
    protected function notDormant(Builder $query): void
    {
        $query->where(fn (Builder $any) => $any
            ->where($this->qualifyColumn('channel_type'), '!=', 'mobile_push')
            ->orWhere(fn (Builder $phone) => $phone
                ->whereNotNull($this->qualifyColumn('device_token_hash'))
                ->whereHas('personalAccessToken', fn (Builder $token) => $token
                    ->where(fn (Builder $live) => $live->whereNull('expires_at')->orWhere('expires_at', '>', now())))));
    }

    public function personalAccessToken(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class);
    }

    /**
     * Why a phone's channel is dormant: `signed_out` (no app token, or an expired one), else `off` (no push
     * token). Null for a live phone and for every other type. A dormant channel stays on its alerts and is sent
     * nothing until the phone registers again.
     */
    public function dormantReason(): ?string
    {
        if ($this->channel_type !== 'mobile_push') {
            return null;
        }

        $token = $this->personalAccessToken;

        if ($token === null || $token->expires_at?->isPast()) {
            return 'signed_out';
        }

        return blank($this->device_token_hash) ? 'off' : null;
    }

    /** " (signed out)" or " (notifications off)" for a dormant phone, else nothing. */
    public function dormantSuffix(): string
    {
        return match ($this->dormantReason()) {
            'signed_out' => ' (signed out)',
            'off' => ' (notifications off)',
            default => '',
        };
    }

    /** The name a channel picker shows. */
    public function pickerLabel(): string
    {
        if ($this->dormantReason() !== null) {
            return $this->label.$this->dormantSuffix();
        }

        return $this->isVerified() ? (string) $this->label : "{$this->label} (unverified)";
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }
}

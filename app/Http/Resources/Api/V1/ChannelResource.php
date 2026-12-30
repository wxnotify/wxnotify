<?php

namespace App\Http\Resources\Api\V1;

use App\Models\NotificationChannel;
use App\Support\ChannelTypes\ChannelTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A channel as the app's list and screen need it. Never carries `apprise_url`, `config`, a URL, a
 * token or a confirmation code: `destination` is the type's `displaySummary()` (masked for secret-bearing
 * types such as Discord, Slack, Telegram bot tokens and Pushover; the full address for Email), never a URL
 * or token.
 *
 * @property NotificationChannel $resource
 */
class ChannelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $channel = $this->resource;
        $type = app(ChannelTypeRegistry::class)->find($channel->channel_type);
        $summary = $type?->displaySummary($channel);
        $hasSummary = $summary !== null && $summary !== '—';
        $accessToken = $request->user()?->currentAccessToken();

        return [
            'id' => $channel->id,
            'label' => $channel->label,
            'channel_type' => $channel->channel_type,
            'type_label' => $type?->label() ?? $channel->channel_type,
            'destination' => $hasSummary ? $summary : null,
            'destination_label' => $hasSummary ? $type->destinationLabel() : null,
            'verified' => $channel->isVerified(),
            'managed_by_app' => $channel->channel_type === 'mobile_push',
            // The phone channel belonging to the sign-in that is asking, so the app can name it.
            'this_device' => $accessToken instanceof PersonalAccessToken
                && $channel->personal_access_token_id === $accessToken->id,
            'created_at' => $channel->created_at?->toIso8601String(),
            'monthly_test' => [
                'enabled' => (bool) $channel->monthly_test_enabled,
                'result' => $channel->monthly_test_result?->value,
                'result_label' => $channel->monthly_test_result?->label(),
                'detail' => $channel->monthly_test_detail,
                'at' => $channel->monthly_test_result_at?->toIso8601String(),
            ],
        ];
    }
}

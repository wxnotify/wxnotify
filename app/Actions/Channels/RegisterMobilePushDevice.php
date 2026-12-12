<?php

namespace App\Actions\Channels;

use App\Models\NotificationChannel;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Creates, refreshes or takes back the channel for one signed-in phone (one per app token; see returning()). A request has no
 * session user and the CauserResolver override ignores causedBy(), so each write pins its causer.
 * The FCM token is a secret: it lives only in the encrypted `config`, plus a one-way hash used to
 * find stale holders of the same token. `tap_ref` (stored only when true) says the app build opens tap links that
 * carry an alert reference; every registration replaces it, so a build that no longer declares it gets the old links.
 */
class RegisterMobilePushDevice
{
    public function __invoke(User $user, PersonalAccessToken $accessToken, string $fcmToken, string $platform, bool $tapRef = false): NotificationChannel
    {
        $hash = hash('sha256', $fcmToken);
        $resolver = app(CauserResolver::class);

        $channel = null;

        $config = ['fcm_token' => $fcmToken, 'platform' => $platform, ...($tapRef ? ['tap_ref' => true] : [])];

        $resolver->withCauser($user, function () use (&$channel, $user, $accessToken, $config, $hash, $platform): void {
            $save = fn (): NotificationChannel => tap(
                NotificationChannel::query()->where('personal_access_token_id', $accessToken->id)->first()
                    ?? $this->returning($user, $accessToken, $hash, $platform)
                    ?? new NotificationChannel,
                fn (NotificationChannel $device) => $device->forceFill([
                    'user_id' => $user->id,
                    'personal_access_token_id' => $accessToken->id,
                    'channel_type' => 'mobile_push',
                    // A label the subscriber renamed on the dashboard survives a token refresh.
                    'label' => $device->exists ? $device->label : Str::limit($accessToken->name, 80, ''),
                    'apprise_url' => null,
                    'config' => $config,
                    'device_token_hash' => $hash,
                    // The phone proved itself by enrolling under an authenticated app token.
                    'verified_at' => $device->verified_at ?? now(),
                ])->save(),
            );

            try {
                $channel = $save();
            } catch (UniqueConstraintViolationException) {
                // Two registrations for one sign-in raced; the loser updates the winner's row.
                $channel = $save();
            }
        });

        // Any other holder of this push token (the phone was handed to another account, or an older sign-in)
        // must stop receiving through it. Its channel stays on its own alerts, dormant.
        NotificationChannel::query()
            ->where('channel_type', 'mobile_push')
            ->where('device_token_hash', $hash)
            ->whereKeyNot($channel->id)
            ->with('user')
            ->get()
            ->each(fn (NotificationChannel $stale) => app(DetachMobilePushDevice::class)($stale, releaseToken: true));

        return $channel;
    }

    /**
     * The channel this phone had under an earlier sign-in of the same account: the one holding the same push
     * token, else the only dormant one with this device's name and platform. Two with one name means no guess.
     */
    private function returning(User $user, PersonalAccessToken $accessToken, string $hash, string $platform): ?NotificationChannel
    {
        $phones = $user->notificationChannels()->where('channel_type', 'mobile_push')->orderByDesc('id')->get();

        $sameToken = $phones->firstWhere('device_token_hash', $hash);

        if ($sameToken !== null) {
            return $sameToken;
        }

        $name = Str::limit($accessToken->name, 80, '');

        $sameName = $phones->filter(fn (NotificationChannel $phone): bool => $phone->label === $name
            && ($phone->config['platform'] ?? null) === $platform
            && $phone->dormantReason() !== null);

        return $sameName->count() === 1 ? $sameName->first() : null;
    }
}

<?php

namespace App\Actions\Locations;

use App\Enums\LocationType;
use App\Enums\MobileSource;
use App\Exceptions\LocationLimitReached;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Turns location sharing on for one phone: finds or creates its mobile Location and mints the
 * narrow beacon token the native beacon uses. Order: the Location already linked to this app
 * token; else this user's app Location with the same device name, unlinked or still tied to an
 * earlier sign-in of that name (a phone that lost its token and signed in again leaves the old
 * one alive, and its location must not be duplicated); else, only when the user cannot create another
 * phone location and has exactly one unlinked app Location, that one (the phone or the Location
 * was renamed, and refusing would be a dead end); else a new one, which must fit the tier's
 * separate phone-location allowance (saved places and Traccar devices do not count against it).
 * Any earlier beacon token of this phone is revoked, so a phone has exactly one. The request has
 * no session user, so writes pin the subscriber as the activity causer.
 */
class EnableLocationSharing
{
    /**
     * @return array{location: Location, beacon_token: string}
     *
     * @throws LocationLimitReached
     */
    public function __invoke(User $user, PersonalAccessToken $appToken): array
    {
        return app(CauserResolver::class)->withCauser($user, fn (): array => DB::transaction(function () use ($user, $appToken): array {
            // Serialises phones sharing at once, so two cannot both pass the allowance count.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            PersonalAccessToken::query()->where('parent_token_id', $appToken->id)->delete();

            $location = $this->linked($user, $appToken) ?? $this->relinked($user, $appToken) ?? $this->relinkedAtLimit($user, $appToken) ?? $this->created($user, $appToken);

            $beacon = $user->createToken(
                'Location beacon - '.$appToken->name,
                ['location'],
                now()->addDays((int) config('wxnotify.app_auth.token_days')),
            );
            $beacon->accessToken->forceFill(['parent_token_id' => $appToken->id])->save();

            return ['location' => $location, 'beacon_token' => $beacon->plainTextToken];
        }));
    }

    private function linked(User $user, PersonalAccessToken $appToken): ?Location
    {
        return Location::query()->where('user_id', $user->id)->where('app_token_id', $appToken->id)->first();
    }

    private function relinked(User $user, PersonalAccessToken $appToken): ?Location
    {
        $location = Location::query()
            ->where('user_id', $user->id)
            ->where('type', LocationType::Mobile->value)
            ->where('mobile_source', MobileSource::App->value)
            ->where('label', Str::limit($appToken->name, 80, ''))
            ->where(fn (Builder $query) => $query->whereNull('app_token_id')->orWhere('app_token_id', '!=', $appToken->id))
            ->orderByRaw('app_token_id is null desc')
            ->orderBy('id')
            ->first();

        if ($location === null) {
            return null;
        }

        if ($location->app_token_id !== null) {
            PersonalAccessToken::query()->where('parent_token_id', $location->app_token_id)->delete();
        }

        $location->forceFill(['app_token_id' => $appToken->id])->save();

        return $location;
    }

    private function relinkedAtLimit(User $user, PersonalAccessToken $appToken): ?Location
    {
        if ($user->canCreatePhoneLocation()) {
            return null;
        }

        $candidates = $this->unlinkedAppLocations($user)->limit(2)->get();

        if ($candidates->count() !== 1) {
            return null;
        }

        $location = $candidates->first();
        $location->forceFill(['app_token_id' => $appToken->id])->save();

        return $location;
    }

    /**
     * @return Builder<Location>
     */
    private function unlinkedAppLocations(User $user): Builder
    {
        return Location::query()
            ->where('user_id', $user->id)
            ->where('type', LocationType::Mobile->value)
            ->where('mobile_source', MobileSource::App->value)
            ->whereNull('app_token_id');
    }

    private function created(User $user, PersonalAccessToken $appToken): Location
    {
        if (! $user->canCreatePhoneLocation()) {
            throw new LocationLimitReached('The phone-location allowance of the tier is used up.');
        }

        $location = new Location([
            'user_id' => $user->id,
            'label' => Str::limit($appToken->name, 80, ''),
            'type' => LocationType::Mobile,
            'mobile_source' => MobileSource::App,
            'mobile_update_interval_minutes' => 5,
        ]);
        $location->forceFill(['app_token_id' => $appToken->id])->save();

        return $location;
    }
}

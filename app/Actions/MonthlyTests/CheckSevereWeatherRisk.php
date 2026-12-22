<?php

namespace App\Actions\MonthlyTests;

use App\Actions\Weather\LocationsInOutlookAreas;
use App\Enums\OutlookCategory;
use App\Enums\SevereWeatherRisk;
use App\Models\User;

/**
 * Checks an account's located places against today's SPC Day 1 categorical outlook, at or above the account's chosen
 * category. An account with no located place has nothing to check and is Clear.
 */
class CheckSevereWeatherRisk
{
    public function __construct(private readonly LocationsInOutlookAreas $locationsInArea) {}

    /**
     * @param  array<string, mixed>  $outlooks  the result of FetchSpcOutlooks
     */
    public function __invoke(User $user, array $outlooks): SevereWeatherRisk
    {
        $locations = $user->locations()->whereNotNull('lat')->whereNotNull('lng')->get();

        if ($locations->isEmpty()) {
            return SevereWeatherRisk::Clear;
        }

        $areas = $outlooks['day_1']['layers']['cat'] ?? null;

        if (! is_array($areas)) {
            return SevereWeatherRisk::Unknown;
        }

        $threshold = (OutlookCategory::tryFrom((string) $user->monthly_test_risk) ?? OutlookCategory::Slight)->rank();

        foreach ($areas as $area) {
            if (OutlookCategory::fromLabel($area['label'])->rank() >= $threshold
                && ($this->locationsInArea)($area['geometry'], $locations) !== []) {
                return SevereWeatherRisk::Severe;
            }
        }

        return SevereWeatherRisk::Clear;
    }
}

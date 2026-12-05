<?php

namespace App\Actions\Alerts;

use App\Enums\AlertCategory;
use App\Models\DeliveryLog;
use App\Models\User;

/**
 * The alert categories present in the subscriber's app feed (DeliveryLog::scopeInAppFeed()), for the app's filter
 * chips, in the order AlertCategory declares them. A row with no category or an unknown one adds nothing.
 */
class ListAppAlertCategories
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function __invoke(User $user): array
    {
        $present = DeliveryLog::query()
            ->where('user_id', $user->id)
            ->inAppFeed()
            ->distinct()
            ->toBase()
            ->pluck('category')
            ->all();

        return collect(AlertCategory::cases())
            ->filter(fn (AlertCategory $category): bool => in_array($category->value, $present, true))
            ->map(fn (AlertCategory $category): array => ['value' => $category->value, 'label' => $category->label()])
            ->values()
            ->all();
    }
}

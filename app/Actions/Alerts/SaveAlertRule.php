<?php

namespace App\Actions\Alerts;

use App\Enums\AlertCategory;
use App\Enums\MatchingMode;
use App\Enums\MessageBodyStyle;
use App\Enums\PushSoundKind;
use App\Enums\Tier;
use App\Exceptions\AlertRuleLimitReached;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\Product;
use App\Models\User;
use App\Support\AlertRuleFormUnits;
use App\Support\OutlookGraphicKey;
use App\Support\PushSounds;
use App\Support\SpcWpcRiskLevels;
use App\Support\Units;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Persists an alert rule the way the dashboard's Create and Edit pages always have, for both the
 * dashboard and the mobile API: the user's units become the stored imperial values (without
 * drifting an untouched number), SPC & WPC risk levels are stored per product, columns that belong to
 * another category are cleared, and the product, location and channel pivots are synced.
 * Validation stays with the caller (the form's field rules, or SaveAlertRuleRequest).
 *
 * Input uses the dashboard form's keys, in the user's units (see the keys read below). A
 * product-based rule matches each product by that product's own settings (the pivot's mode, WFO
 * and zones, and `alert_rule_product_location`): they come from `product_settings`, or from the
 * flat `product_ids` with `matching_mode`, `location_ids`, `wfo` and `county_zone_codes`, which
 * apply to every product. The rule's own `matching_mode`, `wfo`, `county_zone_codes` and
 * `alert_rule_location` are no longer written for such a rule. An SPC & WPC product's risk levels
 * (the pivot's `risk_levels`) come from its entry's own `risk_levels`, else the flat `risk_levels`,
 * limited to the levels that product offers; the rule's own `risk_levels` holds their union for
 * older readers. An outlook report keeps its `delivery_time`, `report_mode` and an owner-scoped
 * `alert_rule_location` pivot from `location_ids`; every other category clears `report_mode` and
 * that pivot. Creating a rule at the owner's plan limit, or giving a Free owner a second outlook
 * report (by creating one or switching another rule to it), throws a ValidationException on
 * `category` (AlertRule's own hooks refuse the same on every other path). A stored product-based
 * rule saved with neither key keeps its products, their settings and its product-based columns as
 * stored.
 */
class SaveAlertRule
{
    /** The category-specific columns each category owns; every other one is cleared on save. */
    private const CATEGORY_COLUMNS = [
        'weather_alerts' => [],
        'spc_wpc' => ['risk_levels'],
        'threshold' => ['variable', 'direction', 'threshold_value', 'timeframe', 'location_id', 'delivery_time'],
        'daily_summary' => ['location_id', 'delivery_time'],
        'lightning' => ['location_id', 'radius_miles'],
        'outlook_report' => ['delivery_time', 'report_mode'],
    ];

    private const ALL_CATEGORY_COLUMNS = [
        'matching_mode', 'wfo', 'county_zone_codes', 'risk_levels', 'variable', 'direction',
        'threshold_value', 'timeframe', 'location_id', 'delivery_time', 'radius_miles', 'report_mode',
    ];

    private const CATEGORIES_WITH_PRODUCTS = ['weather_alerts', 'spc_wpc'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(User $user, array $data, ?AlertRule $rule = null): AlertRule
    {
        return app(CauserResolver::class)->withCauser($user, fn (): AlertRule => DB::transaction(function () use ($user, $data, $rule): AlertRule {
            $attributes = $this->attributes($user, $data, $rule);

            try {
                if ($rule === null) {
                    $rule = AlertRule::create($attributes);
                } else {
                    $rule->update($attributes);
                }
            } catch (AlertRuleLimitReached $exception) {
                throw ValidationException::withMessages(['category' => $exception->getMessage()]);
            }

            $this->syncRelations($rule, $data);

            return $rule->refresh();
        }));
    }

    /**
     * The columns to persist. Only keys the caller supplied are written, except that every
     * category-specific column the saved category does not own is set to null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function attributes(User $user, array $data, ?AlertRule $stored = null): array
    {
        $category = AlertCategory::from((string) ($data['category'] ?? $stored?->category?->value));

        if ($stored === null && ! $user->canCreateAlertRule()) {
            throw ValidationException::withMessages(['category' => AlertRuleLimitReached::limit($user->alertRuleLimit())->getMessage()]);
        }

        if ($category === AlertCategory::OutlookReport
            && ($stored === null || $stored->category !== AlertCategory::OutlookReport)
            && ! $user->canCreateOutlookReport()) {
            throw ValidationException::withMessages(['category' => AlertRuleLimitReached::outlook()->getMessage()]);
        }

        $owned = self::CATEGORY_COLUMNS[$category->value];
        $keepsProducts = $stored !== null && self::usesProducts($stored->category) && $this->keepsProducts($category, $data);

        $attributes = Arr::only($data, ['name', ...self::ALL_CATEGORY_COLUMNS]);
        $attributes['category'] = $category->value;

        foreach (['name'] as $optional) {
            if (array_key_exists($optional, $attributes) && ! filled($attributes[$optional])) {
                $attributes[$optional] = null;
            }
        }

        if ($keepsProducts) {
            $attributes = Arr::except($attributes, self::ALL_CATEGORY_COLUMNS);
        } else {
            foreach (self::ALL_CATEGORY_COLUMNS as $column) {
                if (! in_array($column, $owned, true)) {
                    $attributes[$column] = null;
                }
            }

            if ($category === AlertCategory::SpcWpc) {
                $attributes['risk_levels'] = collect($this->riskLevelsByProduct($category, $data, $this->productSettings($data) ?? [], $stored))
                    ->flatten()->unique()->values()->all();
            }
        }

        // An absent key keeps the stored schedule (older app builds never send it); the timed reports have none.
        if (! in_array($category, AlertSchedule::ELIGIBLE_CATEGORIES, true)) {
            $attributes['alert_schedule_id'] = null;
        } elseif (array_key_exists('alert_schedule_id', $data)) {
            $attributes['alert_schedule_id'] = $this->ownScheduleId($user, $data['alert_schedule_id']);
        }

        if (array_key_exists('push_sounds', $data)) {
            $attributes['push_sounds'] = $this->pushSounds($data['push_sounds']);
        }

        $attributes = [...$attributes, ...$this->messageCustomisation($user, $category, $data, $stored)];

        if ($stored === null) {
            $attributes['user_id'] = $user->id;
        }

        return AlertRuleFormUnits::toStorage($attributes, Units::for($user), $stored);
    }

    private function ownScheduleId(User $user, mixed $id): ?int
    {
        if (blank($id)) {
            return null;
        }

        if (! $user->alertSchedules()->whereKey((int) $id)->exists()) {
            throw ValidationException::withMessages(['alert_schedule_id' => 'Choose one of your schedules.']);
        }

        return (int) $id;
    }

    /**
     * Pivot syncs. A product-based rule's products, their settings and their own locations are
     * replaced together (left alone on the keep path); every other category has none. The
     * rule's own location list (`alert_rule_location`) is used only by an outlook report and is
     * emptied for every other category. A product's locations are only ever the rule
     * owner's own (others are dropped here as well as refused by validation). The channel list
     * always applies.
     *
     * @param  array<string, mixed>  $data
     */
    public function syncRelations(AlertRule $rule, array $data): void
    {
        DB::transaction(function () use ($rule, $data): void {
            if (! $this->keepsProducts($rule->category, $data)) {
                $settings = self::usesProducts($rule->category) ? ($this->productSettings($data) ?? []) : [];

                $riskLevels = $this->riskLevelsByProduct($rule->category, $data, $settings, $rule);

                $storedSubjects = DB::table('alert_rule_product')->where('alert_rule_id', $rule->id)->pluck('custom_subject_template', 'product_id');

                $storedWaits = DB::table('alert_rule_product')->where('alert_rule_id', $rule->id)->pluck('wait_for_graphic', 'product_id');
                $waits = $this->graphicWaits($data, $settings, $storedWaits->all());

                $rule->products()->sync(collect($settings)->mapWithKeys(fn (array $entry): array => [$entry['product_id'] => [
                    'matching_mode' => $entry['matching_mode'],
                    'wfo' => $entry['wfo'],
                    'county_zone_codes' => $entry['county_zone_codes'],
                    'risk_levels' => isset($riskLevels[$entry['product_id']]) ? json_encode($riskLevels[$entry['product_id']]) : null,
                    'custom_subject_template' => array_key_exists('custom_subject_template', $entry) ? $entry['custom_subject_template'] : ($storedSubjects[$entry['product_id']] ?? null),
                    'wait_for_graphic' => $waits[$entry['product_id']] ?? false,
                ]])->all());

                // Only the rule owner's own locations, whatever the caller validated.
                $ownedLocationIds = DB::table('locations')->where('user_id', $rule->user_id)
                    ->whereIn('id', collect($settings)->flatMap(fn (array $entry): array => $entry['location_ids'])->unique()->all())
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                DB::table('alert_rule_product_location')->where('alert_rule_id', $rule->id)->delete();
                DB::table('alert_rule_product_location')->insert(collect($settings)->flatMap(fn (array $entry): array => array_map(
                    fn (int $locationId): array => ['alert_rule_id' => $rule->id, 'product_id' => $entry['product_id'], 'location_id' => $locationId],
                    array_values(array_intersect($entry['location_ids'], $ownedLocationIds)),
                ))->all());

                $rule->locations()->sync($rule->category === AlertCategory::OutlookReport ? $this->ownedLocationIds($rule, $data['location_ids'] ?? []) : []);
            }

            $rule->notificationChannels()->sync($data['channel_ids'] ?? []);
        });
    }

    /**
     * Whether each watched product waits for its outlook graphic: the entry's own `wait_for_graphic`, else
     * the flat `graphic_wait_product_ids`, else what is stored (older clients send neither). Always false
     * for a product without a graphic.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, wait_for_graphic?: bool}>  $settings
     * @param  array<int, mixed>  $stored
     * @return array<int, bool>
     */
    private function graphicWaits(array $data, array $settings, array $stored): array
    {
        $flat = array_key_exists('graphic_wait_product_ids', $data)
            ? array_map(intval(...), (array) ($data['graphic_wait_product_ids'] ?? []))
            : null;
        $products = Product::query()->whereKey(array_column($settings, 'product_id'))->get(['id', 'code'])->keyBy('id');

        return collect($settings)->mapWithKeys(fn (array $entry): array => [
            $entry['product_id'] => OutlookGraphicKey::for($products->get($entry['product_id'])) !== null
                && ($entry['wait_for_graphic'] ?? ($flat === null
                    ? (bool) ($stored[$entry['product_id']] ?? false)
                    : in_array($entry['product_id'], $flat, true))),
        ])->all();
    }

    /**
     * The given location ids that belong to the rule's owner, de-duplicated, in the given order.
     *
     * @param  iterable<mixed>  $ids
     * @return list<int>
     */
    private function ownedLocationIds(AlertRule $rule, iterable $ids): array
    {
        $wanted = collect($ids)->filter(fn ($id): bool => is_numeric($id))->map(fn ($id): int => (int) $id)->unique()->values();
        $owned = DB::table('locations')->where('user_id', $rule->user_id)->whereIn('id', $wanted->all())->pluck('id')->map(fn ($id): int => (int) $id);

        return $wanted->intersect($owned)->values()->all();
    }

    /**
     * Each watched product's matching settings, as stored: `wfo` only for the WFO mode, the
     * county/zone codes (comma-joined) only for County/Zone, and the de-duplicated locations only
     * for the location-based modes. Built from `product_settings`, else from the flat
     * `product_ids` with one shared mode; null when the input carries neither (the keep path).
     *
     * @param  array<string, mixed>  $data
     * @return list<array{product_id: int, matching_mode: ?string, location_ids: list<int>, wfo: ?string, county_zone_codes: ?string, risk_levels: ?list<string>, custom_subject_template?: ?string, wait_for_graphic?: bool}>|null
     */
    public function productSettings(array $data): ?array
    {
        if (array_key_exists('product_settings', $data)) {
            $entries = collect($data['product_settings'] ?? []);
        } elseif (array_key_exists('product_ids', $data)) {
            $entries = collect($data['product_ids'] ?? [])->flatten()->map(fn ($id): array => [
                'product_id' => $id,
                'matching_mode' => $data['matching_mode'] ?? null,
                'location_ids' => $data['location_ids'] ?? [],
                'wfo' => $data['wfo'] ?? null,
                'county_zone_codes' => $data['county_zone_codes'] ?? null,
            ]);
        } else {
            return null;
        }

        return $entries
            ->filter(fn ($entry): bool => is_array($entry) && is_numeric($entry['product_id'] ?? null))
            ->unique(fn (array $entry): int => (int) $entry['product_id'])
            ->map(fn (array $entry): array => self::normaliseEntry($entry))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{product_id: int, matching_mode: ?string, location_ids: list<int>, wfo: ?string, county_zone_codes: ?string, risk_levels: ?list<string>, custom_subject_template?: ?string, wait_for_graphic?: bool}
     */
    private static function normaliseEntry(array $entry): array
    {
        $mode = MatchingMode::tryFrom((string) ($entry['matching_mode'] ?? ''));
        $usesLocations = in_array($mode, [MatchingMode::Location, MatchingMode::Polygon, MatchingMode::RiskArea], true);
        $codes = $mode === MatchingMode::CountyZone ? ($entry['county_zone_codes'] ?? null) : null;

        $subject = array_key_exists('custom_subject_template', $entry)
            ? ['custom_subject_template' => filled($entry['custom_subject_template']) ? trim((string) $entry['custom_subject_template']) : null]
            : [];

        $wait = isset($entry['wait_for_graphic']) ? ['wait_for_graphic' => (bool) $entry['wait_for_graphic']] : [];

        return [
            ...$subject,
            ...$wait,
            'product_id' => (int) $entry['product_id'],
            'matching_mode' => $mode?->value,
            'location_ids' => $usesLocations
                ? collect($entry['location_ids'] ?? [])->filter(fn ($id): bool => is_numeric($id))->map(fn ($id): int => (int) $id)->unique()->values()->all()
                : [],
            'wfo' => $mode === MatchingMode::Wfo && filled($entry['wfo'] ?? null) ? (string) $entry['wfo'] : null,
            'county_zone_codes' => is_array($codes) ? (filled($codes) ? implode(',', $codes) : null) : (filled($codes) ? (string) $codes : null),
            'risk_levels' => is_array($entry['risk_levels'] ?? null) ? SpcWpcRiskLevels::flatten($entry['risk_levels']) : null,
        ];
    }

    /**
     * The risk levels each watched product of an SPC & WPC rule keeps, by product id: the entry's own
     * `risk_levels`, else the flat (or per-category nested) `risk_levels` input applied to every product,
     * which is how an old client keeps working; either way limited to the levels that product offers, in
     * its option order. Empty for every other category.
     *
     * A flat-only save that repeats the stored levels (see storedRiskLevelsToKeep()) keeps each stored
     * product's own levels, so a client that only knows the flat list (the mobile editor sends it on every
     * save) cannot merge them by renaming the rule; only a product it adds takes the flat list.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, risk_levels: ?list<string>, custom_subject_template?: ?string}>  $settings
     * @return array<int, list<string>>
     */
    private function riskLevelsByProduct(?AlertCategory $category, array $data, array $settings, ?AlertRule $stored): array
    {
        if ($category !== AlertCategory::SpcWpc || $settings === []) {
            return [];
        }

        $shared = SpcWpcRiskLevels::flatten($data['risk_levels'] ?? []);
        $kept = $this->storedRiskLevelsToKeep($stored, $settings, $shared);
        $products = Product::query()->whereKey(array_column($settings, 'product_id'))->get(['id', 'risk_level_options'])->keyBy('id');

        return collect($settings)
            ->filter(fn (array $entry): bool => $products->has($entry['product_id']))
            ->mapWithKeys(fn (array $entry): array => [
                $entry['product_id'] => $kept[$entry['product_id']]
                    ?? SpcWpcRiskLevels::forProduct($products->get($entry['product_id']), $entry['risk_levels'] ?? $shared),
            ])
            ->all();
    }

    /**
     * The stored SPC & WPC rule's levels by product id, when the input names no product's own levels and
     * its flat list is, as a set, the union of the stored products' levels: the client is echoing back
     * what it read, not changing it. Empty otherwise (the flat list then applies to every product).
     *
     * @param  list<array{product_id: int, risk_levels: ?list<string>, custom_subject_template?: ?string}>  $settings
     * @param  list<string>  $shared
     * @return array<int, list<string>>
     */
    private function storedRiskLevelsToKeep(?AlertRule $stored, array $settings, array $shared): array
    {
        if ($stored === null || ! $stored->exists || $stored->category !== AlertCategory::SpcWpc
            || collect($settings)->contains(fn (array $entry): bool => $entry['risk_levels'] !== null)) {
            return [];
        }

        $storedLevels = $stored->products->mapWithKeys(fn (Product $product): array => [$product->id => $stored->riskLevelsFor($product->id)]);
        $union = $storedLevels->flatten()->unique()->sort()->values()->all();

        return $union === collect($shared)->unique()->sort()->values()->all() ? $storedLevels->all() : [];
    }

    /**
     * The keep path: a product-based rule saved with neither `product_settings` nor `product_ids`.
     *
     * @param  array<string, mixed>  $data
     */
    private function keepsProducts(AlertCategory $category, array $data): bool
    {
        return self::usesProducts($category) && $this->productSettings($data) === null;
    }

    private static function usesProducts(?AlertCategory $category): bool
    {
        return in_array($category?->value, self::CATEGORIES_WITH_PRODUCTS, true);
    }

    /**
     * The sounds to store: only known kinds with known sounds, null when none remain.
     *
     * @return array<string, string>|null
     */
    private function pushSounds(mixed $sounds): ?array
    {
        $kept = collect(is_array($sounds) ? $sounds : [])
            ->filter(fn (mixed $slug, mixed $kind): bool => PushSoundKind::tryFrom((string) $kind) !== null && is_string($slug) && PushSounds::isKnown($slug))
            ->all();

        return $kept === [] ? null : $kept;
    }

    /**
     * Message length, custom subject and template: paid tiers only (the dashboard hides them
     * from Free), and a template only for a category that supports one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function messageCustomisation(User $user, AlertCategory $category, array $data, ?AlertRule $stored): array
    {
        $attributes = [];

        if ($user->tier() !== Tier::Free) {
            if (array_key_exists('custom_subject_template', $data)) {
                $attributes['custom_subject_template'] = filled($data['custom_subject_template']) ? $data['custom_subject_template'] : null;
            }

            if (filled($data['message_body_style'] ?? null)) {
                $attributes['message_body_style'] = $data['message_body_style'];
            } elseif ($stored === null) {
                $attributes['message_body_style'] = MessageBodyStyle::Full->value;
            }

            if (array_key_exists('alert_template_id', $data)) {
                $attributes['alert_template_id'] = filled($data['alert_template_id']) ? $data['alert_template_id'] : null;
            }
        }

        if (! in_array($category->value, self::CATEGORIES_WITH_PRODUCTS, true)) {
            $attributes['alert_template_id'] = null;
        }

        return $attributes;
    }
}

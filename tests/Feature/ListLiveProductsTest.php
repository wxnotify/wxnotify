<?php

use App\Actions\Products\ListLiveProducts;
use App\Actions\Products\SearchProducts;
use App\Enums\ProductFamily;
use App\Models\IngestedProduct;
use App\Models\IngestedProductSegment;
use App\Models\Product;
use App\Support\LiveProductCategory;

function listLiveMake(array $attributes = [], ?ProductFamily $family = null): IngestedProduct
{
    if ($family !== null) {
        $attributes['product_id'] = Product::factory()->create(['family' => $family])->id;
    }

    return IngestedProduct::factory()->create($attributes);
}

test('it lists newest first, capped at the limit', function () {
    $old = listLiveMake(['received_at' => now()->subHours(3)]);
    $middle = listLiveMake(['received_at' => now()->subHours(2)]);
    $new = listLiveMake(['received_at' => now()->subHour()]);

    $rows = app(ListLiveProducts::class)(LiveProductCategory::cases(), 2);

    expect(array_column($rows, 'id'))->toBe([$new->id, $middle->id])
        ->and($rows[0])->toHaveKeys(['id', 'name', 'office', 'headline', 'issued_at', 'category', 'view_url'])
        ->not->toHaveKey('text');
});

test('test products, replays and untitled products are left out', function () {
    $real = listLiveMake();
    listLiveMake(['is_test' => true]);
    listLiveMake(['replay_of_id' => $real->id]);
    listLiveMake(['product_id' => null, 'awipsid' => ' ', 'ttaaii' => '']);

    expect(array_column(app(ListLiveProducts::class)(LiveProductCategory::cases(), 50), 'id'))->toBe([$real->id]);
});

test('the categories filter the list, Other holding the unclassified', function () {
    $warning = listLiveMake([], ProductFamily::Warning);
    $discussion = listLiveMake([], ProductFamily::ForecastDiscussion);
    $unclassified = listLiveMake(['product_id' => null, 'awipsid' => 'tafmob']);
    $ids = fn (array $categories) => array_column(app(ListLiveProducts::class)($categories, 50), 'id');

    expect($ids([LiveProductCategory::WarningsAndWatches]))->toBe([$warning->id])
        ->and($ids([LiveProductCategory::OutlooksAndDiscussions]))->toBe([$discussion->id])
        ->and($ids([LiveProductCategory::Other]))->toBe([$unclassified->id])
        ->and($ids([]))->toBe([]);
});

test('it can list only the products after an id, or find one', function () {
    $first = listLiveMake();
    $second = listLiveMake();
    $test = listLiveMake(['is_test' => true]);
    $action = app(ListLiveProducts::class);

    expect(array_column($action(LiveProductCategory::cases(), 100, $first->id), 'id'))->toBe([$second->id])
        ->and($action->find(LiveProductCategory::cases(), $second->id)['id'])->toBe($second->id)
        ->and($action->find(LiveProductCategory::cases(), $test->id))->toBeNull();
});

test('rows() builds the same row as the feed from products another query found', function () {
    $product = listLiveMake(['cccc' => 'ktbw'], ProductFamily::Warning);
    IngestedProductSegment::factory()->create(['ingested_product_id' => $product->id, 'product_id' => $product->product_id, 'position' => 0]);
    $action = app(ListLiveProducts::class);
    // The archive search loads only these columns and a product without its family.
    $found = app(SearchProducts::class)([])['products'];

    expect($action->rows($found))->toBe([$action->find(LiveProductCategory::cases(), $product->id)]);
});

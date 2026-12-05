<?php

use App\Enums\ProductFamily;
use App\Models\IngestedProduct;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->token = $this->user->createToken('iPhone', ['app'])->plainTextToken;
    $this->live = fn (string $query = '') => $this->withToken($this->token)->getJson('/api/v1/products/live'.$query);
});

test('it needs an app token', function () {
    $this->getJson('/api/v1/products/live')->assertUnauthorized();

    $beacon = $this->user->createToken('beacon', ['location'])->plainTextToken;
    $this->withToken($beacon)->getJson('/api/v1/products/live')->assertForbidden();
});

test('it lists the products in the documented shape, without the text', function () {
    $product = Product::factory()->create(['name' => 'Tornado Warning', 'family' => ProductFamily::Warning]);
    $ingested = IngestedProduct::factory()->create(['product_id' => $product->id, 'cccc' => 'ktbw', 'text' => 'SECRET-BULLETIN-BODY']);

    $response = ($this->live)()->assertOk();

    expect($response->json('data.0'))->toBe([
        'id' => $ingested->id,
        'name' => 'Tornado Warning',
        'office' => 'TBW',
        'headline' => null,
        'issued_at' => $ingested->fresh()->received_at->toIso8601String(),
        'category' => 'warnings_and_watches',
        'category_label' => 'Warnings & watches',
        'view_url' => $ingested->fresh()->viewUrl(),
    ])->and($response->getContent())->not->toContain('SECRET-BULLETIN-BODY');
});

test('it lists at most 50', function () {
    IngestedProduct::factory()->count(51)->create();

    ($this->live)()->assertOk()->assertJsonCount(50, 'data');
});

test('categories filter the list', function () {
    $warning = IngestedProduct::factory()->create(['product_id' => Product::factory()->create(['family' => ProductFamily::Warning])->id]);
    IngestedProduct::factory()->create(['product_id' => Product::factory()->create(['family' => ProductFamily::ForecastDiscussion])->id]);

    ($this->live)('?categories[]=warnings_and_watches')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $warning->id);
});

test('a bad category list is refused', function (string $query) {
    ($this->live)($query)->assertUnprocessable();
})->with([
    'unknown value' => '?categories[]=nope',
    'not a list' => '?categories=other',
    'nested' => '?categories[][]=other',
]);

test('the categories are listed even when there are no products', function () {
    ($this->live)()->assertOk()->assertExactJson([
        'data' => [],
        'meta' => ['categories' => [
            ['value' => 'warnings_and_watches', 'label' => 'Warnings & watches'],
            ['value' => 'outlooks_and_discussions', 'label' => 'Outlooks & discussions'],
            ['value' => 'other', 'label' => 'Other'],
        ]],
    ]);
});

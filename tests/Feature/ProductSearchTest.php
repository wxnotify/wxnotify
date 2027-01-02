<?php

use App\Filament\Dashboard\Pages\LiveWeather\Products;
use App\Filament\Dashboard\Pages\LiveWeather\ProductSearch;
use App\Models\IngestedProduct;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Livewire\livewire;

const PRODUCT_SEARCH_FAILED = 'WxNotify could not search products. Try again in a moment.';

beforeEach(function () {
    $this->freezeTime();
    Filament::setCurrentPanel('dashboard');
    $this->actingAs($this->user = User::factory()->create());

    $boundary = DB::raw("ST_SetSRID(ST_Multi(ST_GeomFromText('POLYGON((-73 40, -72 40, -72 41, -73 41, -73 40))')), 4269)");

    foreach ([['MOB', 'Mobile, AL'], ['BOU', 'Denver/Boulder, CO']] as [$cwa, $citystate]) {
        DB::table('cwa_boundaries')->insert(['wfo' => $cwa, 'cwa' => $cwa, 'citystate' => $citystate, 'lon' => -72.5, 'lat' => 40.9, 'boundary' => $boundary, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->discussion = Product::factory()->create(['name' => 'Area Forecast Discussion']);
    $this->warning = Product::factory()->create(['name' => 'Tornado Warning']);
});

function searchable(array $overrides = []): IngestedProduct
{
    return IngestedProduct::factory()->create([
        'cccc' => 'kmob', 'ttaaii' => 'fxus64', 'awipsid' => 'afdmob', 'received_at' => now()->subHour(),
        'product_id' => test()->discussion->id, ...$overrides,
    ]);
}

/** @return list<int> */
function searchedIds($component): array
{
    return array_column($component->get('results'), 'id');
}

test('a text search lists matches newest first and announces itself', function () {
    $older = searchable(['received_at' => now()->subHours(3)]);
    $newer = searchable();
    searchable(['awipsid' => 'torbou', 'product_id' => $this->warning->id]);

    $component = livewire(ProductSearch::class)->set('query', 'afd')->call('search')
        ->assertDispatched('product-search-showing', showing: true)
        ->assertDispatched('product-search-ran', q: 'afd', type: null, wfo: '', period: '', label: 'afd')
        ->assertSee('Back to live');

    expect(searchedIds($component))->toBe([$newer->id, $older->id]);
});

test('one character is too short and searches nothing', function () {
    searchable();

    livewire(ProductSearch::class)->set('query', 'a')->call('search')
        ->assertSee('Type at least 2 characters to search.')
        ->assertSet('showing', false)
        ->assertSet('results', [])
        ->assertNotDispatched('product-search-ran');
});

test('each filter narrows the search as soon as it changes, with no text needed', function (string $property, Closure $value, string $label) {
    $match = searchable(['cccc' => 'kbou', 'product_id' => null, 'awipsid' => 'torbou', 'received_at' => now()->subMinutes(5)]);
    $match->update(['product_id' => $this->warning->id]);
    searchable(['received_at' => now()->subDays(3)]);

    $component = livewire(ProductSearch::class)->set($property, $value($this))
        ->assertDispatched('product-search-ran', label: $label);

    expect(searchedIds($component))->toBe([$match->id]);
})->with([
    'type' => ['type', fn ($test) => $test->warning->id, 'Tornado Warning'],
    'office' => ['wfo', fn () => 'BOU', 'BOU'],
    'period' => ['period', fn () => 'day', 'Past 24 hours'],
]);

test('the label joins the text and every filter used', function () {
    searchable();

    livewire(ProductSearch::class)->set('query', 'afd')->set('wfo', 'MOB')->set('period', 'week')
        ->assertDispatched('product-search-ran', label: 'afd · MOB · Past 7 days');
});

test('an empty search with no filters returns to the live feed', function () {
    searchable();

    livewire(ProductSearch::class)->set('query', 'afd')->call('search')
        ->set('query', '')->call('search')
        ->assertDispatched('product-search-showing', showing: false)
        ->assertSet('showing', false)
        ->assertSet('results', []);
});

test('Show more adds the next page without repeats', function () {
    foreach (range(1, 26) as $minute) {
        searchable(['received_at' => now()->subMinutes($minute)]);
    }

    $component = livewire(ProductSearch::class)->set('query', 'afd')->call('search')->assertSee('Show more');
    expect(searchedIds($component))->toHaveCount(25);

    $component->call('loadMore')->assertDontSee('Show more');
    expect(array_unique(searchedIds($component)))->toHaveCount(26);
});

test('Back to live clears the text, filters and results', function () {
    searchable();

    livewire(ProductSearch::class)->set('query', 'afd')->set('wfo', 'MOB')->call('backToLive')
        ->assertDispatched('product-search-showing', showing: false)
        ->assertSet('query', '')->assertSet('wfo', '')->assertSet('period', '')->assertSet('type', null)
        ->assertSet('results', [])->assertSet('cursor', null);
});

test('a search with no matches says so', function () {
    livewire(ProductSearch::class)->set('query', 'zzzz')->call('search')
        ->assertSet('showing', true)
        ->assertSee('No products found.');
});

test('a recent search runs again with its filters', function () {
    $match = searchable();

    $component = livewire(ProductSearch::class)->call('runRecent', ['q' => 'afd', 'type' => null, 'wfo' => 'MOB', 'period' => 'day'])
        ->assertSet('query', 'afd')->assertSet('wfo', 'MOB')->assertSet('period', 'day');

    expect(searchedIds($component))->toBe([$match->id]);
});

test('a recent search that no longer makes sense gets a message, not an error', function (mixed $entry) {
    searchable();

    livewire(ProductSearch::class)->call('runRecent', $entry)
        ->assertOk()
        ->assertSee(PRODUCT_SEARCH_FAILED)
        ->assertSet('results', []);
})->with([
    'not a list of filters' => ['afd'],
    'unknown office' => [['q' => 'afd', 'wfo' => 'ZZZ']],
    'unknown period' => [['q' => 'afd', 'period' => 'decade']],
    'text as a list' => [['q' => ['afd']]],
]);

test('wildcard characters are searched as typed', function () {
    searchable();

    livewire(ProductSearch::class)->set('query', '%%')->call('search')->assertSee('No products found.');
});

test('a viewer over the search budget gets a message and no results', function () {
    searchable();

    foreach (range(1, 60) as $call) {
        RateLimiter::hit('product-search:'.$this->user->id, 60);
    }

    livewire(ProductSearch::class)->set('query', 'afd')->call('search')
        ->assertSee(PRODUCT_SEARCH_FAILED)
        ->assertSet('results', []);
});

test('a result links to its public page under the feed\'s rule, its name escaped', function () {
    config(['wxnotify.product_domain' => 'products.example.com']);
    $this->discussion->update(['name' => 'Area <b>Discussion</b>']);
    $product = searchable();

    livewire(ProductSearch::class)->set('query', 'afd')->call('search')
        ->assertSeeHtml('href="'.$product->fresh()->viewUrl().'" target="_blank" rel="noopener"')
        ->assertSee('Area &lt;b&gt;Discussion&lt;/b&gt;', false)
        ->assertDontSee('<b>Discussion</b>', false);
});

test('the product feed page carries the search above the feed, with this viewer\'s recents', function () {
    $html = livewire(Products::class)
        ->assertSeeHtmlInOrder(['data-product-search-box', 'data-category-chips'])
        ->html();

    expect($html)->toContain('wxProductRecents('.$this->user->id.')');
});

test('the Filters button shows how many filters are narrowing the search, even when they are closed', function () {
    searchable();

    livewire(ProductSearch::class)
        ->assertSeeHtml('data-filters-active="0"')
        ->call('runRecent', ['q' => 'afd', 'type' => null, 'wfo' => 'MOB', 'period' => 'day'])
        ->assertSet('filtersOpen', false)
        ->assertSeeHtml('data-filters-active="2"')
        ->assertSeeText('Filters (2)');
});

test('searching or opening the filters puts the recent searches away', function () {
    $html = livewire(ProductSearch::class)->html();

    expect($html)->toMatch('#<form[^>]*x-on:submit="open = false"#')
        ->toMatch('#<button[^>]*x-on:click="open = false"[^>]*data-filters-active#');
});

<?php

use App\Enums\OutlookGraphicStatus;
use App\Models\IngestedProduct;
use App\Models\OutlookGraphic;
use App\Models\Product;
use App\Models\User;
use App\Support\OutlookMapDisk;
use Illuminate\Support\Facades\Storage;

const OGP_PNG = "\x89PNG\r\n\x1a\nimage";

/** A Day 1 outlook with a public page, received the given number of minutes ago, with the graphic in the given state. */
function ogpBulletin(?OutlookGraphicStatus $status, int $minutesAgo = 1, array $attributes = []): IngestedProduct
{
    $bulletin = IngestedProduct::withoutEvents(fn () => IngestedProduct::factory()->create([
        'product_id' => Product::where('code', 'SPC.OUTLOOK')->sole()->id, 'awipsid' => 'swody1',
        'received_at' => now()->subMinutes($minutesAgo), 'view_slug' => 'outlook-'.fake()->unique()->numberBetween(1, 99999),
        ...$attributes,
    ]));

    if ($status !== null) {
        $graphic = OutlookGraphic::create([
            'ingested_product_id' => $bulletin->id, 'key' => 'day1', 'status' => $status, 'issued_at' => now(),
            'alerts_wait_until' => now(), 'check_until' => now(),
        ]);

        if ($status === OutlookGraphicStatus::Ready) {
            OutlookMapDisk::disk()->put("outlook-graphics/{$graphic->id}.png", OGP_PNG);
            $graphic->update(['path' => "outlook-graphics/{$graphic->id}.png", 'mime' => 'image/png']);
        }
    }

    return $bulletin;
}

beforeEach(fn () => Storage::fake('local'));

it('shows the graphic above the product text', function () {
    $bulletin = ogpBulletin(OutlookGraphicStatus::Ready);

    $this->get("/view-product/{$bulletin->view_slug}")->assertOk()
        ->assertSeeInOrder(['src="'.$bulletin->viewUrl().'/graphic"', 'Product text'], false)
        ->assertDontSee('has not posted the graphic')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
});

it('says the graphic is not posted yet and caches that page for a minute', function (?OutlookGraphicStatus $status) {
    $bulletin = ogpBulletin($status);

    $this->get("/view-product/{$bulletin->view_slug}")->assertOk()
        ->assertSee('SPC has not posted the graphic for this outlook yet.')
        ->assertDontSee('/graphic"', false)
        ->assertHeader('Cache-Control', 'max-age=60, public');
})->with(['being looked for' => [OutlookGraphicStatus::Waiting], 'not recorded yet' => [null]]);

it('shows neither graphic nor note on an older or ineligible outlook', function (?OutlookGraphicStatus $status, int $minutesAgo, array $attributes) {
    $bulletin = ogpBulletin($status, $minutesAgo, $attributes);

    $this->get("/view-product/{$bulletin->view_slug}")->assertOk()
        ->assertDontSee('SPC outlook graphic')
        ->assertDontSee('has not posted the graphic')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
})->with([
    'from before the feature' => [null, 200, []],
    'given up on' => [OutlookGraphicStatus::GaveUp, 200, []],
    'the areal outline' => [null, 1, ['awipsid' => 'ptsdy1']],
]);

it('serves the stored picture', function () {
    $bulletin = ogpBulletin(OutlookGraphicStatus::Ready);

    $response = $this->get("/view-product/{$bulletin->view_slug}/graphic")->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

    expect($response->getContent())->toBe(OGP_PNG)->and($response->headers->getCookies())->toBe([]);
});

it('is a 404 until there is a picture to serve', function (Closure $make) {
    $this->get('/view-product/'.$make().'/graphic')->assertNotFound()->assertHeader('Cache-Control', 'max-age=60, public');
})->with([
    'still waiting' => [fn (): string => ogpBulletin(OutlookGraphicStatus::Waiting)->view_slug],
    'file gone' => [function (): string {
        $bulletin = ogpBulletin(OutlookGraphicStatus::Ready);
        OutlookMapDisk::disk()->delete($bulletin->outlookGraphic->path);

        return $bulletin->view_slug;
    }],
    'no such product' => [fn (): string => 'nope'],
]);

it('gives the app the graphic address and pending flag', function (?OutlookGraphicStatus $status, Closure $expected) {
    $bulletin = ogpBulletin($status);
    $token = User::factory()->create()->createToken('Pixel 9', ['app'])->plainTextToken;

    $this->withToken($token)->getJson("/api/v1/products/{$bulletin->view_slug}")->assertOk()
        ->assertJsonPath('data.graphic', $expected($bulletin));
})->with([
    'ready' => [OutlookGraphicStatus::Ready, fn (IngestedProduct $b): array => ['url' => $b->viewUrl().'/graphic', 'animated' => false, 'pending' => false]],
    'waiting' => [OutlookGraphicStatus::Waiting, fn (): array => ['url' => null, 'animated' => false, 'pending' => true]],
    'given up' => [OutlookGraphicStatus::GaveUp, fn () => null],
]);

it('does not cache for good a page opened while the queue is behind', function () {
    $bulletin = ogpBulletin(null, 30);

    $this->get("/view-product/{$bulletin->view_slug}")->assertOk()
        ->assertDontSee('has not posted the graphic')
        ->assertHeader('Cache-Control', 'max-age=60, public');
});

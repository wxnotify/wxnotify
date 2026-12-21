<?php

use App\Actions\PlaceFiles\ManagePlaceFileLinks;
use App\Enums\PlaceFileKind;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('a link is issued once, stored only as a hash, and finds its user', function () {
    $user = User::factory()->create();

    $token = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);

    $row = (array) DB::table('users')->where('id', $user->id)->first();

    expect(strlen($token))->toBeGreaterThanOrEqual(40)
        ->and($row['place_file_places_token_hash'])->toBe(hash('sha256', $token))
        ->and(in_array($token, $row, true))->toBeFalse()
        ->and(app(ManagePlaceFileLinks::class)->userFor($token, PlaceFileKind::Places)?->id)->toBe($user->id)
        ->and(app(ManagePlaceFileLinks::class)->isActive($user->fresh(), PlaceFileKind::Places))->toBeTrue();
});

test('the two kinds never share a link', function () {
    $user = User::factory()->create();
    $places = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);
    $live = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Live);

    expect($places)->not->toBe($live)
        ->and(app(ManagePlaceFileLinks::class)->userFor($places, PlaceFileKind::Live))->toBeNull()
        ->and(app(ManagePlaceFileLinks::class)->userFor($live, PlaceFileKind::Places))->toBeNull()
        ->and(app(ManagePlaceFileLinks::class)->userFor($live, PlaceFileKind::Live)?->id)->toBe($user->id);
});

test('issuing again kills the old link', function () {
    $user = User::factory()->create();
    $old = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Live);
    $new = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Live);

    expect(app(ManagePlaceFileLinks::class)->userFor($old, PlaceFileKind::Live))->toBeNull()
        ->and(app(ManagePlaceFileLinks::class)->userFor($new, PlaceFileKind::Live)?->id)->toBe($user->id);
});

test('revoking turns the link off and leaves the other kind alone', function () {
    $user = User::factory()->create();
    $places = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);
    $live = app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Live);

    app(ManagePlaceFileLinks::class)->revoke($user, PlaceFileKind::Live);

    expect(app(ManagePlaceFileLinks::class)->userFor($live, PlaceFileKind::Live))->toBeNull()
        ->and(app(ManagePlaceFileLinks::class)->isActive($user->fresh(), PlaceFileKind::Live))->toBeFalse()
        ->and(app(ManagePlaceFileLinks::class)->userFor($places, PlaceFileKind::Places)?->id)->toBe($user->id);
});

test('an empty or unknown token finds nobody', function (string $token) {
    User::factory()->create();

    expect(app(ManagePlaceFileLinks::class)->userFor($token, PlaceFileKind::Places))->toBeNull();
})->with(['', 'nope', str_repeat('a', 64)]);

test('the hashes never appear when a user is serialised', function () {
    $user = User::factory()->create();
    app(ManagePlaceFileLinks::class)->issue($user, PlaceFileKind::Places);

    expect(array_keys($user->fresh()->toArray()))->not->toContain('place_file_places_token_hash');
});

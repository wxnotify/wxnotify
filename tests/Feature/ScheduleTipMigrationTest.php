<?php

use App\Models\DidYouKnow;
use Database\Seeders\DidYouKnowSeeder;

test('the outdated quiet hours tip is replaced on a seeded database', function () {
    $tip = DidYouKnow::query()->create([
        'body' => 'Setting up Quiet Hours on an alert rule doesn\'t block life-safety alerts for Nationwide, WFO, or Forecast Discussion rules — those always deliver, day or night.',
        'is_active' => false,
        'sort_order' => 2,
    ]);

    (require database_path('migrations/2026_12_22_200003_replace_quiet_hours_tip.php'))->up();

    expect($tip->refresh()->body)->toContain('schedule')
        ->and($tip->is_active)->toBeFalse()
        ->and(DidYouKnowSeeder::facts())->toContain($tip->body)
        ->and(collect(DidYouKnowSeeder::facts())->filter(fn (string $fact): bool => str_contains($fact, 'Quiet Hours')))->toBeEmpty();
});

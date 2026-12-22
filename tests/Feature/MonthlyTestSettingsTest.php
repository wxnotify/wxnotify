<?php

use App\Enums\MonthlyTestResult;
use App\Filament\Admin\Pages\AppSettings;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Settings\GeneralSettings;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

test('a new account and channel start with the defaults', function () {
    $channel = NotificationChannel::factory()->create();

    expect($channel->refresh()->monthly_test_enabled)->toBeFalse()
        ->and($channel->monthly_test_result)->toBeNull()
        ->and($channel->user->refresh()->monthly_test_time)->toBe('10:00')
        ->and($channel->user->monthly_test_risk)->toBe('slight')
        ->and(app(GeneralSettings::class)->monthly_test_weekday)->toBe(2);
});

test('staff can change the weekday and only a change is time-stamped', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(AppSettings::class)
        ->fillForm(['monthly_test_weekday' => 2])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(GeneralSettings::class)->refresh()->monthly_test_weekday_changed_at)->toBeNull();

    $this->freezeSecond();

    livewire(AppSettings::class)
        ->fillForm(['monthly_test_weekday' => 4])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(GeneralSettings::class)->refresh()->monthly_test_weekday)->toBe(4)
        ->and(app(GeneralSettings::class)->monthly_test_weekday_changed_at)->toBe(now()->toIso8601String());
});

test('every result has its label', function () {
    expect(array_map(fn (MonthlyTestResult $result): string => $result->label(), MonthlyTestResult::cases()))->toBe([
        'Sending',
        'Sent',
        'Failed',
        'Skipped due to severe weather',
        'Skipped: could not check the severe weather outlook',
        'Skipped: WxNotify was unavailable at the scheduled time',
        'Not sent',
    ]);
});

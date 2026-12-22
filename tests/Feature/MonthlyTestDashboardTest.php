<?php

use App\Actions\Channels\SetMonthlyTest;
use App\Enums\MonthlyTestResult;
use App\Filament\Dashboard\Resources\NotificationChannels\Pages\ListNotificationChannels;
use App\Models\NotificationChannel;
use App\Models\User;
use Filament\Facades\Filament;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('dashboard');
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->actingAs($this->user);
    $this->channel = NotificationChannel::factory()->for($this->user)->create();
});

test('turning the test on stamps the time, and turning it off keeps the last result', function () {
    $this->freezeSecond();

    app(SetMonthlyTest::class)($this->user, $this->channel, true);
    $this->channel->forceFill(['monthly_test_result' => MonthlyTestResult::Sent])->save();
    $enabledAt = $this->channel->monthly_test_enabled_at;
    $this->travel(1)->day();
    app(SetMonthlyTest::class)($this->user, $this->channel, true);

    expect($this->channel->refresh()->monthly_test_enabled_at->equalTo($enabledAt))->toBeTrue();

    app(SetMonthlyTest::class)($this->user, $this->channel, false);

    expect($this->channel->refresh()->monthly_test_enabled)->toBeFalse()
        ->and($this->channel->monthly_test_result)->toBe(MonthlyTestResult::Sent);
});

test('the list toggle turns the test on', function () {
    livewire(ListNotificationChannels::class)
        ->call('updateTableColumnState', 'monthly_test_enabled', (string) $this->channel->getKey(), true);

    expect($this->channel->refresh()->monthly_test_enabled)->toBeTrue()
        ->and($this->channel->monthly_test_enabled_at)->not->toBeNull();
});

test('turning it on without a timezone is refused with a message', function () {
    $this->user->update(['timezone' => null]);

    livewire(ListNotificationChannels::class)
        ->call('updateTableColumnState', 'monthly_test_enabled', (string) $this->channel->getKey(), true)
        ->assertNotified('Set your timezone in your profile first');

    expect($this->channel->refresh()->monthly_test_enabled)->toBeFalse();
});

test('another subscriber\'s channel cannot be toggled', function () {
    $other = NotificationChannel::factory()->create();

    expect(fn () => app(SetMonthlyTest::class)($this->user, $other, true))->toThrow(NotFoundHttpException::class)
        ->and($other->refresh()->monthly_test_enabled)->toBeFalse();
});

test('the list shows the last result and the reason', function () {
    $this->channel->forceFill(['monthly_test_result' => MonthlyTestResult::SkippedSevereWeather, 'monthly_test_result_at' => now()])->save();
    NotificationChannel::factory()->for($this->user)->create()
        ->forceFill(['monthly_test_result' => MonthlyTestResult::NotSent, 'monthly_test_detail' => 'This channel is not confirmed.', 'monthly_test_result_at' => now()])->save();

    livewire(ListNotificationChannels::class)
        ->assertSee('Skipped due to severe weather')
        ->assertSee('Not sent')
        ->assertSee('This channel is not confirmed.');
});

test('the edit form saves the checkbox and still renames', function () {
    livewire(ListNotificationChannels::class)
        ->callTableAction('edit', $this->channel, ['label' => 'Renamed', 'monthly_test_enabled' => true])
        ->assertHasNoTableActionErrors();

    expect($this->channel->refresh()->label)->toBe('Renamed')
        ->and($this->channel->monthly_test_enabled)->toBeTrue();
});

test('saving the settings stores the time and threshold and stamps only a change', function () {
    livewire(ListNotificationChannels::class)
        ->callAction('monthlyTestSettings', ['monthly_test_time' => '10:00', 'monthly_test_risk' => 'slight'])
        ->assertHasNoActionErrors();

    expect($this->user->refresh()->monthly_test_settings_changed_at)->toBeNull();

    livewire(ListNotificationChannels::class)
        ->callAction('monthlyTestSettings', ['monthly_test_time' => '18:30', 'monthly_test_risk' => 'enhanced'])
        ->assertHasNoActionErrors();

    expect($this->user->refresh()->monthly_test_time)->toBe('18:30')
        ->and($this->user->monthly_test_risk)->toBe('enhanced')
        ->and($this->user->monthly_test_settings_changed_at)->not->toBeNull();
});

test('general thunderstorms is not an offered threshold', function () {
    livewire(ListNotificationChannels::class)
        ->callAction('monthlyTestSettings', ['monthly_test_time' => '10:00', 'monthly_test_risk' => 'thunderstorm'])
        ->assertHasActionErrors(['monthly_test_risk']);
});

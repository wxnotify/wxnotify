<?php

use App\Enums\MonthlyTestResult;
use App\Models\NotificationChannel;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['timezone' => 'America/Chicago']);
    $this->token = $this->user->createToken('Pixel 9', ['app'])->plainTextToken;
    $this->channel = NotificationChannel::factory()->for($this->user)->create();
});

function monthlyTestCall($test, string $method, string $uri, array $body = [])
{
    app('auth')->forgetGuards();

    return $test->withToken($test->token)->json($method, $uri, $body);
}

test('turning the test on returns the channel with its monthly test', function () {
    monthlyTestCall($this, 'PUT', "/api/v1/channels/{$this->channel->id}/monthly-test", ['enabled' => true])
        ->assertOk()
        ->assertJsonPath('data.monthly_test', ['enabled' => true, 'result' => null, 'result_label' => null, 'detail' => null, 'at' => null]);

    expect($this->channel->refresh()->monthly_test_enabled)->toBeTrue();
});

test('the phone\'s own channel can be turned on', function () {
    $phone = NotificationChannel::factory()->mobilePush()->for($this->user)->create();

    monthlyTestCall($this, 'PUT', "/api/v1/channels/{$phone->id}/monthly-test", ['enabled' => true])->assertOk();

    expect($phone->refresh()->monthly_test_enabled)->toBeTrue();
});

test('the list carries the last result and still no destination secrets', function () {
    $this->freezeSecond();
    $this->channel->forceFill(['monthly_test_result' => MonthlyTestResult::NotSent, 'monthly_test_detail' => 'Not confirmed.', 'monthly_test_result_at' => now()])->save();

    $response = monthlyTestCall($this, 'GET', '/api/v1/channels')->assertOk()
        ->assertJsonPath('data.0.monthly_test', ['enabled' => false, 'result' => 'not_sent', 'result_label' => 'Not sent', 'detail' => 'Not confirmed.', 'at' => now()->toIso8601String()]);

    expect($response->getContent())->not->toContain('discord://');
});

test('another subscriber\'s channel is not found', function () {
    $other = NotificationChannel::factory()->create();

    monthlyTestCall($this, 'PUT', "/api/v1/channels/{$other->id}/monthly-test", ['enabled' => true])->assertNotFound();

    expect($other->refresh()->monthly_test_enabled)->toBeFalse();
});

test('an account without a timezone is told to set one', function () {
    $this->user->update(['timezone' => null]);

    monthlyTestCall($this, 'PUT', "/api/v1/channels/{$this->channel->id}/monthly-test", ['enabled' => true])
        ->assertStatus(409)
        ->assertExactJson(['error' => 'timezone_required', 'message' => 'Set your timezone in your WxNotify profile first.']);
});

test('the body needs a boolean', function (array $body) {
    monthlyTestCall($this, 'PUT', "/api/v1/channels/{$this->channel->id}/monthly-test", $body)->assertUnprocessable();
})->with(['missing' => [[]], 'a word' => [['enabled' => 'sometimes']]]);

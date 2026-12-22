<?php

use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->token = $this->user->createToken('Pixel 9', ['app'])->plainTextToken;
    $this->body = [
        'name' => 'Office hours', 'type' => 'active', 'send_tornado_warnings' => false,
        'days' => array_replace(array_fill_keys(range(1, 7), ['mode' => 'off']), [1 => ['mode' => 'hours', 'start' => '08:00', 'end' => '17:00']]),
    ];
});

function scheduleCall($test, string $method, string $uri, array $body = [], ?string $token = null)
{
    app('auth')->forgetGuards();

    return $test->withToken($token ?? $test->token)->json($method, $uri, $body);
}

test('a subscriber creates, lists, changes and deletes their schedules', function () {
    $id = scheduleCall($this, 'POST', '/api/v1/schedules', $this->body)
        ->assertCreated()
        ->assertJsonPath('data.days.1', ['mode' => 'hours', 'start' => '08:00', 'end' => '17:00'])
        ->assertJsonPath('data.days.2', ['mode' => 'off'])
        ->json('data.id');

    expect(Activity::where('subject_type', AlertSchedule::class)->sole()->causer_id)->toBe($this->user->id);

    AlertRule::factory()->for($this->user)->create(['name' => 'Office freeze', 'alert_schedule_id' => $id]);
    AlertSchedule::factory()->create();

    scheduleCall($this, 'GET', '/api/v1/schedules')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Office hours')
        ->assertJsonPath('data.0.type', 'active')
        ->assertJsonPath('data.0.send_tornado_warnings', false)
        ->assertJsonPath('data.0.alerts', ['Office freeze']);

    scheduleCall($this, 'PUT', "/api/v1/schedules/{$id}", [...$this->body, 'name' => 'Work'])->assertOk()->assertJsonPath('data.name', 'Work');

    scheduleCall($this, 'DELETE', "/api/v1/schedules/{$id}")
        ->assertConflict()
        ->assertExactJson(['error' => 'schedule_in_use', 'message' => 'This schedule is used by alerts. Change those alerts first.', 'alerts' => ['Office freeze']]);

    AlertRule::where('alert_schedule_id', $id)->delete();
    scheduleCall($this, 'DELETE', "/api/v1/schedules/{$id}")->assertNoContent();

    expect($this->user->alertSchedules()->count())->toBe(0);
});

test('bad hours come back on their day', function () {
    $body = $this->body;
    $body['days'][1]['end'] = '08:00';

    scheduleCall($this, 'POST', '/api/v1/schedules', $body)->assertUnprocessable()->assertJsonValidationErrorFor('days.1.end');
});

test('another subscriber\'s schedule cannot be changed or deleted', function () {
    $theirs = AlertSchedule::factory()->create();

    scheduleCall($this, 'PUT', "/api/v1/schedules/{$theirs->id}", $this->body)->assertNotFound();
    scheduleCall($this, 'DELETE', "/api/v1/schedules/{$theirs->id}")->assertNotFound();

    expect($theirs->refresh()->name)->toBe('Nights');
});

test('only an app token may use the schedule API', function () {
    $beacon = $this->user->createToken('beacon', ['location'])->plainTextToken;

    scheduleCall($this, 'GET', '/api/v1/schedules', [], $beacon)->assertForbidden();
});

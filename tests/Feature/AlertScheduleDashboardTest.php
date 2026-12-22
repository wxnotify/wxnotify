<?php

use App\Actions\Schedules\DeleteAlertSchedule;
use App\Actions\Schedules\SaveAlertSchedule;
use App\Exceptions\MaintenanceModeException;
use App\Exceptions\ScheduleInUse;
use App\Filament\Dashboard\Resources\AlertRules\Pages\ListAlertRules;
use App\Filament\Dashboard\Resources\AlertSchedules\AlertScheduleResource;
use App\Filament\Dashboard\Resources\AlertSchedules\Pages\ListAlertSchedules;
use App\Models\AlertRule;
use App\Models\AlertSchedule;
use App\Models\User;
use App\Settings\GeneralSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** @return array<string, mixed> */
function scheduleInput(array $monday = ['mode' => 'hours', 'start' => '08:00', 'end' => '17:00'], array $data = []): array
{
    return [
        'name' => 'Office hours', 'type' => 'active', 'send_tornado_warnings' => true,
        'days' => array_replace(array_fill_keys(range(1, 7), ['mode' => 'off']), [1 => $monday]),
        ...$data,
    ];
}

test('the page creates and edits a schedule, keeping times only on days that have hours', function () {
    livewire(ListAlertSchedules::class)
        ->callAction('create', scheduleInput(data: ['days' => [2 => ['mode' => 'all_day', 'start' => '01:00', 'end' => '02:00']] + scheduleInput()['days']]))
        ->assertHasNoActionErrors();

    $schedule = $this->user->alertSchedules()->sole();
    expect($schedule->days[1])->toEqual(['mode' => 'hours', 'start' => '08:00', 'end' => '17:00'])
        ->and($schedule->days[2])->toEqual(['mode' => 'all_day'])
        ->and($schedule->days[7])->toEqual(['mode' => 'off'])
        ->and(Activity::where('subject_type', AlertSchedule::class)->sole()->causer_id)->toBe($this->user->id);

    livewire(ListAlertSchedules::class)
        ->callAction(TestAction::make('edit')->table($schedule), ['name' => 'Work'])
        ->assertHasNoActionErrors();

    expect($schedule->refresh()->name)->toBe('Work')->and($schedule->days[1]['start'])->toBe('08:00');
});

test('hours that cannot be read are refused', function (array $monday, string $key) {
    try {
        app(SaveAlertSchedule::class)($this->user, scheduleInput($monday));
        $this->fail('The schedule was saved.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($key);
    }

    expect(AlertSchedule::count())->toBe(0);
})->with([
    'equal ends' => [['mode' => 'hours', 'start' => '08:00', 'end' => '08:00'], 'days.1.end'],
    'no start' => [['mode' => 'hours', 'end' => '17:00'], 'days.1.start'],
    'not a time' => [['mode' => 'hours', 'start' => '8am', 'end' => '17:00'], 'days.1.start'],
    'unknown mode' => [['mode' => 'sometimes'], 'days.1.mode'],
]);

test('a twenty-first schedule is refused', function () {
    AlertSchedule::factory()->count(20)->for($this->user)->create();

    expect(fn () => app(SaveAlertSchedule::class)($this->user, scheduleInput()))
        ->toThrow(ValidationException::class, 'You can have up to 20 schedules.')
        // Editing one of them is still fine.
        ->and(app(SaveAlertSchedule::class)($this->user, scheduleInput(), $this->user->alertSchedules()->first())->name)->toBe('Office hours');
});

test('a schedule in use is kept and the alerts are named', function () {
    $schedule = AlertSchedule::factory()->for($this->user)->create();
    AlertRule::factory()->for($this->user)->create(['name' => 'Office freeze', 'alert_schedule_id' => $schedule->id]);

    livewire(ListAlertSchedules::class)->callAction(TestAction::make('delete')->table($schedule))->assertNotified("Can't delete Nights");

    expect(fn () => app(DeleteAlertSchedule::class)($this->user, $schedule))
        ->toThrow(fn (ScheduleInUse $e) => expect($e->alertNames)->toBe(['Office freeze']))
        ->and($schedule->fresh())->not->toBeNull();
});

test('an unused schedule is deleted', function () {
    $schedule = AlertSchedule::factory()->for($this->user)->create();

    livewire(ListAlertSchedules::class)->callAction(TestAction::make('delete')->table($schedule));

    expect($schedule->fresh())->toBeNull();
});

test('another subscriber\'s schedule is neither listed nor writable', function () {
    $theirs = AlertSchedule::factory()->create();

    livewire(ListAlertSchedules::class)->assertCanNotSeeTableRecords([$theirs]);

    expect(fn () => app(SaveAlertSchedule::class)($this->user, scheduleInput(), $theirs))->toThrow(NotFoundHttpException::class)
        ->and(fn () => app(DeleteAlertSchedule::class)($this->user, $theirs))->toThrow(NotFoundHttpException::class)
        ->and($theirs->refresh()->name)->toBe('Nights');
});

test('maintenance mode blocks a save', function () {
    $settings = app(GeneralSettings::class);
    $settings->maintenance_mode = true;
    $settings->save();

    expect(fn () => app(SaveAlertSchedule::class)($this->user, scheduleInput()))->toThrow(MaintenanceModeException::class)
        ->and(AlertSchedule::count())->toBe(0);
});

test('the page shows why a schedule was refused, on create and on edit', function (array $input, string $field) {
    livewire(ListAlertSchedules::class)->callAction('create', $input)->assertHasActionErrors([$field]);

    $schedule = AlertSchedule::factory()->for($this->user)->create();

    livewire(ListAlertSchedules::class)->callAction(TestAction::make('edit')->table($schedule), $input)->assertHasActionErrors([$field]);

    expect(AlertSchedule::count())->toBe(1)->and($schedule->refresh()->name)->toBe('Nights');
})->with([
    'equal ends' => fn () => [scheduleInput(['mode' => 'hours', 'start' => '08:00', 'end' => '08:00']), 'days.1.end'],
    'active with every day off' => fn () => [scheduleInput(['mode' => 'off']), 'type'],
]);

test('a quiet schedule with every day off is allowed, since it holds nothing', function () {
    expect(app(SaveAlertSchedule::class)($this->user, scheduleInput(['mode' => 'off'], ['type' => 'quiet']))->exists)->toBeTrue();
});

test('the menu shows how many schedules the subscriber has', function () {
    $user = User::factory()->create();
    AlertSchedule::factory()->count(2)->for($user)->create();
    AlertSchedule::factory()->create();
    $this->actingAs($user);

    expect(AlertScheduleResource::getNavigationBadge())->toBe('2');
});

test('My Alerts lists each alert\'s schedule, and n/a where none is chosen', function () {
    $user = User::factory()->create();
    $schedule = AlertSchedule::factory()->for($user)->create(['name' => 'Office hours']);
    $scheduled = AlertRule::factory()->for($user)->create(['alert_schedule_id' => $schedule->id]);
    $unscheduled = AlertRule::factory()->for($user)->create();
    $this->actingAs($user);

    livewire(ListAlertRules::class)
        ->assertTableColumnStateSet('schedule.name', 'Office hours', $scheduled)
        ->assertTableColumnStateSet('schedule.name', null, $unscheduled)
        ->assertSee('n/a');
});

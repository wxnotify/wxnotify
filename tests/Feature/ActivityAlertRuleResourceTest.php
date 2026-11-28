<?php

use App\Filament\Admin\Resources\ActivityAlertRules\Pages\CreateActivityAlertRule;
use App\Filament\Admin\Resources\ActivityAlertRules\Pages\EditActivityAlertRule;
use App\Filament\Admin\Resources\ActivityAlertRules\Pages\ListActivityAlertRules;
use App\Models\ActivityAlertRule;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->staff = User::factory()->create(['is_staff' => true]);
    $this->actingAs($this->staff);
});

test('the list page no longer discloses unenforced activity types, since every remaining type is now wired', function () {
    livewire(ListActivityAlertRules::class)
        ->assertDontSee('not yet enforced');
});

test('a specific_users rule persists its attached users through the pivot', function () {
    $watched = User::factory()->create();

    livewire(CreateActivityAlertRule::class)
        ->fillForm([
            'name' => 'Account deletions',
            'scope' => 'specific_users',
            'users' => [$watched->id],
            'activity_types' => ['account_deleted'],
            'apprise_target' => 'slack://token/botname/channel',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = ActivityAlertRule::sole();

    expect($rule->scope->value)->toBe('specific_users')
        ->and($rule->users->pluck('id')->all())->toBe([$watched->id])
        ->and($rule->activity_types)->toBe(['account_deleted']);
});

test('an all_subscribers rule does not require any users attached', function () {
    livewire(CreateActivityAlertRule::class)
        ->fillForm([
            'scope' => 'all_subscribers',
            'activity_types' => ['account_deleted'],
            'apprise_target' => 'slack://token/botname/channel',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = ActivityAlertRule::sole();

    expect($rule->scope->value)->toBe('all_subscribers')
        ->and($rule->users)->toBeEmpty();
});

test('staff can edit an existing rule', function () {
    $rule = ActivityAlertRule::factory()->create(['name' => 'Old name']);

    livewire(EditActivityAlertRule::class, ['record' => $rule->getRouteKey()])
        ->fillForm(['name' => 'New name'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($rule->fresh()->name)->toBe('New name');
});

function sendTestMessage(): TestAction
{
    return TestAction::make('sendTestMessage')->schemaComponent('apprise_target');
}

test('the test button sends to the target typed on the create page, without saving a rule', function () {
    Http::fake();

    livewire(CreateActivityAlertRule::class)
        ->fillForm(['apprise_target' => '  slack://token/botname/channel  '])
        ->callAction(sendTestMessage())
        ->assertNotified('Test message sent');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request['urls'] === 'slack://token/botname/channel'
        && $request['title'] === 'WxNotify Activity Alert (test)'
        && $request['body'] === 'This is a test message from a WxNotify activity alert rule. No account activity happened.');
    expect(ActivityAlertRule::count())->toBe(0);
});

test('the test button on the edit page uses the typed target, not the saved one', function () {
    Http::fake();
    $rule = ActivityAlertRule::factory()->create(['apprise_target' => 'slack://saved/botname/channel']);

    livewire(EditActivityAlertRule::class, ['record' => $rule->getRouteKey()])
        ->fillForm(['apprise_target' => 'slack://typed/botname/channel'])
        ->callAction(sendTestMessage())
        ->assertNotified('Test message sent');

    Http::assertSent(fn (Request $request): bool => $request['urls'] === 'slack://typed/botname/channel');
    expect($rule->fresh()->apprise_target)->toBe('slack://saved/botname/channel');
});

test('the test button asks for a target before sending anything', function () {
    Http::fake();

    livewire(CreateActivityAlertRule::class)
        ->fillForm(['apprise_target' => '   '])
        ->callAction(sendTestMessage())
        ->assertNotified(
            Notification::make()->danger()->title('Test message failed')->body('Enter an Apprise target first.')
        );

    Http::assertNothingSent();
});

test('a target Apprise cannot deliver to is reported as a failure', function (int $status) {
    Http::fake(['*' => Http::response('', $status)]);

    livewire(CreateActivityAlertRule::class)
        ->fillForm(['apprise_target' => 'slack://token/botname/channel'])
        ->callAction(sendTestMessage())
        ->assertNotified(
            Notification::make()->danger()->title('Test message failed')->body('Apprise did not deliver the message. Check the Apprise target.')
        );
})->with(['unusable URL' => 204, 'delivery failed' => 424, 'server error' => 500]);

test('an unreachable Apprise server is reported without logging or showing the target', function () {
    Http::fake(fn () => throw new ConnectionException('Failed for slack://secret-token/botname/channel'));
    Log::spy();

    livewire(CreateActivityAlertRule::class)
        ->fillForm(['apprise_target' => 'slack://secret-token/botname/channel'])
        ->callAction(sendTestMessage())
        ->assertNotified(
            Notification::make()->danger()->title('Test message failed')->body('WxNotify could not reach the Apprise server.')
        );

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context = []): bool => ! str_contains($message.json_encode($context), 'secret-token')
    );
});

<?php

use App\Filament\Admin\Widgets\UpdateAvailableWidget;
use App\Models\User;
use App\Settings\UpdateSettings;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;

use function Pest\Livewire\livewire;

const RELEASE_PAGE = 'https://github.com/wxnotify/wxnotify/releases/tag/v0.0.19';

function releaseFound(?string $latest, ?string $url = RELEASE_PAGE, bool $enabled = true): void
{
    $settings = app(UpdateSettings::class);
    $settings->update_check_enabled = $enabled;
    $settings->latest_release_version = $latest;
    $settings->latest_release_url = $url;
    $settings->save();
}

beforeEach(function () {
    config(['filament-feature-showcase.current' => '0.0.18']);

    $this->staff = User::factory()->create(['is_staff' => true]);
    $this->actingAs($this->staff);
});

test('a newer release is announced with a link to its notes', function () {
    releaseFound('0.0.19');

    expect(UpdateAvailableWidget::canView())->toBeTrue();

    livewire(UpdateAvailableWidget::class)
        ->assertSee('WxNotify v0.0.19 is available. You have v0.0.18.')
        ->assertSee('See what changed')
        ->assertSeeHtml('href="'.RELEASE_PAGE.'"')
        ->assertSeeHtml('target="_blank"')
        ->assertSeeHtml('rel="noopener noreferrer"');
});

test('the admin dashboard shows the notice above the other widgets', function () {
    releaseFound('0.0.19');

    $this->get('/admin')
        ->assertOk()
        ->assertSee('WxNotify v0.0.19 is available.');

    Filament::setCurrentPanel('admin');

    expect(array_values((new Dashboard)->getVisibleWidgets())[0])->toBe(UpdateAvailableWidget::class);
});

test('versions are compared as versions, not as strings', function () {
    config(['filament-feature-showcase.current' => '0.0.9']);
    releaseFound('0.0.10');

    expect(UpdateAvailableWidget::canView())->toBeTrue();
});

test('nothing is shown without a newer release', function (?string $latest) {
    releaseFound($latest);

    expect(UpdateAvailableWidget::canView())->toBeFalse();
})->with(['equal' => '0.0.18', 'older' => '0.0.17', 'none found' => null]);

test('nothing is shown when the check is turned off', function () {
    releaseFound('0.0.19', enabled: false);

    expect(UpdateAvailableWidget::canView())->toBeFalse();
});

test('nothing is shown to someone who is not staff', function () {
    releaseFound('0.0.19');
    $this->actingAs(User::factory()->create(['is_staff' => false]));

    expect(UpdateAvailableWidget::canView())->toBeFalse();
});

test('a page outside the WxNotify repository is not linked', function (?string $url) {
    releaseFound('0.0.19', $url);

    livewire(UpdateAvailableWidget::class)
        ->assertSee('WxNotify v0.0.19 is available.')
        ->assertDontSee('See what changed')
        ->assertDontSeeHtml('href=');
})->with([
    'another site' => 'https://example.com/wxnotify/wxnotify/',
    'another repository' => 'https://github.com/wxnotify/wxnotify-evil/releases',
    'no page' => null,
]);

test('dismissing hides that release for that admin only, until a newer one', function () {
    releaseFound('0.0.19');
    $this->staff->preferences = ['last_seen_version' => '0.0.18'];
    $this->staff->save();

    livewire(UpdateAvailableWidget::class)
        ->call('dismiss')
        ->assertDontSee('is available');

    expect($this->staff->fresh()->preferences)->toBe([
        'last_seen_version' => '0.0.18',
        'dismissed_update_version' => '0.0.19',
    ])->and(UpdateAvailableWidget::canView())->toBeFalse();

    $this->actingAs(User::factory()->create(['is_staff' => true]));
    expect(UpdateAvailableWidget::canView())->toBeTrue();

    $this->actingAs($this->staff->fresh());
    releaseFound('0.0.20');
    expect(UpdateAvailableWidget::canView())->toBeTrue();
});

test('dismissing the release notes keeps the dismissed update', function () {
    releaseFound('0.0.19');

    livewire(UpdateAvailableWidget::class)->call('dismiss');

    $this->post(route('filament-feature-showcase.dismiss'), ['version' => '0.0.18'])
        ->assertSuccessful();

    expect($this->staff->fresh()->preferences)->toEqual([
        'dismissed_update_version' => '0.0.19',
        'last_seen_version' => '0.0.18',
    ]);
});

<?php

use App\Enums\AnnouncementScope;
use App\Filament\Admin\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Admin\Resources\Announcements\Pages\ListAnnouncements;
use App\Filament\Dashboard\Widgets\AnnouncementsWidget;
use App\Models\Announcement;
use App\Models\User;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('dashboard');
    $this->subscriber = User::factory()->create();
    $this->actingAs($this->subscriber);
});

function welcomeAnnouncement(array $attributes = []): Announcement
{
    return Announcement::create([
        'title' => 'Welcome',
        'body' => 'Body',
        'type' => 'info',
        'scope' => 'new_subscribers',
        'is_active' => true,
        'is_dismissible' => true,
        ...$attributes,
    ]);
}

test('an account created after a new subscribers announcement sees it', function () {
    $announcement = welcomeAnnouncement();
    $this->actingAs(User::factory()->create(['created_at' => $announcement->created_at->addMinute()]));

    expect(
        livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')
    )->toContain($announcement->id);
});

test('an account created in the same second as the announcement sees it', function () {
    $announcement = welcomeAnnouncement();
    $this->actingAs(User::factory()->create(['created_at' => $announcement->created_at]));

    expect(
        livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')
    )->toContain($announcement->id);
});

test('an account older than the announcement does not see it', function () {
    $announcement = welcomeAnnouncement();
    $this->actingAs(User::factory()->create(['created_at' => $announcement->created_at->subSecond()]));

    expect(
        livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')
    )->not->toContain($announcement->id);
});

test('an account with no creation date does not see it and the dashboard still loads', function () {
    $announcement = welcomeAnnouncement();
    $this->subscriber->forceFill(['created_at' => null])->saveQuietly();

    expect(
        livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')
    )->not->toContain($announcement->id);
});

test('editing the announcement does not change who sees it', function () {
    $announcement = welcomeAnnouncement();
    $this->actingAs(User::factory()->create(['created_at' => $announcement->created_at->addMinute()]));

    $this->travel(1)->day();
    $announcement->update(['title' => 'Welcome aboard']);

    expect(
        livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')
    )->toContain($announcement->id);
});

test('a new user can dismiss the welcome', function () {
    $announcement = welcomeAnnouncement();
    $this->actingAs(User::factory()->create(['created_at' => $announcement->created_at->addMinute()]));

    livewire(AnnouncementsWidget::class)->call('dismiss', $announcement->id);

    expect(
        livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')
    )->not->toContain($announcement->id);
});

test('a staff member can create a new subscribers announcement', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(CreateAnnouncement::class)
        ->fillForm([
            'title' => 'Welcome',
            'body' => 'Glad you are here.',
            'type' => 'info',
            'scope' => 'new_subscribers',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Announcement::where('title', 'Welcome')->sole()->scope)->toBe(AnnouncementScope::NewSubscribers);
});

test('the audience is offered with and without tiers', function (string $mode) {
    config(['wxnotify.mode' => $mode]);
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(CreateAnnouncement::class)
        ->assertFormFieldExists('scope', fn ($field): bool => array_key_exists('new_subscribers', $field->getOptions()));
})->with(['cloud', 'selfhost']);

test('the audience helper text explains who sees a new subscribers announcement', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(CreateAnnouncement::class)
        ->assertSee('Who sees this announcement.')
        ->fillForm(['scope' => 'new_subscribers'])
        ->assertSee('Only people whose accounts were created after this announcement see it.')
        ->assertDontSee('Who sees this announcement.');
});

test('the announcements table lists a new subscribers announcement', function () {
    $announcement = welcomeAnnouncement();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(ListAnnouncements::class)
        ->assertTableColumnFormattedStateSet('scope', 'New subscribers', $announcement);
});

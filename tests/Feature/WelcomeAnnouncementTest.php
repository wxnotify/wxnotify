<?php

use App\Enums\AnnouncementScope;
use App\Filament\Admin\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Admin\Resources\Announcements\Pages\EditAnnouncement;
use App\Filament\Admin\Resources\Announcements\Pages\ListAnnouncements;
use App\Filament\Dashboard\Pages\ConnectChannel;
use App\Filament\Dashboard\Resources\AlertRules\AlertRuleResource;
use App\Filament\Dashboard\Resources\Locations\LocationResource;
use App\Filament\Dashboard\Widgets\AnnouncementsWidget;
use App\Models\Announcement;
use App\Models\User;
use Filament\Facades\Filament;
use Marcelodelgado\Announcements\Enums\AnnouncementType;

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
        ->assertSee('Only people whose accounts are created after you add this announcement see it.')
        ->assertDontSee('Who sees this announcement.');
});

test('the audience helper text names the cutoff date when an older announcement is switched to new subscribers', function () {
    $announcement = welcomeAnnouncement(['scope' => 'all_subscribers']);
    $announcement->forceFill(['created_at' => '2026-03-05 14:09:30'])->saveQuietly();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(EditAnnouncement::class, ['record' => $announcement->id])
        ->fillForm(['scope' => 'new_subscribers'])
        ->assertSee('Only accounts created on or after Mar 5, 2026 14:09:30 UTC, when this announcement was created, see it.');
});

test('the announcements table lists a new subscribers announcement', function () {
    $announcement = welcomeAnnouncement();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));

    livewire(ListAnnouncements::class)
        ->assertTableColumnFormattedStateSet('scope', 'New subscribers', $announcement);
});

function actAsNewcomerTo(Announcement $announcement, array $attributes = []): void
{
    test()->actingAs(User::factory()->create([
        'created_at' => $announcement->created_at->addMinute(),
        ...$attributes,
    ]));
}

test('the welcome greets the user by name', function () {
    actAsNewcomerTo(welcomeAnnouncement(['title' => 'Welcome, {name}!', 'body' => 'Hi {name}']), ['name' => 'Alex Doe']);

    livewire(AnnouncementsWidget::class)
        ->assertSee('Welcome, Alex Doe!')
        ->assertSee('Hi Alex Doe');
});

test('markdown links and line breaks render', function () {
    actAsNewcomerTo(welcomeAnnouncement(['body' => "[Add a location](/dashboard/locations/create)\nSecond line"]));

    livewire(AnnouncementsWidget::class)
        ->assertSeeHtml('<a href="/dashboard/locations/create">Add a location</a><br>'."\n".'Second line');
});

test('raw html and unsafe links are removed', function () {
    actAsNewcomerTo(welcomeAnnouncement(['body' => 'Hello <img src=x onerror=alert(1)> [bad](javascript:alert(2))']));

    livewire(AnnouncementsWidget::class)
        ->assertSee('Hello')
        ->assertDontSeeHtml('onerror')
        ->assertDontSeeHtml('javascript:alert');
});

test('a hostile name stays plain text', function () {
    $name = '<script>alert(1)</script> [x](https://evil.example) **bold**';
    actAsNewcomerTo(welcomeAnnouncement(['title' => 'Welcome, {name}!', 'body' => 'Hi {name}']), ['name' => $name]);

    livewire(AnnouncementsWidget::class)
        ->assertSee('Welcome, '.$name.'!')
        ->assertSee('Hi '.$name)
        ->assertDontSeeHtml('<script>alert')
        ->assertDontSeeHtml('href="https://evil.example"')
        ->assertDontSeeHtml('<strong>bold</strong>');
});

test('a name cannot break out of a link title', function () {
    actAsNewcomerTo(welcomeAnnouncement(['body' => '[x](/a "{name}")']), ['name' => '" onmouseover="alert(1)']);

    livewire(AnnouncementsWidget::class)
        ->assertSeeHtml('title="&quot; onmouseover=&quot;alert(1)"')
        ->assertDontSeeHtml('onmouseover="alert');
});

test('a name never becomes a link target', function () {
    actAsNewcomerTo(welcomeAnnouncement(['body' => '[x]({name})']), ['name' => 'javascript:alert(1)']);

    livewire(AnnouncementsWidget::class)
        ->assertSeeHtml('>x</a>')
        ->assertDontSeeHtml('href="javascript:');
});

test('other audiences stay plain text', function () {
    welcomeAnnouncement(['scope' => 'all_subscribers', 'title' => 'Hello {name}', 'body' => '**{name}** [a](/b)']);

    livewire(AnnouncementsWidget::class)
        ->assertSee('Hello {name}')
        ->assertSee('**{name}** [a](/b)')
        ->assertDontSeeHtml('href="/b"');
});

test('the message helper text explains links and the name for new subscribers only', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->create(['is_staff' => true]));
    $helperText = "Supports Markdown links, such as [Add a location](/dashboard/locations/create). {name} in the title or message becomes the person's name.";

    livewire(CreateAnnouncement::class)
        ->assertDontSee($helperText)
        ->fillForm(['scope' => 'new_subscribers'])
        ->assertSee($helperText);
});

test('the card view stays outside every path the dashboard theme scans', function () {
    $themeDirectory = resource_path('css/filament/dashboard');
    preg_match_all('/@source\s+[\'"]([^\'"]+)[\'"]/', file_get_contents($themeDirectory.'/theme.css'), $matches);

    $view = (new ReflectionClass(AnnouncementsWidget::class))->getDefaultProperties()['view'];
    $viewPath = view()->getFinder()->find($view);

    $scannedBy = array_values(array_filter($matches[1], function (string $source) use ($themeDirectory, $viewPath): bool {
        $path = $themeDirectory.'/'.$source;

        do {
            $path = preg_replace('#/(?!\.\./)[^/]+/\.\./#', '/', $path, 1, $collapsed);
        } while ($collapsed > 0);

        $pattern = strtr(preg_quote($path, '#'), ['/\*\*/' => '/(?:.*/)?', '\*\*' => '.*', '\*' => '[^/]*']);

        return preg_match('#^'.$pattern.'(?:/.*)?$#', $viewPath) === 1;
    }));

    expect($matches[1])->not->toBeEmpty()
        ->and($scannedBy)->toBe([]);
});

test('the upgrade adds one default welcome announcement', function () {
    $announcement = Announcement::where('scope', 'new_subscribers')->sole();

    expect($announcement)
        ->title->toBe('Welcome to '.config('app.name').', {name}!')
        ->body->toBe(<<<'MARKDOWN'
            Thanks for signing up. Here is how to start getting alerts:

            1. [Add a location](/dashboard/locations/create)
            2. [Connect a notification channel](/dashboard/connect-channel)
            3. [Create your first alert](/dashboard/alert-rules/create)
            MARKDOWN)
        ->type->toBe(AnnouncementType::Success)
        ->is_active->toBeTrue()
        ->is_dismissible->toBeTrue()
        ->starts_at->toBeNull()
        ->expires_at->toBeNull()
        ->created_at->not->toBeNull();
});

test('a new user sees the default welcome with its three links', function () {
    $announcement = Announcement::where('scope', 'new_subscribers')->sole();
    actAsNewcomerTo($announcement, ['name' => 'Alex Doe']);

    livewire(AnnouncementsWidget::class)
        ->assertSee('Welcome to '.config('app.name').', Alex Doe!')
        ->assertSeeHtml('href="/dashboard/locations/create"')
        ->assertSeeHtml('href="/dashboard/connect-channel"')
        ->assertSeeHtml('href="/dashboard/alert-rules/create"');
});

test('the default welcome links point at real pages', function (string $link, Closure $pageUrl) {
    expect(Announcement::where('scope', 'new_subscribers')->sole()->body)->toContain("]({$link})")
        ->and(parse_url($pageUrl(), PHP_URL_PATH))->toBe($link);
})->with([
    'add a location' => ['/dashboard/locations/create', fn (): string => LocationResource::getUrl('create', panel: 'dashboard')],
    'connect a channel' => ['/dashboard/connect-channel', fn (): string => ConnectChannel::getUrl(panel: 'dashboard')],
    'create an alert' => ['/dashboard/alert-rules/create', fn (): string => AlertRuleResource::getUrl('create', panel: 'dashboard')],
]);

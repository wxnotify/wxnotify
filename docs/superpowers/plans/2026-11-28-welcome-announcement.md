# Welcome Announcement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** New users see an editable welcome announcement with suggested next steps on the web dashboard until they dismiss it.

**Architecture:** A new `NewSubscribers` announcement audience, visible to users whose `created_at` is at or after the announcement's. Only that audience renders Markdown and `{name}`, through two methods on `App\Models\Announcement` and an app-owned copy of the package's widget view. A data migration adds the default announcement once.

**Tech Stack:** Laravel 13, PHP 8.4, Filament v5, Pest, `marcelodelgado/filament-announcements`, CommonMark (`Str::markdown`).

**Spec:** `docs/superpowers/specs/2026-11-28-welcome-announcement-design.md`

## Global Constraints

- No new dependencies. No new columns.
- Audience label: `New subscribers`; stored value: `new_subscribers`. Offered with and without tiers.
- Markdown and `{name}` apply only to `NewSubscribers`. Other audiences display exactly as now.
- Markdown: raw HTML stripped, unsafe links not allowed, single line breaks shown as line breaks.
- A name is always shown as plain text. It never adds formatting, links or HTML.
- The default announcement is added once by a migration; no later code re-creates or rewrites it.
- Web dashboard only. No API or mobile changes.
- Tests run in the container: `docker compose exec -T front-end php artisan test --compact <files>`.
- Format: `docker compose exec -T front-end vendor/bin/pint --dirty --format agent`.
- Read the matching `.ai/rules` files (`filament.md`, `models.md`, `feature.md`) before editing.
- Commit locally on `main`. Do not push.
- New test file `tests/Feature/WelcomeAnnouncementTest.php` is in the global namespace: any helper in it needs a name no other test file uses (`AnnouncementsWidgetTest.php` already defines `makeAnnouncement`). Create it with `php artisan make:test --pest WelcomeAnnouncementTest --no-interaction`. Its helper is `welcomeAnnouncement(array $attributes = []): Announcement`, an active, dismissible `info` announcement with scope `new_subscribers`; its `beforeEach` sets the `dashboard` panel, creates `$this->subscriber` and acts as them. Admin form and table tests set the `admin` panel and act as a staff user inside the test.

## Review Focus

- A user whose name is `javascript:alert(1)` with a body such as `[x]({name})`: the name must never become a link target. (Task 2)
- A user row with no `created_at`: the dashboard loads and does not show the welcome. (Task 1)
- The admin Announcements list with a New subscribers row: it renders (the Audience column's `match` has no default arm). (Task 1)
- An account created in the same second as the announcement: it sees it. (Task 1)
- An admin edits the welcome announcement later: users who joined between its creation and the edit still see it. (Task 1)

---

### Task 1: The "New subscribers" audience

**Files:**
- Modify: `app/Enums/AnnouncementScope.php`, `app/Models/Announcement.php`, `app/Filament/Admin/Resources/Announcements/Schemas/AnnouncementForm.php`, `app/Filament/Admin/Resources/Announcements/Tables/AnnouncementsTable.php`
- Test: `tests/Feature/WelcomeAnnouncementTest.php` (new)

**Interfaces:**
- Produces: `AnnouncementScope::NewSubscribers` (`'new_subscribers'`, label `New subscribers`, declared second, after `AllSubscribers`); `Announcement::visibleToUser($user)` includes it.

- [ ] **Step 1: Write the failing tests**

For the visibility tests, create the announcement, then set the user's `created_at` relative to `$announcement->created_at` through the factory, act as that user, and read `livewire(AnnouncementsWidget::class)->instance()->getAnnouncements()->pluck('id')`.

- `an account created after a new subscribers announcement sees it` (`created_at->addMinute()`: contains)
- `an account created in the same second as the announcement sees it` (`created_at` equal: contains)
- `an account older than the announcement does not see it` (`created_at->subSecond()`: not contains)
- `an account with no creation date does not see it and the dashboard still loads` (`forceFill(['created_at' => null])->saveQuietly()`: no exception, not contains)
- `editing the announcement does not change who sees it` (user created a minute after the announcement; `$this->travel(1)->day()`; update the title: still contains)
- `a new user can dismiss the welcome` (call `dismiss`: not contains)
- `a staff member can create a new subscribers announcement` (`CreateAnnouncement` with `'scope' => 'new_subscribers'`: no form errors; stored scope is `AnnouncementScope::NewSubscribers`)
- `the audience is offered with and without tiers` (dataset over cloud and `selfhost` mode, set the way `tests/Feature/SelfHostAdminUiTest.php` does; `assertFormFieldExists('scope', fn ($field) => array_key_exists('new_subscribers', $field->getOptions()))`)
- `the announcements table lists a new subscribers announcement` (`ListAnnouncements`: `assertTableColumnFormattedStateSet('scope', 'New subscribers', $announcement)`)

- [ ] **Step 2: Run and watch them fail**

Run: `docker compose exec -T front-end php artisan test --compact tests/Feature/WelcomeAnnouncementTest.php`
Expected: FAIL (`"new_subscribers" is not a valid backing value`).

- [ ] **Step 3: Implement**

- Enum case and `label()` arm.
- `scopeVisibleToUser`: one more `orWhere` branch: scope is `NewSubscribers` and the announcement's `created_at <= $user->created_at`. When the user's `created_at` is null the branch must match nothing. (A bare `when()` that skips the date condition would match everything, and `where(..., '<=', null)` throws.)
- Table: add the `NewSubscribers => $state->label()` arm.
- Form: the `scope` field's helper text becomes a closure (the field is already `->live()`): for `new_subscribers` it is `Only people whose accounts were created after this announcement see it.`, otherwise `Who sees this announcement.`

- [ ] **Step 4: Run the tests**

Run: the command from Step 2, plus `tests/Feature/AnnouncementResourceTest.php tests/Feature/AnnouncementsWidgetTest.php tests/Feature/SelfHostAdminUiTest.php`
Expected: all PASS.

- [ ] **Step 5: Format and commit** — `Announcements: add a New subscribers audience`

---

### Task 2: Links and the user's name

**Files:**
- Modify: `app/Models/Announcement.php`, `app/Filament/Dashboard/Widgets/AnnouncementsWidget.php`, `app/Filament/Admin/Resources/Announcements/Schemas/AnnouncementForm.php`
- Create: `resources/views/filament/dashboard/widgets/announcements.blade.php`
- Test: `tests/Feature/WelcomeAnnouncementTest.php`

**Interfaces:**
- Consumes: `AnnouncementScope::NewSubscribers`, `welcomeAnnouncement()`.
- Produces: `Announcement::titleFor(User $user): string` and `Announcement::bodyHtmlFor(User $user): ?Illuminate\Support\HtmlString` (null for every other audience).

- [ ] **Step 1: Write the failing tests** (all through `livewire(AnnouncementsWidget::class)`)

- `the welcome greets the user by name`: subscriber named `Alex Doe`, title `Welcome, {name}!`, body `Hi {name}`; `assertSee('Welcome, Alex Doe!')`, `assertSee('Hi Alex Doe')`.
- `markdown links and line breaks render`: body `"[Add a location](/dashboard/locations/create)\nSecond line"`; `assertSeeHtml('<a href="/dashboard/locations/create">Add a location</a>')`, and the output has a `<br>` between the link and `Second line`.
- `raw html and unsafe links are removed`: body `Hello <img src=x onerror=alert(1)> [bad](javascript:alert(2))`; `assertDontSeeHtml('onerror')`, `assertDontSeeHtml('javascript:alert')`.
- `a hostile name stays plain text`: name `<script>alert(1)</script> [x](https://evil.example) **bold**`, `{name}` in title and body; `assertDontSeeHtml('<script>alert')`, `assertDontSeeHtml('href="https://evil.example"')`, `assertDontSeeHtml('<strong>bold</strong>')`, and `assertSee` of the whole name.
- `a name never becomes a link target`: name `javascript:alert(1)`, body `[x]({name})`; `assertDontSeeHtml('href="javascript:')`.
- `other audiences stay plain text`: scope `all_subscribers`, title `Hello {name}`, body `**{name}** [a](/b)`; `assertSee('Hello {name}')`, `assertSee('**{name}** [a](/b)')`, `assertDontSeeHtml('href="/b"')`.

- [ ] **Step 2: Run and watch them fail** — all but the last (it pins current behavior and passes already).

- [ ] **Step 3: Implement the two model methods**

- `titleFor`: for `NewSubscribers`, replace the literal `{name}` with `$user->name`; otherwise return `$this->title`. Blade escapes it.
- `bodyHtmlFor`: the order matters. Convert the **unchanged** body first, with `Str::markdown($this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]])`, **then** replace the literal `{name}` in the resulting HTML with `e($user->name)`. The name is never parsed as Markdown, and CommonMark percent-encodes braces in link targets, so a placeholder inside a URL is never replaced.

- [ ] **Step 4: Use them in the card**

- Copy `vendor/marcelodelgado/filament-announcements/resources/views/widgets/announcements-widget.blade.php` to the new view and set `protected string $view = 'filament.dashboard.widgets.announcements';` on the widget (update its docblock, which says the view is inherited).
- Change only two things: the heading prints `$announcement->titleFor(auth()->user())`; where `bodyHtmlFor(auth()->user())` is not null, the body wrapper is `<div class="prose prose-sm dark:prose-invert max-w-none">{{ $html }}</div>`; otherwise the existing wrapper and `<p class="whitespace-pre-wrap">` stay. Never `{!! !!}` and never `Blade::render`.
- Form: `body` gets a closure helper text, shown only for `new_subscribers`: `Supports Markdown links, such as [Add a location](/dashboard/locations/create). {name} in the title or message becomes the person's name.`

- [ ] **Step 5: Record the rule** with the Boost `record-rule` tool: glob `app/Models/Announcement.php`, title `New subscribers announcements: replace {name} only after Markdown conversion`, note giving the reason (names are subscriber input) and that the app's widget view is a copy of the package view, to be compared after a package upgrade.

- [ ] **Step 6: Run the tests** — Task 1's Step 4 command. Expected: all PASS.

- [ ] **Step 7: Format and commit** — `Announcements: links and the user's name for new subscribers`

---

### Task 3: The default welcome announcement

**Files:**
- Create: `database/migrations/<timestamp>_add_welcome_announcement.php` (`php artisan make:migration add_welcome_announcement --no-interaction`)
- Test: `tests/Feature/WelcomeAnnouncementTest.php`

**Interfaces:**
- Consumes: the `new_subscribers` value and `bodyHtmlFor()`.

- [ ] **Step 1: Write the failing tests**

Look the row up as `Announcement::where('scope', 'new_subscribers')->sole()` before creating any other. `RefreshDatabase` has already run the migration.

- `the upgrade adds one default welcome announcement`: `title` is `'Welcome to '.config('app.name').', {name}!'`; `body` is exactly the text below; `type` is `AnnouncementType::Success`; `is_active` and `is_dismissible` are true; `starts_at` and `expires_at` are null; `created_at` is not null.
- `a new user sees the default welcome with its three links`: a user created after the row sees `Welcome to <app name>, <their name>!` and `href` values `/dashboard/locations/create`, `/dashboard/connect-channel`, `/dashboard/alert-rules/create`.
- `the default welcome links point at real pages`: each of those three paths equals the path of `LocationResource::getUrl('create', panel: 'dashboard')`, `ConnectChannel::getUrl(panel: 'dashboard')` and `AlertRuleResource::getUrl('create', panel: 'dashboard')`.

- [ ] **Step 2: Run and watch them fail** (`No query results`).

- [ ] **Step 3: Write the migration**

`up()` inserts with `DB::table('announcements')`, so later model changes cannot break it: the values above, `scope` `new_subscribers`, `created_at`/`updated_at` `now()`. `down()` deletes every `new_subscribers` row, because the earlier code cannot read that value. Body, exactly:

```markdown
Thanks for signing up. Here is how to start getting alerts:

1. [Add a location](/dashboard/locations/create)
2. [Connect a notification channel](/dashboard/connect-channel)
3. [Create your first alert](/dashboard/alert-rules/create)
```

- [ ] **Step 4: Run the announcement tests** (Task 1's Step 4 command) **and `tests/Feature/AlertChartWidgetsTest.php`**. Expected: all PASS. The seeded row now exists in every test database; if an existing test fails only because of it, make that test independent of it and say so in the report.

- [ ] **Step 5: Format and commit** — `Add the default welcome announcement`

---

## After the tasks

- Full suite, 6 parallel processes in the app container.
- `npm run build`, then check the card in a browser in light and dark mode, using a new local test account (local app only): numbered list, visible links, dismiss.
- The local database needs `php artisan migrate`; ask first.
- Deploy note for the user: this release has a migration. Rolling back to an older version without running its `down()` leaves a row the old admin Announcements list cannot read.

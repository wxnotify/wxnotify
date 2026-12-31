# Subscriber Documentation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Five documentation pages for new subscribers, readable at `/kb` and opened in a slide-over from the screens they belong to.

**Architecture:** The installed Guava Knowledge Base plugin reads Markdown from `resources/kb/en/`. Resources and the New Channel page implement `HasKnowledgeBase`; the companion plugin renders the top-bar help button.

**Tech Stack:** Laravel 13, Filament 5.12, guava/filament-knowledge-base 3.3.2, Pest.

**Spec:** `docs/superpowers/specs/2026-12-30-subscriber-documentation-design.md`

## Global Constraints

- No new dependencies.
- Plain language, numbered steps, one screen or two per page. Screen labels copied exactly from the source.
- True on every install: no plan names, limits or prices; no promise of a channel type the owner may not have enabled.
- No personal data in examples (the repo is public).
- Screenshots were added afterwards, on request: `public/images/kb/`.
- Read `.ai/rules/index.md` and matching rules before editing (`providers-filament.md`, `filament.md`, `feature.md`); load the `filament-development` and `testing-best-practices` skills.
- `vendor/bin/pint --dirty --format agent` before each commit. Tests and Pint run in the `wxnotify-nextgen-front-end-1` container with `DB_HOST=pgsql`.
- Work on branch `subscriber-docs`. No push or merge without the owner's say.

## Review Focus

- Signed-out visitor opens `/kb/...`: sent to the dashboard sign-in, never an error page (Task 1 test).
- A help button naming a page that does not exist throws and takes the whole screen down: every listed screen must load (Task 2 test).
- App locale other than `en`: pages and screens still load, in English (Task 2 test).
- `/kb` with no page in the URL: lands on Getting started (Task 1 test).
- Links between pages lead to pages that exist (Task 1 test).

---

### Task 1: The documentation site and its five pages

**Files:**
- Create: `resources/kb/en/getting-started.md`, `adding-a-place.md`, `adding-a-channel.md`, `creating-an-alert.md`, `nothing-arrived.md`
- Modify: `app/Providers/Filament/KbPanelProvider.php`
- Test: `tests/Feature/SubscriberDocumentationTest.php`

**Interfaces:**
- Produces: page slugs equal to the file names above; documentation ids `getting-started`, `adding-a-place`, `adding-a-channel`, `creating-an-alert`, `nothing-arrived`; URL `/kb/{slug}`.

Each page has front matter `title` and `order` (1 to 5, in the order above). Titles: "Getting started", "Adding a place", "Adding a channel", "Creating an alert", "Nothing arrived?".

Read these before writing, and state only what they show:

| Page | Source | Must cover |
| --- | --- | --- |
| getting-started | the three pages below | Place, channel, alert: what each is, the order, links to the other pages |
| adding-a-place | `Locations/Schemas/LocationForm.php`, `resources/views/filament/forms/address-pinpoint.blade.php` | Name, Search for an address or place + Search button, Choose a match, moving the pin, Address, Timezone |
| adding-a-channel | `Pages/ConnectChannel.php`, `NotificationChannels/Tables/NotificationChannelsTable.php`, `app/Support/ChannelTypes/` | The three wizard steps, the confirmation code, sending a test, the monthly test |
| creating-an-alert | `AlertRules/Schemas/AlertRuleForm.php` | Products and matching, places, channels, schedule, saving |
| nothing-arrived | `app/Actions/Weather/MatchWeatherAlertRules.php`, `app/Support/Delivery/` | Each cause a subscriber can fix: unconfirmed or disabled channel, paused alert, channel or place not on the alert, schedule holding it, no matching product issued |

- [ ] **Step 1: Write the failing tests**

```php
it('shows each documentation page to a signed-in subscriber', function (string $slug, string $title) {
    $this->actingAs(User::factory()->create())->get("/kb/{$slug}")->assertOk()->assertSee($title);
})->with([
    ['getting-started', 'Getting started'], ['adding-a-place', 'Adding a place'],
    ['adding-a-channel', 'Adding a channel'], ['creating-an-alert', 'Creating an alert'],
    ['nothing-arrived', 'Nothing arrived?'],
]);

it('opens the documentation on Getting started', function () {
    $this->actingAs(User::factory()->create())->get('/kb')->assertRedirect(url('/kb/getting-started'));
});

it('sends a signed-out visitor to the dashboard sign-in', function () {
    $this->get('/kb/getting-started')->assertRedirect(route('filament.dashboard.auth.login'));
});

it('links only to documentation pages that exist', function () {
    foreach (glob(resource_path('kb/en/*.md')) as $file) {
        preg_match_all('#\]\(/kb/([a-z-]+)\)#', file_get_contents($file), $links);

        foreach ($links[1] as $slug) {
            expect(resource_path("kb/en/{$slug}.md"))->toBeFile();
        }
    }
});

it('names no plan or price', function () {
    foreach (glob(resource_path('kb/en/*.md')) as $file) {
        expect(file_get_contents($file))->not->toMatch('/\$\d|\b(Free|Plus|Pro) (plan|tier)\b/i');
    }
});
```

- [ ] **Step 2: Run them**

Run: `vendor/bin/pest tests/Feature/SubscriberDocumentationTest.php`
Expected: the page and `/kb` tests FAIL with 404.

- [ ] **Step 3: Configure the panel and write the five pages**

In `KbPanelProvider`: `KnowledgeBasePlugin::make('resources/kb')`, `->viteTheme('resources/css/filament/dashboard/theme.css')`, primary `Color::Blue`, `->brandName(generateBrandName())`, and remove `Dashboard::class` from `->pages()` if it takes the `/kb` URL. If the signed-out test errors instead of redirecting, override `redirectTo()` in a subclass of Filament's `Authenticate` used by this panel only; do not add `->login()` to it.

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/pest tests/Feature/SubscriberDocumentationTest.php`
Expected: PASS.

- [ ] **Step 5: Commit** (with the spec and this plan) — "Documentation: five pages for new subscribers"

### Task 2: Help buttons on the screens

**Files:**
- Modify: `app/Providers/Filament/DashboardPanelProvider.php` (companion plugin), `app/Filament/Dashboard/Resources/Locations/LocationResource.php`, `.../NotificationChannels/NotificationChannelResource.php`, `.../AlertRules/AlertRuleResource.php`, `app/Filament/Dashboard/Pages/ConnectChannel.php`
- Test: `tests/Feature/SubscriberDocumentationTest.php`

**Interfaces:**
- Consumes: the documentation ids from Task 1.
- Produces: each of the four classes implements `Guava\FilamentKnowledgeBase\Contracts\HasKnowledgeBase` with `public static function getDocumentation(): array`.

- [ ] **Step 1: Write the failing tests**

```php
it('offers the matching page on a screen', function (string $url, string $id) {
    $this->actingAs(User::factory()->create())->get($url)
        ->assertOk()
        ->assertSee("kb.{$id}", false);
})->with([
    'places' => ['/dashboard/locations', 'adding-a-place'],
    'new place' => ['/dashboard/locations/create', 'adding-a-place'],
    'channels' => ['/dashboard/notification-channels', 'adding-a-channel'],
    'new channel' => ['/dashboard/connect-channel', 'adding-a-channel'],
    'alerts' => ['/dashboard/alert-rules', 'creating-an-alert'],
    'new alert' => ['/dashboard/alert-rules/create', 'creating-an-alert'],
]);

it('offers no help page on other screens', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()->assertDontSee('kb.adding', false);
});

it('still loads a screen with help when the app locale is not English', function () {
    app()->setLocale('es');

    $this->actingAs(User::factory()->create())->get('/dashboard/locations')
        ->assertOk()
        ->assertSee('kb.adding-a-place', false);
});
```

Take the real URLs from `php artisan route:list --path=dashboard`; adjust the data set if a slug differs. Edit pages follow their resource and need no own case.

- [ ] **Step 2: Run them**

Run: `vendor/bin/pest tests/Feature/SubscriberDocumentationTest.php`
Expected: the six screen cases and the locale test FAIL (id not found in the page).

- [ ] **Step 3: Implement**

`getDocumentation()` returns the one id from the spec's table. Companion plugin: add `->modalPreviews()->slideOverPreviews()`.

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/pest tests/Feature/SubscriberDocumentationTest.php`, then the full suite: `vendor/bin/pest --parallel --processes=6`
Expected: PASS.

- [ ] **Step 5: Browser check** (`npm run build` if the theme changed; http://127.0.0.1:8080, developer quick-login)

Expected: the help button at the right of the top bar on the three screens and the wizard; the slide-over opens and closes; "Open documentation" reaches the page; `/kb` is styled and readable in light and dark.

- [ ] **Step 6: Commit** — "Documentation: help buttons on places, channels and alerts"

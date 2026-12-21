# Radar Place Files Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Serve GRLevelX-style placefiles (six public: SPC Days 1, 2, 3, 4-8, Mesoscale Discussions, watches; two private per subscriber: saved Places and Live position) for GR2Analyst, GRLevel3 and Supercell-Wx, with a dashboard page to manage the private links and a public page listing the six public URLs.

**Architecture:** Each file is rendered when requested by a small action that returns placefile text built with one shared `PlacefileWriter`. One controller serves the public files (cached briefly) and the private files (never cached, behind a hashed capability token). Two nullable token-hash columns on `users`; a Filament page issues, regenerates and revokes the links.

**Tech Stack:** Laravel 13, PHP 8.4, Pest, Filament v5 (dashboard panel), Livewire; existing `FetchSpcOutlooks`, `GetActiveMesoscaleDiscussions`, `GetLiveWarnings`, `SpcOutlookColors`.

**Spec:** `docs/superpowers/specs/2026-12-21-radar-place-files-design.md`

## Global Constraints

- Public URLs: `/place-files/{name}.txt`, `name` one of `spc-day1`, `spc-day2`, `spc-day3`, `spc-day48`, `spc-md`, `spc-watches`. Private: `/place-files/me/{token}/places.txt` and `/place-files/me/{token}/live.txt`. Public listing page: `/place-files` (no login).
- `RefreshSeconds`: outlooks 300, Mesoscale Discussions 120, watches 120, Places 600, Live 60.
- Public headers: `Cache-Control: public, max-age=60, s-maxage=120`; plus a 60-second application cache of the rendered text (`Cache::remember`). Private headers: `Cache-Control: private, no-store`, `X-Robots-Tag: noindex`, `Referrer-Policy: no-referrer`. Content-Type `text/plain; charset=utf-8` for every file.
- Tokens: two independent random tokens per user, at least 160 bits (`Str::random(40)` is 238 bits), stored only as a SHA-256 hash (`hash('sha256', $token)`, 64 hex chars) in `users.place_file_places_token_hash` and `users.place_file_live_token_hash` (nullable, unique). The plain link is shown once, when issued. An unknown token and a turned-off Live link both answer 404 with the same body. Never log a token.
- Live position: only the subscriber's own mobile locations (linked phone, Traccar) whose `mobile_position_fixed_at` is no older than `config('wxnotify.place_files.live_max_age_minutes')` (default 180); lat/lng not null. Places file: the subscriber's `stationary` locations only.
- Outlook Days 1-3 draw the categorical layer (`cat`) only; Days 4-8 draw the `prob` layers of days 4-8.
- Open to every plan; no feature flag or setting.
- Failure rule: a failing SPC fetch (a day returns null) renders a valid placefile with a title and a comment saying the data is unavailable. Never an HTTP error, never an empty "all clear".
- PHP rules: curly braces, constructor promotion, explicit return types, PHPDoc array shapes. Run `vendor/bin/pint --dirty --format agent` after PHP edits. Read `.ai/rules/index.md` and the rule files whose globs cover the paths in a task before editing.
- Tests: Pest feature tests, run in the app container (narrow run: `docker compose run --rm --no-deps -T --entrypoint bash front-end -c 'cd /var/www/html && DB_HOST=pgsql php -d memory_limit=-1 vendor/bin/pest <file> --filter=<name>'` after `docker compose up -d --wait pgsql redis`; check `docker ps` before stopping anything). Use model factories. Commit trailer: `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.

## Review Focus

- A location label, MD "areas affected" text or watch name containing a newline, a quote or text that looks like a directive (`End:`) must not break the placefile or inject a directive (Task 1 writer; asserted again in Tasks 3 and 4).
- SPC unreachable or one day failing must give a valid, honest file (Task 2), not a 500 and not an empty file that reads as "no outlook".
- No active Mesoscale Discussions or watches is a valid, empty-but-titled file, not a 404 (Task 3).
- Another user's locations, an unlinked phone, a location with no fix and a stale fix never appear in the Live file; mobile locations never appear in the Places file (Task 4).
- A revoked, regenerated-over or turned-off token answers exactly like an unknown one, and repeated bad tokens from one address are throttled (Task 5).

---

### Task 1: PlacefileWriter

**Files:**
- Create: `app/Actions/PlaceFiles/PlacefileWriter.php`
- Test: `tests/Feature/PlacefileWriterTest.php`

**Interfaces:**
- Produces `App\Actions\PlaceFiles\PlacefileWriter` (plain class, no container state):
  - `__construct(string $title, int $refreshSeconds)`
  - `comment(string $text): static`
  - `polygon(array $geometry, string $hexColor, int $alpha, string $hover): static`: fills every ring of a GeoJSON `Polygon` or `MultiPolygon` geometry array (`['type' => ..., 'coordinates' => ...]`, coordinates are `[lng, lat]`); a non-polygon geometry is ignored.
  - `outline(array $geometry, string $hexColor, int $width, string $hover): static`: same input, drawn as closed lines.
  - `marker(float $lat, float $lng, string $label, string $hover): static`
  - `render(): string`: the placefile text (header, then the added items in order), lines ending `\n`.
  - `static clean(string $text): string`: the text-safety rule below, public so callers can reuse it.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PlacefileWriterTest.php` (plain Pest, no database):
  - header: `render()` begins with `Title: <title>` and `RefreshSeconds: <n>` lines.
  - `polygon()` of a `Polygon` emits `Color: r g b a` (hex `#e6b366`, alpha 120 gives `230 179 102 120`), a `Polygon:` block with one `lat, lon` line per ring vertex (lat first), and `End:`; a `MultiPolygon` emits one block per polygon; an unsupported geometry type adds nothing.
  - `outline()` emits a `Line:` block with the width and the ring closed (first vertex repeated at the end if not already).
  - `marker()` emits a `Text:` line with lat, lon, the label and hover text in double quotes.
  - **text safety:** `clean("a\nEnd:\"x")` returns one line with no newline, no double quote and no leading directive-looking token (assert `render()` never has a line starting with `End:` other than the writer's own block terminators, using a label of `"Home\nEnd:\nTitle: x"`); text is limited to 120 characters.
  - `comment()` lines start with a comment marker the placefile format ignores (verify the syntax, below) and cannot contain a newline.

- [ ] **Step 2: Run the tests and confirm they fail** (class not found).

- [ ] **Step 3: Implement `PlacefileWriter`.** Verify every directive against the GRLevelX placefile specification (https://www.grlevelx.com/manuals/gis/files_places.htm) before relying on it: `Title:`, `RefreshSeconds:`, `Color:`, `Line:`, `Polygon:`, `Text:`, `Font:`, `End:`, comment syntax; keep to what GR2Analyst, GRLevel3 and Supercell-Wx all accept, and note any directive you change from the signatures above in a `Ruling:` ledger line. `clean()` collapses all whitespace runs (including newlines) to one space, removes double quotes and backslashes, trims, and limits to 120 characters. Coordinates are written with 5 decimals.

- [ ] **Step 4: Run the tests and confirm they pass.**

- [ ] **Step 5: Commit** `Add PlacefileWriter for GRLevelX placefiles`.

---

### Task 2: SPC outlook placefiles

**Files:**
- Create: `app/Actions/PlaceFiles/RenderSpcOutlookPlacefile.php`
- Test: `tests/Feature/RenderSpcOutlookPlacefileTest.php`

**Interfaces:**
- Consumes `PlacefileWriter` (Task 1), `App\Actions\Weather\FetchSpcOutlooks` (`__invoke(): array` keyed by day number as int or string, each `null` or `['issued_at', 'last_modified', 'layers' => ['cat'|'torn'|'hail'|'wind'|'prob' => list<['label' => string, 'geometry' => array]>]]`), `App\Support\SpcOutlookColors::for(string $label): string`.
- Produces `RenderSpcOutlookPlacefile::__invoke(string $name): string` where `$name` is `spc-day1`, `spc-day2`, `spc-day3` or `spc-day48`; refresh 300. Titles: `WxNotify SPC Convective Outlook Day 1` (2, 3) and `WxNotify SPC Convective Outlook Days 4-8`.

- [ ] **Step 1: Write the failing tests** (`Http::fake` the SPC GeoJSON URLs as `FetchSpcOutlooks` requests them, or bind a fake `FetchSpcOutlooks` in the container; clear `Cache` in `beforeEach`):
  - Day 1 with a `cat` layer holding an `ENH` feature draws a polygon in the `ENH` colour from `SpcOutlookColors`, with the category name in the hover; the `torn`, `hail` and `wind` layers are not drawn.
  - `spc-day48` draws the `prob` features of days 4, 5, 6, 7 and 8, each hover naming its day and probability label; a day that is `null` adds a comment `Day N unavailable` and the other days still draw.
  - **Failure rule:** when every day fetch fails the file is still valid text: it has the title, the refresh line and a comment saying the outlook data is unavailable, and contains no polygons.
  - An empty feature list for a day is a quiet day: valid file, no unavailable comment for that day.

- [ ] **Step 2: Run and confirm the tests fail.**

- [ ] **Step 3: Implement `RenderSpcOutlookPlacefile`.** Call `FetchSpcOutlooks` once per invocation; map `spc-day1|2|3` to the single day and `spc-day48` to days 4-8; categorical outlooks use `SpcOutlookColors::for($label)` with alpha 110 plus an outline; unknown `$name` throws `InvalidArgumentException` (the controller's route constraint prevents it).

- [ ] **Step 4: Run and confirm the tests pass.**

- [ ] **Step 5: Commit** `Add SPC outlook placefiles`.

---

### Task 3: Mesoscale Discussion and watch placefiles

**Files:**
- Create: `app/Actions/PlaceFiles/RenderSpcMesoscalePlacefile.php`, `app/Actions/PlaceFiles/RenderSpcWatchesPlacefile.php`
- Test: `tests/Feature/RenderSpcMesoscaleAndWatchesPlacefileTest.php`

**Interfaces:**
- Consumes `PlacefileWriter`, `App\Actions\Map\GetActiveMesoscaleDiscussions::__invoke(): list<['id', 'number', 'areas', 'expires', 'view_url', 'geometry']>`, and for watches `App\Actions\Map\GetLiveWarnings::__invoke(array $bounds, string $kind): array{events: list<['id', 'event', 'family', 'color', 'headline', 'expires', 'view_url', 'geometry']>, truncated: bool}` with `App\Support\LiveWarningKinds::WATCHES` and bounds covering the US (`['south' => 15.0, 'west' => -170.0, 'north' => 72.0, 'east' => -50.0]`, which the action clamps).
- Produces `RenderSpcMesoscalePlacefile::__invoke(): string` (title `WxNotify SPC Mesoscale Discussions`, refresh 120) and `RenderSpcWatchesPlacefile::__invoke(): string` (title `WxNotify SPC Watches`, refresh 120).

- [ ] **Step 1: Write the failing tests** reusing the fixtures of `tests/Feature/LiveWeatherMapPageTest.php` (an active SPC.MD `IngestedProduct` with a polygon; an `ActiveWwa` watch with `ActiveWwaArea` rows):
  - an active MD is drawn as an outline plus a light fill, hover `MD <number>: <areas>`; an ended MD is not drawn.
  - an active watch is drawn in the event's `color`, hover the event name and expiry; an expired watch is not.
  - **text safety:** an MD whose areas text is `"Parts of OK\nEnd:\nTitle: x"` yields no extra directive lines.
  - **no data:** no MDs, and no watches, each render a valid titled file that has no drawings (not an error).

- [ ] **Step 2: Run and confirm the tests fail.**

- [ ] **Step 3: Implement both actions** on the shared writer. Watches use the geometry `GetLiveWarnings` already resolves (one event per watch, WFO row authoritative); draw filled at alpha 70 with an outline.

- [ ] **Step 4: Run and confirm the tests pass.**

- [ ] **Step 5: Commit** `Add SPC Mesoscale Discussion and watch placefiles`.

---

### Task 4: Private link tokens, Places and Live placefiles

**Files:**
- Create: migration via `php artisan make:migration add_place_file_tokens_to_users_table --no-interaction`, `app/Enums/PlaceFileKind.php`, `app/Actions/PlaceFiles/ManagePlaceFileLinks.php`, `app/Actions/PlaceFiles/RenderPlacesPlacefile.php`, `app/Actions/PlaceFiles/RenderLivePlacefile.php`
- Modify: `app/Models/User.php` (add both hash columns to `#[Hidden]`; not fillable), `config/wxnotify.php` (`'place_files' => ['live_max_age_minutes' => 180]` with a docblock line)
- Test: `tests/Feature/PlaceFileLinksTest.php`, `tests/Feature/RenderPrivatePlacefilesTest.php`

**Interfaces:**
- Consumes `PlacefileWriter`; `Location` (`type` `LocationType::Stationary|Mobile`, `lat`, `lng`, `label`, `address`, `mobile_position_fixed_at`, `app_token_id`, `traccar_device_id`) and `Location::hasMissingDevice()`.
- Produces `App\Enums\PlaceFileKind` (`Places`, `Live`) with `column(): string` returning the hash column name.
- Produces `ManagePlaceFileLinks`:
  - `issue(User $user, PlaceFileKind $kind): string` creates or replaces the token and returns the plain token (stored only as its hash).
  - `revoke(User $user, PlaceFileKind $kind): void` sets the column to null.
  - `isActive(User $user, PlaceFileKind $kind): bool`.
  - `userFor(string $token, PlaceFileKind $kind): ?User` looks up by `hash('sha256', $token)`.
- Produces `RenderPlacesPlacefile::__invoke(User $user): string` (title `WxNotify Places`, refresh 600) and `RenderLivePlacefile::__invoke(User $user): string` (title `WxNotify Live Position`, refresh 60).

- [ ] **Step 1: Write the failing tests:**
  - `issue()` returns a token of at least 40 characters; the database holds only `hash('sha256', $token)` (assert the plain token appears in no column); `userFor($token, Places)` returns the user and `userFor($token, Live)` returns null (the two kinds do not share a token); a second `issue()` makes the first token stop resolving; `revoke()` makes the token stop resolving and `isActive()` false.
  - Places file: lists the user's stationary locations as markers (label, hover with the address when set); contains no mobile location and nothing of another user's; a label of `"Home\nEnd:"` is neutralised.
  - Live file: includes a phone location and a Traccar location with a fix 10 minutes old (hover has the label and the fix time in the user's timezone); excludes one with a fix older than the configured age (set the config to 60 and use 90 minutes), one with no fix, an unlinked phone (`app_token_id` null, using the `mobileApp()` factory state's unlinked behaviour), another user's phone, and stationary places; with nothing qualifying it is a valid titled file with no markers.

- [ ] **Step 2: Run and confirm the tests fail.**

- [ ] **Step 3: Implement.** Migration adds `place_file_places_token_hash` and `place_file_live_token_hash` as nullable `char(64)` with unique indexes; `down()` drops them. `issue()` uses `Str::random(40)`. The Live renderer queries `locations` for `type = mobile`, `user_id`, non-null `lat`, `lng` and `mobile_position_fixed_at >= now()->subMinutes(config)`, excluding unlinked app phones.

- [ ] **Step 4: Run and confirm the tests pass.** Run `php artisan migrate` in the container before the tests if the test database is not refreshed automatically.

- [ ] **Step 5: Commit** `Add private place file links, Places and Live placefiles`.

---

### Task 5: Controller, routes, throttling and the public listing page

**Files:**
- Create: `app/Http/Controllers/PlaceFileController.php`, `resources/views/place-files.blade.php`
- Modify: `routes/web.php`, `app/Providers/AppServiceProvider.php` (two rate limiters, next to the existing ones)
- Test: `tests/Feature/PlaceFileRoutesTest.php`

**Interfaces:**
- Consumes the renderers of Tasks 2-4 and `ManagePlaceFileLinks::userFor`.
- Produces routes: `place-files.index` (`GET /place-files`), `place-files.public` (`GET /place-files/{name}.txt`, `name` constrained to the six names), `place-files.places` (`GET /place-files/me/{token}/places.txt`) and `place-files.live` (`GET /place-files/me/{token}/live.txt`). Rate limiters `place-files` (60/minute per `ClientIp::for($request) ?? $request->ip()`) on the public and index routes and `place-files-private` (30/minute per token hash and IP) on the private ones. Bad tokens count against a third limiter key `place-files-bad:<ip>` (20 per 10 minutes) and return 429 when exceeded.

- [ ] **Step 1: Write the failing tests:**
  - each of the six public URLs returns 200, `text/plain; charset=utf-8`, the public `Cache-Control` header, and starts with `Title:`; an unknown name 404s; no login is needed.
  - the rendered text is cached for 60 seconds (second request makes no second SPC fetch: `Http::assertSentCount`).
  - private: a valid Places and a valid Live token return 200 with `private, no-store`, `X-Robots-Tag: noindex`, `Referrer-Policy: no-referrer`; the Places token on the Live URL (and the reverse), a revoked token, a regenerated-over token, a turned-off Live token and an unknown token all return 404 with identical bodies.
  - repeated unknown tokens from one IP reach 429 after the limit; a valid token from that IP afterwards still works only after the window (assert 429 on the next bad attempt, do not assert recovery).
  - a private response does not set cookies and the token never appears in a log line (`Log::spy()` or a log fake: assert no log message contains the token).
  - `/place-files` lists the six public URLs, with no login, and links nothing private.

- [ ] **Step 2: Run and confirm the tests fail.**

- [ ] **Step 3: Implement the controller and routes.** Public: `Cache::remember("place-files:{$name}", 60, ...)`; the controller maps a name to its renderer. Private: look up the user by hash, 404 with an empty body otherwise; never cache; build the response with the required headers. Routes live in `routes/web.php` outside the `auth` middleware.

- [ ] **Step 4: Run and confirm the tests pass.**

- [ ] **Step 5: Commit** `Serve place files: routes, headers, throttling, public listing`.

---

### Task 6: Dashboard Place Files page

**Files:**
- Create: `app/Filament/Dashboard/Pages/PlaceFiles.php`, `resources/views/filament/dashboard/pages/place-files.blade.php`
- Test: `tests/Feature/PlaceFilesPageTest.php`
- Modify: `.ai/rules/pages.md` or a new `.ai/rules/place-files.md` plus a row in `.ai/rules/index.md` (see Task 7)

**Interfaces:**
- Consumes `ManagePlaceFileLinks` (Task 4) and the route names (Task 5).
- Produces Filament page `PlaceFiles` (navigation group `Weather` or the group the Live map uses; icon `Heroicon::MapPin`; title `Place Files`) with Livewire actions `createPlacesLink`, `regeneratePlacesLink`, `enableLiveLink`, `regenerateLiveLink`, `disableLiveLink`, and public properties `?string $placesUrl`, `?string $liveUrl` that hold the one-time plain URL right after an issue.

- [ ] **Step 1: Write the failing tests** (`Filament::setCurrentPanel('dashboard')`, `actingAs` a verified user):
  - the page lists the six public URLs.
  - `createPlacesLink` issues a token, sets `$placesUrl` to a full URL that resolves to the user through `ManagePlaceFileLinks::userFor`; reloading the page (a new Livewire instance) shows no URL, only "Regenerate"; `regeneratePlacesLink` kills the old token.
  - the Live link is off by default; `enableLiveLink` turns it on and shows its URL once; `disableLiveLink` revokes it so the URL 404s.
  - one user's actions never touch another user's tokens.

- [ ] **Step 2: Run and confirm the tests fail.**

- [ ] **Step 3: Implement the page** following `SignedInDevices` and the Live Weather pages for structure; copy buttons use the same Alpine clipboard pattern the dashboard already uses (search `resources/views/filament/dashboard` for an existing copy-to-clipboard before writing a new one). The copy explains plainly that the link is shown once, how to paste it into GR2Analyst, GRLevel3 or Supercell-Wx, and what a Live link reveals.

- [ ] **Step 4: Run and confirm the tests pass.**

- [ ] **Step 5: Commit** `Add the Place Files dashboard page`.

---

### Task 7: Rules, full check

**Files:**
- Create or modify: `.ai/rules/place-files.md` (globs `app/Actions/PlaceFiles/**`, `app/Http/Controllers/PlaceFileController.php`, `app/Filament/Dashboard/Pages/PlaceFiles.php`), row in `.ai/rules/index.md`

- [ ] **Step 1: Write the rule file** recording the non-obvious facts: outlooks come from `FetchSpcOutlooks` (SPC's website, not the database) and fail soft; text safety lives in `PlacefileWriter::clean()` and every label goes through it; tokens are hashed, shown once, the two kinds are independent, unknown/revoked/off all answer one identical 404; private files are never cached; the access-log token limit; Live position's age cut-off config.
- [ ] **Step 2: Run the full suite** in parallel (`pest --parallel --processes=6` in the app container, redirected to a file) and confirm it passes.
- [ ] **Step 3: Run `vendor/bin/pint --dirty --format agent`.**
- [ ] **Step 4: Commit** `Document place files`.

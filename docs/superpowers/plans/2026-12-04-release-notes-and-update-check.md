# Release Notes and Update Check Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show admins what changed after an update ("What's new"), and tell them when a newer release exists.

**Architecture:** `config/filament-feature-showcase.php` is the single source of the installed version and its notes. The Feature Showcase plugin renders it on the Admin panel; a daily command stores GitHub's latest release in settings and an Admin widget compares the two; the release workflow checks the tag against the file and creates the GitHub Release from it.

**Tech Stack:** Laravel 13, Filament 5, spatie/laravel-settings, Pest, GitHub Actions, `helios-live/filament-feature-showcase` ^1.3.

**Spec:** `docs/superpowers/specs/2026-12-04-release-notes-and-update-check-design.md`

## Global Constraints
- Admin panel only; nothing on the dashboard panel, mobile app or subscriber announcements.
- Version stored without `v`; first release with this is `0.0.18`.
- `config/filament-feature-showcase.php` holds literal values only: no `env()`, no helpers, no classes.
- The only new dependency is `helios-live/filament-feature-showcase:^1.3`.
- GitHub request: `https://api.github.com/repos/wxnotify/wxnotify/releases/latest`, User-Agent `WxNotify`, nothing identifying the install.
- Only URLs starting `https://github.com/wxnotify/wxnotify/` are stored or linked.
- Notice copy: `WxNotify v{latest} is available. You have v{current}.` and link `See what changed`.
- Update check default on. No push and no tag without the owner's say.
- Tests and Pint run in the container: `docker compose exec -T front-end php artisan test --compact <files>`; `docker compose exec -T front-end vendor/bin/pint --dirty --format agent`. Read `.ai/rules` for each path first.

## Review Focus
- GitHub answers 403 (rate limit), 404 (no release yet), HTML or times out: command succeeds quietly, stored value kept (Task 2).
- A tag that is not `vX.Y.Z` (or a pre-release) is ignored, never shown as an update (Task 2).
- After upgrading to the stored version, or past it, the notice is gone without waiting for the next check (Task 3).
- Turning the check off hides an already-found update at once (Task 3).
- Dismissing the notice keeps the plugin's `last_seen_version`, and the reverse (Task 3).

---

### Task 1: What's new on the Admin panel

**Files:**
- Modify: `composer.json`, `composer.lock`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Models/User.php`, `vite.config.js`
- Create: `config/filament-feature-showcase.php`, `resources/css/filament/admin/theme.css`, a migration `add_preferences_to_users_table`
- Test: `tests/Feature/ReleaseNotesTest.php`

**Interfaces — Produces:** `config('filament-feature-showcase.current'): string`; `config('filament-feature-showcase.changelog'): array<string, array{title: string, description?: string, features: list<array{icon?: string, title: string, description: string}>}>`; `User::$preferences` (array cast, nullable).

- [ ] **Step 1:** Write failing tests:
  - `the current version has release notes`: `current` matches `/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/`; `changelog[current]` has a non-blank `title`, at least one feature, each with non-blank `title` and `description`.
  - `only the admin panel has the showcase`: `Filament::getPanel('admin')->hasPlugin('filament-feature-showcase')` true, `dashboard` false.
  - `dismissing records the version for that admin`: as staff, post to the `filament-feature-showcase.dismiss` route with `version=0.0.18`; fresh `preferences['last_seen_version'] === '0.0.18'`.
  - `an admin page shows the version`: staff GET `/admin` sees `v0.0.18`.
- [ ] **Step 2:** Run; expect failures.
- [ ] **Step 3:** `docker compose exec -T front-end composer require helios-live/filament-feature-showcase:^1.3`. Add migration (nullable `json` `preferences`) and the cast; not `#[Fillable]`.
- [ ] **Step 4:** Create the config with the package's keys (`current` `'0.0.18'`, `user_column`, `preference_key`, `dismiss_route`, `changelog`). Draft the `0.0.18` entry in admin-facing words covering: release notes and update notice; Google sign-in refuses unverified accounts and hides without credentials (upgrade note: needs all three `GOOGLE_*` values); saving locations, alert templates and Traccar servers returns to the list; upgrade note: run migrations.
- [ ] **Step 5:** Register `FeatureShowcasePlugin::make()` on the Admin panel. Create the theme (same header import as the dashboard theme; `@source` for `app/Filament/Admin/**/*`, `resources/views/filament/admin/**/*`, `vendor/helios-live/filament-feature-showcase/resources/**/*.blade.php`), add it to Vite `input`, and call `->viteTheme('resources/css/filament/admin/theme.css')`. Build: `docker compose exec -T front-end npm run build`.
- [ ] **Step 6:** Run the new tests; expect pass. Pint. Commit.

### Task 2: Daily update check

**Files:**
- Create: `app/Settings/UpdateSettings.php`, `database/settings/..._create_update_settings.php`, `app/Actions/Releases/CheckForNewRelease.php`, `app/Console/Commands/CheckForNewReleaseCommand.php`
- Modify: `bootstrap/app.php` (schedule `->daily()`), `app/Filament/Admin/Pages/AppSettings.php`
- Test: `tests/Feature/UpdateCheckTest.php`, `tests/Feature/AppSettingsPageTest.php`

**Interfaces — Produces:** `UpdateSettings` group `updates`: `bool $update_check_enabled` (default true), `?string $latest_release_version`, `?string $latest_release_url`. `CheckForNewRelease::__invoke(): void`. Command `releases:check`.

- [ ] **Step 1:** Write failing tests with `Http::fake`:
  - stores `0.0.19` and the URL from `{"tag_name":"v0.0.19","html_url":"https://github.com/wxnotify/wxnotify/releases/tag/v0.0.19"}`
  - sends header `User-Agent: WxNotify`
  - dataset 403, 404, HTML body, `ConnectionException`: previous values kept, command exits 0
  - dataset `tag_name` of `nightly`, `v1.0`, `v0.0.20-rc.1`: nothing stored
  - foreign `html_url`: nothing stored
  - disabled: `Http::assertNothingSent()`
  - App settings page saves `update_check_enabled` false and leaves `latest_release_version` untouched
- [ ] **Step 2:** Run; expect failures.
- [ ] **Step 3:** Implement. Accept tags `^v(\d+\.\d+\.\d+)$` only. Timeout 10 s, no redirects, catch `Throwable` and log the exception class only. Add `UpdateSettings` to the page's `mount()` and `save()` lists; a section "Updates" on General with `Toggle::make('update_check_enabled')->label('Check GitHub for new releases')` and helper `Once a day this server asks GitHub for the latest WxNotify release.`
- [ ] **Step 4:** Run; expect pass. Pint. Commit.

### Task 3: Update notice

**Files:**
- Create: `app/Filament/Admin/Widgets/UpdateAvailableWidget.php`, `resources/views/filament/admin/widgets/update-available.blade.php`
- Test: `tests/Feature/UpdateAvailableWidgetTest.php`

**Interfaces — Consumes:** Task 1 config and `preferences`; Task 2 `UpdateSettings`. **Produces:** `UpdateAvailableWidget::canView(): bool`, `dismiss(): void`.

- [ ] **Step 1:** Write failing tests (current `0.0.18`, set by `config()`):
  - latest `0.0.19`: visible; sees both copy strings and the URL
  - latest `0.0.10` vs current `0.0.9`: visible (not string comparison)
  - latest equal, older, or null: not visible
  - disabled with latest `0.0.19`: not visible
  - non-staff: not visible
  - `dismiss()` sets `preferences['dismissed_update_version'] = '0.0.19'`, keeps `last_seen_version`; not visible; another admin still sees it; latest `0.0.20` shows again
  - the plugin dismiss route afterwards keeps `dismissed_update_version`
- [ ] **Step 2:** Run; expect failures.
- [ ] **Step 3:** Implement: not lazy, full width, `$sort` before the other admin widgets, `version_compare`, dismiss button, link opens in a new tab with `rel="noopener noreferrer"`.
- [ ] **Step 4:** Run; expect pass. Pint. Commit.

### Task 4: Release checks, GitHub Release, docs

**Files:**
- Create: `scripts/release-notes.php`, `.ai/rules` entry (via `record-rule`)
- Modify: `.github/workflows/release.yml`, `deploy/README.md`
- Test: `tests/Feature/ReleaseNotesScriptTest.php`

**Interfaces — Produces:** `php scripts/release-notes.php check vX.Y.Z` (exit 0, or 1 with a message on stderr); `php scripts/release-notes.php body vX.Y.Z` (Markdown on stdout: `description`, then `- **title**: description` per feature). Plain PHP, no autoloader; reads the config with `require`.

- [ ] **Step 1:** Write failing tests running the script with `Process`: `check` passes for `v`+current; fails for `v9.9.9`, for a missing argument and for a tag without `v`; `body` contains every feature title of the current entry.
- [ ] **Step 2:** Run; expect failures. Implement; run; expect pass.
- [ ] **Step 3:** Workflow: in `test`, after PHP setup and only on tag pushes, run `check "$TAG"` before installing dependencies. Add job `github-release` (tags only, `needs: merge`, `permissions: contents: write`) that checks out and runs `gh release create "$TAG" --verify-tag --title "$TAG" --notes-file <body output>`, adding `--prerelease` when the tag contains `-`. Add it to `notify`'s `needs` and report its failure as `GitHub Release`. Validate the YAML parses and `bash deploy/verify.sh` passes.
- [ ] **Step 4:** `deploy/README.md`: under "Upgrading", note the daily GitHub request, the off switch, and that release notes appear in the admin panel.
- [ ] **Step 5:** `record-rule` for `config/filament-feature-showcase.php` — the owner asked for this process: on a tag request, draft the entry from commits since the previous tag (admin language, upgrade steps noted, "Fixes" entry if fixes only), get approval, commit `current` + entry, then tag.
- [ ] **Step 6:** Pint. Commit.

### Final check
- [ ] Full suite: `docker exec wxnotify-nextgen-front-end-1 bash -c 'cd /var/www/html && DB_HOST=pgsql php -d memory_limit=-1 vendor/bin/pest --parallel --processes=6'`.
- [ ] Browser, light and dark: pop-up, reopen button (move it if it collides), sidebar version, update notice, and several existing admin screens (dashboard, App settings, a list, a form) unchanged apart from the new items.
- [ ] Not provable locally: the `github-release` job (first proven by tagging v0.0.18).

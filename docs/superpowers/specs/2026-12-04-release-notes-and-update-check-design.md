# Release notes ("What's new") and update check

## Intent
Admins running WxNotify (self-hosted and cloud) see what was added or changed after they update, and learn when a newer version exists.

## Goals
- A "What's new" pop-up and version history in the Admin dashboard only.
- The version shown matches the release tag.
- Every release carries a feature list: Claude drafts it, the owner approves it before tagging.
- Admins see a notice when a newer release has been published.

## Non-goals
- Nothing for subscribers (dashboard panel, mobile app, subscriber announcements).
- No admin editing of release notes; no automatic updating.
- No history for v0.0.1 to v0.0.17 (builder's call: the history starts with the first release that ships this).

## Approaches considered
- **A. Version committed in the code (chosen).** One value serves the plugin, the update check and the release check. Every release needs the commit.
- **B. Version stamped into the image by the build.** Cannot differ from the tag, but the notes are still keyed by hand, so two things must match, and local copies have no version.
- **C. Own page reading CHANGELOG.md instead of the plugin.** No third-party package, but more code to maintain.

## Design

### What's new
- Package `helios-live/filament-feature-showcase` (MIT, ^1.3), registered on the Admin panel only. Small third-party package with little recent activity; its source was read on 2026-12-04.
- `config/filament-feature-showcase.php`: `current` is the version without `v` (the views add it); `changelog` is keyed by version, newest entries kept. Literal values only, no `env()` or helpers, because the release workflow reads the file with plain PHP.
- Migration: nullable JSON `users.preferences`, cast to array on User. The package writes `last_seen_version` there. Its dismiss route is open to any signed-in user and only writes that user's own value.
- The Admin panel gets its own theme (`resources/css/filament/admin/theme.css`, added to Vite) so the package views are styled. Existing admin screens must look unchanged.
- Sidebar version label on. Floating button bottom-left; move it if it collides with another control.
- The pop-up appears whenever the stored version differs from `current`, so a rollback shows it again. Accepted.

### Update check
- A daily scheduled command asks `https://api.github.com/repos/wxnotify/wxnotify/releases/latest` (drafts and pre-releases are excluded by GitHub). The request carries a generic User-Agent and nothing identifying the install, with a short timeout.
- The latest version and its release page URL are stored where every server can read them (database). A failure keeps the last known value and shows nothing to admins.
- The Admin dashboard shows "WxNotify vX is available. You have vY." with a "See what changed" link, only when the stored version is higher than `current` (`version_compare`, evaluated on the server rendering the page).
- Each admin can dismiss it (`preferences.dismissed_update_version`, merged so the package's key survives). It returns for a higher version.
- Visible to all staff who can open the Admin dashboard (builder's call).
- A setting in App settings turns the check off; default on (builder's call). Off means no request and no notice.
- Only a URL on `https://github.com/wxnotify/wxnotify/` is linked.

### Releases
- Process when the owner asks for a tag: draft the entry from commits since the previous tag, in admin-facing language, noting any upgrade step (new migration, new `.env` value); owner approves or edits; commit `current` and the entry; tag; push. A fixes-only release still gets a short "Fixes" entry.
- This process is recorded in `.ai/rules` so later sessions follow it.
- A test fails if `current` has no entry with a title and at least one feature.
- Release workflow: on a tag, fail before building if the tag (without `v`) differs from `current` or has no entry. After all images publish, create a GitHub Release for the tag from that entry (pre-release tags marked as such). Only that job gets `contents: write`.
- The first release with this is v0.0.18. Installs on v0.0.17 or older cannot show the notice.

### Upgrade
One migration. Document the outbound GitHub request and the off switch in `deploy/README.md`.

## Testing
Feature tests for the check (newer, same, older, failure, disabled, foreign URL), the notice and its dismissal, panel registration (admin yes, dashboard no) and the changelog guard. Browser check of the pop-up, notice and existing admin screens in light and dark. The release job itself can only be proven by the first real tag.

## Left to the builder
Class names, where the stored check result lives, the icons, and the exact wording of the setting.

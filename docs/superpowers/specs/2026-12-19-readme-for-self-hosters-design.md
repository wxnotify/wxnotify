# GitHub page for self-hosters

## Intent
Someone who finds github.com/wxnotify/wxnotify (for example through a self-hosting directory) should quickly see what WxNotify is, what it looks like and how to run it themselves. The hosted service is not open for sign-up yet.

## Non-goals
- No sign-up, pricing or hosted-service links, and no website link.
- No change to the application or to the install steps in `deploy/README.md`.

## Approaches
- **A. Showcase with a short quick start.** Effort to install is visible on the page; install steps live in two places.
- **B. Showcase only, linking to the deploy guide.** Nothing to keep in step; setup effort is a click away. **Chosen.**
- **C. Full guide in the README.** One page, but over 300 lines of setup buries the rest.

## README, top to bottom
1. Centred logo (`public/images/logo.png`), name, one-line description of a self-hosted severe weather alert service.
2. Badges: licence, latest release, Docker pulls (`wxnotify/wxnotify`), Discord (https://discord.gg/sZfMtXKfTt).
3. Links: Install (deploy guide), Releases, Discord.
4. Main screenshot.
5. Early-development notice: versions are 0.0.x, expect changes, read the release notes before upgrading, report problems.
6. What it does: feeds, alert rules and places, channels, dashboard and admin, API.
7. Quick start: links to `deploy/README.md` (one server, four servers, upgrading). No commands here.
8. More screenshots.
9. Help (Discord, issues), security, licence.
10. Develop locally and further documentation, at the bottom (moved, content unchanged).

## Screenshots
Taken from a local development copy holding only made-up accounts, places and alerts; never production or a real account. Dashboard, alert rule editor, live weather map and admin, as far as each can be shown with made-up data. Light theme. Saved under `docs/screenshots/`.

## Other files
- `SECURITY.md`: report privately through GitHub's private vulnerability reporting, not in issues or Discord. No email address.
- Issue templates: bug report (version, one or four servers, steps, logs with secrets removed) and feature request, plus a chooser link to Discord for questions.

## Repository setting
Turn on private vulnerability reporting, which is off today; `SECURITY.md` depends on it.

## Left out
Search topics and other sidebar changes, contributing guide, code of conduct, translations.

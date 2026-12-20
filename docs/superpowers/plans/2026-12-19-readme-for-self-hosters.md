# GitHub Page for Self-Hosters Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A GitHub page that shows self-hosters what WxNotify is, what it looks like and where to install it.

**Architecture:** Documentation and repository files only. Screenshots come from a throwaway copy of the app on its own database, captured by a script that drives the Mac's installed Chrome.

**Tech Stack:** Markdown, GitHub issue forms (YAML), Docker Compose (existing), Node's built-in WebSocket for Chrome's DevTools protocol.

**Spec:** docs/superpowers/specs/2026-12-19-readme-for-self-hosters-design.md

## Global Constraints
- No sign-up, pricing, hosted-service or website links.
- Discord: https://discord.gg/sZfMtXKfTt
- `deploy/README.md` and application code are unchanged; no new dependencies, nothing downloaded.
- Screenshots hold only made-up data (`example.com` accounts, places that are public town centres) and never come from production, the existing local database or a real account.
- The existing local database, its volumes and `.env` are not changed. No feed, queue or scheduler containers are started. No mail or notification leaves the machine.
- Seed and capture scripts live in the session scratchpad and are not committed.
- Commit locally; do not push.

## Review Focus
- A screenshot showing a real name, email, place, key or the local `.env`'s values (map or service tokens, support widget).
- A README link or image path that is broken on github.com (relative paths, anchors, filename case).
- A claim in the README the code or deploy guide does not support (channel names, features, server sizes).
- An issue form that GitHub rejects, or that invites pasting secrets or reporting security problems publicly.
- Containers or the demo database left behind.

### Task 1: Screenshots

**Files:** Create `docs/screenshots/{dashboard,alert-rule,live-map,admin}.png`

**Produces:** those four paths, 1440x900 CSS pixels at 2x, light theme, under 600 KB each.

- [ ] Start `pgsql` and `redis`; create database `wxnotify_demo`; `migrate` and run the four catalog seeders (not the default `Test User`).
- [ ] Seed from a scratchpad script with factories: one owner (`is_staff`) and subscriber `demo@example.com`, two places, a few alert rules and channels that cannot send, delivery history, and a few active warnings with polygons for the map.
- [ ] Run one `front-end` container (`--no-deps`, bound to 127.0.0.1:8899) with `DB_DATABASE=wxnotify_demo`, `MAIL_MAILER=log`, `QUEUE_CONNECTION=database`, `CACHE_STORE=array`, support widget and captcha settings blank.
- [ ] Capture with a scratchpad script driving headless Chrome (temporary profile): log in, visit each page, save the PNG.
- [ ] Look at each image. Expected: the page is filled, no error or empty state, nothing from Global Constraints. A page that cannot be filled with made-up data is left out, and the README shows the others.
- [ ] Stop the containers started here and drop `wxnotify_demo`.
- [ ] Commit `Screenshots for the README`.

### Task 2: README

**Files:** Modify `README.md`

**Consumes:** `docs/screenshots/*.png`, `public/images/logo.png`.

- [ ] Rewrite in the spec's order (items 1-10). Hero is `dashboard.png`. "What it does" and "Develop locally" keep their current facts.
- [ ] Badges from img.shields.io: GPL-3.0-or-later (static), latest release, Docker pulls for `wxnotify/wxnotify`, Discord (static). Each links to its subject.
- [ ] Verify every relative link and image exists: a one-off script over `README.md`. Expected: no missing paths.
- [ ] Commit `README for self-hosters`.

### Task 3: Security policy and issue templates

**Files:** Create `SECURITY.md`, `.github/ISSUE_TEMPLATE/{bug_report,feature_request,config}.yml`

- [ ] `SECURITY.md`: report at https://github.com/wxnotify/wxnotify/security/advisories/new; not in issues or Discord; only the latest release gets fixes; no response-time promise.
- [ ] Bug form, required: version, layout (one server / four servers / development), what happened, steps. Optional logs, with "remove passwords, keys, tokens, addresses and phone numbers first". Feature form, required: the problem; optional: proposed solution.
- [ ] `config.yml`: blank issues stay enabled; contact links to Discord (questions) and the security form.
- [ ] Verify the YAML parses (`ruby -ryaml`). Expected: all three load.
- [ ] Commit `Security policy and issue templates`.

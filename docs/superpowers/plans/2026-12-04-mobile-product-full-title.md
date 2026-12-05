# Mobile Product Screen Full Title Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A product opened from the subscriber's alert is headed with the alert's title.

**Architecture:** The product API adds the caller's latest alert subject; the app picks the heading from how the screen was opened.

**Tech Stack:** Laravel 13, Pest; NativePHP Mobile 4.9.

**Spec:** `docs/superpowers/specs/2026-12-04-mobile-product-full-title-design.md` (backend repo)

## Global Constraints

- Repos: backend `/Users/jimmy/Documents/WxNotify/wxnotify-nextgen`, app `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`. Follow each repo's `.ai/rules`.
- Backend tests and Pint: `docker compose exec -T front-end ...`. App: `php artisan test --compact` on the host. Pint `--dirty --format agent` in each.
- No new dependency, no migration. Do not run `native:run`. Commit per task; never push.
- `title` in the API response is unchanged; every delivery query is scoped by `user_id`.

## Review Focus

- Another subscriber's delivery of the same product: its subject never appears.
- A saved product copy from before this change (no `alert_subject`): product name, no error.
- A very long custom subject: wraps; nothing is cut off the screen.
- A push tap while offline with a saved copy: the saved subject is the heading.
- Sign-out then another account: no subject from the first (cached products are cleared).

---

### Task 1: Server sends `alert_subject`

**Files:**
- Modify: `app/Http/Resources/Api/V1/ProductResource.php`, `.ai/rules/api.md` (the `/products/{slug}` section)
- Test: the existing API product-show test file

**Interfaces:**
- Produces: `data.alert_subject: string|null`: the `subject` of the caller's most recent (`dispatched_at`, then `id`) `delivery_logs` row for this product that is `inAppFeed()` and has a non-blank subject.

- [ ] **Step 1: Failing tests:** the latest of two subjects wins; another user's row is ignored; a row not in the app's feed or without a subject is ignored; no delivery gives null; `title` unchanged.
- [ ] **Step 2:** FAIL. **Step 3:** Implement with `$request->user()`. **Step 4:** PASS; Pint.
- [ ] **Step 5:** Commit `API: send the caller's alert subject with a product`.

### Task 2: App heads the screen with the alert's title

**Files:**
- Modify: `app/NativeComponents/{ProductView,InboxScreen,AlertDetail}.php`, `resources/views/native/product-view.blade.php`
- Test: `tests/Feature/` product view, inbox and alert detail tests

**Interfaces:**
- Consumes: `data.alert_subject`.
- Produces: `ProductView::alertTitleData(mixed $title): array` (`{title, alert: true}`, empty as `titleData` when blank); push path navigation data `['push' => true]`; `ProductView::heading(): string`.
- `heading()`: opened with `alert` → the known title; else with `push` → non-blank `product['alert_subject']`; otherwise `product['title']`.

Behaviour:
- Inbox `open()` and `AlertDetail::openProduct()` use `alertTitleData`; Inbox's `openProduct` push navigation passes `push`. Home and Products are unchanged.
- The loaded view prints `heading()`; the loading view is unchanged.

- [ ] **Step 1: Failing tests:** one per row of the spec's table; push with no `alert_subject` (absent, null, blank) shows the product name; push offline with a saved copy shows its subject; each caller passes the right data.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Whole app suite; `php artisan native:validate`; Pint; PASS.
- [ ] **Step 5:** Commit `Product: head an alert's product with the alert's title`.

## After the tasks (owner)

Release the server and rebuild the app; check the heading from the Inbox and from a real push tap.

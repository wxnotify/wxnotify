# Web Product Search Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Subscribers can search the product archive on the web Product Feed, as in the mobile app.

**Architecture:** A Livewire component on the Product Feed page reads through the existing `SearchProducts` action and renders the same rows as the feed. It tells the page by browser event when results are showing. Recent searches live in `localStorage`.

**Tech Stack:** Laravel 13, Filament v5, Livewire v4, Alpine, Pest.

**Spec:** `docs/superpowers/specs/2027-01-01-web-product-search-design.md`

## Global Constraints

- Branch `web-product-search`; no new dependencies, no new base folders, no migration, no API or mobile change.
- Copy, verbatim: placeholder "Name or ID, such as AFD or AFDMOB"; "Type at least 2 characters to search."; "No products found."; "WxNotify could not search products. Try again in a moment."; buttons "Search", "Filters", "Show more", "Back to live", "Clear".
- Periods: `'' => Any time`, `hour => Past hour`, `day => Past 24 hours`, `week => Past 7 days`, `month => Past 30 days`.
- 25 results a page; 10 recent searches; 60 searches a minute per user.
- Use `x-bind:hidden`, not `x-show`, for anything that must be checked in the Browser pane.
- Outside text reaches the DOM only through Blade escaping or `x-text`.

## Review Focus

- A recent search naming a type or office that no longer exists, or hand-edited storage: a message, never an error page (Task 2 test).
- `%` or `_` typed as the search text matches literally (covered by `SearchProducts`; Task 2 asserts it once).
- A second person signing in on the same browser must not see the first one's recents (Task 3).
- Live products arriving during a search must not bring the feed back or disturb results (Task 3).
- Blocked or full `localStorage`: search still works, recents are just empty (Task 3).

---

### Task 1: Share what the feed and the app already do

**Files:**
- Modify: `app/Actions/Products/ListLiveProducts.php`, `app/Filament/Dashboard/Pages/LiveWeather/Products.php`, `resources/views/filament/dashboard/pages/live-weather/products.blade.php`, `app/Support/IssuingOffice.php`, `app/Http/Controllers/Api/V1/NwsOfficeController.php`, `app/Http/Requests/SearchProductsRequest.php`
- Create: `resources/views/filament/dashboard/pages/live-weather/product-row.blade.php`
- Test: `tests/Feature/ListLiveProductsTest.php`

**Interfaces (produces):**
- `ListLiveProducts::rows(Collection $products): array` — public; loads `product:id,name,family` and the segments itself, then returns the feed row shape.
- `Products::isLinkable(?string $url): bool` — becomes `static`.
- `IssuingOffice::options(): array` — `list<array{code: string, label: string}>`, as `/nws-offices` returns now.
- `SearchProductsRequest::filterRules(): array` — the `q`, `type`, `wfo`, `period` rules; `rules()` uses it.
- `product-row.blade.php` takes `$row`, `$timezone`.

- [ ] **Step 1: Failing test** `rows() builds feed rows from search results`: search for a product with a catalog product and an event segment, assert `rows()` equals what `find()` returns for the same id.
- [ ] **Step 2:** Run it. Expected: FAIL (method missing).
- [ ] **Step 3:** Make the changes above; move the feed's `<li>` into the partial unchanged.
- [ ] **Step 4:** Run `ListLiveProductsTest`, `LiveWeatherProductsPageTest`, `ApiProductsTest`, `ApiLiveProductsTest` and `git grep -l nws-offices tests`'s files. Expected: all PASS.
- [ ] **Step 5:** Commit (with the spec and this plan).

### Task 2: The search component

**Files:**
- Create: `app/Filament/Dashboard/Pages/LiveWeather/ProductSearch.php` (extends `Livewire\Component`, uses `LimitsDataCalls`), `resources/views/filament/dashboard/pages/live-weather/product-search.blade.php`
- Test: `tests/Feature/ProductSearchTest.php` (`php artisan make:test --pest ProductSearchTest`)

**Interfaces (produces):**
- Public `string $query`, `?int $type`, `string $wfo`, `string $period`, `bool $filtersOpen`; `#[Locked]` `array $results`, `?string $cursor`, `bool $showing`; `?string $message`.
- `search(): void`, `updated()` for the three filters (searches), `loadMore(): void`, `backToLive(): void`, `runRecent(mixed $entry): void`.
- Events: `product-search-showing` `{showing: bool}` when `showing` changes; `product-search-ran` `{q, type, wfo, period, label}` after a successful first page, `label` as "AFD · Type · MOB · Past 7 days" (unused parts left out).

- [ ] **Step 1: Failing tests**, one behaviour each:
  - text search shows matches newest first and dispatches both events with the label
  - one character shows the message and searches nothing
  - filters alone search; empty search with no filters clears `showing`
  - type, office and period each narrow the results; changing one searches at once
  - 26 matches give 25 and `loadMore()` adds the 26th without repeats
  - `backToLive()` clears text, filters and results
  - no matches shows "No products found."
  - `runRecent()` runs a valid entry; a non-array, unknown office, unknown period or array value shows the failure message without throwing
  - `%` matches literally
  - the 61st search in a minute shows the failure message and queries nothing
  - a row links by `Products::isLinkable()`; a name with markup is escaped
- [ ] **Step 2:** Run them. Expected: FAIL (class missing).
- [ ] **Step 3:** Implement. Validate with `Validator::make(..., SearchProductsRequest::filterRules())` after the same upper-casing of `wfo`; results come from `SearchProducts` then `ListLiveProducts::rows()`; catch `Throwable` around the search, `report()` it and set the failure message. Types from `ListProductTypes` as `<optgroup>`s, offices from `IssuingOffice::options()`.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit.

### Task 3: Put it on the page, with recent searches

**Files:**
- Modify: `products.blade.php`, `product-search.blade.php`
- Test: `tests/Feature/ProductSearchTest.php`

**Interfaces (consumes):** Task 2's events and `runRecent()`.

- [ ] **Step 1: Failing test** `the product feed page carries the search above the feed`: assert the Products page HTML has the placeholder before `data-category-chips`, and the recents key ends in the signed-in user's id.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Include the component inside the page's `x-data` root. Add `searching` to `wxLiveProducts`, set from `product-search-showing`; hide the chips, Pause, status chip, pill and list with `x-bind:hidden`. In the component view, an Alpine block keeps recents under `wxnotify.productSearch.recents.{userId}` (try/catch): shown when the box has focus and results are not showing; newest first, max 10; same `q/type/wfo/period` moves to the top; a filter change on the search just made replaces it; "Clear" removes the key.
- [ ] **Step 4:** Run `ProductSearchTest` and `LiveWeatherProductsPageTest`. Expected: PASS. `npm run build`.
- [ ] **Step 5:** In a local browser, desktop and 375px: search, filters, Show more, Back to live, recents run and Clear, reload keeps recents, a live product during a search changes nothing on screen.
- [ ] **Step 6:** Full suite in parallel, Pint, commit.

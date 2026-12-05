# Mobile Live Products Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Live view on the app's Products tab listing the newest products, refreshed every 10 seconds, beside the existing search.

**Architecture:** The web page's product selection and row building move into one action, used by the page and by a new `GET /api/v1/products/live`. `ProductsScreen` gains a view switch and a timed refresh that replaces the list.

**Tech Stack:** Laravel 13, Filament v5, Pest; NativePHP Mobile 4.9.

**Spec:** `docs/superpowers/specs/2026-12-05-mobile-live-products-design.md` (backend repo)

## Global Constraints

- Repos: backend `/Users/jimmy/Documents/WxNotify/wxnotify-nextgen`, app `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`. Follow each repo's `.ai/rules`.
- Backend tests and Pint: `docker compose exec -T front-end ...`. App: on the host. Pint `--dirty --format agent` in each.
- No new dependency, no migration. Do not run `native:run`. Commit per task; never push.
- The live list never carries or logs bulletin text; never test products, replays or untitled products.
- Newest 50, newest first. App refresh every 10 seconds.
- Exact copy: `Live`, `Search`, `Pause`, `Resume`, `Paused`, `Offline`, `No product types selected.`, `No products to show yet.`
- Nothing from the live feed is written to `LocalCache`.
- The web page behaves as before; `LiveWeatherProductsPageTest.php` passes without edits.

## Review Focus

- A refresh that fails while rows are shown: the rows stay, with a status note; the next success clears it.
- Chips changed or Pause pressed: no stale or paused list gets overwritten on the next tick.
- Switching to Search and back, or opening a product and returning: search text and results survive; Live refreshes.
- A server without the endpoint (404 or "live" read as a slug): error in Live, Search works, no crash.
- A junk row (missing keys, null office, headline or `view_url`): shown or skipped, never an exception.

---

### Task 1: Shared live product list (backend)

**Files:**
- Create: `app/Actions/Products/ListLiveProducts.php`
- Modify: `app/Filament/Dashboard/Pages/LiveWeather/Products.php`
- Test: `tests/Feature/ListLiveProductsTest.php`; existing `LiveWeatherProductsPageTest.php`

**Interfaces:**
- Produces: `ListLiveProducts::__invoke(array $categories, int $limit, ?int $afterId = null): array` where `$categories` is `list<LiveProductCategory>` and the result is the page's current row list `array{id, name, office, headline, issued_at, category, view_url}`; `ListLiveProducts::find(array $categories, int $id): ?array` (one row, same shape, for the page's live listener).

- [ ] **Step 1: Failing tests:** newest first and capped at the limit; test products, replays and untitled left out; each category filters (Other includes unclassified); `[]` gives `[]`; `afterId` gives only newer.
- [ ] **Step 2:** Run; FAIL.
- [ ] **Step 3:** Move `listable()`, `whereTitled()`, `whereInSelectedCategories()` and `buildRows()` into the action; the page calls it. Keep the selected columns (never `text`).
- [ ] **Step 4:** Run both test files and Pint; PASS. Update the `.ai/rules/live-weather.md` lines that name `buildRows()`/`listable()` with the `record-rule` tool.
- [ ] **Step 5:** Commit `Live products: share the list with other callers`.

### Task 2: The endpoint (backend)

**Files:**
- Create: `app/Http/Requests/ListLiveProductsRequest.php`
- Modify: `app/Http/Controllers/Api/V1/ProductController.php` (`live`), `routes/api.php`, `.ai/rules/api.md`
- Test: `tests/Feature/ApiLiveProductsTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces: `GET /api/v1/products/live?categories[]=…` (`api.v1.products.live`, registered before `/products/{slug}`): `data[]` = `{id, name, office, headline, issued_at, category, category_label, view_url}`, `meta.categories` = `[{value, label}]` in enum order. `categories` is a nullable array of `LiveProductCategory` values; absent means all.

- [ ] **Step 1: Failing tests:** response shape and no `text` key; at most 50; category filter; unknown value, non-array and nested value are 422; no token 401; beacon token 403; `live` is not treated as a slug; `meta.categories` present when the list is empty.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run with `ApiProductsTest.php`, `ApiProductShowTest.php`; Pint; PASS.
- [ ] **Step 5:** Commit `API: the live product list`.

### Task 3: App client

**Files:**
- Modify: `app/Services/WxNotifyApi.php`
- Test: `tests/Feature/WxNotifyApiProductsTest.php`

**Interfaces:**
- Produces: `WxNotifyApi::liveProducts(array $categories = []): array` returning `array{data: list<array{id: int, name: string, office: ?string, headline: ?string, issued_at: string, category_label: string, view_url: ?string}>, categories: list<array{value: string, label: string}>}`. Rows without an integer `id`, a string `name` or a parseable `issued_at` are dropped. A 404 raises an `ApiException`.

- [ ] **Step 1: Failing tests:** categories sent as `categories[]` and omitted when empty; junk rows and junk `meta` normalised; 404 raises.
- [ ] **Step 2:** FAIL. **Step 3:** Implement, reusing the private `categories()` normaliser. **Step 4:** PASS; Pint.
- [ ] **Step 5:** Commit `Products: fetch the live list`.

### Task 4: The two views and the feed (app)

**Files:**
- Modify: `app/NativeComponents/ProductsScreen.php`, `resources/views/native/products-screen.blade.php`
- Create: `resources/views/native/partials/products-live.blade.php`, `products-search.blade.php` (today's content, unchanged)
- Test: create `tests/Feature/ProductsLiveTest.php`; `ProductsScreenTest.php` switches to Search first where it renders the search view

**Interfaces:**
- Consumes: Task 3; `Haptics::selection()`; `ProductLinkTarget::slugFrom()`; `ProductView::titleData()`.
- Produces: `public string $view = 'live'` (`live`|`search`); `showLive()`, `showSearch()`, `togglePause()`, `toggleCategory(int $index)`, `refreshLive()`, `openLive(int $id)`, `#[Poll(10000)] pollLive()`, `onResume()`, `#[On(AppForegrounded::class)] foregrounded(int $secondsAway)`. Refs `view-live`, `view-search`, `live-pause`, `live-category-{value}`, `live-product-{id}`, `live-status`.

Behaviour:
- `mount()` loads the feed (and the search filters as today). All categories on; before the first answer, no filter is sent.
- `pollLive`, `onResume` and `foregrounded` fetch only when `view` is live, not paused and at least one category is on. If the poll turns out to run while the app is backgrounded (check `AppBackgrounded`), gate it too.
- `foregrounded` with 60 seconds or more away drops the shown rows before fetching.
- `showLive`, resume and a chip change fetch at once. A chip change drops the shown rows first. With none on, no request.
- `Offline` keeps rows and sets status `Offline`; other `ApiException` keeps rows and sets `WxNotify could not load live products.`; `Unauthenticated` signs out. Success clears both.
- Status: `Paused`, else the failure, else `Live`.
- Row: name; `M j, g:i A T` in the device timezone (reuse the formatter `AlertDetail` uses) · office · category label; headline if present. Not tappable without a slug.
- Chips styled as the Inbox's, in a horizontal scroll-view, handler arguments by position. Views keep `include('native.partials.tabs')` once.

- [ ] **Step 1: Failing tests**, one per behaviour bullet and Review Focus line, including: opening the screen shows Live and requests `/api/v1/products/live`; a tick on Search or paused sends nothing; search results survive `showSearch → showLive → showSearch`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Whole app suite, `php artisan native:validate`, Pint; PASS.
- [ ] **Step 5:** Commit `Products: a live view beside search`.

## After the tasks (owner)

Release the server first, then rebuild the app. On a phone: the list updates by itself, scrolling stays tolerable as rows arrive, Pause holds it.

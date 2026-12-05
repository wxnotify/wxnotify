# Mobile Inbox Filter Chips and Search Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Filter chips and a title search on the app's Inbox, filtered by the server.

**Architecture:** `GET /api/v1/alerts` gains `category`, `unread` and `search`, applied to whole alert groups, plus `meta.categories`. `InboxScreen` shows a filtered list without ever writing it to the saved feed.

**Tech Stack:** Laravel 13, PostgreSQL, Pest; NativePHP Mobile 4.9.

**Spec:** `docs/superpowers/specs/2026-12-04-mobile-inbox-filter-and-search-design.md` (backend repo)

## Global Constraints

- Repos: backend `/Users/jimmy/Documents/WxNotify/wxnotify-nextgen`, app `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`. Follow each repo's `.ai/rules`.
- Backend tests and Pint: `docker compose exec -T front-end ...`. App: `php artisan test --compact` on the host. Pint `--dirty --format agent` in each.
- No new dependency, no migration. Do not run `native:run`. Commit per task; never push.
- With no new parameter the endpoint's rows, order, ids, cursors and `unread_count` are unchanged.
- Filters select groups; they never change a group's rows, id, time or cursor (so filter on the grouped subquery's outer query, as `has_push` is).
- `search`: max 100 characters, case-insensitive, `\`, `%`, `_` literal, matches `delivery_logs.subject` only.
- Filtered results are never written to `LocalCache`'s feed, cursor or `as_of`.
- Exact copy: `No alerts match.`, `Search and filters need a connection.`, field placeholder `Search alerts`.
- Feed queries always scope by `user_id`.

## Review Focus

- A group with rows in two states (one channel unread push, one other channel): filters judge the group, and its time and id are unchanged.
- Search text containing `%`, `_`, `\`, an apostrophe or an emoji: literal match, no error.
- "Load more" while a filter or search is active: the next page keeps the same parameters.
- Opening an alert from a filtered list and coming back: the filtered list is still there.
- Sign-out then another account: no chips or categories left from the first.

---

### Task 1: Server filters

**Files:**
- Modify: `app/Http/Requests/ListAppAlertsRequest.php`, `app/Http/Controllers/Api/V1/AlertController.php` (`index`), `app/Actions/Alerts/ListAppAlerts.php`
- Test: `tests/Feature/ApiAlertsTest.php`, `tests/Feature/ListAppAlertsTest.php`

**Interfaces:**
- Produces: `ListAppAlerts::__invoke(User $user, int $limit = 25, ?string $before = null, ?string $category = null, bool $unread = false, ?string $search = null): array`
- Request: `category` nullable, an `AlertCategory` value; `unread` nullable boolean (`1`/`0`); `search` nullable string max 100. A blank search is no search.

- [ ] **Step 1: Write failing tests**, using the files' existing helpers/factories:
  - `category selects whole alerts and leaves their id, time and channels as they were`
  - `unread selects alerts with an unread feed row`
  - `search matches the subject ignoring case`
  - `search treats % _ and backslash literally` (dataset, including an apostrophe)
  - `the filters combine, page with the cursor and never show another subscriber's alerts`
  - `an alert that is not in the app's feed is not found by any filter`
  - `an unknown category, a long search or a non-boolean unread is refused` (422)
- [ ] **Step 2:** Run both files; expect FAIL.
- [ ] **Step 3:** Implement. In the grouped subquery add, only when asked for, `selectRaw('bool_or(category = ?) AS in_category', [$category])`, `selectRaw('bool_or(('.DeliveryLog::IN_APP_FEED_SQL.') AND read_at IS NULL) AS is_unread')` and `selectRaw('bool_or(subject ILIKE ?) AS matches', ['%'.addcslashes($search, '\\%_').'%'])`; add the matching `where(..., true)` on the outer query.
- [ ] **Step 4:** Run tests and Pint; expect PASS.
- [ ] **Step 5:** Check the plan on the local database with `EXPLAIN ANALYZE` for a search on the user with the most rows; record the time in the task note. If the unfiltered query's SQL changed, that is a defect.
- [ ] **Step 6:** Commit `API: filter and search the app's alert feed`.

### Task 2: Server sends the categories

**Files:**
- Create: `app/Actions/Alerts/ListAppAlertCategories.php`
- Modify: `AlertController::index`
- Test: `tests/Feature/ApiAlertsTest.php`

**Interfaces:**
- Produces: `ListAppAlertCategories::__invoke(User $user): array` returning `list<array{value: string, label: string}>`, the categories of the user's in-feed rows, in `AlertCategory` case order, unknown or null categories dropped.
- `meta.categories` is sent on requests without `before`, whatever the filters.

- [ ] **Step 1: Failing tests:** `meta lists the categories in the subscriber's feed, whatever the filters` (includes another user's category and a not-in-feed category, both absent); `a later page sends no categories`; `an empty feed sends an empty list`.
- [ ] **Step 2:** Run; FAIL. **Step 3:** Implement. **Step 4:** Run `ApiAlertsTest.php` and the other `ApiAlert*` files, Pint; PASS.
- [ ] **Step 5:** Commit `API: list the feed's alert categories`.

### Task 3: App fetches and saves the categories

**Files:**
- Modify: `app/Services/WxNotifyApi.php` (`alerts`), `app/Services/FeedSync.php`, `app/Support/LocalCache.php`
- Test: `tests/Feature/WxNotifyApiAlertsTest.php`, `tests/Feature/InboxScreenTest.php` or the cache's tests

**Interfaces:**
- Produces: `WxNotifyApi::alerts(?string $before = null, int $limit = 25, array $filters = []): array` where `$filters` is `array{category?: string, unread?: 1, search?: string}`; `meta.categories` is the list of well-formed `{value,label}` entries, or null when absent or not an array.
- `LocalCache::rememberFeedCategories(?array $categories): void`, `LocalCache::feedCategories(): ?array`. `FeedSync::sync()` stores what the page sent.

- [ ] **Step 1: Failing tests:** filters are sent as query parameters and omitted when empty; categories normalised (absent, junk, valid); a sync saves them; clearing the cache at sign-out removes them.
- [ ] **Step 2:** FAIL. **Step 3:** Implement, adding the key wherever `LocalCache` lists what it clears. **Step 4:** PASS, Pint.
- [ ] **Step 5:** Commit `Inbox: fetch and keep the feed's categories`.

### Task 4: App filter chips

**Files:**
- Modify: `app/NativeComponents/InboxScreen.php`, `resources/views/native/inbox-screen.blade.php`
- Test: `tests/Feature/InboxScreenTest.php`

**Interfaces:**
- Consumes: Task 3; `App\Services\Haptics::selection()`.
- Produces: `public ?array $categories`; `public string $filter = 'all'` (`all`, `unread` or a category value); `selectFilter(string $filter): void`; `isFiltering(): bool`; private `loadFiltered(): void` and `filters(): array`. Chip refs `inbox-filter-{value}`.

Behaviour:
- Chips (styled like the Home pills, in a horizontal scroll-view) show only when `$categories` is a non-empty list: `All`, `Unread`, then each label.
- `selectFilter` ignores the current or an unknown value; otherwise ticks, then loads. `all` with no search paints the saved feed and refreshes it.
- While filtering, refresh and `onResume` never paint or replace from the saved feed; a refresh replays pending reads, calls `alerts(filters:)`, and passes the rows and unread count through `AlertReadState::applyFeed`. `onResume` only applies cached read flags.
- `loadMore` sends the same filters. Changing filter resets the cursor and sets `lastPageLoadedAt` to now, so a queued end-reached event is ignored.
- Offline on a filtered load: `filter` returns to `all`, search clears, the saved list shows, and `$error` is `Search and filters need a connection.`
- Filtered and empty: `No alerts match.` instead of `No alerts yet`.

- [ ] **Step 1: Failing tests**, one per bullet above (chips hidden with null and `[]`; tick once per real change; the saved feed, cursor and `as_of` unchanged after filtering; "Mark all as read" still sends no filter).
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run `InboxScreenTest.php`, `AlertTapReadTest.php`, `TabScreensBadgeTest.php`; Pint; PASS.
- [ ] **Step 5:** Commit `Inbox: filter chips`.

### Task 5: App search

**Files:** as Task 4.

**Interfaces:**
- Produces: `public bool $searchOpen`, `public string $search = ''`, `toggleSearch(): void`, `updatedSearch(): void`. Refs `inbox-search-toggle`, `inbox-search-field`, `inbox-search-close`.

Behaviour:
- A magnifier pressable (with an a11y label) fixed right of the chip scroll-view; shown only with the chips.
- Open: an `outlined-text-input` above the chips, `native:model.debounce.400ms="search"`, `max-length="100"`, placeholder `Search alerts`, with a close pressable.
- The trimmed text is sent as `search` with the chip's filter; blank sends none. Closing clears it and reloads for the chip (the saved feed when `all`).
- `isFiltering()` is true while the trimmed search is non-empty.

- [ ] **Step 1: Failing tests:** opening and closing; combined with a category; blank and spaces send nothing; load more keeps the search; opening an alert and resuming keeps the list; offline copy; hidden without chips.
- [ ] **Step 2:** FAIL. **Step 3:** Implement; check the native icon and input attributes against `products-screen.blade.php`. **Step 4:** Run the whole app suite, `php artisan native:validate` if it passes today, Pint; PASS.
- [ ] **Step 5:** Commit `Inbox: search alerts by title`.

## After the tasks (owner)

Rebuild onto a phone; check the layout, the keyboard and typing feel. The chips appear only once the server runs a release containing Tasks 1 and 2.

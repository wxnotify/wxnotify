# SPC Outlook Graphic on the Product Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Day 1, 2, 3 and 4-8 outlook product pages show SPC's matching graphic, and a subscriber can hold the alert until it is ready.

**Architecture:** Ingesting one of the four outlook texts records a wanted graphic. A command run every minute accepts SPC's picture only when its times match the text, stores one copy, and releases alerts held for it. The product page and API serve the stored copy.

**Tech Stack:** Laravel 13, Filament v5, Pest; NativePHP Mobile v4 for the app.

**Spec:** `docs/superpowers/specs/2027-01-01-outlook-graphic-design.md`

## Global Constraints

- Products by catalog `code`: `SPC.OUTLOOK` → `day1`, `DY2` → `day2`, `DY3` → `day3`, `D48` → `day48`.
- Toggle label: **Wait for the outlook graphic**. Help text: `Holds the alert until SPC's graphic is ready, for up to 20 minutes, then sends it anyway.` Default off; any channel.
- Alerts wait until 20 minutes after `received_at`; the check continues until 140 minutes after it.
- No picture in any notification, email or chat message. Severe Weather Outlook report unchanged.
- Replays and test products are never recorded or held.
- Never show a previous issuance's picture; never lose or double-send a held alert.
- Stored on `OutlookMapDisk::disk()` under `outlook-graphics/`. A multi-server install needs `OUTLOOK_MAPS_DISK` shared between servers (the disk has `throw=false`: check `put()` for false).
- SPC requests: fixed URLs only, no redirects, 5 s timeout, 1 MiB, type and magic-byte checks; log status or exception class only.
- Backend work on branch `outlook-graphic` from `main`; app work on a branch of the same name in `../wxnotify-mobile`. Commit per task, do not push. Leave the existing `.gitignore` edit and the app's `nativephp.lock` edit uncommitted.
- Read `.ai/rules/{pipeline,models,app-jobs,jobs,commands,alerts,alert-rules,filament,api,feature,support}.md` (and the app's `.ai/rules`) before editing.

## Review Focus

1. Day 2 issued twice with the same valid period: the 17:30 text never shows or is released by the 06:00 picture.
2. SPC answers 200 with yesterday's image, or map data for another period: not accepted.
3. A held rule is deactivated, deleted, or its channel removed before release: no error, nothing wrong sent.
4. The page is opened before the queue has recorded the graphic: it is not cached for a year without it.
5. A Day 1 risk-area rule re-matched by the `ptsdy1` backfill while its alert is held: one alert.

---

### Task 1: Find and keep the matching graphic

**Files:**
- Create: migration `create_outlook_graphics`, `app/Models/OutlookGraphic.php` (+ factory), `app/Support/OutlookGraphicKey.php`, `app/Actions/Weather/FindOutlookGraphic.php`, `app/Actions/Weather/RecordWantedOutlookGraphic.php`, `app/Console/Commands/CheckOutlookGraphics.php`
- Modify: `app/Actions/Weather/GetSpcOutlookGraphic.php`, `app/Jobs/ProcessIngestedProduct.php`, `bootstrap/app.php`, `app/Models/IngestedProduct.php`
- Test: `tests/Feature/OutlookGraphicTest.php`

**Interfaces (produces):**
- Table `outlook_graphics`: `ingested_product_id` (unique, cascade), `key` string, `status` `waiting|ready|gave_up`, `path` nullable, `mime` nullable, `alerts_wait_until`, `check_until`.
- `OutlookGraphicKey::for(?Product $product): ?string`
- `IngestedProduct::outlookGraphic(): HasOne`
- `GetSpcOutlookGraphic::fresh(string $key): ?array{bytes: string, mime: string, modified_at: CarbonImmutable}` (no cache; null without a `Last-Modified`)
- `FindOutlookGraphic::__invoke(OutlookGraphic $wanted): ?array{bytes: string, mime: string}`
- `RecordWantedOutlookGraphic::__invoke(IngestedProduct $product): void`
- Command `outlook:check-graphics`, scheduled `everyMinute()->withoutOverlapping(5)`.

**Matching rule:**
- Text line `/^\s*VALID\s+(\d{6})Z\s*-\s*(\d{6})Z/mi` (SPC writes `Valid 012000Z - 021200Z`).
- Map data under `https://www.spc.noaa.gov/products/outlook/`: `day1otlk_cat.nolyr.geojson`, `day2otlk_cat…`, `day3otlk_cat…`; for `day48`, start from `day4otlk_prob.nolyr.geojson`, end from `day8otlk_prob.nolyr.geojson`.
- `substr(VALID, 6, 6)` must equal the text's start and `substr(EXPIRE, 6, 6)` its end. A fetched file with no features skips this comparison; a failed fetch or a missing `VALID` line in the text is no match.
- Image `modified_at >= issuedAt - 10 minutes` (`GenerateViewSlug::issuedAt()`, else `received_at`).

- [ ] **Step 1: Write failing tests** (`Http::fake`, `Storage::fake('local')`, `travelTo`). Bulletin text `"ACUS01 KWNS 012002\nSWODY1\nValid 012000Z - 021200Z\n"`, `wmo_ddhhmm` `012002`:
  - `it('records a wanted graphic for each outlook product')` — dataset of the four codes; `alerts_wait_until` = received + 20 min, `check_until` = received + 140 min.
  - `it('records none for a replay, a test product or another product')`
  - `it('stores the graphic whose times match the text')` — status `ready`, file exists, mime `image/png`.
  - `it('refuses a picture that does not belong to the text')` — dataset: map `VALID` of another period; `Last-Modified` 11 minutes before issue; no `Last-Modified`; map fetch 500. Status stays `waiting`.
  - `it('matches the days 4-8 period from day 4 to day 8')` — text `Valid 041200Z - 091200Z`.
  - `it('gives up on an older issuance when a newer one arrives')` — two Day 2 bulletins with the same valid period; the older is `gave_up` (Review Focus 1).
  - `it('gives up after the check window')`
  - `it('stays waiting when the file cannot be written')`
- [ ] **Step 2:** Run `pest tests/Feature/OutlookGraphicTest.php`. Expected: FAIL.
- [ ] **Step 3:** Implement. `ProcessIngestedProduct` calls the recorder before matching, only when `replay_of_id` is null, catching and logging by class. Recording marks older `waiting` rows of the same key `gave_up`. The command handles each `waiting` row in its own try/catch.
- [ ] **Step 4:** Run the file, plus `ProcessIngestedProductTest`, `OutlookPairingDelayTest` and the outlook report tests. Expected: PASS.
- [ ] **Step 5:** Commit `Outlooks: keep SPC's graphic that belongs to each outlook text`.

### Task 2: Hold and release alerts

**Files:**
- Create: migration `add_wait_for_graphic` (pivot `alert_rule_product.wait_for_graphic` boolean default false; table `outlook_graphic_holds`), `app/Models/OutlookGraphicHold.php`, `app/Actions/Weather/SendWeatherAlert.php`, `app/Actions/Weather/ReleaseOutlookGraphicHolds.php`
- Modify: `app/Actions/Weather/MatchWeatherAlertRules.php`, `app/Models/AlertRule.php`, `CheckOutlookGraphics`
- Test: `tests/Feature/OutlookGraphicHoldTest.php`

**Interfaces:**
- Holds: `outlook_graphic_id`, `alert_rule_id`, `notification_channel_id` (all cascade), `location_id` (nullable, null on delete); unique on the first three. These products are not VTEC, so no segments.
- `SendWeatherAlert::__invoke(AlertRule $rule, NotificationChannel $channel, IngestedProduct $product, ?Location $location, array $segmentIds = []): void` — the per-channel body of `dispatchOrSuppress()` moved unchanged (already-logged guard, schedule, dispatch).
- `AlertRule::waitsForGraphic(int $productId): bool` (pivot added to `products()` `withPivot`).
- `ReleaseOutlookGraphicHolds::__invoke(): void` — releases every hold whose graphic is not `waiting` or whose `alerts_wait_until` has passed: `SendWeatherAlert`, then delete the hold.

- [ ] **Step 1: Write failing tests** (`Queue::fake`):
  - `it('holds the alert of a rule that waits for the graphic')` — no `DeliverWeatherAlert` pushed, one hold.
  - `it('sends at once when the rule does not wait, or the graphic is already ready')`
  - `it('releases a held alert once the graphic is ready')`
  - `it('releases a held alert after 20 minutes without one')`
  - `it('records it as held when a quiet schedule covers the release time')`
  - `it('sends one alert when the outlook is matched twice while held')` (Review Focus 5)
  - `it('copes with a rule or channel deleted while held')` and `it('logs a deactivated rule as skipped on release')` (Review Focus 3)
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Hold in `dispatchOrSuppress` per channel (`insertOrIgnore`) before `SendWeatherAlert`; the command releases after checking graphics. Add a short section to `.ai/rules/pipeline.md`: outlook alerts may be held, release goes through `SendWeatherAlert`.
- [ ] **Step 4:** Run the new file, `MatchWeatherAlertRulesTest`, `DeliverWeatherAlertTest`, `OutlookPairingDelayTest`, and the schedule tests. Expected: PASS.
- [ ] **Step 5:** Commit `Alerts: hold an outlook alert until its graphic is ready`.

### Task 3: The setting, web and API

**Files:**
- Modify: `app/Actions/Alerts/{SaveAlertRule,BuildAlertRuleOptions}.php`, `app/Http/Requests/SaveAlertRuleRequest.php`, `app/Http/Resources/Api/V1/AlertRuleResource.php`, `app/Support/ProductMatching.php`, `.../Schemas/ProductMatchingTable.php`, `resources/views/filament/dashboard/alert-rules/product-matching-table.blade.php`
- Test: `tests/Feature/OutlookGraphicSettingTest.php`

**Interfaces (the app relies on these):**
- Options: each product has `has_graphic: bool`.
- Save: flat `graphic_wait_product_ids: list<int>` with `product_ids`; or `product_settings.*.wait_for_graphic: bool`. Neither key present → stored values kept. Ignored for a product without a graphic.
- Read: rule has `graphic_wait_product_ids: list<int>`; each `product_settings` entry has `wait_for_graphic`.
- Web row state key `wait_for_graphic` (default false).

- [ ] **Step 1: Write failing tests:**
  - `it('saves the setting through the dashboard form and shows it on edit')`
  - `it('saves it through the API in both shapes')` (dataset)
  - `it('keeps the stored setting when an older client sends neither key')`
  - `it('ignores it for a product without a graphic')`
  - `it('tells the client which products have a graphic')`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Web: a checkbox with the label and help text, inside a switched-on row of the four products only, deferred `wire:model` like the other row inputs. `graphic_wait_product_ids` joins `PRODUCT_KEYS` but not the keys `product_settings` prohibits.
- [ ] **Step 4:** Run the new file and every `*AlertRule*` test. Expected: PASS.
- [ ] **Step 5:** Commit `Alerts: let an outlook alert wait for its graphic (web and API)`.

### Task 4: Product page and product API

**Files:**
- Create: `app/Http/Controllers/ProductGraphicController.php`, `app/Actions/Products/GetProductGraphic.php`
- Modify: `routes/public.php`, `app/Http/Controllers/ViewProductController.php`, `resources/views/view-product/show.blade.php`, `app/Http/Resources/Api/V1/ProductResource.php`
- Test: `tests/Feature/OutlookGraphicPageTest.php`

**Interfaces:**
- `GET /view-product/{slug}/graphic` (public, same domain group): stored bytes, stored mime, `nosniff`, `public, max-age=31536000, immutable`; 404 when not ready, unreadable, or a test product in production.
- `GetProductGraphic::__invoke(IngestedProduct $product): ?array{url: ?string, animated: bool, pending: bool}` — `url` = `viewUrl().'/graphic'` when ready; `pending` when the row is `waiting`, or there is no row and an eligible real product was received under 5 minutes ago; otherwise null.
- API field `graphic` with that shape (or null).

- [ ] **Step 1: Write failing tests:**
  - `it('shows the graphic above the product text')`
  - `it('says the graphic is not posted yet and caches that page for a minute')`, including the no-row case (Review Focus 4)
  - `it('shows neither graphic nor note on an older or ineligible product')` — cache header stays immutable
  - `it('serves the stored picture')` and `it('is a 404 until there is one')`
  - `it('gives the app the graphic address and pending flag')`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Image `alt` is `SPC outlook graphic`, full width. Note text: `SPC has not posted the graphic for this outlook yet. Reload the page in a few minutes.` The page keeps loading no scripts.
- [ ] **Step 4:** Run the new file and the view-product and product API tests, then the full suite (`--parallel --processes=6`) and Pint. Expected: PASS.
- [ ] **Step 5:** Commit `Products: show the outlook graphic on the product page`.

### Task 5: App — the toggle (`../wxnotify-mobile`)

**Files:**
- Modify: `app/Support/RuleFormPresenter.php`, `app/NativeComponents/RuleEditor.php`, `resources/views/native/rule-editor.blade.php`
- Test: `tests/Feature/RuleFormPresenterTest.php`, `tests/Feature/RuleEditorTest.php`

**Interfaces:** consumes Task 3's contract. Produces draft key `graphic_wait_product_ids` (in `RuleEditor::LIST_FIELDS`) and `RuleEditor::setWaitForGraphic(int $id, bool $on)`.

- [ ] **Step 1: Write failing tests:** toggle shown only under a checked product with `has_graphic`; payload sends the list with flat input, and sets `wait_for_graphic` on entries when `kept_settings` are sent; unchecking the product drops its id; an older server (no `has_graphic`) shows no toggle and sends no key.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement with a native `toggle`, same label and help text. Use the `nativephp-mobile` skill.
- [ ] **Step 4:** Run the app's suite. Expected: PASS.
- [ ] **Step 5:** Commit `Alerts: wait for the outlook graphic toggle`.

### Task 6: App — the graphic on the product screen

**Files:**
- Modify: `app/NativeComponents/ProductView.php`, `resources/views/native/product-view.blade.php`, `app/Support/LocalCache.php`, `routes/web.php`
- Test: `tests/Feature/ProductViewTest.php`

**Interfaces:** consumes `product['graphic']`. A still picture uses `native:image` (fit 0, per the app's image rule); an animated one uses a web view built with `OutlookMapPage::html()` served from its own route `/product-graphic` and its own cache slot, so it does not overwrite the alert screen's map.

- [ ] **Step 1: Write failing tests:** still image shown above the text; animated uses the web view; pending shows `SPC has not posted the graphic for this outlook yet.`; no `graphic` key (older server or saved copy) shows neither; an address that is not on WxNotify's site is ignored (`ProductLinkTarget` host rule).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the app's suite, then check a product with a graphic on the simulator (it talks to the live server: change nothing in the account; without a deployed backend, state that the device check is still open). Expected: PASS.
- [ ] **Step 5:** Commit `Products: show the outlook graphic`.

## After the tasks

- One whole-branch review of each repository.
- Draft release notes for approval and add the entry and version to the backend pull request (upgrade steps: run migrations; multi-server installs need a shared `OUTLOOK_MAPS_DISK`). Push, merge and tag only on the owner's word.
- Deploy the server before building the app.

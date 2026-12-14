# Change the Products of a Mixed-Matching Alert in the App Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** In the app, add and remove the products of an alert whose products match differently.

**Architecture:** The server already returns `product_settings` per product and accepts it back. The app keeps the
entries it read, asks for one matching for the added products, and sends `product_settings` when the products changed.
No server code changes; one server test pins the contract.

**Tech Stack:** NativePHP Mobile 4.9 (app, `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`), Laravel 13 (backend,
this repo), Pest.

**Spec:** `docs/superpowers/specs/2026-12-13-app-mixed-alert-products-design.md`

## Global Constraints

- Exact copy: `Products you keep are matched as before. Change how they match on the web.`,
  `Matching for new products`, `One of this alert's existing products needs fixing on the web.`
- Kept entries go back as read, except `custom_subject_template`, which is **omitted**: the server then keeps the
  stored subject. (The API reports `null` for a free account's stored subject, so sending it back would erase it.)
- Kept SPC & WPC entries **must** carry their `risk_levels`; the server empties them otherwise.
- `product_settings` is never sent with `product_ids`, `matching_mode`, `location_ids`, `wfo` or `county_zone_codes`.
- A rule without `product_settings` in its response keeps today's web-only notice.
- App rules: `.ai/rules/native-components.md`, `.ai/rules/support.md`, `.ai/rules/tests.md`.
- Commit in each repo; do not push.

## Review Focus

- Renaming a mixed alert without touching products must send no product keys, even if a kept product is now invalid.
- A kept product the server rejects must show the web-fix message and leave the form open.
- A server or cached rule without `product_settings` must not send an empty product list.
- Removing every original product and adding others must send only the new entries.
- A free account's stored subject lines must survive adding a product.

## Task 1: The form logic

**Files:** Modify `app/Support/RuleFormPresenter.php`; test `tests/Feature/RuleFormPresenterTest.php` (app).

**Interfaces — produces:**
- draft key `kept_settings`: list of the rule's `product_settings` entries, `[]` by default. `draftFromRule()` fills it
  only for a mixed rule, and then blanks `matching_mode`, `location_ids`, `wfo`, `county_zone_codes`, `risk_levels`
  (those now describe the added products).
- `editsMixedProducts(array $draft): bool` — mixed, product category, `kept_settings` not empty.
- `addedProductIds(array $draft): array<int, int>` — `product_ids` not among the kept entries.
- `fieldErrors(array $draft, array $errors): array<string, string>` — server errors keyed for the form.

**Behaviour when `editsMixedProducts()`:**
- `fields()`: `kept_notice`, `products`, then only when something was added: `new_matching_heading`, `risk_levels`
  (if the added products have any), `matching_mode`, and the mode's `locations` / `wfo` / `county_zone_codes`.
- `riskLevelChoices()` and `allowedModes()` consider the added products only; `allowedModes()` also drops modes that
  any added product's `modes` list (from the options, when present) does not include.
- `reconcile()`: as for a normal rule, over the added products; with none added, clear the matching fields.
- `validate()`: `product_ids` required; the existing mode checks only when something was added.
- `payload()`: no product or matching key while the set of `product_ids` equals the kept set; otherwise
  `product_settings` in `product_ids` order: the kept entry (minus `custom_subject_template`), or
  `{product_id, matching_mode, location_ids, wfo, county_zone_codes}` with unused ones empty/null, plus for SPC & WPC
  `risk_levels` limited to that product's own levels.
- `fieldErrors()`: `product_settings.N.field` for a kept entry, or bare `product_settings`, becomes `product_ids`
  (the kept case with the web-fix message); for an added entry it becomes `field`. Other keys pass through.

- [ ] **Step 1: Write the failing tests** (helper `mixedWithSettings()` = `mixedApiRule()` plus two entries: product 20
  mode `risk_area`, locations `[7]`, subject `null`, levels `['SLGT']`; product 21 mode `nationwide`, levels `[]`)
  - `a mixed rule with its products' settings offers the products and keeps them until they change`: `fields()` is
    `['kept_notice', 'products']`; `payload()` has no `product_settings` or `product_ids`, also after re-ordering ids.
  - `an added product asks for its own matching`: with 22 added (add product 22 to the test options), `fields()`
    includes `new_matching_heading`, `matching_mode`; `validate()` gives `matching_mode`; with `location` mode and no
    location gives `location_ids`.
  - `saving an added product sends every kept entry as read and the new one`: exact `product_settings` array; no flat
    keys; no `custom_subject_template` inside any entry.
  - `removing products, or unticking and ticking one again`: remove 21 → one entry; untick and tick 20 → no product keys;
    remove 20 and 21 and add 22 → only 22; remove all → `validate()` gives `product_ids`.
  - `modes and risk levels follow the added products only`: an added product with `modes: ['nationwide', 'wfo']` limits
    `allowedModes()`; kept product 20's risk levels are not offered.
  - `a server error lands where the subscriber can act on it`: the three `fieldErrors()` cases above.
  - Existing mixed tests (no `product_settings`) stay unchanged and passing.
- [ ] **Step 2:** `php -d memory_limit=-1 vendor/bin/pest --compact tests/Feature/RuleFormPresenterTest.php` → the new tests FAIL.
- [ ] **Step 3:** Implement. One private helper gives "the draft as the added products see it", used by
  `riskLevelChoices()`, `allowedModes()`, `reconcile()`, `validate()` and `fields()`.
- [ ] **Step 4:** Same command → PASS.
- [ ] **Step 5:** Commit `Rule form: keep each product's matching when a mixed alert's products change`.

## Task 2: The screen

**Files:** Modify `app/NativeComponents/RuleEditor.php`, `resources/views/native/rule-editor.blade.php`; test
`tests/Feature/RuleEditorTest.php` (app).

**Interfaces — consumes:** Task 1's methods and the `kept_notice` / `new_matching_heading` field names.

- [ ] **Step 1: Write the failing tests**
  - `a mixed alert's products can be changed, with a matching for the added ones`: sees the notice and
    `Mesoscale Discussion`, not `Matching for new products`; tick the added product → heading and `Matching mode`
    appear; choose a mode, `Save rule` → PUT body carries the expected `product_settings`; `assertWentBack()`.
  - `renaming a mixed alert sends none of its products`.
  - `a kept product the server rejects is explained and the form stays open`: 422 on
    `product_settings.0.location_ids` → sees the web-fix message.
- [ ] **Step 2:** `php -d memory_limit=-1 vendor/bin/pest --compact tests/Feature/RuleEditorTest.php` → FAIL.
- [ ] **Step 3:** Add the two `@case`s to the view; the risk-levels hint says `the added products` when
  `editsMixedProducts()`. In `save()`, set `$this->errors` from `fieldErrors($this->draft, $e->errors)`.
- [ ] **Step 4:** Full app suite and `php -d memory_limit=-1 ./artisan native:validate` → PASS.
- [ ] **Step 5:** `vendor/bin/pint --dirty --format agent`; commit `Edit the products of a mixed alert in the app`.

## Task 3: Pin the server contract

**Files:** Modify the API alert-rule test in `tests/Feature/` that already covers `product_settings` (this repo).

- [ ] **Step 1:** `adding a product to what was read back keeps the others' matching, levels and subjects`, with a
  dataset of a paid and a free owner: a mixed SPC & WPC rule with a stored subject; GET it, PUT its entries without
  `custom_subject_template` plus one new entry; assert each kept pivot row and product location unchanged.
- [ ] **Step 2:** Run that file → PASS (no server change expected; a failure is a ruling to make before shipping).
- [ ] **Step 3:** Commit `Test: a mixed alert can gain a product without losing settings`.

# Ended Events in Alert Subjects Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Alert subjects say when a watch, warning or advisory was cancelled, expired or upgraded.

**Architecture:** A second naming method, used only by delivery, appends a word chosen by the event's VTEC action; `eventName()` and `eventNamesFor()` stay as they are for the screens. `{until}` skips ended events.

**Tech Stack:** Laravel 13, PHP 8.4, Pest. No new dependencies, no migrations.

**Spec:** `docs/superpowers/specs/2027-01-01-alert-subject-status-design.md`

## Global Constraints

- Words, exactly: `CAN` → `cancellation`, `EXP` → `expiration`, `UPG` → `upgrade`. Every other action keeps the plain name.
- Live Products (`ListLiveProducts`, `ProductIngested`), Active Now and the map do not change.
- Which alerts are sent, their sounds and schedules do not change.
- Branch `subject-status` from `main`. Commit per task; do not push. Leave the existing `.gitignore` edit uncommitted.
- Read `.ai/rules/pipeline.md`, `models.md`, `feature.md`, `jobs.md` before editing.
- Tests and Pint run in the `front-end` container: `DB_HOST=pgsql php -d memory_limit=-1 vendor/bin/pest <files> --compact`.

## Review Focus

1. One bulletin cancels part of a warning and continues the rest, and the rule matches both: `Tornado Warning cancellation + Tornado Warning` (Task 1).
2. A CAP cancellation has no segments: its subject still says `cancellation` (Task 1).
3. An alert held by a schedule: the stored subject carries the word too (Task 1).
4. A bulletin that ends one event and issues another: `{until}` is the new event's end (Task 2).
5. An unnamed CAP or non-VTEC product with no catalogue name: no stray word, no error (Task 1).

---

### Task 1: Name ended events in alert subjects

**Files:**
- Modify: `app/Support/VtecEvent.php`, `app/Models/IngestedProductSegment.php`, `app/Models/IngestedProduct.php`
- Modify: `app/Actions/Weather/MatchWeatherAlertRules.php:184`, `app/Jobs/DeliverWeatherAlert.php:164`
- Test: `tests/Feature/AlertSubjectStatusTest.php` (create)

**Interfaces:**
- Produces: `VtecEvent::endingWord(?string $action): ?string`; `IngestedProductSegment::alertName(): string`; `IngestedProduct::alertNamesFor(Collection $segments): array` (`list<string>`, unique, bulletin order).

- [ ] **Step 1: Write the failing tests**

Helpers in the new file, prefixed `astBulletin(array $segments, array $attributes = [])` (a bulletin made `withoutEvents`, one factory segment per entry with its `position`) and `astRule(?string $template, array $codes, array $attributes = [])` (a Plus-tier user, `weather_alerts`, `nationwide`, `location_id` null, products by catalogue code, one channel owned by the user).

```php
it('adds a word only for an ended event', function (?string $action, string $expected) {
    $segment = IngestedProductSegment::factory()->forCatalogCode('SV.A')->create(['vtec_action' => $action ?? 'NEW']);
    $segment->vtec_action = $action;

    expect($segment->alertName())->toBe($expected)
        ->and($segment->eventName())->toBe('Severe Thunderstorm Watch');
})->with([
    ['CAN', 'Severe Thunderstorm Watch cancellation'],
    ['EXP', 'Severe Thunderstorm Watch expiration'],
    ['UPG', 'Severe Thunderstorm Watch upgrade'],
    ...array_map(fn (?string $a): array => [$a, 'Severe Thunderstorm Watch'], ['NEW', 'CON', 'EXT', 'EXA', 'EXB', 'COR', 'ROU', null]),
]);
```

Also:
- `it('keeps both names when one event is both cancelled and continued')`: segments `TO.W` `CAN` and `TO.W` `CON` → `alertNamesFor` is `['Tornado Warning cancellation', 'Tornado Warning']`.
- `it('names a bulletin without segments by its own action')`: `product_id` of `HU.A`, `vtec_action` `CAN`, empty collection → `['Hurricane Watch cancellation']`; `vtec_action` null → `['Hurricane Watch']`; `product_id` null with `vtec_action` `CAN` → `[]`.
- `it('delivers a watch expiration with the word in the subject')`, dataset of template `'{product}'` and `null` (unnamed rule, `name` null). `Http::fake()`, `Mail::fake()`, rule on `SV.A`, ingest through `IngestProductText` with `['cccc' => 'keax', 'ttaaii' => 'wwus63', 'awipsid' => 'wcneax', 'wmo_ddhhmm' => '210400', 'nwws_id' => '1']`; expect `DeliveryLog::sole()->subject` to be `Severe Thunderstorm Watch expiration`. Text:

```
WWUS63 KEAX 210400
WCNEAX

WATCH COUNTY NOTIFICATION
NATIONAL WEATHER SERVICE KANSAS CITY/PLEASANT HILL MO
1100 PM CDT TUE AUG 20 2024

KSC091-121-210415-
/O.EXP.KEAX.SV.A.0429.000000T0000Z-240821T0400Z/

THE SEVERE THUNDERSTORM WATCH HAS EXPIRED.

$$
```

- `it('delivers the SVS expiration sample with the word in the subject')`: same shape with `database/product_examples/SVS.txt`, rule on `SV.W`, `cccc` `ktwc`, `awipsid` `svstwc`; subject `Severe Thunderstorm Warning expiration`.
- `it('stores the word on an alert held by a schedule')`: `freezeTime` at `2026-07-15 04:00 UTC`, user timezone `America/Chicago`, rule with `AlertSchedule::factory()->quiet()->hours('22:00', '07:00')` for that user, template `'{product}'`; ingest the watch text; expect the sole `DeliveryLog` to have a non-success status and subject `Severe Thunderstorm Watch expiration`.

- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/AlertSubjectStatusTest.php`. Expected: FAIL, `alertName()` undefined and subjects without the word.

- [ ] **Step 3: Implement**
  - `endingWord()` reads a private `ENDINGS` map in `VtecEvent`.
  - `alertName()` is `eventName()`, plus a space and the word when there is one.
  - `alertNamesFor()` mirrors `eventNamesFor()`, using `alertName()` and, without segments, the bulletin's own `vtec_action`.
  - The two call sites switch from `eventNamesFor` to `alertNamesFor`.

- [ ] **Step 4: Run** the new file plus `DeliverWeatherAlertTest`, `MatchWeatherAlertRulesTest`, `BulletinSegmentMatchingTest`, `IngestedProductSegmentTest`. Expected: PASS.

- [ ] **Step 5: Commit** `Alerts: say when an event was cancelled, expired or upgraded`, including the spec (status set to approved) and this plan.

### Task 2: `{until}` ignores ended events

**Files:**
- Modify: `app/Actions/Weather/RenderAlertSubject.php` (`until()` and its docblock)
- Test: `tests/Feature/AlertSubjectStatusTest.php`
- Modify: `.ai/rules/pipeline.md` (one short section)

**Interfaces:**
- Consumes: `VtecEvent::endingWord()`.

- [ ] **Step 1: Write the failing tests**, with a location in `America/Denver` and template `'{product} {until}'`, calling `RenderAlertSubject` directly:
  - `it('leaves {until} out when every matched event has ended')`: one `EXP` and one `CAN` segment with ends → subject is exactly the product argument.
  - `it('takes {until} from the events still in effect')`: `CAN` ending `2026-07-15 06:00 UTC`, `NEW` ending `2026-07-15 04:00 UTC` → ends with `until 10:00pm MDT 07/14`.
  - `it('leaves {until} out for an ended bulletin without segments')`: `vtec_action` `CAN`, `vtec_end` set → no `until`.

- [ ] **Step 2: Run** the file. Expected: the three new tests FAIL showing an `until` time that should not be there.

- [ ] **Step 3: Implement** by dropping segments (or the bulletin) whose `endingWord()` is not null before collecting ends.

- [ ] **Step 4: Add to `pipeline.md`:** alert subjects use `alertNamesFor()`, screens use `eventNamesFor()`; `{until}` skips ended events.

- [ ] **Step 5: Run** the full suite (`vendor/bin/pest --parallel --processes=6`) and Pint (`vendor/bin/pint --dirty --format agent`). Expected: both pass.

- [ ] **Step 6: Commit** `Alerts: leave {until} out for events that have ended`.

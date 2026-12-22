# Alert Schedules Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace each alert's single quiet window with named, shared, per-weekday schedules (active or quiet), managed on the web and in the app.

**Architecture:** An `alert_schedules` table and `alert_rules.alert_schedule_id`. One action, `IsHeldBySchedule`, answers "is this alert held now?" for product matching, lightning and threshold alerts. Schedule writes go through one save and one delete action shared by Filament and the API.

**Tech Stack:** Laravel 13, PHP 8.4, Filament v5, Pest, PostgreSQL; NativePHP Mobile 4.9 in `../wxnotify-mobile`.

**Spec:** `docs/superpowers/specs/2026-12-22-alert-schedules-design.md`

## Global Constraints

- Schedule types: `active` ("only during these hours"), `quiet` ("except during these hours").
- Days are ISO 1 (Monday) to 7. Each is `{"mode":"off"}`, `{"mode":"all_day"}` or `{"mode":"hours","start":"HH:MM","end":"HH:MM"}`. Start is inclusive, end exclusive; `end < start` runs past midnight and belongs to the start day; `start == end` is refused.
- Checkbox label: `Still send Tornado Warnings outside these hours`. Default ticked on new schedules, unticked on converted ones.
- Up to 20 schedules per account; every plan; a schedule in use cannot be deleted.
- Schedules apply to `weather_alerts`, `spc_wpc`, `lightning`, `threshold`; never `daily_summary` or `outlook_report`.
- Timezone: matched place, else profile; with neither nothing is held.
- Held alerts: `suppressed` DeliveryLog, `in_app` for an eligible phone, iPhone badge, never sent later.
- Picker default label: `Always`.
- Follow `.ai/rules/` in each repo (activity causer via `CauserResolver::withCauser`; models use `BlockedDuringMaintenance` and `LogsActivity` with `logAll()`; screens call only `WxNotifyApi`).
- Commit per task with the `Co-Authored-By` trailer. Do not push.

## Review Focus

- Sunday 22:00–07:00 covers Monday 02:00, and Monday's own entry does not erase it (Task 1).
- On DST change days the wall-clock hours still apply (Task 1).
- A PUT without `alert_schedule_id` (older app build) keeps the alert's schedule; an explicit null sets Always (Task 2).
- At night a Tornado Warning cancellation is held, and a new one in a later section of a nationwide-matched bulletin gets through (Task 1).
- Another user's schedule id on a rule save, or in the schedule API, changes nothing (Tasks 2, 5).

---

### Task 1: Schedule model and the "is it held?" decision

**Files:** Create `database/migrations/2026_12_22_200001_create_alert_schedules.php`, `app/Models/AlertSchedule.php`, `app/Enums/ScheduleType.php`, `database/factories/AlertScheduleFactory.php`, `app/Actions/Schedules/IsHeldBySchedule.php`, `app/Actions/Schedules/IsTornadoWarning.php`. Modify `app/Models/AlertRule.php`, `app/Models/User.php`. Test `tests/Feature/AlertScheduleHoldTest.php`.

**Interfaces (produces):**
- Table `alert_schedules`: `user_id` (cascade), `name`, `type`, `days` json, `send_tornado_warnings` bool default true, timestamps. `alert_rules.alert_schedule_id` nullable FK, `nullOnDelete`.
- `ScheduleType: string { Active = 'active'; Quiet = 'quiet' }`; `AlertSchedule::MAX_PER_USER = 20`; `AlertSchedule::ELIGIBLE_CATEGORIES` (the four `AlertCategory` cases); `AlertSchedule::covers(CarbonInterface $local): bool`; `AlertRule::schedule()`; `User::alertSchedules()`.
- Factory states `active()`, `quiet()`, `hours(string $start, string $end, array $days = [1,2,3,4,5,6,7])`; default is quiet, 22:00–07:00 every day.
- `IsHeldBySchedule::__invoke(AlertRule $rule, ?Location $location, bool $tornadoWarning = false): bool`
- `IsTornadoWarning::__invoke(IngestedProduct $product, Collection $segments): bool`

- [ ] **Step 1: Write failing tests** covering: active weekdays 08:00–17:00 (Mon 07:59 held, 08:00 not, 16:59 not, 17:00 held, Sat noon held); quiet 22:00–07:00 (23:00 and 06:59 held, 07:00 not); Sunday overnight range into Monday 02:00 with Monday off; `all_day` and `off` for both types; 2027-03-14 and 2027-11-07 in `America/Chicago` with quiet 01:00–03:00; location timezone beats profile; no location uses profile; neither timezone → false; no schedule → false; tornado flag with checkbox on → false, off → true. For `IsTornadoWarning`: segment `TO`/`W`/`NEW` and `CON` true; `CAN`, `EXP`, `UPG` false; `TO.A` and `SV.W` false; with an empty matched collection the product's own segments are read; with no segments the product's `vtec_*` columns are read.
- [ ] **Step 2: Run** `tests/Feature/AlertScheduleHoldTest.php` — expected: FAIL.
- [ ] **Step 3: Implement.** `covers()` checks today's entry, then yesterday's when it runs past midnight, comparing `H:i` strings of the local time. `IsHeldBySchedule` = `quiet ? covers : !covers`, then false for a tornado warning when the schedule lets them through.
- [ ] **Step 4: Run** — expected: PASS.
- [ ] **Step 5: Commit** `Schedules: model and hold decision`

### Task 2: Alerts use schedules instead of quiet hours

**Files:** Create `database/migrations/2026_12_22_200002_convert_quiet_hours_to_schedules.php`. Modify `app/Actions/Weather/MatchWeatherAlertRules.php`, `app/Actions/Alerts/SaveAlertRule.php`, `app/Http/Requests/SaveAlertRuleRequest.php`, `app/Http/Resources/Api/V1/AlertRuleResource.php`, `app/Actions/Alerts/BuildAlertRuleOptions.php`, `app/Filament/Dashboard/Resources/AlertRules/Schemas/AlertRuleForm.php`, `app/Models/AlertRule.php`, `app/Support/DeliveryFailureExplanation.php`, `AlertStatsWidget.php`, admin `DeliveryLogsTable.php`, `LocationForm.php` (helper texts). Update tests that mention `quiet_hours` (`grep -rln quiet_hours tests`). Test `tests/Feature/ScheduleConversionTest.php`.

**Interfaces:** Consumes Task 1. Produces: rule input key `alert_schedule_id` (absent keeps, null = Always); resource field `alert_schedule_id` (quiet fields removed); options key `schedules: list<{id:int,name:string,type:string}>`; `AlertSchedule::fromQuietWindows(): void` (static, used by the migration and its test).

- [ ] **Step 1: Write failing tests.** Conversion (seed the old columns by re-adding them in the test, or call `fromQuietWindows` on rows): one quiet schedule named `Quiet 22:00-07:00`, box unticked, shared by two alerts of one user, separate per user; `start == end` or one side null makes none. Save: own id stored; other user's id → validation error on `alert_schedule_id`; absent keeps; null clears; `daily_summary`/`outlook_report` store null. Matching: held by schedule writes the same `suppressed`/`in_app` row as before; a Tornado Warning with the box ticked is delivered; a Nationwide rule is held using the profile timezone. Parity: add a case to `AlertRuleParityTest`.
- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement.** Migration calls the conversion then drops `quiet_hours_start`/`quiet_hours_end`. The matcher computes `held` per product with the two Task 1 actions (delete `isWithinQuietHours`). The wizard step gets one `Select` labelled `Schedule`, placeholder `Always`, hidden for ineligible categories. Explanation text: `Held back by the alert's schedule.` / "... Change the schedule on the alert if you want to be notified then."; stat `Held by schedules, last 7 days`.
- [ ] **Step 4: Run** the new test, the updated tests and `--filter=AlertRule` — expected: PASS.
- [ ] **Step 5: Commit** `Schedules: alerts use them instead of quiet hours`

### Task 3: Lightning and threshold alerts obey schedules

**Files:** Create `app/Actions/Schedules/RecordHeldAlert.php`. Modify `MatchWeatherAlertRules.php` (use it), `app/Actions/Weather/MatchLightningFlashes.php`, `app/Console/Commands/DispatchScheduledAlerts.php`. Test `tests/Feature/ScheduledAlertHoldTest.php`.

**Interfaces:** Produces `RecordHeldAlert::__invoke(AlertRule $rule, NotificationChannel $channel, array $attributes): void` — the existing suppressed row, `in_app` mark and badge job moved out of the matcher; `$attributes` supplies `subject` and either `ingested_product_id` or `batch_key`.

- [ ] **Step 1: Write failing tests:** a held lightning alert and a held threshold alert dispatch no `DeliverScheduledAlert` and write one suppressed row per channel sharing a batch key; an iOS phone channel gets `in_app` and a badge job, and the row appears in `GET /api/v1/alerts`; a dormant phone channel writes nothing; a daily summary with a schedule id set on the row still sends.
- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement** at the two dispatch sites (subject from `RenderAlertSubject`), keeping the existing cooldown and `last_scheduled_run_on` stamps.
- [ ] **Step 4: Run** the new test plus `--filter=Lightning`, `--filter=Threshold`, `--filter=Quiet` — expected: PASS.
- [ ] **Step 5: Commit** `Schedules: hold lightning and threshold alerts`

### Task 4: Schedules page on the web

**Files:** Create `app/Actions/Schedules/SaveAlertSchedule.php`, `DeleteAlertSchedule.php`, `app/Exceptions/ScheduleInUse.php`, `app/Filament/Dashboard/Resources/AlertSchedules/{AlertScheduleResource.php,Pages/ListAlertSchedules.php,Schemas/AlertScheduleForm.php,Tables/AlertSchedulesTable.php}`. Test `tests/Feature/AlertScheduleDashboardTest.php`.

**Interfaces:** Produces `SaveAlertSchedule::__invoke(User $user, array $data, ?AlertSchedule $schedule = null): AlertSchedule` with `$data = ['name','type','days' => [1..7 => ['mode','start','end']],'send_tornado_warnings']` (throws `ValidationException` keyed `name`, `type`, `days.N.start`, `days.N.end`; 404 for another user's schedule); `DeleteAlertSchedule::__invoke(User, AlertSchedule): void` throwing `ScheduleInUse(public readonly array $alertNames)`.

- [ ] **Step 1: Write failing tests:** create stores normalised days (no times on `off`/`all_day`); `start == end`, a missing time and an unknown mode are refused; the 21st is refused with `You can have up to 20 schedules.`; delete in use names the alerts and keeps it; another user's record is not listed or editable; a save records the activity causer; maintenance mode blocks it.
- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement.** Resource in navigation group `Alerting`, label `Schedules`, modal create/edit on the list page; per day a mode `Select` (`Off`, `All day`, `Set hours`) and two `TimePicker`s shown for `Set hours`. A limit check locks the user row.
- [ ] **Step 4: Run** — expected: PASS.
- [ ] **Step 5: Commit** `Schedules: web page`

### Task 5: Schedule API

**Files:** Create `app/Http/Controllers/Api/V1/AlertScheduleController.php`, `app/Http/Requests/SaveAlertScheduleRequest.php`, `app/Http/Resources/Api/V1/AlertScheduleResource.php`. Modify `routes/api.php`. Test `tests/Feature/ApiSchedulesTest.php`.

**Interfaces:** Consumes Task 4. Produces `GET|POST /api/v1/schedules`, `PUT|DELETE /api/v1/schedules/{id}`; resource `{id, name, type, days: {"1".."7"}, send_tornado_warnings, alerts: list<string>}`; delete in use → 409 `{"error":"schedule_in_use","message":"This schedule is used by alerts. Change those alerts first.","alerts":[...]}`.

- [ ] **Step 1: Write failing tests:** list, create, update, delete happy paths; 404 for another user's id on PUT and DELETE; 422 field errors; the 409 body; the causer on create; a non-app token is refused.
- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement** in the `auth:sanctum` group; all writes through the Task 4 actions.
- [ ] **Step 4: Run** — expected: PASS.
- [ ] **Step 5: Commit** `Schedules: app API`

### Task 6: App schedules screens (`../wxnotify-mobile`)

**Files:** Modify `app/Services/WxNotifyApi.php`, `routes/mobile.php`, `app/NativeComponents/SettingsScreen.php`, `resources/views/native/settings-screen.blade.php`. Create `app/NativeComponents/{SchedulesScreen,ScheduleEditor}.php` and their views. Tests `tests/Feature/{SchedulesScreenTest,ScheduleEditorTest,WxNotifyApiManagementTest}.php`.

**Interfaces:** Consumes Task 5. Produces `WxNotifyApi::schedules(): array`, `saveSchedule(?int $id, array $payload): array`, `deleteSchedule(int $id): void`; routes `/schedules`, `/schedules/new`, `/schedules/{id}`.

- [ ] **Step 1: Write failing tests:** Settings opens `/schedules` (`Schedules` / `When your alerts can notify you`); the list shows name and type; the editor loads, edits a day, saves the exact payload and goes back; field errors show on their day; delete in use shows the message and alert names; offline shows a message and `Try again` (no offline cache); leaving with edits asks to discard (`EditsADraft`).
- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement** following `RulesScreen`/`RuleEditor`; time fields use `date-picker mode="time"`; failures handled as `.ai/rules/native-components.md` says.
- [ ] **Step 4: Run** `vendor/bin/pest` and `php artisan native:validate` — expected: PASS.
- [ ] **Step 5: Commit** (app repo) `Schedules: list and editor`

### Task 7: App alert editor picker

**Files:** Modify `app/Support/RuleFormPresenter.php`, `app/NativeComponents/RuleEditor.php`, `resources/views/native/rule-editor.blade.php`. Tests `RuleEditorTest.php`, `RuleFormPresenterTest.php`.

**Interfaces:** Consumes Task 2's options `schedules` and rule field `alert_schedule_id`.

- [ ] **Step 1: Write failing tests:** the `Schedule` select offers `Always` and each name; saving sends the id, or null for Always; hidden for `daily_summary` and `outlook_report`; options without `schedules` (older server) show no select and send no key; quiet hours fields are gone.
- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement**; remove `clearQuietHours` and the quiet draft keys.
- [ ] **Step 4: Run** `vendor/bin/pest` and `php artisan native:validate` — expected: PASS.
- [ ] **Step 5: Commit** (app repo) `Schedules: pick one on an alert`

### Task 8: Rules and full suite

**Files:** Modify `.ai/rules/alerts.md`, `.ai/rules/pipeline.md`.

- [ ] **Step 1: Write** the rule entry: `IsHeldBySchedule` is the only hold decision, every new alert-sending path must ask it (through `RecordHeldAlert`), schedule writes only through the two actions; replace wording that says "quiet time".
- [ ] **Step 2: Run** the full backend suite with `--parallel --processes=6` — expected: PASS.
- [ ] **Step 3: Commit** `Document alert schedules`

# Monthly Test Messages Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A per-channel, opt-in monthly test message that proves delivery works, skipped (with a visible reason) on severe-weather days or when it cannot be sent on time.

**Architecture:** Flags and last result on `notification_channels`, two settings on `users`, one staff setting for the weekday. A 15-minute command decides skip or send per subscriber and claims each channel for the month before queueing a one-attempt job that sends through `ChannelDispatcher`.

**Tech Stack:** Laravel 13, Filament v5, spatie/laravel-settings, Pest; NativePHP Mobile 4.9 in `../wxnotify-mobile`.

**Spec:** `docs/superpowers/specs/2026-12-22-monthly-test-messages-design.md`

## Global Constraints

- Day: the first Tuesday of the month by default; the weekday is a staff setting on the General tab (ISO 1-7, default 2).
- Time: per account, default `10:00`, in `users.timezone`.
- Risk threshold: per account, one of `marginal|slight|enhanced|moderate|high` (`OutlookCategory` values), default `slight`; ANY saved location at or above it skips ALL channels.
- On time means no more than 30 minutes after the scheduled instant. Never retried, never sent late.
- Outlook unavailable: skip at once; unknown is not safe.
- One send attempt per channel per month.
- Result texts, verbatim: `Sent`, `Failed`, `Skipped due to severe weather`, `Skipped: could not check the severe weather outlook`, `Skipped: WxNotify was unavailable at the scheduled time`, `Not sent`, `Sending`.
- Title `WxNotify monthly test`. Body: `This is a monthly test from WxNotify. There is no weather hazard. If you received this, "<label>" is working.`
- Meta `['type' => 'test']`: no alert inbox entry, no `DeliveryLog`.
- Free on every tier. Rules: read `.ai/rules/index.md` and every matching rule file before editing.
- Tests run in the app container: `docker compose up -d --wait pgsql redis`, then `docker compose run --rm --no-deps -T --entrypoint bash front-end -c 'cd /var/www/html && DB_HOST=pgsql php -d memory_limit=-1 vendor/bin/pest <args>'`. Run `vendor/bin/pint --dirty --format agent` before each commit.
- Commit trailer: `Co-Authored-By: Claude Sonnet 5.6 <noreply@anthropic.com>`. Do not push.
- Pest helper functions are global: prefix them `monthlyTest`.

## Review Focus

- Command runs twice at once, or again 15 minutes later: each channel gets one message a month (Task 3).
- A subscriber opts in, or changes time, after this month's instant: nothing is sent and nothing is recorded (Task 3).
- Timezones across the date line and DST: "first Tuesday, 10:00" is computed in the account's zone, including when UTC is still in the previous month (Task 2).
- Outlook fetch returns no Day 1 data: every channel records the outlook skip, none sends; an outlook with no risk areas sends (Tasks 2, 3).
- Another user's channel id in the toggle endpoint or table action changes nothing (Tasks 4, 5).

---

### Task 1: Data, enum and staff setting

**Files:**
- Create: `database/migrations/<timestamp>_add_monthly_test_columns.php`, `database/settings/2026_12_22_100001_add_monthly_test_weekday.php`, `app/Enums/MonthlyTestResult.php`, `tests/Feature/MonthlyTestSettingsTest.php`
- Modify: `app/Models/NotificationChannel.php` (casts), `app/Models/User.php` (casts), `app/Settings/GeneralSettings.php`, `app/Filament/Admin/Pages/AppSettings.php`, `database/factories/NotificationChannelFactory.php`

**Interfaces (Produces):**
- `notification_channels`: `monthly_test_enabled` bool default false; nullable `monthly_test_enabled_at` timestamp, `monthly_test_period` char(7), `monthly_test_result` string, `monthly_test_detail` string, `monthly_test_result_at` timestamp.
- `users`: `monthly_test_time` string(5) default `'10:00'`; `monthly_test_risk` string default `'slight'`; nullable `monthly_test_settings_changed_at` timestamp.
- `GeneralSettings::$monthly_test_weekday` (int, 2), `::$monthly_test_weekday_changed_at` (?string ISO-8601, null).
- `enum MonthlyTestResult: string { Sending, Sent, Failed, SkippedSevereWeather, SkippedOutlookUnavailable, SkippedUnavailable, NotSent }` with `label(): string` (the verbatim texts).
- Factory state `monthlyTest(): static` (enabled, `monthly_test_enabled_at` one year ago).

- [ ] **Step 1: Write the failing tests**

```php
test('a new account and channel start with the defaults', function () {
    $channel = NotificationChannel::factory()->create();

    expect($channel->refresh()->monthly_test_enabled)->toBeFalse()
        ->and($channel->user->refresh()->monthly_test_time)->toBe('10:00')
        ->and($channel->user->monthly_test_risk)->toBe('slight')
        ->and(app(GeneralSettings::class)->monthly_test_weekday)->toBe(2);
});

test('staff can change the weekday and the change is time-stamped', function () {
    // In the style of AppSettingsPageTest: save the page with monthly_test_weekday = 4.
    // assert weekday 4 and monthly_test_weekday_changed_at not null; saving again without a change keeps the stamp.
});

test('every result has its label', function () {
    expect(array_map(fn (MonthlyTestResult $r) => $r->label(), MonthlyTestResult::cases()))
        ->toBe(['Sending', 'Sent', 'Failed', 'Skipped due to severe weather', 'Skipped: could not check the severe weather outlook', 'Skipped: WxNotify was unavailable at the scheduled time', 'Not sent']);
});
```

- [ ] **Step 2: Run `tests/Feature/MonthlyTestSettingsTest.php`** — expected: FAIL (columns and enum missing).
- [ ] **Step 3: Implement.** The admin field is a `Select` (Monday..Sunday) in a "Monthly tests" section on the General tab; `save()` stamps `monthly_test_weekday_changed_at` only when the value changed. Casts: booleans, datetimes, `MonthlyTestResult`.
- [ ] **Step 4: Run the file and `tests/Feature/AppSettingsPageTest.php`** — expected: PASS.
- [ ] **Step 5: Commit** — `Monthly tests: columns, result enum, weekday setting`

---

### Task 2: When it is due, and whether it is safe

**Files:**
- Create: `app/Actions/MonthlyTests/MonthlyTestSchedule.php`, `app/Actions/MonthlyTests/CheckSevereWeatherRisk.php`, `app/Enums/SevereWeatherRisk.php`, `tests/Feature/MonthlyTestScheduleTest.php`

**Interfaces:**
- Produces: `MonthlyTestSchedule::__invoke(User $user, CarbonInterface $now): ?CarbonImmutable` — this month's instant (month taken from `$now` in the account's zone), or null when the account has no valid timezone (`Timezones::isValid`).
- Produces: `enum SevereWeatherRisk { case Clear; case Severe; case Unknown; }` and `CheckSevereWeatherRisk::__invoke(User $user, array $outlooks): SevereWeatherRisk`, where `$outlooks` is the result of `FetchSpcOutlooks`.
- Consumes: `LocationsInOutlookAreas`, `OutlookCategory::fromLabel()/rank()`.

- [ ] **Step 1: Write the failing tests**

```php
test('the instant is the first chosen weekday of the month at the account time', function () {
    // America/Chicago, now 2027-01-20 UTC: expect '2027-01-05 10:00 America/Chicago'.
    // June 2027 (1st is a Tuesday): '2027-06-01 10:00'.
    // weekday setting 4: first Thursday, '2027-01-07 10:00'.
});

test('the month is the account month, not the UTC month', function () {
    // Pacific/Auckland, now 2027-01-31 20:00 UTC (1 February there): expect '2027-02-02 10:00 Pacific/Auckland'.
});

test('the wall-clock time holds across a DST change', function () {
    // America/Chicago, monthly_test_time '02:30', now in March 2028 (7 March has no jump; assert format 'H:i' is '02:30');
    // for March 2027 (2 March) assert '02:30' too.
});

test('no timezone means no instant', function () { /* null */ });

test('a location at or above the threshold is severe, below it is clear', function (string $label, string $threshold, SevereWeatherRisk $expected) {
    // one stationary location inside a square polygon; outlooks = ['day_1' => ['layers' => ['cat' => [['label' => $label, 'geometry' => $square]]]]]
})->with([
    ['MRGL', 'slight', SevereWeatherRisk::Clear],
    ['SLGT', 'slight', SevereWeatherRisk::Severe],
    ['HIGH', 'slight', SevereWeatherRisk::Severe],
    ['SLGT', 'enhanced', SevereWeatherRisk::Clear],
    ['MRGL', 'marginal', SevereWeatherRisk::Severe],
    ['TSTM', 'marginal', SevereWeatherRisk::Clear],
]);

test('any one location in the area is enough', function () { /* two locations, one inside: Severe */ });

test('missing day 1 data is unknown, an outlook with no risk areas is clear', function () {
    // ['day_1' => null], ['day_1' => ['layers' => []]] and [] are Unknown; ['cat' => []] is Clear.
});

test('an account with no located places is clear even with a risk area', function () { /* Clear */ });
```

- [ ] **Step 2: Run the file** — expected: FAIL, classes not found.
- [ ] **Step 3: Implement.** Risk checks only the `cat` layer's entries whose rank is at or above the account threshold, over all the user's locations with a fix.
- [ ] **Step 4: Run the file** — expected: PASS.
- [ ] **Step 5: Commit** — `Monthly tests: schedule and severe weather check`

---

### Task 3: The command and the send job

**Files:**
- Create: `app/Console/Commands/DispatchMonthlyTests.php` (`tests:dispatch-monthly`), `app/Jobs/SendMonthlyTest.php`, `tests/Feature/DispatchMonthlyTestsTest.php`
- Modify: `bootstrap/app.php` (schedule `everyFifteenMinutes()->withoutOverlapping(30)`)

**Interfaces:**
- Consumes: Task 1 columns and enum; Task 2 actions; `ChannelDispatcher::refusalFor(NotificationChannel $channel): ?string` and `send(...)`.
- Produces: `SendMonthlyTest::__construct(int $channelId, string $period, string $deadline)`; `$tries = 1`; queue `deliveries`.

Per account with an enabled channel (accounts pending deletion are skipped):
1. `$at` from `MonthlyTestSchedule`; stop if null or `now < $at`.
2. Candidate channels: enabled, `monthly_test_period` not equal to `$at->format('Y-m')`, and `monthly_test_enabled_at <= $at`.
3. Stop if `monthly_test_settings_changed_at` or the weekday stamp is after `$at`.
4. If `now > $at + 30 minutes`: record `SkippedUnavailable`.
5. Else check risk (outlooks fetched at most once per run): `Severe` → `SkippedSevereWeather`; `Unknown` → `SkippedOutlookUnavailable`.
6. Else per channel: a `refusalFor` reason → `NotSent` with the reason in `monthly_test_detail`; otherwise `Sending` and dispatch the job with deadline `$at + 30 minutes`.

Every record is one claiming `UPDATE ... WHERE period IS NULL OR period <> ?` (query builder, so maintenance mode does not block it); dispatch only when it changed a row. The job records `SkippedUnavailable` without sending when `now > deadline`, else `Sent` or `Failed`; any throwable and `failed()` record `Failed`; only the exception class is logged.

- [ ] **Step 1: Write the failing tests** (freeze time; `Queue::fake()` for the command, `Http::fake` outlooks or mock `FetchSpcOutlooks`)

```php
test('a due channel is claimed and queued once, however often the command runs', function () {
    // run at $at, run again, run at $at + 15 min: Queue::assertPushed(SendMonthlyTest::class, 1); result Sending.
});
test('nothing happens before the instant', function () {});
test('a run more than 30 minutes late records the unavailable skip and sends nothing', function () {
    // at $at + 31 min, and again two days later for a fresh channel: SkippedUnavailable.
});
test('severe weather skips every channel of that account only', function () {});
test('an unavailable outlook skips at once and is not retried', function () {
    // second run with a good outlook: still SkippedOutlookUnavailable, nothing pushed.
});
test('opting in, changing the time, or a weekday change after the instant records nothing', function () {
    // three datasets; monthly_test_result stays null.
});
test('an unverified or dormant channel records Not sent with the reason', function () {});
test('a disabled channel, a pending-deletion account and an account with no timezone are left alone', function () {});
test('next month sends again', function () {});
test('the job sends the fixed title and body with type test and records Sent', function () {
    // Mock ChannelDispatcher: expects send($channel, 'This is a monthly test from WxNotify. There is no weather hazard. If you received this, "Home email" is working.', 'WxNotify monthly test', ['type' => 'test']).
    // DeliveryLog::count() stays 0.
});
test('a refused or throwing send records Failed', function () {});
test('a job that waited past its deadline sends nothing', function () { /* shouldNotReceive('send'); SkippedUnavailable */ });
test('the command is scheduled every fifteen minutes', function () {});
```

- [ ] **Step 2: Run the file** — expected: FAIL.
- [ ] **Step 3: Implement** as above.
- [ ] **Step 4: Run the file** — expected: PASS.
- [ ] **Step 5: Commit** — `Monthly tests: dispatch command and send job`

---

### Task 4: Dashboard

**Files:**
- Create: `app/Actions/Channels/SetMonthlyTest.php`, `tests/Feature/MonthlyTestDashboardTest.php`
- Modify: `app/Filament/Dashboard/Resources/NotificationChannels/Tables/NotificationChannelsTable.php`, `.../Schemas/NotificationChannelForm.php`, `.../Pages/ListNotificationChannels.php`

**Interfaces (Produces):** `SetMonthlyTest::__invoke(User $user, NotificationChannel $channel, bool $enabled): void` — aborts 404 for another user's channel; throws `App\Exceptions\TimezoneRequired` (create it) when enabling without a valid timezone; sets `monthly_test_enabled_at = now()` only on an off-to-on change. Consumed by Task 5.

- [ ] **Step 1: Write the failing tests**

```php
test('turning the test on stamps the time and off keeps the last result', function () {});
test('turning it on without a timezone is refused with a message', function () {
    // livewire(ListNotificationChannels)->call('updateTableColumnState', 'monthly_test_enabled', key, true): stays false, notification 'Set your timezone in your profile first'.
});
test('another subscriber\'s channel cannot be toggled', function () { /* SetMonthlyTest throws 404; row unchanged */ });
test('the list shows the last result, its date and the reason', function () {
    // assertSee('Skipped due to severe weather'); a NotSent row shows its detail.
});
test('the edit form saves the checkbox without exposing secrets', function () {});
test('saving the monthly test settings stores time and threshold and stamps the change', function () {
    // callAction('monthlyTestSettings', ['monthly_test_time' => '18:30', 'monthly_test_risk' => 'enhanced']).
    // Unchanged values do not stamp. 'thunderstorm' is a form error.
});
```

- [ ] **Step 2: Run** — expected: FAIL.
- [ ] **Step 3: Implement.** A `ToggleColumn` "Monthly test" whose update goes through `SetMonthlyTest`; a `TextColumn` "Last monthly test" (label, date in the account timezone, detail as description); a checkbox in the edit modal (add it to the allow-list in `mutateRecordDataUsing`); a header action "Monthly test settings" (time picker without seconds, threshold select) whose description says which weekday it runs.
- [ ] **Step 4: Run** the file and `--filter=Channel` — expected: PASS.
- [ ] **Step 5: Commit** — `Monthly tests: channel list, form and settings`

---

### Task 5: API

**Files:**
- Create: `app/Http/Requests/Api/V1/SetChannelMonthlyTestRequest.php` (path as sibling requests use), `tests/Feature/ApiMonthlyTestTest.php`
- Modify: `app/Http/Resources/Api/V1/ChannelResource.php`, `app/Http/Controllers/Api/V1/ChannelController.php`, `routes/api.php`

**Interfaces (Produces, consumed by Task 6):**
- Every channel carries `monthly_test: {enabled: bool, result: ?string, result_label: ?string, detail: ?string, at: ?string(ISO-8601)}`.
- `PUT /api/v1/channels/{id}/monthly-test` `{"enabled": bool}` → 200 with the channel; 404 other user; 409 `{"error":"timezone_required","message":"Set your timezone in your WxNotify profile first."}`; 422 bad body. Works for `mobile_push` channels too.

- [ ] **Step 1: Write the failing tests:** one per response above, plus `the list carries monthly_test and still no destination secrets`. Follow `tests/Feature/ApiChannelWritesTest.php`.
- [ ] **Step 2: Run** — expected: FAIL (404 route).
- [ ] **Step 3: Implement** with `SetMonthlyTest`, same middleware as the other channel writes.
- [ ] **Step 4: Run** the file, `ApiChannelsTest.php`, `ApiChannelWritesTest.php`, `ChannelApiParityTest.php` — expected: PASS.
- [ ] **Step 5: Commit** — `Monthly tests: app API`

---

### Task 6: Mobile app (`/Users/jimmy/Documents/WxNotify/wxnotify-mobile`)

**Files:**
- Modify: `app/Services/WxNotifyApi.php`, `app/NativeComponents/ChannelEditor.php`, `resources/views/native/channel-editor.blade.php`, `resources/views/native/channels-screen.blade.php`
- Test: `tests/Feature/WxNotifyApiChannelsTest.php`, `tests/Feature/ChannelEditorTest.php`, `tests/Feature/ChannelsScreenTest.php`

**Interfaces:** Consumes Task 5. Produces `WxNotifyApi::setMonthlyTest(int $id, bool $enabled): array`.

Ruling in this plan: the phone's own channel has no editor today, so its row becomes tappable and its editor shows ONLY the monthly test block (no name, delete or test buttons).

- [ ] **Step 1: Write the failing tests:** the call sends the body and returns the channel; the toggle shows state and last result text with its date; turning it on/off calls the API and updates the cache; a 409 shows the server message and leaves the toggle off; offline shows `You're offline. Reconnect to change this.`; a channel without `monthly_test` (older server or cache) shows no block; the phone row opens an editor with only the block.
- [ ] **Step 2: Run** `vendor/bin/pest tests/Feature/ChannelEditorTest.php` etc. in that repo — expected: FAIL.
- [ ] **Step 3: Implement** with `native:toggle` (as in `rules-screen.blade.php`), label `Monthly test`.
- [ ] **Step 4: Run** the app's full suite and `php artisan native:validate` — expected: PASS.
- [ ] **Step 5: Commit** in the app repo — `Channels: monthly test toggle and last result`

---

### Task 7: Rules and full suite

**Files:** Modify `.ai/rules/commands.md` (a `tests:dispatch-monthly` entry: claim-before-send, never retried, 30-minute window, stamps that suppress a false skip).

- [ ] **Step 1: Write the rule entry.**
- [ ] **Step 2: Run the full backend suite** with `--parallel --processes=6` — expected: all pass.
- [ ] **Step 3: Commit** — `Document monthly tests`

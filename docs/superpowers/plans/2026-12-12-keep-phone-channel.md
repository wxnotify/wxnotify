# Keep Phone Channel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A phone keeps its alerts across sign-out, expiry and reinstall, and reconnects by itself.

**Architecture:** The `mobile_push` channel outlives its app token (FK becomes `nullOnDelete`) and is "dormant" until a registration takes it back. Every send path refuses or skips a dormant channel. The app remembers that notifications were on and turns them back on at sign-in.

**Tech Stack:** Laravel 13, PostgreSQL, Pest; NativePHP Mobile 4.9 (`../wxnotify-mobile`).

**Spec:** `docs/superpowers/specs/2026-12-12-keep-phone-channel-design.md`

## Global Constraints

- The FCM token stays only in the encrypted `config`; never logged, echoed or put in the activity log.
- Refusal texts exactly: `This phone is signed out of the app.` and `Notifications are turned off on this phone.`
- Backend tests: `docker compose up -d --wait pgsql redis`, then `docker compose run --rm --no-deps --entrypoint bash front-end -c 'cd /var/www/html && DB_HOST=pgsql php -d memory_limit=-1 vendor/bin/pest --compact <files>'` (add `--parallel --processes=6` for the full suite); stop both afterwards.
- App tests: `php -d memory_limit=-1 vendor/bin/pest --compact`. Pint on changed PHP in both repos.
- Read `.ai/rules/delivery.md`, `api.md`, `actions.md`, `app-jobs.md`, `models.md`, `filament.md` before editing.

## Review Focus

- A signed-out or handed-on phone must receive nothing, by any path (alert, scheduled, outlook, badge, test send).
- Registration must never attach one account's channel to another account.
- Two registrations racing for one sign-in still end with one channel.
- A rule with a dormant phone and a working channel still delivers to the working one.
- An expired token that has not been pruned yet counts as signed out.

---

### Task 1: A dormant phone receives nothing

**Files:**
- Modify: `app/Models/NotificationChannel.php`, `database/factories/NotificationChannelFactory.php`, `app/Support/Delivery/ChannelDispatcher.php`, `app/Jobs/DeliverWeatherAlert.php`, `app/Jobs/DeliverScheduledAlert.php`, `app/Jobs/SendQuietAlertBadge.php`, `app/Actions/Alerts/CanShowHeldAlertInApp.php`
- Test: `tests/Feature/DormantPhoneChannelTest.php`

**Interfaces — Produces:**
- `NotificationChannel::personalAccessToken(): BelongsTo`
- `NotificationChannel::dormantReason(): ?string` — `null` for other types and live phones; `'signed_out'` when the token is missing or expired; else `'off'` when `device_token_hash` is blank.
- Factory: `mobilePush()` now creates an `['app']` token for the channel's user; `signedOut()` removes it; `pushOff()` clears the push token and hash.

- [ ] **Step 1: Failing tests.** `a signed-out phone is refused before any request` (both `signedOut()` and an expired token; `ChannelDispatcher::send()` and `sendAppBadge()` return the signed-out text, `Http::assertNothingSent()`); `a phone with notifications off is refused` (off text); `delivery jobs skip a dormant phone without a log row` (`DeliverWeatherAlert`, `DeliverScheduledAlert`, `SendQuietAlertBadge`; `DeliveryLog::count()` is 0); `a held alert is not put in a dormant phone's feed`.
- [ ] **Step 2:** Run the file. Expected: FAIL (methods undefined).
- [ ] **Step 3:** Implement. The dispatcher check goes in `refusal()` after the tier check; the jobs return early right after the channel is found.
- [ ] **Step 4:** Run the file plus `--filter="MobilePush|Deliver|QuietAlert|PushBadge|OutlookReport"`. Expected: PASS.
- [ ] **Step 5:** Commit `Dormant phone channels receive nothing`.

### Task 2: The app stops deleting phone channels

**Files:**
- Create: `database/migrations/*_keep_phone_channels_when_their_token_is_deleted.php`, `app/Actions/Channels/DetachMobilePushDevice.php`
- Modify: `app/Actions/Channels/UnregisterMobilePushDevice.php`, `app/Jobs/PruneMobilePushChannel.php`, `app/Actions/Channels/RegisterMobilePushDevice.php`
- Test: `tests/Feature/ApiPushTokenTest.php`, `tests/Feature/MobilePushTransportTest.php`

**Interfaces — Produces:** `DetachMobilePushDevice::__invoke(NotificationChannel $channel, bool $releaseToken = false): void` — removes `fcm_token` from `config`, nulls `device_token_hash`, and with `$releaseToken` nulls `personal_access_token_id`; pins the owner as activity causer.

- [ ] **Step 1: Failing tests.** Rewrite `unregistering removes…`, `signing out or revoking a device removes its channel`, `a phone handed to another account…` and the prune test to assert the channel and its rule link remain and `dormantReason()` is `off`, `signed_out`, `signed_out` and `off`. Add `pruning expired tokens keeps the phone's channel` (`artisan sanctum:prune-expired --hours=24`).
- [ ] **Step 2:** Run. Expected: FAIL (channel missing).
- [ ] **Step 3:** Implement. Migration: drop the `personal_access_token_id` foreign key and add it with `nullOnDelete()`; `down()` restores cascade.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `Keep a phone's channel when it signs out`.

### Task 3: A returning phone takes its channel back

**Files:**
- Modify: `app/Actions/Channels/RegisterMobilePushDevice.php`
- Test: `tests/Feature/ApiPushTokenTest.php`

**Interfaces — Consumes:** `dormantReason()`, `DetachMobilePushDevice`. Signature of `RegisterMobilePushDevice::__invoke()` is unchanged.

- [ ] **Step 1: Failing tests** (each asserts channel id and rule link): `signing in again with the same FCM token takes the channel back`; `a reinstall takes back the only signed-out phone of the same name`; `two signed-out phones of one name are left alone`; `a different platform is not matched`; `another account's signed-out phone is never taken`; `a live phone of the same name is not taken`; `turning notifications off and on keeps the channel`.
- [ ] **Step 2:** Run. Expected: FAIL (new channel created).
- [ ] **Step 3:** Implement, in the spec's order. The adopted row gets the new token id; its label and `verified_at` are kept. Other same-account rows with the same hash are detached, not deleted. Name = `Str::limit($accessToken->name, 80, '')`; platform is compared in PHP (`config` is encrypted).
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `Reconnect a returning phone to its channel`.

### Task 4: Say when a phone is dormant

**Files:**
- Modify: `app/Support/ChannelTypes/MobilePushChannelType.php`, `app/Filament/Dashboard/Resources/AlertRules/Schemas/AlertRuleForm.php`, `app/Actions/Alerts/BuildAlertRuleOptions.php`, `app/Actions/Alerts/GetAlertsNeedingAttention.php`, `app/Filament/Dashboard/Pages/SignedInDevices.php`, `.ai/rules/delivery.md`
- Test: `tests/Feature/MobilePushChannelTypeTest.php`, `tests/Feature/GetAlertsNeedingAttentionTest.php`, `tests/Feature/ApiChannelsTest.php`

- [ ] **Step 1: Failing tests.** `displaySummary()` is `iPhone (signed out)` / `iPhone (notifications off)`; picker and rule-option labels end ` (signed out)` / ` (notifications off)`; an active alert whose only channel is a dormant phone yields `alert_no_channel` with detail `only goes to a phone that is signed out or has notifications off, so it can't deliver — sign in on that phone or add another channel`; one that also has email yields nothing.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Attention query: a channel counts if it is not `mobile_push`, or has a `device_token_hash` and an unexpired token. Revoke modal text: `The app on this device is signed out the next time it contacts WxNotify. The phone stays on your alert rules but receives nothing until it signs in again.` Replace the delivery rule "Device channels are deleted outside the dashboard" with the new behaviour.
- [ ] **Step 4:** Full suite, `--parallel --processes=6`. Expected: PASS.
- [ ] **Step 5:** Commit `Show when a phone is signed out or has notifications off`.

### Task 5: The app turns notifications back on (`../wxnotify-mobile`)

**Files:**
- Modify: `app/Support/PushState.php`, `app/Services/SignOut.php`, `app/Services/SignIn.php`
- Test: `tests/Feature/PushRegistrationTest.php`

**Interfaces — Produces:** `PushState::rememberFor(int $userId): void` (stores the id if `wantsPush()`, else forgets it when it is that id) and `PushState::resumeFor(int $userId): void` (if the stored id matches: `markEnabled()` and forget it). `clear()` leaves the stored id.

- [ ] **Step 1: Failing tests.** `signing in again turns notifications back on`; `another account does not inherit them`; `notifications turned off stay off`; `an expired sign-in also remembers` (`SignOut::clearLocal()`).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. `clearLocal()` calls `rememberFor()` with `LocalCache::profile()['id']` before the wipe; `SignIn::complete()` calls `resumeFor()` after `rememberProfile()`. Home's `refreshIfDue()` then enrolls only if the OS allows.
- [ ] **Step 4:** Full app suite and `php -d memory_limit=-1 ./artisan native:validate`. Expected: PASS.
- [ ] **Step 5:** Commit `Turn notifications back on when the same account signs in again`.

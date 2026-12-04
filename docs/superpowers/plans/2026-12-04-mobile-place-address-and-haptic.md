# Mobile Place Address and Selection Tick Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show the selected place's address under the Home screen pills, and give a light haptic tick when a different pill is tapped.

**Architecture:** The weather API adds `address` to each place; the app reads it from its saved places list. A new local NativePHP plugin provides the tick, behind an `App\Services\Haptics` wrapper that tests replace with a fake.

**Tech Stack:** Laravel 13 / Pest (backend); NativePHP Mobile 4.9, Swift, Kotlin, Pest (app).

**Spec:** `docs/superpowers/specs/2026-12-04-mobile-place-address-and-haptic-design.md` (backend repo)

## Global Constraints

- Repos: backend `/Users/jimmy/Documents/WxNotify/wxnotify-nextgen`, app `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`. Follow each repo's `.ai/rules`.
- Backend tests: `docker compose exec -T front-end php artisan test --compact <file>`; Pint the same way. App tests: `php artisan test --compact <file>` on the host. Run `vendor/bin/pint --dirty --format agent` in each repo.
- No new third-party dependency. Do not run `native:run`.
- No address (null, blank, or key absent): no line and no placeholder.
- The tick fires only on a tap of a pill other than the selected one, before the fetch.
- iOS `UISelectionFeedbackGenerator`; Android `HapticFeedbackConstants.CLOCK_TICK`; no permissions.
- Wrappers around native calls catch `Throwable`, never throw to a screen, and log only `'<what> failed: '.$e::class`.
- Commit locally per task; never push.

## Review Focus

- A places list saved by the old app version (no `address` key): no line, no error.
- A long address on a narrow phone: wraps instead of being cut off or widening the card.
- A selected id that is no longer in the places list: no line.
- A tap on a pill while offline: ticks once, and the existing offline behaviour is unchanged.
- A tick that throws: the place is still selected.

---

### Task 1: Backend sends each place's address

**Files:**
- Modify: `app/Http/Controllers/Api/V1/WeatherController.php` (the `places` map)
- Test: `tests/Feature/ApiWeatherTest.php`

**Interfaces:**
- Produces: `data.places[].address` (`string|null`).

- [ ] **Step 1: Write the failing test.** Add `'address' => ...` to the exact `data.places` assertion at about line 102, and add:

```php
test('each place carries its address, or null', function () {
    // one user, two located places: 'Home' with address '123 Main St, Springfield', 'Cabin' with address null
    // set up the user and token the way the neighbouring tests do
    $response->assertJsonPath('data.places.0.address', '123 Main St, Springfield')
        ->assertJsonPath('data.places.1.address', null);
});
```

- [ ] **Step 2:** Run `ApiWeatherTest.php`; expect FAIL (no `address` key).
- [ ] **Step 3:** Add `'address' => filled($place->address) ? $place->address : null,` after `label`. If a doc or API schema lists the place fields (`grep -rn is_phone`), update it too.
- [ ] **Step 4:** Run the test and Pint; expect PASS.
- [ ] **Step 5:** Commit `API: send each weather place's address`.

### Task 2: App shows the selected place's address

**Files:**
- Modify: `app/NativeComponents/HomeScreen.php`, `resources/views/native/home-screen.blade.php`
- Modify: `app/Support/LocalCache.php` (array shape in the `weatherPlaces()` docblock)
- Test: `tests/Feature/HomeScreenWeatherTest.php`

**Interfaces:**
- Produces: `HomeScreen::weatherSelectedAddress(): ?string`, the trimmed `address` of the entry in `$weatherPlaces` whose id is `$weatherSelectedId`, else null.

- [ ] **Step 1: Write failing tests**, using the file's `weatherScreen*` helpers and exact-text check:
  - `the selected place's address shows under the chips and follows the selection`: two places with different addresses; the first shows; after tapping the second, only the second's shows.
  - `a single place shows its address without chips`.
  - `no address line without an address`: dataset of key absent, `null`, `''`, `'   '`; assert `weatherSelectedAddress()` is null and no node with ref `weather-address` exists.
  - `a saved places list paints its address offline`.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Implement the method. In the view, after the chips' `@if` block and before the active-alerts block, when non-null render `<native:text ref="weather-address" class="w-full text-xs text-theme-on-surface-variant">`.
- [ ] **Step 4:** Run the Home screen tests (`HomeScreenTest.php`, `HomeScreenWeatherTest.php`) and Pint; expect PASS.
- [ ] **Step 5:** Commit `Home: show the selected place's address`.

### Task 3: Haptics plugin

**Files:**
- Create: `packages/wxnotify/haptics/{composer.json,nativephp.json,README.md,.gitignore}`
- Create: `packages/wxnotify/haptics/src/{Haptics.php,HapticsServiceProvider.php,Facades/Haptics.php}`
- Create: `packages/wxnotify/haptics/resources/ios/HapticsFunctions.swift`, `resources/android/HapticsFunctions.kt`
- Modify: `composer.json`, `composer.lock`, `app/Providers/NativeServiceProvider.php`
- Test: `tests/Feature/NativePluginsTest.php`, create `tests/Feature/HapticsPluginTest.php`

Copy the layout and style of `packages/wxnotify/badge-count`.

**Interfaces:**
- Produces: composer package `wxnotify/haptics` `^1.0`; namespace `Wxnotify\Haptics\`; facade `Wxnotify\Haptics\Facades\Haptics::selection(): void` (no-op without `nativephp_call`); bridge function `Haptics.Selection` mapped to Android `com.wxnotify.plugins.haptics.HapticsFunctions.Selection` and iOS `HapticsFunctions.Selection`.

- [ ] **Step 1: Write failing tests.** Add `HapticsServiceProvider::class` to the dataset in `NativePluginsTest.php` (label `'Haptics::selection() (the tick when a weather place is chosen, through the Haptics service)'`). In `HapticsPluginTest.php`, in the style of `PushSoundsPluginTest.php`, assert the manifest's bridge names equal `['Haptics.Selection']`, the Swift file contains `class Selection` and `UISelectionFeedbackGenerator`, and the Kotlin file contains `class Selection`, `CLOCK_TICK` and `package com.wxnotify.plugins.haptics`.
- [ ] **Step 2:** Run both; expect FAIL.
- [ ] **Step 3:** Create the package. Native bodies:

Swift (`enum HapticsFunctions`, `class Selection: BridgeFunction`): on `DispatchQueue.main.async`, create a `UISelectionFeedbackGenerator` and call `selectionChanged()`; return `BridgeResponse.success(data: [:])`.

Kotlin (`object HapticsFunctions`, `class Selection(private val activity: FragmentActivity) : BridgeFunction`): inside `activity.runOnUiThread`, `activity.window.decorView.performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)`; return a success response as `PushSoundsFunctions.kt` does. Check that file and the plugin compiler for how the constructor argument is declared (`android_params`).

- [ ] **Step 4:** Add the path repository and `"wxnotify/haptics": "^1.0"` to `composer.json`, run `composer update wxnotify/haptics`, and add the provider to `plugins()`. Confirm `git diff composer.lock` changes only this package, and `php artisan native:plugin:validate` and `native:plugin:list` show it without errors.
- [ ] **Step 5:** Run both test files and Pint; expect PASS.
- [ ] **Step 6:** Commit `Add a local haptics plugin`.

### Task 4: Tick when a different place is tapped

**Files:**
- Create: `app/Services/Haptics.php`, `tests/Fakes/RecordingHaptics.php`
- Modify: `app/NativeComponents/HomeScreen.php` (`selectWeatherPlace`), `tests/Pest.php`
- Test: `tests/Feature/HomeScreenWeatherTest.php`, create `tests/Feature/HapticsTest.php`

**Interfaces:**
- Consumes: `Wxnotify\Haptics\Facades\Haptics::selection()`.
- Produces: `App\Services\Haptics::selection(): void` (never throws); `RecordingHaptics extends Haptics` with `public int $ticks`, bound in `tests/Pest.php` as `$this->haptics`.

- [ ] **Step 1: Write failing tests.**
  - Home: one tick after tapping another pill; none for the selected pill, an unknown id, mount, or `refresh`; one for a tap while offline.
  - Home: the tick happens before the weather request (the HTTP fake records `$this->haptics->ticks` as 1 when the second request arrives).
  - `HapticsTest.php`: with the facade mocked to throw, `(new App\Services\Haptics)->selection()` returns and logs `'Haptic tick failed: RuntimeException'`.
- [ ] **Step 2:** Run; expect FAIL.
- [ ] **Step 3:** Write the service like `App\Services\AppBadge`; bind the fake; call `app(Haptics::class)->selection();` in `selectWeatherPlace` after the early-return guard and before `refreshWeather($id)`.
- [ ] **Step 4:** Run the app's whole suite (`php artisan test --compact`) and Pint; expect PASS.
- [ ] **Step 5:** Commit `Home: tick when another place is chosen`.

## After the tasks (owner)

Rebuild onto a real phone (`php artisan native:run ios`); check the tick and the address line. The address appears once the server runs a release containing Task 1.

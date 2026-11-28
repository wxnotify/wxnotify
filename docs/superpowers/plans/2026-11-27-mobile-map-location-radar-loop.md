# Mobile Map: device location and radar loop — implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The app's Map tab opens zoomed to this device's location, and a Play button loops the last hour of radar.

**Architecture:** `MapScreen` asks the geolocation plugin for one position, saves it on the phone and builds the map page around it; because PHP cannot command a loaded page, moving the map means a new page. The radar loop is JavaScript inside the page, which reads frame times from NOAA's capabilities document.

**Tech Stack:** `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`: Laravel, NativePHP Mobile 4.9, Pest (`php vendor/bin/pest --compact <file>`), Pint (`vendor/bin/pint --dirty --format agent`), Leaflet 1.9.4 inlined, `node --test` for the loop's pure functions (built in; no new dependency).

**Spec:** `/Users/jimmy/Documents/WxNotify/wxnotify-nextgen/docs/superpowers/specs/2026-11-27-mobile-map-location-radar-loop-design.md`

## Global Constraints

- App only; no backend change, no new dependency.
- The device's position is stored only on the phone, erased at sign-out and when permission is refused, never sent to WxNotify, never logged.
- The map must open when location is denied, off, slow or broken: it then behaves as today.
- Zoom 9 on the device. Reload for a new fix only when it is more than 2 miles from the drawn position, or when the drawn position was shown as "Last known position".
- **Freshness (resolves a conflict in the spec: a loaded page cannot be told a position is confirmed):** a saved position at most 15 minutes old is drawn as a normal "You" marker; an older one is drawn faded with "Last known position", and the next successful fix reloads the page even within 2 miles.
- Permission is checked first. The 5-second wait for a position begins only once permission is known to be granted. While the system prompt is unanswered there is no 5-second timeout, only a 60-second safety net that opens the map as today.
- The Map never prompts when the status is `permanently_denied`, and never prompts again after a refusal given from the Map (remembered on the phone until a check reports `granted`; erased at sign-out).
- Without a saved position, wait at most 5 seconds after permission is granted, then open as today; a later fix is saved and does not move the map.
- At most one "You" marker: the device position replaces the server's shared-phone marker.
- Note, shown when the device position is more than 120 miles from every saved place and the shared phone (or there are none): "Warnings here aren't shown. The map shows warnings only near your saved places."
- Loop: nothing plays until Play; 7 frames about 10 minutes apart over the last hour, newest included; about 500 ms a frame and 1500 ms on the newest; every frame shows its local clock time; while playing the control says "Warnings are current"; fewer than 3 usable frames, a failed times request, or a newest time older than 30 minutes shows "Radar loop unavailable". A frame with any failed tile is never shown. Pause, moving or zooming the map, hiding the page or turning Radar off returns to the live layer; Radar off also hides the control.
- The only CSP change: `connect-src` for the radar host, built with the same host check as `img-src`.
- Follow `.ai/rules` (native components: network only through `WxNotifyApi`, resolve services inside methods).

## Review Focus

- A permission answer that arrives after the 60-second safety net, or after the screen was left: no crash and no jump.
- A position arrives after the screen was left, after the 5-second fallback, or twice: no crash, no unwanted jump, no second page for the same place.
- The snapshot fails or the phone is offline while a position arrives: the existing offline and error states stay, and no half-built page appears.
- Play tapped repeatedly, or Pause while frames are still loading: one loop at most, and no frame appears after Pause.
- A frame fetched while a previous loop was cancelled finishes late: it never replaces the live layer.
- Coordinates at the edges (0, 0 is a real answer; null is not): `0.0` is not treated as missing.

---

### Task 1: The saved position and what the page draws

**Files:**
- Create: `app/Support/DevicePosition.php`
- Modify: `app/Support/LocalCache.php`, `app/Support/MapPage.php`, `resources/views/map/page.blade.php`
- Test: `tests/Feature/MapPageTest.php`, `tests/Feature/LocalCacheMapTest.php`

**Interfaces:**
- Produces: `DevicePosition::miles(float $latA, float $lngA, float $latB, float $lngB): float` (great circle); constants `RELOAD_MILES = 2.0`, `UNCOVERED_MILES = 120.0`, `FRESH_MINUTES = 15`. `LocalCache::rememberDevicePosition(float $latitude, float $longitude): void`, `devicePosition(): ?array{lat: float, lng: float, at: string}`, `forgetDevicePosition(): void`; `rememberLocationRefused(bool $refused): void`, `locationRefused(): bool`; `wipe()` forgets both. `MapPage::html(array $snapshot, ?array $device = null): string` where `$device` is `array{lat: float, lng: float, fresh: bool}`. The page JSON gains `device` (or null), `zoom` (9 with a device, else 8) and `warningsNote` (the sentence or null); with a device, `center` is the device and `phone` is null.

- [ ] **Step 1: Write the failing tests.** Distance: a known pair within 1%, identical points 0. Cache: round-trip including `0.0, 0.0`, `at` is now, forget, and `wipe()` removes it. Page data: with no device the JSON is as today plus `device: null`, `warningsNote: null`, zoom 8; with a device the centre is the device, zoom 9, `phone` null, `device.fresh` passed through; the note is present at 121 miles from all places and phone, absent at 119, present with no places and no phone; the same inputs give the same HTML. Page script: asserts (on the built HTML) the faded style and the "Last known position" text exist for `fresh: false`, and the note is written with a text node, not `innerHTML`.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** The note is a fixed box inside the page, below the top controls and clear of the iOS status bar (`html.ios` offsets); it must not cover the zoom or Layers controls.
- [ ] **Step 4: Run, expect PASS.**
- [ ] **Step 5: Pint and commit** (`Map: keep this device's position and draw the map around it`).

---

### Task 2: Getting the position

**Files:**
- Modify: `app/NativeComponents/MapScreen.php`, `resources/views/native/map-screen.blade.php`
- Test: `tests/Feature/MapScreenTest.php`; extend `tests/Fakes/RecordingGeolocation.php` to record permission checks (see how `LocationEditorTest` delivers `LocationReceived`)

**Interfaces:**
- Consumes: Task 1.
- Produces: `MapScreen` behaviour. Every geolocation request has its own request id, and answers with another id are ignored. The plugin reports permission as `location` = `granted`, `permanently_denied`, `not_determined` (iOS, never asked) or `denied` (Android, never asked **or** refused); read `vendor/nativephp/mobile-geolocation` for both platforms before writing this.
  1. `mount()`: with a saved position, build the page at once; without one, hold the snapshot and show "Finding your location…". Then call `checkPermissions()` (`#[On(PermissionStatusReceived::class)]`).
  2. `granted`: clear the remembered refusal, request one coarse position, start the 5-second wait.
  3. `permanently_denied`, or `denied`/`not_determined` with a remembered refusal: treat as refused. No prompt.
  4. `not_determined` or `denied` without a remembered refusal: `requestPermissions()` (`#[On(PermissionRequestResult::class)]`) with no 5-second wait running. `granted` continues as 2; any other answer is remembered as a refusal and treated as refused. Never call `requestPermissions()` on `permanently_denied` (iOS never answers it).
  - Refused: forget the saved position, rebuild without it if the drawn page used it, otherwise build today's page.
  - Position (`#[On(LocationReceived::class)]`): save it; reload per the distance and freshness rules, or build the first page. A failure whose error mentions permission is "refused" (without remembering a refusal unless a prompt answered); other failures build today's page if none exists and change nothing otherwise.
  - Waiting: a `native:poll` that exists only while no page exists calls one method that compares stored start times (so tests use time travel): 5 seconds after the position request, or 60 seconds after mount if no permission answer has arrived. Either builds today's page; later answers still save a position but never move that page.

- [ ] **Step 1: Write the failing tests:** one permission check per mount; granted gives one coarse position request and no permission request; `not_determined` and Android `denied` prompt once; after the prompt is granted the position is requested; 30 seconds with the prompt unanswered opens no page, and 5 seconds after granting with no fix opens today's page; 60 seconds with no permission answer at all opens today's page; a refused prompt opens today's page, is remembered, and the next mount does not prompt; a later `granted` check clears it; `permanently_denied` never prompts; saved and fresh with a fix 1 mile away: same `pageUrl`; 3 miles away: new page centred on the fix; saved and older than 15 minutes with a fix 0 miles away: new page, `fresh` true; the fix is saved in every success case; no saved position: no web view and the waiting text until a fix, then centred on it; a position failure: today's page at once; 5 seconds with no position, then a late fix is saved and `pageUrl` unchanged; refusal with a saved position erases it and the page has no device; a second answer and an answer with another id are ignored; offline and server-error mounts keep today's messages when answers arrive, and "Try again" then uses the latest position; the poll element is absent once the page exists; no request sent to WxNotify contains the coordinates (assert over `Http::recorded()`); nothing logs them.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** A throwing geolocation call is caught and treated as a failure.
- [ ] **Step 4: Run, expect PASS,** then the full suite.
- [ ] **Step 5: Run `php artisan native:validate`, Pint, commit** (`Map: open at this device's location`).

---

### Task 3: The radar loop

**Files:**
- Create: `resources/map/radar-loop.js` (inlined by `MapPage` like Leaflet), `tests/js/radar-loop.test.cjs`
- Modify: `app/Support/MapPage.php`, `resources/views/map/page.blade.php`
- Test: `tests/Feature/MapPageTest.php`

**Interfaces:**
- Produces: `radar-loop.js` defines `RadarLoop` (global in the page, `module.exports` under node) with pure functions `parseTimes(capabilitiesXml, layerName): string[]` (ascending, unique, valid ISO UTC only; `[]` for anything malformed or containing `<!DOCTYPE`/`<!ENTITY`), `chooseFrames(times, nowMs): string[]` (`[]` when the newest is older than 30 minutes or fewer than 3 qualify; otherwise for k = 0..6 the available time nearest newest − 10k minutes within 5 minutes, de-duplicated, ascending) and `usableFrames(results): string[]` (`results` is `{time, loaded, failedTiles}`; keeps loaded with zero failed tiles, in order; `[]` below 3). The capabilities URL is the radar `wms_url` with `service=WMS&version=1.3.0&request=GetCapabilities`.

- [ ] **Step 1: Write the failing node tests** for the three functions with real-shaped input (a trimmed capabilities document with two layers, 60 times two minutes apart): the layer's own times only; 7 frames spaced about 10 minutes ending at the newest; gaps give fewer frames; 2 frames give `[]`; a newest 31 minutes old gives `[]`, 29 does not; failed or unloaded frames are dropped. Pest tests: the policy has `connect-src` with exactly the radar host and still `default-src 'none'`; no radar or a non-https radar URL gives no `connect-src` and no control; the script is inlined.
- [ ] **Step 2: Run `node --test tests/js/radar-loop.test.cjs` and the Pest file, expect FAIL.**
- [ ] **Step 3: Implement.** The control sits bottom-left above the attribution (inside Leaflet's bottom corner, so the iOS offset applies): a Play/Pause button, the time, and the status line ("Loading", "Warnings are current", "Radar loop unavailable"). Frames are WMS layers with `time`, added at opacity 0, judged by their `load` and `tileerror` events; swap opacity only among usable frames; hide the live layer only while a usable frame is visible. Every start gets a run number and every callback checks it, so a cancelled run can do nothing. A capabilities request or a frame load that takes more than 15 seconds counts as failed. Times are fetched again on every Play. All text is set with text nodes.
- [ ] **Step 4: Run both, expect PASS,** then the full suite.
- [ ] **Step 5: Check the built page in the browser pane** (render `MapPage::html()` with a sample snapshot to a scratchpad file, serve it locally): Play, the times changing, Pause, Layers → Radar off, a blocked frame request. Report what was seen.
- [ ] **Step 6: Pint, commit** (`Map: play the last hour of radar`).

---

### Task 4: Devices, data use and rules

- [ ] **Step 1: iOS simulator and Android emulator** (they run with `--watch`; the app talks to the live server, so change nothing in the account). With a simulated location set on each: the first-time permission prompt (answered after more than 5 seconds; the map must still open at the location), first open with no saved position, second open with one, a location far from every place (the note), permission denied, Play, Pause, pan while playing, Radar off, leaving and returning to the tab, offline. Restore any simulator setting changed.
- [ ] **Step 2: Measure one loop's data** (bytes of the capabilities request plus the 7 frames for a phone-sized view, once over an area with weather if any exists), and report it.
- [ ] **Step 3: Project rule** in the mobile repo's `.ai/rules/support.md` (see project memory for how to record rules in that repo): the position never leaves the phone; the page cannot be commanded, so freshness and moves mean a new page; a loop frame with a failed tile is never shown; `connect-src` is only the radar host.
- [ ] **Step 4: Full suite, `node --test`, `native:validate`, Pint; commit** (`Map: project rule`). In the final message: what was seen on each platform, what could not be checked, and the data figure.

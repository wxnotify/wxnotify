# Mobile Location Map Picker Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** In the mobile app, a stationary location's position is chosen on a full-screen picker with a map, address search and the current position.

**Architecture:** A new `LocationPicker` native screen holds the search and position controls and shows a Leaflet web page (`PickerPage`). The page reports a tapped or dragged pin to a local app route that stores it in `LocalCache`; the picker hands the result back to `LocationEditor` through `LocalCache`, which the editor reads in `onResume()`.

**Tech Stack:** NativePHP Mobile 4.9, Laravel 13, Pest, Leaflet (already in `resources/map/`).

**Spec:** `docs/superpowers/specs/2026-12-12-mobile-location-map-picker-design.md` (backend repo)

## Global Constraints

- All code is in `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`. No server changes, no new dependencies.
- The page holds no token; its CSP allows only the base-map tile hosts for images and `'self'` for `connect-src`.
- One reverse lookup per "Use this spot" at most; none on a tap or drag.
- Nothing is sent to WxNotify about a location until Save on the form.
- Tests: `php -d memory_limit=-1 vendor/bin/pest --compact <files>`; then `vendor/bin/pint --dirty --format agent`. Follow the existing test style (`Native::test`, `Http::fake` once per test).
- Commit in the app repo; do not push. The user runs native builds.

## Review Focus

- A pin left over from an earlier picker visit, or reported by an old page, must not be used (Task 1).
- A page that never reports (no base maps, script error) still lets a search result or current position be used (Task 2).
- A slow position fix arriving after the user has tapped the map must not move their pin (Task 2).
- Opening the picker on a saved location and pressing "Use this spot" unchanged must leave the form unchanged and send no position on Save (Task 3).
- A map scrolled round the world must not report a longitude outside -180…180 (Task 1).

---

### Task 1: The picker page, the pin route, and a simulator proof

**Files:**
- Create: `app/Support/PickerPage.php`, `app/Support/Concerns/PreparesMapLayers.php`, `resources/views/map/picker.blade.php`, `tests/Feature/PickerPageTest.php`
- Modify: `app/Support/MapPage.php` (use the trait), `app/Support/LocalCache.php` (new keys, cleared with the rest), `routes/web.php`

**Interfaces — Produces:**
- `PickerPage::html(array $layers, ?array $pin /* {lat: float, lng: float} */, string $visit): string`
- `LocalCache`: `rememberPickerPage(string $html): string` (16-char hash, like `rememberMapPage`), `pickerPage(): ?string`, `rememberPickerPin(string $lat, string $lng, string $visit): void`, `pickerPin(): ?array{lat: string, lng: string, visit: string}`, `forgetPickerPin(): void`, `rememberPickerStart(?array $start)` / `pickerStart(): ?array{lat: string, lng: string, address: string}`, `rememberPickedPlace(array $place)` / `takePickedPlace(): ?array{lat: string, lng: string, address: string, name: ?string}`
- Routes: `GET /picker-page` (name `picker.page`, like `/map-page`); `GET /picker-pin?lat&lng&visit` (name `picker.pin`): 204, stores both numbers as `sprintf('%.6f')`; 422 unless lat is in ±90, lng in ±180 and visit is a non-empty string.
- `trait PreparesMapLayers`: `escapedBasemaps`, `escaped`, `hosts`, `origin`, moved unchanged from `MapPage`.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/PickerPageTest.php`)

```php
const PICKER_LAYERS = [
    'basemaps' => [['key' => 'topo', 'label' => 'Topo', 'url' => 'https://basemap.nationalmap.gov/tile/{z}/{y}/{x}', 'max_zoom' => 16]],
    'radar' => ['wms_url' => 'https://opengeo.ncep.noaa.gov/ows', 'layer' => 'x'],
    'attribution' => 'USGS <b>',
];

test('the picker page carries Leaflet, the base maps and the pin, without radar', function () {
    $html = (new PickerPage)->html(PICKER_LAYERS, ['lat' => 35.5, 'lng' => -97.5], 'v1');

    expect($html)->toContain('L.map(')->toContain('basemap.nationalmap.gov')->toContain('35.5')
        ->toContain("connect-src 'self'")->toContain('/picker-pin')->toContain('.wrap()')
        ->toContain('window.innerHeight')
        ->not->toContain('opengeo.ncep.noaa.gov')->not->toContain('USGS <b>');
});

test('a reported pin is kept, and a bad one refused', function () {
    $this->get('/picker-pin?lat=35.1234567&lng=-97.5&visit=v1')->assertNoContent();
    expect((new LocalCache)->pickerPin())->toBe(['lat' => '35.123457', 'lng' => '-97.500000', 'visit' => 'v1']);

    foreach (['lat=91&lng=0&visit=v1', 'lat=0&lng=181&visit=v1', 'lat=x&lng=0&visit=v1', 'lat=0&lng=0'] as $query) {
        $this->get("/picker-pin?{$query}")->assertStatus(422);
    }
});

test('the picker page is served once built, and sign-out forgets everything about the pick', function () {
    $this->get('/picker-page')->assertNotFound();

    $cache = new LocalCache;
    $cache->rememberPickerPage('<html>x</html>');
    $cache->rememberPickerPin('1.000000', '2.000000', 'v1');
    $cache->rememberPickerStart(['lat' => '1', 'lng' => '2', 'address' => '']);
    $cache->rememberPickedPlace(['lat' => '1', 'lng' => '2', 'address' => '', 'name' => null]);
    $this->get('/picker-page')->assertOk();

    app(SignOut::class)->clearLocal();

    expect([$cache->pickerPage(), $cache->pickerPin(), $cache->pickerStart(), $cache->takePickedPlace()])->toBe([null, null, null, null]);
});

test('a picked place is handed over once', function () {
    $cache = new LocalCache;
    $cache->rememberPickedPlace(['lat' => '1', 'lng' => '2', 'address' => 'A', 'name' => null]);

    expect($cache->takePickedPlace()['address'])->toBe('A')->and($cache->takePickedPlace())->toBeNull();
});
```

- [ ] **Step 2: Run** `php -d memory_limit=-1 vendor/bin/pest --compact tests/Feature/PickerPageTest.php` — Expected: FAIL (class `PickerPage` not found).
- [ ] **Step 3: Implement.** The page: inline `leaflet.css`/`leaflet.js`, size `#map` from `window.innerHeight` as `map/page.blade.php` does; pin is `L.marker` with `draggable: true` and an `L.divIcon` (no image files); map `click` moves or creates it, `dragend` too; after either, `fetch('/picker-pin?lat=…&lng=…&visit=…')` with `latlng.wrap()`. With a pin: view at zoom 15; without: `[39.5, -98.35]`, zoom 3, no marker. CSP: `default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: <tile hosts>; connect-src 'self'`.
- [ ] **Step 4: Run** the new test and `tests/Feature/MapPageTest.php` — Expected: PASS.
- [ ] **Step 5: Prove the report works on the iOS simulator.** Temporarily serve a built page (`/picker-page`) in a `<webview … php="true">` (for example on a scratch route), have the user build if a build is needed, tap the map and read `pickerPin()` through the debug log. Expected: the tapped coordinates arrive. **If they do not, stop and ask the user.** Remove the scratch wiring. If the simulator step needs Task 2's screen, do it at the end of Task 2 instead and ledger that.
- [ ] **Step 6: Commit** `Add the location picker's map page`.

### Task 2: The picker screen

**Files:**
- Create: `app/NativeComponents/LocationPicker.php`, `resources/views/native/location-picker.blade.php`, `tests/Feature/LocationPickerTest.php`
- Modify: `routes/mobile.php` (`Route::native('/locations/pick', LocationPicker::class)`, **before** `/locations/{id}`)

**Interfaces — Consumes:** Task 1's `PickerPage` and `LocalCache` methods; `WxNotifyApi::map()['layers']`, `searchPlaces(string): array`, `reversePlace(float, float): ?string`.
**Produces:** reads `pickerStart()`; writes `rememberPickedPlace(...)` then `back()`.

Behaviour:
- Public: `?string $pageUrl`, `?string $mapError`, `string $visit`, `int $moves`, `?array $pin` (`{lat: string, lng: string, address: ?string, name: ?string}`: the last pin the app placed; `address` null means "look it up"), `placeQuery`, `placeResults`, `placeSearch`, `placeMessage`, `positionMessage`, `locating`, `permissionDenied`, `?string $hint`.
- `mount()`: signed-out redirect; `forgetPickerPin()`; `$pin` from `pickerStart()` (with `name` null); new `$visit` (`Str::uuid()`); `loadMap()`.
- `loadMap()`: base maps from `map()`; `Offline` or `ApiException` → `$pageUrl` null and `$mapError` "The map needs a connection." with a Try again button; `Unauthenticated` → sign out as `EditsADraft::signOutLocally` does.
- Placing a pin from the app (search result or fix): set `$pin`, `forgetPickerPin()`, `$moves++`, rebuild: `$pageUrl = '/picker-page?v=<hash>&n=<moves>'`.
- `searchPlaces`, `choosePlace`, `useCurrentPosition`, `receivePosition`, `openSettings` move from `LocationEditor` with their messages unchanged; a fix is formatted `sprintf('%.6f')` with `address` null; a chosen place keeps `(string)` lat/lng, `address` = label, `name` = first comma part. `receivePosition` ignores the fix if `pickerPin()` changed since the request was made.
- `useSpot()`: a reported pin for this `$visit` wins: position from it, one `reversePlace` (failure → `''`). Else `$pin`: its address, or one `reversePlace` when null. Else set `$hint` "Tap the map, search, or use your current position first." and stay. `name` is `$pin['name'] ?? null` in every case. Then `rememberPickedPlace`, `forgetPickerPin()`, `back()`.
- View: `native:top-bar title="Choose location"`; a column with the search input, Search, messages and results (ref `place-N`, as the editor has them); `<webview :src="$pageUrl" php="true" class="w-full flex-1" />` (or the map error and Try again, ref `retry-map`, in a `flex-1` column); position message and Open settings; buttons "Use my current position" (ref `use-position`) and "Use this spot" (ref `use-spot`).

- [ ] **Step 1: Write the failing tests** (`tests/Feature/LocationPickerTest.php`; `beforeEach` puts the token; a `pickerFakes(array $extra = [])` helper fakes `wx.test/api/v1/map` with `['data' => ['layers' => <one basemap>]]` plus extras). Move the editor's search, position and permission tests here, retargeted at `LocationPicker` (`draft.lat` → `pin.lat`), and add:

```php
test('it opens on the pin the form sent, and Use this spot hands it back without a lookup', function () {
    (new LocalCache)->rememberPickerStart(['lat' => '35.2226', 'lng' => '-97.4395', 'address' => '1 Main Street']);
    pickerFakes();

    Native::test(LocationPicker::class)->assertElement('webview')->tap('Use this spot')->assertWentBack();

    expect((new LocalCache)->takePickedPlace())->toBe(['lat' => '35.2226', 'lng' => '-97.4395', 'address' => '1 Main Street', 'name' => null]);
    Http::assertSentCount(1);
});

test('a pin moved on the map is used and looked up once', function () {
    // start on a pin, then rememberPickerPin('36.000000', '-98.000000', $screen->get('visit'))
    // fake places/reverse → '9 Field Road'; tap Use this spot
    // picked == ['lat' => '36.000000', 'lng' => '-98.000000', 'address' => '9 Field Road', 'name' => null]
});

test('a failed lookup still hands the position back without an address', function () { /* reverse → 502; address '' ; assertWentBack */ });

test('a pin left by another visit is ignored', function () {
    pickerFakes();
    $screen = Native::test(LocationPicker::class);
    (new LocalCache)->rememberPickerPin('36.000000', '-98.000000', 'old-visit');

    $screen->tap('Use this spot')->assertSee('Tap the map, search, or use your current position first.')->assertNoNavigation();
});

test('a search result still works when the map cannot load', function () {
    // map → 500; assertSee('The map needs a connection'), assertMissingElement('webview'); search, tap place-0, Use this spot
    // picked has the result's label as address and its first part as name
});

test('choosing a result reloads the map and discards an earlier tap', function () {
    // assert pageUrl changes after tap('place-0'), pickerPin() is null
});

test('a late position fix does not move a pin the user has since tapped', function () {
    // tap use-position; rememberPickerPin(...); emit LocationReceived success
    // assertSet('pin', null); Use this spot hands back the tapped position
});
```

- [ ] **Step 2: Run** the file — Expected: FAIL (class not found).
- [ ] **Step 3: Implement** the screen, view and route as above.
- [ ] **Step 4: Run** the file — Expected: PASS. Then `php artisan native:validate` — Expected: passes.
- [ ] **Step 5: Commit** `Add the location picker screen`.

### Task 3: The form uses the picker

**Files:**
- Modify: `app/NativeComponents/LocationEditor.php`, `resources/views/native/location-editor.blade.php`, `tests/Feature/LocationEditorTest.php`, `tests/Feature/ScreensRenderTest.php`

**Interfaces — Consumes:** `/locations/pick`, `rememberPickerStart`, `takePickedPlace`.

- `openPicker()`: `rememberPickerStart` with the draft's lat, lng, address, or null when there is no position; `navigate('/locations/pick')`.
- `onResume()`: `takePickedPlace()`; if present, `setPosition(lat, lng, address)` and, when the name is blank and `name` is set, fill it and clear its error.
- `mount()` discards any waiting picked place first.
- Remove the search, current-position and settings methods, properties and view blocks. Add the **Choose on map** button (ref `choose-on-map`). Position error: "Choose a position on the map." Update the class docblock.

- [ ] **Step 1: Change the tests first.** Add a helper and use it wherever a test set a position through search:

```php
function pickOnMap($screen, array $place = [])
{
    (new LocalCache)->rememberPickedPlace(['lat' => '39.74', 'lng' => '-104.99', 'address' => 'Denver, Colorado', 'name' => 'Denver', ...$place]);

    return $screen->call('onResume');
}
```

Delete the search and position tests moved in Task 2. New tests:

```php
test('Choose on map opens the picker on the current position', function () {
    // existing location: tap('Choose on map')->assertNavigatedTo('/locations/pick')
    // pickerStart() == ['lat' => '35.2226', 'lng' => '-97.4395', 'address' => '1 Main Street, Norman']
});

test('a picked place fills the position and an empty name', function () {
    // new location: pickOnMap → draft.lat '39.74', draft.label 'Denver'; Save posts label, lat, lng, address
});

test('a picked place keeps a name already typed', function () { /* label stays 'Cabin' */ });

test('picking the same spot again leaves an existing location unmoved', function () {
    // pickOnMap with lat '35.2226', lng '-97.4395', address '1 Main Street, Norman', name null
    // assertSet('draft', original); rename; Save sends only ['label' => ...]
});

test('coming back without picking changes nothing', function () { /* call onResume; draft.lat '' */ });
```

In `ScreensRenderTest`, the stationary form asserts "Choose on map" instead of the two old buttons.

- [ ] **Step 2: Run** both files — Expected: FAIL (no "Choose on map").
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full app suite `php -d memory_limit=-1 vendor/bin/pest --compact`, `vendor/bin/pint --dirty --format agent`, `php artisan native:validate` — Expected: all pass.
- [ ] **Step 5: Commit** `Choose a location on a map in the app`.

### After the tasks

Ask the user to build (`php artisan native:run ios`), then check on the simulator without saving anything (it talks to the live server): the picker opens, the map pans and zooms, tap and drag move the pin, search moves it, "Use this spot" fills the form, back leaves it unchanged.

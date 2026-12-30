# Geocodio Address Lookup Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Address search and pin-to-address use Geocodio, and a saved location's address can be corrected.

**Architecture:** One new class talks to Geocodio. The existing `SearchPlaces` and `ReverseGeocodeCoordinates` actions try it first and fall back to Nominatim, so the mobile API and phone lookups change with them. The web map picker stops calling Nominatim from the browser.

**Tech Stack:** Laravel 13, Filament 5, Pest, `fahiem/filament-pinpoint`; NativePHP Mobile (`../wxnotify-mobile`).

**Spec:** `docs/superpowers/specs/2026-12-30-geocodio-address-lookup-design.md`

## Global Constraints

- Geocodio base URL `https://api.geocod.io/v2.2`; authenticate with `Authorization: Bearer <key>`, never `api_key` in the URL.
- The key is stored encrypted, entered by the owner only, and never logged, audited, pre-filled or sent to a browser or the app.
- Queries, coordinates, responses and exception messages are never logged; log messages are static.
- Without a key, behavior is exactly as today.
- Search runs on a button press, never as you type.
- Results keep the existing shapes: search `{status, places: list<{label, lat, lng}>}` (at most 5), reverse `{status, address}`; labels and addresses at most 255 characters.
- No new dependencies. No real addresses in code, tests or docs.
- Read the matching `.ai/rules` files before editing. Tests run in the app container:
  `docker exec wxnotify-nextgen-front-end-1 bash -c 'cd /var/www/html && DB_HOST=pgsql php -d memory_limit=-1 vendor/bin/pest --compact <files>'`
- Backend work goes on a new branch from `main`.

## Review Focus

1. A wrong, expired or over-limit key (403): search and pin lookups still answer from Nominatim.
2. Geocodio only finds the city or county: that result is never offered or stored as an address.
3. Editing only the address text: the pin and timezone do not change.
4. A key added after a place was searched: the old Nominatim answer is not served from cache.
5. A signed-out visitor calls the web lookup route: refused, nothing sent to a provider.

---

### Task 1: The Geocodio key

**Files:**
- Create: `database/settings/2026_12_30_100001_add_geocodio_api_key.php`
- Modify: `app/Settings/SecretSettings.php` (property `?string $geocodio_api_key`, listed in `encrypted()`), `app/Filament/Admin/Pages/AppSettings.php`, `.ai/rules/pipeline.md` or the rule file covering `app/Actions/Locations/**`
- Test: `tests/Feature/IntegrationsTabTest.php`

**Interfaces:**
- Produces: `app(SecretSettings::class)->geocodio_api_key`.

- [ ] **Step 1: Write failing tests**, following the `map_tiles_api_key` tests in the same file: `the owner saves a Geocodio key, which is never pre-filled` (stored value equals the input; form state for `geocodio_api_key` is blank on reload); `a blank field keeps the key and the remove checkbox clears it`; `a staff user who is not the owner cannot set it`.
- [ ] **Step 2: Run** `tests/Feature/IntegrationsTabTest.php`. Expected: the new tests fail.
- [ ] **Step 3: Implement.** Add fields `geocodio_api_key` and `clear_geocodio_api_key` to a new "Address lookup" section beside "Reverse geocoding", saved and cleared as `saveMapTilesKey()` does. Helper text: searched addresses and device positions are sent to Geocodio; without a key Nominatim is used.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `Settings: a Geocodio API key`.

### Task 2: Look up with Geocodio first

**Files:**
- Create: `app/Actions/Locations/GeocodioRequest.php`, `tests/Feature/GeocodioLookupTest.php`
- Modify: `app/Actions/Locations/SearchPlaces.php`, `app/Actions/Locations/ReverseGeocodeCoordinates.php`, `config/services.php` (`geocodio.url`)

**Interfaces:**
- Consumes: `SecretSettings::geocodio_api_key`.
- Produces: `GeocodioRequest::configured(): bool`; `GeocodioRequest::__invoke(string $path, array $query, string $label): ?array` returning the `results` list, or `null` for anything unusable (no key, own limit of 900 a minute spent, HTTP error, unreadable body).

Response item: `{formatted_address, location: {lat, lng}, accuracy_type}`. Unusable `accuracy_type` values: `place`, `county`, `state`, `nearest_place`. No result is HTTP 200 with an empty `results`.

- [ ] **Step 1: Write failing tests** (`Http::preventStrayRequests()`, fake both hosts):
  - `with a key, a search asks Geocodio with a bearer header and not Nominatim` (assert URL starts `https://api.geocod.io/v2.2/geocode`, query `q` and `limit=5`, header `Authorization: Bearer test-key`, URL does not contain `test-key`; places equal `[['label' => '1 Main St, Norman, OK 73069', 'lat' => 35.2, 'lng' => -97.4]]`).
  - `an error, no result or only vague matches falls back to Nominatim` (dataset: 403, 422, 429, 500, empty `results`, one `place` result).
  - `vague matches are dropped from a mixed answer`.
  - `without a key only Nominatim is asked`.
  - `a reverse lookup uses the Geocodio address, and falls back on nearest_place`.
  - `adding a key does not serve the cached Nominatim answer`.
  - `nothing about the query, position or key is logged`.
- [ ] **Step 2: Run** the new file. Expected: FAIL.
- [ ] **Step 3: Implement.** Both actions call Geocodio before the Nominatim path when `configured()`; only usable Geocodio answers are cached, under keys that start with the provider name. Timeouts as `NominatimRequest` (5 s, 3 s connect), no redirects. A Geocodio call must not spend the Nominatim one-per-second budget.
- [ ] **Step 4: Run** the new file plus `ApiPlacesTest.php`, `ReverseGeocodeCoordinatesTest.php`, `ReverseGeocodeLocationTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `Locations: look addresses up with Geocodio first`.

### Task 3: The API saves an address on its own

**Files:**
- Modify: `app/Actions/Locations/UpdateSavedLocation.php`
- Test: `tests/Feature/ApiSavedLocationsTest.php`

- [ ] **Step 1: Write failing test** `a stationary address can be changed without moving the pin`: PUT `{label, address: 'Unit 2, 1 Lake Road'}` changes `address` only; `lat`, `lng`, `timezone` unchanged. A second PUT with `address: null` clears it.
- [ ] **Step 2: Run.** Expected: FAIL (address unchanged).
- [ ] **Step 3: Implement:** for a stationary location write `address` whenever the key is present in `$data`; a move without it still clears it, as now. Mobile locations ignore it.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `API: a saved location's address can be edited`.

### Task 4: Web picker lookups go through the server, and the address is editable

**Files:**
- Create: `app/Support/Filament/AddressPinpoint.php` (extends `Fahiem\FilamentPinpoint\Pinpoint`), `app/Http/Controllers/GeocoderController.php`
- Modify: `routes/web.php`, `app/Filament/Dashboard/Resources/Locations/Schemas/LocationForm.php`
- Test: `tests/Feature/WebGeocoderTest.php`, `tests/Feature/LocationResourceTest.php`

**Interfaces:**
- Consumes: `ReverseGeocodeCoordinates`.
- Produces: `GET /dashboard-geocoder/reverse?lat=&lon=` (route `dashboard.geocoder.reverse`, middleware `auth`, `verified`, `throttle:60,1`); `AddressPinpoint::getNominatimUrl(): string` returns `url('/dashboard-geocoder')`.

The picker's script reads `display_name`, and leaves the form alone on `error`. So: found → `{display_name: <address>}`; none → `{display_name: ''}`; failed or throttled → `{error: 'unavailable'}`.

- [ ] **Step 1: Write failing tests:** `the reverse route answers in the shape the picker reads` (dataset of the three cases); `it refuses a visitor who is not signed in and sends nothing`; `it rejects coordinates out of range`; `the location form's picker points at the server`; `an edited address is saved without moving the pin`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** Use `AddressPinpoint` with `->searchable(false)` in `LocationForm`. Make the `address` input editable (`maxLength(255)`, label "Address", helper text: filled in from the map; edit it to add a unit number; moving the pin looks it up again). Leave the admin test-scenario picker unchanged.
- [ ] **Step 4: Run** both files. Expected: PASS.
- [ ] **Step 5: Commit** `Web: pin lookups go through the server; editable address`.

### Task 5: Web address search with a button

**Files:**
- Modify: `LocationForm.php`, `AddressPinpoint.php` (and its view if needed)
- Test: `tests/Feature/LocationResourceTest.php`

**Interfaces:**
- Consumes: `SearchPlaces`.

- [ ] **Step 1: Write failing tests:** `pressing Search lists the matches` (fields `place_search`, action `searchPlaces`, choices `place_choice`); `choosing a match fills lat, lng and address`; `a search under 3 characters or with no match says so`; `typing alone sends nothing`.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** the two form-only fields (not saved) above the map, limited to 10 searches a minute per user. The map is `wire:ignore`, so it must be told to move the marker after a choice.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Verify in the browser** on the local site: search, choose, see the marker move; drag the pin, see the address change; edit the address and save. No request from the browser goes to `nominatim.openstreetmap.org` or `api.geocod.io`.
- [ ] **Step 6: Commit** `Web: address search with a Search button`.

### Task 6: Edit the address in the app

**Files (in `../wxnotify-mobile`):**
- Modify: `app/NativeComponents/LocationEditor.php`, `resources/views/native/location-editor.blade.php`
- Test: `tests/Feature/LocationEditorTest.php` (or the existing editor test file)

**Interfaces:**
- Consumes: Task 3.

- [ ] **Step 1: Write failing tests:** `editing only the address sends label and address, not the position`; `a new position replaces an edited address`; `a phone or Traccar location has no address field`.
- [ ] **Step 2: Run** `php artisan test --compact --filter=LocationEditor`. Expected: FAIL.
- [ ] **Step 3: Implement** an `outlined-text-input` bound to `draft.address` (ref `field-address`) under the position, for stationary locations with a position. `payload()` sends `address` when moved or changed.
- [ ] **Step 4: Run** all app tests. Expected: PASS. Check the screen on the simulator without saving (it uses the live account).
- [ ] **Step 5: Commit** `Locations: edit a saved place's address`.

### Task 7: Privacy page and whole-suite check

**Files:**
- Modify: `../LandingPage/privacy-policy.html`

- [ ] **Step 1:** Add Geocodio to the list of third parties: receives searched addresses and device or pin positions to return addresses. Keep OpenStreetMap.
- [ ] **Step 2: Run** the full suite with `--parallel --processes=6`. Expected: PASS.
- [ ] **Step 3:** Tell the owner: confirm Geocodio's per-country storage table, set a daily limit in the Geocodio account, enter the key on the Integrations tab after deploy, and build the app.

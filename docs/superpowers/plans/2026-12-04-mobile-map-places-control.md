# Mobile Map Places Control Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Places button on the Map that centres it on a saved place, kept across reloads within one visit.

**Architecture:** `MapPage` adds a list of choices to the page's data; the page draws a Leaflet control and remembers the choice in `localStorage` under a visit id that `MapScreen` makes on each start.

**Tech Stack:** NativePHP Mobile 4.9, Blade, Leaflet 1.9.4, Pest.

**Spec:** `docs/superpowers/specs/2026-12-04-mobile-map-places-control-design.md` (backend repo)

## Global Constraints

- App repo only: `/Users/jimmy/Documents/WxNotify/wxnotify-mobile`. Follow its `.ai/rules` (`support.md`, `native-components.md`).
- Tests: `php artisan test --compact`; Pint `--dirty --format agent`. No new dependency. Do not run `native:run`. Never push.
- This device's position is never sent to WxNotify or logged.
- Labels reach the page only through the existing JSON data and are written with text nodes, never as HTML.
- Exact copy: button `Places`, first entry `My location`.

## Review Focus

- A place label with `</script>`, quotes or HTML: shown literally, page unbroken.
- `localStorage` that throws or holds junk: the map still opens.
- A chosen place deleted before a reload: falls back to My location.
- Many places or a long label on a small phone: the list scrolls and stays on screen, clear of the status bar and tab bar.
- Places layer switched off, then a place chosen: the map moves, no error.

---

### Task 1: Page data and visit id

**Files:**
- Modify: `app/Support/MapPage.php`, `app/NativeComponents/MapScreen.php`
- Test: `tests/Feature/MapPageTest.php`, `tests/Feature/MapScreenTest.php`

**Interfaces:**
- Produces: `MapPage::html(array $snapshot, ?array $device = null, string $visit = ''): string`; page data gains `visit` and `choices: list<{key: string, label: string, lat: float, lng: float}>`.
- `choices`: `{key: 'me', label: 'My location'}` first, at the page's centre, only when there is a device or a snapshot phone; then one per snapshot place (`key` = its id as a string), leaving out a place whose lat and lng equal the snapshot phone's. Empty when no place is left.
- `MapScreen` makes a new visit id in `start()` and passes it to every page it draws.

- [ ] **Step 1: Failing tests:** choices with a phone, with a device, with neither; the phone's own place left out; no places gives `[]`; a hostile label stays inside the JSON; one visit keeps the id across a refresh with new data; starting over and a new screen use a different id.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS; Pint.
- [ ] **Step 5:** Commit `Map: list the places the page can centre on`.

### Task 2: The control

**Files:**
- Modify: `resources/views/map/page.blade.php`
- Test: `tests/Feature/MapPageTest.php`

**Interfaces:**
- Consumes: `data.choices`, `data.visit`.

Behaviour:
- No control when `choices` is empty.
- A top-right Leaflet control added after the layers control: a `Places` button that opens and closes a list; the chosen entry is ticked (and `aria-checked`). Clicking the map closes it. Click and scroll propagation are disabled.
- Choosing a place: `setView` at zoom 9, open that marker's popup if the Places layer is shown, close the list. `me`: the page's opening view.
- The choice is stored as `{visit, key}` in `localStorage` key `wxnotify.map.choice`; on load it is applied only when `visit` matches and the key is still a choice. Every storage call is in `try`.
- The list is at most half the window high and scrolls; labels wrap. The warnings note sits below the new button.

- [ ] **Step 1: Failing test:** the page script contains the control, the storage key and `disableScrollPropagation`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS; run the whole suite; Pint.
- [ ] **Step 5: Browser check.** Write a built page (sample snapshot with many places, a long and a hostile label) to the scratchpad, open it in the Browser pane at a phone size, and verify: open, choose, tick, popup, `me`, reload keeps the choice, a different visit does not, a deleted place falls back, Places layer off, no console errors.
- [ ] **Step 6:** Commit `Map: a Places button to centre on a saved place`.

## After the tasks (owner)

Rebuild onto a phone: check the button's position and that the choice survives a reload in the app's web view.

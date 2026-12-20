# Full-Width Live Map Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The Live map fills the content area, with Warnings and Layers panels, the radar controls and the legend on the map.

**Architecture:** Overlays are siblings of the Leaflet `div[data-map]` inside a `relative` wrapper, so their clicks, drags and scrolls never reach the map. Existing `data-*` hooks stay, so the layer modules keep finding their controls; one new module owns opening and closing.

**Tech Stack:** Blade, Tailwind, Leaflet, plain JS modules (`window.wxLiveMap*`), Filament page, Pest.

**Spec:** docs/superpowers/specs/2026-12-19-full-width-live-map-design.md

## Global Constraints
- Read `.ai/rules/pages-live-weather.md`, `live-weather.md` and `filament.md` before editing. Outside text goes in with `textContent` only; stored choices are merged, never overwritten; `npm run build` after view changes.
- Buttons read `Warnings (n)` and `Layers`. Both panels start closed; opening one closes the other; each closes from its button or Escape and scrolls inside itself.
- Map height fills the window below the page title, never under 480px.
- Phones means below the `lg` breakpoint (1024px).
- No change to data methods, layer behaviour or the mobile app. No new dependencies.
- Commit locally; do not push.

## Review Focus
- Warnings or a layer unavailable while its panel is closed: the button shows it.
- A warning popup or a fly-to target hidden behind the buttons, a panel or the radar bar.
- A short or narrow window (480px map, 320px wide): panels, radar bar, zoom buttons and attribution do not cover each other beyond use.
- Scrolling or dragging inside a panel or the time slider moves the map.
- Leaving the page and returning (SPA navigation): no doubled listeners, Escape still works once.

### Task 1: Full-width map with Warnings and Layers panels

**Files:**
- Modify: `app/Filament/Dashboard/Pages/LiveWeather/Map.php`, `resources/views/filament/dashboard/pages/live-weather/{map,map-warnings}.blade.php`
- Create: `resources/views/filament/dashboard/pages/live-weather/map-panels.blade.php`
- Test: `tests/Feature/LiveWeatherMapPageTest.php`

**Produces:**
- `Map::$maxContentWidth = Width::Full`.
- Markup: `[data-warnings-panel]` (keeps `data-warnings-toggle`, `-count`, `-body`, `-notice`, `-truncated`, `-empty`, `-list`; new `data-warnings-alert`); `[data-layers-panel]` with `button[data-layers-toggle][aria-controls="live-map-layers-body"]`, `data-layers-alert`, `#live-map-layers-body[hidden]` holding the chips fieldset, the SPC section and the My places section.
- `window.wxLiveMapPanels` with `init(context)` / `destroy(state)`, started first in `initLiveWeatherMap`.

- [ ] Write the failing tests:
  - `the map takes the full page width`: `expect((new Map)->getMaxContentWidth())->toBe(Width::Full)`.
  - `the warnings list and the layer choices are two closed panels on the map`: `assertSeeHtmlInOrder(['data-map', 'data-warnings-toggle', 'data-warnings-list', 'data-layers-toggle', 'data-warnings-chips', 'data-spc-section', 'data-places-section', 'data-radar-controls'])`; both toggles have `aria-expanded="false"`; both bodies are `hidden`; `data-warnings-alert` and `data-layers-alert` are present and hidden.
- [ ] Update the two existing order assertions that place SPC inside the warnings panel; keep every other assertion.
- [ ] Run `LiveWeatherMapPageTest`. Expected: the new tests fail.
- [ ] Implement. `map-panels` owns toggling, mutual exclusion and Escape (listener removed in `destroy`). In `map-warnings` remove `setOpen`/toggle label/drawer code, find chips with `context.page`, and below `lg` close the panel before flying to a chosen warning. `data-spc-section` and `data-places-section` become always `open`.
- [ ] Alerts: `data-warnings-alert` (amber "!" with screen-reader text) shows while the warnings notice or truncated line shows; `data-layers-alert` while the layers notice or the outlook status reports unavailable.
- [ ] Height: `calc(100dvh - 12rem)` with `min-height: 480px`; call `invalidateSize()` once after init.
- [ ] Run the test file. Expected: all pass. Run `vendor/bin/pint --dirty --format agent`.
- [ ] Commit `Live map: full width, with Warnings and Layers panels on the map`.

### Task 2: Radar controls and legend on the map

**Files:** Modify `map-radar.blade.php`, `map.blade.php`, `map-panels.blade.php`; test as above.

**Consumes:** the wrapper and `wxLiveMapPanels` from Task 1.

**Produces:** `[data-radar-controls]` as a bottom overlay (above the attribution line) holding, top to bottom: banner, legend, bar. Bar: step, play, step, scrubber, time, then `[data-radar-settings]` (layer, site, speed, frames). `button[data-radar-settings-toggle][aria-expanded="false"]` shows the settings below `lg` only.

- [ ] Write the failing test `the radar bar sits on the map with its settings behind a button on phones`: `assertSeeHtmlInOrder(['data-radar-controls', 'data-radar-banner', 'data-radar-legend', 'data-radar-play', 'data-radar-scrubber', 'data-radar-settings-toggle', 'data-radar-settings', 'data-radar-layer'])`; the settings toggle has `lg:hidden` and `aria-expanded="false"`.
- [ ] Run. Expected: FAIL on `data-radar-settings-toggle`.
- [ ] Implement. Selects get visually hidden labels in place of the headings above them (`sr-only`), so the bar is one row on wide screens. Move `[data-caption]` onto the map. Bar background `bg-white/90` / `dark:bg-gray-900/90`.
- [ ] Run the test file. Expected: all pass (update order assertions only). Pint.
- [ ] Commit `Live map: radar controls and legend on the map`.

### Task 3: Browser check

**Files:** any of the above, for fixes.

- [ ] `npm run build` in the `front-end` container. Serve a throwaway `wxnotify_demo` database with made-up warnings on 127.0.0.1:8899 (never the dev or live database).
- [ ] In the built-in browser at 1440x900, 1920x1080 and 375x812, light and dark: walk every Review Focus line and the spec's Design list. Expected: each holds; screenshot desktop and phone.
- [ ] Fix what fails, with a failing test first where the markup can express it. Full `LiveWeatherMapPageTest`, then the full suite. Expected: 0 failures.
- [ ] Remove the demo database and containers. Retake `docs/screenshots/live-map.jpg` with the same method as before.
- [ ] Commit `Live map: screenshot of the new layout`.

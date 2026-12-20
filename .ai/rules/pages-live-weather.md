---
paths:
  - 'resources/views/filament/dashboard/pages/live-weather/**'
  - resources/views/filament/dashboard/pages/live-weather/products.blade.php
  - resources/views/filament/dashboard/pages/live-weather/map-recenter.blade.php
  - resources/views/filament/dashboard/pages/live-weather/map-places.blade.php
  - resources/views/filament/dashboard/pages/live-weather/map-layers.blade.php
---

# Pages Live Weather

## Live map front end: stacking and Leaflet pane facts
Filament z-index: topbar z-30, sidebar z-30 (lg:z-20), modals z-40; the map's own overlays (radar bar z-10, buttons and panels z-20) sit beside the Leaflet div, which is its own stacking context, so popups draw under them and are panned clear (`wxLiveMapPanels.insets()`). Leaflet panes: tile 200, overlay 400; the custom radar/outlook panes use 350/390/400/410, so warnings sit above outlooks and below popups. JS modules (`wxLiveMapRadar/Warnings/Layers`) start in try/catch, count requests to drop stale answers, use localStorage only in try/catch, write external text with `textContent` only, and tear down with the page. After changing these views run `npm run build` (public/build goes stale).

## Products page Pause/Resume
While `paused`, gapFill()/startPolling() are no-ops, the debounce and retry timers and the poll are cleared, and events only increment `missed` (never a request); resume() makes ONE gapFill(newestId) then setStatus(status). The count sits in an aria-hidden span so the chip announces only Paused/Live. Alpine x-show must wrap `<x-filament::icon>` in a span because the component drops it. Known gap: a fetch already in flight when Pause is clicked can still land.

## Products toolbar: one row
The category chips ([data-category-chips]) and the status chip + Pause button ([data-live-controls], ml-auto) share one flex-wrap row ([data-products-toolbar]) inside the x-data root; keep it inside the Alpine scope.

## Live chip dot pulses only while live
The dot (`data-live-dot`) pulses via `.wx-live-dot-pulse` only when `! paused && status === 'live'`, so a pulse always means live. A reduced-motion rule turns the animation off, and the dot stays aria-hidden.

## Products status chip is teleported into the page title
The status chip is not in the toolbar: it is teleported (x-teleport) from the Alpine root into `[data-page-title-slot]` beside the h1 (Products::getHeader() view), and that slot must keep wire:ignore or Livewire morphs the chip away. Inside the teleported chip use x-bind:hidden, not x-show/x-cloak. The Browser pane never fires requestAnimationFrame, so Alpine's x-show does not update there; do not conclude a bug from the pane alone.

## Live map recenter button
The button (window.wxLiveMapRecenter) returns to state.opening (the page's data-center/data-zoom), takes its name from config.recenter.label (decided server-side in Map::getRecenterConfig(): "Back to my location" for a saved place, "Reset the map view" for the default US view), uses setView animate:false under prefers-reduced-motion, and starts inside startModule's try/catch. Never ask for browser geolocation.

## Live map "My places" layer
window.wxLiveMapPlaces: config.places comes from Map::getPlacesConfig() (only the viewer's own located locations, max 100, name + "address · Type" + lat/lng only). Pins sit in a custom pane at zIndex 420 (above the 350-410 overlays, below markers 600 and popups 700) with bubblingMouseEvents:false; popups use textContent. Default ON; the choice is stored as `places` in `wxnotify.liveMap.layers`.

## Merge, never overwrite, the stored layer choices
Every module that writes `wxnotify.liveMap.layers` must merge over the stored object (Object.assign({}, readStored(), mine)); a plain overwrite erases the other modules' keys (SPC layers and `places`).

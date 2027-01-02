{{--
    The three panels on the Live map, Locations (the viewer's saved places; map-places moves the map to
    one), Warnings (the current short-fuse warnings) and Layers (warning types, SPC layers, My places), opened by the buttons at the map's top right (map-panels), and window.wxLiveMapWarnings, which the page's
    initLiveWeatherMap starts once Leaflet is ready. Events come from the page's liveWarnings()
    (the server checks the kind and the box); nothing is read while the page renders. Event names
    and headlines are outside text: they go in with textContent only.
--}}
@php
    $warningEventNames = $this->getWarningsConfig()['events'];
    $layerSelectClasses = 'block min-h-10 rounded-lg border-gray-300 bg-white py-1.5 text-sm text-gray-950 shadow-sm dark:border-white/10 dark:bg-white/5 dark:text-white';
    $layerToggleClasses = 'h-4 w-4 rounded border-gray-300 dark:border-white/20';
    $outlookDays = $this->getLayersConfig()['outlook_days'];
    $placesConfig = $this->getPlacesConfig();
    // Name order for reading; each keeps its index in config.places, which the map looks it up by.
    $listedPlaces = collect($placesConfig['places'])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
@endphp

{{-- The top right of the map. --}}
<div class="pointer-events-none absolute right-2 top-2 z-20 flex items-start gap-1 sm:gap-2">
<div wire:ignore data-locations-panel class="pointer-events-auto">
    <button
        type="button"
        data-locations-toggle
        aria-expanded="false"
        aria-controls="live-map-locations-body"
        class="flex min-h-11 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2 py-2 text-sm font-semibold sm:px-3 text-gray-950 shadow-md hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-white dark:hover:bg-gray-800"
    >
        <span>Locations</span>
    </button>

    <div id="live-map-locations-body" data-locations-body hidden class="absolute right-0 top-full mt-2 max-h-[min(50vh,24rem)] w-80 max-w-[calc(100vw-6rem)] overflow-y-auto overscroll-contain rounded-xl border border-gray-200 bg-white shadow-lg dark:border-white/10 dark:bg-gray-900 px-4 py-2">
        @if ($listedPlaces->isEmpty())
            <p data-locations-empty class="py-2 text-sm text-gray-500 dark:text-gray-400">No saved locations with a map position yet. <a href="{{ $placesConfig['locations_url'] }}" class="font-medium text-primary-600 underline dark:text-primary-400">My Locations</a></p>
        @else
            <ul data-locations-list class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($listedPlaces as $placeIndex => $listedPlace)
                    <li>
                        <button type="button" data-location-index="{{ $placeIndex }}" class="flex min-h-11 w-full flex-col justify-center py-2 text-left hover:bg-gray-50 dark:hover:bg-white/5">
                            <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $listedPlace['name'] }}</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ $listedPlace['detail'] }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            @if ($placesConfig['truncated'])
                <p data-locations-truncated class="py-2 text-xs text-gray-500 dark:text-gray-400">Showing the first {{ count($placesConfig['places']) }} of {{ $placesConfig['total'] }} saved locations.</p>
            @endif
        @endif
    </div>
</div>

<aside
    wire:ignore
    data-warnings-panel
    aria-label="Current warnings"
    class="pointer-events-auto"
>
    <button
        type="button"
        data-warnings-toggle
        aria-expanded="false"
        aria-controls="live-map-warnings-body"
        class="flex min-h-11 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2 py-2 text-sm font-semibold sm:px-3 text-gray-950 shadow-md hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-white dark:hover:bg-gray-800"
    >
        <span>Warnings <span data-warnings-count class="font-normal text-gray-500 dark:text-gray-400"></span></span>
        <span data-warnings-alert hidden class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-amber-500 text-xs font-bold text-white"><span aria-hidden="true">!</span><span class="sr-only">Some warnings may be missing</span></span>
    </button>

    <div id="live-map-warnings-body" data-warnings-body hidden class="absolute right-0 top-full mt-2 max-h-[min(50vh,24rem)] w-80 max-w-[calc(100vw-6rem)] overflow-y-auto overscroll-contain rounded-xl border border-gray-200 bg-white shadow-lg dark:border-white/10 dark:bg-gray-900 space-y-3 px-4 py-3">
        <p
            data-warnings-notice
            role="status"
            hidden
            class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"
        ></p>

        <p data-warnings-truncated hidden class="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700 dark:bg-white/5 dark:text-gray-300">Zoom in to see all warnings</p>

        <p data-warnings-empty hidden class="text-sm text-gray-500 dark:text-gray-400">No warnings in view.</p>

        <ul data-warnings-list class="divide-y divide-gray-100 dark:divide-white/5"></ul>
    </div>
</aside>

<div wire:ignore data-layers-panel class="pointer-events-auto">
    <button
        type="button"
        data-layers-toggle
        aria-expanded="false"
        aria-controls="live-map-layers-body"
        class="flex min-h-11 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2 py-2 text-sm font-semibold sm:px-3 text-gray-950 shadow-md hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-white dark:hover:bg-gray-800"
    >
        <span>Layers</span>
        <span data-layers-alert hidden class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-amber-500 text-xs font-bold text-white"><span aria-hidden="true">!</span><span class="sr-only">A layer is unavailable</span></span>
    </button>

    <div id="live-map-layers-body" data-layers-body hidden class="absolute right-0 top-full mt-2 max-h-[min(50vh,24rem)] w-80 max-w-[calc(100vw-6rem)] overflow-y-auto overscroll-contain rounded-xl border border-gray-200 bg-white shadow-lg dark:border-white/10 dark:bg-gray-900">
    <details open data-warning-types-section>
        <summary class="flex min-h-11 cursor-pointer items-center px-4 py-3 text-sm font-semibold text-gray-950 dark:text-white">Warning types</summary>
        <div class="px-4 pb-3">
        <fieldset data-warnings-chips class="flex flex-col gap-y-1 text-sm text-gray-700 dark:text-gray-300">
            <legend class="sr-only">Show these warnings</legend>
            @foreach ($warningEventNames as $warningEventName)
                <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5">
                    <input type="checkbox" data-warnings-chip value="{{ $warningEventName }}" checked class="{{ $layerToggleClasses }}">
                    <span>{{ $warningEventName }}</span>
                </label>
            @endforeach
        </fieldset>
        </div>
    </details>
    <details open data-spc-section class="border-t border-gray-200 dark:border-white/10">
        <summary class="flex min-h-11 cursor-pointer items-center px-4 py-3 text-sm font-semibold text-gray-950 dark:text-white">SPC</summary>
        <div>
        <div data-layers-control class="space-y-3 px-4 pb-3">
            <p
                data-layers-notice
                role="status"
                hidden
                class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"
            ></p>

            <fieldset class="flex flex-col gap-y-1 text-sm text-gray-700 dark:text-gray-300">
                <legend class="sr-only">SPC layers</legend>
                <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5">
                    <input type="checkbox" data-layer-toggle="watches" class="{{ $layerToggleClasses }}">
                    <span>Tornado and severe thunderstorm watches</span>
                </label>
                <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5">
                    <input type="checkbox" data-layer-toggle="outlook" class="{{ $layerToggleClasses }}">
                    <span>Convective outlook</span>
                </label>
                <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5">
                    <input type="checkbox" data-layer-toggle="discussions" class="{{ $layerToggleClasses }}">
                    <span>Mesoscale Discussions</span>
                </label>
            </fieldset>

            <div data-outlook-options hidden class="flex flex-wrap items-center gap-3">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <span class="font-medium">Outlook</span>
                    <select data-outlook-day class="{{ $layerSelectClasses }}">
                        @foreach ($outlookDays as $outlookDay)
                            <option value="{{ $outlookDay }}">Day {{ $outlookDay }}</option>
                        @endforeach
                    </select>
                </label>

                <ul data-outlook-legend aria-label="Convective outlook categories" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-700 dark:text-gray-300">
                    @foreach (\App\Support\SpcOutlookColors::legend() as $outlookCategory)
                        <li class="inline-flex items-center gap-1">
                            <span aria-hidden="true" class="inline-block h-3 w-3 rounded-sm border border-black/10" style="background-color: {{ $outlookCategory['color'] }}"></span>
                            <span>{{ $outlookCategory['name'] }}</span>
                        </li>
                    @endforeach
                </ul>

                <span data-outlook-status class="text-xs text-gray-500 dark:text-gray-400"></span>
            </div>
        </div>
        </div>
    </details>
    <details open data-places-section class="border-t border-gray-200 dark:border-white/10">
        <summary class="flex min-h-11 cursor-pointer items-center px-4 py-3 text-sm font-semibold text-gray-950 dark:text-white">My places</summary>
        <div data-places-control class="space-y-2 px-4 pb-3 text-sm text-gray-700 dark:text-gray-300">
            <label class="inline-flex min-h-10 cursor-pointer items-center gap-1.5">
                <input type="checkbox" data-places-toggle @disabled($placesConfig['places'] === []) class="{{ $layerToggleClasses }} disabled:opacity-50">
                <span>My locations</span>
            </label>
            @if ($placesConfig['places'] === [])
                <p data-places-empty>No saved locations with a map position yet. <a href="{{ $placesConfig['locations_url'] }}" class="font-medium text-primary-600 underline dark:text-primary-400">My Locations</a></p>
            @elseif ($placesConfig['truncated'])
                <p data-places-truncated class="text-xs text-gray-500 dark:text-gray-400">Showing the first {{ count($placesConfig['places']) }} of {{ $placesConfig['total'] }} saved locations.</p>
            @endif
        </div>
    </details>
    </div>
</div>
</div>

<script>
    // Defined once per page. Started by window.initLiveWeatherMap with { state, $wire, page };
    // window.destroyLiveWeatherMap calls destroy(state). Outside text goes in with textContent only.
    if (! window.wxLiveMapWarnings) {
        window.wxLiveMapWarnings = (function () {
            const REFRESH_MS = 30 * 1000;
            const MOVE_DEBOUNCE_MS = 400;
            const MAX_WIDTH = 120;
            const MAX_HEIGHT = 60;
            const LIST_MAX_ZOOM = 10;
            const WIDE_QUERY = '(min-width: 1024px)';
            const UNAVAILABLE = 'Warnings are unavailable right now.';
            const FALLBACK_COLOR = '#6b7280';

            // --- Pure helpers (no Leaflet, no page) ---

            function clampNumber(value, low, high, fallback) {
                const number = Number(value);

                return Number.isFinite(number) ? Math.min(high, Math.max(low, number)) : fallback;
            }

            // The box to ask for: finite, within ±90/±180, south below north. A view wider than the
            // world is cut to MAX_WIDTH x MAX_HEIGHT around the view's centre (a box at the world's
            // middle holds no US warnings). A view across the antimeridian keeps the side holding more
            // of it (the west one on a tie) and is cut at ±180. `cut` says the viewer is not seeing
            // every warning in view: a side was dropped here, or the server will shrink the box
            // (wider than 120 or taller than 60 degrees).
            function clampBounds(raw, centre) {
                let west = clampNumber(raw && raw.west, -Infinity, Infinity, -180);
                let east = clampNumber(raw && raw.east, -Infinity, Infinity, 180);
                let clipped = false;

                let cutToCentre = false;

                if (east - west >= 360) {
                    // Around the view's centre (its longitude wrapped to ±180), not the world's middle.
                    const middle = clampNumber(centre && centre.lng, -Infinity, Infinity, 0);
                    const wrapped = ((((middle + 180) % 360) + 360) % 360) - 180;
                    const centreLat = clampNumber(centre && centre.lat, -90, 90, 0);

                    west = Math.max(-180, wrapped - MAX_WIDTH / 2);
                    east = Math.min(180, wrapped + MAX_WIDTH / 2);
                    raw = Object.assign({}, raw, {
                        south: Math.max(clampNumber(raw && raw.south, -90, 90, -90), centreLat - MAX_HEIGHT / 2),
                        north: Math.min(clampNumber(raw && raw.north, -90, 90, 90), centreLat + MAX_HEIGHT / 2),
                    });
                    cutToCentre = true;
                } else {
                    const shift = Math.floor((west + 180) / 360) * 360;
                    west -= shift;
                    east -= shift;

                    if (east > 180) {
                        clipped = true;

                        if (east - 180 > 180 - west) {
                            west = -180;
                            east -= 360;
                        } else {
                            east = 180;
                        }
                    }
                }

                let south = clampNumber(raw && raw.south, -90, 90, -90);
                let north = clampNumber(raw && raw.north, -90, 90, 90);

                if (south > north) { [south, north] = [north, south]; }
                if (west > east) { [west, east] = [east, west]; }

                return {
                    bounds: { south: south, west: west, north: north, east: east },
                    cut: cutToCentre || clipped || east - west > MAX_WIDTH || north - south > MAX_HEIGHT,
                };
            }

            function isEvent(entry) {
                return !! entry && typeof entry === 'object' && Number.isInteger(entry.id)
                    && typeof entry.event === 'string' && !! entry.geometry && typeof entry.geometry === 'object';
            }

            function expiryTime(entry) {
                const time = entry.expires ? Date.parse(entry.expires) : NaN;

                return isNaN(time) ? Infinity : time;
            }

            // Soonest end first, open-ended (or unreadable) last, then by id. Infinity - Infinity is
            // NaN, so two open-ended events fall through to the id.
            function compareByExpiry(a, b) {
                const difference = expiryTime(a) - expiryTime(b);

                return (Number.isNaN(difference) || difference === 0) ? a.id - b.id : difference;
            }

            function sortEntries(entries) {
                return entries.slice().sort(compareByExpiry);
            }

            function removedIds(previousIds, nextEntries) {
                const next = new Set(nextEntries.map((entry) => entry.id));

                return previousIds.filter((id) => ! next.has(id));
            }

            function safeColor(color) {
                return typeof color === 'string' && /^#[0-9a-f]{6}$/i.test(color) ? color : FALLBACK_COLOR;
            }

            // Only an https link to a product page is offered.
            function productUrl(entry) {
                if (typeof entry.view_url !== 'string') { return null; }

                try {
                    return new URL(entry.view_url).protocol === 'https:' ? entry.view_url : null;
                } catch (error) {
                    return null;
                }
            }

            function makeFormatter(timezone) {
                const options = { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZoneName: 'short' };

                try {
                    return new Intl.DateTimeFormat(undefined, timezone ? Object.assign({ timeZone: timezone }, options) : options);
                } catch (error) {
                    return new Intl.DateTimeFormat(undefined, options);
                }
            }

            function expiryLabel(formatter, entry) {
                const time = expiryTime(entry);

                return time === Infinity ? 'Until further notice' : 'Until ' + formatter.format(new Date(time));
            }

            // The popup's content as DOM nodes: event, headline, end and the product link.
            function popupContent(doc, formatter, entry) {
                const root = doc.createElement('div');
                const title = doc.createElement('strong');
                title.textContent = entry.event;
                root.appendChild(title);

                if (typeof entry.headline === 'string' && entry.headline !== '') {
                    const headline = doc.createElement('p');
                    headline.style.margin = '0.25rem 0 0';
                    headline.textContent = entry.headline;
                    root.appendChild(headline);
                }

                const ends = doc.createElement('p');
                ends.style.margin = '0.25rem 0 0';
                ends.textContent = expiryLabel(formatter, entry);
                root.appendChild(ends);

                const url = productUrl(entry);

                if (url) {
                    const link = doc.createElement('a');
                    link.href = url;
                    link.target = '_blank';
                    link.rel = 'noopener noreferrer';
                    link.textContent = 'View product';
                    link.style.display = 'inline-block';
                    link.style.marginTop = '0.25rem';
                    root.appendChild(link);
                }

                return root;
            }

            function prefersReducedMotion() {
                return !! (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
            }

            // --- The warnings on one page ---

            function init(context) {
                const state = context.state;
                const $wire = context.$wire;
                const root = context.page.querySelector('[data-warnings-panel]');

                if (! root || ! state.map) {
                    if (window.console) { console.warn('Live map: the warnings panel is missing, so warnings are off.'); }

                    return;
                }

                const map = state.map;
                const config = (state.config && state.config.warnings) || {};
                const ui = {
                    toggle: root.querySelector('[data-warnings-toggle]'),
                    count: root.querySelector('[data-warnings-count]'),
                    notice: root.querySelector('[data-warnings-notice]'),
                    truncated: root.querySelector('[data-warnings-truncated]'),
                    empty: root.querySelector('[data-warnings-empty]'),
                    list: root.querySelector('[data-warnings-list]'),
                    chips: Array.from(context.page.querySelectorAll('[data-warnings-chip]')),
                };

                const warnings = state.warnings = {
                    kind: typeof config.kind === 'string' ? config.kind : 'short_fuse',
                    formatter: makeFormatter(config.timezone),
                    entries: [],
                    layers: new Map(),
                    hidden: new Set(),
                    popup: null,
                    request: 0,
                    moveTimer: null,
                    pendingFly: null,
                    loaded: false,
                    listeners: [],
                };

                function listen(target, type, handler) {
                    target.addEventListener(type, handler);
                    warnings.listeners.push(() => target.removeEventListener(type, handler));
                }

                function onMap(type, handler) {
                    map.on(type, handler);
                    warnings.listeners.push(() => map.off(type, handler));
                }

                function isShown(entry) {
                    return ! warnings.hidden.has(entry.event);
                }

                // --- The panel ---

                function setNotice(text) {
                    ui.notice.textContent = text;
                    ui.notice.hidden = text === '';
                }

                // --- Popups ---

                function closePopup() {
                    if (warnings.popup) {
                        const popup = warnings.popup.popup;
                        warnings.popup = null;
                        map.closePopup(popup);
                    }
                }

                function openPopup(entry, latlng) {
                    closePopup();

                    const popup = L.popup({ maxWidth: 280 })
                        .setLatLng(latlng)
                        .setContent(popupContent(document, warnings.formatter, entry));

                    warnings.popup = { id: entry.id, popup: popup };
                    popup.openOn(map);
                }

                onMap('popupclose', (event) => {
                    if (warnings.popup && event.popup === warnings.popup.popup) { warnings.popup = null; }
                });

                // --- Polygons ---

                function drawLayer(entry) {
                    const layer = L.geoJSON(entry.geometry, {
                        style: { color: safeColor(entry.color), weight: 2, opacity: 0.9, fillOpacity: 0.15 },
                    });

                    layer.on('click', (event) => openPopup(warnings.layers.get(entry.id).entry, event.latlng));

                    return layer;
                }

                function syncLayers(entries) {
                    const next = new Map();

                    entries.forEach((entry) => {
                        const geometryKey = JSON.stringify(entry.geometry) + '|' + safeColor(entry.color);
                        const existing = warnings.layers.get(entry.id);
                        let layer = existing && existing.geometryKey === geometryKey ? existing.layer : null;

                        if (existing && ! layer) { existing.layer.remove(); }
                        if (! layer) { layer = drawLayer(entry); }

                        next.set(entry.id, { layer: layer, entry: entry, geometryKey: geometryKey });
                    });

                    removedIds(Array.from(warnings.layers.keys()), entries).forEach((id) => {
                        warnings.layers.get(id).layer.remove();

                        if (warnings.popup && warnings.popup.id === id) { closePopup(); }
                    });

                    warnings.layers = next;

                    // An open popup shows the latest headline and end of its warning.
                    if (warnings.popup && next.has(warnings.popup.id)) {
                        warnings.popup.popup.setContent(popupContent(document, warnings.formatter, next.get(warnings.popup.id).entry));
                    }

                    showLayers();
                }

                function showLayers() {
                    warnings.layers.forEach((item) => {
                        const shown = isShown(item.entry);

                        if (shown && ! map.hasLayer(item.layer)) { item.layer.addTo(map); }
                        if (! shown && map.hasLayer(item.layer)) {
                            item.layer.remove();

                            if (warnings.popup && warnings.popup.id === item.entry.id) { closePopup(); }
                        }
                    });
                }

                // --- The list ---

                function cancelPendingFly() {
                    if (warnings.pendingFly) {
                        map.off('moveend', warnings.pendingFly);
                        warnings.pendingFly = null;
                    }
                }

                function flyTo(entry) {
                    const item = warnings.layers.get(entry.id);

                    if (! item) { return; }

                    const bounds = item.layer.getBounds();

                    if (! bounds.isValid()) { return; }

                    const target = bounds.getCenter();
                    // Keep the target clear of the buttons, the radar bar and, on a wide screen, the open list.
                    const wide = !! (window.matchMedia && window.matchMedia(WIDE_QUERY).matches);

                    if (! wide && ui.toggle.getAttribute('aria-expanded') === 'true') { ui.toggle.click(); }

                    const covered = window.wxLiveMapPanels.insets(context.page, map);
                    const options = { maxZoom: LIST_MAX_ZOOM, paddingTopLeft: covered.topLeft, paddingBottomRight: covered.bottomRight };
                    const openWhenThere = () => {
                        if (! state.destroyed && warnings.layers.has(entry.id)) { openPopup(warnings.layers.get(entry.id).entry, target); }
                    };

                    cancelPendingFly();

                    if (prefersReducedMotion()) {
                        map.fitBounds(bounds, Object.assign({ animate: false }, options));
                        openWhenThere();

                        return;
                    }

                    // Only the last row clicked opens its popup when the map arrives.
                    warnings.pendingFly = () => {
                        cancelPendingFly();
                        openWhenThere();
                    };
                    map.on('moveend', warnings.pendingFly);
                    map.flyToBounds(bounds, Object.assign({ duration: 0.75 }, options));
                }

                function listRow(entry) {
                    const row = document.createElement('li');
                    const button = document.createElement('button');
                    const swatch = document.createElement('span');
                    const text = document.createElement('span');
                    const name = document.createElement('span');
                    const ends = document.createElement('span');

                    button.type = 'button';
                    button.className = 'flex min-h-10 w-full items-start gap-2 py-2 text-left text-sm hover:bg-gray-50 dark:hover:bg-white/5';
                    swatch.className = 'mt-1 inline-block h-3 w-3 shrink-0 rounded-sm';
                    swatch.style.backgroundColor = safeColor(entry.color);
                    swatch.setAttribute('aria-hidden', 'true');
                    text.className = 'min-w-0';
                    name.className = 'block font-medium text-gray-950 dark:text-white';
                    name.textContent = entry.event;
                    ends.className = 'block text-xs text-gray-500 dark:text-gray-400';
                    ends.textContent = expiryLabel(warnings.formatter, entry);

                    text.appendChild(name);
                    text.appendChild(ends);
                    button.appendChild(swatch);
                    button.appendChild(text);
                    button.addEventListener('click', () => flyTo(entry));
                    row.appendChild(button);

                    return row;
                }

                function renderList() {
                    const shown = warnings.entries.filter(isShown);

                    ui.list.replaceChildren(...shown.map(listRow));
                    ui.count.textContent = warnings.loaded ? '(' + shown.length + ')' : '';
                    ui.empty.hidden = ! warnings.loaded || shown.length > 0 || ! ui.notice.hidden;
                }

                // --- Asking the server ---

                async function refresh() {
                    const request = ++warnings.request;
                    const view = map.getBounds();
                    const box = clampBounds({
                        south: view.getSouth(), west: view.getWest(), north: view.getNorth(), east: view.getEast(),
                    }, map.getCenter().wrap());
                    let result = null;

                    try {
                        result = await $wire.liveWarnings(box.bounds, warnings.kind);
                    } catch (error) {
                        result = null;
                    }

                    if (state.destroyed || request !== warnings.request || ! state.map) { return; }

                    if (! result || result.status !== 'ok' || ! Array.isArray(result.events)) {
                        // Keep what is drawn; say it may be out of date rather than "no warnings".
                        setNotice(UNAVAILABLE);
                        renderList();

                        return;
                    }

                    try {
                        warnings.entries = sortEntries(result.events.filter(isEvent));
                        syncLayers(warnings.entries);
                        warnings.loaded = true;
                        setNotice('');
                        ui.truncated.hidden = ! (result.truncated === true || box.cut);
                        renderList();
                    } catch (error) {
                        if (window.console) { console.error(error); }
                        setNotice(UNAVAILABLE);
                        renderList();
                    }
                }

                // --- Wiring ---

                ui.chips.forEach((chip) => {
                    listen(chip, 'change', () => {
                        if (chip.checked) { warnings.hidden.delete(chip.value); } else { warnings.hidden.add(chip.value); }

                        showLayers();
                        renderList();
                    });
                });

                onMap('moveend', () => {
                    clearTimeout(warnings.moveTimer);
                    warnings.moveTimer = setTimeout(refresh, MOVE_DEBOUNCE_MS);
                });

                listen(document, 'visibilitychange', () => {
                    if (! document.hidden) { refresh(); }
                });

                warnings.teardown = () => {
                    clearTimeout(warnings.moveTimer);
                    warnings.request++;
                    cancelPendingFly();
                    closePopup();
                    warnings.listeners.forEach((remove) => remove());
                    warnings.listeners = [];
                    warnings.layers.forEach((item) => item.layer.remove());
                    warnings.layers = new Map();
                };

                state.timers.push(setInterval(() => {
                    if (! document.hidden) { refresh(); }
                }, REFRESH_MS));
                refresh();
            }

            function destroy(state) {
                if (state.warnings && state.warnings.teardown) { state.warnings.teardown(); }

                state.warnings = null;
            }

            return {
                init: init,
                destroy: destroy,
                // Pure helpers, exposed for checks outside the page.
                helpers: {
                    clampBounds: clampBounds, sortEntries: sortEntries, removedIds: removedIds, productUrl: productUrl,
                    popupContent: popupContent, expiryLabel: expiryLabel, makeFormatter: makeFormatter, safeColor: safeColor, isEvent: isEvent,
                },
            };
        })();
    }
</script>

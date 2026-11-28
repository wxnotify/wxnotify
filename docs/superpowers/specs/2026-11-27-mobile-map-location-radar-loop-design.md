# Mobile Map: open at this device's location, and play the radar

## Why

The Map tab opens at the phone's position only when location sharing is on, and otherwise at the first saved place by name, zoomed out. A subscriber wants to see the weather where they are, and how it has been moving.

## Decisions (agreed in conversation, 2026-11-27)

- The map opens on **this device's own location**, whether or not location sharing is on.
- Location approach **A**: open at the last location saved on the phone, check again, and move only if the device has moved meaningfully.
- Animation approach **A**: the loop runs inside the map page, which gets radar times straight from NOAA.
- A **simple loop**: Play/Pause and the time of the image shown. No slider, step or speed controls.
- App only. No backend change.

## Goals

- The map opens zoomed to the local area around the device.
- Play shows how the radar moved over about the last hour, with each image's time.

## Non-goals

A forecast radar, animating warnings, following the device while the map is open, a recenter button, remembering pan, zoom or layers, other radar layers, and any backend change.

## Anti-goals (a failure even if it technically works)

- **Old radar looks like current radar.** Anything but the live layer is visibly labelled with its time.
- **Missing radar looks like clear weather.** An image that did not load completely is never shown as a frame.
- **An empty map looks like "no warnings"** where the app has not asked for any (see Warnings away from saved places).
- The device's location is sent to WxNotify by this feature.
- The map fails to open because location is denied, slow or unavailable.

## Constraints

- `wxnotify-mobile`: `MapScreen`, `MapPage`, `resources/views/map/page.blade.php`. The page is shown in a web view; PHP cannot send commands to a loaded page, so moving the map means loading a new page, which resets pan, zoom, layers and popups.
- The page holds no token and has a strict Content Security Policy. The one new permission is a request (`connect-src`) to the radar's own host.
- NOAA's capabilities document for the radar layer (checked 2026-11-27): about 8 KB (2 KB compressed), `Access-Control-Allow-Origin: *`, 60 times covering about two hours, about two minutes apart.
- The location check uses the geolocation plugin the location editor already uses, which shows the system permission prompt when nothing has been decided.
- Follow the mobile repo's `.ai/rules`.

## Approaches considered

- **Location A (chosen):** opens quickly; a later move reloads the page. **B, wait for a fix on every visit:** no jump, slower every time.
- **Loop A (chosen):** the page fetches times and can refresh them itself. **B, times through WxNotify:** keeps the policy unchanged but needs a backend change and a page reload to refresh. Controls drawn by the app were ruled out: it cannot command the page.

## Design

### Location

- Each time the Map screen opens, it asks for one position (coarse accuracy is enough).
- With a position saved from an earlier check, the map opens there at once. If the new position is **more than about 2 miles** away, the map reloads there; otherwise nothing changes.
- **Permission first (added 2026-11-27, agreed).** The screen first checks the permission. If it is granted, it asks for the position. If the system can still ask, it shows the system prompt and waits for the answer before any 5-second wait begins. If it is permanently refused, nothing is asked. Android reports "never asked" and "refused" the same way at the check, so after a refusal given from the Map, the Map does not ask again (until the permission is found granted); this is remembered on the phone and erased at sign-out.
- With no saved position, once permission is granted the screen waits up to about 5 seconds for a position, then opens as it does today. A position that arrives later is saved and used next time, without moving the map. As a safety net, if no permission answer arrives within about 60 seconds, the map opens as it does today.
- Zoom: about **60 miles across** on a phone (Leaflet zoom 9 or the builder's equivalent).
- The device's position is drawn as the **You** marker. It replaces the server's shared-phone marker, so there is never more than one. A loaded page cannot be told that a position has been confirmed, so freshness goes by age (changed while planning, 2026-11-27): a saved position at most 15 minutes old is drawn normally; an older one is drawn faded with "Last known position", and the next successful check reloads the map even within 2 miles.
- Permission denied, location off, an error or no answer: today's behaviour (shared phone, else first place, else the whole country). No repeated prompting and no blocking message.
- The position is kept only on the phone and is erased at sign-out. It is not sent to WxNotify. (As today, loading map tiles tells USGS and NOAA which area is on screen.) If permission is later refused, the saved position is erased and not used.

### Warnings away from saved places

The server sends warnings within 150 miles of the subscriber's saved places and shared phone. The device may be elsewhere. When the device's position is **more than about 120 miles** from all of those, the map shows a visible note: **"Warnings here aren't shown. The map shows warnings only near your saved places."** Radar is unaffected. (Sending the position to fetch local warnings would break the privacy decision above and needs a backend change; it is not part of this work.)

### Radar loop

- A control on the map, above the attribution and clear of the iOS tab bar: **Play** with the radar time. Nothing animates until Play is tapped.
- Play fetches the current times, picks images about **10 minutes apart over the last hour** (7 images including the newest), loads them showing "Loading", then loops: about half a second per image and a longer pause on the newest.
- Each image is labelled with its local clock time. Warnings and places stay as they are now; the control says **"Warnings are current"** while playing.
- Pause returns to the live radar layer.
- An image with any tile that failed is left out. With fewer than 3 usable images, or if the times cannot be fetched or the newest is more than 30 minutes old, the control says **"Radar loop unavailable"** and the live layer stays.
- Turning the Radar layer off stops the loop and hides the control. Leaving the Map tab or putting the app in the background stops it. Moving or zooming the map while playing must never show a partly loaded frame (pausing is acceptable).
- The radar covers the contiguous United States only, as today.

## Testing

Pest: the location paths (saved and moved, saved and not moved, none and a fix, none and a timeout, denied, error), the saved position erased at sign-out and on denial, no request to WxNotify carries it, the page data (centre, zoom, one You marker, faded state, the note on both sides of the threshold), and the policy allowing exactly the radar host. The loop's frame choice and failure rules are JavaScript: keep them in small functions that can be exercised in a browser against the built page. On the iOS simulator and Android emulator with a set location: both open paths, permission denied, the note, Play and Pause, layer off, offline, and the data used by one loop, which is reported before release.

## Left to the builder

How the wait and its timeout work in NativePHP, how the position reaches the page, the control's exact look, how frames are loaded and swapped, and the exact distance and timing values within "about".

## Calls made without being asked (open to change)

- Zoom about 60 miles across; reload only beyond about 2 miles.
- 7 images over an hour, no autoplay.
- The warnings note and its 120-mile threshold.
- A reload after the location check may undo panning done in the first moments.
- No backend change.

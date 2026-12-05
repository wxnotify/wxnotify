# Mobile Map: choose a place to centre on

## Intent
The Map opens on the person's location. Let them centre it on any of their saved places instead.

## Approaches
- **Chosen:** a Places button inside the map page: moves instantly, keeps layers, radar and zoom controls.
- Native pills or a bottom sheet: the app cannot command a loaded page, so each choice would reload the map. Rejected.

## Behaviour
- A button under the layers button opens a list: `My location`, then each place by label, with the current one ticked.
- Choosing a place centres it at the zoom used for the person's location, opens its name popup and closes the list.
  `My location` returns to where the map opens today.
- The list is hidden when there are no places to choose.
- This phone's own saved location is not listed twice: it is `My location` (my call: matched by position, as the
  server sends the phone without an id).
- With no device or phone position, there is no `My location` entry.
- A long list scrolls within the screen; long labels wrap.
- Tapping or scrolling in the list never moves the map underneath.

## Reloads
- When the app rebuilds the page during one visit (the person moved, a refresh with new data), the map stays on the
  chosen place. If that place is gone, it falls back to My location.
- A new visit to the Map, or starting over after five minutes or more away, opens on My location.
- My call: the page remembers the choice itself (`localStorage`, tagged with a per-visit id the app puts in the
  page). If storage is unavailable, a reload returns to My location.

## Scope
App only; no server change or release. This phone's position still never leaves the phone.

## Non-goals
Remembering the choice between visits, a haptic tick, searching places, adding places from the map.

## Testing and delivery
PHP tests for the page's data, the visit id across reloads and start-over. The list's behaviour is checked by
opening the built page in a browser, and then on a phone (`localStorage` in the app's web view is unverified).

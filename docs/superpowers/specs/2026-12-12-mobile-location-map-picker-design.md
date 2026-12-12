# Mobile app: choose a location on a map

## Intent

When a subscriber adds or edits a stationary location in the app, they can set its position on a map or
by searching for an address, much like the web dashboard's picker. The app already searches addresses
and reads the phone's position, but shows no map: a result cannot be checked or adjusted, and a spot
without a good address (a field, a cabin) cannot be chosen.

## Goals

- A full-screen picker with address search, a map with one pin, and the phone's current position.
- The pin moves by tapping the map or dragging it.
- An edited location opens on its saved pin.

## Non-goals

- Mobile (tracked) locations: their position follows a device and is not chosen.
- A native (Apple or Google) map, suggestions while typing, warnings or radar on the picker, drawing
  areas, offline maps.
- Server changes. The web dashboard is unchanged.

## Anti-goals

- An address lookup on every drag or tap (the server allows one geocoder request per second for all users).
- Saving a location without the subscriber pressing Save on the form.

## Approaches

| Approach | Trade-off |
| --- | --- |
| **A. Full-screen picker screen (chosen)** | Whole screen for the map, no gesture conflict; one more screen to open. |
| B. Small map inside the form | One screen, but dragging the map competes with scrolling, and there is little room. |
| C. Native map plugin | Smoothest, but a new dependency, probably a Google Maps key, and unlike the Map tab. |

## Design

### The form (`LocationEditor`, stationary only)

- "Where is it?" shows the chosen address and coordinates (or nothing yet) and a **Choose on map** button.
- "Use my current position", the address search and its results move to the picker.
- Timezone, Save, Delete, validation and the rules for what is sent are unchanged. The position error
  reads "Choose a position on the map."

### The picker (new screen)

Top to bottom: a back button and the title "Choose location"; a search box with **Search** (up to five
results, as today); the map; **Use my current position**; **Use this spot**.

- Opening: with a position already in the form, centred on it with the pin there. Otherwise a wide US
  view with no pin, and "Use this spot" does nothing until there is one (a hint says to tap the map,
  search, or use your position).
- A search result, or a current-position fix, moves the pin there and zooms in. The subscriber can then
  adjust it. Messages for a refused location permission (with **Open settings**), a failed fix, a busy
  or failed search and being offline are the ones the form shows today.
- **Use this spot** returns the pin to the form. If the pin has not moved, the
  address it came with is kept (the search result's label, or the form's existing address); otherwise
  one reverse lookup. If the lookup fails the position is still
  returned, without an address.
- A search result also fills an empty name with its first part, as today.
- Back leaves the form as it was.

### The map

A web view, like the Map tab's: Leaflet inlined, the base maps and attribution from `GET /api/v1/map`,
no token in the page, and a content security policy that allows only the tile hosts. The page reports
the pin's position to the app each time it changes (not to the server). If the base maps cannot be
loaded, the screen says the map needs a connection and offers Try again; current position still works.

## Prove first

On the iOS simulator, before the rest is built: a web view page can send a tapped point back to PHP, and
the screen uses it when "Use this spot" is pressed. If it cannot, stop and come back to the approach.

## Testing

Component tests for the form and the picker (search, current position, pin report, address choice,
back without change, offline), a test of the map page's contents, and `php artisan native:validate`.
Panning, tapping and dragging the map are checked on the simulator and a device.

## Left to the builder

How the pin reaches PHP and how the picker hands its result to the form, the route names, the zoom
levels, the starting view and the exact hint wording. Android is not checked on a device.

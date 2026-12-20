# Full-width Live map with controls on the map

## Intent
The map on the dashboard's Live map page gets the whole content area (right of the left menu). Warnings, layers, radar controls and the reflectivity legend move onto the map.

## Non-goals
- No change to what the layers show, how data is fetched, the server side of the page, or the mobile app's map.

## Approaches
- **Two buttons, Warnings and Layers. Chosen.** The warning count is visible without opening anything.
- **One Layers button holding everything.** Tidier, but hides whether anything is active.

## Design
- **Map:** full width, and tall enough to fill the window below the page title (never under 480px).
- **Warnings (n)** button, top right: opens a panel with the "Zoom in" and unavailable notices and the list of current warnings.
- **Layers** button, beside it: opens a panel with the warning-type checkboxes, the SPC layers (with outlook day and category legend) and My places.
- Both panels start closed. Opening one closes the other. Each closes from its button or with Escape, and scrolls inside itself when long.
- **Radar bar:** a slim, slightly see-through bar along the bottom of the map with play/step, the time slider and time, then radar, site, speed and frames.
- **Legend:** just above the radar bar. The radar "unavailable" banner and the frame caption also sit on the map.
- **Phones (below the lg breakpoint):** the same two buttons; panels take most of the map's width; the radar bar shows play/step, slider and time, with the other settings behind a settings button. The bottom drawer goes away.
- A closed panel never hides a problem: the Warnings button is marked when warnings are unavailable or not all shown, and the Layers button when a layer is unavailable.
- The map's own zoom, recenter and attribution stay readable and uncovered.
- Using a control never pans or zooms the map underneath. Light and dark themes both work.

## Checks
Existing map page tests keep passing (their markup expectations updated where the layout moved), plus tests for the two buttons and panels. Browser check at desktop and phone widths.

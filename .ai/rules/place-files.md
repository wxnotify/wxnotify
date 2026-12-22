---
paths:
  - 'app/Actions/PlaceFiles/**'
  - 'app/Http/Controllers/PlaceFileController.php'
  - 'app/Filament/Dashboard/Pages/PlaceFiles.php'
---

# Radar place files

## Every piece of outside text goes through PlacefileWriter::clean()
A placefile is line-based and `;` starts a comment, `End:` closes a block, a double quote ends a field. A location label, an MD's "areas affected" text or a watch name can carry any of them, so `PlacefileWriter::clean()` (whitespace and newlines collapsed, `"`, `\` and `;` removed, 120 characters) is applied to every title, comment, label and hover text the writer emits. A new directive must go through the writer, never a string concatenated in a renderer. Polygon colour is per vertex (`lat, lon, r, g, b, a`), `Color:` is `r g b` only (it colours `Line:`), a contour closes by repeating its first point and a hole is a second contour (odd winding), so GeoJSON rings map straight across; a `GeometryCollection` (what watches arrive as) is walked.

## Outlooks are SPC's own GeoJSON, not the database
`RenderSpcOutlookPlacefile` formats `FetchSpcOutlooks` (keys `day_1`..`day_8`, cached two minutes only when complete). A day it could not get is a `; Day N unavailable` comment, and when nothing came back the file says `Outlook data is unavailable right now`: never a 5xx and never an empty file that reads as "no outlook". Days 1-3 draw only the categorical layer (`cat`), Days 4-8 the `prob` layer. Mesoscale Discussions come from `GetActiveMesoscaleDiscussions`, watches from `GetLiveWarnings` with `LiveWarningKinds::WATCHES`.

## Private links are hashed capability tokens, shown once
`ManagePlaceFileLinks` stores only the SHA-256 of a 40-character random token in `users.place_file_places_token_hash` / `place_file_live_token_hash` (hidden on the model, not fillable). The plain link exists only in the return of `issue()` and in the dashboard page's locked property right after it; later the page can only regenerate or revoke. The two kinds never share a token. `PlaceFileController::privateFile` answers an unknown, old, revoked, wrong-kind or turned-off token with the same empty 404 (`Cache-Control: private, no-store`), counts bad tokens per address (`place-files-bad:`, 20 per 10 minutes, then 429 for a further bad token only: the token is looked up first, so a valid link is never locked out by stale pollers of an old one) and never logs a token. Issuing and revoking a link write an activity entry (`place-file-link-issued` / `-revoked`, properties `file` only). The `/place-files` routes run without the session, cookie and CSRF middleware (`PreventRequestForgery` in Laravel 13). The access-log path still holds the token: regenerating kills it.

## Live position shows only fresh, linked positions
`RenderLivePlacefile` draws the subscriber's own mobile locations with `mobile_position_fixed_at` within `wxnotify.place_files.live_max_age_minutes` (180), skipping an unlinked phone and a Traccar device missing from the server. `RenderPlacesPlacefile` draws only stationary locations. Public files are cached 60 seconds in the application cache and sent `public, max-age=60, s-maxage=120`; private files are never cached.

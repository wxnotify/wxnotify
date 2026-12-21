# Radar Place Files: design

## Intent

Storm chasers and severe-weather enthusiasts run radar software (GR2Analyst, GRLevel3, Supercell-Wx) that polls a
placefile URL and draws it on the radar screen. WxNotify will serve placefiles so the SPC outlooks, Mesoscale
Discussions and watches, and the subscriber's own places and live position, appear on the screen a chaser already
watches. The Nextgen plan lists this as "Radar Place Files"; nothing of it is built yet.

## Goals

- Six public, unauthenticated placefiles, identical for everyone: SPC outlook Day 1, Day 2, Day 3, Days 4-8, SPC
  Mesoscale Discussions, SPC watches.
- Two private placefiles per subscriber, each behind its own unguessable link: **Places** (saved places) and **Live
  position** (phone and Traccar devices). Live position is off until the subscriber turns it on.
- A dashboard Place Files page to copy the links, turn Live position on or off and regenerate either private link.
- A public page listing the six public URLs.
- Open to every plan, and identical on self-hosted instances.

## Non-goals

- NWS warning polygons: the radar programs already show them natively.
- The mobile app. A new subscriber-facing docs site.
- SPC hazard-probability layers (tornado, hail, wind) for Days 1-3. Only the categorical outlook is drawn (my call, to
  keep the first version small; Days 4-8 draw their probability areas because that is all that exists for them).

## Anti-goals

- A leaked Places or Live link must never reveal more than its own file, and must be killable by regenerating it.
- A stale position must never be drawn as if it were current.
- A failing upstream (SPC site down) must never produce an error page or a file that says "no storms".

## What the repo already has (differs from the plan's assumption)

The plan says the outlook geometry is already ingested into PostGIS. It is not: `FetchSpcOutlooks` fetches SPC's own
GeoJSON for Days 1-8 at request time and caches a complete result for 2 minutes (the Live map and the outlook report
use it). So the outlook placefiles format that fetched data; they do not read the database. Mesoscale Discussions come
from ingested products (`GetActiveMesoscaleDiscussions`, polygons already drawable). SPC watches are `active_wwas`
rows with county/zone extents in `active_wwa_areas` (`GetLiveWarnings` already resolves them to geometry; the WFO row
is authoritative, the KWNS row a fallback). Saved places and phone/Traccar positions are `locations` rows
(`lat`, `lng`, `mobile_position_fixed_at`, `app_token_id`, `traccar_device_id`). Outlook colours exist in
`SpcOutlookColors`.

## Approaches

1. **Render each file when requested (chosen by the owner).** A controller formats on the spot. The six public files
   are cached briefly and marked cacheable for Cloudflare; the two private files are never cached. No storage or jobs;
   every server renders the same answer from the shared database.
2. **Pre-build static files** on a schedule or on ingest. Cheaper per request, but adds jobs, stale-file risk and shared
   storage across four servers, and the private files still have to be built per subscriber.

## Decisions

- **URLs.** Public: `/place-files/{name}.txt` with names `spc-day1`, `spc-day2`, `spc-day3`, `spc-day48`, `spc-md`,
  `spc-watches`, on the main app domain (my call; the plan floats a subdomain, which stays possible later because the
  routes take no domain assumptions). Private: `/place-files/me/{token}/places.txt` and
  `/place-files/me/{token}/live.txt`, one token each.
- **Tokens.** Two independent random tokens per user (at least 160 bits), stored only as a SHA-256 hash, looked up by
  hash. A link is shown once, when created or regenerated, with a copy button; afterwards the page shows only
  "Regenerate". The cost: a chaser who loses the link must regenerate and re-enter it in their radar program. An
  unknown token and a turned-off Live link both answer 404, the same body.
- **Live position content.** The subscriber's own phone (linked app location) and Traccar locations whose latest fix
  is no older than `wxnotify.place_files.live_max_age_minutes` (config, default 180). Each is a marker with the
  location label and the fix time in the hover text. A location with no fix, an unlinked phone, or an older fix is
  left out. The file is valid (and empty) when nothing qualifies.
- **Places content.** The subscriber's stationary locations (label, marker, hover with the address when set). Mobile
  locations are not in this file.
- **Refresh.** `RefreshSeconds` per file: outlooks 300, Mesoscale Discussions and watches 120, Places 600, Live 60.
- **Caching.** Public: `Cache-Control: public, max-age=60, s-maxage=120`, plus a 60-second application cache of the
  rendered text. Private: `Cache-Control: private, no-store`, `X-Robots-Tag: noindex`, `Referrer-Policy: no-referrer`.
- **Failure behaviour.** The SPC fetch failing (not cached by `FetchSpcOutlooks`) serves a valid placefile with a title
  and a comment saying the data is unavailable, never an HTTP error and never an empty "all clear". A last good copy
  is not kept (my call: the files refresh every few minutes anyway).
- **Abuse limits.** Public files behind a throttle by IP (Cloudflare absorbs the normal polling); private files
  throttled by token and IP, with bad-token attempts counted against the IP.
- **Access.** Every plan. No setting or feature flag.
- **Format.** GRLevelX placefile syntax (`Title:`, `RefreshSeconds:`, `Color:`, `Line:`/`Polygon:` … `End:`, `Text:`,
  `Icon:`/`Object:`). The builder verifies each directive against the GRLevelX placefile specification before use and
  keeps to what GR2Analyst, GRLevel3 and Supercell-Wx all accept.
- **Where.** A pure formatter class per file kind under `app/Actions/PlaceFiles/`, one controller, a Filament
  dashboard page (Place Files), and one public Blade page at `/place-files` (no login) listing the six URLs.

## Left to the builder

Exact placefile directives and colour/alpha values; polygon winding and the hole handling for outlook rings; how to
turn a county-based watch into a drawable outline without drawing every county border (a dissolved outline per watch
if the existing geometry allows, else per-area polygons); icon choices; page layout and copy; test fixtures.

## Accepted limits

- Web server access logs record a private link's token (it is in the path). Regenerating kills it.
- A subscriber who loses a private link regenerates it.
- Outlook files depend on SPC's website being reachable from our servers, like the Live map.
- Live position is as fresh as the phone's reporting interval (five minutes by default), not real time.

## Deploy

One release, no migration needed beyond the two token-hash columns on `users` (nullable, additive). Servers can update
in any order; the route simply does not exist on a server that has not updated yet.

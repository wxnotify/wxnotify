# Geocodio address lookup

## Intent

Nominatim (OpenStreetMap data) misses real street addresses, so a saved place can show the wrong street and a full
address search can return nothing. Use Geocodio, which finds them.

## Goals

- Address search and pin-to-address use Geocodio in the web app and the mobile app.
- A subscriber can correct the address text of a saved (stationary) location, for example to add a unit number.

## Not goals

- Search-as-you-type. Search runs when the Search button is pressed.
- Re-checking addresses already saved.
- Changing alert matching: it uses the coordinates only.

## Approaches

| Approach | Trade-off |
| --- | --- |
| **Geocodio, Nominatim as fallback (chosen)** | Finds the missing addresses; results may be stored; no map restriction. No business or place names, so Nominatim stays for those. |
| US Census geocoder plus editable address | Free, but typed full addresses only and no pin-to-address. |
| Mapbox | Search-as-you-type, but stored lookups are paid and its terms may require a Mapbox map. |
| Google | Its terms bar use with a non-Google map. |

## Design

**Provider choice (server only).** With a Geocodio key set, search and reverse lookups ask Geocodio first. Nominatim is
used when there is no key (self-hosted installs), and when Geocodio fails or has nothing usable (place names, other
countries). A result that only matched a city, county or state counts as nothing usable.

**Settings.** The key is added on the admin Integrations tab, stored as other secrets there are, and never logged,
audited or sent to a browser or the app.

**Rules kept.** Queries, coordinates and responses are never logged; answers stay cached as today; failures never block
saving a position.

**Phone positions.** The queued address lookup for phones and Traccar devices uses the same choice.

**Web picker.** Search and pin-to-address go through the server; the browser stops calling Nominatim.

**Editable address.** On a stationary location, web and app let the subscriber edit the address text. It is kept until
the pin moves, which looks it up again. Addresses that follow a moving device stay read-only.

**Privacy page.** It must name Geocodio as receiving searched addresses and device positions.

**Cost.** Pay-as-you-go includes 2,500 free lookups a day. A daily limit can be set in the Geocodio account.

## Left to the builder

- How the web map picker is wired to the server (its built-in search can be turned off).
- Request timeouts and the outgoing rate limit (Geocodio allows 1,000 a minute).

## Confirm before release

- The per-country storage table in Geocodio's terms (it did not render when read).

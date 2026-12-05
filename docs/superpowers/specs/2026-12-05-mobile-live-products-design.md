# Live products on the app's Products tab

## Intent

The app's Products tab gets a live listing like the web Product Feed. A few seconds' delay is fine. Search stays.

## Goals / non-goals

- Goals: a Live view and a Search view on the tab, Live first; Live shows the same products as the web page.
- Non-goals: websockets, push for new products, paging back through older products, saving the feed for offline use, changing what search does.

## Approaches

- **A. Two views, `Live | Search` (chosen).** Each keeps its own controls. Search is one tap further.
- **B. Feed under the search box.** One screen, but recent searches lose their place and two sets of filters collide.
- **C. Separate screen behind a button.** Least work, easy to miss.

Updates: the app asks again every 10 seconds. A web view of the web page was not considered further, because the page needs a dashboard sign-in the app does not have.

## Server

- `GET /api/v1/products/live`, in the same `ability:app` group and throttle as product search.
- Parameter `categories[]`: `LiveProductCategory` values; absent means all; an unknown value is 422. The app does not call it with none selected.
- Answers the newest 50, newest first. Each: `id`, `name`, `office`, `headline`, `issued_at`, `category`, `category_label`, `view_url`. `meta.categories` lists every `{value, label}`.
- Same selection as the web page: no test products, replays or untitled products; never the bulletin text. The query and row fields move out of the Filament page into one shared place so the two cannot drift. The web page behaves as before.

## App

- A `Live | Search` switch at the top of the Products tab. Live is selected each time the screen is opened. Switching keeps the Search text, filters and results.
- Search: exactly today's content. Its filter lists and recent searches still work.
- Live:
  - Category chips (multi-select, all on at first) in a sideways scroller, and a Pause/Resume button. A change of chips reloads at once. With none on: "No product types selected."
  - A status line: "Live", "Paused", or "Offline" / an error, with the list already shown left in place.
  - Rows: name; time, office and category; headline when there is one. Tapping opens the product screen, as search results do. A row without a public page is not tappable.
  - Refreshes on opening, every 10 seconds, on returning from a product and on return to the app. Each refresh replaces the list.
  - No requests while paused, while Search is shown, or while another screen is on top.
  - Pausing is how the list is held still while reading. There is no "N new" button.
  - Empty: "No products to show yet."
- A rejected token signs out, as elsewhere. Chips and pause are not remembered between visits. Nothing is cached.

## Constraints

- A server release is needed. An app on an older server shows the error state in Live; Search is unaffected.
- Follow each repository's `.ai/rules`.

## Left to the builder

Control styling (match the Inbox chips), names, and how the 10 second timer is gated.

## Checks on a phone

The list updates by itself, scroll position stays tolerable when rows arrive, Pause holds it, and the timer does not run in the background.

# Mobile Inbox: filter chips and search

## Intent
The Inbox is only a list. Break it up and make old alerts findable.

## Approaches
- Filter and search on the phone: no server change, but covers only the pages already loaded. Rejected.
- **Chosen:** the server filters and searches; the app asks.

## Screen
A row of chips with a search icon fixed at its right end (my call: the Inbox has no top bar to hold it).
Tapping the icon opens a search field above the chips; closing it clears the search and restores the list.
The unread count and "Mark all as read" row stays below the chips.

## Chips
- `All`, `Unread`, then one per alert category the subscriber has in their feed, using the category labels.
- One selected at a time; `All` by default. The row scrolls sideways.
- Tapping a different chip gives the same light tick as the Home pills.

## Search
- Matches the alert's title (the stored subject), case-insensitive; `%` and `_` are ordinary characters.
  Product text is not searched. An alert with no stored subject is not found by search.
- Combines with the selected chip. Runs shortly after typing stops; blank means no search.

## Server: `GET /api/v1/alerts`
- New optional parameters: `category` (an alert category), `unread` (boolean), `search` (max 100 characters).
- They select whole alerts (groups): ids, times, order, cursors and grouping are exactly as without them.
- `meta.categories`: the categories present in the subscriber's feed, unaffected by the filters.
- `meta.unread_count` stays the total. Omitted parameters behave exactly as today.

## App behaviour
- Filtered or searched results are never saved as the cached feed and never change the icon badge's meaning.
- Paging and pull to refresh keep the current filter. Late answers to an earlier filter or search are ignored.
- No matches: "No alerts match." Not the "No alerts yet" text.
- "Mark all as read" still marks everything.
- The chip and search stay while opening an alert and coming back.
- Offline: choosing a filter or search says it needs a connection and shows the saved list.
- Older server (no `meta.categories`): no chips and no search icon.
- A push tap or sign-out behaves as today.

## Non-goals
Searching product text, multiple chips at once, saved or recent searches, date filters.

## Testing and delivery
Backend feature tests for each parameter, grouping and paging stability, and subscriber isolation; check the
query on a large feed. App tests for the behaviour above. Server first: needs a release before the app shows
the controls.

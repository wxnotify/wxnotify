# Search on the web Product Feed

## Intent
Subscribers can find older products from the web, as they can in the mobile app.

## Goals
- The same search as the app: product name or ID, with product type, issuing office and period filters.
- Results take the live feed's place only while searching.
- Recent searches, with a way to clear them.

## Not included
- Searching headlines or product text.
- Shareable or bookmarkable search links.
- Recent searches that follow the subscriber between computers.
- Any change to the mobile app or the API.

## Approaches
1. **A separate search component on the Product Feed page (chosen).** The live feed's updating and Pause code stays almost untouched.
2. Search added to the existing page class. Fewer files, but search and live updating would share state.
3. A separate Search page in the menu. Simplest, but search would not take the feed's place.

## Behaviour

**Where it sits.** A search row above the category chips: a text box ("Name or ID, such as AFD or AFDMOB"), a **Search** button and a **Filters** button. The filters (type, office, period) are hidden until **Filters** is pressed.

**When it searches.** On Enter or **Search**, never on each keystroke. Changing a filter searches at once. Filters alone, with no text, are a valid search. Text of one character shows "Type at least 2 characters to search." An empty search with no filters returns to the live feed.

**While searching.** The category chips, Pause button, live status chip, "new products" pill and feed are hidden. The feed keeps updating out of sight, so it is current on return. **Back to live** clears the text, filters and results.

**Results.** Newest first, 25 at a time, with **Show more**. Each row shows what a feed row shows, plus the date, in the viewer's timezone. A row links to its public product page in a new tab under the same rule as the feed (`Products::isLinkable()`). No matches shows "No products found."

**Recent searches.** Up to 10, newest first, shown under the search row while the live feed is showing and the search box has focus, with **Clear**. Each reads like the app's, for example "AFD · MOB · Past 7 days". Pressing one runs it. Repeating a search moves it to the top instead of adding a copy. Changing a filter on the search just made replaces that entry. They are stored in the browser, separately for each signed-in user.

**Problems.** A failed search says "WxNotify could not search products. Try again in a moment." and keeps the recent searches available. Searches have a per-user budget of 60 a minute.

## How
- A Livewire component for search, included by the Product Feed page. It tells the page, by a browser event, when search results are showing.
- It reads through the existing `SearchProducts` action, so matches are the same as the app's. Office choices come from the same list the app's `/nws-offices` returns, and types from `ListProductTypes`.
- Values arriving from the browser, including a recent search, are validated with the same rules as `SearchProductsRequest`.
- As in the app, test products are hidden in production only.

## Testing
Pest component tests for the search rules, filters, paging, validation, budget, linking and escaping. Recent searches and the hide/show of the feed run in the browser, so they are checked by hand in a local browser at desktop and phone width.

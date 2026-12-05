# Mobile Product screen: the alert's full title

**Intent.** A product opened from one of the subscriber's alerts keeps the alert's title as its heading
("Area Forecast Discussion for Home"), not just the product name. Today the Product screen shows that title only
while loading, then replaces it with the product's name.

**Non-goals.** The public View Product web page; the Home active alerts and Products search paths (they keep the
product name); the Alert detail screen.

## Approaches

- **A, app only:** keep the tapped alert's title. No server release, but a push tap has no title to keep.
- **B, app and server (chosen by the owner):** A, plus the server sends the subscriber's alert subject with the
  product, which covers push taps.

## Heading, by how the product was opened

| Opened from | Heading |
| --- | --- |
| Inbox row, Alert detail | the alert's title that was tapped |
| Push notification | `alert_subject` from the server, else the product name |
| Home active alerts, Products search, anything else | the product name |

## Server

`GET /api/v1/products/{slug}` adds `alert_subject` (string or null): the subject of the caller's most recent
delivery of this product that is in the app's feed (`DeliveryLog::inAppFeed()`) and has a subject, within the last 7
days (added after review: no index serves an unbounded lookup). Scoped to the token's user. `title` is unchanged.

## App

- Inbox and Alert detail tell the Product screen that the title is an alert's; a push tap says it came from a push.
- An older server (no `alert_subject`) leaves push taps showing the product name.
- Offline, a push tap uses the `alert_subject` in the saved copy.

## Limits (accepted)

- A product that alerted the subscriber for two places: a push tap shows the most recent one's title.
- A push tapped before its delivery is logged shows the product name.

**Rollout.** Server release and app rebuild, in either order.

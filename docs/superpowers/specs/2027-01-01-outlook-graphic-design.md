# SPC outlook graphic on the product page

Status: approved 2027-01-01

## Intent

A subscriber who taps a Convective Outlook alert (push or Inbox) should see SPC's graphic above the text on the product page. SPC posts the graphic a few minutes after the text, so a subscriber may choose to have the alert held until the graphic is ready.

Applies to the four outlook products: Day 1 (`SPC.OUTLOOK`), Day 2 (`DY2`), Day 3 (`DY3`) and Day 4-8 (`D48`).

## Behaviour

### Product page (web and app)

- Every outlook product page for these four shows its graphic above the text, however it was opened (alert, email link, Live Products, search).
- Each bulletin shows its own saved copy. It never shows SPC's current picture in place of it.
- Until the copy exists, the page says the graphic is not posted yet. The message stops once the graphic can no longer arrive (see "Giving up"), and the page is then plain text.
- The Days 4-8 graphic is an animation and moves on both web and app.
- Bulletins issued before this release show no graphic and no message.

### Alert form (web and app)

- Each of the four outlook products in a Weather Alerts or SPC/WPC rule has its own toggle, **Wait for the outlook graphic**. Off by default. Available with any channel.
- Help text says the alert is held for up to 20 minutes, then sent anyway.

### Delivery

- Toggle off: nothing changes.
- Toggle on: when the outlook matches, the alert is held until the graphic is saved or 20 minutes have passed since the text arrived, whichever is first, then sent normally. The message itself is unchanged (no picture in any notification, email or chat).
- Which rules match, their schedules, quiet times and sounds are unchanged; these apply at the moment the alert is released.
- A held alert is never lost and never sent twice: a restart, a failed SPC check or a missing graphic ends in the alert being sent by the 20 minute limit.
- Replays and test products are not held.

## How

**One waiter per outlook.** When the text of one of these outlooks is ingested, record that its graphic is wanted, whether or not anyone has the toggle on. A scheduled check each minute looks at SPC for every wanted graphic. When it matches, the picture is saved once and any held alerts for that bulletin are released together.

**Proving the picture belongs to the text.** The text carries a `VALID ddhhmmZ - ddhhmmZ` line. SPC's map data (GeoJSON) carries `VALID`, `EXPIRE` and `ISSUE`. A picture is accepted only when the map data's valid period matches the text's and the image file's `Last-Modified` is not older than this issuance. Day 1's `ISSUE` equals its valid time rather than the posting time, so it cannot be used alone. Day 4-8 spans the Day 4 start to the Day 8 end.

**Giving up.** Alerts stop waiting at 20 minutes. The check itself continues for longer (2 hours) so a late graphic still reaches the page. A newer issuance of the same day ends the wait for the older one, so its picture is never attached to old text.

**Storage.** The saved copy lives with the bulletin and is removed when the bulletin is. It must be readable by every web server (storage shared between servers, as other stored files are). The existing fetch rules apply: fixed URLs, no redirects, type and size checks.

**App.** The product endpoint gains the graphic's address and a pending flag. The app shows it above the text, refreshes a pending page when reopened, and keeps the fields with its saved copy of the product. The rule options and save endpoints gain the per-product setting; an app that does not send it leaves the stored value alone.

## Goals, non-goals

Goals: the graphic is on the page the subscriber lands on; a subscriber who asked to wait finds it there.

Non-goals: pictures inside notifications, emails or chat messages; graphics for older bulletins; any change to the Severe Weather Outlook report.

Anti-goals: showing a previous issuance's picture under new text; losing or delaying an alert beyond 20 minutes because SPC is slow or down.

## Approaches considered

1. **Each delivery waits for itself** by retrying. Least new code, but nothing shows what is waiting and subscribers could get different pictures.
2. **One waiter per outlook** (chosen). One SPC check however many subscribers, one saved picture, one place to see what is waiting.
3. **Text first, picture later.** Rejected: the subscriber wants them together.

Also dropped: pictures in push notifications (not wanted, and iPhone needs an app extension NativePHP does not provide).

## Rollout

Server first, then an app build. An older app keeps working and shows neither graphic nor toggle.

## Confirmed while planning (2027-01-01)

- All four texts carry `Valid ddhhmmZ - ddhhmmZ`, and on that day it matched the map data's valid period exactly, including Days 4-8 (Day 4 start to Day 8 end).
- A map file with no features carries no times; the match then rests on the image time alone.

## My calls, for you to check

- The check continues for 2 hours after the alerts stop waiting.
- Replays and test products are not held.
- The "not posted yet" message disappears once the check gives up.
- The copy is kept as long as the bulletin.

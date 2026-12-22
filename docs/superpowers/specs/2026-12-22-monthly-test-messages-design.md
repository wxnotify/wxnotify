# Monthly test messages: design

**Status:** DRAFT for the owner's approval. Nothing has been built.

## Intent

With no severe weather nearby, a subscriber cannot tell "all quiet" from "my alerts stopped working". A monthly test on each chosen channel proves delivery. Free on every tier.

## Goals

- Opt in per channel.
- One send per channel per month, at the subscriber's chosen local time.
- Never alarm: no test on a severe-weather day.
- A skipped or failed month is visible on the channel.

## Non-goals and anti-goals

- No change to alert rules, matching or delivery of real alerts.
- A test must never read like a real hazard.
- No automatic disabling or alerting on a failed test (that is the plan's separate "channel failure notifications").

## Approaches considered

- **A. Its own small feature (chosen):** a flag and last result on the channel, two account settings, a scheduled command.
- **B. A new alert type:** reuses rule screens and the scheduled runner, but a test has no location or product, would count against the alert cap, and puts the opt-in in the wrong place.
- **C. Queue the month in advance:** no polling, but later changes to time, timezone or channels leave stale jobs.

## Behaviour (decided with the owner)

- **Day:** the first Tuesday of the month. Staff can change the weekday in App settings (General).
- **Time:** one setting per account, default 10:00, in the account's timezone. The plan's separate browser-timezone capture is dropped, since accounts now have a timezone.
- **Opt-in:** a "Monthly test" checkbox on each channel.
- **Severe weather:** one threshold per account (MRGL, SLGT, ENH, MDT, HIGH; default SLGT). If ANY saved location is in today's SPC Day 1 categorical outlook at or above it, every channel's test is skipped for that month. No later retry.
- **Skip is visible:** the channel shows "Skipped due to severe weather" with the date.
- **App:** the mobile app gets the same checkbox and last result on its channel screen.
- **Migration:** the old system's monthly-test switch and contact list become the checkbox on the matching channels.

## Behaviour (my calls, to check)

1. **On time or skipped (owner's rule):** there is no retrying. "On time" is within 30 minutes of the chosen time (my figure; the command runs every 15 minutes). If the system was down and the first chance comes later, the channel records "Skipped: WxNotify was unavailable at the scheduled time", on that day or the next time it runs that month. A queued send that has waited past the window is skipped the same way.
2. **Outlook cannot be checked (owner's rule):** record "Skipped: could not check the severe weather outlook" at once. No later attempt. Unknown is not treated as safe.
3. **No saved locations:** nothing to check, so the test is sent.
4. **Which channels:** only verified, live channels the account may currently use. A dormant phone, unverified channel or a type above the account's tier records "Not sent" with the reason.
5. **Failures:** one attempt, recorded as "Failed". No automatic retry, so a paid channel (SMS, voice) is never charged twice.
6. **No timezone on the account:** turning the checkbox on asks for one first. Opting in (or moving the time) after this month's scheduled time starts next month, and records nothing for this one.
7. **Where the time and threshold are set:** web only for now.
8. **Not an alert:** a test adds nothing to the app's alert inbox or unread badge.
9. **Message:** title "WxNotify monthly test"; body: `This is a monthly test from WxNotify. There is no weather hazard. If you received this, "<channel label>" is working.`

## Parts

- **Data:** on `notification_channels`: the opt-in flag and when it was turned on, last result, its date, and the month it covers (the once-per-month guard). On `users`: test time and risk threshold. One staff setting: the weekday.
- **Command:** finds due opted-in channels, groups by subscriber, checks the outlook once per run, claims each channel for the month before queueing, so overlapping runs cannot send twice.
- **Job:** sends through the existing `ChannelDispatcher` with `type => test`, records the result.
- **Outlook check:** `FetchSpcOutlooks` day 1 categorical layers with `LocationsInOutlookAreas`.
- **Web:** checkbox in the channel list and form; a small "Monthly tests" settings block for time and threshold.
- **API and app:** channel resource gains the flag and last result; an endpoint toggles the flag; the app's channel screen shows both (separate repo, needs an app build).

## Tests that matter

First-weekday dates across months; timezones either side of midnight; each threshold boundary and the skip applying to all channels; outlook unavailable and late runs both record a skip and never send; two overlapping runs sending once; dormant, unverified and over-tier channels; another user's channel cannot be toggled.

## Left to the builder

Column names, the exact screen layout, and endpoint shape, following existing conventions.

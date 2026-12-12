# Keep a phone's channel when it signs out: design

## Intent

A subscriber who signs out of the app, or whose sign-in expires, must not lose their phone from their alerts. Signing in
again on that phone reconnects it, with no prompt.

## Root cause

A `mobile_push` channel belongs to an app token (`personal_access_token_id`, cascade on delete). Deleting the token
(sign-out, dashboard revoke, `sanctum:prune-expired`) deletes the channel, and `alert_rule_notification_channel` cascades
with it. A new sign-in also deletes the old channel that holds the same FCM token. So does "Turn off" and the dead-token
prune. The next registration creates a channel with no alerts.

## Approaches

1. **Keep the channel, reconnect it (chosen by the owner).** It stays on its alerts, dormant, and the next registration
   from that phone takes it back. Server work, plus one small app change.
2. **Delete as now, remember the alerts, ask to restore.** New storage, a new app screen, and a question the subscriber
   can get wrong.

## Decisions

- Reconnect automatically for the same account, **also after a deliberate sign-out** (owner).
- The app never deletes a phone channel any more. Only the subscriber (dashboard) or account purge does.
- A phone channel is **signed out** when it has no live app token (none, or expired), and **off** when it has no push
  token. In either state nothing is sent to it, and no delivery-log row is written by the delivery jobs.
- "Turn off", the dead-token prune and a phone handed to another account clear the push token instead of deleting
  (my call: each would otherwise lose the alerts the same way).
- Reconnect order at registration: this sign-in's own channel; else a channel of this account with the same FCM token;
  else the only signed-out or off channel of this account with the same device name and platform; else a new one.
  Two candidates with one name means no guess.
- The dashboard, the app's channel list and the alert-rule channel pickers say when a phone is signed out or off.
  "Needs attention" flags an active alert whose only channels are such phones.
- **App:** signing out forgets that notifications were on, and the welcome flow runs only once, so today they stay off
  until turned on by hand. The app will remember, per account, that they were on, and turn them on again at sign-in if
  the OS still allows them. A deliberate "Turn off" is respected.

## Non-goals

Restoring alerts that have already lost a phone. Removing old dormant channels automatically.

## Accepted limits

- A phone renamed on the dashboard and then reinstalled gets a new channel.
- A replacement phone with the same name as the one signed-out phone takes over its alerts.
- An Android reinstall without signing out leaves the old sign-in live, so the new one may get a new channel and the
  old one keeps the alerts; add the phone to them again.
- The app remembers notifications for the last account that signed out with them on, not for every account.
- A phone already signed out when this ships has nothing to remember in the app; turn notifications on once.

## Deploy

One release: new code must be on every server before the migration, because the old code would push to a signed-out
phone once its channel outlives the token. Stop the queue workers, update all servers, migrate, start them.
Rolling the migration back deletes signed-out phones' channels, for the same reason.

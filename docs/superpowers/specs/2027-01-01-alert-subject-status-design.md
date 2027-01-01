# Ended events in alert subjects

**Status:** approved

## Intent

A subscriber alerted that a watch, warning or advisory has ended should see that in the subject. Today `{product}` gives only the catalogue name, so a watch expiration reads like a new watch.

## What changes

Where an alert names an event, these VTEC actions add a word after the name:

| Action | Reads as |
| --- | --- |
| `CAN` | Severe Thunderstorm Watch cancellation |
| `EXP` | Severe Thunderstorm Watch expiration |
| `UPG` | Winter Storm Watch upgrade |

All other actions (new, continued, extended, corrected, routine) keep the plain name.

It applies to:

- the `{product}` placeholder, in product, template and rule-wide subjects;
- the default subject of an unnamed alert;
- the product name sent with the alert to a channel;
- the subject stored for an alert held by a schedule.

Each event is judged by its own action, so one bulletin can read "Tornado Warning cancellation + Severe Thunderstorm Warning". Only events the rule matched are named, as now. Products without VTEC are unchanged.

### `{until}`

`{until}` would otherwise give "Severe Thunderstorm Watch cancellation until 10:00pm". It takes the end time only from matched events that have not ended, and is empty when all of them have.

## Not changed

- The Live Products and Active Now screens, and the map.
- The subject of an alert that has its own name and no subject template.
- Which alerts are sent, their sounds and schedules.
- Alerts already sent: their stored subjects stay.

## Approaches

1. **Add the word where alert subjects are built (chosen).** A separate naming step used only by delivery.
2. Change the event name itself. Smaller, but it would also rename events on Live Products, Active Now and the map.
3. Add a `{status}` placeholder. Subscribers would have to edit their subjects to benefit.

## Testing

Ingest sample bulletins for each action and assert the delivered subject, including a bulletin that cancels one event and issues another, a bulletin without segments, and `{until}` on an ended and a mixed bulletin.

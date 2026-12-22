# Alert schedules: named, shared, per weekday

Status: draft for review, 2026-12-22.

## Intent

Match the old system: a subscriber names a schedule once, sets hours per weekday, and points alerts at it. The motivating case is an office alert that should notify only Monday to Friday, 08:00 to 17:00. Today an alert has one quiet window, the same every day.

## Goals

- Named schedules, reusable across alerts, each either **active** ("only during these hours") or **quiet** ("except during these hours").
- One time range per weekday, or none, or all day.
- An alert uses one schedule or "Always".
- Old-system schedules can be migrated one to one.
- No existing alert changes behaviour.

## Non-goals

- Several ranges in one day, holidays, one-off dates, snooze or "pause until".
- Sending a held alert later.
- Per-channel or per-location schedules.
- Tiers or paid limits. Every plan gets schedules.

## Approaches

1. **Weekly hours on each alert.** Smaller, but the same hours are entered once per alert.
2. **Named schedules that alerts share.** Chosen: it is how the old system works, and editing one updates every alert using it.
3. **Weekday/weekend split.** Rejected: it cannot reproduce old schedules.

## Behaviour

**A schedule** has a name, a type (active or quiet), seven day entries and the tornado checkbox. Each day is off, all day, or a start and end. An end earlier than the start runs past midnight and belongs to the day it starts on: Friday 22:00 to 07:00 covers early Saturday.

- Active: the alert notifies only inside the listed ranges. A day that is off gets nothing.
- Quiet: the alert is held inside the listed ranges. A day that is off holds nothing.

**Tornado Warnings.** "Still send Tornado Warnings when this schedule holds alerts" is ticked on a new schedule and unticked on converted or migrated ones. It covers a Tornado Warning that is new or still in effect, including emergencies. Watches, other warnings, cancellations and expirations follow the schedule. Nothing else overrides a schedule.

**Which alerts.** Weather alerts, SPC/WPC, lightning and threshold alerts. Daily Weather Summary and Severe Weather Outlook reports have their own send time and offer no schedule.

**Timezone.** The matched place's timezone, else the profile timezone. With neither, nothing is held.

**Held alerts** behave as quiet hours do today: recorded as held, shown in the mobile app for a phone channel, iPhone badge updated, never sent later.

**Managing schedules.** A Schedules page on the web and a screen in the app. A schedule in use cannot be deleted; the message names the alerts using it. An account can have up to 20. Changes are written to the activity log and blocked during maintenance, like other subscriber data.

**On an alert**, the quiet hours start and end fields are replaced by one "Schedule" picker (web and app) with "Always" as the default.

## Conversion

Each existing quiet window becomes a quiet schedule with that range on all seven days, tornado box unticked, named after its hours (for example "Quiet 22:00-07:00"). A subscriber's alerts with the same window share one schedule. The old per-alert columns are removed.

## What changes for people

- Office and county/zone alerts start honouring hours, using the profile timezone. Today they ignore quiet hours, so a converted window on such an alert begins to hold alerts.
- Lightning and threshold alerts with quiet hours set start honouring them. Today they ignore them.

Both contradict "no existing alert changes behaviour" on purpose: the subscriber asked for those hours and was not getting them. There are no real users on the new system yet.

## API and app

The API gains schedule list, create, update and delete, and alert rules carry a schedule id. The quiet hours fields are dropped; an older app build that still sends them is ignored and the alert keeps its schedule. Update the server before the app.

## Left to the builder

Storage shape, how the tornado case is read from a product's segments, and page layout.

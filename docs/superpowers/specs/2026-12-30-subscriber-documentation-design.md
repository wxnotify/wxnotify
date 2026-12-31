# Subscriber documentation with in-screen help

Date: 2026-12-30. Status: approved by the owner 2026-12-30.

## Intent

A new subscriber should get from sign-up to a working alert without asking anyone: a place saved, a channel that receives messages, and an alert joining them. Today the Documentation button opens an empty site.

## Goals

- Five short pages behind the Documentation button.
- A help button on the screens where subscribers get stuck, opening the matching page in a slide-over without leaving the screen.
- Each page is written once and used in both places.

## Screenshots (added after approval, on request)

Stored in `public/images/kb/`, taken from a throwaway database with made-up data. Each opens full size in a new tab. They are served as plain files because a missing Vite manifest entry would throw on every screen with a help button. Retake them when those screens change.

## Not in this version

- A new-subscriber checklist (may follow if people still stall).
- Pages for server owners (the deploy guide covers them), the phone app, or other screens (Schedules, Alert Templates, Traccar, Place Files, Live Weather).
- Anti-goal: a full manual that nobody reads.

## The pages

| Page | Covers |
| --- | --- |
| Getting started | How places, channels and alerts fit together, and the order to do them in |
| Adding a place | Address search, the map pin, naming |
| Adding a channel | The wizard, the confirmation code, testing |
| Creating an alert | What to be warned about, which places, which channels |
| Nothing arrived? | The common reasons an expected message did not arrive |

## Where the help buttons go

| Screen | Page opened |
| --- | --- |
| My Locations (list, create, edit) | Adding a place |
| Notification Channels, and the New Channel wizard | Adding a channel |
| My Alerts (list, create, edit) | Creating an alert |

The button is the plugin's help menu, at the right of the top bar.

## Content rules

- Plain language, numbered steps, one screen or two per page.
- Use the labels exactly as the screens show them.
- Must be true on every install: no plan limits or prices, and no promise of a channel type the owner may not have enabled.
- No personal data in examples.

## Approaches considered

- **Pages only.** Least work, but a subscriber stuck on a form has to know to go looking.
- **Pages plus help buttons (chosen by the owner).** Same content, shown where it is needed.
- **Plus a getting-started checklist.** Guides best, but is a feature of its own.

## How it is built

- Existing Guava Filament Knowledge Base plugin (3.3.2) and `/kb` panel; no new dependencies.
- Pages live in `resources/kb/en/`, not `docs/kb/`, because `.dockerignore` keeps `docs/` out of the production image.
- The `/kb` panel uses the dashboard theme.
- The three resources and the New Channel page implement the plugin's `HasKnowledgeBase`; the companion plugin turns on slide-over previews.
- The plugin caches rendered pages for a day, keyed on the page's text, so an upgrade shows new text at once. Nothing to do.
- The pages ship in the image, so self-hosted installs get the same ones.

## Checks

- Tests: each of the five pages loads for a signed-in subscriber, each listed screen offers its page, and a signed-out visitor is not shown it.
- Browser check of the slide-over and the site in light and dark.

## Left to the builder

Page wording (the owner reviews it before release), navigation order and icons.

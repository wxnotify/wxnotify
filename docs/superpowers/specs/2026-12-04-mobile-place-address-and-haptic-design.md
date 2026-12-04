# Mobile Home: place address and a light tick on selection

## Intent
On the Home screen, show which address the selected location pill stands for, and confirm a change of
location with a light haptic tick.

## Address
- Backend: each entry of `places` in the weather response gains `address` (string or null), the
  location's current `address`. Additive; older apps ignore it.
- App: the selected place's address in small muted text directly under the pills.
  - No address (null, blank, or an older server or saved copy): no line, no placeholder.
  - Shown also with a single location, where the pills are hidden.
  - It comes with the places list, so it is saved with it (available offline) and updates whenever the
    weather does (pull to refresh, switching pills, the ten-minute refresh).

## Haptic
- Fires once when the person taps a pill other than the selected one, before the fetch, so it is
  immediate. Never on the selected pill, on refreshes, or on an automatic change of selection.
- A light selection tick: iOS `UISelectionFeedbackGenerator`; Android
  `HapticFeedbackConstants.CLOCK_TICK`. Both follow the phone's own haptic settings.
- A failure to tick never affects selecting the place.

## Approaches
- Built-in `Device::vibrate()`: no new code, but a full notification-style buzz. Rejected by the owner.
- `nativephp/mobile-device`: conflicts with the installed NativePHP version.
- **Chosen:** a small local plugin, `packages/wxnotify/haptics`, laid out like the existing
  `badge-count` and `push-sounds` plugins, exposing one selection-tick call.

## Non-goals
Haptics elsewhere in the app, an in-app setting to turn it off, other haptic styles.

## Testing and delivery
- Backend feature test for `address`. App tests for the address line and for when the tick is and is not
  requested (faked bridge).
- The tick can only be felt on a real phone (not the simulator) and needs a native rebuild.
- The address appears once the server runs a release with the backend change.

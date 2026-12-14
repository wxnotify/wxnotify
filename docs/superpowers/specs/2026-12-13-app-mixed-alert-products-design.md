# Change the products of a mixed-matching alert in the app

## Problem

In the app, editing a Weather Alerts (or SPC & WPC) alert whose products match differently shows a note in place of
the product checkboxes. Its products can only be changed on the web.

## Goal

On such an alert the app can add and remove products. Products that stay keep their own settings exactly. Changing a
kept product's matching stays on the web.

## Approaches

1. **Choose the matching for added products in the app.** One extra choice, applying to the new ones only.
2. Copy an existing product's matching. Quicker to use, but needs a "which one" choice and allows nothing else.
3. Edit every product's matching in the app. Full web parity, much bigger than the need.

**Chosen: 1.**

## Design

App only (`wxnotify-mobile`). The API already returns `product_settings` per product and accepts it back.

- "Set it up" shows the same product checkboxes as other alerts, with a line saying: "Products you keep are matched
  as before. Change how they match on the web."
- When at least one product not already on the alert is ticked, "Matching for new products" appears, with the usual
  mode choice and its fields (locations, NWS office, or counties and zones). It is required then.
- The modes offered are those every added product allows.
- On Save, if the products changed, the app sends `product_settings`: each kept product's entry as it was read
  (including, for SPC & WPC, risk levels), plus one entry per added product using the chosen matching. Subject lines
  are left out, so the server keeps the stored ones. If the products did not change, no product data is sent.
- A product unticked and ticked again before saving counts as kept and gets its old settings back.
- At least one product is required.

## My calls

- Both product categories get this, not only Weather Alerts, since they share the screen and the problem.
- For added SPC & WPC products the risk-level checkboxes appear in the same section; none ticked means every level.
- A server error about a kept product (for example its saved location was deleted) is shown as: "One of this alert's
  existing products needs fixing on the web."
- Alerts whose products all match the same way behave as today.

## Testing

App tests: the request body after adding, removing, and re-ticking; the section appearing and disappearing; missing
matching for an added product; the modes offered. Device check by the owner.

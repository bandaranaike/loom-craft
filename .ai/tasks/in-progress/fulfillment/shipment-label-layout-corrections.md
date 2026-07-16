# Task: Shipment Label Layout Corrections

## Metadata

- Status: in-progress
- Created: 2026-07-16
- Updated: 2026-07-16
- Source: user request
- Priority: medium

## Raw Request

In `resources/views/fulfillment/shipment-label.blade.php`:

- Exchange the ship-to and return-to address positions.
- Display the amount to be paid in a proper place with the currency.
- Use A5 page dimensions by fixing the page height and width.
- Remove “Sizes” from the Parcel section.

## Objective

Update the shipment label presentation for the requested print format and information hierarchy while preserving the existing web/PDF label behavior.

## Acceptance Criteria

1. The return-to and ship-to address blocks appear in the requested exchanged positions.
2. The amount to be paid is shown clearly with its currency.
3. The label uses fixed A5 page dimensions for PDF/print output.
4. The Parcel section no longer displays a Sizes field.
5. Existing label actions and barcode/tracking content continue to render.

## Relevant Knowledge To Read

- `.ai/knowledge/core/guardrails.md`
- `.ai/knowledge/core/best-practices.md`
- `.ai/knowledge/assets/guidelines/loom_craft_label_desing_docs.md`
- `.ai/knowledge/assets/guidelines/loom_craft_label_system_docs.md`

## Likely Implementation Areas

- `resources/views/fulfillment/shipment-label.blade.php`
- Existing shipment label feature tests or a focused label view test

## Risks Or Open Questions

- Confirm which label payload field contains the payable amount and currency before changing the view.
- Confirm the project’s current PDF renderer A5 unit convention.

## Test Plan

- Run the focused shipment label feature tests.
- Run `git diff --check`.

## Documentation Updates Required

- None unless the final dimensions differ from the established label system documentation.

## Completion Notes

Pending implementation.

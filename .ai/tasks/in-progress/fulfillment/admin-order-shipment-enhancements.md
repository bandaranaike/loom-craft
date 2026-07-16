# Task: Admin Order Shipment Enhancements

## Metadata

- Status: in-progress
- Created: 2026-07-16
- Updated: 2026-07-16
- Source: user request
- Priority: high

## Raw Request

In the admin order view page (`/admin/orders/[order_id]`):

- Add an external tracking number column/field to `loom_craft.shipments` while keeping the existing tracking number.
- Provide a place to add an external tracking number in the admin order view.
- Display the order contact number near the email address.
- Make order item names clickable and open the public product page in a new tab.

## Objective

Extend the admin order detail workflow so staff can record carrier/external tracking alongside the existing shipment tracking, see the customer phone number, and quickly inspect ordered products from the order page.

## Acceptance Criteria

1. Shipments persist an optional external tracking number independently of the existing tracking number.
2. Admins can add/update the external tracking number from the admin order view.
3. Existing tracking-number behavior remains unchanged.
4. The order contact number appears near the order email when available.
5. Each order item name links to its public product route and opens in a new tab.
6. Validation, authorization, and regression coverage are present for the new shipment update behavior.

## Relevant Knowledge To Read

- `.ai/knowledge/core/guardrails.md`
- `.ai/knowledge/core/best-practices.md`
- `.ai/knowledge/core/order-process.md`
- `.ai/knowledge/core/db-schema.md`

## Likely Implementation Areas

- Shipments migration/model/factory as applicable
- `app/Http/Controllers/AdminOrderController.php`
- Admin order Inertia page and generated Wayfinder route/action
- Admin order routes and focused feature tests

## Risks Or Open Questions

- Determine whether the existing admin tracking endpoint can safely be extended or whether a separate endpoint is clearer.
- Confirm the canonical order contact field and product public route prop shape.

## Test Plan

- Add/update focused admin order and shipment feature tests.
- Run the affected Pest tests.
- Run frontend type/build checks if generated route/page code changes.
- Run `vendor/bin/pint --dirty --format agent` for PHP changes and `git diff --check`.

## Documentation Updates Required

- Update `.ai/knowledge/core/db-schema.md` if the schema reference documents shipments columns.

## Completion Notes

Pending implementation.

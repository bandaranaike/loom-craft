# Task: Customer Order Cancellation And Return Policy Workflow

## Metadata

- Status: in-progress
- Created: 2026-07-17
- Updated: 2026-07-20
- Source: user request | follow-up task
- Priority: high

## Raw Request

Implement customer order cancellation and return-request workflows for the multi-site platform. The platform serves LoomCraft woven products and NaturesNature food products, so each site needs its own customer-facing return policy and product-specific handling rules.

Customers should be able to cancel an order before it is shipped and request returns after delivery. Authenticated customers should start from the order view page. Guest customers should request a secure, expiring return link using their order number and email address. Returns require admin approval, evidence, inspection, and either a replacement or refund.

## Objective

Provide complete, secure, and auditable customer cancellation and return workflows that integrate with the existing order-return logistics backend. Publish separate LoomCraft and NaturesNature policies for Sri Lanka, support both authenticated and guest customers, preserve manual admin-controlled refunds and replacements, and clearly handle the differences between woven products and food products.

## Confirmed Business Rules

### Order cancellation

- Customers can cancel before the order is shipped.
- If any part of an order has shipped, the order cannot be cancelled.
- The cancel action appears on the order view page and is disabled with an explanatory message after shipment.
- Cancellation refunds are completed within two working days or less.
- The implementation must define how cancellation applies when an order contains multiple shipments: any dispatched shipment makes the whole order non-cancellable.

### General returns

- Returns are available only after the order is delivered.
- The return request window is seven days after delivery.
- The policy applies to defective and wrong items, not change-of-mind returns.
- Partial returns are allowed.
- The customer pays no return shipping cost.
- A return label and return address are generated after approval and emailed to the customer as a PDF.
- The customer must wait for approval before shipping the item.
- Admin approval is always required.
- Customers may cancel their return request until admin approval.
- One order can have only one return request.
- The same item can be returned only once.
- The maximum return quantity cannot exceed the ordered quantity.
- All items in the order must be delivered before requesting a return.
- The customer selects replacement or refund, but admin discusses alternatives with the customer when the requested option cannot be fulfilled.
- Refunds cover the amount actually paid for the returned item after discounts.
- For partial returns, the original shipping fee is refunded proportionally.
- Refund completion date and manual refund reference are recorded and emailed to the customer.
- Returned items in good condition are added back to stock.
- If LoomCraft has already paid the vendor, the vendor reimburses LoomCraft after receiving the returned product.

### Payment handling

- Stripe: admin first uses a Stripe refund; bank transfer is the fallback.
- PayPal: admin first uses a PayPal refund; bank transfer is the fallback.
- Bank-transfer and COD orders are refunded by bank transfer.
- Refunds remain admin-controlled/manual unless a later approved scope adds automation.

### Site-specific policies

- LoomCraft and NaturesNature have separate policy content and customer-facing policy pages.
- Applicable jurisdiction is Sri Lanka.
- LoomCraft policy must address woven products, including personalized/custom products and condition requirements.
- NaturesNature policy must address food products separately.
- Food return cases may use either physical return or photo/video evidence, depending on the case and admin instructions.
- Food-related refunds may be handled without physically returning the food product.
- Food policy must cover damaged, wrong, missing, expired, spoiled, unsafe, leaking, or incorrect-quantity products and explain evidence/disposal instructions where relevant.

## Acceptance Criteria

1. Authenticated customers can see their order list and order view pages under the dashboard.
2. The order view page shows an enabled cancellation action before shipment and a disabled action with a clear explanation after any shipment has been dispatched.
3. Eligible paid cancellations create an auditable refund action with a target completion time of two working days or less.
4. The order view page shows a return link only when the order is delivered, all order items are delivered, and the seven-day return window is still open.
5. Customers can select individual items and quantities, choose a supported reason, provide details, select refund or replacement, upload evidence, provide contact details, and agree to the applicable policy.
6. Return submissions enforce the one-return-per-order rule, one-return-per-item rule, ordered-quantity maximum, delivery eligibility, and seven-day deadline.
7. Customers can cancel a return request until admin approval, but cannot cancel it after approval.
8. Authenticated return requests use the existing `order_returns` and `order_return_items` workflow rather than duplicating return logistics.
9. Guest customers can submit order number and email at a dedicated return-request entry point.
10. Guest lookup responses do not reveal whether an order exists or whether the email matched.
11. Guest access uses a cryptographically random, single-use token; only a token hash is stored; tokens expire after 24 hours and can be invalidated or replaced.
12. The guest return page exposes only the verified order and return-request data and enforces the same business rules as the authenticated flow.
13. Admins can approve, reject, inspect, and resolve returns, issue a return label/address PDF, record customer/vendor notes, and track return status through the existing audited status flow.
14. Admins can record whether a refund or replacement was completed, the refund method, amount, manual reference, completion date, replacement product/order/shipment linkage, and customer communication.
15. Refund calculation uses the amount actually paid for returned items after discounts and proportionally allocates the original shipping fee for partial returns.
16. LoomCraft and NaturesNature display separate return policies and use the appropriate policy and validation rules for the site/product type.
17. Food returns support admin-selected physical return or evidence-only handling and do not require unsafe or spoiled food to be physically returned.
18. Order-placement forms require agreement to the correct site return policy and link to the policy page; orders cannot be placed without agreement.
19. Customers receive appropriate email notifications for return submission, approval/rejection, label availability, cancellation, inspection, refund completion, replacement completion, and expired/reissued guest links.
20. Feature tests cover eligibility, authorization, token security, upload validation, duplicate/partial returns, cancellation, refund calculation, site-specific policy behavior, food handling, admin transitions, and notifications.

## Relevant Knowledge To Read

- `.ai/knowledge/core/guardrails.md`
- `.ai/knowledge/core/best-practices.md`
- `.ai/knowledge/core/db-schema.md`
- `.ai/knowledge/core/order-process.md`
- `.ai/knowledge/core/implementation-status.md`
- `.ai/tasks/in-progress/fulfillment/end-to-end-order-fulfillment-platform.md`
- `.ai/tasks/completed/fulfillment/order-details-and-tracking.md`
- `.ai/tasks/completed/fulfillment/order-link-auth-redirect-and-email-guidance.md`
- `.ai/tasks/completed/commerce/stripe-checkout.md`
- `.ai/tasks/completed/commerce/checkout-offline-payment-operations.md`

## Likely Implementation Areas

- Existing order, shipment, payment, vendor, and order-return models/services
- Customer order actions, policies, form requests, controllers, and Inertia pages
- Guest return-request and secure token persistence/validation
- Return evidence storage and attachment metadata
- Return label/address PDF generation and email attachments
- Site-specific policy content, routes, navigation/footer links, and checkout agreement fields
- Admin order and return detail interfaces
- Refund/replacement completion records and vendor settlement metadata
- Customer and admin email notifications
- Focused Pest feature tests and existing order/return tests

## Risks Or Open Questions

- Policy wording must be reviewed for compliance with applicable Sri Lankan consumer and food-safety requirements before publication.
- The precise technical limits for evidence files must be selected during implementation, including permitted MIME types, file size, image/video count, storage disk, and retention rules.
- The existing return backend was designed for admin-created requests; implementation must preserve its status history and adapt it safely for customer-created requests.
- The exact refund allocation of shipping for a partial return must be implemented consistently with the order’s shipping calculation and stored for audit.
- Vendor reimbursement and replacement settlement need explicit accounting fields or an approved manual operational record.
- The exact site-detection mechanism and separate policy URLs must follow the existing multi-site architecture.

## Test Plan

- Run focused Pest tests for customer cancellation, authenticated returns, guest token access, food and woven-product policy rules, admin approval, return cancellation, evidence uploads, refund calculations, replacement handling, notifications, and vendor settlement metadata.
- Run relevant existing order tracking, order operations, payment, notification, and return-operation tests.
- Run frontend type checks and the production build if Inertia pages are changed.
- Run Laravel Pint for changed PHP files.

## Documentation Updates Required

- `.ai/knowledge/core/order-process.md`
- `.ai/knowledge/core/implementation-status.md`
- `.ai/knowledge/core/db-schema.md` if schema changes are introduced

## Completion Notes

Implemented and verified so far:

- Customer and guest cancellation/return entry points, secure expiring guest access tokens, evidence metadata, policy agreement, eligibility checks, and return cancellation before approval.
- Separate LoomCraft/NaturesNature policy presentation, checkout policy agreement, admin return status management, refund ledger, vendor reimbursement ledger, and return-label printable/PDF routes.
- Database migrations are applied successfully; focused fulfillment tests, TypeScript, Pint, and the production build pass.

The six previously remaining areas are now implemented: return/refund notifications with approval-label PDF attachments, discounted line-item plus quantity-based shipping refund calculation, admin-selected free replacement order/shipment creation, food evidence-only enforcement for spoiled/unsafe cases, customer/admin milestone communication, and expanded return/refund/replacement feature coverage.

Task-specific verification passes with 22 tests and 212 assertions. TypeScript, Pint, production build, and diff checks pass. The complete repository test command still has an unrelated pre-existing duplicate helper declaration in `OrderOperationsTest.php` and `SeoAndAnalyticsTest.php`, plus known checkout-environment failures that are outside this task.

# LoomCraft — Order Process

This document defines the end-to-end ordering workflow for LoomCraft, aligned with the approved architecture, guardrails, and proposed database schema. It describes how carts, checkout, payments, orders, and post‑order actions work for guests and authenticated users.

---

## Alignment (Keep In Sync)

- `.ai/knowledge/core/guardrails.md` (hard non-negotiables)
- `.ai/knowledge/core/best-practices.md` (implementation rules)
- `.ai/knowledge/core/db-schema.md` (authoritative domain fields)
- `.ai/knowledge/core/implementation-guide.md` (implementation guidance)

---

## 1) Core Principles (Must Enforce)

- Multi‑vendor marketplace with a fixed **7%** platform commission on every item.
- Guest checkout is allowed.
- Product and variation pricing is canonical in **AUD**. Storefront display currency can be AUD, NZD, LKR, EUR, or USD using persisted exchange-rate snapshots; payment and order records must retain the actual currency and conversion snapshot.
- Payment methods: **PayPal wallet**, **PayPal card**, **Stripe**, **Manual bank transfer (admin‑verified)**, **Cash on delivery**.
- Refunds are **manual only** via disputes (no automated refunds).
- Shipping responsibility per order: **vendor** or **platform**.
- All controllers return **Inertia** responses.

---

## 2) Primary Data Touchpoints (Schema‑Aligned)

- **Cart**: `carts`, `cart_items`
- **Order**: `orders`, `order_items`, `order_addresses`
- **Product**: `products`, `product_media`
- **Vendor**: `vendors`
- **User**: `users`

Product variations add size-specific pricing and dimensions through `product_variations` plus selected variation snapshots on cart/order items.

---

## 3) Cart Lifecycle

### 3.1 Create / Fetch Cart

**Guest**
- A cart is created with a unique `guest_token`.
- Cart persists via browser storage / cookie token.

**Authenticated user**
- Cart is created or retrieved by `user_id`.
- If a guest cart exists, it may be associated to the user on login.

### 3.2 Add to Cart

- Validate product status is purchasable (e.g., `active`).
- Add or increment `cart_items`:
  - `product_id`
  - `product_variation_id`
  - `product_variation_label`
  - `quantity`
  - `unit_price` = selected variation customer price
- Cart lines merge only when both product and selected variation match.
- Unit price is **always derived** from the selected variation selling price after active discounts; never user‑provided.

### 3.3 Update Cart

- Users can update quantities or remove items.
- If quantity becomes 0, remove the item.
- Update cart totals for display only (totals are recalculated at checkout).

### 3.4 Cart Validation Rules

- Keep every cart line based on its canonical AUD product price. A cart has one display currency, and a currency change recalculates every displayed line from AUD.
- Re‑validate pricing and availability during checkout.
- When requested cart quantity exceeds `products.pieces_count`, calculate preparation time from the shortage quantity only.
- Production estimates include configurable setup days, product weaving time from `products.production_time_days`, and a configurable buffer rate.
- Product preparation is assumed to run in parallel across the cart, so order preparation time is the maximum preparation time among cart products, not the sum.
- If the configured distinct-product threshold is exceeded, append a workload warning to the cart/checkout preparation message.

---

## 4) Checkout Flow

### 4.1 Checkout Entry

- Cart must have at least one valid item.
- Checkout allows:
  - **Guest checkout** (name + email captured into order).
  - **Authenticated checkout** (user_id attached to order).

### 4.2 Address Collection

- Collect **shipping** and **billing** address details.
- Checkout now defaults the country code from the authenticated user's latest prior order address when available; otherwise it falls back to the configured application default country code.
- When the customer keeps billing the same as shipping, the billing form is hidden in the UI and the billing payload is mirrored from the shipping fields on submission.
- Persist into `order_addresses` with `type = shipping|billing`.

### 4.3 Pricing & Commission

- For each item:
  - `unit_price` = selected variation customer price after product/category discounts
  - `commission_rate` = **7.00**
  - `commission_amount` calculated per line
  - `line_total` = `unit_price * quantity`
- Order totals:
  - `subtotal` = sum of `line_total`
  - `commission_total` = sum of `commission_amount`
  - `total` = `subtotal` (plus shipping if applicable; handled externally)
- If PayPal is selected, the customer sees a stored `AUD -> USD` conversion summary before payment starts.

### 4.4 Shipping Responsibility

- Set `orders.shipping_responsibility` to **vendor** or **platform**.
- This choice is stored per order and applied in vendor/admin workflows.

### 4.5 Payment Selection

- User chooses one method: **PayPal wallet**, **PayPal card**, **Stripe**, **Bank Transfer**, **Cash on Delivery**.
- PayPal wallet redirects for approval and returns for capture before order finalization.
- PayPal card uses PayPal Card Fields on the checkout page, but still creates and captures a PayPal order server-side.
- Stripe proceeds to payment capture.
- Bank transfer is **pending** until admin verification.
- COD is marked as collection pending until the courier remits cash to LoomCraft/admin. Admin settlement requires the remitted amount to match the payment amount before COD moves to `paid`.
- Vendor payout for COD orders depends on COD settlement; COD payouts must not be marked paid until the payment has `cod_settled_at`.
- For both PayPal methods:
  - the customer confirms the AUD to USD conversion first
  - the converted USD amount is created from the latest stored exchange-rate snapshot
  - the final payment record stores both original AUD and settled USD values
  - capture response currency and amount must match the pending quote before the order is finalized; persist that same quote snapshot with the payment
- Stripe creates an AUD charge from the server-side checkout amount. On return, verify the paid session's currency and amount against the pending AUD checkout snapshot, then verify the current cart still produces that same canonical amount before placing the order.
- Checkout displays the final backend-confirmed cart preparation estimate before order placement.

---

## 5) Order Creation

### 5.1 Create Order Record

- Create `orders` with:
  - `public_id` as the opaque customer URL lookup key
  - `order_number` as the human-visible order reference and operational document number
  - `user_id` or `guest_name` / `guest_email`
  - `status` (initial: `pending` or `paid` depending on method)
  - `currency` = `AUD` for canonical order amounts
  - `subtotal`, `commission_total`, `total`
  - `shipping_responsibility`
  - `placed_at`
- Order and invoice amounts are immutable AUD snapshots. Historical views format those saved amounts using the saved order currency, never the visitor's current storefront preference or current catalog prices.
- The current implementation keeps `public_id` for customer URLs and assigns a separate visible `order_number` in the format `ORD-YYYYMM-######`. Customer-facing order screens should display `order_number`; `public_id` should remain an opaque URL token.

### 5.1.1 Customer Notifications

- Order placement sends a customer notification through email and Dialog ESMS when the relevant recipient details are available.
- Notification SMS delivery uses `DIALOG_ESMS_API_KEY`, optional `DIALOG_ESMS_BASE_URL`, optional `DIALOG_ESMS_CALLBACK_URL`, and optional `DIALOG_ESMS_SOURCE_ADDRESS`.
- Customer-facing status notifications are intentionally limited to:
  - order confirmed
  - order cancelled
  - shipment dispatched
  - shipment delivered
- Internal preparation statuses, such as vendor preparing, do not notify the customer.

### 5.2 Create Order Items

For each cart item:
- Create `order_items` with:
  - `order_id`
  - `product_id`
  - `product_variation_id`
  - `product_variation_label`
  - `vendor_id`
  - `quantity`
  - `unit_price`
  - `commission_rate` (7.00)
  - `commission_amount`
  - `line_total`
- The selected variation label and charged unit price are persisted as order item snapshots.

### 5.3 Create Order Addresses

- Store `billing` and `shipping` as `order_addresses`.

### 5.4 Cart Finalization

- Clear cart items after successful order creation.
- Preserve cart record for future reuse if needed.

### 5.5 Invoice Creation

- Each order currently creates exactly one linked invoice record automatically.
- Invoice records store:
  - `invoice_number`

### 5.6 Shipment Tracking Assignment

- Admin-managed shipping carriers and carrier service levels populate dropdowns on the admin order page.
- Shipment tracking assignment stores `shipping_carrier_id`, optional `shipping_service_id`, tracking/AWB number, and display snapshots for carrier and service labels.
- A shipment cannot move to `dispatched` until a carrier and tracking number are assigned.
  - `status`
  - `currency`
  - `subtotal`
  - `commission_total`
  - `total`
  - `issued_at`
- The current invoice number format is `INV-YYYYMM-######`.

### 5.6 Initial Shipment Creation

- Order placement now auto-creates the initial shipment record inside the same transaction.
- The current baseline creates one shipment per order at placement time.
- The initial shipment starts with:
  - `status = pending`
  - `tracking_number = null`
  - `package_count = 1`
  - parcel measurements unset until packing
- Shipment numbering uses the format `SHP-YYYYMM-######`.
- Tracking numbers are expected to be attached later in fulfillment when the courier AWB is known.
- Shipment item allocation is stored in `shipment_items`.
- Phase 1 creates one shipment at order placement. Single-vendor shipments keep `shipments.vendor_id`; multi-vendor shipments use `shipments.vendor_id = null` and allocate items through `shipment_items`.
- Future multi-package and partial-shipment work should create additional shipment rows and allocate the relevant item quantities through `shipment_items`.

---

## 6) Order Status Lifecycle

Typical status progression (may vary by payment method):

1. `pending` → order created, awaiting payment or verification
2. `paid` → payment confirmed (Stripe or admin-verified bank transfer)
3. `processing` → vendor / platform preparing shipment
4. `shipped` → dispatch confirmed
5. `delivered` → completed fulfillment
6. `cancelled` → cancelled by admin or system policy
7. `disputed` → escalated into dispute flow

---

## 7) Order Confirmation

- Show order confirmation page with:
  - Order summary
  - Items and totals
  - Shipping responsibility
  - Payment method status
- For guest checkout, provide a reference method to access order (email receipt).

---

## 8) Order History & Tracking

### 8.1 Customer Order History

- Authenticated users can see all orders by `user_id`.
- Display status, totals, and line items.

### 8.2 Guest Order Lookup

- Guest receives confirmation email to view order.
- Access is scoped to the provided order reference.

### 8.3 Vendor Order View

- Vendors see `order_items` filtered by their `vendor_id`.
- Vendor is responsible for fulfillment when `shipping_responsibility = vendor`.

### 8.4 Admin Order View

- Admin can view all orders, statuses, and disputes.

### 8.4 Fulfillment Identifiers And Labels

- Admin/mobile fulfillment payloads now expose:
  - `order_number`
  - `invoice_number`
  - `shipment_number`
  - courier `tracking_number`
  - `carrier`
  - `service_level`
  - shipment-level parcel metrics
- Product variation dimensions remain available for the selected ordered size, but they should be treated as catalog data, not guaranteed final packed-parcel measurements.

### 8.5 Delivery Evidence And Exceptions

- Admins can record proof-of-delivery details on shipments: recipient name, courier proof reference, uploaded evidence file, delivery note, and confirming admin.
- Delivery failed and return-to-sender transitions require an exception reason.
- Supported exception reasons are damaged parcel, lost parcel, customer unreachable, address issue, customer refused, and other.
- Failed delivery attempts are counted on the shipment.
- Exception transitions and proof updates are recorded in fulfillment history.

---

## 8.6 Post-Delivery Reviews

- Authenticated customers can submit a product review only after at least one of their orders containing that product reaches `delivered`.
- Reviews are limited to one record per `user_id` + `product_id`.
- Each review stores:
  - `rating` from 1 to 5
  - written feedback in `review`

---

## 9) Returns

- Returns are modeled separately from order and shipment status using `order_returns` and `order_return_items`.
- Phase 1 reverse logistics routes parcels back to admin through Sri Lanka Post Courier, with AWB/tracking entered manually by admin.
- Return numbers use `RET-YYYYMM-######`.
- Current return status flow:
  1. `requested`
  2. `approved` or `rejected`
  3. `in_transit`
  4. `received_by_admin`
  5. `inspected`
  6. `vendor_review` when vendor input is needed
  7. `resolved`
  8. `closed`
- Admin actions record immutable `fulfillment_status_histories` rows with `domain = return`.
- Return records can store the linked outbound shipment, return courier/service, return tracking number, parcel metrics, customer/admin notes, item condition, and intended resolution.

---

## 10) Complaints

- Complaints are modeled as operational records with a `CMP-YYYYMM-######` complaint number.
- Supported categories are damaged item, wrong item, late delivery, missing item, payment issue, and refund issue.
- Complaints may link to an order, shipment, return, and payment so admins can trace the affected operational record.
- Current complaint status flow:
  1. `open`
  2. `in_review`
  3. optional waiting states: `waiting_for_customer`, `waiting_for_vendor`, `waiting_for_courier`
  4. `resolved`
  5. `closed`
- Complaints can also be `cancelled` from active states.
- Admin complaint actions record immutable `fulfillment_status_histories` rows with `domain = complaint`.
- SLA fields are tracked through `first_response_due_at`, `sla_due_at`, `first_responded_at`, `resolved_at`, and `closed_at`.
- Resolution metadata can store a resolution type, resolution note, and courier claim reference.
- Public product pages surface:
  - average rating
  - review count
  - published review list
  - current-user submission eligibility state

---

## 9) Disputes, Complaints, and Reports

- Disputes can be raised on orders or items (no automated refunds).
- Admin handles resolution and manual refunds.
- Complaints and product reports follow admin moderation flow.

---

## 10) Inertia Page Coverage (Ordering)

Public
- Cart
- Checkout
- Order confirmation

Authenticated
- Order history
- Order detail

Vendor
- Vendor order management

Admin
- Order management + dispute handling

---

## 11) Guardrails & Non‑Negotiables

- Selling price **never** accepted from user input; derived from vendor price + 7%.
- Refunds **manual only**.
- No changes to payment methods or currency list without approval.
- All permissions enforced server‑side.

## 12) Cancellation and Return Workflow

- Customers may cancel only before any shipment in the order is dispatched; cancellation refunds are manually completed within two working days or less.
- Delivered orders may have one return request within seven days. Admin approval is required before a customer ships anything, and the customer may cancel the request until approval.
- Partial item returns, evidence capture, return labels, manual refunds, replacement decisions, and vendor reimbursement are tracked against the existing order-return status history.
- LoomCraft woven-product returns and NaturesNature food cases use separate policy content; food cases may be resolved with evidence only when physical return is unsafe or unsuitable.

# Task: Product Currencies and Regional Defaults

## Metadata

- Status: in progress
- Created: 2026-12-18
- Updated: 2026-12-20
- Source: user request
- Priority: high

## Raw Request

We have a task to create currencies. User can specify the product price currency when creating the product. User can update the currency if needed in the product. We need a seeder for 5 currencies, AUD, NZD, LKR, EUR and USD. The site is showing the currencies list. The default currency is selected by the user's region. Please create the task first and don't implement it. I have missed some currency features. Please add them if you have better ideas or suggestions.

Follow-up decisions: AUD is the canonical currency for all product prices. Other currencies are visitor-selected display currencies converted from AUD. Persist the visitor's explicit selection securely; use the visitor's region only to choose the initial default, with AUD fallback. Refresh exchange rates hourly, keep rate history in a dedicated table, recalculate all cart items when the display currency changes, and preserve historical order/payment snapshots. Stripe charges should use AUD when the selected display currency is unsupported; the bank settlement currency is AUD.

## Objective

Keep every product, variation, cart calculation, and order's canonical price in AUD. Let visitors choose a storefront display currency from the supported currency list, convert displayed amounts from AUD using persisted exchange-rate snapshots, and retain explicit visitor choices across visits. Select an initial display currency from the visitor's region when no preference exists, with AUD as the deterministic fallback. Define the exchange-rate refresh, cart, checkout, Stripe, and historical snapshot behavior before implementation so amounts are never mixed or misrepresented.

## Acceptance Criteria

1. A database seeder creates or updates AUD, NZD, LKR, EUR, and USD without duplicates or unintended overwrites.
2. Currency records include code, display name, symbol, decimal precision, enabled status, and required presentation/formatting metadata.
3. Vendors enter and manage product and variation prices in AUD only; forms clearly label AUD and do not offer a product-price currency selector.
4. The public site exposes enabled display currencies in a selector. Product prices remain stored and calculated in AUD, then convert for presentation when a visitor selects another display currency.
5. With no saved preference, a documented region-to-currency mapping selects the visitor's display currency. Unknown or unsupported regions fall back to AUD.
6. Currency selections and rate data are validated server-side. Client-provided currency values never control stored product prices or payment amounts without server validation.
7. Product, variation, cart, checkout, order, and invoice displays identify the displayed or charged currency with an unambiguous code and correct formatting.
8. Every cart uses one display currency. If a visitor changes currency while the cart contains items, all cart amounts are recalculated from canonical AUD prices using the applicable stored rate; unlike currency amounts are never added together.
9. Orders and order items preserve canonical AUD amounts and the actual charged currency, amounts, and conversion snapshot at placement. Later product edits or rate refreshes do not alter historical records.
10. Conversion uses persisted rate snapshots with explicit precision and rounding rules. Product prices remain canonical AUD and are never rewritten by display conversion.
11. Exchange rates for enabled display currencies are refreshed hourly through a scheduled process. Rate history is retained, with defined safe behavior when a usable rate is unavailable or stale.
12. Stripe settlement uses AUD because the bank settlement currency is AUD. When the selected display currency is unsupported by Stripe, convert to AUD from the server-side order snapshot before creating the Stripe charge, and show the charge currency and amount before confirmation.
13. PayPal conversion uses AUD as its source amount and a persisted supported settlement-currency snapshot (currently USD); both the original AUD amount and final provider amount/rate remain traceable on the order/payment.
14. Tests cover seeding, metadata, AUD-only product pricing, regional defaults and fallback, explicit preference persistence, conversion/rate refresh, cart currency changes, Stripe and PayPal settlement, and historical order snapshots.

## Relevant Knowledge To Read

- `.ai/knowledge/core/guardrails.md`
- `.ai/knowledge/core/best-practices.md`
- `.ai/knowledge/core/implementation-guide.md`
- `.ai/knowledge/core/implementation-status.md`
- `.ai/knowledge/core/db-schema.md`
- `.ai/knowledge/core/order-process.md`
- `.ai/tasks/completed/commerce/application-currencies.md`
- `.ai/tasks/completed/vendor/vendor-product-pricing-currency-label-lkr.md`
- `.ai/tasks/completed/product/product-size-price-variations.md`

## Likely Implementation Areas

- Currency model, schema, and idempotent currency seeder.
- Product and product variation price/currency persistence, including migration/backfill strategy for existing LKR prices.
- Vendor product create/edit Form Requests, backend actions, and Inertia pages.
- Shared currency list and money-formatting helpers for site, product, cart, checkout, and order views.
- Region detection and region-to-default-currency mapping, using AUD as the fallback.
- A server-validated preference flow that stores an explicit choice in a Secure, SameSite cookie and mirrors it in the server session. The explicit choice takes precedence over regional detection on later visits. Browser local storage is not authoritative for prices or payment decisions.
- AUD-only product and variation pricing, converted storefront/cart/checkout displays, and cart-wide recalculation when display currency changes.
- Exchange-rate history storage, hourly scheduled refresh, stale/unavailable-rate behavior, and conversion snapshots for checkout and payment.
- Stripe and PayPal payment amount handling: charge in AUD through Stripe when the selected display currency cannot be charged; convert AUD to the supported PayPal settlement currency using a persisted snapshot.
- Order and invoice snapshots, admin/vendor/customer order views, and historical amount formatting.
- Focused Pest feature coverage for currency behavior across these flows.

## Risks Or Open Questions

1. **Canonical pricing and display currency — resolved:** Product and variation prices are entered, stored, and calculated in AUD. Visitors may choose AUD, NZD, LKR, EUR, or USD for display; these are conversions from AUD, not alternate vendor prices.
2. **Cart currency changes — resolved:** A cart has one display currency. Changing it recalculates every line and total from AUD using the applicable stored rate snapshot, preventing mixed-currency arithmetic.
3. **Regional defaults and fallback — resolved:** Choose a sensible default from the visitor's region when no explicit preference exists; record the mapping during implementation. Missing or unsupported region data falls back to AUD.
4. **Historical amounts — resolved:** Product edits and future rate updates must not change existing orders, invoices, or payment records. Persist AUD source amounts and relevant charged-currency and rate snapshots.
5. **Payment provider currency — resolved:** Stripe charges use AUD when the selected display currency is unsupported, with the quote and charge currency shown before confirmation. PayPal uses its supported settlement currency (currently USD), converting from canonical AUD with a persisted snapshot. Confirm actual provider support during implementation; storefront availability does not imply charge support. The bank settlement currency is AUD.
6. **Commission, discounts, and rounding — resolved in principle:** Calculate pricing, discounts, and commission from AUD amounts. Convert only at display/payment boundaries and document decimal precision and rounding rules per currency and line/total.
7. **Preference persistence — resolved:** Save an explicit visitor choice in a Secure, SameSite cookie and mirror it in the Laravel session. Validate against enabled currencies on every server use. Explicit choice overrides regional detection; AUD is fallback. Do not treat browser local storage as authoritative.
8. **Rate persistence and refresh — resolved in principle:** Use a dedicated exchange-rate history table keyed by source/target currency and fetch time rather than overwriting currency metadata. This supports hourly refresh, audit history, and payment snapshots. Cache latest usable rates for reads; define stale-rate behavior and select the rate provider during implementation.

## Test Plan

- Seed currencies repeatedly and assert exactly one record per required currency code with expected metadata.
- Verify vendor product create/edit prices are AUD-only and cannot be changed to another currency.
- Verify region mapping chooses the expected initial currency and unsupported/unknown regions use the configured fallback.
- Verify currency lists and amount labels use names/codes/symbols consistently in public and vendor-facing product flows.
- Verify changing the display currency recalculates every cart line and checkout amount consistently from AUD.
- Verify hourly rate snapshots, stale/unavailable-rate behavior, Stripe AUD charge amounts, PayPal conversion from AUD, and persistence of currency amounts and rates.
- Verify editing a product's price or currency does not alter existing order records or historical displays.

## Documentation Updates Required

- `.ai/knowledge/core/db-schema.md`
- `.ai/knowledge/core/implementation-guide.md`
- `.ai/knowledge/core/order-process.md`
- `.ai/knowledge/core/guardrails.md`
- `.ai/knowledge/core/implementation-status.md`

## Completion Notes

### Completed in this implementation pass

- Added currency metadata schema/model and an idempotent seeder for AUD, NZD, LKR, EUR, and USD.
- Expanded the Currency value object to AUD, NZD, LKR, EUR, and USD. Changed the configured canonical base and new cart/checkout validation to AUD. The user manually updated existing product and variation prices to AUD; no automatic price migration was added.
- Extended the existing hourly exchange-rate sync to save AUD-based snapshots for NZD, LKR, EUR, and USD in the existing history table, including the PayPal AUD-to-USD quote. Validation happens before inserts; display snapshots are written transactionally and cached reads are invalidated.
- Cached display rates are checked against the staleness threshold on every read, including when a cached snapshot crosses the stale boundary.
- Added server-side currency preference validation and persistence in the session plus a one-year Secure, HttpOnly, SameSite=Lax cookie. Shared Inertia props now include currency metadata, region-derived initial default, and current rate snapshots.
- Added focused tests for currency seeding, preference validation/persistence, and hourly rate snapshots.
- Updated vendor and product price labels, product structured-data currency, and PayPal checkout copy to identify AUD as the canonical price currency.
- Added the public display-currency selector and converted public product, cart, and checkout amount presentation from AUD using the available current rates. Cart lines refresh from current canonical product prices.
- Updated currency requirements in the best-practices, implementation-guide, order-process, implementation-status, and database-schema knowledge documents.
- Earlier implementation notes recorded that TypeScript checking and focused seeding/rate/preference tests passed, while the broader cart/checkout suite still had 419 CSRF responses and unrelated expectation/setup failures. These checks have not been rerun for the current changes.

### Remaining before this task is complete

- Existing product and variation prices have been manually updated to AUD by the user. No automatic conversion migration was added and no legacy amounts were reinterpreted.
- Historical order and invoice totals remain stored AUD snapshots. Customer and vendor order views format these records using saved currencies and payment settlement fields, independent of current display preference and rate data. The user confirmed past transactions are not editable.
- Stripe shows the canonical AUD charge amount at checkout. Its return handler validates the paid Stripe session amount/currency against the pending checkout snapshot, and order placement verifies the current cart still matches that canonical amount.
- PayPal checkout continues to create USD from an AUD quote snapshot. Both wallet and card capture handlers validate the returned capture amount and currency against that exact pending quote before saving the quote fields on the payment.
- Updated currency guardrails, order-process, schema, implementation-guide, and implementation-status documentation for historical amounts and provider verification.
- Focused currency coverage passed: `SyncExchangeRatesCommandTest` and `CurrencyPreferenceTest` (7 tests, 43 assertions). Focused Stripe and PayPal wallet/card callback coverage passed (3 tests, 17 assertions). Frontend TypeScript checking passed and Pint formatted the changed PHP files.
- Checkout money formatting now falls back to the source currency (or AUD when neither currency is available) if shared currency props are missing or blank, preventing `Intl.NumberFormat` from throwing during rendering.
- The public layout now tolerates missing or partial shared currency props by defaulting the selector to AUD and rendering an empty option list when currency metadata is unavailable.
- The full `CheckoutTest` file still has 14 failures and 12 passes. Most POST failures return 419 because those tests do not include the required CSRF token; other failures include an outdated default payment method expectation and legacy checkout/order setup assumptions. Investigate these broader failures with the user before considering the task verified.

This task remains in progress until the broader checkout test failures are investigated and the currency flow is verified against the resulting test baseline.

The user confirmed existing product and variation prices are now AUD. Do not add an automatic conversion migration or reinterpret legacy amounts. Application pricing and all new product/variation inputs use canonical AUD.

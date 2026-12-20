# LoomCraft — Implementation Status (Code-Verified)

Last reviewed: 2026-12-20
Scope: Verified against `routes/web.php`, `routes/settings.php`, `app/Http/Controllers`, `app/Actions`, `app/Services`, `resources/js/pages`, and `tests`.

Aligned with `.ai/knowledge/core/architecture.md`, `.ai/knowledge/core/implementation-guide.md`, `.ai/knowledge/core/best-practices.md`, `.ai/knowledge/core/guardrails.md`, `.ai/knowledge/core/db-schema.md`, and `.ai/knowledge/core/order-process.md`.

## Current Delivery Snapshot

- Currency work is in progress in `.ai/tasks/in-progress/commerce/product-currencies-and-regional-defaults.md`: currency metadata and seeding, AUD-based hourly rate snapshots, secure preference persistence, the AUD base-currency switch, a public selector, and converted product/cart/checkout displays are implemented. Checkout money formatting falls back to the source currency, or AUD when neither currency is available, if shared props are missing or blank. The public layout defaults missing selector state to AUD and tolerates unavailable currency metadata. The user has manually updated existing product and variation prices to AUD. Historical order and invoice views use saved AUD amounts; payment views use saved settlement amounts/currencies. Stripe callbacks validate against the pending AUD amount and current cart, and PayPal capture amounts/currencies are checked against the pending quote. Focused commerce verification and investigation of existing broader suite failures remain outstanding.

- Public, auth/settings, vendor, and admin route groups are implemented through `routes/web.php` and `routes/settings.php`.
- Feature and unit test coverage is present across storefront, checkout, order, vendor, and admin flows.
- Service layer includes external integrations such as `app/Services/Video/YouTubeVideoUploader.php`.
- Inertia React pages are present for public, auth/settings, vendor, and admin areas under `resources/js/pages`.

## Implemented Features

### Authentication and Account Settings
- Fortify auth flow in place: login, register, password reset, email verification, password confirmation, and two-factor challenge.
- Password reset emails are now routed through Resend via a custom app notification that preserves Laravel's default reset link generation and Fortify flow.
- Published Laravel mail Markdown components now apply LoomCraft-branded email chrome globally, including the logo plus visible `LoomCraft` wordmark fallback for image-blocking mail clients.
- Settings implemented: profile edit/delete, password update, appearance page, and two-factor status page.
- Profile settings now include an optional `phone` field that is reused for contact-us autofill.
- Access control applied through route middleware and policy/gate checks.

### Public Storefront
- Home page (`/`) with:
  - random approved active products,
  - a full-width hero panel without the previous `Atelier Ledger`, `Atelier Voices`, or `Craftsmanship Flow` sections.
- Build Your Own Woven page (`/loom-weave-demo`) with interactive grid painting, compile preview, undo/redo history, constraint visibility, and PNG export.
- Contact us page (`/contact-us`) implemented with login-page-aligned styling, validation requiring `name` plus `message` and at least one of `email` or `phone`, and persistence to `contact_submissions`.
- Product index (`/products`) with search and pagination inputs.
- Product show (`/product/{slug}`) restricted to active products from approved vendors, now with delivered-purchase review summaries and customer feedback.
- Public vendor storefront page (`/vendors/{slug}`) implemented with vendor details, filtered products, category summaries, location blocks, and inquiry form handling.

### Cart and Checkout
- Guest and authenticated cart support with `loomcraft_guest_token` cookie for guest ownership.
- Default canonical cart/session currency is now `AUD` when not explicitly provided.
- Cart item create/update/delete endpoints implemented.
- Cart page now includes a continue-shopping CTA for customers who want to add more products before checkout.
- Checkout page enforces non-empty cart before rendering.
- Checkout store flow creates order aggregate and clears cart items.
- Checkout country selection now uses explicit country selectors instead of a hardcoded US default, with authenticated users defaulting from their latest prior order country when available and otherwise falling back to the configured application default.
- Checkout keeps billing-details mirroring available and hides the billing form when billing matches shipping.
- Checkout now shows PayPal AUD to USD conversion details before payment starts.
- Public product, cart, and checkout amounts now convert from canonical AUD to the selected display currency when a current stored rate is available. Checkout identifies AUD as the order/Stripe charge currency and USD as the PayPal settlement currency.
- Cart display refreshes each stored line price from the current product's AUD price, then calculates its line and subtotal amounts from that canonical value.
- PayPal checkout supports both wallet redirect approval and on-page direct card entry via PayPal Card Fields.
- Exchange-rate snapshots are stored historically and used to block stale PayPal conversions.
- Exchange-rate syncing is implemented through a dedicated command and exchange-rate storage.
- Cart, checkout, and order placement use centralized discounted pricing derived from product and category discounts.
- Order placement now sends customer notifications by email and Dialog ESMS SMS when contact details are available.
- Product size-price variations are implemented. Vendor product create/edit pages manage repeatable size rows with dimensions, public product pages update the displayed price and dimensions when size changes, cart lines stay separate by selected size, and order items snapshot the selected size label and charged price.
- Cart and checkout now expose a backend-calculated preparation estimate for made-to-order shortages. The estimate uses only the quantity beyond `products.pieces_count`, adds configurable setup/buffer time, assumes product preparation runs in parallel, and uses the most time-consuming product as the order preparation time. Large carts append a workload warning when the configured distinct-product threshold is exceeded.

### Orders
- Order placement persists to:
  - `orders`
  - `invoices`
  - `order_items`
  - `order_addresses`
  - `payments`
- Order confirmation route supports guest access through session-backed `guest_order_id` check.
- Customer order history (`/orders`) and order detail (`/orders/{order}`) implemented for authenticated users.
- Admin order list (`/admin/orders`) and vendor order items list (`/vendor/orders`) implemented.
- Post-delivery product reviews are implemented with 1 to 5 star ratings, written feedback, one-review-per-customer-per-product enforcement, and public product-page display.
- Orders now keep two distinct references:
  - `public_id` for opaque customer URLs
  - `order_number` for customer-visible order references and operational/admin/vendor document usage
- Customer notifications are sent for order placed, order confirmed, order cancelled, shipment dispatched, and shipment delivered. Internal fulfillment preparation statuses do not notify the customer.
- Orders now auto-create a one-to-one invoice record with `invoice_number`.
- Orders now auto-create the initial shipment record at placement time.
- Shipment records now support:
  - `shipment_number`
  - `service_level`
  - `package_count`
  - parcel weight and packed dimensions
- Shipment labels now use active-site branding and return addresses, derive parcel item count/styles/materials from assigned shipment items, and accept admin-edited parcel overrides from the admin order page.
- Admin order detail layout now places order summary and payment proof in the left desktop column while keeping shipment operations on the right.
- Admin mobile sticker payloads now include order/invoice/shipment identifiers plus parcel metrics and selected variation dimensions.
- Customer cancellation and return workflows are implemented: authenticated and guest return requests use expiring access tokens, policy/evidence capture, admin status transitions, manual quantity-based refund allocation, free replacement orders, vendor reimbursement records, food evidence-only handling, milestone notifications, and printable return labels.

### Vendor Features
- Vendor registration form and submission (`/vendor/register`).
- Vendor product index and create/store flow (`/vendor/products`, `/vendor/products/create`).
- Vendor product edit/update flow is implemented (`/vendor/products/{product}/edit`, `/vendor/products/{product}`).
- Vendor product image management is implemented from edit page (upload + delete via `/vendor/products/{product}/images` and `/vendor/products/{product}/images/{image}`).
- Product creation enforces:
  - fixed commission `7.00`,
  - derived selling price (`vendor_price + 7%`),
  - one or more size-price variations with dimensions, with product-level starting price synchronized from variation pricing,
  - image upload to `public` disk,
  - optional video upload through `VideoUploader` contract.
- Vendor feedback submission page and create action (`/vendor/feedback`) implemented.
- Feedback writes are upserted by `user_id` (single feedback record per authenticated user).
- Public product pages resolve by slug at `/product/{slug}` with automatically generated unique product slugs.
- Vendor public storefront profile edit flow is implemented and exposes the broader public-facing vendor dataset, including visibility flags and locations.

### Admin Features
- Initial admin account seeding is available through `AdminUserSeeder`, configured with `ADMIN_NAME`, `ADMIN_EMAIL`, and `ADMIN_PASSWORD`; it creates an account only when no user has the `admin` role.
- Pending vendor queue with search, pagination, per-page persistence, approve, and reject.
- YouTube OAuth connect/callback screens and callback handling for refresh token retrieval.
- Pending community feedback moderation list with approve action (vendor + buyer submissions).
- Contact message management page (`/admin/contact-submissions`) implemented with status updates and reply-by-email actions.

## Implemented Pages (Inertia)

- Public: `welcome`, `loom-weave-demo`, `products/index`, `products/show`, `cart`, `checkout`, `orders/confirmation`.
- Public legal: `privacy-policy`, `terms-of-service`.
- Auth/settings: `auth/*`, `settings/profile`, `settings/password`, `settings/two-factor`, `settings/appearance`.
- Customer: `orders/index`, `orders/show`, `dashboard`.
- Vendor: `vendor/register`, `vendor/products/index`, `vendor/products/create`, `vendor/orders/index`, `vendor/feedback/create`.
- Admin: `admin/vendors/pending`, `admin/orders/index`, `admin/youtube/connect`, `admin/feedback/pending`.

## Test Coverage Present

- Auth + account settings (including two-factor challenge/settings and rate limiting).
- Public pages and dashboard access.
- Public loom weave demo route/component availability.
- Product detail gallery navigation, swipe support, and image-anchored floating thumbnail behavior when the gallery reaches the viewport edge.
- Product review eligibility, review submission, and public review summary rendering on product pages.
- Product catalog filters include swatch-based color selection using the shared product color palette.
- GitHub Actions workflows now install frontend dependencies and build assets with pnpm to match the repository package manager configuration.
- Product index/show visibility rules.
- Product discounts pricing behavior.
- Vendor registration and vendor product workflows.
- Vendor public storefront visibility and payload behavior.
- Cart flow and checkout order creation.
- Customer order history.
- Admin vendor approvals, admin feedback approvals, and YouTube authorization callback.
- Database schema sanity checks.

## Partial / Gaps vs Architecture Scope

- PayPal wallet approval/capture flow and PayPal direct card checkout are implemented; Stripe remains record/status-only and bank transfer admin verification workflow UI is still missing.
- Shipment, disputes, and product reports are modeled at DB level but not surfaced as completed user/admin workflows.
- Shipment numbering, parcel metrics, backend return logistics, and backend complaint workflow are now modeled, but courier booking workflows, shipment events, proof-of-delivery capture, return UI screens, and complaint UI screens are still pending.
- Product dead weight is now stored in the catalog; product create/edit UI exposure remains a follow-up.
- Vendor shipping management and vendor payments/earnings pages are not implemented.
- Admin vendor CRUD beyond pending/approve/reject is not implemented.
- Product moderation workflow UI beyond vendor submission status is not implemented.
- Public informational pages are partially implemented: About and Cookie pages remain pending.

## Structural Notes

- Test folder has nested duplication patterns:
  - `tests/Feature/Feature/Admin/FeedbackApprovalTest.php`
  - `tests/Feature/Feature/VendorFeedbackTest.php`
  These tests run, but the directory shape is inconsistent with the rest of the suite.

## Recent Update Notes

- Public-site header now uses a mobile dropdown navigation pattern: menu links are hidden by default on small screens and toggled using a right-aligned 3-bar button.
- Mobile dropdown navigation now opens as an absolute overlay (with spacing and shadow) so page content does not shift downward when the menu is toggled.
- Mobile dropdown navigation visuals were refined to read as navigation rows (not input-like cards), and opening the menu now applies a soft backdrop blur over page content for stronger contrast and focus.
- Production deploy workflow now recreates each release `public/storage` symlink from shared storage directly (instead of `artisan storage:link`) to prevent broken image links in release-based deploys.
- Home page product merchandising was reprioritized for faster first-glance shopping: `welcome` now shows the New Arrivals product grid immediately after the hero section, and the backend feed limit was increased from 4 to 8 approved active products selected for display.
- Home page hero-side Atelier Ledger panel is now hidden on mobile viewports and remains visible on `md+` screens for cleaner first-screen product focus on phones.
- Home page simplification removed the `Atelier Ledger`, `Atelier Voices`, and `Craftsmanship Flow` sections entirely, and the main heritage-marketplace hero now renders as a full-width featured panel.
- The home-page hero was further compacted into a border-free, box-free layout with tighter vertical spacing to bring the `New Arrivals` section higher in the initial scroll.
- GitHub Actions production deploy workflow now creates the release tarball in `/tmp` before moving it to workspace, preventing `tar: .: file changed as we read it` failures during artifact packaging.
- Production deploy script now guards `php artisan view:cache` behind a `resources/views` directory existence check to prevent first-deploy failures when the view path is unavailable at runtime.
- GitHub Actions `lint.yml` and `tests.yml` are temporarily manual-only (`workflow_dispatch`) and no longer auto-run on push/pull_request.
- Production deploy no longer runs `php artisan view:cache`; deployment keeps `config:cache` only to avoid `View path not found` runtime failures during release activation.
- Deploy script now reloads `php8.4-fpm`/`nginx` only when `sudo -n` is available; otherwise it logs and skips reloads to prevent CI failure on password-protected sudo.
- Deployment runbook added at `.ai/knowledge/core/deployment.md` for Hostinger Ubuntu 24.04 production setup (`31.97.51.24`) with Nginx, HTTPS (Let's Encrypt), local-only MariaDB, systemd queue worker, scheduler cron, and GitHub Actions `main` branch CI-build/server-deploy flow.
- `AGENTS.md` now explicitly requires reading `.ai/knowledge/core/deployment.md` before any deployment-related work and treats it as the deployment source of truth unless user overrides.
- Production deployment workflow created at `.github/workflows/deploy-production.yml` to auto-deploy `main` to the VPS using build artifact + SSH release deployment.
- Price display now uses formatted currency labels in major storefront and order views.
- LKR display formatting remains available for the visitor-selected storefront currency.
- Checkout presents PayPal settlement as an AUD-to-USD quote and requires customer confirmation before wallet or card processing.
- Vendor product edit image deletion now uses corrected Wayfinder argument mapping for `/vendor/products/{product}/images/{image}`.
- Public/buyer-facing commission messaging has been removed; commission details remain visible in vendor product create/edit flows only.
- Dashboard now loads authenticated users' recent order histories via `DashboardController` + `ListDashboardOrderHistories` and displays them in a `/vendor/products`-style card layout with click-to-open detailed order popup.
- Public legal pages are now available at `/privacy-policy` and `/terms-of-service` with Inertia React implementations.
- Shared bottom legal navigation now links Terms of Service and Privacy Policy across public, auth, and app layouts.
- Public navigation now includes a dedicated Contact Us link, and the admin sidebar includes a Contact Messages entry.
- Product show gallery (`/products/{product}`) now supports clickable thumbnail switching, rounded main-image corners, and conditional floating thumbnails that dock only while the selected image bottom remains below the viewport; once the image bottom is visible, thumbnails fall back to inline below the image.
- Product pages now include a modern review experience with delivered-order gating, star-based rating input, published customer feedback, and aggregate rating summary data from the new `product_reviews` table.
- COD settlement/remittance tracking is implemented for admin offline-payment review: COD paid status requires matching remittance amount, stores remittance metadata on `payments`, and blocks COD vendor payouts from paid status until settlement exists.
- Admin shipping carrier/service management is implemented: admins can maintain carriers and service levels, admin order tracking uses dropdowns backed by those records, shipments store carrier/service references plus display snapshots, and dispatch validation now explains when tracking data is missing.
- Backend return logistics are implemented: admins can record return requests, attach returned order items, assign Sri Lanka Post Courier-style return tracking, move returns through requested/approved/in-transit/admin-received/inspected/vendor-review/resolved/closed states, and every return state change is captured in fulfillment history.
- Backend complaint workflow is implemented: admins can record complaints linked to orders, shipments, returns, and payments; categorize and prioritize complaints; track SLA timestamps; move complaints through open/review/waiting/resolved/closed states; and capture every complaint status change in fulfillment history.
- Shipment exception and delivery evidence backend support is implemented: admins can record proof-of-delivery details/files, failed-delivery and return-to-sender transitions require exception reasons, failed attempts are counted, and related events are captured in fulfillment history.
- Stock-based production-time estimation is implemented through `ProductPreparationEstimator`, the cart summary payload, product-page quantity estimates, cart/checkout preparation notices, and `COMMERCE_PRODUCTION_TIME_*` configuration values.

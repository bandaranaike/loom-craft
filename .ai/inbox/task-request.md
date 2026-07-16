  # Freeform Task Request

Write the task here in your own way.

No structure is required.

Useful things to include when available:

- What you want changed
- Why it matters
- Screens, routes, or files involved
- Expected behavior
- Constraints or things to avoid
- Any examples

Latest note:

- [ ] In the resources/views/fulfillment/shipment-label.blade.php file, there is little stuff to change.
  - The ship to and return to addresses positions should be exchanged.
  - The amount to be paid should be displayed in a proper place with the currency.
  - The label size should be a5 size. So we need to fixe page height and width.
  - We don't need "Sizes" in the Parcel section for the label.
- [ ] In the admin order view page (/admin/orders/[order_id])
  - In the table `loom_craft.shipments` we need to add external tracking number while keeping existing tracking number.
  - There should be a place to add an external tracking number in the admin order view page (/admin/orders/[order_id]).
  - In the admin order view page (/admin/orders/[order_id]) Orders contact number should be displayed near the email address.
  - Order item names clickable and can navigate to the product view public page in a new tab.

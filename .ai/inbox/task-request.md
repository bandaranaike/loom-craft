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

- [ ] Customer can cancel the order.
    - Once the order is dispatched, the customer can't cancel the order.
    - The order cancel button should be visible on the order view page.
    - The order list and order view page should be under the user's dashboard if the user logged in.
    - The order cancel button is disabled and showing a message something like "Order has been dispatched. It's in transit. You can't cancel the order".
- [ ] The return policy
    - We have to create a return policy.
    - You are a great content writer with good knowledge about return policy and the law.
    - You have a good idea about the nature of the products in this website we sell.
    - User should be able to return the product.
    - In the order view page there should be a link to return the product.
    - To return the product, the product should be delivered, and it should be in the same condition as when it was delivered.
    - The page should have a form to fill the return policy.
        - Image of the product as a prof of the issue.
        - Reason for return.
        - What do you want from return: a new product or a refund.
        - Product/item selection
        - Quantity being returned
        - Return reason category
        - Detailed explanation
        - Requested resolution: replacement or refund
        - Photos, with allowed file types, maximum size, and maximum number
        - Confirmation that the item is unused/in the original condition, where applicable
        - Customer contact details and preferred communication method
        - Agreement to the return policy
    - Guest users can request a return using our dedicated form.
        - The url should be something like:
            - https://www.example.com/return-request
        - This form initially has few fields.
            - Order number.
            - Email.
        - If the both fields are filled and matching, then we can send a return page link to the user via email.
            - User will see a message saying that we have sent a return page link to the email.
            - This page url should be unique and the shape something like:
                - https://www.example.com/return/[very-long-hash]
            - The hash should be generated using the order number and email.
            - This hash should be stored in the database and will expire within 24 hours.
            - We have to mention this in the return policy and the email which we send to the user.
    - When any form is submitted, need to show an apology message and success to the user.
    - Applicable country/jurisdiction is Sri Lanka
    - The return request window is 7 days after the delivery date.
    - The window applies to defective items, wrong items. Not for change-of-mind returns
    - Non-returnable products:
        - Personalized/custom woven products
        - Used, washed, damaged, or altered items
        - Sale or clearance items
        - Hygiene-sensitive products
    - The company pays for the return shipping.
    - The original shipping fee is refundable.
    - Partial returns are allowed
    - Customers can cancel a return request.
    - Refund will be place within 3 working days after the returned product inspection
    - If replacement stock is unavailable, then the user can select a different product, a refund or wait for the stock to be available.
    - When the user placing the order, there should be a checkbox to select and agree the return policy.
    - Without return policy agreement, the user can't place the order.
    - User can click on the link of the return policy to read it.
    - The customer can submit a request only after the order is delivered
    - All items must be delivered before requesting a return
    - One order can have only one return requests
    - The same item can be returned only once
    - The maximum return quantity per order item is equaled to the quantity ordered
    - A multivendor or multi-shipment order can send multiple return requests
    - Admin approval is always required
    - Return label with a return address is generated when the return policy is approved. Then send the label to the customer via email as a PDF file.
    - The customer needs to wait for approval before shipping the item
    - Admin will inspect the return request and approve or reject it.
    - Admin decides replacement versus refund when the customer’s requested option cannot be fulfilled after discussing with the customer.
    - Refund amount calculation: 100% original amount of the product.
    - Product price, discounts, commission, tax, and shipping treatment: The user will get what they paid for the product.
    - Refund method for
        - Stripe: Handle by Stripe refund or bank transfer
        - PayPal: Handle by PayPal refund or bank transfer
        - Cash on delivery Handling by bank transfer
        - Bank transfer Handling by bank transfer
        - COD Handling by bank transfer
    - Manual refund references directly attach with the order, and the refund completion date will be sent to the customer via email.
    - Partial refunds
    - Replacement order creation or replacement shipment linkage
    - Stock adjustment when an item is returned: If the item is in good condition, then the stock will be adjusted.
    - Vendor will receive the product and vendors pay for Loomcraft.
    - Customer notification when the refund or replacement is completed is sent by email.

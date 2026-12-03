# Tracked events

Each event has its own switch in the *Tracking* tab. All events are sent for the sales channel the customer is on, using that channel's API keys.

| Klaviyo metric | Trigger in Shopware | Sent |
|---|---|---|
| Active on Site | Storefront page view, via the Klaviyo JavaScript snippet | client-side |
| Viewed Product | Product detail page view | client-side |
| Added to Cart | Line item added to the cart, for logged-in customers and for visitors who confirmed a newsletter subscription in this shop (see [Identification](#identification)). When a guest registers at checkout, the products already in the cart are reported as well | queued |
| Started Checkout | Customer opens the checkout confirm page. Needs a customer on the context, so a guest account created at checkout counts; the subscriber cookie does not | queued |
| Placed Order | Order placed (`CheckoutOrderPlacedEvent`) | queued |
| Ordered Product | One event per line item of a placed order | queued |
| Paid Order, Partially Paid Order | Order transaction state changes to paid or partially paid | queued |
| Shipped Order, Partially Shipped Order | Order delivery state changes to shipped or partially shipped | queued |
| Fulfilled Order | Order state changes to completed | queued |
| Cancelled Order | Order state changes to cancelled | queued |
| Refunded Order | Order transaction state changes to refunded | queued |
| Subscribed to Back in Stock | Customer submits the Back in Stock form | client-side, posted straight to Klaviyo's client API with the public key |

"Queued" events are written to a plugin table during the storefront request and sent by the next run of the events processing task, so they arrive in Klaviyo a few minutes after the trigger and require the worker and scheduled task runner from [installation](installation.md). The storefront never waits for Klaviyo. Added to Cart and Started Checkout keep the time of the original request, and a queued event that cannot be delivered is retried; see [Background jobs](background-jobs.md#retries-for-added-to-cart-and-started-checkout).

Order events carry the order value, the line items (product id or number as configured, SKU, name, quantity, price, URL, image, categories, brand), the billing and shipping address and the mapped order custom fields. Customer profiles are created or updated with email, name, address, phone and the mapped customer custom fields whenever a customer is written in Shopware.

## Identification

Server-side events are sent under the email of the customer on the sales channel context. Without a logged-in customer the plugin falls back to its own `klaviyo_subscriber` cookie, which it sets only when a visitor confirms a newsletter subscription (double opt-in) and cookie consent allows it. The cookie holds the newsletter recipient id and is accompanied by a signed `klaviyo_identified` marker cookie, so it cannot be forged. Klaviyo's own `__kla_id` cookie, set by the Klaviyo script when a visitor arrives from a Klaviyo email or submits a form, is not read by the plugin and does not identify anyone for server-side events; it only drives the client-side events, Active on Site and Viewed Product.

## Subscribers

Newsletter subscriptions are synced to the Klaviyo list chosen in *Credentials*. A subscriber is only identified in the storefront after confirming the subscription (double opt-in). Unsubscribes in Shopware are pushed to Klaviyo, and the daily excluded subscribers sync pulls Klaviyo unsubscribes back into Shopware when enabled.

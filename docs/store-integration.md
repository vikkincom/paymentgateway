# Merchant API and WooCommerce

**Integrations** issues store-scoped API keys, configures an HTTPS webhook and lists recent callback attempts. A new key appears once. Rotation invalidates the previous API key. Keep the API key and webhook secret on the shop server.

## Create an invoice

Send `POST /api/v1/invoices` with a bearer token, a UUID in `Idempotency-Key` and JSON. Amounts are positive decimal strings with up to six decimal places. Bind an order ID to the request using `external_order`. Retry with the same key and body if the response is lost.

```http
POST /api/v1/invoices
Authorization: Bearer YOUR_STORE_KEY
Idempotency-Key: 472004cf-51b2-44e3-a834-9339c9dd50db
Content-Type: application/json

{"description":"WooCommerce order 123","amount":"10.00","external_order":"123"}
```

HTTP 201 includes `reference`, `network`, `status`, `amount`, `currency`, `external_order` and `payment_url`. Redirect the buyer to that URL. Use `GET /api/v1/invoices/{reference}` with the same store token for status. A changed replay returns 409, invalid data returns 422, and another store's reference returns 404.

## Receive a paid event

Register a publicly reachable HTTPS URL on port 443 with a public IPv4 DNS record. Save its new secret. The worker sends `invoice.paid` JSON after settlement. Verify the hex HMAC-SHA256 of `X-Rillpay-Time + "." + raw_request_body` using the signing secret, check a five-minute timestamp window, and compare the signed body ID with `X-Rillpay-Event`. Match the invoice, order, currency, network and exact amount. Persist the event ID and make fulfillment idempotent before returning 2xx.

The event and settlement commit together. Failures retry after 15 seconds with exponential backoff capped at one hour. A retried event has the same body and ID and a fresh signature timestamp. Saving a new callback rotates the signing secret for pending events. Observe delivery errors in **Integrations**.

## Install the WooCommerce gateway

1. [Download the installable plugin](/downloads/rillpay-woocommerce.zip). In WordPress choose **Plugins → Add Plugin → Upload Plugin**, then activate it alongside WooCommerce.
2. Use a USDT-denominated shop with the classic checkout shortcode `[woocommerce_checkout]`. Under **WooCommerce → Settings → Payments → Rillpay USDT**, enter the gateway HTTPS origin, merchant key, signing secret and expected network. Set the gateway's `APP_URL` to that same origin.
3. Register `https://YOUR-SHOP/wp-json/rillpay/v1/events` in Rillpay. Configure its signing secret in WooCommerce. Enable the payment method and use **Nile testnet** for review.
4. Order a 10 USDT product, pay the invoice on Nile and record the order ID and transaction ID. The WooCommerce plugin calls `payment_complete` only after a matching signed event.

## Acceptance check

Pause the test shop after invoice creation. Pay on Nile and observe a failed delivery. Bring the shop back and run `php artisan gateway:deliver` after the next retry time. Verify one paid order and one stock or fulfillment change. Re-deliver the same signed event to confirm a second delivery returns success without a second fulfillment. WooCommerce's resulting paid status depends on the product's fulfillment requirements.

[WooCommerce payment gateway API](https://developer.woocommerce.com/docs/features/payments/payment-gateway-api/)

## Currency and customer charges

An optional `price_currency` in an invoice request changes the denomination of the input `amount`. Omit it to quote in USDT. The response and signed `invoice.paid` event report `price_amount`, `price_currency`, the USDT subtotal in `amount`, `customer_fee` and the USDT gross in `total_due`. WooCommerce correlates the original order subtotal. The monitor requires the gross amount to settle the sale. For a foreign currency the server rounds the converted subtotal upward to six decimals, then rounds the percentage fee down to six decimals before adding the fixed charge. Platform fee payments never produce shop fulfillment events.

## Native-asset invoice API

With the same store bearer token and a UUID `Idempotency-Key`, post to `/api/v1/asset-invoices` with `{"asset":"BTC","amount":"0.00001000","description":"Consultation","mode":"preview"}`. A successful response includes a public payment URL, reference, asset, network and total. Choose `sandbox` to use a configured test rail. Read status via `GET /api/v1/asset-invoices/{reference}`. Repeating the same input returns the original quote; conflicting reuse returns HTTP 409.

Use the native status endpoint to reconcile these test invoices. The WooCommerce plugin and signed USDT fulfillment events continue to use `/api/v1/invoices`.

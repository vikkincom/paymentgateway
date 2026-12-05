# Merchant portal

Create a store and share a customer invoice. Every new store starts in **Test preview**. The preview can be opened without a wallet or a customer account.

## Issue your first invoice

1. Register or sign in, then open **Store settings**. Enter your store name and a public, checksum-valid TRON address. Keep your wallet recovery phrase in your own wallet.
2. Select **New invoice**, enter a description and **10 USDT**, then issue it. The customer preview updates as you type.
3. Copy the payment link. Open it in a private browser or on a phone. For a local installation, use the server's LAN address on the same Wi-Fi. A loopback link only works on the computer running Rillpay.
4. Check the store, reference, description, amount, network, **Awaiting payment** and **Test preview**. A preview invoice does not accept funds. Store edits apply to future invoices.

## Review the dashboard

The overview shows issued invoice value and 7-day or 30-day invoice counts. **Invoices** searches your store by reference or description. Confirmed receipts and fees are shown separately by network when available.

## Acceptance check

Sign in as a second merchant. Open the first merchant's private invoice URL and request its private API detail. Both should return 404. The original public link still works while signed out. The local review used Chrome mobile emulation. A physical phone check is part of deployment acceptance.

Continue to [crypto checkout](/docs/crypto-checkout).

## Price in a local currency

Choose an enabled **Pricing currency** when creating an invoice. The preview shows its price, conversion into USDT, customer charge and total. The exchange rate and fees are locked on issue. With Brazilian Portuguese selected, the amount field also accepts a decimal comma. Use the language control on any portal or public checkout page to change the display language.

## Choose the payment currency

At initial store setup, select **Set up without a TRON address** for a BTC, ETH, USDC or fiat-only store. You can add a TRON address later in Store settings.

Use **New invoice → Choose BTC, ETH, USDC or fiat** for a native-asset invoice. Prices and fees use the selected currency. Open **Asset invoices** to find the payment link again. For USDT, the current TRON form keeps its separate local-currency pricing option. A public invoice link keeps its currency after issuance.

# Working crypto checkout

A payable invoice reserves one unused address from its merchant's wallet. Two invoices for 10 tokens receive different addresses. Rillpay matches the network, contract and receiving address to the invoice. The wallet owner keeps its private keys.

## Set up a Nile test store

1. In a TRON wallet on **Nile**, prepare a sender with test TRX for energy and a balance of a six-decimal test token. Use a verified six-decimal TRC-20 contract or deploy the bundled `contracts/NileTestUSD.sol` to Nile. Its fixed supply belongs to the deployer. Confirm the network, contract address and decimals in a Nile explorer. Use store-controlled recipient addresses whose keys you have backed up.
2. Set `NILE_TEST_TOKEN` to that contract's Base58 address in the server environment. If your provider account requires a key, set `TRONGRID_API_KEY`. Rebuild cached configuration and restart long-running workers after changes. Find the numeric store ID under **Integrations**.
3. Import two different fresh receiving addresses. Run these commands after replacing the uppercase placeholders.

```sh
php artisan wallet:add STORE_ID nile FIRST_ADDRESS
php artisan wallet:add STORE_ID nile SECOND_ADDRESS
php artisan checkout:mode STORE_ID nile
php artisan schedule:work
```

4. Issue two 10 USDT invoices and open their links. Each displays **Nile testnet**, its exact token contract, a QR code for the address, the amount and a 30-minute payment window. Scan an address, select that contract in the wallet and enter the displayed amount. The QR encodes the address only.
5. Pay the first invoice with ten test tokens. Save the transaction ID. Keep the invoice open after the next monitor run. The public page checks status every 12 seconds while visible. Use Refresh payment status for an immediate check. A successful receipt from a solidified block is required. A wallet submission alone cannot settle an invoice.

## Acceptance and recovery

The first invoice must show **Paid** and a receipt. The second remains **Awaiting payment**. Run `php artisan gateway:monitor` twice, then check **Transactions** for one row for the network, transaction ID and log index. Confirm this result using the actual transaction in the Nile explorer before approving testnet checkout.

The monitor replays paginated confirmed history from issuance, including paid and expired invoices to find additional and late payments. A provider error leaves history available for retry. An empty pool blocks new issuance. Replenish it with unused addresses. To stop issuing payable invoices, run `php artisan checkout:mode STORE_ID preview`. Existing transfers continue to be monitored.

[TRON networks](https://developers.tron.network/docs/networks) · [Account transfer history](https://developers.tron.network/reference/get-trc20-transaction-info-by-account-address) · [Solidified execution receipt](https://developers.tron.network/reference/gettransactioninfobyid-1)

If customer charges apply, transfer the gross total displayed on the invoice. Two equal sale amounts must still have distinct receiving addresses. A platform fee statement has its own reserved treasury address and displays the remaining amount after a partial remittance.

## BTC, ETH, USDC and fiat test checkout

[Payment methods](/payment-methods) lists supported assets. [Asset invoices](/asset-invoices) creates a link in the actual payment currency. Choose Preview for a demonstration without depositing money. Each new invoice uses one asset and one network. Existing USDT/TRON invoices continue to use their original checkout.

| Asset | Test network or provider | Confirmation |
| --- | --- | --- |
| BTC | Bitcoin Signet, 8 decimals | Submit the transaction ID. The verifier sums matching outputs to the reserved address and checks the canonical block and six confirmations. |
| ETH | Ethereum Sepolia, 18 decimals | Submit the transaction hash for a direct native ETH transfer. The verifier checks the recipient, value, successful receipt and finalized block. |
| USDC | Ethereum Sepolia, 6 decimals | Submit the transaction hash. Only Transfer logs from the configured Circle test contract to the reserved recipient count. |
| USD, BRL, EUR, INR | Stripe test Checkout, 2 decimals | The server checks the stored Checkout Session, reference, test mode, currency, total and paid state. The return URL alone does not mark it paid. |

In **Administration → Payment methods**, add a newly generated public test address owned by the intended store. For BTC, use a lowercase Signet SegWit v0 or Taproot address. ETH and USDC use a shared Sepolia pool, with each address reserved once across both assets. ETH accepts direct native transfers. For USDC, use Circle's Sepolia contract `0x1c7D4B196Cb0C7B01d743Fbc6116a902379C7238`. Configure an HTTPS Sepolia node URL in `RILLPAY_SEPOLIA_RPC`. BTC reads the public Signet Esplora endpoint at mempool.space. No private wallet key is needed.

For fiat testing, put the merchant's Stripe test-mode secret in `RILLPAY_STRIPE_TEST_KEY` and bind it to that merchant's numeric store ID in `RILLPAY_STRIPE_TEST_STORE_ID`. Use a dedicated test account, an accurate `APP_URL`, and Stripe's test cards. A provider may limit currencies or amounts for an account. The administrator can disable a currency. The default installation has no provider credentials. Rebuild cached config after environment edits.

Run `php artisan schedule:work` or the normal Laravel scheduler. `php artisan gateway:monitor-assets` verifies submitted hashes and open fiat sessions. Unconfirmed claims are retried for seven days. Customers can resubmit an expired claim. Incorrect amounts and unrelated transfers leave the invoice awaiting payment. For acceptance, use two same-amount invoices, pay one on its assigned test network, run the monitor twice and compare the retained proof and the per-currency report. The new payment methods have no mainnet mode.

[Bitcoin Signet API](https://mempool.space/signet/docs/api/rest) · [Ethereum JSON-RPC](https://ethereum.org/en/developers/docs/apis/json-rpc/) · [Circle USDC contracts](https://developers.circle.com/stablecoins/usdc-contract-addresses) · [Stripe Checkout Sessions](https://docs.stripe.com/api/checkout/sessions)

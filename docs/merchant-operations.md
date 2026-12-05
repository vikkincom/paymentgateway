# Merchant operations

Open **Transactions** for the signed-in store. Each row identifies one confirmed transfer log with its network, amount, transaction ID, invoice reference and review outcome. All report times are UTC.

## Find a transfer and receipt

Paste the full transaction ID into search. A transaction can contain more than one transfer log. A settled row links to a printable customer receipt with the invoice, amount, transaction ID, block, log index and confirmation time. Its link works while signed out.

## Handle exceptions

Use **Open review queue** to find underpayments, overpayments, late transfers, transfers after a previous exception, and additional funds sent to a paid invoice. Confirm the amount and destination in the explorer. Document the agreed resolution and select **Close review**. This acknowledges the exception. It does not move money, issue a refund or mark a mismatched order paid. A previously settled invoice keeps its receipt after an additional transfer.

## Reconcile the report

Select **Export CSV** for the full store ledger. Search and queue filters apply to the on-screen list. Group the CSV by network and sum the received amount for every row. Sum settled rows for settled invoice value, and sum the fee column for assessed fees. These three totals match **Transactions** and the dashboard for the same data. Issued invoice volume also includes unpaid invoices.

## Acceptance check

On Nile, issue separate invoices and send one exact, one short and one excess transfer. Pay another after expiry. Search each transaction, verify its reason and open the exact payment's receipt. Export and reconcile the three totals. A second merchant's report must exclude these rows.

## Reconcile gross sales, fees and merchant net

The customer pays the USDT subtotal plus the published customer charge. A store processing fee is calculated on the subtotal. In **Transactions** and its CSV export, net equals confirmed settled sales less both fees. Receipts from short, late or excess sale payments remain available in the review queue. They accrue no fee while under review.

For a worked example, assume an administrator sets 5 BRL per USDT, a 2% customer charge plus 0.30 USDT and a 1% merchant processing rate. An invoice priced at 50 BRL has a subtotal of 10 USDT. The customer pays 10.50 USDT to the merchant's wallet. Rillpay earns 0.60 USDT and the merchant's net is 9.90 USDT. These example rates are not installation defaults.

Under **Platform fees**, open a statement reference to inspect its source sales. Use **Open statement checkout** to pay the remaining amount to the designated platform treasury. Keep the network, token contract and receiving address together when reconciling. Your payments of fee statements are excluded from merchant sales totals.

## Native asset history

In **Asset invoices**, confirmed test payments report gross, earned fees and merchant net per currency. A paid public link shows its transaction hash or confirmed Stripe test session. Never add BTC, ETH or fiat amounts together as a single sales total.

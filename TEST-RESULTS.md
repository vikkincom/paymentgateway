# Rillpay platform review results

Verified on the local Windows preview using Laravel 13.45.0, Vue 3.5.45, PHP 8.5.10 and MySQL 8.0.46. Production frontend assets are included in the source archive. New stores default to Test preview. Mainnet is disabled on the review installation.

| Milestone | Evidence from this review | Acceptance outside this installation |
| --- | --- | --- |
| V0.1 | Chrome issued a 10 USDT invoice, verified its copied URL, opened and refreshed it in a signed-out mobile context and checked private access from a second account. | Open the LAN customer URL on a physical phone on the same Wi-Fi. |
| V0.2 | The monitor consumed deterministic TRON history and solidified-receipt responses. Only the matching one of two equal invoices settled. Re-running the monitor left one log. Wrong-contract and failed receipts were ignored. The checkout browser fixture displayed the receiving-address QR and changed to Paid on a status update. | Provision a real Nile test-token contract and two merchant-controlled addresses. Make a funded Nile test transfer and retain the explorer transaction ID. |
| V0.3 | The MySQL suite checked transaction lookup, receipt eligibility, late/short/excess transfers, review closure, CSV isolation and exact decimal totals. | Reconcile the CSV with the live Nile acceptance transfer. |
| V0.4 | The API tests checked key scope, idempotency conflicts and revocation. The outbox retried a simulated HTTP 503, delivered the original signed event and stopped retrying after success. The plugin contract harness ran 16 checks including order correlation, signature, amount, network and duplicate-event handling. | Install the plugin in a USDT test shop with classic checkout and verify an order, stock and the retry after an actual shop outage. |
| V0.5 | Two merchants' confirmed 10 USDT invoices produced 0.125000 and 0.250000 USDT in assessed fees. The admin report returned 0.375000, while each merchant's CSV contained only that merchant's transfer. Additional tests covered administrator sign-in, denied merchant access to every admin route, account disabling and API denial, stale sessions, role changes, password changes, global issuance pause and resumption, receiving addresses, key revocation, exception review and notification retry. Chrome signed in with the local administrator and visited every console section. | Assign the designated platform administrator on the target installation. |
| V1.0 | The pilot gate refused disabled and non-allowlisted stores and amounts above the cap. Turning the flag off paused existing mainnet checkout instructions in tests. The health check detected missing and stale workers. During the earlier platform baseline check, a MySQL backup was restored into a separate MySQL instance. All nine tables were present and the original Northline Studio invoice retained its 10 USDT amount and Awaiting payment status. | Verify the merchant's wallet ownership, real SMTP alert delivery and recovery in the deployment environment. Run an authorized low-value mainnet payment only after those checks and the Nile and shop reviews. |

## Test runs

- PHPUnit passed 25 MySQL tests with 460 assertions.
- Chrome passed all six browser tests covering native-only store registration, BTC and BRL mobile preview links, the landing page calculator, persistent Portuguese and Hindi language selection, mobile layout, administrator sign-in and navigation, the signed-out mobile invoice flow, the checkout UI with a simulated status change, and all six guides with the plugin download.
- Standalone WooCommerce adapter suite passed 16 checks using local stand-ins for WordPress and WooCommerce. The signed notification path did not send external messages.
- Vite production build completed. The Compose configuration parsed with five services. The separate Docker Compose installation and Solidity compilation/deployment were not exercised.

## Pricing and treasury collection

- A 50 BRL sale at a manually configured 5 BRL per USDT produced a 10.000000 USDT subtotal. A 2% customer charge plus 0.30 yielded 10.500000 due. A 1% merchant processing fee yielded 9.900000 merchant net and 0.600000 total platform fees.
- The MySQL suite issued an itemized merchant fee statement, credited 0.200000 and 0.450000 in simulated confirmed transfers and replayed the final transfer. The ledger recorded 0.600000 collected and 0.050000 excess, with zero outstanding. Sale revenue and shop notifications counted the original sale once. An unrelated merchant could not read the statement breakdown.
- Editing or disabling the price currency preserved the issued quote and API replay. Tests also exercised invalid rates, duplicate currency codes, fixed USDT settlement and denied merchant access to pricing controls.
- Chrome checked the landing page at 1440, 390 and 320 pixels, fee calculator feedback and a Portuguese decimal-comma input. All 12 Portuguese and Hindi release guides returned successfully with their corresponding language. The signed-out 10 USDT preview invoice was verified locally.
- The review installation started with zero customer charges, USDT enabled and the live pilot disabled. Commercial rates in the tests were isolated to the test database. An actual funded payment to a platform treasury still needs separate acceptance.

## Native asset acceptance

BTC, ETH, USDC, USD, BRL, EUR and INR preview invoices were issued in the dedicated test database. The suite preserved one satoshi, one wei and one USDC base unit, rejected excess precision, and enforced store scope, API idempotency, method permissions, test address uniqueness and native-only store setup. A native-only store could add a TRON address later and issue USDT invoices.

Bitcoin test fixtures crossed the six-confirmation threshold. Sepolia fixtures included an unrelated recipient and a transfer log from another contract; only a finalized matching native transfer or Circle test-token transfer paid the corresponding invoice. Re-running the workers did not double-count fees. Stripe test-session fixtures covered an unpaid return, an amount mismatch, a verified paid session, and a repeated monitor run. The confirmed asset totals stayed separate from the USDT ledger.

The new network and card integrations were exercised with provider responses in tests. Funded Signet and Sepolia transfers, a merchant-owned Stripe test account, and independent wallet reconciliation remain external acceptance steps. New rails expose preview and sandbox modes only.

## Repeat the checks

Use the dedicated rillpay_testing MySQL database as described in README.md. Run php vendor/bin/phpunit --testdox and php tests/woocommerce-contract.php. From browser/ run npm ci and npm test with the native preview running. Follow docs/crypto-checkout.md, docs/store-integration.md and docs/live-pilot.md for external acceptance.

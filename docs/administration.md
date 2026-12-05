# Platform administration

Sign in at [/admin/login](/admin/login) with a platform administrator account. Administrators can work across every merchant and store. The merchant portal has an **Admin sign-in** link, and signed-in administrators can open **Administration** from the sidebar.

## Set up the first administrator

From the application folder, run the following command on the server. Enter a unique password at the hidden prompts. Replace the email with the address of the person who will operate the platform.

```sh
php artisan platform:create-admin owner@example.com
```

The command creates a new account. To grant the role to an existing registered user, use `php artisan platform:admin EMAIL`. To revoke it through the server console, use `php artisan platform:admin EMAIL --revoke`. On this computer, the local owner account has its own credentials outside the project source. Each new installation creates its own owner.

## Accounts and access

Open **Accounts** to find a registered user by name, email or store, including users without a store. Filter **Administrators** to see everyone who currently has platform access.

- To grant or remove administrator access, expand the named account's access control and confirm with your current password. Another administrator must make changes to your own role.
- **Disable account** blocks merchant sign-in and the store's API access. Re-enabling the account lets the merchant sign in again. Access changes invalidate prior sessions.
- **Change my administrator password** updates your password and invalidates other sessions for your account.

## Stores and checkout

Open **Stores**, select the store, then edit its issuance status and processing fee. Suspension blocks new invoices and API access. Changes to the fee apply to future invoices. For example, 125 basis points on 10 USDT assesses 0.125000 USDT.

Use **Receiving addresses** to provision a fresh merchant-controlled public TRON address for a specific network. Select **Checkout mode** after setting the Nile test token and adding a suitable address. Mainnet requires the deployment's approved store ID, pilot enable flag and per-invoice limit. **Merchant API** lets an administrator revoke an active key. The merchant can issue a replacement from Integrations.

In **Overview → Platform issuance**, pause or resume creation of new invoices across the portal and API. Existing payment links, monitoring, receipts and retries of already-issued API orders continue to work.

## Invoices, payments and delivery

Use **Invoices** to find an invoice by reference, store, description or status. **Payments** searches confirmed transfers by transaction ID or invoice. Open a settled receipt or filter **Open review queue** and record a resolution for an exception. Closing a review records an operator decision. Blockchain confirmation determines payment status.

**Notifications** shows the order reference, attempt count and delivery state. **Retry notification** schedules a failed event for the next worker run using its original event ID and payload. Delivered events and active attempts are ineligible for manual retry.

## Oversight and verification

**Overview** shows confirmed settlement and fees separately by network. **Worker health** shows the TRON monitor and notification worker heartbeat. **Audit history** can be searched by actor, action, store or detail and paged back through the retained records. Role changes, account access, store edits, wallet provisioning, review decisions, key revocations, retry requests and platform issuance changes create audit entries.

For acceptance, sign in with a merchant and confirm admin routes reject access. Repeat with an administrator, search both stores, and reconcile their settled fees to the platform total. In a disposable test installation, disable a merchant, try its existing session and API key, then re-enable it and sign in again. Test the platform pause with a new order and an idempotent retry. The automated admin browser check accepts RILLPAY_REVIEW_ADMIN_EMAIL and RILLPAY_REVIEW_ADMIN_PASSWORD for a dedicated local review administrator.

## Set prices and collect platform revenue

Open **Pricing & revenue**. Set a customer percentage, fixed USDT charge or both. These charges apply across new sale invoices. Set each store's processing fee in basis points in **Store controls**. Rates and fees are captured when invoices are issued. Replaying an existing order preserves its original quote.

Add a three-letter pricing currency, or edit its name, rate and availability. Enter **units of the quoted currency per USDT**. BRL, EUR, INR and USD start disabled. USDT is the fixed settlement currency. There is no external exchange-rate feed. Disabling a quotation currency affects new orders.

When a paid sale settles, **Earned** increases by its customer charge plus the merchant processing fee. The customer transfers the gross amount to the merchant's wallet. To collect, select **Issue fee statement** against unbilled sales in the appropriate store, network and token. Enter a fresh platform-controlled treasury address on that network. The address is reserved once. Store the treasury keys in your own wallet. Open the statement reference to see each included sale and how its fee was calculated.

The merchant opens **Platform fees** and pays the statement. Confirmed transfers reduce its outstanding balance. Partial remittances keep a balance due. Collections are capped at the statement amount and extra funds appear under **Excess received** for reconciliation. Fee statements accrue no further fees and never fulfill shop orders. Nile balances use test tokens. The mainnet pilot still requires approval and its configured cap.

## Native asset fees and controls

**Payment methods** controls new BTC, ETH, USDC, USD, BRL, EUR and INR invoices. The customer percentage from **Pricing & revenue** applies with a separate fixed fee in each asset. Each store's processing basis points apply to the native subtotal. Both percentage fees round down at the asset's precision. Fee settings and amounts are frozen at issuance. Disabling a method prevents new issuance.

Inspect confirmed test payments by currency, with gross, earned fees and merchant net. Merchant net deducts configured Rillpay fees. External card processor charges, blockchain transaction costs and bank payouts are reconciled separately. The native-asset ledger is independent of USDT statements. The new rails support test payments and do not remit live platform fees. The built-in USDT/TRON treasury collection flow continues to handle USDT sales. Configure fresh addresses by store number; Signet and Sepolia cannot use a TRON address. [Setup and verification](/docs/crypto-checkout).

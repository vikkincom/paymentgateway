# Live merchant pilot

Mainnet starts disabled. One explicitly approved store can issue capped mainnet invoices after the Nile payment, WooCommerce retry and recovery checks have passed. Record the reviewing operator, merchant, controlled address set, test evidence and approved amount before enabling the pilot.

## Readiness and recovery

1. Verify control and recovery of each fresh deposit address in the merchant's own wallet. Keep signing keys outside Rillpay. Confirm the mainnet USDT contract against [Tether's supported protocols](https://tether.to/en/supported-protocols/). The application pins that contract.
2. Run the Laravel scheduler continuously. `gateway:monitor` scans receipts and `gateway:deliver` sends pending notifications. Arrange an independent monitor to run `php artisan gateway:health` and page the operator on a nonzero exit or missing heartbeat. It detects stale workers and repeated webhook failures. Configure RILLPAY_ALERT_EMAIL and the MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD and MAIL_FROM_ADDRESS settings for SMTP. Run php artisan gateway:alert-test and verify delivery at the operator inbox. Repeated identical health alerts are limited to one every 30 minutes. The independent heartbeat monitor also covers a stopped scheduler.
3. In a private backup directory, run `php scripts/recovery.php backup FILE.sql`. Preserve its SHA-256 digest and the server's APP_KEY separately in protected storage. The dump includes credential records. Use encrypted storage and tightly controlled access. MySQL 8 client tools must be on PATH or in MYSQL_BIN_DIR. On Docker, run the command from a host with MySQL client access to the database.
4. On an isolated restore server, create an empty database named `rillpay_restore_drill`, grant the restore account access, verify the backup digest, then run `php scripts/recovery.php restore FILE.sql rillpay_restore_drill`. The tool refuses a populated destination. Point an isolated copy of the app at the restored schema with the correct APP_KEY. Compare invoice references, event IDs, settled amounts and fees. Keep delivery disabled in the recovery environment until cutover to avoid sending historical callbacks.

## Activate the approved store

Set `RILLPAY_PILOT_ENABLED=true`, `RILLPAY_PILOT_STORE_ID` and a positive `RILLPAY_PILOT_MAX_USDT` in the deployment environment. The default per-invoice limit is 10 USDT. Use a public HTTPS APP_URL and secure session cookies. Refresh cached configuration and restart workers. Import merchant-controlled addresses with `php artisan wallet:add STORE_ID mainnet ADDRESS`, then run `php artisan checkout:mode STORE_ID mainnet`. Keep Nile and mainnet records separate.

## Pilot acceptance and stop procedure

With specific authorization, issue one invoice within the approved limit and transfer the agreed low amount to its assigned merchant address. Compare the wallet balance change, solidified transaction and log, invoice, receipt, shop order, CSV and assessed fee. Save the reference, transaction ID and operator sign-off. Approve broader use only after reconciliation.

To pause, set the pilot flag to false, refresh configuration and return the store to preview. Outstanding mainnet checkout pages show the pause when refreshed. Monitoring must continue for transfers that were already sent. Rillpay cannot reverse blockchain transfers. Escalate unexpected funds through the review queue.

Before approving platform fee collection in a pilot, verify custody of the designated treasury receiving addresses, the operator's currency rates, the customer fee disclosure and the merchant processing agreement. Reconcile sale receipts, billed fees and actual treasury remittances separately. Document the current rates with the pilot evidence.

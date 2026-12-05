# Rillpay merchant gateway

Rillpay is an independent Laravel 13.45.0, Vue 3.5.45 and MySQL merchant gateway. New stores start in Test preview. Provision a six-decimal Nile token and store-controlled deposit addresses to enable test checkout. Mainnet requires a separate approval, one allowed store and an invoice limit.

## Guides by version

Open /docs on the running portal or read the same guides in this archive. For the platform console, visit /admin/login. A fresh installation can create an owner with php artisan platform:create-admin EMAIL and enter a password at the hidden prompts.

| Version | Guide | Review outcome |
| --- | --- | --- |
| V0.1 | [Merchant portal](docs/merchant-portal.md) | Public 10 USDT preview and merchant isolation |
| V0.2 | [Working crypto checkout](docs/crypto-checkout.md) | Two equal invoices, one confirmed transfer, repeat scan |
| V0.3 | [Merchant operations](docs/merchant-operations.md) | Search, receipts, exceptions and CSV reconciliation |
| V0.4 | [API and WooCommerce](docs/store-integration.md) | Store keys, signed retries and one-time order completion |
| V0.5 | [Administration](docs/administration.md) | Cross-store supervision, fees and audit events |
| V1.0 | [Live pilot](docs/live-pilot.md) | Allowlisted merchant, recovery, alerting and an authorized transfer |

An existing installation can run php artisan migrate and npm ci followed by npm run build. The forward migration preserves older invoices as previews. For a native payable checkout, run php artisan schedule:work in another process. The Compose configuration includes a scheduler service. The installable WooCommerce ZIP is under public/downloads. Rebuild it with php scripts/package-plugin.php after editing its source.

The dashboard shows the total value of the signed-in store's issued invoices and daily invoice counts over 7 or 30 days. Search the invoice register by description or reference. While drafting an invoice, the customer preview displays the amount and description as you type.

## Start with Docker Desktop

Install Docker Desktop with Compose v2 and Node.js 22.12 or later. Open a terminal in the extracted project folder and run:

    node setup.mjs
    docker compose up -d --build
    docker compose logs app

The first build downloads the images and dependencies. Wait for the app log to show that the server is listening, then open http://127.0.0.1:8817/register. Local credentials and the encryption key are generated into .env once. MySQL uses a dedicated volume and has no host port. To stop the preview while retaining data, use docker compose down.

## Issue the 10 USDT sample

Register a merchant. Enter a store name and a public TRON receiving address. You may use T9yD14Nj9j7xAB4dbGeiX9h8unkKHxuWwb as a checksum-valid test fixture. Never send funds to that address. Open New invoice, enter “Design consultation” and “10”, and select Issue test invoice. Open the public page or copy the payment link.

For an immediately populated demonstration, run:

    docker compose exec app php artisan demo:invoice

The command prints a unique local login for each of two merchants plus the customer URL. The first merchant owns the invoice. The second starts without a store. Each invocation creates a fresh demonstration. Keep the account credentials on the review computer.

## Open the customer page on a phone

Connect the phone and computer to the same private Wi-Fi network. Find the computer's LAN IPv4 address with ipconfig on Windows. Edit .env and set PREVIEW_BIND to that address and APP_URL to its HTTP URL with port 8817. For example, a computer at 192.168.1.24 would use:

    PREVIEW_BIND=192.168.1.24
    APP_URL=http://192.168.1.24:8817

Restart with docker compose up -d --force-recreate app. Open the portal at the LAN URL on the computer and copy the payment link again. Open the link in a private browser tab on the phone, then refresh it. The customer should see the same store, reference, description, amount, network and status on both visits. If Windows asks about port 8817, allow access on the private network only. On plain HTTP the Copy link control can show a selectable link. To restore computer-only access, remove PREVIEW_BIND, restore APP_URL and recreate the app service.

## Native Laravel and Herd setup

Use PHP 8.4.1 or later with Laravel's required PHP extensions and pdo_mysql, Composer 2, MySQL 8 and Node.js 22.12 or later. Create an independent MySQL database named rillpay_v01 and grant a local application user permission on that database. From the project folder:

    node setup.mjs

Edit DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env to match your database. Then run:

    composer install
    npm ci
    npm run build
    php artisan migrate
    php artisan serve --host=127.0.0.1 --port=8817

Herd users can instead run herd link rillpay from the project folder and use the domain Herd displays. Set APP_URL to the same origin. To rebuild during frontend development, run npm run watch. For a phone review with the native server, bind artisan serve to the computer's private LAN IP and use that origin for APP_URL.

## Acceptance tests

The PHP suite uses a separate MySQL test database. The Compose profile provisions it with temporary storage. From the project root run:

    docker compose --profile test run --build --rm tests

For a native run, prepare a dedicated disposable rillpay_testing database and .env.testing with its connection details and an app key. The suite refreshes that database. Run composer test. The suite checks authentication, allowed public fields, refresh, immutable invoice snapshots, direct private routes, cross-merchant writes, Base58Check validation, exact six-place amounts and repeat submissions.

The browser test creates two fresh merchant accounts on the running preview. It issues the 10 USDT invoice through the form and loads the link twice in a new signed-out 390 × 844 browser context. To run it:

    cd browser
    npm ci
    npx playwright install chromium
    npm test

Set PLAYWRIGHT_CHANNEL=chrome to use an installed Google Chrome. Use PREVIEW_URL to target another local origin. Browsers that require Linux system packages can use npx playwright install --with-deps chromium. See TEST-RESULTS.md for the verification completed during this handoff.

## Developer notes

- The web and private JSON routes use Laravel's session guard and CSRF middleware. Dashboard lists and individual private records are resolved through the authenticated merchant's store.
- Store upserts and invoice issuance use transactions. The store row is locked while an invoice snapshots its settings. A request_key UUID is required when issuing an invoice. Replaying the same request returns the original invoice. Reusing it for a different amount or description returns HTTP 409.
- Amounts are decimal strings with up to 14 whole digits and six fractional digits. MySQL stores DECIMAL(20,6). Clients must submit amount as a JSON string.
- GET /i/{token} is a read-only customer link with 32 random bytes encoded in lowercase hex. Preview invoices omit the receiving address. Payable invoices include their assigned public address, exact contract, chain and expiry. Public views exclude merchant email, internal IDs and request keys.
- Run php tests/woocommerce-contract.php to check the actual plugin callbacks against local WordPress and WooCommerce adapters. TEST-RESULTS.md distinguishes these checks from external acceptance.

## Pricing, platform revenue and languages

Open the public homepage at `/` for the fee calculator and merchant registration. In **Administration → Pricing & revenue** (`/admin/revenue`), set the customer percentage, fixed USDT charge, currency names, rates and availability. Use **Stores → Store controls** for the merchant processing percentage. The customer charge initially defaults to zero. Only USDT starts enabled. Enter a rate before enabling any other pricing currency. All wallets settle in the six-decimal token specified on the invoice.

Open **Platform fees** (`/billing`) as a merchant to reconcile fee balances, inspect the source sales for a statement and open its payment link. A treasury receiving address is needed when issuing a statement. See the [administration guide](docs/administration.md) for collection and the [merchant operations guide](docs/merchant-operations.md) for a worked example.

The language menu supports English, Brazilian Portuguese and Hindi across the public and signed-in interface. Every version has a localized operating guide and a link to the full English technical reference. Run `php artisan migrate --force` on an existing installation before serving the new assets. Existing invoices retain their original values.

## Multi-asset test checkout

Visit `/payment-methods`, issue a native invoice at `/asset-invoices` and configure enabled methods, asset-specific charges and store test addresses at `/admin/assets`. Supported additions include BTC on Signet, ETH and USDC on Sepolia, and Stripe card tests in USD, BRL, EUR and INR. Run migrations and rebuild Vue on upgrade. Follow [test rail setup](docs/crypto-checkout.md) before enabling sandbox payments. All native amounts are stored as exact decimals, and no external rate is used when pricing in the settlement asset.

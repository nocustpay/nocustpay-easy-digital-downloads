# NoCustPay for Easy Digital Downloads

Accept crypto payments in Easy Digital Downloads through NoCustPay. Licence GPL-2.0-or-later. Slug `edd`.

## Requirements

- WordPress 6.7+
- Easy Digital Downloads 3.x (written against 3.7.3)
- PHP 8.0+ (no `ext-curl` needed: API calls go through the WordPress HTTP API)

## Install

Inside this folder:

```bash
composer install --no-dev --optimize-autoloader
```

Zip the folder so the zip holds one top-level folder named `nocustpay-for-easy-digital-downloads` with `nocustpay-for-easy-digital-downloads.php`, `src/`, `assets/`, `vendor/` and `readme.txt` inside it (leave out `README.md`, `CHANGELOG.md`, `composer.json`, `composer.lock` and any `.DS_Store`; they are not needed at runtime). Upload the zip under Plugins > Add New > Upload Plugin, activate it, then open Downloads > Settings > Payments > NoCustPay and tick NoCustPay under General > Enabled gateways. To show the NoCustPay logo at checkout, also tick NoCustPay under General > Payment Method Icons.

## Configure

| Setting | Notes |
|---|---|
| Title / Description | default `Crypto (USDT, USDC, ETH, BTC)` / `Pay with crypto through NoCustPay.`; the title is the checkout label |
| API key | needs `payments:read` and `payments:write`; the field is never filled back in, leave blank to keep the saved key |
| Webhook signing secret | from the Webhooks page of the NoCustPay dashboard; same masking |
| Sandbox mode | off by default; uses the NoCustPay sandbox API (simulated payments) with your sandbox API key and webhook secret |
| Webhook URL | read-only, `/wp-json/nocustpay/v1/ipn` |
| Debug log | off by default; written to the EDD debug log |

API failures are always recorded as EDD gateway errors (Downloads > Tools > Logs) and also show an admin notice until the settings are saved. The gateway is hidden for currencies NoCustPay does not support.

## Data sent to NoCustPay

When a customer pays: name and email, order total and currency, `Order #<id> - <store name>`, the external id `edd-<site>-<order id>-<amount>-<currency>` (if NoCustPay returns an expired or cancelled session for it, a new one is created with `-<unix time>` appended; a session that is already paid, overpaid or underpaid sends the customer to the return route instead, and one created before the order is replaced like an expired one), and metadata `{"platform": "edd", "order_id": "<id>", "plugin_version": "1.0.0", "site": "<fingerprint>"}` plus the return and webhook URLs. `site` is `Site::fingerprint(home_url('/'))` (first 16 hex characters of the SHA-256 of the normalised home URL); the webhook and the return ignore sessions whose `site` differs, so another store on the same NoCustPay account cannot touch these orders. The API key accompanies every request.

## How an order is confirmed

`POST /wp-json/nocustpay/v1/ipn` (signed webhook) and `GET /wp-json/nocustpay/v1/return?session_id=…` (customer return) both call `OrderConfirmer`, which uses EDD's own order API:

- **Paid or overpaid:** when the amount and currency match, the session id is stored with `edd_set_payment_transaction_id()` and the order is set to `complete` with `edd_update_order_status()`. If EDD refuses the completion, the id is released and a note says so. A mismatch only adds a note.
- **Underpaid:** the order goes `on_hold` with a note.
- **Expired or cancelled:** a `pending` order goes `failed`, as EDD does for failed payments; any other order only gets a note.
- **Pending:** nothing changes, and the success page shows EDD's "Your purchase is processing" page.

An order in one of EDD's complete statuses, or one that already holds the session id as a transaction, is not changed again, so the webhook and the return can both arrive in any order. Both run inside a MySQL `GET_LOCK('nocustpay_<platform>_<order>', 10)` lock, so a webhook and a return racing each other apply the payment once; a webhook that cannot get the lock, or that fails while processing, is logged and answered `500` so NoCustPay retries it. The return URL carries the order id and its payment key, which must match.

## Testing

Turn on Sandbox mode and use your NoCustPay sandbox API key and webhook secret, or test against the live API with a live key. NoCustPay must reach the store to deliver webhooks, so run the store behind ngrok:

```bash
ngrok http 8080
```

Set the WordPress Address and Site Address (Settings > General) to the ngrok URL before checking out, so the return and webhook URLs the plugin sends are public.
The plugin binds every checkout session to a fingerprint of the site address (scheme and host), so keep that address the same for the life of a session: a session created under one address is ignored under another. When testing with ngrok, use the ngrok URL consistently for the whole checkout and webhook round trip.

## To verify on a live EDD

- Hook `edd_settings_gateways-nocustpay_sanitize` keeps a blank secret field from clearing the saved value, and the `hook` field type renders and saves correctly.
- EDD session (`edd_set_purchase_session`, `edd_empty_cart`) works from the REST return route, so the success page shows the receipt.
- The `edd_nocustpay_cc_form` description paragraph renders when the gateway is selected via AJAX.
- Paid order email and download delivery fire once on `complete`.

## Releasing

`.github/workflows/release.yml` builds the zip and publishes it to the CDN (`https://cdn.nocustpay.com`).

1. Bump the version in the plugin's own files and add a `## <version>` section to `CHANGELOG.md`; the workflow stops without it.
2. Push a tag `v<version>`, for example `v1.0.1`. The workflow uploads `plugins/edd/<version>/edd-<version>.zip` (never overwritten), refreshes `plugins/edd/latest/edd.zip` and this plugin's entry in `plugins/manifest.json`, and creates a GitHub release with the zip and the changelog section.

To check a build first, run the workflow by hand (Actions > release > Run workflow) with a version; "Dry run" is on by default. The `cdn` environment holds the bucket secrets `S3_ENDPOINT`, `S3_BUCKET`, `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY`, and the variable `S3_REGION`.

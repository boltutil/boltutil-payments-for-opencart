# BoltUtil Payments for OpenCart — USDT & USDC Crypto Payment Gateway

[English](README.md) · [简体中文](README.zh-CN.md)

[**Join the BoltUtil Developers community on Telegram**](https://t.me/boltutil_developers)

![BoltUtil Payments for OpenCart — accept USDT and USDC](marketplace/assets/banner-710x380-wordpress-style.png)

**Accept USDT and USDC payments in your OpenCart store for digital products, software, gift cards and e-commerce orders.**

BoltUtil Payments for OpenCart is a free, open-source, non-custodial stablecoin payment extension. Customers choose a token and network, pay through [BoltUtil Hosted Checkout](https://boltutil.com/), and their payment is sent directly to your configured receiving wallet. Signed webhooks and an authenticated payment lookup update the native OpenCart order after confirmed settlement.

[![Release](https://img.shields.io/badge/release-1.0.0-blue)](https://github.com/boltutil/boltutil-payments-for-opencart/releases/tag/v1.0.0)
[![License](https://img.shields.io/badge/license-GPL--3.0-green)](LICENSE)
[![Tokens](https://img.shields.io/badge/stablecoins-USDT%20%7C%20USDC-teal)](#supported-stablecoins-and-networks)

[**Download v1.0.0**](https://github.com/boltutil/boltutil-payments-for-opencart/releases/tag/v1.0.0) · [OpenCart Marketplace](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=52652) · [Developer documentation](https://boltutil.com/developer-docs) · [Pricing](https://boltutil.com/pricing) · [Support](mailto:support@boltutil.com)

> **Release 1.0.0:** tested on OpenCart 4.1.0.4 / PHP 8.3. A real 1 USDT ERC20 payment was confirmed, the signed webhook was delivered successfully, and the native order was completed exactly once in a private development store. The browser return issue found in that test was corrected and verified against the existing paid order; test your own configuration before accepting customer payments.

## Why BoltUtil?

| Feature | Benefit |
| --- | --- |
| Non-custodial payments | Receive funds directly in your merchant wallet; no wallet private key or seed phrase required by the extension. |
| USDT and USDC | Six networks, up to eleven token/network combinations. |
| Hosted crypto checkout | Customers select a route and use a supported wallet connection or QR/manual transfer. |
| Native order settlement | Signed webhook and merchant-authenticated payment verification before updating native order history. |
| Unified merchant UI | Guided setup, grouped token/network switches, copyable callback URL and payment status mapping. |
| Secure return | Signed, expiring receipt link bound to the order, even when cross-site return loses the browser session. |
| Free open-source module | No paid extension licence. BoltUtil service fees/quotas and blockchain fees are separate. |

## Screenshots

### Merchant setup

The extension adds a guided setup and payment settings page to the native OpenCart admin while preserving the existing administration interface.

![OpenCart BoltUtil payment gateway four-step setup guide](marketplace/screenshots/01-setup-guide.jpg)

![OpenCart API key and webhook signing secret configuration, with private details omitted](marketplace/screenshots/02-connection-settings.jpg)

### Choose accepted tokens and networks

USDT and USDC are grouped separately, with clear network labels and switches. Enable only the routes you have configured in your merchant account.

![OpenCart USDT and USDC payment networks: TRC20, ERC20, BEP20, Polygon, Solana and Base](marketplace/screenshots/03-payment-networks.jpg)

### Hosted checkout

Customers review the exact amount, token and receiving network. Supported connected wallets prefill payment details for customer approval; QR/manual transfer is also available. Always verify the token, network, address and amount.

<p align="center">
  <img src="marketplace/screenshots/05-hosted-checkout-wallet.jpg" alt="BoltUtil hosted stablecoin checkout with supported wallet connection" width="47%">
  <img src="marketplace/screenshots/06-hosted-checkout-manual.jpg" alt="BoltUtil hosted crypto checkout with QR and manual transfer" width="47%">
</p>

Hosted checkout screenshots are illustrative demo states, not live payment requests. Do not scan or pay a screenshot.

### Verified payment receipt

The actual OpenCart development-store receipt from the verified ERC20 USDT payment, rendered after the return-page fix. No sensitive receiving details or signed receipt URL are displayed in this screenshot.

<p align="center"><img src="marketplace/screenshots/payment-confirmed.jpg" alt="OpenCart payment confirmed receipt after real ERC20 USDT settlement" width="62%"></p>

## Supported stablecoins and networks

| Blockchain network | USDT (Tether) | USDC |
| --- | --- | --- |
| TRON (TRC20) | USDT | Not supported |
| Ethereum (ERC20) | USDT | Native USDC |
| BNB Smart Chain (BEP20) | USDT | Binance-Peg USDC |
| Polygon PoS | USDT | Native USDC |
| Solana | USDT | Native USDC |
| Base | Bridged USDT | Native USDC |

Available routes depend on the merchant's active wallets, BoltUtil capabilities and enabled gateway settings. Token variants are not interchangeable. BNB Smart Chain (BEP20) can be a practical starting point for low network fees; actual fees depend on network conditions.

## Installation

1. Download the [versioned release](https://github.com/boltutil/boltutil-payments-for-opencart/releases/tag/v1.0.0) or the [Marketplace package](https://www.opencart.com/index.php?route=marketplace/extension/info&extension_id=52652). Back up your staging store and database.
2. Extract the distribution ZIP to get **`boltutil.ocmod.zip`**. Do not rename it or use GitHub's automatically generated source ZIP as the installer.
3. In the OpenCart admin, go to **Extensions → Installer**, upload the ZIP and install it.
4. Go to **Extensions → Extensions**, select **Payments**, install **BoltUtil Payments**, then open its settings.
5. Configure the gateway and perform a full staging payment before launch. No OpenCart core files need to be replaced.

### System requirements

- OpenCart **4.1.0.4** with PHP 8.3 was tested; other releases have not completed native acceptance. OpenCart 3.x is not supported.
- PHP OpenSSL and cURL with TLS verification; transactional OpenCart database and writable private storage.
- HTTPS storefront with publicly reachable callback route; keep administrative routes protected.
- Active BoltUtil merchant account and receiving wallet(s).
- Default store, USD base currency and USD checkout, full single orders with cent precision. Recurring subscriptions, multi-store, non-USD conversion and automatic refunds are unsupported.

## Configure in five steps

1. **Register** at [boltutil.com](https://boltutil.com/).
2. **Set up receiving wallets and API access.** Create a live API key (`bt_live_…`); add active receiving wallets for the networks you want. Never share recovery phrases or private keys.
3. **Configure signed webhooks.** Copy the generated callback URL from the OpenCart payment settings into your merchant dashboard. For example:

   ```text
   https://shop.example.com/index.php?route=extension/boltutil/payment/boltutil.webhook
   ```

   Paste the active webhook signing secret (`whsec_…`) into the gateway. A public HTTPS endpoint must accept the callback POST; a configured URL alone does not prove reachability. Use a dedicated merchant configuration where other integrations have separate webhook destinations.
4. **Select routes and native statuses.** Enable the token/network combinations that have active receiving wallets. Set a **non-fulfilling pending status** and appropriate **Processing/Complete** paid status. Use Complete only when verified payment should release fulfillment, including digital downloads. Enable the gateway and save.
5. **Test one full USD order.** Verify exact amount, hosted checkout, transaction confirmation, callback response, order history and customer return. Test with a dedicated staging merchant before enabling live sales.

## Customer payment flow

1. Customer chooses **Stablecoins (USDT & USDC)** at checkout.
2. The BoltUtil selector shows the enabled token/network combinations, grouped by currency.
3. The customer chooses a route and continues to hosted checkout.
4. After payment creation, the route is locked. If customers want to change it, wait until the existing attempt expires and reconcile its status before starting another payment. An expired order can still have a late transfer; do not pay twice.
5. The customer connects a supported wallet or transfers the exact returned token amount manually.
6. BoltUtil verifies blockchain settlement and sends a signed webhook. OpenCart validates the webhook and independently queries the payment before native order history is updated.
7. The order receipt shows payment confirmation only when the verified result was durably applied. Returning from checkout by itself does not settle an order.

## Security and operations

- API key and webhook secret are encrypted using AES-GCM; back up the private `boltutil-master.key` separately, with owner-only permissions. Leaving stored credential fields blank retains them.
- Timestamped raw-body signature verification, independent authenticated lookup, order/amount/token/network binding and native order-status checks are required before fulfillment.
- Immutable intents and stable idempotency keys prevent duplicate payment creation during retry; unresolved payments require reconciliation. An uncertain APPLYING record is not blindly replayed.
- A valid signed return proof is bound to an order, customer, store and payment intent; it cannot confirm a pending payment. No global SameSite cookie policy changes are required.
- Respect native OpenCart processing and fulfillment configuration. This is a payment gateway, not a shipping, provisioning or automatic refund module.
- Do not drop the intent table or private key while orders or encrypted settings are needed. Resolve pending payments before disabling/uninstalling.
- Never post credentials, private checkout/receipt URLs or customer data in issues. See [SECURITY.md](SECURITY.md).

## Development and release validation

```sh
sh tools/test.sh
sh tools/package.sh
```

The offline suite covers 51 core checks including all 11 routes, duplicate callbacks, wrong amount/network, unauthorized payment, uncertain native fulfillment, signed return proof and credential encryption. All five Twig templates compiled; route grouping, locked route, pending receipt and confirmed receipt rendering checks passed on the OpenCart 4.1.0.4 development installation. Not every chain or store configuration has been tested with real funds. See the [acceptance checklist](docs/ACCEPTANCE.md) for remaining deployment-specific checks.

The GitHub release contains the same installer published to OpenCart Marketplace, with SHA-256 checksums. GPL-3.0; see [LICENSE](LICENSE). OpenCart, USDT, USDC and network names belong to their respective owners; no endorsement is implied.

## Other BoltUtil integrations

- [WooCommerce](https://github.com/boltutil/boltutil-payments-for-woocommerce)
- [WHMCS](https://github.com/boltutil/boltutil-payments-for-whmcs)
- [Developer API and MCP](https://boltutil.com/developer-docs)

Questions? [BoltUtil Developers](https://t.me/boltutil_developers) · [support@boltutil.com](mailto:support@boltutil.com)

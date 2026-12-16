# LiqPay Payment Module for Magento 2

Magento 2 module that adds [LiqPay](https://www.liqpay.ua) as a payment method. The customer is redirected to the LiqPay checkout page, and the order status is updated from LiqPay server callbacks.

## Requirements

- Magento 2.4.x (Open Source or Adobe Commerce)
- PHP ^8.1
- A LiqPay merchant account with a public key and a private key

## Installation

### Composer (from GitHub)

The package is installed directly from the GitHub repository (it is not published on Packagist):

```bash
composer config repositories.liqpay vcs https://github.com/PrivatBank/liqpay-plugin-magento
composer require privatbank/liqpay-plugin-magento
bin/magento module:enable LiqpayMagento_LiqPay
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f
bin/magento cache:flush
```

### Manual

1. Copy the module into your Magento root:

   ```bash
   cp -r app/code/LiqpayMagento <magento-root>/app/code/
   ```

2. Enable the module:

   ```bash
   bin/magento module:enable LiqpayMagento_LiqPay
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy -f
   bin/magento cache:flush
   ```

## Configuration

Go to **Stores → Configuration → Sales → Payment Methods → LiqPay**.

| Field | Description |
|-------|-------------|
| Enabled | Turns the payment method on or off. |
| Test Mode | Sends payments in LiqPay sandbox mode. |
| Title | Payment method name shown at checkout. |
| Public Key | Public key from the LiqPay merchant account. |
| Private Key | Private key from the LiqPay merchant account. Stored encrypted. |
| Payment from Applicable Countries / Specific Countries | Restricts the method to selected countries. |
| Order Description | Payment description. The `{order_id}` placeholder is replaced with the order number. |
| Server Callback URL Override | For local testing through a tunnel (smee.io, ngrok). Leave empty in production. |

## How it works

1. At checkout the customer selects LiqPay and places the order.
2. `liqpay/checkout/form` builds a signed payment form and sends the customer to LiqPay.
3. After payment, the customer returns through `liqpay/result`.
4. LiqPay notifies the store through the REST endpoint `POST /rest/V1/liqpay/callback`. The module verifies the signature and updates the order and payment status.

## Project structure

```
app/code/LiqpayMagento/LiqPay/
├── Api/          Callback service interface
├── Block/        Payment form block
├── Controller/   Checkout form, result and callback controllers
├── Helper/       Configuration helper
├── Model/        Payment method, callback handling, order status resolution
├── Sdk/          LiqPay SDK
├── etc/          Module, DI, admin config, routes, webapi, CSP
├── i18n/         Translations (uk_UA)
└── view/         Checkout JS components and templates
```

## Security

- The callback signature is verified with the private key before any order is changed.
- The private key is stored encrypted in the Magento configuration.
- Report vulnerabilities privately to the maintainers. Do not open public issues for them.

## Releases

This repository is a read-only mirror. Each release is published as a single snapshot commit with a matching tag and GitHub release. Please report problems through GitHub issues.

## License

Licensed under the [Apache License 2.0](LICENSE). See [NOTICE](NOTICE) for third-party attributions.

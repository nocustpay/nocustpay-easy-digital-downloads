# NoCustPay for Easy Digital Downloads

## Description

Accept crypto payments (USDT, USDC, ETH, BTC) in Easy Digital Downloads through NoCustPay. Customers pay on the NoCustPay checkout, and the order is marked complete once NoCustPay confirms the payment. You can test everything in sandbox mode first.

## Requirements

- WordPress 6.7 or newer
- Easy Digital Downloads 3.x
- PHP 8.0 or newer
- A NoCustPay account with an API key (`payments:read` and `payments:write`) and a webhook signing secret

## Installation

1. Download `edd-<version>.zip` from the [latest release](https://github.com/nocustpay/nocustpay-easy-digital-downloads/releases/latest). It is ready to install, with nothing to build; the "Source code" archives are not.
2. In WordPress, open **Plugins > Add New > Upload Plugin**, upload the zip and activate it.
3. Open **Downloads > Settings > Payments > NoCustPay** and paste your API key and webhook signing secret from the NoCustPay dashboard.
4. Under **Downloads > Settings > Payments > General**, tick NoCustPay in **Enabled gateways** (and in **Payment Method Icons** to show its logo at checkout), then save.

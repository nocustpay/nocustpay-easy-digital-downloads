<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use NoCustPay\Client;
use NoCustPay\Http\WordPressTransport;
use NoCustPay\Site;

final class Settings
{
    public const TITLE = 'nocustpay_title';
    public const DESCRIPTION = 'nocustpay_description';
    public const API_KEY = 'nocustpay_api_key';
    public const WEBHOOK_SECRET = 'nocustpay_webhook_secret';
    public const SANDBOX = 'nocustpay_sandbox';
    public const DEBUG = 'nocustpay_debug';
    public const DEFAULT_TITLE = 'Crypto (USDT, USDC, ETH, BTC)';
    public const DEFAULT_DESCRIPTION = 'Pay with crypto through NoCustPay.';

    public function title(): string
    {
        return $this->text(self::TITLE, self::DEFAULT_TITLE);
    }

    public function description(): string
    {
        return $this->text(self::DESCRIPTION, self::DEFAULT_DESCRIPTION);
    }

    public function isDebug(): bool
    {
        return (bool) edd_get_option(self::DEBUG, false);
    }

    public function isSandbox(): bool
    {
        return (bool) edd_get_option(self::SANDBOX, false);
    }

    public function webhookSecret(): string
    {
        return $this->text(self::WEBHOOK_SECRET, '');
    }

    public function siteFingerprint(): string
    {
        return Site::fingerprint(home_url('/'));
    }

    public function client(): Client
    {
        return Client::make($this->text(self::API_KEY, ''), $this->isSandbox())->withTransport(new WordPressTransport());
    }

    private function text(string $key, string $default): string
    {
        $value = edd_get_option($key, '');

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }
}

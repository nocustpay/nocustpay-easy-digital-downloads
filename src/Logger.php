<?php

declare(strict_types=1);

namespace NoCustPayEdd;

final class Logger
{
    private const TITLE = 'NoCustPay Crypto';

    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    public function error(string $message): void
    {
        edd_record_gateway_error(self::TITLE, $message);
    }

    public function debug(string $message): void
    {
        if (! $this->settings->isDebug()) {
            return;
        }

        edd_debug_log(self::TITLE . ': ' . $message, true);
    }
}

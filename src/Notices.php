<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use NoCustPay\Exception\AuthenticationError;
use NoCustPay\Exception\InsufficientBalance;
use NoCustPay\Exception\NoCustPayException;
use NoCustPay\Exception\ValidationError;

final class Notices
{
    private const OPTION = 'nocustpay_edd_admin_notice';

    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function report(NoCustPayException $exception): void
    {
        $this->logger->error(sprintf('%s: %s', basename(str_replace('\\', '/', get_class($exception))), $exception->getMessage()));

        if ($exception instanceof ValidationError) {
            return;
        }

        update_option(self::OPTION, $this->messageFor($exception), false);
    }

    public function clear(): void
    {
        delete_option(self::OPTION);
    }

    public function render(): void
    {
        $message = get_option(self::OPTION, '');
        if (! is_string($message) || $message === '' || ! current_user_can('manage_shop_settings')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
            esc_html__('NoCustPay:', 'nocustpay-for-easy-digital-downloads'),
            esc_html($message)
        );
    }

    private function messageFor(NoCustPayException $exception): string
    {
        if ($exception instanceof InsufficientBalance) {
            return __('Your NoCustPay balance is too low; top up to keep accepting crypto.', 'nocustpay-for-easy-digital-downloads');
        }

        if ($exception instanceof AuthenticationError) {
            return __('NoCustPay rejected the API key. Check the key and its payments:write and payments:read permissions.', 'nocustpay-for-easy-digital-downloads');
        }

        return __('NoCustPay could not be reached or returned an error. Check the gateway errors under Downloads > Tools > Logs.', 'nocustpay-for-easy-digital-downloads');
    }
}

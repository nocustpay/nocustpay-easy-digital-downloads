<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use RuntimeException;

final class OrderLock
{
    private const TIMEOUT_SECONDS = 10;

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function run(string $orderId, callable $callback)
    {
        global $wpdb;

        $name = 'nocustpay_' . Ipn::SLUG . '_' . $orderId;
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::TIMEOUT_SECONDS)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ((string) $acquired !== '1') {
            throw new RuntimeException(sprintf('Order %s is locked by another NoCustPay update', $orderId));
        }

        try {
            return $callback();
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }
    }
}

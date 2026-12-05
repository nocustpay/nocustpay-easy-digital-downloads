<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use EDD\Orders\Order;
use NoCustPay\Amount;
use NoCustPay\CheckoutSession;
use NoCustPay\Payment;
use Throwable;

final class OrderConfirmer
{
    private const PENDING_STATUS = 'pending';
    private const PAID_STATUS = 'complete';
    private const HELD_STATUS = 'on_hold';
    private const FAILED_STATUS = 'failed';

    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function confirm(Order $order, CheckoutSession|Payment $payment): void
    {
        $this->logger->debug(sprintf('Order %d, NoCustPay payment %s: %s', $order->id, $payment->id(), $payment->status()));

        if ($payment->isPending() || edd_get_order_id_from_transaction_id($payment->id()) === (int) $order->id) {
            return;
        }

        $note = $this->noteFor($payment);

        if (in_array($order->status, edd_get_complete_order_statuses(), true)) {
            $this->addNote($order, $note . ' The order is already complete.');

            return;
        }

        if ($payment->isPaid() || $payment->isOverpaid()) {
            $this->settle($order, $payment, $note);

            return;
        }

        if ($order->status === self::PENDING_STATUS && $payment->isUnderpaid()) {
            edd_update_order_status((int) $order->id, self::HELD_STATUS);
        } elseif ($order->status === self::PENDING_STATUS && ($payment->isExpired() || $payment->isCancelled())) {
            edd_update_order_status((int) $order->id, self::FAILED_STATUS);
        }

        $this->addNote($order, $note);
    }

    private function settle(Order $order, CheckoutSession|Payment $payment, string $note): void
    {
        if (strcasecmp($payment->currency(), (string) $order->currency) !== 0 || ! Amount::equals($payment->amount(), (string) $order->total, (string) $order->currency)) {
            $this->addNote($order, sprintf(
                'NoCustPay payment %s: %s %s does not match the order total %s %s, not applied.',
                $payment->id(),
                $payment->amount(),
                $payment->currency(),
                (string) $order->total,
                (string) $order->currency
            ));

            return;
        }

        $recorded = edd_set_payment_transaction_id((int) $order->id, $payment->id(), (float) $payment->amount());

        if ($recorded === false || ! $this->completed($order)) {
            if ($recorded !== false) {
                $this->forgetTransaction($payment);
            }

            $this->addNote($order, sprintf(
                'NoCustPay payment %s could not be applied in status %s; review it.',
                $payment->id(),
                $order->status
            ));

            return;
        }

        $this->addNote($order, $order->status === self::FAILED_STATUS ? $note . ' Paid after the order failed; check it before fulfilling.' : $note);
    }

    private function completed(Order $order): bool
    {
        try {
            return edd_update_order_status((int) $order->id, self::PAID_STATUS);
        } catch (Throwable $throwable) {
            $this->logger->error(sprintf('Completing order %d failed: %s', $order->id, $throwable->getMessage()));

            return false;
        }
    }

    private function forgetTransaction(CheckoutSession|Payment $payment): void
    {
        $transaction = edd_get_order_transaction_by('transaction_id', $payment->id());
        if (empty($transaction->id)) {
            return;
        }

        edd_update_order_transaction($transaction->id, ['transaction_id' => '']);
    }

    private function addNote(Order $order, string $note): void
    {
        edd_add_note([
            'object_id' => $order->id,
            'object_type' => 'order',
            'content' => $note,
        ]);
    }

    private function noteFor(CheckoutSession|Payment $payment): string
    {
        $summary = sprintf('NoCustPay payment %s: %s.', $payment->id(), $payment->status());
        if (! $payment instanceof Payment) {
            return $summary;
        }

        $parts = [$summary];

        $received = $this->joined([$payment->receivedAmount(), $payment->coin()]);
        if ($received !== '') {
            $parts[] = 'Received ' . $received . ($payment->network() !== null ? ' on ' . $payment->network() : '') . '.';
        }

        $transaction = $this->joined([$payment->txHash(), $payment->explorerUrl()]);
        if ($transaction !== '') {
            $parts[] = 'Tx ' . $transaction;
        }

        return implode(' ', $parts);
    }

    /**
     * @param list<string|null> $values
     */
    private function joined(array $values): string
    {
        return implode(' ', array_filter($values, static fn (?string $value): bool => $value !== null && $value !== ''));
    }
}

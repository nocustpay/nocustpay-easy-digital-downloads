<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use EDD\Orders\Order;
use NoCustPay\CheckoutSession;
use NoCustPay\Exception\NoCustPayException;
use Throwable;
use WP_REST_Request;

final class ReturnHandler
{
    private Settings $settings;

    private OrderConfirmer $confirmer;

    private OrderLock $lock;

    private Notices $notices;

    private Logger $logger;

    public function __construct(Settings $settings, OrderConfirmer $confirmer, OrderLock $lock, Notices $notices, Logger $logger)
    {
        $this->settings = $settings;
        $this->confirmer = $confirmer;
        $this->lock = $lock;
        $this->notices = $notices;
        $this->logger = $logger;
    }

    public function handle(WP_REST_Request $request): void
    {
        $orderId = (string) absint($request->get_param('order_id'));
        $sessionId = sanitize_text_field((string) $request->get_param('session_id'));

        if ($sessionId !== '') {
            try {
                $this->lock->run($orderId, function () use ($request, $sessionId): void {
                    $order = $this->orderFrom($request);
                    if ($order !== null) {
                        $this->confirmSession($order, $sessionId);
                    }
                });
            } catch (Throwable $throwable) {
                $this->logger->error(sprintf('Return for order %s failed: %s', $orderId, $throwable->getMessage()));
            }
        }

        $order = $this->orderFrom($request);
        if ($order === null) {
            wp_safe_redirect(home_url('/'));
            exit;
        }

        $this->showConfirmationPage($order);
    }

    public function renderProcessing(string $content): string
    {
        $purchase = edd_get_purchase_session();
        $key = is_array($purchase) ? (string) ($purchase['purchase_key'] ?? '') : '';
        $order = $key !== '' ? edd_get_order_by('payment_key', $key) : false;
        if (! $order || $order->status !== 'pending') {
            return $content;
        }

        ob_start();
        edd_get_template_part('payment', 'processing');

        return (string) ob_get_clean();
    }

    private function confirmSession(Order $order, string $sessionId): void
    {
        try {
            $session = $this->settings->client()->checkoutSessions->retrieve($sessionId);
        } catch (NoCustPayException $exception) {
            $this->notices->report($exception);

            return;
        }

        if ($this->belongsTo($session, $order)) {
            $this->confirmer->confirm($order, $session);
        }
    }

    private function belongsTo(CheckoutSession $session, Order $order): bool
    {
        $metadata = $session->metadata();

        return ($metadata['platform'] ?? null) === Ipn::SLUG
            && ($metadata['site'] ?? null) === $this->settings->siteFingerprint()
            && ($metadata['order_id'] ?? null) === (string) $order->id;
    }

    private function showConfirmationPage(Order $order): void
    {
        $current = edd_get_order((int) $order->id);
        if ($current && $current->status === 'failed') {
            wp_safe_redirect(edd_get_failed_transaction_uri());
            exit;
        }

        edd_set_purchase_session(['purchase_key' => $order->payment_key]);

        if ($current && $current->status === 'complete') {
            edd_empty_cart();
        }

        wp_safe_redirect(add_query_arg('payment-confirmation', Gateway::ID, edd_get_success_page_uri()));
        exit;
    }

    private function orderFrom(WP_REST_Request $request): ?Order
    {
        $key = sanitize_text_field((string) $request->get_param('key'));
        $order = edd_get_order((int) $request->get_param('order_id'));

        if (! $order || $key === '' || ! hash_equals((string) $order->payment_key, $key)) {
            return null;
        }

        return $order;
    }
}

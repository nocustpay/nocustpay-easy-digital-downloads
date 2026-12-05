<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use NoCustPay\Exception\InvalidSignature;
use NoCustPay\Webhook;
use Throwable;
use WP_REST_Request;

final class Ipn
{
    public const SLUG = 'edd';

    private Settings $settings;

    private OrderConfirmer $confirmer;

    private OrderLock $lock;

    private Logger $logger;

    public function __construct(Settings $settings, OrderConfirmer $confirmer, OrderLock $lock, Logger $logger)
    {
        $this->settings = $settings;
        $this->confirmer = $confirmer;
        $this->lock = $lock;
        $this->logger = $logger;
    }

    public function handle(WP_REST_Request $request): void
    {
        try {
            $event = Webhook::verify($request->get_body(), $request->get_header('X-Webhook-Signature'), $this->settings->webhookSecret());
        } catch (InvalidSignature) {
            $this->respond(401, 'Invalid signature');
        }

        $payment = $event->payment();
        $orderId = $payment->orderReference(self::SLUG, 'order_id', $this->settings->siteFingerprint());
        if ($orderId === null) {
            $this->respond(200, 'Ignored');
        }

        try {
            $found = $this->lock->run($orderId, function () use ($orderId, $payment): bool {
                $order = edd_get_order((int) $orderId);
                if (! $order) {
                    return false;
                }

                $this->confirmer->confirm($order, $payment);

                return true;
            });
        } catch (Throwable $throwable) {
            $this->logger->error(sprintf('IPN for order %s failed: %s', $orderId, $throwable->getMessage()));
            $this->respond(500, 'Error');
        }

        if (! $found) {
            $this->respond(404, 'Order not found');
        }

        $this->respond(200, 'OK');
    }

    private function respond(int $status, string $body): void
    {
        status_header($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo esc_html($body);
        exit;
    }
}

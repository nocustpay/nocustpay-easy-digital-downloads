<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use EDD\Discounts\OrderValidation;
use EDD\Orders\Order;
use NoCustPay\Amount;
use NoCustPay\Currency;
use NoCustPay\Data\CreateCheckoutSessionData;
use NoCustPay\Exception\NoCustPayException;
use NoCustPay\Exception\ValidationError;

final class Gateway
{
    public const ID = 'nocustpay';
    private const CLOCK_SKEW_SECONDS = 60;

    private Settings $settings;

    private Notices $notices;

    private Logger $logger;

    public function __construct(Settings $settings, Notices $notices, Logger $logger)
    {
        $this->settings = $settings;
        $this->notices = $notices;
        $this->logger = $logger;
    }

    /**
     * @param array<string, array<string, mixed>> $gateways
     * @return array<string, array<string, mixed>>
     */
    public function register(array $gateways): array
    {
        $gateways[self::ID] = [
            'admin_label' => 'NoCustPay Crypto',
            'checkout_label' => $this->settings->title(),
            'supports' => [],
            'icons' => [self::ID],
        ];

        return $gateways;
    }

    /**
     * @param array<string, string> $icons
     * @return array<string, string>
     */
    public function withPaymentIcon(array $icons): array
    {
        $icons[self::ID] = 'NoCustPay';

        return $icons;
    }

    public function iconUrl(): string
    {
        return plugins_url('assets/images/nocustpay.svg', NOCUSTPAY_EDD_FILE);
    }

    /**
     * @param array<string, array<string, mixed>> $gateways
     * @return array<string, array<string, mixed>>
     */
    public function withoutUnsupportedCurrency(array $gateways): array
    {
        if (! Currency::isSupported(edd_get_currency())) {
            unset($gateways[self::ID]);
        }

        return $gateways;
    }

    public function renderDescription(): void
    {
        printf('<p>%s</p>', esc_html($this->settings->description()));
    }

    /**
     * @param array<string, mixed> $purchaseData
     */
    public function process(array $purchaseData): void
    {
        if (! wp_verify_nonce((string) ($purchaseData['gateway_nonce'] ?? ''), 'edd-gateway')) {
            wp_die(
                esc_html__('Nonce verification has failed', 'nocustpay-for-easy-digital-downloads'),
                esc_html__('Error', 'nocustpay-for-easy-digital-downloads'),
                ['response' => 403]
            );
        }

        $orderData = [
            'price' => $purchaseData['price'],
            'user_email' => $purchaseData['user_email'],
            'purchase_key' => $purchaseData['purchase_key'],
            'downloads' => $purchaseData['downloads'],
            'user_info' => $purchaseData['user_info'],
            'cart_details' => $purchaseData['cart_details'],
            'gateway' => self::ID,
            'status' => 'pending',
        ];
        if (! empty($purchaseData['date'])) {
            $orderData['date'] = $purchaseData['date'];
        }

        $orderId = edd_build_order($orderData);
        if (! $orderId) {
            edd_record_gateway_error(
                __('Payment Error', 'nocustpay-for-easy-digital-downloads'),
                'Order creation failed before sending the buyer to NoCustPay.'
            );
            edd_send_back_to_checkout('?payment-mode=' . self::ID);

            return;
        }

        if (class_exists(OrderValidation::class) && OrderValidation::refuse_unclaimed($orderId) !== '') {
            edd_send_back_to_checkout('?payment-mode=' . self::ID);

            return;
        }

        $order = edd_get_order($orderId);
        $checkoutUrl = $order ? $this->checkoutUrlFor($order, $purchaseData) : null;
        if ($checkoutUrl === null) {
            edd_send_back_to_checkout('?payment-mode=' . self::ID);

            return;
        }

        EDD()->session->set('edd_resume_payment', $orderId);
        $this->redirectTo($checkoutUrl);
    }

    /**
     * @param array<string, mixed> $purchaseData
     */
    private function checkoutUrlFor(Order $order, array $purchaseData): ?string
    {
        try {
            $checkoutUrl = $this->sessionUrlFor($order, $purchaseData);
        } catch (ValidationError $exception) {
            $this->notices->report($exception);
            edd_set_error('nocustpay_error', esc_html($exception->getMessage()));

            return null;
        } catch (NoCustPayException $exception) {
            $this->notices->report($exception);
            edd_set_error('nocustpay_error', __('Crypto payment is unavailable right now, please choose another method.', 'nocustpay-for-easy-digital-downloads'));

            return null;
        }

        $this->logger->debug(sprintf('Order %d: checkout session created, buyer sent to NoCustPay', $order->id));

        return $checkoutUrl;
    }

    /**
     * @param array<string, mixed> $purchaseData
     */
    private function sessionUrlFor(Order $order, array $purchaseData): string
    {
        $sessions = $this->settings->client()->checkoutSessions;
        $currency = strtoupper((string) $order->currency);
        $amount = Amount::format((string) $order->total, $currency);
        $externalId = sprintf('%s-%s-%d-%s-%s', Ipn::SLUG, $this->settings->siteFingerprint(), $order->id, $amount, $currency);

        $session = $sessions->create($this->sessionFor($order, $purchaseData, $amount, $externalId));

        $orderCreatedAt = strtotime((string) $order->date_created . ' UTC');
        $sessionCreatedAt = $session->createdAt() !== null ? strtotime($session->createdAt()) : false;
        $predatesOrder = $orderCreatedAt !== false && $sessionCreatedAt !== false
            && $sessionCreatedAt < $orderCreatedAt - self::CLOCK_SKEW_SECONDS;

        if ($predatesOrder || $session->isExpired() || $session->isCancelled()) {
            return $sessions->create($this->sessionFor($order, $purchaseData, $amount, $externalId . '-' . time()))->url();
        }

        if ($session->isPending()) {
            return $session->url();
        }

        return add_query_arg('session_id', $session->id(), $this->returnUrlFor($order));
    }

    private function returnUrlFor(Order $order): string
    {
        return add_query_arg(
            ['order_id' => $order->id, 'key' => $order->payment_key],
            rest_url('nocustpay/v1/return')
        );
    }

    /**
     * @param array<string, mixed> $purchaseData
     */
    private function sessionFor(Order $order, array $purchaseData, string $amount, string $externalId): CreateCheckoutSessionData
    {
        $userInfo = is_array($purchaseData['user_info'] ?? null) ? $purchaseData['user_info'] : [];
        $email = (string) $order->email;
        $name = trim(($userInfo['first_name'] ?? '') . ' ' . ($userInfo['last_name'] ?? ''));
        $returnUrl = $this->returnUrlFor($order);

        return CreateCheckoutSessionData::make(
            $name !== '' ? $name : $email,
            $email,
            $amount,
            (string) $order->currency
        )
            ->withExternalId($externalId)
            ->withDescription(sprintf('Order #%s – %s', $order->id, wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)))
            ->withSuccessUrl($returnUrl)
            ->withCancelUrl($returnUrl)
            ->withWebhookUrl(rest_url('nocustpay/v1/ipn'))
            ->withMetadata([
                'platform' => Ipn::SLUG,
                'order_id' => (string) $order->id,
                'plugin_version' => NOCUSTPAY_EDD_VERSION,
                'site' => $this->settings->siteFingerprint(),
            ]);
    }

    private function redirectTo(string $url): void
    {
        $host = (string) wp_parse_url($url, PHP_URL_HOST);
        add_filter('allowed_redirect_hosts', static function (array $hosts) use ($host): array {
            $hosts[] = $host;

            return $hosts;
        });

        wp_safe_redirect($url);
        exit;
    }
}

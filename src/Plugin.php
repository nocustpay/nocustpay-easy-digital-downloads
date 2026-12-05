<?php

declare(strict_types=1);

namespace NoCustPayEdd;

use WP_REST_Server;

final class Plugin
{
    public static function boot(): void
    {
        add_action('plugins_loaded', [self::class, 'register'], 20);
    }

    public static function register(): void
    {
        if (! self::isEddThreeActive()) {
            add_action('admin_notices', [self::class, 'renderMissingEddNotice']);

            return;
        }

        $settings = new Settings();
        $logger = new Logger($settings);
        $notices = new Notices($logger);
        $confirmer = new OrderConfirmer($logger);
        $lock = new OrderLock();
        $gateway = new Gateway($settings, $notices, $logger);
        $screen = new SettingsScreen();
        $ipn = new Ipn($settings, $confirmer, $lock, $logger);
        $return = new ReturnHandler($settings, $confirmer, $lock, $notices, $logger);

        add_filter('edd_payment_gateways', [$gateway, 'register']);
        add_filter('edd_enabled_payment_gateways', [$gateway, 'withoutUnsupportedCurrency']);
        add_filter('edd_accepted_payment_icons', [$gateway, 'withPaymentIcon']);
        add_filter('edd_accepted_payment_' . Gateway::ID . '_image', [$gateway, 'iconUrl']);
        add_action('edd_nocustpay_cc_form', '__return_false');
        add_action('edd_nocustpay_cc_form', [$gateway, 'renderDescription']);
        add_action('edd_gateway_' . Gateway::ID, [$gateway, 'process']);
        add_filter('edd_payment_confirm_' . Gateway::ID, [$return, 'renderProcessing']);

        add_filter('edd_settings_sections_gateways', [$screen, 'addSection']);
        add_filter('edd_settings_gateways', [$screen, 'addFields']);
        add_filter('edd_settings_gateways-nocustpay_sanitize', [$screen, 'keepSavedSecrets']);
        add_action('edd_' . Settings::API_KEY, [$screen, 'renderSecret']);
        add_action('edd_' . Settings::WEBHOOK_SECRET, [$screen, 'renderSecret']);

        add_action('update_option_edd_settings', [$notices, 'clear']);
        add_action('admin_notices', [$notices, 'render']);

        add_action('rest_api_init', static function () use ($ipn, $return): void {
            register_rest_route('nocustpay/v1', '/ipn', [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$ipn, 'handle'],
                'permission_callback' => '__return_true',
            ]);
            register_rest_route('nocustpay/v1', '/return', [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$return, 'handle'],
                'permission_callback' => '__return_true',
            ]);
        });
    }

    public static function renderMissingEddNotice(): void
    {
        if (! current_user_can('activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p>%s</p></div>',
            esc_html__('NoCustPay for Easy Digital Downloads needs Easy Digital Downloads 3.0 or newer to be active.', 'nocustpay-for-easy-digital-downloads')
        );
    }

    private static function isEddThreeActive(): bool
    {
        return defined('EDD_VERSION') && version_compare((string) EDD_VERSION, '3.0', '>=') && function_exists('edd_get_order');
    }
}

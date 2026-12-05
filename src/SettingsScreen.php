<?php

declare(strict_types=1);

namespace NoCustPayEdd;

final class SettingsScreen
{
    private const SECTION = 'nocustpay';
    private const SECRET_KEYS = [Settings::API_KEY, Settings::WEBHOOK_SECRET];

    /**
     * @param array<string, string> $sections
     * @return array<string, string>
     */
    public function addSection(array $sections): array
    {
        $sections[self::SECTION] = 'NoCustPay Crypto';

        return $sections;
    }

    /**
     * @param array<string, array<string, array<string, mixed>>> $settings
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function addFields(array $settings): array
    {
        $settings[self::SECTION] = [
            Settings::TITLE => [
                'id' => Settings::TITLE,
                'name' => __('Title', 'nocustpay-for-easy-digital-downloads'),
                'desc' => __('Shown to customers at checkout.', 'nocustpay-for-easy-digital-downloads'),
                'type' => 'text',
                'std' => Settings::DEFAULT_TITLE,
            ],
            Settings::DESCRIPTION => [
                'id' => Settings::DESCRIPTION,
                'name' => __('Description', 'nocustpay-for-easy-digital-downloads'),
                'desc' => __('Shown to customers under the title.', 'nocustpay-for-easy-digital-downloads'),
                'type' => 'textarea',
                'std' => Settings::DEFAULT_DESCRIPTION,
            ],
            Settings::API_KEY => [
                'id' => Settings::API_KEY,
                'name' => __('API key', 'nocustpay-for-easy-digital-downloads'),
                'desc' => __('Needs the payments:write and payments:read permissions. Leave blank to keep the saved key.', 'nocustpay-for-easy-digital-downloads'),
                'type' => 'hook',
            ],
            Settings::WEBHOOK_SECRET => [
                'id' => Settings::WEBHOOK_SECRET,
                'name' => __('Webhook signing secret', 'nocustpay-for-easy-digital-downloads'),
                'desc' => __('From the Webhooks page of your NoCustPay dashboard. Leave blank to keep the saved secret.', 'nocustpay-for-easy-digital-downloads'),
                'type' => 'hook',
            ],
            Settings::SANDBOX => [
                'id' => Settings::SANDBOX,
                'name' => __('Sandbox mode', 'nocustpay-for-easy-digital-downloads'),
                'desc' => __('Use your NoCustPay sandbox API key and webhook secret. Payments are simulated and no real money moves.', 'nocustpay-for-easy-digital-downloads'),
                'type' => 'checkbox',
            ],
            'nocustpay_webhook_url' => [
                'id' => 'nocustpay_webhook_url',
                'name' => __('Webhook URL', 'nocustpay-for-easy-digital-downloads'),
                'desc' => sprintf(
                    '<code>%s</code><br>%s',
                    esc_html(rest_url('nocustpay/v1/ipn')),
                    esc_html__('Sent to NoCustPay with every checkout session. Nothing to configure.', 'nocustpay-for-easy-digital-downloads')
                ),
                'type' => 'descriptive_text',
            ],
            Settings::DEBUG => [
                'id' => Settings::DEBUG,
                'name' => __('Debug log', 'nocustpay-for-easy-digital-downloads'),
                'desc' => __('Log request and payment statuses (Downloads > Tools > Debug Log).', 'nocustpay-for-easy-digital-downloads'),
                'type' => 'checkbox',
            ],
        ];

        return $settings;
    }

    /**
     * @param array<string, mixed> $args
     */
    public function renderSecret(array $args): void
    {
        $id = (string) $args['id'];
        $isSaved = (string) edd_get_option($id, '') !== '';

        printf(
            '<input type="password" class="regular-text" autocomplete="new-password" id="edd_settings[%1$s]" name="edd_settings[%1$s]" value="" placeholder="%2$s"><p class="description">%3$s</p>',
            esc_attr($id),
            $isSaved ? '********' : '',
            wp_kses_post((string) $args['desc'])
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function keepSavedSecrets(array $input): array
    {
        foreach (self::SECRET_KEYS as $key) {
            $posted = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
            $input[$key] = $posted !== '' ? $posted : (string) edd_get_option($key, '');
        }

        return $input;
    }
}

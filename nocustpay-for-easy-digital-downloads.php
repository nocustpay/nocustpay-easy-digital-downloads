<?php
/**
 * Plugin Name:       NoCustPay for Easy Digital Downloads
 * Plugin URI:        https://nocustpay.com
 * Description:       Accept crypto payments in Easy Digital Downloads through NoCustPay.
 * Version:           1.0.0
 * Requires at least: 6.7
 * Requires PHP:      8.0
 * Requires Plugins:  easy-digital-downloads
 * Author:            NoCustPay
 * Author URI:        https://nocustpay.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nocustpay-for-easy-digital-downloads
 *
 * @package NoCustPayEdd
 */

defined( 'ABSPATH' ) || exit;

define( 'NOCUSTPAY_EDD_VERSION', '1.0.0' );
define( 'NOCUSTPAY_EDD_FILE', __FILE__ );

require_once __DIR__ . '/vendor/autoload.php';

NoCustPayEdd\Plugin::boot();

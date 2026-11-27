<?php
/**
 * Plugin Name: DawsonyWeb Webhook Monitor and Alerts for WooCommerce
 * Description: Monitor WooCommerce webhooks, receive delivery-failure alerts, and inspect Action Scheduler queues and WP-Cron health.
 * Version: 1.0.3
 * Author: DawsonyWeb
 * Author URI: https://dawsony.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 9.2
 * Text Domain: dawsonyweb-integration-watchdog
 *
 * @package DawsonyWebIntegrationWatchdog
 */

defined( 'ABSPATH' ) || exit;

define( 'DWIW_VERSION', '1.0.3' );
define( 'DWIW_FILE', __FILE__ );
define( 'DWIW_DIR', plugin_dir_path( __FILE__ ) );
define( 'DWIW_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'DawsonyWeb\\IntegrationWatchdog\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$name = substr( $class_name, strlen( $prefix ) );
		if ( preg_match( '/^[A-Za-z]+$/', $name ) && is_readable( DWIW_DIR . 'includes/' . $name . '.php' ) ) {
			require_once DWIW_DIR . 'includes/' . $name . '.php';
		}
	}
);

register_activation_hook( __FILE__, array( '\DawsonyWeb\IntegrationWatchdog\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\DawsonyWeb\IntegrationWatchdog\Installer', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.2', '<' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Integration Watchdog requires WooCommerce 9.2 or newer.', 'dawsonyweb-integration-watchdog' ) . '</p></div>';
				}
			);
			return;
		}

		\DawsonyWeb\IntegrationWatchdog\WebhookMonitor::init();
		\DawsonyWeb\IntegrationWatchdog\Checker::init();
		\DawsonyWeb\IntegrationWatchdog\SiteHealth::init();
		add_action( 'init', array( '\DawsonyWeb\IntegrationWatchdog\Installer', 'upgrade' ), 5 );

		if ( is_admin() ) {
			\DawsonyWeb\IntegrationWatchdog\Admin::init();
		}

		/**
		 * Fires once Integration Watchdog has loaded, so add-ons can hook in.
		 *
		 * @since 1.0.0
		 */
		do_action( 'dwiw_loaded' );
	}
);

<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** Activation, upgrade and deactivation. No custom tables: this version stores options only. */
final class Installer {

	public static function activate( $network = false ): void {
		if ( $network ) {
			wp_die( esc_html__( 'Activate Integration Watchdog on individual sites, not network-wide.', 'dawsonyweb-integration-watchdog' ) );
		}
		self::install();
	}

	public static function upgrade(): void {
		if ( get_option( 'dwiw_schema' ) !== DWIW_VERSION ) {
			self::install();
		}
		Checker::schedule();
	}

	private static function install(): void {
		add_option( 'dwiw_settings', Settings::defaults() );
		add_option( 'dwiw_state', array(), '', false );
		add_option( 'dwiw_notices', array(), '', false );
		if ( ! get_option( 'dwiw_installed_at' ) ) {
			update_option( 'dwiw_installed_at', time(), false );
		}
		update_option( 'dwiw_schema', DWIW_VERSION, false );
	}

	public static function deactivate(): void {
		Checker::unschedule();
		delete_transient( 'dwiw_loopback' );
	}
}

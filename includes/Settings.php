<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** One small option, with defaults and strict sanitising. */
final class Settings {
	const OPTION = 'dwiw_settings';

	/** WooCommerce's own default for failures allowed before a webhook is switched off. */
	const CORE_FAILURE_LIMIT = 5;

	public static function defaults(): array {
		return array(
			'alert_email'          => '',
			'alert_disabled'       => 1,
			'alert_warning'        => 1,
			'alert_jobs'           => 1,
			'warning_percent'      => 50,
			'failure_limit'        => self::CORE_FAILURE_LIMIT,
			'jobs_overdue_minutes' => 60,
			'jobs_overdue_count'   => 25,
		);
	}

	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? array_intersect_key( $saved, self::defaults() ) : array() );
	}

	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** Where alerts go. Falls back to the site administrator's address. */
	public static function alert_email(): string {
		$email = sanitize_email( (string) self::get( 'alert_email' ) );
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/** The failure limit this plugin asks WooCommerce to use. */
	public static function failure_limit(): int {
		return max( self::CORE_FAILURE_LIMIT, min( 100, (int) self::get( 'failure_limit' ) ) );
	}

	/** Consecutive failures at which the early warning is sent. Never below one. */
	public static function warning_threshold( int $limit ): int {
		return max( 1, (int) ceil( $limit * (int) self::get( 'warning_percent' ) / 100 ) );
	}

	/**
	 * Save settings from untrusted input.
	 *
	 * @param array $input Raw values.
	 * @return true|\WP_Error
	 */
	public static function save( array $input ) {
		$email = isset( $input['alert_email'] ) && is_string( $input['alert_email'] ) ? trim( $input['alert_email'] ) : '';
		if ( '' !== $email && ! is_email( $email ) ) {
			return new \WP_Error( 'dwiw_email', __( 'That alert email address is not valid. Nothing was saved.', 'dawsonyweb-integration-watchdog' ) );
		}

		$number = static function ( string $key, int $min, int $max ) use ( $input ): int {
			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (int) $input[ $key ] : self::defaults()[ $key ];
			return max( $min, min( $max, $value ) );
		};

		update_option(
			self::OPTION,
			array(
				'alert_email'          => sanitize_email( $email ),
				'alert_disabled'       => empty( $input['alert_disabled'] ) ? 0 : 1,
				'alert_warning'        => empty( $input['alert_warning'] ) ? 0 : 1,
				'alert_jobs'           => empty( $input['alert_jobs'] ) ? 0 : 1,
				'warning_percent'      => $number( 'warning_percent', 10, 90 ),
				'failure_limit'        => $number( 'failure_limit', self::CORE_FAILURE_LIMIT, 100 ),
				'jobs_overdue_minutes' => $number( 'jobs_overdue_minutes', 15, 1440 ),
				'jobs_overdue_count'   => $number( 'jobs_overdue_count', 1, 10000 ),
			)
		);

		return true;
	}

	/** Whether the Pro add-on is active. The free plugin never gates its own features on this. */
	public static function is_pro(): bool {
		/**
		 * Filters whether Integration Watchdog Pro is available.
		 *
		 * @since 1.0.0
		 * @param bool $is_pro Default false.
		 */
		return (bool) apply_filters( 'dwiw_is_pro', false );
	}

	/** The single, quiet link to DawsonyWeb's support page. */
	public static function help_url(): string {
		/**
		 * Filters the help link shown on the Help tab and in alert emails.
		 *
		 * @since 1.0.0
		 * @param string $url Default DawsonyWeb support page.
		 */
		return (string) apply_filters( 'dwiw_help_url', 'https://dawsony.com/wordpress-woocommerce-support' );
	}
}

<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** Are scheduled tasks actually running on this site, and if not, the likely reason. */
final class CronHealth {
	/** The watchdog's own check runs every 15 minutes; three missed runs means trouble. */
	const STALE_AFTER = 45 * MINUTE_IN_SECONDS;

	public static function cron_disabled(): bool {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}

	/** WP-Cron events more than ten minutes late. */
	public static function overdue_events(): int {
		$late = 0;
		$cron = _get_cron_array();
		foreach ( is_array( $cron ) ? $cron : array() as $timestamp => $hooks ) {
			if ( (int) $timestamp < time() - 10 * MINUTE_IN_SECONDS ) {
				$late += is_array( $hooks ) ? count( $hooks ) : 0;
			}
		}
		return $late;
	}

	/**
	 * Can the site request itself? WP-Cron depends on it. Cached for an hour, short timeout.
	 *
	 * @return array{ok:bool,detail:string}
	 */
	public static function loopback( bool $refresh = false ): array {
		$cached = get_transient( 'dwiw_loopback' );
		if ( ! $refresh && is_array( $cached ) && isset( $cached['ok'] ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			add_query_arg( 'dwiw_ping', time(), site_url( 'wp-cron.php' ) ),
			array(
				'timeout'   => 5,
				'blocking'  => true,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array(
				'ok'     => false,
				'detail' => $response->get_error_message(),
			);
		} else {
			$code   = (int) wp_remote_retrieve_response_code( $response );
			$result = array(
				'ok'     => $code >= 200 && $code < 400,
				/* translators: %d: HTTP status code. */
				'detail' => sprintf( __( 'response code %d', 'dawsonyweb-integration-watchdog' ), $code ),
			);
		}

		set_transient( 'dwiw_loopback', $result, HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * One verdict in plain English.
	 *
	 * @param bool $test_loopback Whether a loopback request may be made (never on ordinary page loads without a cache).
	 * @return array{status:string,title:string,text:string,advice:string}
	 */
	public static function status( bool $test_loopback = true ): array {
		$last      = (int) State::meta( 'last_check', 0 );
		$installed = (int) get_option( 'dwiw_installed_at', time() );
		$fresh     = $last > 0 && $last > time() - self::STALE_AFTER;
		$too_new   = 0 === $last && $installed > time() - self::STALE_AFTER;
		$overdue   = self::overdue_events();

		if ( $fresh ) {
			return array(
				'status' => 'good',
				'title'  => __( 'Scheduled tasks are running', 'dawsonyweb-integration-watchdog' ),
				/* translators: %s: human-readable time difference. */
				'text'   => sprintf( __( 'The watchdog last ran its own check %s ago, so background work is getting through.', 'dawsonyweb-integration-watchdog' ), human_time_diff( $last ) ),
				'advice' => self::cron_disabled() ? __( 'WordPress\'s built-in scheduler is switched off and a server cron is doing the job instead, which is the more reliable setup.', 'dawsonyweb-integration-watchdog' ) : '',
			);
		}

		if ( $too_new ) {
			return array(
				'status' => 'warning',
				'title'  => __( 'Waiting for the first check', 'dawsonyweb-integration-watchdog' ),
				'text'   => __( 'The watchdog checks every 15 minutes. It has only just been switched on, so there is nothing to report yet.', 'dawsonyweb-integration-watchdog' ),
				'advice' => '',
			);
		}

		$text = $last > 0
			/* translators: %s: human-readable time difference. */
			? sprintf( __( 'The watchdog\'s own 15-minute check last ran %s ago. Scheduled tasks on this site have stopped or are badly delayed.', 'dawsonyweb-integration-watchdog' ), human_time_diff( $last ) )
			: __( 'The watchdog\'s own 15-minute check has never run. Scheduled tasks on this site are not working.', 'dawsonyweb-integration-watchdog' );

		if ( self::cron_disabled() ) {
			$advice = __( 'DISABLE_WP_CRON is set in wp-config.php, which hands scheduling to a server cron job, but nothing appears to be calling wp-cron.php. Ask your host to add a cron job that requests wp-cron.php every minute, or remove that line.', 'dawsonyweb-integration-watchdog' );
		} else {
			$loop = $test_loopback ? self::loopback() : array(
				'ok'     => true,
				'detail' => '',
			);
			if ( ! $loop['ok'] ) {
				/* translators: %s: technical detail of the failure. */
				$advice = sprintf( __( 'The site could not reach itself (%s). WordPress needs to do that to start scheduled tasks. A firewall, password protection or a hosting rule is usually the cause. Ask your host, or set up a server cron job to request wp-cron.php every minute.', 'dawsonyweb-integration-watchdog' ), $loop['detail'] );
			} else {
				$advice = __( 'WordPress only starts scheduled tasks when someone visits the site. On a quiet site, or one behind full-page caching, that may not be often enough. A server cron job that requests wp-cron.php every minute fixes it.', 'dawsonyweb-integration-watchdog' );
			}
		}

		if ( $overdue > 0 ) {
			/* translators: %d: number of overdue tasks. */
			$text .= ' ' . sprintf( _n( '%d WordPress task is more than ten minutes late.', '%d WordPress tasks are more than ten minutes late.', $overdue, 'dawsonyweb-integration-watchdog' ), $overdue );
		}

		return array(
			'status' => 'problem',
			'title'  => __( 'Scheduled tasks are not running', 'dawsonyweb-integration-watchdog' ),
			'text'   => $text,
			'advice' => $advice,
		);
	}
}

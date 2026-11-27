<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/**
 * Emails and admin notices. One alert per incident, a daily ceiling on email,
 * and a notice that still appears if email itself is broken.
 */
final class Alerts {
	const NOTICES     = 'dwiw_notices';
	const DAILY_LIMIT = 20;
	const MAX_NOTICES = 10;

	/**
	 * Raise an alert.
	 *
	 * @param string $type    disabled, warning, jobs or test.
	 * @param array  $context Details for the message.
	 * @return bool Whether an email was sent.
	 */
	public static function send( string $type, array $context = array() ): bool {
		$switches = array(
			'disabled' => 'alert_disabled',
			'warning'  => 'alert_warning',
			'jobs'     => 'alert_jobs',
		);
		if ( isset( $switches[ $type ] ) && ! Settings::get( $switches[ $type ] ) ) {
			return false;
		}

		$message = self::message( $type, $context );
		if ( ! $message ) {
			return false;
		}

		if ( 'test' !== $type ) {
			self::add_notice( $type, $message['notice'], (int) ( $context['webhook_id'] ?? 0 ), $message['tab'] );
		}

		/**
		 * Fires when Integration Watchdog raises an alert, so add-ons can send it elsewhere.
		 *
		 * @since 1.0.0
		 * @param string $type    disabled, warning, jobs or test.
		 * @param array  $context Details of the alert.
		 * @param array  $message Subject, body and notice text.
		 */
		do_action( 'dwiw_alert', $type, $context, $message );

		return self::mail( $message['subject'], $message['body'], 'test' === $type );
	}

	/** Send, respecting the daily ceiling. A test always goes. */
	private static function mail( string $subject, string $body, bool $force ): bool {
		$today = gmdate( 'Y-m-d' );
		$sent  = State::meta( 'emails', array() );
		$count = isset( $sent['date'], $sent['count'] ) && $sent['date'] === $today ? (int) $sent['count'] : 0;

		if ( ! $force ) {
			if ( $count > self::DAILY_LIMIT ) {
				return false;
			}
			State::set_meta(
				'emails',
				array(
					'date'  => $today,
					'count' => $count + 1,
				)
			);
			if ( self::DAILY_LIMIT === $count ) {
				/* translators: %d: number of alert emails. */
				$subject = sprintf( __( 'Integration Watchdog has sent %d alerts today', 'dawsonyweb-integration-watchdog' ), self::DAILY_LIMIT );
				$body    = __( 'To avoid flooding your inbox, no more alert emails will be sent today. New problems still appear in WooCommerce → Integration Watchdog.', 'dawsonyweb-integration-watchdog' ) . "\n\n" . self::dashboard_url();
			}
		}

		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		return (bool) wp_mail( Settings::alert_email(), '[' . $site . '] ' . $subject, $body . "\n\n" . self::signature() );
	}

	private static function dashboard_url( string $tab = 'webhooks' ): string {
		return add_query_arg(
			array(
				'page' => 'dwiw-integration-watchdog',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	private static function signature(): string {
		return sprintf(
			/* translators: 1: help URL, 2: site URL. */
			__( "Need this fixed? DawsonyWeb can help: %1\$s\n\nSent by Integration Watchdog on %2\$s", 'dawsonyweb-integration-watchdog' ),
			Settings::help_url(),
			home_url( '/' )
		);
	}

	/** How the last response reads to a shop owner. */
	public static function describe_result( int $code, string $error = '' ): string {
		if ( $code > 0 ) {
			/* translators: %d: HTTP status code. */
			return sprintf( __( 'error %d', 'dawsonyweb-integration-watchdog' ), $code );
		}
		return '' !== $error
			/* translators: %s: connection error message. */
			? sprintf( __( 'no response (%s)', 'dawsonyweb-integration-watchdog' ), $error )
			: __( 'no response', 'dawsonyweb-integration-watchdog' );
	}

	/**
	 * Subject, body and one-line notice for each alert type.
	 *
	 * @return array{subject:string,body:string,notice:string,tab:string}|null
	 */
	public static function message( string $type, array $context ): ?array {
		$name   = (string) ( $context['name'] ?? '' );
		$host   = (string) ( $context['host'] ?? '' );
		$result = self::describe_result( (int) ( $context['code'] ?? 0 ), (string) ( $context['error'] ?? '' ) );

		switch ( $type ) {
			case 'disabled':
				return array(
					/* translators: %s: webhook name. */
					'subject' => sprintf( __( 'WooCommerce has switched off a webhook: %s', 'dawsonyweb-integration-watchdog' ), $name ),
					'body'    => implode(
						"\n",
						array(
							/* translators: %s: webhook name. */
							sprintf( __( 'WooCommerce has switched off the webhook "%s" because deliveries kept failing.', 'dawsonyweb-integration-watchdog' ), $name ),
							'',
							/* translators: %s: host name. */
							sprintf( __( 'Sends to: %s', 'dawsonyweb-integration-watchdog' ), $host ),
							/* translators: %s: webhook topic. */
							sprintf( __( 'What it sends: %s', 'dawsonyweb-integration-watchdog' ), (string) ( $context['topic'] ?? '' ) ),
							/* translators: %s: description of the last response. */
							sprintf( __( 'Last response: %s', 'dawsonyweb-integration-watchdog' ), $result ),
							'',
							/* translators: %s: host name. */
							sprintf( __( 'What this means: nothing is being sent to %s any more. Anything that happened since the failures began was not delivered, and nothing more will be sent until the webhook is switched back on.', 'dawsonyweb-integration-watchdog' ), $host ),
							'',
							__( 'What to do:', 'dawsonyweb-integration-watchdog' ),
							/* translators: %s: host name. */
							sprintf( __( '1. Check that %s is up and accepting requests.', 'dawsonyweb-integration-watchdog' ), $host ),
							/* translators: %s: dashboard URL. */
							sprintf( __( '2. Switch the webhook back on here: %s', 'dawsonyweb-integration-watchdog' ), self::dashboard_url() ),
							__( '3. Deliveries missed while it was off are not sent again automatically. Check whether anything needs resending.', 'dawsonyweb-integration-watchdog' ),
						)
					),
					/* translators: 1: webhook name, 2: host name. */
					'notice'  => sprintf( __( 'WooCommerce has switched off the webhook "%1$s" (sends to %2$s) because deliveries kept failing. Nothing is being sent until it is switched back on.', 'dawsonyweb-integration-watchdog' ), $name, $host ),
					'tab'     => 'webhooks',
				);

			case 'warning':
				$failures = (int) ( $context['failures'] ?? 0 );
				$left     = Webhooks::failures_left( $failures, (int) ( $context['limit'] ?? Settings::CORE_FAILURE_LIMIT ) );
				return array(
					/* translators: %s: webhook name. */
					'subject' => sprintf( __( 'Webhook deliveries are failing: %s', 'dawsonyweb-integration-watchdog' ), $name ),
					'body'    => implode(
						"\n",
						array(
							/* translators: 1: number of failures, 2: webhook name. */
							sprintf( _n( 'The last %1$d delivery from the webhook "%2$s" has failed.', 'The last %1$d deliveries from the webhook "%2$s" have failed.', $failures, 'dawsonyweb-integration-watchdog' ), $failures, $name ),
							'',
							/* translators: %s: host name. */
							sprintf( __( 'Sends to: %s', 'dawsonyweb-integration-watchdog' ), $host ),
							/* translators: %s: description of the last response. */
							sprintf( __( 'Last response: %s', 'dawsonyweb-integration-watchdog' ), $result ),
							'',
							/* translators: %d: number of failures. */
							sprintf( _n( 'The webhook is still switched on. WooCommerce will switch it off after %d more failure in a row.', 'The webhook is still switched on. WooCommerce will switch it off after %d more failures in a row.', $left, 'dawsonyweb-integration-watchdog' ), $left ),
							'',
							/* translators: %s: host name. */
							sprintf( __( 'What to do: check that %s is up and accepting requests. One successful delivery resets the count.', 'dawsonyweb-integration-watchdog' ), $host ),
							self::dashboard_url(),
						)
					),
					/* translators: 1: webhook name, 2: number of failures, 3: host name. */
					'notice'  => sprintf( _n( 'The webhook "%1$s" has failed %2$d time in a row sending to %3$s. It is still switched on.', 'The webhook "%1$s" has failed %2$d times in a row sending to %3$s. It is still switched on.', $failures, 'dawsonyweb-integration-watchdog' ), $name, $failures, $host ),
					'tab'     => 'webhooks',
				);

			case 'jobs':
				$count   = (int) ( $context['overdue'] ?? 0 );
				$minutes = (int) ( $context['minutes'] ?? 60 );
				$lines   = array(
					/* translators: 1: number of jobs, 2: number of minutes. */
					sprintf( _n( '%1$d background job is more than %2$d minutes overdue.', '%1$d background jobs are more than %2$d minutes overdue.', $count, 'dawsonyweb-integration-watchdog' ), $count, $minutes ),
					'',
					__( 'WooCommerce uses background jobs to send webhooks, order emails and stock updates. When they back up, those things happen late or not at all.', 'dawsonyweb-integration-watchdog' ),
				);
				if ( ! empty( $context['hooks'] ) && is_array( $context['hooks'] ) ) {
					$lines[] = '';
					$lines[] = __( 'Most affected:', 'dawsonyweb-integration-watchdog' );
					foreach ( $context['hooks'] as $label => $number ) {
						$lines[] = '- ' . $label . ': ' . number_format_i18n( (int) $number );
					}
				}
				$lines[] = '';
				$lines[] = __( 'What to do: open the Background jobs tab to see why. The usual cause is scheduled tasks not running on the site.', 'dawsonyweb-integration-watchdog' );
				$lines[] = self::dashboard_url( 'jobs' );
				return array(
					'subject' => __( 'Background jobs are backing up', 'dawsonyweb-integration-watchdog' ),
					'body'    => implode( "\n", $lines ),
					'notice'  => $lines[0] . ' ' . __( 'Webhooks, order emails and stock updates may be running late.', 'dawsonyweb-integration-watchdog' ),
					'tab'     => 'jobs',
				);

			case 'test':
				return array(
					'subject' => __( 'Test alert from Integration Watchdog', 'dawsonyweb-integration-watchdog' ),
					'body'    => __( 'This is a test. If you are reading it, alerts from Integration Watchdog can reach you.', 'dawsonyweb-integration-watchdog' ),
					'notice'  => '',
					'tab'     => 'settings',
				);
		}
		return null;
	}

	/** @return array<int, array<string, mixed>> */
	public static function notices(): array {
		$notices = get_option( self::NOTICES, array() );
		return is_array( $notices ) ? array_values( array_filter( $notices, 'is_array' ) ) : array();
	}

	/** For display: a switched-off webhook outranks a warning, then newest first. */
	public static function notices_by_urgency(): array {
		$notices = self::notices();
		usort(
			$notices,
			static fn( array $a, array $b ): int => array( 'disabled' === ( $a['type'] ?? '' ) ? 0 : 1, -(int) ( $a['time'] ?? 0 ) ) <=> array( 'disabled' === ( $b['type'] ?? '' ) ? 0 : 1, -(int) ( $b['time'] ?? 0 ) )
		);
		return $notices;
	}

	/** The newest notice about a webhook, or about background jobs, replaces the one before it. */
	private static function add_notice( string $type, string $text, int $webhook_id, string $tab ): void {
		$notices = array_values(
			array_filter(
				self::notices(),
				static fn( $notice ) => $webhook_id > 0
					? (int) ( $notice['webhook'] ?? 0 ) !== $webhook_id
					: ( $notice['type'] ?? '' ) !== $type
			)
		);
		array_unshift(
			$notices,
			array(
				'id'      => wp_generate_password( 12, false ),
				'type'    => $type,
				'text'    => $text,
				'webhook' => $webhook_id,
				'tab'     => $tab,
				'time'    => time(),
			)
		);
		update_option( self::NOTICES, array_slice( $notices, 0, self::MAX_NOTICES ), false );
	}

	public static function dismiss( string $id ): void {
		$notices = array_values( array_filter( self::notices(), static fn( $notice ) => ( $notice['id'] ?? '' ) !== $id ) );
		update_option( self::NOTICES, $notices, false );
	}

	/** A webhook that is back on needs no notices about being off. */
	public static function clear_notices_for( int $webhook_id ): void {
		$notices = array_values( array_filter( self::notices(), static fn( $notice ) => (int) ( $notice['webhook'] ?? 0 ) !== $webhook_id ) );
		update_option( self::NOTICES, $notices, false );
	}
}

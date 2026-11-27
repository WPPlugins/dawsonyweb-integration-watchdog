<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** Listens to WooCommerce's own webhook hooks. Records results and raises alerts; changes nothing. */
final class WebhookMonitor {

	public static function init(): void {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hooks.
		add_filter( 'woocommerce_max_webhook_delivery_failures', array( self::class, 'failure_limit' ), 20 );
		add_action( 'woocommerce_webhook_disabled_due_delivery_failures', array( self::class, 'on_disabled' ), 10, 1 );
		add_action( 'woocommerce_webhook_delivery', array( self::class, 'on_delivery' ), 10, 5 );
		// phpcs:enable
	}

	/**
	 * Apply the limit chosen in settings. Never lowers a limit other code has raised:
	 * a common workaround sets this very high to stop webhooks being switched off at all.
	 *
	 * @param mixed $limit Current limit.
	 */
	public static function failure_limit( $limit ): int {
		return max( (int) $limit, Settings::failure_limit() );
	}

	/**
	 * WooCommerce has just switched a webhook off. It fires this before the delivery
	 * hook for the same attempt, so the alert is sent from on_delivery(), where the
	 * response is known. The scheduled check picks it up if that never happens.
	 *
	 * @param mixed $webhook_id Webhook ID.
	 */
	public static function on_disabled( $webhook_id ): void {
		$id = absint( $webhook_id );
		if ( $id ) {
			State::set_webhook( $id, array( 'disabled_at' => time() ) );
		}
	}

	/**
	 * Runs after every delivery attempt, once WooCommerce has updated the failure count.
	 *
	 * @param mixed $http_args  Request arguments.
	 * @param mixed $response   WP_Error or the HTTP response array.
	 * @param mixed $duration   Seconds taken.
	 * @param mixed $arg        The event argument.
	 * @param mixed $webhook_id Webhook ID.
	 */
	public static function on_delivery( $http_args, $response, $duration, $arg, $webhook_id ): void {
		$id = absint( $webhook_id );
		if ( ! $id ) {
			return;
		}

		$error = is_wp_error( $response ) ? $response->get_error_message() : '';
		$code  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		// WooCommerce treats 200 to 302 as delivered.
		$ok = $code >= 200 && $code < 303;

		$state   = State::webhook( $id );
		$changes = array(
			'last_time'  => time(),
			'last_ok'    => $ok ? 1 : 0,
			'last_code'  => $code,
			'last_error' => $ok ? '' : mb_substr( wp_strip_all_tags( $error ), 0, 200 ),
		);

		$webhook = wc_get_webhook( $id );
		if ( ! $webhook ) {
			State::set_webhook( $id, $changes );
			return;
		}

		if ( $ok ) {
			// The run of failures is over, so the next one can warn again.
			$changes['warned']           = 0;
			$changes['disabled_alerted'] = 0;
			$changes['disabled_at']      = 0;
			State::set_webhook( $id, $changes );
			return;
		}

		if ( 'disabled' === $webhook->get_status() && $state['disabled_at'] > 0 && ! $state['disabled_alerted'] ) {
			$changes['disabled_alerted'] = 1;
			$changes['disabled_code']    = $code;
			State::set_webhook( $id, $changes );
			Alerts::send( 'disabled', self::context( $webhook, $code, $error ) );
			return;
		}

		$limit = Webhooks::limit();
		$count = (int) $webhook->get_failure_count();
		if ( 'active' === $webhook->get_status() && ! $state['warned'] && $count >= Settings::warning_threshold( $limit ) ) {
			$changes['warned'] = 1;
			State::set_webhook( $id, $changes );
			Alerts::send( 'warning', self::context( $webhook, $code, $error ) );
			return;
		}

		State::set_webhook( $id, $changes );
	}

	/** Everything an alert needs. The delivery secret is never included. */
	public static function context( \WC_Webhook $webhook, int $code = 0, string $error = '' ): array {
		$limit = Webhooks::limit();
		return array(
			'webhook_id' => $webhook->get_id(),
			'name'       => $webhook->get_name(),
			'topic'      => $webhook->get_topic(),
			'host'       => Webhooks::host( $webhook->get_delivery_url() ),
			'code'       => $code,
			'error'      => mb_substr( wp_strip_all_tags( $error ), 0, 200 ),
			'failures'   => (int) $webhook->get_failure_count(),
			'limit'      => $limit,
		);
	}
}

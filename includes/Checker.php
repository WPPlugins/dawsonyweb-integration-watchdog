<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** The watchdog's own 15-minute round. Finds what the live hooks missed. */
final class Checker {
	const HOOK     = 'dwiw_check';
	const GROUP    = 'dwiw';
	const INTERVAL = 15 * MINUTE_IN_SECONDS;

	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
	}

	public static function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! \ActionScheduler::is_initialized() ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, self::INTERVAL, self::HOOK, array(), self::GROUP, true );
		}
	}

	public static function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	/** One round: disabled webhooks, overdue jobs, housekeeping. */
	public static function run(): void {
		self::sweep_webhooks();
		self::check_jobs();
		State::prune( Webhooks::ids() );
		State::set_meta( 'last_check', time() );
	}

	/**
	 * Alert once for any webhook WooCommerce switched off that no alert has gone out for.
	 * A webhook somebody switched off by hand has a failure count at or below the limit and is left alone.
	 *
	 * @return int Alerts raised.
	 */
	public static function sweep_webhooks(): int {
		$raised = 0;
		foreach ( array_slice( Webhooks::ids( 'disabled' ), 0, Webhooks::MAX_LISTED ) as $id ) {
			$webhook = wc_get_webhook( $id );
			if ( ! $webhook || ! Webhooks::disabled_by_failures( $webhook ) ) {
				continue;
			}
			$state = State::webhook( $id );
			if ( $state['disabled_alerted'] ) {
				continue;
			}
			State::set_webhook(
				$id,
				array(
					'disabled_alerted' => 1,
					'disabled_at'      => $state['disabled_at'] ? $state['disabled_at'] : time(),
					'disabled_code'    => (int) $state['last_code'],
				)
			);
			Alerts::send( 'disabled', WebhookMonitor::context( $webhook, (int) $state['last_code'], (string) $state['last_error'] ) );
			++$raised;
		}
		return $raised;
	}

	/**
	 * Alert when overdue background jobs pass the threshold, at most once a day.
	 *
	 * @return bool Whether an alert was raised.
	 */
	public static function check_jobs(): bool {
		$counts = Jobs::counts();
		if ( ! $counts['available'] || $counts['overdue'] < (int) Settings::get( 'jobs_overdue_count' ) ) {
			return false;
		}
		if ( (int) State::meta( 'jobs_alert_at', 0 ) > time() - DAY_IN_SECONDS ) {
			return false;
		}
		State::set_meta( 'jobs_alert_at', time() );
		Alerts::send(
			'jobs',
			array(
				'overdue' => $counts['overdue'],
				'minutes' => $counts['minutes'],
				'hooks'   => Jobs::top_hooks( 'overdue' ),
			)
		);
		return true;
	}
}

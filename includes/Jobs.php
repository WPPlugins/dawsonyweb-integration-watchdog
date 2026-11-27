<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/**
 * Background jobs (Action Scheduler). Counts only, with a small sample for the
 * "most affected" list, so a queue of a million rows cannot slow the dashboard.
 */
final class Jobs {
	const SAMPLE = 100;

	public static function available(): bool {
		return class_exists( '\ActionScheduler' ) && function_exists( 'as_get_scheduled_actions' ) && \ActionScheduler::is_initialized();
	}

	private static function count( array $query ): int {
		return (int) \ActionScheduler::store()->query_actions( $query, 'count' );
	}

	private static function overdue_query( int $minutes ): array {
		return array(
			'status'       => \ActionScheduler_Store::STATUS_PENDING,
			'date'         => as_get_datetime_object( '-' . max( 1, $minutes ) . ' minutes' ),
			'date_compare' => '<=',
		);
	}

	private static function failed_query(): array {
		return array(
			'status'       => \ActionScheduler_Store::STATUS_FAILED,
			'date'         => as_get_datetime_object( '-7 days' ),
			'date_compare' => '>=',
		);
	}

	/**
	 * Headline numbers.
	 *
	 * @return array{available:bool,pending:int,overdue:int,failed:int,minutes:int}
	 */
	public static function counts(): array {
		$minutes = (int) Settings::get( 'jobs_overdue_minutes' );
		if ( ! self::available() ) {
			return array(
				'available' => false,
				'pending'   => 0,
				'overdue'   => 0,
				'failed'    => 0,
				'minutes'   => $minutes,
			);
		}
		return array(
			'available' => true,
			'pending'   => self::count( array( 'status' => \ActionScheduler_Store::STATUS_PENDING ) ),
			'overdue'   => self::count( self::overdue_query( $minutes ) ),
			'failed'    => self::count( self::failed_query() ),
			'minutes'   => $minutes,
		);
	}

	/**
	 * Which jobs are affected most, from a sample of the oldest.
	 *
	 * @param string $kind overdue or failed.
	 * @return array<string, int> Plain-English label => number in the sample.
	 */
	public static function top_hooks( string $kind, int $limit = 5 ): array {
		if ( ! self::available() ) {
			return array();
		}
		$query = 'failed' === $kind ? self::failed_query() : self::overdue_query( (int) Settings::get( 'jobs_overdue_minutes' ) );
		$query = array_merge(
			$query,
			array(
				'per_page' => self::SAMPLE,
				'orderby'  => 'date',
				'order'    => 'failed' === $kind ? 'DESC' : 'ASC',
			)
		);

		$totals = array();
		foreach ( as_get_scheduled_actions( $query, OBJECT ) as $action ) {
			$label            = self::label( (string) $action->get_hook() );
			$totals[ $label ] = ( $totals[ $label ] ?? 0 ) + 1;
		}
		arsort( $totals );
		return array_slice( $totals, 0, $limit, true );
	}

	/** Names a shop owner recognises for the jobs that matter most. */
	public static function label( string $hook ): string {
		$known = array(
			'woocommerce_deliver_webhook_async'           => __( 'Webhook deliveries', 'dawsonyweb-integration-watchdog' ),
			'woocommerce_scheduled_subscription_payment'  => __( 'Subscription renewal payments', 'dawsonyweb-integration-watchdog' ),
			'woocommerce_cleanup_draft_orders'            => __( 'Draft order clean-up', 'dawsonyweb-integration-watchdog' ),
			'woocommerce_run_product_attribute_lookup_update_callback' => __( 'Product filter updates', 'dawsonyweb-integration-watchdog' ),
			'wc-admin_import_orders'                      => __( 'Sales report updates', 'dawsonyweb-integration-watchdog' ),
			'woocommerce_cancel_unpaid_orders'            => __( 'Cancelling unpaid orders', 'dawsonyweb-integration-watchdog' ),
			'action_scheduler/migration_hook'             => __( 'Background job migration', 'dawsonyweb-integration-watchdog' ),
		);
		if ( isset( $known[ $hook ] ) ) {
			return $known[ $hook ];
		}
		if ( false !== strpos( $hook, 'email' ) || false !== strpos( $hook, 'mail' ) ) {
			/* translators: %s: internal job name. */
			return sprintf( __( 'Emails (%s)', 'dawsonyweb-integration-watchdog' ), $hook );
		}
		return $hook;
	}

	public static function admin_url(): string {
		return admin_url( 'admin.php?page=wc-status&tab=action-scheduler' );
	}
}

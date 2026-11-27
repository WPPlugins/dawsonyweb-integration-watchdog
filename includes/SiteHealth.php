<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** The same verdicts in Tools → Site Health, where hosts and developers already look. */
final class SiteHealth {

	public static function init(): void {
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
	}

	/**
	 * @param mixed $tests Registered Site Health tests.
	 * @return mixed
	 */
	public static function tests( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}
		$tests['direct']['dwiw_webhooks'] = array(
			'label' => __( 'WooCommerce webhooks', 'dawsonyweb-integration-watchdog' ),
			'test'  => array( self::class, 'webhooks' ),
		);
		$tests['direct']['dwiw_jobs']     = array(
			'label' => __( 'WooCommerce background jobs', 'dawsonyweb-integration-watchdog' ),
			'test'  => array( self::class, 'jobs' ),
		);
		$tests['direct']['dwiw_cron']     = array(
			'label' => __( 'Scheduled tasks', 'dawsonyweb-integration-watchdog' ),
			'test'  => array( self::class, 'cron' ),
		);
		return $tests;
	}

	private static function result( string $test, string $status, string $label, string $description, string $tab ): array {
		$colours = array(
			'good'        => 'blue',
			'recommended' => 'orange',
			'critical'    => 'red',
		);
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Integrations', 'dawsonyweb-integration-watchdog' ),
				'color' => $colours[ $status ] ?? 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => current_user_can( 'manage_woocommerce' )
				? '<p><a href="' . esc_url( Admin::url( $tab ) ) . '">' . esc_html__( 'Open Integration Watchdog', 'dawsonyweb-integration-watchdog' ) . '</a></p>'
				: '',
			'test'        => $test,
		);
	}

	public static function webhooks(): array {
		$summary = Webhooks::summary();
		if ( $summary['off'] > 0 ) {
			return self::result(
				'dwiw_webhooks',
				'critical',
				/* translators: %d: number of webhooks. */
				sprintf( _n( 'WooCommerce has switched off %d webhook', 'WooCommerce has switched off %d webhooks', $summary['off'], 'dawsonyweb-integration-watchdog' ), $summary['off'] ),
				__( 'Deliveries kept failing, so WooCommerce stopped sending. The system on the other end is no longer hearing from this shop. Check it is up, then switch the webhook back on.', 'dawsonyweb-integration-watchdog' ),
				'webhooks'
			);
		}
		if ( $summary['failing'] > 0 ) {
			return self::result(
				'dwiw_webhooks',
				'recommended',
				/* translators: %d: number of webhooks. */
				sprintf( _n( '%d webhook is failing to deliver', '%d webhooks are failing to deliver', $summary['failing'], 'dawsonyweb-integration-watchdog' ), $summary['failing'] ),
				__( 'The webhook is still switched on, but WooCommerce will switch it off if failures continue.', 'dawsonyweb-integration-watchdog' ),
				'webhooks'
			);
		}
		return self::result(
			'dwiw_webhooks',
			'good',
			0 === $summary['total'] ? __( 'This shop has no webhooks to watch', 'dawsonyweb-integration-watchdog' ) : __( 'WooCommerce webhooks are delivering', 'dawsonyweb-integration-watchdog' ),
			__( 'Webhooks send orders and other events to the systems this shop is connected to. None has been switched off by repeated failures.', 'dawsonyweb-integration-watchdog' ),
			'webhooks'
		);
	}

	public static function jobs(): array {
		$jobs = Jobs::counts();
		if ( $jobs['available'] && $jobs['overdue'] >= (int) Settings::get( 'jobs_overdue_count' ) ) {
			return self::result(
				'dwiw_jobs',
				'recommended',
				__( 'WooCommerce background jobs are backing up', 'dawsonyweb-integration-watchdog' ),
				/* translators: 1: number of jobs, 2: number of minutes. */
				sprintf( __( '%1$s background jobs are more than %2$d minutes overdue. Webhooks, order emails and stock updates may be running late.', 'dawsonyweb-integration-watchdog' ), number_format_i18n( $jobs['overdue'] ), $jobs['minutes'] ),
				'jobs'
			);
		}
		return self::result(
			'dwiw_jobs',
			'good',
			__( 'WooCommerce background jobs are keeping up', 'dawsonyweb-integration-watchdog' ),
			__( 'WooCommerce queues webhooks, order emails and stock updates as background jobs. The queue is not backing up.', 'dawsonyweb-integration-watchdog' ),
			'jobs'
		);
	}

	public static function cron(): array {
		// Never make a network request from Site Health; use the cached loopback result only.
		$cron = CronHealth::status( false );
		return self::result(
			'dwiw_cron',
			'problem' === $cron['status'] ? 'critical' : 'good',
			$cron['title'],
			trim( $cron['text'] . ' ' . $cron['advice'] ),
			'overview'
		);
	}
}

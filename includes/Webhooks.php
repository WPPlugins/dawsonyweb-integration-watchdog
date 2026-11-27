<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/** Read-only view of the shop's native WooCommerce webhooks, plus the one write: re-enable. */
final class Webhooks {

	/** Enough for any real shop, and a ceiling so the dashboard stays fast. */
	const MAX_LISTED = 200;

	/**
	 * The failure limit WooCommerce is actually using, after every filter has run.
	 * Never hard-code five: other code may have changed it.
	 */
	public static function limit(): int {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reading WooCommerce's own filter.
		return max( 1, (int) apply_filters( 'woocommerce_max_webhook_delivery_failures', Settings::CORE_FAILURE_LIMIT ) );
	}

	/**
	 * How many more failures before WooCommerce switches the webhook off.
	 * WooCommerce checks "count greater than limit" before adding one, so the
	 * switch-off happens on failure number limit + 2.
	 */
	public static function failures_left( int $count, int $limit ): int {
		return max( 1, $limit + 2 - $count );
	}

	public static function host( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) && '' !== $host ? $host : __( 'unknown address', 'dawsonyweb-integration-watchdog' );
	}

	/** @return int[] */
	public static function ids( string $status = '' ): array {
		$ids = \WC_Data_Store::load( 'webhook' )->get_webhooks_ids( $status );
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/** Did WooCommerce switch this one off, as opposed to a person? */
	public static function disabled_by_failures( \WC_Webhook $webhook ): bool {
		if ( 'disabled' !== $webhook->get_status() ) {
			return false;
		}
		$state = State::webhook( $webhook->get_id() );
		return $state['disabled_at'] > 0 || $webhook->get_failure_count() > self::limit();
	}

	/**
	 * Everything the dashboard needs about each webhook. Secrets are never read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows(): array {
		$limit = self::limit();
		$rows  = array();
		foreach ( array_slice( self::ids(), 0, self::MAX_LISTED ) as $id ) {
			$webhook = wc_get_webhook( $id );
			if ( ! $webhook ) {
				continue;
			}
			$state    = State::webhook( $id );
			$status   = $webhook->get_status();
			$failures = (int) $webhook->get_failure_count();
			$by_fail  = self::disabled_by_failures( $webhook );
			$rows[]   = array(
				'id'          => $id,
				'name'        => $webhook->get_name(),
				'topic'       => $webhook->get_topic(),
				'url'         => $webhook->get_delivery_url(),
				'host'        => self::host( $webhook->get_delivery_url() ),
				'status'      => $status,
				'failures'    => $failures,
				'by_failures' => $by_fail,
				'failing'     => 'active' === $status && $failures > 0,
				'attention'   => $by_fail || ( 'active' === $status && $failures >= Settings::warning_threshold( $limit ) ),
				'state'       => $state,
			);
		}
		// Trouble first: switched off, then failing (worst first), then healthy, then switched off by hand.
		$rank = static fn( array $row ): int => $row['by_failures'] ? 0 : ( $row['failing'] ? 1 : ( 'active' === $row['status'] ? 2 : 3 ) );
		usort(
			$rows,
			static fn( array $a, array $b ): int => array( $rank( $a ), -$a['failures'], $a['name'] ) <=> array( $rank( $b ), -$b['failures'], $b['name'] )
		);
		return $rows;
	}

	/** Totals for the overview tiles and Site Health. */
	public static function summary( ?array $rows = null ): array {
		$rows    = null === $rows ? self::rows() : $rows;
		$summary = array(
			'total'    => count( $rows ),
			'active'   => 0,
			'off'      => 0,
			'failing'  => 0,
			'disabled' => 0,
		);
		foreach ( $rows as $row ) {
			if ( 'active' === $row['status'] ) {
				++$summary['active'];
			}
			if ( $row['by_failures'] ) {
				++$summary['off'];
			} elseif ( 'active' !== $row['status'] ) {
				++$summary['disabled'];
			}
			if ( $row['failing'] ) {
				++$summary['failing'];
			}
		}
		return $summary;
	}

	/**
	 * Switch a webhook back on and clear its failure count. Never called automatically.
	 *
	 * @return true|\WP_Error
	 */
	public static function reenable( int $id ) {
		$webhook = $id > 0 ? wc_get_webhook( $id ) : null;
		if ( ! $webhook ) {
			return new \WP_Error( 'dwiw_missing', __( 'That webhook no longer exists.', 'dawsonyweb-integration-watchdog' ) );
		}
		if ( 'active' === $webhook->get_status() ) {
			return new \WP_Error( 'dwiw_active', __( 'That webhook is already switched on.', 'dawsonyweb-integration-watchdog' ) );
		}
		$webhook->set_status( 'active' );
		$webhook->set_failure_count( 0 );
		$webhook->save();

		State::set_webhook(
			$id,
			array(
				'warned'           => 0,
				'disabled_alerted' => 0,
				'disabled_at'      => 0,
				'disabled_code'    => 0,
			)
		);
		Alerts::clear_notices_for( $id );
		return true;
	}
}

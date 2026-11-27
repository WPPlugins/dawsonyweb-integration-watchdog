<?php
namespace DawsonyWeb\IntegrationWatchdog;

defined( 'ABSPATH' ) || exit;

/**
 * What the watchdog has seen: the last delivery result per webhook and which alerts
 * have gone out for the current run of failures. One non-autoloaded option, kept small.
 */
final class State {
	const OPTION = 'dwiw_state';

	public static function all(): array {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/** State for one webhook, with every key present. */
	public static function webhook( int $id ): array {
		$all = self::all();
		$row = isset( $all['webhooks'][ $id ] ) && is_array( $all['webhooks'][ $id ] ) ? $all['webhooks'][ $id ] : array();
		return array_merge(
			array(
				'last_time'        => 0,
				'last_ok'          => null,
				'last_code'        => 0,
				'last_error'       => '',
				'warned'           => 0,
				'disabled_alerted' => 0,
				'disabled_at'      => 0,
				'disabled_code'    => 0,
			),
			$row
		);
	}

	public static function set_webhook( int $id, array $changes ): void {
		$all                    = self::all();
		$all['webhooks'][ $id ] = array_merge( self::webhook( $id ), $changes );
		update_option( self::OPTION, $all, false );
	}

	/** Forget webhooks that no longer exist. */
	public static function prune( array $existing_ids ): void {
		$all = self::all();
		if ( empty( $all['webhooks'] ) ) {
			return;
		}
		$kept = array_intersect_key( $all['webhooks'], array_flip( array_map( 'intval', $existing_ids ) ) );
		if ( count( $kept ) !== count( $all['webhooks'] ) ) {
			$all['webhooks'] = $kept;
			update_option( self::OPTION, $all, false );
		}
	}

	public static function meta( string $key, $fallback = null ) {
		$all = self::all();
		return $all['meta'][ $key ] ?? $fallback;
	}

	public static function set_meta( string $key, $value ): void {
		$all                 = self::all();
		$all['meta'][ $key ] = $value;
		update_option( self::OPTION, $all, false );
	}
}

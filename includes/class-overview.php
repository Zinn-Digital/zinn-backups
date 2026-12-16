<?php
/**
 * Zinn® Backups protection overview: is this site protected right now, and if not, why not.
 *
 * One answer for three readers: the `zinn-backups/get-overview` ability (an AI assistant),
 * `wp zinn-backups overview` (a terminal) and anything else that asks. Rival gap Duplicator 5.2.0
 * ("protection status ability", "site overview ability / command").
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure verdict over {@see Site_Health::facts()}: no keys, paths or bucket addresses ever.
 */
final class Overview {

	/** A successful backup older than this (seconds) no longer counts as protection. */
	public const FRESH_FOR = 7 * DAY_IN_SECONDS;

	/**
	 * The overview for this site now.
	 *
	 * @return array<string,mixed>
	 */
	public static function now(): array {
		return self::build( Site_Health::facts(), time() );
	}

	/**
	 * The overview from facts (pure: tested without WordPress).
	 *
	 * `protected` is true only when a switched-on destination is signed in AND a backup finished
	 * successfully within {@see FRESH_FOR}. `problems` names every reason it is not, as stable codes:
	 * no_destination, no_ready_destination, never_backed_up, last_backup_too_old, last_backup_failed.
	 *
	 * @param array<string,mixed> $facts From {@see Site_Health::facts()}.
	 * @param int                 $now   Unix time.
	 * @return array<string,mixed>
	 */
	public static function build( array $facts, int $now ): array {
		$dests = array_values( array_filter( (array) ( $facts['destinations'] ?? array() ), 'is_array' ) );
		$ready = count( array_filter( $dests, static fn( array $d ): bool => ! empty( $d['enabled'] ) && ! empty( $d['ready'] ) ) );

		$last_any = null;
		$last_ok  = null;
		foreach ( (array) ( $facts['history'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) || 'backup' !== ( $row['type'] ?? '' ) ) {
				continue;
			}
			$last_any = $last_any ?? $row;
			if ( 'done' === ( $row['status'] ?? '' ) ) {
				$last_ok = $row;
				break;
			}
		}

		$ok_at    = null === $last_ok ? 0 : self::when( $last_ok );
		$problems = array();
		if ( array() === $dests ) {
			$problems[] = 'no_destination';
		} elseif ( 0 === $ready ) {
			$problems[] = 'no_ready_destination';
		}
		if ( null === $last_ok ) {
			$problems[] = 'never_backed_up';
		} elseif ( $now - $ok_at > self::FRESH_FOR ) {
			$problems[] = 'last_backup_too_old';
		}
		if ( null !== $last_any && 'failed' === ( $last_any['status'] ?? '' ) ) {
			$problems[] = 'last_backup_failed';
		}

		return array(
			'protected'              => array() === $problems,
			'problems'               => $problems,
			'last_backup'            => null === $last_any ? null : array(
				'status' => (string) ( $last_any['status'] ?? '' ),
				'at'     => self::iso( self::when( $last_any ) ),
			),
			'last_successful_backup' => null === $last_ok ? null : array(
				'at'        => self::iso( $ok_at ),
				'age_hours' => intdiv( max( 0, $now - $ok_at ), HOUR_IN_SECONDS ),
			),
			'destinations'           => count( $dests ),
			'destinations_ready'     => $ready,
			'running'                => ! empty( $facts['running'] ),
			'keep_running'           => ! empty( $facts['keep_running'] ),
			'version'                => (string) ( $facts['version'] ?? '' ),
		);
	}

	/**
	 * When a job ended (or started, while it runs).
	 *
	 * @param array<string,mixed> $row A job summary.
	 * @return int
	 */
	private static function when( array $row ): int {
		return (int) ( $row['finished'] ?? 0 ) > 0 ? (int) $row['finished'] : (int) ( $row['started'] ?? 0 );
	}

	/**
	 * Unix time to an ISO 8601 UTC string ('' for none).
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function iso( int $time ): string {
		return $time > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $time ) : '';
	}
}

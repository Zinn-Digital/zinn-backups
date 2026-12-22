<?php
/**
 * A time-limited, counted permission the site owner gives AI agents for named write abilities.
 *
 * Generic on purpose (docs/977 §12): the option names and scope strings are passed in, so another
 * Zinn plugin copies this file unchanged when its abilities gain a write.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The grant: made only by a person in wp-admin, ended by a person or by time or by use.
 */
final class Ai_Grant {

	/** How long a grant may last, in seconds: 1 hour, 24 hours, 7 days. Never "forever". */
	public const TTLS = array( 3600, 86400, 604800 );

	/** Default lifetime and starts. */
	public const DEFAULT_TTL = 86400;
	public const DEFAULT_MAX = 3;

	/** Most uses one grant may allow. */
	public const MAX_LIMIT = 10;

	/** Log length kept. */
	public const LOG_KEEP = 50;

	/** Refusal reasons (stable; the plugin maps them to its own words). */
	public const NO_GRANT = 'no_grant';
	public const EXPIRED  = 'grant_expired';
	public const USED_UP  = 'grant_used_up';

	/**
	 * Set up.
	 *
	 * @param string $option     Option holding the grant.
	 * @param string $log_option Option holding the log.
	 */
	public function __construct( private string $option, private string $log_option ) {}

	/**
	 * Make (or replace) the grant. Call only from a nonce-checked wp-admin form by a person.
	 *
	 * @param string[] $scope   Ability scopes allowed.
	 * @param int      $user_id Who granted it.
	 * @param int      $ttl     One of TTLS (anything else becomes DEFAULT_TTL).
	 * @param int      $max     Uses allowed, 1 to MAX_LIMIT.
	 * @param int|null $now     Clock (tests).
	 * @return array<string,mixed>
	 */
	public function grant( array $scope, int $user_id, int $ttl, int $max, ?int $now = null ): array {
		$now   = $now ?? time();
		$ttl   = in_array( $ttl, self::TTLS, true ) ? $ttl : self::DEFAULT_TTL;
		$grant = array(
			'scope'       => array_values( array_map( 'strval', $scope ) ),
			'granted_by'  => $user_id,
			'granted_at'  => $now,
			'expires_at'  => $now + $ttl,
			'max_starts'  => max( 1, min( self::MAX_LIMIT, $max ) ),
			'starts_used' => 0,
		);
		update_option( $this->option, $grant, false );
		return $grant;
	}

	/**
	 * The live grant, or null. An expired grant is deleted here.
	 *
	 * @param int|null $now Clock (tests).
	 * @return array<string,mixed>|null
	 */
	public function current( ?int $now = null ): ?array {
		return 'ok' === $this->state( $now ?? time(), $grant ) ? $grant : null;
	}

	/**
	 * Whether a scope may be used now: '' when yes, else a refusal reason.
	 *
	 * @param string   $scope Scope.
	 * @param int|null $now   Clock (tests).
	 * @return string
	 */
	public function check( string $scope, ?int $now = null ): string {
		$state = $this->state( $now ?? time(), $grant );
		if ( 'ok' !== $state ) {
			return $state;
		}
		if ( ! in_array( $scope, (array) $grant['scope'], true ) ) {
			return self::NO_GRANT;
		}
		return (int) $grant['starts_used'] >= (int) $grant['max_starts'] ? self::USED_UP : '';
	}

	/**
	 * Check and count one use in the same option write: '' when counted, else a refusal reason.
	 *
	 * @param string   $scope Scope.
	 * @param int|null $now   Clock (tests).
	 * @return string
	 */
	public function consume( string $scope, ?int $now = null ): string {
		$why = $this->check( $scope, $now );
		if ( '' !== $why ) {
			return $why;
		}
		$grant                = get_option( $this->option );
		$grant['starts_used'] = (int) $grant['starts_used'] + 1;
		update_option( $this->option, $grant, false );
		return '';
	}

	/**
	 * End the grant now.
	 *
	 * @return void
	 */
	public function revoke(): void {
		delete_option( $this->option );
	}

	/**
	 * Add a line to the log (newest first, LOG_KEEP kept).
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @return void
	 */
	public function log( array $entry ): void {
		$log = $this->entries();
		array_unshift( $log, $entry );
		update_option( $this->log_option, array_slice( $log, 0, self::LOG_KEEP ), false );
	}

	/**
	 * The log, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function entries(): array {
		$log = get_option( $this->log_option, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * 'ok', NO_GRANT or EXPIRED; fills $grant when ok.
	 *
	 * @param int                      $now   Clock.
	 * @param array<string,mixed>|null $grant Out: the grant.
	 * @return string
	 */
	private function state( int $now, ?array &$grant = null ): string {
		$grant = null;
		$saved = get_option( $this->option );
		if ( ! is_array( $saved ) || empty( $saved['expires_at'] ) ) {
			return self::NO_GRANT;
		}
		if ( (int) $saved['expires_at'] <= $now ) {
			delete_option( $this->option );
			return self::EXPIRED;
		}
		$grant = $saved;
		return 'ok';
	}
}

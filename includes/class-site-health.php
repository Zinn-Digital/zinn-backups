<?php
/**
 * Zinn Backups details on Tools > Site Health > Info, and so in "Copy site info to clipboard".
 *
 * Rival gap Jetpack VaultPress Backup 4.1 ("connection details on the Info tab and the copied
 * site info report"). Support asks "where do your backups go, and when did the last one work?"
 * and the answer is now in the report the customer already knows how to copy.
 *
 * ⛔ Never a secret, a key, a bucket path or a server file path: the copied report is pasted into
 * tickets and forums. A destination shows only its name, its kind, switched on and ready. Every
 * field is marked `private` except the plugin version, so WordPress leaves it out of a copy made
 * for wordpress.org support (Site Health's "private" flag) but keeps it on screen.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups;

use ZinnDigital\Backups\Storage\Destinations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Zinn Backups" section to the Site Health Info tab.
 */
final class Site_Health {

	/**
	 * The section key in the debug information array.
	 */
	public const KEY = 'zinn-backups';

	/**
	 * Hook the section in (admin only: Site Health is an admin screen).
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Filter callback: append the section.
	 *
	 * @param mixed $info The debug information so far.
	 * @return mixed
	 */
	public static function add_section( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$info[ self::KEY ] = self::section( self::facts(), static fn( int $ts ): string => (string) wp_date( 'Y-m-d H:i T', $ts ) );
		return $info;
	}

	/**
	 * What the section reports, read from this site.
	 *
	 * @return array{version: string, destinations: array<int,array{label: string, kind: string, enabled: bool, ready: bool}>, history: array<int,array<string,mixed>>, running: bool, keep_running: bool, loader_installed: bool, mcp: bool}
	 */
	public static function facts(): array {
		$settings = Settings::all();
		$types    = Destinations::types();
		$dests    = array();
		foreach ( $settings['destinations'] as $record ) {
			$type    = (string) ( $record['type'] ?? '' );
			$dests[] = array(
				'label'   => (string) ( $record['label'] ?? '' ),
				'kind'    => (string) ( $types[ $type ] ?? $type ),
				'enabled' => ! empty( $record['enabled'] ),
				'ready'   => Destinations::is_working( $record ),
			);
		}
		$history = get_option( Runner::HISTORY, array() );
		return array(
			'version'          => defined( 'ZINN_BACKUPS_VERSION' ) ? (string) ZINN_BACKUPS_VERSION : '',
			'destinations'     => $dests,
			'history'          => is_array( $history ) ? array_values( $history ) : array(),
			'running'          => null !== Runner::current(),
			'keep_running'     => $settings['keep_running'],
			'loader_installed' => Mu_Loader::installed(),
			'mcp'              => $settings['mcp'],
		);
	}

	/**
	 * The Site Health section built from the facts (pure: tested without WordPress).
	 *
	 * @param array<string,mixed> $facts       From {@see facts()}.
	 * @param callable            $format_time Unix time to a readable date.
	 * @return array{label: string, description: string, fields: array<string,array{label: string, value: string, private?: bool}>}
	 */
	public static function section( array $facts, callable $format_time ): array {
		$yes    = __( 'Yes', 'zinn-backups' );
		$no     = __( 'No', 'zinn-backups' );
		$fields = array(
			'version' => array(
				'label' => __( 'Version', 'zinn-backups' ),
				'value' => (string) ( $facts['version'] ?? '' ),
			),
		);

		$dests = is_array( $facts['destinations'] ?? null ) ? $facts['destinations'] : array();
		$lines = array();
		foreach ( $dests as $d ) {
			$lines[] = sprintf(
				/* translators: 1: destination name, 2: kind of storage, 3: "switched on" or "switched off", 4: "ready" or "not ready". */
				__( '%1$s (%2$s): %3$s, %4$s', 'zinn-backups' ),
				'' !== (string) $d['label'] ? (string) $d['label'] : __( 'Unnamed', 'zinn-backups' ),
				(string) $d['kind'],
				! empty( $d['enabled'] ) ? __( 'switched on', 'zinn-backups' ) : __( 'switched off', 'zinn-backups' ),
				! empty( $d['ready'] ) ? __( 'ready', 'zinn-backups' ) : __( 'not ready (needs connecting)', 'zinn-backups' )
			);
		}
		$fields['destinations'] = array(
			'label'   => __( 'Backup destinations', 'zinn-backups' ),
			'value'   => array() === $lines ? __( 'None: backups stay on this server only', 'zinn-backups' ) : implode( '; ', $lines ),
			'private' => true,
		);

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
		$fields['last_backup']            = array(
			'label'   => __( 'Last backup', 'zinn-backups' ),
			'value'   => null === $last_any ? __( 'None yet', 'zinn-backups' ) : self::job_line( $last_any, $format_time ),
			'private' => true,
		);
		$fields['last_successful_backup'] = array(
			'label'   => __( 'Last successful backup', 'zinn-backups' ),
			'value'   => null === $last_ok ? __( 'None yet', 'zinn-backups' ) : self::job_line( $last_ok, $format_time ),
			'private' => true,
		);
		$fields['running']                = array(
			'label'   => __( 'A backup or restore is running', 'zinn-backups' ),
			'value'   => ! empty( $facts['running'] ) ? $yes : $no,
			'private' => true,
		);
		$fields['keep_running']           = array(
			'label'   => __( 'Keep backups running when the plugin is switched off', 'zinn-backups' ),
			'value'   => sprintf(
				/* translators: 1: "Yes" or "No" (the setting), 2: "Yes" or "No" (the loader file is in place). */
				__( '%1$s (loader installed: %2$s)', 'zinn-backups' ),
				! empty( $facts['keep_running'] ) ? $yes : $no,
				! empty( $facts['loader_installed'] ) ? $yes : $no
			),
			'private' => true,
		);
		$fields['mcp']                    = array(
			'label'   => __( 'Read-only AI agent (MCP) abilities', 'zinn-backups' ),
			'value'   => ! empty( $facts['mcp'] ) ? $yes : $no,
			'private' => true,
		);

		return array(
			'label'       => __( 'Zinn® Backups', 'zinn-backups' ),
			'description' => __( 'Where this site\'s backups go and when the last one ran. No keys or passwords are ever shown here.', 'zinn-backups' ),
			'fields'      => $fields,
		);
	}

	/**
	 * "done, 2026-12-16 10:00 UTC" for one history row.
	 *
	 * @param array<string,mixed> $row         A job summary.
	 * @param callable            $format_time Unix time to a readable date.
	 * @return string
	 */
	private static function job_line( array $row, callable $format_time ): string {
		$when   = (int) ( $row['finished'] ?? 0 ) > 0 ? (int) $row['finished'] : (int) ( $row['started'] ?? 0 );
		$status = match ( (string) ( $row['status'] ?? '' ) ) {
			'done'      => __( 'finished', 'zinn-backups' ),
			'failed'    => __( 'failed', 'zinn-backups' ),
			'cancelled' => __( 'cancelled', 'zinn-backups' ),
			default     => __( 'running', 'zinn-backups' ),
		};
		return $when > 0 ? $status . ', ' . (string) $format_time( $when ) : $status;
	}
}

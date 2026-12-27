<?php
/**
 * After an update PHP uses the new files at once, all of them.
 *
 * PHP keeps compiled files in memory (OPcache) and looks at each file on its own whether it
 * changed, at most once in `opcache.revalidate_freq` seconds (60 on many hosts). WordPress tells
 * that memory about an update made on its own screens; an update made by WP-CLI, a hosting panel
 * or a copied folder runs in another process, which cannot reach the web server's memory. For up
 * to that long one request may then run a new file beside an old one, and a call to something the
 * old one lacks ends the page with a 500.
 *
 * So every request compares the main file's date (one look at the disk) with the date this server
 * used last, and forgets its compiled copies when they differ, before it reads anything else.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types = 1 );

namespace ZinnDigital\Backups;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The compiled copies of this plugin's files in the web server's memory.
 */
final class Code_Cache {

	/** Autoloaded option: server name => date of the main file it used last. */
	public const OPTION = 'zinn_backups_code_dates';

	/** Servers remembered; the oldest entry leaves first. */
	private const SERVERS = 50;

	/**
	 * Forget the compiled copies when the files are not the ones used last.
	 *
	 * @param string $main The plugin's main file.
	 * @return bool True when they were forgotten.
	 */
	public static function refresh( string $main ): bool {
		// WP-CLI has a memory of its own: the web server's copies are still to be forgotten.
		if ( 'cli' === PHP_SAPI || ! self::reachable() ) {
			return false;
		}
		$date   = (int) @filemtime( $main ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the file is being replaced: next request.
		$server = zinn_backups_can_call( 'gethostname' ) ? (string) gethostname() : '';
		$known  = get_option( self::OPTION, array() );
		$next   = self::noted( is_array( $known ) ? $known : array(), $server, $date );
		// Noted first: where nothing can be stored, this must not run on every request.
		if ( null === $next || ! update_option( self::OPTION, $next, true ) ) {
			return false;
		}
		foreach ( self::files( dirname( $main ) ) as $file ) {
			opcache_invalidate( $file, true );
		}

		return true;
	}

	/**
	 * The dates with this server's new one, or null when nothing changed. Pure.
	 *
	 * @param array<array-key, mixed> $known  Server => date.
	 * @param string                  $server This server.
	 * @param int                     $date   The main file's date; 0 when it could not be read.
	 * @return array<array-key, mixed>|null
	 */
	public static function noted( array $known, string $server, int $date ): ?array {
		if ( $date <= 0 || ( $known[ $server ] ?? null ) === $date ) {
			return null;
		}
		unset( $known[ $server ] );
		$known[ $server ] = $date;

		return array_slice( $known, -self::SERVERS, null, true );
	}

	/**
	 * Every PHP file under a folder.
	 *
	 * @param string $dir Folder.
	 * @return array<int, string>
	 */
	public static function files( string $dir ): array {
		$out = array();
		try {
			$all = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $all as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$out[] = $file->getPathname();
				}
			}
		} catch ( \UnexpectedValueException $e ) {
			// A folder vanished under us (the update is still running): what was found is forgotten.
			return $out;
		}

		return $out;
	}

	/**
	 * May this request tell PHP to forget a compiled file?
	 *
	 * @return bool
	 */
	private static function reachable(): bool {
		if ( ! zinn_backups_can_call( 'opcache_invalidate' ) || ! filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ) ) {
			return false;
		}
		// The same test as WordPress's wp_opcache_invalidate(), which is not loaded this early.
		$only   = (string) ini_get( 'opcache.restrict_api' );
		$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? (string) realpath( $_SERVER['SCRIPT_FILENAME'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the server's own path, only compared.

		return '' === $only || 0 === stripos( $script, $only );
	}
}

<?php
/**
 * Uninstall: remove the settings, the job history, the work folder, the schedule and the
 * must-use loader.
 *
 * ⛔ Backups in the customer's own storage are NOT touched: they belong to the customer and
 * are exactly what they may need after removing the plugin (a restore with a fresh install).
 *
 * While Zinn® Backups Pro is still installed, the settings, the history and the work folder stay:
 * Pro works with them, and the free plugin finds them again when it is put back.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Whether the plugin with this main file is still on the site, switched on or not.
 *
 * ⛔ The file itself is looked at: when both are deleted in one go, WordPress still lists the first
 * one from its memory while the second is being removed.
 *
 * @param string $main_file Name of the plugin's main file.
 * @return bool
 */
function zinn_backups_is_installed( string $main_file ): bool {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	foreach ( array_keys( get_plugins() ) as $plugin ) {
		if ( basename( (string) $plugin ) === $main_file && is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Run a clean-up on this site, or on every site of a network.
 *
 * @param callable $clean What to run.
 * @return void
 */
function zinn_backups_on_each_site( callable $clean ): void {
	if ( ! is_multisite() ) {
		$clean();
		return;
	}
	$sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $sites as $site ) {
		switch_to_blog( (int) $site );
		$clean();
		restore_current_blog();
	}
}

/**
 * Delete the free plugin's settings, history and work folder on the current site.
 *
 * @return void
 */
function zinn_backups_delete_data(): void {
	global $wpdb;
	$work_name = (string) get_option( 'zinn_backups_work_dir', '' );
	$uploads   = wp_upload_dir( null, false );
	foreach ( array( untrailingslashit( (string) $uploads['basedir'] ) ) as $parent ) {
		$dir = $parent . '/' . $work_name;
		if ( 1 === preg_match( '/^zinn-backups-[a-f0-9]{32}$/', $work_name ) && is_dir( $dir ) ) {
			$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $items as $item ) {
				if ( $item->isDir() && ! $item->isLink() ) {
					rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own private work folder.
				} else {
					wp_delete_file( $item->getPathname() );
				}
			}
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- see above.
		}
	}
	$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'zinn_backups_' ) . '%', $wpdb->esc_like( '_transient_zinn_backups_' ) . '%', $wpdb->esc_like( '_transient_timeout_zinn_backups_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall: finding our own options.
	foreach ( (array) $options as $option ) {
		if ( ! str_starts_with( (string) $option, 'zinn_backups_pro' ) ) {
			delete_option( (string) $option );
		}
	}
}

/**
 * Delete Pro's settings on the current site, except the passphrases.
 *
 * ⛔ The passphrases are the only key to encrypted copies in the customer's own storage, and
 * nothing here can know whether such copies still exist. They stay, sealed as they are.
 *
 * @return void
 */
function zinn_backups_trim_pro_settings(): void {
	$saved = get_option( 'zinn_backups_pro_settings' );
	$keys  = is_array( $saved ) ? array_filter( array_intersect_key( $saved, array_flip( array( 'passphrase', 'older' ) ) ) ) : array();
	if ( array() === $keys ) {
		delete_option( 'zinn_backups_pro_settings' );
		return;
	}
	update_option( 'zinn_backups_pro_settings', $keys, false );
}

/**
 * Delete what this plugin keeps on the site.
 *
 * @return void
 */
function zinn_backups_uninstall(): void {
	$pro_stays = zinn_backups_is_installed( 'zinn-backups-pro.php' );
	zinn_backups_on_each_site(
		static function () use ( $pro_stays ): void {
			wp_clear_scheduled_hook( 'zinn_backups_continue' );
			if ( ! $pro_stays ) {
				zinn_backups_delete_data();
				zinn_backups_trim_pro_settings();
			}
		}
	);
	// The must-use loader (only a file this plugin wrote: it carries the marker line).
	$loader = ( defined( 'WPMU_PLUGIN_DIR' ) ? (string) WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins' ) . '/zinn-backups-loader.php';
	if ( is_file( $loader ) && str_contains( (string) file_get_contents( $loader ), "\n * Marker: zinn-backups-mu-loader\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		wp_delete_file( $loader );
	}
}

zinn_backups_uninstall();

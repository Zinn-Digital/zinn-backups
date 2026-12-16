<?php
/**
 * Zinn® Backups abilities: what an AI agent (MCP) may READ about this site's backups.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups\Mcp;

use ZinnDigital\Backups\Catalog;
use ZinnDigital\Backups\McpKit\Ability;
use ZinnDigital\Backups\McpKit\Rest_Bridge;
use ZinnDigital\Backups\McpKit\Server;
use ZinnDigital\Backups\Overview;
use ZinnDigital\Backups\Runner;
use ZinnDigital\Backups\Settings;
use ZinnDigital\Backups\Storage\Destinations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only abilities (row 220).
 *
 * ⛔ READ-ONLY, ON PURPOSE: every action this plugin has (back up, restore, import, delete,
 * change a destination) uploads or replaces a whole site, and none is offered to an AI agent
 * until a staged-authority design exists (docs/133 D-rules). The WP-CLI commands stay the
 * automation surface for actions. A destination is described by its id, kind, name and whether
 * it is ready: never its settings, keys, tokens or bucket address.
 */
final class Abilities {

	/** The ability category. */
	public const CATEGORY = 'zinn-backups';

	/** Who may use them: the Zinn® Backups screen's capability. */
	public const CAPABILITY = 'manage_options';

	/**
	 * Boot the MCP kit for this plugin.
	 *
	 * @return void
	 */
	public static function boot(): void {
		Server::boot(
			array(
				'id'             => 'zinn-backups',
				'rest_namespace' => 'zinn-backups/v1',
				'name'           => 'Zinn® Backups',
				'description'    => static fn(): string => __( 'Read this site’s backups, the backup in progress and where backups are stored.', 'zinn-backups' ),
				'version'        => \ZINN_BACKUPS_VERSION,
				'capability'     => self::CAPABILITY,
				'category'       => array(
					'slug'        => self::CATEGORY,
					'label'       => static fn(): string => __( 'Backups', 'zinn-backups' ),
					'description' => static fn(): string => __( 'This site’s backups, read only: nothing here starts, restores or deletes a backup.', 'zinn-backups' ),
				),
				'enabled'        => static fn(): bool => Settings::all()['mcp'],
				'abilities'      => array( self::class, 'register' ),
				'vendor_dir'     => dirname( __DIR__, 2 ) . '/vendor/wordpress',
				'docs'           => array(
					'guide'      => 'https://zinndigital.com/wordpress-plugins/zinn-backups/mcp',
					'developers' => 'https://zinndigital.com/wordpress-plugins/zinn-backups/mcp-api',
				),
			)
		);
	}

	/**
	 * Register the abilities (on `wp_abilities_api_init`).
	 *
	 * @return void
	 */
	public static function register(): void {
		$read  = array(
			'readonly'   => true,
			'idempotent' => true,
		);
		$empty = array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
		);
		$defs  = array(
			'zinn-backups/list-backups'      => array(
				__( 'List the backups', 'zinn-backups' ),
				__( 'Lists every complete backup in the storage this site uses, newest first: when it was made, what it holds, its size and whether it is encrypted (fresh: true reads the storage again instead of the ten-minute list).', 'zinn-backups' ),
				array(
					'type'                 => 'object',
					'properties'           => array( 'fresh' => array( 'type' => 'boolean' ) ),
					'additionalProperties' => false,
				),
				array( self::class, 'list_backups' ),
			),
			'zinn-backups/get-status'        => array(
				__( 'Read the backup status', 'zinn-backups' ),
				__( 'Returns the backup, restore or import running now (stage and progress), and the last finished jobs with how each ended.', 'zinn-backups' ),
				$empty,
				array( self::class, 'get_status' ),
			),
			'zinn-backups/list-destinations' => array(
				__( 'List where backups are stored', 'zinn-backups' ),
				__( 'Lists the storage this site backs up to: its name, its kind (Dropbox, Google Drive, S3-compatible), whether it is switched on and whether it is signed in. Its settings and keys are never returned.', 'zinn-backups' ),
				$empty,
				array( self::class, 'list_destinations' ),
			),
			'zinn-backups/get-overview'      => array(
				__( 'Read the protection overview', 'zinn-backups' ),
				__( 'Says whether this site is protected now (a signed-in storage and a successful backup in the last 7 days) and, if not, every reason why: no storage, storage not signed in, never backed up, last backup too old, last backup failed. Also returns the last and last successful backup, how many storages are ready and whether a job is running.', 'zinn-backups' ),
				$empty,
				array( self::class, 'get_overview' ),
			),
			'zinn-backups/get-settings'      => array(
				__( 'Read the backup settings', 'zinn-backups' ),
				__( 'Returns the backup settings: whether WordPress core files are included, the folders left out, the archive part size in MB, whether the keep-running loader is on and whether AI agents are allowed. Storage keys are never returned.', 'zinn-backups' ),
				$empty,
				array( self::class, 'get_settings' ),
			),
		);

		foreach ( $defs as $name => $def ) {
			Ability::register(
				$name,
				array(
					'edition'             => 'free',
					'capability'          => self::CAPABILITY,
					'label'               => $def[0],
					'description'         => $def[1],
					'category'            => self::CATEGORY,
					'input_schema'        => $def[2],
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => $def[3],
					'permission_callback' => static fn(): bool => current_user_can( self::CAPABILITY ),
					'annotations'         => $read,
				)
			);
		}

		/**
		 * Fires after the free abilities are registered, so Zinn® Backups Pro adds its own
		 * (the schedule ones) to the same category, MCP server and switch.
		 */
		do_action( 'zinn_backups_abilities_init' );

		// Any REST route of the plugin, as an ability of its own (none today; a new route must be
		// named in wp/bin/mcp-rest-map.py, or the derived test fails).
		Rest_Bridge::register( Rest_Map::entries(), self::CATEGORY );
	}

	/**
	 * Every complete backup, newest first.
	 *
	 * @param array<string, mixed>|null $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function list_backups( $input = null ) {
		$fresh = is_array( $input ) && ! empty( $input['fresh'] );
		try {
			$backups = Catalog::all( $fresh );
		} catch ( \Throwable $e ) {
			return new \WP_Error(
				'zinn_backups_storage_unreadable',
				/* translators: %s: the storage's own error message. */
				sprintf( __( 'The backup storage could not be read: %s', 'zinn-backups' ), $e->getMessage() ),
				array( 'status' => 502 )
			);
		}
		return array(
			'backups' => array_values( $backups ),
			'count'   => count( $backups ),
		);
	}

	/**
	 * Is this site protected now, and why not (rival gap Duplicator 5.2.0).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_overview(): array {
		return Overview::now();
	}

	/**
	 * The backup settings, without the destinations (their keys stay sealed).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$settings = Settings::all();
		unset( $settings['destinations'] );
		return $settings;
	}

	/**
	 * The job running now, and the recent history.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		$current = Runner::current();
		$running = null;
		if ( null !== $current ) {
			$running = $current->summary();
			unset( $running['log'] ); // Paths and file names from the server: the admin screen shows them, an agent does not need them.
		}
		$history = get_option( Runner::HISTORY, array() );
		return array(
			'running' => $running,
			'history' => is_array( $history ) ? array_values( $history ) : array(),
		);
	}

	/**
	 * The saved destinations: id, kind, name, switched on, ready. Never config or secrets.
	 *
	 * @return array<string, mixed>
	 */
	public static function list_destinations(): array {
		$types = Destinations::types();
		$out   = array();
		foreach ( Settings::destinations() as $record ) {
			$type  = (string) ( $record['type'] ?? '' );
			$out[] = array(
				'id'      => (string) ( $record['id'] ?? '' ),
				'type'    => $type,
				'kind'    => (string) ( $types[ $type ] ?? $type ),
				'label'   => (string) ( $record['label'] ?? '' ),
				'enabled' => ! empty( $record['enabled'] ),
				'ready'   => Destinations::is_ready( $record ),
			);
		}
		return array(
			'destinations' => $out,
			'limit'        => Settings::destination_limit(),
		);
	}

	/**
	 * The panel for the settings screen.
	 *
	 * @return void
	 */
	public static function render_panel(): void {
		Server::render_panel( 'mcp' );
	}
}

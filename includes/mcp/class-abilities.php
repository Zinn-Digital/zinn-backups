<?php
/**
 * Zinn® Backups abilities: what an AI agent (MCP) may READ about this site's backups.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups\Mcp;

use ZinnDigital\Backups\Backup_Job;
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
 * ⛔ READ-ONLY EXCEPT start-backup (docs/977 §12, only under the owner's live AI grant): every other action (restore, import, delete,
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
		add_action( 'admin_post_zinn_backups_ai_grant', array( self::class, 'handle_grant' ) );
		add_action( 'admin_notices', array( self::class, 'ai_notice' ) );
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
					'description' => static fn(): string => __( 'This site’s backups: read them, and start one only while the site owner allows AI backups. Nothing here restores or deletes a backup.', 'zinn-backups' ),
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
		// The one write (docs/977 §12): only while the site owner's AI backups permission is live.
		Ability::register(
			'zinn-backups/start-backup',
			array(
				'edition'             => 'free',
				'capability'          => self::CAPABILITY,
				'label'               => __( 'Start a backup', 'zinn-backups' ),
				'description'         => __( 'Starts a backup to the storage this site already uses (what: full, database or files; an optional note). Works only while the site owner has allowed AI backups on the Zinn® Backups Settings tab, for a limited time and number of starts. Read get-status for progress. It never restores, deletes or changes where backups go.', 'zinn-backups' ),
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'what' => array(
							'type' => 'string',
							'enum' => array( 'full', 'database', 'files' ),
						),
						'note' => array(
							'type'      => 'string',
							'maxLength' => 200,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( self::class, 'start_backup' ),
				'permission_callback' => static fn(): bool => current_user_can( self::CAPABILITY ),
				'annotations'         => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			)
		);

		/**
		 * Fires after the free abilities are registered, so Zinn® Backups Pro adds its own (the schedule ones) to the same category, MCP server and switch.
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
				'ready'   => Destinations::is_working( $record ),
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

	/**
	 * The AI backups permission (docs/977 §12).
	 *
	 * @return Ai_Grant
	 */
	public static function grant(): Ai_Grant {
		return new Ai_Grant( 'zinn_backups_ai_grant', 'zinn_backups_ai_log' );
	}

	/**
	 * Start a backup for an AI agent, only under a live grant.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function start_backup( array $input ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return self::refuse( Ai_Grant::NO_GRANT );
		}
		$grant = self::grant();
		$why   = $grant->check( 'start-backup' );
		if ( '' !== $why ) {
			return self::refuse( $why );
		}
		$current = Runner::current();
		if ( null !== $current && $current->running() ) {
			return new \WP_Error( 'zinn_backups_job_running', __( 'A backup, restore or import is already running on this site. Read get-status and try again when it has finished.', 'zinn-backups' ), array( 'status' => 409 ) );
		}
		if ( ! Destinations::active() ) {
			return new \WP_Error( 'zinn_backups_no_ready_destination', __( 'This site has no signed-in storage to back up to. Ask the site owner to connect one on the Zinn® Backups Storage tab.', 'zinn-backups' ), array( 'status' => 409 ) );
		}
		$why = $grant->consume( 'start-backup' );
		if ( '' !== $why ) {
			return self::refuse( $why );
		}
		$what = (string) ( $input['what'] ?? 'full' );
		$note = substr( sanitize_text_field( (string) ( $input['note'] ?? '' ) ), 0, 200 );
		$job  = Runner::start(
			Backup_Job::create(
				array(
					'database' => 'files' !== $what,
					'files'    => 'database' !== $what,
					'note'     => $note,
					'trigger'  => 'ai',
				)
			)
		);
		$grant->log(
			array(
				'time'   => time(),
				'user'   => get_current_user_id(),
				'client' => self::client_name(),
				'job'    => $job->id(),
				'what'   => in_array( $what, array( 'database', 'files' ), true ) ? $what : 'full',
				'note'   => $note,
			)
		);
		update_option( 'zinn_backups_ai_notice', time(), false );
		$summary = $job->summary();
		unset( $summary['log'] );
		$summary['started_by'] = 'ai';
		return array(
			'job'  => $summary,
			'next' => __( 'The backup has started. Read get-status for its progress; list-backups shows it when it is complete.', 'zinn-backups' ),
		);
	}

	/**
	 * A refusal an agent can explain.
	 *
	 * @param string $why Ai_Grant reason.
	 * @return \WP_Error
	 */
	private static function refuse( string $why ): \WP_Error {
		$text = array(
			Ai_Grant::NO_GRANT => __( 'AI backups are not allowed on this site. Ask the site owner to allow AI backups on the Zinn® Backups Settings tab.', 'zinn-backups' ),
			Ai_Grant::EXPIRED  => __( 'The site owner’s permission for AI backups has expired. Ask them to allow AI backups again.', 'zinn-backups' ),
			Ai_Grant::USED_UP  => __( 'Every backup start the site owner allowed has been used. Ask them to allow AI backups again.', 'zinn-backups' ),
		);
		return new \WP_Error( 'zinn_backups_' . $why, $text[ $why ] ?? $text[ Ai_Grant::NO_GRANT ], array( 'status' => 403 ) );
	}

	/**
	 * The AI app's name, for the log.
	 *
	 * @return string
	 */
	private static function client_name(): string {
		$id = (string) ( $GLOBALS['zinn_mcp_oauth_client'] ?? '' );
		if ( '' !== $id && class_exists( '\ZinnDigital\Backups\McpKit\OAuth' ) ) {
			$client = \ZinnDigital\Backups\McpKit\OAuth::client( $id );
			if ( is_array( $client ) && '' !== (string) ( $client['client_name'] ?? '' ) ) {
				return (string) $client['client_name'];
			}
		}
		return __( 'Application password', 'zinn-backups' );
	}

	/**
	 * Save or end the AI backups permission (admin-post, a person with a nonce).
	 *
	 * @return void
	 */
	public static function handle_grant(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'zinn-backups' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'zinn_backups_ai_grant' );
		$grant = self::grant();
		if ( isset( $_POST['allow'] ) && Settings::all()['mcp'] ) {
			$grant->grant(
				array( 'start-backup' ),
				get_current_user_id(),
				absint( wp_unslash( $_POST['ttl'] ?? Ai_Grant::DEFAULT_TTL ) ),
				absint( wp_unslash( $_POST['max'] ?? Ai_Grant::DEFAULT_MAX ) )
			);
		} else {
			$grant->revoke();
		}
		wp_safe_redirect( admin_url( 'admin.php?page=zinn-backups&tab=settings' ) );
		exit;
	}

	/**
	 * The AI backups permission panel (its own form, after the settings form).
	 *
	 * @return void
	 */
	public static function render_grant_panel(): void {
		$grant = self::grant();
		$live  = $grant->current();
		echo '<section class="zb-card" id="zb-ai-grant"><h2>' . esc_html__( 'AI backups', 'zinn-backups' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Let connected AI agents start a backup to your own storage, for a limited time and number of starts. They can never restore, delete or change where backups go.', 'zinn-backups' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'zinn_backups_ai_grant' );
		echo '<input type="hidden" name="action" value="zinn_backups_ai_grant">';
		if ( null !== $live ) {
			/* translators: 1: starts used, 2: starts allowed, 3: date and time it ends. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Allowed: %1$d of %2$d starts used, ends %3$s.', 'zinn-backups' ), (int) $live['starts_used'], (int) $live['max_starts'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $live['expires_at'] ) ) ) . '</strong></p>';
			echo '<p><button type="submit" name="revoke" value="1" class="button">' . esc_html__( 'Stop AI backups now', 'zinn-backups' ) . '</button></p>';
		} else {
			$ttls = array(
				3600   => __( '1 hour', 'zinn-backups' ),
				86400  => __( '24 hours', 'zinn-backups' ),
				604800 => __( '7 days', 'zinn-backups' ),
			);
			echo '<p><label>' . esc_html__( 'For', 'zinn-backups' ) . ' <select name="ttl">';
			foreach ( $ttls as $seconds => $label ) {
				echo '<option value="' . esc_attr( (string) $seconds ) . '"' . selected( Ai_Grant::DEFAULT_TTL, $seconds, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></label> <label>' . esc_html__( 'Starts allowed', 'zinn-backups' ) . ' <input type="number" name="max" min="1" max="' . esc_attr( (string) Ai_Grant::MAX_LIMIT ) . '" value="' . esc_attr( (string) Ai_Grant::DEFAULT_MAX ) . '"></label></p>';
			echo '<p><button type="submit" name="allow" value="1" class="button button-primary">' . esc_html__( 'Allow AI backups', 'zinn-backups' ) . '</button></p>';
		}
		echo '</form>';
		$log = array_slice( $grant->entries(), 0, 10 );
		if ( $log ) {
			echo '<h3>' . esc_html__( 'Backups AI agents started', 'zinn-backups' ) . '</h3><ul>';
			foreach ( $log as $row ) {
				echo '<li>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $row['time'] ?? 0 ) ) . ' · ' . (string) ( $row['client'] ?? '' ) . ' · ' . (string) ( $row['what'] ?? '' ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</section>';
	}

	/**
	 * "An AI agent started a backup" on the next admin screen view, once.
	 *
	 * @return void
	 */
	public static function ai_notice(): void {
		$at = (int) get_option( 'zinn_backups_ai_notice', 0 );
		if ( ! $at || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		delete_option( 'zinn_backups_ai_notice' );
		/* translators: %s: date and time. */
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( sprintf( __( 'Zinn® Backups: an AI agent started a backup at %s.', 'zinn-backups' ), wp_date( get_option( 'time_format' ), $at ) ) ) . '</p></div>';
	}
}

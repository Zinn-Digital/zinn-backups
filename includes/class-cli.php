<?php
/**
 * WP-CLI commands.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups;

use ZinnDigital\Backups\Storage\Destinations;

defined( 'ABSPATH' ) || exit;

/**
 * Back up, restore and import from the command line.
 *
 * ## EXAMPLES
 *
 *     wp zinn-backups destination add --type=s3 --provider=r2 --account=abc123 --bucket=my-backups --access-key=AKIA… --secret-key-env=R2_SECRET
 *     wp zinn-backups backup
 *     wp zinn-backups list
 *     wp zinn-backups restore zinn-backups/example-com-1a2b3c/20261008-101500-0a1b2c3d --yes
 *     wp zinn-backups import ./backup_2026-10-01-1200_Site_abc-db.gz ./backup_2026-10-01-1200_Site_abc-uploads.zip --yes
 *     printf '%s' "$R2_SECRET" | wp zinn-backups key set secret-key
 *     wp zinn-backups key get
 *     wp zinn-backups loader status
 *     wp zinn-backups overview --format=json
 *     wp zinn-backups settings set --part-mb=200 --include-core=no
 */
final class Cli {

	/**
	 * Make a backup now and wait for it to finish.
	 *
	 * [--database-only]
	 * : Only the database.
	 *
	 * [--files-only]
	 * : Only the files.
	 *
	 * [--note=<note>]
	 * : A note stored with the backup.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function backup( array $args, array $assoc ): void {
		try {
			$job = Backup_Job::create(
				array(
					'database' => ! isset( $assoc['files-only'] ),
					'files'    => ! isset( $assoc['database-only'] ),
					'note'     => (string) ( $assoc['note'] ?? '' ),
					'trigger'  => 'cli',
				)
			);
			$this->run( $job );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * List the backups in storage.
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function list( array $args, array $assoc ): void {
		try {
			$rows = array_map(
				static fn( array $b ): array => array(
					'remote'      => $b['remote'],
					'created'     => gmdate( 'Y-m-d H:i:s', (int) $b['created'] ) . ' UTC',
					'type'        => $b['type'],
					'size'        => size_format( (int) $b['size'] ),
					'encrypted'   => $b['encrypted'] ? 'yes' : 'no',
					'destination' => $b['destination'],
					'site'        => $b['site'],
				),
				Catalog::all( true )
			);
			\WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $rows, array( 'remote', 'created', 'type', 'size', 'encrypted', 'destination', 'site' ) );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Restore a backup (replaces this site's files and database).
	 *
	 * <remote>
	 * : The backup folder, as `wp zinn-backups list` shows it.
	 *
	 * [--destination=<id>]
	 * : Destination id (default: the first one holding it).
	 *
	 * [--database-only]
	 * : Only the database.
	 *
	 * [--files-only]
	 * : Only the files.
	 *
	 * [--passphrase-env=<variable>]
	 * : Name of an environment variable holding the passphrase of an encrypted backup.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function restore( array $args, array $assoc ): void {
		try {
			$remote      = trim( $args[0], '/' );
			$destination = (string) ( $assoc['destination'] ?? '' );
			if ( '' === $destination ) {
				foreach ( Catalog::all( true ) as $backup ) {
					if ( $backup['remote'] === $remote ) {
						$destination = $backup['destination'];
						break;
					}
				}
			}
			if ( '' === $destination ) {
				\WP_CLI::error( 'No saved destination holds that backup.' );
			}
			\WP_CLI::confirm( 'This replaces this site\'s files and database. Continue?', $assoc );
			$this->run(
				Restore_Job::from_backup(
					array(
						'destination' => $destination,
						'remote'      => $remote,
						'files'       => ! isset( $assoc['database-only'] ),
						'database'    => ! isset( $assoc['files-only'] ),
						'passphrase'  => isset( $assoc['passphrase-env'] ) ? (string) getenv( (string) $assoc['passphrase-env'] ) : '',
					)
				)
			);
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Import archives made by another backup or migration plugin (files or links).
	 *
	 * [<source>...]
	 * : Local files or https:// links.
	 *
	 * [--deploy-env=<variable>]
	 * : Name of an environment variable holding a deploy code made by Zinn® Backups Pro on another site.
	 *
	 * [--passphrase-env=<variable>]
	 * : Name of an environment variable holding the passphrase of an encrypted backup (deploy codes only).
	 *
	 * [--database-only]
	 * : Only the database.
	 *
	 * [--files-only]
	 * : Only the files.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function import( array $args, array $assoc ): void {
		try {
			\WP_CLI::confirm( 'This replaces this site\'s content and database. Continue?', $assoc );
			if ( isset( $assoc['deploy-env'] ) ) {
				$code = Deploy_Code::read( (string) getenv( (string) $assoc['deploy-env'] ) );
				$this->run(
					Restore_Job::from_backup(
						array(
							'urls'       => $code['urls'],
							'remote'     => $code['remote'],
							'files'      => ! isset( $assoc['database-only'] ),
							'database'   => ! isset( $assoc['files-only'] ),
							'passphrase' => isset( $assoc['passphrase-env'] ) ? (string) getenv( (string) $assoc['passphrase-env'] ) : '',
						)
					)
				);
				return;
			}
			if ( ! $args ) {
				\WP_CLI::error( 'Give an archive file or link, or --deploy-env.' );
			}
			$id     = Job::new_id();
			$dir    = Work_Dir::job( $id );
			$inputs = array();
			foreach ( $args as $index => $source ) {
				if ( preg_match( '#^https?://#', $source ) ) {
					$inputs[] = array(
						'url'  => Downloader::normalize( $source ),
						'name' => Downloader::name_for( $source ),
					);
					continue;
				}
				if ( ! is_readable( $source ) ) {
					\WP_CLI::error( "Cannot read {$source}." );
				}
				$target = $dir . '/upload-' . $index . '-' . sanitize_file_name( basename( $source ) );
				copy( $source, $target );
				$inputs[] = array(
					'path' => $target,
					'name' => basename( $source ),
				);
			}
			$this->run(
				Restore_Job::from_import(
					$inputs,
					array(
						'id'       => $id,
						'files'    => ! isset( $assoc['database-only'] ),
						'database' => ! isset( $assoc['files-only'] ),
					)
				)
			);
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Manage storage destinations.
	 *
	 * <action>
	 * : list, add, test or remove.
	 *
	 * [--id=<id>]
	 * : Destination id (test, remove; add to replace one).
	 *
	 * [--type=<type>]
	 * : s3, dropbox or gdrive.
	 *
	 * [--provider=<provider>]
	 * : r2, aws, wasabi, backblaze, digitalocean or other.
	 *
	 * [--account=<account>]
	 * : Cloudflare account id (R2).
	 *
	 * [--endpoint=<url>]
	 * : Endpoint (other S3-compatible).
	 *
	 * [--region=<region>]
	 * : Region.
	 *
	 * [--bucket=<bucket>]
	 * : Bucket.
	 *
	 * [--folder=<folder>]
	 * : Folder inside the storage.
	 *
	 * [--access-key=<key>]
	 * : Access key id.
	 *
	 * [--secret-key-env=<variable>]
	 * : Name of an environment variable holding the secret key (never pass a secret itself on the command line).
	 *
	 * [--label=<label>]
	 * : Name for the destination.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function destination( array $args, array $assoc ): void {
		try {
			switch ( $args[0] ?? 'list' ) {
				case 'add':
					list( $record, $secrets ) = Destinations::from_input(
						array(
							'id'            => $assoc['id'] ?? '',
							'type'          => $assoc['type'] ?? 's3',
							'provider'      => $assoc['provider'] ?? 'r2',
							'account'       => $assoc['account'] ?? '',
							'endpoint'      => $assoc['endpoint'] ?? '',
							'region'        => $assoc['region'] ?? '',
							'bucket'        => $assoc['bucket'] ?? '',
							'folder'        => $assoc['folder'] ?? '',
							'access_key'    => $assoc['access-key'] ?? '',
							'access_secret' => isset( $assoc['secret-key-env'] ) ? (string) getenv( (string) $assoc['secret-key-env'] ) : '',
							'label'         => $assoc['label'] ?? '',
						)
					);
					$saved                    = Settings::put_destination( $record, $secrets );
					Catalog::flush();
					\WP_CLI::success( 'Saved destination ' . $saved['id'] . '.' );
					return;
				case 'test':
					$record = Settings::destination( (string) ( $assoc['id'] ?? '' ) ) ?? ( Settings::destinations()[0] ?? null );
					if ( null === $record ) {
						\WP_CLI::error( 'No such destination.' );
					}
					Destinations::client( $record )->test();
					\WP_CLI::success( 'Connected: a test file was written and removed.' );
					return;
				case 'remove':
					if ( null === Settings::destination( (string) ( $assoc['id'] ?? '' ) ) ) {
						// It said "Removed." for an id that was never there (a typo removed nothing).
						\WP_CLI::error( __( 'No destination with that id. See: wp zinn-backups destination list', 'zinn-backups' ) );
					}
					Settings::delete_destination( (string) ( $assoc['id'] ?? '' ) );
					\WP_CLI::success( 'Removed.' );
					return;
				default:
					\WP_CLI\Utils\format_items(
						'table',
						array_map(
							static fn( array $r ): array => array(
								'id'    => $r['id'],
								'type'  => $r['type'],
								'label' => $r['label'],
								'ready' => Destinations::is_ready( $r ) ? 'yes' : 'no',
							),
							Settings::destinations()
						),
						array( 'id', 'type', 'label', 'ready' )
					);
			}
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Set, show or remove the keys that connect a storage destination.
	 *
	 * The value of `set` is read from STDIN (a hidden prompt on a terminal) or from the
	 * environment variable named by --from-env — never from the command line, where it would stay
	 * in the shell history. It is checked before it is saved. `get` never prints a key in full:
	 * only its last four characters (none at all for a short key).
	 *
	 * Keys: s3 — access-key, secret-key. dropbox — app-key, refresh-token. gdrive — client-id,
	 * client-secret, refresh-token.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : set, get or remove.
	 *
	 * [<name>]
	 * : Key name (required for set and remove; get shows every key when it is left out).
	 *
	 * [<value>...]
	 * : Refused. A key is never taken as an argument (see above); listed only so the refusal
	 * does not repeat the value back.
	 *
	 * [--id=<id>]
	 * : Destination id. May be left out when the site has one destination.
	 *
	 * [--from-env=<variable>]
	 * : set: read the value from this environment variable instead of STDIN.
	 *
	 * [--format=<format>]
	 * : get: table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * [--yes]
	 * : remove: do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     printf '%s' "$R2_SECRET" | wp zinn-backups key set secret-key
	 *     wp zinn-backups key set access-key --from-env=R2_ACCESS_KEY --id=d1a2b3c4d5e6
	 *     wp zinn-backups key get
	 *     wp zinn-backups key remove refresh-token --yes
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function key( array $args, array $assoc ): void {
		$action = (string) ( $args[0] ?? '' );
		$name   = (string) ( $args[1] ?? '' );
		if ( ! in_array( $action, array( 'set', 'get', 'remove' ), true ) ) {
			\WP_CLI::error( __( 'Use: wp zinn-backups key set|get|remove [<name>]', 'zinn-backups' ) );
		}
		if ( isset( $args[2] ) ) {
			// A value typed as an argument is already in the shell history: refuse it, say why.
			\WP_CLI::error( __( 'Do not put a key on the command line. Pipe it in on STDIN, or name an environment variable with --from-env.', 'zinn-backups' ) );
		}
		try {
			$record = Connection_Keys::destination( (string) ( $assoc['id'] ?? '' ) );
			$type   = (string) $record['type'];
			switch ( $action ) {
				case 'get':
					$rows = Connection_Keys::shown( $record );
					if ( '' !== $name ) {
						Connection_Keys::definition( $type, $name );
						$rows = array_values( array_filter( $rows, static fn( array $row ): bool => $row['key'] === $name ) );
					}
					\WP_CLI\Utils\format_items( 'json' === ( $assoc['format'] ?? 'table' ) ? 'json' : 'table', $rows, array( 'key', 'kind', 'value' ) );
					return;
				case 'set':
					Connection_Keys::definition( $type, $name );
					$masked = Connection_Keys::set( $record, $name, $this->read_key( $assoc, $name ) );
					Catalog::flush();
					/* translators: 1: key name, 2: destination id, 3: the key with all but its last characters hidden. */
					\WP_CLI::success( sprintf( __( 'Saved %1$s for destination %2$s: %3$s', 'zinn-backups' ), $name, (string) $record['id'], $masked ) );
					return;
				default:
					Connection_Keys::definition( $type, $name );
					if ( ! isset( $assoc['yes'] ) ) {
						/* translators: 1: key name, 2: destination id. */
						\WP_CLI::confirm( sprintf( __( 'Remove %1$s from destination %2$s? Backups to it stop until a new one is set.', 'zinn-backups' ), $name, (string) $record['id'] ) );
					}
					Connection_Keys::remove( $record, $name );
					Catalog::flush();
					/* translators: 1: key name, 2: destination id. */
					\WP_CLI::success( sprintf( __( 'Removed %1$s from destination %2$s.', 'zinn-backups' ), $name, (string) $record['id'] ) );
			}
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Show, install or remove the must-use loader that keeps backups running when the plugin is off.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : status, install or remove. install and remove also switch the "Keep running" setting.
	 * install prints the loader code for you to save into the must-use plugins folder (the
	 * plugin never writes it there); it reports success once the current loader is in place.
	 *
	 * ## EXAMPLES
	 *
	 *     wp zinn-backups loader status
	 *     wp zinn-backups loader install > wp-content/mu-plugins/zinn-backups-loader.php
	 *     wp zinn-backups loader remove
	 *
	 * @param array<int,string> $args Positional.
	 * @return void
	 */
	public function loader( array $args ): void {
		try {
			switch ( $args[0] ?? 'status' ) {
				case 'install':
				case 'remove':
					Settings::set_keep_running( 'install' === $args[0] );
					$result = Mu_Loader::sync();
					if ( 'install' === $args[0] && true !== $result && '' === Mu_Loader::blocked_reason() ) {
						// The plugin never writes the loader: print it for the site owner to save.
						// WP_CLI::line() adds a newline and the source already ends in one, so
						// printed as-is a saved copy ended in a blank line and never counted as current.
						\WP_CLI::line( rtrim( Mu_Loader::source(), "\n" ) );
						\WP_CLI::warning( $result );
						return;
					}
					if ( true !== $result ) {
						\WP_CLI::error( $result );
					}
					\WP_CLI::success( 'install' === $args[0] ? __( 'The loader is in place.', 'zinn-backups' ) : __( 'The loader is removed.', 'zinn-backups' ) );
					return;
				case 'status':
					$rows = array(
						array(
							'field' => 'setting',
							'value' => Mu_Loader::wanted() ? 'on' : 'off',
						),
						array(
							'field' => 'installed',
							'value' => Mu_Loader::installed() ? 'yes' : 'no',
						),
						array(
							'field' => 'path',
							'value' => Mu_Loader::path(),
						),
						array(
							'field' => 'loaded_by',
							'value' => Mu_Loader::loaded_by_mu() ? 'mu-loader' : 'plugin',
						),
						array(
							'field' => 'blocked',
							'value' => Mu_Loader::blocked_reason(),
						),
					);
					\WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
					return;
				default:
					\WP_CLI::error( __( 'Use: wp zinn-backups loader status|install|remove', 'zinn-backups' ) );
			}
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Read a key for `key set`: an environment variable, a hidden prompt, or STDIN.
	 *
	 * @param array<string,string> $assoc Options.
	 * @param string               $name  Key name (for the prompt).
	 * @return string
	 */
	private function read_key( array $assoc, string $name ): string {
		if ( isset( $assoc['from-env'] ) ) {
			$value = getenv( (string) $assoc['from-env'] );
			if ( false === $value || '' === $value ) {
				\WP_CLI::error( __( 'That environment variable is not set or is empty.', 'zinn-backups' ) );
			}
			return (string) $value;
		}
		if ( function_exists( 'stream_isatty' ) && stream_isatty( STDIN ) ) {
			return (string) \cli\prompt( $name, false, ': ', true );
		}
		return (string) stream_get_contents( STDIN, 4096 );
	}

	/**
	 * Show the current job.
	 *
	 * @return void
	 */
	public function status(): void {
		try {
			$job = Runner::current();
			\WP_CLI::line( null === $job ? 'No job.' : (string) wp_json_encode( $job->summary(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Is this site protected now, and if not, why not.
	 *
	 * Protected = a switched-on storage is signed in AND a backup finished in the last 7 days.
	 * Exits 1 when the site is not protected, so a monitor can run it.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function overview( array $args, array $assoc ): void {
		$view = Overview::now();
		if ( 'json' === ( $assoc['format'] ?? 'table' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $view, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		} else {
			$rows = array(
				array(
					'field' => 'protected',
					'value' => $view['protected'] ? 'yes' : 'no',
				),
				array(
					'field' => 'problems',
					'value' => implode( ', ', $view['problems'] ),
				),
				array(
					'field' => 'last_backup',
					'value' => null === $view['last_backup'] ? '' : $view['last_backup']['status'] . ' ' . $view['last_backup']['at'],
				),
				array(
					'field' => 'last_successful_backup',
					'value' => null === $view['last_successful_backup'] ? '' : $view['last_successful_backup']['at'],
				),
				array(
					'field' => 'destinations_ready',
					'value' => $view['destinations_ready'] . '/' . $view['destinations'],
				),
				array(
					'field' => 'running',
					'value' => $view['running'] ? 'yes' : 'no',
				),
			);
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
		}
		if ( ! $view['protected'] ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Read or change the backup settings (storage is managed with `destination`).
	 *
	 * <action>
	 * : get or set.
	 * ---
	 * options:
	 *   - get
	 *   - set
	 * ---
	 *
	 * [--include-core=<yes|no>]
	 * : Include WordPress core files in a backup.
	 *
	 * [--part-mb=<mb>]
	 * : Archive part size in MB (10 to 2000).
	 *
	 * [--leave-out=<paths>]
	 * : Folders to leave out, one per line (relative to the WordPress root).
	 *
	 * [--mcp=<yes|no>]
	 * : Allow AI agents (MCP) to read this site's backups.
	 *
	 * @param array<int,string>    $args  Positional.
	 * @param array<string,string> $assoc Options.
	 * @return void
	 */
	public function settings( array $args, array $assoc ): void {
		if ( 'set' === ( $args[0] ?? 'get' ) ) {
			try {
				Settings::save_general( self::settings_input( Settings::all(), $assoc ) );
			} catch ( \InvalidArgumentException $e ) {
				self::fail( $e );
			}
		}
		$settings = Settings::all();
		unset( $settings['destinations'] );
		\WP_CLI::line( (string) wp_json_encode( $settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * The save_general() input for `settings set`: current values, with only the given flags changed.
	 *
	 * @param array<string,mixed>  $current Settings::all().
	 * @param array<string,string> $assoc   Options.
	 * @return array<string,mixed>
	 * @throws \InvalidArgumentException When a yes/no flag or the part size is not valid.
	 */
	public static function settings_input( array $current, array $assoc ): array {
		$input = array(
			'include_core' => ! empty( $current['include_core'] ),
			'leave_out'    => (string) ( $current['leave_out'] ?? '' ),
			'part_mb'      => (int) ( $current['part_mb'] ?? 100 ),
		);
		foreach ( array(
			'include-core' => 'include_core',
			'mcp'          => 'mcp',
		) as $flag => $key ) {
			if ( ! array_key_exists( $flag, $assoc ) ) {
				continue;
			}
			$value = strtolower( (string) $assoc[ $flag ] );
			if ( ! in_array( $value, array( 'yes', 'no' ), true ) ) {
				throw new \InvalidArgumentException( sprintf( '--%s must be yes or no.', esc_html( $flag ) ) );
			}
			$input[ $key ] = 'yes' === $value;
		}
		if ( array_key_exists( 'part-mb', $assoc ) ) {
			$mb = (string) $assoc['part-mb'];
			if ( ! ctype_digit( $mb ) || (int) $mb < 10 || (int) $mb > 2000 ) {
				throw new \InvalidArgumentException( '--part-mb must be a whole number from 10 to 2000.' );
			}
			$input['part_mb'] = (int) $mb;
		}
		if ( array_key_exists( 'leave-out', $assoc ) ) {
			$input['leave_out'] = str_replace( '\n', "\n", (string) $assoc['leave-out'] );
		}
		return $input;
	}

	/**
	 * Cancel the current job.
	 *
	 * @return void
	 */
	public function cancel(): void {
		try {
			Runner::cancel();
			\WP_CLI::success( 'Cancelled.' );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Report a refused or failed command as a WP-CLI error (exit 1) instead of a PHP fatal.
	 *
	 * Bad input (InvalidArgumentException) and a refusal or storage failure (RuntimeException,
	 * which Remote_Error extends) both carry a message written for the person at the terminal;
	 * uncaught, PHP printed a fatal with a stack trace instead (`destination add` with no
	 * --bucket, 1.0.6-1.0.7).
	 *
	 * @param \Exception $e The refusal.
	 * @return void
	 */
	private static function fail( \Exception $e ): void {
		// The messages are escaped for an admin page; a terminal wants the plain text.
		\WP_CLI::error( html_entity_decode( $e->getMessage(), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Start a job and run it to the end.
	 *
	 * @param Job $job The job.
	 * @return void
	 */
	private function run( Job $job ): void {
		Runner::start( $job );
		for ( ;; ) {
			$summary = Runner::tick( 300.0 );
			if ( null === $summary ) {
				\WP_CLI::error( 'The job disappeared.' );
			}
			if ( 'running' !== $summary['status'] ) {
				break;
			}
			$current = Runner::current();
			$wait    = null !== $current ? (int) ( $current->state['retry_after'] ?? 0 ) - time() : 0;
			if ( $wait > 0 ) {
				sleep( min( $wait, 300 ) );
			}
		}
		Catalog::flush();
		if ( 'restore' === $summary['type'] && 'done' === $summary['status'] ) {
			// From the command line a cache plugin's purge hook only adds a response header that
			// nothing sends, so ask the cache plugins' own commands (measured on a hosted site,
			// 2026-10-08: LiteSpeed kept serving the pre-restore page).
			foreach ( array( 'litespeed-purge all', 'zinn-cache purge all' ) as $command ) {
				\WP_CLI::runcommand(
					$command,
					array(
						'return'     => true,
						'exit_error' => false,
						'launch'     => false,
					)
				);
			}
		}
		if ( 'done' !== $summary['status'] ) {
			\WP_CLI::error( (string) ( '' !== (string) $summary['error'] ? $summary['error'] : $summary['status'] ) );
		}
		\WP_CLI::success( (string) wp_json_encode( $summary['result'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}

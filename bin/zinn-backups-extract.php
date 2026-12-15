<?php
/**
 * Zinn® Backups standalone extractor: open a backup WITHOUT WordPress.
 *
 * A site that is down cannot run the plugin's restore. This one file lists, checks and extracts
 * a Zinn® Backups backup folder on any computer or host with PHP 8 on the command line, including
 * encrypted backups (Zinn® Backups Pro) and incremental chains. It needs only PHP's zip extension
 * (and sodium for encrypted backups); WordPress is never loaded.
 *
 *   php zinn-backups-extract.php info    <backup folder>
 *   php zinn-backups-extract.php list    <backup folder>
 *   php zinn-backups-extract.php extract <backup folder> <destination> [--only=<path prefix>]
 *
 * The backup folder is the one holding `manifest.json` (download it from your storage first).
 * An incremental backup also reads the earlier backups it names, from folders beside it.
 * The passphrase of an encrypted backup is read from the ZINN_BACKUPS_PASSPHRASE environment
 * variable or typed at the prompt, never from the command line (it would show in the process
 * list). Messages follow LANG (or --locale=ar) when the plugin's languages folder is beside it.
 *
 * ⛔ Web requests exit at once: the guard below lets only the PHP command line through, so a copy
 * left in a public folder does nothing when it is opened in a browser.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups\Extract;

if ( ! defined( 'ABSPATH' ) ) {
	// Not inside WordPress: carry on only on the PHP command line (Plugin Check wants this plain form).
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions, WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.GlobalVariablesOverride -- a command-line tool that runs WITHOUT WordPress: plain PHP file functions, plain-text terminal output (no HTML to escape), and its own catalogue lookup.

/**
 * True when PHP can call the function: it exists AND the host has not listed it in
 * disable_functions (on PHP 8 calling a disabled function is a fatal error '@' does not stop).
 *
 * @param string $name Function name.
 * @return bool
 */
function can_call( string $name ): bool {
	if ( ! function_exists( $name ) ) {
		return false;
	}
	$off = array_map( 'trim', explode( ',', strtolower( (string) ini_get( 'disable_functions' ) ) ) );
	return ! in_array( strtolower( $name ), $off, true );
}

/**
 * Translations loaded from the plugin's catalogue for the chosen locale.
 *
 * @var array<string,string>|null
 */
$GLOBALS['zinn_backups_extract_messages'] = null;

/**
 * Translate a message from the plugin's own catalogue (the same strings WordPress uses).
 *
 * @param string $text   English text.
 * @param string $domain Text domain (always zinn-backups).
 * @return string
 */
function __( string $text, string $domain = 'zinn-backups' ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- namespaced, so it is ZinnDigital\Backups\Extract\__().
	unset( $domain );
	$messages = $GLOBALS['zinn_backups_extract_messages'] ?? array();
	return isset( $messages[ $text ] ) && '' !== $messages[ $text ] ? (string) $messages[ $text ] : $text;
}

/**
 * Load the catalogue for a locale such as `ar`, `pt_BR` or `de_DE.UTF-8`.
 *
 * @param string $locale Locale.
 * @return void
 */
function load_locale( string $locale ): void {
	$locale = (string) preg_replace( '/[.@].*$/', '', $locale );
	$dir    = dirname( __DIR__ ) . '/languages';
	foreach ( array_unique( array( $locale, (string) strtok( $locale, '_' ) ) ) as $try ) {
		$file = $dir . '/zinn-backups-' . $try . '.l10n.php';
		if ( '' !== $try && preg_match( '/^[A-Za-z_]+$/', $try ) && is_file( $file ) ) {
			$data                                     = include $file;
			$GLOBALS['zinn_backups_extract_messages'] = is_array( $data ) && is_array( $data['messages'] ?? null ) ? $data['messages'] : array();
			return;
		}
	}
}

/**
 * Print a line.
 *
 * @param string $line Text.
 * @return void
 */
function say( string $line ): void {
	fwrite( STDOUT, $line . "\n" );
}

/**
 * Stop with a message the user can act on.
 *
 * @param string $message Sentence.
 * @return never
 * @throws \RuntimeException Always.
 */
function fail( string $message ): never {
	throw new \RuntimeException( $message );
}

/**
 * Whether a name inside a backup is a safe relative path (no `..`, no absolute path, no drive).
 *
 * @param string $name Name.
 * @return bool
 */
function safe_name( string $name ): bool {
	$name = str_replace( '\\', '/', $name );
	if ( '' === $name || str_contains( $name, "\0" ) || str_starts_with( $name, '/' ) || preg_match( '#^[A-Za-z]:#', $name ) ) {
		return false;
	}
	return ! in_array( '..', explode( '/', $name ), true );
}

/**
 * Read a backup folder's manifest.
 *
 * @param string $folder Folder.
 * @return array<string,mixed>
 */
function manifest( string $folder ): array {
	$file = rtrim( $folder, '/\\' ) . '/manifest.json';
	if ( ! is_file( $file ) ) {
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( 'No manifest.json in %s. Download the whole backup folder from your storage; a folder without a manifest is an unfinished backup.', 'zinn-backups' ), $folder ) );
	}
	$data = json_decode( (string) file_get_contents( $file ), true );
	if ( ! is_array( $data ) || 'zinn-backups' !== ( $data['format'] ?? '' ) ) {
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( '%s is not a Zinn® Backups manifest.', 'zinn-backups' ), $file ) );
	}
	return $data;
}

/**
 * The passphrase for encrypted files, asked once.
 *
 * @return string
 */
function passphrase(): string {
	static $passphrase = null;
	if ( null !== $passphrase ) {
		return $passphrase;
	}
	$env = getenv( 'ZINN_BACKUPS_PASSPHRASE' );
	if ( is_string( $env ) && '' !== $env ) {
		$passphrase = $env;
		return $passphrase;
	}
	if ( ! function_exists( 'stream_isatty' ) || ! stream_isatty( STDIN ) ) {
		fail( __( 'This backup is encrypted. Set the ZINN_BACKUPS_PASSPHRASE environment variable, or run the extractor in a terminal to type the passphrase.', 'zinn-backups' ) );
	}
	fwrite( STDOUT, __( 'Encryption passphrase:', 'zinn-backups' ) . ' ' );
	$tty = '\\' !== DIRECTORY_SEPARATOR && can_call( 'shell_exec' );
	if ( $tty ) {
		shell_exec( 'stty -echo' );
	}
	$passphrase = rtrim( (string) fgets( STDIN ), "\r\n" );
	if ( $tty ) {
		shell_exec( 'stty echo' );
	}
	fwrite( STDOUT, "\n" );
	return $passphrase;
}

/**
 * Decrypt a `.zbenc` file (format: `ZBENC1` · salt · secretstream header · sealed 1 MiB chunks).
 *
 * @param string $from Encrypted file.
 * @param string $to   Plain output.
 * @return void
 */
function decrypt( string $from, string $to ): void {
	if ( ! function_exists( 'sodium_crypto_secretstream_xchacha20poly1305_init_pull' ) ) {
		fail( __( 'This backup is encrypted and this PHP has no sodium extension. Run the extractor with a PHP that has sodium (it is built in since PHP 7.2).', 'zinn-backups' ) );
	}
	$in   = fopen( $from, 'rb' );
	$head = false === $in ? '' : (string) fread( $in, 6 + SODIUM_CRYPTO_PWHASH_SALTBYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES );
	if ( false === $in || ! str_starts_with( $head, 'ZBENC1' ) ) {
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( '%s is not an encrypted Zinn® Backups file.', 'zinn-backups' ), basename( $from ) ) );
	}
	$salt  = substr( $head, 6, SODIUM_CRYPTO_PWHASH_SALTBYTES );
	$key   = sodium_crypto_pwhash( SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, passphrase(), $salt, SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13 );
	$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull( substr( $head, 6 + SODIUM_CRYPTO_PWHASH_SALTBYTES ), $key );
	$out   = fopen( $to, 'wb' );
	$final = false;
	while ( ! feof( $in ) ) {
		$cipher = (string) fread( $in, 1048576 + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES );
		if ( '' === $cipher ) {
			break;
		}
		$result = sodium_crypto_secretstream_xchacha20poly1305_pull( $state, $cipher );
		if ( false === $result ) {
			fclose( $out );
			unlink( $to );
			/* translators: %s is a file name, folder, backup id or count. */
			fail( sprintf( __( '%s could not be decrypted: the passphrase is wrong or the file is damaged.', 'zinn-backups' ), basename( $from ) ) );
		}
		fwrite( $out, $result[0] );
		$final = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $result[1];
	}
	fclose( $in );
	fclose( $out );
	if ( ! $final ) {
		unlink( $to );
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( '%s is incomplete: download it again.', 'zinn-backups' ), basename( $from ) ) );
	}
}

/**
 * A backup file as a plain local path: checked against the manifest's sha256 and decrypted when needed.
 *
 * @param string                   $folder Backup folder.
 * @param string                   $name   Plain name (`files-0001.zip`, `database.sql.gz`).
 * @param array<string,mixed>|null $entry  Manifest entry (`name`, `sha256`, `encrypted`), if known.
 * @param string                   $work   Scratch folder.
 * @return string
 */
function local_file( string $folder, string $name, ?array $entry, string $work ): string {
	$stored = is_array( $entry ) && isset( $entry['name'] ) ? (string) $entry['name'] : $name;
	$path   = rtrim( $folder, '/\\' ) . '/' . basename( $stored );
	if ( ! is_file( $path ) && is_file( $path . '.zbenc' ) ) {
		$path .= '.zbenc';
	}
	if ( ! is_file( $path ) ) {
		/* translators: the placeholders are file names, folders, backup ids, dates or counts, in order. */
		fail( sprintf( __( '%1$s is missing from %2$s. Download it from your storage into that folder and run the extractor again.', 'zinn-backups' ), basename( $path ), $folder ) );
	}
	if ( is_array( $entry ) && ! empty( $entry['sha256'] ) && ! hash_equals( (string) $entry['sha256'], (string) hash_file( 'sha256', $path ) ) ) {
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( '%s does not match the checksum in the manifest: download it again.', 'zinn-backups' ), basename( $path ) ) );
	}
	if ( 'ZBENC1' !== (string) file_get_contents( $path, false, null, 0, 6 ) ) {
		return $path;
	}
	$plain = $work . '/' . md5( $path ) . '-' . basename( $name );
	if ( ! is_file( $plain ) ) {
		decrypt( $path, $plain );
	}
	return $plain;
}

/**
 * Every file of the backup and where it lives: `[path, size, backup id, part]`.
 *
 * @param string              $folder Backup folder.
 * @param array<string,mixed> $man    Manifest.
 * @param string              $work   Scratch folder.
 * @return list<array{0:string,1:int,2:string,3:string}>
 */
function entries( string $folder, array $man, string $work ): array {
	$rows = array();
	if ( is_array( $man['index'] ?? null ) ) {
		$index = local_file( $folder, 'files-index.ndjson.gz', $man['index'], $work );
		$lines = can_call( 'gzfile' ) ? gzfile( $index ) : false;
		if ( false === $lines ) {
			fail( __( 'This PHP cannot read compressed files (zlib is missing), so the backup index could not be read.', 'zinn-backups' ) );
		}
		foreach ( $lines as $line ) {
			$row = json_decode( $line, true );
			if ( is_array( $row ) && 5 === count( $row ) ) {
				$rows[] = array( (string) $row[0], (int) $row[1], (string) $row[3], (string) $row[4] );
			}
		}
		return $rows;
	}
	foreach ( (array) ( $man['parts'] ?? array() ) as $part ) {
		$plain = preg_replace( '/\.zbenc$/', '', (string) ( $part['name'] ?? '' ) );
		$zip   = open_zip( local_file( $folder, (string) $plain, $part, $work ) );
		for ( $i = 0, $n = $zip->count(); $i < $n; $i++ ) {
			$stat   = $zip->statIndex( $i );
			$rows[] = array( (string) $stat['name'], (int) $stat['size'], (string) ( $man['id'] ?? '' ), (string) $plain );
		}
		$zip->close();
	}
	return $rows;
}

/**
 * Open a zip part.
 *
 * @param string $path Plain zip.
 * @return \ZipArchive
 */
function open_zip( string $path ): \ZipArchive {
	if ( ! class_exists( \ZipArchive::class ) ) {
		fail( __( 'This PHP has no zip extension. Install php-zip (or use a PHP that has it) and run the extractor again.', 'zinn-backups' ) );
	}
	$zip = new \ZipArchive();
	if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( '%s is not a readable zip file: download it again.', 'zinn-backups' ), basename( $path ) ) );
	}
	return $zip;
}

/**
 * Run a command.
 *
 * @param array<int,string> $argv Arguments without the script name.
 * @return int Exit code.
 */
function main( array $argv ): int {
	$only = '';
	$args = array();
	foreach ( $argv as $arg ) {
		if ( str_starts_with( $arg, '--locale=' ) ) {
			load_locale( substr( $arg, 9 ) );
		} elseif ( str_starts_with( $arg, '--only=' ) ) {
			$only = ltrim( str_replace( '\\', '/', substr( $arg, 7 ) ), '/' );
		} else {
			$args[] = $arg;
		}
	}
	$command = $args[0] ?? '';
	$folder  = $args[1] ?? '';
	if ( ! in_array( $command, array( 'info', 'list', 'extract' ), true ) || '' === $folder || ( 'extract' === $command && empty( $args[2] ) ) ) {
		// The argument names are translated on their own and the brackets stay in code: a
		// translator (human or machine) must never see `<destination>` as markup to rewrite.
		$arg_folder = '<' . __( 'backup folder', 'zinn-backups' ) . '>';
		$arg_dest   = '<' . __( 'destination', 'zinn-backups' ) . '>';
		$arg_prefix = '<' . __( 'path prefix', 'zinn-backups' ) . '>';
		/* translators: %s: the command line, e.g. "php zinn-backups-extract.php info|list <backup folder>". */
		say( sprintf( __( 'Usage: %s', 'zinn-backups' ), 'php zinn-backups-extract.php info|list ' . $arg_folder ) );
		say( '       php zinn-backups-extract.php extract ' . $arg_folder . ' ' . $arg_dest . ' [--only=' . $arg_prefix . ']' );
		return 2;
	}
	$man  = manifest( $folder );
	$work = sys_get_temp_dir() . '/zinn-backups-extract-' . ( can_call( 'getmypid' ) ? getmypid() : bin2hex( random_bytes( 6 ) ) );
	if ( ! is_dir( $work ) ) {
		mkdir( $work, 0700, true );
	}
	try {
		if ( 'info' === $command ) {
			$site = (array) ( $man['site'] ?? array() );
			/* translators: the placeholders are file names, folders, backup ids, dates or counts, in order. */
			say( sprintf( __( 'Backup %1$s (%2$s), made %3$s', 'zinn-backups' ), (string) ( $man['id'] ?? '' ), (string) ( $man['type'] ?? 'full' ), gmdate( 'Y-m-d H:i', (int) ( $man['created'] ?? 0 ) ) . ' UTC' ) );
			/* translators: the placeholders are file names, folders, backup ids, dates or counts, in order. */
			say( sprintf( __( 'Site: %1$s (WordPress %2$s, table prefix %3$s)', 'zinn-backups' ), (string) ( $site['home'] ?? '' ), (string) ( $site['wordpress'] ?? '' ), (string) ( $site['prefix'] ?? '' ) ) );
			/* translators: the placeholders are file names, folders, backup ids, dates or counts, in order. */
			say( sprintf( __( 'Files: %1$d in %2$d parts; encrypted: %3$s', 'zinn-backups' ), (int) ( $man['files']['count'] ?? 0 ), count( (array) ( $man['parts'] ?? array() ) ), empty( $man['encrypted'] ) ? __( 'no', 'zinn-backups' ) : __( 'yes', 'zinn-backups' ) ) );
			foreach ( (array) ( $man['uses'] ?? array() ) as $id ) {
				if ( (string) ( $man['id'] ?? '' ) !== (string) $id ) {
					/* translators: %s is a file name, folder, backup id or count. */
					say( sprintf( __( 'Also needs the earlier backup folder %s beside this one.', 'zinn-backups' ), (string) $id ) );
				}
			}
			return 0;
		}
		$rows = entries( $folder, $man, $work );
		if ( 'list' === $command ) {
			foreach ( $rows as $row ) {
				say( $row[0] . "\t" . $row[1] );
			}
			/* translators: %s is a file name, folder, backup id or count. */
			say( sprintf( __( '%d files, plus the database.', 'zinn-backups' ), count( $rows ) ) );
			return 0;
		}
		return extract_all( $folder, $man, $rows, (string) $args[2], $only, $work );
	} finally {
		foreach ( (array) glob( $work . '/*' ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $work );
	}
}

/**
 * Extract every file (or those under `--only`) and the database into the destination.
 *
 * @param string                                        $folder Backup folder.
 * @param array<string,mixed>                           $man    Manifest.
 * @param list<array{0:string,1:int,2:string,3:string}> $rows   Entries.
 * @param string                                        $dest   Destination folder.
 * @param string                                        $only   Path prefix, or ''.
 * @param string                                        $work   Scratch folder.
 * @return int Exit code.
 */
function extract_all( string $folder, array $man, array $rows, string $dest, string $only, string $work ): int {
	if ( ! is_dir( $dest ) && ! mkdir( $dest, 0755, true ) ) {
		/* translators: %s is a file name, folder, backup id or count. */
		fail( sprintf( __( 'The destination %s could not be created.', 'zinn-backups' ), $dest ) );
	}
	$dest    = rtrim( (string) realpath( $dest ), '/\\' );
	$by_part = array();
	$refused = 0;
	foreach ( $rows as $row ) {
		if ( '' !== $only && ! str_starts_with( $row[0], $only ) ) {
			continue;
		}
		if ( ! safe_name( $row[0] ) ) {
			++$refused;
			continue;
		}
		$by_part[ $row[2] . "\0" . $row[3] ][] = $row[0];
	}
	$base    = dirname( rtrim( $folder, '/\\' ) );
	$own     = (string) ( $man['id'] ?? '' );
	$written = 0;
	foreach ( $by_part as $key => $names ) {
		list( $id, $part ) = explode( "\0", (string) $key, 2 );
		$dir               = $id === $own || '' === $id ? $folder : $base . '/' . basename( $id );
		$entry             = null;
		$parts             = $id === $own || '' === $id ? (array) ( $man['parts'] ?? array() ) : (array) ( manifest( $dir )['parts'] ?? array() );
		foreach ( $parts as $candidate ) {
			if ( preg_replace( '/\.zbenc$/', '', (string) ( $candidate['name'] ?? '' ) ) === $part ) {
				$entry = $candidate;
			}
		}
		$zip = open_zip( local_file( $dir, $part, $entry, $work ) );
		foreach ( $names as $name ) {
			$from = $zip->getStream( $name );
			if ( false === $from ) {
				/* translators: the placeholders are file names, folders, backup ids, dates or counts, in order. */
				fail( sprintf( __( '%1$s is missing from %2$s.', 'zinn-backups' ), $name, $part ) );
			}
			$target = $dest . '/' . $name;
			if ( ! is_dir( dirname( $target ) ) ) {
				mkdir( dirname( $target ), 0755, true );
			}
			$to = fopen( $target, 'wb' );
			stream_copy_to_stream( $from, $to );
			fclose( $to );
			fclose( $from );
			++$written;
		}
		$zip->close();
	}
	if ( '' === $only && is_array( $man['database'] ?? null ) ) {
		$sql = local_file( $folder, 'database.sql.gz', $man['database'], $work );
		$in  = can_call( 'gzopen' ) ? gzopen( $sql, 'rb' ) : false;
		if ( false === $in ) {
			fail( __( 'This PHP cannot read compressed files (zlib is missing), so the database could not be extracted.', 'zinn-backups' ) );
		}
		$out = fopen( $dest . '/database.sql', 'wb' );
		while ( ! gzeof( $in ) ) {
			fwrite( $out, (string) gzread( $in, 1048576 ) );
		}
		gzclose( $in );
		fclose( $out );
		/* translators: %s is a file name, folder, backup id or count. */
		say( sprintf( __( 'Database written to %s', 'zinn-backups' ), $dest . '/database.sql' ) );
	}
	if ( $refused > 0 ) {
		/* translators: %s is a file name, folder, backup id or count. */
		say( sprintf( __( '%d files with an unsafe path were not written.', 'zinn-backups' ), $refused ) );
	}
	/* translators: the placeholders are file names, folders, backup ids, dates or counts, in order. */
	say( sprintf( __( '%1$d files written to %2$s', 'zinn-backups' ), $written, $dest ) );
	return 0;
}

if ( 'cli' === PHP_SAPI && ! defined( 'ABSPATH' ) && isset( $argv ) && realpath( (string) $argv[0] ) === __FILE__ ) {
	$zinn_backups_lang = (string) ( getenv( 'LC_ALL' ) ? getenv( 'LC_ALL' ) : getenv( 'LANG' ) );
	if ( '' !== $zinn_backups_lang && 'C' !== $zinn_backups_lang && ! str_starts_with( $zinn_backups_lang, 'en' ) ) {
		load_locale( $zinn_backups_lang );
	}
	try {
		exit( main( array_slice( $argv, 1 ) ) );
	} catch ( \RuntimeException $e ) {
		fwrite( STDERR, $e->getMessage() . "\n" );
		exit( 1 );
	}
}

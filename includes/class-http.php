<?php
/**
 * A thin wrapper over the WordPress HTTP API that turns every failure into an exception.
 *
 * @package ZinnDigital\Backups
 */

declare( strict_types=1 );

namespace ZinnDigital\Backups;

defined( 'ABSPATH' ) || exit;

/**
 * ⛔ Every storage call goes through here, so a provider's error text reaches the person who
 * has to fix it (wrong key, full Dropbox, bucket missing) instead of a bare "failed".
 */
final class Http {

	/**
	 * Send a request.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $url     URL.
	 * @param array<string,string> $headers Request headers.
	 * @param string|null          $body    Request body.
	 * @param int                  $timeout Seconds.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 * @throws Remote_Error On a transport failure.
	 */
	public static function request( string $method, string $url, array $headers = array(), ?string $body = null, int $timeout = 120 ): array {
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => 0,
			'user-agent'  => 'ZinnBackups/' . ZINN_BACKUPS_VERSION . '; ' . home_url( '/' ),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			throw self::certificate_error( $url, $response->get_error_message() ) ?? new Remote_Error( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped in certificate_error().
				/* translators: %s: the network error message. */
				sprintf( esc_html__( 'The storage service could not be reached: %s', 'zinn-backups' ), esc_html( $response->get_error_message() ) ),
				0
			);
		}
		$out_headers = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$out_headers[ strtolower( (string) $name ) ] = is_array( $value ) ? (string) end( $value ) : (string) $value;
		}
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $out_headers,
			'body'    => (string) wp_remote_retrieve_body( $response ),
		);
	}

	/**
	 * Why a certificate was refused, read from the network error text: 'date', 'name', 'trust',
	 * or '' when the error is about something else. Pure.
	 *
	 * The texts are those of cURL with OpenSSL and with GnuTLS, and of WordPress's own fallback
	 * without cURL. None of them is translated.
	 *
	 * @param string $error The network error message.
	 * @return string
	 */
	public static function certificate_problem( string $error ): string {
		if ( preg_match( '/certificate (?:has expired|is not yet valid|is not yet activated)|(?:expired|not yet activated) certificate/i', $error ) ) {
			return 'date';
		}
		if ( preg_match( '/no alternative certificate subject name|certificate subject name .*does not match|certificate did not match the requested domain|certificate owner does not match|no matching subject alternative name/i', $error ) ) {
			return 'name';
		}
		if ( preg_match( '/SSL certificate problem|certificate verif(?:y|ication) (?:failed|locations)|server verification failed|certificate for the host could not be verified|unable to get (?:local )?issuer certificate|self.signed certificate|error adding trust anchors/i', $error ) ) {
			return 'trust';
		}
		return '';
	}

	/**
	 * The error that says in plain words what is wrong with a certificate and who can repair it,
	 * or null when the network error is about something else.
	 *
	 * @param string $url   The address that was asked.
	 * @param string $error The network error message.
	 * @return Remote_Error|null
	 */
	public static function certificate_error( string $url, string $error ): ?Remote_Error {
		$problem = self::certificate_problem( $error );
		if ( '' === $problem ) {
			return null;
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'date' === $problem ) {
			/* translators: %s: the storage's host name. */
			$text = __( 'The SSL certificate of %s is not valid today, so no connection was made. Either the certificate has expired, or the clock of this server is wrong. If the storage is your own, renew its certificate. If it is not, ask your web host to check the date and time of the server.', 'zinn-backups' );
		} elseif ( 'name' === $problem ) {
			/* translators: %s: the storage's host name. */
			$text = __( 'The SSL certificate shown by %s belongs to another address, so no connection was made. Check the storage address for a typing mistake. If the storage is your own, its certificate must name this address.', 'zinn-backups' );
		} else {
			/* translators: %s: the storage's host name. */
			$text = __( 'This server cannot verify the SSL certificate of %s, so no connection was made. Ask your web host to update the certificate authorities (CA certificates) that PHP and cURL trust on this server. If the storage is your own, its certificate must come from a public certificate authority and be installed with its whole chain.', 'zinn-backups' );
		}
		return new Remote_Error(
			esc_html(
				sprintf( $text, $host ) . ' ' . sprintf(
					/* translators: %s: the network error message, in English, for the web host. */
					__( 'Technical detail for your web host: %s', 'zinn-backups' ),
					$error
				)
			),
			Remote_Error::CERTIFICATE
		);
	}

	/**
	 * Throw unless the status is in the accepted set.
	 *
	 * @param array{status:int, headers:array<string,string>, body:string} $response The response.
	 * @param int[]                                                        $ok       Accepted statuses.
	 * @param string                                                       $service  Name of the service, for the message.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 * @throws Remote_Error When the status is not accepted.
	 */
	public static function expect( array $response, array $ok, string $service ): array {
		if ( in_array( $response['status'], $ok, true ) ) {
			return $response;
		}
		$detail = self::error_detail( $response['body'] );
		throw new Remote_Error(
			sprintf(
				/* translators: 1: service name, 2: HTTP status code, 3: the service's own error text. */
				esc_html__( '%1$s answered with HTTP %2$d: %3$s', 'zinn-backups' ),
				esc_html( $service ),
				(int) $response['status'],
				esc_html( $detail )
			),
			(int) $response['status']
		);
	}

	/**
	 * Pull a readable message out of a JSON or XML error body.
	 *
	 * @param string $body Response body.
	 * @return string
	 */
	public static function error_detail( string $body ): string {
		$json = json_decode( $body, true );
		if ( is_array( $json ) ) {
			foreach ( array( 'error_summary', 'error_description', 'message' ) as $key ) {
				if ( isset( $json[ $key ] ) && is_string( $json[ $key ] ) ) {
					return $json[ $key ];
				}
			}
			if ( isset( $json['error']['message'] ) && is_string( $json['error']['message'] ) ) {
				return $json['error']['message'];
			}
			if ( isset( $json['error'] ) && is_string( $json['error'] ) ) {
				return $json['error'];
			}
		}
		if ( preg_match( '#<Message>(.*?)</Message>#s', $body, $m ) ) {
			$code = preg_match( '#<Code>(.*?)</Code>#s', $body, $c ) ? $c[1] . ': ' : '';
			return $code . $m[1];
		}
		$text = trim( wp_strip_all_tags( $body ) );
		return '' === $text ? __( 'no details given', 'zinn-backups' ) : substr( $text, 0, 300 );
	}
}

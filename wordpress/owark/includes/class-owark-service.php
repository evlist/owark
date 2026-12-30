<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Calls the capture service on its Unix socket, through the HTTP API of WordPress.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The client of the service.
 */
class Owark_Service {

	const TIMEOUT   = 150;
	const MAX_BYTES = 67108864;

	/**
	 * Asks for one capture, compressed.
	 *
	 * @param string $url Address.
	 * @return array|WP_Error With 'meta' and 'page' (null without copy).
	 */
	public static function capture( $url ) {
		$response = self::request(
			'POST',
			'/capture',
			array(
				'url'  => $url,
				'gzip' => true,
			)
		);
		if ( is_wp_error( $response ) ) {
			// Nobody listens: this says nothing about the address.
			if ( str_contains( $response->get_error_message(), 'cURL error 7' ) ) {
				return new WP_Error( 'owark_unavailable', $response->get_error_message() );
			}
			return $response;
		}
		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		if ( 503 === $status ) {
			$state = json_decode( $body, true );
			$why   = isset( $state['reason'] ) ? $state['reason'] : 'busy';
			return new WP_Error( 'owark_unavailable', 'the service does not take captures now: ' . sanitize_key( $why ) );
		}
		$files = 200 === $status ? Owark_Tar::files( $body ) : array();
		$meta  = isset( $files['meta.json'] ) ? json_decode( $files['meta.json'], true ) : null;
		if ( ! is_array( $meta ) ) {
			return new WP_Error( 'owark_answer', 'the service answered ' . (int) $status . ' without metadata' );
		}
		$page = isset( $files['page.html.gz'] ) ? $files['page.html.gz'] : null;
		if ( null !== $page && hash( 'sha256', $page ) !== ( $meta['files']['page.html.gz']['sha256'] ?? '' ) ) {
			return new WP_Error( 'owark_answer', 'the copy does not match its hash' );
		}
		return array(
			'meta' => $meta,
			'page' => $page,
		);
	}

	/**
	 * What the service says of itself.
	 *
	 * @return array|WP_Error With 'status', 'reason', 'since', 'busy'.
	 */
	public static function health() {
		$response = self::request( 'GET', '/health', null, 3 );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$state = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $state ) ? $state : new WP_Error( 'owark_answer', 'the service gives no state' );
	}

	/**
	 * One request on the socket.
	 *
	 * @param string     $method Method.
	 * @param string     $path   Path.
	 * @param array|null $body   Sent as JSON.
	 * @param int        $timeout Seconds.
	 * @return array|WP_Error
	 */
	public static function request( $method, $path, $body = null, $timeout = self::TIMEOUT ) {
		$socket = Owark_Settings::get()['socket'];
		if ( ! function_exists( 'curl_init' ) || ! file_exists( $socket ) ) {
			return new WP_Error( 'owark_unavailable', 'no cURL, or no socket at ' . $socket );
		}
		$unix = static function ( $handle, $arguments, $url ) use ( $socket ) {
			if ( str_starts_with( $url, 'http://owark.invalid/' ) ) {
				curl_setopt( $handle, CURLOPT_UNIX_SOCKET_PATH, $socket );
				curl_setopt( $handle, CURLOPT_PROXY, '' );
			}
		};
		add_action( 'http_api_curl', $unix, 10, 3 );
		// The name is never resolved: the connection goes to the socket.
		$response = wp_remote_request(
			'http://owark.invalid' . $path,
			array(
				'method'              => $method,
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => array( 'Content-Type' => 'application/json' ),
				'body'                => null === $body ? null : wp_json_encode( $body ),
			)
		);
		remove_action( 'http_api_curl', $unix, 10 );
		return $response;
	}
}

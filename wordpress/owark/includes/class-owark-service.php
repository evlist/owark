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
	 * Seconds one answer is waited for, and how many times one comes back with a
	 * ticket: half an hour in all.
	 */
	const WAIT  = 30;
	const TURNS = 60;

	/**
	 * Asks for one capture, compressed.
	 *
	 * @param string        $url           Address.
	 * @param callable|null $still_waiting Called each time the service says to come back.
	 * @return array|WP_Error With 'meta', 'page' and 'document' (a PDF; null without) and 'thumbnail' (null without).
	 */
	public static function capture( $url, $still_waiting = null ) {
		$asked = array(
			'url'       => $url,
			'gzip'      => true,
			'thumbnail' => true,
			'wait'      => self::WAIT,
		);
		if ( Owark_Settings::get()['any_certificate'] ) {
			$asked['anyCertificate'] = true;
		}
		$response = self::request( 'POST', '/capture', $asked );
		// An older service refuses the fields it does not know, one at a time.
		while ( ! is_wp_error( $response ) && 400 === wp_remote_retrieve_response_code( $response )
			&& preg_match( '/unknown field: (thumbnail|wait|anyCertificate)\b/', wp_remote_retrieve_body( $response ), $unknown ) && isset( $asked[ $unknown[1] ] ) ) {
			unset( $asked[ $unknown[1] ] );
			$response = self::request( 'POST', '/capture', $asked );
		}
		// Others are served first: the place is kept, one comes back.
		$turns = 0;
		while ( ! is_wp_error( $response ) && 202 === wp_remote_retrieve_response_code( $response ) ) {
			$ticket = (string) ( json_decode( wp_remote_retrieve_body( $response ), true )['ticket'] ?? '' );
			if ( ++$turns > self::TURNS || ! wp_is_uuid( $ticket ) ) {
				return new WP_Error( 'owark_unavailable', 'the service does not give the capture' );
			}
			if ( $still_waiting ) {
				call_user_func( $still_waiting );
			}
			$response = self::request( 'GET', '/capture/' . $ticket );
			if ( ! is_wp_error( $response ) && 404 === wp_remote_retrieve_response_code( $response ) ) {
				return new WP_Error( 'owark_unavailable', 'the service has lost the request' );
			}
		}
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
		$document = $files['document.pdf'] ?? null;
		if ( null !== $document && ( ! str_starts_with( $document, '%PDF-' ) || hash( 'sha256', $document ) !== ( $meta['files']['document.pdf']['sha256'] ?? '' ) ) ) {
			return new WP_Error( 'owark_answer', 'the document does not match its hash' );
		}
		// Only an image which is what was announced.
		$thumbnail = $files['thumb.jpg'] ?? null;
		if ( null !== $thumbnail && ( ! str_starts_with( $thumbnail, "\xFF\xD8\xFF" ) || hash( 'sha256', $thumbnail ) !== ( $meta['files']['thumb.jpg']['sha256'] ?? '' ) ) ) {
			$thumbnail = null;
		}
		return array(
			'meta'      => $meta,
			'page'      => $page,
			'document'  => $document,
			'thumbnail' => $thumbnail,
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

<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Asks one address whether it still answers. Nothing of the page is kept. The
 * addresses come from the contents: private ones are never asked.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * One check.
 */
class Owark_Checker {

	const ANSWERS     = 'answers';
	const GONE        = 'gone';
	const FAILS       = 'fails';
	const UNKNOWN     = 'unknown';
	const UNCHECKABLE = 'uncheckable';

	const TIMEOUT   = 15;
	const REDIRECTS = 5;
	const READ      = 65536;

	/**
	 * The name of the checker: that of a Chromium, and its own.
	 *
	 * @return string
	 */
	public static function user_agent() {
		return 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/156.0.0.0 Safari/537.36 '
			. self::plain_user_agent();
	}

	/**
	 * Its own name alone.
	 *
	 * @return string
	 */
	public static function plain_user_agent() {
		return 'owark-link-checker/' . OWARK_VERSION . ' (+https://github.com/evlist/owark/blob/master/USER_AGENTS.md)';
	}

	/**
	 * Checks an address, following its redirections.
	 *
	 * @param string      $url   Address.
	 * @param string|null $agent User agent, else that of the checker.
	 * @return array With 'kind', 'status', 'error' and 'new_url' (after permanent redirections only).
	 */
	public static function check( $url, $agent = null ) {
		$agent     = null === $agent ? self::user_agent() : $agent;
		$current   = $url;
		$permanent = true;
		for ( $hop = 0; $hop <= self::REDIRECTS; $hop++ ) {
			$address = self::address( $current );
			if ( isset( $address['kind'] ) ) {
				return self::result( $address['kind'], 0, $address['error'] );
			}
			$forbidden = self::forbidden( $current, $agent );
			if ( $forbidden ) {
				return self::result( $forbidden['kind'], 0, $forbidden['error'] );
			}
			$response = self::ask( 'HEAD', $current, $address['ip'], $agent );
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			// Many servers answer HEAD badly: what is not a success is asked again.
			if ( $status < 200 || $status >= 400 ) {
				$response = self::ask( 'GET', $current, $address['ip'], $agent );
				if ( is_wp_error( $response ) ) {
					return self::result( self::FAILS, 0, $response->get_error_message() );
				}
				$status = (int) wp_remote_retrieve_response_code( $response );
			}
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( $status >= 300 && $status < 400 && $location ) {
				$permanent = $permanent && ( 301 === $status || 308 === $status );
				$current   = WP_Http::make_absolute_url( is_array( $location ) ? end( $location ) : $location, $current );
				continue;
			}
			$result = self::result( self::kind( $status, $response ), $status, '' );
			if ( self::ANSWERS !== $result['kind'] ) {
				$result['error'] = 'HTTP ' . $status;
			} elseif ( $permanent && ! Owark_Links::same_page( $url, $current ) ) {
				$result['new_url'] = $current;
			}
			return $result;
		}
		return self::result( self::FAILS, 0, 'too many redirections' );
	}

	/**
	 * What a status says.
	 *
	 * @param int   $status   HTTP status.
	 * @param array $response Response.
	 * @return string
	 */
	private static function kind( $status, $response ) {
		if ( $status >= 200 && $status < 300 ) {
			return self::ANSWERS;
		}
		if ( 404 === $status || 410 === $status ) {
			return self::GONE;
		}
		// Refused, to us or for now: this says nothing about the page. 999 is LinkedIn.
		$protected = 503 === $status && wp_remote_retrieve_header( $response, 'cf-mitigated' );
		return $protected || in_array( $status, array( 401, 403, 429, 451, 999 ), true ) ? self::UNKNOWN : self::FAILS;
	}

	/**
	 * The result of a check.
	 *
	 * @param string $kind   One of the constants.
	 * @param int    $status HTTP status.
	 * @param string $error  What happened.
	 * @return array
	 */
	private static function result( $kind, $status, $error ) {
		return array(
			'kind'    => $kind,
			'status'  => $status,
			'error'   => $error,
			'new_url' => '',
		);
	}

	/**
	 * Where an address leads, when it may be asked.
	 *
	 * @param string $url Address.
	 * @return array With 'ip', else with 'kind' and 'error'.
	 */
	private static function address( $url ) {
		$parts = wp_parse_url( $url );
		$host  = trim( (string) ( $parts['host'] ?? '' ), '[]' );
		if ( '' === $host || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) ) {
			return array(
				'kind'  => self::UNCHECKABLE,
				'error' => 'not an address of the web',
			);
		}
		if ( function_exists( 'idn_to_ascii' ) && preg_match( '/[^\x20-\x7e]/', $host ) ) {
			$host = (string) idn_to_ascii( $host );
		}
		$ips = gethostbynamel( $host );
		if ( ! $ips ) {
			// The requests of WordPress reach IPv4 only.
			$other = filter_var( $host, FILTER_VALIDATE_IP ) || dns_get_record( $host, DNS_AAAA );
			return array(
				'kind'  => $other ? self::UNCHECKABLE : self::GONE,
				'error' => $other ? 'reached by IPv6 only' : 'no such site',
			);
		}
		foreach ( $ips as $ip ) {
			$public = (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
			/**
			 * Whether an address of a linked site may be asked.
			 *
			 * @param bool   $public Whether it is public.
			 * @param string $ip     Address.
			 * @param string $host   Name.
			 */
			if ( ! apply_filters( 'owark_check_public_address', $public, $ip, $host ) ) {
				return array(
					'kind'  => self::UNCHECKABLE,
					'error' => 'not a public address',
				);
			}
		}
		if ( ! wp_http_validate_url( $url ) ) {
			return array(
				'kind'  => self::UNCHECKABLE,
				'error' => 'an address WordPress does not ask',
			);
		}
		return array( 'ip' => $ips[0] );
	}

	/**
	 * One request, to the address which was checked: a name may not change its
	 * answer in between.
	 *
	 * @param string $method HEAD or GET.
	 * @param string $url    Address.
	 * @param string $ip     Where it leads.
	 * @param string $agent  User agent.
	 * @return array|WP_Error
	 */
	private static function ask( $method, $url, $ip, $agent ) {
		$parts = wp_parse_url( $url );
		$port  = $parts['port'] ?? ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		$pin   = static function ( $handle, $arguments, $asked ) use ( $url, $parts, $port, $ip ) {
			if ( $asked === $url ) {
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $parts['host'] . ':' . $port . ':' . $ip ) );
			}
		};
		add_action( 'http_api_curl', $pin, 10, 3 );
		$response = wp_safe_remote_request(
			$url,
			array(
				'method'              => $method,
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'user-agent'          => $agent,
				'limit_response_size' => self::READ,
				'headers'             => array(
					'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
					'Accept-Language' => 'en,fr;q=0.8',
				),
			)
		);
		remove_action( 'http_api_curl', $pin, 10 );
		return $response;
	}

	/**
	 * Why robots.txt keeps the checker away, if it does.
	 *
	 * @param string $url   Address.
	 * @param string $agent User agent.
	 * @return array|null With 'kind' and 'error'.
	 */
	private static function forbidden( $url, $agent ) {
		$parts  = wp_parse_url( $url );
		$origin = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$key    = 'owark_robots_' . md5( $origin );
		$rules  = get_transient( $key );
		if ( ! is_array( $rules ) ) {
			$address = self::address( $origin . '/robots.txt' );
			if ( isset( $address['kind'] ) ) {
				return $address;
			}
			$pin = static function ( $handle ) use ( $parts, $address ) {
				$port = $parts['port'] ?? ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $parts['host'] . ':' . $port . ':' . $address['ip'] ) );
			};
			add_action( 'http_api_curl', $pin );
			// Redirections are followed, each one checked by WordPress.
			$response = wp_safe_remote_get(
				$origin . '/robots.txt',
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 3,
					'user-agent'          => $agent,
					'limit_response_size' => 512 * KB_IN_BYTES,
				)
			);
			remove_action( 'http_api_curl', $pin );
			if ( is_wp_error( $response ) ) {
				return array(
					'kind'  => self::FAILS,
					'error' => 'the site cannot be reached: ' . $response->get_error_message(),
				);
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			// The page is not asked then; a server in error is a failure all the same.
			if ( 429 === $status || $status >= 500 ) {
				return array(
					'kind'  => 429 === $status || wp_remote_retrieve_header( $response, 'cf-mitigated' ) ? self::UNKNOWN : self::FAILS,
					'error' => 'robots.txt answers HTTP ' . $status,
				);
			}
			$rules = $status >= 200 && $status < 300 ? Owark_Robots::rules( wp_remote_retrieve_body( $response ) ) : array();
			set_transient( $key, $rules, DAY_IN_SECONDS );
		}
		$path = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		return Owark_Robots::allows( $rules, $path ) ? null : array(
			'kind'  => self::UNCHECKABLE,
			'error' => 'forbidden by robots.txt',
		);
	}
}

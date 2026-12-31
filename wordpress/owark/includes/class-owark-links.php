<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Which links of a piece of HTML are to be archived.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * No state, no database.
 */
class Owark_Links {

	const MAX_LENGTH = 2000;

	/**
	 * The addresses of the anchors, ready for the queue.
	 *
	 * @param string $html     HTML.
	 * @param string $excluded One exclusion per line.
	 * @return string[]
	 */
	public static function in_html( $html, $excluded ) {
		$found = array();
		$tags  = new WP_HTML_Tag_Processor( (string) $html );
		while ( $tags->next_tag( 'a' ) ) {
			$href = $tags->get_attribute( 'href' );
			$url  = is_string( $href ) ? self::accept( $href, $excluded ) : null;
			if ( null !== $url ) {
				$found[ $url ] = true;
			}
		}
		return array_keys( $found );
	}

	/**
	 * The form under which an address is kept, or null if it is not to be.
	 * A relative address is one of the site, and is not kept.
	 *
	 * @param string $url      Address as written.
	 * @param string $excluded One exclusion per line.
	 * @return string|null
	 */
	public static function accept( $url, $excluded ) {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return null;
		}
		$scheme = strtolower( $parts['scheme'] );
		// An address carrying a password is not to be stored nor sent.
		if ( ( 'http' !== $scheme && 'https' !== $scheme ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		$kept = $scheme . '://' . $host
			. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
			. ( $parts['path'] ?? '/' )
			. ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		if ( strlen( $kept ) > self::MAX_LENGTH || preg_match( '/[\x00-\x20\x7f]/', $kept ) ) {
			return null;
		}
		foreach ( explode( "\n", $excluded ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( 0 === stripos( $line, 'http' ) && str_contains( $line, '://' ) ) {
				if ( 0 === strpos( $kept, $line ) ) {
					return null;
				}
				continue;
			}
			$domain = strtolower( $line );
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return null;
			}
		}
		return $kept;
	}

	/**
	 * The site of an address: its host, without www.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function site( $url ) {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}

	/**
	 * Whether two addresses are the same page for a reader: http or https, www
	 * or not, with a final slash or not.
	 *
	 * @param string $first  Address.
	 * @param string $second Address.
	 * @return bool
	 */
	public static function same_page( $first, $second ) {
		$plain = static function ( $url ) {
			return untrailingslashit( preg_replace( '#^https?://(www\.)?#i', '', (string) $url ) );
		};
		return $plain( $first ) === $plain( $second );
	}

	/**
	 * The address of the home page of a site, for PHP and for the database.
	 */
	const HOME = '^https?://[^/?#]+/?$';

	/**
	 * Whether one asked for a page and arrived at the home page of a site.
	 *
	 * @param string $asked   Address asked.
	 * @param string $arrived Address the page has in the end.
	 * @return bool
	 */
	public static function sent_home( $asked, $arrived ) {
		$home = '#' . str_replace( '#', '\\#', self::HOME ) . '#i';
		return ! self::same_page( $asked, $arrived ) && preg_match( $home, (string) $arrived ) && ! preg_match( $home, (string) $asked );
	}
}

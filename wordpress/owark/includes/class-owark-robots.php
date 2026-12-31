<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * What a robots.txt allows (RFC 9309).
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rules of a robots.txt.
 */
class Owark_Robots {

	/**
	 * The names obeyed, the first found wins.
	 */
	const TOKENS = array( 'owark-link-checker', 'owark', '*' );

	/**
	 * The rules which apply to the link checker.
	 *
	 * @param string $text Content of the file.
	 * @return array Each with 'allow' and 'path'.
	 */
	public static function rules( $text ) {
		$groups = array();
		$agents = array();
		$open   = false;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( preg_replace( '/#.*/', '', $line ) );
			if ( ! preg_match( '/^([a-z-]+)\s*:\s*(.*)$/i', $line, $found ) ) {
				continue;
			}
			$field = strtolower( $found[1] );
			if ( 'user-agent' === $field ) {
				// Names which follow one another share the rules.
				if ( ! $open ) {
					$agents = array();
					$open   = true;
				}
				$agents[] = strtolower( $found[2] );
			} elseif ( 'allow' === $field || 'disallow' === $field ) {
				$open = false;
				foreach ( $agents as $agent ) {
					if ( ! isset( $groups[ $agent ] ) ) {
						$groups[ $agent ] = array();
					}
					if ( '' !== $found[2] ) {
						$groups[ $agent ][] = array(
							'allow' => 'allow' === $field,
							'path'  => $found[2],
						);
					}
				}
			}
		}
		foreach ( self::TOKENS as $token ) {
			if ( isset( $groups[ $token ] ) ) {
				return $groups[ $token ];
			}
		}
		return array();
	}

	/**
	 * Whether a path may be asked: the longest rule decides, Allow on a tie.
	 *
	 * @param array  $rules From rules().
	 * @param string $path  Path and query.
	 * @return bool
	 */
	public static function allows( array $rules, $path ) {
		$path    = self::plain( $path );
		$allowed = true;
		$longest = -1;
		foreach ( $rules as $rule ) {
			$wanted  = self::plain( $rule['path'] );
			$pattern = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $wanted, '#' ) ) . '#';
			$length  = strlen( $wanted );
			if ( ( $length > $longest || ( $length === $longest && $rule['allow'] ) ) && preg_match( $pattern, $path ) ) {
				$allowed = $rule['allow'];
				$longest = $length;
			}
		}
		return $allowed;
	}

	/**
	 * A path written one way, whatever its escapes.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function plain( $path ) {
		return rawurldecode( (string) $path );
	}
}

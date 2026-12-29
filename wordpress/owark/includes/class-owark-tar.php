<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Reads the archive the service answers with.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * A tar archive of a few plain files with short names, held in memory.
 */
class Owark_Tar {

	const BLOCK = 512;

	/**
	 * The files of an archive.
	 *
	 * @param string $data Archive.
	 * @return array Name => content. Empty if the archive is cut short.
	 */
	public static function files( $data ) {
		$files  = array();
		$length = strlen( $data );
		for ( $offset = 0; $offset + self::BLOCK <= $length; ) {
			$header = substr( $data, $offset, self::BLOCK );
			$name   = rtrim( substr( $header, 0, 100 ), "\0" );
			if ( '' === $name ) {
				return $files;
			}
			$size    = octdec( trim( substr( $header, 124, 12 ), "\0 " ) );
			$offset += self::BLOCK;
			if ( $offset + $size > $length ) {
				break;
			}
			$type = $header[156];
			if ( '0' === $type || "\0" === $type ) {
				$files[ $name ] = substr( $data, $offset, $size );
			}
			$offset += (int) ceil( $size / self::BLOCK ) * self::BLOCK;
		}
		return array();
	}
}

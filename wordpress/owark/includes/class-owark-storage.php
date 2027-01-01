<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The files of the copies. Always compressed, with an extension no server
 * knows: none of them can be served as a page by mistake.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Where the copies are in the uploads of the site.
 */
class Owark_Storage {

	const PAGE  = '.owark';
	const META  = '.meta.owark';
	const THUMB = '.jpg';
	const PDF   = '.pdf.owark';

	/**
	 * Directory of all the copies.
	 *
	 * @return string
	 */
	public static function root() {
		return wp_upload_dir( null, false )['basedir'] . '/owark';
	}

	/**
	 * Directory of an address, relative to the root: reversed host, then path.
	 *
	 * @param string $url Address as kept in the queue.
	 * @return string
	 */
	public static function directory( $url ) {
		$parts = wp_parse_url( $url );
		$host  = implode( '.', array_reverse( explode( '.', strtolower( (string) ( $parts['host'] ?? '' ) ) ) ) );
		$host  = trim( preg_replace( array( '/[^a-z0-9.-]+/', '/\.{2,}/' ), array( '-', '.' ), $host ), '.-' );
		if ( isset( $parts['port'] ) ) {
			$host .= '_' . (int) $parts['port'];
		}
		$slug = strtolower( rawurldecode( (string) ( $parts['path'] ?? '' ) ) );
		$slug = trim( substr( trim( preg_replace( '/[^a-z0-9]+/', '-', remove_accents( $slug ) ), '-' ), 0, 80 ), '-' );
		return ( '' === $host ? 'unknown' : substr( $host, 0, 100 ) ) . '/'
			. ( '' === $slug ? 'index' : $slug ) . '-' . substr( hash( 'sha256', $url ), 0, 8 );
	}

	/**
	 * Writes a copy and its metadata.
	 *
	 * @param string      $url  Address.
	 * @param string      $page Page, gzip.
	 * @param array       $meta Metadata of the capture.
	 * @param string|null $thumbnail JPEG.
	 * @return string|WP_Error Name of the copy, relative to the root, without extension.
	 */
	public static function write( $url, $page, array $meta, $thumbnail = null ) {
		return self::store( $url, self::PAGE, $page, $meta, $thumbnail );
	}

	/**
	 * Writes a PDF document and its metadata.
	 *
	 * @param string $url      Address.
	 * @param string $document The document as received.
	 * @param array  $meta     Metadata of the capture.
	 * @return string|WP_Error Name of the copy.
	 */
	public static function write_document( $url, $document, array $meta ) {
		return self::store( $url, self::PDF, gzencode( $document ), $meta, null );
	}

	/**
	 * Writes a copy of one kind.
	 *
	 * @param string      $url       Address.
	 * @param string      $kind      Extension of the file.
	 * @param string      $content   Gzip.
	 * @param array       $meta      Metadata.
	 * @param string|null $thumbnail JPEG.
	 * @return string|WP_Error
	 */
	private static function store( $url, $kind, $content, array $meta, $thumbnail ) {
		$root      = self::root();
		$directory = self::directory( $url );
		if ( ! wp_mkdir_p( $root . '/' . $directory ) ) {
			return new WP_Error( 'owark_storage', 'the directory of the copies cannot be created' );
		}
		self::protect( $root );
		$stamp = gmdate( 'Ymd\THis\Z' );
		$name  = $directory . '/' . $stamp;
		$i     = 1;
		while ( file_exists( $root . '/' . $name . self::PAGE ) || file_exists( $root . '/' . $name . self::PDF ) ) {
			$name = $directory . '/' . $stamp . '-' . ( ++$i );
		}
		$written = self::put( $root . '/' . $name . $kind, $content )
			&& self::put( $root . '/' . $name . self::META, gzencode( wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) );
		if ( $written && null !== $thumbnail && wp_mkdir_p( self::thumbnails() . '/' . $directory ) ) {
			// A copy without its image is still a copy.
			self::put( self::thumbnails() . '/' . $name . self::THUMB, $thumbnail );
		}
		return $written ? $name : new WP_Error( 'owark_storage', 'the copy cannot be written' );
	}

	/**
	 * Directory of the images, plain files which the web server sends.
	 *
	 * @return string
	 */
	public static function thumbnails() {
		return self::root() . '-thumbs';
	}

	/**
	 * Address of the image of a copy.
	 *
	 * @param string $name Name given by write().
	 * @return string|null Null without image.
	 */
	public static function thumbnail_address( $name ) {
		if ( '' === $name || ! is_file( self::thumbnails() . '/' . $name . self::THUMB ) ) {
			return null;
		}
		return wp_upload_dir( null, false )['baseurl'] . '/owark-thumbs/' . $name . self::THUMB;
	}

	/**
	 * The HTML of a copy.
	 *
	 * @param string $name Name given by write().
	 * @return string|null
	 */
	public static function read( $name ) {
		return self::content( $name, self::PAGE );
	}

	/**
	 * The PDF document of a copy.
	 *
	 * @param string $name Name given by write_document().
	 * @return string|null
	 */
	public static function document( $name ) {
		return self::content( $name, self::PDF );
	}

	/**
	 * Whether a copy is a PDF document.
	 *
	 * @param string $name Name of the copy.
	 * @return bool
	 */
	public static function is_document( $name ) {
		return '' !== $name && is_file( self::root() . '/' . $name . self::PDF );
	}

	/**
	 * What a file of a copy holds.
	 *
	 * @param string $name Name of the copy.
	 * @param string $kind Extension of the file.
	 * @return string|null
	 */
	private static function content( $name, $kind ) {
		$file = self::root() . '/' . $name . $kind;
		if ( str_contains( $name, '..' ) || ! is_readable( $file ) ) {
			return null;
		}
		$content = gzdecode( file_get_contents( $file ) );
		return false === $content ? null : $content;
	}

	/**
	 * Removes the files of one copy.
	 *
	 * @param string $name Name of the copy.
	 */
	public static function remove( $name ) {
		if ( '' === $name || str_contains( $name, '..' ) ) {
			return;
		}
		$files = array( self::thumbnails() . '/' . $name . self::THUMB );
		foreach ( array( self::PAGE, self::PDF, self::META ) as $kind ) {
			$files[] = self::root() . '/' . $name . $kind;
		}
		array_map( 'wp_delete_file', $files );
	}

	/**
	 * Removes the files of all the copies, and nothing else.
	 */
	public static function purge() {
		self::erase( self::root(), '/\.owark(\.part)?$/' );
		self::erase( self::thumbnails(), '/\.jpg(\.part)?$/' );
	}

	/**
	 * Removes some files of a directory, and the directories they leave empty.
	 *
	 * @param string $root    Directory.
	 * @param string $pattern Which names.
	 */
	private static function erase( $root, $pattern ) {
		if ( ! is_dir( $root ) ) {
			return;
		}
		$found = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $found as $file ) {
			if ( $file->isDir() && ! $file->isLink() ) {
				// Only goes when empty.
				if ( ! ( new FilesystemIterator( $file->getPathname() ) )->valid() ) {
					rmdir( $file->getPathname() );
				}
			} elseif ( preg_match( $pattern, $file->getFilename() ) ) {
				unlink( $file->getPathname() );
			}
		}
	}

	/**
	 * Refuses direct access where the server reads .htaccess.
	 *
	 * @param string $root Directory of the copies.
	 */
	private static function protect( $root ) {
		if ( ! file_exists( $root . '/.htaccess' ) ) {
			self::put( $root . '/.htaccess', "Require all denied\n" );
		}
		if ( ! file_exists( $root . '/index.php' ) ) {
			self::put( $root . '/index.php', "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Writes a whole file or nothing.
	 *
	 * @param string $file    Path.
	 * @param string $content Content.
	 * @return bool
	 */
	private static function put( $file, $content ) {
		$temporary = $file . '.part';
		if ( file_put_contents( $temporary, $content ) !== strlen( $content ) ) {
			return false;
		}
		return rename( $temporary, $file );
	}
}

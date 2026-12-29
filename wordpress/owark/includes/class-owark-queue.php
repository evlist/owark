<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The addresses to archive, and the contents that cite each of them.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Two tables of the site: links and citations.
 */
class Owark_Queue {

	const SCHEMA        = 2;
	const SCHEMA_OPTION = 'owark_schema';
	const STATE_PENDING = 'pending';
	const TYPE_POST     = 'post';
	const TYPE_COMMENT  = 'comment';

	/**
	 * Table of the addresses.
	 *
	 * @return string
	 */
	public static function links_table() {
		global $wpdb;
		return $wpdb->prefix . 'owark_links';
	}

	/**
	 * Table of the citations.
	 *
	 * @return string
	 */
	public static function citations_table() {
		global $wpdb;
		return $wpdb->prefix . 'owark_citations';
	}

	/**
	 * Creates the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate   = $wpdb->get_charset_collate();
		$links     = self::links_table();
		$citations = self::citations_table();
		dbDelta(
			"CREATE TABLE $links (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url_hash char(64) NOT NULL,
				url text NOT NULL,
				state varchar(20) NOT NULL,
				attempts tinyint unsigned NOT NULL DEFAULT 0,
				next_try datetime NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY url_hash (url_hash),
				KEY state (state)
			) $collate;"
		);
		dbDelta(
			"CREATE TABLE $citations (
				link_id bigint(20) unsigned NOT NULL,
				object_type varchar(10) NOT NULL,
				object_id bigint(20) unsigned NOT NULL,
				PRIMARY KEY  (link_id,object_type,object_id),
				KEY object (object_type,object_id)
			) $collate;"
		);
		$captures = Owark_Captures::table();
		dbDelta(
			"CREATE TABLE $captures (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				link_id bigint(20) unsigned NOT NULL,
				captured datetime NOT NULL,
				outcome varchar(10) NOT NULL,
				http_status smallint unsigned NOT NULL,
				final_url text NOT NULL,
				title text NOT NULL,
				file varchar(255) NOT NULL,
				size bigint(20) unsigned NOT NULL,
				sha256 char(64) NOT NULL,
				uncompressed_size bigint(20) unsigned NOT NULL,
				code varchar(40) NOT NULL,
				retry_at datetime NULL,
				error text NOT NULL,
				meta longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY link (link_id),
				KEY outcome (outcome)
			) $collate;"
		);
		update_option( self::SCHEMA_OPTION, self::SCHEMA, true );
	}

	/**
	 * Creates the tables of a site where the plugin was not activated itself.
	 */
	public static function maybe_install() {
		if ( (int) get_option( self::SCHEMA_OPTION ) !== self::SCHEMA ) {
			self::install();
		}
	}

	/**
	 * Removes the tables and the options.
	 */
	public static function uninstall() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::links_table() ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::citations_table() ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Owark_Captures::table() ) );
		delete_option( self::SCHEMA_OPTION );
		delete_option( 'owark_problem' );
		delete_option( 'owark_lock' );
		wp_clear_scheduled_hook( 'owark_capture' );
		delete_option( Owark_Settings::OPTION );
	}

	/**
	 * The addresses a content is recorded to cite.
	 *
	 * @param string $type Type of object.
	 * @param int    $id   Its identifier.
	 * @return array Link id => address.
	 */
	public static function cited( $type, $id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.id, l.url FROM %i l INNER JOIN %i c ON c.link_id = l.id WHERE c.object_type = %s AND c.object_id = %d',
				self::links_table(),
				self::citations_table(),
				$type,
				$id
			)
		);
		return wp_list_pluck( $rows, 'url', 'id' );
	}

	/**
	 * Whether an address is already known.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function has( $url ) {
		return null !== self::id_of( $url );
	}

	/**
	 * Identifier of an address.
	 *
	 * @param string $url Address.
	 * @return int|null
	 */
	private static function id_of( $url ) {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE url_hash = %s', self::links_table(), hash( 'sha256', $url ) ) );
		return null === $id ? null : (int) $id;
	}

	/**
	 * Makes the record of a content match what it cites now.
	 *
	 * @param string   $type    Type of object.
	 * @param int      $id      Its identifier.
	 * @param string[] $urls    What it cites.
	 * @param bool     $dry_run Only tells what would change.
	 * @return array With 'added' and 'removed', lists of addresses.
	 */
	public static function sync( $type, $id, array $urls, $dry_run = false ) {
		global $wpdb;
		$recorded = self::cited( $type, $id );
		$added    = array_values( array_diff( $urls, $recorded ) );
		$removed  = array_diff( $recorded, $urls );
		$changes  = array(
			'added'   => $added,
			'removed' => array_values( $removed ),
		);
		if ( $dry_run ) {
			return $changes;
		}
		foreach ( $added as $url ) {
			// Two requests may add the same address at the same time.
			$wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (url_hash, url, state, created) VALUES (%s, %s, %s, %s)',
					self::links_table(),
					hash( 'sha256', $url ),
					$url,
					self::STATE_PENDING,
					current_time( 'mysql', true )
				)
			);
			$wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (link_id, object_type, object_id) VALUES (%d, %s, %d)',
					self::citations_table(),
					self::id_of( $url ),
					$type,
					$id
				)
			);
		}
		foreach ( array_keys( $removed ) as $link_id ) {
			$wpdb->delete(
				self::citations_table(),
				array(
					'link_id'     => $link_id,
					'object_type' => $type,
					'object_id'   => $id,
				)
			);
			self::forget_if_unused( $link_id );
		}
		return $changes;
	}

	/**
	 * What nothing cites and was never copied is forgotten.
	 *
	 * @param int $link_id Link.
	 */
	private static function forget_if_unused( $link_id ) {
		global $wpdb;
		if ( self::is_cited( $link_id ) ) {
			return;
		}
		$copies = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE link_id = %d AND file <> %s', Owark_Captures::table(), $link_id, '' ) );
		if ( ! $copies ) {
			$wpdb->delete( Owark_Captures::table(), array( 'link_id' => $link_id ) );
			$wpdb->delete( self::links_table(), array( 'id' => $link_id ) );
		}
	}

	/**
	 * Whether some content cites a link now.
	 *
	 * @param int $link_id Link.
	 * @return bool
	 */
	public static function is_cited( $link_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE link_id = %d', self::citations_table(), $link_id ) );
	}

	/**
	 * The addresses to capture now.
	 *
	 * @param int $limit How many.
	 * @return object[] With id, url, attempts.
	 */
	public static function due( $limit ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, url, attempts FROM %i l WHERE state = %s AND (next_try IS NULL OR next_try <= %s)
					AND EXISTS (SELECT 1 FROM %i c WHERE c.link_id = l.id) ORDER BY next_try, id LIMIT %d',
				self::links_table(),
				self::STATE_PENDING,
				current_time( 'mysql', true ),
				self::citations_table(),
				$limit
			)
		);
	}

	/**
	 * Moves a link.
	 *
	 * @param int         $id       Link.
	 * @param string      $state    New state.
	 * @param int         $attempts Attempts so far.
	 * @param string|null $next     Not before, GMT.
	 */
	public static function set_state( $id, $state, $attempts, $next ) {
		global $wpdb;
		$wpdb->update(
			self::links_table(),
			array(
				'state'    => $state,
				'attempts' => $attempts,
				'next_try' => $next,
			),
			array( 'id' => $id )
		);
	}

	/**
	 * How many links are in each state.
	 *
	 * @return array State => number.
	 */
	public static function states() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT state, COUNT(*) AS number FROM %i GROUP BY state', self::links_table() ) );
		return array_map( 'intval', wp_list_pluck( $rows, 'number', 'state' ) );
	}

	/**
	 * The objects that have a record.
	 *
	 * @param string $type Type of object.
	 * @return int[]
	 */
	public static function recorded_ids( $type ) {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT object_id FROM %i WHERE object_type = %s', self::citations_table(), $type ) )
		);
	}

	/**
	 * Sizes of the queue.
	 *
	 * @return array With 'links' and 'citations'.
	 */
	public static function counts() {
		global $wpdb;
		return array(
			'links'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::links_table() ) ),
			'citations' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::citations_table() ) ),
		);
	}
}

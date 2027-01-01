<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The addresses, the contents that cite each of them, and the copies wanted:
 * one for each link and article.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Three tables of the site: links, citations and targets.
 */
class Owark_Queue {

	const SCHEMA         = 9;
	const SCHEMA_OPTION  = 'owark_schema';
	const STATE_PENDING  = 'pending';
	const STATE_ARCHIVED = 'archived';
	const STATE_REMOVED  = 'removed';
	const TYPE_POST      = 'post';
	const TYPE_COMMENT   = 'comment';

	/**
	 * Collected when published or changed: copied for that article.
	 */
	const ORIGIN_EVENT = 'event';

	/**
	 * Collected afterwards: any copy of the link will do.
	 */
	const ORIGIN_BACKFILL = 'backfill';

	/**
	 * Date to try of what was asked again: before all the rest.
	 */
	const ASKED = '1970-01-01 00:00:01';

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
	 * Table of the copies wanted.
	 *
	 * @return string
	 */
	public static function targets_table() {
		global $wpdb;
		return $wpdb->prefix . 'owark_targets';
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
				site varchar(191) NOT NULL DEFAULT '',
				created datetime NOT NULL,
				check_state varchar(20) NOT NULL DEFAULT '',
				check_status smallint unsigned NOT NULL DEFAULT 0,
				check_error varchar(255) NOT NULL DEFAULT '',
				check_url text NULL,
				check_fails smallint unsigned NOT NULL DEFAULT 0,
				checked datetime NULL,
				check_since datetime NULL,
				check_next datetime NULL,
				decision varchar(10) NOT NULL DEFAULT '',
				no_copy tinyint unsigned NOT NULL DEFAULT 0,
				no_archive tinyint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY url_hash (url_hash),
				KEY site (site),
				KEY check_state (check_state),
				KEY check_next (check_next)
			) $collate;"
		);
		dbDelta(
			"CREATE TABLE $citations (
				link_id bigint(20) unsigned NOT NULL,
				object_type varchar(10) NOT NULL,
				object_id bigint(20) unsigned NOT NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (link_id,object_type,object_id),
				KEY object (object_type,object_id)
			) $collate;"
		);
		$targets = self::targets_table();
		dbDelta(
			"CREATE TABLE $targets (
				link_id bigint(20) unsigned NOT NULL,
				post_id bigint(20) unsigned NOT NULL,
				origin varchar(10) NOT NULL,
				state varchar(20) NOT NULL,
				attempts tinyint unsigned NOT NULL DEFAULT 0,
				next_try datetime NULL,
				capture_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				PRIMARY KEY  (link_id,post_id),
				KEY state (state),
				KEY post (post_id)
			) $collate;"
		);
		$captures = Owark_Captures::table();
		dbDelta(
			"CREATE TABLE $captures (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				link_id bigint(20) unsigned NOT NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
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
				redirected tinyint unsigned NOT NULL DEFAULT 0,
				banner tinyint unsigned NOT NULL DEFAULT 0,
				certificate tinyint unsigned NOT NULL DEFAULT 0,
				quality tinyint unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY link (link_id),
				KEY outcome (outcome),
				KEY file (file(191))
			) $collate;"
		);
		// "Set aside" of the previous version is the decision that the link is OK.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET decision = 'ok', check_state = '', check_next = NULL WHERE check_state = 'aside'", $links ) );
		self::reindex();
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
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::targets_table() ) );
		delete_option( self::SCHEMA_OPTION );
		delete_option( 'owark_collection' );
		wp_clear_scheduled_hook( 'owark_collect' );
		delete_option( 'owark_problem' );
		delete_option( 'owark_problem_at' );
		delete_option( 'owark_current' );
		delete_option( 'owark_last_run' );
		delete_option( 'owark_lock' );
		delete_option( 'owark_generation' );
		wp_clear_scheduled_hook( 'owark_capture' );
		wp_clear_scheduled_hook( 'owark_check' );
		delete_option( 'owark_check_lock' );
		// The rules of robots.txt kept for a day.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_owark_' ) . '%', $wpdb->esc_like( '_transient_timeout_owark_' ) . '%' ) );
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
	 * @param string   $origin  How the content is read.
	 * @return array With 'added' and 'removed', lists of addresses.
	 */
	public static function sync( $type, $id, array $urls, $dry_run = false, $origin = self::ORIGIN_EVENT ) {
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
		$post_id = self::TYPE_POST === $type ? (int) $id : (int) ( get_comment( $id )->comment_post_ID ?? 0 );
		foreach ( $added as $url ) {
			// Two requests may add the same address at the same time.
			$wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (url_hash, url, site, created) VALUES (%s, %s, %s, %s)',
					self::links_table(),
					hash( 'sha256', $url ),
					$url,
					Owark_Links::site( $url ),
					current_time( 'mysql', true )
				)
			);
			$wpdb->query(
				$wpdb->prepare(
					'INSERT IGNORE INTO %i (link_id, object_type, object_id, post_id) VALUES (%d, %s, %d, %d)',
					self::citations_table(),
					self::id_of( $url ),
					$type,
					$id,
					$post_id
				)
			);
		}
		// Also for what was already recorded: nothing happens if the copy is already wanted.
		foreach ( $urls as $url ) {
			self::want( self::id_of( $url ), $post_id, $origin );
		}
		foreach ( array_keys( $removed ) as $link_id ) {
			$where = array(
				'link_id'     => $link_id,
				'object_type' => $type,
				'object_id'   => $id,
			);
			$post  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE link_id = %d AND object_type = %s AND object_id = %d', self::citations_table(), $link_id, $type, $id ) );
			$wpdb->delete( self::citations_table(), $where );
			self::forget_if_unused( $link_id, $post );
		}
		return $changes;
	}

	/**
	 * Records that a copy of a link is wanted for an article, once.
	 *
	 * @param int    $link_id Link.
	 * @param int    $post_id Article.
	 * @param string $origin  How the article was read.
	 */
	private static function want( $link_id, $post_id, $origin ) {
		global $wpdb;
		if ( ! $link_id || ! $post_id ) {
			return;
		}
		$copy = self::ORIGIN_BACKFILL === $origin ? Owark_Captures::copy_of( $link_id ) : 0;
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (link_id, post_id, origin, state, capture_id, created) VALUES (%d, %d, %s, %s, %d, %s)',
				self::targets_table(),
				$link_id,
				$post_id,
				$origin,
				$copy ? self::STATE_ARCHIVED : self::STATE_PENDING,
				$copy,
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * What waits for a link an article no longer cites is dropped, never a copy.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article.
	 */
	private static function forget_if_unused( $link_id, $post_id ) {
		global $wpdb;
		$cited = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE link_id = %d AND post_id = %d', self::citations_table(), $link_id, $post_id ) );
		if ( $cited ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE link_id = %d AND post_id = %d AND state <> %s', self::targets_table(), $link_id, $post_id, self::STATE_ARCHIVED ) );
		$used = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT (SELECT COUNT(*) FROM %i WHERE link_id = %d) + (SELECT COUNT(*) FROM %i WHERE link_id = %d) + (SELECT COUNT(*) FROM %i WHERE link_id = %d AND file <> %s)',
				self::citations_table(),
				$link_id,
				self::targets_table(),
				$link_id,
				Owark_Captures::table(),
				$link_id,
				''
			)
		);
		if ( ! (int) $used ) {
			$wpdb->delete( Owark_Captures::table(), array( 'link_id' => $link_id ) );
			$wpdb->delete( self::links_table(), array( 'id' => $link_id ) );
		}
	}

	/**
	 * The copies to make now: those of what was just published first.
	 *
	 * @param int $limit How many.
	 * @return object[] With link_id, post_id, url, origin, attempts.
	 */
	public static function due( $limit ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.link_id, t.post_id, t.origin, t.attempts, t.next_try, l.url FROM %i t INNER JOIN %i l ON l.id = t.link_id
					WHERE t.state = %s AND l.no_archive = 0 AND (t.next_try IS NULL OR t.next_try <= %s)
					ORDER BY COALESCE(t.next_try = %s, 0) DESC, (t.origin = %s) DESC, t.next_try, t.created DESC, t.link_id LIMIT %d',
				self::targets_table(),
				self::links_table(),
				self::STATE_PENDING,
				current_time( 'mysql', true ),
				self::ASKED,
				self::ORIGIN_EVENT,
				$limit
			)
		);
	}

	/**
	 * Moves what waits for a copy.
	 *
	 * @param int   $link_id Link.
	 * @param int   $post_id Article.
	 * @param array $values  Columns: state, attempts, next_try, capture_id.
	 */
	public static function update_target( $link_id, $post_id, array $values ) {
		global $wpdb;
		$wpdb->update(
			self::targets_table(),
			$values,
			array(
				'link_id' => $link_id,
				'post_id' => $post_id,
			)
		);
	}

	/**
	 * Stops, or resumes, the captures of a link. Its copies stay, and it goes on
	 * being checked and shown.
	 *
	 * @param int  $link_id Link.
	 * @param bool $stopped Whether it is no longer archived.
	 * @return bool False when nothing changed.
	 */
	public static function stop( $link_id, $stopped ) {
		global $wpdb;
		return (bool) $wpdb->update( self::links_table(), array( 'no_archive' => (int) $stopped ), array( 'id' => (int) $link_id ) );
	}

	/**
	 * Asks for a new copy. The articles which share the present one will share
	 * the new one. The files already made are kept.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article.
	 * @return bool False if nothing is wanted for them.
	 */
	public static function capture_again( $link_id, $post_id ) {
		global $wpdb;
		$target = self::target( $link_id, $post_id );
		$link   = Owark_Checks::get( $link_id );
		if ( ! $target || ! $link || $link->no_archive ) {
			return false;
		}
		$capture = (int) $target->capture_id;
		$values  = array(
			'state'    => self::STATE_PENDING,
			'attempts' => 0,
			'next_try' => self::ASKED,
		);
		self::update_target( $link_id, $post_id, $values );
		// Those which are on the same line of the table.
		$where = $capture ? array( 'capture_id' => $capture ) : null;
		if ( ! $capture && self::ORIGIN_BACKFILL === $target->origin ) {
			$where = array(
				'origin'     => self::ORIGIN_BACKFILL,
				'state'      => $target->state,
				'capture_id' => 0,
			);
		}
		if ( $where ) {
			$wpdb->update( self::targets_table(), $values, array( 'link_id' => $link_id ) + $where );
		}
		return true;
	}

	/**
	 * The new address of a mended link: captured before the rest, one copy for
	 * the articles which were mended.
	 *
	 * @param string $url     Address as kept.
	 * @param int    $post_id Article.
	 */
	public static function capture_first( $url, $post_id ) {
		global $wpdb;
		$link_id = self::id_of( $url );
		if ( $link_id ) {
			$wpdb->update(
				self::targets_table(),
				array(
					'origin'   => self::ORIGIN_BACKFILL,
					'next_try' => self::ASKED,
				),
				array(
					'link_id' => $link_id,
					'post_id' => $post_id,
					'state'   => self::STATE_PENDING,
				)
			);
		}
	}

	/**
	 * One copy wanted.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article.
	 * @return object|null
	 */
	public static function target( $link_id, $post_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE link_id = %d AND post_id = %d', self::targets_table(), $link_id, $post_id ) );
	}

	/**
	 * Which waiting targets make one capture: one article, or all the links
	 * collected afterwards.
	 *
	 * @param object $target Row of the queue.
	 * @return array Where clause.
	 */
	private static function waiting_with( $target ) {
		$where = array(
			'link_id' => $target->link_id,
			'state'   => self::STATE_PENDING,
		);
		if ( self::ORIGIN_BACKFILL === $target->origin ) {
			return $where + array( 'origin' => self::ORIGIN_BACKFILL );
		}
		return $where + array( 'post_id' => $target->post_id );
	}

	/**
	 * Puts a waiting capture before all the others.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article.
	 * @return bool False if it does not wait.
	 */
	public static function do_first( $link_id, $post_id ) {
		global $wpdb;
		$target = self::target( $link_id, $post_id );
		if ( ! $target || self::STATE_PENDING !== $target->state ) {
			return false;
		}
		$values = array(
			'attempts' => 0,
			'next_try' => self::ASKED,
		);
		$wpdb->update( self::targets_table(), $values, self::waiting_with( $target ) );
		return true;
	}

	/**
	 * Takes a waiting capture out of the queue. What had a copy keeps it.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article.
	 * @return bool False if it does not wait.
	 */
	public static function remove( $link_id, $post_id ) {
		global $wpdb;
		$target = self::target( $link_id, $post_id );
		if ( ! $target || self::STATE_PENDING !== $target->state ) {
			return false;
		}
		$capture = $target->capture_id ? Owark_Captures::get( $target->capture_id ) : null;
		$values  = array(
			'state'      => $capture && '' !== $capture->file ? self::STATE_ARCHIVED : self::STATE_REMOVED,
			'attempts'   => 0,
			'next_try'   => null,
			'capture_id' => $capture && '' !== $capture->file ? $capture->id : 0,
		);
		$wpdb->update( self::targets_table(), $values, self::waiting_with( $target ) );
		return true;
	}

	/**
	 * What waits for a later time.
	 *
	 * @return object[] With link_id, post_id, url, origin, attempts, next_try,
	 *                  code and error of the last attempt.
	 */
	public static function later() {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.link_id, t.post_id, t.origin, t.attempts, t.next_try, l.url, c.code, c.error FROM %i t INNER JOIN %i l ON l.id = t.link_id
					LEFT JOIN %i c ON c.id = t.capture_id WHERE t.state = %s AND t.next_try > %s ORDER BY t.next_try, t.link_id',
				self::targets_table(),
				self::links_table(),
				Owark_Captures::table(),
				self::STATE_PENDING,
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Makes every copy wanted wait again, and forgets what no article cites any
	 * more: it was only kept for its copy.
	 */
	public static function reset_targets() {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'DELETE t FROM %i t LEFT JOIN %i c ON c.link_id = t.link_id AND c.post_id = t.post_id WHERE c.link_id IS NULL',
				self::targets_table(),
				self::citations_table()
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'DELETE l FROM %i l LEFT JOIN %i c ON c.link_id = l.id WHERE c.link_id IS NULL',
				self::links_table(),
				self::citations_table()
			)
		);
		// What was removed stays so.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, attempts = 0, next_try = NULL, capture_id = 0 WHERE state <> %s', self::targets_table(), self::STATE_PENDING, self::STATE_REMOVED ) );
	}

	/**
	 * How many copies wanted are in each state.
	 *
	 * @return array State => number.
	 */
	public static function states() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT state, COUNT(*) AS number FROM %i GROUP BY state', self::targets_table() ) );
		return array_map( 'intval', wp_list_pluck( $rows, 'number', 'state' ) );
	}

	/**
	 * Fills the columns deduced from what is stored. It can be run again.
	 *
	 * @param bool $dry_run Only counts what would change.
	 * @return array With 'links' and 'captures' changed.
	 */
	public static function reindex( $dry_run = false ) {
		global $wpdb;
		$report = array(
			'links'    => 0,
			'captures' => 0,
		);
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, site FROM %i', self::links_table() ) ) as $link ) {
			$site = Owark_Links::site( $link->url );
			if ( $site !== $link->site ) {
				++$report['links'];
				if ( ! $dry_run ) {
					$wpdb->update( self::links_table(), array( 'site' => $site ), array( 'id' => $link->id ) );
				}
			}
		}
		$last = 0;
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT c.id, c.final_url, c.meta, c.redirected, c.banner, l.url FROM %i c INNER JOIN %i l ON l.id = c.link_id WHERE c.id > %d ORDER BY c.id LIMIT 200',
					Owark_Captures::table(),
					self::links_table(),
					$last
				)
			);
			foreach ( $rows as $row ) {
				$last  = (int) $row->id;
				$marks = Owark_Captures::marks( $row->url, $row->final_url, json_decode( $row->meta, true ) );
				if ( (int) $row->redirected !== $marks['redirected'] || (int) $row->banner !== $marks['banner'] ) {
					++$report['captures'];
					if ( ! $dry_run ) {
						$wpdb->update( Owark_Captures::table(), $marks, array( 'id' => $row->id ) );
					}
				}
			}
		} while ( $rows );
		return $report;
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

<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The state of each link, and when to check it again.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks of the links, in the table of the links.
 */
class Owark_Checks {

	const EVENT    = 'owark_check';
	const LOCK     = 'owark_check_lock';
	const DURATION = 45;
	const STALE    = 600;

	const ANSWERS     = 'answers';
	const RETURNED    = 'returned';
	const FAILING     = 'failing';
	const BROKEN      = 'broken';
	const UNKNOWN     = 'unknown';
	const UNCHECKABLE = 'uncheckable';
	const DECIDED     = 'decided';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::EVENT, array( __CLASS__, 'on_schedule' ) );
	}

	/**
	 * Schedules the task while checking is wanted.
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::EVENT );
		$want = Owark_Settings::get()['check'];
		if ( $next && ! $want ) {
			wp_clear_scheduled_hook( self::EVENT );
		} elseif ( ! $next && $want ) {
			wp_schedule_event( time(), Owark_Runner::SCHEDULE, self::EVENT );
		}
	}

	/**
	 * The scheduled run.
	 */
	public static function on_schedule() {
		if ( Owark_Settings::get()['check'] ) {
			self::run( PHP_INT_MAX, self::DURATION );
		}
	}

	/**
	 * The links to check now: those asked for, those never checked, then the latest ones.
	 *
	 * @param int $limit How many.
	 * @return object[]
	 */
	public static function due( $limit ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.* FROM %i l WHERE (l.check_next IS NULL OR l.check_next <= %s)
					AND EXISTS (SELECT 1 FROM %i c WHERE c.link_id = l.id)
					ORDER BY COALESCE(l.check_next = %s, 0) DESC, l.check_next IS NOT NULL, l.check_next, l.id LIMIT %d',
				Owark_Queue::links_table(),
				current_time( 'mysql', true ),
				Owark_Queue::citations_table(),
				Owark_Queue::ASKED,
				$limit
			)
		);
	}

	/**
	 * Checks what is due, one at a time, sparing each site.
	 *
	 * @param int $limit   How many links at most.
	 * @param int $seconds No check is begun after this long; 0 for no limit.
	 * @return array Kind of result => number.
	 */
	public static function run( $limit, $seconds = 0 ) {
		$report = array();
		if ( ! self::lock() ) {
			return $report;
		}
		$excluded = Owark_Settings::get()['excluded'];
		/**
		 * Seconds between two checks on one site.
		 *
		 * @param int $delay Seconds.
		 */
		$delay = (int) apply_filters( 'owark_check_site_delay', 10 );
		$end   = $seconds ? time() + $seconds : PHP_INT_MAX;
		$done  = 0;
		$used  = array();
		$links = self::due( 500 );
		while ( $links && $done < $limit && time() < $end ) {
			$waiting = array();
			foreach ( $links as $link ) {
				if ( $done >= $limit || time() >= $end ) {
					break;
				}
				if ( isset( $used[ $link->site ] ) && time() - $used[ $link->site ] < $delay ) {
					$waiting[] = $link;
					continue;
				}
				++$done;
				// Before trying: an address which stops PHP must not stay first.
				self::update( $link->id, array( 'check_next' => self::in_days( 1 ) ) );
				if ( null === Owark_Links::accept( $link->url, $excluded ) ) {
					continue;
				}
				$result                    = Owark_Checker::check( $link->url );
				$used[ $link->site ]       = time();
				$report[ $result['kind'] ] = ( $report[ $result['kind'] ] ?? 0 ) + 1;
				self::record( $link, $result );
				update_option( self::LOCK, time(), false );
			}
			$links = $waiting;
			if ( $links && $done < $limit && time() < $end ) {
				sleep( 1 );
			}
		}
		delete_option( self::LOCK );
		return $report;
	}

	/**
	 * Records what a check told, and when to look again.
	 *
	 * @param object $link   Row of the link before the check.
	 * @param array  $result See Owark_Checker::check().
	 * @return string The state of the link.
	 */
	public static function record( $link, array $result ) {
		$settings = Owark_Settings::get();
		$previous = (string) $link->check_state;
		$fails    = (int) $link->check_fails;
		$broken   = self::BROKEN === $previous;
		switch ( $result['kind'] ) {
			case Owark_Checker::ANSWERS:
				$fails = 0;
				$state = $broken || self::RETURNED === $previous ? self::RETURNED : self::ANSWERS;
				$days  = $settings['check_answers'];
				break;
			case Owark_Checker::GONE:
			case Owark_Checker::FAILS:
				++$fails;
				$state = $broken || $fails >= $settings['broken_after'] ? self::BROKEN : self::FAILING;
				$days  = self::BROKEN === $state ? $settings['check_broken'] : $settings['check_failing'];
				break;
			case Owark_Checker::UNKNOWN:
				$state = $broken ? self::BROKEN : self::UNKNOWN;
				$days  = $broken ? $settings['check_broken'] : $settings['check_failing'];
				break;
			default:
				$state = $broken ? self::BROKEN : self::UNCHECKABLE;
				$days  = $broken ? $settings['check_broken'] : $settings['check_answers'];
		}
		$now = current_time( 'mysql', true );
		self::update(
			$link->id,
			array(
				'check_state'  => $state,
				'check_status' => (int) $result['status'],
				'check_error'  => mb_substr( (string) $result['error'], 0, 250 ),
				'check_url'    => (string) $result['new_url'],
				'check_fails'  => min( $fails, 1000 ),
				'checked'      => $now,
				'check_since'  => $state === $previous && $link->check_since ? $link->check_since : $now,
				'check_next'   => self::in_days( $days ),
			)
		);
		if ( ! $link->decision && ( self::BROKEN === $state ) !== $broken ) {
			self::purge( $link->id );
		}
		return $state;
	}

	/**
	 * A link.
	 *
	 * @param int $link_id Link.
	 * @return object|null
	 */
	public static function get( $link_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Owark_Queue::links_table(), $link_id ) );
	}

	/**
	 * The link of an address.
	 *
	 * @param string $url Address as kept.
	 * @return object|null
	 */
	public static function find( $url ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE url_hash = %s', Owark_Queue::links_table(), hash( 'sha256', $url ) ) );
	}

	/**
	 * Whether the readers are told that a link is broken: what an administrator
	 * decided, else what the checker found.
	 *
	 * @param object $link Row of the link.
	 * @return bool
	 */
	public static function is_broken( $link ) {
		return $link->decision ? 'broken' === $link->decision : self::BROKEN === $link->check_state;
	}

	/**
	 * The decision of an administrator. The link goes on being checked.
	 *
	 * @param int    $link_id  Link.
	 * @param string $decision 'ok', 'broken', or '' to leave it to the checker.
	 */
	public static function decide( $link_id, $decision ) {
		if ( in_array( $decision, array( '', 'ok', 'broken' ), true ) ) {
			self::update( $link_id, array( 'decision' => $decision ) );
			self::purge( $link_id );
		}
	}

	/**
	 * Takes the copies of a link from the readers, or gives them back.
	 *
	 * @param int  $link_id  Link.
	 * @param bool $withheld Whether they are unusable.
	 */
	public static function withhold( $link_id, $withheld ) {
		self::update( $link_id, array( 'no_copy' => (int) $withheld ) );
		self::purge( $link_id );
	}

	/**
	 * The pages holding a link are not what they were: caches listen to this.
	 *
	 * @param int $link_id Link.
	 */
	private static function purge( $link_id ) {
		foreach ( self::articles( $link_id ) as $post_id ) {
			clean_post_cache( $post_id );
		}
	}

	/**
	 * Asks for a check at the next run.
	 *
	 * @param int $link_id Link.
	 * @return bool False if there is no such link.
	 */
	public static function ask( $link_id ) {
		return self::get( $link_id ) && false !== self::update( $link_id, array( 'check_next' => Owark_Queue::ASKED ) );
	}

	/**
	 * How many links are in each state.
	 *
	 * @return array State => number.
	 */
	public static function states() {
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.check_state AS state, COUNT(*) AS number FROM %i l WHERE EXISTS (SELECT 1 FROM %i c WHERE c.link_id = l.id) GROUP BY l.check_state',
				Owark_Queue::links_table(),
				Owark_Queue::citations_table()
			)
		);
		$states = array_map( 'intval', wp_list_pluck( $rows, 'number', 'state' ) );
		return $states;
	}

	/**
	 * How many links an administrator decided about.
	 *
	 * @return int
	 */
	public static function decided() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i l WHERE l.decision <> '' AND EXISTS (SELECT 1 FROM %i c WHERE c.link_id = l.id)",
				Owark_Queue::links_table(),
				Owark_Queue::citations_table()
			)
		);
	}

	/**
	 * The lines of the page of the checker: what changed last first.
	 *
	 * @param string|null $state  One state, '' for never checked, 'decided', null for all.
	 * @param string      $search Part of an address.
	 * @param int         $limit  How many.
	 * @param int         $offset From.
	 * @return array With 'rows' and 'total'.
	 */
	public static function lines( $state, $search, $limit, $offset ) {
		global $wpdb;
		$all   = null === $state ? 1 : 0;
		$like  = '%' . $wpdb->esc_like( $search ) . '%';
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i l WHERE EXISTS (SELECT 1 FROM %i c WHERE c.link_id = l.id) AND (%d = 1 OR l.check_state = %s OR (%d = 1 AND LENGTH(l.decision) > 0)) AND l.url LIKE %s',
				Owark_Queue::links_table(),
				Owark_Queue::citations_table(),
				$all,
				(string) $state,
				self::DECIDED === $state ? 1 : 0,
				$like
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.* FROM %i l WHERE EXISTS (SELECT 1 FROM %i c WHERE c.link_id = l.id) AND (%d = 1 OR l.check_state = %s OR (%d = 1 AND LENGTH(l.decision) > 0)) AND l.url LIKE %s
					ORDER BY l.check_since DESC, l.id DESC LIMIT %d OFFSET %d',
				Owark_Queue::links_table(),
				Owark_Queue::citations_table(),
				$all,
				(string) $state,
				self::DECIDED === $state ? 1 : 0,
				$like,
				$limit,
				$offset
			)
		);
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * The articles citing a link.
	 *
	 * @param int $link_id Link.
	 * @return int[]
	 */
	public static function articles( $link_id ) {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE link_id = %d AND post_id > 0 ORDER BY post_id DESC', Owark_Queue::citations_table(), $link_id ) ) );
	}

	/**
	 * A date to come, in UTC.
	 *
	 * @param int $days From now.
	 * @return string
	 */
	private static function in_days( $days ) {
		return gmdate( 'Y-m-d H:i:s', time() + (int) $days * DAY_IN_SECONDS );
	}

	/**
	 * Changes a link.
	 *
	 * @param int   $link_id Link.
	 * @param array $values  Columns.
	 * @return int|false Rows changed.
	 */
	private static function update( $link_id, array $values ) {
		global $wpdb;
		return $wpdb->update( Owark_Queue::links_table(), $values, array( 'id' => $link_id ) );
	}

	/**
	 * One run at a time.
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		wp_cache_delete( self::LOCK, 'options' );
		if ( (int) get_option( self::LOCK ) > time() - self::STALE ) {
			return false;
		}
		update_option( self::LOCK, time(), false );
		return true;
	}
}

<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The lines of the table under Tools: one for each copy, or capture waited for,
 * with the articles which share it.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Queries of the table.
 */
class Owark_Listing {

	/**
	 * Columns which may be sorted, and their name in the query.
	 */
	const ORDERS = array(
		'link'     => 'url',
		'site'     => 'site',
		'article'  => 'article_date',
		'state'    => 'state',
		'captured' => 'captured',
		'http'     => 'http_status',
		'size'     => 'size',
	);

	/**
	 * The lines, as a query to prepare and its values.
	 *
	 * @param array $filters With 'state', 'site', 'check' and 'search', empty for all.
	 * @return string Prepared query.
	 */
	private static function lines( array $filters ) {
		global $wpdb;
		$state  = (string) ( $filters['state'] ?? '' );
		$site   = (string) ( $filters['site'] ?? '' );
		$check  = (string) ( $filters['check'] ?? '' );
		$search = (string) ( $filters['search'] ?? '' );
		$code   = str_starts_with( $check, 'code:' ) ? substr( $check, 5 ) : '';
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		return $wpdb->prepare(
			'SELECT t.link_id, t.capture_id, t.state, MAX(t.post_id) AS post_id, MIN(t.origin) AS origin, MAX(t.next_try) AS next_try,
				GROUP_CONCAT(t.post_id ORDER BY p.post_date DESC) AS posts, COUNT(*) AS articles, MAX(p.post_date) AS article_date,
				l.url, l.site, l.check_state, l.check_since, c.captured, c.http_status, c.code, c.error, c.file, c.meta, c.final_url, c.uncompressed_size AS size, c.redirected, c.banner, c.certificate, c.quality, l.no_copy, l.no_archive
			FROM %i t INNER JOIN %i l ON l.id = t.link_id LEFT JOIN %i c ON c.id = t.capture_id LEFT JOIN %i p ON p.ID = t.post_id
			WHERE (%s = %s OR t.state = %s) AND (%s = %s OR l.site = %s)
				AND (%s <> %s OR c.redirected = 1) AND (%s <> %s OR c.banner = 2)
				AND (%s <> %s OR c.certificate = 2) AND (%s <> %s OR c.certificate IN (1, 3))
				AND (%s <> %s OR c.quality = 1 OR (l.no_copy = 1 AND c.file <> %s)) AND (%s <> %s OR c.quality = 2) AND (%s <> %s OR l.no_archive = 1)
				AND (%s <> %s OR (c.redirected = 1 AND c.final_url REGEXP %s AND l.url NOT REGEXP %s)) AND (%s = %s OR c.code = %s)
				AND (%s = %s OR l.url LIKE %s OR c.title LIKE %s OR EXISTS (
					SELECT 1 FROM %i t2 INNER JOIN %i p2 ON p2.ID = t2.post_id WHERE t2.link_id = t.link_id AND t2.capture_id = t.capture_id AND p2.post_title LIKE %s))
			GROUP BY t.link_id, t.capture_id, t.state, IF(t.capture_id = 0 AND t.origin = %s, t.post_id, 0)',
			Owark_Queue::targets_table(),
			Owark_Queue::links_table(),
			Owark_Captures::table(),
			$wpdb->posts,
			$state,
			'',
			$state,
			$site,
			'',
			$site,
			$check,
			'redirected',
			$check,
			'banner',
			$check,
			'doubtful',
			$check,
			'unverified',
			$check,
			'unusable',
			$check,
			'',
			'unfaithful',
			$check,
			'stopped',
			$check,
			'home',
			Owark_Links::HOME,
			Owark_Links::HOME,
			$code,
			'',
			$code,
			$search,
			'',
			$like,
			$like,
			Owark_Queue::targets_table(),
			$wpdb->posts,
			$like,
			Owark_Queue::ORIGIN_EVENT
		);
	}

	/**
	 * One page of lines.
	 *
	 * @param array  $filters See lines().
	 * @param string $orderby Key of ORDERS, else by the latest collected.
	 * @param bool   $down    Descending.
	 * @param int    $limit   How many.
	 * @param int    $offset  From.
	 * @return object[]
	 */
	public static function rows( array $filters, $orderby, $down, $limit, $offset ) {
		global $wpdb;
		$column = self::ORDERS[ $orderby ] ?? 'article_date';
		$down   = isset( self::ORDERS[ $orderby ] ) ? (int) $down : 1;
		// The lines are prepared already: their percent signs must not be read again.
		return $wpdb->get_results(
			str_replace(
				'owark_lines',
				self::lines( $filters ),
				$wpdb->prepare(
					'SELECT * FROM (owark_lines) AS x ORDER BY IF(%d = 1, NULL, %i) ASC, IF(%d = 1, %i, NULL) DESC, url ASC, post_id DESC LIMIT %d OFFSET %d',
					$down,
					$column,
					$down,
					$column,
					$limit,
					$offset
				)
			)
		);
	}

	/**
	 * How many lines there are in each state, whatever the state asked.
	 *
	 * @param array $filters See lines().
	 * @return array State => number.
	 */
	public static function states( array $filters ) {
		global $wpdb;
		$filters['state'] = '';
		$rows             = $wpdb->get_results(
			str_replace( 'owark_lines', self::lines( $filters ), 'SELECT state, COUNT(*) AS number FROM (owark_lines) AS x GROUP BY state' )
		);
		return array_map( 'intval', wp_list_pluck( $rows, 'number', 'state' ) );
	}

	/**
	 * The sites linked to.
	 *
	 * @return array Site => number of links.
	 */
	public static function sites() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT site, COUNT(*) AS number FROM %i GROUP BY site ORDER BY site', Owark_Queue::links_table() ) );
		return array_map( 'intval', wp_list_pluck( $rows, 'number', 'site' ) );
	}

	/**
	 * The reasons of the refusals met.
	 *
	 * @return string[]
	 */
	public static function codes() {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT code FROM %i WHERE code <> %s ORDER BY code', Owark_Captures::table(), '' ) );
	}
}

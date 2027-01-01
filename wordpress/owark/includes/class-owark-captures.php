<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * One row for each attempt to copy an address, and what it means for the link.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The table of the captures.
 */
class Owark_Captures {

	const OK           = 'ok';
	const REFUSED      = 'refused';
	const ERROR        = 'error';
	const MAX_ATTEMPTS = 5;

	/**
	 * What is known of the certificate of a copy: verified; not verified, which
	 * the copy says; doubtful, kept from the readers; doubtful then validated.
	 */
	const CERT_VERIFIED   = 0;
	const CERT_UNVERIFIED = 1;
	const CERT_DOUBTFUL   = 2;
	const CERT_VALIDATED  = 3;

	/**
	 * What an administrator said of a copy: nothing; that readers must not have
	 * it; that it is not faithful, though still offered.
	 */
	const UNJUDGED   = 0;
	const UNUSABLE   = 1;
	const UNFAITHFUL = 2;

	/**
	 * Failures in a row, days apart, after which a page which is gone is broken.
	 */
	const GONE_ATTEMPTS = 4;

	/**
	 * Name of the table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'owark_captures';
	}

	/**
	 * Records an attempt and moves what waited for it.
	 *
	 * @param object $target   Row of the queue: link_id, post_id, attempts.
	 * @param array  $meta     Metadata given by the service.
	 * @param string $file     Name of the copy, empty without one.
	 * @return string Outcome.
	 */
	public static function record( $target, array $meta, $file = '' ) {
		global $wpdb;
		$refusal = is_array( $meta['refusal'] ?? null ) ? $meta['refusal'] : array();
		$error   = (string) ( $meta['error'] ?? '' );
		$outcome = $refusal ? self::REFUSED : ( '' === $error && '' !== $file ? self::OK : self::ERROR );
		$retry   = self::mysql_date( $refusal['retryAt'] ?? null );
		// A PDF document is described as it is; a page, compressed and not.
		$document = $meta['files']['document.pdf'] ?? array();
		$page     = $meta['files']['page.html.gz'] ?? $document;
		$wpdb->insert(
			self::table(),
			self::marks( $target->url, (string) ( $meta['final'] ?? '' ), $meta ) + array(
				'link_id'           => $target->link_id,
				'post_id'           => $target->post_id,
				'captured'          => current_time( 'mysql', true ),
				'outcome'           => $outcome,
				'http_status'       => (int) ( $meta['status'] ?? 0 ),
				'final_url'         => (string) ( $meta['final'] ?? '' ),
				'title'             => (string) ( $meta['title'] ?? '' ),
				'file'              => $file,
				'size'              => (int) ( $page['size'] ?? 0 ),
				'sha256'            => (string) ( $page['sha256'] ?? '' ),
				'uncompressed_size' => (int) ( $page['uncompressed']['size'] ?? $document['size'] ?? 0 ),
				'code'              => (string) ( $refusal['code'] ?? '' ),
				'retry_at'          => $retry,
				'error'             => $error,
				'meta'              => wp_json_encode( $meta ),
				'certificate'       => self::certificate_of( $meta ),
			)
		);

		$capture  = (int) $wpdb->insert_id;
		$attempts = self::OK === $outcome ? 0 : (int) $target->attempts + 1;
		$next     = null;
		if ( self::OK === $outcome ) {
			$state = Owark_Queue::STATE_ARCHIVED;
		} elseif ( self::REFUSED === $outcome ) {
			// Final, unless the site says when to come back.
			$comes_back = in_array( $refusal['code'] ?? '', array( 'http.429', 'robots.unavailable' ), true );
			$state      = $comes_back && $attempts < self::MAX_ATTEMPTS ? Owark_Queue::STATE_PENDING : 'refused';
			if ( Owark_Queue::STATE_PENDING === $state ) {
				$next = $retry ? $retry : gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			}
		} elseif ( self::is_gone( (int) ( $meta['status'] ?? 0 ), $error ) ) {
			// Counted from the history: earlier failures of another kind do not weigh.
			$attempts = self::gone_in_a_row( $target->link_id );
			$state    = $attempts < self::GONE_ATTEMPTS ? Owark_Queue::STATE_PENDING : 'broken';
			if ( Owark_Queue::STATE_PENDING === $state ) {
				$next = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * 2 ** ( $attempts - 1 ) );
			}
		} else {
			$state = $attempts < self::MAX_ATTEMPTS ? Owark_Queue::STATE_PENDING : 'failed';
			if ( Owark_Queue::STATE_PENDING === $state ) {
				$next = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS * 2 ** ( $attempts - 1 ) );
			}
		}
		$values = array(
			'state'      => $state,
			'attempts'   => $attempts,
			'next_try'   => $next,
			'capture_id' => $capture,
		);
		Owark_Queue::update_target( $target->link_id, $target->post_id, $values );
		// The links collected afterwards share what was just learnt, also those asked again.
		$wpdb->update(
			Owark_Queue::targets_table(),
			$values,
			array(
				'link_id' => $target->link_id,
				'origin'  => Owark_Queue::ORIGIN_BACKFILL,
				'state'   => Owark_Queue::STATE_PENDING,
			)
		);
		return $outcome;
	}

	/**
	 * The state of the certificate, from what the service told.
	 *
	 * @param array $meta Metadata of the capture.
	 * @return int One of the CERT_ constants.
	 */
	private static function certificate_of( array $meta ) {
		$certificate = $meta['certificate'] ?? null;
		if ( ! is_array( $certificate ) ) {
			return self::CERT_VERIFIED;
		}
		return empty( $certificate['doubtful'] ) ? self::CERT_UNVERIFIED : self::CERT_DOUBTFUL;
	}

	/**
	 * The latest doubtful copy of a link, waiting to be judged.
	 *
	 * @param int $link_id Link.
	 * @return int Capture, 0 without any.
	 */
	public static function doubtful_copy( $link_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE link_id = %d AND file <> %s AND certificate = %d', self::table(), $link_id, '', self::CERT_DOUBTFUL ) );
	}

	/**
	 * The doubtful copies.
	 *
	 * @return object[] With id, link_id, captured, url and meta, the oldest first.
	 */
	public static function doubtful() {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.link_id, c.captured, c.meta, l.url FROM %i c INNER JOIN %i l ON l.id = c.link_id WHERE c.file <> %s AND c.certificate = %d ORDER BY c.id',
				self::table(),
				Owark_Queue::links_table(),
				'',
				self::CERT_DOUBTFUL
			)
		);
	}

	/**
	 * Gives a doubtful copy to the readers.
	 *
	 * @param int $id Capture.
	 * @return bool False when it was not waiting for that.
	 */
	public static function validate( $id ) {
		global $wpdb;
		$capture = self::get( (int) $id );
		if ( ! $capture || self::CERT_DOUBTFUL !== (int) $capture->certificate ) {
			return false;
		}
		$wpdb->update( self::table(), array( 'certificate' => self::CERT_VALIDATED ), array( 'id' => $capture->id ) );
		Owark_Checks::purge( $capture->link_id );
		return true;
	}

	/**
	 * Says what a copy is worth.
	 *
	 * @param int $id      Capture.
	 * @param int $quality UNJUDGED, UNUSABLE or UNFAITHFUL.
	 * @return bool False without such a copy.
	 */
	public static function judge( $id, $quality ) {
		global $wpdb;
		$capture = self::get( (int) $id );
		if ( ! $capture || '' === $capture->file || ! in_array( $quality, array( self::UNJUDGED, self::UNUSABLE, self::UNFAITHFUL ), true ) ) {
			return false;
		}
		$wpdb->update( self::table(), array( 'quality' => $quality ), array( 'id' => $capture->id ) );
		Owark_Checks::purge( $capture->link_id );
		return true;
	}

	/**
	 * Erases one copy. The attempt stays in the history. What showed it takes
	 * another copy of the link, else can be captured again.
	 *
	 * @param int $id Capture.
	 * @return bool False without such a copy.
	 */
	public static function erase( $id ) {
		global $wpdb;
		$capture = self::get( (int) $id );
		if ( ! $capture || '' === $capture->file ) {
			return false;
		}
		Owark_Storage::remove( $capture->file );
		$wpdb->update(
			self::table(),
			array(
				'file'    => '',
				'outcome' => self::ERROR,
				'error'   => __( 'the copy was erased by an administrator', 'owark' ),
			),
			array( 'id' => $capture->id )
		);
		$other = self::copy_of( $capture->link_id );
		$wpdb->update(
			Owark_Queue::targets_table(),
			$other ? array( 'capture_id' => $other ) : array( 'state' => 'failed' ),
			array( 'capture_id' => $capture->id )
		);
		Owark_Checks::purge( $capture->link_id );
		return true;
	}

	/**
	 * What the filters of the table look for.
	 *
	 * @param string     $url   Address asked.
	 * @param string     $arrived Where it led.
	 * @param array|null $meta  Metadata of the capture.
	 * @return array Columns redirected (0, 1) and banner (0 none seen, 1 refused, 2 left).
	 */
	public static function marks( $url, $arrived, $meta ) {
		$consent = $meta['consent'] ?? null;
		$banner  = 0;
		if ( is_array( $consent ) ) {
			$banner = empty( $consent['refused'] ) ? 2 : 1;
		}
		return array(
			'redirected' => (int) ( '' !== (string) $arrived && ! Owark_Links::same_page( $url, $arrived ) ),
			'banner'     => $banner,
		);
	}

	/**
	 * Whether a failure says that the page is gone, not that it cannot be had now.
	 *
	 * @param int    $status HTTP status, 0 without answer.
	 * @param string $error  What the service told.
	 * @return bool
	 */
	public static function is_gone( $status, $error ) {
		// A name which does not exist; EAI_AGAIN, a resolver in trouble, is not that.
		return '' !== $error && ( 404 === $status || 410 === $status || preg_match( '/ERR_NAME_NOT_RESOLVED|ENOTFOUND/', $error ) );
	}

	/**
	 * How many of the last captures of a link found it gone.
	 *
	 * @param int $link_id Link.
	 * @return int
	 */
	private static function gone_in_a_row( $link_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT http_status, error FROM %i WHERE link_id = %d ORDER BY id DESC LIMIT %d', self::table(), $link_id, self::GONE_ATTEMPTS ) );
		$gone = 0;
		foreach ( $rows as $row ) {
			if ( ! self::is_gone( (int) $row->http_status, (string) $row->error ) ) {
				break;
			}
			++$gone;
		}
		return $gone;
	}

	/**
	 * Seconds a capture takes, from the pace of the last ones.
	 *
	 * @return int|null Null while too little is known.
	 */
	public static function pace() {
		global $wpdb;
		$dates = $wpdb->get_col( $wpdb->prepare( 'SELECT captured FROM %i ORDER BY id DESC LIMIT 51', self::table() ) );
		$gaps  = array();
		for ( $i = count( $dates ) - 1; $i > 0; $i-- ) {
			$gap = strtotime( $dates[ $i - 1 ] ) - strtotime( $dates[ $i ] );
			// A longer silence is a stop, not a capture.
			if ( $gap >= 0 && $gap <= 10 * MINUTE_IN_SECONDS ) {
				$gaps[] = $gap;
			}
		}
		return count( $gaps ) < 5 ? null : (int) ceil( array_sum( $gaps ) / count( $gaps ) );
	}

	/**
	 * The capture of a copy, from its name.
	 *
	 * @param string $name Name of the files of a copy.
	 * @return int Capture, 0 without any.
	 */
	public static function named( $name ) {
		global $wpdb;
		return '' === $name ? 0 : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE file = %s', self::table(), $name ) );
	}

	/**
	 * The copy shown for a link in an article: that of the article, else the
	 * latest of the link. Doubtful ones are not shown until validated.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article.
	 * @return int Capture, 0 without any.
	 */
	public static function shown_copy( $link_id, $post_id ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT c.id FROM %i c LEFT JOIN %i t ON t.capture_id = c.id AND t.link_id = c.link_id AND t.post_id = %d
					WHERE c.link_id = %d AND c.file <> %s AND c.certificate <> %d AND c.quality <> %d ORDER BY t.post_id IS NULL, c.post_id <> %d, c.id DESC LIMIT 1',
				self::table(),
				Owark_Queue::targets_table(),
				$post_id,
				$link_id,
				'',
				self::CERT_DOUBTFUL,
				self::UNUSABLE,
				$post_id
			)
		);
	}

	/**
	 * The copies of a link.
	 *
	 * @param int $link_id Link.
	 * @return object[] With id and captured, the latest first.
	 */
	public static function copies_of( $link_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, captured FROM %i WHERE link_id = %d AND file <> %s ORDER BY id DESC', self::table(), $link_id, '' ) );
	}

	/**
	 * A date of the service for the database.
	 *
	 * @param mixed $date ISO 8601, or nothing.
	 * @return string|null
	 */
	private static function mysql_date( $date ) {
		$time = is_string( $date ) ? strtotime( $date ) : false;
		return false === $time ? null : gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * One row.
	 *
	 * @param int $id Identifier.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT c.*, l.url FROM %i c INNER JOIN %i l ON l.id = c.link_id WHERE c.id = %d',
				self::table(),
				Owark_Queue::links_table(),
				$id
			)
		);
	}

	/**
	 * Erases all the copies and the history of the attempts. The links of the
	 * articles stay, and wait to be captured again.
	 *
	 * @return int Copies erased.
	 */
	public static function purge() {
		global $wpdb;
		Owark_Runner::discard();
		$copies = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE file <> %s', self::table(), '' ) );
		Owark_Storage::purge();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		Owark_Queue::reset_targets();
		delete_option( Owark_Runner::PROBLEM );
		return $copies;
	}

	/**
	 * The last copy of a link.
	 *
	 * @param int $link_id Link.
	 * @return int Capture, 0 without copy.
	 */
	public static function copy_of( $link_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE link_id = %d AND file <> %s ORDER BY quality = %d, id DESC LIMIT 1', self::table(), $link_id, '', self::UNUSABLE ) );
	}

	/**
	 * The last attempts.
	 *
	 * @param int $limit How many.
	 * @return object[]
	 */
	public static function latest( $limit ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.captured, c.outcome, c.code, c.error, l.url FROM %i c INNER JOIN %i l ON l.id = c.link_id ORDER BY c.id DESC LIMIT %d',
				self::table(),
				Owark_Queue::links_table(),
				$limit
			)
		);
	}
}

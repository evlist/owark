<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Takes the addresses that are due and asks the service for them, one at a time.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The scheduled task and the command.
 */
class Owark_Runner {

	const EVENT      = 'owark_capture';
	const SCHEDULE   = 'owark_every_minute';
	const DURATION   = 5 * MINUTE_IN_SECONDS;
	const LOCK       = 'owark_lock';
	const STALE      = 15 * MINUTE_IN_SECONDS;
	const PROBLEM    = 'owark_problem';
	const GENERATION = 'owark_generation';
	const PROBLEM_AT = 'owark_problem_at';
	const CURRENT    = 'owark_current';
	const LAST_RUN   = 'owark_last_run';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::EVENT, array( __CLASS__, 'on_schedule' ) );
	}

	/**
	 * Adds the interval of the task.
	 *
	 * @param array $schedules Known intervals.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute (owark)', 'owark' ),
		);
		return $schedules;
	}

	/**
	 * Schedules the task while capturing is wanted.
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::EVENT );
		// Also replaces what an earlier version scheduled.
		if ( $next && ( ! Owark_Settings::get()['capture'] || wp_get_schedule( self::EVENT ) !== self::SCHEDULE ) ) {
			wp_clear_scheduled_hook( self::EVENT );
			$next = false;
		}
		if ( ! $next && Owark_Settings::get()['capture'] ) {
			wp_schedule_event( time(), self::SCHEDULE, self::EVENT );
		}
	}

	/**
	 * Captures for a few minutes. The runs asked in the meantime find the lock.
	 */
	public static function on_schedule() {
		if ( Owark_Settings::get()['capture'] ) {
			self::run( PHP_INT_MAX, self::DURATION );
		}
	}

	/**
	 * Captures what is due, one at a time.
	 *
	 * @param int $limit   How many addresses at most.
	 * @param int $seconds No capture is begun after this long; 0 for no limit.
	 * @return array With 'ok', 'refused', 'error', 'skipped' and 'problem'.
	 */
	public static function run( $limit, $seconds = 0 ) {
		$report = array(
			'ok'      => 0,
			'refused' => 0,
			'error'   => 0,
			'skipped' => 0,
			'problem' => '',
		);
		if ( ! self::lock() ) {
			$report['problem'] = 'a run is already under way';
			return $report;
		}
		// A large page is held whole in memory.
		wp_raise_memory_limit( 'image' );
		$excluded   = Owark_Settings::get()['excluded'];
		$generation = self::generation();
		$end        = $seconds ? time() + $seconds : PHP_INT_MAX;
		// One at a time: a capture may serve other targets.
		$done = 0;
		while ( $done++ < $limit && $end > time() ) {
			// Unchecking the setting stops a scheduled run.
			if ( $seconds && ! self::fresh( 'alloptions', Owark_Settings::OPTION )['capture'] ) {
				break;
			}
			// A sign of life.
			update_option( self::LOCK, time(), false );
			$due = Owark_Queue::due( 1 );
			if ( ! $due ) {
				break;
			}
			$link = $due[0];
			// What was excluded since it was collected.
			if ( null === Owark_Links::accept( $link->url, $excluded ) ) {
				++$report['skipped'];
				Owark_Queue::update_target( $link->link_id, $link->post_id, array( 'next_try' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
				continue;
			}
			if ( (int) $link->attempts >= Owark_Captures::MAX_ATTEMPTS ) {
				++$report[ Owark_Captures::record( $link, array( 'error' => 'the capture never finished' ) ) ];
				continue;
			}
			// Counted before: an address which stops PHP or the service must not stay first.
			Owark_Queue::update_target(
				$link->link_id,
				$link->post_id,
				array(
					'attempts' => (int) $link->attempts + 1,
					'next_try' => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS * 2 ** (int) $link->attempts ),
				)
			);
			// For the page of the queue.
			update_option(
				self::CURRENT,
				array(
					'url'     => $link->url,
					'started' => time(),
				),
				false
			);
			$result = Owark_Service::capture(
				$link->url,
				static function () {
					// Waiting behind the captures of another site is not being silent.
					update_option( self::LOCK, time(), false );
				}
			);
			delete_option( self::CURRENT );
			if ( ! is_wp_error( $result ) ) {
				// The service answers: what an earlier run met is over.
				update_option( self::PROBLEM, '', false );
			}
			if ( is_wp_error( $result ) && 'owark_unavailable' === $result->get_error_code() ) {
				// The address was not tried: it waits for the service.
				Owark_Queue::update_target(
					$link->link_id,
					$link->post_id,
					array(
						'attempts' => (int) $link->attempts,
						'next_try' => $link->next_try,
					)
				);
				$report['problem'] = $result->get_error_message();
				break;
			}
			if ( is_wp_error( $result ) && 'owark_answer' !== $result->get_error_code() ) {
				// The connection was lost during this capture.
				++$report[ Owark_Captures::record( $link, array( 'error' => $result->get_error_message() ) ) ];
				$report['problem'] = $result->get_error_message();
				break;
			}
			// Erased while this one was being made: it goes too.
			if ( self::generation() !== $generation ) {
				break;
			}
			$file = '';
			if ( is_wp_error( $result ) ) {
				$result = array(
					'meta'     => array( 'error' => $result->get_error_message() ),
					'page'     => null,
					'document' => null,
				);
			} elseif ( null !== $result['page'] || null !== $result['document'] ) {
				$file = null !== $result['page']
					? Owark_Storage::write( $link->url, $result['page'], $result['meta'], $result['thumbnail'] )
					: Owark_Storage::write_document( $link->url, $result['document'], $result['meta'] );
				if ( is_wp_error( $file ) ) {
					$report['problem'] = $file->get_error_message();
					break;
				}
			}
			++$report[ Owark_Captures::record( $link, $result['meta'], $file ) ];
		}
		update_option( self::PROBLEM, $report['problem'], false );
		update_option( self::PROBLEM_AT, time(), false );
		update_option( self::LAST_RUN, time(), false );
		self::unlock();
		return $report;
	}

	/**
	 * The capture under way.
	 *
	 * @return array|null With 'url' and 'started'.
	 */
	public static function current() {
		$current = get_option( self::CURRENT );
		// What a run which died left is not under way.
		return is_array( $current ) && time() - (int) get_option( self::LOCK ) < self::STALE ? $current : null;
	}

	/**
	 * Tells the runs under way that what they are making is no longer wanted.
	 */
	public static function discard() {
		update_option( self::GENERATION, self::generation() + 1, false );
	}

	/**
	 * How many times the captures were erased.
	 *
	 * @return int
	 */
	private static function generation() {
		wp_cache_delete( self::GENERATION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return (int) get_option( self::GENERATION );
	}

	/**
	 * The settings as they are now, not as they were when the run began.
	 *
	 * @param string ...$cached Names in the cache of the options.
	 * @return array
	 */
	private static function fresh( ...$cached ) {
		foreach ( $cached as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		return Owark_Settings::get();
	}

	/**
	 * Lets another run take place.
	 */
	private static function unlock() {
		delete_option( self::LOCK );
	}

	/**
	 * One run at a time. A lock which gave no sign of life for long is taken over.
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( self::LOCK ) < self::STALE ) {
			return false;
		}
		update_option( self::LOCK, time(), false );
		return true;
	}
}

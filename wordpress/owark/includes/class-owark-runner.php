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

	const EVENT    = 'owark_capture';
	const SCHEDULE = 'owark_quarter_hour';
	const LOCK     = 'owark_lock';
	const PROBLEM  = 'owark_problem';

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
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every fifteen minutes (owark)', 'owark' ),
		);
		return $schedules;
	}

	/**
	 * Schedules the task while capturing is wanted.
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::EVENT );
		if ( Owark_Settings::get()['capture'] ) {
			if ( ! $next ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::EVENT );
			}
		} elseif ( $next ) {
			wp_clear_scheduled_hook( self::EVENT );
		}
	}

	/**
	 * One capture at a time, for a minute or so: the rest waits for the next run.
	 */
	public static function on_schedule() {
		$end = time() + MINUTE_IN_SECONDS;
		while ( Owark_Settings::get()['capture'] && time() < $end ) {
			$report = self::run( 1 );
			if ( '' !== $report['problem'] || ! ( $report['ok'] + $report['refused'] + $report['error'] ) ) {
				break;
			}
		}
	}

	/**
	 * Captures what is due.
	 *
	 * @param int $limit How many addresses at most.
	 * @return array With 'ok', 'refused', 'error', 'skipped' and 'problem'.
	 */
	public static function run( $limit ) {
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
		$excluded = Owark_Settings::get()['excluded'];
		// One at a time: a capture may serve other targets.
		for ( $done = 0; $done < $limit; $done++ ) {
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
			$result = Owark_Service::capture( $link->url );
			if ( is_wp_error( $result ) && 'owark_answer' !== $result->get_error_code() ) {
				// Nothing is known about the address: it waits for the service.
				$report['problem'] = $result->get_error_message();
				break;
			}
			$file = '';
			if ( is_wp_error( $result ) ) {
				$result = array(
					'meta' => array( 'error' => $result->get_error_message() ),
					'page' => null,
				);
			} elseif ( null !== $result['page'] ) {
				$file = Owark_Storage::write( $link->url, $result['page'], $result['meta'] );
				if ( is_wp_error( $file ) ) {
					$report['problem'] = $file->get_error_message();
					break;
				}
			}
			++$report[ Owark_Captures::record( $link, $result['meta'], $file ) ];
		}
		update_option( self::PROBLEM, $report['problem'], false );
		self::unlock();
		return $report;
	}

	/**
	 * Lets another run take place.
	 */
	public static function unlock() {
		delete_option( self::LOCK );
	}

	/**
	 * One run at a time. A lock left by a run that died is taken over.
	 *
	 * @return bool
	 */
	public static function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( self::LOCK ) < HOUR_IN_SECONDS ) {
			return false;
		}
		update_option( self::LOCK, time(), false );
		return true;
	}
}

<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The collection of the existing contents, asked from the administration: done
 * a part at a time, so that a large site does not run out of time.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * What is left to read, in an option.
 */
class Owark_Collection {

	const EVENT  = 'owark_collect';
	const OPTION = 'owark_collection';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( self::EVENT, array( __CLASS__, 'on_schedule' ) );
	}

	/**
	 * Lists what is to be read.
	 */
	public static function start() {
		$contents = Owark_Collector::contents();
		update_option(
			self::OPTION,
			array(
				'total' => count( $contents ),
				'left'  => $contents,
			),
			false
		);
	}

	/**
	 * Reads for some time, and asks to be called again if something is left.
	 *
	 * @param int $seconds How long.
	 */
	public static function step( $seconds ) {
		$state = get_option( self::OPTION );
		if ( ! is_array( $state ) || ! $state['left'] ) {
			return;
		}
		// Reading twice does no harm, so two steps at once need no lock.
		$end = time() + $seconds;
		do {
			$batch = array_splice( $state['left'], 0, 20 );
			foreach ( $batch as list( $type, $id ) ) {
				Owark_Queue::sync( $type, $id, Owark_Collector::urls_of( $type, $id ), false, Owark_Queue::ORIGIN_BACKFILL );
			}
			update_option( self::OPTION, $state, false );
		} while ( $state['left'] && time() < $end );
		if ( $state['left'] && ! wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_single_event( time(), self::EVENT );
		}
	}

	/**
	 * The scheduled event.
	 */
	public static function on_schedule() {
		self::step( 30 );
	}

	/**
	 * Where it stands.
	 *
	 * @return array|null With 'total' and 'left', numbers; null if never asked.
	 */
	public static function progress() {
		$state = get_option( self::OPTION );
		return is_array( $state ) ? array(
			'total' => (int) $state['total'],
			'left'  => count( $state['left'] ),
		) : null;
	}
}

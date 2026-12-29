<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * WP-CLI commands of the captures.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Copies of the addresses of the queue.
 */
class Owark_Capture_CLI {

	/**
	 * Captures the addresses that are due.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : How many at most.
	 * ---
	 * default: 1
	 * ---
	 *
	 * [--dry-run]
	 * : Only list them.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function run( $args, $assoc ) {
		$limit = max( 1, (int) WP_CLI\Utils\get_flag_value( $assoc, 'limit', 1 ) );
		if ( WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false ) ) {
			foreach ( Owark_Queue::due( $limit ) as $link ) {
				WP_CLI::log( $link->url );
			}
			WP_CLI::success( 'Dry run: nothing captured.' );
			return;
		}
		$report = Owark_Runner::run( $limit );
		WP_CLI::log( sprintf( 'Copied: %d. Refused: %d. Failed: %d. Excluded: %d.', $report['ok'], $report['refused'], $report['error'], $report['skipped'] ) );
		if ( '' !== $report['problem'] ) {
			WP_CLI::error( $report['problem'] );
		}
		WP_CLI::success( 'Done.' );
	}

	/**
	 * Lists the last attempts, with the address of each copy.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : How many.
	 * ---
	 * default: 20
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function list_( $args, $assoc ) {
		foreach ( Owark_Captures::latest( max( 1, (int) WP_CLI\Utils\get_flag_value( $assoc, 'limit', 20 ) ) ) as $row ) {
			$what = 'ok' === $row->outcome ? Owark_Viewer::address( $row->id ) : trim( $row->code . ' ' . $row->error );
			WP_CLI::log( "$row->id\t$row->captured\t$row->outcome\t$row->url\t$what" );
		}
	}
}

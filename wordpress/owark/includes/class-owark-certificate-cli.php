<?php
/**
 * SPDX-FileCopyrightText: 2027 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * WP-CLI commands.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The copies whose certificate was for another name.
 */
class Owark_Certificate_CLI {

	/**
	 * Lists the doubtful copies, which readers do not see.
	 *
	 * @subcommand list
	 */
	public function list_doubtful() {
		foreach ( Owark_Captures::doubtful() as $capture ) {
			$meta = json_decode( $capture->meta, true );
			$why  = array();
			foreach ( (array) ( $meta['certificate']['problems'] ?? array() ) as $problem ) {
				$why[] = $problem['host'] . ': ' . implode( ' ', $problem['errors'] ) . ( empty( $problem['names'] ) ? '' : ' (for ' . implode( ' ', array_slice( $problem['names'], 0, 3 ) ) . ')' );
			}
			WP_CLI::log( sprintf( "%d\t%s\t%s\t%s", $capture->id, $capture->captured, $capture->url, implode( '; ', $why ) ) );
		}
		WP_CLI::success( sprintf( '%d doubtful copies.', count( Owark_Captures::doubtful() ) ) );
	}

	/**
	 * Gives doubtful copies to the readers.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : Copies, as listed.
	 *
	 * @param array $args Positional arguments.
	 */
	public function validate( $args ) {
		foreach ( $args as $id ) {
			if ( Owark_Captures::validate( (int) $id ) ) {
				WP_CLI::log( sprintf( 'Validated: %d', $id ) );
			} else {
				WP_CLI::warning( sprintf( 'Not a doubtful copy: %d', $id ) );
			}
		}
	}
}

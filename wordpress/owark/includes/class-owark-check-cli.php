<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * WP-CLI commands of the link checker.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the links still answer.
 */
class Owark_Check_CLI {

	/**
	 * Checks the links that are due.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : How many at most.
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--dry-run]
	 * : Only list them.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function run( $args, $assoc ) {
		$limit = max( 1, (int) WP_CLI\Utils\get_flag_value( $assoc, 'limit', 10 ) );
		if ( WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false ) ) {
			foreach ( Owark_Checks::due( $limit ) as $link ) {
				WP_CLI::log( $link->url );
			}
			WP_CLI::success( 'Dry run: nothing checked.' );
			return;
		}
		foreach ( Owark_Checks::run( $limit ) as $kind => $number ) {
			WP_CLI::log( "$kind: $number" );
		}
		WP_CLI::success( 'Done.' );
	}

	/**
	 * Asks addresses and records nothing, to see what a site answers.
	 *
	 * ## OPTIONS
	 *
	 * <url>...
	 * : Addresses.
	 *
	 * [--plain]
	 * : With the name of the checker alone, without that of Chromium before it.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function url( $args, $assoc ) {
		$agent = WP_CLI\Utils\get_flag_value( $assoc, 'plain', false ) ? Owark_Checker::plain_user_agent() : null;
		foreach ( $args as $url ) {
			$result = Owark_Checker::check( $url, $agent );
			WP_CLI::log( "{$result['kind']}\t{$result['status']}\t$url\t" . trim( $result['error'] . ' ' . $result['new_url'] ) );
		}
	}
}

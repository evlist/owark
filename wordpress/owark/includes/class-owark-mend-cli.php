<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * WP-CLI commands mending links.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Changes a link in all the articles holding it.
 */
class Owark_Mend_CLI {

	/**
	 * Replaces an address by another.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Address of the link.
	 *
	 * <new-url>
	 * : New address.
	 *
	 * [--dry-run]
	 * : Only tell what would change.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function replace( $args, $assoc ) {
		$new_url = Owark_Mender::address( $args[1] );
		if ( null === $new_url ) {
			WP_CLI::error( 'Not an address of the web: ' . $args[1] );
		}
		$this->apply( $args[0], $new_url, $assoc );
	}

	/**
	 * Removes a link, keeping its text.
	 *
	 * ## OPTIONS
	 *
	 * <url>
	 * : Address of the link.
	 *
	 * [--dry-run]
	 * : Only tell what would change.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function remove( $args, $assoc ) {
		$this->apply( $args[0], null, $assoc );
	}

	/**
	 * Does one or the other.
	 *
	 * @param string      $asked   Address of the link.
	 * @param string|null $new_url New address.
	 * @param array       $assoc   Options.
	 */
	private function apply( $asked, $new_url, $assoc ) {
		$url  = (string) Owark_Links::accept( $asked, '' );
		$link = Owark_Checks::find( $url );
		if ( ! $link ) {
			WP_CLI::success( 'No article holds this link.' );
			return;
		}
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		foreach ( Owark_Mender::apply( $url, $new_url, Owark_Mender::holders( $link->id )['posts'], $dry_run ) as $post_id => $result ) {
			WP_CLI::log( "$post_id\t" . ( is_wp_error( $result ) ? $result->get_error_message() : "$result link(s)" ) );
		}
		WP_CLI::success( $dry_run ? 'Dry run: nothing changed.' : 'Run it again: nothing should change.' );
	}
}

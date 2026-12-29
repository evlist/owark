<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * WP-CLI commands.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The queue of the addresses to archive.
 */
class Owark_CLI {

	/**
	 * Records the links of all the existing contents, and forgets what no longer holds.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only report what would change.
	 *
	 * ## EXAMPLES
	 *
	 *     wp owark links collect --dry-run
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function collect( $args, $assoc ) {
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$report  = Owark_Collector::collect_all( $dry_run );
		WP_CLI::log( sprintf( 'Read: %d posts, %d comments.', $report['posts'], $report['comments'] ) );
		WP_CLI::log( sprintf( 'Citations added: %d, removed: %d. New addresses: %d.', $report['added'], $report['removed'], $report['new'] ) );
		$counts = Owark_Queue::counts();
		WP_CLI::success(
			$dry_run
				? sprintf( 'Dry run: nothing changed. The queue holds %d addresses.', $counts['links'] )
				: sprintf( 'The queue holds %d addresses, cited %d times. Run it again: nothing should change.', $counts['links'], $counts['citations'] )
		);
	}

	/**
	 * Fills the columns deduced from what is stored (sites, redirections,
	 * cookie banners). Done when the plugin is updated; it can be run again.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only count what would change.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function reindex( $args, $assoc ) {
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$report  = Owark_Queue::reindex( $dry_run );
		WP_CLI::log( sprintf( 'Links changed: %d. Captures changed: %d.', $report['links'], $report['captures'] ) );
		WP_CLI::success( $dry_run ? 'Dry run: nothing changed.' : 'Run it again: nothing should change.' );
	}
}

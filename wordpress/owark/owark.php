<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Plugin Name:       owark
 * Plugin URI:        https://github.com/evlist/owark
 * Description:       The Open Web Archive: keeps copies of the pages your site links to.
 * Version:           1.9.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Eric van der Vlist
 * License:           GPL-3.0-or-later
 * Text Domain:       owark
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

define( 'OWARK_VERSION', '1.9.0' );

require __DIR__ . '/includes/class-owark-settings.php';
require __DIR__ . '/includes/class-owark-links.php';
require __DIR__ . '/includes/class-owark-queue.php';
require __DIR__ . '/includes/class-owark-collector.php';
require __DIR__ . '/includes/class-owark-captures.php';
require __DIR__ . '/includes/class-owark-tar.php';
require __DIR__ . '/includes/class-owark-service.php';
require __DIR__ . '/includes/class-owark-storage.php';
require __DIR__ . '/includes/class-owark-runner.php';
require __DIR__ . '/includes/class-owark-viewer.php';
require __DIR__ . '/includes/class-owark-collection.php';
require __DIR__ . '/includes/class-owark-listing.php';
require __DIR__ . '/includes/class-owark-robots.php';
require __DIR__ . '/includes/class-owark-checker.php';
require __DIR__ . '/includes/class-owark-checks.php';
require __DIR__ . '/includes/class-owark-checks-page.php';
require __DIR__ . '/includes/class-owark-mender.php';
require __DIR__ . '/includes/class-owark-mend-page.php';
require __DIR__ . '/includes/class-owark-display.php';
require __DIR__ . '/includes/class-owark-maintenance.php';
require __DIR__ . '/includes/class-owark-menu.php';
require __DIR__ . '/includes/class-owark-tools.php';
require __DIR__ . '/includes/class-owark-queue-page.php';

register_activation_hook( __FILE__, array( 'Owark_Queue', 'install' ) );
add_action( 'plugins_loaded', array( 'Owark_Queue', 'maybe_install' ) );
add_action( 'admin_init', array( 'Owark_Settings', 'register' ) );
Owark_Menu::register();
Owark_Maintenance::register();
Owark_Checks::register();
Owark_Checks_Page::register();
Owark_Mend_Page::register();
Owark_Display::register();
Owark_Collector::register();
Owark_Runner::register();
Owark_Viewer::register();
Owark_Collection::register();
Owark_Tools::register();
Owark_Queue_Page::register();
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( Owark_Runner::EVENT );
		wp_clear_scheduled_hook( Owark_Collection::EVENT );
		wp_clear_scheduled_hook( Owark_Checks::EVENT );
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require __DIR__ . '/includes/class-owark-cli.php';
	require __DIR__ . '/includes/class-owark-capture-cli.php';
	require __DIR__ . '/includes/class-owark-check-cli.php';
	require __DIR__ . '/includes/class-owark-mend-cli.php';
	require __DIR__ . '/includes/class-owark-certificate-cli.php';
	WP_CLI::add_command( 'owark links', 'Owark_CLI' );
	WP_CLI::add_command( 'owark capture', 'Owark_Capture_CLI' );
	WP_CLI::add_command( 'owark check', 'Owark_Check_CLI' );
	WP_CLI::add_command( 'owark mend', 'Owark_Mend_CLI' );
	WP_CLI::add_command( 'owark certificates', 'Owark_Certificate_CLI' );
}

<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Removes what this plugin created. The table of the plugin of 2011 to 2020,
 * named owark without suffix, holds its archives and is left alone. The files of
 * the copies, in uploads, stay: they are archives.
 *
 * @package owark
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/class-owark-settings.php';
require __DIR__ . '/includes/class-owark-queue.php';
require __DIR__ . '/includes/class-owark-captures.php';

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $owark_site ) {
		switch_to_blog( $owark_site );
		Owark_Queue::uninstall();
		restore_current_blog();
	}
} else {
	Owark_Queue::uninstall();
}

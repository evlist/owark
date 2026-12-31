<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The menu of the administration: all the pages of the plugin.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu "owark".
 */
class Owark_Menu {

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add' ) );
	}

	/**
	 * Address of one of the pages.
	 *
	 * @param string $page Its slug.
	 * @return string
	 */
	public static function address( $page ) {
		return admin_url( 'admin.php?page=' . $page );
	}

	/**
	 * The menu and its entries.
	 */
	public static function add() {
		$first = Owark_Tools::PAGE;
		add_menu_page( 'owark', 'owark', 'manage_options', $first, array( 'Owark_Tools', 'render' ), 'dashicons-archive', 76 );
		$pages = array(
			$first                  => array( __( 'Archives', 'owark' ), array( 'Owark_Tools', 'render' ), array( 'Owark_Tools', 'load' ) ),
			Owark_Queue_Page::PAGE  => array( __( 'Archive queue', 'owark' ), array( 'Owark_Queue_Page', 'render' ), null ),
			Owark_Checks_Page::PAGE => array( __( 'Link checker', 'owark' ), array( 'Owark_Checks_Page', 'render' ), array( 'Owark_Checks_Page', 'load' ) ),
			Owark_Settings::PAGE    => array( __( 'Settings', 'owark' ), array( 'Owark_Settings', 'render_page' ), null ),
			Owark_Maintenance::PAGE => array( __( 'Tools', 'owark' ), array( 'Owark_Maintenance', 'render' ), null ),
		);
		foreach ( $pages as $slug => list( $title, $render, $load ) ) {
			$hook = add_submenu_page( $first, 'owark: ' . $title, $title, 'manage_options', $slug, $render );
			if ( $load && $hook ) {
				add_action( 'load-' . $hook, $load );
			}
		}
	}
}

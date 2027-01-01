<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The page of the link checker. Addresses and errors come from others: all of it
 * is escaped.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owark > Link checker.
 */
class Owark_Checks_Page {

	const PAGE  = 'owark-checks';
	const CHECK = 'owark_check_now';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'set_screen_option_owark_links_per_page', array( 'Owark_Tools', 'keep_per_page' ), 10, 3 );
		add_action( 'admin_post_' . self::CHECK, array( __CLASS__, 'act' ) );
	}

	/**
	 * Names of the states, '' for never checked.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			Owark_Checks::BROKEN      => __( 'Broken', 'owark' ),
			Owark_Checks::FAILING     => __( 'Failing', 'owark' ),
			Owark_Checks::RETURNED    => __( 'Answers again', 'owark' ),
			Owark_Checks::UNKNOWN     => __( 'Unknown', 'owark' ),
			Owark_Checks::UNCHECKABLE => __( 'Not checkable', 'owark' ),
			Owark_Checks::ANSWERS     => __( 'Answers', 'owark' ),
			''                        => __( 'Not checked', 'owark' ),
		);
	}

	/**
	 * The button of a line.
	 */
	public static function act() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::CHECK );
		$asked = Owark_Checks::ask( (int) filter_input( INPUT_GET, 'link_id', FILTER_VALIDATE_INT ) );
		$back  = wp_get_referer();
		wp_safe_redirect( add_query_arg( 'asked', $asked ? 1 : 0, $back ? $back : Owark_Menu::address( self::PAGE ) ) );
		exit;
	}

	/**
	 * Before the page is sent: the screen option and the grouped actions.
	 */
	public static function load() {
		add_screen_option(
			'per_page',
			array(
				'option'  => 'owark_links_per_page',
				'default' => 50,
			)
		);
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-owark-checks-table.php';
		// The table is named here so that its columns are known to the screen.
		$table  = new Owark_Checks_Table();
		$action = $table->current_action();
		if ( ! filter_input( INPUT_GET, '_wpnonce' ) ) {
			return;
		}
		$back = remove_query_arg( array( '_wpnonce', '_wp_http_referer', 'action', 'action2', 'link', 'filter_action', 'bulk_action', 'asked', 'decided' ) );
		if ( $action && current_user_can( 'manage_options' ) ) {
			check_admin_referer( 'bulk-owark-links' );
			$links = filter_input( INPUT_GET, 'link', FILTER_VALIDATE_INT, FILTER_REQUIRE_ARRAY );
			$done  = self::apply( (string) $action, (array) $links );
			$back  = add_query_arg( 'check' === $action ? 'asked' : 'decided', $done, $back );
		}
		// A clean address, without the fields of the form.
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * One grouped action on several links.
	 *
	 * @param string $action 'check', 'ok', 'broken' or 'auto'.
	 * @param array  $links  Their identifiers.
	 * @return int How many were done.
	 */
	public static function apply( $action, array $links ) {
		$done = 0;
		foreach ( array_filter( array_map( 'intval', $links ) ) as $link_id ) {
			if ( 'check' === $action ) {
				$done += (int) Owark_Checks::ask( $link_id );
			} elseif ( in_array( $action, array( 'ok', 'broken', 'auto' ), true ) && Owark_Checks::get( $link_id ) ) {
				Owark_Checks::decide( $link_id, 'auto' === $action ? '' : $action );
				++$done;
			}
		}
		return $done;
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-owark-checks-table.php';
		$table = new Owark_Checks_Table();
		$table->prepare_items();
		$asked   = (int) filter_input( INPUT_GET, 'asked', FILTER_VALIDATE_INT );
		$decided = (int) filter_input( INPUT_GET, 'decided', FILTER_VALIDATE_INT );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark: link checker', 'owark' ); ?></h1>
			<?php if ( $asked > 0 ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: links asked. */
					echo esc_html( sprintf( _n( '%d link will be checked at the next run.', '%d links will be checked, at the next runs.', $asked, 'owark' ), $asked ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( $decided > 0 ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: links. */
					echo esc_html( sprintf( _n( 'Decision applied to %d link.', 'Decision applied to %d links.', $decided, 'owark' ), $decided ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( null !== filter_input( INPUT_GET, 'mended' ) ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: 1: articles changed, 2: articles left. */
					echo esc_html( sprintf( __( 'Articles changed: %1$d. Left as they were: %2$d.', 'owark' ), (int) filter_input( INPUT_GET, 'mended' ), (int) filter_input( INPUT_GET, 'unmended' ) ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( ! Owark_Settings::get()['check'] ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Checking is off: see the settings.', 'owark' ); ?></p></div>
			<?php endif; ?>
			<style>
				.owark-links .column-preview { width: 170px; }
				.owark-links .column-link { width: 25%; }
				.owark-links .column-article { width: 18%; }
				.owark-links .column-http { width: 5%; }
			</style>
			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<?php foreach ( array( 'state', 'orderby', 'order' ) as $kept ) : ?>
					<?php if ( filter_input( INPUT_GET, $kept ) ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $kept ); ?>" value="<?php echo esc_attr( filter_input( INPUT_GET, $kept ) ); ?>">
					<?php endif; ?>
				<?php endforeach; ?>
				<?php
				$table->search_box( __( 'Search', 'owark' ), 'owark' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}
}

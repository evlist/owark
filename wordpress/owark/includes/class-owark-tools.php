<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The page under Tools: what was collected and what came of each capture.
 * Much of what it shows was written by other sites: all of it is escaped.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tools > owark.
 */
class Owark_Tools {

	const PAGE   = 'owark-captures';
	const ACTION = 'owark_collect';
	const PURGE  = 'owark_purge';
	const AGAIN  = 'owark_again';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_filter( 'set_screen_option_owark_per_page', array( __CLASS__, 'keep_per_page' ), 10, 3 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'collect' ) );
		add_action( 'admin_post_' . self::PURGE, array( __CLASS__, 'purge' ) );
		add_action( 'admin_post_' . self::AGAIN, array( __CLASS__, 'again' ) );
	}

	/**
	 * Keeps the number of lines chosen.
	 *
	 * @param mixed  $keep   Unused.
	 * @param string $option Name.
	 * @param mixed  $value  Chosen.
	 * @return int
	 */
	public static function keep_per_page( $keep, $option, $value ) {
		return max( 1, min( 200, (int) $value ) );
	}

	/**
	 * The entry of the menu.
	 */
	public static function add_page() {
		$hook = add_management_page( __( 'owark captures', 'owark' ), 'owark', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
	}

	/**
	 * The button.
	 */
	public static function collect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::ACTION );
		Owark_Collection::start();
		Owark_Collection::step( 10 );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * The red button.
	 */
	public static function purge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::PURGE );
		wp_safe_redirect( add_query_arg( 'purged', Owark_Captures::purge(), admin_url( 'tools.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * The button of a line.
	 */
	public static function again() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::AGAIN );
		$asked = Owark_Queue::capture_again(
			(int) filter_input( INPUT_GET, 'link_id', FILTER_VALIDATE_INT ),
			(int) filter_input( INPUT_GET, 'post_id', FILTER_VALIDATE_INT )
		);
		// Back to the same filter and page of the list.
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'tools.php?page=' . self::PAGE );
		wp_safe_redirect( add_query_arg( 'asked', $asked ? 1 : 0, remove_query_arg( 'purged', $back ) ) );
		exit;
	}

	/**
	 * Before the page is sent: the screen option and the grouped action.
	 */
	public static function load() {
		add_screen_option(
			'per_page',
			array(
				'option'  => 'owark_per_page',
				'default' => 50,
			)
		);
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-owark-list-table.php';
		// The table is named here so that its columns are known to the screen.
		$table  = new Owark_List_Table();
		$action = $table->current_action();
		if ( ! filter_input( INPUT_GET, '_wpnonce' ) ) {
			return;
		}
		$back = remove_query_arg( array( '_wpnonce', '_wp_http_referer', 'action', 'action2', 'line', 'filter_action', 'bulk_action', 'asked', 'purged' ) );
		if ( 'again' === $action && current_user_can( 'manage_options' ) ) {
			check_admin_referer( 'bulk-owark-lines' );
			$lines = filter_input( INPUT_GET, 'line', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
			$back  = add_query_arg( 'asked', self::again_all( (array) $lines ), $back );
		}
		// A clean address, without the fields of the form.
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Asks again for several lines.
	 *
	 * @param array $lines Each "link:article".
	 * @return int How many were asked.
	 */
	public static function again_all( array $lines ) {
		$asked = 0;
		foreach ( $lines as $line ) {
			if ( is_string( $line ) && preg_match( '/^(\d+):(\d+)$/', $line, $ids ) ) {
				$asked += (int) Owark_Queue::capture_again( (int) $ids[1], (int) $ids[2] );
			}
		}
		return $asked;
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-owark-list-table.php';
		$table = new Owark_List_Table();
		$table->prepare_items();
		$run    = Owark_Collection::progress();
		$purged = (string) filter_input( INPUT_GET, 'purged' );
		$asked  = (int) filter_input( INPUT_GET, 'asked', FILTER_VALIDATE_INT );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark captures', 'owark' ); ?></h1>
			<?php if ( $asked > 0 ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: pages asked. */
					echo esc_html( sprintf( _n( '%d page will be captured again at the next run.', '%d pages will be captured again, at the next runs.', $asked, 'owark' ), $asked ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( ctype_digit( $purged ) ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: copies erased. */
					echo esc_html( sprintf( _n( '%d copy erased.', '%d copies erased.', (int) $purged, 'owark' ), (int) $purged ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( get_option( Owark_Runner::PROBLEM ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( get_option( Owark_Runner::PROBLEM ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! Owark_Settings::get()['capture'] ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Capturing is off: see the settings.', 'owark' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php submit_button( __( 'Collect the links of the existing contents', 'owark' ), 'secondary', 'submit', false ); ?>
				<?php
				if ( $run && $run['left'] ) {
					/* translators: 1: contents read, 2: contents to read. */
					echo ' ' . esc_html( sprintf( __( 'Under way: %1$d of %2$d contents read.', 'owark' ), $run['total'] - $run['left'], $run['total'] ) );
				} elseif ( $run ) {
					/* translators: %d: contents read. */
					echo ' ' . esc_html( sprintf( __( 'Last collection: %d contents read.', 'owark' ), $run['total'] ) );
				}
				?>
			</form>
			<style>
				.owark-lines .column-preview { width: 170px; }
				.owark-lines .column-link { width: 28%; }
				.owark-lines .column-article { width: 22%; }
				.owark-lines .column-http, .owark-lines .column-size { width: 6%; }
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
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:3em"
				onsubmit="return confirm( <?php echo esc_attr( wp_json_encode( __( 'Erase ALL the copies and the history of the captures? This cannot be undone. The links stay, and will be captured again.', 'owark' ) ) ); ?> )">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::PURGE ); ?>">
				<?php wp_nonce_field( self::PURGE ); ?>
				<button type="submit" class="button" style="background:#b32d2e;border-color:#b32d2e;color:#fff"><?php esc_html_e( 'Erase all the captures', 'owark' ); ?></button>
			</form>
		</div>
		<?php
	}
}

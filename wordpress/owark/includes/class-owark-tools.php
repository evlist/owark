<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The page of the archives: what was collected and what came of each capture.
 * Much of what it shows was written by other sites: all of it is escaped.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owark > Archives.
 */
class Owark_Tools {

	const PAGE  = 'owark-captures';
	const AGAIN = 'owark_again';
	const CERT  = 'owark_certificate';
	const LINE  = 'owark_line';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'set_screen_option_owark_per_page', array( __CLASS__, 'keep_per_page' ), 10, 3 );
		add_action( 'admin_post_' . self::AGAIN, array( __CLASS__, 'again' ) );
		add_action( 'admin_post_' . self::CERT, array( __CLASS__, 'judge' ) );
		add_action( 'admin_post_' . self::LINE, array( __CLASS__, 'act_on_line' ) );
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
		$back = $back ? $back : Owark_Menu::address( self::PAGE );
		wp_safe_redirect( add_query_arg( 'asked', $asked ? 1 : 0, remove_query_arg( 'purged', $back ) ) );
		exit;
	}

	/**
	 * Address which validates a doubtful copy.
	 *
	 * @param int    $capture_id Capture.
	 * @param string $what       'validate'.
	 * @return string
	 */
	public static function certificate_address( $capture_id, $what ) {
		return add_query_arg(
			array(
				'action'     => self::CERT,
				'capture_id' => (int) $capture_id,
				'what'       => $what,
				'_wpnonce'   => wp_create_nonce( self::CERT . (int) $capture_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * An administrator judges a doubtful copy.
	 */
	public static function judge() {
		$capture_id = (int) filter_input( INPUT_GET, 'capture_id', FILTER_VALIDATE_INT );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::CERT . $capture_id );
		$what = (string) filter_input( INPUT_GET, 'what' );
		if ( 'validate' === $what ) {
			Owark_Captures::validate( $capture_id );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Owark_Menu::address( self::PAGE ) );
		exit;
	}

	/**
	 * Address of an action on one line.
	 *
	 * @param string $what    See apply().
	 * @param int    $link_id Link.
	 * @param int    $post_id Article of the line.
	 * @return string
	 */
	public static function line_address( $what, $link_id, $post_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::LINE,
					'what'   => $what,
					'line'   => (int) $link_id . ':' . (int) $post_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::LINE
		);
	}

	/**
	 * The action of one line.
	 */
	public static function act_on_line() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::LINE );
		$done = self::apply( (string) filter_input( INPUT_GET, 'what' ), array( (string) filter_input( INPUT_GET, 'line' ) ) );
		$back = wp_get_referer();
		$back = $back ? $back : Owark_Menu::address( self::PAGE );
		wp_safe_redirect( add_query_arg( 'done', $done, remove_query_arg( array( 'asked', 'purged' ), $back ) ) );
		exit;
	}

	/**
	 * One action on the copies, or the links, of several lines.
	 *
	 * @param string $what  'unusable', 'unfaithful', 'usable', 'erase', 'stop' or 'resume'.
	 * @param array  $lines Each "link:article".
	 * @return int How many were changed.
	 */
	public static function apply( $what, array $lines ) {
		$quality = array(
			'usable'     => Owark_Captures::UNJUDGED,
			'unusable'   => Owark_Captures::UNUSABLE,
			'unfaithful' => Owark_Captures::UNFAITHFUL,
		);
		$done    = 0;
		foreach ( $lines as $line ) {
			if ( ! is_string( $line ) || ! preg_match( '/^(\d+):(\d+)$/', $line, $ids ) ) {
				continue;
			}
			$target = Owark_Queue::target( (int) $ids[1], (int) $ids[2] );
			if ( ! $target ) {
				continue;
			}
			if ( 'stop' === $what || 'resume' === $what ) {
				$done += (int) Owark_Queue::stop( $target->link_id, 'stop' === $what );
			} elseif ( 'erase' === $what ) {
				$done += (int) Owark_Captures::erase( $target->capture_id );
			} elseif ( isset( $quality[ $what ] ) && Owark_Captures::judge( $target->capture_id, $quality[ $what ] ) ) {
				// Shown again: also when all the copies of the link were withheld.
				if ( 'usable' === $what && Owark_Checks::get( $target->link_id )->no_copy ) {
					Owark_Checks::withhold( $target->link_id, false );
				}
				++$done;
			}
		}
		return $done;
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
		$back = remove_query_arg( array( '_wpnonce', '_wp_http_referer', 'action', 'action2', 'line', 'filter_action', 'bulk_action', 'asked', 'purged', 'done' ) );
		if ( 'again' === $action && current_user_can( 'manage_options' ) ) {
			check_admin_referer( 'bulk-owark-lines' );
			$lines = filter_input( INPUT_GET, 'line', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
			$back  = add_query_arg( 'asked', self::again_all( (array) $lines ), $back );
		} elseif ( $action && current_user_can( 'manage_options' ) ) {
			check_admin_referer( 'bulk-owark-lines' );
			$lines = filter_input( INPUT_GET, 'line', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
			$back  = add_query_arg( 'done', self::apply( (string) $action, (array) $lines ), $back );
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
		$asked = (int) filter_input( INPUT_GET, 'asked', FILTER_VALIDATE_INT );
		$done  = (int) filter_input( INPUT_GET, 'done', FILTER_VALIDATE_INT );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark: archives', 'owark' ); ?></h1>
			<?php if ( $asked > 0 ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: pages asked. */
					echo esc_html( sprintf( _n( '%d page will be captured again at the next run.', '%d pages will be captured again, at the next runs.', $asked, 'owark' ), $asked ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( $done > 0 ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: lines changed. */
					echo esc_html( sprintf( _n( '%d line changed.', '%d lines changed.', $done, 'owark' ), $done ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( get_option( Owark_Runner::PROBLEM ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( get_option( Owark_Runner::PROBLEM ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! Owark_Settings::get()['capture'] ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Capturing is off: see the settings.', 'owark' ); ?></p></div>
			<?php endif; ?>
			<style>
				.owark-lines .column-preview { width: 170px; }
				.owark-lines .column-link { width: 28%; }
				.owark-lines .column-article { width: 22%; }
				.owark-lines .column-http, .owark-lines .column-size { width: 6%; }
				.owark-lines .column-state { width: 11%; }
			</style>
			<?php $table->views(); ?>
			<form method="get" id="owark-archives">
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
		// Erasing cannot be undone: it is asked again.
		wp_print_inline_script_tag(
			'( function ( question ) {
				const form = document.getElementById( "owark-archives" );
				form.addEventListener( "click", function ( event ) {
					if ( event.target.closest( "a.owark-erase" ) && ! window.confirm( question ) ) {
						event.preventDefault();
					}
				} );
				form.addEventListener( "submit", function ( event ) {
					const button = event.submitter ? event.submitter.id : "";
					const chosen = document.getElementById( "doaction2" === button ? "bulk-action-selector-bottom" : "bulk-action-selector-top" );
					if ( 0 === button.indexOf( "doaction" ) && chosen && "erase" === chosen.value && ! window.confirm( question ) ) {
						event.preventDefault();
					}
				} );
			} )( ' . wp_json_encode( __( 'Erase for good?', 'owark' ) ) . ' );'
		);
	}
}

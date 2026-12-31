<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The page of the tools: the gestures on the whole.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owark > Tools.
 */
class Owark_Maintenance {

	const PAGE   = 'owark-tools';
	const ACTION = 'owark_collect';
	const PURGE  = 'owark_purge';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'collect' ) );
		add_action( 'admin_post_' . self::PURGE, array( __CLASS__, 'purge' ) );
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
		wp_safe_redirect( Owark_Menu::address( self::PAGE ) );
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
		wp_safe_redirect( add_query_arg( 'purged', Owark_Captures::purge(), Owark_Menu::address( self::PAGE ) ) );
		exit;
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$run    = Owark_Collection::progress();
		$purged = (string) filter_input( INPUT_GET, 'purged' );
		$counts = Owark_Queue::counts();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark: tools', 'owark' ); ?></h1>
			<?php if ( ctype_digit( $purged ) ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %d: copies erased. */
					echo esc_html( sprintf( _n( '%d copy erased.', '%d copies erased.', (int) $purged, 'owark' ), (int) $purged ) );
					?>
				</p></div>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Links', 'owark' ); ?></h2>
			<p>
				<?php
				/* translators: %d: number of addresses. */
				echo esc_html( sprintf( _n( '%d address collected.', '%d addresses collected.', $counts['links'], 'owark' ), $counts['links'] ) );
				?>
			</p>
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
			<h2><?php esc_html_e( 'Captures', 'owark' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
				onsubmit="return confirm( <?php echo esc_attr( wp_json_encode( __( 'Erase ALL the copies and the history of the captures? This cannot be undone. The links stay, and will be captured again.', 'owark' ) ) ); ?> )">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::PURGE ); ?>">
				<?php wp_nonce_field( self::PURGE ); ?>
				<button type="submit" class="button" style="background:#b32d2e;border-color:#b32d2e;color:#fff"><?php esc_html_e( 'Erase all the captures', 'owark' ); ?></button>
			</form>
		</div>
		<?php
	}
}

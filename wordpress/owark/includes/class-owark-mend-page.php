<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * What to do with one link: shown with every place holding it before anything
 * changes. All of it is escaped.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owark > Link checker, one link.
 */
class Owark_Mend_Page {

	const MEND = 'owark_mend';
	const PAGE = 'owark-mend';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_post_' . self::MEND, array( __CLASS__, 'mend' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add' ) );
	}

	/**
	 * A page of its own, out of the menu, for those who write the articles.
	 */
	public static function add() {
		add_submenu_page(
			'',
			__( 'owark: mend a link', 'owark' ),
			'',
			'edit_posts',
			self::PAGE,
			static function () {
				self::render( (int) filter_input( INPUT_GET, 'mend', FILTER_VALIDATE_INT ), (int) filter_input( INPUT_GET, 'article', FILTER_VALIDATE_INT ) );
			}
		);
	}

	/**
	 * Address of the page of a link.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id The one article to change, 0 for any of them.
	 * @return string
	 */
	public static function address( $link_id, $post_id = 0 ) {
		$address = add_query_arg( 'mend', (int) $link_id, Owark_Menu::address( self::PAGE ) );
		return $post_id ? add_query_arg( 'article', (int) $post_id, $address ) : $address;
	}

	/**
	 * Whether who is there may mend a link: an administrator, or one who writes
	 * the article, for that article alone.
	 *
	 * @param int $link_id Link.
	 * @param int $post_id Article, 0 for any.
	 * @return bool
	 */
	public static function may( $link_id, $post_id ) {
		return current_user_can( 'manage_options' )
			|| ( $post_id && current_user_can( 'edit_post', $post_id ) && in_array( $post_id, Owark_Mender::holders( $link_id )['posts'], true ) );
	}

	/**
	 * The form.
	 */
	public static function mend() {
		$link_id = (int) filter_input( INPUT_POST, 'link_id', FILTER_VALIDATE_INT );
		$only    = (int) filter_input( INPUT_POST, 'article', FILTER_VALIDATE_INT );
		if ( ! self::may( $link_id, $only ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::MEND . $link_id );
		$link = Owark_Checks::get( $link_id );
		if ( ! $link ) {
			wp_die( esc_html__( 'This link is not known any more.', 'owark' ), 404 );
		}
		$new_url = null;
		if ( 'remove' !== filter_input( INPUT_POST, 'what' ) ) {
			$new_url = Owark_Mender::address( (string) filter_input( INPUT_POST, 'new_url' ) );
			if ( null === $new_url || $new_url === $link->url ) {
				wp_safe_redirect( add_query_arg( 'bad', 1, self::address( $link_id, $only ) ) );
				exit;
			}
		}
		$chosen = filter_input( INPUT_POST, 'post', FILTER_VALIDATE_INT, FILTER_REQUIRE_ARRAY );
		$chosen = array_map( 'intval', (array) $chosen );
		if ( $only ) {
			$chosen = array_intersect( $chosen, array( $only ) );
		}
		$posts  = array_values(
			array_filter(
				array_intersect( Owark_Mender::holders( $link_id )['posts'], $chosen ),
				static fn( $post_id ) => current_user_can( 'edit_post', $post_id )
			)
		);
		$report = Owark_Mender::apply( $link->url, $new_url, $posts );
		// Back to the article one came from.
		if ( $only && get_permalink( $only ) ) {
			wp_safe_redirect( get_permalink( $only ) );
			exit;
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'mended'   => count( array_filter( $report, static fn( $result ) => is_int( $result ) && $result > 0 ) ),
					'unmended' => count( array_filter( $report, static fn( $result ) => ! is_int( $result ) || ! $result ) ),
				),
				Owark_Menu::address( Owark_Checks_Page::PAGE )
			)
		);
		exit;
	}

	/**
	 * The page of one link.
	 *
	 * @param int $link_id Link.
	 * @param int $only    The one article to change, 0 for any of them.
	 */
	public static function render( $link_id, $only = 0 ) {
		if ( ! self::may( $link_id, $only ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		$link = Owark_Checks::get( $link_id );
		echo '<div class="wrap"><h1>' . esc_html__( 'owark: mend a link', 'owark' ) . '</h1>';
		if ( ! $link ) {
			echo '<p>' . esc_html__( 'This link is not known any more.', 'owark' ) . '</p></div>';
			return;
		}
		$holders = Owark_Mender::holders( $link_id );
		if ( $only ) {
			$holders = array(
				'posts'    => array( $only ),
				'comments' => array(),
			);
		}
		?>
		<?php if ( filter_input( INPUT_GET, 'bad' ) ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'Give another address, starting with http or https.', 'owark' ); ?></p></div>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( $link->url ); ?>" target="_blank" rel="noopener noreferrer" style="word-break:break-all"><strong><?php echo esc_html( $link->url ); ?></strong></a><br>
			<?php echo esc_html( Owark_Checks_Page::labels()[ $link->check_state ] ?? $link->check_state ); ?>
			<?php echo esc_html( $link->check_error ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::MEND ); ?>">
			<input type="hidden" name="link_id" value="<?php echo (int) $link->id; ?>">
			<input type="hidden" name="article" value="<?php echo (int) $only; ?>">
			<?php wp_nonce_field( self::MEND . (int) $link->id ); ?>
			<p><label><input type="radio" name="what" value="replace" checked> <?php esc_html_e( 'Replace the address by', 'owark' ); ?></label>
				<input type="url" name="new_url" class="large-text code" value="<?php echo esc_attr( $link->check_url ); ?>"></p>
			<p><label><input type="radio" name="what" value="remove"> <?php esc_html_e( 'Remove the link, keeping its text', 'owark' ); ?></label></p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Article', 'owark' ); ?></th><th><?php esc_html_e( 'Links', 'owark' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $holders['posts'] as $post_id ) : ?>
					<?php $post = get_post( $post_id ); ?>
					<?php if ( $post ) : ?>
						<tr>
							<td><label>
								<input type="checkbox" name="post[]" value="<?php echo (int) $post_id; ?>" <?php checked( current_user_can( 'edit_post', $post_id ) ); ?> <?php disabled( ! current_user_can( 'edit_post', $post_id ) ); ?>>
								<?php echo esc_html( get_the_title( $post ) ); ?>
							</label> <a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'owark' ); ?></a></td>
							<td>
								<?php foreach ( Owark_Mender::occurrences( $post->post_content, $link->url ) as $found ) : ?>
									<div style="word-break:break-all">« <?php echo esc_html( $found['text'] ); ?> » <code><?php echo esc_html( $found['href'] ); ?></code></div>
								<?php endforeach; ?>
							</td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $holders['comments'] ) : ?>
				<p><?php esc_html_e( 'Comments holding this link are not changed:', 'owark' ); ?>
					<?php foreach ( $holders['comments'] as $comment_id ) : ?>
						<a href="<?php echo esc_url( (string) get_edit_comment_link( $comment_id ) ); ?>">#<?php echo (int) $comment_id; ?></a>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
			<?php submit_button( __( 'Change the articles checked', 'owark' ) ); ?>
		</form>
		<p><a href="<?php echo esc_url( $only ? (string) get_permalink( $only ) : Owark_Menu::address( Owark_Checks_Page::PAGE ) ); ?>"><?php esc_html_e( 'Back', 'owark' ); ?></a></p>
		</div>
		<?php
	}
}

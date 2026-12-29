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

	const PAGE     = 'owark-captures';
	const ACTION   = 'owark_collect';
	const PURGE    = 'owark_purge';
	const AGAIN    = 'owark_again';
	const PER_PAGE = 50;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'collect' ) );
		add_action( 'admin_post_' . self::PURGE, array( __CLASS__, 'purge' ) );
		add_action( 'admin_post_' . self::AGAIN, array( __CLASS__, 'again' ) );
	}

	/**
	 * The entry of the menu.
	 */
	public static function add_page() {
		add_management_page( __( 'owark captures', 'owark' ), 'owark', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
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
			(int) filter_input( INPUT_POST, 'link_id', FILTER_VALIDATE_INT ),
			(int) filter_input( INPUT_POST, 'post_id', FILTER_VALIDATE_INT )
		);
		// Back to the same filter and page of the list.
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'tools.php?page=' . self::PAGE );
		wp_safe_redirect( add_query_arg( 'asked', $asked ? 1 : 0, remove_query_arg( 'purged', $back ) ) );
		exit;
	}

	/**
	 * Names of the states.
	 *
	 * @return array State => label.
	 */
	private static function labels() {
		return array(
			'pending'  => __( 'Waiting', 'owark' ),
			'archived' => __( 'Copied', 'owark' ),
			'refused'  => __( 'Refused', 'owark' ),
			'failed'   => __( 'Failed', 'owark' ),
		);
	}

	/**
	 * What came of the last attempt.
	 *
	 * @param object $row Line of the listing.
	 * @return string HTML.
	 */
	private static function result( $row ) {
		if ( ! $row->capture_id ) {
			return esc_html__( 'Not tried yet', 'owark' );
		}
		$lines = array( esc_html( mysql2date( 'Y-m-d H:i', $row->captured ) ) . ( $row->http_status ? ' · HTTP ' . (int) $row->http_status : '' ) );
		// A redirection may mean the page is gone.
		if ( '' !== (string) $row->final_url && untrailingslashit( $row->final_url ) !== untrailingslashit( $row->url ) ) {
			$lines[] = '<strong>' . esc_html__( 'Arrived at:', 'owark' ) . '</strong> <a href="' . esc_url( $row->final_url ) . '" target="_blank" rel="noopener noreferrer" style="word-break:break-all">' . esc_html( $row->final_url ) . '</a>';
		}
		if ( $row->file ) {
			$lines[] = '<a href="' . esc_url( Owark_Viewer::address( $row->capture_id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the copy', 'owark' ) . '</a>';
		} else {
			$previous = Owark_Captures::copy_of( $row->link_id );
			if ( $previous ) {
				$lines[] = '<a href="' . esc_url( Owark_Viewer::address( $previous ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See an earlier copy of this link', 'owark' ) . '</a>';
			}
		}
		$meta    = json_decode( (string) $row->meta, true );
		$refusal = is_array( $meta['refusal'] ?? null ) ? $meta['refusal'] : array();
		if ( $refusal ) {
			$lines[] = esc_html( $row->code . ': ' . ( $refusal['reason'] ?? '' ) );
			// All the service told, for who wants to understand.
			$lines[] = '<details><summary>' . esc_html__( 'Details', 'owark' ) . '</summary><pre style="white-space:pre-wrap">'
				. esc_html( wp_json_encode( $refusal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
		} elseif ( '' !== (string) $row->error ) {
			$lines[] = esc_html( $row->error );
		}
		if ( 'pending' === $row->state && Owark_Queue::ASKED === $row->next_try ) {
			$lines[] = '<em>' . esc_html__( 'Asked again: at the next run', 'owark' ) . '</em>';
		} elseif ( 'pending' === $row->state && $row->next_try ) {
			/* translators: %s: date and time, UTC. */
			$lines[] = esc_html( sprintf( __( 'Again after %s (UTC)', 'owark' ), mysql2date( 'Y-m-d H:i', $row->next_try ) ) );
		}
		return implode( '<br>', $lines );
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$labels = self::labels();
		$states = Owark_Queue::states();
		$state  = (string) filter_input( INPUT_GET, 'state' );
		$state  = isset( $labels[ $state ] ) ? $state : '';
		$paged  = max( 1, (int) filter_input( INPUT_GET, 'paged', FILTER_VALIDATE_INT ) );
		$total  = $state ? ( $states[ $state ] ?? 0 ) : array_sum( $states );
		$rows   = Owark_Queue::listing( $state, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );
		$base   = admin_url( 'tools.php?page=' . self::PAGE );
		$run    = Owark_Collection::progress();
		$purged = (string) filter_input( INPUT_GET, 'purged' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark captures', 'owark' ); ?></h1>
			<?php if ( '1' === filter_input( INPUT_GET, 'asked' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'The page will be captured again at the next run.', 'owark' ); ?></p></div>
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
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" <?php echo '' === $state ? 'class="current"' : ''; ?>><?php esc_html_e( 'All', 'owark' ); ?> <span class="count">(<?php echo (int) array_sum( $states ); ?>)</span></a></li>
				<?php foreach ( $labels as $key => $label ) : ?>
					<li>| <a href="<?php echo esc_url( add_query_arg( 'state', $key, $base ) ); ?>" <?php echo $key === $state ? 'class="current"' : ''; ?>><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) ( $states[ $key ] ?? 0 ); ?>)</span></a></li>
				<?php endforeach; ?>
			</ul>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Link', 'owark' ); ?></th>
						<th><?php esc_html_e( 'Article', 'owark' ); ?></th>
						<th><?php esc_html_e( 'State', 'owark' ); ?></th>
						<th><?php esc_html_e( 'Last capture', 'owark' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'Nothing here.', 'owark' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td style="word-break:break-all"><a href="<?php echo esc_url( $row->url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row->url ); ?></a></td>
							<td>
								<?php
								$title = get_the_title( $row->post_id );
								$edit  = get_edit_post_link( $row->post_id );
								if ( $edit ) {
									echo '<a href="' . esc_url( $edit ) . '">' . esc_html( '' === $title ? '#' . $row->post_id : $title ) . '</a><br>' . esc_html( get_the_date( 'Y-m-d', $row->post_id ) );
								} else {
									esc_html_e( 'Deleted article', 'owark' );
								}
								?>
							</td>
							<td>
								<?php echo esc_html( $labels[ $row->state ] ?? $row->state ); ?>
								<?php if ( Owark_Queue::ORIGIN_BACKFILL === $row->origin ) : ?>
									<br><small><?php esc_html_e( 'collected afterwards', 'owark' ); ?></small>
								<?php endif; ?>
							</td>
							<td>
								<?php echo wp_kses_post( self::result( $row ) ); ?>
								<?php if ( $row->capture_id && Owark_Queue::ASKED !== $row->next_try ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:4px">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::AGAIN ); ?>">
										<input type="hidden" name="link_id" value="<?php echo (int) $row->link_id; ?>">
										<input type="hidden" name="post_id" value="<?php echo (int) $row->post_id; ?>">
										<?php wp_nonce_field( self::AGAIN ); ?>
										<button type="submit" class="button button-small"><?php esc_html_e( 'Capture again', 'owark' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => max( 1, (int) ceil( $total / self::PER_PAGE ) ),
					)
				)
			);
			?>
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

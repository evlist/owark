<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The page of the queue: what is being captured, what comes next and what waits.
 * The addresses were written by others: all of it is escaped.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tools > owark queue.
 */
class Owark_Queue_Page {

	const PAGE   = 'owark-queue';
	const FIRST  = 'owark_first';
	const REMOVE = 'owark_remove';
	const SHOWN  = 100;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_' . self::FIRST, array( __CLASS__, 'act' ) );
		add_action( 'admin_post_' . self::REMOVE, array( __CLASS__, 'act' ) );
	}

	/**
	 * The entry of the menu.
	 */
	public static function add_page() {
		add_management_page( __( 'owark queue', 'owark' ), __( 'owark queue', 'owark' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * The two actions of a line.
	 */
	public static function act() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		$action = self::FIRST === filter_input( INPUT_GET, 'action' ) ? self::FIRST : self::REMOVE;
		check_admin_referer( $action );
		$link_id = (int) filter_input( INPUT_GET, 'link_id', FILTER_VALIDATE_INT );
		$post_id = (int) filter_input( INPUT_GET, 'post_id', FILTER_VALIDATE_INT );
		$done    = self::FIRST === $action ? Owark_Queue::do_first( $link_id, $post_id ) : Owark_Queue::remove( $link_id, $post_id );
		wp_safe_redirect( add_query_arg( 'done', $done ? $action : 'nothing', admin_url( 'tools.php?page=' . self::PAGE ) ) );
		exit;
	}

	/**
	 * The captures to make now, in order: one for an article, one for all the
	 * links collected afterwards.
	 *
	 * @return object[] Rows of Owark_Queue::due() with 'articles'.
	 */
	public static function next() {
		$lines = array();
		foreach ( Owark_Queue::due( PHP_INT_MAX ) as $target ) {
			$key = $target->link_id . ':' . ( Owark_Queue::ORIGIN_EVENT === $target->origin ? $target->post_id : 0 );
			if ( isset( $lines[ $key ] ) ) {
				++$lines[ $key ]->articles;
				continue;
			}
			$target->articles = 1;
			$lines[ $key ]    = $target;
		}
		return array_values( $lines );
	}

	/**
	 * The page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$next  = self::next();
		$later = Owark_Queue::later();
		$done  = (string) filter_input( INPUT_GET, 'done' );
		$told  = array(
			self::FIRST  => __( 'It will be taken first.', 'owark' ),
			self::REMOVE => __( 'Removed from the queue.', 'owark' ),
			'nothing'    => __( 'That line does not wait any more.', 'owark' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark queue', 'owark' ); ?></h1>
			<?php if ( isset( $told[ $done ] ) ) : ?>
				<div class="notice notice-success inline"><p><?php echo esc_html( $told[ $done ] ); ?></p></div>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ); ?>" class="button"><?php esc_html_e( 'Refresh', 'owark' ); ?></a></p>
			<h2><?php esc_html_e( 'Now', 'owark' ); ?></h2>
			<?php self::now( count( $next ) ); ?>
			<h2>
				<?php
				/* translators: %d: captures to make. */
				echo esc_html( sprintf( __( 'Next (%d)', 'owark' ), count( $next ) ) );
				?>
			</h2>
			<?php self::table( array_slice( $next, 0, self::SHOWN ), false ); ?>
			<?php if ( count( $next ) > self::SHOWN ) : ?>
				<p>
					<?php
					/* translators: %d: lines not shown. */
					echo esc_html( sprintf( __( 'And %d more.', 'owark' ), count( $next ) - self::SHOWN ) );
					?>
				</p>
			<?php endif; ?>
			<h2>
				<?php
				/* translators: %d: captures waiting for their time. */
				echo esc_html( sprintf( __( 'To be tried again (%d)', 'owark' ), count( $later ) ) );
				?>
			</h2>
			<?php self::table( array_slice( $later, 0, self::SHOWN ), true ); ?>
		</div>
		<?php
	}

	/**
	 * What happens at this moment.
	 *
	 * @param int $left Captures to make.
	 */
	private static function now( $left ) {
		$current = Owark_Runner::current();
		$health  = Owark_Service::health();
		$lines   = array();
		if ( $current ) {
			$lines[ __( 'Being captured', 'owark' ) ] = sprintf(
				/* translators: 1: address, 2: duration. */
				__( '%1$s (for %2$s)', 'owark' ),
				$current['url'],
				human_time_diff( $current['started'] )
			);
		} else {
			$lines[ __( 'Being captured', 'owark' ) ] = __( 'Nothing.', 'owark' );
		}
		if ( is_wp_error( $health ) ) {
			$state = $health->get_error_message();
		} elseif ( 'ok' === ( $health['status'] ?? '' ) ) {
			$state = __( 'It takes captures.', 'owark' );
		} else {
			/* translators: %s: why. */
			$state = sprintf( __( 'Frozen: %s', 'owark' ), $health['reason'] ?? '?' );
		}
		$lines[ __( 'Service', 'owark' ) ] = $state;
		$last                              = (int) get_option( Owark_Runner::LAST_RUN );
		if ( $last ) {
			$lines[ __( 'Last run ended', 'owark' ) ] = wp_date( 'Y-m-d H:i', $last );
		}
		$scheduled                          = wp_next_scheduled( Owark_Runner::EVENT );
		$lines[ __( 'Next run', 'owark' ) ] = $scheduled ? wp_date( 'Y-m-d H:i', $scheduled ) : __( 'None: capturing is off.', 'owark' );
		if ( get_option( Owark_Runner::PROBLEM ) ) {
			$lines[ __( 'Last problem', 'owark' ) ] = wp_date( 'Y-m-d H:i', (int) get_option( Owark_Runner::PROBLEM_AT ) ) . ' — ' . get_option( Owark_Runner::PROBLEM );
		}
		$pace = Owark_Captures::pace();
		if ( $pace && $left ) {
			/* translators: 1: duration, 2: seconds. */
			$lines[ __( 'Time left', 'owark' ) ] = sprintf( __( 'About %1$s, at %2$d s for each capture.', 'owark' ), human_time_diff( 0, $pace * $left ), $pace );
		}
		echo '<table class="widefat striped" style="max-width:70em">';
		foreach ( $lines as $name => $value ) {
			echo '<tr><th scope="row" style="width:12em">' . esc_html( $name ) . '</th><td style="word-break:break-all">' . esc_html( $value ) . '</td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Lines of the queue.
	 *
	 * @param object[] $lines Lines.
	 * @param bool     $later Whether they wait for their time.
	 */
	private static function table( array $lines, $later ) {
		if ( ! $lines ) {
			echo '<p>' . esc_html__( 'Nothing here.', 'owark' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Link', 'owark' ); ?></th>
				<th><?php esc_html_e( 'Why it waits', 'owark' ); ?></th>
				<th><?php esc_html_e( 'Attempts', 'owark' ); ?></th>
				<?php if ( $later ) : ?>
					<th><?php esc_html_e( 'Not before', 'owark' ); ?></th>
				<?php endif; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $lines as $line ) : ?>
				<tr>
					<td class="has-row-actions" style="word-break:break-all">
						<a href="<?php echo esc_url( $line->url ); ?>" target="_blank" rel="noopener noreferrer"><strong><?php echo esc_html( $line->url ); ?></strong></a>
						<div class="row-actions">
							<?php self::action( self::FIRST, __( 'Do first', 'owark' ), $line ); ?> |
							<?php self::action( self::REMOVE, __( 'Remove from the queue', 'owark' ), $line ); ?>
						</div>
					</td>
					<td><?php echo esc_html( self::why( $line ) ); ?></td>
					<td><?php echo (int) $line->attempts; ?></td>
					<?php if ( $later ) : ?>
						<td><?php echo esc_html( get_date_from_gmt( $line->next_try, 'Y-m-d H:i' ) ); ?></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Why a line waits.
	 *
	 * @param object $line Line.
	 * @return string
	 */
	private static function why( $line ) {
		if ( ! empty( $line->code ) ) {
			return $line->code;
		}
		if ( ! empty( $line->error ) ) {
			return $line->error;
		}
		if ( Owark_Queue::ASKED === $line->next_try ) {
			return __( 'Asked', 'owark' );
		}
		return Owark_Queue::ORIGIN_EVENT === $line->origin ? __( 'Published', 'owark' ) : __( 'Collected', 'owark' );
	}

	/**
	 * One action, as a link.
	 *
	 * @param string $action Which.
	 * @param string $label  Its name.
	 * @param object $line   Line.
	 */
	private static function action( $action, $label, $line ) {
		$address = add_query_arg(
			array(
				'action'  => $action,
				'link_id' => (int) $line->link_id,
				'post_id' => (int) $line->post_id,
			),
			admin_url( 'admin-post.php' )
		);
		echo '<a href="' . esc_url( wp_nonce_url( $address, $action ) ) . '">' . esc_html( $label ) . '</a>';
	}
}

<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The table of the link checker. Loaded only where WP_List_Table is.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * One line for each link.
 */
class Owark_Checks_Table extends WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * The state shown: null for all, 'never' written for the empty one.
	 *
	 * @var string|null
	 */
	private $state = null;

	/**
	 * Reads what is asked.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'owark-link',
				'plural'   => 'owark-links',
				'ajax'     => false,
			)
		);
		$asked       = filter_input( INPUT_GET, 'state' );
		$this->state = null === $asked || '' === $asked ? null : ( 'never' === $asked ? '' : (string) $asked );
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox">',
			'link'    => __( 'Link', 'owark' ),
			'article' => __( 'Articles', 'owark' ),
			'state'   => __( 'State', 'owark' ),
			'since'   => __( 'Since', 'owark' ),
			'checked' => __( 'Checked', 'owark' ),
			'next'    => __( 'Next check', 'owark' ),
		);
	}

	/**
	 * Grouped actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'check' => __( 'Check now', 'owark' ) );
	}

	/**
	 * Reads the lines of the page asked.
	 */
	public function prepare_items() {
		$lines = Owark_Checks::lines( $this->state, trim( (string) filter_input( INPUT_GET, 's' ) ), self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		$this->set_pagination_args(
			array(
				'total_items' => $lines['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'link' );
		$this->items           = $lines['rows'];
	}

	/**
	 * The states, as links.
	 *
	 * @return array
	 */
	protected function get_views() {
		$states                         = Owark_Checks::states();
		$base                           = Owark_Menu::address( Owark_Checks_Page::PAGE );
		$views                          = array(
			'all' => sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( $base ),
				null === $this->state ? ' class="current"' : '',
				esc_html__( 'All', 'owark' ),
				array_sum( $states )
			),
		);
		$views[ Owark_Checks::DECIDED ] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
			esc_url( add_query_arg( 'state', Owark_Checks::DECIDED, $base ) ),
			Owark_Checks::DECIDED === $this->state ? ' class="current"' : '',
			esc_html__( 'Decided', 'owark' ),
			Owark_Checks::decided()
		);
		foreach ( Owark_Checks_Page::labels() as $state => $label ) {
			$key           = '' === $state ? 'never' : $state;
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( add_query_arg( 'state', $key, $base ) ),
				$state === $this->state ? ' class="current"' : '',
				esc_html( $label ),
				$states[ $state ] ?? 0
			);
		}
		return $views;
	}

	/**
	 * Said when there is no line.
	 */
	public function no_items() {
		esc_html_e( 'Nothing here.', 'owark' );
	}

	/**
	 * The box of a line.
	 *
	 * @param object $item Link.
	 */
	protected function column_cb( $item ) {
		echo '<input type="checkbox" name="link[]" value="' . (int) $item->id . '">';
	}

	/**
	 * The address, the new one, the action.
	 *
	 * @param object $item Link.
	 */
	protected function column_link( $item ) {
		echo '<strong><a href="' . esc_url( $item->url ) . '" target="_blank" rel="noopener noreferrer" style="word-break:break-all">' . esc_html( $item->url ) . '</a></strong>';
		if ( $item->check_url ) {
			echo '<br>' . esc_html__( 'Moved to:', 'owark' ) . ' <a href="' . esc_url( $item->check_url ) . '" target="_blank" rel="noopener noreferrer" style="word-break:break-all">' . esc_html( $item->check_url ) . '</a>';
		}
		$check     = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => Owark_Checks_Page::CHECK,
					'link_id' => (int) $item->id,
				),
				admin_url( 'admin-post.php' )
			),
			Owark_Checks_Page::CHECK
		);
		$actions   = array(
			'mend'  => '<a href="' . esc_url( Owark_Mend_Page::address( $item->id ) ) . '">' . esc_html__( 'Replace or remove', 'owark' ) . '</a>',
			'check' => '<a href="' . esc_url( $check ) . '">' . esc_html__( 'Check now', 'owark' ) . '</a>',
		);
		$decisions = array(
			'ok'     => __( 'Mark as OK', 'owark' ),
			'broken' => __( 'Mark as broken', 'owark' ),
			'auto'   => __( 'Let the checker decide', 'owark' ),
		);
		unset( $decisions[ $item->decision ? $item->decision : 'auto' ] );
		foreach ( $decisions as $what => $label ) {
			$actions[ $what ] = '<a href="' . esc_url( Owark_Display::action( $item->id, $what ) ) . '">' . esc_html( $label ) . '</a>';
		}
		if ( $item->no_copy ) {
			$actions['restore'] = '<a href="' . esc_url( Owark_Display::action( $item->id, 'restore' ) ) . '">' . esc_html__( 'Show the copy again', 'owark' ) . '</a>';
		}
		echo wp_kses_post( $this->row_actions( $actions, true ) );
	}

	/**
	 * The articles citing it.
	 *
	 * @param object $item Link.
	 */
	protected function column_article( $item ) {
		$posts = Owark_Checks::articles( $item->id );
		foreach ( array_slice( $posts, 0, 3 ) as $post_id ) {
			$edit  = get_edit_post_link( $post_id );
			$title = get_the_title( $post_id );
			echo $edit
				? '<a href="' . esc_url( $edit ) . '">' . esc_html( '' === $title ? '#' . $post_id : $title ) . '</a><br>'
				: esc_html__( 'Deleted article', 'owark' ) . '<br>';
		}
		if ( count( $posts ) > 3 ) {
			/* translators: %d: number of articles. */
			echo '<small>' . esc_html( sprintf( _n( 'and %d other', 'and %d others', count( $posts ) - 3, 'owark' ), count( $posts ) - 3 ) ) . '</small>';
		}
	}

	/**
	 * State, and why.
	 *
	 * @param object $item Link.
	 */
	protected function column_state( $item ) {
		if ( $item->decision ) {
			echo '<strong>' . esc_html( 'ok' === $item->decision ? __( 'Decided: OK', 'owark' ) : __( 'Decided: broken', 'owark' ) ) . '</strong><br>';
			// The decision stays; a checker which disagrees is told.
			$disagrees = 'ok' === $item->decision ? Owark_Checks::BROKEN === $item->check_state || Owark_Checks::FAILING === $item->check_state : Owark_Checks::ANSWERS === $item->check_state || Owark_Checks::RETURNED === $item->check_state;
			if ( $disagrees ) {
				echo esc_html__( 'The checker disagrees:', 'owark' ) . ' ';
			}
		}
		echo esc_html( Owark_Checks_Page::labels()[ $item->check_state ] ?? $item->check_state );
		if ( $item->check_error ) {
			echo '<br>' . esc_html( $item->check_error );
		}
		if ( $item->check_fails > 1 ) {
			/* translators: %d: number of failures. */
			echo '<br><small>' . esc_html( sprintf( __( '%d failures in a row', 'owark' ), $item->check_fails ) ) . '</small>';
		}
	}

	/**
	 * The dates.
	 *
	 * @param object $item   Link.
	 * @param string $column Name.
	 */
	protected function column_default( $item, $column ) {
		$dates = array(
			'since'   => $item->check_since,
			'checked' => $item->checked,
			'next'    => $item->check_next,
		);
		if ( 'next' === $column && Owark_Queue::ASKED === $item->check_next ) {
			esc_html_e( 'At the next run', 'owark' );
		} elseif ( ! empty( $dates[ $column ] ) ) {
			echo esc_html( get_date_from_gmt( $dates[ $column ], 'Y-m-d H:i' ) );
		}
	}
}

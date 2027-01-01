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

	const PER_PAGE = 'owark_links_per_page';
	const MOST     = 200;

	/**
	 * What is asked in the address of the page.
	 *
	 * @var array
	 */
	private $filters;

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
		$this->filters = array(
			'state'  => (string) filter_input( INPUT_GET, 'state' ),
			'site'   => (string) filter_input( INPUT_GET, 'site' ),
			'check'  => (string) filter_input( INPUT_GET, 'check' ),
			'search' => trim( (string) filter_input( INPUT_GET, 's' ) ),
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox">',
			'preview' => __( 'Preview', 'owark' ),
			'link'    => __( 'Link', 'owark' ),
			'site'    => __( 'Site', 'owark' ),
			'article' => __( 'Articles', 'owark' ),
			'state'   => __( 'State', 'owark' ),
			'http'    => __( 'HTTP', 'owark' ),
			'since'   => __( 'Since', 'owark' ),
			'checked' => __( 'Checked', 'owark' ),
			'next'    => __( 'Next check', 'owark' ),
		);
	}

	/**
	 * Which columns sort.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		$columns = array();
		foreach ( array_keys( Owark_Checks::ORDERS ) as $column ) {
			$columns[ $column ] = array( $column, in_array( $column, array( 'article', 'since', 'checked' ), true ) );
		}
		return $columns;
	}

	/**
	 * Grouped actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'check'  => __( 'Check now', 'owark' ),
			'ok'     => __( 'Mark as OK', 'owark' ),
			'broken' => __( 'Mark as broken', 'owark' ),
			'auto'   => __( 'Let the checker decide', 'owark' ),
		);
	}

	/**
	 * Reads the lines of the page asked.
	 */
	public function prepare_items() {
		$per_page = min( self::MOST, $this->get_items_per_page( self::PER_PAGE, 50 ) );
		$lines    = Owark_Checks::lines(
			$this->filters,
			(string) filter_input( INPUT_GET, 'orderby' ),
			'desc' === filter_input( INPUT_GET, 'order' ),
			$per_page,
			( $this->get_pagenum() - 1 ) * $per_page
		);
		$this->set_pagination_args(
			array(
				'total_items' => $lines['total'],
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'link' );
		$this->items           = $lines['rows'];
	}

	/**
	 * The states, as links, which keep the other filters.
	 *
	 * @return array
	 */
	protected function get_views() {
		$states = Owark_Checks::states( $this->filters );
		$base   = remove_query_arg( array( 'state', 'paged', 'asked', 'decided', 'mended', 'unmended' ) );
		$views  = array();
		$labels = array(
			''                    => array( __( 'All', 'owark' ), array_sum( $states ) ),
			Owark_Checks::DECIDED => array( __( 'Decided', 'owark' ), Owark_Checks::decided( $this->filters ) ),
		);
		foreach ( Owark_Checks_Page::labels() as $state => $label ) {
			$labels[ '' === $state ? 'never' : $state ] = array( $label, $states[ $state ] ?? 0 );
		}
		foreach ( $labels as $state => $view ) {
			$views[ '' === $state ? 'all' : $state ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( '' === $state ? $base : add_query_arg( 'state', $state, $base ) ),
				(string) $state === $this->filters['state'] ? ' class="current"' : '',
				esc_html( $view[0] ),
				$view[1]
			);
		}
		return $views;
	}

	/**
	 * The filters above the table.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$checks = array(
			'moved'     => __( 'Redirected', 'owark' ),
			'home'      => __( 'Sent to a home page', 'owark' ),
			'disagrees' => __( 'The checker disagrees with the decision', 'owark' ),
			'nocopy'    => __( 'Without copy', 'owark' ),
			'unusable'  => __( 'Copy declared unusable', 'owark' ),
		);
		foreach ( Owark_Checks::statuses() as $status ) {
			/* translators: %d: HTTP status. */
			$checks[ 'http:' . $status ] = sprintf( __( 'HTTP %d', 'owark' ), $status );
		}
		?>
		<div class="alignleft actions">
			<select name="site">
				<option value=""><?php esc_html_e( 'All sites', 'owark' ); ?></option>
				<?php foreach ( Owark_Listing::sites() as $site => $number ) : ?>
					<option value="<?php echo esc_attr( $site ); ?>" <?php selected( $this->filters['site'], (string) $site ); ?>><?php echo esc_html( $site . ' (' . $number . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="check">
				<option value=""><?php esc_html_e( 'Nothing to check in particular', 'owark' ); ?></option>
				<?php foreach ( $checks as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $this->filters['check'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'owark' ), '', 'filter_action', false ); ?>
		</div>
		<?php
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
	 * The image of the latest copy, which opens it.
	 *
	 * @param object $item Link.
	 */
	protected function column_preview( $item ) {
		$capture = Owark_Captures::get( Owark_Captures::copy_of( $item->id ) );
		if ( ! $capture ) {
			return;
		}
		$image = Owark_Storage::thumbnail_address( $capture->file );
		$shown = $image
			? '<img src="' . esc_url( $image ) . '" alt="" width="160" loading="lazy" style="display:block;max-width:100%;height:auto;border:1px solid #ccd0d4">'
			: '<strong>' . ( Owark_Storage::is_document( $capture->file ) ? 'PDF' : esc_html__( 'Copy', 'owark' ) ) . '</strong>';
		echo wp_kses_post( '<a href="' . esc_url( Owark_Viewer::address( $capture->id ) ) . '" target="_blank" rel="noopener">' . $shown . '</a>' );
		if ( $item->no_copy || Owark_Captures::UNUSABLE === (int) $capture->quality ) {
			echo '<em>' . esc_html__( 'Copy declared unusable', 'owark' ) . '</em>';
		}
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
	 * The other columns.
	 *
	 * @param object $item   Link.
	 * @param string $column Name.
	 */
	protected function column_default( $item, $column ) {
		if ( 'site' === $column ) {
			echo esc_html( $item->site );
			return;
		}
		if ( 'http' === $column ) {
			echo $item->check_status ? (int) $item->check_status : '';
			return;
		}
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

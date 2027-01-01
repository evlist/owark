<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The table under Tools. Much of what it shows was written by other sites: all
 * of it is escaped.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The copies, as WordPress shows the posts.
 */
class Owark_List_Table extends WP_List_Table {

	const PER_PAGE = 'owark_per_page';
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
				'singular' => 'owark-line',
				'plural'   => 'owark-lines',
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
	 * Names of the states.
	 *
	 * @return array State => label.
	 */
	private static function labels() {
		return array(
			'pending'  => __( 'Waiting', 'owark' ),
			'archived' => __( 'Copied', 'owark' ),
			'refused'  => __( 'Refused', 'owark' ),
			'broken'   => __( 'Broken', 'owark' ),
			'failed'   => __( 'Failed', 'owark' ),
			'removed'  => __( 'Removed', 'owark' ),
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox">',
			'preview'  => __( 'Preview', 'owark' ),
			'link'     => __( 'Link', 'owark' ),
			'site'     => __( 'Site', 'owark' ),
			'article'  => __( 'Articles', 'owark' ),
			'state'    => __( 'State', 'owark' ),
			'captured' => __( 'Captured', 'owark' ),
			'http'     => __( 'HTTP', 'owark' ),
			'size'     => __( 'Size', 'owark' ),
		);
	}

	/**
	 * Which columns sort.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		$columns = array();
		foreach ( array_keys( Owark_Listing::ORDERS ) as $column ) {
			$columns[ $column ] = array( $column, in_array( $column, array( 'article', 'captured', 'size' ), true ) );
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
			'again'    => __( 'Capture again', 'owark' ),
			'unusable' => __( 'Declare the copy unusable', 'owark' ),
			'usable'   => __( 'Show the copy again', 'owark' ),
			'erase'    => __( 'Erase the copy', 'owark' ),
			'stop'     => __( 'Stop archiving', 'owark' ),
			'resume'   => __( 'Archive again', 'owark' ),
		);
	}

	/**
	 * Reads the lines of the page asked.
	 */
	public function prepare_items() {
		$per_page = min( self::MOST, $this->get_items_per_page( self::PER_PAGE, 50 ) );
		$total    = Owark_Listing::states( $this->filters );
		$total    = '' === $this->filters['state'] ? array_sum( $total ) : ( $total[ $this->filters['state'] ] ?? 0 );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'link' );
		$this->items           = Owark_Listing::rows(
			$this->filters,
			(string) filter_input( INPUT_GET, 'orderby' ),
			'desc' === filter_input( INPUT_GET, 'order' ),
			$per_page,
			( $this->get_pagenum() - 1 ) * $per_page
		);
	}

	/**
	 * The states, as links.
	 *
	 * @return array
	 */
	protected function get_views() {
		$states = Owark_Listing::states( $this->filters );
		$base   = remove_query_arg( array( 'state', 'paged', 'asked', 'purged' ) );
		$views  = array();
		foreach ( array( '' => __( 'All', 'owark' ) ) + self::labels() as $state => $label ) {
			$number          = '' === $state ? array_sum( $states ) : ( $states[ $state ] ?? 0 );
			$views[ $state ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
				esc_url( '' === $state ? $base : add_query_arg( 'state', $state, $base ) ),
				$state === $this->filters['state'] ? ' class="current"' : '',
				esc_html( $label ),
				$number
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
			'redirected' => __( 'Redirected', 'owark' ),
			'home'       => __( 'Sent to a home page', 'owark' ),
			'banner'     => __( 'Cookie banner left', 'owark' ),
			'doubtful'   => __( 'Doubtful copy', 'owark' ),
			'unverified' => __( 'Certificate not verified', 'owark' ),
			'unusable'   => __( 'Copy declared unusable', 'owark' ),
			'unfaithful' => __( 'Copy not faithful', 'owark' ),
			'stopped'    => __( 'No longer archived', 'owark' ),
		);
		foreach ( Owark_Listing::codes() as $code ) {
			/* translators: %s: code of a refusal. */
			$checks[ 'code:' . $code ] = sprintf( __( 'Refused: %s', 'owark' ), $code );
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
	 * @param object $item Line.
	 */
	protected function column_cb( $item ) {
		echo '<input type="checkbox" name="line[]" value="' . (int) $item->link_id . ':' . (int) $item->post_id . '">';
	}

	/**
	 * The image of the copy, which opens it.
	 *
	 * @param object $item Line.
	 */
	protected function column_preview( $item ) {
		if ( Owark_Storage::is_document( (string) $item->file ) ) {
			echo '<a href="' . esc_url( Owark_Viewer::address( $item->capture_id ) ) . '" target="_blank" rel="noopener"><strong>PDF</strong></a>';
			return;
		}
		$image = Owark_Storage::thumbnail_address( (string) $item->file );
		if ( $image ) {
			echo '<a href="' . esc_url( Owark_Viewer::address( $item->capture_id ) ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $image ) . '" alt="" width="160" loading="lazy" style="display:block;max-width:100%;height:auto;border:1px solid #ccd0d4"></a>';
		}
	}

	/**
	 * The link and what can be done with the line.
	 *
	 * @param object $item Line.
	 */
	protected function column_link( $item ) {
		echo '<a href="' . esc_url( $item->url ) . '" target="_blank" rel="noopener noreferrer" style="word-break:break-all"><strong>' . esc_html( $item->url ) . '</strong></a>';
		// A redirection may mean the page is gone.
		if ( $item->redirected ) {
			echo '<br>' . esc_html__( 'Arrived at:', 'owark' ) . ' <a href="' . esc_url( $item->final_url ) . '" target="_blank" rel="noopener noreferrer" style="word-break:break-all">' . esc_html( $item->final_url ) . '</a>';
		}
		$actions = array();
		if ( $item->file ) {
			$actions['view'] = '<a href="' . esc_url( Owark_Viewer::address( $item->capture_id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the copy', 'owark' ) . '</a>';
		}
		if ( $item->file && Owark_Captures::CERT_DOUBTFUL === (int) $item->certificate ) {
			$actions['validate'] = '<a href="' . esc_url( Owark_Tools::certificate_address( $item->capture_id, 'validate' ) ) . '">' . esc_html__( 'Validate', 'owark' ) . '</a>';
		}
		$line = static fn( $what, $label, $css = '' ) => '<a class="' . esc_attr( $css ) . '" href="' . esc_url( Owark_Tools::line_address( $what, $item->link_id, $item->post_id ) ) . '">' . esc_html( $label ) . '</a>';
		if ( $item->file ) {
			if ( $item->no_copy || Owark_Captures::UNUSABLE === (int) $item->quality ) {
				$actions['usable'] = $line( 'usable', __( 'Show the copy again', 'owark' ) );
			} else {
				$actions['unusable'] = $line( 'unusable', __( 'Declare the copy unusable', 'owark' ) );
				$actions['faithful'] = Owark_Captures::UNFAITHFUL === (int) $item->quality
					? $line( 'usable', __( 'Faithful after all', 'owark' ) )
					: $line( 'unfaithful', __( 'Not faithful', 'owark' ) );
			}
			$actions['delete'] = $line( 'erase', __( 'Erase the copy', 'owark' ), 'owark-erase' );
		}
		$actions['stop'] = $item->no_archive ? $line( 'resume', __( 'Archive again', 'owark' ) ) : $line( 'stop', __( 'Stop archiving', 'owark' ) );
		if ( ( $item->capture_id || Owark_Queue::STATE_REMOVED === $item->state ) && Owark_Queue::ASKED !== $item->next_try && ! $item->no_archive ) {
			$again            = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => Owark_Tools::AGAIN,
						'link_id' => (int) $item->link_id,
						'post_id' => (int) $item->post_id,
					),
					admin_url( 'admin-post.php' )
				),
				Owark_Tools::AGAIN
			);
			$actions['again'] = '<a href="' . esc_url( $again ) . '">' . esc_html__( 'Capture again', 'owark' ) . '</a>';
		}
		echo wp_kses_post( $this->row_actions( $actions, true ) );
		$others = array();
		foreach ( Owark_Captures::copies_of( $item->link_id ) as $copy ) {
			if ( (int) $copy->id !== (int) $item->capture_id ) {
				$others[] = '<a href="' . esc_url( Owark_Viewer::address( $copy->id ) ) . '" target="_blank" rel="noopener">' . esc_html( get_date_from_gmt( $copy->captured, 'Y-m-d H:i' ) ) . '</a>';
			}
		}
		if ( $others ) {
			echo '<small>' . esc_html__( 'Other copies:', 'owark' ) . ' ' . wp_kses_post( implode( ', ', $others ) ) . '</small>';
		}
	}

	/**
	 * The articles sharing the line.
	 *
	 * @param object $item Line.
	 */
	protected function column_article( $item ) {
		$shown = array_slice( array_map( 'intval', explode( ',', $item->posts ) ), 0, 3 );
		foreach ( $shown as $post_id ) {
			$edit  = get_edit_post_link( $post_id );
			$title = get_the_title( $post_id );
			if ( $edit ) {
				echo '<a href="' . esc_url( $edit ) . '">' . esc_html( '' === $title ? '#' . $post_id : $title ) . '</a> <small>' . esc_html( get_the_date( 'Y-m-d', $post_id ) ) . '</small><br>';
			} else {
				echo esc_html__( 'Deleted article', 'owark' ) . '<br>';
			}
		}
		$more = (int) $item->articles - count( $shown );
		if ( $more > 0 ) {
			/* translators: %d: number of articles. */
			echo '<small>' . esc_html( sprintf( _n( 'and %d other', 'and %d others', $more, 'owark' ), $more ) ) . '</small>';
		}
	}

	/**
	 * State, and why.
	 *
	 * @param object $item Line.
	 */
	protected function column_state( $item ) {
		echo esc_html( self::labels()[ $item->state ] ?? $item->state );
		$meta    = json_decode( (string) $item->meta, true );
		$refusal = is_array( $meta['refusal'] ?? null ) ? $meta['refusal'] : array();
		if ( $refusal ) {
			echo '<br>' . esc_html( $item->code . ': ' . ( $refusal['reason'] ?? '' ) );
			// All the service told, for who wants to understand.
			echo '<details><summary>' . esc_html__( 'Details', 'owark' ) . '</summary><pre style="white-space:pre-wrap">'
				. esc_html( wp_json_encode( $refusal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
		} elseif ( '' !== (string) $item->error ) {
			echo '<br>' . esc_html( $item->error );
		}
		if ( Owark_Checks::BROKEN === $item->check_state ) {
			/* translators: %s: date. */
			echo '<br><em>' . esc_html( sprintf( __( 'Link broken since %s', 'owark' ), get_date_from_gmt( $item->check_since, 'Y-m-d' ) ) ) . '</em>';
		}
		if ( $item->redirected && Owark_Links::sent_home( $item->url, $item->final_url ) ) {
			echo '<br><em>' . esc_html__( 'Sent to a home page', 'owark' ) . '</em>';
		}
		if ( Owark_Captures::CERT_DOUBTFUL === (int) $item->certificate && $item->file ) {
			echo '<br><strong>' . esc_html__( 'Doubtful copy: certificate for another name', 'owark' ) . '</strong>';
		} elseif ( Owark_Captures::CERT_VERIFIED !== (int) $item->certificate ) {
			echo '<br><em>' . esc_html__( 'Certificate not verified', 'owark' ) . '</em>';
		}
		if ( $item->file && ( $item->no_copy || Owark_Captures::UNUSABLE === (int) $item->quality ) ) {
			echo '<br><strong>' . esc_html( $item->no_copy ? __( 'All copies declared unusable', 'owark' ) : __( 'Copy declared unusable', 'owark' ) ) . '</strong>';
		} elseif ( $item->file && Owark_Captures::UNFAITHFUL === (int) $item->quality ) {
			echo '<br><em>' . esc_html__( 'Copy not faithful', 'owark' ) . '</em>';
		}
		if ( $item->no_archive ) {
			echo '<br><em>' . esc_html__( 'No longer archived', 'owark' ) . '</em>';
		}
		if ( 2 === (int) $item->banner ) {
			echo '<br><em>' . esc_html__( 'Cookie banner left', 'owark' ) . '</em>';
		}
		if ( 'pending' === $item->state && Owark_Queue::ASKED === $item->next_try ) {
			echo '<br><em>' . esc_html__( 'Asked again: at the next run', 'owark' ) . '</em>';
		} elseif ( 'pending' === $item->state && $item->next_try ) {
			/* translators: %s: date and time. */
			echo '<br>' . esc_html( sprintf( __( 'Again after %s', 'owark' ), get_date_from_gmt( $item->next_try, 'Y-m-d H:i' ) ) );
		}
	}

	/**
	 * The other columns.
	 *
	 * @param object $item   Line.
	 * @param string $column Name.
	 */
	protected function column_default( $item, $column ) {
		if ( 'site' === $column ) {
			echo '<a href="' . esc_url( add_query_arg( 'site', rawurlencode( $item->site ), remove_query_arg( array( 'paged', 'asked', 'purged' ) ) ) ) . '">' . esc_html( $item->site ) . '</a>';
		} elseif ( 'captured' === $column && $item->captured ) {
			echo esc_html( get_date_from_gmt( $item->captured, 'Y-m-d H:i' ) );
		} elseif ( 'http' === $column && $item->http_status ) {
			echo (int) $item->http_status;
		} elseif ( 'size' === $column && $item->size ) {
			echo esc_html( size_format( $item->size, 1 ) );
		}
	}
}

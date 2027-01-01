<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * What the readers see of the links: a broken one leads to its copy, and each
 * has a menu. All of it is done when the page is shown, the article is not
 * written.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The links in the pages, and the decisions taken from them.
 */
class Owark_Display {

	const DECIDE = 'owark_decide';
	const MARK   = 'data-owark-n';

	/**
	 * Hooks.
	 */
	public static function register() {
		// After the blocks and what else marks the links.
		add_filter( 'the_content', array( __CLASS__, 'filter' ), 30 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_' . self::DECIDE, array( __CLASS__, 'decide' ) );
	}

	/**
	 * Whether this page is one where the links are shown otherwise: not a feed,
	 * not what is printed or put in a book.
	 *
	 * @return bool
	 */
	public static function wanted() {
		$wanted = Owark_Settings::get()['display']
			&& ! is_admin() && ! is_feed() && ! is_embed()
			&& ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI && ! defined( 'OWARK_TESTS' ) )
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! doing_filter( 'get_the_excerpt' )
			// Otherguise, when there, tells the mode of the page.
			&& 'web' === apply_filters( 'modes_active_mode', 'web' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		/**
		 * Whether the links of this page are shown with their state and copy.
		 *
		 * @param bool $wanted Answer so far.
		 */
		return (bool) apply_filters( 'owark_display_links', $wanted );
	}

	/**
	 * The style and the menu.
	 */
	public static function assets() {
		if ( ! Owark_Settings::get()['display'] ) {
			return;
		}
		$root = dirname( __DIR__ );
		// With the date of the file: a browser does not keep the former one.
		$version = static fn( $name ) => OWARK_VERSION . '.' . filemtime( "$root/assets/$name" );
		wp_enqueue_style( 'owark-display', plugins_url( 'assets/display.css', "$root/owark.php" ), array(), $version( 'display.css' ) );
		wp_enqueue_script( 'owark-display', plugins_url( 'assets/display.js', "$root/owark.php" ), array(), $version( 'display.js' ), true );
	}

	/**
	 * The content of an article, its collected links shown for what they are.
	 *
	 * @param string $content HTML.
	 * @return string
	 */
	public static function filter( $content ) {
		$post = get_post();
		if ( ! $post || ! self::wanted() ) {
			return $content;
		}
		$links = self::links_of( $post->ID );
		if ( ! $links ) {
			return $content;
		}
		$tags    = new WP_HTML_Tag_Processor( (string) $content );
		$seen    = array();
		$buttons = array();
		$number  = 0;
		while ( $tags->next_tag( 'a' ) ) {
			$href = $tags->get_attribute( 'href' );
			$url  = is_string( $href ) ? Owark_Links::accept( $href, '' ) : null;
			if ( null === $url || ! isset( $links[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = $seen[ $url ] ?? self::look( $links[ $url ], $post->ID );
			$look         = $seen[ $url ];
			$tags->add_class( 'owark-link' );
			$tags->add_class( $look['broken'] ? 'owark-broken' : 'owark-ok' );
			$tags->add_class( $look['copy'] ? 'owark-has-copy' : 'owark-no-copy' );
			if ( $look['broken'] && $look['copy'] ) {
				$tags->set_attribute( 'href', $look['copy'] );
				// Printing puts the address back.
				$tags->set_attribute( 'data-owark-original', $href );
			}
			$buttons[ $number++ ] = $look['button'];
		}
		if ( ! $buttons ) {
			return $content;
		}
		// Marked apart, so that the mark is the first attribute of the tag.
		$marked = new WP_HTML_Tag_Processor( $tags->get_updated_html() );
		$number = 0;
		while ( $marked->next_tag( 'a' ) ) {
			if ( $marked->has_class( 'owark-link' ) ) {
				$marked->set_attribute( self::MARK, (string) $number++ );
			}
		}
		return preg_replace_callback(
			'#<a ' . self::MARK . '="(\d+)"#',
			static fn( $found ) => ( $buttons[ (int) $found[1] ] ?? '' ) . '<a',
			$marked->get_updated_html()
		);
	}

	/**
	 * The collected links of an article.
	 *
	 * @param int $post_id Article.
	 * @return object[] Address => row of the link.
	 */
	private static function links_of( $post_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.* FROM %i c INNER JOIN %i l ON l.id = c.link_id WHERE c.object_type = %s AND c.object_id = %d',
				Owark_Queue::citations_table(),
				Owark_Queue::links_table(),
				Owark_Queue::TYPE_POST,
				$post_id
			)
		);
		return array_column( $rows, null, 'url' );
	}

	/**
	 * How one link is shown in one article, to who reads.
	 *
	 * @param object $link    Row of the link.
	 * @param int    $post_id Article.
	 * @return array With 'broken', 'copy' (its address, or '') and 'button' (HTML).
	 */
	private static function look( $link, $post_id ) {
		$broken  = Owark_Checks::is_broken( $link );
		$capture = Owark_Captures::shown_copy( $link->id, $post_id );
		$copy    = $capture && ! $link->no_copy ? Owark_Viewer::address( $capture ) : '';
		$entries = array();
		if ( $copy && $broken ) {
			$entries[] = array( __( 'Try the original address', 'owark' ), $link->url );
		} elseif ( $copy ) {
			$entries[] = array( __( 'See the archived copy', 'owark' ), $copy );
		}
		if ( current_user_can( 'edit_post', $post_id ) ) {
			$entries[] = array( __( 'Replace or remove the link', 'owark' ), Owark_Mend_Page::address( $link->id, $post_id ) );
		}
		if ( current_user_can( 'manage_options' ) ) {
			$entries[] = $broken
				? array( __( 'Mark the link as OK', 'owark' ), self::action( $link->id, 'ok' ) )
				: array( __( 'Mark the link as broken', 'owark' ), self::action( $link->id, 'broken' ) );
			if ( $link->decision ) {
				$entries[] = array( __( 'Let the checker decide', 'owark' ), self::action( $link->id, 'auto' ) );
			}
			if ( $capture && $link->no_copy ) {
				$entries[] = array( __( 'See the withheld copy', 'owark' ), Owark_Viewer::address( $capture ) );
				$entries[] = array( __( 'Show the copy again', 'owark' ), self::action( $link->id, 'restore' ) );
			} elseif ( $capture ) {
				$entries[] = array( __( 'Declare the copy unusable', 'owark' ), self::action( $link->id, 'withhold' ) );
			}
			$doubtful = Owark_Captures::doubtful_copy( $link->id );
			if ( $doubtful ) {
				$entries[] = array( __( 'See the doubtful copy', 'owark' ), Owark_Viewer::address( $doubtful ) );
				$entries[] = array( __( 'Validate the doubtful copy', 'owark' ), Owark_Tools::certificate_address( $doubtful, 'validate' ) );
			}
		}
		$button = '';
		if ( $entries ) {
			$label = $broken ? __( 'This link is broken: options', 'owark' ) : __( 'Options of this link', 'owark' );
			// Hidden until the script which opens it is there. An inline element with a
			// word joiner, which a button cannot be: no line ends between it and its link.
			$button = '<span role="button" tabindex="0" hidden class="owark-menu' . ( $broken ? ' owark-menu-broken' : '' ) . '" aria-haspopup="menu" aria-expanded="false"'
				. ' aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"'
				. ' data-owark-post="' . (int) $post_id . '"'
				. ' data-owark-menu="' . esc_attr( wp_json_encode( $entries ) ) . '">&#8288;</span>';
		}
		return array(
			'broken' => $broken,
			'copy'   => $copy,
			'button' => $button,
		);
	}

	/**
	 * Address of a decision.
	 *
	 * @param int    $link_id Link.
	 * @param string $what    'ok', 'broken', 'auto', 'withhold' or 'restore'.
	 * @return string
	 */
	public static function action( $link_id, $what ) {
		return add_query_arg(
			array(
				'action'   => self::DECIDE,
				'link_id'  => (int) $link_id,
				'what'     => $what,
				'_wpnonce' => wp_create_nonce( self::DECIDE . (int) $link_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * An administrator decides.
	 */
	public static function decide() {
		$link_id = (int) filter_input( INPUT_GET, 'link_id', FILTER_VALIDATE_INT );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'owark' ), 403 );
		}
		check_admin_referer( self::DECIDE . $link_id );
		$what = (string) filter_input( INPUT_GET, 'what' );
		if ( 'withhold' === $what || 'restore' === $what ) {
			Owark_Checks::withhold( $link_id, 'withhold' === $what );
		} else {
			Owark_Checks::decide( $link_id, 'auto' === $what ? '' : $what );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Owark_Menu::address( Owark_Checks_Page::PAGE ) );
		exit;
	}
}

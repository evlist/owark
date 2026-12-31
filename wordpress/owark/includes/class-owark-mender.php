<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Changes a link in the articles which hold it: its address, or the link itself,
 * whose text stays. Nothing else of the content is written again, and the date
 * of modification does not move.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mending links.
 */
class Owark_Mender {

	const MARK = 'data-owark-mend';

	/**
	 * Marks the anchors leading to an address.
	 *
	 * @param string $content HTML of a content.
	 * @param string $url     Address as kept.
	 * @return array The marked HTML, and the addresses as written.
	 */
	private static function mark( $content, $url ) {
		$tags  = new WP_HTML_Tag_Processor( (string) $content );
		$found = array();
		while ( $tags->next_tag( 'a' ) ) {
			$href = $tags->get_attribute( 'href' );
			if ( is_string( $href ) && Owark_Links::accept( $href, '' ) === $url ) {
				$tags->set_attribute( self::MARK, (string) count( $found ) );
				$found[] = $href;
			}
		}
		return array( $tags->get_updated_html(), $found );
	}

	/**
	 * The pattern of a marked anchor, its text captured.
	 *
	 * @param int $number Which.
	 * @return string
	 */
	private static function anchor( $number ) {
		return '#<a ' . self::MARK . '="' . (int) $number . '"(?:[^>"\']|"[^"]*"|\'[^\']*\')*>(.*?)</a\s*>#is';
	}

	/**
	 * The links of a content to an address.
	 *
	 * @param string $content HTML.
	 * @param string $url     Address as kept.
	 * @return array Each with 'href' and 'text'.
	 */
	public static function occurrences( $content, $url ) {
		list( $marked, $found ) = self::mark( $content, $url );
		$links                  = array();
		foreach ( $found as $number => $href ) {
			$links[] = array(
				'href' => $href,
				'text' => preg_match( self::anchor( $number ), $marked, $match ) ? trim( wp_strip_all_tags( $match[1] ) ) : '',
			);
		}
		return $links;
	}

	/**
	 * A content with its links to an address changed.
	 *
	 * @param string      $content HTML.
	 * @param string      $url     Address as kept.
	 * @param string|null $new_url New address, null to remove the links.
	 * @return array The content, and how many links were changed.
	 */
	public static function rewrite( $content, $url, $new_url ) {
		$tags    = new WP_HTML_Tag_Processor( (string) $content );
		$changed = 0;
		$number  = 0;
		$drop    = array();
		while ( $tags->next_tag( 'a' ) ) {
			$href = $tags->get_attribute( 'href' );
			if ( ! is_string( $href ) || Owark_Links::accept( $href, '' ) !== $url ) {
				continue;
			}
			if ( null !== $new_url ) {
				// A place in the page is kept, as browsers do with redirections.
				$place = strstr( $href, '#' );
				$tags->set_attribute( 'href', false === $place || str_contains( $new_url, '#' ) ? $new_url : $new_url . $place );
				++$changed;
			} elseif ( str_contains( (string) $tags->get_attribute( 'class' ), 'wp-block-button__link' ) ) {
				// Without its element the block of a button would be broken.
				$tags->remove_attribute( 'href' );
				++$changed;
			} else {
				$tags->set_attribute( self::MARK, (string) $number );
				$drop[] = $number++;
			}
		}
		$content = $tags->get_updated_html();
		foreach ( $drop as $marked ) {
			$content  = preg_replace( self::anchor( $marked ), '$1', $content, 1, $done );
			$changed += $done;
		}
		// An anchor never closed keeps its link.
		$content = preg_replace( '# ' . self::MARK . '="\d+"#', '', $content );
		return array( $content, $changed );
	}

	/**
	 * The articles and comments holding a link.
	 *
	 * @param int $link_id Link.
	 * @return array With 'posts' and 'comments', identifiers.
	 */
	public static function holders( $link_id ) {
		global $wpdb;
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT object_type, object_id FROM %i WHERE link_id = %d ORDER BY object_id DESC', Owark_Queue::citations_table(), $link_id ) );
		$holders = array(
			'posts'    => array(),
			'comments' => array(),
		);
		foreach ( $rows as $row ) {
			$holders[ Owark_Queue::TYPE_POST === $row->object_type ? 'posts' : 'comments' ][] = (int) $row->object_id;
		}
		return $holders;
	}

	/**
	 * A new address one may write, else null.
	 *
	 * @param string $url As typed.
	 * @return string|null
	 */
	public static function address( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		return '' !== $url && null !== Owark_Links::accept( $url, '' ) ? $url : null;
	}

	/**
	 * Changes a link in some articles.
	 *
	 * @param string      $url     Address as kept.
	 * @param string|null $new_url New address, null to remove the links.
	 * @param int[]       $posts   Articles.
	 * @param bool        $dry_run Only tells what would change.
	 * @return array Article => number of links changed, or WP_Error.
	 */
	public static function apply( $url, $new_url, array $posts, $dry_run = false ) {
		$report = array();
		foreach ( $posts as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				continue;
			}
			list( $content, $changed ) = self::rewrite( $post->post_content, $url, $new_url );
			if ( $changed && ! $dry_run ) {
				$saved = self::save( $post, $content );
				if ( is_wp_error( $saved ) ) {
					$report[ $post->ID ] = $saved;
					continue;
				}
				if ( null !== $new_url ) {
					Owark_Queue::capture_first( Owark_Links::accept( $new_url, '' ), $post->ID );
				}
			}
			$report[ $post->ID ] = $changed;
		}
		return $report;
	}

	/**
	 * Writes the content of an article.
	 *
	 * @param WP_Post $post    Article.
	 * @param string  $content New content.
	 * @return int|WP_Error
	 */
	private static function save( $post, $content ) {
		$keep = static function ( $data ) use ( $post ) {
			$data['post_modified']     = $post->post_modified;
			$data['post_modified_gmt'] = $post->post_modified_gmt;
			return $data;
		};
		// Only addresses change: the rest must not be filtered for who does it.
		$filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( false !== $filtered ) {
			kses_remove_filters();
		}
		// What was there before stays in the revisions, as it was.
		wp_save_post_revision( $post->ID );
		add_filter( 'wp_insert_post_data', $keep );
		$saved = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
		remove_filter( 'wp_insert_post_data', $keep );
		if ( false !== $filtered ) {
			kses_init_filters();
		}
		return $saved;
	}
}

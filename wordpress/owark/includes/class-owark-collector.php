<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Follows the contents of the site and records what they cite. Only what
 * everybody can read is read: a private address must not be sent outside.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks, and the collection of the existing contents.
 */
class Owark_Collector {

	const BATCH = 200;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_post' ), 10, 4 );
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted_post' ) );
		add_action( 'wp_insert_comment', array( __CLASS__, 'sync_comment' ) );
		add_action( 'edit_comment', array( __CLASS__, 'sync_comment' ) );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_comment_status' ), 10, 3 );
		add_action( 'deleted_comment', array( __CLASS__, 'on_deleted_comment' ) );
	}

	/**
	 * Whether everybody can read a post of a chosen type.
	 *
	 * @param WP_Post|null $post     Post.
	 * @param array        $settings Settings.
	 * @return bool
	 */
	private static function is_read( $post, array $settings ) {
		return $post instanceof WP_Post
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& in_array( $post->post_type, $settings['post_types'], true );
	}

	/**
	 * What a post cites now.
	 *
	 * @param int $id Post.
	 * @return string[]
	 */
	public static function urls_of_post( $id ) {
		$settings = Owark_Settings::get();
		$post     = get_post( $id );
		return self::is_read( $post, $settings ) ? Owark_Links::in_html( $post->post_content, $settings['excluded'] ) : array();
	}

	/**
	 * What a comment cites now.
	 *
	 * @param int $id Comment.
	 * @return string[]
	 */
	public static function urls_of_comment( $id ) {
		$settings = Owark_Settings::get();
		$comment  = get_comment( $id );
		if ( ! $settings['comments'] || ! $comment || '1' !== (string) $comment->comment_approved
			|| ! in_array( $comment->comment_type, array( '', 'comment' ), true )
			|| ! self::is_read( get_post( $comment->comment_post_ID ), $settings )
		) {
			return array();
		}
		// Bare addresses are links once the comment is shown.
		$urls = Owark_Links::in_html( make_clickable( $comment->comment_content ), $settings['excluded'] );
		if ( $settings['comment_author'] ) {
			$author = Owark_Links::accept( (string) $comment->comment_author_url, $settings['excluded'] );
			if ( null !== $author ) {
				$urls[] = $author;
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Records a post.
	 *
	 * @param int $id Post.
	 */
	public static function sync_post( $id ) {
		Owark_Queue::sync( Owark_Queue::TYPE_POST, (int) $id, self::urls_of_post( $id ) );
	}

	/**
	 * Records a comment.
	 *
	 * @param int $id Comment.
	 */
	public static function sync_comment( $id ) {
		Owark_Queue::sync( Owark_Queue::TYPE_COMMENT, (int) $id, self::urls_of_comment( $id ) );
	}

	/**
	 * A post was created or changed.
	 *
	 * @param int          $id     Post.
	 * @param WP_Post      $post   Post now.
	 * @param bool         $update Whether it existed.
	 * @param WP_Post|null $before Post before.
	 */
	public static function on_post( $id, $post, $update, $before ) {
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		self::sync_post( $id );
		$settings = Owark_Settings::get();
		// Its comments follow when it appears or disappears.
		if ( $update && self::is_read( $post, $settings ) !== self::is_read( $before, $settings ) ) {
			foreach ( get_comments(
				array(
					'post_id' => $id,
					'fields'  => 'ids',
					'status'  => 'all',
				)
			) as $comment ) {
				self::sync_comment( $comment );
			}
		}
	}

	/**
	 * A post is gone.
	 *
	 * @param int $id Post.
	 */
	public static function on_deleted_post( $id ) {
		Owark_Queue::sync( Owark_Queue::TYPE_POST, (int) $id, array() );
	}

	/**
	 * A comment is approved, held back, thrown away.
	 *
	 * @param string     $new_status New status.
	 * @param string     $old_status Old status.
	 * @param WP_Comment $comment    Comment.
	 */
	public static function on_comment_status( $new_status, $old_status, $comment ) {
		self::sync_comment( $comment->comment_ID );
	}

	/**
	 * A comment is gone.
	 *
	 * @param int $id Comment.
	 */
	public static function on_deleted_comment( $id ) {
		Owark_Queue::sync( Owark_Queue::TYPE_COMMENT, (int) $id, array() );
	}

	/**
	 * Makes the queue match all the contents. It can be run again and again.
	 *
	 * @param bool $dry_run Only tells what would change.
	 * @return array Counts: 'posts', 'comments', 'added', 'removed', 'new'.
	 */
	public static function collect_all( $dry_run = false ) {
		$report = array(
			'posts'    => 0,
			'comments' => 0,
			'added'    => 0,
			'removed'  => 0,
			'new'      => 0,
		);
		$new    = array();
		foreach ( array_chunk( self::contents(), self::BATCH ) as $batch ) {
			foreach ( $batch as list( $type, $id ) ) {
				$urls = self::urls_of( $type, $id );
				foreach ( $urls as $url ) {
					if ( ! isset( $new[ $url ] ) && ! Owark_Queue::has( $url ) ) {
						$new[ $url ] = true;
					}
				}
				$changes = Owark_Queue::sync( $type, $id, $urls, $dry_run, Owark_Queue::ORIGIN_BACKFILL );
				++$report[ Owark_Queue::TYPE_POST === $type ? 'posts' : 'comments' ];
				$report['added']   += count( $changes['added'] );
				$report['removed'] += count( $changes['removed'] );
			}
			// A large site must not fill the memory.
			if ( ! wp_using_ext_object_cache() ) {
				wp_cache_flush();
			}
		}
		$report['new'] = count( $new );
		return $report;
	}

	/**
	 * What a content cites now.
	 *
	 * @param string $type Type of object.
	 * @param int    $id   Its identifier.
	 * @return string[]
	 */
	public static function urls_of( $type, $id ) {
		return Owark_Queue::TYPE_POST === $type ? self::urls_of_post( $id ) : self::urls_of_comment( $id );
	}

	/**
	 * The contents to read: those of the settings, and those with a record that
	 * may no longer hold. The latest articles first.
	 *
	 * @return array Pairs of type and identifier.
	 */
	public static function contents() {
		$settings = Owark_Settings::get();
		$posts    = array();
		if ( $settings['post_types'] ) {
			$posts = get_posts(
				array(
					'post_type'        => $settings['post_types'],
					'post_status'      => 'publish',
					'fields'           => 'ids',
					'numberposts'      => -1,
					'suppress_filters' => true,
				)
			);
		}
		$comments = array();
		if ( $settings['comments'] ) {
			$comments = get_comments(
				array(
					'status' => 'approve',
					'fields' => 'ids',
				)
			);
		}
		$contents = array();
		foreach ( array(
			Owark_Queue::TYPE_POST    => array_merge( $posts, Owark_Queue::recorded_ids( Owark_Queue::TYPE_POST ) ),
			Owark_Queue::TYPE_COMMENT => array_merge( $comments, Owark_Queue::recorded_ids( Owark_Queue::TYPE_COMMENT ) ),
		) as $type => $ids ) {
			foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
				$contents[] = array( $type, $id );
			}
		}
		return $contents;
	}
}

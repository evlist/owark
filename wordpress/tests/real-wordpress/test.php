<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Run by run.sh inside a real WordPress, with the plugin active.
 *
 * @package owark
 */

$failures = 0;
$check    = function ( $what, $expected, $actual ) use ( &$failures ) {
	if ( $expected !== $actual ) {
		++$failures;
		echo "FAIL $what\n  expected: ", wp_json_encode( $expected ), "\n  actual:   ", wp_json_encode( $actual ), "\n";
	} else {
		echo "ok   $what\n";
	}
};
$queue    = function () {
	global $wpdb;
	return $wpdb->get_col( "SELECT url FROM {$wpdb->prefix}owark_links ORDER BY url" );
};
$set      = function ( array $settings ) {
	update_option( 'owark_settings', array_merge( Owark_Settings::get(), $settings ) );
};

// The table of the old plugin, which must survive.
global $wpdb;
$wpdb->query( "CREATE TABLE {$wpdb->prefix}owark (id int)" );

wp_set_current_user( 1 );
foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'any' ) ) as $sample ) {
	wp_delete_post( $sample->ID, true );
}
$check( 'starts empty', array(), $queue() );

// Addresses.
$check(
	'normalises and filters',
	array( 'https://example.org/', 'https://example.org:8080/a?b=1', 'http://other.test/x' ),
	Owark_Links::in_html(
		'<a href="HTTPS://Example.ORG#top">1</a><a href="https://example.org:8080/a?b=1">2</a>
		<a href="http://other.test/x">3</a><a href="/local">4</a><a href="mailto:a@b.test">5</a>
		<a href="https://site.test/own">6</a><a href="https://sub.site.test/">7</a>
		<a href="https://user:secret@example.org/">8</a><a href="javascript:alert(1)">9</a><a name="x">10</a>
		<a href="https://example.org">again</a>',
		"site.test"
	)
);
$check( 'excludes the beginning of an address', null, Owark_Links::accept( 'https://example.org/private/x', 'https://example.org/private/' ) );
$check( 'excludes a domain, not a look-alike', 'https://notexample.org/', Owark_Links::accept( 'https://notexample.org/', 'example.org' ) );

// Posts.
$link = fn( $url ) => '<a href="' . $url . '">link</a>';
$draft = wp_insert_post( array( 'post_title' => 'd', 'post_status' => 'draft', 'post_content' => $link( 'https://draft.test/' ) ) );
$check( 'ignores a draft', array(), $queue() );
wp_publish_post( $draft );
$check( 'reads it once published', array( 'https://draft.test/' ), $queue() );
wp_update_post( array( 'ID' => $draft, 'post_content' => $link( 'https://changed.test/' ) ) );
$check( 'follows an edit', array( 'https://changed.test/' ), $queue() );
$second = wp_insert_post( array( 'post_title' => 's', 'post_status' => 'publish', 'post_content' => $link( 'https://changed.test/' ) ) );
wp_trash_post( $second );
$check( 'keeps what another post still cites', array( 'https://changed.test/' ), $queue() );
wp_insert_post( array( 'post_title' => 'p', 'post_status' => 'private', 'post_content' => $link( 'https://private.test/' ) ) );
wp_insert_post( array( 'post_title' => 'w', 'post_status' => 'publish', 'post_password' => 'x', 'post_content' => $link( 'https://password.test/' ) ) );
$future = wp_insert_post( array( 'post_title' => 'f', 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ), 'post_content' => $link( 'https://future.test/' ) ) );
$check( 'ignores private, protected and scheduled posts', array( 'https://changed.test/' ), $queue() );
wp_publish_post( $future );
$check( 'reads a scheduled post when it appears', array( 'https://changed.test/', 'https://future.test/' ), $queue() );
wp_delete_post( $future, true );
$check( 'forgets a deleted post', array( 'https://changed.test/' ), $queue() );

// Comments.
$comment = function ( $approved, $text, $author = '' ) use ( $draft ) {
	return wp_insert_comment(
		array(
			'comment_post_ID'    => $draft,
			'comment_content'    => $text,
			'comment_approved'   => $approved,
			'comment_author_url' => $author,
		)
	);
};
$comment( 1, 'see https://off.test/' );
$check( 'ignores comments by default', array( 'https://changed.test/' ), $queue() );
$set( array( 'comments' => true ) );
$held = $comment( 0, 'see https://held.test/page', 'https://author.test/' );
$check( 'ignores a comment held back', array( 'https://changed.test/' ), $queue() );
wp_set_comment_status( $held, 'approve' );
$check( 'reads an approved comment, bare address included', array( 'https://changed.test/', 'https://held.test/page' ), $queue() );
wp_spam_comment( $held );
$check( 'forgets a comment thrown away', array( 'https://changed.test/' ), $queue() );
$set( array( 'comment_author' => true ) );
wp_set_comment_status( $held, 'approve' );
$check( 'reads the address of the author when asked', array( 'https://author.test/', 'https://changed.test/', 'https://held.test/page' ), $queue() );
wp_update_post( array( 'ID' => $draft, 'post_status' => 'draft' ) );
$check( 'forgets the comments of a post withdrawn', array(), $queue() );
wp_update_post( array( 'ID' => $draft, 'post_status' => 'publish' ) );
$check( 'reads them again with the post', 4, count( $queue() ) );
wp_delete_comment( $held, true );
$check( 'forgets a deleted comment', array( 'https://changed.test/', 'https://off.test/' ), $queue() );

// The command for what exists.
$report = Owark_Collector::collect_all();
$check( 'finds nothing to change', array( 0, 0 ), array( $report['added'], $report['removed'] ) );
$set( array( 'comments' => false ) );
$report = Owark_Collector::collect_all( true );
$check( 'dry run tells', 1, $report['removed'] );
$check( 'dry run changes nothing', 2, count( $queue() ) );
Owark_Collector::collect_all();
$check( 'applies a changed setting', array( 'https://changed.test/' ), $queue() );
$set( array( 'post_types' => array() ) );
Owark_Collector::collect_all();
$check( 'forgets the types no longer chosen', array(), $queue() );
delete_option( 'owark_settings' );

// The form.
$check(
	'cleans the settings',
	array(
		'check_answers'  => 30,
		'check_failing'  => 7,
		'check_broken'   => 30,
		'broken_after'   => 4,
		'check'          => false,
		'display'        => false,
		'post_types'     => array( 'page' ),
		'comments'       => true,
		'comment_author' => false,
		'capture'        => false,
		'any_certificate' => false,
		'excluded'       => "a.test\nb.test",
		'socket'         => '/run/owark/owark.sock',
	),
	Owark_Settings::sanitize( array( 'post_types' => array( 'page', 'nope' ), 'comments' => '1', 'excluded' => " a.test \n\nb.test\na.test", 'socket' => 'relative' ) )
);
require_once ABSPATH . 'wp-admin/includes/template.php';
ob_start();
Owark_Settings::render_page();
$page = ob_get_clean();
$check( 'shows the page to an administrator', true, str_contains( $page, 'owark_settings[comments]' ) );
wp_set_current_user( 0 );
ob_start();
Owark_Settings::render_page();
$check( 'shows nothing to others', '', ob_get_clean() );

$check( 'leaves the old table', 1, count( $wpdb->get_col( "SHOW TABLES LIKE '{$wpdb->prefix}owark'" ) ) );
echo $failures ? "$failures failures\n" : "all passed\n";

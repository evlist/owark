<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * What test.sh checks once the copies are in.
 *
 * @package owark
 */

// phpcs:disable
global $wpdb;
$failures = 0;
$check    = function ( $what, $expected, $actual ) use ( &$failures ) {
	if ( $expected === $actual ) {
		echo "ok   $what\n";
		return;
	}
	++$failures;
	echo "FAIL $what\n  expected: ", wp_json_encode( $expected ), "\n  actual:   ", wp_json_encode( $actual ), "\n";
};
$copies = $wpdb->get_results( "SELECT c.*, l.url FROM {$wpdb->prefix}owark_captures c JOIN {$wpdb->prefix}owark_links l ON l.id = c.link_id ORDER BY c.captured" );
$check( 'one copy each, with the date and address of then', array( array( 'http://example.org/wiki/Web_2.0', '2011-01-19 20:55:01', 'ok' ), array( 'http://www.xml.test/', '2011-01-20 10:00:00', 'ok' ), array( 'http://example.org/doc.pdf', '2012-01-01 00:00:00', 'ok' ), array( 'http://lists.test/archives/m/msg1.html', '2012-02-01 00:00:00', 'ok' ), array( 'http://lists.test/Caf%E9', '2012-03-01 00:00:00', 'ok' ), array( 'http://example.org/wiki/Web_2.0', '2013-06-01 00:00:00', 'ok' ) ), array_map( fn( $c ) => array( $c->url, $c->captured, $c->outcome ), $copies ) );
$page = Owark_Storage::read( $copies[0]->file );
$check( 'the page, not the other index.html, with its accents and style', array( true, true, 'Web 2.0' ), array( str_contains( $page, 'café' ), (bool) preg_match( '/rgb\(1, ?2, ?3\)|#010203/', $page ), $copies[0]->title ) );
$check( 'no file: address, no script', array( false, false, true ), array( str_contains( $page . $copies[0]->meta . $copies[0]->final_url, 'file:' ), str_contains( $page, '<script>document' ), str_contains( $page, 'url: http://example.org/wiki/Web_2.0' ) ) );
$check( 'links to what was not saved lead to the site of then', true, str_contains( $page, 'http://example.org/wiki/other.html' ) );
$meta = json_decode( $copies[0]->meta, true );
$check( 'the metadata of then', array( '2009-07-18', 'Web_2.0.html', true ), array( substr( $meta['last_modified'] ?? '', 0, 10 ), $meta['archive_2011']['file'], str_contains( $meta['versions']['saved_by'], 'wget' ) ) );
$check( 'named with that date', true, str_ends_with( $copies[0]->file, '/20110119T205501Z' ) );
$check( 'with a thumbnail', true, null !== Owark_Storage::thumbnail_address( $copies[0]->file ) );
$check( 'the PDF as it was', '%PDF-1.4 made up', Owark_Storage::document( $copies[2]->file ) );
$check( 'found deeper than the table says', array( 'Message', 'lists.test/archives/m/msg1.html/2012-02-01T00:00:00' ), array( $copies[3]->title, json_decode( $copies[3]->meta, true )['archive_2011']['found'] ?? '' ) );
$latin = Owark_Storage::read( $copies[4]->file );
$check( 'a name in Latin-1, and the style beside it', array( 'Café', true, 'Café.html', false ), array( $copies[4]->title, (bool) preg_match( '/rgb\(4, ?5, ?6\)|#040506/', $latin ), json_decode( $copies[4]->meta, true )['archive_2011']['file'], str_contains( $latin, 'file:' ) ) );
$check( 'the articles have them', array( 'archived', 'archived', 'archived' ), $wpdb->get_col( "SELECT state FROM {$wpdb->prefix}owark_targets ORDER BY link_id" ) );
$own = $wpdb->get_results( "SELECT p.post_title, c.captured FROM {$wpdb->prefix}owark_targets t JOIN {$wpdb->posts} p ON p.ID = t.post_id JOIN {$wpdb->prefix}owark_captures c ON c.id = t.capture_id JOIN {$wpdb->prefix}owark_links l ON l.id = t.link_id WHERE l.url = 'http://example.org/wiki/Web_2.0' ORDER BY p.post_date" );
$check( 'each article has the copy closest to its date', array( array( 'Old', '2011-01-19 20:55:01' ), array( 'Later', '2013-06-01 00:00:00' ) ), array_map( fn( $r ) => array( $r->post_title, $r->captured ), $own ) );
$old = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_title = 'Old' AND post_type = 'post'" );
$check( 'and is shown that one', $copies[0]->id, (string) Owark_Captures::shown_copy( $copies[0]->link_id, $old ) );
$check( 'the old table is as it was', 7, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}owark" ) );
echo $failures ? "$failures failures\n" : "all passed\n";
exit( $failures ? 1 : 0 );

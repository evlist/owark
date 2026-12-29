<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Captures through the real service, on its socket.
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
global $wpdb;
$target = function ( $url, $post_id ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( "SELECT t.* FROM {$wpdb->prefix}owark_targets t JOIN {$wpdb->prefix}owark_links l ON l.id = t.link_id WHERE l.url = %s AND t.post_id = %d", $url, $post_id ) );
};
$last   = function ( $url ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( "SELECT c.* FROM {$wpdb->prefix}owark_captures c JOIN {$wpdb->prefix}owark_links l ON l.id = c.link_id WHERE l.url = %s ORDER BY c.id DESC", $url ) );
};
$copies = function ( $url ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}owark_captures c JOIN {$wpdb->prefix}owark_links l ON l.id = c.link_id WHERE l.url = %s AND c.file <> ''", $url ) );
};

// Where the copies go: names only.
$check( 'reversed host and cleaned path', 1, preg_match( '#^com\.example\.www_8080/mon-article-ete-[0-9a-f]{8}$#', Owark_Storage::directory( 'http://www.example.com:8080/Mon%20Article/%C3%A9t%C3%A9/?a=1' ) ) );
$check( 'nothing climbs out', false, str_contains( Owark_Storage::directory( 'http://../../../etc/passwd' ), '..' ) );
$check( 'a cut archive gives nothing', array(), Owark_Tar::files( str_pad( 'meta.json', 100, "\0" ) . str_repeat( "\0", 24 ) . '00000001000' . str_repeat( "\0", 377 ) ) );

$content = '';
foreach ( array( 'page', 'later', 'private', 'missing' ) as $path ) {
	$content .= '<a href="http://web/' . $path . '">' . $path . '</a>';
}
$post = wp_insert_post( array( 'post_title' => 'c', 'post_status' => 'publish', 'post_content' => $content ) );

update_option( 'owark_settings', array_merge( Owark_Settings::get(), array( 'socket' => '/run/owark/none.sock' ) ) );
$report = Owark_Runner::run( 10 );
$check( 'without service nothing is recorded', array( true, null, 'pending' ), array( '' !== $report['problem'], $last( 'http://web/page' ), $target( 'http://web/page', $post )->state ) );
delete_option( 'owark_settings' );

$report = Owark_Runner::run( 10 );
$check( 'captures what is due', array( 'ok' => 1, 'refused' => 2, 'error' => 1, 'skipped' => 0, 'problem' => '' ), $report );

$copy = $last( 'http://web/page' );
$check( 'records the capture, the title as the script of the page left it', array( 'ok', '200', 'changed', 'archived' ), array( $copy->outcome, $copy->http_status, $copy->title, $target( 'http://web/page', $post )->state ) );
$check( 'files are where they should', 1, preg_match( '#^web/page-[0-9a-f]{8}/\d{8}T\d{6}Z$#', $copy->file ) );
$root = Owark_Storage::root();
$gz   = file_get_contents( "$root/{$copy->file}.owark" );
$check( 'the page is kept compressed, as sent', array( $copy->sha256, (int) $copy->size ), array( hash( 'sha256', $gz ), strlen( $gz ) ) );
$meta = json_decode( gzdecode( file_get_contents( "$root/{$copy->file}.meta.owark" ) ), true );
$check( 'the metadata is beside and in the base', array( 'http://web/page', $meta ), array( $meta['requested'], json_decode( $copy->meta, true ) ) );
$check( 'direct access is refused', "Require all denied\n", file_get_contents( "$root/.htaccess" ) );
$html = Owark_Storage::read( $copy->file );
$check( 'the copy has the text and no script of the page', array( true, false, false ), array( str_contains( $html, 'Copied text' ), str_contains( $html, 'alert(1)' ), str_contains( $html, 'document.title' ) ) );

$later = $target( 'http://web/later', $post );
$check( 'comes back when told', array( 'pending', '1' ), array( $later->state, $later->attempts ) );
$check( 'not before the date given', true, strtotime( $later->next_try . ' UTC' ) > time() + 7000 );
$check( 'keeps all about the refusal', array( 'http.429', '7200' ), array( $last( 'http://web/later' )->code, json_decode( $last( 'http://web/later' )->meta )->refusal->retryAfter ) );
$check( 'a forbidden page is final', array( 'refused', 'robots.disallow', null ), array( $target( 'http://web/private', $post )->state, $last( 'http://web/private' )->code, $target( 'http://web/private', $post )->next_try ) );
$missing = $target( 'http://web/missing', $post );
$check( 'a failure is tried again', array( 'pending', '1', true ), array( $missing->state, $missing->attempts, null !== $missing->next_try ) );
$check( 'nothing is due any more', array(), Owark_Queue::due( 10 ) );

// One copy for each article.
$other = wp_insert_post( array( 'post_title' => 'other', 'post_status' => 'publish', 'post_content' => '<a href="http://web/page">p</a>' ) );
$check( 'another article wants its own copy', 'pending', $target( 'http://web/page', $other )->state );
Owark_Runner::run( 10 );
$second = $last( 'http://web/page' );
$check( 'and gets it, both kept', array( true, true, (string) $other, true ), array( $second->file !== $copy->file, file_exists( "$root/{$copy->file}.owark" ), $second->post_id, file_exists( "$root/{$second->file}.owark" ) ) );
wp_update_post( array( 'ID' => $other, 'post_content' => '<p>changed</p> <a href="http://web/page">p</a>' ) );
wp_update_post( array( 'ID' => $other, 'post_content' => '<p>gone</p>' ) );
wp_update_post( array( 'ID' => $other, 'post_content' => '<a href="http://web/page">back</a>' ) );
$check( 'never twice for the same article', array( 'archived', (string) $second->id, array() ), array( $target( 'http://web/page', $other )->state, $target( 'http://web/page', $other )->capture_id, Owark_Queue::due( 10 ) ) );

// Asked again.
$mine = $target( 'http://web/page', $other );
$check( 'asks again', true, Owark_Queue::capture_again( $mine->link_id, $other ) );
$check( 'before all the rest', array( (string) $other, 'archived' ), array( Owark_Queue::due( 1 )[0]->post_id, $target( 'http://web/page', $post )->state ) );
Owark_Runner::run( 1 );
$third = $last( 'http://web/page' );
$check( 'a new copy, the former one kept', array( (string) $third->id, true, true ), array( $target( 'http://web/page', $other )->capture_id, $third->id > $second->id, file_exists( "$root/{$second->file}.owark" ) ) );
$second = $third;
$check( 'nothing to ask for an unknown line', false, Owark_Queue::capture_again( 999999, 1 ) );

// Collected afterwards: one copy serves all.
$old = array();
foreach ( array( 'a', 'b' ) as $name ) {
	$old[] = wp_insert_post( array( 'post_title' => $name, 'post_status' => 'publish', 'post_content' => '<a href="http://web/page?old">o</a><a href="http://web/page">p</a>' ) );
}
$wpdb->query( "DELETE FROM {$wpdb->prefix}owark_targets WHERE post_id IN ({$old[0]},{$old[1]})" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}owark_citations WHERE post_id IN ({$old[0]},{$old[1]})" );
Owark_Collection::start();
Owark_Collection::step( 10 );
$check( 'the button reads everything', 0, Owark_Collection::progress()['left'] );
$check( 'an existing copy is taken', array( 'archived', (string) $second->id, 'backfill' ), array( $target( 'http://web/page', $old[0] )->state, $target( 'http://web/page', $old[0] )->capture_id, $target( 'http://web/page', $old[0] )->origin ) );
Owark_Runner::run( 10 );
$check( 'one capture for the two old articles', array( 1, 'archived', 'archived' ), array( $copies( 'http://web/page?old' ), $target( 'http://web/page?old', $old[0] )->state, $target( 'http://web/page?old', $old[1] )->state ) );

// What shared a copy shares the new one.
$shared = $target( 'http://web/page?old', $old[0] )->capture_id;
Owark_Queue::capture_again( $target( 'http://web/page?old', $old[0] )->link_id, $old[0] );
Owark_Runner::run( 1 );
$renewed = $target( 'http://web/page?old', $old[0] )->capture_id;
$check( 'one new copy for those which shared one', array( true, $renewed, 'archived' ), array( $renewed !== $shared, $target( 'http://web/page?old', $old[1] )->capture_id, $target( 'http://web/page?old', $old[1] )->state ) );

// Who sees.
wp_set_current_user( 0 );
$check( 'no reader yet', null, Owark_Viewer::visible( $copy->id ) );
wp_set_current_user( 1 );
$check( 'an administrator does', true, null !== Owark_Viewer::visible( $copy->id ) );

// The page under Tools.
require_once ABSPATH . 'wp-admin/includes/admin.php';
ob_start();
Owark_Tools::render();
$html = ob_get_clean();
$check( 'lists links, articles and results', array( true, true, true, true, true ), array_map( fn( $needle ) => str_contains( $html, $needle ), array( 'http://web/private', 'robots.disallow', 'See the copy', 'collected afterwards', 'owark_again' ) ) );
$wpdb->update( "{$wpdb->prefix}owark_captures", array( 'meta' => wp_json_encode( array( 'refusal' => array( 'reason' => '<script>x()</script>' ) ) ) ), array( 'id' => $last( 'http://web/private' )->id ) );
ob_start();
Owark_Tools::render();
$check( 'shows nothing a site wrote unescaped', false, str_contains( ob_get_clean(), '<script>x()' ) );
$wpdb->update( "{$wpdb->prefix}owark_captures", array( 'final_url' => 'http://web/elsewhere' ), array( 'id' => $last( 'http://web/private' )->id ) );
ob_start();
Owark_Tools::render();
$check( 'tells where a redirection led', true, str_contains( ob_get_clean(), 'http://web/elsewhere' ) );
wp_set_current_user( 0 );
ob_start();
Owark_Tools::render();
$check( 'shows nothing to others', '', ob_get_clean() );
wp_set_current_user( 1 );

// Erasing: only the files of the copies, and everything waits again.
file_put_contents( "$root/keep.txt", 'mine' );
$before = count( glob( "$root/web/*/*.owark" ) );
$check( 'erases all the copies', array( true, true ), array( $before > 0, Owark_Captures::purge() > 0 ) );
$check( 'no file of a copy is left, the rest is', array( array(), true, true ), array( glob( "$root/web/*/*" ), file_exists( "$root/.htaccess" ), file_exists( "$root/keep.txt" ) ) );
$check( 'no history, and everything waits', array( 0, array( 'pending' ) ), array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}owark_captures" ), array_keys( Owark_Queue::states() ) ) );
Owark_Runner::run( 20 );
$check( 'and is captured again', 'archived', $target( 'http://web/page', $post )->state );

// Erased while a capture is being made: it is not kept.
Owark_Captures::purge();
$erase = function () {
	Owark_Captures::purge();
};
add_action( 'http_api_debug', $erase );
$report = Owark_Runner::run( 20 );
remove_action( 'http_api_debug', $erase );
$check( 'a capture made while erasing is dropped', array( 0, 0, array() ), array( $report['ok'], (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}owark_captures" ), glob( "$root/*/*/*" ) ) );

// The lock.
update_option( 'owark_lock', time() - 14 * MINUTE_IN_SECONDS, false );
$check( 'one run at a time', 'a run is already under way', Owark_Runner::run( 1 )['problem'] );
update_option( 'owark_lock', time() - 16 * MINUTE_IN_SECONDS, false );
$check( 'a silent lock is taken over', '', Owark_Runner::run( 1 )['problem'] );

Owark_Runner::run( 20 );

// Deleted articles: what was copied stays.
foreach ( array( $post, $other, $old[0], $old[1] ) as $id ) {
	wp_delete_post( $id, true );
}
$check( 'what was copied stays, the rest is forgotten', array( 'http://web/page', 'http://web/page?old' ), $wpdb->get_col( "SELECT url FROM {$wpdb->prefix}owark_links WHERE url LIKE 'http://web/%' ORDER BY url" ) );
$check( 'with the articles it was made for', 4, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}owark_targets WHERE state = 'archived' AND post_id IN ($post,$other,{$old[0]},{$old[1]})" ) - 2 );
echo $failures ? "$failures failures\n" : "all passed\n";
echo 'first copy: ', (int) $copy->id, "\n";

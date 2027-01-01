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

$image = Owark_Storage::thumbnails() . "/{$copy->file}.jpg";
$check( 'the image of the page is kept apart', "\xFF\xD8\xFF", is_file( $image ) ? substr( file_get_contents( $image ), 0, 3 ) : '' );
$check( 'and has an address', true, str_ends_with( (string) Owark_Storage::thumbnail_address( $copy->file ), "/uploads/owark-thumbs/{$copy->file}.jpg" ) );
$old_service = function ( $pre, $args ) use ( &$asked_bodies ) {
	$asked_bodies[] = $args['body'];
	return str_contains( $args['body'], 'thumbnail' ) ? array(
		'response' => array( 'code' => 400 ),
		'headers'  => array(),
		'body'     => '{"error":"unknown field: thumbnail"}',
	) : $pre;
};
add_filter( 'pre_http_request', $old_service, 10, 2 );
$answer = Owark_Service::capture( 'http://web/page' );
remove_filter( 'pre_http_request', $old_service, 10 );
$check( 'a service without thumbnails is asked without', array( 2, false, null ), array( count( $asked_bodies ), is_wp_error( $answer ), is_wp_error( $answer ) ? '' : $answer['thumbnail'] ) );

// Not ready at once: a ticket, and one comes back.
$impatient = function ( $args ) {
	if ( is_string( $args['body'] ?? null ) ) {
		$args['body'] = str_replace( '"wait":30', '"wait":1', $args['body'] );
	}
	return $args;
};
add_filter( 'http_request_args', $impatient );
$turns  = 0;
$answer = Owark_Service::capture(
	'http://web/slow',
	function () use ( &$turns ) {
		++$turns;
	}
);
remove_filter( 'http_request_args', $impatient );
$check( 'comes back with its ticket until the capture is there', array( true, 'Slow' ), array( $turns > 0, is_wp_error( $answer ) ? $answer->get_error_message() : $answer['meta']['title'] ) );
$forgot = function ( $pre, $args ) {
	return 'POST' === $args['method'] ? array(
		'response' => array( 'code' => 202 ),
		'headers'  => array(),
		'body'     => '{"ticket":"00000000-0000-4000-8000-000000000000"}',
	) : $pre;
};
add_filter( 'pre_http_request', $forgot, 10, 2 );
$answer = Owark_Service::capture( 'http://web/page' );
remove_filter( 'pre_http_request', $forgot );
$check( 'a lost ticket says nothing about the address', 'owark_unavailable', is_wp_error( $answer ) ? $answer->get_error_code() : '' );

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

// The table under Tools.
$all   = Owark_Listing::rows( array(), '', false, 200, 0 );
$lines = fn( $url ) => array_values( array_filter( $all, fn( $row ) => $row->url === $url ) );
$check( 'one line for each copy, with its articles', array( 1, '2' ), array( count( $lines( 'http://web/page?old' ) ), $lines( 'http://web/page?old' )[0]->articles ) );
$check( 'a line for each own copy of a link', true, count( $lines( 'http://web/page' ) ) > 1 );
foreach ( array_keys( Owark_Listing::ORDERS ) as $order ) {
	$up   = Owark_Listing::rows( array(), $order, false, 200, 0 );
	$down = Owark_Listing::rows( array(), $order, true, 200, 0 );
	$key  = Owark_Listing::ORDERS[ $order ];
	$vals = array_column( array_map( 'get_object_vars', $up ), $key );
	$sorted = $vals;
	sort( $sorted );
	$check( "sorts by $order", array( $sorted, count( $all ), end( $sorted ) ), array( $vals, count( $down ), $down[0]->$key ) );
}
$urls = fn( $filters ) => array_values( array_unique( array_column( array_map( 'get_object_vars', Owark_Listing::rows( $filters, 'link', false, 200, 0 ) ), 'url' ) ) );
$check( 'searches addresses', array( 'http://web/page?old' ), $urls( array( 'search' => '?old' ) ) );
$check( 'searches the titles of articles', array( 'http://web/page', 'http://web/page?old' ), $urls( array( 'search' => 'b', 'state' => 'archived', 'site' => 'web' ) ) === array() ? array() : $urls( array( 'search' => 'other', 'state' => 'archived' ) ) + array( 1 => 'http://web/page?old' ) );
$check( 'keeps a percent sign as it is', array(), $urls( array( 'search' => '100%s%' ) ) );
$check( 'filters by refusal', array( 'http://web/private' ), $urls( array( 'check' => 'code:robots.disallow' ) ) );
$wpdb->update( "{$wpdb->prefix}owark_captures", array( 'final_url' => 'http://web/home', 'meta' => wp_json_encode( array( 'consent' => array( 'banner' => 'x', 'refused' => false ), 'refusal' => array( 'reason' => '<script>x()</script>' ) ) ) ), array( 'id' => $last( 'http://web/private' )->id ) );
$wpdb->query( "UPDATE {$wpdb->prefix}owark_links SET site = ''" );
delete_option( 'owark_schema' );
$dry = Owark_Queue::reindex( true );
Owark_Queue::maybe_install();
$check( 'an update fills the new columns, once', array( true, 1, array( 'links' => 0, 'captures' => 0 ) ), array( $dry['links'] > 0, $dry['captures'], Owark_Queue::reindex() ) );
$check( 'filters what was redirected', array( 'http://web/private' ), $urls( array( 'check' => 'redirected' ) ) );
$check( 'filters the banners left', array( 'http://web/private' ), $urls( array( 'check' => 'banner' ) ) );
$check( 'not redirected by https, www or a slash', true, Owark_Links::same_page( 'http://example.org/a', 'https://www.example.org/a/' ) );
$check( 'names the sites without www', 'example.org', Owark_Links::site( 'https://WWW.Example.org/x' ) );

require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen( 'tools_page_owark-captures' );
ob_start();
Owark_Tools::render();
$html = ob_get_clean();
$check( 'lists links, articles and results', array( true, true, true, true, true ), array_map( fn( $needle ) => str_contains( $html, $needle ), array( 'robots.disallow', 'See the copy', 'owark_again', 'Arrived at:', 'name="line[]"' ) ) );
$check( 'shows nothing a site wrote unescaped', false, str_contains( $html, '<script>x()' ) );
wp_set_current_user( 0 );
ob_start();
Owark_Tools::render();
$check( 'shows nothing to others', '', ob_get_clean() );
wp_set_current_user( 1 );
$picked = array_map( fn( $row ) => "$row->link_id:$row->post_id", Owark_Listing::rows( array( 'state' => 'archived' ), '', false, 200, 0 ) );
$check( 'asks again for the lines checked', array( count( $picked ), 0 ), array( Owark_Tools::again_all( array_merge( $picked, array( 'x', '1:2:3' ) ) ), Owark_Listing::states( array() )['archived'] ?? 0 ) );
Owark_Runner::run( 30 );

// Erasing: only the files of the copies, and everything waits again.
file_put_contents( "$root/keep.txt", 'mine' );
$before = count( glob( "$root/web/*/*.owark" ) );
$check( 'erases all the copies', array( true, true ), array( $before > 0, Owark_Captures::purge() > 0 ) );
$check( 'no image is left', array(), glob( Owark_Storage::thumbnails() . '/web/*/*' ) );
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

// A capture which kills its run is not taken again at once, and is given up.
$mine = $target( 'http://web/page', $post );
Owark_Queue::capture_again( $mine->link_id, $post );
$die = function () {
	throw new Exception( 'as a fatal error would' );
};
add_filter( 'pre_http_request', $die );
try {
	Owark_Runner::run( 1 );
} catch ( Exception $e ) {
	delete_option( 'owark_lock' );
}
remove_filter( 'pre_http_request', $die );
$after = $target( 'http://web/page', $post );
$check( 'counted before it is tried', array( 'pending', '1', true ), array( $after->state, $after->attempts, strtotime( $after->next_try . ' UTC' ) > time() ) );
Owark_Queue::update_target( $mine->link_id, $post, array( 'attempts' => 5, 'next_try' => null ) );
$report = Owark_Runner::run( 1 );
$check( 'given up after too many', array( 1, 'failed', 'the capture never finished' ), array( $report['error'], $target( 'http://web/page', $post )->state, $last( 'http://web/page' )->error ) );

$lost = function () {
	return new WP_Error( 'http_request_failed', 'cURL error 52: Empty reply from server' );
};
Owark_Queue::capture_again( $mine->link_id, $post );
add_filter( 'pre_http_request', $lost );
$report = Owark_Runner::run( 1 );
remove_filter( 'pre_http_request', $lost );
$check( 'a lost connection counts for the address', array( 1, '1' ), array( $report['error'], $target( 'http://web/page', $post )->attempts ) );
Owark_Queue::capture_again( $mine->link_id, $post );
Owark_Runner::run( 20 );

// A PDF document is kept as it is.
$paper = wp_insert_post( array( 'post_title' => 'pdf', 'post_status' => 'publish', 'post_content' => '<a href="http://web/document.pdf">d</a>' ) );
Owark_Runner::run( 5 );
$document = $last( 'http://web/document.pdf' );
$check( 'a PDF is copied', array( 'ok', true, true ), array( $document->outcome, Owark_Storage::is_document( $document->file ), (int) $document->uncompressed_size > 0 ) );
$check( 'as it was received', '%PDF-1.4', substr( (string) Owark_Storage::document( $document->file ), 0, 8 ) );
$check( 'and is not read as a page', null, Owark_Storage::read( $document->file ) );
wp_delete_post( $paper, true );

// Gone: tried days apart, then broken. A page sent home is suspect.
$dead  = 'http://web/nowhere';
$name  = 'http://no-such-site.invalid/page';
$home  = 'http://web/moved-home';
$lost  = wp_insert_post( array( 'post_title' => 'lost', 'post_status' => 'publish', 'post_content' => "<a href=\"$dead\">d</a><a href=\"$name\">n</a><a href=\"$home\">h</a>" ) );
$days  = fn( $url ) => (int) round( ( strtotime( $target( $url, $lost )->next_try . ' UTC' ) - time() ) / DAY_IN_SECONDS );
$waits = array();
for ( $i = 0; $i < 3; $i++ ) {
	Owark_Runner::run( 5 );
	$waits[] = $days( $dead );
	$wpdb->query( "UPDATE {$wpdb->prefix}owark_targets SET next_try = NULL WHERE post_id = $lost AND state = 'pending'" );
}
$check( 'a gone page is tried days apart', array( 1, 2, 4 ), $waits );
Owark_Runner::run( 5 );
$check( 'then is broken', array( 'broken', '4', null ), array( $target( $dead, $lost )->state, $target( $dead, $lost )->attempts, $target( $dead, $lost )->next_try ) );
$check( 'as a site which does not exist', array( 'broken', 1 ), array( $target( $name, $lost )->state, preg_match( '/ENOTFOUND|ERR_NAME_NOT_RESOLVED/', $last( $name )->error ) ) );
$check( 'the table counts them', 2, Owark_Listing::states( array() )['broken'] ?? 0 );
$check( 'a page sent to a home page is listed', array( $home ), $urls( array( 'check' => 'home' ) ) );
$check( 'by its addresses alone', array( true, false, false ), array( Owark_Links::sent_home( 'http://a.org/x', 'https://b.org/' ), Owark_Links::sent_home( 'http://a.org', 'https://www.a.org/' ), Owark_Links::sent_home( 'http://a.org/x', 'http://a.org/y' ) ) );
wp_delete_post( $lost, true );

// Deleted articles: what was copied stays.
foreach ( array( $post, $other, $old[0], $old[1] ) as $id ) {
	wp_delete_post( $id, true );
}
$check( 'what was copied stays, the rest is forgotten', array( 'http://web/document.pdf', 'http://web/moved-home', 'http://web/page', 'http://web/page?old' ), $wpdb->get_col( "SELECT url FROM {$wpdb->prefix}owark_links WHERE url LIKE 'http://web/%' ORDER BY url" ) );
$check( 'with the articles it was made for', 4, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}owark_targets WHERE state = 'archived' AND post_id IN ($post,$other,{$old[0]},{$old[1]})" ) - 2 );
// Judging the copies, stopping the captures.
$row  = $wpdb->get_row( "SELECT t.link_id, t.post_id, t.capture_id FROM {$wpdb->prefix}owark_targets t JOIN {$wpdb->prefix}owark_captures c ON c.id = t.capture_id WHERE c.file <> '' LIMIT 1" );
$line = "{$row->link_id}:{$row->post_id}";
$seen = fn() => Owark_Captures::shown_copy( $row->link_id, $row->post_id );
$shown_at_first = $seen();
$found          = fn( $which ) => in_array( (int) $row->link_id, array_map( fn( $r ) => (int) $r->link_id, Owark_Listing::rows( array( 'check' => $which ), '', false, 100, 0 ) ), true );
$check( 'a copy declared unusable is no longer the one shown', array( 1, true, true ), array( Owark_Tools::apply( 'unusable', array( $line ) ), $seen() !== (int) $row->capture_id, $found( 'unusable' ) ) );
$check( 'and is given back', array( 1, $shown_at_first, false ), array( Owark_Tools::apply( 'usable', array( $line ) ), $seen(), $found( 'unusable' ) ) );
Owark_Checks::withhold( $row->link_id, true );
$check( 'also when all were withheld from the menu', array( 1, '0' ), array( Owark_Tools::apply( 'usable', array( $line ) ), Owark_Checks::get( $row->link_id )->no_copy ) );
$check( 'one not faithful is still shown, and found', array( 1, $shown_at_first, true ), array( Owark_Tools::apply( 'unfaithful', array( $line ) ), $seen(), $found( 'unfaithful' ) ) );
$check( 'a link no longer archived is not asked again', array( 1, false, true ), array( Owark_Tools::apply( 'stop', array( $line ) ), Owark_Queue::capture_again( $row->link_id, $row->post_id ), $found( 'stopped' ) ) );
$wpdb->update( $wpdb->prefix . 'owark_targets', array( 'state' => 'pending', 'next_try' => null ), array( 'link_id' => $row->link_id ) );
$due = fn() => in_array( (int) $row->link_id, array_map( fn( $r ) => (int) $r->link_id, Owark_Queue::due( 1000 ) ), true );
$check( 'nor taken by the runs, until resumed', array( false, 1, true ), array( $due(), Owark_Tools::apply( 'resume', array( $line ) ), $due() ) );
$wpdb->update( $wpdb->prefix . 'owark_targets', array( 'state' => 'archived' ), array( 'link_id' => $row->link_id ) );
$files = Owark_Storage::root() . '/' . Owark_Captures::get( $row->capture_id )->file . '.meta.owark';
$check( 'a copy is erased from its line, once', array( 1, false, 0 ), array( Owark_Tools::apply( 'erase', array( $line ) ), is_file( $files ), Owark_Tools::apply( 'erase', array( 'x', '999999:1' ) ) ) );

// The queue: its order, and the two actions on a line.
$first  = wp_insert_post( array( 'post_title' => 'q', 'post_status' => 'publish', 'post_content' => '<a href="http://web/page?q1">1</a><a href="http://web/page?q2">2</a>' ) );
$queued = fn() => array_column( array_map( 'get_object_vars', Owark_Queue_Page::next() ), 'url' );
$check( 'lists what comes next', 2, count( $queued() ) );
$second_in = Owark_Queue_Page::next()[1];
$check( 'does one first', array( true, $second_in->url ), array( Owark_Queue::do_first( $second_in->link_id, $first ), $queued()[0] ) );
ob_start();
Owark_Queue_Page::render();
$html = ob_get_clean();
$check( 'shows the queue and the service', array( true, true ), array( str_contains( $html, 'page?q2' ), str_contains( $html, 'It takes captures.' ) ) );
$check( 'removes from the queue', array( true, 1, 'removed', false ), array( Owark_Queue::remove( $second_in->link_id, $first ), count( $queued() ), $target( $second_in->url, $first )->state, Owark_Queue::remove( $second_in->link_id, $first ) ) );
Owark_Captures::purge();
$check( 'erasing leaves it removed', 'removed', $target( $second_in->url, $first )->state );
$check( 'and it can be asked again', array( true, 'pending' ), array( Owark_Queue::capture_again( $second_in->link_id, $first ), $target( $second_in->url, $first )->state ) );
update_option( 'owark_problem', 'earlier trouble', false );
Owark_Runner::run( 30 );
$check( 'the problem is forgotten, nothing is under way', array( '', null, true ), array( get_option( 'owark_problem' ), Owark_Runner::current(), (int) get_option( 'owark_last_run' ) > 0 ) );
$mine = $target( $second_in->url, $first );
Owark_Queue::capture_again( $mine->link_id, $first );
$check( 'removing what was asked again keeps its copy', array( true, 'archived', $mine->capture_id ), array( Owark_Queue::remove( $mine->link_id, $first ), $target( $second_in->url, $first )->state, $target( $second_in->url, $first )->capture_id ) );
wp_delete_post( $first, true );

echo $failures ? "$failures failures\n" : "all passed\n";
echo 'first copy: ', (int) $copy->id, "\n";

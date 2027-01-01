<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The link checker, against the site of the tests.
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

// robots.txt.
$rules = Owark_Robots::rules( "User-agent: *\nDisallow: /\n\nUser-agent: owark\nUser-agent: other\nDisallow: /private\nAllow: /private/open\nDisallow: /*.pdf$\n" );
$check( 'our name before the general rules', array( true, false, true, false, true ), array_map( fn( $path ) => Owark_Robots::allows( $rules, $path ), array( '/page', '/private/x', '/private/open', '/a.pdf', '/a.pdf?x' ) ) );
$check( 'the closest name first', false, Owark_Robots::allows( Owark_Robots::rules( "User-agent: owark\nAllow: /\nUser-agent: owark-link-checker\nDisallow: /" ), '/a' ) );
$check( 'the general rules otherwise', false, Owark_Robots::allows( Owark_Robots::rules( "User-agent: *\nDisallow: /a" ), '/a' ) );

// Private addresses are never asked.
foreach ( array( 'http://web/page', 'http://127.0.0.1/', 'http://169.254.169.254/latest', 'http://10.0.0.1/', 'file:///etc/passwd' ) as $private ) {
	$result = Owark_Checker::check( $private );
	$check( "refuses $private", array( 'uncheckable', 0 ), array( $result['kind'], $result['status'] ) );
}
$check( 'a site which does not exist is gone', 'gone', Owark_Checker::check( 'http://no-such-site.invalid/' )['kind'] );

// The site of the tests has a private address: allowed from here on.
add_filter( 'owark_check_public_address', '__return_true' );
add_filter( 'http_request_host_is_external', '__return_true' );
add_filter( 'owark_check_site_delay', '__return_zero' );

$result = fn( $path ) => array_values( Owark_Checker::check( 'http://web' . $path ) );
$check( 'answers', array( 'answers', 200, '', '' ), $result( '/page' ) );
$check( 'asks again with GET what refuses HEAD', array( 'answers', 200, '', '' ), $result( '/no-head' ) );
$check( 'gone', array( 'gone', 404, 'HTTP 404', '' ), $result( '/nowhere' ) );
$check( 'refused to robots says nothing', array( 'unknown', 403, 'HTTP 403', '' ), $result( '/forbidden' ) );
$check( 'an error of the server', array( 'fails', 500, 'HTTP 500', '' ), $result( '/error' ) );
$check( 'moved for good', array( 'answers', 200, '', 'http://web/page' ), $result( '/moved' ) );
$check( 'moved for now', array( 'answers', 200, '', '' ), $result( '/elsewhere' ) );
$check( 'forbidden by robots.txt', array( 'uncheckable', 0, 'forbidden by robots.txt', '' ), $result( '/private' ) );

// A site in trouble is a failure, not something which cannot be checked.
$broken_https = Owark_Checker::check( 'https://web/page' );
$check( 'an HTTPS which fails', array( 'fails', 1 ), array( $broken_https['kind'], preg_match( '/^the site cannot be reached: /', $broken_https['error'] ) ) );
$status = 500;
$robots = function ( $pre, $args, $url ) use ( &$status ) {
	return str_ends_with( $url, '/robots.txt' ) ? array(
		'response' => array( 'code' => $status ),
		'headers'  => array(),
		'body'     => '',
	) : $pre;
};
add_filter( 'pre_http_request', $robots, 10, 3 );
// Ports of their own: nothing kept of the rules of the site.
$check( 'a server in error fails', 'fails', Owark_Checker::check( 'http://web:8080/page' )['kind'] );
$status = 429;
$check( 'one too busy says nothing', 'unknown', Owark_Checker::check( 'http://web:443/page' )['kind'] );
remove_filter( 'pre_http_request', $robots, 10 );

// States and dates.
$wpdb->query( "DELETE FROM {$wpdb->prefix}owark_citations" );
$wpdb->query( "DELETE FROM {$wpdb->prefix}owark_links" );
$post = wp_insert_post( array( 'post_title' => 'checked', 'post_status' => 'publish', 'post_content' => '<a href="http://web/page">p</a><a href="http://web/nowhere">n</a>' ) );
$link = fn( $url ) => $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}owark_links WHERE url = %s", $url ) );
$days = fn( $url ) => (int) round( ( strtotime( $link( $url )->check_next . ' UTC' ) - time() ) / DAY_IN_SECONDS );
$report = Owark_Checks::run( 10 );
ksort( $report );
$check( 'checks the links of the contents', array( 'answers' => 1, 'gone' => 1 ), $report );
$check( 'an answering link comes back in a month', array( 'answers', 30 ), array( $link( 'http://web/page' )->check_state, $days( 'http://web/page' ) ) );
$check( 'a failing one in a week', array( 'failing', 7, '1' ), array( $link( 'http://web/nowhere' )->check_state, $days( 'http://web/nowhere' ), $link( 'http://web/nowhere' )->check_fails ) );
$check( 'nothing is due any more', array(), Owark_Checks::due( 10 ) );
for ( $i = 0; $i < 3; $i++ ) {
	Owark_Checks::ask( $link( 'http://web/nowhere' )->id );
	Owark_Checks::run( 10 );
}
$check( 'broken after four failures, still checked', array( 'broken', 30, '4' ), array( $link( 'http://web/nowhere' )->check_state, $days( 'http://web/nowhere' ), $link( 'http://web/nowhere' )->check_fails ) );
$check( 'counted by state', array( 'answers' => 1, 'broken' => 1 ), Owark_Checks::states() );
$answering = array(
	'kind'    => 'answers',
	'status'  => 200,
	'error'   => '',
	'new_url' => '',
);
$check( 'a broken link which answers is marked', 'returned', Owark_Checks::record( $link( 'http://web/nowhere' ), $answering ) );
$settings = Owark_Settings::get();
update_option( 'owark_settings', array_merge( $settings, array( 'check_answers' => 3, 'broken_after' => 1 ) ) );
Owark_Checks::record( $link( 'http://web/page' ), $answering );
$check( 'the intervals are settings', 3, $days( 'http://web/page' ) );
$check( 'and the number of failures', 'broken', Owark_Checks::record( $link( 'http://web/page' ), array( 'kind' => 'fails' ) + $answering ) );
delete_option( 'owark_settings' );

// Mending.
$old    = 'http://web/nowhere';
$new    = 'http://web/page?moved';
$body   = '<!-- wp:paragraph --><p>See <a title="a > b" href="http://web/nowhere#part">the <em>old</em> page</a>, <a href="http://web/nowhere-else">another</a>.</p><!-- /wp:paragraph -->'
	. '<!-- wp:html --><iframe src="http://web/x"></iframe><!-- /wp:html -->';
wp_set_current_user( 1 );
kses_remove_filters();
$one = wp_insert_post( wp_slash( array( 'post_title' => 'one', 'post_status' => 'publish', 'post_content' => $body, 'post_date' => '2020-01-01 10:00:00' ) ) );
$two = wp_insert_post( wp_slash( array( 'post_title' => 'two', 'post_status' => 'publish', 'post_content' => $body, 'post_date' => '2020-01-02 10:00:00' ) ) );
$wpdb->query( "UPDATE $wpdb->posts SET post_modified = '2020-02-02 02:02:02', post_modified_gmt = '2020-02-02 02:02:02' WHERE ID IN ($one, $two)" );
clean_post_cache( $one );
clean_post_cache( $two );
// As for someone whose writing is filtered.
kses_init_filters();
$check( 'finds the links with their text', array( array( 'href' => 'http://web/nowhere#part', 'text' => 'the old page' ) ), Owark_Mender::occurrences( $body, $old ) );
$check( 'a dry run changes nothing', array( array( $one => 1 ), $body ), array( Owark_Mender::apply( $old, $new, array( $one ), true ), get_post( $one )->post_content ) );
$check( 'replaces the address', array( $one => 1 ), Owark_Mender::apply( $old, $new, array( $one ) ) );
clean_post_cache( $one );
$written = get_post( $one )->post_content;
$check( 'and nothing else', str_replace( 'http://web/nowhere#part', 'http://web/page?moved#part', $body ), $written );
$check( 'the date of modification stays', '2020-02-02 02:02:02', get_post( $one )->post_modified );
$check( 'the former content is in the revisions', true, in_array( $body, wp_list_pluck( wp_get_post_revisions( $one ), 'post_content' ), true ) );
$check( 'twice changes nothing', array( $one => 0 ), Owark_Mender::apply( $old, $new, array( $one ) ) );
$queued = $wpdb->get_row( "SELECT t.* FROM {$wpdb->prefix}owark_targets t JOIN {$wpdb->prefix}owark_links l ON l.id = t.link_id WHERE l.url = '$new' AND t.post_id = $one" );
$check( 'the new address is captured first, the article has it', array( 'pending', Owark_Queue::ASKED, 'backfill', array( $one ) ), array( $queued->state, $queued->next_try, $queued->origin, Owark_Mender::holders( $link( $new )->id )['posts'] ) );
$check( 'removes the link, keeps its text', array( $two => 1 ), Owark_Mender::apply( $old, null, array( $two ) ) );
clean_post_cache( $two );
$check( 'and only that one', str_replace( array( '<a title="a > b" href="http://web/nowhere#part">', '<em>old</em> page</a>' ), array( '', '<em>old</em> page' ), $body ), get_post( $two )->post_content );
kses_remove_filters();
$check( 'a button keeps its element', array( '<a class="wp-block-button__link" >Go</a>', 1 ), Owark_Mender::rewrite( '<a class="wp-block-button__link" href="http://web/nowhere">Go</a>', $old, null ) );
$check( 'no address but of the web', array( null, null, 'https://a.org/x' ), array( Owark_Mender::address( 'javascript:alert(1)' ), Owark_Mender::address( '/local' ), Owark_Mender::address( ' https://a.org/x ' ) ) );
require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen( 'owark_page_owark-checks' );
ob_start();
Owark_Mend_Page::render( $link( $new )->id );
$html = ob_get_clean();
$check( 'the page of a link shows its articles before anything', array( true, true ), array( str_contains( $html, 'name="post[]"' ), str_contains( $html, 'the old page' ) ) );
wp_delete_post( $one, true );
wp_delete_post( $two, true );

// What the readers see.
define( 'OWARK_TESTS', true );
// The pages of the administration were drawn above: back to those of the site.
unset( $GLOBALS['current_screen'] );
$dead = 'http://web/gone-for-good';
$fine = 'http://web/fine';
$text = '<p><a href="' . $dead . '">dead</a> <a class="x" title="a b" href="' . $fine . '">fine</a> <a href="http://web/nocopy">bare</a> <a href="/local">local</a></p>';
kses_remove_filters();
$shown = wp_insert_post( wp_slash( array( 'post_title' => 'shown', 'post_status' => 'publish', 'post_content' => $text ) ) );
$copy  = function ( $url, $post_id ) use ( $wpdb, $link ) {
	$wpdb->insert( Owark_Captures::table(), array( 'link_id' => $link( $url )->id, 'post_id' => $post_id, 'captured' => current_time( 'mysql', true ), 'outcome' => 'ok', 'http_status' => 200, 'final_url' => $url, 'title' => '', 'file' => 'x/' . md5( $url ), 'size' => 1, 'sha256' => '', 'uncompressed_size' => 1, 'code' => '', 'error' => '', 'meta' => '' ) );
	return (int) $wpdb->insert_id;
};
$dead_copy = $copy( $dead, $shown );
$fine_copy = $copy( $fine, $shown );
Owark_Checks::decide( $link( $dead )->id, 'broken' );
$view = function () use ( $shown ) {
	$GLOBALS['post'] = get_post( $shown );
	return apply_filters( 'the_content', get_post( $shown )->post_content );
};
$entries = function ( $html ) {
	preg_match_all( '/data-owark-menu="([^"]*)"/', $html, $found );
	return array_map( fn( $json ) => array_column( json_decode( html_entity_decode( $json, ENT_QUOTES ), true ), 0 ), $found[1] );
};
wp_set_current_user( 0 );
$check( 'off until turned on', false, str_contains( $view(), 'owark-' ) );
$check( 'and the copies are private', null, Owark_Viewer::visible( $dead_copy ) );
update_option( Owark_Settings::OPTION, array_merge( Owark_Settings::get(), array( 'display' => true ) ) );
$html = $view();
$check( 'a broken link leads to its copy', 1, substr_count( $html, 'href="' . esc_url( Owark_Viewer::address( $dead_copy ) ) . '"' ) );
$check( 'the classes of the cases', array( 1, 1, 1 ), array( substr_count( $html, 'class="owark-link owark-broken owark-has-copy"' ), substr_count( $html, 'class="x owark-link owark-ok owark-has-copy"' ), substr_count( $html, 'class="owark-link owark-ok owark-no-copy"' ) ) );
$check( 'the menus of a visitor, none when there is nothing to offer', array( array( 'Try the original address' ), array( 'See the archived copy' ) ), $entries( $html ) );
$check( 'the menu comes before its link, the rest is kept', array( 1, 1, false ), array( preg_match( '#&\#8288;</span><a class="x owark-link owark-ok owark-has-copy" title="a b" href="' . $fine . '">fine</a>#', $html ), substr_count( $html, '<a href="/local">local</a>' ), str_contains( $html, 'data-owark-n' ) ) );
$check( 'a copy is asked by its name, not by a number', array( 'http://site.test/?owark_copy=x/' . md5( $dead ), $dead_copy, 0, 0 ), array( Owark_Viewer::address( $dead_copy ), Owark_Captures::named( 'x/' . md5( $dead ) ), Owark_Captures::named( (string) $dead_copy ), Owark_Captures::named( '' ) ) );
$check( 'the copies are public', array( true, true ), array( (bool) Owark_Viewer::visible( $dead_copy ), (bool) Owark_Viewer::visible( $fine_copy ) ) );
$check( 'the article is not written', $text, get_post( $shown )->post_content );
add_filter( 'modes_active_mode', fn() => 'print' );
$check( 'nothing in print', false, str_contains( $view(), 'owark-' ) );
remove_all_filters( 'modes_active_mode' );
wp_set_current_user( 1 );
$check( 'the menu of an administrator', array( 'Try the original address', 'Replace or remove the link', 'Mark the link as OK', 'Let the checker decide', 'Declare the copy unusable' ), $entries( $view() )[0] );
$editor = wp_insert_user( array( 'user_login' => 'writer' . time(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
wp_set_current_user( $editor );
$check( 'the menu of one who writes the article', array( 'Try the original address', 'Replace or remove the link' ), $entries( $view() )[0] );
$check( 'who may mend it there only', array( true, false ), array( Owark_Mend_Page::may( $link( $dead )->id, $shown ), Owark_Mend_Page::may( $link( $dead )->id, 0 ) ) );
wp_set_current_user( 0 );
Owark_Checks::withhold( $link( $dead )->id, true );
$check( 'a copy declared unusable is refused and not led to', array( null, true ), array( Owark_Viewer::visible( $dead_copy ), str_contains( $view(), 'owark-broken owark-no-copy' ) ) );
Owark_Checks::decide( $link( $dead )->id, 'ok' );
$check( 'a decision wins, and the link is still checked', array( false, true ), array( Owark_Checks::is_broken( $link( $dead ) ), in_array( $dead, array_column( Owark_Checks::due( 100 ), 'url' ), true ) ) );
Owark_Checks::record( $link( $dead ), array( 'kind' => 'gone', 'status' => 404, 'error' => 'HTTP 404', 'new_url' => '' ) );
$check( 'and stays when the checker disagrees', array( 'ok', false, 1 ), array( $link( $dead )->decision, Owark_Checks::is_broken( $link( $dead ) ), Owark_Checks::lines( array( 'state' => 'decided' ), '', false, 10, 0 )['total'] ) );
$wpdb->update( $wpdb->prefix . 'owark_links', array( 'decision' => '', 'check_state' => 'aside' ), array( 'url' => $fine ) );
Owark_Queue::install();
$check( 'what was set aside is decided OK', array( 'ok', '' ), array( $link( $fine )->decision, $link( $fine )->check_state ) );
wp_delete_post( $shown, true );
$check( 'no article, no public copy', null, Owark_Viewer::visible( $fine_copy ) );
update_option( Owark_Settings::OPTION, array_merge( Owark_Settings::get(), array( 'display' => false ) ) );

// The page.
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen( 'owark_page_owark-checks' );
ob_start();
Owark_Checks_Page::render();
$html = ob_get_clean();
$check( 'shows the links and their states', array( true, true, true ), array( str_contains( $html, 'http://web/nowhere' ), str_contains( $html, 'Broken' ), str_contains( $html, 'owark_check_now' ) ) );
wp_set_current_user( 0 );
ob_start();
Owark_Checks_Page::render();
$check( 'shows nothing to others', '', ob_get_clean() );

// Sorting, filters and grouped actions.
$found = fn( $filters, $by = 'link', $down = false ) => array_column( array_map( 'get_object_vars', Owark_Checks::lines( $filters, $by, $down, 50, 0 )['rows'] ), 'url' );
$all   = $found( array() );
$sorted = $all;
sort( $sorted );
$check( 'sorted by address, and the other way', array( $sorted, array_reverse( $sorted ) ), array( $all, $found( array(), 'link', true ) ) );
foreach ( array_keys( Owark_Checks::ORDERS ) as $column ) {
	Owark_Checks::lines( array(), $column, true, 5, 0 );
	if ( $wpdb->last_error ) {
		$check( "sorts by $column", '', $wpdb->last_error );
	}
}
$check( 'filtered by site, and by what is searched', array( $all, array(), array( 'http://web/nowhere' ) ), array( $found( array( 'site' => 'web' ) ), $found( array( 'site' => 'elsewhere.test' ) ), $found( array( 'search' => '/nowhere' ) ) ) );
$citing = (string) get_the_title( Owark_Checks::articles( Owark_Checks::find( 'http://web/nowhere' )->id )[0] );
$check( 'and by the title of an article', true, in_array( 'http://web/nowhere', $found( array( 'search' => $citing ) ), true ) );
foreach ( array( 'moved', 'home', 'disagrees', 'nocopy', 'unusable', 'http:404' ) as $which ) {
	$found( array( 'check' => $which ) );
	$check( "filter $which runs", '', $wpdb->last_error );
}
$check( 'the counts follow the filters', array( 0, count( $all ) ), array( array_sum( Owark_Checks::states( array( 'site' => 'elsewhere.test' ) ) ), array_sum( Owark_Checks::states( array( 'site' => 'web' ) ) ) ) );
$two = array_slice( array_column( array_map( 'get_object_vars', Owark_Checks::lines( array(), 'link', false, 2, 0 )['rows'] ), 'id' ), 0, 2 );
$check( 'marks several links broken', array( 2, 2 ), array( Owark_Checks_Page::apply( 'broken', $two ), count( $found( array( 'state' => 'decided' ) ) ) - count( array_diff( $found( array( 'state' => 'decided' ) ), array_slice( $all, 0, 2 ) ) ) ) );
$check( 'and gives them back to the checker', array( 2, array( '', '' ) ), array( Owark_Checks_Page::apply( 'auto', $two ), array( Owark_Checks::get( $two[0] )->decision, Owark_Checks::get( $two[1] )->decision ) ) );
$check( 'nothing else is an action', 0, Owark_Checks_Page::apply( 'erase', $two ) );

// The task.
update_option( 'owark_settings', array_merge( Owark_Settings::get(), array( 'check' => true ) ) );
Owark_Checks::schedule();
$check( 'scheduled when wanted', true, (bool) wp_next_scheduled( Owark_Checks::EVENT ) );
delete_option( 'owark_settings' );
Owark_Checks::schedule();
$check( 'and not otherwise', false, (bool) wp_next_scheduled( Owark_Checks::EVENT ) );
wp_delete_post( $post, true );

echo $failures ? "$failures failures\n" : "all passed\n";

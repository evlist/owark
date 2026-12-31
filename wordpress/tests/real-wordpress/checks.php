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
$kept = $link( 'http://web/page' );
Owark_Checks::set_aside( $kept->id );
$check( 'what is set aside is not checked', array( 'aside', false ), array( Owark_Checks::get( $kept->id )->check_state, in_array( $kept->url, array_column( Owark_Checks::due( 100 ), 'url' ), true ) ) );
Owark_Checks::ask( $kept->id );
$check( 'until asked again', array( '', true ), array( Owark_Checks::get( $kept->id )->check_state, in_array( $kept->url, array_column( Owark_Checks::due( 100 ), 'url' ), true ) ) );
require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen( 'owark_page_owark-checks' );
ob_start();
Owark_Mend_Page::render( $link( $new )->id );
$html = ob_get_clean();
$check( 'the page of a link shows its articles before anything', array( true, true ), array( str_contains( $html, 'name="post[]"' ), str_contains( $html, 'the old page' ) ) );
wp_delete_post( $one, true );
wp_delete_post( $two, true );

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

// The task.
update_option( 'owark_settings', array_merge( Owark_Settings::get(), array( 'check' => true ) ) );
Owark_Checks::schedule();
$check( 'scheduled when wanted', true, (bool) wp_next_scheduled( Owark_Checks::EVENT ) );
delete_option( 'owark_settings' );
Owark_Checks::schedule();
$check( 'and not otherwise', false, (bool) wp_next_scheduled( Owark_Checks::EVENT ) );
wp_delete_post( $post, true );

echo $failures ? "$failures failures\n" : "all passed\n";

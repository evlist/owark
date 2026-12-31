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

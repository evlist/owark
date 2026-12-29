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
$link = function ( $url ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}owark_links WHERE url = %s", $url ) );
};
$last = function ( $url ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( "SELECT c.* FROM {$wpdb->prefix}owark_captures c JOIN {$wpdb->prefix}owark_links l ON l.id = c.link_id WHERE l.url = %s ORDER BY c.id DESC", $url ) );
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
$check( 'without service nothing is recorded', array( true, null, 'pending' ), array( '' !== $report['problem'], $last( 'http://web/page' ), $link( 'http://web/page' )->state ) );
delete_option( 'owark_settings' );

$report = Owark_Runner::run( 10 );
$check( 'captures what is due', array( 'ok' => 1, 'refused' => 2, 'error' => 1, 'skipped' => 0, 'problem' => '' ), $report );

$copy = $last( 'http://web/page' );
$check( 'records the capture, the title as the script of the page left it', array( 'ok', '200', 'changed', 'archived' ), array( $copy->outcome, $copy->http_status, $copy->title, $link( 'http://web/page' )->state ) );
$check( 'files are where they should', 1, preg_match( '#^web/page-[0-9a-f]{8}/\d{8}T\d{6}Z$#', $copy->file ) );
$root = Owark_Storage::root();
$gz   = file_get_contents( "$root/{$copy->file}.owark" );
$check( 'the page is kept compressed, as sent', array( $copy->sha256, (int) $copy->size ), array( hash( 'sha256', $gz ), strlen( $gz ) ) );
$meta = json_decode( gzdecode( file_get_contents( "$root/{$copy->file}.meta.owark" ) ), true );
$check( 'the metadata is beside and in the base', array( 'http://web/page', $meta ), array( $meta['requested'], json_decode( $copy->meta, true ) ) );
$check( 'direct access is refused', "Require all denied\n", file_get_contents( "$root/.htaccess" ) );
$html = Owark_Storage::read( $copy->file );
$check( 'the copy has the text and no script of the page', array( true, false, false ), array( str_contains( $html, 'Copied text' ), str_contains( $html, 'alert(1)' ), str_contains( $html, 'document.title' ) ) );

$later = $link( 'http://web/later' );
$check( 'comes back when told', array( 'pending', '1' ), array( $later->state, $later->attempts ) );
$check( 'not before the date given', true, strtotime( $later->next_try . ' UTC' ) > time() + 7000 );
$check( 'keeps all about the refusal', array( 'http.429', '7200' ), array( $last( 'http://web/later' )->code, json_decode( $last( 'http://web/later' )->meta )->refusal->retryAfter ) );
$check( 'a forbidden page is final', array( 'refused', 'robots.disallow', null ), array( $link( 'http://web/private' )->state, $last( 'http://web/private' )->code, $link( 'http://web/private' )->next_try ) );
$missing = $link( 'http://web/missing' );
$check( 'a failure is tried again', array( 'pending', '1', true ), array( $missing->state, $missing->attempts, null !== $missing->next_try ) );
$check( 'nothing is due any more', array(), Owark_Queue::due( 10 ) );

// Every copy is kept.
Owark_Queue::set_state( $link( 'http://web/page' )->id, 'pending', 0, null );
Owark_Runner::run( 10 );
$second = $last( 'http://web/page' );
$check( 'keeps both copies', array( true, true, true ), array( $second->file !== $copy->file, file_exists( "$root/{$copy->file}.owark" ), file_exists( "$root/{$second->file}.owark" ) ) );

// Who sees.
wp_set_current_user( 0 );
$check( 'anybody sees the copy of a cited link', true, null !== Owark_Viewer::visible( $copy->id ) );
wp_update_post( array( 'ID' => $post, 'post_status' => 'draft' ) );
$check( 'nobody once nothing cites it', null, Owark_Viewer::visible( $copy->id ) );
wp_set_current_user( 1 );
$check( 'except an administrator', true, null !== Owark_Viewer::visible( $copy->id ) );
$check( 'what was copied stays, the rest is forgotten', array( 'http://web/page' ), $wpdb->get_col( "SELECT url FROM {$wpdb->prefix}owark_links WHERE url LIKE 'http://web/%'" ) );
wp_update_post( array( 'ID' => $post, 'post_status' => 'publish' ) );
echo $failures ? "$failures failures\n" : "all passed\n";
echo 'first copy: ', (int) $copy->id, "\n";

<?php
/**
 * SPDX-FileCopyrightText: 2027 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Pages whose certificate cannot be verified, through the real service.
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
$last = function ( $url ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( "SELECT c.* FROM {$wpdb->prefix}owark_captures c JOIN {$wpdb->prefix}owark_links l ON l.id = c.link_id WHERE l.url = %s ORDER BY c.id DESC", $url ) );
};
$self  = 'https://web:8443/self';
$other = 'https://web/other';
$post  = wp_insert_post( array( 'post_title' => 'tls', 'post_status' => 'publish', 'post_content' => "<a href=\"$self\">a</a> <a href=\"$other\">b</a>" ) );

Owark_Runner::run( 30 );
$check( 'off by default: not copied', array( '', '' ), array( $last( $self )->file, $last( $other )->file ) );
$check( 'nor asked to the service', false, isset( Owark_Settings::get()['any_certificate'] ) && Owark_Settings::get()['any_certificate'] );

$settings = Owark_Settings::get();
update_option( 'owark_settings', array_merge( $settings, array( 'any_certificate' => true, 'display' => true ) ) );
foreach ( array( $self, $other ) as $url ) {
	Owark_Queue::capture_again( $last( $url )->link_id, $post );
}
Owark_Runner::run( 30 );
$mine     = $last( $self );
$doubtful = $last( $other );
$check( 'a self-signed certificate: copied, and said so', array( 'ok', (string) Owark_Captures::CERT_UNVERIFIED ), array( $mine->outcome, $mine->certificate ) );
$check( 'another name: copied, and doubtful', array( 'ok', (string) Owark_Captures::CERT_DOUBTFUL ), array( $doubtful->outcome, $doubtful->certificate ) );
$check( 'the metadata keeps why', array( true, true ), array( in_array( 'authority', json_decode( $mine->meta, true )['certificate']['problems'][0]['errors'], true ), in_array( 'name', json_decode( $doubtful->meta, true )['certificate']['problems'][0]['errors'], true ) ) );
$check( 'the page says it', true, str_contains( Owark_Viewer::page( Owark_Captures::get( $mine->id ), '' ), 'could not be verified' ) );

wp_set_current_user( 0 );
$check( 'a reader has the first, not the doubtful one', array( true, null, 0 ), array( null !== Owark_Viewer::visible( $mine->id ), Owark_Viewer::visible( $doubtful->id ), Owark_Captures::shown_copy( $doubtful->link_id, $post ) ) );
wp_set_current_user( 1 );
$check( 'an administrator sees it', true, null !== Owark_Viewer::visible( $doubtful->id ) );
defined( 'OWARK_TESTS' ) || define( 'OWARK_TESTS', true );
$GLOBALS['post'] = get_post( $post );
$shown           = apply_filters( 'the_content', get_post( $post )->post_content );
$check( 'with its menu to judge it', array( true, true ), array( str_contains( $shown, 'See the doubtful copy' ), str_contains( $shown, 'Validate the doubtful copy' ) ) );
wp_set_current_user( 0 );
$check( 'which a reader has not', false, str_contains( apply_filters( 'the_content', get_post( $post )->post_content ), 'doubtful' ) );
wp_set_current_user( 1 );
$check( 'it is listed', array( (int) $doubtful->id ), array_map( fn( $c ) => (int) $c->id, Owark_Captures::doubtful() ) );
$listed = fn( $which ) => array_column( array_map( 'get_object_vars', Owark_Listing::rows( array( 'check' => $which ), '', false, 50, 0 ) ), 'url' );
$check( 'and found by the filters', array( array( $other ), array( $self ) ), array( $listed( 'doubtful' ), $listed( 'unverified' ) ) );

$check( 'validating gives it to the readers, once', array( true, false, false ), array( Owark_Captures::validate( $doubtful->id ), Owark_Captures::validate( $doubtful->id ), Owark_Captures::validate( $mine->id ) ) );
wp_set_current_user( 0 );
$check( 'they see it then', array( true, (int) $doubtful->id ), array( null !== Owark_Viewer::visible( $doubtful->id ), Owark_Captures::shown_copy( $doubtful->link_id, $post ) ) );

$file = Owark_Storage::root() . "/{$mine->file}.owark";
$check( 'a copy can be erased alone', array( true, true, false, '', true ), array( is_file( $file ), Owark_Captures::erase( $mine->id ), is_file( $file ), $last( $self )->file, is_file( Owark_Storage::root() . "/{$doubtful->file}.owark" ) ) );

update_option( 'owark_settings', $settings );
wp_delete_post( $post, true );
echo $failures ? "$failures failures\n" : "all passed\n";

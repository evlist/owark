<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Shows a copy. Nothing in it may run or act: it is what a third party wrote,
 * served from the address of the site.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * Answers ?owark_copy=<name of the copy>: a number would invite to count.
 */
class Owark_Viewer {

	const PARAMETER = 'owark_copy';

	/**
	 * No script, no form, no request outside: only what the copy holds.
	 */
	const POLICY = "sandbox allow-top-navigation-by-user-activation; default-src 'none'; img-src data:; style-src 'unsafe-inline' data:; font-src data:; media-src data:; frame-src data:; form-action 'none'; base-uri 'none'";

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
	}

	/**
	 * Address of a copy.
	 *
	 * @param int $id Capture.
	 * @return string
	 */
	public static function address( $id ) {
		$capture = Owark_Captures::get( (int) $id );
		return add_query_arg( self::PARAMETER, $capture ? $capture->file : '', home_url( '/' ) );
	}

	/**
	 * The capture that may be shown: to an administrator; to everybody once the
	 * links are shown with their copies, unless the copy was declared unusable or
	 * no article cites the link any more, or the copy is doubtful.
	 *
	 * @param int $id Capture.
	 * @return object|null
	 */
	public static function visible( $id ) {
		$capture = Owark_Captures::get( $id );
		if ( ! $capture || '' === $capture->file ) {
			return null;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return $capture;
		}
		if ( ! Owark_Settings::get()['display'] || Owark_Captures::CERT_DOUBTFUL === (int) $capture->certificate || Owark_Captures::UNUSABLE === (int) $capture->quality ) {
			return null;
		}
		$link = Owark_Checks::get( $capture->link_id );
		return $link && ! $link->no_copy && Owark_Checks::articles( $link->id ) ? $capture : null;
	}

	/**
	 * The page sent: the copy, and where it comes from.
	 *
	 * @param object $capture Row of the capture.
	 * @param string $html    Content of the copy.
	 * @return string
	 */
	public static function page( $capture, $html ) {
		$notice = sprintf(
			/* translators: 1: address, 2: date. */
			esc_html__( 'Copy of %1$s made on %2$s.', 'owark' ),
			'<a style="color:#9cf" href="' . esc_url( $capture->url ) . '">' . esc_html( $capture->url ) . '</a>',
			esc_html( mysql2date( get_option( 'date_format' ), $capture->captured ) )
		);
		if ( Owark_Captures::CERT_DOUBTFUL === (int) $capture->certificate ) {
			$notice .= ' <strong>' . esc_html__( 'Doubtful: the certificate was for another name. Readers do not see this copy.', 'owark' ) . '</strong>';
		} elseif ( Owark_Captures::CERT_VERIFIED !== (int) $capture->certificate ) {
			$notice .= ' <strong>' . esc_html__( 'The certificate of the site could not be verified.', 'owark' ) . '</strong>';
		}
		if ( Owark_Captures::UNUSABLE === (int) $capture->quality ) {
			$notice .= ' <strong>' . esc_html__( 'Declared unusable: readers do not see this copy.', 'owark' ) . '</strong>';
		}
		// At the end, where the parser puts it in the body whatever the page.
		return $html . '<div style="all:initial;display:block;position:fixed;left:0;right:0;bottom:0;z-index:2147483647;padding:8px 12px;background:#222;color:#fff;font:14px sans-serif;overflow-wrap:anywhere">' . $notice . '</div>';
	}

	/**
	 * Sends a copy when one is asked.
	 */
	public static function serve() {
		$name = filter_input( INPUT_GET, self::PARAMETER );
		if ( null === $name ) {
			return;
		}
		$capture = self::visible( Owark_Captures::named( (string) $name ) );
		$html    = $capture ? Owark_Storage::read( $capture->file ) : null;
		$pdf     = $capture && null === $html ? Owark_Storage::document( $capture->file ) : null;
		if ( null !== $pdf ) {
			// The viewer of the browser shows it: a sandbox would stop that.
			status_header( 200 );
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: inline; filename="copy.pdf"' );
			header( 'Content-Length: ' . strlen( $pdf ) );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'X-Robots-Tag: noindex, noarchive' );
			header( 'Referrer-Policy: no-referrer' );
			echo $pdf;
			exit;
		}
		if ( null === $html ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Security-Policy: ' . self::POLICY );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, noarchive' );
		header( 'Referrer-Policy: no-referrer' );
		// The copy is HTML as a third party wrote it: the policy above is what holds it.
		echo self::page( $capture, $html );
		exit;
	}
}

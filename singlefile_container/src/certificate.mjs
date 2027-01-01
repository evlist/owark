// SPDX-FileCopyrightText: 2027 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// What is wrong with the certificates of the hosts of a page taken without
// verification. A browser names one error only: each host is asked again here.

import { isIP } from 'node:net';
import { checkServerIdentity, connect } from 'node:tls';

const TIMEOUT = 10_000;
// A page does not get to make us open connections without end.
const MAX_HOSTS = 40;

/** Whether an error says that a certificate was not accepted; a revoked one stays refused. */
export const isCertificateError = ( message ) => /ERR_CERT_|certificate|altnames/i.test( message ) && ! /REVOKED|revoked/.test( message );

const names = ( cert ) => String( cert.subjectaltname ?? '' ).split( ', ' ).filter( Boolean ).map( ( name ) => name.replace( /^(DNS|IP Address):/, '' ) ).slice( 0, 20 );
const one = ( value ) => ( value ? String( value.CN ?? value.O ?? '' ).slice( 0, 200 ) : '' );
const isoDate = ( text ) => ( Number.isNaN( Date.parse( text ) ) ? null : new Date( text ).toISOString() );

/**
 * The certificate one host presents, and what is wrong with it.
 *
 * @param {URL} url Any address of the host.
 * @returns {Promise<object|null>} Null when nothing is wrong.
 */
export function inspect( url ) {
	const host = url.hostname.replace( /^\[|\]$/g, '' );
	const port = Number( url.port ) || 443;
	return new Promise( ( resolve ) => {
		const socket = connect( { host, port, rejectUnauthorized: false, ...( ! isIP( host ) && { servername: host } ) } );
		const done = ( result ) => {
			socket.destroy();
			resolve( result );
		};
		socket.setTimeout( TIMEOUT, () => done( { host: url.host, errors: [ 'unchecked' ] } ) );
		socket.once( 'error', () => done( { host: url.host, errors: [ 'unchecked' ] } ) );
		socket.once( 'secureConnect', () => {
			const cert = socket.getPeerCertificate();
			const wrong = socket.authorized ? '' : String( socket.authorizationError?.code ?? socket.authorizationError );
			const errors = [];
			if ( checkServerIdentity( host, cert ) ) {
				errors.push( 'name' );
			}
			if ( Date.parse( cert.valid_to ) < Date.now() || Date.parse( cert.valid_from ) > Date.now() || /EXPIRED|NOT_YET_VALID/.test( wrong ) ) {
				errors.push( 'expired' );
			}
			if ( wrong === 'CERT_REVOKED' ) {
				errors.push( 'revoked' );
			} else if ( wrong && ! /ALTNAME|EXPIRED|NOT_YET_VALID/.test( wrong ) ) {
				errors.push( 'authority' );
			}
			done( errors.length ? {
				host: url.host,
				errors,
				subject: one( cert.subject ),
				issuer: one( cert.issuer ),
				names: names( cert ),
				valid_from: isoDate( cert.valid_from ),
				valid_to: isoDate( cert.valid_to ),
			} : null );
		} );
	} );
}

/**
 * What the metadata keeps. Doubtful: a certificate for another name, or one which
 * could not be looked at.
 *
 * @param {Iterable<string>} addresses What was asked of the network.
 */
export async function certificates( addresses ) {
	const hosts = new Map();
	for ( const address of addresses ) {
		const url = URL.canParse( address ) ? new URL( address ) : null;
		if ( url?.protocol === 'https:' && ! hosts.has( url.host ) && hosts.size < MAX_HOSTS ) {
			hosts.set( url.host, url );
		}
	}
	const problems = ( await Promise.all( [ ...hosts.values() ].map( inspect ) ) ).filter( Boolean );
	return { doubtful: problems.some( ( p ) => p.errors.includes( 'name' ) || p.errors.includes( 'unchecked' ) ), problems };
}

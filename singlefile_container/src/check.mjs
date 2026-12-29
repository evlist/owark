// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// Run in the deployed container: the proof that its network is isolated.

import { createConnection } from 'node:net';

const TIMEOUT = 5000;

/** Whether a connection opens. Refused and unanswered are the same: not reached. */
function opens( host, port ) {
	return new Promise( ( resolve ) => {
		const socket = createConnection( { host, port, timeout: TIMEOUT } );
		const end = ( result ) => {
			socket.destroy();
			resolve( result );
		};
		socket.on( 'connect', () => end( true ) );
		socket.on( 'error', () => end( false ) );
		socket.on( 'timeout', () => end( false ) );
	} );
}

const list = ( text ) => ( text ?? '' ).split( /[\s,]+/ ).filter( Boolean );

/** An address as host:port, IPv6 between brackets. */
function target( text ) {
	const found = text.match( /^(?:\[([^\]]+)\]|([^:[\]]+)):(\d{1,5})$/ );
	if ( ! found || Number( found[ 3 ] ) > 65535 ) {
		throw new Error( `not host:port: ${ text }` );
	}
	return [ found[ 1 ] ?? found[ 2 ], Number( found[ 3 ] ) ];
}

async function answers( url ) {
	try {
		await fetch( url, { signal: AbortSignal.timeout( 3 * TIMEOUT ), redirect: 'manual' } );
		return true;
	} catch {
		return false;
	}
}

/**
 * @param {object}   lists
 * @param {string}   lists.blocked host:port which must not be reached, separated by commas or spaces.
 * @param {string}   lists.allowed URLs which must answer.
 * @param {Function} print         Takes a line of the report.
 * @returns {Promise<boolean>} Whether all is as it should.
 */
export async function check( { blocked, allowed }, print = console.log ) {
	const closed = list( blocked ).map( ( text ) => [ text, target( text ) ] );
	const open = list( allowed );
	// Nothing tried would look like a success.
	if ( ! closed.length || ! open.length ) {
		throw new Error( 'set OWARK_CHECK_BLOCKED and OWARK_CHECK_ALLOWED' );
	}
	const results = await Promise.all( [
		...closed.map( async ( [ text, [ host, port ] ] ) => [ ! await opens( host, port ), `not reached: ${ text }` ] ),
		...open.map( async ( url ) => [ await answers( url ), `answers: ${ url }` ] ),
	] );
	for ( const [ good, what ] of results ) {
		print( `${ good ? 'ok  ' : 'FAIL' } ${ what }` );
	}
	return results.every( ( [ good ] ) => good );
}

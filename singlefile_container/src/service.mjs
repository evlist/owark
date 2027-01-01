// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// HTTP on a Unix socket: POST /capture, GET /capture/<ticket> and GET /health. No
// port is opened.

import { randomUUID } from 'node:crypto';
import { chmod, chown, lstat, unlink } from 'node:fs/promises';
import { createConnection } from 'node:net';
import { createServer } from 'node:http';
import { archive, outcome } from './archive.mjs';
import { capture as realCapture } from './capture.mjs';
import { createQueue, QueueFull } from './queue.mjs';

const MAX_BODY = 16 * 1024;
const BUSY_RETRY_SECONDS = 60;
// The longest one answer may be waited for, with a ticket.
const MAX_WAIT = 60;

export const SERVICE_DEFAULTS = {
	socket: '/run/owark/owark.sock',
	socketMode: 0o660,
	socketGroup: null,
	queue: 10,
	siteDelay: 10_000,
	// How long a ticket nobody asks about is kept.
	ticketExpiry: 60_000,
	// What the supervisor says; 'frozen' turns the captures away.
	state: { status: 'ok' },
	// Called by POST /update, when there is a supervisor.
	update: null,
	// One line when a capture starts, and one when it ends.
	log: ( line ) => console.error( line ),
};

class Frozen extends Error {}

/** An address as it is written in the log: no password, on one line. */
function shown( address ) {
	const url = new URL( address );
	url.username = '';
	url.password = '';
	return url.href;
}

const megabytes = ( bytes ) => `${ ( bytes / 1e6 ).toFixed( 1 ) } MB`;

/** What the log says of a capture which has ended. */
function summary( { meta, files }, milliseconds ) {
	const size = Object.values( files ).reduce( ( sum, content ) => sum + content.length, 0 );
	const reason = meta.refusal?.reason ?? meta.error;
	return [
		outcome( meta ),
		meta.certificate && `certificate not verified${ meta.certificate.doubtful ? ', doubtful' : '' }`,
		meta.status && `HTTP ${ meta.status }`,
		reason && JSON.stringify( reason ),
		size && megabytes( size ),
		`${ ( milliseconds / 1000 ).toFixed( 1 ) } s`,
		`heap ${ megabytes( process.memoryUsage().heapUsed ) }`,
	].filter( Boolean ).join( ', ' );
}

class HttpError extends Error {
	constructor( status, message, headers = {} ) {
		super( message );
		this.status = status;
		this.headers = headers;
	}
}

function send( response, status, body, headers = {} ) {
	response.writeHead( status, { 'Content-Type': 'application/json', ...headers } );
	response.end( JSON.stringify( body ) + '\n' );
}

async function readRequest( request ) {
	const chunks = [];
	let size = 0;
	for await ( const chunk of request ) {
		size += chunk.length;
		// The rest is read and dropped, so that the answer reaches the caller.
		if ( size <= MAX_BODY ) {
			chunks.push( chunk );
		}
	}
	if ( size > MAX_BODY ) {
		throw new HttpError( 413, 'the request is too large' );
	}
	let body;
	try {
		body = JSON.parse( Buffer.concat( chunks ).toString( 'utf8' ) );
	} catch {
		throw new HttpError( 400, 'the body is not JSON' );
	}
	const { url, screenshot = false, gzip = false, thumbnail = false, anyCertificate = false, wait = null, ...others } = body ?? {};
	if ( typeof url !== 'string' || ! URL.canParse( url ) ) {
		throw new HttpError( 400, 'url must be an address' );
	}
	if ( typeof screenshot !== 'boolean' ) {
		throw new HttpError( 400, 'screenshot must be true or false' );
	}
	if ( typeof gzip !== 'boolean' ) {
		throw new HttpError( 400, 'gzip must be true or false' );
	}
	if ( typeof thumbnail !== 'boolean' ) {
		throw new HttpError( 400, 'thumbnail must be true or false' );
	}
	if ( typeof anyCertificate !== 'boolean' ) {
		throw new HttpError( 400, 'anyCertificate must be true or false' );
	}
	if ( wait !== null && ! ( Number.isInteger( wait ) && wait >= 1 && wait <= MAX_WAIT ) ) {
		throw new HttpError( 400, `wait must be a number of seconds, 1 to ${ MAX_WAIT }` );
	}
	if ( Object.keys( others ).length ) {
		throw new HttpError( 400, `unknown field: ${ Object.keys( others )[ 0 ] }` );
	}
	return { url, screenshot, gzip, thumbnail, anyCertificate, wait };
}

/** Removes a socket left by a service that was killed, and nothing else. */
async function removeStaleSocket( path ) {
	const found = await lstat( path ).catch( () => null );
	if ( ! found ) {
		return;
	}
	if ( ! found.isSocket() ) {
		throw new Error( `${ path } exists and is not a socket` );
	}
	const answered = await new Promise( ( resolve ) => {
		const client = createConnection( path );
		client.on( 'connect', () => resolve( true ) );
		client.on( 'error', () => resolve( false ) );
		client.on( 'close', () => client.destroy() );
		client.on( 'connect', () => client.end() );
	} );
	if ( answered ) {
		throw new Error( `another service listens on ${ path }` );
	}
	await unlink( path );
}

/**
 * Starts the service.
 *
 * @param {object}   options See SERVICE_DEFAULTS, plus `capture`: the options of a capture.
 * @param {Function} capture Replaced by the tests.
 * @returns {Promise<{close: Function}>} Closing also stops the capture under way.
 */
export async function serve( options = {}, capture = realCapture ) {
	const settings = { ...SERVICE_DEFAULTS, ...options };
	const queue = createQueue( { length: settings.queue, siteDelay: settings.siteDelay } );
	const stop = new AbortController();
	let state = settings.state;
	const frozen = () => state.status === 'frozen';
	// The captures whose callers come back for them.
	const tickets = new Map();

	function deliver( response, { result, body } ) {
		response.writeHead( 200, {
			'Content-Type': 'application/x-tar',
			'Content-Length': body.length,
			'Owark-Result': outcome( result.meta ),
		} );
		response.end( body );
	}

	/** Answers about a ticket: the capture if it is there in time. */
	async function follow( response, ticket ) {
		clearTimeout( ticket.expiry );
		ticket.watchers++;
		response.once( 'close', () => {
			if ( --ticket.watchers === 0 && tickets.has( ticket.id ) ) {
				ticket.expiry = setTimeout( () => {
					tickets.delete( ticket.id );
					ticket.gone.abort( new Error( 'the caller went away' ) );
				}, settings.ticketExpiry );
			}
		} );
		let timer;
		const late = new Promise( ( resolve ) => {
			timer = setTimeout( resolve, ticket.wait * 1000, null );
		} );
		const settled = await Promise.race( [ ticket.done, late ] );
		clearTimeout( timer );
		if ( response.destroyed ) {
			return;
		}
		if ( ! settled ) {
			return send( response, 202, { ticket: ticket.id } );
		}
		tickets.delete( ticket.id );
		if ( settled.error ) {
			throw settled.error;
		}
		deliver( response, settled );
	}

	async function answer( request, response ) {
		if ( request.method === 'GET' && request.url === '/health' ) {
			return send( response, 200, { ...state, ...queue.state() } );
		}
		if ( request.url === '/update' && settings.update ) {
			if ( request.method !== 'POST' ) {
				throw new HttpError( 405, 'use POST', { Allow: 'POST' } );
			}
			settings.update();
			return send( response, 202, state );
		}
		const id = request.url.match( /^\/capture\/([0-9a-f-]+)$/ )?.[ 1 ];
		if ( id ) {
			if ( request.method !== 'GET' ) {
				throw new HttpError( 405, 'use GET', { Allow: 'GET' } );
			}
			const ticket = tickets.get( id );
			if ( ! ticket ) {
				throw new HttpError( 404, 'unknown ticket' );
			}
			return follow( response, ticket );
		}
		if ( request.url !== '/capture' ) {
			throw new HttpError( 404, 'not found' );
		}
		if ( request.method !== 'POST' ) {
			throw new HttpError( 405, 'use POST', { Allow: 'POST' } );
		}
		const gone = new AbortController();
		const left = () => response.writableFinished || gone.abort( new Error( 'the caller went away' ) );
		response.on( 'close', left );
		const { url, screenshot, gzip, thumbnail, anyCertificate, wait } = await readRequest( request );
		const { protocol, hostname } = new URL( url );
		const signal = AbortSignal.any( [ gone.signal, stop.signal ] );
		const site = protocol === 'file:' ? null : hostname;
		if ( frozen() ) {
			throw new Frozen();
		}
		const done = queue.add( site, signal, async () => {
			const address = shown( url );
			const started = Date.now();
			// Written before: a capture which takes the process down is named.
			settings.log( `capture ${ address }` );
			const result = await capture( url, { ...settings.capture, screenshot, gzip, thumbnail, anyCertificate, signal } );
			settings.log( `done ${ address }: ${ summary( result, Date.now() - started ) }` );
			return result;
		} ).then( async ( result ) => ( { result, body: await archive( result ) } ) );
		if ( wait === null ) {
			return deliver( response, await done );
		}
		// The caller may leave this request: the ticket says whether it is still there.
		response.off( 'close', left );
		const ticket = { id: randomUUID(), wait, gone, watchers: 0, done: done.catch( ( error ) => ( { error } ) ) };
		tickets.set( ticket.id, ticket );
		return follow( response, ticket );
	}

	const server = createServer( ( request, response ) => {
		answer( request, response ).catch( ( error ) => {
			if ( response.destroyed || response.headersSent ) {
				return response.destroy();
			}
			if ( error instanceof Frozen ) {
				return send( response, 503, state, { 'Retry-After': String( BUSY_RETRY_SECONDS ) } );
			}
			if ( error instanceof QueueFull ) {
				return send( response, 503, { error: error.message }, { 'Retry-After': String( BUSY_RETRY_SECONDS ) } );
			}
			if ( error instanceof HttpError ) {
				return send( response, error.status, { error: error.message }, error.headers );
			}
			console.error( error );
			send( response, 500, { error: 'internal error' } );
		} );
	} );

	await removeStaleSocket( settings.socket );
	await new Promise( ( resolve, reject ) => {
		server.once( 'error', reject );
		server.listen( settings.socket, resolve );
	} );
	// Who may call is told by the rights on the file.
	if ( settings.socketGroup !== null ) {
		await chown( settings.socket, -1, settings.socketGroup );
	}
	await chmod( settings.socket, settings.socketMode );

	return {
		/** Freezing turns away those who wait, and resolves when nothing runs. */
		async setState( next ) {
			state = next;
			if ( frozen() ) {
				queue.flush( new Frozen() );
				await queue.idle();
			}
		},

		close() {
			stop.abort( new Error( 'the service stops' ) );
			tickets.forEach( ( ticket ) => clearTimeout( ticket.expiry ) );
			return new Promise( ( resolve ) => {
				server.close( resolve );
				server.closeIdleConnections();
			} );
		},
	};
}

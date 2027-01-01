#!/usr/bin/env node
// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// capture [--screenshot] [--gzip] [--thumbnail] [--any-certificate] <url>   captures and writes a tar archive on standard output
// serve                          the service on a Unix socket
// request [--screenshot] [--gzip] [--thumbnail] [--any-certificate] <url>   the same as capture, asked to the running service
// health                         whether the running service answers
// update                         asks it to look for a newer Chromium now
// supervise                      as root: the service, kept up to date
// check                          whether the network reaches only what it should

import { parseArgs } from 'node:util';
import { archive, outcome } from './archive.mjs';
import { capture, DEFAULTS } from './capture.mjs';
import { check } from './check.mjs';
import { call } from './client.mjs';
import { serve, SERVICE_DEFAULTS } from './service.mjs';
import { supervise } from './supervisor.mjs';

const USAGE = `usage: capture [--screenshot] [--gzip] [--thumbnail] [--any-certificate] <url> > result.tar
       serve
       request [--screenshot] [--gzip] [--thumbnail] [--any-certificate] <url> > result.tar
       health
       update
       supervise
       check`;

// 3: the site says no, which is a result and not a failure.
const EXIT = { ok: 0, error: 1, refused: 3 };

function number( name, fallback, { minimum = 1, radix = 10 } = {} ) {
	const text = process.env[ name ];
	if ( ! text ) {
		return fallback;
	}
	const value = ( radix === 10 ? /^\d+$/ : /^[0-7]+$/ ).test( text ) ? parseInt( text, radix ) : NaN;
	if ( ! ( value >= minimum ) ) {
		throw new Error( `${ name } is not valid` );
	}
	return value;
}

function captureSettings() {
	return {
		fileRoot: process.env.OWARK_FILE_ROOT || '',
		width: number( 'OWARK_WIDTH', DEFAULTS.width ),
		height: number( 'OWARK_HEIGHT', DEFAULTS.height ),
		timeout: number( 'OWARK_TIMEOUT', DEFAULTS.timeout ),
		maxBytes: number( 'OWARK_MAX_BYTES', DEFAULTS.maxBytes ),
	};
}

const socket = process.env.OWARK_SOCKET || SERVICE_DEFAULTS.socket;

const commands = {
	async capture( url, { screenshot, gzip, thumbnail, 'any-certificate': anyCertificate } ) {
		const result = await capture( url, { ...captureSettings(), screenshot, gzip, thumbnail, anyCertificate } );
		process.stdout.write( await archive( result ) );
		if ( result.meta.error ) {
			console.error( result.meta.error );
		}
		return EXIT[ outcome( result.meta ) ];
	},

	async serve() {
		// The supervisor speaks to its child: frozen until it says otherwise.
		const supervised = process.env.OWARK_SUPERVISED === '1';
		const service = await serve( {
			socket,
			socketMode: number( 'OWARK_SOCKET_MODE', SERVICE_DEFAULTS.socketMode, { radix: 8 } ),
			socketGroup: number( 'OWARK_SOCKET_GID', SERVICE_DEFAULTS.socketGroup, { minimum: 0 } ),
			queue: number( 'OWARK_QUEUE', SERVICE_DEFAULTS.queue, { minimum: 0 } ),
			siteDelay: number( 'OWARK_SITE_DELAY', SERVICE_DEFAULTS.siteDelay, { minimum: 0 } ),
			capture: captureSettings(),
			...( supervised && {
				state: { status: 'frozen', reason: 'starting' },
				update: () => process.send( 'update' ),
			} ),
		} );
		if ( supervised ) {
			process.on( 'message', async ( { id, state } ) => {
				await service.setState( state );
				process.send( { done: id } );
			} );
			process.on( 'disconnect', () => process.exit( 1 ) );
			process.send( 'ready' );
		}
		console.error( `listening on ${ socket }` );
		for ( const signal of [ 'SIGTERM', 'SIGINT' ] ) {
			process.once( signal, () => service.close().then( () => process.exit( 0 ) ) );
		}
		return 0;
	},

	async supervise() {
		await supervise( {
			interval: number( 'OWARK_UPDATE_INTERVAL', 3600, { minimum: 60 } ) * 1000,
			socketGroup: number( 'OWARK_SOCKET_GID', null, { minimum: 0 } ),
		} );
		return 0;
	},

	async request( url, { screenshot, gzip, thumbnail, 'any-certificate': anyCertificate } ) {
		const { status, headers, body } = await call( socket, 'POST', '/capture', { url, screenshot, gzip, thumbnail, anyCertificate } );
		if ( status !== 200 ) {
			console.error( `${ status } ${ body.toString().trim() }` );
			return 1;
		}
		process.stdout.write( body );
		return EXIT[ headers[ 'owark-result' ] ] ?? 1;
	},

	async health() {
		const { status, body } = await call( socket, 'GET', '/health' );
		console.log( body.toString().trim() );
		return status === 200 ? 0 : 1;
	},

	async check() {
		return await check( {
			blocked: process.env.OWARK_CHECK_BLOCKED,
			allowed: process.env.OWARK_CHECK_ALLOWED,
		} ) ? 0 : 1;
	},

	async update() {
		const { status, body } = await call( socket, 'POST', '/update' );
		console.log( body.toString().trim() );
		return status === 202 ? 0 : 1;
	},
};

let command, url, flags;
try {
	const { values, positionals } = parseArgs( {
		options: { screenshot: { type: 'boolean', default: false }, gzip: { type: 'boolean', default: false }, thumbnail: { type: 'boolean', default: false }, 'any-certificate': { type: 'boolean', default: false } },
		allowPositionals: true,
	} );
	[ command, url ] = positionals;
	flags = values;
	const wanted = { capture: 2, request: 2, serve: 1, health: 1, update: 1, supervise: 1, check: 1 }[ command ];
	if ( positionals.length !== wanted ) {
		throw new Error( USAGE );
	}
	if ( wanted === 2 && process.stdout.isTTY ) {
		throw new Error( `The result is a tar archive, redirect it.\n${ USAGE }` );
	}
} catch ( error ) {
	console.error( error.message );
	process.exit( 2 );
}

try {
	process.exitCode = await commands[ command ]( url, flags );
} catch ( error ) {
	console.error( error.message );
	process.exitCode = 1;
}

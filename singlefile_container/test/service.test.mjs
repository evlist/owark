// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import { once } from 'node:events';
import { mkdtempSync, statSync, writeFileSync } from 'node:fs';
import { createServer, request } from 'node:http';
import { createServer as createSocketServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, describe, test } from 'node:test';
import { setTimeout as sleep } from 'node:timers/promises';
import { gunzipSync } from 'node:zlib';
import { call } from '../src/client.mjs';
import { serve } from '../src/service.mjs';

const cli = new URL( '../src/cli.mjs', import.meta.url ).pathname;
const newSocket = () => join( mkdtempSync( join( tmpdir(), 'socket-' ) ), 's' );
const untar = ( body, name ) => execFileSync( 'tar', [ '-xOf', '-', name ], { input: body } ).toString();
const post = ( socket, body ) => call( socket, 'POST', '/capture', body );

/** Sends a body as it is, which call() would turn into JSON. */
function raw( socketPath, body ) {
	return new Promise( ( resolve, reject ) => {
		const outgoing = request( { socketPath, method: 'POST', path: '/capture' }, ( response ) => {
			response.resume();
			response.on( 'end', () => resolve( response.statusCode ) );
		} );
		outgoing.on( 'error', reject );
		outgoing.end( body );
	} );
}

/** A capture that lasts until it is told to end. */
function fake() {
	const calls = [];
	const capture = ( url, options ) => new Promise( ( resolve ) => {
		const call = { url, options, at: Date.now() };
		call.end = () => resolve( { meta: { requested: url, error: null, refusal: null }, files: {} } );
		options.signal.addEventListener( 'abort', call.end );
		calls.push( call );
	} );
	const started = async ( count ) => {
		while ( calls.length < count ) {
			await sleep( 5 );
		}
	};
	return { calls, capture, started };
}

test( 'each capture is written in the log, when it starts and when it ends', async () => {
	const socket = newSocket();
	const lines = [];
	const capture = async ( url ) => ( {
		meta: { requested: url, status: 200, error: null, refusal: null },
		files: { 'page.html': Buffer.alloc( 2_000_000 ) },
	} );
	const service = await serve( { socket, siteDelay: 0, log: ( line ) => lines.push( line ) }, capture );
	await post( socket, { url: 'http://user:secret@example.org/a\nb' } );
	await service.close();
	assert.equal( lines.length, 2 );
	assert.equal( lines[ 0 ], 'capture http://example.org/ab' );
	assert.match( lines[ 1 ], /^done http:\/\/example\.org\/ab: ok, HTTP 200, 2\.0 MB, [\d.]+ s, heap [\d.]+ MB$/ );
} );

describe( 'the service', () => {
	let web, base, service, socket;

	before( async () => {
		web = createServer( ( q, response ) => {
			if ( q.url === '/robots.txt' ) {
				return response.end( 'User-agent: *\nDisallow: /no' );
			}
			response.writeHead( q.url === '/page' ? 200 : 404, { 'Content-Type': 'text/html' } );
			response.end( '<title>Page</title>hello' );
		} );
		await new Promise( ( resolve ) => web.listen( 0, '127.0.0.1', resolve ) );
		base = `http://127.0.0.1:${ web.address().port }`;
		socket = newSocket();
		service = await serve( { socket, siteDelay: 0 } );
	} );

	after( async () => {
		await service.close();
		web.close();
	} );

	test( 'returns a capture', async () => {
		const { status, headers, body } = await post( socket, { url: `${ base }/page` } );
		assert.equal( status, 200 );
		assert.equal( headers[ 'owark-result' ], 'ok' );
		assert.equal( JSON.parse( untar( body, 'meta.json' ) ).title, 'Page' );
		assert.match( untar( body, 'page.html' ), /hello/ );
	} );

	test( 'returns a screenshot when asked', async () => {
		const { body } = await post( socket, { url: `${ base }/page`, screenshot: true } );
		assert.match( untar( body, 'page.png' ).slice( 0, 8 ), /PNG/ );
	} );

	test( 'compresses the copy when asked', async () => {
		const { body } = await post( socket, { url: `${ base }/page`, gzip: true } );
		const meta = JSON.parse( untar( body, 'meta.json' ) );
		assert.deepEqual( Object.keys( meta.files ), [ 'page.html.gz' ] );
		const compressed = execFileSync( 'tar', [ '-xOf', '-', 'page.html.gz' ], { input: body } );
		const page = gunzipSync( compressed );
		assert.match( page.toString(), /hello/ );
		const hash = ( content ) => createHash( 'sha256' ).update( content ).digest( 'hex' );
		assert.deepEqual( meta.files[ 'page.html.gz' ], {
			size: compressed.length,
			sha256: hash( compressed ),
			uncompressed: { size: page.length, sha256: hash( page ) },
		} );
	} );

	test( 'tells a refusal and a failure', async () => {
		const refused = await post( socket, { url: `${ base }/no` } );
		assert.equal( refused.status, 200 );
		assert.equal( refused.headers[ 'owark-result' ], 'refused' );
		assert.equal( JSON.parse( untar( refused.body, 'meta.json' ) ).refusal.code, 'robots.disallow' );
		const failed = await post( socket, { url: `${ base }/missing` } );
		assert.equal( failed.headers[ 'owark-result' ], 'error' );
	} );

	test( 'keeps file: refused', async () => {
		const { body } = await post( socket, { url: 'file:///etc/hostname' } );
		assert.equal( JSON.parse( untar( body, 'meta.json' ) ).error, 'file: addresses are refused' );
	} );

	test( 'rejects wrong requests', async () => {
		for ( const body of [ 'x', 'null', '{}', '{"url":1}', '{"url":"nowhere"}', `{"url":"${ base }","screenshot":1}`, `{"url":"${ base }","gzip":"yes"}`, `{"url":"${ base }","fileRoot":"/"}` ] ) {
			assert.equal( await raw( socket, body ), 400, body );
		}
		assert.equal( await raw( socket, 'a'.repeat( 20_000 ) ), 413 );
		assert.equal( ( await call( socket, 'GET', '/capture' ) ).status, 405 );
		assert.equal( ( await call( socket, 'GET', '/' ) ).status, 404 );
	} );

	test( 'answers about its health', async () => {
		const { status, body } = await call( socket, 'GET', '/health' );
		assert.equal( status, 200 );
		assert.deepEqual( JSON.parse( body ), { status: 'ok', busy: false, waiting: 0 } );
	} );
} );

test( 'captures one at a time, and says when the queue is full', async () => {
	const { calls, capture, started } = fake();
	const socket = newSocket();
	const service = await serve( { socket, queue: 1, siteDelay: 0 }, capture );
	const first = post( socket, { url: 'http://a.test/' } );
	await started( 1 );
	const second = post( socket, { url: 'http://b.test/' } );
	while ( JSON.parse( ( await call( socket, 'GET', '/health' ) ).body ).waiting < 1 ) {
		await sleep( 5 );
	}
	const third = await post( socket, { url: 'http://c.test/' } );
	assert.equal( third.status, 503 );
	assert.equal( third.headers[ 'retry-after' ], '60' );
	assert.equal( calls.length, 1 );
	calls[ 0 ].end();
	await started( 2 );
	calls[ 1 ].end();
	assert.deepEqual( [ ( await first ).status, ( await second ).status ], [ 200, 200 ] );
	await service.close();
} );

test( 'spaces the requests to one site, without holding up the others', async () => {
	const { calls, capture, started } = fake();
	const socket = newSocket();
	const service = await serve( { socket, siteDelay: 400 }, capture );
	const answers = [];
	for ( const [ count, url ] of [ 'http://a.test/1', 'http://a.test/2', 'http://b.test/' ].entries() ) {
		answers.push( post( socket, { url } ) );
		while ( calls.length + JSON.parse( ( await call( socket, 'GET', '/health' ) ).body ).waiting < count + 1 ) {
			await sleep( 5 );
		}
	}
	calls[ 0 ].end();
	const end = Date.now();
	await started( 2 );
	assert.equal( calls[ 1 ].url, 'http://b.test/' );
	calls[ 1 ].end();
	await started( 3 );
	assert.equal( calls[ 2 ].url, 'http://a.test/2' );
	assert.ok( calls[ 2 ].at - end >= 395 );
	calls[ 2 ].end();
	await Promise.all( answers );
	await service.close();
} );

test( 'stops the capture of a caller that goes away', async () => {
	const { calls, capture, started } = fake();
	const socket = newSocket();
	const service = await serve( { socket, siteDelay: 0 }, capture );
	const outgoing = request( { socketPath: socket, method: 'POST', path: '/capture' } );
	outgoing.on( 'error', () => {} );
	outgoing.end( JSON.stringify( { url: 'http://a.test/' } ) );
	await started( 1 );
	outgoing.destroy();
	await once( calls[ 0 ].options.signal, 'abort' );
	const next = post( socket, { url: 'http://b.test/' } );
	await started( 2 );
	calls[ 1 ].end();
	assert.equal( ( await next ).status, 200 );
	await service.close();
} );

test( 'a real capture can be stopped', async () => {
	const { capture } = await import( '../src/capture.mjs' );
	// A server that never answers.
	const silent = createSocketServer( () => {} );
	await new Promise( ( resolve ) => silent.listen( 0, '127.0.0.1', resolve ) );
	const stop = new AbortController();
	setTimeout( () => stop.abort( new Error( 'stopped' ) ), 1000 );
	const start = Date.now();
	const { meta, files } = await capture( `http://127.0.0.1:${ silent.address().port }/`, { signal: stop.signal } );
	assert.equal( meta.error, 'stopped' );
	assert.deepEqual( files, {} );
	assert.ok( Date.now() - start < 10_000 );
	silent.close();
} );

test( 'takes the place of a socket left behind, not of anything else', async () => {
	const socket = newSocket();
	// A process killed without tidying up.
	const left = spawn( 'node', [ '-e', `require('net').createServer().listen(${ JSON.stringify( socket ) })` ] );
	while ( ! statSync( socket, { throwIfNoEntry: false } ) ) {
		await sleep( 10 );
	}
	left.kill( 'SIGKILL' );
	await once( left, 'exit' );
	const service = await serve( { socket } );
	await assert.rejects( serve( { socket } ), /another service/ );
	await service.close();
	writeFileSync( socket, 'data' );
	await assert.rejects( serve( { socket } ), /not a socket/ );
} );

test( 'gives the socket the rights asked for', async () => {
	const socket = newSocket();
	const service = await serve( { socket, socketGroup: process.getgid() } );
	const found = statSync( socket );
	assert.equal( found.mode & 0o777, 0o660 );
	assert.equal( found.gid, process.getgid() );
	await service.close();
} );

test( 'the commands serve, health and request work together', async () => {
	const env = { ...process.env, OWARK_SOCKET: newSocket() };
	const running = spawn( 'node', [ cli, 'serve' ], { env, stdio: [ 'ignore', 'ignore', 'pipe' ] } );
	await once( running.stderr, 'data' );
	assert.match( execFileSync( 'node', [ cli, 'health' ], { env } ).toString(), /"ok"/ );
	const asked = spawn( 'node', [ cli, 'request', 'data:,x' ], { env, stdio: [ 'ignore', 'pipe', 'ignore' ] } );
	const chunks = [];
	asked.stdout.on( 'data', ( chunk ) => chunks.push( chunk ) );
	const [ code ] = await once( asked, 'close' );
	assert.equal( code, 1 );
	assert.match( untar( Buffer.concat( chunks ), 'meta.json' ), /data: addresses are refused/ );
	running.kill( 'SIGTERM' );
	assert.equal( ( await once( running, 'exit' ) )[ 0 ], 0 );
} );

test( 'a caller which will not wait gets a ticket, and keeps its place', async () => {
	const socket = newSocket();
	const { calls, capture, started } = fake();
	const service = await serve( { socket, siteDelay: 0, log: () => {} }, capture );
	const first = post( socket, { url: 'http://a.example/1' } );
	await started( 1 );
	const waiting = await post( socket, { url: 'http://b.example/2', wait: 1 } );
	assert.equal( waiting.status, 202 );
	const { ticket } = JSON.parse( waiting.body );
	const third = post( socket, { url: 'http://c.example/3' } );
	const again = await call( socket, 'GET', `/capture/${ ticket }` );
	assert.equal( again.status, 202 );
	calls[ 0 ].end();
	await started( 2 );
	assert.equal( calls[ 1 ].url, 'http://b.example/2' );
	calls[ 1 ].end();
	const result = await call( socket, 'GET', `/capture/${ ticket }` );
	assert.equal( result.status, 200 );
	assert.equal( JSON.parse( untar( result.body, 'meta.json' ) ).requested, 'http://b.example/2' );
	assert.equal( ( await call( socket, 'GET', `/capture/${ ticket }` ) ).status, 404 );
	await started( 3 );
	calls[ 2 ].end();
	await Promise.all( [ first, third ] );
	await service.close();
} );

test( 'a ticket nobody asks about is given up', async () => {
	const socket = newSocket();
	const { calls, capture, started } = fake();
	const service = await serve( { socket, siteDelay: 0, ticketExpiry: 100, log: () => {} }, capture );
	const waiting = await post( socket, { url: 'http://a.example/1', wait: 1 } );
	const { ticket } = JSON.parse( waiting.body );
	await started( 1 );
	await sleep( 300 );
	assert.equal( calls[ 0 ].options.signal.aborted, true );
	assert.equal( ( await call( socket, 'GET', `/capture/${ ticket }` ) ).status, 404 );
	await service.close();
} );

test( 'a capture ready in time needs no ticket, and the wait is bounded', async () => {
	const socket = newSocket();
	const capture = async ( url ) => ( { meta: { requested: url, error: null, refusal: null }, files: {} } );
	const service = await serve( { socket, siteDelay: 0, log: () => {} }, capture );
	assert.equal( ( await post( socket, { url: 'http://a.example/', wait: 30 } ) ).status, 200 );
	assert.equal( ( await post( socket, { url: 'http://a.example/', wait: 3600 } ) ).status, 400 );
	await service.close();
} );

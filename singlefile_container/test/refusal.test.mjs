// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { after, before, beforeEach, describe, test } from 'node:test';
import { capture, USER_AGENT } from '../src/capture.mjs';
import { allows, checkAnswer, robotsRules } from '../src/refusal.mjs';

const allowed = ( text, path ) => allows( robotsRules( text ), path );
const refused = ( status, headers ) => {
	try {
		const list = Object.entries( headers ).flatMap( ( [ name, values ] ) => [ values ].flat().map( ( value ) => ( { name, value } ) ) );
		checkAnswer( status, list );
		return false;
	} catch ( error ) {
		return error.refusal.reason;
	}
};

describe( 'robots.txt', () => {
	test( 'our group replaces the one of everybody', () => {
		const text = 'User-agent: *\nDisallow: /\n\nUser-agent: Owark\nDisallow: /private';
		assert.ok( allowed( text, '/page' ) );
		assert.ok( ! allowed( text, '/private/page' ) );
	} );

	test( 'a group may name several robots', () => {
		assert.ok( ! allowed( 'User-agent: other\nUser-agent: owark\n# why\nDisallow: /a # this', '/a' ) );
	} );

	test( 'the longest rule wins, Allow on a tie', () => {
		assert.ok( allowed( 'User-agent: *\nDisallow: /a\nAllow: /a/b', '/a/b/c' ) );
		assert.ok( ! allowed( 'User-agent: *\nDisallow: /a/b\nAllow: /a', '/a/b/c' ) );
		assert.ok( allowed( 'User-agent: *\nDisallow: /a\nAllow: /a', '/a' ) );
	} );

	test( 'wildcard, end of address, encoding', () => {
		const text = 'User-agent: *\nDisallow: /*.pdf$\nDisallow: /x*?s=\nDisallow: /été';
		assert.ok( ! allowed( text, '/doc/a.pdf' ) );
		assert.ok( allowed( text, '/doc/a.pdfx' ) );
		assert.ok( ! allowed( text, '/x/y?s=1' ) );
		assert.ok( ! allowed( text, '/%c3%a9t%C3%A9' ) );
	} );

	test( 'many wildcards cost little', () => {
		const start = Date.now();
		assert.ok( allowed( `User-agent: *\nDisallow: ${ '*a'.repeat( 200 ) }b`, `/${ 'a'.repeat( 5000 ) }` ) );
		assert.ok( Date.now() - start < 1000 );
	} );

	test( 'nothing is forbidden by an empty file or rule', () => {
		assert.ok( allowed( '', '/a' ) );
		assert.ok( allowed( 'User-agent: *\nDisallow:', '/a' ) );
	} );
} );

describe( 'the answer of the page', () => {
	test( 'statuses and challenge', () => {
		assert.equal( refused( 401, {} ), 'http' );
		assert.equal( refused( 403, {} ), 'http' );
		assert.equal( refused( 429, {} ), 'http' );
		assert.equal( refused( 503, { 'cf-mitigated': 'challenge' } ), 'challenge' );
		assert.equal( refused( 404, {} ), false );
	} );

	test( 'X-Robots-Tag', () => {
		for ( const value of [ 'noarchive', 'noindex, NoArchive', 'owark: noarchive', [ 'otherbot: noindex', 'noarchive' ] ] ) {
			assert.equal( refused( 200, { 'x-robots-tag': value } ), 'noarchive', value );
		}
		for ( const value of [ 'noindex', 'otherbot: noarchive', 'otherbot: noindex, noarchive' ] ) {
			assert.equal( refused( 200, { 'x-robots-tag': value } ), false, value );
		}
	} );
} );

describe( 'a capture', () => {
	let server, base, robots, asked;

	const pages = {
		'/page': [ 200, {}, '<title>Page</title><img src="/i.png">' ],
		'/forbidden': [ 200, {}, 'secret' ],
		'/to-forbidden': [ 302, { Location: '/forbidden' }, '' ],
		'/script-to-forbidden': [ 200, {}, '<script>location = "/forbidden"</script>' ],
		'/header': [ 200, { 'X-Robots-Tag': [ 'noindex', 'noarchive' ] }, 'x' ],
		'/meta': [ 200, {}, '<meta name="ROBOTS" content="noindex, noarchive">x' ],
		'/meta-by-script': [ 200, {}, '<script>document.head.insertAdjacentHTML("beforeend", "<meta name=owark content=noarchive>")</script>' ],
		'/two-headers': [ 200, { 'X-Robots-Tag': [ 'otherbot: noindex', 'noarchive' ] }, 'x' ],
		'/meta-other': [ 200, {}, '<meta name="otherbot" content="noarchive">x' ],
		'/limited': [ 429, { 'Retry-After': '120' }, 'slow down' ],
		'/private': [ 403, {}, 'no' ],
	};

	before( async () => {
		server = createServer( ( request, response ) => {
			asked.push( { url: request.url, agent: request.headers[ 'user-agent' ] } );
			if ( request.url === '/robots.txt' ) {
				response.writeHead( robots[ 0 ], { 'Content-Type': 'text/plain' } );
				return response.end( robots[ 1 ] );
			}
			const [ status, headers, body ] = pages[ request.url ] ?? [ 404, {}, '' ];
			response.writeHead( status, { 'Content-Type': 'text/html', ...headers } );
			response.end( body );
		} );
		await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
		base = `http://127.0.0.1:${ server.address().port }`;
	} );

	after( () => server.close() );

	beforeEach( () => {
		robots = [ 200, 'User-agent: *\nDisallow: /forbidden' ];
		asked = [];
	} );

	const requested = ( path ) => asked.some( ( a ) => a.url === path );

	async function refusalOf( path ) {
		const { meta, files } = await capture( base + path );
		assert.deepEqual( files, {}, path );
		return meta.refusal;
	}

	test( 'announces who asks, on every request', async () => {
		const { meta } = await capture( `${ base }/page` );
		assert.equal( meta.error, null );
		assert.equal( meta.refusal, null );
		assert.equal( USER_AGENT, 'owark/1.9 (+https://github.com/evlist/owark)' );
		assert.ok( requested( '/robots.txt' ) && requested( '/i.png' ) );
		assert.deepEqual( [ ...new Set( asked.map( ( a ) => a.agent ) ) ], [ USER_AGENT ] );
	} );

	for ( const path of [ '/forbidden', '/to-forbidden', '/script-to-forbidden' ] ) {
		test( `never requests what robots.txt forbids: ${ path }`, async () => {
			assert.equal( ( await refusalOf( path ) )?.reason, 'robots.txt' );
			assert.ok( ! requested( '/forbidden' ) );
		} );
	}

	for ( const path of [ '/header', '/two-headers', '/meta', '/meta-by-script' ] ) {
		test( `keeps no copy of a noarchive page: ${ path }`, async () => {
			assert.equal( ( await refusalOf( path ) )?.reason, 'noarchive' );
		} );
	}

	test( 'is not concerned by what is said to another robot', async () => {
		assert.equal( ( await capture( `${ base }/meta-other` ) ).meta.error, null );
	} );

	test( 'gives up on 429 and 403, and keeps the delay', async () => {
		assert.deepEqual( await refusalOf( '/limited' ), { reason: 'http', detail: 'HTTP 429', retryAfter: '120' } );
		assert.equal( ( await refusalOf( '/private' ) ).reason, 'http' );
	} );

	test( 'does not request a page when robots.txt fails', async () => {
		robots = [ 503, '' ];
		assert.equal( ( await refusalOf( '/page' ) ).reason, 'robots.txt' );
		assert.ok( ! requested( '/page' ) );
	} );

	test( 'has no rule when there is no robots.txt', async () => {
		robots = [ 404, 'User-agent: *\nDisallow: /' ];
		assert.equal( ( await capture( `${ base }/page` ) ).meta.error, null );
	} );

	test( 'the command exits with 3', async () => {
		// Nothing can answer while spawnSync blocks, hence an address refused by its own server.
		const script = `
			import { createServer } from 'node:http';
			import { spawn } from 'node:child_process';
			const server = createServer( ( q, r ) => { r.writeHead( 200 ); r.end( 'User-agent: *\\nDisallow: /' ); } );
			server.listen( 0, '127.0.0.1', () => {
				const url = 'http://127.0.0.1:' + server.address().port + '/a';
				const child = spawn( 'node', [ '/app/src/cli.mjs', 'capture', url ], { stdio: [ 'ignore', 'ignore', 'ignore' ] } );
				child.on( 'exit', ( code ) => process.exit( code ) );
			} );`;
		const run = spawnSync( 'node', [ '--input-type=module', '-e', script ], { timeout: 30_000 } );
		assert.equal( run.status, 3 );
	} );
} );

// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

import assert from 'node:assert/strict';
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, symlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, describe, test } from 'node:test';
import { pathToFileURL } from 'node:url';
import { crc32, deflateSync } from 'node:zlib';
import { chromium } from 'playwright-core';
import { capture, isConsentScreen, USER_AGENT, DEFAULTS } from '../src/capture.mjs';

const PDF = '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n';

/** A PNG of the given width, to tell the images apart once they are in the copy. */
function png( width ) {
	const chunk = ( type, data ) => {
		const body = Buffer.concat( [ Buffer.from( type ), data ] );
		const out = Buffer.alloc( body.length + 8 );
		out.writeUInt32BE( data.length, 0 );
		body.copy( out, 4 );
		out.writeUInt32BE( crc32( body ), body.length + 4 );
		return out;
	};
	const header = Buffer.alloc( 13 );
	header.writeUInt32BE( width, 0 );
	header.writeUInt32BE( 1, 4 );
	header.set( [ 8, 0, 0, 0, 0 ], 8 );
	return Buffer.concat( [
		Buffer.from( '89504e470d0a1a0a', 'hex' ),
		chunk( 'IHDR', header ),
		chunk( 'IDAT', deflateSync( Buffer.alloc( width + 1 ) ) ),
		chunk( 'IEND', Buffer.alloc( 0 ) ),
	] );
}

let server, base, other;
const agents = [];

const pages = () => ( {
	'/': [ 'text/html; charset=utf-8', `<!doctype html><title>Main</title>
		<link rel="stylesheet" href="${ other }/style.css">
		<p onclick="alert(1)">static é</p>
		<img alt="remote" src="${ other }/remote.png">
		<div style="height:5000px"></div>
		<img alt="lazy" loading="lazy" src="/lazy.png">
		<img alt="observed" id="io" data-src="/observed.png">
		<iframe src="/frame"></iframe>
		<iframe src="${ other }/other-frame"></iframe>
		<script>
			document.body.insertAdjacentHTML( 'beforeend', '<p>WRITTEN-BY-JS</p>' );
			new IntersectionObserver( ( [ entry ] ) => {
				if ( entry.isIntersecting ) { io.src = io.dataset.src; }
			} ).observe( io );
		</script>` ],
	// The banner of CookieScript, as far as autoconsent looks at it.
	'/banner': [ 'text/html', `<!doctype html><title>Banner</title><p id="state">BEHIND</p>
		<script>
			addEventListener( 'load', () => {
				document.body.insertAdjacentHTML( 'beforeend', '<div id="cookiescript_injected" style="position:fixed;inset:20%;background:#fff">CONSENT-BANNER<button id="cookiescript_reject">Reject all</button><button id="cookiescript_accept">Accept all</button></div>' );
				for ( const answer of [ 'reject', 'accept' ] ) {
					document.getElementById( 'cookiescript_' + answer ).onclick = () => {
						state.textContent = 'ANSWERED-' + answer;
						cookiescript_injected.remove();
					};
				}
			} );
		</script>` ],
	// A banner of no known tool, recognised by what it says.
	'/own-banner': [ 'text/html; charset=utf-8', `<!doctype html><title>Own banner</title><p id="state">BEHIND</p>
		<div id="notice" role="dialog" style="position:fixed;bottom:0;left:0;right:0;background:#fff;z-index:9">
			<h2>Consentement aux cookies</h2><p>Ce site web utilise des cookies pour vous garantir la meilleure expérience sur notre site. OWN-BANNER</p>
			<button onclick="state.textContent='ANSWERED-reject';notice.remove()">Nécessaires uniquement</button>
			<button>Personnaliser</button>
			<button onclick="state.textContent='ANSWERED-accept';notice.remove()">Tout accepter</button>
		</div>` ],
	// As many frames as a page full of advertisements.
	'/crowded': [ 'text/html', `<title>Crowded</title><p>CROWDED</p>${ '<iframe src="/frame"></iframe>'.repeat( 150 ) }` ],
	'/frame': [ 'text/html', '<p>SAME-SITE-FRAME</p>' ],
	// The same page, with and without a veil which takes its time to go, as that of a banner.
	'/plain': [ 'text/html', '<title>Tall</title><p style="height:3000px">UNDER</p>' ],
	'/veiled': [ 'text/html', `<title>Tall</title><p style="height:3000px">UNDER</p><div id="veil" style="position:fixed;inset:0;background:#000a"></div>
		<script>addEventListener('scroll', () => setTimeout(() => document.getElementById('veil')?.remove(), 500), { once: true })</script>` ],
	'/long': [ 'text/html', `<title>Long</title><p>${ 'word '.repeat( 200_000 ) }</p>` ],
	'/waiting': [ 'text/html', '<title>Waiting</title><p>WAITING</p><img src="/never">' ],
	'/trusted': [ 'text/html', '<title>Trusted</title><p>TRUSTED</p>' ],
	// Goes elsewhere when one starts to go down, as some pages do.
	'/moves': [ 'text/html', '<title>Before</title><div style="height:5000px">x</div><script>addEventListener("scroll",()=>location.replace("/moved"),{once:true})</script>' ],
	'/moved': [ 'text/html', '<title>Moved</title><p>MOVED</p>' ],
	// Reloads each time one goes down.
	'/reloads': [ 'text/html', '<title>Reloads</title><p>RELOADS</p><div style="height:5000px">x</div><script>addEventListener("scroll",()=>location.reload(),{once:true})</script>' ],
	'/other-frame': [ 'text/html', '<p>OTHER-SITE-FRAME</p>' ],
	'/latin': [ 'text/html', Buffer.from( '<meta http-equiv="content-type" content="text/html; charset=iso-8859-1"><p>été à côté</p>', 'latin1' ) ],
	'/style.css': [ 'text/css', 'body { color: rgb(1, 2, 3) }' ],
	'/remote.png': [ 'image/png', png( 11 ) ],
	'/lazy.png': [ 'image/png', png( 12 ) ],
	'/observed.png': [ 'image/png', png( 13 ) ],
} );

before( async () => {
	server = createServer( ( request, response ) => {
		agents.push( [ request.url, request.headers[ 'user-agent' ] ] );
		if ( request.url === '/never' ) {
			return;
		}
		// A page whose end never comes.
		if ( request.url === '/endless' ) {
			response.writeHead( 200, { 'Content-Type': 'text/html' } );
			response.write( '<!doctype html><title>Endless</title><p>ENDLESS</p>' + ' '.repeat( 4096 ) );
			return;
		}
		if ( request.url === '/trusted' ) {
			response.setHeader( 'Content-Security-Policy', "require-trusted-types-for 'script'" );
		}
		if ( request.url.startsWith( '/document' ) ) {
			response.writeHead( 200, {
				'Content-Type': request.url === '/document-untyped' ? 'application/octet-stream' : 'application/pdf',
				...( request.url === '/document-untyped' && { 'Content-Disposition': 'attachment' } ),
				...( request.url === '/document-private' && { 'X-Robots-Tag': 'noarchive' } ),
			} );
			return response.end( PDF );
		}
		if ( request.url === '/archive.zip' ) {
			response.writeHead( 200, { 'Content-Type': 'application/zip' } );
			return response.end( 'PK not a document' );
		}
		if ( request.url === '/moved-document' ) {
			response.writeHead( 302, { Location: '/document.pdf' } );
			return response.end();
		}
		const found = pages()[ request.url ];
		// A header sent twice, as many real servers do.
		response.setHeader( 'X-Twice', [ 'a', 'b' ] );
		response.writeHead( found ? 200 : 404, { 'Content-Type': found ? found[ 0 ] : 'text/html' } );
		response.end( found ? found[ 1 ] : '<title>Not found</title>' );
	} );
	await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
	base = `http://127.0.0.1:${ server.address().port }`;
	other = `http://localhost:${ server.address().port }`;
} );

after( () => {
	server.close();
	server.closeAllConnections();
} );

/** Opens a copy without network nor JavaScript. */
async function openCopy( html ) {
	const file = join( mkdtempSync( join( tmpdir(), 'copy-' ) ), 'page.html' );
	writeFileSync( file, html );
	const browser = await chromium.launch( { chromiumSandbox: true, executablePath: DEFAULTS.chromium } );
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const requests = [];
	await context.route( '**/*', ( route ) => {
		const url = route.request().url();
		if ( url.startsWith( 'file:' ) ) {
			return route.continue();
		}
		if ( ! url.startsWith( 'data:' ) ) {
			requests.push( url );
		}
		return route.abort();
	} );
	const page = await context.newPage();
	await page.goto( pathToFileURL( file ).href );
	const seen = await page.evaluate( () => ( {
		widths: Object.fromEntries( [ ...document.images ].map( ( i ) => [ i.alt, i.naturalWidth ] ) ),
		color: getComputedStyle( document.body ).color,
		text: document.body.innerText,
	} ) );
	await browser.close();
	return { ...seen, requests };
}

describe( 'a page of the web', () => {
	let result, html, copy;
	const processes = [];

	before( async () => {
		result = await capture( `${ base }/`, {}, () => {
			for ( const pid of readdirSync( '/proc' ).filter( ( name ) => /^\d+$/.test( name ) ) ) {
				try {
					const command = readFileSync( `/proc/${ pid }/cmdline`, 'utf8' );
					if ( /chrom|headless/.test( command ) ) {
						const seccomp = readFileSync( `/proc/${ pid }/status`, 'utf8' ).match( /^Seccomp:\s+(\d)/m )[ 1 ];
						processes.push( { command, seccomp } );
					}
				} catch {
					// The process is gone.
				}
			}
		} );
		assert.equal( result.meta.error, null );
		html = result.files[ 'page.html' ].toString();
		copy = await openCopy( html );
	} );

	test( 'is described', () => {
		assert.equal( result.meta.status, 200 );
		assert.equal( result.meta.title, 'Main' );
		assert.equal( result.meta.final, `${ base }/` );
		assert.equal( result.meta.files[ 'page.html' ].size, result.files[ 'page.html' ].length );
		assert.match( result.meta.files[ 'page.html' ].sha256, /^[0-9a-f]{64}$/ );
	} );

	test( 'keeps what JavaScript wrote, and no handler', () => {
		assert.match( copy.text, /WRITTEN-BY-JS/ );
		assert.doesNotMatch( html, /onclick|alert\(/ );
	} );

	test( 'keeps what another server gives and what is loaded on scroll', () => {
		assert.equal( copy.color, 'rgb(1, 2, 3)' );
		assert.deepEqual( copy.widths, { remote: 11, lazy: 12, observed: 13 } );
	} );

	test( 'keeps the frames', () => {
		assert.match( html, /SAME-SITE-FRAME/ );
		assert.match( html, /OTHER-SITE-FRAME/ );
	} );

	test( 'says who asks for every resource', () => {
		assert.ok( [ '/style.css', '/other-frame' ].every( ( url ) => agents.some( ( [ seen ] ) => seen === url ) ) );
		assert.deepEqual( agents.filter( ( [ , agent ] ) => agent !== USER_AGENT ).map( ( [ url ] ) => url ), [] );
	} );

	test( 'loads nothing once saved', () => {
		assert.deepEqual( copy.requests, [] );
	} );

	test( 'has no screenshot unless asked', () => {
		assert.deepEqual( Object.keys( result.files ), [ 'page.html' ] );
	} );

	test( 'runs in the sandbox of Chromium', () => {
		assert.ok( processes.every( ( p ) => ! p.command.includes( '--no-sandbox' ) ) );
		const renderers = processes.filter( ( p ) => p.command.includes( '--type=renderer' ) );
		assert.ok( renderers.length > 0 );
		assert.deepEqual( [ ...new Set( renderers.map( ( p ) => p.seccomp ) ) ], [ '2' ] );
	} );
} );

test( 'a cookie banner is answered with a refusal', async () => {
	const { meta, files } = await capture( `${ base }/banner` );
	const html = String( files[ 'page.html' ] );
	assert.equal( meta.error, null );
	assert.deepEqual( meta.consent, { banner: 'cookie-script', refused: true } );
	assert.match( html, /ANSWERED-reject/ );
	assert.doesNotMatch( html, /CONSENT-BANNER/ );
} );

test( 'a banner no rule knows is refused by its button', async () => {
	const { meta, files } = await capture( `${ base }/own-banner` );
	const html = String( files[ 'page.html' ] );
	assert.equal( meta.consent?.refused, true );
	assert.match( html, /ANSWERED-reject/ );
	assert.doesNotMatch( html, /OWN-BANNER/ );
} );

test( 'a resource which never answers is left out, without waiting for it long', async () => {
	const start = Date.now();
	const { meta, files } = await capture( `${ base }/waiting` );
	assert.equal( meta.error, null );
	assert.match( files[ 'page.html' ].toString(), /WAITING/ );
	assert.ok( Date.now() - start < 60_000, `took ${ Date.now() - start } ms` );
} );

test( 'a page which forbids the handling of its text is captured', async () => {
	const { meta, files } = await capture( `${ base }/trusted` );
	assert.equal( meta.error, null );
	assert.match( files[ 'page.html' ].toString(), /TRUSTED/ );
} );

test( 'a page which moves while it is read is read again', async () => {
	const { meta, files } = await capture( `${ base }/moves` );
	assert.equal( meta.error, null );
	assert.equal( meta.final, `${ base }/moved` );
	assert.match( files[ 'page.html' ].toString(), /MOVED/ );
} );

test( 'a page which reloads each time one goes down is read without going down', async () => {
	const { meta, files } = await capture( `${ base }/reloads` );
	assert.equal( meta.error, null );
	assert.match( files[ 'page.html' ].toString(), /RELOADS/ );
} );

test( 'a page which never finishes is taken as it is, before the time is over', async () => {
	const { meta, files } = await capture( `${ base }/endless`, { timeout: 20_000 } );
	assert.equal( meta.error, null );
	assert.match( files[ 'page.html' ].toString(), /ENDLESS/ );
} );

test( 'the refusal is given in advance to Google and YouTube', async () => {
	let cookies = [];
	await capture( `${ base }/frame`, {}, async ( page ) => {
		cookies = await page.context().cookies( [ 'https://www.youtube.com/', 'https://consent.google.com/' ] );
	} );
	assert.deepEqual( cookies.map( ( { name, value, domain } ) => `${ domain } ${ name }=${ value }` ).sort(), [ '.google.com SOCS=CAI', '.youtube.com SOCS=CAI' ] );
} );

test( 'a consent screen is not a copy of the page asked', () => {
	assert.equal( isConsentScreen( 'https://youtube.com/@x', 'https://consent.youtube.com/ml?continue=y' ), true );
	assert.equal( isConsentScreen( 'https://youtube.com/@x', 'https://www.youtube.com/@x' ), false );
	assert.equal( isConsentScreen( 'https://consent.example.org/about', 'https://consent.example.org/about' ), false );
} );

test( 'a PDF document is kept as it is', async () => {
	for ( const path of [ '/document.pdf', '/document-untyped', '/moved-document' ] ) {
		const { meta, files } = await capture( `${ base }${ path }`, { gzip: true, thumbnail: true } );
		assert.equal( meta.error, null, path );
		assert.deepEqual( Object.keys( files ), [ 'document.pdf' ] );
		assert.equal( files[ 'document.pdf' ].toString(), PDF );
		assert.equal( meta.files[ 'document.pdf' ].size, PDF.length );
		assert.equal( meta.status, 200 );
	}
	assert.equal( ( await capture( `${ base }/moved-document` ) ).meta.final, `${ base }/document.pdf` );
} );

test( 'a PDF document may be refused, and another download is not kept', async () => {
	const refused = await capture( `${ base }/document-private` );
	assert.equal( refused.meta.refusal?.code, 'noarchive.header' );
	assert.deepEqual( refused.files, {} );
	const other = await capture( `${ base }/archive.zip` );
	assert.equal( other.meta.error, 'neither a page nor a PDF document' );
	assert.deepEqual( other.files, {} );
} );

test( 'a page far too large is given up while it comes, not held whole', async () => {
	const { meta, files } = await capture( `${ base }/long`, { maxBytes: 100_000 } );
	assert.equal( meta.error, 'the page is larger than 100000 bytes' );
	assert.deepEqual( files, {} );
} );

test( 'a page with many frames does not fill the memory', async () => {
	let peak = 0;
	const timer = setInterval( () => {
		peak = Math.max( peak, process.memoryUsage().heapUsed );
	}, 50 );
	const { meta } = await capture( `${ base }/crowded` );
	clearInterval( timer );
	assert.equal( meta.error, null );
	assert.ok( peak < 500e6, `heap went up to ${ Math.round( peak / 1e6 ) } MB` );
} );

test( 'a thumbnail of the top of the page is made when asked', async () => {
	const { meta, files } = await capture( `${ base }/frame`, { thumbnail: true } );
	const image = files[ 'thumb.jpg' ];
	// The size is in the frame header of a JPEG.
	const header = image.indexOf( Buffer.from( [ 0xff, 0xc0 ] ) );
	assert.equal( image.readUInt16BE( 0 ), 0xffd8 );
	assert.deepEqual( [ image.readUInt16BE( header + 7 ), image.readUInt16BE( header + 5 ) ], [ 320, 225 ] );
	assert.equal( meta.files[ 'thumb.jpg' ].size, image.length );
	assert.equal( ( await capture( `${ base }/frame` ) ).files[ 'thumb.jpg' ], undefined );
} );

test( 'the thumbnail waits for a veil to be gone', async () => {
	const thumbnail = async ( path ) => ( await capture( `${ base }${ path }`, { thumbnail: true } ) ).files[ 'thumb.jpg' ];
	assert.ok( ( await thumbnail( '/veiled' ) ).equals( await thumbnail( '/plain' ) ) );
} );

test( 'a screenshot is made when asked', async () => {
	const { meta, files } = await capture( `${ base }/`, { screenshot: true } );
	assert.equal( meta.error, null );
	assert.equal( files[ 'page.png' ].subarray( 1, 4 ).toString(), 'PNG' );
	assert.ok( files[ 'page.png' ].readUInt32BE( 20 ) > 5000, 'the whole page, not the window' );
} );

test( 'the accents of a page that is not in UTF-8 are kept', async () => {
	const { files } = await capture( `${ base }/latin` );
	assert.match( files[ 'page.html' ].toString(), /été à côté/ );
} );

test( 'a missing page gives no copy', async () => {
	const { meta, files } = await capture( `${ base }/nothing` );
	assert.equal( meta.status, 404 );
	assert.equal( meta.error, 'HTTP 404' );
	assert.deepEqual( files, {} );
} );

test( 'an unreachable address is told', async () => {
	const { meta } = await capture( 'http://127.0.0.1:1/' );
	assert.match( meta.error, /robots\.txt cannot be read: .*ECONNREFUSED/ );
} );

test( 'a copy that is too large is not returned', async () => {
	const { meta, files } = await capture( `${ base }/latin`, { maxBytes: 10 } );
	assert.match( meta.error, /larger than/ );
	assert.deepEqual( files, {} );
} );

test( 'a capture that lasts too long is stopped', async () => {
	// However fast the machine, this one never ends by itself.
	const { meta, files } = await capture( `${ base }/`, { timeout: 500 }, () => new Promise( () => {} ) );
	assert.notEqual( meta.error, null );
	assert.deepEqual( files, {} );
} );

describe( 'a local file', () => {
	let root, address, outside;

	before( () => {
		const directory = mkdtempSync( join( tmpdir(), 'archive-' ) );
		root = join( directory, 'archives' );
		mkdirSync( root );
		writeFileSync( join( directory, 'secret.png' ), png( 21 ) );
		writeFileSync( join( root, 'load.php?x=1.css' ), 'body { color: rgb(1, 2, 3) }' );
		writeFileSync( join( root, 'index.html' ), `<meta charset="utf-8">
			<link rel="stylesheet" href="load.php%3Fx=1.css">
			<p>é</p><img alt="secret" src="../secret.png">` );
		symlinkSync( join( directory, 'secret.png' ), join( root, 'link.png' ) );
		address = pathToFileURL( join( root, 'index.html' ) ).href;
		outside = pathToFileURL( join( root, 'link.png' ) ).href;
	} );

	test( 'is refused by default', async () => {
		const { meta } = await capture( address );
		assert.equal( meta.error, 'file: addresses are refused' );
	} );

	test( 'is captured from the directory that may be read, with its style sheet', async () => {
		const { meta, files } = await capture( address, { fileRoot: root } );
		assert.equal( meta.error, null );
		assert.equal( ( await openCopy( files[ 'page.html' ] ) ).color, 'rgb(1, 2, 3)' );
	} );

	test( 'is refused outside of that directory, even through a link', async () => {
		const { meta } = await capture( outside, { fileRoot: root } );
		assert.match( meta.error, /outside/ );
	} );
} );

test( 'other schemes are refused', async () => {
	const { meta } = await capture( 'data:text/html,hello' );
	assert.equal( meta.error, 'data: addresses are refused' );
} );

test( 'the command writes a tar archive, also for a failure', () => {
	const cli = new URL( '../src/cli.mjs', import.meta.url ).pathname;
	const run = spawnSync( 'node', [ cli, 'capture', 'data:,x' ], { timeout: 30_000 } );
	assert.equal( run.status, 1 );
	const meta = execFileSync( 'tar', [ '-xOf', '-', 'meta.json' ], { input: run.stdout } );
	assert.equal( JSON.parse( meta ).error, 'data: addresses are refused' );
} );

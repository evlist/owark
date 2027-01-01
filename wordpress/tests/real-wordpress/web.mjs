// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// The site whose pages are copied during the tests.
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { createServer as createSecureServer } from 'node:https';

// Certificates of our own making: for this name, and for another one.
for ( const [ port, name ] of [ [ 8443, 'web' ], [ 443, 'other.test' ] ] ) {
	execFileSync( 'openssl', [ 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '2', '-keyout', `/tmp/${ port }.key`, '-out', `/tmp/${ port }.crt`, '-subj', `/CN=${ name }`, '-addext', `subjectAltName=DNS:${ name }` ], { stdio: 'ignore' } );
	createSecureServer( { key: readFileSync( `/tmp/${ port }.key` ), cert: readFileSync( `/tmp/${ port }.crt` ) }, ( request, response ) => {
		response.writeHead( request.url === '/robots.txt' ? 404 : 200, { 'Content-Type': 'text/html' } );
		response.end( '<title>Secure</title><p>Secure text</p>' );
	} ).listen( port );
}

const pages = {
	'/robots.txt': [ 200, 'text/plain', 'User-agent: *\nDisallow: /private' ],
	'/page': [ 200, 'text/html', '<title>A page é</title><style>p{color:red}</style><p onclick="alert(1)">Copied text<a href="https://example.org/">out</a><script>document.title="changed"</script>' ],
	// A heavy page: 8 MB which do not compress.
	'/big': [ 200, 'text/html', `<title>Big</title><p>${ randomBytes( 6 * 1024 * 1024 ).toString( 'base64' ) }</p>` ],
	'/document.pdf': [ 200, 'application/pdf', '%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n' ],
	'/': [ 200, 'text/html', '<title>Home</title><p>Welcome' ],
	'/moved-home': [ 301, 'text/html', '' ],
	'/later': [ 429, 'text/html', 'slow down' ],
};

createServer( ( request, response ) => {
	// A page which is slow to come.
	if ( request.url === '/slow' ) {
		setTimeout( () => response.writeHead( 200, { 'Content-Type': 'text/html' } ).end( '<title>Slow</title>' ), 4000 );
		return;
	}
	const path = request.url.split( '?' )[ 0 ];
	const redirection = { '/moved': 301, '/elsewhere': 302 }[ path ];
	if ( redirection ) {
		response.writeHead( redirection, { Location: '/page' } ).end();
		return;
	}
	if ( path === '/no-head' ) {
		response.writeHead( request.method === 'HEAD' ? 405 : 200, { 'Content-Type': 'text/html' } ).end( '<title>No head</title>' );
		return;
	}
	if ( path === '/forbidden' || path === '/error' ) {
		response.writeHead( path === '/error' ? 500 : 403 ).end( 'no' );
		return;
	}
	const [ status, type, body ] = pages[ request.url.split( '?' )[ 0 ] ] ?? [ 404, 'text/html', 'no' ];
	response.writeHead( status, { 'Content-Type': `${ type }; charset=utf-8`, ...( status === 429 && { 'Retry-After': '7200' } ), ...( status === 301 && { Location: '/' } ) } );
	response.end( body );
} ).listen( 80 );

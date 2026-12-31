// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// The site whose pages are copied during the tests.
import { randomBytes } from 'node:crypto';
import { createServer } from 'node:http';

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

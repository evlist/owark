// SPDX-FileCopyrightText: 2027 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync } from 'node:fs';
import { createServer } from 'node:https';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, describe, test } from 'node:test';
import { capture } from '../src/capture.mjs';
import { isCertificateError } from '../src/certificate.mjs';

const directory = mkdtempSync( join( tmpdir(), 'certificates-' ) );
const servers = [];

/** A site on localhost with a certificate of its own making. */
async function site( name, robots = null, dates = [ '-days', '2' ], page = '<p>SECURE</p>' ) {
	const key = join( directory, `${ servers.length }.key` );
	const cert = join( directory, `${ servers.length }.crt` );
	execFileSync( 'openssl', [ 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', key, '-out', cert, ...dates, '-subj', `/CN=${ name }`, '-addext', `subjectAltName=DNS:${ name }` ], { stdio: 'ignore' } );
	const server = createServer( { key: readFileSync( key ), cert: readFileSync( cert ) }, ( request, response ) => {
		if ( request.url === '/robots.txt' ) {
			response.writeHead( robots ? 200 : 404, { 'Content-Type': 'text/plain' } );
			return response.end( robots ?? '' );
		}
		response.writeHead( 200, { 'Content-Type': 'text/html' } );
		response.end( `<!doctype html><title>Secure</title>${ typeof page === 'function' ? page() : page }` );
	} );
	servers.push( server );
	await new Promise( ( resolve ) => server.listen( 0, resolve ) );
	return `https://localhost:${ server.address().port }`;
}

const any = { anyCertificate: true };
const errors = ( meta ) => meta.certificate.problems.map( ( p ) => p.errors );

describe( 'certificates', () => {
	let selfSigned, expired, otherName, both, forbidding, borrowing;
	before( async () => {
		const past = [ '-not_before', '20200101000000Z', '-not_after', '20200102000000Z' ];
		selfSigned = await site( 'localhost' );
		expired = await site( 'localhost', null, past );
		otherName = await site( 'other.test' );
		both = await site( 'other.test', null, past );
		forbidding = await site( 'localhost', 'User-agent: *\nDisallow: /\n' );
		borrowing = await site( 'localhost', null, [ '-days', '2' ], `<p>SECURE</p><img src="${ otherName }/x.png">` );
	} );
	after( () => servers.forEach( ( server ) => {
		server.closeAllConnections();
		server.close();
	} ) );

	test( 'without the option nothing changes: robots.txt already stops', async () => {
		const { meta, files } = await capture( `${ selfSigned }/` );
		assert.match( meta.error, /robots\.txt cannot be read.*self.signed/i );
		assert.deepEqual( files, {} );
		assert.equal( meta.certificate, undefined );
	} );

	test( 'a self-signed certificate is accepted and told', async () => {
		const { meta, files } = await capture( `${ selfSigned }/`, any );
		assert.equal( meta.error, null );
		assert.match( files[ 'page.html' ].toString(), /SECURE/ );
		assert.deepEqual( errors( meta ), [ [ 'authority' ] ] );
		assert.equal( meta.certificate.doubtful, false );
		assert.match( meta.certificate.error, /self.signed/i );
		assert.deepEqual( meta.certificate.problems[ 0 ].names, [ 'localhost' ] );
	} );

	test( 'an expired one too', async () => {
		const { meta } = await capture( `${ expired }/`, any );
		assert.equal( meta.error, null );
		assert.ok( errors( meta )[ 0 ].includes( 'expired' ) );
		assert.equal( meta.certificate.doubtful, false );
	} );

	test( 'another name makes the copy doubtful, whatever else is wrong', async () => {
		for ( const address of [ otherName, both ] ) {
			const { meta } = await capture( `${ address }/`, any );
			assert.equal( meta.error, null );
			assert.ok( errors( meta )[ 0 ].includes( 'name' ) );
			assert.equal( meta.certificate.doubtful, true );
		}
		const { meta } = await capture( `${ both }/`, any );
		assert.ok( errors( meta )[ 0 ].includes( 'expired' ) );
	} );

	test( 'so does a file from a host with another name', async () => {
		const { meta } = await capture( `${ borrowing }/`, any );
		assert.equal( meta.error, null );
		assert.equal( meta.certificate.problems.length, 2 );
		assert.equal( meta.certificate.doubtful, true );
	} );

	test( 'robots.txt read without verification is obeyed', async () => {
		const { meta, files } = await capture( `${ forbidding }/`, any );
		assert.equal( meta.refusal?.code, 'robots.disallow' );
		assert.deepEqual( files, {} );
		assert.ok( meta.certificate );
	} );

	test( 'a revoked certificate stays refused', () => {
		assert.equal( isCertificateError( 'page.goto: net::ERR_CERT_REVOKED at https://x/' ), false );
		assert.equal( isCertificateError( 'page.goto: net::ERR_CERT_DATE_INVALID at https://x/' ), true );
		assert.equal( isCertificateError( 'page.goto: net::ERR_NAME_NOT_RESOLVED at https://x/' ), false );
	} );
} );

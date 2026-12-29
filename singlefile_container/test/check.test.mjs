// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { after, before, describe, test } from 'node:test';
import { check } from '../src/check.mjs';

describe( 'the check of the network', () => {
	let server, port, closed;

	before( async () => {
		server = createServer( ( request, response ) => response.end() );
		await new Promise( ( resolve ) => server.listen( 0, '127.0.0.1', resolve ) );
		port = server.address().port;
		const other = createServer();
		await new Promise( ( resolve ) => other.listen( 0, '127.0.0.1', resolve ) );
		closed = other.address().port;
		await new Promise( ( resolve ) => other.close( resolve ) );
	} );

	after( () => server.close() );

	const run = async ( blocked, allowed ) => {
		const lines = [];
		return [ await check( { blocked, allowed }, ( line ) => lines.push( line ) ), lines ];
	};

	test( 'passes when only what is allowed is reached', async () => {
		const [ good ] = await run( `127.0.0.1:${ closed }`, `http://127.0.0.1:${ port }/` );
		assert.equal( good, true );
	} );

	test( 'fails on what is reached and should not be, or the reverse', async () => {
		const [ good, lines ] = await run( `127.0.0.1:${ port }, 127.0.0.1:${ closed }`, `http://127.0.0.1:${ closed }/` );
		assert.equal( good, false );
		assert.deepEqual( lines.map( ( line ) => line.slice( 0, 4 ) ), [ 'FAIL', 'ok  ', 'FAIL' ] );
	} );

	test( 'does not pass for having tried nothing, or something unreadable', async () => {
		await assert.rejects( run( '', `http://127.0.0.1:${ port }/` ) );
		await assert.rejects( run( `127.0.0.1:${ port }`, undefined ) );
		await assert.rejects( run( 'somewhere', `http://127.0.0.1:${ port }/` ), /host:port/ );
	} );
} );

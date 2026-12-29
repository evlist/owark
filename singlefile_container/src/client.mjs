// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// Calls the service on its socket.

import { request } from 'node:http';

export function call( socketPath, method, path, body = null ) {
	return new Promise( ( resolve, reject ) => {
		const outgoing = request( { socketPath, method, path }, ( response ) => {
			const chunks = [];
			response.on( 'data', ( chunk ) => chunks.push( chunk ) );
			response.on( 'end', () => resolve( { status: response.statusCode, headers: response.headers, body: Buffer.concat( chunks ) } ) );
			response.on( 'error', reject );
		} );
		outgoing.on( 'error', reject );
		outgoing.end( body === null ? undefined : JSON.stringify( body ) );
	} );
}

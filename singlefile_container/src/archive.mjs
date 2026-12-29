// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// The tar archive of a capture, the same for the command and the service.

import { execFile } from 'node:child_process';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { promisify } from 'node:util';

export async function archive( { meta, files } ) {
	const directory = await mkdtemp( join( tmpdir(), 'owark-' ) );
	try {
		const entries = { 'meta.json': JSON.stringify( meta, null, '\t' ) + '\n', ...files };
		for ( const [ name, content ] of Object.entries( entries ) ) {
			await writeFile( join( directory, name ), content );
		}
		const { stdout } = await promisify( execFile )(
			'tar',
			[ '-cf', '-', '-C', directory, ...Object.keys( entries ) ],
			{ encoding: 'buffer', maxBuffer: Infinity }
		);
		return stdout;
	} finally {
		await rm( directory, { recursive: true, force: true } );
	}
}

/** One word for how a capture ended. */
export function outcome( meta ) {
	if ( meta.refusal ) {
		return 'refused';
	}
	return meta.error ? 'error' : 'ok';
}

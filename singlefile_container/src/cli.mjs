#!/usr/bin/env node
// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// capture [--screenshot] <url>: writes a tar archive on standard output.

import { spawnSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { capture, DEFAULTS } from './capture.mjs';

const USAGE = 'usage: capture [--screenshot] <url> > result.tar';

function number( name, fallback ) {
	const value = Number( process.env[ name ] || fallback );
	if ( ! Number.isInteger( value ) || value <= 0 ) {
		throw new Error( `${ name } must be a positive integer` );
	}
	return value;
}

let command, url, options;
try {
	const { values, positionals } = parseArgs( {
		options: { screenshot: { type: 'boolean', default: false } },
		allowPositionals: true,
	} );
	[ command, url ] = positionals;
	if ( command !== 'capture' || positionals.length !== 2 ) {
		throw new Error( USAGE );
	}
	options = {
		screenshot: values.screenshot,
		fileRoot: process.env.OWARK_FILE_ROOT || '',
		width: number( 'OWARK_WIDTH', DEFAULTS.width ),
		height: number( 'OWARK_HEIGHT', DEFAULTS.height ),
		timeout: number( 'OWARK_TIMEOUT', DEFAULTS.timeout ),
		maxBytes: number( 'OWARK_MAX_BYTES', DEFAULTS.maxBytes ),
	};
	if ( process.stdout.isTTY ) {
		throw new Error( `The result is a tar archive, redirect it.\n${ USAGE }` );
	}
} catch ( error ) {
	console.error( error.message );
	process.exit( 2 );
}

const { meta, files } = await capture( url, options );
const directory = mkdtempSync( join( tmpdir(), 'owark-' ) );
const names = [ 'meta.json', ...Object.keys( files ) ];
writeFileSync( join( directory, 'meta.json' ), JSON.stringify( meta, null, '\t' ) + '\n' );
for ( const [ name, content ] of Object.entries( files ) ) {
	writeFileSync( join( directory, name ), content );
}
const tar = spawnSync( 'tar', [ '-cf', '-', '-C', directory, ...names ], { stdio: [ 'ignore', 'inherit', 'inherit' ] } );
rmSync( directory, { recursive: true, force: true } );
if ( meta.error ) {
	console.error( meta.error );
}
// 3: the site says no, which is a result and not a failure.
const failed = meta.refusal ? 3 : 1;
process.exitCode = tar.status !== 0 ? 1 : meta.error ? failed : 0;

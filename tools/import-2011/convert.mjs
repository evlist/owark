// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// Run by convert.sh in the capture image, without network: one archive of the
// service for each copy made by the 2011 plugin.

import { createHash } from 'node:crypto';
import { existsSync } from 'node:fs';
import { appendFile, copyFile, mkdir, open, readdir, readFile, rename, rm, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { gunzipSync, gzipSync } from 'node:zlib';
import { archive } from '/app/src/archive.mjs';
import { capture } from '/app/src/capture.mjs';

const ROOT = '/archives';
const OUT = '/out';
const WORK = '/tmp/work';
const DRY = process.argv.includes( '--dry-run' );

const describe = ( content ) => ( { size: content.length, sha256: createHash( 'sha256' ).update( content ).digest( 'hex' ) } );

const decoded = ( text ) => {
	try {
		return decodeURIComponent( text );
	} catch {
		return text;
	}
};

/**
 * The files of a copy: name => { path, size, utf8 }. wget wrote some names in
 * Latin-1: they are read as such, and the path keeps the bytes of the disk.
 */
async function filesOf( directory ) {
	const files = new Map();
	for ( const entry of await readdir( directory, { withFileTypes: true, encoding: 'buffer' } ) ) {
		if ( entry.isFile() ) {
			const utf8 = Buffer.from( entry.name.toString() ).equals( entry.name );
			const path = Buffer.concat( [ Buffer.from( `${ directory }/` ), entry.name ] );
			files.set( entry.name.toString( utf8 ? 'utf8' : 'latin1' ), { path, utf8, size: ( await stat( path ) ).size } );
		}
	}
	return files;
}

/** An address escaped in Latin-1, as old sites did. */
const latin1 = ( text ) => text.replace( /%([0-9a-f]{2})/gi, ( whole, code ) => String.fromCharCode( parseInt( code, 16 ) ) );

/** The directory of a copy, never outside of the archives. */
function directoryOf( location ) {
	const parts = String( location ?? '' ).split( '/' ).filter( ( part ) => part && part !== '.' );
	return parts.length && ! parts.includes( '..' ) ? join( ROOT, ...parts ) : null;
}

/** Every dated directory of the archives, as a path from their root. */
async function datedDirectories( directory = ROOT, found = [] ) {
	for ( const entry of await readdir( directory, { withFileTypes: true } ) ) {
		if ( entry.isDirectory() ) {
			const path = join( directory, entry.name );
			if ( /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d/.test( entry.name ) ) {
				found.push( path );
			} else {
				await datedDirectories( path, found );
			}
		}
	}
	return found;
}

let dated;

/**
 * Where a copy is. Some are deeper than the table says, the name of the site
 * missing from its path: taken when one directory only ends that way.
 */
async function locate( location ) {
	const directory = directoryOf( location );
	if ( ! directory || existsSync( directory ) ) {
		return { directory };
	}
	dated ??= await datedDirectories();
	const end = directory.slice( ROOT.length );
	const deeper = dated.filter( ( path ) => path.endsWith( end ) );
	return deeper.length === 1 ? { directory: deeper[ 0 ], deeper: true } : { directory: null, candidates: deeper.length };
}

/** The names wget may have given to the page itself, the likeliest first. */
function names( row ) {
	const url = new URL( row.url );
	const last = url.pathname.split( '/' ).pop();
	const bases = [ last ? last + url.search : `index.html${ url.search }` ];
	// The address was final then, and the row may hold the one before the redirection.
	const parts = String( row.location ).split( '/' ).filter( Boolean );
	if ( parts.length > 2 ) {
		bases.push( parts[ parts.length - 2 ] );
	}
	const all = [];
	for ( const base of bases.flatMap( ( b ) => [ b, decoded( b ), latin1( b ) ] ) ) {
		all.push( ...( /\.html?$/i.test( base ) ? [ base ] : [ `${ base }.html`, `${ base }.htm`, base ] ) );
	}
	return [ ...new Set( all ) ].filter( ( name ) => ! name.includes( '/' ) );
}

async function head( path ) {
	const file = await open( path );
	try {
		const { buffer, bytesRead } = await file.read( Buffer.alloc( 65536 ), 0, 65536, 0 );
		return buffer.subarray( 0, bytesRead ).toString( 'latin1' );
	} finally {
		await file.close();
	}
}

async function kindOf( path ) {
	const start = await head( path );
	if ( start.startsWith( '%PDF-' ) ) {
		return 'pdf';
	}
	return /<(!doctype html|html|head|body|title|meta)[\s>]/i.test( start ) ? 'html' : null;
}

/** The page of a copy among its files. */
async function mainFile( files, row ) {
	for ( const name of names( row ) ) {
		const kind = files.has( name ) && await kindOf( files.get( name ).path );
		if ( kind ) {
			return { name, kind, guessed: false };
		}
	}
	// Only when wget said all was well is the largest page taken for it.
	if ( String( row.status ) === '0' ) {
		const pages = [ ...files.keys() ].filter( ( name ) => /\.html?$/i.test( name ) ).sort( ( a, b ) => files.get( b ).size - files.get( a ).size );
		for ( const name of pages ) {
			if ( await kindOf( files.get( name ).path ) === 'html' ) {
				return { name, kind: 'html', guessed: true };
			}
		}
	}
	return null;
}

/** When the server said the page had changed: wget gives that date to the file it kept. */
async function lastModified( files, name, date ) {
	const stem = name.replace( /\.html?$/i, '' );
	for ( const original of [ `${ stem }.orig`, `${ stem }orig`, `${ name }.orig` ] ) {
		if ( files.has( original ) ) {
			const { mtime } = await stat( files.get( original ).path );
			return Math.abs( mtime - new Date( date ) ) > 3_600_000 ? mtime.toISOString() : null;
		}
	}
	return null;
}

/** The copy speaks of the address of then, not of the files it was made from. */
function restore( html, directory, file, row ) {
	const base = pathToFileURL( `${ directory }/` ).href;
	const page = pathToFileURL( join( directory, file ) ).href;
	return html
		.replace( /(Page saved with SingleFile\s+url:[^\n]*\n\s*saved date:)[^\n]*/, `$1 ${ row.date }` )
		.replaceAll( page, row.url )
		.replace( new RegExp( `${ base.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) }([^"'\\s<>)]*)`, 'g' ), ( whole, rest ) => new URL( rest, row.url ).href );
}

/**
 * Where to capture from: the directory itself, or a copy of its files where the
 * names are in UTF-8 and the encoding of the page is said.
 */
async function prepared( directory, files, name, row ) {
	const encoding = /^[A-Za-z0-9._-]+$/.test( row.encoding ?? '' ) ? row.encoding : null;
	const untold = encoding && ! /charset\s*=/i.test( await head( files.get( name ).path ) );
	if ( ! untold && [ ...files.values() ].every( ( file ) => file.utf8 ) ) {
		return directory;
	}
	const work = join( WORK, String( row.id ) );
	await mkdir( work, { recursive: true } );
	for ( const [ file, { path } ] of files ) {
		await copyFile( path, join( work, file ) );
	}
	if ( untold ) {
		await writeFile( join( work, name ), Buffer.concat( [ Buffer.from( `<meta charset="${ encoding }">` ), await readFile( files.get( name ).path ) ] ) );
	}
	return work;
}

async function convert( row ) {
	const target = join( OUT, `${ Number( row.id ) }.tar` );
	if ( existsSync( target ) ) {
		return { result: 'already' };
	}
	const { directory, deeper, candidates } = await locate( row.location );
	if ( ! directory ) {
		return { result: 'no directory', ...( candidates && { detail: `${ candidates } directories end like that` } ) };
	}
	const found = await filesOf( directory );
	const main = await mainFile( found, row );
	if ( ! main ) {
		return { result: 'no page' };
	}
	const told = { result: DRY ? 'would convert' : 'converted', file: main.name, ...( main.guessed && { guessed: true } ), ...( deeper && { found: directory.slice( ROOT.length + 1 ) } ) };
	if ( DRY ) {
		return told;
	}
	let meta = { title: '', versions: {} };
	let files;
	if ( main.kind === 'pdf' ) {
		files = { 'document.pdf': await readFile( found.get( main.name ).path ) };
		meta.files = { 'document.pdf': describe( files[ 'document.pdf' ] ) };
	} else {
		const from = await prepared( directory, found, main.name, row );
		try {
			const done = await capture( pathToFileURL( join( from, main.name ) ).href, { fileRoot: from, gzip: true, thumbnail: true, timeout: 60_000 } );
			if ( done.meta.error ) {
				return { result: 'failed', file: main.name, detail: done.meta.error };
			}
			meta = done.meta;
			const page = Buffer.from( restore( gunzipSync( done.files[ 'page.html.gz' ] ).toString(), from, main.name, row ) );
			files = { ...done.files, 'page.html.gz': gzipSync( page ) };
			meta.files[ 'page.html.gz' ] = { ...describe( files[ 'page.html.gz' ] ), uncompressed: describe( page ) };
		} finally {
			await rm( join( WORK, String( row.id ) ), { recursive: true, force: true } );
		}
	}
	const modified = await lastModified( found, main.name, row.date );
	const conversion = { date: new Date().toISOString(), versions: meta.versions };
	Object.assign( meta, {
		requested: row.url,
		final: row.url,
		status: null,
		date: row.date,
		versions: { saved_by: 'wget, for the Open Web Archive plugin of 2011 (http://owark.org/)' },
		visited: [],
		consent: null,
		refusal: null,
		error: null,
		...( modified && { last_modified: modified } ),
		conversion,
		archive_2011: { id: Number( row.id ), location: row.location, file: main.name, wget_status: Number( row.status ), encoding: row.encoding ?? null, guessed: main.guessed, ...( deeper && { found: directory.slice( ROOT.length + 1 ) } ) },
	} );
	await writeFile( `${ target }.part`, await archive( { meta, files } ) );
	await rename( `${ target }.part`, target );
	return told;
}

const rows = ( await readFile( '/manifest.jsonl', 'utf8' ) ).split( '\n' ).filter( ( line ) => line.startsWith( '{' ) ).map( ( line ) => JSON.parse( line ) );
if ( ! DRY ) {
	await writeFile( join( OUT, 'report.jsonl' ), '' );
}
const counts = {};
for ( const [ index, row ] of rows.entries() ) {
	let done;
	try {
		done = await convert( row );
	} catch ( error ) {
		done = { result: 'failed', detail: error.message.split( '\n' )[ 0 ] };
	}
	counts[ done.result ] = ( counts[ done.result ] ?? 0 ) + 1;
	const line = { id: row.id, url: row.url, wget_status: row.status, ...done };
	if ( ! DRY ) {
		await appendFile( join( OUT, 'report.jsonl' ), `${ JSON.stringify( line ) }\n` );
	}
	console.log( `${ index + 1 }/${ rows.length } ${ done.result } ${ row.url }${ done.detail ? `: ${ done.detail }` : '' }${ done.guessed ? ` (guessed: ${ done.file })` : '' }${ done.found ? ` (found in ${ done.found })` : '' }` );
}
console.log( JSON.stringify( counts ) );

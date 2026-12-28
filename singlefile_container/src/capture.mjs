// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// From one address to a self-contained copy of the rendered page.

import { createHash } from 'node:crypto';
import { readFile, realpath } from 'node:fs/promises';
import { sep } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { chromium } from 'playwright-core';
import { install, singleFileVersion } from './singlefile.mjs';

const { version } = JSON.parse( await readFile( new URL( '../package.json', import.meta.url ) ) );

export const DEFAULTS = {
	screenshot: false,
	fileRoot: '',
	width: 1280,
	height: 900,
	timeout: 90_000,
	maxBytes: 50 * 1024 * 1024,
};

const IDLE_TIMEOUT = 10_000;
const MAX_SCROLLS = 100;

/** Resolves a file: address and returns it only if it lies in the directory we may read. */
async function fileInRoot( url, fileRoot ) {
	const root = await realpath( fileRoot );
	const path = await realpath( fileURLToPath( url ) );
	if ( ! path.startsWith( root.endsWith( sep ) ? root : root + sep ) ) {
		throw new Error( 'file outside of the directory that may be read' );
	}
	return pathToFileURL( path ).href;
}

/** Checks the requested address; returns the address to load. */
async function checkAddress( requested, fileRoot ) {
	const url = new URL( requested );
	if ( url.protocol === 'http:' || url.protocol === 'https:' ) {
		return url.href;
	}
	if ( url.protocol === 'file:' && fileRoot ) {
		return fileInRoot( url, fileRoot );
	}
	throw new Error( `${ url.protocol } addresses are refused` );
}

/** Which resources SingleFile may read when the page itself cannot. */
function resourceFilter( target, fileRoot ) {
	const isFile = target.startsWith( 'file:' );
	return async ( resourceUrl ) => {
		try {
			if ( isFile ) {
				await fileInRoot( new URL( resourceUrl ), fileRoot );
				return true;
			}
			return [ 'http:', 'https:' ].includes( new URL( resourceUrl ).protocol );
		} catch {
			return false;
		}
	};
}

/** Goes down the page so that what is only loaded on scroll gets loaded. */
async function scrollThrough( page ) {
	await page.evaluate( async ( maxScrolls ) => {
		for ( let i = 0; i < maxScrolls && i * window.innerHeight < document.documentElement.scrollHeight; i++ ) {
			window.scrollTo( 0, i * window.innerHeight );
			await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
		}
		window.scrollTo( 0, 0 );
	}, MAX_SCROLLS );
}

/** Waits for the network to be quiet, without failing for the pages that never are. */
async function settle( page ) {
	await page.waitForLoadState( 'networkidle', { timeout: IDLE_TIMEOUT } ).catch( () => {} );
}

async function visit( browser, target, settings, meta, inspect ) {
	const context = await browser.newContext( {
		viewport: { width: settings.width, height: settings.height },
		acceptDownloads: false,
	} );
	const page = await context.newPage();
	const collect = await install(
		await context.newCDPSession( page ),
		meta.requested,
		resourceFilter( target, settings.fileRoot )
	);

	const response = await page.goto( target, { waitUntil: 'load', timeout: settings.timeout } );
	await settle( page );
	meta.final = page.url();
	meta.status = target.startsWith( 'file:' ) ? null : ( response?.status() ?? null );
	if ( meta.status >= 400 ) {
		throw new Error( `HTTP ${ meta.status }` );
	}

	await scrollThrough( page );
	await settle( page );
	await inspect?.( page );

	const data = await collect();
	meta.title = data.title;
	const files = { 'page.html': Buffer.from( data.content ) };
	if ( settings.screenshot ) {
		files[ 'page.png' ] = await page.screenshot( { fullPage: true } );
	}
	for ( const [ name, content ] of Object.entries( files ) ) {
		if ( content.length > settings.maxBytes ) {
			throw new Error( `${ name } is larger than ${ settings.maxBytes } bytes` );
		}
	}
	return files;
}

/**
 * Captures one page in a browser of its own.
 *
 * A failure is not thrown: it is told by meta.error, and no file is returned.
 *
 * @param {string}   requested Address of the page.
 * @param {object}   options   See DEFAULTS.
 * @param {Function} inspect   Called with the loaded page (used by the tests).
 * @returns {Promise<{meta: object, files: object}>} Description and files of the capture.
 */
export async function capture( requested, options = {}, inspect = undefined ) {
	const settings = { ...DEFAULTS, ...options };
	const meta = {
		requested,
		final: null,
		status: null,
		title: null,
		date: new Date().toISOString(),
		versions: { owark: version, singlefile: singleFileVersion, chromium: null },
		files: {},
		error: null,
	};
	let files = {};
	let browser, timer;
	try {
		const target = await checkAddress( requested, settings.fileRoot );
		browser = await chromium.launch( {
			chromiumSandbox: true,
			// Without this argument the style sheets of a local page are lost.
			args: target.startsWith( 'file:' ) ? [ '--allow-file-access-from-files' ] : [],
		} );
		meta.versions.chromium = browser.version();
		const expired = new Promise( ( resolve, reject ) => {
			timer = setTimeout( () => reject( new Error( `not finished after ${ settings.timeout } ms` ) ), settings.timeout );
		} );
		files = await Promise.race( [ visit( browser, target, settings, meta, inspect ), expired ] );
		for ( const [ name, content ] of Object.entries( files ) ) {
			meta.files[ name ] = { size: content.length, sha256: createHash( 'sha256' ).update( content ).digest( 'hex' ) };
		}
	} catch ( error ) {
		meta.error = error.message.split( '\n' )[ 0 ];
	} finally {
		clearTimeout( timer );
		await browser?.close();
	}
	return { meta, files };
}

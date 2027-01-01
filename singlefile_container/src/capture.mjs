// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// From one address to a self-contained copy of the rendered page.

import { createHash } from 'node:crypto';
import { gzipSync } from 'node:zlib';
import { readFile, realpath } from 'node:fs/promises';
import { sep } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { chromium } from 'playwright-core';
import { certificates, isCertificateError } from './certificate.mjs';
import { installConsent } from './consent.mjs';
import { checkAnswer, checkPage, PRODUCT, robotsChecker } from './refusal.mjs';
import { install, singleFileVersion } from './singlefile.mjs';

const { version } = JSON.parse( await readFile( new URL( '../package.json', import.meta.url ) ) );

export const DEFAULTS = {
	screenshot: false,
	thumbnail: false,
	fileRoot: '',
	width: 1280,
	height: 900,
	timeout: 90_000,
	maxBytes: 50 * 1024 * 1024,
	// An AbortSignal stopping the capture.
	signal: null,
	// Whether the copy comes compressed, as page.html.gz.
	gzip: false,
	// Whether a page is taken again, unverified, when its certificate is not accepted.
	anyCertificate: false,
	// The package of Debian, without the wrapper script around it.
	chromium: '/usr/lib/chromium/chromium',
};

const [ major, minor ] = version.split( '.' );
export const USER_AGENT = `${ PRODUCT }/${ major }.${ minor } (+https://github.com/evlist/owark/blob/master/USER_AGENTS.md)`;

const IDLE_TIMEOUT = 10_000;
const MAX_SCROLLS = 100;
const THUMBNAIL_WIDTH = 320;
// The time for what fades, in or out, to be done before the thumbnail.
const FADE_TIME = 1000;
// How long the last resources of a page are waited for.
const LOAD_TIMEOUT = 10_000;
// How many times a page which moves while it is read is read again.
const READINGS = 3;
// The share of the time after which the page is taken as it is.
const HURRY = 0.6;
// What Google and YouTube keep when one rejects all: the refusal, given in advance.
const REFUSALS = [ '.youtube.com', '.google.com' ].map( ( domain ) => ( { name: 'SOCS', value: 'CAI', domain, path: '/', secure: true } ) );

/** Whether a capture was stopped by a screen which only asks for consent. */
export function isConsentScreen( requested, final ) {
	const host = ( address ) => ( URL.canParse( address ) ? new URL( address ).hostname : '' );
	return host( final ).startsWith( 'consent.' ) && ! host( requested ).startsWith( 'consent.' );
}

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

/**
 * Holds every request of the page itself, redirections included, until robots.txt
 * allows it. Returns a function giving what stopped one.
 */
async function guard( cdp, robots, visited ) {
	let stopped = null;
	const { frameTree } = await cdp.send( 'Page.getFrameTree' );
	cdp.on( 'Fetch.requestPaused', async ( { requestId, frameId, request } ) => {
		try {
			if ( frameId === frameTree.frame.id ) {
				visited.push( request.url );
				await robots( request.url );
			}
			await cdp.send( 'Fetch.continueRequest', { requestId } );
		} catch ( error ) {
			stopped ??= error;
			await cdp.send( 'Fetch.failRequest', { requestId, errorReason: 'BlockedByClient' } ).catch( () => {} );
		}
	} );
	await cdp.send( 'Fetch.enable', { patterns: [ { resourceType: 'Document', requestStage: 'Request' } ] } );
	return () => stopped;
}

/** Goes down the page so that what is only loaded on scroll gets loaded. */
async function scrollThrough( page, until ) {
	await page.evaluate( async ( [ maxScrolls, deadline ] ) => {
		for ( let i = 0; i < maxScrolls && Date.now() < deadline && i * window.innerHeight < document.documentElement.scrollHeight; i++ ) {
			window.scrollTo( 0, i * window.innerHeight );
			await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
		}
		window.scrollTo( 0, 0 );
	}, [ MAX_SCROLLS, until ] );
}

/** How long to wait for something, without going past the time to hurry. */
const within = ( delay, hurryAt ) => Math.max( 1, Math.min( delay, hurryAt - Date.now() ) );

/** Waits for the network to be quiet, without failing for the pages that never are. */
async function settle( page, hurryAt ) {
	await page.waitForLoadState( 'networkidle', { timeout: within( IDLE_TIMEOUT, hurryAt ) } ).catch( () => {} );
}

/** The top of the page as it shows now, small; null if it cannot be made. */
async function takeThumbnail( cdp, { width, height } ) {
	try {
		const { data } = await cdp.send( 'Page.captureScreenshot', {
			format: 'jpeg',
			quality: 70,
			clip: { x: 0, y: 0, width, height, scale: THUMBNAIL_WIDTH / width },
		} );
		return Buffer.from( data, 'base64' );
	} catch {
		return null;
	}
}

/** Whether an error says that the page went elsewhere, or reloaded, meanwhile. */
const moved = ( error ) => /context was destroyed|navigated or closed|Cannot find context|SingleFile was not installed/.test( error.message );

/** Reads the page, again if it moves while it is read. */
async function readPage( page, hurryAt, read ) {
	for ( let reading = 1; ; reading++ ) {
		try {
			return await read( reading );
		} catch ( error ) {
			if ( reading >= READINGS || ! moved( error ) || Date.now() >= hurryAt ) {
				throw error;
			}
			// The time for the new page to come, then to load.
			await page.waitForTimeout( 1000 );
			await page.waitForLoadState( 'load', { timeout: within( LOAD_TIMEOUT, hurryAt ) } ).catch( () => {} );
			await settle( page, hurryAt );
		}
	}
}

/** Whether an answer announces a PDF document. */
const announcesPdf = ( answer ) => /^\s*application\/pdf\b/i.test( answer?.headers()[ 'content-type' ] ?? '' );

/**
 * A PDF is kept as it is. It is asked again, outside of the page, with the same
 * refusals; no redirection is followed, as the guard would not see it.
 */
async function takeDocument( context, answer, settings, meta ) {
	const allowed = async ( response ) => {
		meta.status = response.status();
		await checkAnswer( meta.status, await response.headersArray(), { url: answer.url(), statusText: response.statusText(), excerpt: async () => '' } );
		if ( meta.status >= 300 ) {
			throw new Error( `HTTP ${ meta.status }` );
		}
		if ( Number( response.headers()[ 'content-length' ] ) > settings.maxBytes ) {
			throw new Error( `the document is larger than ${ settings.maxBytes } bytes` );
		}
	};
	await allowed( answer );
	const response = await context.request.get( answer.url(), { maxRedirects: 0, timeout: settings.timeout } );
	await allowed( response );
	const body = await response.body();
	if ( body.length > settings.maxBytes ) {
		throw new Error( `the document is larger than ${ settings.maxBytes } bytes` );
	}
	if ( body.subarray( 0, 5 ).toString() !== '%PDF-' ) {
		throw new Error( 'neither a page nor a PDF document' );
	}
	meta.final = answer.url();
	return { 'document.pdf': body };
}

async function visit( browser, target, settings, meta, inspect, progress, unverified ) {
	const hurryAt = Date.now() + settings.timeout * HURRY;
	const isFile = target.startsWith( 'file:' );
	const context = await browser.newContext( {
		viewport: { width: settings.width, height: settings.height },
		userAgent: USER_AGENT,
		acceptDownloads: false,
		// Some pages forbid what SingleFile does with their text (Trusted Types).
		bypassCSP: true,
		ignoreHTTPSErrors: Boolean( unverified ),
	} );
	// The hosts whose certificate will be looked at.
	context.on( 'request', ( request ) => unverified?.add( request.url() ) );
	await context.addCookies( REFUSALS );
	const page = await context.newPage();
	// A page which reloads must not be put back where it was read: that may reload it again.
	await page.addInitScript( () => {
		history.scrollRestoration = 'manual';
	} );
	const answerBanner = await installConsent( page );
	const cdp = await context.newCDPSession( page );
	const collect = await install( cdp, meta.requested, resourceFilter( target, settings.fileRoot ), settings.maxBytes );
	const stopped = isFile
		? () => null
		: await guard( cdp, robotsChecker( context.request, settings.timeout, ( url ) => unverified?.add( url ) ), meta.visited );

	// The last answer the page itself got: a script may have moved it elsewhere.
	let answer = null;
	page.on( 'response', ( response ) => {
		const request = response.request();
		if ( ! isFile && request.isNavigationRequest() && request.frame() === page.mainFrame() ) {
			answer = response;
		}
	} );

	async function check() {
		if ( stopped() ) {
			throw stopped();
		}
		if ( isFile ) {
			return;
		}
		meta.status = answer.status();
		await checkAnswer( meta.status, await answer.headersArray(), {
			url: answer.url(),
			statusText: answer.statusText(),
			excerpt: () => page.evaluate( () => document.body?.innerText.replace( /\s+/g, ' ' ).trim() ?? '' ).catch( () => '' ),
		} );
		if ( meta.status >= 400 ) {
			throw new Error( `HTTP ${ meta.status }` );
		}
		await checkPage( page );
	}

	// When the time runs short, what is still coming is given up.
	const hurry = setTimeout( () => cdp.send( 'Page.stopLoading' ).catch( () => {} ), settings.timeout * HURRY );
	page.once( 'close', () => clearTimeout( hurry ) );

	progress.stage = 'loading';
	try {
		await page.goto( target, { waitUntil: 'domcontentloaded', timeout: within( settings.timeout, hurryAt ) } );
	} catch ( error ) {
		// Chromium gives an error for a refusal without a body: the answer says why.
		// A page still coming when the time runs short is taken as far as it came.
		// Chromium downloads what it does not show: a PDF, or something else.
		if ( ! stopped() && answer?.status() < 300 && /Download is starting/.test( error.message ) ) {
			progress.stage = 'reading the document';
			return takeDocument( context, answer, settings, meta );
		}
		const late = Date.now() >= hurryAt && answer;
		if ( stopped() || ! answer || ( answer.status() < 400 && ! late ) ) {
			throw stopped() ?? error;
		}
		await cdp.send( 'Page.stopLoading' ).catch( () => {} );
	}
	if ( announcesPdf( answer ) && answer.status() < 300 ) {
		progress.stage = 'reading the document';
		return takeDocument( context, answer, settings, meta );
	}
	// Some resource may never come: the page is taken as it is then.
	await page.waitForLoadState( 'load', { timeout: within( LOAD_TIMEOUT, hurryAt ) } ).catch( () => {} );
	await settle( page, hurryAt );
	meta.final = page.url();
	await check();

	progress.stage = 'answering the cookie banner';
	if ( Date.now() < hurryAt ) {
		meta.consent = await answerBanner();
		if ( meta.consent ) {
			await settle( page, hurryAt );
		}
	}
	let thumbnail = null;
	const data = await readPage( page, hurryAt, async ( reading ) => {
		const hurried = Date.now() >= hurryAt;
		// The last time without going down: what moves a page is often that.
		if ( reading < READINGS && ! hurried ) {
			progress.stage = 'going down the page';
			await scrollThrough( page, hurryAt );
			await settle( page, hurryAt );
		}
		// Once back at the top: what comes late has come, and a banner just answered is gone.
		if ( settings.thumbnail ) {
			await page.waitForTimeout( within( FADE_TIME, hurryAt ) );
			thumbnail = await takeThumbnail( cdp, settings );
		}
		await inspect?.( page );
		progress.stage = 'making the copy';
		return collect( page, { still: reading === READINGS || hurried, hurried } );
	} );
	meta.title = data.title;
	const files = { 'page.html': Buffer.from( data.content ) };
	if ( thumbnail ) {
		files[ 'thumb.jpg' ] = thumbnail;
	}
	if ( settings.screenshot ) {
		files[ 'page.png' ] = await page.screenshot( { fullPage: true } );
	}
	// Again: the page may have moved, or said no, while it was being read.
	meta.final = page.url();
	await check();
	if ( isConsentScreen( meta.requested, meta.final ) ) {
		throw new Error( 'stopped at the consent screen' );
	}
	for ( const [ name, content ] of Object.entries( files ) ) {
		if ( content.length > settings.maxBytes ) {
			throw new Error( `${ name } is larger than ${ settings.maxBytes } bytes` );
		}
	}
	return files;
}

const describe = ( content ) => ( {
	size: content.length,
	sha256: createHash( 'sha256' ).update( content ).digest( 'hex' ),
} );

/** One attempt: with a set of the addresses asked, certificates are not verified. */
async function attempt( requested, settings, inspect, unverified ) {
	const meta = {
		requested,
		final: null,
		status: null,
		title: null,
		date: new Date().toISOString(),
		versions: { owark: version, singlefile: singleFileVersion, chromium: null },
		files: {},
		visited: [],
		consent: null,
		refusal: null,
		error: null,
	};
	let files = {};
	let browser, timer;
	const abort = () => browser?.close().catch( () => {} );
	settings.signal?.addEventListener( 'abort', abort, { once: true } );
	try {
		settings.signal?.throwIfAborted();
		const target = await checkAddress( requested, settings.fileRoot );
		browser = await chromium.launch( {
			chromiumSandbox: true,
			executablePath: settings.chromium,
			args: [
				// Also for what is read outside of the page, which the context does not cover.
				`--user-agent=${ USER_AGENT }`,
				// Without this one the style sheets of a local page are lost.
				...( target.startsWith( 'file:' ) ? [ '--allow-file-access-from-files' ] : [] ),
			],
		} );
		meta.versions.chromium = browser.version();
		settings.signal?.throwIfAborted();
		const progress = { stage: 'starting' };
		const expired = new Promise( ( resolve, reject ) => {
			timer = setTimeout( () => reject( new Error( `not finished after ${ settings.timeout } ms (while ${ progress.stage })` ) ), settings.timeout );
		} );
		files = await Promise.race( [ visit( browser, target, settings, meta, inspect, progress, unverified ), expired ] );
		if ( settings.gzip && files[ 'page.html' ] ) {
			const { 'page.html': page, ...others } = files;
			files = { 'page.html.gz': gzipSync( page ), ...others };
			meta.files[ 'page.html.gz' ] = { ...describe( files[ 'page.html.gz' ] ), uncompressed: describe( page ) };
		}
		for ( const [ name, content ] of Object.entries( files ) ) {
			meta.files[ name ] ??= describe( content );
		}
	} catch ( error ) {
		// Stopping closes the browser, whose own complaint says nothing.
		const cause = settings.signal?.aborted ? settings.signal.reason : error;
		meta.error = cause.message.split( '\n' )[ 0 ];
		meta.refusal = error.refusal ?? null;
	} finally {
		clearTimeout( timer );
		settings.signal?.removeEventListener( 'abort', abort );
		await browser?.close();
	}
	return { meta, files };
}

/**
 * Captures one page in a browser of its own.
 *
 * A failure is not thrown: it is told by meta.error, and no file is returned.
 * With anyCertificate, a page whose certificate is not accepted is taken again
 * without verification, and meta.certificate says what was wrong.
 *
 * @param {string}   requested Address of the page.
 * @param {object}   options   See DEFAULTS.
 * @param {Function} inspect   Called with the loaded page (used by the tests).
 * @returns {Promise<{meta: object, files: object}>} Description and files of the capture.
 */
export async function capture( requested, options = {}, inspect = undefined ) {
	const settings = { ...DEFAULTS, ...options };
	const first = await attempt( requested, settings, inspect );
	if ( ! settings.anyCertificate || ! first.meta.error || ! isCertificateError( first.meta.error ) || settings.signal?.aborted ) {
		return first;
	}
	const asked = new Set( [ requested ] );
	const second = await attempt( requested, settings, inspect, asked );
	const { meta } = second;
	for ( const address of [ ...meta.visited, meta.final ] ) {
		if ( address ) {
			asked.add( address );
		}
	}
	meta.certificate = { error: first.meta.error, ...await certificates( asked ) };
	if ( meta.certificate.problems.some( ( p ) => p.errors.includes( 'revoked' ) ) ) {
		return first;
	}
	return second;
}

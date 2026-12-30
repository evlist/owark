// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// Runs SingleFile in a page of a browser we launched ourselves.
//
// This is the only file that relies on internal modules of single-file-cli
// (AGPL-3.0-or-later): check it when the version changes.

import { DEFAULT_OPTIONS } from '../node_modules/single-file-cli/single-file-cli-api.js';
import {
	getHookScriptSource,
	getPageDataScriptSource,
	getPageOptions,
	getScriptSource,
} from '../node_modules/single-file-cli/lib/single-file-script.js';
import { version } from '../node_modules/single-file-cli/lib/version.js';

export const singleFileVersion = version;

const WORLD = 'owark';
const DATA = 'owarkPageData';
const FETCH = '__singleFileFetch';
// A resource which does not answer is left out after this long, in milliseconds.
const RESOURCE_TIMEOUT = 10_000;
const HURRIED_TIMEOUT = 3_000;
// What the data of a page may hold beyond the page itself: it comes as JSON.
const ROOM = 1.5;

/**
 * Chromium joins the values of a header sent several times with line breaks,
 * which the page refuses.
 */
function usableHeaders( headers ) {
	return Object.fromEntries(
		Object.entries( headers )
			.filter( ( [ name ] ) => /^[!#$%&'*+.^_`|~0-9a-z-]+$/i.test( name ) )
			.map( ( [ name, value ] ) => [ name, String( value ).replace( /[\0\r\n]+/g, ', ' ) ] )
	);
}

/**
 * Installs SingleFile in a page that has not navigated yet.
 *
 * @param {object}   cdp     CDP session of the page.
 * @param {string}   url     Address that will be captured.
 * @param {Function} allowed Says whether a resource the page could not fetch may be read.
 * @param {number}   maxBytes The largest page wanted.
 * @returns {Function} Call it with the page after the load to get the data of the copy.
 */
export async function install( cdp, url, allowed, maxBytes ) {
	const options = { ...DEFAULT_OPTIONS, url, networkTimeout: RESOURCE_TIMEOUT };
	const hook = getHookScriptSource( options );
	const script = await getScriptSource( options );
	let data = '';
	let received, failed;
	const pageData = new Promise( ( resolve, reject ) => {
		received = resolve;
		failed = reject;
	} );
	pageData.catch( () => {} );

	/** Installs SingleFile in all that one CDP session reaches. */
	async function attach( cdp ) {
		const contexts = new Map();
		await cdp.send( 'Page.enable' );
		cdp.on( 'Runtime.executionContextCreated', ( { context } ) => {
			if ( context.name === WORLD ) {
				contexts.set( context.auxData.frameId, context.id );
			}
		} );
		await cdp.send( 'Runtime.enable' );
		// At once also in a document already loaded.
		await cdp.send( 'Page.addScriptToEvaluateOnNewDocument', { source: hook, runImmediately: true } );
		await cdp.send( 'Page.addScriptToEvaluateOnNewDocument', { source: script, worldName: WORLD, runImmediately: true } );
		for ( const name of [ DATA, FETCH ] ) {
			await cdp.send( 'Runtime.addBinding', { name, executionContextName: WORLD } );
		}

		// Reads a resource with the network stack of the browser, outside of the rules of the page.
		async function load( frameId, resourceUrl ) {
			if ( ! ( await allowed( resourceUrl ) ) ) {
				throw new Error( 'refused' );
			}
			const { resource } = await cdp.send( 'Network.loadNetworkResource', {
				frameId,
				url: resourceUrl,
				options: { disableCache: false, includeCredentials: false },
			} );
			if ( ! resource.success ) {
				throw new Error( resource.netErrorName || 'failed' );
			}
			const chunks = [];
			let chunk;
			let size = 0;
			do {
				chunk = await cdp.send( 'IO.read', { handle: resource.stream } );
				chunks.push( Buffer.from( chunk.data, chunk.base64Encoded ? 'base64' : 'utf8' ) );
				size += chunks.at( -1 ).length;
			} while ( ! chunk.eof && size <= maxBytes );
			await cdp.send( 'IO.close', { handle: resource.stream } );
			if ( size > maxBytes ) {
				throw new Error( 'too large' );
			}
			return {
				url: resourceUrl,
				status: resource.httpStatusCode || 200,
				headers: usableHeaders( resource.headers || {} ),
				data: Buffer.concat( chunks ).toString( 'base64' ),
			};
		}

		cdp.on( 'Runtime.bindingCalled', async ( { name, payload, executionContextId } ) => {
			try {
				if ( name === DATA ) {
					if ( payload ) {
						// Stopped on the way: a page far too large would fill the memory.
						if ( data.length + payload.length > maxBytes * ROOM ) {
							data = '';
							failed( new Error( `the page is larger than ${ maxBytes } bytes` ) );
						} else {
							data += payload;
						}
					} else {
						received( JSON.parse( data ) );
					}
				} else if ( name === FETCH ) {
					const { requestId, url: resourceUrl } = JSON.parse( payload );
					const frameId = [ ...contexts ].find( ( [ , id ] ) => id === executionContextId )?.[ 0 ];
					let answer;
					try {
						answer = [ '__singleFileResolveFetch', await load( frameId, resourceUrl ) ];
					} catch ( error ) {
						answer = [ '__singleFileRejectFetch', { error: error.message } ];
					}
					const { exceptionDetails } = await cdp.send( 'Runtime.evaluate', {
						contextId: executionContextId,
						expression: `${ answer[ 0 ] }(${ Number( requestId ) },${ JSON.stringify( answer[ 1 ] ) })`,
					} );
					if ( exceptionDetails ) {
						// The page would wait for this answer until the end of the capture.
						throw new Error( `answer refused by the page: ${ resourceUrl }` );
					}
				}
			} catch ( error ) {
				failed( error );
			}
		} );

		return contexts;
	}

	const contexts = await attach( cdp );

	/**
	 * Chromium runs the frames of another site in a process of their own, which
	 * the session of the page does not reach.
	 */
	async function attachFrames( page ) {
		for ( const frame of page.frames().slice( 1 ) ) {
			try {
				await attach( await page.context().newCDPSession( frame ) );
			} catch ( error ) {
				if ( ! frame.isDetached() && ! error.message.includes( 'does not have a separate CDP session' ) ) {
					throw error;
				}
			}
		}
	}

	// `still`: without the scrolling SingleFile does to get what loads late.
	// `hurried`: each resource not there at once is left out.
	return async function collect( page, { still = false, hurried = false } = {} ) {
		await attachFrames( page );
		const { frameTree } = await cdp.send( 'Page.getFrameTree' );
		const contextId = contexts.get( frameTree.frame.id );
		if ( ! contextId ) {
			throw new Error( 'SingleFile was not installed in the page' );
		}
		const names = [ null, null, DATA, null, null, null, null ];
		const { exceptionDetails } = await cdp.send( 'Runtime.evaluate', {
			expression: `(${ getPageDataScriptSource.toString() })(${ JSON.stringify( getPageOptions( {
				...options,
				...( still && { loadDeferredContent: false } ),
				...( hurried && { networkTimeout: HURRIED_TIMEOUT } ),
			} ) ) },${ JSON.stringify( names ) })`,
			awaitPromise: true,
			contextId,
		} );
		if ( exceptionDetails ) {
			throw new Error( exceptionDetails.exception?.description || exceptionDetails.text );
		}
		return pageData;
	};
}

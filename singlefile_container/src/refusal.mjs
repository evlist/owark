// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// What a site says about being archived.

export const PRODUCT = 'owark';
const MAX_ROBOTS_BYTES = 500 * 1024;

export class Refusal extends Error {
	constructor( reason, detail, retryAfter = null ) {
		super( `refused: ${ detail }` );
		this.refusal = { reason, detail, retryAfter };
	}
}

/** Returns the rules of robots.txt that apply to us (RFC 9309). */
export function robotsRules( text ) {
	const groups = [];
	let group = null;
	let naming = false;
	for ( const line of text.split( /\r\n|\r|\n/ ) ) {
		const found = line.replace( /#.*/, '' ).match( /^\s*([a-z-]+)\s*:\s*(.*?)\s*$/i );
		if ( ! found ) {
			continue;
		}
		const key = found[ 1 ].toLowerCase();
		const value = found[ 2 ];
		if ( key === 'user-agent' ) {
			if ( ! naming ) {
				group = { agents: [], rules: [] };
				groups.push( group );
				naming = true;
			}
			group.agents.push( value.toLowerCase().replace( /\/.*/, '' ) );
		} else if ( key === 'allow' || key === 'disallow' ) {
			naming = false;
			if ( group && value ) {
				group.rules.push( { allow: key === 'allow', path: normalisePath( value ) } );
			}
		}
	}
	const named = groups.filter( ( g ) => g.agents.includes( PRODUCT ) );
	const chosen = named.length ? named : groups.filter( ( g ) => g.agents.includes( '*' ) );
	return chosen.flatMap( ( g ) => g.rules );
}

/** Writes a path one way, so that a rule and an address can be compared. */
function normalisePath( path ) {
	return path
		.replace( /[^\x21-\x7e]+/g, ( part ) => encodeURIComponent( part ) )
		.replace( /%([0-9a-f]{2})/gi, ( whole, hex ) => {
			const character = String.fromCharCode( parseInt( hex, 16 ) );
			return /[a-z0-9._~-]/i.test( character ) ? character : `%${ hex.toUpperCase() }`;
		} );
}

/** Whether a rule matches. Done without a regular expression built from the site's text. */
function matches( rule, path ) {
	const anchored = rule.endsWith( '$' );
	const parts = ( anchored ? rule.slice( 0, -1 ) : rule ).split( '*' );
	if ( ! path.startsWith( parts[ 0 ] ) ) {
		return false;
	}
	let at = parts[ 0 ].length;
	for ( let i = 1; i < parts.length; i++ ) {
		if ( anchored && i === parts.length - 1 ) {
			return path.length - parts[ i ].length >= at && path.endsWith( parts[ i ] );
		}
		const found = path.indexOf( parts[ i ], at );
		if ( found < 0 ) {
			return false;
		}
		at = found + parts[ i ].length;
	}
	return ! anchored || at === path.length;
}

/** The longest rule wins, and Allow on a tie. */
export function allows( rules, path ) {
	const wanted = normalisePath( path );
	let best = { allow: true, path: '' };
	for ( const rule of rules ) {
		const longer = rule.path.length - best.path.length;
		if ( ( longer > 0 || ( longer === 0 && rule.allow ) ) && matches( rule.path, wanted ) ) {
			best = rule;
		}
	}
	return best.allow;
}

/**
 * Returns a function that throws a Refusal when robots.txt forbids an address.
 *
 * @param {object} request Playwright's request context.
 * @param {number} timeout In milliseconds.
 */
export function robotsChecker( request, timeout ) {
	const sites = new Map();

	async function read( origin ) {
		let response;
		try {
			response = await request.get( `${ origin }/robots.txt`, { timeout, maxRedirects: 5 } );
		} catch ( error ) {
			throw new Error( `robots.txt cannot be read: ${ error.message.split( '\n' )[ 0 ] }` );
		}
		const status = response.status();
		if ( status === 429 || status >= 500 ) {
			throw new Refusal( 'robots.txt', `robots.txt answers HTTP ${ status }`, response.headers()[ 'retry-after' ] ?? null );
		}
		if ( status !== 200 ) {
			return [];
		}
		return robotsRules( ( await response.body() ).subarray( 0, MAX_ROBOTS_BYTES ).toString( 'utf8' ) );
	}

	return async function check( address ) {
		const url = new URL( address );
		if ( url.protocol !== 'http:' && url.protocol !== 'https:' ) {
			return;
		}
		if ( ! sites.has( url.origin ) ) {
			sites.set( url.origin, read( url.origin ) );
		}
		if ( ! allows( await sites.get( url.origin ), url.pathname + url.search ) ) {
			throw new Refusal( 'robots.txt', `robots.txt disallows ${ url.href }` );
		}
	};
}

/** Whether a list of directives, as in X-Robots-Tag or a robots meta, holds noarchive. */
function holdsNoarchive( value ) {
	let forUs = true;
	for ( let directive of value.split( ',' ) ) {
		directive = directive.trim().toLowerCase();
		const scoped = directive.match( /^([^:\s]+)\s*:\s*(.*)$/ );
		// Some directives take a value; anything else before a colon names a robot.
		if ( scoped && ! /^(unavailable_after|max-snippet|max-image-preview|max-video-preview)$/.test( scoped[ 1 ] ) ) {
			forUs = scoped[ 1 ] === PRODUCT;
			directive = scoped[ 2 ];
		}
		if ( forUs && directive === 'noarchive' ) {
			return true;
		}
	}
	return false;
}

/**
 * Throws when the answer to the request of the page says no.
 *
 * @param {number} status HTTP status.
 * @param {Array}  list   The headers as { name, value }, one entry per header sent.
 */
export function checkAnswer( status, list ) {
	const headers = Object.fromEntries( list.map( ( { name, value } ) => [ name.toLowerCase(), value ] ) );
	const tags = list.filter( ( h ) => h.name.toLowerCase() === 'x-robots-tag' ).map( ( h ) => h.value );
	const retryAfter = headers[ 'retry-after' ] ?? null;
	if ( headers[ 'cf-mitigated' ] === 'challenge' ) {
		throw new Refusal( 'challenge', `verification page (HTTP ${ status })`, retryAfter );
	}
	if ( [ 401, 403, 429 ].includes( status ) ) {
		throw new Refusal( 'http', `HTTP ${ status }`, retryAfter );
	}
	// Each header apart: a robot named in one does not reach into the next.
	if ( tags.some( holdsNoarchive ) ) {
		throw new Refusal( 'noarchive', 'X-Robots-Tag: noarchive' );
	}
}

/** Throws when the page itself says no. */
export async function checkPage( page ) {
	const contents = await page.evaluate(
		( product ) => [ ...document.querySelectorAll( 'meta[name][content]' ) ]
			.filter( ( meta ) => [ 'robots', product ].includes( meta.name.trim().toLowerCase() ) )
			.map( ( meta ) => meta.content ),
		PRODUCT
	);
	if ( contents.some( holdsNoarchive ) ) {
		throw new Refusal( 'noarchive', 'robots meta: noarchive' );
	}
}

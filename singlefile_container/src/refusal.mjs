// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// What a site says about being archived.

export const PRODUCT = 'owark-archiver';
// The names obeyed, the closest first: a site may name the archiver, or all of owark.
export const NAMES = [ PRODUCT, 'owark' ];
const MAX_ROBOTS_BYTES = 500 * 1024;

const MAX_TEXT = 500;
// The headers that tell why, or what to do. Never the cookies.
const TELLING_HEADERS = /^(retry-after|server|date|content-type|x-robots-tag|cf-mitigated|cf-ray|www-authenticate|(x-)?ratelimit.*)$/;

/** What a site wrote is kept short: whoever shows it must still escape it. */
export const clip = ( text ) => String( text ).slice( 0, MAX_TEXT );

/** The date a Retry-After header means, or null. */
export function retryDate( value, now = Date.now() ) {
	if ( value === null || value === undefined ) {
		return null;
	}
	const date = new Date( /^\s*\d+\s*$/.test( value ) ? now + Number( value ) * 1000 : value );
	return Number.isNaN( date.getTime() ) ? null : date.toISOString();
}

/**
 * A site saying no. `code` is stable, to act on and translate; `detail` is a
 * sentence in English; `facts` is what was seen.
 */
export class Refusal extends Error {
	constructor( code, detail, url, facts = {}, retryAfter = null ) {
		super( `refused: ${ detail }` );
		this.refusal = {
			reason: code.split( '.' )[ 0 ],
			code,
			detail,
			url,
			retryAfter: retryAfter === null ? null : clip( retryAfter ),
			retryAt: retryDate( retryAfter ),
			...facts,
		};
	}
}

/** Returns the rules of robots.txt that apply to us (RFC 9309). */
export function robotsRules( text ) {
	const groups = [];
	let group = null;
	let naming = false;
	for ( const [ index, line ] of text.split( /\r\n|\r|\n/ ).entries() ) {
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
				group.rules.push( {
					allow: key === 'allow',
					path: normalisePath( value ),
					text: clip( line.replace( /#.*/, '' ).trim() ),
					line: index + 1,
				} );
			}
		}
	}
	const agent = NAMES.find( ( name ) => groups.some( ( g ) => g.agents.includes( name ) ) ) ?? '*';
	const chosen = groups.filter( ( g ) => g.agents.includes( agent ) );
	return chosen.flatMap( ( g ) => g.rules.map( ( rule ) => ( { ...rule, group: agent } ) ) );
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

/** The rule that decides for a path: the longest, and Allow on a tie. */
export function ruling( rules, path ) {
	const wanted = normalisePath( path );
	let best = { allow: true, path: '' };
	for ( const rule of rules ) {
		const longer = rule.path.length - best.path.length;
		if ( ( longer > 0 || ( longer === 0 && rule.allow ) ) && matches( rule.path, wanted ) ) {
			best = rule;
		}
	}
	return best;
}

export const allows = ( rules, path ) => ruling( rules, path ).allow;

/**
 * Returns a function that throws a Refusal when robots.txt forbids an address.
 *
 * @param {object} request Playwright's request context.
 * @param {number} timeout In milliseconds.
 * @param {Function} answered Told where each robots.txt came from.
 */
export function robotsChecker( request, timeout, answered = () => {} ) {
	const sites = new Map();

	async function read( origin ) {
		const address = `${ origin }/robots.txt`;
		let response;
		try {
			response = await request.get( address, { timeout, maxRedirects: 5 } );
		} catch ( error ) {
			throw new Error( `robots.txt cannot be read: ${ error.message.split( '\n' )[ 0 ] }` );
		}
		answered( response.url() );
		const status = response.status();
		const robots = { url: response.url(), status };
		if ( status === 429 || status >= 500 ) {
			return { robots, unavailable: response.headers()[ 'retry-after' ] ?? null, rules: null };
		}
		if ( status !== 200 ) {
			return { robots, rules: [] };
		}
		const text = ( await response.body() ).subarray( 0, MAX_ROBOTS_BYTES ).toString( 'utf8' );
		return { robots, rules: robotsRules( text ) };
	}

	return async function check( address ) {
		const url = new URL( address );
		if ( url.protocol !== 'http:' && url.protocol !== 'https:' ) {
			return;
		}
		if ( ! sites.has( url.origin ) ) {
			sites.set( url.origin, read( url.origin ) );
		}
		const { robots, rules, unavailable } = await sites.get( url.origin );
		if ( rules === null ) {
			throw new Refusal( 'robots.unavailable', `robots.txt answers HTTP ${ robots.status }`, url.href, { robots }, unavailable );
		}
		const rule = ruling( rules, url.pathname + url.search );
		if ( ! rule.allow ) {
			const facts = { robots: { ...robots, group: rule.group, rule: rule.text, line: rule.line } };
			throw new Refusal( 'robots.disallow', `robots.txt disallows ${ url.href }`, url.href, facts );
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
			forUs = NAMES.includes( scoped[ 1 ] );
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
 * @param {number}   status  HTTP status.
 * @param {Array}    list    The headers as { name, value }, one entry per header sent.
 * @param {object}   answer  Its url, statusText and excerpt (a function reading the text shown).
 */
export async function checkAnswer( status, list, { url = null, statusText = '', excerpt = null } = {} ) {
	const headers = Object.fromEntries( list.map( ( { name, value } ) => [ name.toLowerCase(), value ] ) );
	const tags = list.filter( ( h ) => h.name.toLowerCase() === 'x-robots-tag' ).map( ( h ) => h.value );
	const retryAfter = headers[ 'retry-after' ] ?? null;
	const http = {
		status,
		statusText: clip( statusText ),
		headers: list
			.filter( ( h ) => TELLING_HEADERS.test( h.name.toLowerCase() ) )
			.slice( 0, 20 )
			.map( ( h ) => ( { name: h.name.toLowerCase(), value: clip( h.value ) } ) ),
	};
	// What the site says to whom it turns away, often the most useful of all.
	const said = async () => ( { ...http, excerpt: excerpt ? clip( await excerpt() ) : null } );
	if ( headers[ 'cf-mitigated' ] === 'challenge' ) {
		throw new Refusal( 'challenge.cloudflare', `verification page (HTTP ${ status })`, url, { http: await said() }, retryAfter );
	}
	if ( [ 401, 403, 429 ].includes( status ) ) {
		throw new Refusal( `http.${ status }`, `HTTP ${ status }`, url, { http: await said() }, retryAfter );
	}
	// Each header apart: a robot named in one does not reach into the next.
	const tag = tags.find( holdsNoarchive );
	if ( tag !== undefined ) {
		const noarchive = { source: 'X-Robots-Tag', value: clip( tag ) };
		throw new Refusal( 'noarchive.header', 'X-Robots-Tag: noarchive', url, { noarchive, http } );
	}
}

/** Throws when the page itself says no. */
export async function checkPage( page ) {
	const metas = await page.evaluate(
		( names ) => [ ...document.querySelectorAll( 'meta[name][content]' ) ]
			.filter( ( meta ) => names.includes( meta.name.trim().toLowerCase() ) )
			.map( ( meta ) => ( { name: meta.name, value: meta.content } ) ),
		[ 'robots', ...NAMES ]
	);
	const meta = metas.find( ( m ) => holdsNoarchive( m.value ) );
	if ( meta ) {
		const noarchive = { source: 'meta', name: clip( meta.name ), value: clip( meta.value ) };
		throw new Refusal( 'noarchive.meta', 'robots meta: noarchive', page.url(), { noarchive } );
	}
}

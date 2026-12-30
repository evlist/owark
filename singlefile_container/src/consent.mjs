// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// Answers the cookie banners with a refusal, with the content script and the
// rules of autoconsent (MPL-2.0). Nothing is ever accepted.

import { readFile } from 'node:fs/promises';
import { filterCompactRules } from '../node_modules/@duckduckgo/autoconsent/dist/autoconsent.esm.js';

const PACKAGE = new URL( '../node_modules/@duckduckgo/autoconsent/', import.meta.url );
const script = await readFile( new URL( 'dist/autoconsent.playwright.js', PACKAGE ), 'utf8' );
const rules = JSON.parse( await readFile( new URL( 'rules/compact-rules.json', PACKAGE ) ) );

// How long a banner may take to show, and then to be answered.
// (An unknown one is only looked for after some tries.)
const APPEAR = 3_000;
const ANSWER = 10_000;
// A page full of advertisements has hundreds of frames, and each one asks for
// the rules: only the first ones get them, or the memory of the process goes.
const FRAMES = 20;

const config = {
	enabled: true,
	autoAction: 'optOut',
	disabledCmps: [],
	// A banner which cannot be answered is left to be seen.
	enablePrehide: false,
	enableCosmeticRules: true,
	detectRetries: 20,
	detectMultipleCmps: true,
	// Also the banners no rule knows, when they have a button which refuses.
	enableHeuristicDetection: true,
	heuristicMode: 'reject',
};

/**
 * Installs autoconsent in a page that has not navigated yet.
 *
 * @param {object} page Page of Playwright.
 * @returns {Function} Waits for the banner, if any, and tells what was done.
 */
export async function installConsent( page ) {
	let found = null;
	let done = false;
	let changed = () => {};
	let frames = 0;

	await page.exposeBinding( 'autoconsentSendMessage', async ( { frame }, message ) => {
		const send = ( answer ) => frame.evaluate( ( sent ) => window.autoconsentReceiveMessage( sent ), answer );
		try {
			if ( message.type === 'init' ) {
				const mainFrame = frame === page.mainFrame();
				if ( mainFrame || frames++ < FRAMES ) {
					// Only the rules which may apply to this frame.
					const compact = filterCompactRules( rules, { url: message.url ?? frame.url(), mainFrame } );
					await send( { type: 'initResp', config, rules: { compact } } );
				}
			} else if ( message.type === 'eval' ) {
				// Some rules ask the frame itself; it is the frame which sent the code.
				const result = await frame.evaluate( message.code ).catch( () => false );
				await send( { type: 'evalResp', id: message.id, result } );
			} else if ( message.type === 'popupFound' ) {
				found ??= { banner: message.cmp, refused: false };
			} else if ( message.type === 'optOutResult' && found ) {
				found.refused ||= message.result;
			} else if ( message.type === 'autoconsentDone' ) {
				done = true;
			}
		} catch {
			// The frame has moved or gone.
		}
		changed();
	} );
	await page.addInitScript( { content: script } );

	const until = ( condition, delay ) => new Promise( ( resolve ) => {
		const timer = setTimeout( resolve, delay );
		changed = () => {
			if ( condition() ) {
				clearTimeout( timer );
				resolve();
			}
		};
		changed();
	} );

	return async function answered() {
		await until( () => found, APPEAR );
		if ( found ) {
			await until( () => done, ANSWER );
		}
		return found;
	};
}

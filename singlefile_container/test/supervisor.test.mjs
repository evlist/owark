// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

import assert from 'node:assert/strict';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, test } from 'node:test';
import { setTimeout as sleep } from 'node:timers/promises';
import { call } from '../src/client.mjs';
import { serve } from '../src/service.mjs';
import { createUpdater, parsePolicy } from '../src/supervisor.mjs';

/** Debian and the image, as the test decides. */
function fake() {
	const system = {
		done: [],
		installed: '1.0',
		offered: '1.0',
		broken: {},
		async refresh() {
			this.fail( 'refresh' );
		},
		async versions() {
			return { current: this.installed, available: this.offered === this.installed ? null : this.offered };
		},
		async upgrade() {
			this.done.push( 'upgrade' );
			this.fail( 'upgrade' );
			this.installed = this.offered;
		},
		async test() {
			this.done.push( 'test' );
			this.fail( 'test' );
		},
		fail( what ) {
			if ( this.broken[ what ] ) {
				throw new Error( this.broken[ what ] );
			}
		},
	};
	const states = [];
	const updater = createUpdater( system, async ( state ) => states.push( state ) );
	return { system, states, updater };
}

describe( 'the updates', () => {
	test( 'opens after the tests, and does not test again for nothing', async () => {
		const { system, updater } = fake();
		await updater.check();
		assert.equal( updater.state().status, 'ok' );
		await updater.check();
		assert.deepEqual( system.done, [ 'test' ] );
	} );

	test( 'freezes before updating, then opens', async () => {
		const { system, states, updater } = fake();
		await updater.check();
		system.offered = '1.1';
		states.length = 0;
		await updater.check();
		const frozen = states.find( ( s ) => s.status === 'frozen' );
		assert.equal( frozen.reason, 'chromium-update' );
		assert.equal( frozen.available, '1.1' );
		assert.deepEqual( system.done, [ 'test', 'upgrade', 'test' ] );
		assert.deepEqual( [ updater.state().status, updater.state().current, updater.state().available ], [ 'ok', '1.1', null ] );
	} );

	test( 'stays frozen with a report while the tests fail', async () => {
		const { system, updater } = fake();
		system.broken.test = 'no sandbox';
		await updater.check();
		assert.deepEqual( [ updater.state().reason, updater.state().report ], [ 'tests-failed', 'no sandbox' ] );
		const { since } = updater.state();
		await updater.check();
		assert.deepEqual( [ updater.state().status, updater.state().since ], [ 'frozen', since ] );
		system.broken = {};
		await updater.check();
		assert.deepEqual( [ updater.state().status, updater.state().report ], [ 'ok', null ] );
	} );

	test( 'tells a failed update', async () => {
		const { system, updater } = fake();
		system.offered = '1.1';
		system.broken.upgrade = 'no space';
		await updater.check();
		assert.deepEqual( [ updater.state().reason, updater.state().report ], [ 'update-failed', 'no space' ] );
		assert.deepEqual( system.done, [ 'upgrade' ] );
	} );

	test( 'goes on when Debian is out of reach, and tells it', async () => {
		const { system, updater } = fake();
		system.broken.refresh = 'no route';
		await updater.check();
		assert.deepEqual( [ updater.state().status, updater.state().checkError, updater.state().current ], [ 'ok', 'no route', '1.0' ] );
	} );

	test( 'reads the versions of apt', () => {
		const policy = ( installed, candidate ) => `chromium:\n  Installed: ${ installed }\n  Candidate: ${ candidate }\n  Version table:\n`;
		assert.deepEqual( parsePolicy( policy( '1', '2' ) ), { current: '1', available: '2' } );
		assert.deepEqual( parsePolicy( policy( '2', '2' ) ), { current: '2', available: null } );
		assert.throws( () => parsePolicy( policy( '(none)', '2' ) ) );
		assert.throws( () => parsePolicy( '' ) );
	} );
} );

test( 'a frozen service turns the captures away, and waits for the one running', async () => {
	const calls = [];
	const capture = ( url ) => new Promise( ( resolve ) => {
		calls.push( () => resolve( { meta: { requested: url }, files: {} } ) );
	} );
	const socket = join( mkdtempSync( join( tmpdir(), 'socket-' ) ), 's' );
	let asked = 0;
	const service = await serve( { socket, siteDelay: 0, update: () => asked++ }, capture );
	const post = () => call( socket, 'POST', '/capture', { url: 'http://a.test/' } );
	const health = async () => JSON.parse( ( await call( socket, 'GET', '/health' ) ).body );

	const running = post();
	while ( ! calls.length ) {
		await sleep( 5 );
	}
	const waiting = post();
	while ( ( await health() ).waiting < 1 ) {
		await sleep( 5 );
	}
	let idle = false;
	const frozen = service.setState( { status: 'frozen', reason: 'chromium-update', available: '2' } ).then( () => ( idle = true ) );
	const turnedAway = await waiting;
	assert.equal( turnedAway.status, 503 );
	assert.equal( turnedAway.headers[ 'retry-after' ], '60' );
	assert.equal( JSON.parse( turnedAway.body ).reason, 'chromium-update' );
	assert.equal( ( await post() ).status, 503 );
	assert.equal( idle, false );
	calls[ 0 ]();
	await frozen;
	assert.equal( ( await running ).status, 200 );
	assert.equal( ( await health() ).available, '2' );

	assert.equal( ( await call( socket, 'POST', '/update' ) ).status, 202 );
	assert.equal( asked, 1 );

	await service.setState( { status: 'ok' } );
	const again = post();
	while ( calls.length < 2 ) {
		await sleep( 5 );
	}
	calls[ 1 ]();
	assert.equal( ( await again ).status, 200 );
	await service.close();
} );

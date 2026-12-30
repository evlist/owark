// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// The only process run as root. It runs the service as another user, keeps the
// Chromium of Debian up to date, and freezes the service while it is not sure
// of it: during an update, and until the tests pass.

import { spawn } from 'node:child_process';

const APP = new URL( '..', import.meta.url ).pathname;
const NODE_UID = 1000;
const REPORT_BYTES = 4000;
const APT_TIMEOUT = 15 * 60_000;
const TEST_TIMEOUT = 10 * 60_000;

/** Runs a command, and gives its output, both streams together. */
function run( command, args, { timeout, env = process.env, cwd } = {} ) {
	return new Promise( ( resolve, reject ) => {
		const child = spawn( command, args, { env, cwd, stdio: [ 'ignore', 'pipe', 'pipe' ], detached: true } );
		let output = '';
		const keep = ( chunk ) => {
			output = ( output + chunk ).slice( -100_000 );
		};
		child.stdout.on( 'data', keep );
		child.stderr.on( 'data', keep );
		// The whole group: apt and the tests have children of their own.
		const timer = setTimeout( () => process.kill( -child.pid, 'SIGKILL' ), timeout );
		child.on( 'error', reject );
		child.on( 'close', ( code, signal ) => {
			clearTimeout( timer );
			if ( code === 0 ) {
				return resolve( output );
			}
			reject( new Error( `${ command } ended with ${ signal ?? code }\n${ output }` ) );
		} );
	} );
}

/** The arguments of setpriv to run something as node. */
const asNode = ( group, args ) => [
	`--reuid=${ NODE_UID }`,
	`--regid=${ NODE_UID }`,
	group === null ? '--clear-groups' : `--groups=${ group }`,
	'--',
	...args,
];

export function parsePolicy( text ) {
	const field = ( name ) => text.match( new RegExp( `^\\s*${ name }:\\s*(\\S+)`, 'm' ) )?.[ 1 ] ?? null;
	const installed = field( 'Installed' );
	const candidate = field( 'Candidate' );
	if ( ! installed || installed === '(none)' || ! candidate ) {
		throw new Error( 'the version of chromium cannot be read' );
	}
	return { current: installed, available: candidate === installed ? null : candidate };
}

/** What the supervisor asks of Debian and of the image. */
export function debianSystem() {
	const env = { ...process.env, LC_ALL: 'C', DEBIAN_FRONTEND: 'noninteractive' };
	const apt = ( command, ...args ) => run( command, args, { env, timeout: APT_TIMEOUT } );
	return {
		async versions() {
			return parsePolicy( await apt( 'apt-cache', 'policy', 'chromium' ) );
		},
		async refresh() {
			// Without the option, a mirror out of reach is not an error.
			await apt( 'apt-get', 'update', '--error-on=any' );
		},
		async upgrade() {
			// An update cut short by a restart is finished first.
			await apt( 'dpkg', '--configure', '-a' );
			await apt( 'apt-get', 'install', '-y', '--no-install-recommends', 'chromium' );
		},
		async test() {
			await run(
				'setpriv',
				asNode( null, [ process.execPath, '--test', '--test-concurrency=1', 'test/*.test.mjs' ] ),
				{ cwd: APP, timeout: TEST_TIMEOUT, env: { PATH: process.env.PATH, HOME: '/tmp' } }
			);
		},
	};
}

/**
 * The state of the service, driven by checks.
 *
 * @param {object}   system  See debianSystem().
 * @param {Function} publish Gives the state to the service; resolves when it has taken it.
 */
export function createUpdater( system, publish ) {
	let state = { status: 'frozen', reason: 'starting', since: new Date().toISOString() };
	let tested = false;
	let running = null;

	async function set( changes ) {
		const next = { ...state, ...changes };
		if ( next.status !== state.status || next.reason !== state.reason ) {
			next.since = new Date().toISOString();
		}
		state = next;
		await publish( state );
	}

	const freeze = ( reason, report = null ) => set( { status: 'frozen', reason, report } );
	const tail = ( error ) => error.message.slice( -REPORT_BYTES );

	async function check() {
		let versions = { available: null };
		let checkError = null;
		try {
			await system.refresh();
			versions = await system.versions();
		} catch ( error ) {
			checkError = tail( error );
			// What is installed is known without the mirrors.
			versions = { current: ( await system.versions().catch( () => ( {} ) ) ).current, available: null };
		}
		await set( { ...versions, checkError, checkedAt: new Date().toISOString() } );
		if ( tested && ! versions.available && state.status === 'ok' ) {
			return;
		}
		if ( versions.available ) {
			await freeze( 'chromium-update' );
			try {
				await system.upgrade();
			} catch ( error ) {
				return freeze( 'update-failed', tail( error ) );
			}
			await set( { current: versions.available, available: null } );
		}
		try {
			await system.test();
		} catch ( error ) {
			return freeze( 'tests-failed', tail( error ) );
		}
		tested = true;
		await set( { status: 'ok', reason: null, report: null } );
	}

	return {
		state: () => state,
		/** One check at a time: asking during one gives that one. */
		check() {
			running ??= check().finally( () => {
				running = null;
			} );
			return running;
		},
	};
}

export async function supervise( { interval, socketGroup }, system = debianSystem() ) {
	const service = spawn(
		'setpriv',
		asNode( socketGroup, [ process.execPath, `${ APP }src/cli.mjs`, 'serve' ] ),
		{ env: { ...process.env, HOME: '/tmp', OWARK_SUPERVISED: '1' }, stdio: [ 'ignore', 'inherit', 'inherit', 'ipc' ] }
	);

	const replies = new Map();
	let last = 0;
	const publish = ( state ) => new Promise( ( resolve ) => {
		const id = ++last;
		replies.set( id, resolve );
		service.send( { id, state } );
		console.error( `${ state.status }${ state.reason ? `: ${ state.reason }` : '' }` );
	} );
	const updater = createUpdater( system, publish );
	const check = () => updater.check().catch( ( error ) => console.error( error ) );

	let timer = null;
	service.on( 'message', ( message ) => {
		if ( message === 'ready' ) {
			check();
			timer = setInterval( check, interval );
		} else if ( message === 'update' ) {
			check();
		} else {
			replies.get( message.done )?.();
			replies.delete( message.done );
		}
	} );
	for ( const signal of [ 'SIGTERM', 'SIGINT' ] ) {
		process.once( signal, () => service.kill( signal ) );
	}
	// Without its service the supervisor is of no use: Docker restarts both.
	service.on( 'exit', ( code, signal ) => {
		console.error( `the service ended with ${ signal ?? code }` );
		clearInterval( timer );
		process.exit( code ?? 1 );
	} );
	service.on( 'error', ( error ) => {
		console.error( error.message );
		process.exit( 1 );
	} );
}

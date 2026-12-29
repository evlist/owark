// SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
// SPDX-License-Identifier: GPL-3.0-or-later

// One job at a time, a limited number waiting, and the requests to a site spaced out.

export class QueueFull extends Error {}

/**
 * @param {object} options
 * @param {number} options.length    How many jobs may wait.
 * @param {number} options.siteDelay Milliseconds between two jobs on one site.
 */
export function createQueue( { length, siteDelay } ) {
	const waiting = [];
	const readyAt = new Map();
	let running = false;
	let timer = null;
	let idlers = [];

	function next() {
		clearTimeout( timer );
		if ( running || ! waiting.length ) {
			return;
		}
		const now = Date.now();
		for ( const [ site, at ] of readyAt ) {
			if ( at <= now ) {
				readyAt.delete( site );
			}
		}
		// The first whose site has rested: one site does not hold up the others.
		const index = waiting.findIndex( ( job ) => ! readyAt.has( job.site ) );
		if ( index < 0 ) {
			timer = setTimeout( next, Math.min( ...waiting.map( ( job ) => readyAt.get( job.site ) ) ) - now );
			return;
		}
		const [ job ] = waiting.splice( index, 1 );
		running = true;
		job.signal.removeEventListener( 'abort', job.abandon );
		job.work()
			.then( job.resolve, job.reject )
			.finally( () => {
				running = false;
				if ( job.site ) {
					readyAt.set( job.site, Date.now() + siteDelay );
				}
				idlers.splice( 0 ).forEach( ( resolve ) => resolve() );
				next();
			} );
	}

	return {
		state: () => ( { busy: running, waiting: waiting.length } ),

		/** Resolves when no job is running. */
		idle: () => ( running ? new Promise( ( resolve ) => idlers.push( resolve ) ) : Promise.resolve() ),

		/** Turns away all who wait. */
		flush( error ) {
			clearTimeout( timer );
			for ( const job of waiting.splice( 0 ) ) {
				job.signal.removeEventListener( 'abort', job.abandon );
				job.reject( error );
			}
		},

		/**
		 * @param {string|null} site   What is spaced out, null for nothing.
		 * @param {AbortSignal} signal Takes the job out of the queue.
		 * @param {Function}    work   The job.
		 */
		add( site, signal, work ) {
			if ( running && waiting.length >= length ) {
				return Promise.reject( new QueueFull( 'the queue is full' ) );
			}
			return new Promise( ( resolve, reject ) => {
				const job = { site, signal, work, resolve, reject };
				job.abandon = () => {
					waiting.splice( waiting.indexOf( job ), 1 );
					reject( signal.reason );
					next();
				};
				signal.addEventListener( 'abort', job.abandon, { once: true } );
				waiting.push( job );
				next();
			} );
		},
	};
}

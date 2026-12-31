/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The menu of a link.
 *
 * @package owark
 */

( function () {
	'use strict';

	let list   = null;
	let opener = null;

	const PLACE = 'owarkPlace';

	// The menus of one article: an index among them survives a reload.
	function menus( post ) {
		return Array.from( document.querySelectorAll( '.owark-menu[data-owark-post="' + post + '"]' ) );
	}

	function remember( button ) {
		const post = Number( button.dataset.owarkPost );
		try {
			window.sessionStorage.setItem( PLACE, JSON.stringify( { post: post, index: menus( post ).indexOf( button ), top: button.getBoundingClientRect().top, time: Date.now() } ) );
		} catch ( error ) {
			// Without storage, the top of the page.
		}
	}

	function comeBack() {
		let place = null;
		try {
			place = JSON.parse( window.sessionStorage.getItem( PLACE ) );
		} catch ( error ) {
			return;
		}
		if ( ! place || Date.now() - place.time > 10 * 60 * 1000 ) {
			return;
		}
		const found  = menus( Number( place.post ) );
		const button = found[ Math.min( place.index, found.length - 1 ) ];
		if ( button ) {
			window.sessionStorage.removeItem( PLACE );
			window.scrollBy( { top: button.getBoundingClientRect().top - place.top, behavior: 'instant' } );
			button.focus( { preventScroll: true } );
		}
	}

	function close( focus ) {
		if ( ! list ) {
			return;
		}
		list.remove();
		opener.setAttribute( 'aria-expanded', 'false' );
		if ( focus ) {
			opener.focus();
		}
		list = opener = null;
	}

	function open( button ) {
		list           = document.createElement( 'ul' );
		list.className = 'owark-list';
		list.setAttribute( 'role', 'menu' );
		JSON.parse( button.dataset.owarkMenu ).forEach(
			function ( entry ) {
				const item = document.createElement( 'li' );
				const link = document.createElement( 'a' );
				item.setAttribute( 'role', 'none' );
				link.setAttribute( 'role', 'menuitem' );
				link.textContent = entry[ 0 ];
				link.href        = entry[ 1 ];
				// What leads to the administration comes back here: keep the place.
				if ( entry[ 1 ].includes( '/wp-admin/' ) ) {
					link.addEventListener(
						'click',
						function () {
							remember( button );
						}
					);
				}
				item.appendChild( link );
				list.appendChild( item );
			}
		);
		document.body.appendChild( list );
		const place     = button.getBoundingClientRect();
		const most      = document.documentElement.clientWidth - list.offsetWidth - 8;
		list.style.left = Math.max( 8, Math.min( place.left, most ) ) + window.scrollX + 'px';
		list.style.top  = place.bottom + window.scrollY + 2 + 'px';
		opener          = button;
		button.setAttribute( 'aria-expanded', 'true' );
		list.querySelector( 'a' ).focus();
	}

	document.querySelectorAll( '.owark-menu' ).forEach(
		function ( button ) {
			button.hidden = false;
		}
	);
	// Once the images are there, else the place moves.
	if ( 'complete' === document.readyState ) {
		comeBack();
	} else {
		window.addEventListener( 'load', comeBack );
	}

	document.addEventListener(
		'click',
		function ( event ) {
			const button = event.target.closest( '.owark-menu' );
			if ( button ) {
				event.preventDefault();
				const again = button === opener;
				close( false );
				if ( ! again ) {
					open( button );
				}
			} else if ( list && ! list.contains( event.target ) ) {
				close( false );
			}
		}
	);

	document.addEventListener(
		'keydown',
		function ( event ) {
			// Not a button element: the keys of one are given to it.
			if ( ( 'Enter' === event.key || ' ' === event.key ) && event.target.classList.contains( 'owark-menu' ) ) {
				event.preventDefault();
				event.target.click();
				return;
			}
			if ( ! list ) {
				return;
			}
			if ( 'Escape' === event.key ) {
				close( true );
			} else if ( 'Tab' === event.key ) {
				close( false );
			} else if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
				const items = Array.from( list.querySelectorAll( 'a' ) );
				const step  = 'ArrowDown' === event.key ? 1 : -1;
				event.preventDefault();
				items[ ( items.indexOf( document.activeElement ) + step + items.length ) % items.length ].focus();
			}
		}
	);

	// On paper, the addresses the article was written with.
	const replaced = document.querySelectorAll( 'a[data-owark-original]' );
	window.addEventListener(
		'beforeprint',
		function () {
			replaced.forEach(
				function ( link ) {
					link.dataset.owarkCopy = link.getAttribute( 'href' );
					link.setAttribute( 'href', link.dataset.owarkOriginal );
				}
			);
		}
	);
	window.addEventListener(
		'afterprint',
		function () {
			replaced.forEach(
				function ( link ) {
					link.setAttribute( 'href', link.dataset.owarkCopy );
				}
			);
		}
	);
} )();

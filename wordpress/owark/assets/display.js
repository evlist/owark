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

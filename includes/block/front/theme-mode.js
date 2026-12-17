/**
 * The dark mode switch (Global styles, Colours): any element with the class snn-dark-toggle turns dark mode on and off. The
 * choice is kept in this browser (localStorage, snn-theme) and read again in the head before the page draws
 * (SNN_Theme_Mode::head()).
 */
( function () {
	'use strict';
	const root = document.documentElement;
	const auto = root.dataset.snnThemeMode === 'auto' && window.matchMedia( '(prefers-color-scheme: dark)' );
	const isDark = () => ( root.dataset.snnTheme ? root.dataset.snnTheme === 'dark' : !! ( auto && auto.matches ) );
	const buttons = () => document.querySelectorAll( '.snn-dark-toggle' );
	const show = () => buttons().forEach( ( b ) => b.setAttribute( 'aria-pressed', isDark() ? 'true' : 'false' ) );
	const toggle = () => {
		const next = isDark() ? 'light' : 'dark';
		root.dataset.snnTheme = next;
		try {
			window.localStorage.setItem( 'snn-theme', next );
		} catch ( e ) {
			// Private mode: the choice lasts for this page.
		}
		show();
	};
	const start = () => {
		buttons().forEach( ( b ) => {
			if ( ! /^(button|a)$/i.test( b.tagName ) || ( b.tagName === 'A' && ! b.hasAttribute( 'href' ) ) ) {
				b.setAttribute( 'role', 'button' );
				b.tabIndex = 0;
			}
		} );
		show();
	};
	document.addEventListener( 'click', ( e ) => {
		if ( e.target.closest && e.target.closest( '.snn-dark-toggle' ) ) {
			e.preventDefault();
			toggle();
		}
	} );
	document.addEventListener( 'keydown', ( e ) => {
		const b = e.target.closest && e.target.closest( '.snn-dark-toggle[role=button]' );
		if ( b && b.tagName !== 'BUTTON' && ( e.key === 'Enter' || e.key === ' ' ) ) {
			e.preventDefault();
			toggle();
		}
	} );
	if ( auto ) {
		auto.addEventListener( 'change', show );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();

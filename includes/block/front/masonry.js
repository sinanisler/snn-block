/**
 * Masonry: a grid with the Masonry switch on (--snn-masonry: 1, engine/style-props.php). Each item goes into the shortest
 * column, in the order of the content, so reading and Tab order stay. The columns are the grid's own, so templates, views and
 * gaps work as in any grid. Without this script it is a normal grid. The editor runs the same file on its canvas.
 */
( function ( root ) {
	'use strict';
	const BLOCKS = '.wp-block-snn-section, .wp-block-snn-container, .wp-block-snn-div';
	// The places are variables on the items, used by these rules, so a block's own inline styles are never touched.
	const CSS = '[data-snn-masonry]{grid-auto-rows:1px!important;grid-template-rows:none!important;row-gap:0!important;align-items:start!important;align-content:start!important}'
		+ '[data-snn-masonry]>[data-snn-place]{grid-row:var(--snn-row,auto)!important;grid-column:var(--snn-col)!important;align-self:start!important}';

	function watch( doc ) {
		const win = doc.defaultView;
		if ( ! win || doc.snnMasonry ) {
			return;
		}
		doc.snnMasonry = true;
		try {
			// Not inherited: a grid inside a masonry grid is a normal one.
			win.CSS.registerProperty( { name: '--snn-masonry', syntax: '*', inherits: false } );
		} catch ( e ) {
			// Registered already, or not supported.
		}
		const sheet = doc.createElement( 'style' );
		sheet.textContent = CSS;
		doc.head.appendChild( sheet );
		const on = new Set();
		let queued = 0;
		const items = ( grid ) => Array.from( grid.children ).filter( ( c ) => {
			const s = win.getComputedStyle( c );
			return s.display !== 'none' && s.position !== 'absolute' && s.position !== 'fixed';
		} );

		function lay( grid ) {
			// The grid as its own CSS has it, read without our values.
			const own = grid.snnItems || [];
			own.forEach( ( c ) => {
				c.removeAttribute( 'data-snn-place' );
				c.style.removeProperty( '--snn-row' );
				c.style.removeProperty( '--snn-col' );
			} );
			grid.removeAttribute( 'data-snn-masonry' );
			const s = win.getComputedStyle( grid );
			if ( s.getPropertyValue( '--snn-masonry' ).trim() !== '1' || ! /grid$/.test( s.display ) ) {
				grid.snnItems = null;
				grid.snnOn = false;
				on.delete( grid );
				return;
			}
			const cols = s.gridTemplateColumns.split( ' ' ).filter( ( x ) => /px$/.test( x ) ).length || 1;
			const gap = parseFloat( s.rowGap ) || 0;
			const list = items( grid );
			const spans = list.map( ( c ) => {
				const m = /span (\d+)/.exec( win.getComputedStyle( c ).gridColumn );
				return Math.min( cols, m ? Number( m[ 1 ] ) : win.getComputedStyle( c ).gridColumnEnd === '-1' ? cols : 1 );
			} );
			grid.setAttribute( 'data-snn-masonry', '' );
			const ends = new Array( cols ).fill( 0 );
			// The widths first (a height follows its column's width), then every height at once, then the places.
			list.forEach( ( c, i ) => {
				c.setAttribute( 'data-snn-place', '' );
				c.style.setProperty( '--snn-col', 'span ' + spans[ i ] );
			} );
			const heights = list.map( ( c ) => {
				const cs = win.getComputedStyle( c );
				return c.getBoundingClientRect().height + ( parseFloat( cs.marginTop ) || 0 ) + ( parseFloat( cs.marginBottom ) || 0 );
			} );
			list.forEach( ( c, i ) => {
				let at = 0;
				let top = Infinity;
				for ( let x = 0; x + spans[ i ] <= cols; x++ ) {
					const t = Math.max( ...ends.slice( x, x + spans[ i ] ) );
					if ( t < top ) {
						top = t;
						at = x;
					}
				}
				const start = top ? top + Math.round( gap ) : 0;
				const size = Math.max( 1, Math.ceil( heights[ i ] ) );
				c.style.setProperty( '--snn-col', at + 1 + ' / span ' + spans[ i ] );
				c.style.setProperty( '--snn-row', start + 1 + ' / span ' + size );
				ends.fill( start + size, at, at + spans[ i ] );
			} );
			grid.snnItems = list;
			grid.snnOn = true;
			on.add( grid );
			list.forEach( ( c ) => sizes.observe( c ) );
			sizes.observe( grid );
		}

		const run = () => {
			queued = 0;
			changes.disconnect();
			on.forEach( ( g ) => g.isConnected || on.delete( g ) );
			const found = new Set( on );
			doc.querySelectorAll( BLOCKS ).forEach( ( el ) => {
				if ( el.snnOn || win.getComputedStyle( el ).getPropertyValue( '--snn-masonry' ).trim() === '1' ) {
					found.add( el );
				}
			} );
			// The innermost first: an outer grid needs their height.
			Array.from( found ).reverse().forEach( lay );
			listen();
		};
		const queue = () => {
			queued = queued || win.requestAnimationFrame( run );
		};
		const sizes = new win.ResizeObserver( queue );
		const changes = new win.MutationObserver( queue );
		// Content added later (a filter, the editor). Style changes only in the editor: a visitor's page animates styles.
		const listen = () => doc.body && changes.observe( doc.body, { childList: true, subtree: true, characterData: !! doc.snnEditor, attributes: !! doc.snnEditor, attributeFilter: doc.snnEditor ? [ 'style', 'class' ] : undefined } );
		win.addEventListener( 'resize', queue );
		run();
	}

	root.snnMasonry = { watch };
	if ( root.snn && root.snn.data && root.snn.data.definitions ) {
		return; // The editor: register.js gives it the canvas.
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => watch( document ) );
	} else {
		watch( document );
	}
} )( window );

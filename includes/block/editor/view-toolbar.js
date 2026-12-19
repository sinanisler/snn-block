/**
 * SNN block editor: the view switch (Desktop, Tablet, Mobile) in the editor's top bar, just left of the core
 * preview button. It sets the editor's own device (core/editor setDeviceType), so the canvas width, the core preview
 * button and the values the panel edits always move together. The core button is hidden from 600 px up (controls.css):
 * the switch does all it did, and stays the anchor.
 *
 * The switch used to sit in the block panel's head (one row on every block); the panel now only names the view when
 * it is not Desktop (ViewNote in panel/view.js).
 *
 * The top bar is drawn by the editor, so the switch lives in a host element of its own, put back before the preview
 * button whenever the editor redraws the bar. Loaded after panel/view.js (it uses snn.panel.ViewSwitch).
 */
( function ( wp ) {
	if ( ! wp || ! wp.element || ! wp.data || ! window.snn || ! snn.panel || ! snn.panel.ViewSwitch ) {
		return;
	}
	const { createElement: h, createRoot, render } = wp.element;
	const { useSelect } = wp.data;
	const { ViewSwitch } = snn.panel;

	/** The core preview button (post editor and site editor). */
	const ANCHOR = '.editor-header__settings .editor-preview-dropdown, .editor-header__settings .block-editor-post-preview__dropdown';

	/** The switch, with the dots of the selected block (a view that holds its values). */
	function HeaderViews() {
		const a = useSelect( ( select ) => {
			const b = select( 'core/block-editor' ).getSelectedBlock();
			return b && b.name && b.name.indexOf( 'snn/' ) === 0 ? b.attributes : null;
		}, [] );
		return h( ViewSwitch, { a, compact: true } );
	}

	const host = document.createElement( 'div' );
	host.className = 'snn-header-views';
	let mounted = false;

	// The tips close on a click (tooltips.js). Here the mouse stays on the button while the canvas changes width, so
	// the tip of the view (its width, "up to 478 px") comes back once the canvas has settled.
	host.addEventListener( 'click', ( e ) => {
		const b = e.target.closest( 'button' );
		setTimeout( () => {
			if ( b && b.isConnected && b.matches( ':hover' ) ) {
				b.dispatchEvent( new MouseEvent( 'mouseover', { bubbles: true } ) );
			}
		}, 450 );
	} );

	function place() {
		const anchor = document.querySelector( ANCHOR );
		if ( ! anchor || ! anchor.parentNode ) {
			return;
		}
		if ( host.nextSibling !== anchor || host.parentNode !== anchor.parentNode ) {
			anchor.parentNode.insertBefore( host, anchor );
		}
		if ( ! mounted ) {
			mounted = true;
			if ( createRoot ) {
				createRoot( host ).render( h( HeaderViews ) );
			} else {
				render( h( HeaderViews ), host );
			}
		}
	}

	function start() {
		place();
		// The editor redraws the top bar (opening the site editor's canvas, distraction free mode): put the switch back.
		let queued = false;
		new MutationObserver( () => {
			if ( queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( () => {
				queued = false;
				place();
			} );
		} ).observe( document.body, { childList: true, subtree: true } );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )( window.wp );

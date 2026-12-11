/**
 * Block navigation (backlog #3), the Bricks Structure panel is the model:
 *   - Alt+↑ selects the parent of the selected block, from the page or from inside the canvas.
 *   - The List View follows the selection: it opens when a block is selected (wide screens) and scrolls the selected
 *     row into view. Closing the List View by hand stops the opening until the editor is loaded again.
 * The ↑ button and the parent chain in the panel head are ParentNav in panel/panel.js. Exposes nothing.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.data || ! wp.domReady ) {
		return;
	}

	const be = () => wp.data.select( 'core/block-editor' );
	const editor = () => wp.data.select( 'core/editor' );

	/** Selects the parent of the selected block. Returns true when there was one. */
	function selectParent() {
		const id = be().getSelectedBlockClientId();
		const parent = id ? be().getBlockRootClientId( id ) : '';
		if ( ! parent ) {
			return false;
		}
		wp.data.dispatch( 'core/block-editor' ).selectBlock( parent );
		return true;
	}

	function onKey( e ) {
		// With a block selected the keys are ours even at the top, so they do nothing else there (the browser's own Alt+↑
		// moved the focus and lost the selection).
		if ( e.altKey && ! e.ctrlKey && ! e.metaKey && ! e.shiftKey && e.key === 'ArrowUp' && be().getSelectedBlockClientId() ) {
			selectParent();
			e.preventDefault();
			e.stopPropagation();
		}
	}

	// The canvas is an iframe: its key events do not reach the page, so the listener goes on each canvas document too.
	const seen = new WeakSet();
	function listen( doc ) {
		if ( doc && ! seen.has( doc ) ) {
			seen.add( doc );
			doc.addEventListener( 'keydown', onKey, true );
		}
	}

	/** The selected row of the List View, scrolled into view when it is outside the panel. */
	function scrollRow() {
		const row = document.querySelector( '.block-editor-list-view-leaf.is-selected' );
		if ( row && row.scrollIntoView ) {
			row.scrollIntoView( { block: 'nearest' } );
		}
	}

	wp.domReady( () => {
		listen( document );
		const watchCanvas = () => {
			const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
			if ( frame && frame.contentDocument && frame.contentDocument.readyState !== 'loading' ) {
				listen( frame.contentDocument );
			}
		};
		watchCanvas();
		new window.MutationObserver( watchCanvas ).observe( document.body, { childList: true, subtree: true } );

		let last = be().getSelectedBlockClientId();
		let wasOpen = !! ( editor() && editor().isListViewOpened && editor().isListViewOpened() );
		let closedByHand = false;
		wp.data.subscribe( () => {
			const open = !! ( editor() && editor().isListViewOpened && editor().isListViewOpened() );
			const inserter = !! ( editor() && editor().isInserterOpened && editor().isInserterOpened() );
			// The inserter shares the List View's column: opening it closes the List View, which is not a choice to keep it closed.
			if ( wasOpen && ! open && ! inserter ) {
				closedByHand = true;
			}
			wasOpen = open;
			const id = be().getSelectedBlockClientId();
			if ( id === last ) {
				return;
			}
			last = id;
			if ( ! id ) {
				return;
			}
			if ( ! open && ! inserter && ! closedByHand && window.innerWidth >= 782 && wp.data.dispatch( 'core/editor' ).setIsListViewOpened ) {
				wp.data.dispatch( 'core/editor' ).setIsListViewOpened( true );
				wasOpen = true;
			}
			// Core expands the selected row's parents; the scroll waits for that draw.
			window.setTimeout( scrollRow, 120 );
		} );
	} );
} )( window.wp );

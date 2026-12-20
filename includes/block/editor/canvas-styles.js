/**
 * SNN block editor: the block styles in the canvas. The canvas is the editor's iframe, so a block's style.css is not
 * in the editor page. A block loads its own style.css into the canvas the first time it is drawn there (register.js calls
 * use()), and never twice. A block that is not on the page never loads its style.
 *
 * Loaded after snn.js, before the panel and the blocks.
 */
( function () {
	/** The canvas document: the editor's iframe, or the page itself when the editor draws without one. */
	function canvasDocument() {
		const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		return frame && frame.contentDocument ? frame.contentDocument : document;
	}

	/** O(1) lookup of block definitions by name (scales cleanly at 100+ blocks). */
	let byName = null;
	function styleUrlOf( name ) {
		if ( ! byName ) {
			byName = new Map();
			( snn.data.definitions || [] ).forEach( ( d ) => {
				if ( d && d.name ) {
					byName.set( d.name, d.styleUrl || '' );
				}
			} );
		}
		return byName.get( name ) || '';
	}

	/** Per-document map of name -> injected <link> element (O(1) fast path + self-healing if head is rebuilt). */
	const loadedDocs = new WeakMap();

	/** Loads the style.css of one block type (its name, such as snn/section) into the canvas, once. */
	function use( name ) {
		const url = styleUrlOf( name );
		if ( ! url ) {
			return;
		}
		const doc = canvasDocument();
		if ( ! doc.head ) {
			return;
		}
		let seen = loadedDocs.get( doc );
		if ( ! seen ) {
			seen = new Map();
			loadedDocs.set( doc, seen );
		}
		const prev = seen.get( name );
		if ( prev && doc.head.contains( prev ) ) {
			return;
		}
		const existing = doc.querySelector( 'link[data-snn-style="' + name + '"]' );
		if ( existing ) {
			seen.set( name, existing );
			return;
		}
		const link = doc.createElement( 'link' );
		link.rel = 'stylesheet';
		link.href = url;
		link.setAttribute( 'data-snn-style', name );
		doc.head.appendChild( link );
		seen.set( name, link );
	}

	snn.canvasStyles = { use };
} )();

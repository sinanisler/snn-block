/**
 * SNN block editor: global classes (features/global-classes.php). Named style sets any block can carry, as in Bricks.
 *
 * The store is the site setting snn_global_classes, edited as the core 'root/site' entity: an edit is an undo step of the
 * editor, and the page's Save saves the classes with it (WordPress lists "Site" in its save panel). Nothing is written
 * until then, as Bricks saves its classes with the page.
 *
 * A block keeps the ids of its classes (globalClasses). The panel edits a class like a block: while a class is active in
 * the header, the Style values are read from and written to the class (layer() and writer()). The canvas draws the classes
 * as one style element (CanvasClasses); the front end prints the same rules (SNN_Global_Classes::css()).
 *
 * snn.globalClasses: useStore, current, layer, writer, create, rename, duplicate, remove (to the trash), restore,
 * deleteForever, emptyTrash, copyStyles, pasteStyles, resetStyles, moveToClass, ownStyles, setLocked, setCategory,
 * addCategory, removeCategory, validName, canvasCss.
 */
( function ( wp ) {
	const KEY = 'snn_global_classes';
	const { __, sprintf } = wp.i18n;
	const { useSelect } = wp.data;
	const { createElement: h, useEffect } = wp.element;
	const RESERVED = [ 'snn-', 'wp-', 'has-', 'is-layout-', 'wp_' ];

	/** The store in its shape: classes and categories, both lists. */
	function norm( v ) {
		const s = v && typeof v === 'object' ? v : {};
		return {
			classes: Array.isArray( s.classes ) ? s.classes : [],
			categories: Array.isArray( s.categories ) ? s.categories : [],
			trash: Array.isArray( s.trash ) ? s.trash : [],
			log: Array.isArray( s.log ) ? s.log : [],
		};
	}

	/** The store as the editor holds it now (with the edits not yet saved). */
	function read( select ) {
		const core = select( 'core' );
		// Asking for the record starts the fetch the first time (the resolver).
		const rec = core.getEntityRecord( 'root', 'site' );
		const edited = core.getEditedEntityRecord( 'root', 'site' );
		return { ready: !! rec, store: norm( edited && edited[ KEY ] ) };
	}

	function current() {
		return read( wp.data.select ).store;
	}

	/** React: the store, ready (false until the site settings are loaded), and the classes by id. */
	function useStore() {
		const { ready, store } = useSelect( read, [] );
		const byId = wp.element.useMemo( () => {
			const map = {};
			store.classes.forEach( ( c ) => {
				map[ c.id ] = c;
			} );
			return map;
		}, [ store ] );
		return { ready, store, byId };
	}

	/** Writes the whole store: one edit of the site entity (one undo step). */
	function write( next ) {
		wp.data.dispatch( 'core' ).editEntityRecord( 'root', 'site', undefined, { [ KEY ]: norm( next ) } );
	}

	/** The ids in use: the classes and the classes in the trash (a restore brings its id back). */
	function takenIds( s ) {
		const taken = {};
		s.classes.forEach( ( c ) => {
			taken[ c.id ] = true;
		} );
		s.trash.forEach( ( t ) => {
			taken[ t.class && t.class.id ] = true;
		} );
		return taken;
	}

	function newId( taken ) {
		const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
		let id = '';
		do {
			id = chars[ Math.floor( Math.random() * 26 ) ];
			for ( let i = 0; i < 5; i++ ) {
				id += chars[ Math.floor( Math.random() * chars.length ) ];
			}
		} while ( taken[ id ] );
		return id;
	}

	/**
	 * A name the store accepts (SNN_Global_Classes::clean_name()): a CSS identifier, no reserved prefix, not taken by another
	 * class. Returns [ name, error ]: the cleaned name, or '' and why not.
	 */
	function validName( raw, exceptId ) {
		const name = String( raw || '' ).trim().replace( /^\./, '' );
		if ( ! snn.styleProps.CLASS_NAME_OK.test( name ) ) {
			return [ '', __( 'Use letters, numbers, - and _, not starting with a number.', 'snn' ) ];
		}
		if ( RESERVED.some( ( p ) => name.toLowerCase().indexOf( p ) === 0 ) ) {
			return [ '', sprintf( /* translators: %s: a list of prefixes */ __( 'Names starting with %s are reserved.', 'snn' ), RESERVED.join( ' ' ) ) ];
		}
		if ( current().classes.some( ( c ) => c.name.toLowerCase() === name.toLowerCase() && c.id !== exceptId ) ) {
			return [ '', __( 'A class with this name exists.', 'snn' ) ];
		}
		return [ name, '' ];
	}

	/** Changes one class: fn gets the class and returns the new one. */
	function update( id, fn ) {
		const s = current();
		write( { ...s, classes: s.classes.map( ( c ) => ( c.id === id ? fn( c ) : c ) ) } );
	}

	/** A new class (empty, or with a style); returns its id, or '' when the name is not valid. */
	function create( raw, style, category ) {
		const [ name ] = validName( raw );
		if ( ! name ) {
			return '';
		}
		const s = current();
		const id = newId( takenIds( s ) );
		write( { ...s, classes: s.classes.concat( [ { id, name, category: category || '', locked: false, style: style || {} } ] ) } );
		return id;
	}

	function rename( id, raw ) {
		const [ name, error ] = validName( raw, id );
		if ( name ) {
			update( id, ( c ) => ( { ...c, name } ) );
		}
		return error;
	}

	/** A copy with a free name (card-copy, card-copy-2 ...), placed after the class. Returns the new id. */
	function duplicate( id ) {
		const s = current();
		const src = s.classes.find( ( c ) => c.id === id );
		if ( ! src ) {
			return '';
		}
		let name = src.name + '-copy';
		for ( let i = 2; validName( name )[ 1 ]; i++ ) {
			name = src.name + '-copy-' + i;
		}
		const copy = { ...JSON.parse( JSON.stringify( src ) ), id: newId( takenIds( s ) ), name, locked: false };
		const i = s.classes.indexOf( src );
		write( { ...s, classes: s.classes.slice( 0, i + 1 ).concat( [ copy ], s.classes.slice( i + 1 ) ) } );
		return copy.id;
	}

	/** Strips ids from the blocks of the open page (one edit per block that has them). */
	function stripFromPage( list ) {
		const be = wp.data.select( 'core/block-editor' );
		( be.getClientIdsWithDescendants ? be.getClientIdsWithDescendants() : [] ).forEach( ( cid ) => {
			const own = ( be.getBlockAttributes( cid ) || {} ).globalClasses;
			if ( Array.isArray( own ) && own.some( ( x ) => list.indexOf( x ) !== -1 ) ) {
				wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( cid, { globalClasses: own.filter( ( x ) => list.indexOf( x ) === -1 ) } );
			}
		} );
	}

	/**
	 * Deletes classes: they move to the trash with their id. Blocks keep the id (on every page, this one too); it prints
	 * nothing while the class is in the trash (SNN_Global_Classes::use_classes() skips an unknown id), and a restore brings
	 * the class back everywhere. Locked classes are skipped.
	 */
	function remove( ids ) {
		const list = [].concat( ids );
		const s = current();
		const gone = s.classes.filter( ( c ) => list.indexOf( c.id ) !== -1 && ! c.locked );
		if ( ! gone.length ) {
			return;
		}
		const me = wp.data.select( 'core' ).getCurrentUser ? wp.data.select( 'core' ).getCurrentUser() : null;
		const now = Math.floor( Date.now() / 1000 );
		write( {
			...s,
			classes: s.classes.filter( ( c ) => gone.indexOf( c ) === -1 ),
			trash: s.trash.concat( gone.map( ( c ) => ( { class: { ...c, locked: false }, deleted: now, user: ( me && me.id ) || 0 } ) ) ),
		} );
	}

	/** A free name for a restored class: its own, or name-2, name-3 ... when a live class took it meanwhile. */
	function freeName( name ) {
		let out = name;
		for ( let i = 2; validName( out )[ 1 ]; i++ ) {
			out = name + '-' + i;
		}
		return out;
	}

	/** Brings classes back from the trash, with their id (every block that kept it shows it again) and a free name. */
	function restore( ids ) {
		const list = [].concat( ids );
		const s = current();
		const back = [];
		const trash = s.trash.filter( ( t ) => {
			if ( t.class && list.indexOf( t.class.id ) !== -1 ) {
				back.push( t.class );
				return false;
			}
			return true;
		} );
		if ( ! back.length ) {
			return;
		}
		const classes = s.classes.slice();
		back.forEach( ( c ) => {
			// validName() reads the store as it is, so the names given in this loop are checked against classes by hand.
			let name = freeName( c.name );
			for ( let i = 2; classes.some( ( x ) => x.name.toLowerCase() === name.toLowerCase() ); i++ ) {
				name = c.name + '-' + i;
			}
			classes.push( { ...c, name } );
		} );
		write( { ...s, classes, trash } );
	}

	/** Deletes classes from the trash for good; the blocks of the open page lose their ids (other pages keep a dead id). */
	function deleteForever( ids ) {
		const list = [].concat( ids );
		const s = current();
		write( { ...s, trash: s.trash.filter( ( t ) => ! t.class || list.indexOf( t.class.id ) === -1 ) } );
		stripFromPage( list );
	}

	function emptyTrash() {
		deleteForever( current().trash.map( ( t ) => t.class && t.class.id ) );
	}

	function setLocked( ids, locked ) {
		const list = [].concat( ids );
		const s = current();
		write( { ...s, classes: s.classes.map( ( c ) => ( list.indexOf( c.id ) !== -1 ? { ...c, locked: !! locked } : c ) ) } );
	}

	function setCategory( ids, category ) {
		const list = [].concat( ids );
		const s = current();
		write( { ...s, classes: s.classes.map( ( c ) => ( list.indexOf( c.id ) !== -1 ? { ...c, category: category || '' } : c ) ) } );
	}

	/** A new category; returns its id ('' for an empty or taken name). */
	function addCategory( raw ) {
		const name = String( raw || '' ).trim().slice( 0, 60 );
		const s = current();
		if ( ! name || s.categories.some( ( c ) => c.name.toLowerCase() === name.toLowerCase() ) ) {
			return '';
		}
		const taken = {};
		s.categories.forEach( ( c ) => {
			taken[ c.id ] = true;
		} );
		const id = newId( taken );
		write( { ...s, categories: s.categories.concat( [ { id, name } ] ) } );
		return id;
	}

	/** Deletes a category; its classes become uncategorized. */
	function removeCategory( id ) {
		const s = current();
		write( {
			...s,
			classes: s.classes.map( ( c ) => ( c.category === id ? { ...c, category: '' } : c ) ),
			categories: s.categories.filter( ( c ) => c.id !== id ),
		} );
	}

	/** The values of every view a layer (a class or a state) holds, by view id: the responsive shape of a block. */
	function viewsOf( layerValues ) {
		const out = {};
		snn.views.ids().forEach( ( id ) => ( out[ id ] = { ...( ( layerValues || {} )[ id ] || {} ) } ) );
		return out;
	}

	/**
	 * A class as the panel reads it: the attributes a block would have (the base values, responsive for the views, the
	 * custom CSS and the states), so every Style control works on it unchanged.
	 */
	function layer( c ) {
		const s = ( c && c.style ) || {};
		return {
			...( s.base || {} ),
			responsive: viewsOf( s ),
			customCss: s.css || '',
			states: s.states || {},
			globalClasses: [],
		};
	}

	/** Writes a panel patch to a class's style (the inverse of layer()). One call is one undo step of the editor. */
	function writer( c ) {
		return ( patch ) => {
			update( c.id, ( cur ) => {
				const s = cur.style || {};
				const next = { base: { ...( s.base || {} ) }, ...viewsOf( s ), css: s.css || '', states: { ...( s.states || {} ) } };
				Object.keys( patch ).forEach( ( k ) => {
					if ( k === 'customCss' ) {
						next.css = patch[ k ] || '';
					} else if ( k === 'responsive' ) {
						const views = patch.responsive || {};
						snn.views.ids().forEach( ( id ) => ( next[ id ] = { ...( views[ id ] || {} ) } ) );
					} else if ( k === 'states' ) {
						next.states = { ...( patch.states || {} ) };
					} else if ( k === 'globalClasses' ) {
						// Not part of a class.
					} else if ( patch[ k ] === '' || patch[ k ] === undefined || patch[ k ] === null ) {
						delete next.base[ k ];
					} else {
						next.base[ k ] = patch[ k ];
					}
				} );
				return { ...cur, style: next };
			} );
		};
	}

	/* ------------------------------------------------------------------
	 * Styles between blocks and classes: copy, paste, reset, move (the clipboard is block-clipboard.js's)
	 * ---------------------------------------------------------------- */

	// Class and selector states are the block's own: a class keeps neither.
	const isClassState = ( k ) => k.indexOf( 'class:' ) === 0 || k.indexOf( 'sel:' ) === 0;
	const same = ( x, y ) => JSON.stringify( x === undefined ? null : x ) === JSON.stringify( y === undefined ? null : y );
	const isEmpty = ( v ) => v === undefined || v === null || v === '' || ( typeof v === 'object' && ! Object.keys( v ).length );

	/**
	 * The style values a block set itself, in attribute shape: the style keys whose value differs from the block type's
	 * default (a Section's flex is a default, not the author's). Class states ('class:is-open') are left out: a class has none.
	 */
	function ownStyles( clientId ) {
		const be = wp.data.select( 'core/block-editor' );
		const attrs = be.getBlockAttributes( clientId ) || {};
		const type = wp.blocks.getBlockType( be.getBlockName( clientId ) );
		const defs = ( type && type.attributes ) || {};
		const isStyle = snn.styleClipboard ? snn.styleClipboard.isStyleKey : () => false;
		const out = {};
		Object.keys( attrs ).forEach( ( k ) => {
			if ( ! isStyle( k ) || same( attrs[ k ], defs[ k ] && defs[ k ].default ) ) {
				return;
			}
			let v = JSON.parse( JSON.stringify( attrs[ k ] ) );
			if ( k === 'states' && v && typeof v === 'object' ) {
				Object.keys( v ).forEach( ( s ) => isClassState( s ) && delete v[ s ] );
			}
			if ( ! isEmpty( v ) ) {
				out[ k ] = v;
			}
		} );
		return out;
	}

	/** A class style with attribute-shaped values merged in: each value set wins, the rest of the class stays. */
	function mergeStyle( style, attrs ) {
		const s = JSON.parse( JSON.stringify( style || {} ) );
		const next = { base: s.base || {}, ...viewsOf( s ), css: s.css || '', states: s.states || {} };
		Object.keys( attrs ).forEach( ( k ) => {
			const v = attrs[ k ];
			if ( k === 'responsive' ) {
				snn.views.ids().forEach( ( view ) => Object.assign( next[ view ], ( v && v[ view ] ) || {} ) );
			} else if ( k === 'states' ) {
				Object.keys( v || {} ).forEach( ( st ) => ! isClassState( st ) && ( next.states[ st ] = v[ st ] ) );
			} else if ( k === 'customCss' ) {
				next.css = [ next.css, v ].filter( Boolean ).join( '\n' );
			} else if ( k !== 'globalClasses' && ! isEmpty( v ) ) {
				next.base[ k ] = v;
			}
		} );
		Object.keys( next ).forEach( ( k ) => isEmpty( next[ k ] ) && delete next[ k ] );
		return next;
	}

	/** Copies a class's styles to the styles clipboard (a block's Paste styles takes them too). */
	function copyStyles( id ) {
		const c = current().classes.find( ( x ) => x.id === id );
		if ( c && snn.styleClipboard ) {
			const l = layer( c );
			delete l.globalClasses;
			snn.styleClipboard.set( l );
		}
	}

	/** True when the styles clipboard holds something. */
	function canPaste() {
		return !! ( snn.styleClipboard && snn.styleClipboard.get() );
	}

	/** Pastes the styles clipboard into classes (merged: pasted values win). Locked classes are skipped. */
	function pasteStyles( ids ) {
		const clip = snn.styleClipboard && snn.styleClipboard.get();
		if ( ! clip ) {
			return;
		}
		const list = [].concat( ids );
		const s = current();
		write( { ...s, classes: s.classes.map( ( c ) => ( list.indexOf( c.id ) !== -1 && ! c.locked ? { ...c, style: mergeStyle( c.style, clip ) } : c ) ) } );
	}

	/** Clears the styles of classes. Locked classes are skipped. */
	function resetStyles( ids ) {
		const list = [].concat( ids );
		const s = current();
		write( { ...s, classes: s.classes.map( ( c ) => ( list.indexOf( c.id ) !== -1 && ! c.locked ? { ...c, style: {} } : c ) ) } );
	}

	/**
	 * Moves the styles a block set itself into a class: merged into the class (the block's values win), then the block's
	 * style keys go back to their defaults (its class states stay), and the class is put on the block. Returns the number
	 * of values moved (0: nothing to move, or the class is locked).
	 */
	function moveToClass( clientId, id ) {
		const c = current().classes.find( ( x ) => x.id === id );
		const own = ownStyles( clientId );
		if ( ! c || c.locked || ! Object.keys( own ).length ) {
			return 0;
		}
		update( id, ( cur ) => ( { ...cur, style: mergeStyle( cur.style, own ) } ) );
		const be = wp.data.select( 'core/block-editor' );
		const attrs = be.getBlockAttributes( clientId ) || {};
		const defs = ( wp.blocks.getBlockType( be.getBlockName( clientId ) ) || {} ).attributes || {};
		const patch = {};
		Object.keys( own ).forEach( ( k ) => {
			const d = defs[ k ] && defs[ k ].default;
			patch[ k ] = d === undefined ? undefined : JSON.parse( JSON.stringify( d ) );
		} );
		const keep = {};
		Object.keys( attrs.states || {} ).forEach( ( st ) => isClassState( st ) && ( keep[ st ] = attrs.states[ st ] ) );
		if ( 'states' in patch ) {
			patch.states = Object.keys( keep ).length ? keep : patch.states;
		}
		const cls = Array.isArray( attrs.globalClasses ) ? attrs.globalClasses : [];
		if ( cls.indexOf( id ) === -1 ) {
			patch.globalClasses = cls.concat( [ id ] );
		}
		wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( clientId, patch );
		return Object.keys( own ).length;
	}

	/** The name of a class in the trash, or ''. */
	function trashedName( id ) {
		const t = current().trash.find( ( x ) => x.class && x.class.id === id );
		return t ? t.class.name : '';
	}

	/* ------------------------------------------------------------------
	 * CSS (the canvas draws one view at a time, so each class is one rule for the view shown)
	 * ---------------------------------------------------------------- */

	/** CSS property => table key, for the rows that write a default when empty (display, flex direction, flex wrap). */
	function defaulted() {
		const out = {};
		( ( snn.data && snn.data.styleTable ) || [] ).forEach( ( row ) => {
			if ( row[ 1 ] && row[ 4 ] && row[ 4 ].default !== undefined ) {
				out[ row[ 1 ] ] = row[ 0 ];
			}
		} );
		return out;
	}

	/** The declarations a class's values write: only the properties it sets (SNN_Global_Classes::declarations()). */
	function declarationsOf( values ) {
		const table = ( snn.data && snn.data.styleTable ) || [];
		const dflt = defaulted();
		const sets = {};
		Object.keys( values ).forEach( ( k ) => {
			const v = values[ k ];
			if ( v !== undefined && v !== null && typeof v !== 'object' && String( v ) !== '' ) {
				sets[ k ] = true;
			}
		} );
		const passes = sets.display ? [ values ] : [ { ...values, display: 'flex' }, { ...values, display: 'grid' } ];
		const seen = {};
		const out = [];
		passes.forEach( ( p ) => {
			snn.styleProps.declarations( p, table, { view: true } ).forEach( ( d ) => {
				if ( dflt[ d[ 0 ] ] && ! sets[ dflt[ d[ 0 ] ] ] ) {
					return;
				}
				const text = d[ 0 ] + ':' + d[ 1 ];
				if ( ! seen[ text ] ) {
					seen[ text ] = true;
					out.push( d );
				}
			} );
		} );
		if ( /^(inline-)?grid$/.test( values.display || '' ) && ! sets.alignItems ) {
			out.push( [ 'align-items', 'normal' ] );
		}
		return out;
	}

	/** The CSS of one class for a device: its values for that view, its overlay, its states and its custom CSS. */
	function classCss( c, device ) {
		const s = c.style || {};
		const level = snn.views.key( device ) || 'base';
		const values = Object.assign( {}, s.base || {}, ...snn.views.layers( device ).map( ( id ) => s[ id ] || {} ) );
		const sel = '.' + c.name;
		let css = '';
		const decls = declarationsOf( values );
		if ( decls.length ) {
			css += sel + '{' + decls.map( ( d ) => d[ 0 ] + ':' + d[ 1 ] ).join( ';' ) + '}';
		}
		const ov = snn.styleProps.overlay( values );
		if ( ov.length ) {
			css += sel + '::before{' + ov.map( ( d ) => d[ 0 ] + ':' + d[ 1 ] ).join( ';' ) + '}';
		}
		const shapes = snn.styleProps.shapes( values );
		if ( shapes.length ) {
			css += sel + '::after{' + shapes.map( ( d ) => d[ 0 ] + ':' + d[ 1 ] ).join( ';' ) + '}';
		}
		const a = layer( c );
		snn.styleProps.stateIds( a ).forEach( ( id ) => {
			css += snn.styleProps.hoverRules( a, c.name, level, true, id );
			const own = snn.styleProps.stateValues( a, id );
			if ( own.css ) {
				css += snn.panel.scopeCss( snn.panel.cleanCss( own.css ), ':is(' + snn.styleProps.stateSelector( a, id, c.name ) + ',.' + c.name + '.' + snn.styleProps.forceClass( id ) + ')' );
			}
		} );
		if ( s.css ) {
			css += snn.panel.scopeCss( snn.panel.cleanCss( s.css ), sel );
		}
		return css;
	}

	/** The CSS of every class for a device, in the store's order. */
	function canvasCss( store, device ) {
		return norm( store ).classes.map( ( c ) => classCss( c, device ) ).join( '\n' );
	}

	/**
	 * Draws the classes in the canvas: one style element at the start of the canvas's head, so a block's own style (inline,
	 * or a rule of its class twice) comes later and wins, as on the front end. The canvas iframe can be replaced (a device
	 * change), so the element is put back when it is missing.
	 */
	function CanvasClasses() {
		const { store } = useStore();
		const device = useSelect( ( select ) => {
			return snn.views.now( select );
		}, [] );
		const css = wp.element.useMemo( () => canvasCss( store, device ), [ store, device ] );
		useEffect( () => {
			const place = () => {
				const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
				const doc = frame && frame.contentDocument && frame.contentDocument.head ? frame.contentDocument : document;
				let el = doc.getElementById( 'snn-global-classes' );
				if ( ! el ) {
					el = doc.createElement( 'style' );
					el.id = 'snn-global-classes';
					doc.head.insertBefore( el, doc.head.firstChild );
				}
				if ( el.textContent !== css ) {
					el.textContent = css;
				}
			};
			place();
			const timer = setInterval( place, 1000 );
			return () => clearInterval( timer );
		}, [ css ] );
		// The small previews of patterns have a frame of their own each. They show the widest view.
		const wide = wp.element.useMemo( () => canvasCss( store, 'Desktop' ), [ store ] );
		useEffect( () => {
			const place = () => document.querySelectorAll( '.block-editor-block-preview__container iframe' ).forEach( ( frame ) => {
				const doc = frame.contentDocument;
				// The frame is filled later: a class sheet put in an empty document would be thrown away.
				if ( ! doc || ! doc.head || ! doc.body || ! doc.body.classList.contains( 'block-editor-iframe__body' ) ) {
					return;
				}
				let el = doc.getElementById( 'snn-global-classes' );
				if ( ! el ) {
					el = doc.createElement( 'style' );
					el.id = 'snn-global-classes';
					doc.head.insertBefore( el, doc.head.firstChild );
				}
				if ( el.textContent !== wide ) {
					el.textContent = wide;
				}
			} );
			const timer = setInterval( place, 400 );
			return () => clearInterval( timer );
		}, [ wide ] );
		return null;
	}

	if ( wp.plugins && wp.plugins.registerPlugin ) {
		wp.plugins.registerPlugin( 'snn-global-classes', { render: CanvasClasses } );
	}

	snn.globalClasses = { ownStyles, mergeStyle, copyStyles, canPaste, pasteStyles, resetStyles, moveToClass, trashedName, useStore, current, viewsOf, layer, writer, create, rename, duplicate, remove, restore, deleteForever, emptyTrash, stripFromPage, setLocked, setCategory, addCategory, removeCategory, validName, canvasCss, classCss, declarationsOf, update };
} )( window.wp );

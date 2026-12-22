/**
 * Components in the editor (features/components.php has the model and the rendering):
 *
 *   Instance  snn/component: a picture of the master rendered by the server with the instance's values, its slots drawn
 *             in place as editable areas, and the inspector with the properties the master exposes (native SNN fields,
 *             Reset per property). Admins also get Edit master (and back) and Detach.
 *   Slot      snn/component-slot: in a master, a dashed area with its default content; in an instance, the client's
 *             content for that area, drawn where the master puts it.
 *   Master    The snn_component editor: the Component properties panel (create, group, reorder, bind, variants), the
 *             bind button (⛓) on every row of the block panel (controls.js BindMark) and Bind property on the block
 *             toolbar (any attribute, view and state).
 *   Convert   Admins: Create component in the block menu turns the selected blocks into a component and puts an
 *             instance in their place.
 */
( function ( wp ) {
	const C = snn.controls;
	const DATA = ( snn.data && snn.data.components ) || {};
	const META = '_snn_component_props';
	const { createElement: h, Fragment, useState, useEffect, useLayoutEffect, useRef, useMemo, createContext, useContext, createPortal } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { registerBlockType, registerBlockVariation, createBlock, serialize, parse, getBlockType } = wp.blocks;
	const { InnerBlocks, InspectorControls, BlockControls, useBlockProps, useInnerBlocksProps } = wp.blockEditor;
	const { useSelect, useDispatch, select, dispatch, subscribe } = wp.data;
	const { Button, Modal, TextControl, TextareaControl, SelectControl, CheckboxControl, ToolbarGroup, ToolbarButton, Dropdown, MenuGroup, MenuItem, Placeholder, Spinner, Notice } = wp.components;
	const BE = 'core/block-editor';

	const isMaster = () => !! DATA.isMaster;
	const canMasters = () => !! DATA.canEditMasters;
	const STATES = Object.keys( ( snn.data && snn.data.states ) || {} );
	const BUNDLE_KEYS = DATA.bundles || {};
	// The page to go back to after Edit master: read now, before the editor rewrites the address.
	const RETURN_TO = ( () => {
		try {
			return parseInt( new URLSearchParams( window.location.search ).get( 'snn_return' ), 10 ) || 0;
		} catch ( e ) {
			return 0;
		}
	} )();

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	function newNode() {
		const chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
		let out = 'n_';
		for ( let i = 0; i < 8; i++ ) {
			out += chars.charAt( Math.floor( Math.random() * chars.length ) );
		}
		return out;
	}

	function newPropId( label ) {
		const slug = String( label || 'prop' ).toLowerCase().replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 24 ) || 'prop';
		return 'p_' + slug + '_' + Math.random().toString( 36 ).slice( 2, 6 );
	}

	/** "backgroundColor" => "Background color"; a path => its readable form. */
	function human( key ) {
		const k = String( key || '' ).replace( /^@/, '' );
		const s = k.replace( /([a-z0-9])([A-Z])/g, '$1 $2' ).replace( /[-_]/g, ' ' ).toLowerCase();
		return s.charAt( 0 ).toUpperCase() + s.slice( 1 );
	}

	function pathLabel( path ) {
		const p = String( path || '' ).split( '.' );
		const key = human( p[ p.length - 1 ] );
		if ( p[ 0 ] === 'responsive' ) {
			return key + ' · ' + snn.views.name( snn.views.device( p[ 1 ] ) );
		}
		if ( p[ 0 ] === 'states' ) {
			return key + ' · :' + p[ 1 ] + ( p[ 2 ] && p[ 2 ] !== 'base' && p[ 2 ] !== 'css' ? ' · ' + snn.views.name( snn.views.device( p[ 2 ] ) ) : '' );
		}
		return key;
	}

	function lastKey( path ) {
		const p = String( path || '' ).split( '.' );
		return p[ p.length - 1 ];
	}

	function tableRow( k ) {
		return ( snn.data.styleTable || [] ).find( ( r ) => r[ 0 ] === k ) || null;
	}

	function blockTitle( name ) {
		const t = name && getBlockType( name );
		return t ? t.title : name || __( 'Missing block', 'snn' );
	}

	/** Every block in the editor, depth first. */
	function allBlocks( list, out = [] ) {
		( list || [] ).forEach( ( b ) => {
			out.push( b );
			allBlocks( b.innerBlocks, out );
		} );
		return out;
	}

	/** A component (from the list) by its ID, or null. */
	function componentById( cid ) {
		const comps = ( list.data && list.data.components ) || [];
		return cid ? comps.find( ( c ) => c.id === cid ) || null : null;
	}

	/**
	 * A 'props.<id>' path of an instance of component cid: the nested property it points at, as { title, label, group, prop },
	 * or null when the path is not one or the property is gone.
	 */
	function nestedIn( cid, path ) {
		if ( ! /^props\./.test( path || '' ) ) {
			return null;
		}
		const comp = componentById( cid );
		const p = comp ? ( comp.props || [] ).find( ( x ) => 'props.' + x.id === path ) : null;
		return p ? { title: comp.title, label: p.label, group: p.group, prop: p } : null;
	}

	/** The label of a path on a block: a nested instance's property keeps that property's label. */
	function labelFor( clientId, path ) {
		const info = nestedIn( ( select( BE ).getBlockAttributes( clientId ) || {} ).componentId, path );
		return info ? info.label : pathLabel( path );
	}

	/** The binding that decides a field: a nested property decides by the property it reaches (all the way in). */
	function effective( b, depth = 0 ) {
		const inner = b && b.inner && b.inner.prop;
		if ( inner && inner.type !== 'variant' && inner.bindings && inner.bindings[ 0 ] && depth < 10 ) {
			return effective( inner.bindings[ 0 ], depth + 1 );
		}
		return b;
	}

	function findNode( node ) {
		return allBlocks( select( BE ).getBlocks() ).find( ( b ) => b.attributes && b.attributes.snnNodeId === node ) || null;
	}

	/** The node ID of a block, given to it now when it has none (a master's block gets one when it is first bound). */
	function ensureNode( clientId ) {
		const attrs = select( BE ).getBlockAttributes( clientId ) || {};
		if ( attrs.snnNodeId ) {
			return attrs.snnNodeId;
		}
		const id = newNode();
		dispatch( BE ).updateBlockAttributes( clientId, { snnNodeId: id } );
		return id;
	}

	/** A copy of blocks where every SNN block has a node ID (for a new master). */
	function withNodes( blocks ) {
		return blocks.map( ( b ) => {
			const attrs = { ...b.attributes };
			// A nested instance is a binding target too (its props.<id> paths), so it gets a node like any SNN block.
			if ( /^snn\//.test( b.name ) && b.name !== 'snn/component-slot' && ! attrs.snnNodeId ) {
				attrs.snnNodeId = newNode();
			}
			return createBlock( b.name, attrs, withNodes( b.innerBlocks || [] ) );
		} );
	}

	function currentPostId() {
		try {
			return select( 'core/editor' ).getCurrentPostId() || 0;
		} catch ( e ) {
			return 0;
		}
	}

	/* ------------------------------------------------------------------
	 * The component list (REST /snn/v1/components), shared by every instance
	 * ---------------------------------------------------------------- */

	const list = { data: null, loading: null, listeners: new Set() };

	function loadList( force ) {
		if ( list.loading && ! force ) {
			return list.loading;
		}
		list.loading = wp.apiFetch( { path: '/snn/v1/components' } )
			.then( ( r ) => {
				list.data = r;
				registerVariations( r.components || [] );
				list.listeners.forEach( ( fn ) => fn( r ) );
				return r;
			} )
			.catch( () => {
				list.data = { components: [], canEditMasters: canMasters() };
				list.listeners.forEach( ( fn ) => fn( list.data ) );
			} );
		return list.loading;
	}

	function useList() {
		const [ data, setData ] = useState( list.data );
		useEffect( () => {
			list.listeners.add( setData );
			if ( ! list.data ) {
				loadList();
			}
			return () => list.listeners.delete( setData );
		}, [] );
		return data;
	}

	const variationsDone = new Set();
	function registerVariations( comps ) {
		if ( ! registerBlockVariation ) {
			return;
		}
		comps.forEach( ( c ) => {
			if ( variationsDone.has( c.id ) || c.id === currentPostId() ) {
				return;
			}
			variationsDone.add( c.id );
			registerBlockVariation( 'snn/component', {
				name: 'snn-component-' + c.id,
				title: c.title || sprintf( __( 'Component %d', 'snn' ), c.id ),
				description: __( 'A reusable component.', 'snn' ),
				icon: 'screenoptions',
				attributes: { componentId: c.id },
				scope: [ 'inserter' ],
				isActive: ( attrs ) => attrs.componentId === c.id,
			} );
		} );
	}

	/* ------------------------------------------------------------------
	 * Master: the properties, kept in the post meta (saved with the post)
	 * ---------------------------------------------------------------- */

	function parseProps( raw ) {
		try {
			const v = JSON.parse( raw || '[]' );
			return Array.isArray( v ) ? v : [];
		} catch ( e ) {
			return [];
		}
	}

	function readProps() {
		const meta = select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
		return parseProps( meta[ META ] );
	}

	function writeProps( next ) {
		dispatch( 'core/editor' ).editPost( { meta: { [ META ]: JSON.stringify( next ) } } );
	}

	function useProps() {
		return useSelect( ( s ) => {
			const meta = s( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
			return meta[ META ] || '[]';
		}, [] );
	}

	/** Adds a binding to a property (new or existing). Returns the property ID. */
	function bind( clientId, path, target ) {
		const node = ensureNode( clientId );
		const props = readProps();
		let id = target && target.id;
		if ( ! id ) {
			const name = select( BE ).getBlockName( clientId );
			const here = nestedIn( ( select( BE ).getBlockAttributes( clientId ) || {} ).componentId, path );
			const label = ( target && target.label ) || ( here && here.label ) || pathLabel( path );
			id = newPropId( label );
			props.push( { id, label, group: ( target && target.group ) || ( here && here.group ) || groupOf( name, path ), desc: '', type: target && target.type === 'variant' ? 'variant' : 'value', bindings: [ { node, path } ], options: target && target.options } );
		} else {
			const p = props.find( ( x ) => x.id === id );
			if ( p && ! p.bindings.some( ( b ) => b.node === node && b.path === path ) ) {
				p.bindings.push( { node, path } );
			}
		}
		writeProps( props );
		return id;
	}

	function unbind( node, path, propId ) {
		const props = readProps();
		props.forEach( ( p ) => {
			if ( ! propId || p.id === propId ) {
				p.bindings = p.bindings.filter( ( b ) => ! ( b.node === node && b.path === path ) );
			}
		} );
		writeProps( props );
	}

	function groupOf( name, path ) {
		const k = lastKey( path );
		if ( k === '@visible' ) {
			return __( 'Visibility', 'snn' );
		}
		if ( tableRow( k ) || /^(responsive|states)\./.test( path ) || /^@(padding|margin|radius)$/.test( k ) ) {
			return __( 'Style', 'snn' );
		}
		return __( 'Content', 'snn' );
	}

	/* ------------------------------------------------------------------
	 * Master: the bind button (⛓) on the rows, and the path picker
	 * ---------------------------------------------------------------- */

	function ChainIcon( { on } ) {
		return h(
			'svg',
			{ viewBox: '0 0 24 24', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false', className: 'snn-bind-icon' + ( on ? ' is-on' : '' ) },
			h( 'path', { fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', d: 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.5 1.5M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.5-1.5' } )
		);
	}

	/** The menu of a bind button: new property, add to one, or unbind. */
	function BindMenu( { clientId, path, label, onClose } ) {
		const raw = useProps();
		const props = parseProps( raw );
		const node = useSelect( ( s ) => ( s( BE ).getBlockAttributes( clientId ) || {} ).snnNodeId || '', [ clientId ] );
		const bound = node ? props.filter( ( p ) => p.bindings.some( ( b ) => b.node === node && b.path === path ) ) : [];
		const [ name, setName ] = useState( label || pathLabel( path ) );
		const others = props.filter( ( p ) => p.type !== 'variant' && bound.indexOf( p ) === -1 );
		return h(
			'div',
			{ className: 'snn-bind-menu' },
			h( 'p', { className: 'snn-bind-path' }, h( 'code', null, path ) ),
			bound.length
				? h(
						MenuGroup,
						{ label: __( 'Bound to', 'snn' ) },
						bound.map( ( p ) =>
							h( MenuItem, { key: p.id, icon: 'no-alt', onClick: () => { unbind( node, path, p.id ); onClose(); } }, sprintf( __( 'Unbind from “%s”', 'snn' ), p.label ) )
						)
				  )
				: null,
			h(
				'div',
				{ className: 'snn-bind-new' },
				h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'New property', 'snn' ), value: name, onChange: setName } ),
				h( Button, { variant: 'primary', size: 'compact', onClick: () => { bind( clientId, path, { label: name } ); onClose(); } }, __( 'Create', 'snn' ) )
			),
			others.length
				? h(
						MenuGroup,
						{ label: __( 'Add to a property', 'snn' ) },
						others.map( ( p ) => h( MenuItem, { key: p.id, onClick: () => { bind( clientId, path, { id: p.id } ); onClose(); } }, p.label ) )
				  )
				: null
		);
	}

	function BindButton( { clientId, path, label } ) {
		const raw = useProps();
		const node = useSelect( ( s ) => ( s( BE ).getBlockAttributes( clientId ) || {} ).snnNodeId || '', [ clientId ] );
		const bound = node ? parseProps( raw ).filter( ( p ) => p.bindings.some( ( b ) => b.node === node && b.path === path ) ) : [];
		return h( Dropdown, {
			className: 'snn-bind',
			popoverProps: { placement: 'left-start' },
			renderToggle: ( { isOpen, onToggle } ) =>
				h(
					'button',
					{
						type: 'button',
						className: 'snn-bind-btn' + ( bound.length ? ' is-bound' : '' ),
						'aria-expanded': isOpen,
						'aria-label': bound.length ? sprintf( __( 'Bound to property %s', 'snn' ), bound.map( ( p ) => p.label ).join( ', ' ) ) : sprintf( __( 'Bind %s to a component property', 'snn' ), label || path ),
						title: bound.length ? sprintf( __( 'Property: %s', 'snn' ), bound.map( ( p ) => p.label ).join( ', ' ) ) : __( 'Bind to a property', 'snn' ),
						'data-snn-bind': path,
						onClick: ( e ) => {
							e.preventDefault();
							e.stopPropagation();
							onToggle();
						},
					},
					h( ChainIcon, { on: bound.length > 0 } )
				),
			renderContent: ( { onClose } ) => h( BindMenu, { clientId, path, label, onClose } ),
		} );
	}

	snn.componentBind = {
		active: () => isMaster(),
		Button: BindButton,
	};

	/** The attributes of a block, grouped for the picker: bundles, content (its own), style, layout and advanced. */
	function pickerGroups( name ) {
		if ( name === 'snn/component' ) {
			// An instance offers its nested properties only (see PathPicker).
			return [];
		}
		const type = getBlockType( name );
		const attrs = ( type && type.attributes ) || {};
		const shared = snn.data.sharedAttributes || {};
		const style = {};
		( snn.data.styleTable || [] ).forEach( ( r ) => ( style[ r[ 0 ] ] = r ) );
		const bundles = [ '@visible', '@padding', '@margin', '@radius' ];
		if ( attrs.imageUrl || attrs.imageId ) {
			bundles.unshift( '@image' );
		}
		if ( attrs.linkUrl ) {
			bundles.unshift( '@link' );
		}
		const skip = { snnNodeId: 1, snnVersion: 1, responsive: 1, states: 1, query: 1 };
		const own = [];
		const sty = [];
		const lay = [];
		const adv = [];
		Object.keys( attrs ).forEach( ( k ) => {
			if ( skip[ k ] ) {
				return;
			}
			if ( style[ k ] ) {
				sty.push( k );
			} else if ( ! shared[ k ] ) {
				own.push( k );
			} else if ( /^(conditions|interactions|gsap|custom|globalClasses|htmlId|cssClasses|tagName|background)/.test( k ) ) {
				adv.push( k );
			} else {
				lay.push( k );
			}
		} );
		return [
			{ key: 'bundles', title: __( 'Bundles', 'snn' ), items: bundles, perView: false },
			{ key: 'own', title: __( 'Content', 'snn' ), items: own, perView: false },
			{ key: 'style', title: __( 'Style', 'snn' ), items: sty, perView: true },
			{ key: 'layout', title: __( 'Layout', 'snn' ), items: lay, perView: true },
			{ key: 'adv', title: __( 'Advanced', 'snn' ), items: adv, perView: false },
		];
	}

	/** The picker: any attribute of the selected block, in any view and state. */
	function PathPicker( { clientId, onPick, onClose, title } ) {
		const name = useSelect( ( s ) => s( BE ).getBlockName( clientId ), [ clientId ] );
		const [ find, setFind ] = useState( '' );
		const [ view, setView ] = useState( '' );
		const [ state, setState ] = useState( '' );
		const groups = useMemo( () => pickerGroups( name ), [ name ] );
		const pathOf = ( k, perView ) => {
			if ( ! perView || k.charAt( 0 ) === '@' && k !== '@padding' && k !== '@margin' && k !== '@radius' ) {
				return k;
			}
			if ( state ) {
				return 'states.' + state + '.' + ( view || 'base' ) + '.' + k;
			}
			return view ? 'responsive.' + view + '.' + k : k;
		};
		const q = find.trim().toLowerCase();
			// An instance offers the properties of the component it shows (from the list, loaded once).
			useList();
			const isComp = name === 'snn/component';
			const cid = useSelect( ( s ) => ( s( BE ).getBlockAttributes( clientId ) || {} ).componentId || 0, [ clientId ] );
			const comp = isComp ? componentById( cid ) : null;
			const nested = comp
				? ( comp.props || [] ).filter( ( p ) => p.type !== 'variant' && ( ! q || p.label.toLowerCase().indexOf( q ) !== -1 || p.id.indexOf( q ) !== -1 ) )
				: [];
		return h(
			Modal,
			{ title: title || __( 'Bind property', 'snn' ), onRequestClose: onClose, className: 'snn-path-picker', size: 'medium' },
			h( 'p', { className: 'snn-hint' }, isComp ? __( 'The properties of the component inside this one. Each can become a property of this component.', 'snn' ) : sprintf( __( 'Any setting of this %s can become a property. Style and layout values can be bound per view and per state.', 'snn' ), blockTitle( name ) ) ),
			h(
				'div',
				{ className: 'snn-picker-bar' },
				h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Search', 'snn' ), value: find, onChange: setFind, autoFocus: true } ),
				isComp ? null : h( SelectControl, { __nextHasNoMarginBottom: true, label: __( 'View', 'snn' ), value: view, options: [ { value: '', label: __( 'Desktop', 'snn' ) } ].concat( snn.views.ids().map( ( id ) => ( { value: id, label: snn.views.name( snn.views.device( id ) ) } ) ) ), onChange: setView } ),
				isComp ? null : h( SelectControl, { __nextHasNoMarginBottom: true, label: __( 'State', 'snn' ), value: state, options: [ { value: '', label: __( 'Normal', 'snn' ) } ].concat( STATES.map( ( s ) => ( { value: s, label: ':' + s } ) ) ), onChange: setState } )
			),
			isComp
					? h(
							'div',
							{ key: 'nested', className: 'snn-picker-group' },
							h( 'h3', null, comp ? sprintf( __( 'Properties of %s', 'snn' ), comp.title ) : __( 'Properties', 'snn' ) ),
							! cid ? h( 'p', { className: 'snn-hint' }, __( 'Choose a component for this block first.', 'snn' ) ) : null,
							cid && ! comp ? h( 'p', { className: 'snn-hint' }, __( 'This component is not available.', 'snn' ) ) : null,
							h(
								'div',
								{ className: 'snn-picker-items' },
								nested.map( ( p ) =>
									h( 'button', { key: p.id, type: 'button', className: 'snn-picker-item', 'data-snn-pick': 'props.' + p.id, onClick: () => onPick( 'props.' + p.id ) }, p.label, h( 'code', null, 'props.' + p.id ) )
								)
							)
					  )
					: null,
				groups.map( ( g ) => {
				const items = g.items.filter( ( k ) => ! q || k.toLowerCase().indexOf( q ) !== -1 || human( k ).toLowerCase().indexOf( q ) !== -1 );
				if ( ! items.length ) {
					return null;
				}
				return h(
					'div',
					{ key: g.key, className: 'snn-picker-group' },
					h( 'h3', null, g.title, g.perView && ( view || state ) ? h( 'span', { className: 'snn-picker-scope' }, ( view ? ' · ' + snn.views.name( snn.views.device( view ) ) : '' ) + ( state ? ' · :' + state : '' ) ) : null ),
					h(
						'div',
						{ className: 'snn-picker-items' },
						items.map( ( k ) => {
							const path = pathOf( k, g.perView || /^@(padding|margin|radius)$/.test( k ) );
							return h( 'button', { key: k, type: 'button', className: 'snn-picker-item', 'data-snn-pick': path, onClick: () => onPick( path ) }, human( k ), h( 'code', null, k ) );
						} )
					)
				);
			} )
		);
	}

	/** Bind property on the block toolbar (master only): the picker, then new property or add to one. */
	function ToolbarBind( { clientId } ) {
		const [ open, setOpen ] = useState( false );
		const [ path, setPath ] = useState( '' );
		const name = useSelect( ( s ) => s( BE ).getBlockName( clientId ), [ clientId ] );
		if ( ! /^snn\//.test( name || '' ) || name === 'snn/component-slot' ) {
			return null;
		}
		return h(
			Fragment,
			null,
			h( BlockControls, { group: 'other' }, h( ToolbarGroup, null, h( ToolbarButton, { icon: h( ChainIcon, {} ), label: __( 'Bind property', 'snn' ), className: 'snn-toolbar-bind', onClick: () => setOpen( true ) } ) ) ),
			open && ! path ? h( PathPicker, { clientId, onClose: () => setOpen( false ), onPick: ( p ) => setPath( p ) } ) : null,
			open && path
				? h(
						Modal,
						{ title: labelFor( clientId, path ), onRequestClose: () => { setPath( '' ); setOpen( false ); }, size: 'small', className: 'snn-bind-modal' },
						h( BindMenu, { clientId, path, label: labelFor( clientId, path ), onClose: () => { setPath( '' ); setOpen( false ); } } )
				  )
				: null
		);
	}

	/* ------------------------------------------------------------------
	 * Master: the Component properties panel
	 * ---------------------------------------------------------------- */

	function move( arr, from, to ) {
		const out = arr.slice();
		const [ x ] = out.splice( from, 1 );
		out.splice( to, 0, x );
		return out;
	}

	function BindingRow( { b, onRemove } ) {
		useList();
		const block = findNode( b.node );
		const nested = nestedIn( ( ( block && block.attributes ) || {} ).componentId, b.path );
		return h(
			'li',
			{ className: 'snn-binding' + ( block && ( nested || ! /^props\./.test( b.path ) ) ? '' : ' is-missing' ) },
			h(
				'button',
				{
					type: 'button',
					className: 'snn-binding-go',
					disabled: ! block,
					title: block ? __( 'Select this block', 'snn' ) : __( 'This block is no longer in the component', 'snn' ),
					onClick: () => block && dispatch( BE ).selectBlock( block.clientId ),
				},
				h( 'strong', null, nested ? nested.title : block ? blockTitle( block.name ) : __( 'Missing block', 'snn' ) ),
				' ',
				nested ? nested.label : pathLabel( b.path )
			),
			h( Button, { size: 'small', icon: 'no-alt', label: __( 'Remove binding', 'snn' ), onClick: onRemove } )
		);
	}

	function VariantOptions( { p, update, selected } ) {
		const G = snn.globalClasses;
		const { store } = G ? G.useStore() : { store: { classes: [] } };
		const classes = ( store.classes || [] ).filter( ( c ) => ! c.trashed );
		const [ picking, setPicking ] = useState( null );
		const opts = p.options || [];
		const setOpts = ( next ) => update( { options: next } );
		return h(
			'div',
			{ className: 'snn-variant' },
			opts.map( ( o, i ) =>
				h(
					'div',
					{ key: i, className: 'snn-variant-option' },
					h(
						'div',
						{ className: 'snn-variant-head' },
						h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Choice', 'snn' ), value: o.label, onChange: ( v ) => setOpts( opts.map( ( x, j ) => ( j === i ? { ...x, label: v, value: x.value || v.toLowerCase().replace( /[^a-z0-9]+/g, '-' ) } : x ) ) ) } ),
						h( Button, { size: 'small', icon: 'trash', isDestructive: true, label: __( 'Remove choice', 'snn' ), onClick: () => setOpts( opts.filter( ( x, j ) => j !== i ) ) } )
					),
					classes.length
						? h(
								'div',
								{ className: 'snn-variant-classes' },
								h( 'span', { className: 'snn-mini-label' }, __( 'Adds classes', 'snn' ) ),
								classes.map( ( c ) =>
									h( CheckboxControl, {
										__nextHasNoMarginBottom: true,
										key: c.id,
										label: '.' + c.name,
										checked: ( o.classes || [] ).indexOf( c.id ) !== -1,
										onChange: ( on ) => setOpts( opts.map( ( x, j ) => ( j === i ? { ...x, classes: on ? ( x.classes || [] ).concat( c.id ) : ( x.classes || [] ).filter( ( id ) => id !== c.id ) } : x ) ) ),
									} )
								)
						  )
						: h( 'p', { className: 'snn-hint' }, __( 'No global classes yet: a choice can still set values.', 'snn' ) ),
					h( 'span', { className: 'snn-mini-label' }, __( 'Sets values', 'snn' ) ),
					h(
						'ul',
						{ className: 'snn-variant-sets' },
						( o.sets || [] ).map( ( s, k ) => {
							const block = findNode( s.node );
							return h(
								'li',
								{ key: k },
								h( 'span', null, ( block ? blockTitle( block.name ) : '?' ) + ' · ' + pathLabel( s.path ) ),
								h( 'input', { className: 'snn-input', value: typeof s.value === 'string' ? s.value : JSON.stringify( s.value ), 'aria-label': __( 'Value', 'snn' ), onChange: ( e ) => setOpts( opts.map( ( x, j ) => ( j === i ? { ...x, sets: x.sets.map( ( y, m ) => ( m === k ? { ...y, value: e.target.value } : y ) ) } : x ) ) ) } ),
								h( Button, { size: 'small', icon: 'no-alt', label: __( 'Remove value', 'snn' ), onClick: () => setOpts( opts.map( ( x, j ) => ( j === i ? { ...x, sets: x.sets.filter( ( y, m ) => m !== k ) } : x ) ) ) } )
							);
						} )
					),
					h( Button, { variant: 'secondary', size: 'small', disabled: ! selected, onClick: () => setPicking( i ) }, selected ? __( 'Set a value on the selected block…', 'snn' ) : __( 'Select a block to set a value', 'snn' ) )
				)
			),
			h( Button, { variant: 'secondary', size: 'small', onClick: () => setOpts( opts.concat( { value: 'choice-' + ( opts.length + 1 ), label: sprintf( __( 'Choice %d', 'snn' ), opts.length + 1 ), classes: [], sets: [] } ) ) }, __( 'Add choice', 'snn' ) ),
			opts.length
				? h( SelectControl, { __nextHasNoMarginBottom: true, label: __( 'Default choice', 'snn' ), value: p.default || ( opts[ 0 ] && opts[ 0 ].value ), options: opts.map( ( o ) => ( { value: o.value, label: o.label } ) ), onChange: ( v ) => update( { default: v } ) } )
				: null,
			picking !== null && selected
				? h( PathPicker, {
						clientId: selected,
						title: __( 'Value this choice sets', 'snn' ),
						onClose: () => setPicking( null ),
						onPick: ( path ) => {
							const node = ensureNode( selected );
							const attrs = select( BE ).getBlockAttributes( selected ) || {};
							const cur = lastKey( path ).charAt( 0 ) === '@' ? '' : attrs[ lastKey( path ) ];
							setOpts( opts.map( ( x, j ) => ( j === picking ? { ...x, sets: ( x.sets || [] ).concat( { node, path, value: cur === undefined ? '' : cur } ) } : x ) ) );
							setPicking( null );
						},
				  } )
				: null
		);
	}

	function PropCard( { p, i, count, update, remove, moveTo, selected } ) {
		const [ open, setOpen ] = useState( false );
		return h(
			'div',
			{ className: 'snn-prop-card' + ( open ? ' is-open' : '' ), 'data-snn-prop': p.id },
			h(
				'div',
				{ className: 'snn-prop-head' },
				h( 'button', { type: 'button', className: 'snn-prop-title', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, h( ChainIcon, { on: p.bindings.length > 0 } ), h( 'span', null, p.label ), h( 'small', null, p.type === 'variant' ? __( 'Variant', 'snn' ) : sprintf( _n( '%d binding', '%d bindings', p.bindings.length ), p.bindings.length ) ) ),
				h( Button, { size: 'small', icon: 'arrow-up-alt2', label: __( 'Move up', 'snn' ), disabled: i === 0, onClick: () => moveTo( i - 1 ) } ),
				h( Button, { size: 'small', icon: 'arrow-down-alt2', label: __( 'Move down', 'snn' ), disabled: i === count - 1, onClick: () => moveTo( i + 1 ) } )
			),
			open
				? h(
						'div',
						{ className: 'snn-prop-body' },
						h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Label', 'snn' ), value: p.label, onChange: ( v ) => update( { label: v } ) } ),
						h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Group', 'snn' ), value: p.group || '', onChange: ( v ) => update( { group: v } ) } ),
						h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Help text for the client', 'snn' ), value: p.desc || '', onChange: ( v ) => update( { desc: v } ) } ),
						h( 'p', { className: 'snn-prop-id' }, 'ID: ', h( 'code', null, p.id ) ),
						h( 'span', { className: 'snn-mini-label' }, p.type === 'variant' ? __( 'Blocks that get the classes', 'snn' ) : __( 'Bound to', 'snn' ) ),
						h( 'ul', { className: 'snn-bindings' }, p.bindings.map( ( b, k ) => h( BindingRow, { key: k, b, onRemove: () => update( { bindings: p.bindings.filter( ( x, j ) => j !== k ) } ) } ) ) ),
						p.type === 'variant'
							? [
									h( Button, { key: 'target', variant: 'secondary', size: 'small', disabled: ! selected, onClick: () => {
										const node = ensureNode( selected );
										if ( ! p.bindings.some( ( b ) => b.node === node ) ) {
											update( { bindings: p.bindings.concat( { node, path: 'globalClasses' } ) } );
										}
									} }, __( 'Add the selected block', 'snn' ) ),
									h( VariantOptions, { key: 'opts', p, update, selected } ),
							  ]
							: h( 'p', { className: 'snn-hint' }, __( 'Bind more places with ⛓ on any setting, or Bind property on the block toolbar.', 'snn' ) ),
						h( Button, { variant: 'tertiary', isDestructive: true, size: 'small', onClick: remove }, __( 'Delete property', 'snn' ) )
				  )
				: null
		);
	}

	function _n( one, many, n ) {
		return wp.i18n._n( one, many, n, 'snn' );
	}

	function PropertiesPanel() {
		const raw = useProps();
		const props = parseProps( raw );
		const selected = useSelect( ( s ) => {
			const id = s( BE ).getSelectedBlockClientId();
			const name = id && s( BE ).getBlockName( id );
			return name && /^snn\//.test( name ) && name !== 'snn/component-slot' ? id : '';
		}, [] );
		// An instance takes value properties only: a variant is a class choice on the block, which an instance does not have.
			const selectedIsComp = useSelect( ( s ) => {
				const id = s( BE ).getSelectedBlockClientId();
				return !! id && s( BE ).getBlockName( id ) === 'snn/component';
			}, [] );
			const [ picker, setPicker ] = useState( false );
		const set = ( next ) => writeProps( next );
		const ret = RETURN_TO;
		const groups = [];
		props.forEach( ( p ) => {
			const g = p.group || __( 'General', 'snn' );
			if ( groups.indexOf( g ) === -1 ) {
				groups.push( g );
			}
		} );
		return h(
			'div',
			{ className: 'snn-props-panel' },
			ret
				? h( Button, { variant: 'secondary', icon: 'arrow-left-alt', className: 'snn-return', href: 'post.php?post=' + ret + '&action=edit' }, __( 'Back to the page', 'snn' ) )
				: null,
			h( 'p', { className: 'snn-hint' }, __( 'Clients edit only these properties on each instance; the rest of the component stays locked.', 'snn' ) ),
			props.length
				? groups.map( ( g ) =>
						h(
							'div',
							{ key: g, className: 'snn-prop-group' },
							h( 'h3', null, g ),
							props.map( ( p, i ) =>
								( p.group || __( 'General', 'snn' ) ) === g
									? h( PropCard, {
											key: p.id,
											p,
											i,
											count: props.length,
											selected,
											update: ( patch ) => set( props.map( ( x ) => ( x.id === p.id ? { ...x, ...patch } : x ) ) ),
											remove: () => set( props.filter( ( x ) => x.id !== p.id ) ),
											moveTo: ( to ) => set( move( props, i, to ) ),
									  } )
									: null
							)
						)
				  )
				: h( 'p', { className: 'snn-empty' }, __( 'No properties yet. Select a block, then use ⛓ beside any setting or Bind property on its toolbar.', 'snn' ) ),
			h(
				'div',
				{ className: 'snn-props-actions' },
				h( Button, { variant: 'primary', disabled: ! selected, onClick: () => setPicker( true ) }, __( 'Add property', 'snn' ) ),
				h( Button, { variant: 'secondary', disabled: ! selected || selectedIsComp, onClick: () => {
					bind( selected, 'globalClasses', { label: __( 'Style', 'snn' ), group: __( 'Variants', 'snn' ), type: 'variant', options: [ { value: 'default', label: __( 'Default', 'snn' ), classes: [], sets: [] } ] } );
				} }, __( 'Add variant', 'snn' ) )
			),
			! selected ? h( 'p', { className: 'snn-hint' }, __( 'Select a block in the component to add a property for it.', 'snn' ) ) : null,
			picker && selected
				? h( PathPicker, { clientId: selected, onClose: () => setPicker( false ), onPick: ( path ) => { bind( selected, path, { label: labelFor( selected, path ) } ); setPicker( false ); } } )
				: null
		);
	}

	/** Keeps node IDs unique in a master while editing (a duplicated block copies its ID). */
	function watchNodes() {
		let last = null;
		subscribe( () => {
			const blocks = select( BE ).getBlocks();
			if ( blocks === last ) {
				return;
			}
			last = blocks;
			const seen = {};
			const fix = [];
			allBlocks( blocks ).forEach( ( b ) => {
				const n = b.attributes && b.attributes.snnNodeId;
				if ( n ) {
					if ( seen[ n ] ) {
						fix.push( b.clientId );
					}
					seen[ n ] = true;
				}
			} );
			if ( fix.length ) {
				const attrs = {};
				fix.forEach( ( c ) => ( attrs[ c ] = { snnNodeId: newNode() } ) );
				dispatch( BE ).updateBlockAttributes( fix, attrs, { uniqueByBlock: true } );
			}
		} );
	}

	/* ------------------------------------------------------------------
	 * Instance: the fields of the exposed properties
	 * ---------------------------------------------------------------- */

	const VARIABLE_GROUPS = ( snn.panel && snn.panel.VARIABLE_GROUPS ) || [];

	/** The kind of field a property needs, from its first binding (the block and the attribute it writes). */
	function kindOf( p ) {
		if ( p.type === 'variant' ) {
			return { kind: 'variant' };
		}
		const b = effective( p.bindings[ 0 ] );
		if ( ! b ) {
			return { kind: 'text' };
		}
		const k = lastKey( b.path );
		if ( k === '@visible' ) {
			return { kind: 'switch' };
		}
		if ( k === '@image' ) {
			return { kind: 'image' };
		}
		if ( k === '@link' ) {
			return { kind: 'link' };
		}
		if ( k === '@padding' || k === '@margin' || k === '@radius' ) {
			return { kind: 'sides', keys: BUNDLE_KEYS[ k ] || [] };
		}
		if ( /^states\.[^.]+\.css$/.test( b.path ) || k === 'customCss' || /^customCss/.test( k ) ) {
			return { kind: 'textarea' };
		}
		const row = tableRow( k );
		if ( row ) {
			const t = row[ 2 ];
			if ( t === 'color' ) {
				return { kind: 'color' };
			}
			if ( row[ 3 ] && row[ 3 ].length && ( t === 'keyword' || t === 'onoff' || t === 'flag' ) ) {
				return { kind: 'select', options: row[ 3 ] };
			}
			return { kind: 'style', type: t, unit: /^(size|length|margin|width|sizenone|lengthauto|lengthnormal)$/.test( t ) ? 'px' : '' };
		}
		const type = b.block && getBlockType( b.block );
		const spec = type && type.attributes ? type.attributes[ k ] : null;
		if ( k === 'icon' ) {
			return { kind: 'icon' };
		}
		if ( spec && spec.type === 'boolean' ) {
			return { kind: 'switch' };
		}
		if ( spec && ( spec.type === 'object' || spec.type === 'array' ) ) {
			return { kind: 'json' };
		}
		if ( k === 'content' || k === 'captionCustom' || k === 'code' ) {
			return { kind: 'textarea' };
		}
		return { kind: 'text', numeric: spec && ( spec.type === 'number' || spec.type === 'integer' ) };
	}

	function asText( v ) {
		return v === undefined || v === null ? '' : typeof v === 'string' ? v : typeof v === 'object' ? JSON.stringify( v ) : String( v );
	}

	function PropField( { p, value, has, onChange } ) {
		const k = kindOf( p );
		const master = p.master;
		const label = p.label;
		const ph = asText( master );
		const TextField = C.TextField;
		switch ( k.kind ) {
			case 'variant':
				return h( C.Select, { label, value: has ? value : p.default, options: ( p.options || [] ).map( ( o ) => ( { value: o.value, label: o.label } ) ), onChange } );
			case 'switch': {
				const on = has ? !! value && value !== '0' && value !== 'false' : master === undefined || master === null ? true : !! master;
				return h( C.Switch, { checked: on, label, onChange } );
			}
			case 'color':
				return h( TextField, { label, value: has ? asText( value ) : '', placeholder: ph, variables: VARIABLE_GROUPS, kind: 'color', swatch: true, onChange } );
			case 'select':
				return h( C.Select, { label, value: has ? asText( value ) : asText( master ), options: [ { value: '', label: __( 'Default', 'snn' ) } ].concat( k.options.map( ( o ) => ( { value: o, label: o } ) ) ), onChange } );
			case 'style':
				return h( TextField, { label, value: has ? asText( value ) : '', placeholder: ph, unit: k.unit, variables: VARIABLE_GROUPS, kind: k.unit ? 'size' : undefined, type: k.type, onChange } );
			case 'textarea':
				return h( 'textarea', { className: 'snn-textarea snn-prop-textarea', 'aria-label': label, rows: 3, value: has ? asText( value ) : '', placeholder: ph, onChange: ( e ) => onChange( e.target.value ) } );
			case 'icon':
				return snn.iconPicker ? h( snn.iconPicker.IconField, { label, value: has ? value : master || {}, onChange } ) : null;
			case 'link': {
				const a = { ...( master || {} ), ...( has && value && typeof value === 'object' ? value : {} ) };
				return snn.linkFields ? h( snn.linkFields.LinkGroup, { a, set: ( patch ) => onChange( { ...( has && value && typeof value === 'object' ? value : master || {} ), ...patch } ) } ) : null;
			}
			case 'image': {
				const a = { ...( master || {} ), ...( has && value && typeof value === 'object' ? value : {} ) };
				const put = ( patch ) => onChange( { ...( has && value && typeof value === 'object' ? value : {} ), ...patch } );
				return h(
					'div',
					{ className: 'snn-prop-image' },
					a.imageUrl ? h( 'img', { src: a.imageUrl, alt: '' } ) : h( 'span', { className: 'snn-prop-noimg' }, __( 'No image', 'snn' ) ),
					h( Button, { variant: 'secondary', size: 'small', onClick: () => snn.media.pickImage( ( m ) => put( { imageId: m.id, imageUrl: m.url, imageDynamic: '', imageCustomUrl: '' } ) ) }, a.imageUrl ? __( 'Replace', 'snn' ) : __( 'Choose image', 'snn' ) ),
					h( TextField, { label: __( 'Alt text', 'snn' ), value: has && value && value.altText !== undefined ? value.altText : '', placeholder: a.altText || __( 'Alt text', 'snn' ), onChange: ( v ) => put( { altText: v } ) } )
				);
			}
			case 'sides': {
				const cur = has && value && typeof value === 'object' ? value : {};
				const names = [ __( 'Top', 'snn' ), __( 'Right', 'snn' ), __( 'Bottom', 'snn' ), __( 'Left', 'snn' ) ];
				return h(
					'div',
					{ className: 'snn-prop-sides' },
					k.keys.map( ( key, i ) => h( TextField, { key, label: names[ i ], value: asText( cur[ key ] ), placeholder: master && master[ key ] ? asText( master[ key ] ) : names[ i ], unit: 'px', kind: 'size', variables: VARIABLE_GROUPS, onChange: ( v ) => {
						const next = { ...cur };
						if ( v === '' ) {
							delete next[ key ];
						} else {
							next[ key ] = v;
						}
						onChange( next );
					} } ) )
				);
			}
			case 'json':
				return h( JsonField, { label, value: has ? value : master, onChange } );
			default:
				return h( TextField, { label, value: has ? asText( value ) : '', placeholder: ph, inputMode: k.numeric ? 'numeric' : undefined, onChange: ( v ) => onChange( k.numeric && v !== '' && ! isNaN( Number( v ) ) ? Number( v ) : v ) } );
		}
	}

	function JsonField( { label, value, onChange } ) {
		const [ text, setText ] = useState( JSON.stringify( value === undefined ? null : value, null, 1 ) );
		const [ bad, setBad ] = useState( false );
		return h( 'textarea', {
			className: 'snn-textarea snn-prop-textarea' + ( bad ? ' is-invalid' : '' ),
			'aria-label': label,
			'aria-invalid': bad,
			rows: 4,
			value: text,
			onChange: ( e ) => {
				setText( e.target.value );
				try {
					onChange( JSON.parse( e.target.value ) );
					setBad( false );
				} catch ( err ) {
					setBad( true );
				}
			},
		} );
	}

	function InstanceInspector( { comp, attributes, setAttributes, clientId } ) {
		const values = attributes.props || {};
		const props = comp.props || [];
		const groups = [];
		props.forEach( ( p ) => {
			const g = p.group || __( 'General', 'snn' );
			if ( groups.indexOf( g ) === -1 ) {
				groups.push( g );
			}
		} );
		const setProp = ( id, v ) => setAttributes( { props: { ...values, [ id ]: v } } );
		const resetProp = ( id ) => {
			const next = { ...values };
			delete next[ id ];
			setAttributes( { props: next } );
		};
		const [ busy, setBusy ] = useState( false );
		const detach = () => {
			const block = select( BE ).getBlock( clientId );
			setBusy( true );
			wp.apiFetch( { path: '/snn/v1/component/resolve', method: 'POST', data: { block: serialize( block ) } } )
				.then( ( r ) => dispatch( BE ).replaceBlocks( clientId, parse( r.markup ) ) )
				.catch( ( e ) => dispatch( 'core/notices' ).createErrorNotice( ( e && e.message ) || __( 'Could not detach.', 'snn' ), { type: 'snackbar' } ) )
				.finally( () => setBusy( false ) );
		};
		const editHref = comp.editLink ? comp.editLink + ( currentPostId() ? '&snn_return=' + currentPostId() : '' ) : '';
		return h(
			'div',
			{ className: 'snn-panel snn-instance-panel' },
			h(
				'div',
				{ className: 'snn-instance-head' },
				h( ChainIcon, { on: true } ),
				h( 'strong', null, comp.title ),
				comp.status !== 'publish' ? h( 'span', { className: 'snn-instance-status' }, comp.status ) : null
			),
			canMasters() && editHref
				? h(
						'div',
						{ className: 'snn-instance-actions' },
						h( Button, { variant: 'secondary', size: 'compact', href: editHref, onClick: () => {
							try {
								if ( select( 'core/editor' ).isEditedPostDirty() ) {
									dispatch( 'core/editor' ).savePost();
								}
							} catch ( e ) {}
						} }, __( 'Edit master', 'snn' ) ),
						h( Button, { variant: 'tertiary', size: 'compact', isBusy: busy, disabled: busy, onClick: detach }, __( 'Detach', 'snn' ) )
				  )
				: null,
			props.length
				? groups.map( ( g ) =>
						h(
							'div',
							{ key: g, className: 'snn-group snn-instance-group' },
							h( 'div', { className: 'snn-group-title' }, g ),
							props.filter( ( p ) => ( p.group || __( 'General', 'snn' ) ) === g ).map( ( p ) => {
								const has = Object.prototype.hasOwnProperty.call( values, p.id );
								const k = kindOf( p ).kind;
								const wide = k === 'link' || k === 'image' || k === 'sides' || k === 'textarea' || k === 'json';
								return h(
									'div',
									{ key: p.id, className: 'snn-row snn-prop-row' + ( wide ? ' is-wide' : '' ) + ( has ? ' is-own' : '' ), 'data-snn-prop': p.id },
									h(
										'span',
										{ className: 'snn-row-label', title: p.desc || undefined },
										p.label,
										has ? h( C.Dot ) : null
									),
									h(
										'div',
										{ className: 'snn-row-control' },
										h( PropField, { p, value: values[ p.id ], has, onChange: ( v ) => setProp( p.id, v ) } ),
										has ? h( 'button', { type: 'button', className: 'snn-reset snn-prop-reset', onClick: () => resetProp( p.id ) }, __( 'Reset', 'snn' ) ) : null
									),
									p.desc ? h( 'p', { className: 'snn-hint snn-prop-desc' }, p.desc ) : null
								);
							} )
						)
				  )
				: h( 'p', { className: 'snn-hint' }, __( 'This component has no properties. Its content is fixed.', 'snn' ) ),
			comp.slots && comp.slots.length ? h( 'p', { className: 'snn-hint' }, sprintf( _n( '%d area can be filled on the canvas.', '%d areas can be filled on the canvas.', comp.slots.length ), comp.slots.length ) ) : null
		);
	}

	/* ------------------------------------------------------------------
	 * Instance: the canvas
	 * ---------------------------------------------------------------- */

	const MountContext = createContext( {} );

	function usePreview( componentId, props ) {
		const [ state, setState ] = useState( { html: null, found: true } );
		const key = componentId + ':' + JSON.stringify( props || {} );
		useEffect( () => {
			if ( ! componentId ) {
				return undefined;
			}
			let live = true;
			const t = setTimeout( () => {
				wp.apiFetch( { path: '/snn/v1/component/preview', method: 'POST', data: { componentId, props: props || {}, post_id: currentPostId() } } )
					.then( ( r ) => live && setState( { html: r.html || '', found: r.found !== false } ) )
					.catch( () => live && setState( { html: '', found: false } ) );
			}, state.html === null ? 0 : 180 );
			return () => {
				live = false;
				clearTimeout( t );
			};
		}, [ key ] );
		return state;
	}

	function InstanceEdit( { attributes, setAttributes, clientId } ) {
		const data = useList();
		const comps = ( data && data.components ) || [];
		const comp = comps.find( ( c ) => c.id === attributes.componentId ) || null;
		const blockProps = useBlockProps( { className: 'snn-component-instance' } );
		const preview = usePreview( attributes.componentId, attributes.props );
		const ref = useRef( null );
		const [ mounts, setMounts ] = useState( {} );
		const inner = useSelect( ( s ) => s( BE ).getBlocks( clientId ), [ clientId ] );
		const innerProps = useInnerBlocksProps( { className: 'snn-component-fills' }, { allowedBlocks: [ 'snn/component-slot' ], templateLock: 'all', renderAppender: false } );

		// The fills: one slot block per slot of the master, its default content copied in when it is missing.
		useEffect( () => {
			if ( ! comp || ! comp.slots ) {
				return;
			}
			const have = {};
			inner.forEach( ( b ) => b.name === 'snn/component-slot' && ( have[ b.attributes.name ] = b ) );
			const missing = comp.slots.filter( ( s ) => ! have[ s.name ] );
			const stale = inner.some( ( b ) => {
				const s = comp.slots.find( ( x ) => x.name === b.attributes.name );
				return s && ( s.label !== b.attributes.label || JSON.stringify( s.allowedBlocks ) !== JSON.stringify( b.attributes.allowedBlocks ) );
			} );
			if ( ! missing.length && ! stale ) {
				return;
			}
			const next = comp.slots.map( ( s ) =>
				have[ s.name ]
					? createBlock( 'snn/component-slot', { name: s.name, label: s.label, allowedBlocks: s.allowedBlocks }, have[ s.name ].innerBlocks.map( ( b ) => wp.blocks.cloneBlock( b ) ) )
					: createBlock( 'snn/component-slot', { name: s.name, label: s.label, allowedBlocks: s.allowedBlocks }, parse( s.content || '' ) )
			);
			const be = dispatch( BE );
			if ( ! missing.length && be.__unstableMarkNextChangeAsNotPersistent ) {
				be.__unstableMarkNextChangeAsNotPersistent();
			}
			be.replaceInnerBlocks( clientId, next, false );
		}, [ comp, inner.length ] );

		// The slot mount points in the picture, found again each time the picture changes.
		useLayoutEffect( () => {
			const el = ref.current;
			if ( ! el ) {
				return;
			}
			const found = {};
			el.querySelectorAll( '[data-snn-slot]' ).forEach( ( m ) => ( found[ m.getAttribute( 'data-snn-slot' ) ] = m ) );
			setMounts( found );
		}, [ preview.html ] );

		if ( ! attributes.componentId ) {
			return h( 'div', blockProps, h( Chooser, { comps, loading: ! data, onPick: ( id ) => setAttributes( { componentId: id } ) } ) );
		}
		const missing = data && ! comp;
		return h(
			MountContext.Provider,
			{ value: mounts },
			h(
				'div',
				blockProps,
				comp ? h( InspectorControls, null, h( InstanceInspector, { comp, attributes, setAttributes, clientId } ) ) : null,
				missing || ! preview.found
					? h( Notice, { status: 'warning', isDismissible: false }, __( 'This component was deleted or is not published. It shows nothing on the site.', 'snn' ) )
					: preview.html === null
						? h( 'div', { className: 'snn-component-loading' }, h( Spinner ) )
						: h( 'div', {
								ref,
								className: 'snn-component-preview',
								onClickCapture: ( e ) => {
									// A link in the picture does nothing here; a click outside a slot selects the instance.
									if ( e.target.closest && ! e.target.closest( '.snn-slot-mount' ) ) {
										e.preventDefault();
									}
								},
								dangerouslySetInnerHTML: { __html: preview.html },
						  } ),
				h( 'div', innerProps )
			)
		);
	}

	function Chooser( { comps, loading, onPick } ) {
		const [ id, setId ] = useState( '' );
		return h(
			Placeholder,
			{ icon: 'screenoptions', label: __( 'Component', 'snn' ), instructions: __( 'Choose the component to place here.', 'snn' ) },
			loading
				? h( Spinner )
				: comps.length
					? h(
							'div',
							{ className: 'snn-component-chooser' },
							h( SelectControl, { __nextHasNoMarginBottom: true, label: __( 'Component', 'snn' ), hideLabelFromVision: true, value: id, options: [ { value: '', label: __( 'Choose…', 'snn' ) } ].concat( comps.filter( ( c ) => c.id !== currentPostId() ).map( ( c ) => ( { value: String( c.id ), label: c.title } ) ) ), onChange: setId } ),
							h( Button, { variant: 'primary', disabled: ! id, onClick: () => onPick( parseInt( id, 10 ) ) }, __( 'Insert', 'snn' ) )
					  )
					: h( 'p', null, __( 'No components yet.', 'snn' ) ),
			canMasters() ? h( Button, { variant: 'link', href: DATA.newUrl, target: '_blank' }, __( 'Create a component', 'snn' ) ) : null
		);
	}

	/* ------------------------------------------------------------------
	 * Slots
	 * ---------------------------------------------------------------- */

	function SlotEdit( props ) {
		const parentName = useSelect( ( s ) => {
			const root = s( BE ).getBlockRootClientId( props.clientId );
			return root ? s( BE ).getBlockName( root ) : '';
		}, [ props.clientId ] );
		return parentName === 'snn/component' ? h( FillEdit, props ) : h( MasterSlotEdit, props );
	}

	function FillEdit( { attributes, clientId } ) {
		const mounts = useContext( MountContext );
		const mount = mounts[ attributes.name ];
		const allowed = attributes.allowedBlocks && attributes.allowedBlocks.length ? attributes.allowedBlocks : undefined;
		const blockProps = useBlockProps( { className: 'snn-slot-fill', 'data-snn-fill': attributes.name } );
		const innerProps = useInnerBlocksProps( blockProps, { allowedBlocks: allowed, templateLock: false, renderAppender: InnerBlocks.ButtonBlockAppender } );
		return mount ? createPortal( h( 'div', innerProps ), mount ) : h( 'div', { ...innerProps, hidden: true } );
	}

	function MasterSlotEdit( { attributes, setAttributes } ) {
		const allowed = attributes.allowedBlocks && attributes.allowedBlocks.length ? attributes.allowedBlocks : undefined;
		const blockProps = useBlockProps( { className: 'snn-slot-master' } );
		const innerProps = useInnerBlocksProps( { className: 'snn-slot-master-inner' }, { allowedBlocks: allowed, templateLock: false } );
		const types = ( wp.blocks.getBlockTypes() || [] ).filter( ( t ) => /^snn\//.test( t.name ) && t.name !== 'snn/component-slot' );
		return h(
			'div',
			blockProps,
			h( 'div', { className: 'snn-slot-badge' }, __( 'Slot', 'snn' ) + ': ' + ( attributes.label || attributes.name ) ),
			h( 'div', innerProps ),
			h(
				InspectorControls,
				null,
				h(
					'div',
					{ className: 'snn-panel snn-slot-panel' },
					h( 'p', { className: 'snn-hint' }, __( 'An area the client fills on each instance. What is inside it here is the default content.', 'snn' ) ),
					h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Name', 'snn' ), value: attributes.name, onChange: ( v ) => setAttributes( { name: v.toLowerCase().replace( /[^a-z0-9_-]/g, '' ) || 'content' } ) } ),
					h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Label for the client', 'snn' ), value: attributes.label, onChange: ( v ) => setAttributes( { label: v } ) } ),
					h( 'span', { className: 'snn-mini-label' }, __( 'Allowed blocks (none checked: any)', 'snn' ) ),
					types.map( ( t ) =>
						h( CheckboxControl, {
							__nextHasNoMarginBottom: true,
							key: t.name,
							label: t.title,
							checked: ( attributes.allowedBlocks || [] ).indexOf( t.name ) !== -1,
							onChange: ( on ) => setAttributes( { allowedBlocks: on ? ( attributes.allowedBlocks || [] ).concat( t.name ) : ( attributes.allowedBlocks || [] ).filter( ( n ) => n !== t.name ) } ),
						} )
					)
				)
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Convert the selection to a component (admins)
	 * ---------------------------------------------------------------- */

	function ConvertModal( { clientIds, onClose } ) {
		const [ title, setTitle ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const make = () => {
			const blocks = select( BE ).getBlocksByClientId( clientIds ).filter( Boolean );
			setBusy( true );
			wp.apiFetch( { path: '/wp/v2/snn-components', method: 'POST', data: { title: title || __( 'Component', 'snn' ), status: 'publish', content: serialize( withNodes( blocks ) ) } } )
				.then( ( post ) => {
					dispatch( BE ).replaceBlocks( clientIds, createBlock( 'snn/component', { componentId: post.id } ) );
					loadList( true );
					dispatch( 'core/notices' ).createSuccessNotice( sprintf( __( 'Component “%s” created. Edit its master to choose what clients may change.', 'snn' ), post.title && post.title.raw ? post.title.raw : title ), { type: 'snackbar' } );
					onClose();
				} )
				.catch( ( e ) => {
					setBusy( false );
					dispatch( 'core/notices' ).createErrorNotice( ( e && e.message ) || __( 'Could not create the component.', 'snn' ), { type: 'snackbar' } );
				} );
		};
		return h(
			Modal,
			{ title: __( 'Create component', 'snn' ), onRequestClose: onClose, size: 'small' },
			h( TextControl, { __nextHasNoMarginBottom: true, label: __( 'Name', 'snn' ), value: title, onChange: setTitle, autoFocus: true, onKeyDown: ( e ) => e.key === 'Enter' && title && make() } ),
			h( 'p', { className: 'snn-hint' }, __( 'The selected blocks become the master. An instance takes their place.', 'snn' ) ),
			h( 'div', { className: 'snn-modal-actions' }, h( Button, { variant: 'tertiary', onClick: onClose }, __( 'Cancel', 'snn' ) ), h( Button, { variant: 'primary', isBusy: busy, disabled: busy || ! title.trim(), onClick: make }, __( 'Create', 'snn' ) ) )
		);
	}

	function ConvertMenu() {
		const [ ids, setIds ] = useState( null );
		const Fill = wp.blockEditor.BlockSettingsMenuControls;
		if ( ! Fill || ! canMasters() || isMaster() ) {
			return null;
		}
		return h(
			Fragment,
			null,
			h( Fill, null, ( { selectedClientIds, onClose } ) => {
				const names = select( BE ).getBlockNamesByClientId( selectedClientIds );
				if ( ! names.length || names.some( ( n ) => ! /^snn\//.test( n ) || n === 'snn/component' || n === 'snn/component-slot' ) ) {
					return null;
				}
				return h( MenuItem, { icon: 'screenoptions', onClick: () => { setIds( selectedClientIds ); onClose(); } }, __( 'Create component', 'snn' ) );
			} ),
			ids ? h( ConvertModal, { clientIds: ids, onClose: () => setIds( null ) } ) : null
		);
	}

	/* ------------------------------------------------------------------
	 * Registration
	 * ---------------------------------------------------------------- */

	registerBlockType( 'snn/component', {
		apiVersion: 3,
		title: __( 'Component', 'snn' ),
		description: __( 'A reusable component: change only what its master exposes.', 'snn' ),
		category: 'design',
		icon: 'screenoptions',
		attributes: { componentId: { type: 'number', default: 0 }, props: { type: 'object', default: {} }, htmlId: { type: 'string', default: '' }, snnNodeId: { type: 'string', default: '' } },
		supports: { html: false, className: false, customClassName: false, reusable: false },
		edit: InstanceEdit,
		save: () => h( InnerBlocks.Content ),
	} );

	registerBlockType( 'snn/component-slot', {
		apiVersion: 3,
		title: __( 'Component slot', 'snn' ),
		description: __( 'An area of a component that clients fill.', 'snn' ),
		category: 'design',
		icon: 'insert',
		attributes: { name: { type: 'string', default: 'content' }, label: { type: 'string', default: '' }, allowedBlocks: { type: 'array', default: [] }, htmlId: { type: 'string', default: '' } },
		supports: { html: false, className: false, customClassName: false, reusable: false, inserter: isMaster() },
		edit: SlotEdit,
		save: () => h( InnerBlocks.Content ),
	} );

	// The master's toolbar button, on every SNN block's toolbar.
	if ( isMaster() ) {
		wp.hooks.addFilter( 'editor.BlockEdit', 'snn/component-bind', ( BlockEdit ) => ( props ) =>
			h( Fragment, null, h( BlockEdit, props ), props.isSelected ? h( ToolbarBind, { clientId: props.clientId } ) : null )
		);
	}

	if ( wp.plugins && wp.plugins.registerPlugin ) {
		const DocPanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
		if ( isMaster() && DocPanel ) {
			wp.plugins.registerPlugin( 'snn-component-properties', {
				render: () => h( DocPanel, { name: 'snn-component-properties', title: __( 'Component properties', 'snn' ), className: 'snn-component-doc-panel', initialOpen: true }, h( PropertiesPanel ) ),
			} );
			watchNodes();
			// Open the properties panel by default.
			setTimeout( () => {
				try {
					const ed = dispatch( 'core/editor' );
					if ( ed.toggleEditorPanelOpened && ! select( 'core/editor' ).isEditorPanelOpened( 'snn-component-properties/snn-component-properties' ) ) {
						ed.toggleEditorPanelOpened( 'snn-component-properties/snn-component-properties' );
					}
				} catch ( e ) {}
			}, 0 );
		}
		wp.plugins.registerPlugin( 'snn-component-convert', { render: ConvertMenu } );
	}

	// The list is read early, so the inserter offers each component by name.
	if ( window.wp && wp.apiFetch ) {
		setTimeout( () => loadList(), 0 );
	}

	snn.components = { loadList, kindOf, pickerGroups, pathLabel, bind, readProps, writeProps };
} )( window.wp );

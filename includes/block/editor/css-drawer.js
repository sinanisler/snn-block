/**
 * SNN block editor: the code drawer. A wide code editor docked under the canvas (the canvas stays in view, so every
 * change shows at once), or full screen. Three tabs:
 *
 *   Block   The CSS the Style tab's CSS group edits right now: the block (per view), its active class or its state.
 *           The group hands its text in with snn.cssDrawer.bind(); the drawer writes through the same setter.
 *   Page    The page's CSS (post meta _snn_page_css, saved with the post; features/custom-css.php).
 *   Global  The site's CSS (option snn_global_css, the core root/site entity, saved with Save).
 *   HTML / CSS / JS  With a Code block selected: its three code fields (code, cssCode, jsCode), each in the editor
 *           WordPress gives that language (snn.data.blocks.code.editors). The ⤢ of each field opens its tab.
 *
 * The view buttons set the editor's view (Desktop, Tablet, Mobile), as the top bar does: the Block tab then edits that
 * view's CSS. Page and global CSS are drawn into the canvas while they are edited.
 *
 * Open: the ⤢ button of the CSS group, or Ctrl+Shift+E (Cmd+Shift+E). Esc: full screen → docked → closed.
 */
( function ( wp ) {
	const { createElement: h, useEffect, useRef, useState, createPortal } = wp.element;
	const { useSelect, useDispatch } = wp.data;
	const { __ } = wp.i18n;

	/* ------------------------------------------------------------------
	 * The store: open state and the Style tab's binding, with subscribers
	 * ---------------------------------------------------------------- */

	const listeners = new Set();
	const state = { open: false, tab: 'block', binding: null };
	const emit = () => listeners.forEach( ( fn ) => fn() );

	snn.cssDrawer = {
		open( tab ) {
			state.open = true;
			state.tab = tab || state.tab;
			emit();
		},
		close() {
			state.open = false;
			// A binding the drawer was opened for (a class of the Class Manager) ends with the drawer.
			if ( state.binding && state.binding.sticky ) {
				state.binding = null;
			}
			emit();
		},
		toggle( tab ) {
			if ( state.open && ( ! tab || tab === state.tab ) ) {
				this.close();
			} else {
				this.open( tab );
			}
		},
		bind( binding ) {
			// While the drawer edits a class from the Class Manager, the Style tab's CSS group does not take it over.
			if ( state.open && state.binding && state.binding.sticky && ! binding.sticky ) {
				return;
			}
			state.binding = binding;
			if ( state.open ) {
				emit();
			}
		},
		unbind( id ) {
			if ( state.binding && state.binding.id === id && ! state.binding.sticky ) {
				state.binding = null;
				if ( state.open ) {
					emit();
				}
			}
		},
		isOpen: () => state.open,
	};

	function useDrawer() {
		const [ , force ] = useState( 0 );
		useEffect( () => {
			const fn = () => force( ( n ) => n + 1 );
			listeners.add( fn );
			return () => listeners.delete( fn );
		}, [] );
		return state;
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	const STORE_KEY = 'snn-css-drawer';
	function remembered() {
		try {
			return JSON.parse( window.localStorage.getItem( STORE_KEY ) ) || {};
		} catch ( e ) {
			return {};
		}
	}
	function remember( v ) {
		try {
			window.localStorage.setItem( STORE_KEY, JSON.stringify( Object.assign( remembered(), v ) ) );
		} catch ( e ) {}
	}

	/** The document of the editor canvas (the iframe's, or the page's when the canvas is not an iframe). */
	function canvasDoc() {
		const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		try {
			return frame ? frame.contentDocument : document;
		} catch ( e ) {
			return null;
		}
	}

	/** Writes a style element into the canvas (id), or removes it when css is null. */
	function liveStyle( id, css ) {
		const doc = canvasDoc();
		if ( ! doc || ! doc.head ) {
			return;
		}
		let el = doc.getElementById( id );
		if ( css === null ) {
			if ( el ) {
				el.remove();
			}
			return;
		}
		if ( ! el ) {
			el = doc.createElement( 'style' );
			el.id = id;
			doc.head.appendChild( el );
		}
		// A stylesheet cannot be closed early from inside the CSS text.
		el.textContent = snn.panel.cleanCss( css );
	}

	/** The area the docked drawer covers: under the canvas column (between the list view and the sidebar). */
	function dockBox() {
		const col = document.querySelector( '.interface-interface-skeleton__content' );
		if ( ! col ) {
			return { left: 0, right: 0, bottom: 0 };
		}
		const r = col.getBoundingClientRect();
		return { left: Math.max( 0, r.left ), right: Math.max( 0, window.innerWidth - r.right ), bottom: Math.max( 0, window.innerHeight - r.bottom ), max: r.height };
	}

	/** The Code block's fields, as drawer tabs. */
	const CODE_FIELDS = [
		{ tab: 'code-html', key: 'code', mode: 'html', label: 'HTML', hint: __( 'Printed as written, inside the block.', 'snn' ) },
		{ tab: 'code-css', key: 'cssCode', mode: 'css', label: 'CSS', hint: __( 'Plain CSS for the code, printed as written.', 'snn' ) },
		{ tab: 'code-js', key: 'jsCode', mode: 'js', label: 'JS', hint: __( 'Runs on the front end only.', 'snn' ) },
	];

	const VIEWS = [
		{ value: 'Desktop', label: __( 'Desktop', 'snn' ) },
		{ value: 'Tablet', label: __( 'Tablet', 'snn' ) },
		{ value: 'Mobile', label: __( 'Mobile', 'snn' ) },
	];

	/* ------------------------------------------------------------------
	 * The drawer
	 * ---------------------------------------------------------------- */

	function Drawer() {
		const s = useDrawer();
		const saved = remembered();
		const [ full, setFull ] = useState( !! saved.full );
		const [ height, setHeight ] = useState( saved.height || 320 );
		const [ box, setBox ] = useState( dockBox );
		const root = useRef( null );

		const { device, pageCss, globalCss, postId, block } = useSelect( ( select ) => {
			const ed = select( 'core/editor' );
			const sel = select( 'core/block-editor' ).getSelectedBlock();
			const meta = ( ed.getEditedPostAttribute && ed.getEditedPostAttribute( 'meta' ) ) || {};
			const site = select( 'core' ).getEditedEntityRecord( 'root', 'site' ) || {};
			return {
				device: ( ed.getDeviceType && ed.getDeviceType() ) || 'Desktop',
				pageCss: typeof meta._snn_page_css === 'string' ? meta._snn_page_css : null,
				globalCss: typeof site.snn_global_css === 'string' ? site.snn_global_css : null,
				postId: ed.getCurrentPostId && ed.getCurrentPostId(),
				block: sel && /^snn\//.test( sel.name ) ? sel : null,
			};
		}, [] );
		const { editPost, setDeviceType } = useDispatch( 'core/editor' );
		const { editEntityRecord } = useDispatch( 'core' );
		const { updateBlockAttributes } = useDispatch( 'core/block-editor' );

		// The docked box follows the window and the panels (list view or sidebar opened or closed).
		useEffect( () => {
			if ( ! s.open ) {
				return undefined;
			}
			const update = () => setBox( dockBox() );
			update();
			window.addEventListener( 'resize', update );
			const timer = window.setInterval( update, 800 );
			return () => {
				window.removeEventListener( 'resize', update );
				window.clearInterval( timer );
			};
		}, [ s.open ] );

		// The page and global CSS, drawn into the canvas while the drawer has them (the saved copies come after save).
		useEffect( () => {
			if ( s.open && pageCss !== null ) {
				liveStyle( 'snn-live-page-css', pageCss );
			}
		}, [ s.open, pageCss ] );
		useEffect( () => {
			if ( s.open && globalCss !== null ) {
				liveStyle( 'snn-live-global-css', globalCss );
			}
		}, [ s.open, globalCss ] );

		// Esc inside the drawer: full screen → docked → closed.
		const onKeyDown = ( e ) => {
			if ( e.key !== 'Escape' || ( e.target.closest && e.target.closest( '.CodeMirror-hints' ) ) ) {
				return;
			}
			const cm = e.target.closest && e.target.closest( '.CodeMirror' );
			if ( cm && cm.CodeMirror && cm.CodeMirror.state.completionActive ) {
				return;
			}
			e.stopPropagation();
			if ( full ) {
				setFull( false );
				remember( { full: false } );
			} else {
				snn.cssDrawer.close();
			}
		};

		// Drag the top edge to resize the docked drawer.
		const startResize = ( e ) => {
			e.preventDefault();
			const y0 = e.clientY;
			const h0 = height;
			const max = Math.max( 160, ( box.max || window.innerHeight ) - 40 );
			let last = h0;
			const move = ( ev ) => {
				last = Math.min( max, Math.max( 140, h0 + ( y0 - ev.clientY ) ) );
				setHeight( last );
			};
			const up = () => {
				window.removeEventListener( 'pointermove', move );
				window.removeEventListener( 'pointerup', up );
				remember( { height: last } );
			};
			window.addEventListener( 'pointermove', move );
			window.addEventListener( 'pointerup', up );
		};

		if ( ! s.open ) {
			return null;
		}

		// The Style tab's CSS group, when it is open. Else the selected block's own CSS, per view (no class or state).
		let b = s.binding;
		if ( ! b && block ) {
			const key = { Desktop: 'customCss', Tablet: 'customCssTablet', Mobile: 'customCssMobile' }[ device ] || 'customCss';
			const bp = snn.data.breakpoints || { tablet: 991, mobile: 478 };
			const label = __( 'Block', 'snn' ) + ' · ' + device + ( device !== 'Desktop' ? ' (≤' + bp[ device.toLowerCase() ] + 'px)' : '' );
			const id = block.clientId;
			b = {
				id: 'sel:' + id + ':' + key,
				value: block.attributes[ key ] || '',
				onChange: ( v ) => updateBlockAttributes( id, { [ key ]: v } ),
				label,
				views: true,
				onMove:
					key === 'customCss'
						? () => {
								const r = snn.panel.moveToControls( block.attributes.customCss || '' );
								if ( r.moved.length ) {
									updateBlockAttributes( id, Object.assign( {}, r.attrs, { customCss: r.css } ) );
								}
								wp.data.dispatch( 'core/notices' ).createNotice( 'info', r.moved.length ? __( 'Moved to the Style controls: ', 'snn' ) + r.moved.join( ', ' ) : __( 'Nothing to move: no declaration of a plain %root% { } rule matches a Style control.', 'snn' ), { type: 'snackbar', id: 'snn-css-move' } );
						  }
						: null,
				note: '',
			};
		}
		const isCode = !! ( block && block.name === 'snn/code' );
		const tabs = [
			{ id: 'block', label: b ? b.label : __( 'Block', 'snn' ) },
			{ id: 'page', label: __( 'Page', 'snn' ) },
			{ id: 'global', label: __( 'Global', 'snn' ) },
		].concat( isCode ? CODE_FIELDS.map( ( f ) => ( { id: f.tab, label: f.label, code: true } ) ) : [] );
		const tab = s.tab;
		const codeField = CODE_FIELDS.find( ( f ) => f.tab === tab );
		const editor = ( snn.data && snn.data.controls && snn.data.controls.cssEditor ) || null;

		let body;
		if ( codeField ) {
			const codeEditors = ( ( snn.data.blocks || {} ).code || {} ).editors || {};
			body = isCode
				? h( snn.panel.CssEditor, {
						key: 'code:' + block.clientId + ':' + codeField.key,
						value: block.attributes[ codeField.key ] || '',
						onChange: ( v ) => updateBlockAttributes( block.clientId, { [ codeField.key ]: v } ),
						editor: codeEditors[ codeField.mode ] || null,
						label: __( 'Code block', 'snn' ) + ' · ' + codeField.label,
						starter: false,
						lang: codeField.mode,
						hint: codeField.hint,
						max: 0,
						fill: true,
				  } )
				: h( 'p', { className: 'snn-drawer-empty' }, __( 'Select a Code block: its HTML, CSS and JavaScript show here.', 'snn' ) );
		} else if ( tab === 'block' ) {
			body = b
				? h( snn.panel.CssEditor, {
						key: 'block:' + b.id,
						value: typeof b.read === 'function' ? b.read() : b.value,
						onChange: ( v ) => ( state.binding || b ).onChange( v ),
						editor,
						label: b.label,
						onMove: b.onMove,
						note: b.note,
						hint: b.hint,
						fill: true,
				  } )
				: h( 'p', { className: 'snn-drawer-empty' }, __( 'Select a block and open Style → CSS: its CSS shows here.', 'snn' ) );
		} else if ( tab === 'page' ) {
			body =
				pageCss === null
					? h( 'p', { className: 'snn-drawer-empty' }, __( 'This post type has no page CSS.', 'snn' ) )
					: h( snn.panel.CssEditor, {
							key: 'page:' + postId,
							value: pageCss,
							onChange: ( v ) => editPost( { meta: { _snn_page_css: v } } ),
							editor,
							label: __( 'Page CSS — this page only, saved with the page', 'snn' ),
							starter: false,
							fill: true,
					  } );
		} else {
			body =
				globalCss === null
					? h( 'p', { className: 'snn-drawer-empty' }, __( 'Only administrators can edit the global CSS.', 'snn' ) )
					: h( snn.panel.CssEditor, {
							key: 'global',
							value: globalCss,
							onChange: ( v ) => editEntityRecord( 'root', 'site', undefined, { snn_global_css: v } ),
							editor,
							label: __( 'Global CSS — every page of the site, saved with Save', 'snn' ),
							starter: false,
							fill: true,
					  } );
		}

		const style = full ? {} : { left: box.left + 'px', right: box.right + 'px', bottom: box.bottom + 'px', height: height + 'px' };

		return createPortal(
			h(
				'div',
				{ ref: root, className: 'snn-drawer' + ( full ? ' is-full' : '' ), style, onKeyDown, role: 'dialog', 'aria-label': __( 'Code drawer', 'snn' ) },
				full ? null : h( 'div', { className: 'snn-drawer-grip', onPointerDown: startResize, title: __( 'Drag to resize', 'snn' ) } ),
				h(
					'div',
					{ className: 'snn-drawer-bar' },
					h( 'b', { className: 'snn-drawer-title' }, 'CSS' ),
					h(
						'div',
						{ className: 'snn-drawer-tabs', role: 'tablist' },
						tabs.map( ( t ) =>
							h(
								'button',
								{
									key: t.id,
									type: 'button',
									role: 'tab',
									'aria-selected': tab === t.id,
									className: 'snn-drawer-tab' + ( t.code ? ' is-code' : '' ) + ( tab === t.id ? ' is-on' : '' ),
									onClick: () => snn.cssDrawer.open( t.id ),
								},
								t.label
							)
						)
					),
					h( 'span', { className: 'snn-drawer-space' } ),
					tab === 'block' && b && b.views
						? h(
								'div',
								{ className: 'snn-drawer-views', role: 'group', 'aria-label': __( 'View', 'snn' ) },
								VIEWS.map( ( v ) =>
									h(
										'button',
										{
											key: v.value,
											type: 'button',
											className: 'snn-drawer-view' + ( device === v.value ? ' is-on' : '' ),
											'aria-pressed': device === v.value,
											onClick: () => setDeviceType && setDeviceType( v.value ),
										},
										v.label
									)
								)
						  )
						: null,
					h(
						'button',
						{
							type: 'button',
							className: 'snn-drawer-btn',
							onClick: () => {
								setFull( ! full );
								remember( { full: ! full } );
							},
							title: full ? __( 'Dock under the canvas', 'snn' ) : __( 'Full screen', 'snn' ),
							'aria-label': full ? __( 'Dock under the canvas', 'snn' ) : __( 'Full screen', 'snn' ),
						},
						full ? '▁' : '⤢'
					),
					h( 'button', { type: 'button', className: 'snn-drawer-btn', onClick: () => snn.cssDrawer.close(), title: __( 'Close (Esc)', 'snn' ), 'aria-label': __( 'Close', 'snn' ) }, '✕' )
				),
				h( 'div', { className: 'snn-drawer-body' }, body )
			),
			document.body
		);
	}

	/* ------------------------------------------------------------------
	 * Shortcut: Ctrl+Shift+E (Cmd+Shift+E), in the editor and in the canvas
	 * ---------------------------------------------------------------- */

	function onShortcut( e ) {
		if ( ( e.ctrlKey || e.metaKey ) && e.shiftKey && ! e.altKey && ( e.key === 'E' || e.key === 'e' ) ) {
			e.preventDefault();
			snn.cssDrawer.toggle();
		}
	}
	document.addEventListener( 'keydown', onShortcut, true );
	const hooked = new WeakSet();
	window.setInterval( () => {
		const doc = canvasDoc();
		if ( doc && doc !== document && ! hooked.has( doc ) ) {
			hooked.add( doc );
			doc.addEventListener( 'keydown', onShortcut, true );
		}
	}, 1500 );

	if ( wp.plugins && wp.plugins.registerPlugin ) {
		wp.plugins.registerPlugin( 'snn-css-drawer', { render: Drawer } );
	}
} )( window.wp );

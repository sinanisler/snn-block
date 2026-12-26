/**
 * SNN controls: our own panel controls for the SNN blocks. No WordPress core components.
 *
 *   Switch, SwitchRow   on/off switches (not checkboxes), as Bricks has them
 *   Accordion           a section that opens and closes; disabled sections cannot open
 *   Row                 a compact row: label on the left, control on the right
 *   Select, Segmented   a menu, and a row of icon buttons
 *   TextField           a text or number field with the dynamic data button (lightning) and,
 *                       when given, the variables button; a live preview of the tags
 *
 * Loaded in the block editor (see includes/block/layout-blocks.php). Exposes snn.controls.
 * Uses wp.element only, so it runs on the editor's own React.
 */
( function ( wp ) {
	const { createElement: h, createPortal, Fragment, useState, useEffect, useLayoutEffect, useRef } = wp.element;
	const { __, sprintf } = wp.i18n;

	const data = snn.data.controls || {};
	const dynamic = data.dynamic || { groups: {}, tags: [] };

	/** The MDN page of a CSS property: the "?" after a row's title opens it in a new tab. */
	const MDN_PROPERTY ='https://developer.mozilla.org/en-US/docs/Web/CSS/Reference/Properties/';

	/** The post the editor is on, for the preview. 0 when there is none (the Site Editor). */
	function currentPostId() {
		try {
			const editor = wp.data.select( 'core/editor' );
			return ( editor && editor.getCurrentPostId && editor.getCurrentPostId() ) || 0;
		} catch ( e ) {
			return 0;
		}
	}

	/** The tooltip attributes of a control, for the key of its text (tooltips.js). Empty when there is no key. */
	function tipAttr( key ) {
		return key && snn.tips ? snn.tips.attr( key ) : {};
	}

	/** The types a field cannot take below zero: an arrow key does not step under zero for them. */
	const NON_NEGATIVE = [ 'size', 'sizenone', 'width', 'keywordlength', 'flexnumber', 'percent', 'opacity', 'time' ];

	/** The table's type and options of a setting (empty when the setting is not in the table). */
	function tableSpec( key ) {
		const row = ( snn.data.styleTable || [] ).find( ( r ) => r[ 0 ] === key );
		return row ? { type: row[ 2 ], options: row[ 3 ] || [] } : { type: undefined, options: [] };
	}

	/** A small lightning bolt, the dynamic data mark. */
	function Bolt() {
		return h(
			'svg',
			{ className: 'snn-bolt', viewBox: '0 0 24 24', width: 12, height: 12, 'aria-hidden': 'true', focusable: 'false' },
			h( 'path', { d: 'M13 2 3 14h7l-1 8 10-12h-7z', fill: 'currentColor' } )
		);
	}

	/** A small picture: the media library button of an image field. */
	/** The variables button: braces, the sign of a token (it was a bold V). */
	function VarIcon() {
		return h(
			'svg',
			{ className: 'snn-var-icon', viewBox: '0 0 16 16', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false' },
			h( 'path', { d: 'M5.5 2.5C4 2.5 4 3.5 4 5s-.2 2.5-1.5 3C3.8 8.5 4 9.5 4 11s0 2.5 1.5 2.5M10.5 2.5c1.5 0 1.5 1 1.5 2.5s.2 2.5 1.5 3c-1.3.5-1.5 1.5-1.5 3s0 2.5-1.5 2.5', fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, strokeLinecap: 'round', strokeLinejoin: 'round' } )
		);
	}

	function ImageIcon() {
		return h(
			'svg',
			{ className: 'snn-image-icon', viewBox: '0 0 16 16', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false' },
			h( 'rect', { x: 2.5, y: 3.5, width: 11, height: 9, rx: 1, fill: 'none', stroke: 'currentColor', strokeWidth: 1.4 } ),
			h( 'path', { d: 'M3 11.5l3-3.2 2.4 2.4 1.6-1.6 3 2.4', fill: 'none', stroke: 'currentColor', strokeWidth: 1.4, strokeLinejoin: 'round' } ),
			h( 'circle', { cx: 5.7, cy: 6.2, r: 1, fill: 'currentColor' } )
		);
	}

	/**
	 * The WordPress media library: picks one image and hands its address to onChange as url(...), the form the
	 * background image takes (style-props.php check()). Nothing happens when the media library is not on the page.
	 */
	function pickMedia( onChange ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( { title: __( 'Choose an image', 'snn' ), library: { type: 'image' }, button: { text: __( 'Use this image', 'snn' ) }, multiple: false } );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first();
			const url = picked && picked.toJSON ? picked.toJSON().url : '';
			if ( url ) {
				onChange( 'url(' + url + ')' );
			}
		} );
		frame.open();
	}

	/** The value differs from its default: a small dot, as Bricks marks a stored value. */
	function Dot() {
		return h( 'span', { className: 'snn-dot', 'aria-hidden': 'true' } );
	}

	function Switch( { checked, onChange, label, tip } ) {
		return h(
			'button',
			{
				type: 'button',
				role: 'switch',
				className: 'snn-switch' + ( checked ? ' is-on' : '' ),
				'aria-checked': checked ? 'true' : 'false',
				'aria-label': label,
				'data-snn-tip': tip || undefined,
					onClick: () => onChange( ! checked ),
			},
			h( 'span', { className: 'snn-switch-knob', 'aria-hidden': 'true' } )
		);
	}

	/**
	 * The component bind context (features/components.php, editor/components.js): set by the block panel around its
	 * fields ({ clientId, state, cls, keys }). In a component master a row whose attribute is known shows the bind
	 * button (⛓) beside its label: Row binds its attribute, ViewRow the value of the view and state being edited.
	 */
	const BindContext = wp.element.createContext( null );

	/** The binding path of a row: the attribute, inside the state's layer and the view's values. '' when it has none. */
	function bindPath( ctx, key, device, viewRow ) {
		if ( ! ctx || ctx.cls || ! key || ! ctx.keys || ! ctx.keys[ key ] ) {
			return '';
		}
		const view = viewRow && device ? snn.views.key( device ) : '';
		if ( ctx.state ) {
			return viewRow ? 'states.' + ctx.state + '.' + ( view || 'base' ) + '.' + key : '';
		}
		return view ? 'responsive.' + view + '.' + key : key;
	}

	function BindMark( { bkey, device, viewRow, label } ) {
		const ctx = wp.element.useContext( BindContext );
		const cb = snn.componentBind;
		if ( ! ctx || ! cb || ! cb.active() ) {
			return null;
		}
		const path = bindPath( ctx, bkey, device, viewRow );
		return path ? h( cb.Button, { clientId: ctx.clientId, path, label } ) : null;
	}

	function Row( { label, changed, tip, bindKey, children } ) {
		return h(
			'div',
			{ className: 'snn-row' },
			h( 'span', Object.assign( { className: 'snn-row-label' }, tipAttr( tip ) ), label, changed ? h( Dot ) : null, h( BindMark, { bkey: bindKey !== undefined ? bindKey : tip, label } ) ),
			h( 'div', { className: 'snn-row-control' }, children )
		);
	}

	/** A row with a switch on the right. */
	function SwitchRow( { label, checked, onChange, changed, tip } ) {
		return h(
			Row,
			{ label, changed: changed !== undefined ? changed : checked, tip },
			h( Switch, { checked, onChange, label, tip } )
		);
	}

	/**
	 * A section that opens and closes. When disabled, the header is greyed and cannot open, and
	 * the hint says why (for example: turn on the query loop first).
	 */
	function Accordion( { title, open, onToggle, disabled, changed, tip, planned, note, children } ) {
		const isOpen = !! open && ! disabled;
		return h(
			'div',
			{ className: 'snn-acc' + ( isOpen ? ' is-open' : '' ) + ( disabled ? ' is-disabled' : '' ) },
			h(
				'button',
									{
						type: 'button',
						className: 'snn-acc-head',
						'aria-expanded': isOpen ? 'true' : 'false',
						'aria-disabled': disabled ? 'true' : 'false',
						'data-snn-tip': tip || undefined,
						onClick: () => {
						if ( ! disabled ) {
							onToggle( ! open );
						}
					},
				},
				h(
					'svg',
					{ className: 'snn-chev', viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' },
					h( 'path', { d: isOpen ? 'M4 6l4 4 4-4' : 'M6 4l4 4-4 4' } )
				),
				h(
					'span',
					{ className: 'snn-acc-title' },
					title,
					planned ? h( 'span', { className: 'snn-planned' }, __( 'planned', 'snn' ) ) : null
				),
				changed ? h( Dot ) : null,
				note ? h( 'span', { className: 'snn-note' }, note ) : null
			),
			isOpen ? h( 'div', { className: 'snn-acc-body' }, children ) : null
		);
	}

	function Select( { value, options, onChange, label, tip } ) {
		return h(
			'select',
			{
				className: 'snn-select',
					...tipAttr( tip ),
				value,
				'aria-label': label,
				onChange: ( e ) => onChange( e.target.value ),
			},
			options.map( ( o ) => h( 'option', { key: o.value, value: o.value }, o.label ) )
		);
	}

	/**
	 * A row of icon buttons, one per option. options: { value, label, glyph (an icon element), changed (a small dot on
	 * the button's top right, when the option holds a change) }.
	 */
	function Segmented( { value, options, onChange, label, tip } ) {
		return h(
			'div',
			{ className: 'snn-seg' + ( options.length > 6 ? ' is-many' : '' ), role: 'group', 'aria-label': label },
			options.map( ( o ) =>
				h(
					'button',
					{
						key: o.value,
						type: 'button',
						className: 'snn-seg-btn' + ( o.value === value ? ' is-on' : '' ),
						'aria-pressed': o.value === value ? 'true' : 'false',
						'aria-label': o.label,
						...( o.tip ? tipAttr( o.tip ) : tip ? snn.tips.optionAttr( o.label, tip ) : {} ),
						onClick: () => onChange( o.value ),
					},
					o.glyph || null,
					o.changed ? h( 'span', { className: 'snn-dot snn-seg-dot', 'aria-hidden': 'true' } ) : null
				)
			)
		);
	}

	/** Closes a popover on an outside click or Escape. refs: the field and the popover, which sits in the body. */
	function usePopoverClose( open, refs, close, pop ) {
		useEffect( () => {
			if ( ! open ) {
				return undefined;
			}
			// The control that opened the popover: Escape gives the focus back to it.
			const opener = document.activeElement;
			const box = pop && pop.current ? pop.current : null;
			// Focus moves into the popover when it opens: its search box, else its first item, else its first control.
			if ( box ) {
				const first = box.querySelector( 'input[type="search"]' ) || box.querySelector( '.snn-pop-item' ) || focusables( box )[ 0 ];
				if ( first ) {
					first.focus();
				}
			}
			const onDown = ( e ) => {
				const inside = refs.some( ( r ) => r.current && r.current.contains( e.target ) );
				if ( ! inside ) {
					close();
				}
			};
			const onKey = ( e ) => {
				if ( e.key === 'Escape' ) {
					close();
					if ( opener && opener.isConnected ) {
						opener.focus();
					}
					return;
				}
				if ( ! box ) {
					return;
				}
				// Tab stays inside the popover while it is open: from its last control it goes to its first, and back.
				if ( e.key === 'Tab' ) {
					const list = focusables( box );
					if ( ! list.length ) {
						e.preventDefault();
						return;
					}
					const at = list.indexOf( document.activeElement );
					if ( e.shiftKey ? at <= 0 : at === -1 || at === list.length - 1 ) {
						e.preventDefault();
						list[ e.shiftKey ? list.length - 1 : 0 ].focus();
					}
					return;
				}
				// The arrow keys move between the search box and the items.
				if ( ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) && box.contains( document.activeElement ) && document.activeElement.matches( '.snn-pop-item, input[type="search"]' ) ) {
					const items = Array.from( box.querySelectorAll( 'input[type="search"], .snn-pop-item' ) ).filter( isShown );
					const next = items[ items.indexOf( document.activeElement ) + ( e.key === 'ArrowDown' ? 1 : -1 ) ];
					if ( next ) {
						e.preventDefault();
						next.focus();
					}
				}
			};
			document.addEventListener( 'mousedown', onDown );
			document.addEventListener( 'keydown', onKey );
			return () => {
				document.removeEventListener( 'mousedown', onDown );
				document.removeEventListener( 'keydown', onKey );
			};
		}, [ open ] );
	}

	/** True when a node is drawn (a closed details part has no boxes). */
	function isShown( el ) {
		return el.getClientRects().length > 0;
	}

	/** The controls under a node that take the keyboard, in order, and are drawn. */
	function focusables( root ) {
		return Array.from( root.querySelectorAll( 'input, button, select, textarea, a[href], summary, [tabindex]' ) ).filter(
			( el ) => ! el.disabled && el.type !== 'hidden' && isShown( el )
		);
	}

	const POP_GAP = 4; // the space between a field and its popover
	const POP_EDGE = 8; // the least space kept between a popover and the window's edge
	const POP_MAX = 320; // the tallest a popover grows; its list scrolls beyond that

	/**
	 * Places a popover (a fixed box, see controls.css) under its field, with its right edge on the field's right edge.
	 * When there is no room below, it opens above the field. It moves in from the window's edges when it would
	 * stick out, so it always fits the window and the sidebar's overflow cannot cut it off.
	 */
	function placePop( anchor, pop ) {
		const a = anchor.getBoundingClientRect();
		const vw = document.documentElement.clientWidth;
		const vh = window.innerHeight;
		const width = pop.offsetWidth;
		const left = Math.max( POP_EDGE, Math.min( a.right - width, vw - width - POP_EDGE ) );
		// The top limit is under the WordPress admin bar and the editor's header, which paint over a popover.
		const topLimit = popTopLimit() + POP_EDGE;
		const below = vh - POP_EDGE - ( a.bottom + POP_GAP );
		const above = a.top - POP_GAP - topLimit;
		pop.style.left = left + 'px';
		pop.style.right = 'auto';
		if ( below >= 160 || below >= above ) {
			pop.style.top = a.bottom + POP_GAP + 'px';
			pop.style.bottom = 'auto';
			pop.style.maxHeight = Math.max( 80, Math.min( POP_MAX, below ) ) + 'px';
		} else {
			pop.style.top = 'auto';
			pop.style.bottom = vh - a.top + POP_GAP + 'px';
			pop.style.maxHeight = Math.max( 80, Math.min( POP_MAX, above ) ) + 'px';
		}
	}

	/** The bottom of the WordPress admin bar (0 when it is not shown): a popover stays below it. */
	function popTopLimit() {
		const bar = document.getElementById( 'wpadminbar' );
		return bar ? bar.getBoundingClientRect().bottom : 0;
	}

	/** A popover is drawn in the body, not inside the panel: the sidebar's header and the editor's header cannot cover it. */
	function inBody( node ) {
		return createPortal( node, document.body );
	}

	/** Places the open popover when it opens, and again on every scroll or resize, so it stays with its field. */
	function usePopPlacement( open, anchor, pop ) {
		useLayoutEffect( () => {
			if ( ! open ) {
				return undefined;
			}
			const place = () => {
				if ( anchor.current && pop.current ) {
					placePop( anchor.current, pop.current );
				}
			};
			place();
			window.addEventListener( 'resize', place );
			document.addEventListener( 'scroll', place, true );
			return () => {
				window.removeEventListener( 'resize', place );
				document.removeEventListener( 'scroll', place, true );
			};
		}, [ open ] );
	}

	const NOTHING = { text: '', notes: [] };

	/** What a value with tags gives, from the server: text, notes on tags and options there are not, and of: the value it belongs to (while the server works, an older one). */
	function usePreview( text ) {
		const [ out, setOut ] = useState( NOTHING );
		useEffect( () => {
			if ( ! text || text.indexOf( '{' ) === -1 ) {
				setOut( NOTHING );
				return undefined;
			}
			let live = true;
			const timer = setTimeout( () => {
				wp.apiFetch( {
					path: '/snn/v1/dynamic-data/preview',
					method: 'POST',
					data: { text, post_id: currentPostId() },
				} )
					.then( ( r ) => {
						if ( live ) {
							setOut( { text: r && typeof r.text === 'string' ? r.text : '', notes: ( r && r.notes ) || [], of: text } );
						}
					} )
					.catch( () => {
						if ( live ) {
							setOut( NOTHING );
						}
					} );
			}, 350 );
			return () => {
				live = false;
				clearTimeout( timer );
			};
		}, [ text ] );
		return out;
	}

	/** The list of dynamic data tags. Click one to insert it at the cursor. */
	function TagPicker( { onPick, onClose, popRef } ) {
		const [ query, setQuery ] = useState( '' );
		const [ chosen, setChosen ] = useState( null ); // The tag whose options are open.
		const needle = query.trim().toLowerCase();
		const tags = dynamic.tags.filter(
			( t ) => ! needle || t.key.indexOf( needle ) !== -1 || ( t.name && t.name.indexOf( needle ) !== -1 ) || t.label.toLowerCase().indexOf( needle ) !== -1
		);
		return h(
			'div',
			{ className: 'snn-pop snn-panel snn-tag-pop' + ( chosen ? ' has-options' : '' ), ref: popRef, role: 'dialog', 'aria-label': __( 'Dynamic data', 'snn' ) },
			chosen ? h( window.snn.tagOptions.TagOptions, { tag: chosen, usePreview, onBack: () => setChosen( null ), onInsert: ( text ) => { onPick( text ); onClose(); } } ) : null,
			chosen ? null : h( 'input', {
				type: 'search',
				className: 'snn-input snn-pop-search',
				placeholder: __( 'Search dynamic data', 'snn' ),
					...tipAttr( 'dynamicSearch' ),
				value: query,
				autoFocus: true,
				onChange: ( e ) => setQuery( e.target.value ),
			} ),
			h(
				'div',
				{ className: 'snn-pop-list', hidden: !! chosen },
				Object.keys( dynamic.groups ).map( ( group ) => {
					const items = tags.filter( ( t ) => t.group === group );
					if ( ! items.length ) {
						return null;
					}
					return h(
						Fragment,
						{ key: group },
						h( 'div', { className: 'snn-pop-group' }, dynamic.groups[ group ] ),
						items.map( ( t ) =>
							h( 'div', { key: t.key, className: 'snn-pop-tag' }, h(
								'button',
								{
										'data-snn-tip-name': t.label,
										'data-snn-tip-text': t.hint || __( 'Inserts this tag at the cursor.', 'snn' ),
									type: 'button',
									className: 'snn-pop-item',
									onClick: () => {
										onPick( '{' + t.key + '}' );
										onClose();
									},
								},
								h( 'span', { className: 'snn-pop-label' }, t.label ),
								h( 'code', null, '{' + t.key + '}' ),
								t.hint ? h( 'span', { className: 'snn-pop-hint' }, t.hint ) : null
							),
							h( 'button', { type: 'button', className: 'snn-pop-more', 'aria-label': __( 'Options', 'snn' ) + ': ' + t.label, title: __( 'Options', 'snn' ), onClick: () => setChosen( t ) }, h( 'svg', { viewBox: '0 0 16 16', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false', fill: 'none', stroke: 'currentColor', strokeWidth: 1.5 }, h( 'path', { d: 'M1 5h8M13 5h2M1 11h2M7 11h8M11 3v4M5 9v4' } ) ) ),
							// A date in ready formats, or another part of the value.
							t.formats && t.formats.length ? h( 'div', { className: 'snn-pop-formats' }, t.formats.map( ( f ) => h( 'button', { key: f[ 0 ], type: 'button', title: '{' + f[ 0 ] + '}', onClick: () => { onPick( '{' + f[ 0 ] + '}' ); onClose(); } }, f[ 1 ] ) ) ) : null
							)
						)
					);
				} ),
				tags.length === 0 ? h( 'div', { className: 'snn-pop-empty' }, __( 'No match.', 'snn' ) ) : null
			)
		);
	}

	/**
	 * Variables: the theme's presets. Click one to use it as the value. The groups of the field's kind
	 * ('color' or 'size') come first. The other kind sits in a closed section at the bottom, so an
	 * exact name can still be found and clicked.
	 */
	function VariablePicker( { groups, kind, onPick, popRef } ) {
		// Every field sees every variable; only the order follows the field (window.snn.varOrder, var-order.js), the same
		// rule as the Global styles window.
		const same = window.snn.varOrder ? window.snn.varOrder( groups, kind ) : groups;
		const group = ( g ) =>
			h(
				Fragment,
				{ key: g.key },
				h( 'div', { className: 'snn-pop-group' }, g.label ),
				g.items.map( ( it ) =>
					h(
						'button',
						{ key: it.value, type: 'button', className: 'snn-pop-item', onClick: () => onPick( it.value ), 'data-snn-tip-name': '--' + it.label, 'data-snn-tip-text': __( 'Click to use this variable.', 'snn' ) },
						it.color ? h( 'span', { className: 'snn-swatch', style: { background: it.color }, 'aria-hidden': 'true' } ) : null,
						h( 'span', { className: 'snn-pop-label' }, it.label ),
						h( 'code', null, it.value )
					)
				)
			);
		return h(
			'div',
			{ className: 'snn-pop snn-panel snn-var-pop', ref: popRef, role: 'dialog', 'aria-label': __( 'Variables', 'snn' ) },
			h(
				'div',
				{ className: 'snn-pop-list' },
				same.map( group ),
				groups.length === 0 ? h( 'div', { className: 'snn-pop-empty' }, __( 'No variables yet.', 'snn' ) ) : null
			)
		);
	}

	/**
	 * The colour a value stands for: a colour as typed, or the colour of a variable from the list. An expression with
	 * variables inside (color-mix(), oklch(from var(--x) ...)) gets each known variable's colour, so the swatch can paint
	 * it here (the variables live in the canvas, not in this window). Empty when none.
	 */
	function colourOf( value, variables ) {
		const v = String( value || '' ).trim();
		if ( v.indexOf( 'var(' ) !== 0 || /^var\([^()]*\)./.test( v ) ) {
			if ( v.indexOf( 'var(' ) === -1 ) {
				return v;
			}
			const known = {};
			( variables || [] ).forEach( ( g ) => g.items.forEach( ( it ) => {
				if ( it.color ) {
					known[ it.value ] = it.color;
				}
			} ) );
			return v.replace( /var\(\s*--[\w-]+\s*\)/g, ( m ) => known[ m.replace( /\s+/g, '' ) ] || m );
		}
		let found = '';
		( variables || [] ).forEach( ( g ) =>
			g.items.forEach( ( it ) => {
				if ( it.value === v && it.color ) {
					found = it.color;
				}
			} )
		);
		return found;
	}

	/** The swatch's checkerboard, under the colour, so a transparent colour shows as transparent. */
	const SWATCH_CHECKER = 'conic-gradient(#d8d8d8 25%, #ffffff 0 50%, #d8d8d8 0 75%, #ffffff 0)';

	/**
	 * The swatch at the start of a colour field. A click opens the theme's one color popover (color-picker.js): the
	 * site's color variables first, and Custom (area, hue, opacity, eyedropper, HEX / RGB / HSL) one click away. The V
	 * button of a colour field opens the same popover (opener). The popover sends at most one change per frame while
	 * dragging; the swatch follows at once.
	 */
	function ColourSwatch( { value, placeholder, variables, label, onChange, opener } ) {
		const stored = colourOf( value, variables );
		const inherited = ! stored ? colourOf( placeholder, variables ) : '';
		// The colour the picker moved to that the block has not shown yet. Null when the block's colour is shown.
		const [ picked, setPicked ] = useState( null );
		const [ open, setOpen ] = useState( false );
		const shown = picked !== null ? picked : ( stored || inherited );
		const button = useRef( null );
		const write = useRef( onChange );
		write.current = onChange;
		const now = useRef( value );
		now.current = value;

		useEffect( () => {
			if ( picked !== null && stored.toLowerCase() === picked.toLowerCase() ) {
				setPicked( null );
			}
		}, [ picked, stored ] );

		const anchorOf = () => ( button.current ? button.current.closest( '.snn-input-wrap' ) || button.current : null );
		const toggle = ( tab ) => {
			const cp = window.snn.colorPicker;
			const anchor = anchorOf();
			if ( ! cp || ! anchor ) {
				return;
			}
			if ( cp.isOpenFor( anchor ) ) {
				cp.close();
				return;
			}
			const groups = window.snn.varOrder ? window.snn.varOrder( variables || [], 'color' ) : variables || [];
			cp.open( {
				anchor,
				value: String( now.current || '' ).trim(),
				groups,
				tab,
				label,
				onInput: ( v ) => {
					setPicked( colourOf( v, variables ) || v );
					write.current( v );
				},
				onChange: ( v ) => {
					setPicked( colourOf( v, variables ) || v );
					write.current( v );
				},
				onClose: () => setOpen( false ),
			} );
			setOpen( true );
		};
		if ( opener ) {
			opener.current = toggle;
		}
		// Removed or deselected while open: close the popover (it writes the last colour).
		useEffect( () => () => {
			const cp = window.snn.colorPicker;
			const anchor = anchorOf();
			if ( cp && anchor && cp.isOpenFor( anchor ) ) {
				cp.close();
			}
		}, [] );

		const face = shown || 'transparent';
		return h(
			'button',
			{
				type: 'button',
				ref: button,
				className: 'snn-swatch-btn',
				'aria-haspopup': 'dialog',
				'aria-expanded': open ? 'true' : 'false',
				'aria-label': label,
				...tipAttr( 'swatch' ),
				onClick: () => toggle(),
			},
			h( 'span', { className: 'snn-swatch', style: { backgroundImage: 'linear-gradient(' + face + ', ' + face + '), ' + SWATCH_CHECKER, backgroundSize: '100% 100%, 8px 8px' }, 'aria-hidden': 'true' } )
		);
	}

	/**
	 * A text or number field. variables: the variable groups it may use (optional). The
	 * lightning opens the dynamic data list; the field then keeps the tag as typed and shows
	 * what it resolves to under the field. swatch: a colour field, with its colour at the start.
	 */
	/** The address inside an image value: url(...) or a plain https:// or / address. '' for anything else. */
	function imageAddress( value ) {
		const v = String( value || '' ).trim();
		const m = /^url\(\s*["']?([^"'()\s]+)["']?\s*\)$/.exec( v );
		const src = m ? m[ 1 ] : v;
		return /^(https?:\/\/|\/)[^\s"'<>]+$/.test( src ) ? src : '';
	}

	/**
	 * The preview of an image field: a thumbnail of the chosen image, so the author sees what is set. Click it to choose
	 * another from the media library (the row's Reset clears it). An inherited image (Tablet, Mobile, a class) shows faded. A value
	 * that is a dynamic tag shows its filled-in image when the preview gives one.
	 */
	function ImagePreview( { value, resolved, inherited, onPick, onClear } ) {
		const own = imageAddress( value ) || imageAddress( resolved );
		const src = own || imageAddress( inherited );
		const [ broken, setBroken ] = useState( false );
		useEffect( () => setBroken( false ), [ src ] );
		if ( ! src ) {
			return null;
		}
		const name = decodeURIComponent( src.split( '/' ).pop().split( '?' )[ 0 ] || '' );
		return h(
			'div',
			{ className: 'snn-img-preview' + ( own ? '' : ' is-inherited' ) },
			h(
				'button',
				{ type: 'button', className: 'snn-img-thumb', onClick: onPick, title: __( 'Choose another image', 'snn' ), 'aria-label': __( 'Choose another image', 'snn' ) },
				broken ? h( 'span', { className: 'snn-img-broken' }, __( 'Image not found', 'snn' ) ) : h( 'img', { src, alt: '', loading: 'lazy', onError: () => setBroken( true ) } )
			),
			h(
				'div',
				{ className: 'snn-img-meta' },
				h( 'span', { className: 'snn-img-name', title: src }, name ),
				own ? null : h( 'span', { className: 'snn-img-note' }, __( 'Inherited', 'snn' ) ),
				own && onClear ? h( 'button', { type: 'button', className: 'snn-img-clear', onClick: onClear }, __( 'Remove', 'snn' ) ) : null
			)
		);
	}

	/** The types whose number can be dragged (see Scrub), and the unit a drag starts with where a bare number has none. */
	const SCRUB = [ 'size', 'sizenone', 'width', 'length', 'margin', 'lengthauto', 'lengthnormal', 'keywordlength', 'lineheight', 'integer', 'order', 'flexnumber', 'number', 'percent', 'percentnumber', 'opacity', 'time' ];

	/**
	 * Drag a number: the unit at the end of the field is a handle. Left and right change the value, and the page follows at
	 * once (one change per frame); Shift moves ten times as fast, Alt a tenth. The whole drag is one undo step. An empty field
	 * starts from the value it shows in grey. A keyboard uses the arrow keys in the field.
	 */
	function Scrub( { current, placeholder, unit, type, onChange } ) {
		const down = ( e ) => {
			if ( e.button ) {
				return;
			}
			const m = /^(-?(?:\d+\.?\d*|\.\d+))([a-z%]*)$/i.exec( String( current || ( /\d/.test( placeholder || '' ) ? placeholder : '' ) || '0' ).trim() );
			if ( ! m ) {
				return;
			}
			e.preventDefault();
			const start = Number( m[ 1 ] );
			const u = m[ 2 ];
			const fine = /^(em|rem|s)$/.test( u ) || ( ! u && ( type === 'lineheight' || type === 'time' || type === 'flexnumber' ) );
			const base = fine ? 0.02 : type === 'number' && Math.abs( start ) <= 3 && ! unit ? 0.01 : 1;
			const x0 = e.clientX;
			const el = e.currentTarget;
			const doc = document.documentElement;
			let frame = 0;
			let next = null;
			let sent = null;
			const send = () => {
				frame = 0;
				if ( next !== null && next !== sent ) {
					sent = next;
					onChange( next );
				}
			};
			const move = ( ev ) => {
				const by = base * ( ev.shiftKey ? 10 : ev.altKey ? 0.1 : 1 );
				let n = start + Math.round( ( ev.clientX - x0 ) / 2 ) * by;
				n = NON_NEGATIVE.indexOf( type ) !== -1 || type === 'percentnumber' || type === 'lineheight' ? Math.max( 0, n ) : n;
				n = type === 'percent' || type === 'opacity' ? Math.min( 100, Math.round( n ) ) : type === 'integer' || type === 'order' ? Math.round( n ) : n;
				next = String( Math.round( n * 1000 ) / 1000 ) + u;
				frame = frame || window.requestAnimationFrame( send );
			};
			const up = () => {
				window.removeEventListener( 'pointermove', move );
				window.removeEventListener( 'pointerup', up );
				window.removeEventListener( 'pointercancel', up );
				doc.classList.remove( 'snn-scrubbing' );
				window.cancelAnimationFrame( frame );
				send();
			};
			try {
				el.setPointerCapture( e.pointerId ); // Over the canvas (an iframe) the moves still come here.
			} catch ( error ) {
				// No capture: the drag works inside the panel.
			}
			doc.classList.add( 'snn-scrubbing' );
			window.addEventListener( 'pointermove', move );
			window.addEventListener( 'pointerup', up );
			window.addEventListener( 'pointercancel', up );
		};
		return h( 'span', { className: 'snn-unit snn-scrub', 'aria-hidden': 'true', title: __( 'Drag left or right. Shift: faster, Alt: finer.', 'snn' ), onPointerDown: down }, unit || h( 'svg', { viewBox: '0 0 16 16', width: 12, height: 12, 'aria-hidden': 'true', focusable: 'false', fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, strokeLinecap: 'round', strokeLinejoin: 'round' }, h( 'path', { d: 'M2 8h12M4.5 5.5 2 8l2.5 2.5M11.5 5.5 14 8l-2.5 2.5' } ) ) );
	}

	function TextField( { value, onChange, label, placeholder, variables, kind, inputMode, unit, swatch, tip, media, type, dynamic } ) {
		// The dynamic data button (⚡) only where a tag can make sense: text, links, colours and images. A size or another
		// CSS value (a style table type: length, number, keyword) has none, as in Bricks. dynamic: true or false forces it.
		const showDynamic = dynamic !== undefined ? !! dynamic : kind === 'color' || !! media || ( kind !== 'size' && ! type );
		const [ picker, setPicker ] = useState( null ); // null, 'tags' or 'vars'
		const wrap = useRef( null );
		const input = useRef( null );
		const pop = useRef( null );
		const colourOpener = useRef( null ); // A colour field's V opens the colour popover on its Variables tab.
		const current = value || '';
		// The unit tag (px, %, deg) shows while the value is empty or still a plain number. Once a unit or a
		// function is typed (50%, 10vw, calc(...)), the tag goes, so it never names a unit the value does not use.
		// An inherited value shown in grey counts too: 1200px has its unit already.
		const showUnit = !! unit && /^[\s+\-.\d]*$/.test( String( current || placeholder || '' ) );
		// A number (or an empty field) can be dragged at its end.
		const canScrub = SCRUB.indexOf( type ) !== -1 && /^\s*(-?(\d+\.?\d*|\.\d+)([a-z%]*))?\s*$/i.test( String( current ) );
		const { text: preview, notes } = usePreview( current );
		usePopoverClose( picker !== null, [ wrap, pop ], () => setPicker( null ), pop );
		usePopPlacement( picker !== null, wrap, pop );

		const insert = ( text ) => {
			const el = input.current;
			const start = el && typeof el.selectionStart === 'number' ? el.selectionStart : current.length;
			const end = el && typeof el.selectionEnd === 'number' ? el.selectionEnd : start;
			onChange( current.slice( 0, start ) + text + current.slice( end ) );
		};

		return h(
			'div',
			{ className: 'snn-field', ref: wrap },
			h(
				'div',
				{ className: 'snn-input-wrap' + ( variables ? ' has-vars' : '' ) + ( showUnit || canScrub ? ' has-unit' : '' ) + ( media ? ' has-media' : '' ) + ( showDynamic ? '' : ' no-dyn' ) },
				swatch ? h( ColourSwatch, { value: current, placeholder, variables, label, onChange, opener: colourOpener } ) : null,
				h( 'input', {
					ref: input,
					type: 'text',
					className: 'snn-input',
					value: current,
					// A color inherited from a palette variable shows its name (primary), not var(--primary).
					placeholder: swatch && /^var\(\s*--[\w-]+\s*\)$/.test( String( placeholder || '' ) ) ? String( placeholder ).replace( /^var\(\s*--([\w-]+)\s*\)$/, '$1' ) : placeholder,
					inputMode,
					'aria-label': label,
					spellCheck: false,
					// Up and Down step the number (style-props.js step); the step is a typed change, so it joins the run of typing.
					onKeyDown: ( e ) => {
						if ( e.key !== 'ArrowUp' && e.key !== 'ArrowDown' ) {
							return;
						}
						const next = snn.styleProps ? snn.styleProps.step( current, e.key === 'ArrowUp' ? 1 : -1, e.shiftKey, NON_NEGATIVE.indexOf( type ) !== -1 ? 0 : undefined ) : null;
						if ( next !== null ) {
							e.preventDefault();
							onChange( next );
						}
					},
						...tipAttr( tip ),
					onChange: ( e ) => onChange( e.target.value ),
				} ),
				canScrub ? h( Scrub, { current, placeholder, unit: showUnit ? unit : '', type, onChange } ) : showUnit ? h( 'span', { className: 'snn-unit', 'aria-hidden': 'true' }, unit ) : null,
				media
					? h(
							'button',
							{
								type: 'button',
								className: 'snn-tool snn-tool-media',
								...tipAttr( 'mediaLibrary' ),
								'aria-label': __( 'Choose from the media library', 'snn' ),
								onClick: () => pickMedia( onChange ),
							},
							h( ImageIcon )
					  )
					: null,
				variables
					? h(
							'button',
							{
								type: 'button',
								className: 'snn-tool snn-tool-vars',
								...tipAttr( 'variables' ),
								'aria-label': __( 'Variables', 'snn' ),
								'aria-expanded': picker === 'vars' ? 'true' : 'false',
								onClick: () => {
									if ( swatch && colourOpener.current && window.snn.colorPicker ) {
										setPicker( null );
										colourOpener.current( 'vars' );
										return;
									}
									setPicker( picker === 'vars' ? null : 'vars' );
								},
							},
							h( VarIcon )
					  )
					: null,
				showDynamic
					? h(
					'button',
					{
						type: 'button',
						className: 'snn-tool snn-tool-dyn' + ( picker === 'tags' ? ' is-on' : '' ),
						...tipAttr( 'dynamic' ),
						'aria-label': __( 'Dynamic data', 'snn' ),
						'aria-expanded': picker === 'tags' ? 'true' : 'false',
						onClick: () => setPicker( picker === 'tags' ? null : 'tags' ),
					},
					h( Bolt )
				)
					: null
			),
			media ? h( ImagePreview, { value: current, resolved: preview, inherited: placeholder, onPick: () => pickMedia( onChange ) } ) : null,
			preview && ! ( media && imageAddress( preview ) ) ? h( 'div', { className: 'snn-preview', ...tipAttr( 'preview' ) }, '→ ' + preview ) : null,
			notes.length ? h( 'div', { className: 'snn-preview is-note', role: 'status' }, notes.join( ' ' ) ) : null,
			picker === 'tags' ? inBody( h( TagPicker, { onPick: insert, onClose: () => setPicker( null ), popRef: pop } ) ) : null,
			picker === 'vars'
				? inBody(
						h( VariablePicker, {
							groups: variables || [],
							popRef: pop,
							kind,
							onPick: ( v ) => {
								onChange( v );
								setPicker( null );
							},
						} )
				  )
				: null
		);
	}

	/* ------------------------------------------------------------------
	 * Groups and per-view values (the version 12 layout)
	 * ---------------------------------------------------------------- */

	/** A group of rows: a title in small capitals, a note on the right, then the rows. */
	function Group( { title, note, children, tip } ) {
		return h(
			'div',
			{ className: 'snn-group' + ( title ? '' : ' is-untitled' ) },
			title && h(
				'div',
				{ className: 'snn-group-head' },
				h( 'span', Object.assign( { className: 'snn-group-title' }, tipAttr( tip ) ), title ),
				note ? h( 'span', { className: 'snn-group-note' }, note ) : null
			),
			children
		);
	}

	/**
	 * A part that opens and closes, closed at first. card: a row of the Style tab, with its value on the right.
	 * planned: its content is not built yet, so opening it says so (unless it has content).
	 */
	function Disclosure( { title, note, card, planned, startOpen, tip, children } ) {
		const [ open, setOpen ] = useState( !! startOpen );
		return h(
			'div',
			{ className: 'snn-disc' + ( card ? ' is-card' : '' ) + ( open ? ' is-open' : '' ) },
			h(
				'button',
				{
					type: 'button',
					className: 'snn-disc-head',
					...tipAttr( tip ),
					'aria-expanded': open ? 'true' : 'false',
					onClick: () => setOpen( ! open ),
				},
				h( 'span', { className: card ? 'snn-disc-card-title' : 'snn-group-title' }, title ),
				planned ? h( 'span', { className: 'snn-planned' }, __( 'planned', 'snn' ) ) : null,
				note ? h( 'span', { className: 'snn-group-note' }, note ) : null,
				h(
					'svg',
					{ className: 'snn-chev', viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' },
					h( 'path', { d: open ? 'M4 6l4 4 4-4' : 'M6 4l4 4-4 4' } )
				)
			),
			open
				? h(
						'div',
						{ className: 'snn-disc-body' },
						children || ( planned ? h( 'p', { className: 'snn-hint' }, __( 'Planned. Not saved yet.', 'snn' ) ) : null )
				  )
				: null
		);
	}

	/**
	 * A value that can differ per view. No hint under the label: an inherited value shows as the field's placeholder,
	 * and a value the view sets shows a dot on the label. Its Reset (not on Desktop) takes the view's own value back.
	 */
	function ViewRow( { label, device, own, onReset, tip, css, from, bindKey, children } ) {
		return h(
			'div',
			{ className: 'snn-row snn-view-row' + ( own ? ' is-own' : '' ) },
			h(
				'span',
				{ className: 'snn-row-label' },
				h(
						'span',
						Object.assign( { className: 'snn-row-title' }, tipAttr( tip ) ),
						h( 'span', { className: 'snn-row-text' }, label ),
						own ? h( Dot ) : null,
						// A value set on Tablet or Mobile: the view's icon beside the dot, as Bricks marks a breakpoint value.
						own && snn.views.key( device ) ? h( DeviceMark, { device } ) : null,
						// An empty field that a global class fills: the class's name, grey, beside the label.
						! own && from && from.charAt( 0 ) === '.' ? h( 'span', { className: 'snn-from-class', title: sprintf( __( 'Inherited from %s', 'snn' ), from ) }, from ) : null,
						h( BindMark, { bkey: bindKey !== undefined ? bindKey : tip, device, viewRow: true, label } ),
						// css: the CSS property of the row. Its "?" opens the property's MDN page in a new tab.
						css
							? h(
									'a',
									{
										className: 'snn-row-help',
										href: MDN_PROPERTY + css,
										target: '_blank',
										rel: 'noopener noreferrer',
										'aria-label': sprintf( __( 'Learn more about %s on MDN', 'snn' ), css ),
									},
									'?'
							  )
							: null
					)
			),
			h(
				'div',
				{ className: 'snn-row-control snn-view-control', title: ! own && from === 'Global styles' ? __( 'From Global styles', 'snn' ) : undefined },
				children,
				own && onReset ? h( 'button', { type: 'button', className: 'snn-reset', onClick: onReset, ...tipAttr( 'reset' ) }, __( 'Reset', 'snn' ) ) : null
			)
		);
	}

	/** The small icon of a view (Tablet, Mobile) beside a label whose value that view sets. */
	function DeviceMark( { device } ) {
		const shape = device === 'Mobile'
			? h( 'rect', { x: 5, y: 1.5, width: 6, height: 13, rx: 1.2 } )
			: h( 'rect', { x: 3.5, y: 1.5, width: 9, height: 13, rx: 1.5 } );
		return h( 'svg', { className: 'snn-device-mark', viewBox: '0 0 16 16', role: 'img', 'aria-label': sprintf( /* translators: %s: view name */ __( 'Set on %s', 'snn' ), snn.views.name( device ) ) }, shape );
	}

	/** The value a view sets for itself, or undefined when it does not (Desktop never does). */
	function ownValue( a, device, key ) {
		const view = snn.views.key( device );
		const own = view && a.responsive ? a.responsive[ view ] : null;
		return own && own[ key ] !== undefined && own[ key ] !== '' ? own[ key ] : undefined;
	}

	/** The value a view inherits: from the nearest wider view that sets it, otherwise from Desktop. */
	function inheritedValue( a, device, key ) {
		// A hover layer inherits from the normal values (its __inherit), not from the hover values it sets.
		const src = a.__inherit || a;
		const above = snn.views.layers( device ).slice( 0, -1 );
		for ( let i = above.length - 1; i >= 0; i-- ) {
			const v = ownValue( src, snn.views.device( above[ i ] ), key );
			if ( v !== undefined ) {
				return { value: v, from: snn.views.name( snn.views.device( above[ i ] ) ) };
			}
		}
		const base = src[ key ];
		if ( base === undefined || base === '' ) {
			const fromClass = classValue( src, device, key );
			if ( fromClass ) {
				return fromClass;
			}
			// What Global styles gives this block (panel/view.js globalLayer): weaker than a class, so it comes last.
			if ( src.__globals && src.__globals[ key ] ) {
				return { value: src.__globals[ key ], from: 'Global styles' };
			}
		}
		return { value: base, from: 'Desktop' };
	}

	/**
	 * The value the block's global classes give a key on a device, as a placeholder: the last class that sets it wins
	 * (classes print in page order). __classes is a list of class layers ({ name, layer }) that the panel adds to the
	 * block's values when it edits the block itself (panel.js). Null when no class sets the key.
	 */
	function classValue( a, device, key ) {
		const list = Array.isArray( a.__classes ) ? a.__classes : [];
		for ( let i = list.length - 1; i >= 0; i-- ) {
			const v = effectiveValues( list[ i ].layer, device )[ key ];
			if ( v !== undefined && v !== '' ) {
				return { value: v, from: '.' + list[ i ].name };
			}
		}
		return null;
	}

	/** The values a device shows: the base, then the views above it, then its own (as the front end resolves them). */
	function effectiveValues( a, device ) {
		// A hover layer: the values the normal style shows, with the hover values laid over them.
		if ( a.__inherit ) {
			const out = { ...effectiveValues( a.__inherit, device ) };
			const mine = effectiveValues( { ...a, __inherit: undefined }, device );
			Object.keys( mine ).forEach( ( k ) => {
				if ( k !== 'responsive' && k !== '__inherit' && mine[ k ] !== undefined && mine[ k ] !== '' ) {
					out[ k ] = mine[ k ];
				}
			} );
			return out;
		}
		const out = { ...a };
		const layers = snn.views.layers( device );
		layers.forEach( ( view ) => {
			const own = a.responsive && a.responsive[ view ] ? a.responsive[ view ] : {};
			Object.keys( own ).forEach( ( k ) => {
				if ( own[ k ] !== undefined && own[ k ] !== '' ) {
					out[ k ] = own[ k ];
				}
			} );
		} );
		return out;
	}

	/** Sets a value for the device: the base on Desktop, the device's own value on Tablet and Mobile. An empty value clears it. */
	function setValue( a, set, device, key, value ) {
		if ( device === 'Desktop' ) {
			set( { [ key ]: value } );
			return;
		}
		const view = snn.views.key( device );
		if ( value === '' || value === undefined ) {
			clearValue( a, set, device, key );
			return;
		}
		const responsive = { ...( a.responsive || {} ) };
		responsive[ view ] = { ...( responsive[ view ] || {} ), [ key ]: value };
		set( { responsive } );
	}

	/** Takes a view's own value back, so the view inherits again. A view with nothing left is removed. */
	function clearValue( a, set, device, key ) {
		const view = snn.views.key( device );
		if ( ! view ) {
			return;
		}
		const responsive = { ...( a.responsive || {} ) };
		const own = { ...( responsive[ view ] || {} ) };
		delete own[ key ];
		if ( Object.keys( own ).length ) {
			responsive[ view ] = own;
		} else {
			delete responsive[ view ];
		}
		set( { responsive } );
	}

	/**
	 * Back to the block's default, with one set (so one undo step). On Desktop the base value becomes dflt: the
	 * registered default of the setting (a Section's display is flex), or empty for a setting whose default is empty.
	 * An empty value is not the default of every setting: the front end would fall back to the block's default while
	 * the canvas read the empty value. On Tablet and Mobile the view's own value is taken back (clearValue).
	 */
	function resetValue( a, set, device, key, dflt ) {
		closeStep();
		if ( device === 'Desktop' ) {
			// A hover layer (__inherit) is taken back with an empty value: the hover state then shows the normal value.
			set( { [ key ]: a.__inherit || dflt === undefined || dflt === null ? '' : dflt } );
			return;
		}
		clearValue( a, set, device, key );
	}

	/** The key of the typing run in progress (a field and a view), or null. */
	let typingKey = null;

	/**
	 * Undo steps. WordPress merges an update of a block's attributes into the step before when the update has the same
	 * keys (block-editor isUpdatingSameBlockAttribute), so a Reset, an icon click or a view's value would undo together with
	 * the edit before it. closeStep() ends the step before a discrete change (the same call WordPress makes for rich text).
	 * It only ends a step that was recorded (isLastBlockChangePersistent), so a block's automatic ID stays out of undo.
	 */
	function closeStep() {
		typingKey = null;
		const be = wp.data.dispatch( 'core/block-editor' );
		const sel = wp.data.select( 'core/block-editor' );
		if ( be && be.__unstableMarkLastChangeAsPersistent && sel && sel.isLastBlockChangePersistent && sel.isLastBlockChangePersistent() ) {
			be.__unstableMarkLastChangeAsPersistent();
		}
	}

	/** Before a typed change: a run of typing in one field and view is one step; another field or view starts a new one. */
	function typingStep( key ) {
		if ( key !== typingKey ) {
			closeStep();
		}
		typingKey = key;
	}

	/**
	 * Select Animation: the GSAP presets and modifiers (animation.php), in groups, with a search. Several can be
	 * chosen (the block plays them together), or one (an interaction's action). The choices show as chips.
	 */
	function AnimationPicker( { value, onChange, multiple, tip, groups: groupsOf } ) {
		const [ open, setOpen ] = useState( false );
		const wrap = useRef( null );
		const pop = useRef( null );
		usePopPlacement( open, wrap, pop );
		usePopoverClose( open, [ wrap, pop ], () => setOpen( false ), pop );
		const [ query, setQuery ] = useState( '' );
		// The groups to offer: all of them, unless the caller passes its own (the GSAP pane leaves out Scroll).
		const groups = groupsOf || data.animations || [];
		const labelOf = {};
		groups.forEach( ( g ) => g.items.forEach( ( i ) => {
			labelOf[ i.value ] = i.label;
		} ) );
		const chosen = Array.isArray( value ) ? value : value ? [ value ] : [];
		const q = query.trim().toLowerCase();
		const shown = groups
			.map( ( g ) => ( {
				label: g.label,
				items: g.items.filter( ( i ) => ! q || i.label.toLowerCase().indexOf( q ) !== -1 || i.value.toLowerCase().indexOf( q ) !== -1 ),
			} ) )
			.filter( ( g ) => g.items.length );
		const pick = ( v ) => {
			if ( ! multiple ) {
				onChange( v );
				setOpen( false );
				return;
			}
			onChange( chosen.indexOf( v ) === -1 ? chosen.concat( [ v ] ) : chosen.filter( ( x ) => x !== v ) );
		};
		const button = chosen.length
			? multiple
				? chosen.length + ' ' + __( 'chosen', 'snn' )
				: labelOf[ chosen[ 0 ] ] || chosen[ 0 ]
			: __( 'None', 'snn' );
		return h(
			'div',
			{ className: 'snn-anim', ref: wrap },
			h(
				'button',
				{
					type: 'button',
					className: 'snn-anim-button',
						...tipAttr( tip ),
					'aria-expanded': open ? 'true' : 'false',
					onClick: () => setOpen( ! open ),
				},
				button
			),
			multiple && chosen.length
				? h(
						'div',
						{ className: 'snn-chips' },
						chosen.map( ( v ) =>
							h(
								'span',
								{ key: v, className: 'snn-chip', 'data-snn-tip-name': labelOf[ v ] || v, 'data-snn-tip-text': __( 'GSAP animation on this element.', 'snn' ) },
								labelOf[ v ] || v,
								h(
									'button',
									{
										type: 'button',
										className: 'snn-chip-x',
											...tipAttr( 'chipRemove' ),
										'aria-label': __( 'Remove', 'snn' ),
										onClick: () => pick( v ),
									},
									'×'
								)
							)
						)
				  )
				: null,
			open
				? inBody(
					h(
						'div',
						{ className: 'snn-pop snn-panel snn-anim-pop', ref: pop, role: 'dialog', 'aria-label': __( 'Animations', 'snn' ) },
						h( 'input', {
							type: 'search',
							className: 'snn-input',
							placeholder: __( 'Search animations', 'snn' ),
								...tipAttr( 'gsapSearch' ),
							value: query,
							onChange: ( e ) => setQuery( e.target.value ),
						} ),
						h(
							'div',
							{ className: 'snn-pop-list' },
							shown.map( ( g ) =>
								h(
									Fragment,
									{ key: g.label },
									h( 'div', { className: 'snn-pop-group' }, g.label ),
									g.items.map( ( i ) =>
										h(
											'button',
											{
												key: i.value,
												type: 'button',
												'data-snn-tip-name': i.label,
													'data-snn-tip-text': multiple ? __( 'Click to add or remove it.', 'snn' ) : __( 'Click to choose it.', 'snn' ),
												className: 'snn-pop-item' + ( chosen.indexOf( i.value ) !== -1 ? ' is-on' : '' ),
												onClick: () => pick( i.value ),
											},
											h( 'span', { className: 'snn-pop-label' }, i.label )
										)
									)
								)
							)
						)
				  ) )
				: null
		);
	}

	/**
	 * A button for a rich text's toolbar (the Text block's bar) that opens the dynamic data list or the variable list,
	 * the same lists the fields use. A pick is handed to onPick as text: a tag such as {post_title}, or a variable such
	 * as var(--size-20). kind: 'tags' or 'vars'. groups: the variable groups. icon or glyph is the button's face.
	 */
	function ToolbarPicker( { kind, label, icon, glyph, groups, ToolbarButton, onPick } ) {
		const [ open, setOpen ] = useState( false );
		const wrap = useRef( null );
		const pop = useRef( null );
		usePopoverClose( open, [ wrap, pop ], () => setOpen( false ), pop );
		usePopPlacement( open, wrap, pop );
		const pick = ( text ) => {
			setOpen( false );
			onPick( text );
		};
		return h(
			'span',
			{ className: 'snn-toolbar-picker', ref: wrap, style: { display: 'inline-flex' } },
			h( ToolbarButton, { label, icon, isPressed: open, onClick: () => setOpen( ! open ) }, glyph ),
			open
				? inBody(
						kind === 'tags'
							? h( TagPicker, { onPick: pick, onClose: () => setOpen( false ), popRef: pop } )
							: h( VariablePicker, { groups: groups || [], onPick: pick, popRef: pop } )
				  )
				: null
		);
	}

	snn.controls = {
		BindContext,
		bindPath,
		tipAttr,
		tableSpec,
		AnimationPicker,
		Bolt,
		Dot,
		Switch,
		Row,
		SwitchRow,
		Accordion,
		Select,
		Segmented,
		TextField,
		ToolbarPicker,
		pickMedia,
		Group,
		Disclosure,
		ViewRow,
		ownValue,
		inheritedValue,
		effectiveValues,
		setValue,
		clearValue,
		resetValue,
		closeStep,
		typingStep,
		// The popover parts, for a menu outside this file (the panel's state menu): close, placement, drawn in the body.
		usePopoverClose,
		usePopPlacement,
		inBody,
	};
} )( window.wp );

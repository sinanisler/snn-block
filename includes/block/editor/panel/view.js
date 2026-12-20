/**
 * SNN block editor: the values per view (Desktop, Tablet, Mobile): the view switch, the value field with its tools.
 *
 * Part of the editor split of the old layout-blocks.js (see the change notes).
 */
( function ( wp ) {
	const C = snn.controls;
	const I = snn.layoutIcons;
	const { createElement: h, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { useSelect } = wp.data;
	const { Select, Segmented, TextField, Switch, ViewRow, ownValue, inheritedValue, setValue, tableSpec, resetValue, closeStep, typingStep, tipAttr } = C;
	const { create } = wp.richText;
	const data = snn.data.controls || {};
	const { VARIABLE_GROUPS, options } = snn.panel;

	/** The style settings: the background colour, with the colour variables first in its picker. */
	/** The three views of the header. The choice is the editor's own device, so the two move together. */
	function viewList() {
		return snn.views.devices().map( ( value ) => {
			if ( value === 'Desktop' ) {
				return { value, label: __( 'Desktop', 'snn' ), title: __( 'Desktop: base styles', 'snn' ) };
			}
			const label = snn.views.name( value );
			return { value, label, title: sprintf( /* translators: 1: view name, 2: width in px */ __( '%1$s: up to %2$d px', 'snn' ), label, snn.views.width( value ) ) };
		} );
	}

	/** The icon of a view, as in the version 12 panel mock. */
	function viewIcon( value ) {
		// A breakpoint of the site: a screen of about its size, with its own mark.
		if ( snn.views.key( value ) && [ 'Tablet', 'Mobile' ].indexOf( value ) === -1 ) {
			const w = snn.views.width( value );
			return w > 991
				? [ h( 'path', { d: 'M3.5 3.5h9v6.5h-9z' } ), h( 'path', { d: 'M1.5 12.5h13' } ) ]
				: w > 600
				? [ h( 'rect', { x: 1.5, y: 3.5, width: 13, height: 9, rx: 1.5 } ), h( 'path', { d: 'M12.5 7v2' } ) ]
				: [ h( 'rect', { x: 4, y: 1.5, width: 8, height: 13, rx: 1.5 } ), h( 'path', { d: 'M6.8 3.5h2.4' } ) ];
		}
		if ( value === 'Tablet' ) {
			return [ h( 'rect', { x: 3.5, y: 1.5, width: 9, height: 13, rx: 1.5 } ), h( 'path', { d: 'M7 12.5h2' } ) ];
		}
		if ( value === 'Mobile' ) {
			return [ h( 'rect', { x: 5, y: 1.5, width: 6, height: 13, rx: 1.2 } ), h( 'path', { d: 'M7.2 12.5h1.6' } ) ];
		}
		return [ h( 'rect', { x: 1.5, y: 2.5, width: 13, height: 8.5, rx: 1 } ), h( 'path', { d: 'M5.5 13.5h5M8 11v2.5' } ) ];
	}

	/** The view switch in the panel header. It reads and sets the editor's device switch. */
	/** True when the values (a block, or a class as a layer) set anything on a view: its button then carries a dot. */
	function viewHasValues( a, view ) {
		if ( ! a ) {
			return false;
		}
		const own = a.responsive && a.responsive[ view ];
		if ( own && Object.keys( own ).some( ( k ) => own[ k ] !== undefined && own[ k ] !== '' ) ) {
			return true;
		}
		// A state's values on that view count too (hover on Mobile).
		const states = a.states || {};
		return Object.keys( states ).some( ( id ) => {
			const v = states[ id ] && states[ id ][ view ];
			return v && Object.keys( v ).some( ( k ) => v[ k ] !== undefined && v[ k ] !== '' );
		} );
	}

	function ViewSwitch( { a, compact } = {} ) {
		useSelect( ( select ) => select( 'snn/views' ).getStamp(), [] ); // Drawn again when Global styles changes the breakpoints.
		const current = useSelect( ( select ) => {
			return snn.views.now( select );
		}, [] );
		return h(
			'div',
			{ className: 'snn-views' + ( compact ? ' is-compact' : '' ), role: 'group', 'aria-label': __( 'View', 'snn' ) },
			viewList().map( ( v ) =>
				h(
					'button',
					{
						key: v.value,
						type: 'button',
						'aria-pressed': ( current || 'Desktop' ) === v.value ? 'true' : 'false',
						// Compact (the top bar): icons only, the name stays for screen readers.
						'aria-label': compact ? v.title : undefined,
						...( [ 'Desktop', 'Tablet', 'Mobile' ].indexOf( v.value ) !== -1 ? tipAttr( 'view.' + v.value.toLowerCase() ) : { 'data-snn-tip-name': v.label, 'data-snn-tip-text': sprintf( /* translators: %d: width in px */ __( 'Values for screens up to %d px.', 'snn' ), snn.views.width( v.value ) ) } ),
						onClick: () => {
							snn.views.go( v.value );
						},
					},
					h( 'svg', { viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' }, viewIcon( v.value ) ),
					compact ? null : v.label,
					v.value !== 'Desktop' && viewHasValues( a, snn.views.key( v.value ) ) ? h( 'span', { className: 'snn-dot snn-view-dot', 'aria-label': __( 'Has values on this view', 'snn' ), role: 'img' } ) : null
				)
			)
		);
	}

	/**
	 * The panel's note of the view being edited: nothing on Desktop; on Tablet or Mobile one line with the view and its
	 * width, so a value is not changed on a smaller view by mistake. The switch itself is in the top bar (view-toolbar.js).
	 */
	function ViewNote() {
		const current = useSelect( ( select ) => {
			return snn.views.now( select );
		}, [] );
		const v = viewList().find( ( x ) => x.value === current );
		if ( ! v || v.value === 'Desktop' ) {
			return null;
		}
		return h(
			'div',
			{ className: 'snn-view-note is-' + v.value.toLowerCase() },
			h( 'svg', { viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' }, viewIcon( v.value ) ),
			h( 'span', null, h( 'strong', null, v.label ), ' · ≤ ' + snn.views.width( v.value ) + 'px' ),
			h( 'button', { type: 'button', onClick: () => snn.views.go( 'Desktop' ), 'aria-label': __( 'Back to Desktop', 'snn' ) }, '← ' + __( 'Desktop', 'snn' ) )
		);
	}

	/**
	 * The value a view sets for one key. On Desktop that is the base value, unless it is empty or the setting's default
	 * (a default is not a change). On Tablet and Mobile it is the view's own value. Undefined when the view sets none.
	 */
	function viewOwn( a, device, k, dflt ) {
		if ( device === 'Desktop' ) {
			const v = a[ k ];
			return v === undefined || v === '' || v === dflt ? undefined : v;
		}
		return ownValue( a, device, k );
	}

	/** The CSS property of a setting: from the table's property (composed rows name theirs here), or the style table's property for a Style row. '' when it is not one property. */
	const COMPOSED_CSS = { gridAutoFlow: 'grid-auto-flow', gridDense: 'grid-auto-flow', columnStart: 'grid-column', columnSpan: 'grid-column', rowStart: 'grid-row', rowSpan: 'grid-row' };
	function cssNameOf( k ) {
		if ( COMPOSED_CSS[ k ] ) {
			return COMPOSED_CSS[ k ];
		}
		const spec = ( snn.data.styleTable || [] ).find( ( row ) => row[ 0 ] === k );
		// A variable (--snn-icon-size) has no property page on MDN: no link.
		return spec && spec[ 1 ] && spec[ 1 ].indexOf( '--' ) !== 0 ? spec[ 1 ] : '';
	}

	/**
	 * One value a view can set: its field, in a row with the Reset (see ViewRow in controls.js). The dot on the label
	 * shows that the view sets its own value. A value the view inherits shows as the field's placeholder; a switch or an
	 * icon row shows it as its state, as those have no placeholder. dflt is the setting's default (see viewOwn).
	 */
	function ViewValue( { a, set, device, k, label, unit, kind, options, placeholder, dflt = '', fallback, clearDefault, media, variables, inputMode, tip, pick, store } ) {
			// The tooltip key: the setting's own key, unless the row names another (the template is a grid column setting).
			const key = tip || k;
		// A class or Global styles can give the value under the block's own. The CSS default is then a real choice (Normal
		// over a global weight of 800): it is stored and shows as the block's value.
		const under = clearDefault && device === 'Desktop' && ! a.__inherit ? inheritedValue( { ...a, [ k ]: '' }, device, k ).value : '';
		const clears = clearDefault && ( under === undefined || under === '' || under === dflt );
		const own = viewOwn( a, device, k, clearDefault && ! clears ? undefined : dflt );
		const inherited = inheritedValue( a, device, k );
		const value = own !== undefined ? own : inherited.value;
		// A discrete change (a choice, a switch, an icon) is one undo step of its own; a typed change joins the run of typing in its field.
		const change = ( v ) => {
			closeStep();
			setValue( a, set, device, k, v );
		};
		const typed = ( v ) => {
			typingStep( device + ':' + k );
			setValue( a, set, device, k, v );
		};
		// clearDefault (the Style rows): on Desktop, choosing the CSS default stores nothing, so no dot shows and nothing is written.
		const choose = ( v ) => change( clears && device === 'Desktop' && v === dflt ? '' : v );
		const groups = variables === undefined ? VARIABLE_GROUPS : variables;
		// The table's type of the setting: the arrow keys do not step a non-negative setting under zero (controls.js NON_NEGATIVE).
		const spec = tableSpec( k );
		const empty = value === undefined || value === null || value === '';
		let control;
		if ( kind === 'select' ) {
			control = h( Select, { label, tip: key, value: empty ? fallback || options[ 0 ].value : String( value ), options, onChange: choose } );
		} else if ( kind === 'keywordlength' ) {
			control = h( KeywordLength, { label, tip: key, value, options, fallback: fallback || options[ 0 ].value, unit, onKeyword: choose, onLength: typed } );
		} else if ( kind === 'icons' ) {
			// pick shows the stored value as one of the options (the column icons show the count of a template).
			// store writes the chosen option as the stored value (a count becomes its template).
			// A click on the icon that is set clears it, back to the default (one undo step). The fallback icon shown for an empty value is not stored, so choosing it sets it as before.
				const picked = own !== undefined ? String( pick ? pick( own ) : own ) : null;
				control = h( Segmented, { label, tip: key, value: empty ? fallback || '' : String( pick ? pick( value ) : value ), options, onChange: ( x ) => ( picked !== null && picked === String( x ) ? resetValue( a, set, device, k, clearDefault ? '' : dflt ) : change( store ? store( x ) : x ) ) } );
		} else if ( kind === 'switch' ) {
			// A view's own off is '0' (an empty value would mean inherit). Desktop keeps the boolean.
			control = h( Switch, { tip: key,
				label,
				checked: value === true || value === '1',
				onChange: ( on ) => {
					if ( spec.type === 'onoff' ) {
						// Off is only written where something under it is on (a class, a wider view); else the value goes.
						const below = device === 'Desktop' ? inheritedValue( { ...a, [ k ]: '' }, device, k ).value : inherited.value;
						change( on ? '1' : below === '1' ? '0' : '' );
						return;
					}
					change( device === 'Desktop' ? on : on ? '1' : '0' );
				},
			} );
		} else {
			const inherits = own === undefined && ! empty;
			control = h( TextField, { tip: key,
				label,
				value: own === undefined ? '' : String( own ),
				placeholder: inherits ? String( value ) : placeholder,
				unit,
				variables: groups,
				kind: kind === 'size' ? 'size' : kind === 'color' ? 'color' : undefined,
				swatch: kind === 'color',
				media,
				inputMode,
				type: spec.type,
				onChange: typed,
			} );
		}
		return h( ViewRow, { label, device, tip: key, bindKey: k, css: cssNameOf( k ), own: own !== undefined, from: inherited.from, onReset: () => resetValue( a, set, device, k, clearDefault ? '' : dflt ) }, control );
	}

	function KeywordLength( { value, options, fallback, unit, label, tip, onKeyword, onLength } ) {
		const [ custom, setCustom ] = useState( false );
		const current = value === undefined || value === null ? '' : String( value );
		const isLength = current !== '' && options.every( ( o ) => o.value !== current );
		const open = custom || isLength;
		const shown = open ? 'custom' : current || fallback;
		const choices = options.concat( [ { value: 'custom', label: __( 'Custom', 'snn' ) } ] );
		return h(
			'div',
			{ className: 'snn-keyword-length' },
			h( Select, {
				label,
				tip,
				value: shown,
				options: choices,
				onChange: ( v ) => {
					if ( v === 'custom' ) {
						setCustom( true );
						if ( current !== '' ) {
							onLength( '' );
						}
						return;
					}
					setCustom( false );
					onKeyword( v );
				},
			} ),
			open
				? h( TextField, {
						label: label + ' ' + __( 'length', 'snn' ),
						value: isLength ? current : '',
						placeholder: '50% auto', type: 'size',
						unit,
						onChange: onLength,
				  } )
				: null
		);
	}

	/**
	 * What Global styles gives a block, as style values (key => CSS value), for the empty fields of the panel. Only rules
	 * that match the element itself: its block type, and for a heading the heading styles and the size of its level. The
	 * order is the stylesheet's (SNN_Global_Styles::site_css()): a later rule wins. What the element takes from its
	 * parents (the site's text colour) is not here, since a parent can change it.
	 */
	const GLOBAL_KEYS = {
		color_text: [ 'color' ], color_background: [ 'backgroundColor' ], font: [ 'fontFamily' ], size: [ 'fontSize' ], weight: [ 'fontWeight' ], line_height: [ 'lineHeight' ],
		padding: [ 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ], block_gap: [ 'gap', 'columnGap', 'rowGap' ], max_width: [ 'maxWidth' ],
		radius: [ 'borderRadius' ], icon_color: [ 'iconColor' ], icon_size: [ 'iconSize' ],
	};
	const GLOBAL_VAR = { color_text: '--', color_background: '--', icon_color: '--', font: '--font-' };
		function globalLayer( name, a, device ) {
			const all = snn.data.globalBlocks || {};
			const heading = /^h[1-6]$/.test( a.tagName || '' );
			const out = {};
			const layers = snn.views.layers( device || snn.views.now() );
			const applyEntry = ( src ) => {
				if ( ! src ) return;
				Object.entries( src ).forEach( ( [ field, value ] ) => {
					if ( field === 'responsive' || value === '' || value === undefined || value === null || ! GLOBAL_KEYS[ field ] ) {
						return;
					}
					if ( field === 'padding' ) {
						// One to four values, as CSS reads them: top, right, bottom, left.
						const p = String( value ).split( /\s+(?![^(]*\))/ );
						[ p[ 0 ], p[ 1 ] || p[ 0 ], p[ 2 ] || p[ 0 ], p[ 3 ] || p[ 1 ] || p[ 0 ] ].forEach( ( v, i ) => ( out[ GLOBAL_KEYS.padding[ i ] ] = v ) );
						return;
					}
					// A colour is a palette slug (var(--slug)) or already CSS (hex, rgb(), var(--x)): SNN_Block_Defaults::color_css().
					const bare = /^[a-z0-9][a-z0-9-]*$/.test( String( value ) ) && value !== 'transparent';
					GLOBAL_KEYS[ field ].forEach( ( k ) => ( out[ k ] = GLOBAL_VAR[ field ] && bare ? 'var(' + GLOBAL_VAR[ field ] + value + ')' : String( value ) ) );
				} );
			};
			[ heading ? 'heading' : '', a.tagName === 'p' ? 'core/paragraph' : '', name ].forEach( ( key ) => {
				const entry = key && all[ key ];
				if ( ! entry ) return;
				applyEntry( entry );
				const resp = entry.responsive || {};
				layers.forEach( ( viewId ) => {
					if ( viewId !== 'desktop' && resp[ viewId ] ) {
						applyEntry( resp[ viewId ] );
					}
				} );
			} );
		// The Container's own width and centring (SNN_Global_Styles::site_css()).
		if ( name === 'snn/container' ) {
			if ( / snn-plain /.test( ' ' + ( a.cssClasses || '' ) + ' ' ) ) {
				return {};
			}
			Object.assign( out, { width: '100%', marginLeft: 'auto', marginRight: 'auto' } );
		}
		if ( heading && ( snn.data.globalHeadings || {} )[ a.tagName ] ) {
			out.fontSize = snn.data.globalHeadings[ a.tagName ];
		}
		// The block's own Gap covers the global gap, for the columns and the rows too.
		if ( a.gap ) {
			delete out.columnGap;
			delete out.rowGap;
		}
		return out;
	}

	/** The value a view sets for itself. On Desktop that is the base value. Undefined when it sets none. */
	function setHere( a, device, k ) {
		if ( device === 'Desktop' ) {
			return a[ k ] !== undefined && a[ k ] !== '' ? a[ k ] : undefined;
		}
		return ownValue( a, device, k );
	}

	/** Sets several values for the view at once (the four sides of a box, when linked). An empty value clears it. */
	function setMany( a, set, device, pairs ) {
		if ( device === 'Desktop' ) {
			const patch = {};
			pairs.forEach( ( p ) => {
				patch[ p[ 0 ] ] = p[ 1 ];
			} );
			set( patch );
			return;
		}
		const view = snn.views.key( device );
		const responsive = { ...( a.responsive || {} ) };
		const own = { ...( responsive[ view ] || {} ) };
		pairs.forEach( ( p ) => {
			if ( p[ 1 ] === '' || p[ 1 ] === undefined ) {
				delete own[ p[ 0 ] ];
			} else {
				own[ p[ 0 ] ] = p[ 1 ];
			}
		} );
		if ( Object.keys( own ).length ) {
			responsive[ view ] = own;
		} else {
			delete responsive[ view ];
		}
		set( { responsive } );
	}

	/** The views a value can be set on: the rail's dot counts all of them, not only the view on show. */
	const allViews = () => snn.views.devices();


	Object.assign( snn.panel, { ViewSwitch, ViewNote, viewOwn, ViewValue, KeywordLength, globalLayer, setHere, setMany, allViews } );
} )( window.wp );

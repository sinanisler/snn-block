/**
 * SNN color picker: the one color popover of the theme. The block panel (controls.js ColourSwatch and the V button of a
 * color field) and the Global styles window (global-styles.js) both open this, so a color is picked the same way everywhere.
 *
 *   snn.colorPicker.open( {
 *     anchor,          the element the popover sits under (flips above when there is no room)
 *     value,           the current value: a color, var(--x) or a palette slug
 *     groups,          variable groups as the V picker gets them: [ { key, label, kind, items: [ { label, value, color } ] } ]
 *     tab,             'vars' or 'custom' (default: vars when there are colors and the value is not a typed color)
 *     alpha,           false: no opacity (a palette color is #rrggbb)
 *     label,           the dialog's name
 *     onInput( v ),    every move, at most once per frame
 *     onChange( v ),   the final value (a variable click, the end of a drag, Enter, close)
 *     onClose(),
 *   } )  -> { close(), el }
 *
 * Variables first: the Variables tab lists the site's colors (swatch grid + names, searchable); "Custom" is one click
 * away in the same popover: a saturation/brightness area, hue and opacity strips, eyedropper, HEX / RGB / HSL fields,
 * the color before and after, and the last colors picked (kept in this browser).
 *
 * No dependencies; loaded in the block editor and in wp-admin (Global styles).
 */
( function () {
	window.snn = window.snn || {};
	if ( window.snn.colorPicker ) {
		return;
	}
	const i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	const __ = ( s ) => ( i18n ? i18n.__( s, 'snn' ) : s );

	/* ---------- color math ---------- */

	const clamp = ( n, a, b ) => Math.min( b, Math.max( a, n ) );
	let probe = null;
	/** Any CSS color (names, hsl, rgb, hex) as { r, g, b, a } or null. The canvas does the parsing. */
	function parse( text ) {
		const s = String( text || '' ).trim();
		if ( ! s || /^var\(/i.test( s ) || /^currentcolor$/i.test( s ) ) {
			return null;
		}
		if ( /^transparent$/i.test( s ) ) {
			return { r: 0, g: 0, b: 0, a: 0 };
		}
		let m = /^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.exec( s );
		if ( m ) {
			let h = m[ 1 ];
			if ( h.length <= 4 ) {
				h = h.split( '' ).map( ( c ) => c + c ).join( '' );
			}
			return { r: parseInt( h.slice( 0, 2 ), 16 ), g: parseInt( h.slice( 2, 4 ), 16 ), b: parseInt( h.slice( 4, 6 ), 16 ), a: h.length === 8 ? Math.round( ( parseInt( h.slice( 6, 8 ), 16 ) / 255 ) * 100 ) / 100 : 1 };
		}
		probe = probe || document.createElement( 'canvas' ).getContext( '2d' );
		probe.fillStyle = '#010203';
		probe.fillStyle = s;
		const out = probe.fillStyle;
		if ( out === '#010203' && ! /^#?010203$/i.test( s ) ) {
			return null; // not a color
		}
		m = /^#([0-9a-f]{6})$/i.exec( out );
		if ( m ) {
			return parse( out );
		}
		m = /^rgba?\(\s*(\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)$/.exec( out );
		return m ? { r: +m[ 1 ], g: +m[ 2 ], b: +m[ 3 ], a: m[ 4 ] === undefined ? 1 : +m[ 4 ] } : null;
	}
	function rgbToHsv( { r, g, b } ) {
		r /= 255;
		g /= 255;
		b /= 255;
		const max = Math.max( r, g, b );
		const d = max - Math.min( r, g, b );
		let h = 0;
		if ( d ) {
			h = max === r ? ( ( g - b ) / d ) % 6 : max === g ? ( b - r ) / d + 2 : ( r - g ) / d + 4;
			h = ( h * 60 + 360 ) % 360;
		}
		return { h, s: max ? d / max : 0, v: max };
	}
	function hsvToRgb( h, s, v ) {
		const f = ( n ) => {
			const k = ( n + h / 60 ) % 6;
			return Math.round( ( v - v * s * Math.max( 0, Math.min( k, 4 - k, 1 ) ) ) * 255 );
		};
		return { r: f( 5 ), g: f( 3 ), b: f( 1 ) };
	}
	function rgbToHsl( { r, g, b } ) {
		r /= 255;
		g /= 255;
		b /= 255;
		const max = Math.max( r, g, b );
		const min = Math.min( r, g, b );
		const l = ( max + min ) / 2;
		const d = max - min;
		let h = 0;
		if ( d ) {
			h = max === r ? ( ( g - b ) / d ) % 6 : max === g ? ( b - r ) / d + 2 : ( r - g ) / d + 4;
			h = ( h * 60 + 360 ) % 360;
		}
		const s = d ? d / ( 1 - Math.abs( 2 * l - 1 ) ) : 0;
		return { h: Math.round( h ), s: Math.round( s * 100 ), l: Math.round( l * 100 ) };
	}
	const hex2 = ( n ) => clamp( Math.round( n ), 0, 255 ).toString( 16 ).padStart( 2, '0' );
	const toHex = ( c ) => '#' + hex2( c.r ) + hex2( c.g ) + hex2( c.b );
	const roundA = ( a ) => Math.round( a * 100 ) / 100;
	/** The value written: in the chosen format, the short form when opaque. */
	function format( c, fmt ) {
		const a = roundA( c.a );
		if ( fmt === 'rgb' ) {
			return a < 1 ? `rgba(${ c.r }, ${ c.g }, ${ c.b }, ${ a })` : `rgb(${ c.r }, ${ c.g }, ${ c.b })`;
		}
		if ( fmt === 'hsl' ) {
			const l = rgbToHsl( c );
			return a < 1 ? `hsla(${ l.h }, ${ l.s }%, ${ l.l }%, ${ a })` : `hsl(${ l.h }, ${ l.s }%, ${ l.l }%)`;
		}
		return a < 1 ? `rgba(${ c.r }, ${ c.g }, ${ c.b }, ${ a })` : toHex( c );
	}
	const CHECKER = 'repeating-conic-gradient(#d4d4d8 0 25%, #fff 0 50%) 0 0 / 8px 8px';

	/* ---------- memory (this browser) ---------- */

	const store = {
		get( k, d ) {
			try {
				const v = window.localStorage.getItem( 'snn-cp-' + k );
				return v === null ? d : JSON.parse( v );
			} catch ( e ) {
				return d;
			}
		},
		set( k, v ) {
			try {
				window.localStorage.setItem( 'snn-cp-' + k, JSON.stringify( v ) );
			} catch ( e ) {}
		},
	};
	function remember( value ) {
		if ( ! value || /^var\(/.test( value ) ) {
			return;
		}
		const list = store.get( 'recent', [] ).filter( ( v ) => v !== value );
		list.unshift( value );
		store.set( 'recent', list.slice( 0, 10 ) );
	}

	/* ---------- dom ---------- */

	function el( tag, attrs, kids ) {
		const n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( ( k ) => {
			const v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'class' ) {
				n.className = v;
			} else if ( k === 'text' ) {
				n.textContent = v;
			} else if ( k === 'style' ) {
				Object.assign( n.style, v );
			} else if ( k.indexOf( 'on' ) === 0 ) {
				n.addEventListener( k.slice( 2 ), v );
			} else {
				n.setAttribute( k, v === true ? '' : v );
			}
		} );
		( kids || [] ).forEach( ( c ) => c && n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c ) );
		return n;
	}
	const ICON_DROPPER = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="m14.5 6.5 3 3M4 20l1-4 9.5-9.5 3 3L8 19l-4 1Zm11.5-15.5 1.4-1.4a2.1 2.1 0 0 1 3 3L18.5 7.5"/></svg>';

	/** Drag inside an element: fn( x 0..1, y 0..1 ) on down and move, done() on release. */
	function drag( node, fn, done ) {
		node.addEventListener( 'pointerdown', ( e ) => {
			if ( e.button ) {
				return;
			}
			e.preventDefault();
			node.focus();
			const r = node.getBoundingClientRect();
			const at = ( ev ) => fn( clamp( ( ev.clientX - r.left ) / r.width, 0, 1 ), clamp( ( ev.clientY - r.top ) / r.height, 0, 1 ) );
			at( e );
			try {
				node.setPointerCapture( e.pointerId );
			} catch ( x ) {}
			const move = ( ev ) => at( ev );
			const up = () => {
				node.removeEventListener( 'pointermove', move );
				node.removeEventListener( 'pointerup', up );
				node.removeEventListener( 'pointercancel', up );
				document.documentElement.classList.remove( 'snn-cp-dragging' );
				done();
			};
			document.documentElement.classList.add( 'snn-cp-dragging' );
			node.addEventListener( 'pointermove', move );
			node.addEventListener( 'pointerup', up );
			node.addEventListener( 'pointercancel', up );
		} );
	}

	let current = null;

	function open( opts ) {
		if ( current ) {
			current.close();
		}
		const o = Object.assign( { groups: [], alpha: true, label: __( 'Color' ) }, opts || {} );
		const start = String( o.value || '' ).trim();
		const colorGroups = ( o.groups || [] )
			.map( ( g ) => ( { key: g.key, label: g.label, items: ( g.items || [] ).filter( ( it ) => it.color ) } ) )
			.filter( ( g ) => g.items.length );
		const allItems = colorGroups.reduce( ( all, g ) => all.concat( g.items ), [] );
		const startItem = allItems.find( ( it ) => it.value === start );
		const startColor = parse( startItem ? startItem.color : start ) || ( o.resolve && parse( o.resolve( start ) ) ) || null;
		let tab = o.tab || ( colorGroups.length && ( ! start || startItem || /^var\(/.test( start ) || ! startColor ) ? 'vars' : 'custom' );
		if ( ! colorGroups.length ) {
			tab = 'custom';
		}

		// State of the custom picker: hue/sat/value + alpha, so the hue holds at grey and black.
		const base = startColor || { r: 124, g: 92, b: 255, a: 1 };
		let hsv = rgbToHsv( base );
		let alpha = o.alpha ? base.a : 1;
		let fmt = store.get( 'format', 'hex' );
		let last = start; // the value the block holds
		let frame = 0;
		let waiting = null;
		let closed = false;

		const rgb = () => Object.assign( hsvToRgb( hsv.h, hsv.s, hsv.v ), { a: alpha } );
		const send = ( v ) => {
			waiting = v;
			if ( ! frame ) {
				frame = requestAnimationFrame( () => {
					frame = 0;
					if ( waiting !== null && waiting !== last ) {
						last = waiting;
						o.onInput && o.onInput( waiting );
					}
					waiting = null;
				} );
			}
		};
		const flushInput = () => {
			if ( frame ) {
				cancelAnimationFrame( frame );
				frame = 0;
			}
			if ( waiting !== null && waiting !== last ) {
				last = waiting;
				o.onInput && o.onInput( waiting );
			}
			waiting = null;
		};
		const commit = ( v ) => {
			flushInput();
			if ( v !== undefined ) {
				last = v;
			}
			o.onChange && o.onChange( last );
			remember( last );
			drawRecent();
		};

		/* --- head: tabs --- */
		const tabVars = el( 'button', { type: 'button', class: 'snn-cp-tab', role: 'tab', text: __( 'Variables' ), onclick: () => show( 'vars' ) } );
		const tabCustom = el( 'button', { type: 'button', class: 'snn-cp-tab', role: 'tab', text: __( 'Custom' ), onclick: () => show( 'custom' ) } );
		const preview = el( 'span', { class: 'snn-cp-preview', title: __( 'Before / after' ) }, [
			el( 'span', { class: 'snn-cp-preview-old', style: { background: `linear-gradient(${ start ? ( startItem ? startItem.color : start ) : 'transparent' },${ start ? ( startItem ? startItem.color : start ) : 'transparent' }), ${ CHECKER }` } } ),
			el( 'span', { class: 'snn-cp-preview-new' } ),
		] );
		const head = el( 'div', { class: 'snn-cp-head' }, [ colorGroups.length ? el( 'div', { class: 'snn-cp-tabs', role: 'tablist' }, [ tabVars, tabCustom ] ) : el( 'span', { class: 'snn-cp-title', text: o.label } ), preview ] );

		/* --- variables pane --- */
		const search = el( 'input', { type: 'search', class: 'snn-cp-search', placeholder: __( 'Search colors' ), 'aria-label': __( 'Search colors' ), spellcheck: 'false', oninput: () => drawVars() } );
		const varList = el( 'div', { class: 'snn-cp-vars' } );
		const varName = el( 'div', { class: 'snn-cp-varname' } );
		let view = store.get( 'view', 'grid' );
		const viewBtn = el( 'button', { type: 'button', class: 'snn-cp-icon', title: __( 'Grid or list' ), 'aria-label': __( 'Grid or list' ), onclick: () => {
			view = view === 'grid' ? 'list' : 'grid';
			store.set( 'view', view );
			drawVars();
		} } );
		function showName( it ) {
			varName.innerHTML = '';
			if ( it ) {
				varName.append( el( 'span', { class: 'snn-cp-chip', style: { background: it.color } } ), el( 'b', { text: '--' + it.label.replace( /^--/, '' ) } ), el( 'code', { text: it.color } ) );
			} else {
				varName.append( el( 'span', { class: 'snn-cp-muted', text: startItem ? '' : __( 'Click a color to use the variable. It follows the color when the palette changes.' ) } ) );
				if ( startItem ) {
					showName( startItem );
				}
			}
		}
		function drawVars() {
			const q = search.value.trim().toLowerCase();
			viewBtn.innerHTML = view === 'grid' ? '<svg viewBox="0 0 16 16" width="14" height="14"><path d="M2 4h12M2 8h12M2 12h12" stroke="currentColor" stroke-width="1.6"/></svg>' : '<svg viewBox="0 0 16 16" width="14" height="14"><path d="M2 2h5v5H2zM9 2h5v5H9zM2 9h5v5H2zM9 9h5v5H9z" fill="currentColor"/></svg>';
			varList.innerHTML = '';
			varList.className = 'snn-cp-vars is-' + view;
			let count = 0;
			colorGroups.forEach( ( g ) => {
				const items = g.items.filter( ( it ) => ! q || it.label.toLowerCase().indexOf( q ) !== -1 || String( it.color ).toLowerCase().indexOf( q ) !== -1 );
				if ( ! items.length ) {
					return;
				}
				count += items.length;
				varList.append( el( 'div', { class: 'snn-cp-group', text: g.label } ) );
				varList.append( el( 'div', { class: 'snn-cp-items' }, items.map( ( it ) =>
					el( 'button', {
						type: 'button',
						class: 'snn-cp-var' + ( it.value === start ? ' is-on' : '' ),
						'aria-label': it.label,
						'aria-pressed': it.value === start ? 'true' : 'false',
						title: view === 'grid' ? '--' + it.label.replace( /^--/, '' ) + '  ' + it.color : null,
						onmouseenter: () => showName( it ),
						onfocus: () => showName( it ),
						onmouseleave: () => showName( null ),
						onclick: () => {
							commit( it.value );
							close();
						},
					}, [ el( 'span', { class: 'snn-cp-chip', style: { background: `linear-gradient(${ it.color },${ it.color }), ${ CHECKER }` } } ), view === 'list' ? el( 'span', { class: 'snn-cp-var-label', text: it.label } ) : null, view === 'list' ? el( 'code', { text: it.color } ) : null ] )
				) ) );
			} );
			if ( ! count ) {
				varList.append( el( 'div', { class: 'snn-cp-muted snn-cp-empty', text: __( 'No color matches.' ) } ) );
			}
		}
		const varsPane = el( 'div', { class: 'snn-cp-pane snn-cp-pane-vars' }, [
			el( 'div', { class: 'snn-cp-searchrow' }, [ search, viewBtn ] ),
			varList,
			varName,
			el( 'button', { type: 'button', class: 'snn-cp-tocustom', onclick: () => show( 'custom' ) }, [ el( 'span', { class: 'snn-cp-rainbow' } ), __( 'Custom color' ), el( 'span', { class: 'snn-cp-arrow', text: '→' } ) ] ),
		] );

		/* --- custom pane --- */
		const knob = el( 'span', { class: 'snn-cp-knob' } );
		const area = el( 'div', { class: 'snn-cp-area', tabindex: '0', role: 'slider', 'aria-label': __( 'Saturation and brightness' ) }, [ el( 'div', { class: 'snn-cp-area-w' } ), el( 'div', { class: 'snn-cp-area-b' } ), knob ] );
		const hueThumb = el( 'span', { class: 'snn-cp-thumb' } );
		const hue = el( 'div', { class: 'snn-cp-strip snn-cp-hue', tabindex: '0', role: 'slider', 'aria-label': __( 'Hue' ), 'aria-valuemin': '0', 'aria-valuemax': '360' }, [ hueThumb ] );
		const alphaFill = el( 'span', { class: 'snn-cp-alpha-fill' } );
		const alphaThumb = el( 'span', { class: 'snn-cp-thumb' } );
		const alphaStrip = el( 'div', { class: 'snn-cp-strip snn-cp-alpha', tabindex: '0', role: 'slider', 'aria-label': __( 'Opacity' ), 'aria-valuemin': '0', 'aria-valuemax': '100' }, [ alphaFill, alphaThumb ] );
		const dropper = window.EyeDropper
			? el( 'button', { type: 'button', class: 'snn-cp-icon snn-cp-dropper', title: __( 'Pick a color from the screen' ), 'aria-label': __( 'Pick a color from the screen' ), onclick: async () => {
				try {
					picking = true;
					const res = await new window.EyeDropper().open();
					const c = parse( res.sRGBHex );
					if ( c ) {
						hsv = rgbToHsv( c );
						update( true );
						commit();
					}
				} catch ( e ) {
				} finally {
					picking = false;
				}
			} } )
			: null;
		if ( dropper ) {
			dropper.innerHTML = ICON_DROPPER;
		}
		const fmtSel = el( 'select', { class: 'snn-cp-fmt', 'aria-label': __( 'Format' ), onchange: () => {
			fmt = fmtSel.value;
			store.set( 'format', fmt );
			drawFields();
			send( format( rgb(), fmt ) );
			commit();
		} }, [ 'hex', 'rgb', 'hsl' ].map( ( f ) => el( 'option', { value: f, text: f.toUpperCase() } ) ) );
		const fields = el( 'div', { class: 'snn-cp-fields' } );
		const recent = el( 'div', { class: 'snn-cp-recent' } );

		function numField( label, value, max, onset ) {
			const i = el( 'input', { type: 'text', inputmode: 'numeric', class: 'snn-cp-num', value: String( value ), 'aria-label': label, spellcheck: 'false' } );
			const apply = () => {
				const n = parseFloat( i.value );
				if ( ! isNaN( n ) ) {
					onset( clamp( n, 0, max ) );
					update( false, i );
				}
			};
			i.addEventListener( 'input', apply );
			i.addEventListener( 'keydown', ( e ) => {
				if ( e.key === 'ArrowUp' || e.key === 'ArrowDown' ) {
					e.preventDefault();
					const n = clamp( ( parseFloat( i.value ) || 0 ) + ( e.key === 'ArrowUp' ? 1 : -1 ) * ( e.shiftKey ? 10 : 1 ), 0, max );
					i.value = String( n );
					apply();
				}
				if ( e.key === 'Enter' ) {
					commit();
				}
			} );
			i.addEventListener( 'change', () => commit() );
			return el( 'label', { class: 'snn-cp-numwrap' }, [ i, el( 'span', { text: label } ) ] );
		}
		function drawFields() {
			fields.innerHTML = '';
			fmtSel.value = fmt;
			const c = rgb();
			if ( fmt === 'hex' ) {
				const i = el( 'input', { type: 'text', class: 'snn-cp-hex', value: toHex( c ).slice( 1 ), maxlength: '9', spellcheck: 'false', 'aria-label': 'HEX' } );
				i.addEventListener( 'input', () => {
					const p = parse( i.value );
					if ( p && /^#?[0-9a-f]{3,8}$/i.test( i.value.trim() ) ) {
						hsv = rgbToHsv( p );
						if ( o.alpha && /^#?([0-9a-f]{4}|[0-9a-f]{8})$/i.test( i.value.trim() ) ) {
							alpha = p.a;
						}
						i.classList.remove( 'is-invalid' );
						update( false, i );
					} else {
						i.classList.add( 'is-invalid' );
					}
				} );
				i.addEventListener( 'paste', ( e ) => {
					// A pasted rgb()/hsl()/name works too.
					const text = ( e.clipboardData || window.clipboardData ).getData( 'text' );
					const p = parse( text );
					if ( p && ! /^#?[0-9a-f]{3,8}$/i.test( text.trim() ) ) {
						e.preventDefault();
						hsv = rgbToHsv( p );
						alpha = o.alpha ? p.a : 1;
						update( true );
						commit();
					}
				} );
				i.addEventListener( 'keydown', ( e ) => e.key === 'Enter' && ( commit(), close() ) );
				i.addEventListener( 'change', () => commit() );
				fields.append( el( 'label', { class: 'snn-cp-numwrap is-hex' }, [ el( 'span', { class: 'snn-cp-hash', text: '#' } ), i, el( 'span', { text: 'HEX' } ) ] ) );
			} else if ( fmt === 'rgb' ) {
				fields.append(
					numField( 'R', c.r, 255, ( n ) => ( hsv = rgbToHsv( Object.assign( rgb(), { r: n } ) ) ) ),
					numField( 'G', c.g, 255, ( n ) => ( hsv = rgbToHsv( Object.assign( rgb(), { g: n } ) ) ) ),
					numField( 'B', c.b, 255, ( n ) => ( hsv = rgbToHsv( Object.assign( rgb(), { b: n } ) ) ) )
				);
			} else {
				const l = rgbToHsl( c );
				const fromHsl = ( hh, ss, ll ) => {
					probe = probe || document.createElement( 'canvas' ).getContext( '2d' );
					const p = parse( `hsl(${ hh }, ${ ss }%, ${ ll }%)` );
					const keepHue = hsv.h;
					hsv = rgbToHsv( p );
					if ( ! ss || ! ll || ll === 100 ) {
						hsv.h = hh || keepHue;
					}
				};
				fields.append(
					numField( 'H', l.h, 360, ( n ) => fromHsl( n, rgbToHsl( rgb() ).s, rgbToHsl( rgb() ).l ) ),
					numField( 'S', l.s, 100, ( n ) => fromHsl( hsv.h, n, rgbToHsl( rgb() ).l ) ),
					numField( 'L', l.l, 100, ( n ) => fromHsl( hsv.h, rgbToHsl( rgb() ).s, n ) )
				);
			}
			if ( o.alpha ) {
				fields.append( numField( 'A %', Math.round( alpha * 100 ), 100, ( n ) => ( alpha = n / 100 ) ) );
			}
		}
		function drawRecent() {
			const list = store.get( 'recent', [] ).filter( ( v ) => parse( v ) && ( o.alpha || parse( v ).a === 1 ) );
			recent.innerHTML = '';
			if ( ! list.length ) {
				return;
			}
			recent.append( el( 'span', { class: 'snn-cp-group', text: __( 'Recent' ) } ) );
			recent.append( el( 'div', { class: 'snn-cp-items' }, list.map( ( v ) =>
				el( 'button', { type: 'button', class: 'snn-cp-var', title: v, 'aria-label': v, onclick: () => {
					const p = parse( v );
					hsv = rgbToHsv( p );
					alpha = p.a;
					update( true );
					commit();
				} }, [ el( 'span', { class: 'snn-cp-chip', style: { background: `linear-gradient(${ v },${ v }), ${ CHECKER }` } } ) ] )
			) ) );
		}
		const customPane = el( 'div', { class: 'snn-cp-pane snn-cp-pane-custom' }, [
			area,
			el( 'div', { class: 'snn-cp-row' }, [ dropper, el( 'div', { class: 'snn-cp-strips' }, [ hue, o.alpha ? alphaStrip : null ] ) ] ),
			el( 'div', { class: 'snn-cp-row snn-cp-inputs' }, [ fmtSel, fields ] ),
			recent,
		] );

		/** Paint everything from the state. send: write the value. skip: the field being typed in keeps its text. */
		function update( sendIt, skip ) {
			const c = rgb();
			const pure = hsvToRgb( hsv.h, 1, 1 );
			area.style.background = toHex( pure );
			knob.style.left = hsv.s * 100 + '%';
			knob.style.top = ( 1 - hsv.v ) * 100 + '%';
			knob.style.background = toHex( c );
			hueThumb.style.left = ( hsv.h / 360 ) * 100 + '%';
			hueThumb.style.background = toHex( pure );
			hue.setAttribute( 'aria-valuenow', String( Math.round( hsv.h ) ) );
			alphaFill.style.background = `linear-gradient(90deg, rgba(${ c.r },${ c.g },${ c.b },0), ${ toHex( c ) })`;
			alphaThumb.style.left = alpha * 100 + '%';
			alphaThumb.style.background = `linear-gradient(rgba(${ c.r },${ c.g },${ c.b },${ alpha }),rgba(${ c.r },${ c.g },${ c.b },${ alpha })), ${ CHECKER }`;
			alphaStrip.setAttribute( 'aria-valuenow', String( Math.round( alpha * 100 ) ) );
			preview.lastChild.style.background = `linear-gradient(${ format( c, 'rgb' ) },${ format( c, 'rgb' ) }), ${ CHECKER }`;
			if ( ! skip ) {
				drawFields();
			} else {
				// Refresh the other fields only.
				Array.from( fields.querySelectorAll( 'input' ) ).forEach( ( i ) => {
					if ( i === skip ) {
						return;
					}
					const lab = i.getAttribute( 'aria-label' );
					const l = rgbToHsl( c );
					const map = { R: c.r, G: c.g, B: c.b, H: l.h, S: l.s, L: l.l, 'A %': Math.round( alpha * 100 ), HEX: toHex( c ).slice( 1 ) };
					if ( map[ lab ] !== undefined ) {
						i.value = String( map[ lab ] );
					}
				} );
			}
			if ( sendIt !== false || skip ) {
				send( format( c, fmt ) );
			}
		}

		drag( area, ( x, y ) => {
			hsv.s = x;
			hsv.v = 1 - y;
			update( true );
		}, () => commit() );
		drag( hue, ( x ) => {
			hsv.h = x * 360;
			update( true );
		}, () => commit() );
		drag( alphaStrip, ( x ) => {
			alpha = roundA( x );
			update( true );
		}, () => commit() );
		const keys = ( node, fn ) => node.addEventListener( 'keydown', ( e ) => {
			const step = e.shiftKey ? 10 : 1;
			const d = { ArrowLeft: [ -step, 0 ], ArrowRight: [ step, 0 ], ArrowUp: [ 0, step ], ArrowDown: [ 0, -step ] }[ e.key ];
			if ( d ) {
				e.preventDefault();
				fn( d[ 0 ], d[ 1 ] );
				update( true );
			}
		} );
		keys( area, ( dx, dy ) => {
			hsv.s = clamp( hsv.s + dx / 100, 0, 1 );
			hsv.v = clamp( hsv.v + dy / 100, 0, 1 );
		} );
		keys( hue, ( dx, dy ) => ( hsv.h = clamp( hsv.h + dx + dy, 0, 360 ) ) );
		keys( alphaStrip, ( dx, dy ) => ( alpha = roundA( clamp( alpha + ( dx + dy ) / 100, 0, 1 ) ) ) );
		[ area, hue, alphaStrip ].forEach( ( n ) => n.addEventListener( 'keyup', ( e ) => /^Arrow/.test( e.key ) && commit() ) );

		/* --- shell --- */
		const node = el( 'div', { class: 'snn-cp', role: 'dialog', 'aria-label': o.label }, [ head, varsPane, customPane ] );
		node.addEventListener( 'mousedown', ( e ) => e.stopPropagation() ); // Global styles closes its own popovers on outside clicks.
		node.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				e.stopPropagation();
				close();
				o.anchor && o.anchor.focus && o.anchor.focus();
			}
		} );

		function show( which ) {
			tab = which;
			varsPane.hidden = which !== 'vars';
			customPane.hidden = which !== 'custom';
			tabVars.classList.toggle( 'is-on', which === 'vars' );
			tabCustom.classList.toggle( 'is-on', which === 'custom' );
			tabVars.setAttribute( 'aria-selected', which === 'vars' ? 'true' : 'false' );
			tabCustom.setAttribute( 'aria-selected', which === 'custom' ? 'true' : 'false' );
			place();
			setTimeout( () => {
				const f = which === 'vars' ? search : area;
				f && f.focus( { preventScroll: true } );
			} );
		}

		function place() {
			if ( ! o.anchor || ! node.isConnected ) {
				return;
			}
			const a = o.anchor.getBoundingClientRect();
			const w = node.offsetWidth;
			const hgt = node.offsetHeight;
			let left = a.left;
			if ( left + w > window.innerWidth - 8 ) {
				left = Math.max( 8, a.right - w );
			}
			left = clamp( left, 8, Math.max( 8, window.innerWidth - w - 8 ) );
			const below = window.innerHeight - a.bottom - 8;
			let top = below >= hgt || below >= a.top ? a.bottom + 6 : a.top - hgt - 6;
			top = clamp( top, 8, Math.max( 8, window.innerHeight - hgt - 8 ) );
			node.style.left = left + 'px';
			node.style.top = top + 'px';
		}

		let picking = false;
		const outside = ( e ) => {
			if ( picking || node.contains( e.target ) || ( o.anchor && o.anchor.contains( e.target ) ) || ( o.keepOpen && o.keepOpen.some( ( k ) => k && k.contains( e.target ) ) ) ) {
				return;
			}
			close();
		};
		const blur = () => {
			// A click in the editor canvas (an iframe) blurs this window.
			setTimeout( () => {
				if ( ! picking && document.activeElement && document.activeElement.tagName === 'IFRAME' ) {
					close();
				}
			} );
		};
		const reflow = () => place();

		function close() {
			if ( closed ) {
				return;
			}
			closed = true;
			flushInput();
			if ( tab === 'custom' && last !== start ) {
				o.onChange && o.onChange( last );
				remember( last );
			}
			node.remove();
			document.removeEventListener( 'pointerdown', outside, true );
			window.removeEventListener( 'blur', blur );
			window.removeEventListener( 'resize', reflow );
			window.removeEventListener( 'scroll', reflow, true );
			if ( current && current.el === node ) {
				current = null;
			}
			o.onClose && o.onClose();
		}

		document.body.appendChild( node );
		drawVars();
		showName( null );
		update( false );
		drawRecent();
		show( tab );
		setTimeout( () => {
			document.addEventListener( 'pointerdown', outside, true );
			window.addEventListener( 'blur', blur );
			window.addEventListener( 'resize', reflow );
			window.addEventListener( 'scroll', reflow, true );
		} );
		current = { close, el: node, isFor: ( a ) => a === o.anchor };
		return current;
	}

	window.snn.colorPicker = {
		open,
		parse,
		format,
		/** The popover open for this anchor, if any (a second click on the swatch closes it). */
		isOpenFor: ( a ) => !! ( current && current.isFor( a ) ),
		close: () => current && current.close(),
	};
} )();

/**
 * SNN color picker: the one color popover of the theme. The block panel (controls.js ColourSwatch and the V button of a
 * color field) and the Global styles window (global-styles.js) both open this, so a color is picked the same way everywhere.
 *
 *   snn.colorPicker.open( {
 *     anchor,          the element the popover sits under (flips above when there is no room)
 *     value,           the current value: any CSS color, var(--x), color-mix(...), a relative color, a palette slug
 *     groups,          variable groups as the V picker gets them: [ { key, label, kind, items: [ { label, value, color } ] } ]
 *     tab,             'vars' or 'custom' (default: vars when there are colors and the value is not a typed color)
 *     alpha,           false: no opacity
 *     free,            false: only a plain color comes out (a palette color is #rrggbb): no CSS field, no variables in it
 *     formats,         the formats offered (default: all of FORMATS)
 *     resolve( v ),    optional: the color a value stands for, where the caller knows better (Global styles' slugs)
 *     label,           the dialog's name
 *     onInput( v ),    every move, at most once per frame
 *     onChange( v ),   the final value (a variable click, the end of a drag, Enter, close)
 *     onClose(),
 *   } )  -> { close(), el }
 *
 * Variables first: the Variables tab lists the site's colors (swatch grid or list, searchable). Custom is one click away:
 * a saturation/brightness area, hue and opacity strips, eyedropper, every CSS color format (HEX, RGB, HSL, HWB, LAB, LCH,
 * OKLAB, OKLCH, Display P3), and a CSS field that takes ANY valid color: color-mix(), relative colors
 * (oklch(from var(--x) l c h / 50%)), light-dark(), calc() inside, variables anywhere. Picking a variable as the base
 * keeps the color linked: the opacity then writes a relative color of that variable, so it follows the palette.
 *
 * snn.colorPicker.valid( v ) is the one rule for what a color value may be (style-props.js and Global styles use it;
 * SNN_Style::color() in PHP is the same rule). No dependencies; loaded in the block editor and in wp-admin.
 */
( function () {
	window.snn = window.snn || {};
	if ( window.snn.colorPicker ) {
		return;
	}
	const i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;
	const __ = ( s ) => ( i18n ? i18n.__( s, 'snn' ) : s );

	/* ---------- the rule: what a color value may be ---------- */

	const NAMED = {};
	'aliceblue:f0f8ff antiquewhite:faebd7 aqua:00ffff aquamarine:7fffd4 azure:f0ffff beige:f5f5dc bisque:ffe4c4 black:000000 blanchedalmond:ffebcd blue:0000ff blueviolet:8a2be2 brown:a52a2a burlywood:deb887 cadetblue:5f9ea0 chartreuse:7fff00 chocolate:d2691e coral:ff7f50 cornflowerblue:6495ed cornsilk:fff8dc crimson:dc143c cyan:00ffff darkblue:00008b darkcyan:008b8b darkgoldenrod:b8860b darkgray:a9a9a9 darkgreen:006400 darkgrey:a9a9a9 darkkhaki:bdb76b darkmagenta:8b008b darkolivegreen:556b2f darkorange:ff8c00 darkorchid:9932cc darkred:8b0000 darksalmon:e9967a darkseagreen:8fbc8f darkslateblue:483d8b darkslategray:2f4f4f darkslategrey:2f4f4f darkturquoise:00ced1 darkviolet:9400d3 deeppink:ff1493 deepskyblue:00bfff dimgray:696969 dimgrey:696969 dodgerblue:1e90ff firebrick:b22222 floralwhite:fffaf0 forestgreen:228b22 fuchsia:ff00ff gainsboro:dcdcdc ghostwhite:f8f8ff gold:ffd700 goldenrod:daa520 gray:808080 green:008000 greenyellow:adff2f grey:808080 honeydew:f0fff0 hotpink:ff69b4 indianred:cd5c5c indigo:4b0082 ivory:fffff0 khaki:f0e68c lavender:e6e6fa lavenderblush:fff0f5 lawngreen:7cfc00 lemonchiffon:fffacd lightblue:add8e6 lightcoral:f08080 lightcyan:e0ffff lightgoldenrodyellow:fafad2 lightgray:d3d3d3 lightgreen:90ee90 lightgrey:d3d3d3 lightpink:ffb6c1 lightsalmon:ffa07a lightseagreen:20b2aa lightskyblue:87cefa lightslategray:778899 lightslategrey:778899 lightsteelblue:b0c4de lightyellow:ffffe0 lime:00ff00 limegreen:32cd32 linen:faf0e6 magenta:ff00ff maroon:800000 mediumaquamarine:66cdaa mediumblue:0000cd mediumorchid:ba55d3 mediumpurple:9370db mediumseagreen:3cb371 mediumslateblue:7b68ee mediumspringgreen:00fa9a mediumturquoise:48d1cc mediumvioletred:c71585 midnightblue:191970 mintcream:f5fffa mistyrose:ffe4e1 moccasin:ffe4b5 navajowhite:ffdead navy:000080 oldlace:fdf5e6 olive:808000 olivedrab:6b8e23 orange:ffa500 orangered:ff4500 orchid:da70d6 palegoldenrod:eee8aa palegreen:98fb98 paleturquoise:afeeee palevioletred:db7093 papayawhip:ffefd5 peachpuff:ffdab9 peru:cd853f pink:ffc0cb plum:dda0dd powderblue:b0e0e6 purple:800080 rebeccapurple:663399 red:ff0000 rosybrown:bc8f8f royalblue:4169e1 saddlebrown:8b4513 salmon:fa8072 sandybrown:f4a460 seagreen:2e8b57 seashell:fff5ee sienna:a0522d silver:c0c0c0 skyblue:87ceeb slateblue:6a5acd slategray:708090 slategrey:708090 snow:fffafa springgreen:00ff7f steelblue:4682b4 tan:d2b48c teal:008080 thistle:d8bfd8 tomato:ff6347 turquoise:40e0d0 violet:ee82ee wheat:f5deb3 white:ffffff whitesmoke:f5f5f5 yellow:ffff00 yellowgreen:9acd32'
		.split( ' ' )
		.forEach( ( p ) => {
			const [ n, h ] = p.split( ':' );
			NAMED[ n ] = '#' + h;
		} );
	// A value starts with one of these (a whole color); FUNCS may sit inside.
	const TOP = [ 'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix', 'var', 'light-dark' ];
	const FUNCS = TOP.concat( [ 'calc', 'min', 'max', 'clamp', 'round', 'abs', 'sign', 'mod', 'rem', 'pow', 'sqrt', 'sin', 'cos', 'tan', 'exp', 'log', 'hypot' ] );
	const WORDS = 'from in none hsl hwb lab lch oklab oklch srgb srgb-linear display-p3 a98-rgb prophoto-rgb rec2020 xyz xyz-d50 xyz-d65 shorter longer increasing decreasing hue r g b h s l w c a x y z alpha transparent currentcolor e pi infinity nearest up down to-zero'.split( ' ' );

	/**
	 * Is this a color value? Hex, a named color, transparent, currentColor, or one call of a color function (any CSS
	 * color syntax, with var(--x), calc() and the rest inside). Only these characters, these words and balanced
	 * brackets pass, so nothing else can reach the stylesheet. The browser's own check (CSS.supports) comes on top in
	 * the picker; PHP (SNN_Style::color) has the same rule.
	 */
	function valid( value ) {
		const v = String( value || '' ).trim();
		if ( ! v || v.length > 400 ) {
			return false;
		}
		if ( /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test( v ) ) {
			return true;
		}
		if ( ! /^[a-z0-9#.,%()\s\/+\-*_]+$/i.test( v ) ) {
			return false;
		}
		let s = v.toLowerCase();
		if ( NAMED[ s ] || s === 'transparent' || s === 'currentcolor' ) {
			return true;
		}
		const head = /^([a-z-]+)\(/.exec( s );
		if ( ! head || TOP.indexOf( head[ 1 ] ) === -1 ) {
			return false;
		}
		let depth = 0;
		for ( let i = 0; i < s.length; i++ ) {
			if ( s[ i ] === '(' ) {
				depth++;
			} else if ( s[ i ] === ')' ) {
				depth--;
				if ( depth < 0 || ( depth === 0 && i !== s.length - 1 ) ) {
					return false;
				}
			}
			if ( depth > 8 ) {
				return false;
			}
		}
		if ( depth ) {
			return false;
		}
		s = s.replace( /var\(\s*--[a-z_][a-z0-9_-]*\s*/g, 'var( ' );
		if ( s.indexOf( '--' ) !== -1 ) {
			return false;
		}
		s = s.replace( /#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})(?![0-9a-z])/g, ' ' );
		if ( s.indexOf( '#' ) !== -1 ) {
			return false;
		}
		s = s.replace( /(?<![a-z0-9_-])[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?(deg|grad|rad|turn|%)?(?![a-z0-9])/g, ' ' );
		let ok = true;
		s = s.replace( /([a-z][a-z0-9-]*)\s*\(/g, ( m, f ) => {
			if ( FUNCS.indexOf( f ) === -1 ) {
				ok = false;
			}
			return ' ( ';
		} );
		s = s.replace( /[a-z_][a-z0-9_-]*/g, ( w ) => {
			if ( WORDS.indexOf( w ) === -1 && ! NAMED[ w ] ) {
				ok = false;
			}
			return ' ';
		} );
		return ok && ! /\d/.test( s );
	}

	/* ---------- color math ---------- */

	const clamp = ( n, a, b ) => Math.min( b, Math.max( a, n ) );
	let probe = null;
	let probeEl = null;
	/** The sRGB pixel of any CSS color the browser can paint (lab, oklch, color-mix, relative colors). Null when not one. */
	function paint( css ) {
		if ( ! window.CSS || ! CSS.supports || ! CSS.supports( 'color', css ) ) {
			return null;
		}
		// The browser works out color-mix() and relative colors; the canvas then gives the sRGB of the result.
		probeEl = probeEl || Object.assign( document.createElement( 'i' ), { hidden: true } );
		if ( ! probeEl.isConnected ) {
			document.body.appendChild( probeEl );
		}
		probeEl.style.color = '';
		probeEl.style.color = css;
		const computed = getComputedStyle( probeEl ).color;
		probe = probe || document.createElement( 'canvas' ).getContext( '2d', { willReadFrequently: true } );
		probe.clearRect( 0, 0, 1, 1 );
		probe.fillStyle = '#000';
		probe.fillStyle = computed;
		probe.fillRect( 0, 0, 1, 1 );
		const d = probe.getImageData( 0, 0, 1, 1 ).data;
		return { r: d[ 0 ], g: d[ 1 ], b: d[ 2 ], a: Math.round( ( d[ 3 ] / 255 ) * 100 ) / 100 };
	}
	/** Any CSS color as { r, g, b, a } (sRGB, clipped), or null. var() must be replaced first (see substitute). */
	function parse( text ) {
		const s = String( text || '' ).trim();
		if ( ! s || /var\(/i.test( s ) || /^currentcolor$/i.test( s ) ) {
			return null;
		}
		if ( /^transparent$/i.test( s ) ) {
			return { r: 0, g: 0, b: 0, a: 0 };
		}
		const named = NAMED[ s.toLowerCase() ];
		const m = /^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.exec( named || s );
		if ( m ) {
			let h = m[ 1 ];
			if ( h.length <= 4 ) {
				h = h.split( '' ).map( ( c ) => c + c ).join( '' );
			}
			return { r: parseInt( h.slice( 0, 2 ), 16 ), g: parseInt( h.slice( 2, 4 ), 16 ), b: parseInt( h.slice( 4, 6 ), 16 ), a: h.length === 8 ? Math.round( ( parseInt( h.slice( 6, 8 ), 16 ) / 255 ) * 100 ) / 100 : 1 };
		}
		return paint( s );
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
		return { h, s: d ? ( d / ( 1 - Math.abs( 2 * l - 1 ) ) ) * 100 : 0, l: l * 100 };
	}
	const lin = ( c ) => ( ( c /= 255 ) <= 0.04045 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) );
	const gam = ( c ) => ( c <= 0.0031308 ? 12.92 * c : 1.055 * Math.pow( c, 1 / 2.4 ) - 0.055 );
	function xyz( c ) {
		const r = lin( c.r );
		const g = lin( c.g );
		const b = lin( c.b );
		return [ 0.4123908 * r + 0.3575843 * g + 0.1804808 * b, 0.212639 * r + 0.7151687 * g + 0.0721923 * b, 0.0193308 * r + 0.1191948 * g + 0.9505322 * b ];
	}
	function toLab( c ) {
		const [ X, Y, Z ] = xyz( c );
		const x = ( 1.0479298 * X + 0.0229469 * Y - 0.0501923 * Z ) / 0.96422;
		const y = 0.0296278 * X + 0.9904344 * Y - 0.0170738 * Z;
		const z = ( -0.009243 * X + 0.0150552 * Y + 0.7518743 * Z ) / 0.82521;
		const f = ( t ) => ( t > 216 / 24389 ? Math.cbrt( t ) : ( ( 24389 / 27 ) * t + 16 ) / 116 );
		return [ 116 * f( y ) - 16, 500 * ( f( x ) - f( y ) ), 200 * ( f( y ) - f( z ) ) ];
	}
	function toOklab( c ) {
		const r = lin( c.r );
		const g = lin( c.g );
		const b = lin( c.b );
		const l = Math.cbrt( 0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b );
		const m = Math.cbrt( 0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b );
		const s = Math.cbrt( 0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b );
		return [ 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s, 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s, 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s ];
	}
	const polar = ( [ L, a, b ] ) => {
		const C = Math.hypot( a, b );
		return [ L, C, C < 1e-4 ? 0 : ( ( Math.atan2( b, a ) * 180 ) / Math.PI + 360 ) % 360 ];
	};
	function toP3( c ) {
		const [ X, Y, Z ] = xyz( c );
		return [ 2.4934969 * X - 0.9313836 * Y - 0.4027108 * Z, -0.829489 * X + 1.7626641 * Y + 0.0236247 * Z, 0.0358458 * X - 0.0761724 * Y + 0.9568845 * Z ].map( ( v ) => clamp( gam( v ), 0, 1 ) );
	}
	const hex2 = ( n ) => clamp( Math.round( n ), 0, 255 ).toString( 16 ).padStart( 2, '0' );
	const toHex = ( c ) => '#' + hex2( c.r ) + hex2( c.g ) + hex2( c.b );
	const roundA = ( a ) => Math.round( a * 100 ) / 100;
	const num = ( n, d ) => String( Math.round( n * Math.pow( 10, d ) ) / Math.pow( 10, d ) );

	/**
	 * The formats: the channels each shows (label, min, max, decimals) and how a color gives them. css( ch, a ) writes the
	 * value; a typed channel goes back through the browser (parse), so every format edits the same color.
	 */
	const FORMATS = {
		hex: { label: 'HEX' },
		rgb: { label: 'RGB', ch: [ [ 'R', 0, 255, 0 ], [ 'G', 0, 255, 0 ], [ 'B', 0, 255, 0 ] ], of: ( c ) => [ c.r, c.g, c.b ], css: ( v, a ) => `rgb(${ v[ 0 ] } ${ v[ 1 ] } ${ v[ 2 ] }${ a } )`.replace( ' )', ')' ) },
		hsl: { label: 'HSL', ch: [ [ 'H', 0, 360, 0 ], [ 'S', 0, 100, 0 ], [ 'L', 0, 100, 0 ] ], of: ( c ) => { const l = rgbToHsl( c ); return [ l.h, l.s, l.l ]; }, css: ( v, a ) => `hsl(${ v[ 0 ] } ${ v[ 1 ] }% ${ v[ 2 ] }%${ a })` },
		hwb: { label: 'HWB', ch: [ [ 'H', 0, 360, 0 ], [ 'W', 0, 100, 0 ], [ 'B', 0, 100, 0 ] ], of: ( c ) => { const v = rgbToHsv( c ); return [ v.h, ( 1 - v.s ) * v.v * 100, ( 1 - v.v ) * 100 ]; }, css: ( v, a ) => `hwb(${ v[ 0 ] } ${ v[ 1 ] }% ${ v[ 2 ] }%${ a })` },
		lab: { label: 'LAB', ch: [ [ 'L', 0, 100, 1 ], [ 'a', -125, 125, 1 ], [ 'b', -125, 125, 1 ] ], of: toLab, css: ( v, a ) => `lab(${ v[ 0 ] }% ${ v[ 1 ] } ${ v[ 2 ] }${ a })` },
		lch: { label: 'LCH', ch: [ [ 'L', 0, 100, 1 ], [ 'C', 0, 150, 1 ], [ 'H', 0, 360, 1 ] ], of: ( c ) => polar( toLab( c ) ), css: ( v, a ) => `lch(${ v[ 0 ] }% ${ v[ 1 ] } ${ v[ 2 ] }${ a })` },
		oklab: { label: 'OKLAB', ch: [ [ 'L', 0, 1, 3 ], [ 'a', -0.4, 0.4, 3 ], [ 'b', -0.4, 0.4, 3 ] ], of: toOklab, css: ( v, a ) => `oklab(${ v[ 0 ] } ${ v[ 1 ] } ${ v[ 2 ] }${ a })` },
		oklch: { label: 'OKLCH', ch: [ [ 'L', 0, 1, 3 ], [ 'C', 0, 0.4, 3 ], [ 'H', 0, 360, 1 ] ], of: ( c ) => polar( toOklab( c ) ), css: ( v, a ) => `oklch(${ v[ 0 ] } ${ v[ 1 ] } ${ v[ 2 ] }${ a })` },
		p3: { label: 'P3', ch: [ [ 'R', 0, 1, 3 ], [ 'G', 0, 1, 3 ], [ 'B', 0, 1, 3 ] ], of: toP3, css: ( v, a ) => `color(display-p3 ${ v[ 0 ] } ${ v[ 1 ] } ${ v[ 2 ] }${ a })` },
	};
	FORMATS.rgb.css = ( v, a ) => `rgb(${ v[ 0 ] } ${ v[ 1 ] } ${ v[ 2 ] }${ a })`;
	const channels = ( c, fmt ) => FORMATS[ fmt ].of( c ).map( ( v, i ) => num( v, FORMATS[ fmt ].ch[ i ][ 3 ] ) );
	const alphaPart = ( a ) => ( a < 1 ? ' / ' + Math.round( a * 100 ) + '%' : '' );
	/** The value written: in the chosen format, hex when opaque in HEX (#rrggbbaa below that). */
	function format( c, fmt ) {
		const a = roundA( c.a );
		if ( ! FORMATS[ fmt ] || fmt === 'hex' ) {
			return a < 1 ? toHex( c ) + hex2( a * 255 ) : toHex( c );
		}
		return FORMATS[ fmt ].css( channels( c, fmt ), alphaPart( a ) );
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
		if ( ! value || /^var\(\s*--[\w-]+\s*\)$/.test( value ) || ! valid( value ) ) {
			return;
		}
		const list = store.get( 'recent', [] ).filter( ( v ) => v !== value );
		list.unshift( value );
		store.set( 'recent', list.slice( 0, 12 ) );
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
			} else if ( k === 'html' ) {
				n.innerHTML = v; // fixed markup of this file only (icons), never user text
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
	const ICON_LINK = '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" d="M6.5 9.5l3-3M7 4.5l1.2-1.2a2.5 2.5 0 0 1 3.5 3.5L10.5 8M9 11.5l-1.2 1.2a2.5 2.5 0 0 1-3.5-3.5L5.5 8"/></svg>';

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
		const o = Object.assign( { groups: [], alpha: true, free: true, label: __( 'Color' ) }, opts || {} );
		const formats = ( o.formats || Object.keys( FORMATS ) ).filter( ( f ) => FORMATS[ f ] );
		const start = String( o.value || '' ).trim();
		const colorGroups = ( o.groups || [] )
			.map( ( g ) => ( { key: g.key, label: g.label, items: ( g.items || [] ).filter( ( it ) => it.color ) } ) )
			.filter( ( g ) => g.items.length );
		const allItems = colorGroups.reduce( ( all, g ) => all.concat( g.items ), [] );
		const itemOf = ( v ) => allItems.find( ( it ) => it.value === v );
		const nameOf = ( it ) => '--' + String( it.label ).replace( /^--/, '' );
		const varOf = ( it ) => ( /^var\(/.test( it.value ) ? it.value : 'var(' + nameOf( it ) + ')' );

		/** The value with each var(--x) of a known color replaced by that color, so the browser can paint it here. */
		function substitute( v ) {
			return String( v || '' ).replace( /var\(\s*(--[\w-]+)\s*(?:,[^()]*)?\)/g, ( m, name ) => {
				const it = allItems.find( ( x ) => nameOf( x ) === name || x.value === m );
				return it ? it.color : m;
			} );
		}
		/** The color a value paints here (for the swatches and the preview), or null. */
		function colorOf( v ) {
			const it = itemOf( v );
			if ( it ) {
				return parse( it.color );
			}
			const r = o.resolve ? o.resolve( v ) : '';
			return parse( r && r !== v ? r : substitute( v ) );
		}
		/** Valid by the rule and, where the browser can tell (no variable left unknown), by the browser too. */
		function acceptable( v ) {
			if ( ! valid( v ) ) {
				return false;
			}
			const s = substitute( v );
			return /var\(/.test( s ) || ! window.CSS || ! CSS.supports || CSS.supports( 'color', s );
		}

		const startItem = itemOf( start );
		const startColor = colorOf( start );
		const isExpression = !! start && ! startItem && ! parse( start ) && valid( start ); // color-mix(), relative, var() inside
		let tab = o.tab || ( colorGroups.length && ( ! start || startItem || /^var\(/.test( start ) || ! startColor ) ? 'vars' : 'custom' );
		if ( ! colorGroups.length ) {
			tab = 'custom';
		}

		// The custom picker's state: hue/sat/value + alpha, so the hue holds at grey and black.
		const base = startColor || { r: 124, g: 92, b: 255, a: 1 };
		let hsv = rgbToHsv( base );
		let alpha = o.alpha ? base.a : 1;
		let fmt = store.get( 'format', 'hex' );
		if ( formats.indexOf( fmt ) === -1 ) {
			fmt = formats[ 0 ];
		}
		// Linked: the variable the custom color is built on. The opacity then writes a relative color of it.
		let linked = o.free && startItem ? startItem : null;
		const relative = /^[a-z]+\(\s*from\s+(var\(\s*--[\w-]+\s*\))/i.exec( start );
		if ( o.free && relative ) {
			linked = allItems.find( ( x ) => varOf( x ) === relative[ 1 ].replace( /\s+/g, '' ) ) || null;
		}
		let last = start; // the value the block holds
		let frame = 0;
		let waiting = null;
		let closed = false;

		const rgb = () => Object.assign( hsvToRgb( hsv.h, hsv.s, hsv.v ), { a: alpha } );
		/** What the custom picker writes now. */
		function output() {
			if ( linked ) {
				const v = varOf( linked );
				return alpha < 1 ? `rgb(from ${ v } r g b / ${ Math.round( alpha * 100 ) }%)` : v;
			}
			return format( rgb(), fmt );
		}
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

		/* --- head: tabs + before/after --- */
		const tabVars = el( 'button', { type: 'button', class: 'snn-cp-tab', role: 'tab', text: __( 'Variables' ), onclick: () => show( 'vars' ) } );
		const tabCustom = el( 'button', { type: 'button', class: 'snn-cp-tab', role: 'tab', text: __( 'Custom' ), onclick: () => show( 'custom' ) } );
		const oldFace = startColor ? format( startColor, 'rgb' ) : 'transparent';
		const preview = el( 'span', { class: 'snn-cp-preview', title: __( 'Before / after' ) }, [
			el( 'span', { class: 'snn-cp-preview-old', style: { background: `linear-gradient(${ oldFace },${ oldFace }), ${ CHECKER }` } } ),
			el( 'span', { class: 'snn-cp-preview-new' } ),
		] );
		const head = el( 'div', { class: 'snn-cp-head' }, [ colorGroups.length ? el( 'div', { class: 'snn-cp-tabs', role: 'tablist' }, [ tabVars, tabCustom ] ) : el( 'span', { class: 'snn-cp-title', text: o.label } ), preview ] );
		const paintPreview = ( c ) => {
			const f = c ? format( c, 'rgb' ) : 'transparent';
			preview.lastChild.style.background = `linear-gradient(${ f },${ f }), ${ CHECKER }`;
		};

		/* --- variables pane --- */
		const search = el( 'input', { type: 'search', class: 'snn-cp-search', placeholder: __( 'Search colors' ), 'aria-label': __( 'Search colors' ), spellcheck: 'false', oninput: () => drawVars() } );
		const varList = el( 'div', { class: 'snn-cp-vars' } );
		const varName = el( 'div', { class: 'snn-cp-varname' } );
		// The list shows each color's name (the grid only on hover); the list is the start, the grid one click away.
		let view = store.get( 'view2', 'list' );
		const viewBtn = el( 'button', { type: 'button', class: 'snn-cp-icon', title: __( 'Grid or list' ), 'aria-label': __( 'Grid or list' ), onclick: () => {
			view = view === 'grid' ? 'list' : 'grid';
			store.set( 'view2', view );
			drawVars();
		} } );
		function showName( it ) {
			varName.innerHTML = '';
			const show = it || startItem;
			if ( show ) {
				varName.append( el( 'span', { class: 'snn-cp-chip', style: { background: show.color } } ), el( 'b', { text: nameOf( show ) } ), el( 'code', { text: show.color } ) );
			} else {
				varName.append( el( 'span', { class: 'snn-cp-muted', text: o.free ? __( 'Click: use the variable. Alt+click: build on it in Custom (opacity, mix).' ) : __( 'Click a color to use it.' ) } ) );
			}
		}
		/** Alt+click (or the Custom tab's base list): build on this variable. */
		function buildOn( it ) {
			linked = it;
			const c = parse( it.color );
			if ( c ) {
				hsv = rgbToHsv( c );
			}
			show( 'custom' );
			update( true );
			commit();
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
				varList.append( el( 'div', { class: 'snn-cp-items' }, items.map( ( it ) => {
					const on = it.value === start || ( linked && linked === it && start !== it.value && tab === 'vars' && false );
					return el( 'button', {
						type: 'button',
						class: 'snn-cp-var' + ( on ? ' is-on' : '' ),
						'aria-label': it.label,
						'aria-pressed': on ? 'true' : 'false',
						title: view === 'grid' ? nameOf( it ) + '  ' + it.color : null,
						onmouseenter: () => showName( it ),
						onfocus: () => showName( it ),
						onmouseleave: () => showName( null ),
						onclick: ( e ) => {
							if ( e.altKey && o.free ) {
								buildOn( it );
								return;
							}
							commit( it.value );
							close();
						},
					}, [ el( 'span', { class: 'snn-cp-chip', style: { background: `linear-gradient(${ it.color },${ it.color }), ${ CHECKER }` } } ), view === 'list' ? el( 'span', { class: 'snn-cp-var-label', text: it.label } ) : null, view === 'list' ? el( 'code', { text: it.color } ) : null ] );
				} ) ) );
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
		let picking = false;
		const dropper = window.EyeDropper
			? el( 'button', { type: 'button', class: 'snn-cp-icon snn-cp-dropper', title: __( 'Pick a color from the screen' ), 'aria-label': __( 'Pick a color from the screen' ), onclick: async () => {
				try {
					picking = true;
					const res = await new window.EyeDropper().open();
					const c = parse( res.sRGBHex );
					if ( c ) {
						linked = null;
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
			linked = null;
			update( true );
			commit();
		} }, formats.map( ( f ) => el( 'option', { value: f, text: FORMATS[ f ].label } ) ) );
		const fields = el( 'div', { class: 'snn-cp-fields' } );
		const recent = el( 'div', { class: 'snn-cp-recent' } );

		// The link to a variable: a pill that shows it and unlinks.
		const linkPill = el( 'div', { class: 'snn-cp-link' } );
		function drawLink() {
			linkPill.innerHTML = '';
			linkPill.hidden = ! linked;
			if ( ! linked ) {
				return;
			}
			const ic = el( 'span', { class: 'snn-cp-link-ic' } );
			ic.innerHTML = ICON_LINK;
			linkPill.append(
				ic,
				el( 'span', { class: 'snn-cp-chip', style: { background: linked.color } } ),
				el( 'span', { class: 'snn-cp-link-name', text: __( 'Built on' ) + ' ' + nameOf( linked ) } ),
				el( 'button', { type: 'button', class: 'snn-cp-link-x', title: __( 'Unlink: a fixed color' ), 'aria-label': __( 'Unlink: a fixed color' ), text: '×', onclick: () => {
					linked = null;
					update( true );
					commit();
				} } )
			);
		}

		// The CSS field: the exact value, editable. Anything valid goes: color-mix(), relative colors, var() inside.
		const code = el( 'textarea', { rows: '2', class: 'snn-cp-code', spellcheck: 'false', autocomplete: 'off', 'aria-label': __( 'CSS value' ), placeholder: 'color-mix(in oklch, var(--x) 60%, white)' } );
		const codeNote = el( 'div', { class: 'snn-cp-code-note' } );
		let codeTyping = false;
		code.addEventListener( 'focus', () => ( codeTyping = true ) );
		code.addEventListener( 'blur', () => {
			codeTyping = false;
			if ( ! acceptable( code.value.trim() ) ) {
				code.value = last || '';
				code.classList.remove( 'is-invalid' );
				codeNote.textContent = '';
			}
		} );
		code.addEventListener( 'input', () => {
			const v = code.value.trim();
			if ( ! v ) {
				return;
			}
			if ( acceptable( v ) ) {
				code.classList.remove( 'is-invalid' );
				codeNote.textContent = '';
				const c = colorOf( v );
				if ( c ) {
					hsv = rgbToHsv( c );
					alpha = o.alpha ? c.a : 1;
				}
				const m = /from\s+(var\(\s*--[\w-]+\s*\))/i.exec( v );
				linked = null;
				paintAll( c );
				if ( m ) {
					drawLinkName( m[ 1 ] );
				}
				send( v );
			} else {
				code.classList.add( 'is-invalid' );
				codeNote.textContent = __( 'Not a valid color yet.' );
			}
		} );
		code.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'Enter' && acceptable( code.value.trim() ) ) {
				e.preventDefault();
				commit();
				close();
			}
		} );
		code.addEventListener( 'change', () => acceptable( code.value.trim() ) && commit() );
		function drawLinkName() {
			// An expression typed by hand: no pill (the expression says what it is built on).
			linkPill.hidden = true;
		}
		/** Put text into the CSS field at the cursor (or replace the selection) and use it. */
		function insert( text, replaceAll ) {
			const v = code.value;
			const s = replaceAll ? 0 : code.selectionStart ?? v.length;
			const e = replaceAll ? v.length : code.selectionEnd ?? v.length;
			code.value = v.slice( 0, s ) + text + v.slice( e );
			code.focus();
			code.setSelectionRange( s + text.length, s + text.length );
			code.dispatchEvent( new Event( 'input' ) );
		}
		// Recipes: ready expressions with the current base (a linked variable, or the color itself).
		const baseExpr = () => ( linked ? varOf( linked ) : format( Object.assign( rgb(), { a: 1 } ), fmt === 'hex' ? 'hex' : fmt ) );
		const RECIPES = [
			[ __( 'Opacity' ), () => `rgb(from ${ baseExpr() } r g b / 50%)` ],
			[ __( 'Lighter' ), () => `color-mix(in oklch, ${ baseExpr() }, white 30%)` ],
			[ __( 'Darker' ), () => `color-mix(in oklch, ${ baseExpr() }, black 30%)` ],
			[ __( 'Mix' ), () => `color-mix(in oklch, ${ baseExpr() } 50%, ${ allItems[ 1 ] ? varOf( allItems[ 1 ] ) : 'white' })` ],
			[ __( 'Hue +60' ), () => `oklch(from ${ baseExpr() } l c calc(h + 60))` ],
			[ __( 'Light/dark' ), () => `light-dark(${ baseExpr() }, ${ allItems[ 0 ] ? varOf( allItems[ 0 ] ) : 'white' })` ],
		];
		const varMenu = el( 'div', { class: 'snn-cp-varmenu', hidden: true } );
		const insertVar = el( 'button', { type: 'button', class: 'snn-cp-mini', html: '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M5.5 2.5C4 2.5 4 3.5 4 5s-.2 2.5-1.5 3C3.8 8.5 4 9.5 4 11s0 2.5 1.5 2.5M10.5 2.5c1.5 0 1.5 1 1.5 2.5s.2 2.5 1.5 3c-1.3.5-1.5 1.5-1.5 3s0 2.5-1.5 2.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>', title: __( 'Insert a variable at the cursor' ), 'aria-label': __( 'Insert a variable at the cursor' ), onmousedown: ( e ) => e.preventDefault(), onclick: () => {
			varMenu.hidden = ! varMenu.hidden;
			if ( ! varMenu.hidden ) {
				varMenu.innerHTML = '';
				allItems.forEach( ( it ) => varMenu.append( el( 'button', { type: 'button', class: 'snn-cp-varmenu-item', onmousedown: ( e ) => e.preventDefault(), onclick: () => {
					varMenu.hidden = true;
					insert( varOf( it ) );
				} }, [ el( 'span', { class: 'snn-cp-chip', style: { background: it.color } } ), el( 'span', { text: nameOf( it ) } ) ] ) ) );
				place();
			}
		} } );
		const codeBox = o.free
			? el( 'div', { class: 'snn-cp-codebox' }, [
				el( 'div', { class: 'snn-cp-coderow' }, [ el( 'span', { class: 'snn-cp-code-label', text: 'CSS' } ), code, allItems.length ? insertVar : null ] ),
				varMenu,
				codeNote,
				el( 'div', { class: 'snn-cp-recipes' }, RECIPES.map( ( r ) => el( 'button', { type: 'button', class: 'snn-cp-recipe', text: r[ 0 ], title: r[ 1 ](), onmouseenter: ( e ) => ( e.currentTarget.title = r[ 1 ]() ), onclick: () => insert( r[ 1 ](), true ) } ) ) ),
				allItems.length
					? el( 'div', { class: 'snn-cp-bases' }, [ el( 'span', { class: 'snn-cp-group', text: __( 'Build on a variable' ) } ), el( 'div', { class: 'snn-cp-items' }, allItems.map( ( it ) => el( 'button', { type: 'button', class: 'snn-cp-var', title: nameOf( it ), 'aria-label': __( 'Build on' ) + ' ' + nameOf( it ), onclick: () => buildOn( it ) }, [ el( 'span', { class: 'snn-cp-chip', style: { background: it.color } } ) ] ) ) ) ] )
					: null,
			] )
			: null;

		function numField( spec, value ) {
			const [ label, min, max, dec ] = spec;
			const i = el( 'input', { type: 'text', inputmode: 'decimal', class: 'snn-cp-num', value: String( value ), 'aria-label': label, 'data-ch': label, spellcheck: 'false' } );
			const apply = () => {
				const n = parseFloat( i.value );
				if ( isNaN( n ) ) {
					return;
				}
				if ( label === 'A' ) {
					alpha = clamp( n, 0, 100 ) / 100;
				} else {
					const now = channels( rgb(), fmt );
					now[ Array.from( fields.querySelectorAll( '.snn-cp-num' ) ).indexOf( i ) ] = num( clamp( n, min, max ), dec );
					const c = parse( FORMATS[ fmt ].css( now, '' ) );
					if ( ! c ) {
						return;
					}
					const keepHue = hsv.h;
					hsv = rgbToHsv( c );
					if ( ! hsv.s || ! hsv.v ) {
						hsv.h = keepHue;
					}
				}
				if ( label !== 'A' ) {
					linked = null;
				}
				update( true, i );
			};
			i.addEventListener( 'input', apply );
			i.addEventListener( 'keydown', ( e ) => {
				if ( e.key === 'ArrowUp' || e.key === 'ArrowDown' ) {
					e.preventDefault();
					const stepBy = ( label === 'A' ? 1 : Math.pow( 10, -dec ) * ( dec ? 10 : 1 ) ) * ( e.shiftKey ? 10 : 1 );
					const lo = label === 'A' ? 0 : min;
					const hi = label === 'A' ? 100 : max;
					i.value = num( clamp( ( parseFloat( i.value ) || 0 ) + ( e.key === 'ArrowUp' ? 1 : -1 ) * stepBy, lo, hi ), label === 'A' ? 0 : dec );
					apply();
				}
				if ( e.key === 'Enter' ) {
					commit();
				}
			} );
			i.addEventListener( 'change', () => commit() );
			return el( 'label', { class: 'snn-cp-numwrap' }, [ i, el( 'span', { text: label === 'A' ? 'A %' : label } ) ] );
		}
		function drawFields() {
			fields.innerHTML = '';
			fmtSel.value = fmt;
			const c = rgb();
			if ( fmt === 'hex' ) {
				const i = el( 'input', { type: 'text', class: 'snn-cp-hex', value: toHex( c ).slice( 1 ), maxlength: '9', spellcheck: 'false', 'aria-label': 'HEX', 'data-ch': 'HEX' } );
				i.addEventListener( 'input', () => {
					const t = i.value.trim();
					const p = /^#?([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test( t ) ? parse( t ) : null;
					if ( p ) {
						hsv = rgbToHsv( p );
						if ( o.alpha && /^#?([0-9a-f]{4}|[0-9a-f]{8})$/i.test( t ) ) {
							alpha = p.a;
						}
						linked = null;
						i.classList.remove( 'is-invalid' );
						update( true, i );
					} else {
						i.classList.add( 'is-invalid' );
					}
				} );
				i.addEventListener( 'paste', ( e ) => {
					// A pasted color of any format works too.
					const text = ( e.clipboardData || window.clipboardData ).getData( 'text' ).trim();
					if ( /^#?[0-9a-f]{3,8}$/i.test( text ) ) {
						return;
					}
					const p = parse( text );
					if ( p ) {
						e.preventDefault();
						hsv = rgbToHsv( p );
						alpha = o.alpha ? p.a : 1;
						linked = null;
						update( true );
						commit();
					}
				} );
				i.addEventListener( 'keydown', ( e ) => e.key === 'Enter' && ( commit(), close() ) );
				i.addEventListener( 'change', () => commit() );
				fields.append( el( 'label', { class: 'snn-cp-numwrap is-hex' }, [ el( 'span', { class: 'snn-cp-hash', text: '#' } ), i, el( 'span', { text: 'HEX' } ) ] ) );
			} else {
				const vals = channels( c, fmt );
				FORMATS[ fmt ].ch.forEach( ( spec, k ) => fields.append( numField( spec, vals[ k ] ) ) );
			}
			if ( o.alpha ) {
				fields.append( numField( [ 'A', 0, 100, 0 ], Math.round( alpha * 100 ) ) );
			}
		}
		function drawRecent() {
			const list = store.get( 'recent', [] ).filter( ( v ) => ( o.free ? valid( v ) : parse( v ) && parse( v ).a === 1 ) && ( o.alpha || ! colorOf( v ) || colorOf( v ).a === 1 ) );
			recent.innerHTML = '';
			if ( ! list.length ) {
				return;
			}
			recent.append( el( 'span', { class: 'snn-cp-group', text: __( 'Recent' ) } ) );
			recent.append( el( 'div', { class: 'snn-cp-items' }, list.map( ( v ) => {
				const c = colorOf( v );
				const f = c ? format( c, 'rgb' ) : 'transparent';
				return el( 'button', { type: 'button', class: 'snn-cp-var', title: v, 'aria-label': v, onclick: () => {
					if ( o.free && ! parse( v ) ) {
						code.value = v;
						code.dispatchEvent( new Event( 'input' ) );
						commit();
						return;
					}
					if ( c ) {
						hsv = rgbToHsv( c );
						alpha = c.a;
						linked = null;
						update( true );
						commit();
					}
				} }, [ el( 'span', { class: 'snn-cp-chip' + ( parse( v ) ? '' : ' is-expr' ), style: { background: `linear-gradient(${ f },${ f }), ${ CHECKER }` } } ) ] );
			} ) ) );
		}
		const customPane = el( 'div', { class: 'snn-cp-pane snn-cp-pane-custom' }, [
			linkPill,
			area,
			el( 'div', { class: 'snn-cp-row' }, [ dropper, el( 'div', { class: 'snn-cp-strips' }, [ hue, o.alpha ? alphaStrip : null ] ) ] ),
			el( 'div', { class: 'snn-cp-row snn-cp-inputs' }, [ formats.length > 1 ? fmtSel : null, fields ] ),
			codeBox,
			recent,
		] );

		/** Paint the area, strips and preview from a color (the state, or a typed expression's color). */
		function paintAll( cIn ) {
			const c = cIn || rgb();
			const pure = hsvToRgb( hsv.h, 1, 1 );
			area.style.background = toHex( pure );
			knob.style.left = hsv.s * 100 + '%';
			knob.style.top = ( 1 - hsv.v ) * 100 + '%';
			knob.style.background = toHex( rgb() );
			hueThumb.style.left = ( hsv.h / 360 ) * 100 + '%';
			hueThumb.style.background = toHex( pure );
			hue.setAttribute( 'aria-valuenow', String( Math.round( hsv.h ) ) );
			const r = rgb();
			alphaFill.style.background = `linear-gradient(90deg, rgba(${ r.r },${ r.g },${ r.b },0), ${ toHex( r ) })`;
			alphaThumb.style.left = alpha * 100 + '%';
			alphaThumb.style.background = `linear-gradient(rgba(${ r.r },${ r.g },${ r.b },${ alpha }),rgba(${ r.r },${ r.g },${ r.b },${ alpha })), ${ CHECKER }`;
			alphaStrip.setAttribute( 'aria-valuenow', String( Math.round( alpha * 100 ) ) );
			paintPreview( cIn || r );
		}
		/** Paint everything from the state. sendIt: write the value. skip: the field being typed in keeps its text. */
		function update( sendIt, skip ) {
			paintAll();
			drawLink();
			if ( ! skip ) {
				drawFields();
			} else {
				const c = rgb();
				const vals = fmt === 'hex' ? [] : channels( c, fmt );
				Array.from( fields.querySelectorAll( 'input' ) ).forEach( ( i, k ) => {
					if ( i === skip ) {
						return;
					}
					const ch = i.getAttribute( 'data-ch' );
					i.value = ch === 'A' ? String( Math.round( alpha * 100 ) ) : ch === 'HEX' ? toHex( c ).slice( 1 ) : vals[ k ];
				} );
			}
			const out = output();
			if ( ! codeTyping ) {
				code.value = out;
				code.classList.remove( 'is-invalid' );
				codeNote.textContent = '';
			}
			if ( sendIt ) {
				send( out );
			}
		}

		const unlinkUnlessAlpha = () => {
			linked = null;
		};
		drag( area, ( x, y ) => {
			unlinkUnlessAlpha();
			hsv.s = x;
			hsv.v = 1 - y;
			update( true );
		}, () => commit() );
		drag( hue, ( x ) => {
			unlinkUnlessAlpha();
			hsv.h = x * 360;
			update( true );
		}, () => commit() );
		drag( alphaStrip, ( x ) => {
			alpha = roundA( x );
			update( true ); // A linked color stays linked: the opacity becomes rgb(from var(--x) r g b / a).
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
			unlinkUnlessAlpha();
			hsv.s = clamp( hsv.s + dx / 100, 0, 1 );
			hsv.v = clamp( hsv.v + dy / 100, 0, 1 );
		} );
		keys( hue, ( dx, dy ) => {
			unlinkUnlessAlpha();
			hsv.h = clamp( hsv.h + dx + dy, 0, 360 );
		} );
		keys( alphaStrip, ( dx, dy ) => ( alpha = roundA( clamp( alpha + ( dx + dy ) / 100, 0, 1 ) ) ) );
		[ area, hue, alphaStrip ].forEach( ( n ) => n.addEventListener( 'keyup', ( e ) => /^Arrow/.test( e.key ) && commit() ) );

		/* --- shell --- */
		const node = el( 'div', { class: 'snn-cp' + ( o.free ? ' is-free' : '' ), role: 'dialog', 'aria-label': o.label }, [ head, varsPane, customPane ] );
		node.addEventListener( 'mousedown', ( e ) => e.stopPropagation() ); // Global styles closes its own popovers on outside clicks.
		node.addEventListener( 'keydown', ( e ) => {
			if ( e.key === 'Escape' ) {
				e.preventDefault();
				e.stopPropagation();
				if ( ! varMenu.hidden ) {
					varMenu.hidden = true;
					return;
				}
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
				const f = which === 'vars' ? search : isExpression && o.free ? code : area;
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
			if ( tab === 'custom' && last !== start && valid( last ) ) {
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
		if ( isExpression ) {
			code.value = start; // An expression stays as written until something is changed.
			paintAll( startColor );
		}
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
		valid,
		named: NAMED,
		/** The popover open for this anchor, if any (a second click on the swatch closes it). */
		isOpenFor: ( a ) => !! ( current && current.isFor( a ) ),
		close: () => current && current.close(),
	};
} )();

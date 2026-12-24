/**
 * The editor's copy of the style table (engine/style-props.php): the same types, the same rules and the same composers,
 * so the canvas draws what the front end prints. The table comes from PHP (snn.data.styleTable, one row per property:
 * attribute, css property or null, type, options, rules). Keep check(), declarations() and the composers in step with
 * the PHP. The parity test (includes/block/tests/style-parity.js) checks the two on the same values.
 *
 * Works in the browser (window.snn) and in Node (the parity test), so it reads no WordPress object.
 */
( function ( root ) {
	'use strict';

	const snn = ( root.snn = root.snn || {} );

	const SIZE_WORDS = [ 'auto', 'max-content', 'min-content', 'fit-content' ];
	const MAX_STOPS = 12; // The most colour stops a gradient takes (MAX_STOPS in style-props.php).
	const VAR_OK = /^var\(--[a-z][a-z0-9-]*\)$/;
	// A colour: the one rule of controls/color-picker.js (every CSS colour format, color-mix(), relative colours, var() inside).
	const COLOR_OK = { test: ( v ) => ( window.snn && snn.colorPicker ? snn.colorPicker.valid( v ) : /^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|var\(\s*--[\w-]+\s*\))$/i.test( String( v || '' ).trim() ) ) };
	const DISPLAYS = [ 'block', 'inline-block', 'inline', 'flex', 'inline-flex', 'grid', 'inline-grid', 'none' ];
	const FLEX_WRAP = [ 'nowrap', 'wrap', 'wrap-reverse' ];
	const GRID_FLOW = [ 'row', 'column' ];

	const MAX_LAYERS = 8; // The most background layers (MAX_LAYERS in style-props.php).

	/**
	 * The views: Tablet, Mobile and the breakpoints the site adds (SNN_Global_Styles::views()), widest first. A device is the
	 * editor's name for one: Desktop, Tablet, Mobile, or the breakpoint's id. Read live: Global styles changes the list.
	 */
	const widths = () => ( snn.data && snn.data.breakpoints ) || { tablet: 991, mobile: 478 };
	const NAMED = { tablet: 'Tablet', mobile: 'Mobile' };
	const views = {
		ids: () => {
			const w = widths();
			return Object.keys( w ).sort( ( x, y ) => w[ y ] - w[ x ] );
		},
		width: ( device ) => widths()[ views.key( device ) ] || 0,
		/** The device's key in responsive and in a state ('' for Desktop and for a view that is gone). */
		key: ( device ) => {
			const id = device === 'Tablet' ? 'tablet' : device === 'Mobile' ? 'mobile' : device;
			return id && widths()[ id ] ? id : '';
		},
		device: ( id ) => NAMED[ id ] || id,
		devices: () => [ 'Desktop' ].concat( views.ids().map( views.device ) ),
		name: ( device ) => {
			const key = views.key( device );
			return key ? ( ( snn.data && snn.data.viewNames ) || {} )[ key ] || device : 'Desktop';
		},
		/** The views whose values a device shows, widest first: every view at least as wide, then itself. */
		layers: ( device ) => {
			const key = views.key( device );
			const ids = views.ids();
			return key ? ids.slice( 0, ids.indexOf( key ) + 1 ) : [];
		},
	};
	snn.views = views;

	const str = ( v ) => ( v === undefined || v === null ? '' : String( v ) );
	const isVar = ( v ) => VAR_OK.test( v );

	/** PHP's empty(): false for '', '0', 0, false, null and an empty list. The grid dense flag is read that way. */
	function phpTruthy( v ) {
		if ( v === undefined || v === null || v === '' || v === false || v === 0 || v === '0' ) {
			return false;
		}
		return ! ( Array.isArray( v ) && v.length === 0 );
	}

	/** A length as CSS takes it: the same rule as length() in style-props.php. */
	function length( v, signed ) {
		let t = v;
		if ( /^[+-]?(\d+(\.\d+)?|\.\d+)$/.test( t ) && t !== '0' ) {
			t += 'px';
		}
		if ( t === '0' ) {
			return t;
		}
		if ( ! signed && t.charAt( 0 ) === '-' ) {
			return '';
		}
		return isCssValue( t ) ? t : '';
	}

	/** A CSS value: the same rule as is_css_value() in style-props.php. */
	function isCssValue( v ) {
		if ( v.length > 200 || ! /^[A-Za-z0-9 .,%()+*\/-]+$/.test( v ) ) {
			return false;
		}
		if ( ! /[0-9(]/.test( v ) || v.indexOf( '/*' ) !== -1 || v.indexOf( '*/' ) !== -1 ) {
			return false;
		}
		if ( /(expression|url)\s*\(/i.test( v ) ) {
			return false;
		}
		let depth = 0;
		for ( let i = 0; i < v.length; i++ ) {
			if ( v.charAt( i ) === '(' ) {
				depth++;
			} else if ( v.charAt( i ) === ')' ) {
				depth--;
				if ( depth < 0 ) {
					return false;
				}
			}
		}
		return depth === 0;
	}

	/** A value checked for its type (the same names as the PHP). Returns the value to write, or ''. */
	function check( type, value, options ) {
		const v = str( value ).trim();
		if ( v === '' ) {
			return '';
		}
		const opts = options || [];
		switch ( type ) {
			case 'keyword':
				return opts.indexOf( v ) !== -1 ? v : '';
			case 'keywordlength':
				return opts.indexOf( v ) !== -1 ? v : length( v, false );
			case 'length':
				return length( v, true );
			case 'lengthauto':
				return v === 'auto' ? v : length( v, true );
			case 'margin':
				return v === 'auto' ? v : length( v, true );
			case 'lengthnormal':
				return v === 'normal' ? v : length( v, true );
			case 'size':
				return length( v, false );
			case 'sizenone':
				return v === 'none' ? v : length( v, false );
			case 'width':
				return SIZE_WORDS.indexOf( v ) !== -1 ? v : length( v, false );
			case 'lineheight':
				if ( v === 'normal' || isVar( v ) || /^\d+(\.\d+)?$/.test( v ) ) {
					return v;
				}
				return length( v, false );
			case 'integer':
				return /^-?\d{1,4}$/.test( v ) || isVar( v ) ? v : '';
			case 'order':
				return /^-?\d{1,3}$/.test( v ) || isVar( v ) ? v : '';
			case 'flexnumber':
				return /^\d+(\.\d+)?$/.test( v ) || isVar( v ) ? v : '';
			case 'number':
				return /^-?\d+(\.\d+)?$/.test( v ) || isVar( v ) ? v : '';
			case 'percent':
				return /^\d+(\.\d+)?$/.test( v ) && parseFloat( v ) <= 100 ? v : '';
			case 'percentnumber':
				return /^\d+(\.\d+)?$/.test( v ) || isVar( v ) ? v : '';
			case 'opacity':
				if ( isVar( v ) ) {
					return v;
				}
				return /^\d{1,3}$/.test( v ) && Number( v ) <= 100 ? String( Number( v ) / 100 ) : '';
			case 'ratio':
				return v === 'auto' || /^\d+(\.\d+)?(\s*\/\s*\d+(\.\d+)?)?$/.test( v ) || isVar( v ) ? v : '';
			case 'time':
				// A plain number is seconds, as the field's unit says.
				if ( /^(\d+(\.\d+)?|\.\d+)$/.test( v ) ) {
					return v + 's';
				}
				return /^\d+(\.\d+)?m?s$/.test( v ) || isVar( v ) ? v : '';
			case 'color':
				return COLOR_OK.test( v ) ? v : '';
			case 'text':
				return /^[A-Za-z0-9 .,()%#+\-*\/]{1,200}$/.test( v ) ? v : '';
			case 'fvs':
				return v === 'normal' || isVar( v ) || /^["'][A-Za-z]{4}["']\s+-?\d+(\.\d+)?(\s*,\s*["'][A-Za-z]{4}["']\s+-?\d+(\.\d+)?){0,7}$/.test( v ) ? v : '';
			case 'family':
				// A font stack; each part a name or a variable: var(--font-inter), Georgia, serif.
				return v.length <= 160 && /^(var\(--[a-z][a-z0-9-]*\)|[A-Za-z0-9 '"\-]+)(\s*,\s*(var\(--[a-z][a-z0-9-]*\)|[A-Za-z0-9 '"\-]+))*$/.test( v ) ? v : '';
			case 'url':
				return /^url\(("|')?(https?:\/\/|\/)[^"'()\s<>]{1,500}("|')?\)$/.test( v ) ? v : '';
			case 'template':
				return /^[A-Za-z0-9 .,()%+-]{1,160}$/.test( v ) ? v : '';
			case 'columns':
				// A count from 1 to 12 is that many equal columns; a bare number outside that is not a template.
				if ( /^(1[0-2]|[1-9])$/.test( v ) ) {
					return 'repeat(' + v + ', minmax(0, 1fr))';
				}
				return /^\d+$/.test( v ) ? '' : check( 'template', v );
			case 'areas':
				return v.length <= 300 && AREAS_OK.test( v ) ? v : '';
			case 'ident':
				return /^[A-Za-z][A-Za-z0-9_-]{0,39}$/.test( v ) ? v : '';
			case 'line':
				return /^([1-9]\d?|var\(--[a-z][a-z0-9-]*\))$/.test( v ) ? v : '';
			case 'span':
				return /^((1[0-2]|[1-9])|var\(--[a-z][a-z0-9-]*\))$/.test( v ) ? v : '';
			case 'onoff':
				return v === '1' || v === 'true' ? '1' : v === '0' || v === 'false' ? '0' : '';
			case 'clip':
				return v === 'none' || ( /^(circle|ellipse|inset|polygon)\([A-Za-z0-9 .,%()+\-*\/]{1,900}\)$/.test( v ) && v.split( '(' ).length === v.split( ')' ).length ) ? v : '';
			case 'flag':
				return v === '1' || v === 'true' ? '1' : '';
		}
		return '';
	}

	/** The rows of a grid's areas: quoted names, one string per row (the same rule as areas() in PHP). */
	const AREAS_OK = /^"[A-Za-z0-9_.-]+(\s+[A-Za-z0-9_.-]+)*"(\s+"[A-Za-z0-9_.-]+(\s+[A-Za-z0-9_.-]+)*")*$/;

	/** A plain number (no variable, no unit): the composed parts that add their own unit take only these. */
	function plainNumber( value ) {
		const t = str( value ).trim();
		return /^-?\d+(\.\d+)?$/.test( t ) ? t : '';
	}

	/** A grid has start and end where flex has flex-start and flex-end (the same as gridWord in PHP). */
	function gridWord( v ) {
		if ( v === 'flex-start' ) {
			return 'start';
		}
		if ( v === 'flex-end' ) {
			return 'end';
		}
		return v;
	}

	/** The display of the block as the table reads it: a choice, or block. */
	function displayOf( a ) {
		return DISPLAYS.indexOf( a.display ) !== -1 ? a.display : 'block';
	}

	const isGrid = ( d ) => d === 'grid' || d === 'inline-grid';
	const isFlex = ( d ) => d === 'flex' || d === 'inline-flex';

	/** Whether a row applies: its 'when' display, and its 'cond' (the same rule as applies() in PHP). */
	function applies( rule, display, a ) {
		if ( rule.when === 'text' ) {
			return ! isFlex( display ) && ! isGrid( display );
		}
		if ( rule.when ) {
			const ok = rule.when === 'box' ? isFlex( display ) || isGrid( display ) : rule.when === 'flex' ? isFlex( display ) : isGrid( display );
			if ( ! ok ) {
				return false;
			}
		}
		if ( rule.cond === 'packs' ) {
			const wrap = FLEX_WRAP.indexOf( a.flexWrap ) !== -1 ? a.flexWrap : 'nowrap';
			return isGrid( display ) || wrap !== 'nowrap';
		}
		return true;
	}

	/** Where an item sits on a grid line: a start, a span, or both (the same rule as placement() in PHP). */
	function placement( start, span ) {
		const line = check( 'line', start );
		const sp = check( 'span', span );
		if ( line === '' ) {
			return sp === '' ? '' : 'span ' + sp;
		}
		return line + ( sp === '' ? '' : ' / span ' + sp );
	}

	/** The composed rows of the table: the grid's auto flow, and an item's grid line (column or row). */
	function compose( name, a ) {
		if ( name === 'autoflow' ) {
			const dense = phpTruthy( a.gridDense );
			const flow = GRID_FLOW.indexOf( a.gridAutoFlow ) !== -1 ? a.gridAutoFlow : 'row';
			return dense || flow === 'column' ? [ [ 'grid-auto-flow', flow + ( dense ? ' dense' : '' ) ] ] : [];
		}
		const line = name === 'placement_column' ? 'column' : 'row';
		const at = placement( a[ line + 'Start' ], a[ line + 'Span' ] );
		return at === '' ? [] : [ [ 'grid-' + line, at ] ];
	}

	/** box-shadow: x, y, blur, spread and colour, each with a default. null when no part is set. */
	function boxShadow( a ) {
		const x = check( 'length', a.boxShadowX );
		const y = check( 'length', a.boxShadowY );
		const blur = check( 'size', a.boxShadowBlur );
		const spread = check( 'length', a.boxShadowSpread );
		const colour = check( 'color', a.boxShadowColor );
		if ( ! x && ! y && ! blur && ! spread && ! colour ) {
			return null;
		}
		return [ 'box-shadow', [ x || '0', y || '0', blur || '0', spread || '0', colour || 'rgba(0,0,0,0.25)' ].join( ' ' ) ];
	}

	/** text-shadow from its parts; null when none is set or the raw Text shadow is set (text_shadow() in PHP). */
	function textShadow( a ) {
		if ( check( 'text', a.textShadow ) ) {
			return null;
		}
		const x = check( 'length', a.textShadowX );
		const y = check( 'length', a.textShadowY );
		const blur = check( 'size', a.textShadowBlur );
		const colour = check( 'color', a.textShadowColor );
		if ( ! x && ! y && ! blur && ! colour ) {
			return null;
		}
		return [ 'text-shadow', [ x || '0', y || '0', blur || '0', colour || 'rgba(0,0,0,0.25)' ].join( ' ' ) ];
	}

	/** transform: translate, rotate, scale and skew, in that order. null when no part is set. */
	function transform( a ) {
		const parts = [];
		const tx = check( 'length', a.translateX );
		const ty = check( 'length', a.translateY );
		if ( tx || ty ) {
			parts.push( 'translate(' + ( tx || '0' ) + ', ' + ( ty || '0' ) + ')' );
		}
		const rotate = plainNumber( a.rotate );
		if ( rotate ) {
			parts.push( 'rotate(' + rotate + 'deg)' );
		}
		const scale = check( 'number', a.scale );
		if ( scale ) {
			parts.push( 'scale(' + scale + ')' );
		}
		const skewX = plainNumber( a.skewX );
		const skewY = plainNumber( a.skewY );
		if ( skewX || skewY ) {
			parts.push( 'skew(' + ( skewX || '0' ) + 'deg, ' + ( skewY || '0' ) + 'deg)' );
		}
		return parts.length ? [ 'transform', parts.join( ' ' ) ] : null;
	}

	/** filter: blur, brightness, contrast, grayscale, invert, saturate, sepia, then hue-rotate. null when no part is set. */
	function filter( a ) {
		const parts = [];
		const blur = check( 'size', a.filterBlur );
		if ( blur ) {
			parts.push( 'blur(' + blur + ')' );
		}
		[
			[ 'filterBrightness', 'brightness' ],
			[ 'filterContrast', 'contrast' ],
			[ 'filterGrayscale', 'grayscale' ],
			[ 'filterInvert', 'invert' ],
			[ 'filterSaturate', 'saturate' ],
			[ 'filterSepia', 'sepia' ],
		].forEach( ( pair ) => {
			const v = check( 'percentnumber', a[ pair[ 0 ] ] );
			if ( v ) {
				parts.push( pair[ 1 ] + '(' + v + ( isVar( v ) ? '' : '%' ) + ')' );
			}
		} );
		const hue = plainNumber( a.filterHueRotate );
		if ( hue ) {
			parts.push( 'hue-rotate(' + hue + 'deg)' );
		}
		return parts.length ? [ 'filter', parts.join( ' ' ) ] : null;
	}

	/** The animation longhands of a preset (the same as animation() in PHP): name, duration, timing, repeat, fill, then delay and direction when set. */
	function animation( a, table ) {
		const opts = ( key ) => {
			const row = ( table || [] ).find( ( r ) => r[ 0 ] === key );
			return row ? row[ 3 ] : [];
		};
		const name = check( 'keyword', a.animationName, opts( 'animationName' ) );
		if ( ! name ) {
			return [];
		}
		const one = ( key, type, dflt ) => check( type, a[ key ], opts( key ) ) || dflt;
		const out = [
			[ 'animation-name', 'snn-' + name ],
			[ 'animation-duration', one( 'animationDuration', 'time', '1s' ) ],
			[ 'animation-timing-function', one( 'animationTiming', 'keyword', 'ease' ) ],
			[ 'animation-iteration-count', one( 'animationIterations', 'keyword', '1' ) ],
			[ 'animation-fill-mode', one( 'animationFill', 'keyword', 'both' ) ],
		];
		const delay = check( 'time', a.animationDelay );
		if ( delay ) {
			out.push( [ 'animation-delay', delay ] );
		}
		const dir = check( 'keyword', a.animationDirection, opts( 'animationDirection' ) );
		if ( dir ) {
			out.push( [ 'animation-direction', dir ] );
		}
		return out;
	}

	/** backdrop-filter and its -webkit- twin: blur, saturate, brightness. The same as backdrop() in PHP. */
	function backdrop( a ) {
		const parts = [];
		const blur = check( 'size', a.backdropBlur );
		if ( blur ) {
			parts.push( 'blur(' + blur + ')' );
		}
		[ [ 'backdropSaturate', 'saturate' ], [ 'backdropBrightness', 'brightness' ] ].forEach( ( pair ) => {
			const v = check( 'percentnumber', a[ pair[ 0 ] ] );
			if ( v ) {
				parts.push( pair[ 1 ] + '(' + v + ( isVar( v ) ? '' : '%' ) + ')' );
			}
		} );
		if ( ! parts.length ) {
			return [];
		}
		const value = parts.join( ' ' );
		return [ [ '-webkit-backdrop-filter', value ], [ 'backdrop-filter', value ] ];
	}

	/** The repeater's stops (JSON), each a colour with an optional position. The same rule as gradient_stops() in PHP. */
	function gradientStops( a ) {
		let list;
		try {
			list = JSON.parse( str( a.gradientStops ) || 'null' );
		} catch ( e ) {
			return [];
		}
		const items = Array.isArray( list ) ? list : list && typeof list === 'object' ? Object.values( list ) : [];
		const out = [];
		items.slice( 0, MAX_STOPS ).forEach( ( item ) => {
			const colour = item && typeof item === 'object' ? check( 'color', item.color ) : '';
			if ( ! colour ) {
				return;
			}
			const stop = check( 'percent', item.stop );
			out.push( stop ? colour + ' ' + stop + '%' : colour );
		} );
		return out.length >= 2 ? out : [];
	}

	/** The gradient as a CSS image. '' when it has no two colours. The same as gradient_value() in PHP. */
	function gradientValue( a ) {
		const stops = gradientStops( a );
		if ( ! stops.length ) {
			return '';
		}
		const list = stops.join( ', ' );
		if ( a.gradientType === 'radial' ) {
			const at = check( 'text', a.gradientPosition );
			return 'radial-gradient(' + ( at ? at + ', ' : '' ) + list + ')';
		}
		const angle = plainNumber( a.gradientAngle );
		return 'linear-gradient(' + ( angle || '180' ) + 'deg, ' + list + ')';
	}

	/** The background declarations of the gradient: the image, and with Apply to: Text the clip and the transparent text. None for an overlay. */
	function gradient( a ) {
		const value = gradientValue( a );
		if ( ! value || a.gradientApply === 'overlay' ) {
			return [];
		}
		if ( a.gradientApply === 'mask' ) {
			return [ [ '-webkit-mask-image', value ], [ 'mask-image', value ] ];
		}
		const image = a.gradientApply === 'text' ? '' : check( 'url', a.backgroundImage );
		const out = [ [ 'background-image', value + ( image ? ', ' + image : '' ) ] ];
		if ( a.gradientApply === 'text' ) {
			out.push( [ 'background-clip', 'text' ], [ '-webkit-background-clip', 'text' ], [ 'color', 'transparent' ] );
		}
		return out;
	}

	/** The overlay's ::before declarations (Apply to: Overlay), as pairs. Empty when the block has no overlay. */
	function overlay( a ) {
		const value = a.gradientApply === 'overlay' ? gradientValue( a ) : '';
		const color = check( 'color', a.overlayColor );
		if ( ! value && ! color ) {
			return [];
		}
		const out = [ [ 'content', '""' ], [ 'position', 'absolute' ], [ 'inset', '0' ], [ 'z-index', '-1' ], [ 'pointer-events', 'none' ], [ 'border-radius', 'inherit' ] ];
		if ( color ) {
			out.push( [ 'background-color', color ] );
		}
		if ( value ) {
			out.push( [ 'background-image', value ] );
		}
		return out;
	}

	/** One position: a value with a comma is dropped (layer_position() in PHP). */
	function layerPosition( value ) {
		const v = check( 'text', scalar( value ) );
		return v.indexOf( ',' ) === -1 ? v : '';
	}
	const scalar = ( v ) => ( v === true ? '1' : v === null || v === undefined || v === false || typeof v === 'object' ? '' : String( v ) );

	/** The image of one layer (layer_image() in PHP). */
	function layerImage( item ) {
		if ( item.type === 'image' ) {
			return check( 'url', scalar( item.image ) );
		}
		if ( item.type === 'color' ) {
			const colour = check( 'color', scalar( item.color ) );
			return colour ? 'linear-gradient(' + colour + ', ' + colour + ')' : '';
		}
		if ( item.type === 'gradient' ) {
			return gradientValue( { gradientType: scalar( item.gradient ), gradientAngle: scalar( item.angle ), gradientPosition: scalar( item.shape ), gradientStops: JSON.stringify( item.stops || [] ) } );
		}
		return '';
	}

	/** The background layers, as one list per background property (background_layers() in PHP). */
	function backgroundLayers( a, table ) {
		let list;
		try {
			list = JSON.parse( str( a.backgroundLayers ) || 'null' );
		} catch ( e ) {
			return [];
		}
		if ( ! list || typeof list !== 'object' || a.gradientApply === 'text' ) {
			return [];
		}
		const opts = ( key ) => ( ( table || ( snn.data && snn.data.styleTable ) || [] ).find( ( x ) => x[ 0 ] === key ) || [] )[ 3 ] || [];
		const rows = [];
		( Array.isArray( list ) ? list : Object.values( list ) ).slice( 0, MAX_LAYERS ).forEach( ( item ) => {
			const image = item && typeof item === 'object' ? layerImage( item ) : '';
			if ( ! image || check( 'onoff', scalar( item.off ) ) === '1' ) {
				return;
			}
			const picture = item.type === 'image';
			rows.push( [
				image,
				check( 'keywordlength', scalar( item.size ), opts( 'backgroundSize' ) ) || ( picture ? 'cover' : 'auto' ),
				layerPosition( item.position ) || ( picture ? 'center center' : '0% 0%' ),
				check( 'keyword', scalar( item.repeat ), opts( 'backgroundRepeat' ) ) || ( picture ? 'no-repeat' : 'repeat' ),
				check( 'keyword', scalar( item.attachment ), opts( 'backgroundAttachment' ) ) || 'scroll',
				check( 'keyword', scalar( item.blend ), opts( 'backgroundBlendMode' ) ) || 'normal',
			] );
		} );
		if ( ! rows.length ) {
			return [];
		}
		const image = check( 'url', a.backgroundImage );
		const under = a.gradientApply === 'overlay' || a.gradientApply === 'mask' ? '' : gradientValue( a );
		[ under, image ].forEach( ( value ) => {
			if ( value ) {
				rows.push( [
					value,
					check( 'keywordlength', a.backgroundSize, opts( 'backgroundSize' ) ) || ( image ? 'cover' : 'auto' ),
					layerPosition( a.backgroundPosition ) || '0% 0%',
					check( 'keyword', a.backgroundRepeat, opts( 'backgroundRepeat' ) ) || 'repeat',
					check( 'keyword', a.backgroundAttachment, opts( 'backgroundAttachment' ) ) || 'scroll',
					check( 'keyword', a.backgroundBlendMode, opts( 'backgroundBlendMode' ) ) || 'normal',
				] );
			}
		} );
		return [ 'background-image', 'background-size', 'background-position', 'background-repeat', 'background-attachment', 'background-blend-mode' ].map( ( prop, i ) => [ prop, rows.map( ( row ) => row[ i ] ).join( ', ' ) ] );
	}

	/** The shape dividers: the declarations of the block's ::after (shapes() in PHP). The drawings come with the table. */
	function shapes( a, table ) {
		if ( ! a.shapeTop && ! a.shapeBottom ) {
			return [];
		}
		const row = ( table || ( snn.data && snn.data.styleTable ) || [] ).find( ( x ) => x[ 0 ] === 'shapeTop' );
		const draw = ( row && row[ 4 ] && row[ 4 ].shapes ) || {};
		const image = [];
		const strip = [];
		const mask = [];
		const cut = [];
		const at = [];
		[ 'Top', 'Bottom' ].forEach( ( side ) => {
			const name = str( a[ 'shape' + side ] ).trim();
			if ( ! Object.prototype.hasOwnProperty.call( draw, name ) ) {
				return;
			}
			const colour = check( 'color', a[ 'shape' + side + 'Color' ] ) || '#ffffff';
			const height = check( 'size', a[ 'shape' + side + 'Height' ] ) || '80px';
			const w = check( 'percentnumber', a[ 'shape' + side + 'Width' ] ) || '100';
			image.push( 'linear-gradient(' + colour + ', ' + colour + ')' );
			strip.push( '100% ' + height );
			mask.push( shapeUrl( draw[ name ], check( 'onoff', a[ 'shape' + side + 'Flip' ] ) === '1', side === 'Bottom' ) );
			cut.push( ( isVar( w ) ? w : w + '%' ) + ' ' + height );
			at.push( 'center ' + side.toLowerCase() );
		} );
		if ( ! image.length ) {
			return [];
		}
		return [
			[ 'content', '""' ],
			[ 'position', 'absolute' ],
			[ 'inset', '-1px 0' ],
			[ 'z-index', check( 'onoff', a.shapeFront ) === '1' ? '1' : '-1' ],
			[ 'pointer-events', 'none' ],
			[ 'border-radius', 'inherit' ],
			[ 'background-image', image.join( ', ' ) ],
			[ 'background-size', strip.join( ', ' ) ],
			[ 'background-position', at.join( ', ' ) ],
			[ 'background-repeat', 'no-repeat' ],
			[ 'mask-image', mask.join( ', ' ) ],
			[ 'mask-size', cut.join( ', ' ) ],
			[ 'mask-position', at.join( ', ' ) ],
			[ 'mask-repeat', 'no-repeat' ],
		];
	}

	/** A shape as a data address (shape_url() in PHP). */
	function shapeUrl( inside, flip, bottom ) {
		const svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1200 120' preserveAspectRatio='none'><g transform='translate(" + ( flip ? '1200' : '0' ) + ' ' + ( bottom ? '120' : '0' ) + ') scale(' + ( flip ? '-1' : '1' ) + ' ' + ( bottom ? '-1' : '1' ) + ")'>" + inside + '</g></svg>';
		return 'url("data:image/svg+xml,' + svg.replace( /</g, '%3C' ).replace( />/g, '%3E' ).replace( /#/g, '%23' ) + '")';
	}

	/**
	 * The declarations of a block for a table: the table's rows in their order (as the PHP writes them), then the composed
	 * Style properties. opts.view: the declarations of a view rule (a value that is the base's default is written too).
	 * @return {Array<[string, string]>} [ css property, value ] pairs.
	 */
	function declarations( a, table, opts ) {
		const view = !! ( opts && opts.view );
		const display = displayOf( a );
		const out = [];
		( table || [] ).forEach( ( row ) => {
			const key = row[ 0 ];
			const css = row[ 1 ];
			const type = row[ 2 ];
			const options = row[ 3 ] || [];
			const rule = row[ 4 ] || {};
			if ( ! applies( rule, display, a ) ) {
				return;
			}
			if ( rule.compose ) {
				compose( rule.compose, a ).forEach( ( d ) => out.push( d ) );
				return;
			}
			if ( ! css ) {
				return;
			}
			let value = check( type, a[ key ], options );
			// The default size of an image is cover (the same rule as declarations() in PHP).
			if ( ! value && key === 'backgroundSize' && check( 'url', a.backgroundImage ) ) {
				value = 'cover';
			}
			// The block type's own align in a flex box, none in a grid (the same rule as declarations() in PHP).
			if ( ! value && key === 'alignItems' && a.__align ) {
				if ( isGrid( display ) ) {
					if ( view ) {
						out.push( [ 'align-items', 'normal' ] );
					}
					return;
				}
				value = a.__align;
			}
			// A width with no line style is a solid line.
			if ( ! value && rule.with ) {
				const width = ( table || [] ).find( ( x ) => x[ 0 ] === rule.with );
				if ( width && check( width[ 2 ], a[ rule.with ] ) ) {
					value = 'solid';
				}
			}
			if ( ! value && rule.default !== undefined ) {
				value = rule.default;
			}
			if ( ! value ) {
				return;
			}
			if ( rule.gridWord && ( rule.gridWord === 'always' || isGrid( display ) ) ) {
				value = gridWord( value );
			}
			if ( rule.skip !== undefined && rule.skip === value && ! view ) {
				return;
			}
			out.push( [ css, value ] );
			// extra: written with the row, unless the flag named by extraUnless is on (the same rule as declarations() in PHP).
			const extraOff = !! rule.extraUnless && check( 'flag', a[ rule.extraUnless ] ) === '1';
			( rule.extra || [] ).forEach( ( e ) => {
				out.push( [ e[ 0 ], extraOff ? '0' : e[ 1 ] ] );
			} );
		} );
		[ boxShadow( a ), textShadow( a ), transform( a ), filter( a ) ].forEach( ( d ) => {
			if ( d ) {
				out.push( d );
			}
		} );
		backdrop( a ).forEach( ( d ) => out.push( d ) );
		animation( a, table ).forEach( ( d ) => out.push( d ) );
		gradient( a ).forEach( ( d ) => out.push( d ) );
		backgroundLayers( a, table ).forEach( ( d ) => out.push( d ) );
		if ( overlay( a ).length || shapes( a, table ).length ) {
			if ( ! out.some( ( d ) => d[ 0 ] === 'position' ) ) {
				out.push( [ 'position', 'relative' ] );
			}
			out.push( [ 'isolation', 'isolate' ] );
		}
		return out;
	}

	/** 'margin-top' becomes 'marginTop', as React's style objects name them. */
	function camel( prop ) {
		return prop.replace( /-([a-z])/g, ( m, c ) => c.toUpperCase() );
	}

	/** The style of a block as a React style object, from the table in snn.data (the block's canvas uses it). */
	function styleObject( a, opts ) {
		const out = {};
		declarations( a, ( snn.data && snn.data.styleTable ) || [], opts ).forEach( ( d ) => {
			// A custom property (--snn-icon-size) keeps its name: React takes it as it is.
		out[ d[ 0 ].indexOf( '--' ) === 0 ? d[ 0 ] : camel( d[ 0 ] ) ] = d[ 1 ];
		} );
		return out;
	}

	/** Units that step by a tenth (em, rem and percent). Other units, and a bare number, step by one. */
	const TENTH_UNITS = [ 'em', 'rem', '%' ];

	/**
	 * The value of an arrow key on a number field: the number and its unit, moved by one step (a tenth for em, rem and %;
	 * ten times the step with Shift, which is one for those). The unit stays. Null when the text is not a number with an
	 * optional unit, so the field keeps what is typed. min: the least the value can go (0 for the sizes that take no minus).
	 */
	function step( text, dir, shift, min ) {
		const m = /^(-?(?:\d+\.?\d*|\.\d+))(px|em|rem|%|vw|vh|deg|ms|s)?$/.exec( str( text ).trim() );
		if ( ! m ) {
			return null;
		}
		const unit = m[ 2 ] || '';
		const tenth = TENTH_UNITS.indexOf( unit ) !== -1;
		const by = shift ? ( tenth ? 1 : 10 ) : tenth ? 0.1 : 1;
		let next = Math.round( ( Number( m[ 1 ] ) + dir * by ) * 1000 ) / 1000;
		if ( min !== undefined && next < min ) {
			next = min;
		}
		return String( next ) + unit;
	}

	/** The table's keys (the settings a hover state may set). */
	function tableKeys() {
		return ( ( snn.data && snn.data.styleTable ) || [] ).map( ( row ) => row[ 0 ] );
	}

	/** A hover level as the server keeps it: the table's keys, and only values that are not empty. */
	function cleanLevel( level ) {
		const out = {};
		if ( ! level || typeof level !== 'object' ) {
			return out;
		}
		tableKeys().forEach( ( k ) => {
			const v = level[ k ];
			if ( v !== undefined && v !== null && String( v ) !== '' ) {
				out[ k ] = String( v );
			}
		} );
		return out;
	}

	/** The last value of each property of a list of [property, value] pairs (the browser reads the last one). */
	function lastOf( pairs ) {
		const map = {};
		pairs.forEach( ( d ) => {
			map[ d[ 0 ] ] = d[ 1 ];
		} );
		return map;
	}

	/** The overlay as text, so two overlays compare as the PHP does (SNN_Style::hover_parts()). */
	function overlayText( a ) {
		return overlay( a ).map( ( d ) => d[ 0 ] + ':' + d[ 1 ] ).join( ';' );
	}

	/**
	 * What a hover changes on one level, as [declarations, overlay] text: a property is written when its last value differs
	 * from the normal level's. The same rule as hover_parts() in style.php.
	 */
	function hoverParts( normal, hovered, view ) {
		const table = ( snn.data && snn.data.styleTable ) || [];
		const nv = lastOf( declarations( normal, table, { view } ) );
		const hv = lastOf( declarations( hovered, table, { view } ) );
		const diff = Object.keys( hv )
			.filter( ( p ) => nv[ p ] === undefined || nv[ p ] !== hv[ p ] )
			.map( ( p ) => p + ':' + hv[ p ] );
		const on = overlayText( normal );
		const oh = overlayText( hovered );
		const sn = shapes( normal ).map( ( d ) => d.join( ':' ) ).join( ';' );
		const sh = shapes( hovered ).map( ( d ) => d.join( ':' ) ).join( ';' );
		return [ diff.join( ';' ), on !== oh ? ( oh || 'content:none' ) : '', sn !== sh ? ( sh || 'content:none' ) : '' ];
	}

	/** The values of one state, from the states attribute (SNN_Style::state_values()). */
	/** Class states (SNN_Style::state_selector() in style.php): 'class:<name>', with the class on the block, its parent or an ancestor. */
	const CLASS_PREFIX = 'class:';
	const CLASS_NAME_OK = /^-?[_a-zA-Z][_a-zA-Z0-9-]{0,63}$/;
	const isClassState = ( id ) => typeof id === 'string' && id.indexOf( CLASS_PREFIX ) === 0;
	const className = ( id ) => ( isClassState( id ) && CLASS_NAME_OK.test( id.slice( CLASS_PREFIX.length ) ) ? id.slice( CLASS_PREFIX.length ) : '' );

	/**
	 * Selector states ('sel:& > svg', 'sel:&::after', 'sel:& a, &:hover'): the same rules as sel_state_text() and the
	 * rest in style.php. Any selector that stays one scoped rule: every comma part starts with &, no { } ; @ < \ / or line
	 * break, brackets and quotes close, a pseudo-element only ends a part. selSupported() adds the browser's own check.
	 */
	const SEL_PREFIX = 'sel:';
	const isSelState = ( id ) => typeof id === 'string' && id.indexOf( SEL_PREFIX ) === 0;
	const isCustomState = ( id ) => isClassState( id ) || isSelState( id );

	/** The comma parts of a selector at the top level, or [] when a bracket or quote does not close. */
	function selSplit( v ) {
		const parts = [];
		let cur = '';
		let round = 0;
		let square = 0;
		let quote = '';
		for ( const ch of String( v ) ) {
			if ( quote ) {
				quote = ch === quote ? '' : quote;
			} else if ( ch === '"' || ch === "'" ) {
				quote = ch;
			} else if ( ch === '(' ) {
				round++;
			} else if ( ch === ')' ) {
				round--;
			} else if ( ch === '[' ) {
				square++;
			} else if ( ch === ']' ) {
				square--;
			} else if ( ch === ',' && ! round && ! square ) {
				parts.push( cur );
				cur = '';
				continue;
			}
			if ( round < 0 || square < 0 ) {
				return [];
			}
			cur += ch;
		}
		if ( quote || round || square ) {
			return [];
		}
		parts.push( cur );
		return parts;
	}

	/** A selector state's text, normalised ('& > svg', '& a, &:hover'), or '' when it is not allowed. */
	function selState( value ) {
		const v = String( value || '' ).replace( /\s+/g, ' ' ).trim();
		if ( ! v || v.length > 300 || /[{};@<\\/\x00-\x1F\x7F]/.test( v ) ) {
			return '';
		}
		const parts = selSplit( v );
		if ( ! parts.length ) {
			return '';
		}
		const out = [];
		for ( let part of parts ) {
			part = part.trim();
			if ( ! part ) {
				return '';
			}
			if ( part[ 0 ] !== '&' ) {
				part = /^[:\[.#]/.test( part ) ? '&' + part : '& ' + part;
			}
			part = part.replace( /^&\s*([>+~])\s*/, '& $1 ' );
			if ( part === '&' || part.indexOf( '&', 1 ) !== -1 || ! /^&[\s>+~.#:\[]/.test( part ) ) {
				return '';
			}
			if ( /::[a-zA-Z-]+(?=.)/.test( part ) && ! /::[a-zA-Z-]+(\([^()]*\))?$/.test( part ) ) {
				return '';
			}
			if ( part.split( '::' ).length > 2 ) {
				return '';
			}
			out.push( part );
		}
		return out.join( ', ' );
	}

	/** True when the browser knows every comma part of the selector (CSS.supports takes one part at a time); true where it cannot tell (no CSS.supports). */
	function selSupported( text ) {
		const t = selState( text );
		if ( ! t ) {
			return false;
		}
		try {
			return ! window.CSS || ! window.CSS.supports ? true : selSplit( t ).every( ( part ) => window.CSS.supports( 'selector(' + part.trim().replace( /^&/, '.snn-x' ) + ')' ) );
		} catch ( e ) {
			return true;
		}
	}
	const selText = ( id ) => ( isSelState( id ) ? selState( id.slice( SEL_PREFIX.length ) ) : '' );
	/** The pseudo-element every part ends in, or '' when they differ or have none. */
	function pseudoElement( text ) {
		let found = null;
		for ( const part of selSplit( text || '' ) ) {
			const el = ( ( /::([a-zA-Z-]+)$/.exec( part.trim() ) || [] )[ 1 ] || '' ).toLowerCase();
			if ( found !== null && found !== el ) {
				return '';
			}
			found = el;
		}
		return found || '';
	}
	const allBeforeAfter = ( text ) => {
		const parts = selSplit( text || '' );
		return parts.length > 0 && parts.every( ( p ) => /::(before|after)$/i.test( p.trim() ) );
	};
	const hasBefore = ( text ) => selSplit( text || '' ).some( ( p ) => /::before$/i.test( p.trim() ) );
	const hasAfter = ( text ) => selSplit( text || '' ).some( ( p ) => /::after$/i.test( p.trim() ) );
	/** True when any part styles another element than the block (a child or a pseudo-element). */
	function targetsOther( text ) {
		return selSplit( text || '' ).some( ( part ) => {
			let flat = part.replace( /"[^"]*"|'[^']*'/g, '' );
			let prev;
			do {
				prev = flat;
				flat = flat.replace( /\([^()]*\)|\[[^\[\]]*\]/g, '' );
			} while ( flat !== prev );
			flat = flat.trim();
			return /::|[\s>+~]/.test( flat );
		} );
	}
	/** The Content of a ::before/::after state as a CSS string (content_value() in style.php). */
	function contentValue( text ) {
		const t = String( text === undefined || text === null ? '' : text ).replace( /[\x00-\x1F\x7F]/g, ' ' ).slice( 0, 200 );
		return '"' + t.replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' ).replace( /</g, '\\3c ' ) + '"';
	}

	/** The editor's class that holds a state on in the canvas: snn-force-hover, snn-force-class-is-open, snn-force-sel-1x2k. */
	function forceClass( id ) {
		if ( isSelState( id ) ) {
			let hash = 0;
			for ( const ch of String( id ) ) {
				hash = ( hash * 31 + ch.charCodeAt( 0 ) ) | 0;
			}
			return 'snn-force-sel-' + ( hash >>> 0 ).toString( 36 );
		}
		return 'snn-force-' + String( id ).replace( ':', '-' );
	}

	/** The interaction pseudo-classes a held-on preview leaves out, so the state shows without the pointer on it. */
	const LIVE_PSEUDO = /:(?:hover|focus-visible|focus-within|focus|active|visited)(?![\w-])/g;

	/**
	 * The selector of a state for a block class (written as it is given, e.g. 'x.x'): the element state's pseudo-class, or
	 * the class of a class state where it sits. '' for an unknown state. The same rule as state_selector() in PHP.
	 */
	function stateSelector( a, id, cls ) {
		const pseudoOf = ( snn.data && snn.data.states ) || { hover: ':hover' };
		if ( pseudoOf[ id ] ) {
			return '.' + cls + pseudoOf[ id ];
		}
		if ( isSelState( id ) ) {
			const text = selText( id );
			return text ? selSplit( text ).map( ( p ) => '.' + cls + p.trim().slice( 1 ) ).join( ',' ) : '';
		}
		const name = className( id );
		if ( ! name ) {
			return '';
		}
		const on = ( stateValues( a, id ).on ) || 'self';
		return on === 'parent' ? '.' + name + '>.' + cls : on === 'ancestor' ? '.' + name + ' .' + cls : '.' + cls + '.' + name;
	}

	/** Every state id of a block, in the order the rules are printed: the element states, then its class states. */
	function stateIds( a ) {
		const pseudoOf = ( snn.data && snn.data.states ) || { hover: ':hover' };
		const own = Object.keys( ( a && a.states ) || {} );
		return Object.keys( pseudoOf ).concat( own.filter( ( id ) => className( id ) ), own.filter( ( id ) => selText( id ) ) );
	}

	function stateValues( a, id ) {
		return ( a.states && a.states[ id ] ) || {};
	}

	/**
	 * The hover rule of one level of a block, for the editor's canvas (which draws one view at a time, so there is no media
	 * rule): level is 'base' or a view's id. cls is the block's class (written twice, as the front end does).
	 * forced adds the editor's class for a hover that is held on (snn-force-hover), so the panel can show the hover state.
	 * The same layers as hover_rules() in style.php.
	 */
	function hoverRules( a, cls, level, forced, id ) {
		const state = id || 'hover';
		const sel = stateSelector( a, state, cls );
		if ( ! sel ) {
			return '';
		}
		const hs = stateValues( a, state );
		const text = selText( state );
		const content = !! text && allBeforeAfter( text );
		if ( text && ( ( hasBefore( text ) && overlay( a ).length ) || ( hasAfter( text ) && shapes( a ).length ) ) ) {
			return '';
		}
		// A child or pseudo-element starts from nothing, as in state_rules().
		if ( text && targetsOther( text ) ) {
			a = {};
		}
		const own = a.responsive || {};
		// The normal values of the level and the state's values of the levels above it, then the state's own (state_rules() in PHP).
		let below = a;
		let over = {};
		let mine = cleanLevel( hs.base );
		if ( level !== 'base' ) {
			views.layers( views.device( level ) ).forEach( ( id ) => {
				below = Object.assign( {}, below, own[ id ] || {} );
				over = Object.assign( {}, over, mine );
				mine = cleanLevel( hs[ id ] );
			} );
		}
		const lower = level === 'base' ? a : Object.assign( {}, below, over );
		// Compared in full on every level (view mode), as state_rules() does: a state may turn a hidden block back to block.
		let [ decls, before, after ] = hoverParts( lower, Object.assign( {}, lower, mine ), true );
		if ( text ) {
			before = '';
			after = '';
			if ( content ) {
				decls = 'content:' + contentValue( hs.content ) + ( decls ? ';' + decls : '' );
			}
		}
		// The held-on copy: the block with the editor's class; a selector state keeps its child or pseudo-element and drops
		// the pointer pseudo-classes, so it shows while the panel holds it.
		const held = text ? selSplit( text ).map( ( p ) => '.' + cls + '.' + forceClass( state ) + p.trim().slice( 1 ).replace( LIVE_PSEUDO, '' ) ).join( ',' ) : '';
		const pick = ( p ) => ( forced ? sel + p + ',' + ( held || '.' + cls + '.' + forceClass( state ) + p ) : sel + p );
		let out = '';
		if ( decls ) {
			out += pick( '' ) + '{' + decls + '}';
		}
		if ( before ) {
			out += pick( '::before' ) + '{' + before + '}';
		}
		if ( after ) {
			out += pick( '::after' ) + '{' + after + '}';
		}
		return out;
	}

	snn.styleProps = { check, declarations, camel, overlay, shapes, styleObject, gridWord, displayOf, step, hoverRules, stateValues, cleanLevel, stateSelector, stateIds, isClassState, className, forceClass, CLASS_NAME_OK, isSelState, isCustomState, selState, selText, selSplit, selSupported, pseudoElement, allBeforeAfter, hasBefore, hasAfter, targetsOther, SEL_PREFIX };
} )( typeof window !== 'undefined' ? window : globalThis );

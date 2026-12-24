/**
 * Global styles: the modal and the toolbar button. See includes/block/global-styles.php.
 *
 * The modal is plain DOM (no React), so it works the same in wp-admin and in the block editor
 * and the Site Editor. The button sits in the editors' pinned items area at the top right, next
 * to Settings. Values are read and saved through REST (snn/v1/global-styles), and fonts are
 * downloaded through snn/v1/global-styles/fonts.
 */
( function () {
	var VAR_ICON = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true" focusable="false"><path d="M5.5 2.5C4 2.5 4 3.5 4 5s-.2 2.5-1.5 3C3.8 8.5 4 9.5 4 11s0 2.5 1.5 2.5M10.5 2.5c1.5 0 1.5 1 1.5 2.5s.2 2.5 1.5 3c-1.3.5-1.5 1.5-1.5 3s0 2.5-1.5 2.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'; // the variables button: braces (it was a bold V)
	'use strict';

	if ( window.snnGlobalStylesLoaded ) {
		return;
	}
	window.snnGlobalStylesLoaded = true;

	var cfg = window.snnGlobalStyles || {};
	var t = cfg.i18n || {};
	var schema = cfg.schema || [];
	var maxColors = cfg.maxColors || 12;
	var maxFonts = cfg.maxFonts || 12;
	var maxVariables = cfg.maxVariables || 500;
	// Starting values for a fluid size: 16 px at 380 px of viewport, 24 px at 1400 px.
	var FLUID_DEFAULT = { min: 16, max: 24, minVp: 380, maxVp: 1400 };
	var subsetChoices = cfg.subsets || [ 'latin' ];
	var weightChoices = [ '300', '400', '500', '600', '700', '800', '900' ];
	var state = null; // { draft, saved, tab, opener }
	var overlay = null;

	var LENGTH_RE = /^(0|\d+(\.\d+)?(px|rem|em|%|vw|vh|ch|vmin|vmax))$/;

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	function clone( value ) {
		return JSON.parse( JSON.stringify( value ) );
	}

	function getPath( obj, path ) {
		return path.split( '.' ).reduce( function ( node, key ) {
			return node === null || node === undefined ? undefined : node[ key ];
		}, obj );
	}

	function setPath( obj, path, value ) {
		var keys = path.split( '.' );
		var last = keys.pop();
		var node = keys.reduce( function ( parent, key ) {
			if ( ! parent[ key ] || typeof parent[ key ] !== 'object' ) {
				parent[ key ] = {};
			}
			return parent[ key ];
		}, obj );
		node[ last ] = value;
	}

	/* ------------------------------------------------------------------
	 * Conditional styles: which style the fields edit
	 * ---------------------------------------------------------------- */

	/** The tabs whose fields belong to a style: the default one, or the conditional style chosen in the style bar. */
	var STYLE_TABS = [ 'global', 'blocks', 'typography' ];

	/** The conditional style being edited, or null for the default style. */
	function currentSet() {
		return state && state.set && state.draft ? state.draft.sets.filter( function ( s ) {
			return s.id === state.set;
		} )[ 0 ] || null : null;
	}

	/** Where the fields of the style being edited are written: the draft, or the conditional style. */
	function layer( path ) {
		return /^(blocks|typography\.headings)\./.test( path ) ? currentSet() || state.draft : state.draft;
	}

		/** Ordered views for per-screen block styles: Desktop, then Tablet, Mobile, and custom breakpoints (widest-first for cascade). */
		function modalViews() {
			var bp = ( state && state.draft && state.draft.breakpoints ) || { tablet: 991, mobile: 478 };
			var nonDesktop = [
				{ id: 'tablet', label: t.tablet || 'Tablet', width: Number( bp.tablet ) || 991 },
				{ id: 'mobile', label: t.mobile || 'Mobile', width: Number( bp.mobile ) || 478 },
			].concat( ( bp.extra || [] ).map( function ( x ) {
				return { id: x.id, label: x.name || ( x.width + 'px' ), width: Number( x.width ) || 0 };
			} ) ).filter( function ( x ) {
				return x.width > 0;
			} );
			nonDesktop.sort( function ( a, b ) { return b.width - a.width; } );
			return [ { id: 'desktop', label: t.desktop || 'Desktop', width: null } ].concat( nonDesktop );
		}

		function activeView() {
			var id = ( state && state.view ) || 'desktop';
			var ok = modalViews().some( function ( v ) { return v.id === id; } );
			if ( ! ok && state ) {
				state.view = 'desktop';
				return 'desktop';
			}
			return id;
		}

		function blockPathParts( path ) {
			var m = /^blocks\.([^.]+)\.([^.]+)$/.exec( path );
			return m ? { entry: m[ 1 ], field: m[ 2 ] } : null;
		}

		function blockFieldPath( path, viewId ) {
			var parts = blockPathParts( path );
			if ( ! parts || ! viewId || viewId === 'desktop' ) {
				return path;
			}
			return 'blocks.' + parts.entry + '.responsive.' + viewId + '.' + parts.field;
		}

		function viewHasOverrides( viewId ) {
			var blocks = ( ( currentSet() || state.draft ) || {} ).blocks || {};
			return Object.keys( blocks ).some( function ( entryKey ) {
				var entry = blocks[ entryKey ] || {};
				if ( viewId === 'desktop' ) {
					return Object.keys( entry ).some( function ( k ) { return k !== 'responsive' && entry[ k ] !== '' && entry[ k ] !== undefined; } );
				}
				var r = ( entry.responsive || {} )[ viewId ] || {};
				return Object.keys( r ).some( function ( k ) { return r[ k ] !== '' && r[ k ] !== undefined; } );
			} );
		}

		function groupHasOverrides( group, viewId ) {
			var fields = group.fields || [];
			return fields.some( function ( f ) {
				var v = f.path ? getPath( layer( f.path ), blockFieldPath( f.path, viewId ) ) : '';
				return v !== '' && v !== null && v !== undefined && v !== false;
			} );
		}

		function getField( path ) {
			return getPath( layer( path ), blockFieldPath( path, activeView() ) );
		}

		function setField( path, value ) {
			var target = layer( path );
			var viewId = activeView();
			var p = blockFieldPath( path, viewId );
			if ( viewId !== 'desktop' && blockPathParts( path ) && ( value === '' || value === undefined || value === null ) ) {
				var parts = blockPathParts( path );
				var entry = target.blocks && target.blocks[ parts.entry ];
				if ( entry && entry.responsive && entry.responsive[ viewId ] ) {
					delete entry.responsive[ viewId ][ parts.field ];
					if ( ! Object.keys( entry.responsive[ viewId ] ).length ) delete entry.responsive[ viewId ];
					if ( ! Object.keys( entry.responsive ).length ) delete entry.responsive;
				}
				return;
			}
			setPath( target, p, value );
		}

		/** The fluid settings of the style being edited. */
		function fluidMap() {
			return ( currentSet() || state.draft ).fluid;
		}

		/** What an empty field shows: the value under it (wider view -> Desktop -> default style). '' when nothing is under it. */
		function inheritedOf( field ) {
			if ( field.path.indexOf( 'page.' ) === 0 ) {
				// The site as this page sees it, its conditional styles included; else the default style.
				var here = window.snn && window.snn.data && window.snn.data.globalBlocks && window.snn.data.globalBlocks.site;
				return String( ( here || state.draft.blocks.site || {} )[ field.path.slice( 5 ) ] || '' );
			}
			var viewId = activeView();
			var parts = blockPathParts( field.path );
			if ( parts && viewId !== 'desktop' ) {
				var views = modalViews();
				var idx = views.map( function ( x ) { return x.id; } ).indexOf( viewId );
				var checkLayer = function ( src, maxIdx ) {
					for ( var i = maxIdx; i >= 0; i-- ) {
						var val = getPath( src, blockFieldPath( field.path, views[ i ].id ) );
						if ( val !== null && val !== undefined && val !== '' ) return String( val );
					}
					return '';
				};
				var fromSet = currentSet() ? checkLayer( currentSet(), idx - 1 ) : '';
				if ( fromSet ) return fromSet;
				return checkLayer( state.draft, currentSet() ? idx : idx - 1 );
			}
			var v = currentSet() ? getPath( state.draft, field.path ) : '';
			return v === null || v === undefined ? '' : String( v );
		}

	/** var(--name) replaced by the value of the site's variable, for the previews of the window. */
	function resolveVar( value ) {
		var m = /^var\(--([A-Za-z0-9_-]+)\)$/.exec( String( value || '' ).trim() );
		var found = m ? state.draft.variables.filter( function ( v ) {
			return v.name === m[ 1 ];
		} )[ 0 ] : null;
		return found ? found.value : String( value || '' );
	}

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		attrs = attrs || {};
		Object.keys( attrs ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'on' ) {
				Object.keys( value ).forEach( function ( type ) {
					node.addEventListener( type, value[ type ] );
				} );
			} else if ( key === 'text' ) {
				node.textContent = value;
			} else if ( key === 'html' ) {
				node.innerHTML = value; // fixed markup of this file only (icons), never user text
			} else if ( key === 'value' ) {
				node.value = value;
			} else if ( key === 'disabled' ) {
				node.disabled = true;
			} else {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function labelise( key ) {
		var text = String( key ).replace( /[-_]+/g, ' ' );
		return text.charAt( 0 ).toUpperCase() + text.slice( 1 );
	}

	function api( options ) {
		return window.wp.apiFetch( Object.assign( { url: cfg.restUrl }, options ) );
	}

	function inEditor() {
		return !! cfg.inEditor;
	}

	/** The post open in the block editor, when it is a page or post (its ID is a number). Null in the Site Editor. */
	function currentPageId() {
		if ( ! inEditor() || ! window.wp || ! window.wp.data ) {
			return null;
		}
		var id = null;
		try {
			id = window.wp.data.select( 'core/editor' ).getCurrentPostId();
		} catch ( error ) {
			id = null;
		}
		return /^\d+$/.test( String( id ) ) ? String( id ) : null;
	}

	/** The page styles from the server, as an object (an empty PHP array is read as nothing). */
	function pageValues( values ) {
		return values && typeof values === 'object' && ! Array.isArray( values ) ? clone( values ) : {};
	}

	/** The draft without the page styles: those are saved to their own route. */
	function globalValues( draft ) {
		var out = clone( draft );
		delete out.page;
		return out;
	}

	/** A slug for a new colour: lower case, dashes, unique among the colours in the draft. */
	function newSlug( name, colors ) {
		var base = String( name ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ) || 'colour';
		var slug = base;
		var n = 2;
		var taken = colors.map( function ( c ) {
			return c.slug;
		} );
		while ( taken.indexOf( slug ) !== -1 ) {
			slug = base + '-' + n;
			n++;
		}
		return slug;
	}

	/* ------------------------------------------------------------------
	 * Validation (the server sanitises too; this tells the user what is wrong)
	 * ---------------------------------------------------------------- */

	/** A length, or a variable this site has. */
	function lengthOk( value, draft ) {
		value = String( value ).trim();
		var m = /^var\(\s*--([A-Za-z0-9_-]+)\s*\)$/.exec( value );
		return m ? knownVar( m[ 1 ], draft ) : LENGTH_RE.test( value.toLowerCase() );
	}

	/** Every palette slug, shades included (the stored form of a palette colour). */
	function paletteSlugs( draft ) {
		return draft.colors.reduce( function ( all, c ) {
			return all.concat( [ c.slug ], Object.keys( shadesOf( c ) ).map( function ( step ) {
				return c.slug + '-' + step;
			} ) );
		}, [] );
	}

	/** A variable this site has: a variable, a palette colour or shade, or a font (font-system, font-slug). */
	function knownVar( name, draft ) {
		return draft.variables.some( function ( v ) {
			return v.name === name;
		} ) || paletteSlugs( draft ).indexOf( name ) !== -1 || name === 'font-system' || ( draft.fonts || [] ).some( function ( f ) {
			return 'font-' + f.slug === name;
		} );
	}

	/** A colour field's value: the same rule as SNN_Block_Defaults::clean_color(). */
	function colourOk( value, draft ) {
		value = String( value ).trim();
		if ( paletteSlugs( draft ).indexOf( value ) !== -1 ) {
			return true;
		}
		var m = /^var\(\s*--([A-Za-z0-9_-]+)\s*\)$/.exec( value );
		if ( m ) {
			return knownVar( m[ 1 ], draft );
		}
		// Any CSS colour: the one rule of controls/color-picker.js (SNN_Style::color() in PHP).
		return window.snn && snn.colorPicker ? snn.colorPicker.valid( value ) : /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test( value );
	}

	/** The colour a stored value paints, for a swatch: a palette slug or shade, var(--x), or the CSS colour itself. */
	function colourOf( value ) {
		var v = String( value || '' ).trim();
		if ( ! v ) {
			return '';
		}
		var m = /^var\(\s*--([A-Za-z0-9_-]+)\s*\)$/.exec( v );
		var name = m ? m[ 1 ] : v;
		var found = state.draft.colors.reduce( function ( hit, x ) {
			var shade = name.indexOf( x.slug + '-' ) === 0 ? shadesOf( x )[ name.slice( x.slug.length + 1 ) ] : '';
			return hit || ( x.slug === name ? x.color : shade || '' );
		}, '' );
		if ( found ) {
			return found;
		}
		if ( m ) {
			var r = resolveVar( v );
			return r !== v ? colourOf( r ) : '';
		}
		return colourOk( v, state.draft ) ? v : '';
	}

	/** A letter spacing: normal, a variable, or a length below or above zero (the same rule as SNN_Block_Defaults 'letter'). */
	function letterOk( value, draft ) {
		var v = String( value ).trim().toLowerCase().replace( ',', '.' );
		if ( v === 'normal' ) {
			return true;
		}
		if ( /^var\(/.test( v ) ) {
			return lengthOk( v, draft );
		}
		var m = /^-?(\d*\.?\d+)(px|rem|em|ch)?$/.exec( v );
		if ( ! m ) {
			return false;
		}
		if ( ! m[ 2 ] ) {
			return parseFloat( m[ 1 ] ) === 0;
		}
		return Math.abs( parseFloat( v ) ) <= ( m[ 2 ] === 'px' ? 40 : 2 );
	}

	/** What is wrong with one field's value, or ''. The same check marks the field while typing and stops Done and Save. */
	function fieldError( field, raw, draft ) {
		var value = String( raw === null || raw === undefined ? '' : raw ).trim();
		if ( value === '' && field.optional ) {
			return '';
		}
		if ( field.type === 'length' || ( field.type === 'size' && ! draft.fluid[ field.path ] ) ) {
			return lengthOk( value, draft ) ? '' : t.lengthError;
		}
		if ( field.type === 'box' ) {
			var parts = value.split( /\s+(?![^(]*\))/ );
			return parts.length <= 4 && parts.every( function ( part ) {
				return lengthOk( part, draft );
			} ) ? '' : t.boxError;
		}
		if ( field.type === 'line' ) {
			var ln = value.replace( ',', '.' );
			if ( /^\d+(\.\d+)?$/.test( ln ) ) {
				return parseFloat( ln ) >= field.min && parseFloat( ln ) <= field.max ? '' : t.lineError;
			}
			return value === 'normal' || lengthOk( value, draft ) ? '' : t.lineError;
		}
		if ( field.type === 'letter' ) {
			return letterOk( value, draft ) ? '' : t.letterError || 'Use normal, a length such as -0.02em, 0.05em or 1px (up to 2em or 40px), or a variable (V).';
		}
		if ( field.type === 'color' ) {
			return colourOk( value, draft ) ? '' : t.colorError || 'Use a color of the palette, a variable (V), or a CSS color: #hex, rgb(), hsl(), transparent.';
		}
		if ( field.type === 'number' ) {
			var n = value.replace( ',', '.' );
			if ( ! /^\d+(\.\d+)?$/.test( n ) || parseFloat( n ) < field.min || parseFloat( n ) > field.max ) {
				return String( t.rangeError ).replace( '%1$s', field.min ).replace( '%2$s', field.max );
			}
		}
		return '';
	}

	/** Every field of a tab's groups, the cards inside a group included. */
	function fieldsOf( groups ) {
		return ( groups || [] ).reduce( function ( all, group ) {
			return all.concat( group.fields || [], fieldsOf( group.groups ) );
		}, [] );
	}

	/** The errors of a draft: { text, tab }, tab being the page of the window that holds the field. */
	function validate( draft ) {
		var errors = [];
		function add( tab, text, set ) {
			errors.push( { tab: tab, text: ( set ? set.name + ' › ' : '' ) + text, set: set ? set.id : '' } );
		}
		if ( ! draft.colors.length || draft.colors.some( function ( c ) {
			return ! String( c.slug || '' ).trim();
		} ) ) {
			add( 'colors', t.nameNeeded );
		}
		schema.forEach( function ( tab ) {
			if ( tab.page && ! ( state && state.pageId ) ) {
				return; // No page open: its fields are not shown.
			}
			fieldsOf( tab.groups ).forEach( function ( field ) {
				var why = fieldError( field, getPath( draft, field.path ), draft );
				if ( why ) {
					add( tab.id, field.label + ': ' + why );
				}
			} );
		} );
		// The fields a conditional style sets: the same checks.
		draft.sets.forEach( function ( set ) {
			schema.forEach( function ( tab ) {
				fieldsOf( tab.groups ).forEach( function ( field ) {
					var why = field.path.indexOf( 'blocks.' ) === 0 ? fieldError( field, getPath( set, field.path ), draft ) : '';
					if ( why ) {
						add( tab.id, field.label + ': ' + why, set );
					}
				} );
			} );
		} );
		// Heading sizes: a length unless fluid. A conditional style can leave them empty.
		[ null ].concat( draft.sets ).forEach( function ( set ) {
			var from = set || draft;
			[ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ].forEach( function ( tag ) {
				var key = 'typography.headings.' + tag;
				var value = String( getPath( from, key ) || '' ).trim();
				if ( set && ! value && ! from.fluid[ key ] ) {
					return;
				}
				if ( from.fluid[ key ] ? ! fluidValid( from.fluid[ key ] ) : ! lengthOk( value, draft ) ) {
					add( 'typography', tag.toUpperCase() + ': ' + ( from.fluid[ key ] ? t.fluidError : t.lengthError ), set );
				}
			} );
		} );
		( ( draft.breakpoints || {} ).extra || [] ).forEach( function ( view ) {
			if ( state && state.draft === draft && viewError( view ) ) {
				add( 'global', view.name + ': ' + t.viewError );
			}
		} );
		// Variables: a valid, unused name, and a CSS value (or valid fluid settings).
		var seen = {};
		draft.colors.forEach( function ( c ) {
			seen[ c.slug ] = true;
		} );
		draft.variables.forEach( function ( v ) {
			if ( ! VAR_NAME_RE.test( v.name ) || seen[ v.name ] ) {
				add( 'variables', '--' + v.name + ': ' + ( seen[ v.name ] ? t.varNameTaken : t.varNameError ) );
			}
			seen[ v.name ] = true;
			if ( v.fluid ? ! fluidValid( v.fluid ) : ! cssValueOk( v.value ) ) {
				add( 'variables', '--' + v.name + ': ' + ( v.fluid ? t.fluidError : t.varValueError ) );
			}
		} );
		return errors;
	}

	/** Marks a field red with the reason as its title, or takes the mark away. */
	function markInvalid( input, why ) {
		input.classList.toggle( 'is-invalid', !! why );
		if ( why ) {
			input.setAttribute( 'aria-invalid', 'true' );
			input.title = why;
		} else {
			input.removeAttribute( 'aria-invalid' );
			input.removeAttribute( 'title' );
		}
	}

	/**
	 * Before Done, Save and every other way of closing that keeps the edits: false when a value is wrong. The window then
	 * stays open on the tab of the first one, with the field focused and the reason in the footer.
	 */
	function checkDraft() {
		var errors = validate( state.draft );
		// A colour code that is not one never reaches the draft (the last good colour stays), so it is read from its field.
		var hex = overlay.querySelector( '.snn-gs-hex.is-invalid' );
		if ( hex ) {
			errors.unshift( { tab: state.tab, text: t.hexError } );
		}
		if ( ! errors.length ) {
			return true;
		}
		var set = STYLE_TABS.indexOf( errors[ 0 ].tab ) !== -1 ? errors[ 0 ].set || '' : state.set;
		if ( errors[ 0 ].tab !== state.tab || set !== state.set ) {
			chooseSet( set );
			showTab( errors[ 0 ].tab );
		}
		setStatus( errors[ 0 ].text + ( errors.length > 1 ? ' (+' + ( errors.length - 1 ) + ')' : '' ), 'error' );
		state.errorShown = true;
		var field = overlay.querySelector( '.snn-gs-body input.is-invalid, .snn-gs-body .is-invalid input' );
		if ( field ) {
			field.focus();
		}
		return false;
	}

	/* ------------------------------------------------------------------
	 * Form fields
	 * ---------------------------------------------------------------- */

	/* ------------------------------------------------------------------
	 * Sizes: a length, or a fluid clamp between two viewport widths
	 * ---------------------------------------------------------------- */

	/** A draft from the server's values. PHP sends an empty array for an empty fluid map; it must be an object. */
	function prepare( values ) {
		var v = clone( values );
		if ( ! v.fluid || Array.isArray( v.fluid ) ) {
			v.fluid = {};
		}
		v.variables = Array.isArray( v.variables ) ? v.variables : [];
		v.categories = Array.isArray( v.categories ) ? v.categories : [];
		v.dark_mode = v.dark_mode || 'off';
		v.breakpoints = v.breakpoints || { tablet: 991, mobile: 478 };
		// The conditional styles: PHP's empty arrays are objects here too, so the two sides compare as equal.
		v.sets = ( Array.isArray( v.sets ) ? v.sets : [] ).map( function ( set ) {
			[ 'blocks', 'fluid', 'typography' ].forEach( function ( key ) {
				if ( ! set[ key ] || Array.isArray( set[ key ] ) ) {
					set[ key ] = {};
				}
			} );
			if ( ! set.typography.headings || Array.isArray( set.typography.headings ) ) {
				set.typography.headings = {};
			}
			return set;
		} );
		return v;
	}

	function round2( x ) {
		return Math.round( x * 100 ) / 100;
	}

	/** The CSS of a fluid size. Mirrors SNN_Global_Styles::fluid_css(); the server writes the final value. */
	function fluidCss( f ) {
		var lo = Math.min( f.min, f.max );
		var hi = Math.max( f.min, f.max );
		if ( f.maxVp === f.minVp ) {
			return round2( f.min ) + 'px';
		}
		var slope = ( f.max - f.min ) / ( f.maxVp - f.minVp );
		var intercept = f.min - slope * f.minVp;
		var vw = slope * 100;
		return 'clamp(' + round2( lo ) + 'px, calc(' + round2( intercept ) + 'px' + ( vw < 0 ? ' - ' : ' + ' ) + round2( Math.abs( vw ) ) + 'vw), ' + round2( hi ) + 'px)';
	}

	/** The four settings are in range and the two viewport widths differ. */
	function fluidValid( f ) {
		var nums = [ f.min, f.max, f.minVp, f.maxVp ];
		return nums.every( function ( n ) {
			return typeof n === 'number' && isFinite( n );
		} ) && f.min >= 0 && f.min <= 1000 && f.max >= 0 && f.max <= 1000 &&
			f.minVp >= 1 && f.minVp <= 4000 && f.maxVp >= 1 && f.maxVp <= 4000 && f.minVp !== f.maxVp;
	}

	function toNumber( value ) {
		var n = parseFloat( String( value ).replace( ',', '.' ) );
		return isNaN( n ) ? NaN : n;
	}

	/** The four fields of a fluid size. Each valid change rewrites the value (the clamp). */
	function fluidFields( key, f ) {
		var preview = el( 'code', { class: 'snn-gs-slug snn-gs-clamp', text: fluidCss( f ) } );
		var fields = [
			[ 'min', t.minSize ],
			[ 'max', t.maxSize ],
			[ 'minVp', t.minViewport ],
			[ 'maxVp', t.maxViewport ],
		];
		return el( 'div', { class: 'snn-gs-field snn-gs-fluid' }, [
			el( 'div', { class: 'snn-gs-fluid-grid' }, fields.map( function ( pair ) {
				return el( 'label', { class: 'snn-gs-fluid-field' }, [
					el( 'span', { text: pair[ 1 ] } ),
					el( 'input', {
						type: 'text',
						inputmode: 'decimal',
						value: String( f[ pair[ 0 ] ] ),
						on: { input: function ( event ) {
							f[ pair[ 0 ] ] = toNumber( event.target.value );
							if ( fluidValid( f ) ) {
								var css = fluidCss( f );
								setPath( state.draft, key, css );
								preview.textContent = css;
							}
						} },
					} ),
				] );
			} ) ),
			el( 'p', { class: 'snn-gs-hint' }, [ preview ] ),
		] );
	}

	/**
	 * The controls of one size: its value, and the Fluid switch. Fluid, the value is the clamp and the
	 * four fields below set it. Returns the parts, so a row can place them.
	 */
	function sizeControls( key, idBase ) {
		var fluid = state.draft.fluid[ key ] || null;
		var id = idBase + '-' + key.replace( /[^A-Za-z0-9_-]+/g, '-' );
		var value = getPath( state.draft, key );
		var input = el( 'input', {
			id: id,
			type: 'text',
			value: value === null || value === undefined ? '' : String( value ),
			spellcheck: 'false',
			disabled: fluid ? true : null,
			on: { input: function ( event ) {
				setPath( state.draft, key, event.target.value );
				markInvalid( input, LENGTH_RE.test( event.target.value.trim().toLowerCase() ) ? '' : t.lengthError );
			} },
		} );
		var toggle = el( 'input', {
			type: 'checkbox',
			checked: fluid ? true : null,
			on: { change: function ( event ) {
				var f = state.draft.fluid[ key ];
				if ( event.target.checked ) {
					state.draft.fluid[ key ] = clone( FLUID_DEFAULT );
					setPath( state.draft, key, fluidCss( FLUID_DEFAULT ) );
				} else if ( f ) {
					// Off again: the size is the minimum, as a plain length the user can change.
					delete state.draft.fluid[ key ];
					setPath( state.draft, key, round2( f.min ) + 'px' );
				}
				showTab( state.tab );
			} },
		} );
		return {
			id: id,
			input: input,
			toggle: toggle,
			fluid: fluid ? fluidFields( key, fluid ) : null,
		};
	}

	/** A size in a form: its label, the Fluid switch, the value and (when fluid) the four fields. */
	function sizeField( field ) {
		var c = sizeControls( field.path, 'snn-gs' );
		return el( 'div', { class: 'snn-gs-field snn-gs-size' }, [
			el( 'div', { class: 'snn-gs-size-head' }, [
				el( 'label', { for: c.id, text: field.label } ),
				el( 'label', { class: 'snn-gs-fluid-switch' }, [ c.toggle, el( 'span', { text: t.fluid } ) ] ),
			] ),
			c.input,
			c.fluid,
		] );
	}

	/* ------------------------------------------------------------------
	 * Variables: any name, any CSS value, in categories. A fluid variable is a clamp.
	 * ---------------------------------------------------------------- */

	/** A valid variable name, without the leading --. No prefix or suffix is ever added. */
	var VAR_NAME_RE = /^[A-Za-z0-9_][A-Za-z0-9_-]{0,79}$/;

	function cleanVarName( raw ) {
		return String( raw || '' ).trim().replace( /^--/, '' );
	}

	/** A name is free when no colour and no other variable has it. */
	function nameTaken( name, except ) {
		return state.draft.colors.some( function ( c ) {
			return c.slug === name;
		} ) || state.draft.variables.some( function ( v ) {
			return v !== except && v.name === name;
		} );
	}

	/** A CSS value the server accepts (see SNN_Global_Styles::css_value()). */
	function cssValueOk( value ) {
		value = String( value || '' ).trim();
		return value !== '' && value.length <= 400 && ! /[;{}<>\\]|\/\*|\*\//.test( value ) &&
			( value.match( /\(/g ) || [] ).length === ( value.match( /\)/g ) || [] ).length;
	}

	/** The size of a fluid variable at one viewport width, in px (for the preview). */
	function fluidAt( f, vp ) {
		if ( f.maxVp === f.minVp ) {
			return f.min;
		}
		var slope = ( f.max - f.min ) / ( f.maxVp - f.minVp );
		var size = f.min + slope * ( vp - f.minVp );
		return round2( Math.min( Math.max( size, Math.min( f.min, f.max ) ), Math.max( f.min, f.max ) ) );
	}

	/** The filter state of the Variables page (kept while the modal is open). */
	function varView() {
		if ( ! state.vars ) {
			state.vars = { category: '*', include: '', exclude: '' };
		}
		return state.vars;
	}

	function categoryCount( category ) {
		if ( category === '#colors' ) {
			return state.draft.colors.length;
		}
		return ( category === '*' ? state.draft.colors.length : 0 ) + state.draft.variables.filter( function ( v ) {
			return category === '*' || ( v.category || '' ) === category;
		} ).length;
	}

	/** The variables that the category and the two searches let through. */
	function visibleVariables() {
		var view = varView();
		var inc = view.include.trim().toLowerCase();
		var exc = view.exclude.trim().toLowerCase();
		function match( name ) {
			name = name.toLowerCase();
			return ( ! inc || name.indexOf( inc ) !== -1 ) && ( ! exc || name.indexOf( exc ) === -1 );
		}
		var colours = view.category === '*' || view.category === '#colors' ? state.draft.colors.filter( function ( c ) {
			return match( c.slug );
		} ).map( function ( c ) {
			return { colour: c };
		} ) : [];
		return colours.concat( view.category === '#colors' ? [] : state.draft.variables.filter( function ( v ) {
			return ( view.category === '*' || ( v.category || '' ) === view.category ) && match( v.name );
		} ).map( function ( v ) {
			return { variable: v };
		} ) );
	}

	/** A small input of the one-line row. */
	function cellInput( attrs, onInput ) {
		return el( 'input', Object.assign( { type: 'text', spellcheck: 'false', on: { input: onInput } }, attrs ) );
	}

	/** Rename a variable or a colour in place. Returns false (and says why) when the name cannot be used. */
	function tryRename( current, raw, except, apply ) {
		var next = cleanVarName( raw );
		if ( next === current ) {
			return true;
		}
		if ( ! VAR_NAME_RE.test( next ) || nameTaken( next, except ) ) {
			setStatus( VAR_NAME_RE.test( next ) ? t.varNameTaken : t.varNameError, 'error' );
			return false;
		}
		apply( next );
		setStatus( '', '' );
		return true;
	}

	/**
	 * The fluid value on the same line: min and max size, min and max viewport (px). The clamp is the
	 * value; hover shows it and the size at 390, 768 and 1440 px.
	 */
	function fluidCells( v ) {
		var f = v.fluid;
		var wrap = el( 'div', { class: 'snn-gs-fluid-cells' } );
		function tip() {
			if ( fluidValid( f ) ) {
				v.value = fluidCss( f );
				wrap.title = v.value + '\n' + [ 390, 768, 1440 ].map( function ( w ) {
					return w + 'px → ' + fluidAt( f, w ) + 'px';
				} ).join( '   ' );
				wrap.classList.remove( 'is-invalid' );
			} else {
				wrap.title = t.fluidError;
				wrap.classList.add( 'is-invalid' );
			}
		}
		[ [ 'min', t.fluidMobileTip ], [ 'max', t.fluidDesktopTip ], [ 'minVp', t.fluidFromTip ], [ 'maxVp', t.fluidToTip ] ].forEach( function ( pair, i ) {
			if ( i === 2 ) {
				wrap.appendChild( el( 'span', { class: 'snn-gs-at', text: '@' } ) );
			}
			wrap.appendChild( cellInput( {
				class: 'snn-gs-num',
				inputmode: 'decimal',
				value: String( f[ pair[ 0 ] ] ),
				placeholder: pair[ 1 ],
				'aria-label': pair[ 1 ],
				title: pair[ 1 ],
			}, function ( event ) {
				f[ pair[ 0 ] ] = toNumber( event.target.value );
				tip();
			} ) );
		} );
		tip();
		return wrap;
	}

	/** The head over the fluid numbers: which is which (they are four bare numbers in a row). */
	function fluidHead() {
		return el( 'div', { class: 'snn-gs-fluid-cells snn-gs-fluid-head' }, [
			el( 'span', { text: t.fluidMobile, title: t.fluidMobileTip } ),
			el( 'span', { text: t.fluidDesktop, title: t.fluidDesktopTip } ),
			el( 'span' ),
			el( 'span', { text: t.fluidFrom, title: t.fluidFromTip } ),
			el( 'span', { text: t.fluidTo, title: t.fluidToTip } ),
		] );
	}

	/** One variable on one line: -- name | value (or the four fluid numbers) | fluid | category | remove. */
	function variableRow( v, redraw ) {
		var name = cellInput( { class: 'snn-gs-var-name', value: v.name, maxlength: 80, placeholder: t.varNamePlaceholder, 'aria-label': t.varName } );
		name.addEventListener( 'change', function ( event ) {
			if ( ! tryRename( v.name, event.target.value, v, function ( next ) {
				retarget( 'sizes', v.name, next );
				v.name = next;
			} ) ) {
				event.target.value = v.name;
			}
		} );
		var value = v.fluid ? fluidCells( v ) : cellInput( {
			class: 'snn-gs-var-value',
			value: v.value,
			placeholder: t.varValuePlaceholder,
			'aria-label': t.varValue,
		}, function ( event ) {
			v.value = event.target.value;
			event.target.classList.toggle( 'is-invalid', ! cssValueOk( v.value ) );
		} );
		var fluid = el( 'button', {
			type: 'button',
			class: 'snn-gs-fluid-btn' + ( v.fluid ? ' is-on' : '' ),
			text: '⤢',
			title: t.fluidTitle,
			'aria-label': t.fluid,
			'aria-pressed': v.fluid ? 'true' : 'false',
			on: { click: function () {
				if ( ! v.fluid ) {
					v.fluid = clone( FLUID_DEFAULT );
					var px = /^(\d+(?:\.\d+)?)px$/.exec( String( v.value ).trim() );
					if ( px && parseFloat( px[ 1 ] ) > 0 ) {
						v.fluid.max = round2( parseFloat( px[ 1 ] ) );
						v.fluid.min = round2( v.fluid.max * 2 / 3 );
					}
					v.value = fluidCss( v.fluid );
				} else {
					v.value = round2( v.fluid.max ) + 'px';
					delete v.fluid;
				}
				redraw();
			} },
		} );
		var category = el( 'select', {
			class: 'snn-gs-var-cat',
			'aria-label': t.varCategory,
			on: { change: function ( event ) {
				v.category = event.target.value;
				redraw( true );
			} },
		}, [ el( 'option', { value: '', text: '—' } ) ].concat( state.draft.categories.map( function ( c ) {
			return el( 'option', { value: c, text: c, selected: ( v.category || '' ) === c ? true : null } );
		} ) ) );
		return el( 'div', { class: 'snn-gs-var' + ( v.fluid ? ' is-fluid' : '' ) }, [
			el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
			name,
			value,
			fluid,
			category,
			removeButton( v.name, function () {
				state.draft.variables.splice( state.draft.variables.indexOf( v ), 1 );
				redraw( true );
			} ),
		] );
	}

	function removeButton( label, onClick ) {
		return el( 'button', { type: 'button', class: 'snn-gs-icon-button', text: '×', title: t.remove, 'aria-label': t.remove + ' --' + label, on: { click: onClick } } );
	}

	/** The shades of a palette colour: step => hex, or none (SNN_Global_Styles::shades()). */
	function shadesOf( c, dark ) {
		var out = {};
		var from = dark ? c.dark : c.color;
		if ( ! c.shades || ! from ) {
			return out;
		}
		var hex = from.slice( 1 );
		hex = hex.length === 3 ? hex.replace( /./g, '$&$&' ) : hex;
		var rgb = [ 0, 2, 4 ].map( function ( i ) {
			return parseInt( hex.substr( i, 2 ), 16 );
		} );
		Object.keys( cfg.shades || {} ).forEach( function ( step ) {
			var to = ( Number( step ) < 500 ) !== !! dark ? 255 : 0;
			out[ step ] = '#' + rgb.map( function ( x ) {
				return Math.round( x + ( to - x ) * Number( cfg.shades[ step ] ) ).toString( 16 ).padStart( 2, '0' );
			} ).join( '' );
		} );
		return out;
	}

	/** The shades drawn under a colour's line: the light row, and the dark one when the colour has a dark value. */
	function shadeStrip( c ) {
		var strip = el( 'div', { class: 'snn-gs-shades' } );
		strip.draw = function () {
			strip.textContent = '';
			[ false, true ].forEach( function ( dark ) {
				var all = shadesOf( c, dark );
				if ( Object.keys( all ).length ) {
					strip.appendChild( el( 'div', { class: 'snn-gs-shade-row' }, Object.keys( all ).map( function ( step ) {
						var chip = el( 'span', { title: '--' + c.slug + '-' + step + ': ' + all[ step ] } );
						chip.style.background = all[ step ];
						return chip;
					} ) ) );
				}
			} );
			strip.hidden = ! strip.children.length;
		};
		strip.draw();
		return strip;
	}

	/** A colour on one line: -- name | light | dark | shades | remove, and its shades under it. */
	/**
	 * A swatch that opens the theme's one color popover (controls/color-picker.js), in place of the browser's color input.
	 * It behaves like that input for the code around it: .value reads and sets the #rrggbb, and onInput gets { target }.
	 */
	function swatchInput( value, label, onInput ) {
		var b = el( 'button', { type: 'button', class: 'snn-gs-swatch-in snn-cp-trigger', title: label, 'aria-label': label, 'aria-haspopup': 'dialog' } );
		var v = value;
		Object.defineProperty( b, 'value', { get: function () {
			return v;
		}, set: function ( next ) {
			v = next;
			b.style.background = next;
		} } );
		b.value = value;
		b.addEventListener( 'click', function () {
			var cp = window.snn && window.snn.colorPicker;
			if ( ! cp ) {
				return;
			}
			if ( cp.isOpenFor( b ) ) {
				cp.close();
				return;
			}
			var tell = function ( next ) {
				var c = cp.parse( next );
				if ( c ) {
					b.value = cp.format( c, 'hex' );
					onInput( { target: b } );
				}
			};
			cp.open( { anchor: b, value: v, alpha: false, free: false, formats: [ 'hex', 'rgb', 'hsl', 'hwb', 'lab', 'lch', 'oklab', 'oklch' ], tab: 'custom', label: label, onInput: tell, onChange: tell } );
		} );
		return b;
	}

	function colourRow( c, redraw ) {
		var name = cellInput( { class: 'snn-gs-var-name', value: c.slug, maxlength: 80, 'aria-label': t.varName } );
		name.addEventListener( 'change', function ( event ) {
			if ( ! tryRename( c.slug, event.target.value, c, function ( next ) {
				retarget( 'palette', c.slug, next );
				Object.keys( cfg.shades || {} ).forEach( function ( step ) {
					retarget( 'palette', c.slug + '-' + step, next + '-' + step );
				} );
				c.slug = next;
			} ) ) {
				event.target.value = c.slug;
			}
		} );
		var hex = cellInput( { class: 'snn-gs-var-value snn-gs-hex', value: c.color, maxlength: 7, 'aria-label': t.colourValue }, function ( event ) {
			if ( /^#[0-9a-fA-F]{6}$/.test( event.target.value ) ) {
				c.color = event.target.value.toLowerCase();
				picker.value = c.color;
				markInvalid( hex, '' );
				strip.draw();
			} else {
				markInvalid( hex, t.hexError );
			}
		} );
		var picker = swatchInput( c.color, t.colourValue, function ( event ) {
			c.color = event.target.value;
			hex.value = c.color;
			markInvalid( hex, '' );
			strip.draw();
		} );
		var strip = shadeStrip( c );
		var darkPicker = swatchInput( c.dark || c.color, t.darkValue + ' --' + c.slug, function ( event ) {
			c.dark = event.target.value;
			darkText.textContent = c.dark;
			clear.hidden = false;
			strip.draw();
		} );
		var darkText = el( 'span', { class: 'snn-gs-dark-text', text: c.dark || t.darkValue } );
		var clear = el( 'button', { type: 'button', class: 'snn-gs-icon-button', text: '×', title: t.darkClear, 'aria-label': t.darkClear + ': --' + c.slug, hidden: c.dark ? null : true, on: { click: function () {
			delete c.dark;
			redraw( true );
		} } } );
		var shades = el( 'label', { class: 'snn-gs-shade-switch', title: String( t.shadesTip ).replace( /%1\$s/g, c.slug ) }, [
			el( 'input', { type: 'checkbox', checked: c.shades ? true : null, 'aria-label': t.shades + ' --' + c.slug, on: { change: function ( event ) {
				if ( event.target.checked ) {
					c.shades = true;
				} else {
					delete c.shades;
				}
				strip.draw();
			} } } ),
			el( 'span', { text: t.shades } ),
		] );
		return el( 'div', { class: 'snn-gs-colour' }, [
			el( 'div', { class: 'snn-gs-var is-color' }, [
				el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
				name,
				el( 'div', { class: 'snn-gs-colour-cell' }, [ picker, hex ] ),
				el( 'div', { class: 'snn-gs-dark-cell' }, [ darkPicker, darkText, clear ] ),
				shades,
				state.draft.colors.length > 1 ? removeButton( c.slug, function () {
					state.draft.colors.splice( state.draft.colors.indexOf( c ), 1 );
					retarget( 'palette', c.slug, '' ); // the fields that used it are cleared, as the save does (PHP drop_colours())
					redraw( true );
				} ) : el( 'span' ),
			] ),
			strip,
		] );
	}

	/** A new breakpoint's id: it stays when the name or the width changes, so the values set on it stay too. */
	function newViewId( taken ) {
		var id;
		do {
			id = 'bp-' + Math.random().toString( 36 ).slice( 2, 8 ).padEnd( 6, '0' );
		} while ( taken.indexOf( id ) !== -1 );
		return id;
	}

	/** The site's own breakpoints, under Tablet and Mobile: a name, a width and remove. */
	function viewsEditor() {
		var bp = state.draft.breakpoints;
		var list = bp.extra || [];
		var keep = function ( next ) {
			if ( next.length ) {
				bp.extra = next;
			} else {
				delete bp.extra;
			}
			redrawTab();
		};
		return el( 'div', { class: 'snn-gs-views' }, [
			el( 'h4', { class: 'snn-gs-views-title', text: t.viewsTitle } ),
			el( 'p', { class: 'snn-gs-hint', text: t.viewsHint } ),
			el( 'div', { class: 'snn-gs-views-list' }, list.map( function ( view, i ) {
				var width = el( 'input', { type: 'text', inputmode: 'numeric', value: String( view.width ), 'aria-label': t.viewWidth + ': ' + view.name, on: { input: function ( event ) {
					view.width = /^\d+$/.test( event.target.value.trim() ) ? Number( event.target.value ) : event.target.value;
					markInvalid( width, viewError( view ) );
				} } } );
				markInvalid( width, viewError( view ) );
				return el( 'div', { class: 'snn-gs-view' }, [
					el( 'input', { type: 'text', value: view.name, maxlength: 40, 'aria-label': t.viewName, on: { input: function ( event ) {
						view.name = event.target.value;
					} } } ),
					width,
					el( 'span', { class: 'snn-gs-view-unit', text: 'px' } ),
					el( 'button', { type: 'button', class: 'snn-gs-icon-button', text: '×', title: t.remove, 'aria-label': t.remove + ': ' + view.name, on: { click: function () {
						if ( window.confirm( String( t.viewRemoveAsk ).replace( '%s', view.name ) ) ) {
							keep( list.filter( function ( x, j ) {
								return j !== i;
							} ) );
						}
					} } } ),
				] );
			} ) ),
			el( 'button', { type: 'button', class: 'snn-gs-button', text: '+ ' + t.viewAdd, disabled: list.length >= ( cfg.maxViews || 6 ) ? true : null, on: { click: function () {
				var used = [ Number( bp.tablet ), Number( bp.mobile ) ].concat( list.map( function ( v ) {
					return Number( v.width );
				} ) );
				var start = ( t.viewDefaults || [] ).filter( function ( d ) {
					return used.indexOf( Number( d[ 1 ] ) ) === -1;
				} )[ 0 ] || [ t.viewsTitle, 1100 ];
				while ( used.indexOf( Number( start[ 1 ] ) ) !== -1 ) {
					start = [ start[ 0 ], Number( start[ 1 ] ) - 50 ];
				}
				keep( list.concat( [ { id: newViewId( list.map( function ( v ) {
					return v.id;
				} ) ), name: start[ 0 ], width: Number( start[ 1 ] ) } ] ) );
			} } } ),
		] );
	}

	/** Why a breakpoint's width cannot be used, or ''. */
	function viewError( view ) {
		var bp = state.draft.breakpoints;
		var w = view.width;
		var same = [ { width: Number( bp.tablet ) }, { width: Number( bp.mobile ) } ].concat( bp.extra || [] ).filter( function ( v ) {
			return v !== view && v.width === w;
		} );
		return typeof w === 'number' && w >= 200 && w <= 2560 && ! same.length ? '' : t.viewError;
	}

	/** Dark mode: shown on the canvas while its box is ticked (the Colours page). */
	var darkCanvas = false;
	function paintTheme() {
		var frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		try {
			var root = frame && frame.contentDocument && frame.contentDocument.documentElement;
			var want = darkCanvas ? 'dark' : 'light';
			if ( root && root.dataset.snnTheme !== want ) {
				root.dataset.snnTheme = want;
			}
		} catch ( error ) {
			// The canvas is not reachable yet.
		}
	}
	function darkTools() {
		return el( 'div', { class: 'snn-gs-dark-tools' }, [
			el( 'p', { class: 'snn-gs-hint', text: t.darkHint } ),
			inEditor() ? el( 'label', { class: 'snn-gs-switch' }, [ el( 'input', { type: 'checkbox', checked: darkCanvas ? true : null, on: { change: function ( event ) {
				darkCanvas = event.target.checked;
				paintTheme();
			} } } ), el( 'span', { text: t.darkPreview } ) ] ) : null,
		] );
	}

	/** Musical type-scale ratios, as offered by most scale tools. */
	var RATIOS = [
		[ '1.067', 'Minor second' ], [ '1.125', 'Major second' ], [ '1.2', 'Minor third' ], [ '1.25', 'Major third' ],
		[ '1.333', 'Perfect fourth' ], [ '1.414', 'Augmented fourth' ], [ '1.5', 'Perfect fifth' ], [ '1.618', 'Golden ratio' ],
	];

	/** The generator's settings, kept while the modal is open. Names are prefix + number; the prefix is free. */
	function scaleSettings() {
		if ( ! state.scale ) {
			// Linear by default (snn-brx style): step n is n × the px per step, whole numbers, desktop never below mobile.
			state.scale = { mode: 'linear', prefix: 'size-', from: 1, steps: 10, base: 4, minStep: 4, maxStep: 8, minBase: 16, minRatio: 1.2, maxBase: 20, maxRatio: 1.333, minVp: 380, maxVp: 1400, category: 'Spacing', open: false, one: { name: '', min: 16, max: 24 } };
		}
		return state.scale;
	}

	/**
	 * The steps of a scale: name, min px and max px, whole pixels. Null when a setting is out of range.
	 * Linear: step n is n × minStep on mobile and n × maxStep on desktop (1 → 4/8, 10 → 40/80). Ratio: the musical scale
	 * around the base step, rounded; the desktop value is never smaller than the mobile one (below the base step a larger
	 * desktop ratio used to shrink faster, giving 9.26 → 8.44 px).
	 */
	function scaleSteps( c ) {
		var nums = [ c.from, c.steps, c.minVp, c.maxVp ].concat( c.mode === 'ratio' ? [ c.base, c.minBase, c.minRatio, c.maxBase, c.maxRatio ] : [ c.minStep, c.maxStep ] );
		if ( nums.some( function ( n ) {
			return typeof n !== 'number' || ! isFinite( n );
		} ) || c.steps < 1 || c.steps > 30 || c.minVp === c.maxVp || c.minVp < 1 || c.maxVp > 4000 ) {
			return null;
		}
		if ( c.mode === 'ratio' ? ( c.minBase <= 0 || c.maxBase <= 0 || c.minRatio < 1 || c.minRatio > 3 || c.maxRatio < 1 || c.maxRatio > 3 ) : ( c.minStep <= 0 || c.maxStep <= 0 || c.from < 0 ) ) {
			return null;
		}
		var out = [];
		for ( var i = 0; i < c.steps; i++ ) {
			var n = c.from + i;
			var min;
			var max;
			if ( c.mode === 'ratio' ) {
				min = Math.max( 1, Math.round( c.minBase * Math.pow( c.minRatio, n - c.base ) ) );
				max = Math.max( min, Math.round( c.maxBase * Math.pow( c.maxRatio, n - c.base ) ) );
			} else {
				min = round2( n * c.minStep );
				max = Math.max( min, round2( n * c.maxStep ) );
			}
			out.push( { name: c.prefix + n, min: min, max: max } );
		}
		return out;
	}

	/** Write fluid variables into the draft (a variable with the same name is replaced). '' or the error text. */
	function putFluid( steps, c, category ) {
		var draft = state.draft;
		if ( steps.some( function ( x ) {
			return ! VAR_NAME_RE.test( cleanVarName( x.name ) );
		} ) ) {
			return t.varNameError;
		}
		if ( steps.some( function ( x ) {
			return draft.colors.some( function ( col ) {
				return col.slug === cleanVarName( x.name );
			} );
		} ) ) {
			return t.varNameTaken;
		}
		if ( category && draft.categories.indexOf( category ) === -1 ) {
			draft.categories.push( category );
		}
		steps.forEach( function ( x ) {
			var name = cleanVarName( x.name );
			var f = { min: x.min, max: x.max, minVp: c.minVp, maxVp: c.maxVp };
			var v = { name: name, value: fluidCss( f ), category: category, fluid: f };
			var at = -1;
			draft.variables.forEach( function ( old, i ) {
				if ( old.name === name ) {
					at = i;
				}
			} );
			if ( at === -1 ) {
				draft.variables.push( v );
			} else {
				draft.variables[ at ] = v;
			}
		} );
		return '';
	}

	/**
	 * The scale generator: a collapsed section above the list. Names, base step, mobile and desktop base
	 * size and ratio, viewports and category on two lines; a preview of every step; Generate writes fluid
	 * variables (a variable with the same name is replaced, so a scale can be generated again).
	 */
	function scaleGenerator( redraw ) {
		var c = scaleSettings();
		var preview = el( 'div', { class: 'snn-gs-scale-preview' } );
		var go = el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary snn-gs-small' } );

		function num( key, attrs ) {
			return cellInput( Object.assign( { class: 'snn-gs-num', inputmode: 'decimal', value: String( c[ key ] ) }, attrs || {} ), function ( event ) {
				c[ key ] = toNumber( event.target.value );
				refresh();
			} );
		}
		function ratio( key ) {
			var known = RATIOS.some( function ( r ) {
				return parseFloat( r[ 0 ] ) === c[ key ];
			} );
			return el( 'select', { class: 'snn-gs-ratio', on: { change: function ( event ) {
				c[ key ] = parseFloat( event.target.value );
				refresh();
			} } }, RATIOS.map( function ( r ) {
				return el( 'option', { value: r[ 0 ], text: r[ 0 ] + ' ' + r[ 1 ], selected: parseFloat( r[ 0 ] ) === c[ key ] ? true : null } );
			} ).concat( known ? [] : [ el( 'option', { value: String( c[ key ] ), text: String( c[ key ] ), selected: true } ) ] ) );
		}
		function label( text ) {
			return el( 'span', { class: 'snn-gs-scale-label', text: text } );
		}

		function refresh() {
			var steps = scaleSteps( c );
			preview.innerHTML = '';
			if ( ! steps ) {
				preview.appendChild( el( 'p', { class: 'snn-gs-hint', text: t.scaleError } ) );
				go.disabled = true;
				go.textContent = t.scaleGenerate.replace( '%d', '0' );
				return;
			}
			var top = Math.max.apply( null, steps.map( function ( x ) {
				return Math.max( x.min, x.max );
			} ) );
			steps.forEach( function ( x ) {
				preview.appendChild( el( 'div', { class: 'snn-gs-scale-row' }, [
					el( 'code', { text: '--' + x.name } ),
					el( 'span', { class: 'snn-gs-row-meta', text: x.min + ' → ' + x.max + ' px' } ),
					el( 'span', { class: 'snn-gs-scale-bars' }, [
						el( 'span', { class: 'snn-gs-bar is-min', style: 'width:' + ( 100 * x.min / top ) + '%' } ),
						el( 'span', { class: 'snn-gs-bar is-max', style: 'width:' + ( 100 * x.max / top ) + '%' } ),
					] ),
				] ) );
			} );
			go.disabled = false;
			go.textContent = t.scaleGenerate.replace( '%d', String( steps.length ) );
		}

		go.addEventListener( 'click', function () {
			var steps = scaleSteps( c );
			var category = String( c.category || '' ).trim().slice( 0, 40 );
			var why = steps ? putFluid( steps, c, category ) : t.scaleError;
			if ( why ) {
				setStatus( why, 'error' );
				return;
			}
			varView().category = category || '';
			setStatus( t.scaleDone.replace( '%d', String( steps.length ) ), 'ok' );
			redraw( true );
		} );

		var prefix = cellInput( { class: 'snn-gs-var-name snn-gs-scale-prefix', value: c.prefix, placeholder: 'size-', 'aria-label': t.scaleNames }, function ( event ) {
			c.prefix = event.target.value.trim().replace( /^--/, '' );
			refresh();
		} );
		var category = el( 'input', { type: 'text', class: 'snn-gs-scale-cat', value: c.category, list: 'snn-gs-cat-list', placeholder: t.scaleCategory, 'aria-label': t.scaleCategory, on: { input: function ( event ) {
			c.category = event.target.value;
		} } } );
		var catList = el( 'datalist', { id: 'snn-gs-cat-list' }, state.draft.categories.map( function ( name ) {
			return el( 'option', { value: name } );
		} ) );

		// Linear (whole numbers) or the musical ratio scale.
		var mode = el( 'select', { class: 'snn-gs-ratio', 'aria-label': t.scaleMode || 'Scale', on: { change: function ( event ) {
			c.mode = event.target.value;
			details.replaceWith( scaleGenerator( redraw ) ); // The size line differs per mode.
		} } }, [
			el( 'option', { value: 'linear', text: t.scaleLinear || 'Linear: n × px', selected: c.mode !== 'ratio' ? true : null } ),
			el( 'option', { value: 'ratio', text: t.scaleRatio || 'Ratio (type scale)', selected: c.mode === 'ratio' ? true : null } ),
		] );
		var sizeLine = c.mode === 'ratio' ? [
			label( t.scaleBase ), num( 'base', { 'aria-label': t.scaleBase, title: t.scaleBase } ),
			label( t.scaleMobile ), num( 'minBase', { 'aria-label': t.scaleMobile + ' px' } ), label( 'px' ), ratio( 'minRatio' ),
			label( t.scaleDesktop ), num( 'maxBase', { 'aria-label': t.scaleDesktop + ' px' } ), label( 'px' ), ratio( 'maxRatio' ),
		] : [
			label( t.scaleMobile ), num( 'minStep', { 'aria-label': t.scaleMobile + ' px', title: t.scalePerStep || 'px per step' } ), label( t.scalePerStepShort || 'px × n' ),
			label( t.scaleDesktop ), num( 'maxStep', { 'aria-label': t.scaleDesktop + ' px', title: t.scalePerStep || 'px per step' } ), label( t.scalePerStepShort || 'px × n' ),
		];

		// One fluid variable: a name, mobile and desktop px (the snn-brx clamp tool), using the viewports above.
		var oneMsg = el( 'span', { class: 'snn-gs-row-meta' } );
		function oneInput( key, attrs ) {
			return cellInput( Object.assign( { class: key === 'name' ? 'snn-gs-var-name snn-gs-scale-prefix' : 'snn-gs-num', value: String( c.one[ key ] ) }, attrs ), function ( event ) {
				c.one[ key ] = key === 'name' ? event.target.value.trim().replace( /^--/, '' ) : toNumber( event.target.value );
				oneMsg.textContent = '';
			} );
		}
		var oneLine = el( 'div', { class: 'snn-gs-scale-line snn-gs-scale-one' }, [
			label( t.scaleOne || 'Single variable' ), el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
			oneInput( 'name', { placeholder: 'size-99', 'aria-label': t.scaleOne || 'Single variable' } ),
			label( t.scaleMobile ), oneInput( 'min', { inputmode: 'decimal', 'aria-label': t.scaleMobile + ' px' } ), label( 'px' ),
			label( t.scaleDesktop ), oneInput( 'max', { inputmode: 'decimal', 'aria-label': t.scaleDesktop + ' px' } ), label( 'px' ),
			el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-small', text: t.add, on: { click: function () {
				var o = c.one;
				if ( ! o.name || ! ( o.min > 0 ) || ! ( o.max > 0 ) || c.minVp === c.maxVp ) {
					setStatus( t.scaleError, 'error' );
					return;
				}
				var category = String( c.category || '' ).trim().slice( 0, 40 );
				var why = putFluid( [ { name: o.name, min: round2( o.min ), max: round2( o.max ) } ], c, category );
				if ( why ) {
					setStatus( why, 'error' );
					return;
				}
				varView().category = category || '';
				setStatus( ( t.scaleOneDone || 'Added --%s' ).replace( '%s', cleanVarName( o.name ) ), 'ok' );
				o.name = '';
				redraw( true );
			} } } ),
			oneMsg,
		] );

		refresh();
		var details = el( 'details', { class: 'snn-gs-scale', open: c.open ? true : null, on: { toggle: function () {
			c.open = details.open;
		} } }, [
			el( 'summary', { text: t.scaleTitle } ),
			el( 'div', { class: 'snn-gs-scale-form' }, [
				el( 'div', { class: 'snn-gs-scale-line' }, [
					label( t.scaleNames ), el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ), prefix,
					label( t.scaleFrom ), num( 'from', { 'aria-label': t.scaleFrom } ),
					label( t.scaleSteps ), num( 'steps', { 'aria-label': t.scaleSteps } ),
					label( t.scaleCategory ), category, catList,
				] ),
				el( 'div', { class: 'snn-gs-scale-line' }, [ mode ].concat( sizeLine, [
					label( t.scaleViewports ), num( 'minVp', { 'aria-label': t.minVpShort } ), label( '→' ), num( 'maxVp', { 'aria-label': t.maxVpShort } ),
				] ) ),
				preview,
				el( 'div', { class: 'snn-gs-scale-actions' }, [ go ] ),
				oneLine,
			] ),
		] );
		return details;
	}

	/** The Variables page: categories on the left, the list on the right, search, and an add row. */
	/**
	 * The Variables tab: the scale generator (folded), then one list of every variable. Each category is a thin line
	 * with its count, a + that adds to it, and rename and delete for the categories the user made. No side column:
	 * the global search finds names, the "hide names with" box takes some out.
	 */
	function variablesEditor() {
		var view = varView();
		view.category = '*';
		var draft = state.draft;
		var list = el( 'div', { class: 'snn-gs-var-list' } );
		var title = el( 'h3', { class: 'snn-gs-vars-title' } );
		var addCat = { value: '' };

		function redraw() {
			drawList();
		}

		function groupLine( id, label, count, own ) {
			return el( 'div', { class: 'snn-gs-var-group' }, [
				el( 'span', { class: 'snn-gs-var-group-name', text: label } ),
				el( 'span', { class: 'snn-gs-count', text: String( count ) } ),
				el( 'span', { class: 'snn-gs-var-group-space' } ),
				own ? el( 'button', { type: 'button', class: 'snn-gs-link', text: t.rename, on: { click: function () {
					var next = window.prompt( t.renameCategory, id ); // eslint-disable-line no-alert
					next = next === null ? '' : next.trim().slice( 0, 40 );
					if ( ! next || next === id || draft.categories.indexOf( next ) !== -1 ) {
						return;
					}
					draft.categories[ draft.categories.indexOf( id ) ] = next;
					draft.variables.forEach( function ( v ) {
						if ( v.category === id ) {
							v.category = next;
						}
					} );
					redraw();
				} } } ) : null,
				own ? el( 'button', { type: 'button', class: 'snn-gs-link', text: t.deleteCategory, on: { click: function () {
					draft.categories.splice( draft.categories.indexOf( id ), 1 );
					draft.variables.forEach( function ( v ) {
						if ( v.category === id ) {
							v.category = '';
						}
					} );
					redraw();
				} } } ) : null,
				el( 'button', { type: 'button', class: 'snn-gs-icon-button snn-gs-var-group-add', text: '+', title: ( t.addTo || 'Add to %s' ).replace( '%s', label ), on: { click: function () {
					addCat.value = id;
					catSelect.value = id;
					newValue.placeholder = id === '#colors' ? '#7c5cff' : t.varValuePlaceholder;
					newName.focus();
					newName.scrollIntoView( { block: 'nearest' } );
				} } } ),
			] );
		}

		function drawList() {
			var shown = visibleVariables();
			title.textContent = t.variables + ' (' + shown.length + ')';
			list.innerHTML = '';
			if ( ! shown.length ) {
				list.appendChild( el( 'p', { class: 'snn-gs-hint snn-gs-empty', text: t.noVariables } ) );
				return;
			}
			list.appendChild( el( 'div', { class: 'snn-gs-var snn-gs-list-head' }, [ el( 'span' ), el( 'span', { text: t.varName } ), fluidHead(), el( 'span' ), el( 'span', { text: t.varCategory } ), el( 'span' ) ] ) );
			var groups = [ [ '#colors', t.colours, false ] ].concat( draft.categories.map( function ( c ) {
				return [ c, c, true ];
			} ) ).concat( [ [ '', t.uncategorised, false ] ] );
			groups.forEach( function ( g ) {
				var rows = shown.filter( function ( item ) {
					return g[ 0 ] === '#colors' ? !! item.colour : item.variable && ( item.variable.category || '' ) === g[ 0 ];
				} );
				if ( ! rows.length && ! g[ 2 ] ) {
					return;
				}
				list.appendChild( groupLine( g[ 0 ], g[ 1 ], rows.length, g[ 2 ] ) );
				rows.forEach( function ( item ) {
					list.appendChild( item.colour ? colourRow( item.colour, redraw ) : variableRow( item.variable, redraw ) );
				} );
			} );
		}

		var exclude = el( 'input', {
			type: 'search',
			class: 'snn-gs-var-search',
			placeholder: t.searchExcludeShort || 'Hide names with…',
			'aria-label': t.searchExclude,
			value: view.exclude,
			on: { input: function ( event ) {
				view.exclude = event.target.value;
				drawList();
			} },
		} );
		view.include = '';
		var newCat = el( 'input', {
			type: 'text',
			class: 'snn-gs-cat-new',
			placeholder: t.newCategory,
			maxlength: 40,
			on: { keydown: function ( event ) {
				if ( event.key !== 'Enter' ) {
					return;
				}
				event.preventDefault();
				var name = event.target.value.trim();
				if ( ! name || draft.categories.indexOf( name ) !== -1 ) {
					return;
				}
				draft.categories.push( name );
				event.target.value = '';
				drawCatSelect();
				redraw();
			} },
		} );

		// The add row: a name, a value, its category, Add.
		var newName = el( 'input', { type: 'text', class: 'snn-gs-var-name', placeholder: t.varNamePlaceholder, maxlength: 80, spellcheck: 'false', 'aria-label': t.varName } );
		var newValue = el( 'input', { type: 'text', class: 'snn-gs-var-value', placeholder: t.varValuePlaceholder, spellcheck: 'false', 'aria-label': t.varValue } );
		var catSelect = el( 'select', { class: 'snn-gs-var-cat', 'aria-label': t.varCategory, on: { change: function ( event ) {
			addCat.value = event.target.value;
			newValue.placeholder = addCat.value === '#colors' ? '#7c5cff' : t.varValuePlaceholder;
		} } } );
		function drawCatSelect() {
			catSelect.innerHTML = '';
			[ [ '', t.uncategorised ], [ '#colors', t.colours ] ].concat( draft.categories.map( function ( c ) {
				return [ c, c ];
			} ) ).forEach( function ( o ) {
				catSelect.appendChild( el( 'option', { value: o[ 0 ], text: o[ 1 ], selected: addCat.value === o[ 0 ] ? true : null } ) );
			} );
		}
		drawCatSelect();
		function add() {
			var name = cleanVarName( newName.value );
			var value = newValue.value.trim();
			if ( ! VAR_NAME_RE.test( name ) ) {
				setStatus( t.varNameError, 'error' );
				newName.focus();
				return;
			}
			if ( nameTaken( name, null ) ) {
				setStatus( t.varNameTaken, 'error' );
				newName.focus();
				return;
			}
			if ( addCat.value === '#colors' ) {
				if ( ! /^#[0-9a-fA-F]{6}$/.test( value ) ) {
					setStatus( t.hexError, 'error' );
					newValue.focus();
					return;
				}
				draft.colors.push( { slug: name, color: value.toLowerCase() } );
			} else {
				if ( ! cssValueOk( value ) ) {
					setStatus( t.varValueError, 'error' );
					newValue.focus();
					return;
				}
				if ( draft.variables.length >= maxVariables ) {
					setStatus( t.varLimit, 'error' );
					return;
				}
				draft.variables.push( { name: name, value: value, category: addCat.value } );
			}
			newName.value = '';
			newValue.value = '';
			setStatus( '', '' );
			redraw();
			newName.focus();
		}
		[ newName, newValue ].forEach( function ( input ) {
			input.addEventListener( 'keydown', function ( event ) {
				if ( event.key === 'Enter' ) {
					event.preventDefault();
					add();
				}
			} );
		} );

		drawList();

		return el( 'div', { class: 'snn-gs-vars' }, [
			scaleGenerator( redraw ),
			el( 'div', { class: 'snn-gs-vars-bar' }, [ title, el( 'span', { class: 'snn-gs-var-group-space' } ), exclude, newCat ] ),
			list,
			el( 'div', { class: 'snn-gs-var-add' }, [
				el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
				newName,
				newValue,
				catSelect,
				el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary', text: t.add, on: { click: add } } ),
			] ),
		] );
	}

	/** The choices of a select. Optional fields start with "Inherit" (the empty value). */
	function fieldOptions( field, inherited ) {
		var draft = state.draft;
		var under = inherited;
		if ( inherited && field.options_from === 'fonts' ) {
			under = ( ( draft.fonts || [] ).filter( function ( f ) {
				return f.slug === inherited;
			} )[ 0 ] || { name: t.system } ).name;
		}
		var list = field.optional ? [ { value: '', label: under ? t.inheritFrom.replace( '%s', under ) : t.inherit } ] : [];
		switch ( field.options_from ) {
			case 'palette':
				return list.concat( draft.colors.reduce( function ( all, c ) {
					return all.concat( [ c.slug ], Object.keys( shadesOf( c ) ).map( function ( step ) {
						return c.slug + '-' + step;
					} ) );
				}, [] ).map( function ( slug ) {
					return { value: slug, label: slug };
				} ) );
			case 'weights':
				// The weights of the font this entry uses (its own Font field, else the font it inherits); all when unknown.
				var fontSlug = String( getField( field.path.replace( /\.weight$/, '.font' ) ) || getPath( state.draft, 'blocks.site.font' ) || '' );
				var font = ( draft.fonts || [] ).filter( function ( f ) {
					return f.slug === fontSlug;
				} )[ 0 ];
				var have = font ? ( font.faces || [] ).map( function ( face ) {
					return String( face.weight || '' );
				} ).filter( Boolean ) : [];
				var own = String( getField( field.path ) || '' );
				return list.concat( ( field.options || [] ).filter( function ( o ) {
					return ! have.length || have.indexOf( String( o.value ) ) !== -1 || String( o.value ) === own;
				} ) );
			case 'fonts':
				return list.concat( [ { value: 'system', label: t.system } ], ( draft.fonts || [] ).map( function ( f ) {
					return { value: f.slug, label: f.name };
				} ) );
		}
		return list.concat( field.options || [] );
	}

	function fieldNode( field ) {
		if ( field.type === 'size' ) {
			return sizeField( field );
		}
		var id = 'snn-gs-' + field.path.replace( /[^A-Za-z0-9_-]+/g, '-' );
		var swatch = null;
		var value = getField( field.path );
		var inherited = inheritedOf( field );
		var current = value === null || value === undefined ? '' : String( value );
		var input;
		// Read state.draft when a change happens, not when the field was drawn: a save replaces the draft.
		var update = function ( next ) {
			setField( field.path, next );
			wrap.classList.toggle( 'has-value', !! field.optional && String( next ) !== '' );
		};

		if ( field.type === 'switch' ) {
			var box = el( 'input', {
				id: id,
				type: 'checkbox',
				checked: value === true ? true : null,
				on: { change: function ( event ) {
					update( event.target.checked );
				} },
			} );
			return el( 'div', { class: 'snn-gs-field snn-gs-field-switch', title: field.hint || null }, [
				el( 'label', { class: 'snn-gs-switch', for: id }, [ box, el( 'span', { text: field.label } ) ] ),
			] );
		}

		if ( field.type === 'select' ) {
			swatch = field.options_from === 'palette' ? el( 'span', { class: 'snn-gs-field-swatch' } ) : null;
			var paint = function ( slug ) {
				if ( ! swatch ) {
					return;
				}
				var colourNamed = function ( wanted ) {
					return state.draft.colors.reduce( function ( found, x ) {
						var m = wanted.indexOf( x.slug + '-' ) === 0 ? shadesOf( x )[ wanted.slice( x.slug.length + 1 ) ] : '';
						return found || ( x.slug === wanted ? x.color : m || '' );
					}, '' );
				};
				var c = colourNamed( String( slug || '' ) );
				var below = c ? '' : colourNamed( String( inherited || '' ) );
				swatch.style.background = c || below || 'transparent';
				swatch.classList.toggle( 'is-empty', ! c && ! below );
				swatch.classList.toggle( 'is-inherited', !! below );
			};
			input = el( 'select', {
				id: id,
				on: { change: function ( event ) {
					update( event.target.value );
					paint( event.target.value );
					if ( field.options_from === 'fonts' ) {
						redrawTab(); // The Weight lists follow the font.
					}
				} },
			}, fieldOptions( field, inherited ).map( function ( option ) {
				return el( 'option', {
					value: option.value,
					text: option.label,
					selected: String( option.value ) === current ? true : null,
				} );
			} ) );
		} else if ( field.type === 'color' ) {
			input = colourField( field, id, current, inherited, update );
		} else if ( field.type === 'number' ) {
			// A text field, not type=number: some locales show and type a comma, so a comma is read as a dot.
			input = el( 'input', {
				id: id,
				type: 'text',
				inputmode: 'decimal',
				value: current,
				placeholder: field.optional ? inherited || t.inherit : '',
				on: { input: function ( event ) {
					update( event.target.value.replace( ',', '.' ) );
				} },
			} );
		} else {
			input = el( 'input', {
				id: id,
				type: 'text',
				value: current,
				spellcheck: 'false',
				placeholder: field.optional ? inherited || t.inherit : '',
				on: { input: function ( event ) {
					update( event.target.value );
				} },
			} );
		}

		if ( field.type !== 'select' && field.type !== 'color' ) {
			var control = input; // The field itself: input becomes the box around it when it has a V button.
			var mark = function () {
				markInvalid( control, fieldError( field, control.value, state.draft ) );
			};
			control.addEventListener( 'input', mark );
			mark();
		}

		if ( swatch ) {
			paint( current );
			input = el( 'div', { class: 'snn-gs-select-swatch' }, [ swatch, input ] );
		}
		if ( field.variables && field.type !== 'color' ) {
			input = withPicker( input );
		}
		var sides = field.type === 'box' ? boxSides( control, field ) : null;
		var wrap = el( 'div', { class: 'snn-gs-field' + ( field.optional && current !== '' ? ' has-value' : '' ) + ( sides ? ' has-sides' : '' ), title: field.hint || null }, [
			el( 'label', { for: id, text: field.label } ),
			el( 'div', { class: 'snn-gs-control' }, [
				sides ? el( 'div', { class: 'snn-gs-box' }, [ el( 'div', { class: 'snn-gs-box-line' }, [ input, sides.toggle ] ), sides.panel ] ) : input,
				// One click back to the inherited value; shown while the field holds its own.
				field.optional ? el( 'button', { type: 'button', class: 'snn-gs-icon-button snn-gs-clear', text: '×', title: t.clearField, 'aria-label': t.clearField + ': ' + field.label, on: { click: function () {
					update( '' );
					redrawTab();
				} } } ) : null,
			] ),
		] );
		return wrap;
	}

	/**
	 * The four sides of a box field (padding, corner radius), as in the block sidebar: a button opens top, right, bottom
	 * and left (for a radius: the corners from top left, clockwise), each with its V. They write the one-line CSS value
	 * of the field, and the field writes them: the two always agree.
	 */
	function boxSides( text, field ) {
		var radius = /radius/.test( field.path );
		var names = radius ? [ t.cornerTL || 'Top left', t.cornerTR || 'Top right', t.cornerBR || 'Bottom right', t.cornerBL || 'Bottom left' ] : [ t.sideTop || 'Top', t.sideRight || 'Right', t.sideBottom || 'Bottom', t.sideLeft || 'Left' ];
		function split( v ) {
			var p = String( v || '' ).trim() === '' ? [] : String( v ).trim().split( /\s+(?![^(]*\))/ );
			return p.length ? [ p[ 0 ], p[ 1 ] || p[ 0 ], p[ 2 ] || p[ 0 ], p[ 3 ] || p[ 1 ] || p[ 0 ] ] : [ '', '', '', '' ];
		}
		function join( p ) {
			if ( p.every( function ( x ) {
				return x === '';
			} ) ) {
				return '';
			}
			p = p.map( function ( x ) {
				return x === '' ? '0' : x;
			} );
			// The shortest CSS form: 1, 2, 3 or 4 values.
			if ( p[ 3 ] === p[ 1 ] ) {
				if ( p[ 2 ] === p[ 0 ] ) {
					return p[ 1 ] === p[ 0 ] ? p[ 0 ] : p[ 0 ] + ' ' + p[ 1 ];
				}
				return p[ 0 ] + ' ' + p[ 1 ] + ' ' + p[ 2 ];
			}
			return p.join( ' ' );
		}
		var inputs = names.map( function ( name ) {
			var one = el( 'input', { type: 'text', class: 'snn-gs-box-side', spellcheck: 'false', placeholder: '0', 'aria-label': field.label + ': ' + name, title: name } );
			one.addEventListener( 'input', function () {
				text.value = join( inputs.map( function ( i ) {
					return i.value.trim();
				} ) );
				text.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			} );
			return one;
		} );
		function fill() {
			split( text.value ).forEach( function ( v, i ) {
				if ( document.activeElement !== inputs[ i ] ) {
					inputs[ i ].value = v;
				}
			} );
		}
		text.addEventListener( 'input', fill );
		fill();
		var panel = el( 'div', { class: 'snn-gs-box-sides', hidden: true }, inputs.map( function ( i, n ) {
			return el( 'label', { class: 'snn-gs-box-cell' }, [ el( 'span', { text: names[ n ] } ), withPicker( i ) ] );
		} ) );
		var toggle = el( 'button', { type: 'button', class: 'snn-gs-icon-button snn-gs-box-toggle', text: '⊞', title: t.eachSide || 'Each side', 'aria-label': ( t.eachSide || 'Each side' ) + ': ' + field.label, 'aria-expanded': 'false', on: { click: function () {
			panel.hidden = ! panel.hidden;
			toggle.setAttribute( 'aria-expanded', panel.hidden ? 'false' : 'true' );
		} } } );
		return { panel: panel, toggle: toggle };
	}

	/* ------------------------------------------------------------------
	 * The V picker: the site's variables in a field
	 * ---------------------------------------------------------------- */

	var picker = null;

	function closePicker() {
		if ( picker ) {
			picker.node.remove();
			document.removeEventListener( 'mousedown', picker.outside, true );
			picker = null;
		}
	}

	/**
	 * A colour field, like the block panel's: a swatch that opens the palette (every colour and shade, and a custom
	 * colour picker), a text field for a slug, #hex, rgb(), hsl() or var(--x), and the V button for any variable.
	 */
	function colourField( field, id, current, inherited, update ) {
		var text = el( 'input', {
			id: id,
			type: 'text',
			value: current,
			spellcheck: 'false',
			autocomplete: 'off',
			'data-kind': 'color', // The V picker lists the colours first for this field.
			placeholder: field.optional ? inherited || t.inherit : '',
		} );
		var swatch = el( 'button', { type: 'button', class: 'snn-gs-field-swatch snn-gs-color-swatch', title: t.pickColour || 'Pick a color', 'aria-label': ( t.pickColour || 'Pick a color' ) + ': ' + field.label, 'aria-haspopup': 'dialog' } );
		function paint() {
			var c = colourOf( text.value );
			var below = c ? '' : colourOf( inherited );
			swatch.style.background = c || below || 'transparent';
			swatch.classList.toggle( 'is-empty', ! c && ! below );
			swatch.classList.toggle( 'is-inherited', !! below );
			markInvalid( text, fieldError( field, text.value, state.draft ) );
		}
		text.addEventListener( 'input', function () {
			update( text.value.trim() );
			paint();
		} );
		swatch.addEventListener( 'click', function () {
			closePicker();
			openPalette( text, swatch );
		} );
		paint();
		return el( 'div', { class: 'snn-gs-select-swatch snn-gs-color' }, [ swatch, withPicker( text ) ] );
	}

	/**
	 * The color popover of a colour field (controls/color-picker.js, the same as the block sidebar's): the palette and
	 * its shades first, Custom one click away. A palette pick stores the slug; a custom color its code. A move tells the
	 * field at once, so the preview follows the drag.
	 */
	function openPalette( input, button, tab ) {
		var cp = window.snn && window.snn.colorPicker;
		if ( ! cp ) {
			return;
		}
		if ( cp.isOpenFor( button ) ) {
			cp.close();
			return;
		}
		var groups = [ { key: 'palette', label: t.paletteTitle || 'Palette', items: paletteSlugs( state.draft ).map( function ( slug ) {
			return { label: slug, value: slug, color: colourOf( slug ) };
		} ) } ];
		var tell = function ( value ) {
			input.value = value;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		};
		cp.open( {
			anchor: button,
			keepOpen: [ input ],
			value: input.value.trim(),
			groups: groups,
			tab: tab,
			resolve: colourOf,
			label: t.pickColour || 'Pick a color',
			onInput: tell,
			onChange: tell,
		} );
	}

	/** A text field with the V button at its end. A pick replaces the value, as in the block panel, and tells the field. */
	function withPicker( input ) {
		var button = el( 'button', { type: 'button', class: 'snn-gs-v', html: VAR_ICON, title: t.pickVariable, 'aria-label': t.pickVariable, 'aria-haspopup': 'dialog', on: { click: function () {
			if ( input.getAttribute( 'data-kind' ) === 'color' && window.snn && window.snn.colorPicker ) {
				closePicker();
				var sw = input.closest( '.snn-gs-color' );
				openPalette( input, ( sw && sw.querySelector( '.snn-gs-color-swatch' ) ) || button, 'vars' );
				return;
			}
			var mine = picker && picker.input === input;
			closePicker();
			if ( ! mine ) {
				openPicker( input, button );
			}
		} } } );
		return el( 'div', { class: 'snn-gs-with-v' }, [ input, button ] );
	}

	/**
	 * Every variable of the draft, as the block sidebar's groups (SNN_Editor_Assets::variables()): colours with their
	 * shades, one group per category of variables, then the fonts. Built from the draft, so unsaved edits show.
	 */
	function varGroups() {
		var d = state.draft;
		var groups = [ { key: 'color', label: t.paletteTitle || 'Colors', kind: 'color', items: paletteSlugs( d ).map( function ( slug ) {
			return { label: slug, value: 'var(--' + slug + ')', color: colourOf( slug ) };
		} ) } ];
		d.categories.concat( [ '' ] ).forEach( function ( category, i ) {
			var items = d.variables.filter( function ( v ) {
				return ( v.category || '' ) === category;
			} ).map( function ( v ) {
				return { label: v.name, value: 'var(--' + v.name + ')', hint: v.fluid ? v.fluid.min + ' → ' + v.fluid.max + ' px' : v.value };
			} );
			if ( items.length ) {
				groups.push( { key: 'var-' + i, label: category || t.uncategorised, kind: 'size', items: items } );
			}
		} );
		groups.push( { key: 'font', label: t.fontsTitle || 'Fonts', kind: 'font', items: [ { label: 'font-system', value: 'var(--font-system)', hint: t.system } ].concat( ( d.fonts || [] ).map( function ( f ) {
			return { label: 'font-' + f.slug, value: 'var(--font-' + f.slug + ')', hint: f.name };
		} ) ) } );
		return groups.filter( function ( g ) {
			return g.items.length;
		} );
	}

	function openPicker( input, button ) {
		var list = el( 'div', { class: 'snn-gs-v-list' } );
		var search = el( 'input', { type: 'search', class: 'snn-gs-v-search', placeholder: t.searchVariables, 'aria-label': t.searchVariables, on: { input: draw } } );
		function choose( value ) {
			closePicker();
			input.value = value;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.focus();
		}
		function draw() {
			list.innerHTML = '';
			// The same groups and order as the block sidebar's picker (window.snn.varOrder in var-order.js).
			var groups = window.snn.varFilter( window.snn.varOrder( varGroups(), input.getAttribute( 'data-kind' ) || 'size' ), search.value );
			groups.forEach( function ( g ) {
				list.appendChild( el( 'div', { class: 'snn-gs-v-group', text: g.label } ) );
				g.items.forEach( function ( it ) {
					list.appendChild( el( 'button', { type: 'button', class: 'snn-gs-v-item', title: it.hint || it.color || it.value, on: { click: function () {
						choose( it.value );
					} } }, [ el( 'span', { class: 'snn-gs-v-colour' }, [ it.color ? el( 'span', { class: 'snn-gs-palette-chip', style: 'background:' + it.color } ) : null, el( 'span', { text: '--' + it.label } ) ] ), el( 'span', { class: 'snn-gs-row-meta', text: it.hint || it.color || '' } ) ] ) );
				} );
			} );
			if ( ! list.children.length ) {
				list.appendChild( el( 'p', { class: 'snn-gs-hint snn-gs-empty', text: t.noMatch } ) );
			}
		}
		draw();
		var node = el( 'div', { class: 'snn-gs-v-pop', role: 'dialog', 'aria-label': t.pickVariable, on: { keydown: function ( event ) {
			var items = [ search ].concat( Array.prototype.slice.call( list.querySelectorAll( 'button' ) ) );
			if ( event.key === 'Escape' ) {
				event.stopPropagation();
				closePicker();
				button.focus();
			} else if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
				event.preventDefault();
				var next = items[ items.indexOf( document.activeElement ) + ( event.key === 'ArrowDown' ? 1 : -1 ) ];
				if ( next ) {
					next.focus();
				}
			}
		} } }, [ search, list ] );
		overlay.appendChild( node );
		var at = button.getBoundingClientRect();
		var below = window.innerHeight - at.bottom - 12;
		node.style.left = Math.max( 8, Math.min( at.right - node.offsetWidth, window.innerWidth - node.offsetWidth - 8 ) ) + 'px';
		if ( below < node.offsetHeight && at.top > below ) {
			node.style.bottom = window.innerHeight - at.top + 4 + 'px';
		} else {
			node.style.top = at.bottom + 4 + 'px';
		}
		picker = { node: node, input: input, outside: function ( event ) {
			if ( ! node.contains( event.target ) && event.target !== button ) {
				closePicker();
			}
		} };
		document.addEventListener( 'mousedown', picker.outside, true );
		search.focus();
	}

	/** A variable name: lower case letters, digits and dashes. Empty when nothing usable is left. */
	function variableName( raw ) {
		return String( raw || '' ).trim().toLowerCase().replace( /[^a-z0-9-]+/g, '-' ).replace( /^-+|-+$/g, '' );
	}

	/**
	 * A renamed variable or colour keeps the fields that use it, in the default style, every conditional style and the
	 * page styles: a colour field (optionsFrom palette) holds the name, a length holds var(--name).
	 */
	function retarget( optionsFrom, from, to ) {
		var used = new RegExp( 'var\\(--' + from.replace( /-/g, '\\-' ) + '\\)', 'g' );
		function next( field, value ) {
			if ( optionsFrom === 'palette' ) {
				return field.options_from === 'palette' && value === from ? to : value;
			}
			return field.variables && typeof value === 'string' ? value.replace( used, 'var(--' + to + ')' ) : value;
		}
		var heads = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ].map( function ( tag ) {
			return { path: 'typography.headings.' + tag, variables: true };
		} );
		[ state.draft ].concat( state.draft.sets ).forEach( function ( holder ) {
			schema.reduce( function ( all, tab ) {
				return all.concat( fieldsOf( tab.groups ) );
			}, heads ).forEach( function ( field ) {
				var now = getPath( holder, field.path );
				var then = next( field, now );
				if ( then !== now ) {
					setPath( holder, field.path, then );
				}
			} );
		} );
	}

	/** Rename a colour variable. Its name is its slug, and the block defaults that use it follow. */
	function renameColour( oldSlug, raw ) {
		var next = variableName( raw );
		var colors = state.draft.colors;
		if ( next === oldSlug ) {
			return;
		}
		if ( ! next || colors.some( function ( c ) {
			return c.slug === next;
		} ) || state.draft.variables.some( function ( v ) {
			return v.name === next;
		} ) ) {
			setStatus( t.sizeNameError, 'error' );
			showTab( 'colors' );
			return;
		}
		colors.forEach( function ( c ) {
			if ( c.slug === oldSlug ) {
				c.slug = next;
			}
		} );
		retarget( 'palette', oldSlug, next );
		showTab( 'colors' );
	}

	/** The Colours tab: one line per colour (as on the Variables tab), and one line to add a colour. */
	function paletteEditor() {
		var colors = state.draft.colors;
		var redraw = function () {
			showTab( 'colors' );
		};
		var name = el( 'input', { type: 'text', class: 'snn-gs-var-name', placeholder: t.varNamePlaceholder, maxlength: 80, spellcheck: 'false', 'aria-label': t.varName } );
		var hex = el( 'input', { type: 'text', class: 'snn-gs-var-value snn-gs-hex', value: '#7c5cff', maxlength: 7, spellcheck: 'false', 'aria-label': t.colourValue } );
		var picker = swatchInput( '#7c5cff', t.colourValue, function ( event ) {
			hex.value = event.target.value;
		} );
		hex.addEventListener( 'input', function () {
			if ( /^#[0-9a-fA-F]{6}$/.test( hex.value ) ) {
				picker.value = hex.value.toLowerCase();
			}
		} );
		function add() {
			var n = cleanVarName( name.value );
			if ( ! VAR_NAME_RE.test( n ) || nameTaken( n, null ) ) {
				setStatus( VAR_NAME_RE.test( n ) ? t.varNameTaken : t.varNameError, 'error' );
				name.focus();
				return;
			}
			if ( ! /^#[0-9a-fA-F]{6}$/.test( hex.value ) ) {
				setStatus( t.hexError, 'error' );
				hex.focus();
				return;
			}
			if ( colors.length >= maxColors ) {
				setStatus( t.colourLimit, 'error' );
				return;
			}
			colors.push( { slug: n, color: hex.value.toLowerCase() } );
			setStatus( '', '' );
			redraw();
		}
		[ name, hex ].forEach( function ( input ) {
			input.addEventListener( 'keydown', function ( event ) {
				if ( event.key === 'Enter' ) {
					event.preventDefault();
					add();
				}
			} );
		} );
		return el( 'div', { class: 'snn-gs-vars snn-gs-palette' }, [
			el( 'div', { class: 'snn-gs-var-list' }, colors.map( function ( c ) {
				return colourRow( c, redraw );
			} ) ),
			el( 'div', { class: 'snn-gs-var-add snn-gs-color-add' }, [
				el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
				name,
				el( 'div', { class: 'snn-gs-colour-cell' }, [ picker, hex ] ),
				el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary', text: t.add, disabled: colors.length >= maxColors ? true : null, on: { click: add } } ),
			] ),
		] );
	}

	/** The Google Fonts catalogue from the server (cached there; never fetched from Google by the browser). */
	function loadCatalog( done ) {
		if ( state.catalog ) {
			done();
			return;
		}
		if ( state.catalogLoading ) {
			return;
		}
		state.catalogLoading = true;
		api( { url: cfg.restUrl + '/fonts/catalog', method: 'GET' } ).then( function ( data ) {
			state.catalog = data;
			state.catalogLoading = false;
			done();
		} ).catch( function () {
			state.catalogLoading = false;
		} );
	}

	/** A font family's CSS stack for previews. */
	function fontStack( font ) {
		return '"' + font.name + '", system-ui, sans-serif';
	}

	/** Small toggle chips (weights, character sets). */
	function chips( values, on, label ) {
		return values.map( function ( value ) {
			var b = el( 'button', {
				type: 'button',
				class: 'snn-gs-chip' + ( on.indexOf( value ) !== -1 ? ' is-on' : '' ),
				'aria-pressed': on.indexOf( value ) !== -1 ? 'true' : 'false',
				'data-value': value,
				text: label ? label( value ) : value,
			} );
			b.addEventListener( 'click', function () {
				var pressed = b.classList.toggle( 'is-on' );
				b.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
			} );
			return b;
		} );
	}

	function chipValues( list ) {
		return list.filter( function ( b ) {
			return b.classList.contains( 'is-on' );
		} ).map( function ( b ) {
			return b.getAttribute( 'data-value' );
		} );
	}

	/** Install and remove Google Fonts (saved at once). One line per font, with a preview in it; one line to add. */
	function fontLibraryGroup( group ) {
		var fonts = state.draft.fonts || [];
		var rows = fonts.map( function ( font ) {
			var weights = [];
			font.faces.forEach( function ( face ) {
				if ( weights.indexOf( face.weight ) === -1 ) {
					weights.push( face.weight );
				}
			} );
			return el( 'div', { class: 'snn-gs-row snn-gs-font-row' }, [
				el( 'span', { class: 'snn-gs-font-name', text: font.name } ),
				el( 'code', { class: 'snn-gs-row-code', text: 'var(--font-' + font.slug + ')' } ),
				el( 'span', { class: 'snn-gs-font-sample', style: 'font-family:' + fontStack( font ), text: t.preview } ),
				el( 'span', { class: 'snn-gs-row-meta', text: weights.join( ' · ' ) + ( font.faces.some( function ( face ) {
					return face.style === 'italic';
				} ) ? ' · ' + t.italic : '' ) } ),
				removeButton( font.name, function () {
					removeFont( font.slug );
				} ),
			] );
		} );

		var nameInput = el( 'input', { type: 'text', class: 'snn-gs-font-input', placeholder: t.fontSearch, spellcheck: 'false', autocomplete: 'off', role: 'combobox', 'aria-expanded': 'false', 'aria-label': t.fontFamily } );
		var weightChips = chips( weightChoices, [ '400', '700' ] );
		var subsetChips = chips( subsetChoices, [ subsetChoices[ 0 ] ], labelise );
		var italicChip = chips( [ 'italic' ], [], function () {
			return t.italic;
		} )[ 0 ];
		var results = el( 'div', { class: 'snn-gs-font-results', role: 'listbox', hidden: true } );
		var active = -1;

		/** Chips follow the picked family: only its weights and character sets can be chosen. */
		function pick( row ) {
			nameInput.value = row[ 0 ];
			var weights = row[ 2 ].split( ',' );
			var subsets = row[ 4 ].split( ',' );
			weightChips.forEach( function ( b ) {
				var w = b.getAttribute( 'data-value' );
				var ok = weights.indexOf( w ) !== -1;
				b.disabled = ! ok;
				b.classList.toggle( 'is-on', ok && ( w === '400' || w === '700' || weights.length === 1 ) );
			} );
			subsetChips.forEach( function ( b ) {
				var v = b.getAttribute( 'data-value' );
				var ok = subsets.indexOf( v ) !== -1;
				b.disabled = ! ok;
				b.classList.toggle( 'is-on', ok && ( v === 'latin' || ( v === 'latin-ext' && b.classList.contains( 'is-on' ) ) ) );
			} );
			italicChip.disabled = ! row[ 3 ];
			italicChip.title = row[ 3 ] ? '' : t.fontNoItalic;
			if ( ! row[ 3 ] ) {
				italicChip.classList.remove( 'is-on' );
				italicChip.setAttribute( 'aria-pressed', 'false' );
			}
			weightChips.concat( subsetChips ).forEach( function ( b ) {
				b.setAttribute( 'aria-pressed', b.classList.contains( 'is-on' ) ? 'true' : 'false' );
			} );
			close();
		}

		function close() {
			results.hidden = true;
			nameInput.setAttribute( 'aria-expanded', 'false' );
			active = -1;
		}

		/** The 40 best matches, most popular first: names that start with the text, then names that contain it. */
		function search() {
			var q = nameInput.value.trim().toLowerCase();
			var list = ( state.catalog && state.catalog.fonts ) || [];
			var installed = ( state.draft.fonts || [] ).map( function ( f ) {
				return f.name;
			} );
			var starts = [];
			var contains = [];
			list.forEach( function ( row ) {
				var name = row[ 0 ].toLowerCase();
				if ( ! q || name.indexOf( q ) === 0 ) {
					starts.push( row );
				} else if ( name.indexOf( q ) !== -1 ) {
					contains.push( row );
				}
			} );
			var shown = starts.concat( contains ).slice( 0, 40 );
			results.innerHTML = '';
			shown.forEach( function ( row, i ) {
				var item = el( 'div', {
					class: 'snn-gs-font-result' + ( i === active ? ' is-active' : '' ),
					role: 'option',
				}, [
					el( 'span', { class: 'snn-gs-font-result-name', text: row[ 0 ] } ),
					el( 'span', { class: 'snn-gs-row-meta', text: row[ 1 ] + ' · ' + row[ 2 ].split( ',' ).length + ' ' + t.weightsShort + ( row[ 3 ] ? ' · ' + t.italic : '' ) + ( installed.indexOf( row[ 0 ] ) !== -1 ? ' · ' + t.installed : '' ) } ),
				] );
				item.addEventListener( 'mousedown', function ( event ) {
					event.preventDefault();
					pick( row );
				} );
				results.appendChild( item );
			} );
			results.hidden = ! shown.length;
			nameInput.setAttribute( 'aria-expanded', shown.length ? 'true' : 'false' );
			return shown;
		}

		var shownRows = [];
		nameInput.addEventListener( 'focus', function () {
			loadCatalog( function () {
				shownRows = search();
			} );
		} );
		nameInput.addEventListener( 'input', function () {
			active = -1;
			shownRows = search();
		} );
		nameInput.addEventListener( 'blur', close );
		nameInput.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
				event.preventDefault();
				active = Math.max( 0, Math.min( shownRows.length - 1, active + ( event.key === 'ArrowDown' ? 1 : -1 ) ) );
				search();
				var node = results.children[ active ];
				if ( node ) {
					node.scrollIntoView( { block: 'nearest' } );
				}
			} else if ( event.key === 'Enter' && active >= 0 && shownRows[ active ] ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				pick( shownRows[ active ] );
			} else if ( event.key === 'Escape' && ! results.hidden ) {
				event.stopPropagation();
				close();
			}
		} );
		var download = el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary snn-gs-small', text: t.fontDownload } );
		download.addEventListener( 'click', function () {
			var family = nameInput.value.trim();
			var weights = chipValues( weightChips ).map( Number );
			var subsets = chipValues( subsetChips );
			if ( ! family ) {
				setStatus( t.fontNameNeeded, 'error' );
				nameInput.focus();
				return;
			}
			if ( ! weights.length || ! subsets.length ) {
				setStatus( t.fontError, 'error' );
				return;
			}
			// A family that is installed already gets the chosen faces added.
			var known = hasFamily( family );
			if ( ! known && fonts.length >= maxFonts ) {
				setStatus( t.fontLimit, 'error' );
				return;
			}
			download.disabled = true;
			setStatus( t.fontDownloading, '' );
			api( { url: cfg.restUrl + '/fonts', method: 'POST', data: { family: family, weights: weights, subsets: subsets, styles: italicChip.classList.contains( 'is-on' ) ? [ 'normal', 'italic' ] : [ 'normal' ], merge: known } } ).then( function ( response ) {
				applyFonts( response.values.fonts, inEditor() ? t.fontInstalledEditor : t.fontInstalled );
			} ).catch( function ( error ) {
				download.disabled = false;
				setStatus( ( error && error.message ) || t.fontError, 'error' );
			} );
		} );
		nameInput.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				download.click();
			}
		} );

		return el( 'section', { class: 'snn-gs-group snn-gs-compact' }, [
			el( 'h3', { class: 'snn-gs-group-title', text: group.title, title: t.fontsHint } ),
			el( 'div', { class: 'snn-gs-rows' }, rows.length ? rows : [ el( 'p', { class: 'snn-gs-hint snn-gs-empty', text: t.noFonts } ) ] ),
			el( 'div', { class: 'snn-gs-font-add' }, [
				el( 'div', { class: 'snn-gs-font-search' }, [ nameInput, results ] ),
				el( 'div', { class: 'snn-gs-chips', title: t.fontWeights }, weightChips.concat( italicChip ) ),
				el( 'div', { class: 'snn-gs-chips', title: t.subsets }, subsetChips ),
				download,
			] ),
			fontUploadNode(),
		] );
	}

	function hasFamily( family ) {
		var slug = String( family ).trim().toLowerCase().replace( /\s+/g, '-' );
		return ( state.draft.fonts || [] ).some( function ( f ) {
			return f.slug === slug;
		} );
	}

	/** The family, weight and style a font file's name suggests: Inter-SemiBoldItalic.woff2 is Inter, 600, italic. */
	function guessFace( filename ) {
		var base = filename.replace( /\.[a-z0-9]+$/i, '' );
		var low = base.toLowerCase();
		var flat = low.replace( /[^a-z0-9]/g, '' );
		var words = [ [ 'extralight|ultralight', 200 ], [ 'semibold|demibold', 600 ], [ 'extrabold|ultrabold', 800 ], [ 'thin|hairline', 100 ], [ 'light', 300 ], [ 'medium', 500 ], [ 'black|heavy', 900 ], [ 'bold', 700 ] ];
		var weight = '400';
		var number = /(?:^|[^0-9])([1-9]00)(?![0-9])/.exec( low );
		if ( /variable|\[.*wght.*\]|(^|[-_])vf($|[-_])/.test( low ) ) {
			weight = '100 900';
		} else if ( number ) {
			weight = number[ 1 ];
		} else {
			words.some( function ( w ) {
				if ( new RegExp( w[ 0 ] ).test( flat ) ) {
					weight = String( w[ 1 ] );
					return true;
				}
				return false;
			} );
		}
		var family = base.split( /[-_[]/ )[ 0 ].replace( /([a-z])([A-Z])/g, '$1 $2' ).replace( /[^A-Za-z0-9 ]/g, '' ).replace( /\s*variable\s*/i, '' ).trim();
		return { family: family, weight: weight, style: /italic|oblique/.test( low ) ? 'italic' : 'normal' };
	}

	/** Upload font files: choose them, check the family, weights and styles read from their names, add the font (saved at once). */
	function fontUploadNode() {
		var picked = [];
		var list = el( 'div', { class: 'snn-gs-upload-list' } );
		var family = el( 'input', { type: 'text', class: 'snn-gs-font-input', 'aria-label': t.fontFamily, placeholder: t.fontFamily, spellcheck: 'false', autocomplete: 'off' } );
		var file = el( 'input', { type: 'file', class: 'snn-gs-upload-file', multiple: true, accept: '.woff2,.woff,.ttf,.otf', 'aria-label': t.fontUpload } );
		var save = el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary snn-gs-small', text: t.fontUploadSave } );
		var form = el( 'div', { class: 'snn-gs-upload-form', hidden: true }, [ family, list, save ] );

		file.addEventListener( 'change', function () {
			picked = Array.prototype.slice.call( file.files ).map( function ( f ) {
				var guess = guessFace( f.name );
				return { file: f, weight: guess.weight, style: guess.style, family: guess.family };
			} );
			form.hidden = ! picked.length;
			list.innerHTML = '';
			if ( picked.length ) {
				family.value = picked[ 0 ].family;
			}
			picked.forEach( function ( face ) {
				var weights = [ '100', '200' ].concat( weightChoices, [ '100 900' ] );
				list.appendChild( el( 'div', { class: 'snn-gs-upload-row' }, [
					el( 'span', { class: 'snn-gs-upload-name', text: face.file.name, title: face.file.name } ),
					el( 'select', { 'aria-label': t.fontWeight + ': ' + face.file.name, on: { change: function ( event ) {
						face.weight = event.target.value;
					} } }, weights.map( function ( w ) {
						return el( 'option', { value: w, text: w === '100 900' ? t.fontVariable : w, selected: w === face.weight ? true : null } );
					} ) ),
					el( 'select', { 'aria-label': t.fontStyle + ': ' + face.file.name, on: { change: function ( event ) {
						face.style = event.target.value;
					} } }, [ 'normal', 'italic' ].map( function ( s ) {
						return el( 'option', { value: s, text: s === 'italic' ? t.italic : t.fontNormal, selected: s === face.style ? true : null } );
					} ) ),
				] ) );
			} );
		} );

		save.addEventListener( 'click', function () {
			var name = family.value.trim();
			if ( ! /^[A-Za-z][A-Za-z0-9 ]{0,59}$/.test( name ) ) {
				setStatus( t.fontFamilyError, 'error' );
				family.focus();
				return;
			}
			if ( ! hasFamily( name ) && ( state.draft.fonts || [] ).length >= maxFonts ) {
				setStatus( t.fontLimit, 'error' );
				return;
			}
			var body = new window.FormData();
			body.append( 'family', name );
			picked.forEach( function ( face ) {
				body.append( 'files[]', face.file );
				body.append( 'weights[]', face.weight );
				body.append( 'styles[]', face.style );
			} );
			save.disabled = true;
			setStatus( t.fontUploading, '' );
			api( { url: cfg.restUrl + '/fonts/upload', method: 'POST', body: body } ).then( function ( response ) {
				applyFonts( response.values.fonts, inEditor() ? t.fontUploadedEditor : t.fontUploaded );
			} ).catch( function ( error ) {
				save.disabled = false;
				setStatus( ( error && error.message ) || t.fontUploadError, 'error' );
			} );
		} );

		return el( 'div', { class: 'snn-gs-upload' }, [
			el( 'label', { class: 'snn-gs-upload-pick' }, [ el( 'span', { text: t.fontUpload } ), file ] ),
			el( 'p', { class: 'snn-gs-hint', text: t.fontUploadHint } ),
			form,
		] );
	}

	/** A size in px as a wide screen draws it, for the previews: the largest of a fluid size; rem and em follow the base size. */
	function toPx( value ) {
		var v = resolveVar( value );
		var clamp = /^clamp\(.*,\s*([\d.]+)(px|rem)\)$/.exec( v );
		var m = clamp || /^([\d.]+)(px|rem|em)$/.exec( v );
		if ( ! m ) {
			return null;
		}
		var base = m[ 2 ] === 'px' ? 1 : toPx( getPath( currentSet() || {}, 'blocks.site.base_size' ) || state.draft.blocks.site.base_size || '16px' );
		return m[ 2 ] === 'px' || ( base && base !== 1 ) ? round2( parseFloat( m[ 1 ] ) * ( base || 16 ) ) : round2( parseFloat( m[ 1 ] ) * 16 );
	}

	/** The heading scale's settings, kept while the window is open. H6 is the base size; each level up is one ratio step larger. */
	function headingScaleSettings() {
		if ( ! state.hscale ) {
			state.hscale = { minBase: 16, minRatio: 1.2, maxBase: 18, maxRatio: 1.333, minVp: 380, maxVp: 1400, open: false };
		}
		return state.hscale;
	}

	/** The six sizes of a heading scale, H1 first: { tag, min, max } in px, or null when a number is wrong. */
	function headingScaleSteps( c ) {
		var nums = [ c.minBase, c.minRatio, c.maxBase, c.maxRatio, c.minVp, c.maxVp ];
		if ( nums.some( function ( n ) {
			return typeof n !== 'number' || ! isFinite( n );
		} ) || c.minBase <= 0 || c.maxBase <= 0 || c.minBase > 200 || c.maxBase > 200 || c.minRatio < 1 || c.minRatio > 3 || c.maxRatio < 1 || c.maxRatio > 3 || c.minVp < 1 || c.maxVp > 4000 || c.minVp >= c.maxVp ) {
			return null;
		}
		return [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ].map( function ( tag, i ) {
			var steps = 5 - i;
			var min = round2( c.minBase * Math.pow( c.minRatio, steps ) );
			var max = Math.max( min, round2( c.maxBase * Math.pow( c.maxRatio, steps ) ) );
			return { tag: tag, min: min, max: max };
		} );
	}

	/** Write a heading scale into the style being edited: every level fluid (or a fixed size when mobile and desktop are equal). */
	function applyHeadingScale( steps, c ) {
		var map = fluidMap();
		steps.forEach( function ( x ) {
			var key = 'typography.headings.' + x.tag;
			if ( x.min === x.max ) {
				delete map[ key ];
				setField( key, x.max + 'px' );
				return;
			}
			var f = { min: x.min, max: x.max, minVp: c.minVp, maxVp: c.maxVp };
			map[ key ] = f;
			setField( key, fluidCss( f ) );
		} );
	}

	/**
	 * The heading scale: a folded line above the heading sizes. Mobile and desktop base size (the H6) and ratio, the two
	 * screen widths, a preview of the six sizes, and Apply, which fills H1 to H6 at once (one undo step back).
	 */
	function headingScale() {
		var c = headingScaleSettings();
		var preview = el( 'div', { class: 'snn-gs-scale-preview snn-gs-hscale-preview' } );
		var go = el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary snn-gs-small snn-gs-hscale-apply', text: t.hscaleApply || 'Apply to H1–H6' } );
		function num( key, label ) {
			return cellInput( { class: 'snn-gs-num', inputmode: 'decimal', value: String( c[ key ] ), 'aria-label': label }, function ( event ) {
				c[ key ] = toNumber( event.target.value );
				refresh();
			} );
		}
		function ratio( key, label ) {
			var known = RATIOS.some( function ( r ) {
				return parseFloat( r[ 0 ] ) === c[ key ];
			} );
			return el( 'select', { class: 'snn-gs-ratio', 'aria-label': label, on: { change: function ( event ) {
				c[ key ] = parseFloat( event.target.value );
				refresh();
			} } }, RATIOS.map( function ( r ) {
				return el( 'option', { value: r[ 0 ], text: r[ 0 ] + ' ' + r[ 1 ], selected: parseFloat( r[ 0 ] ) === c[ key ] ? true : null } );
			} ).concat( known ? [] : [ el( 'option', { value: String( c[ key ] ), text: String( c[ key ] ), selected: true } ) ] ) );
		}
		function label( text ) {
			return el( 'span', { class: 'snn-gs-scale-label', text: text } );
		}
		function refresh() {
			var steps = headingScaleSteps( c );
			preview.innerHTML = '';
			go.disabled = ! steps;
			if ( ! steps ) {
				preview.appendChild( el( 'p', { class: 'snn-gs-hint', text: t.hscaleError || 'Base sizes above 0 (up to 200px), ratios from 1 to 3, and the small screen narrower than the wide one.' } ) );
				return;
			}
			var top = steps[ 0 ].max || 1;
			steps.forEach( function ( x ) {
				preview.appendChild( el( 'div', { class: 'snn-gs-scale-row' }, [
					el( 'code', { text: x.tag.toUpperCase() } ),
					el( 'span', { class: 'snn-gs-row-meta', text: x.min + ' → ' + x.max + ' px' } ),
					el( 'span', { class: 'snn-gs-scale-bars' }, [
						el( 'span', { class: 'snn-gs-bar is-min', style: 'width:' + ( 100 * x.min / top ) + '%' } ),
						el( 'span', { class: 'snn-gs-bar is-max', style: 'width:' + ( 100 * x.max / top ) + '%' } ),
					] ),
				] ) );
			} );
		}
		go.addEventListener( 'click', function () {
			var steps = headingScaleSteps( c );
			if ( ! steps ) {
				setStatus( t.hscaleError || 'Check the scale numbers.', 'error' );
				return;
			}
			applyHeadingScale( steps, c );
			setStatus( t.hscaleDone || 'H1 to H6 now follow the scale.', 'ok' );
			showTab( state.tab );
		} );
		refresh();
		var details = el( 'details', { class: 'snn-gs-scale snn-gs-hscale', open: c.open ? true : null, on: { toggle: function () {
			c.open = details.open;
		} } }, [
			el( 'summary', { text: t.hscaleTitle || 'Heading scale' } ),
			el( 'div', { class: 'snn-gs-scale-form' }, [
				el( 'p', { class: 'snn-gs-hint', text: t.hscaleHint || 'H6 is the base size. Each level above is one ratio step larger. Mobile and desktop can have their own base and ratio; between the two widths the sizes grow smoothly.' } ),
				el( 'div', { class: 'snn-gs-scale-line' }, [
					label( t.scaleMobile ), num( 'minBase', t.scaleMobile + ' px' ), label( 'px' ), ratio( 'minRatio', t.scaleMobile + ' ratio' ),
					label( t.scaleDesktop ), num( 'maxBase', t.scaleDesktop + ' px' ), label( 'px' ), ratio( 'maxRatio', t.scaleDesktop + ' ratio' ),
					label( t.scaleViewports ), num( 'minVp', t.minVpShort ), label( '→' ), num( 'maxVp', t.maxVpShort ),
				] ),
				preview,
				el( 'div', { class: 'snn-gs-scale-actions' }, [ go ] ),
			] ),
		] );
		return details;
	}

	/** Heading sizes: one line per level, with a fixed value or the four fluid numbers, its size in px and a preview. */
	function headingsGroup( group ) {
		var tags = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ];
		var samples = {};
		var metas = {};
		function shownValue( tag ) {
			var key = 'typography.headings.' + tag;
			return getField( key ) || getPath( state.draft, key );
		}
		// The six previews share one scale: the largest is 30px high, so H1 looks larger than H2 by as much as it is.
		function drawSamples() {
			var px = tags.map( function ( tag ) {
				return toPx( shownValue( tag ) );
			} );
			var ratio = Math.min( 1, 30 / Math.max.apply( null, px.concat( [ 1 ] ) ) );
			tags.forEach( function ( tag, i ) {
				samples[ tag ].style.fontSize = Math.max( 8, ( px[ i ] || 16 ) * ratio ) + 'px';
				metas[ tag ].textContent = px[ i ] ? Math.round( px[ i ] ) + ' px' : '';
			} );
		}
		var font = ( currentSet() && getPath( currentSet(), 'blocks.heading.font' ) ) || getPath( state.draft, 'blocks.heading.font' );
		var headingFont = ( state.draft.fonts || [] ).filter( function ( f ) {
			return f.slug === font;
		} )[ 0 ];
		var anyFluid = false;
		var rows = tags.map( function ( tag ) {
			var key = 'typography.headings.' + tag;
			var map = fluidMap();
			var holder = { value: getField( key ) || '', fluid: map[ key ] };
			anyFluid = anyFluid || !! holder.fluid;
			var under = currentSet() ? String( getPath( state.draft, key ) || '' ) : '';
			var underFluid = under ? state.draft.fluid[ key ] : null;
			var underText = underFluid ? underFluid.min + ' → ' + underFluid.max + ' px' : '';
			samples[ tag ] = el( 'span', { class: 'snn-gs-heading-sample', text: t.headingPreview + ' ' + tag.toUpperCase() } );
			metas[ tag ] = el( 'span', { class: 'snn-gs-row-meta' } );
			if ( headingFont ) {
				samples[ tag ].style.fontFamily = fontStack( headingFont );
			}
			function apply() {
				setField( key, holder.value );
				drawSamples();
			}
			var cell;
			if ( holder.fluid ) {
				// fluidCells writes holder.value; keep the draft in step on every edit.
				cell = fluidCells( holder );
				cell.addEventListener( 'input', apply );
			} else {
				var input = cellInput( { class: 'snn-gs-var-value', value: holder.value, placeholder: underText || under || '2rem', 'aria-label': tag.toUpperCase() }, function ( event ) {
					holder.value = event.target.value.trim();
					mark();
					apply();
				} );
				var mark = function () {
					markInvalid( input, ( currentSet() && ! holder.value ) || lengthOk( holder.value, state.draft ) ? '' : t.lengthError );
				};
				mark();
				cell = withPicker( input );
			}
			var toggle = el( 'button', {
				type: 'button',
				class: 'snn-gs-fluid-btn' + ( holder.fluid ? ' is-on' : '' ),
				text: '⤢',
				title: t.fluidTitle,
				'aria-label': tag.toUpperCase() + ': ' + t.fluid,
				'aria-pressed': holder.fluid ? 'true' : 'false',
				on: { click: function () {
					if ( holder.fluid ) {
						setField( key, currentSet() ? '' : round2( holder.fluid.max ) + 'px' );
						delete map[ key ];
					} else {
						var f = clone( FLUID_DEFAULT );
						var px = toPx( shownValue( tag ) );
						if ( px ) {
							f.max = px;
							f.min = round2( px * 2 / 3 );
						}
						map[ key ] = f;
						setField( key, fluidCss( f ) );
					}
					showTab( state.tab );
				} },
			} );
			return el( 'div', { class: 'snn-gs-row snn-gs-heading-row' }, [ el( 'span', { class: 'snn-gs-row-label', text: tag.toUpperCase() } ), cell, toggle, metas[ tag ], samples[ tag ] ] );
		} );
		drawSamples();
		return el( 'section', { class: 'snn-gs-group snn-gs-compact' }, [
			el( 'h3', { class: 'snn-gs-group-title', text: group.title } ),
			headingScale(),
			el( 'div', { class: 'snn-gs-rows' }, ( anyFluid ? [ el( 'div', { class: 'snn-gs-row snn-gs-heading-row snn-gs-list-head' }, [ el( 'span' ), fluidHead(), el( 'span' ), el( 'span' ), el( 'span', { text: t.preview2 } ) ] ) ] : [] ).concat( rows ) ),
		] );
	}

	function checkedValues( boxes ) {
		return boxes.filter( function ( label ) {
			return label.querySelector( 'input' ).checked;
		} ).map( function ( label ) {
			return label.querySelector( 'input' ).value;
		} );
	}

	/**
	 * A schema group: the font library, a collapsible card, or a plain section. A group holds its
	 * own fields and/or nested groups (the blocks tab nests cards in sections).
	 */
	/*
	 * Every group and block card is one accordion (details): a title row with what it holds and how many values it sets,
	 * and the fields under it. Which ones are open is kept while the window lives, so a redraw does not fold them.
	 */
	var openAcc = {};
	var accTabs = {};
	var STATE_NAMES = { '': 'Default', ':hover': 'Hover', ':focus-visible': 'Focus', ':active': 'Pressed' };

		function accordion( key, title, opts, body ) {
			var on = key in openAcc ? openAcc[ key ] : !! opts.open;
			var isOpen = !! ( on || state.query );
			var lazy = typeof body === 'function';
			var bodyEl = el( 'div', { class: 'snn-gs-acc-body' }, lazy ? ( isOpen ? body() : [] ) : body );
			var details = el( 'details', { class: 'snn-gs-acc' + ( opts.cls ? ' ' + opts.cls : '' ), open: isOpen ? true : null, 'data-acc': key }, [
				el( 'summary', { class: 'snn-gs-acc-head' }, [
					el( 'span', { class: 'snn-gs-acc-title', text: title } ),
					opts.tag ? el( 'code', { class: 'snn-gs-acc-tag', text: opts.tag } ) : null,
					// No field counter here: it read like the "N set" beside it (UI audit 19 Dec, U7).
					el( 'span', { class: 'snn-gs-acc-meta' }, opts.meta || [] ),
				] ),
				bodyEl,
			] );
			details.addEventListener( 'toggle', function () {
				if ( lazy && details.open && ! bodyEl.childNodes.length ) {
					body().forEach( function ( n ) { if ( n ) bodyEl.appendChild( n ); } );
				}
				if ( ! state.query ) {
					openAcc[ key ] = details.open;
				}
			} );
			return details;
		}

	/** "3 set" and up to three swatches of the colours a card sets, for its title row. */
	function setMeta( fields ) {
		var set = ( fields || [] ).filter( function ( f ) {
			var v = getField( f.path );
			return f.path && f.optional && v !== '' && v !== null && v !== undefined && v !== false;
		} );
		if ( ! set.length ) {
			return [];
		}
		return [ el( 'span', { class: 'snn-gs-acc-set', text: ( t.setCount || '%d set' ).replace( '%d', set.length ) } ) ].concat( set.filter( function ( f ) {
			return f.type === 'color';
		} ).slice( 0, 3 ).map( function ( f ) {
			var c = colourOf( getField( f.path ) );
			return c ? el( 'span', { class: 'snn-gs-acc-swatch', style: 'background:' + c } ) : null;
		} ) );
	}

	/** The fields of a card, split by state (Default, Hover, Focus, Pressed) into small tabs when it has more than one. */
	function stateFields( key, fields ) {
		var states = [];
		fields.forEach( function ( f ) {
			if ( states.indexOf( f.state || '' ) === -1 ) {
				states.push( f.state || '' );
			}
		} );
		if ( states.length < 2 ) {
			return [ el( 'div', { class: 'snn-gs-grid' }, fields.map( fieldNode ) ) ];
		}
		var q = state.query;
		var cur = states.indexOf( accTabs[ key ] ) !== -1 ? accTabs[ key ] : states[ 0 ];
		if ( q ) {
			// While searching, the tab with a match is the one shown.
			cur = states.filter( function ( st ) {
				return fields.some( function ( f ) {
					return ( f.state || '' ) === st && matchText( f.label );
				} );
			} )[ 0 ] || cur;
		}
		var grid = el( 'div', { class: 'snn-gs-grid' } );
		var bar = el( 'div', { class: 'snn-gs-acc-tabs', role: 'tablist' } );
		function draw() {
			grid.innerHTML = '';
			fields.filter( function ( f ) {
				return ( f.state || '' ) === cur;
			} ).forEach( function ( f ) {
				grid.appendChild( fieldNode( f ) );
			} );
			Array.prototype.forEach.call( bar.children, function ( b ) {
				b.setAttribute( 'aria-selected', b.getAttribute( 'data-state' ) === cur ? 'true' : 'false' );
			} );
		}
		states.forEach( function ( st ) {
			bar.appendChild( el( 'button', { type: 'button', role: 'tab', class: 'snn-gs-acc-tab', 'data-state': st, on: { click: function () {
				cur = accTabs[ key ] = st;
				draw();
			} } }, [ ( t.states && t.states[ st ] ) || STATE_NAMES[ st ] || st ] ) );
		} );
		draw();
		return [ bar, grid ];
	}

	/**
	 * A schema group: the font library, a block card, or a section. Each is an accordion; a group that only holds
	 * other groups (the blocks list) draws them without a title of its own.
	 */
	function groupNode( group, top ) {
		if ( top && currentSet() && STYLE_TABS.indexOf( state.tab ) !== -1 && ! group.set && ! group.styled && ! group.headings && state.tab !== 'blocks' ) {
			return null; // The editor switches, the view widths and the fonts belong to the site, not to a style.
		}
		var key = state.tab + ':' + ( group.key || group.title );
		if ( group.fonts ) {
			return accordion( key, group.title, { open: group.open !== false, cls: 'is-fonts' }, [ fontLibraryGroup( group ) ] );
		}
		if ( group.headings ) {
			return accordion( key, group.title, { open: group.open !== false, count: 6, cls: 'is-headings' }, [ headingsGroup( group ) ] );
		}
			if ( group.collapsible && state.tab === 'blocks' && ! state.query && state.blocksFilter === 'custom' && ! groupHasOverrides( group, activeView() ) ) {
				return null;
			}
			var fields = group.fields || [];
			var subs = ( group.groups || [] ).map( function ( child ) {
				return groupNode( child );
			} ).filter( Boolean );
			var buildBody = function () {
				var children = [];
				if ( group.note ) {
					children.push( el( 'p', { class: 'snn-gs-hint snn-gs-acc-note', text: group.note } ) );
				}
				if ( fields.length ) {
					children = children.concat( group.collapsible ? stateFields( key, fields ) : [ el( 'div', { class: 'snn-gs-grid' }, fields.map( fieldNode ) ) ] );
				}
				if ( group.views ) {
					children.push( viewsEditor() );
				}
				if ( group.dark ) {
					children.push( darkTools() );
				}
				return children.concat( subs );
			};
			if ( ! fields.length && ! group.views && ! group.dark && ! group.note ) {
				if ( ! subs.length && state.tab === 'blocks' && state.blocksFilter === 'custom' ) {
					return el( 'p', { class: 'snn-gs-hint', text: t.noCustomizedBlocks || 'No blocks have overrides on this view yet.' } );
				}
				return el( 'div', { class: 'snn-gs-acc-list' }, subs ); // "Blocks": its cards are the list.
			}
			var title = group.set && currentSet() ? t.styleSite.replace( '%s', currentSet().name ) : group.title;
			return accordion( key, title, {
				open: group.collapsible ? !! group.open : group.open !== false,
				tag: group.key && group.key.indexOf( '/' ) !== -1 ? group.key : null,
				count: fields.length || null,
				meta: setMeta( fields ),
				cls: group.collapsible ? 'is-card' : 'is-section',
			}, group.collapsible ? buildBody : buildBody() );
		}

	/**
	 * The quick tooltips (controls/tooltips.js): every control of the window gets a name and a description, shown after a
	 * tenth of a second, as in the block panel. A field: its label and its description (cfg.tips.fields, or its hint). Other
	 * controls: by selector (cfg.tips.controls). A title the window gave a control becomes its description, so no slow
	 * browser title is left.
	 */
	function tipify( root ) {
		var tips = cfg.tips || { fields: {}, controls: [] };
		var set = function ( node, name, text ) {
			if ( name || text ) {
				node.setAttribute( 'data-snn-tip-name', name || text );
				node.setAttribute( 'data-snn-tip-text', name ? text || '' : '' );
			}
			node.removeAttribute( 'title' );
		};
		root.querySelectorAll( '.snn-gs-field' ).forEach( function ( field ) {
			var control = field.querySelector( 'input, select, textarea' );
			var label = field.querySelector( 'label' );
			var key = control && control.id ? control.id.split( '-' ).pop() : '';
			var path = control && control.id ? control.id.replace( /^snn-gs-/, '' ) : '';
			var text = '';
			Object.keys( tips.fields ).forEach( function ( k ) {
				if ( path === k || path.slice( -k.length - 1 ) === '-' + k ) {
					text = tips.fields[ k ];
				}
			} );
			set( field, label ? label.textContent : key, text || field.getAttribute( 'title' ) || '' );
		} );
		( tips.controls || [] ).forEach( function ( c ) {
			root.querySelectorAll( c[ 0 ] ).forEach( function ( node ) {
				set( node, c[ 1 ] || node.textContent.trim(), c[ 2 ] || node.getAttribute( 'title' ) || '' );
			} );
		} );
		root.querySelectorAll( '[title]' ).forEach( function ( node ) {
			var title = node.getAttribute( 'title' );
			var name = node.getAttribute( 'aria-label' ) || node.textContent.trim();
			set( node, name && name !== title && name.length < 40 ? name : title, name && name !== title && name.length < 40 ? title : '' );
		} );
	}
	var tipQueued = 0;
	function watchTips( root ) {
		tipify( root );
		new MutationObserver( function () {
			tipQueued = tipQueued || window.requestAnimationFrame( function () {
				tipQueued = 0;
				tipify( root );
			} );
		} ).observe( root, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'title' ] } );
	}

	/** The Class Manager (class-manager.js), in the block editor only: the Classes page edits the editor's class store. */
	function classManager() {
		return inEditor() && window.snn && window.snn.classManager && window.snn.globalClasses ? window.snn.classManager : null;
	}

	/** The pages of the window: the schema's, and Classes where the Class Manager is loaded. */
	function tabs() {
		return classManager() ? schema.concat( [ { id: 'classes', label: t.classes || 'Classes' } ] ) : schema;
	}

		/** View switcher for per-screen block styles (+ Customized filter on Blocks tab for 100+ block scale). */
		function viewBar( tabId ) {
			var cur = activeView();
			var viewBtns = modalViews().map( function ( v ) {
				var has = viewHasOverrides( v.id );
				var txt = v.width ? v.label + ' (' + v.width + ')' : v.label;
				return el( 'button', {
					type: 'button',
					class: 'snn-gs-view-btn' + ( cur === v.id ? ' is-active' : '' ),
					'aria-pressed': cur === v.id ? 'true' : 'false',
					on: { click: function () {
						state.view = v.id;
						showTab( state.tab );
					} },
				}, [
					el( 'span', { text: txt } ),
					has ? el( 'span', { class: 'snn-gs-view-dot', 'aria-hidden': 'true' } ) : null,
				] );
			} );
			var row = [ el( 'div', { class: 'snn-gs-view-group', role: 'group', 'aria-label': t.view || 'Screen' }, viewBtns ) ];
			if ( tabId === 'blocks' ) {
				var f = state.blocksFilter || 'all';
				row.push( el( 'div', { class: 'snn-gs-filter-pills' }, [
					el( 'button', { type: 'button', class: 'snn-gs-pill' + ( f === 'all' ? ' is-active' : '' ), text: t.all || 'All', on: { click: function () { state.blocksFilter = 'all'; showTab( state.tab ); } } } ),
					el( 'button', { type: 'button', class: 'snn-gs-pill' + ( f === 'custom' ? ' is-active' : '' ), text: t.customized || 'Customized', on: { click: function () { state.blocksFilter = 'custom'; showTab( state.tab ); } } } ),
				] ) );
			}
			return el( 'div', { class: 'snn-gs-view-bar' }, row );
		}

	function renderPanel( tabId ) {
		if ( tabId === 'classes' && classManager() ) {
			var cm = el( 'div', { class: 'snn-gs-panel snn-gs-panel-classes', role: 'tabpanel', id: 'snn-gs-panel-classes', 'aria-labelledby': 'snn-gs-tab-classes', tabindex: '0' } );
			cm.appendChild( classManager().mount( state.query ) );
			return cm;
		}
		var tab = schema.filter( function ( item ) {
			return item.id === tabId;
		} )[ 0 ];
		var panel = el( 'div', {
			class: 'snn-gs-panel',
			role: 'tabpanel',
			id: 'snn-gs-panel-' + tabId,
			'aria-labelledby': 'snn-gs-tab-' + tabId,
			tabindex: '0',
		} );
		if ( tab.page && ! state.pageId ) {
			panel.appendChild( el( 'p', { class: 'snn-gs-hint', text: state.pageError ? t.pageLoadError : t.pageNone } ) );
			return panel;
		}
		if ( tab.palette ) {
			panel.appendChild( paletteEditor() );
		}
		if ( tab.variables ) {
			panel.appendChild( variablesEditor() );
		}
		if ( STYLE_TABS.indexOf( tabId ) !== -1 && ! state.query ) {
			var bar = styleBar();
			if ( bar ) {
				panel.appendChild( bar );
			}
				if ( tabId === 'global' || tabId === 'blocks' ) {
					panel.appendChild( viewBar( tabId ) );
				}
		}
		( tab.groups || [] ).forEach( function ( group ) {
			var node = groupNode( group, true );
			if ( node ) {
				panel.appendChild( node );
			}
		} );
		if ( tab.page ) {
			panel.appendChild( pageMore() );
		}
		return panel;
	}

	/* ------------------------------------------------------------------
	 * The style bar: the default style, the conditional styles, and the conditions of the one being edited
	 * ---------------------------------------------------------------- */

	var cond = cfg.conditions || { types: [], max: 30 };

	function condType( type ) {
		return cond.types.filter( function ( x ) {
			return x.value === type;
		} )[ 0 ] || { value: type, label: type };
	}

	/** Chooses the style the fields edit. The canvas then shows it, whatever its conditions say. */
	function chooseSet( id ) {
		if ( state.set === id ) {
			return;
		}
		state.set = id;
		refreshLook();
	}

	function newId() {
		return 's' + Math.random().toString( 36 ).slice( 2, 8 );
	}

	function freeName( base ) {
		var taken = state.draft.sets.map( function ( s ) {
			return s.name;
		} );
		var name = base;
		for ( var n = 2; taken.indexOf( name ) !== -1; n++ ) {
			name = base + ' ' + n;
		}
		return name;
	}

	function addSet( set ) {
		var id = newId();
		state.draft.sets.push( Object.assign( { name: freeName( t.styleNew ), on: true, conditions: [], blocks: {}, typography: { headings: {} }, fluid: {} }, set || {}, { id: id } ) );
		chooseSet( id );
		return id;
	}

	/**
	 * The style being edited is chosen in the header (styleSelect). A conditional style shows its name, switch and
	 * conditions here, as one accordion at the top of the tab.
	 */
	function styleBar() {
		var set = currentSet();
		var sets = state.draft.sets;
		if ( ! set ) {
			return null;
		}
		var name = el( 'input', { type: 'text', class: 'snn-gs-style-name', value: set.name, maxlength: 60, 'aria-label': t.styleName, on: {
			input: function ( event ) {
				set.name = event.target.value.trim() || t.styleNew;
				drawEditing();
			},
		} } );
		var onBox = el( 'input', { type: 'checkbox', checked: set.on ? true : null, on: { change: function ( event ) {
			set.on = event.target.checked;
			redrawTab();
		} } } );
		return accordion( 'style:' + set.id, t.styleSettings || 'Style settings', { open: true, cls: 'snn-gs-style is-set', meta: [ el( 'span', { class: 'snn-gs-acc-set', text: styleNote( set ) } ) ] }, [
			el( 'div', { class: 'snn-gs-style-row' }, [
				el( 'span', { class: 'snn-gs-style-label', text: t.styleName } ),
				name,
				el( 'label', { class: 'snn-gs-switch' }, [ onBox, el( 'span', { text: t.styleOn } ) ] ),
				el( 'button', { type: 'button', class: 'snn-gs-link', text: t.styleDuplicate, disabled: sets.length >= cond.max ? true : null, on: { click: function () {
					addSet( Object.assign( clone( set ), { name: freeName( t.styleCopy.replace( '%s', set.name ) ) } ) );
					showTab( state.tab );
				} } } ),
				el( 'button', { type: 'button', class: 'snn-gs-link is-danger', text: t.styleDelete, on: { click: function () {
					if ( window.confirm( t.styleDeleteAsk.replace( '%s', set.name ) ) ) {
						sets.splice( sets.indexOf( set ), 1 );
						chooseSet( '' );
						showTab( state.tab );
					}
				} } } ),
			] ),
			el( 'div', { class: 'snn-gs-style-row is-top' }, [
				el( 'span', { class: 'snn-gs-style-label', text: t.conditions } ),
				el( 'div', { class: 'snn-gs-conds' }, set.conditions.map( function ( c, i ) {
					return conditionRow( set, c, i );
				} ).concat( [ el( 'button', { type: 'button', class: 'snn-gs-link', text: '+ ' + t.condAdd, on: { click: function () {
					set.conditions.push( { exclude: false, type: set.conditions.length ? 'ids' : 'any', values: [], children: false } );
					redrawTab();
				} } } ) ] ) ),
			] ),
			el( 'p', { class: 'snn-gs-hint', text: t.styleHint } ),
		] );
	}

	/** The style being edited, in the header: the default, every conditional style, and a new one. */
	function styleSelect() {
		var sets = state.draft.sets;
		var known = state.pageId && state.matched;
		var select = el( 'select', { class: 'snn-gs-style-select', 'aria-label': t.styleEdit, on: { change: function ( event ) {
			var id = event.target.value;
			if ( id === '+' ) {
				addSet();
				showTab( state.tab );
				var input = overlay.querySelector( '.snn-gs-style-name' );
				if ( input ) {
					input.focus();
					input.select();
				}
				return;
			}
			chooseSet( id );
			showTab( state.tab );
			overlay.querySelector( '.snn-gs-style-select' ).focus();
		} } }, [ null ].concat( sets ).map( function ( st ) {
			var id = st ? st.id : '';
			var here = ! st || ( state.matched || [] ).indexOf( id ) !== -1;
			var label = st ? st.name : t.styleDefault;
			if ( st && ! st.on ) {
				label += ' (' + t.styleOff + ')';
			} else if ( st && known && here ) {
				label += ' ●';
			}
			return el( 'option', { value: id, text: label, selected: state.set === id ? true : null } );
		} ).concat( [ el( 'option', { value: '+', text: '+ ' + t.styleAdd, disabled: sets.length >= cond.max ? true : null } ) ] ) );
		return el( 'label', { class: 'snn-gs-style-pick' }, [ el( 'span', { text: t.editing } ), select ] );
	}

	/** One button per style, the default first. The one being edited is filled; a dot marks the styles this page has. */
	function stylePills() {
		return [ null ].concat( state.draft.sets ).map( function ( s ) {
			var id = s ? s.id : '';
			var on = state.set === id;
			var here = ! s || ( state.matched || [] ).indexOf( id ) !== -1;
			var known = state.pageId && state.matched;
			var off = s && ! s.on;
			return el( 'button', {
				type: 'button',
				class: 'snn-gs-style-pill' + ( on ? ' is-on' : '' ) + ( off ? ' is-off' : '' ),
				'data-style': id,
				'aria-pressed': on ? 'true' : 'false',
				title: off ? t.styleOffNote : known ? here ? t.styleHere : t.styleNotHereShort : null,
				on: { click: function () {
					if ( state.set !== id ) {
						chooseSet( id );
						showTab( state.tab );
						overlay.querySelector( '.snn-gs-style-pill.is-on' ).focus();
					}
				} },
			}, [
				known && here && ! off ? el( 'span', { class: 'snn-gs-style-dot', 'aria-hidden': 'true' } ) : null,
				el( 'span', { class: 'snn-gs-style-pill-name', text: s ? s.name : t.styleDefault } ),
				off ? el( 'span', { class: 'snn-gs-style-pill-off', text: t.styleOff } ) : null,
			] );
		} );
	}

	/** How many values the style sets on a tab. */
	function setCount( set, tabId ) {
		if ( tabId === 'typography' ) {
			return Object.keys( set.typography.headings ).filter( function ( tag ) {
				return set.typography.headings[ tag ];
			} ).length;
		}
		return Object.keys( set.blocks ).reduce( function ( n, key ) {
			var mine = ( key.indexOf( '/' ) !== -1 ? 'blocks' : 'global' ) === tabId;
			return n + ( mine ? Object.keys( set.blocks[ key ] || {} ).filter( function ( name ) {
				return set.blocks[ key ][ name ] !== '';
			} ).length : 0 );
		}, 0 );
	}

	/**
	 * What is being edited, said all the time: beside the title (and in the bar of Peek), and by the colour of the window,
	 * which changes while a conditional style is open. On the tabs every style shares, it says so. The tabs count the
	 * values the open style sets.
	 */
	function drawEditing() {
		var set = currentSet();
		var styled = STYLE_TABS.indexOf( state.tab ) !== -1;
		var page = state.tab === 'page';
		var title = '';
		if ( page ) {
			try {
				title = window.wp.data.select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '';
			} catch ( error ) {
				title = '';
			}
		}
		overlay.classList.toggle( 'is-style', !! set && styled );
		Array.prototype.forEach.call( overlay.querySelectorAll( '.snn-gs-editing' ), function ( chip ) {
			chip.innerHTML = '';
			if ( state.query && chip.closest( '.snn-gs-head' ) ) {
				chip.appendChild( document.createTextNode( t.findResults || 'Results in all tabs' ) );
			} else if ( styled && chip.closest( '.snn-gs-head' ) ) {
				chip.appendChild( styleSelect() );
			} else if ( styled ) {
				chip.appendChild( document.createTextNode( t.editing + ' ' ) );
				chip.appendChild( el( 'strong', { text: set ? set.name : t.styleDefault } ) );
			} else if ( page ) {
				chip.appendChild( document.createTextNode( t.editingPage + ( title ? ' ' : '' ) ) );
				chip.appendChild( el( 'strong', { text: title } ) );
			} else {
				chip.appendChild( document.createTextNode( t.editingShared ) );
			}
		} );
		STYLE_TABS.forEach( function ( id ) {
			var tab = overlay.querySelector( '#snn-gs-tab-' + id );
			var n = set ? setCount( set, id ) : 0;
			var badge = tab && tab.querySelector( '.snn-gs-tab-count' );
			if ( badge && ! n ) {
				badge.remove();
			} else if ( tab && n ) {
				if ( ! badge ) {
					badge = tab.appendChild( el( 'span', { class: 'snn-gs-tab-count' } ) );
				}
				badge.textContent = String( n );
				badge.title = t.styleCount.replace( '%1$s', set.name ).replace( '%2$d', n );
			}
		} );
	}

	/** Whether the style applies to the page open in the editor, in words. */
	function styleNote( set ) {
		if ( ! set.on ) {
			return t.styleOffNote;
		}
		if ( ! set.conditions.length ) {
			return t.styleNoPlace;
		}
		if ( ! state.pageId || ! state.matched ) {
			return '';
		}
		return state.matched.indexOf( set.id ) !== -1 ? t.styleHere : t.styleNotHere;
	}

	function conditionRow( set, c, i ) {
		var type = condType( c.type );
		var value = null;
		if ( type.options ) {
			value = el( 'div', { class: 'snn-gs-cond-options' }, type.options.map( function ( o ) {
				return el( 'label', { class: 'snn-gs-check' }, [
					el( 'input', { type: 'checkbox', checked: c.values.indexOf( o.value ) !== -1 ? true : null, on: { change: function ( event ) {
						c.values = event.target.checked ? c.values.concat( [ o.value ] ) : c.values.filter( function ( v ) {
							return v !== o.value;
						} );
						redrawTab();
					} } } ),
					el( 'span', { text: o.label } ),
				] );
			} ).concat( c.values.length ? [] : [ el( 'span', { class: 'snn-gs-hint', text: type.all } ) ] ) );
		} else if ( type.search ) {
			value = conditionSearch( c, type );
		}
		return el( 'div', { class: 'snn-gs-cond' + ( c.exclude ? ' is-exclude' : '' ) }, [
			el( 'select', { 'aria-label': t.condInclude + ' / ' + t.condExclude, on: { change: function ( event ) {
				c.exclude = event.target.value === '1';
				redrawTab();
			} } }, [ el( 'option', { value: '', text: t.condInclude } ), el( 'option', { value: '1', text: t.condExclude, selected: c.exclude ? true : null } ) ] ),
			el( 'select', { 'aria-label': t.conditions, on: { change: function ( event ) {
				c.type = event.target.value;
				c.values = [];
				c.children = false;
				redrawTab();
			} } }, cond.types.map( function ( x ) {
				return el( 'option', { value: x.value, text: x.label, selected: x.value === c.type ? true : null } );
			} ) ),
			value || el( 'span' ),
			removeButton( type.label, function () {
				set.conditions.splice( i, 1 );
				redrawTab();
			} ),
		] );
	}

	/** Pages or terms: the chosen ones as chips, a field that searches for more, and whether their children count too. */
	var condLabels = {};
	function conditionSearch( c, type ) {
		var results = el( 'div', { class: 'snn-gs-font-results', role: 'listbox', hidden: true } );
		var timer = null;
		var asked = 0;
		function ask( query ) {
			return api( { url: cond.searchUrl + ( cond.searchUrl.indexOf( '?' ) === -1 ? '?' : '&' ) + 'kind=' + type.search + query, method: 'GET' } );
		}
		var missing = c.values.filter( function ( v ) {
			return condLabels[ type.search + v ] === undefined;
		} );
		if ( missing.length ) {
			missing.forEach( function ( v ) {
				condLabels[ type.search + v ] = v;
			} );
			ask( '&include=' + encodeURIComponent( missing.join( ',' ) ) ).then( function ( list ) {
				list.forEach( function ( item ) {
					condLabels[ type.search + item.value ] = item.label;
				} );
				if ( state && overlay ) {
					redrawTab();
				}
			} ).catch( function () {} );
		}
		function search() {
			var now = ++asked;
			ask( '&q=' + encodeURIComponent( input.value.trim() ) ).then( function ( list ) {
				if ( now !== asked || document.activeElement !== input ) {
					return;
				}
				results.innerHTML = '';
				list.filter( function ( item ) {
					return c.values.indexOf( item.value ) === -1;
				} ).forEach( function ( item ) {
					results.appendChild( el( 'div', { class: 'snn-gs-font-result', role: 'option', on: { mousedown: function ( event ) {
						event.preventDefault();
						pick( item );
					} } }, [ el( 'span', { text: item.label } ), el( 'span', { class: 'snn-gs-row-meta', text: item.hint } ) ] ) );
					results.lastChild.snnItem = item;
				} );
				if ( ! results.children.length ) {
					results.appendChild( el( 'p', { class: 'snn-gs-hint snn-gs-empty', text: t.noMatch } ) );
				}
				results.hidden = false;
			} ).catch( function () {} );
		}
		function pick( item ) {
			condLabels[ type.search + item.value ] = item.label;
			c.values = c.values.concat( [ item.value ] );
			redrawTab();
		}
		var input = el( 'input', { type: 'text', class: 'snn-gs-cond-search', placeholder: t.condSearch, 'aria-label': type.label + ': ' + t.condSearch, autocomplete: 'off', on: {
			focus: search,
			input: function () {
				window.clearTimeout( timer );
				timer = window.setTimeout( search, 200 );
			},
			blur: function () {
				asked++;
				results.hidden = true;
			},
			keydown: function ( event ) {
				var items = Array.prototype.slice.call( results.querySelectorAll( '[role=option]' ) );
				var at = items.indexOf( results.querySelector( '.is-active' ) );
				if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
					event.preventDefault();
					var next = items[ Math.max( 0, Math.min( items.length - 1, at + ( event.key === 'ArrowDown' ? 1 : -1 ) ) ) ];
					if ( next ) {
						items.forEach( function ( x ) {
							x.classList.toggle( 'is-active', x === next );
						} );
						next.scrollIntoView( { block: 'nearest' } );
					}
				} else if ( event.key === 'Enter' ) {
					event.preventDefault();
					if ( ! results.hidden && items.length ) {
						pick( items[ Math.max( 0, at ) ].snnItem );
					}
				} else if ( event.key === 'Escape' && ! results.hidden ) {
					event.stopPropagation();
					results.hidden = true;
				}
			},
		} } );
		return el( 'div', { class: 'snn-gs-cond-values' }, c.values.map( function ( v ) {
			return el( 'span', { class: 'snn-gs-cond-chip' }, [
				el( 'span', { text: condLabels[ type.search + v ] } ),
				el( 'button', { type: 'button', text: '×', title: t.remove, 'aria-label': t.remove + ' ' + condLabels[ type.search + v ], on: { click: function () {
					c.values = c.values.filter( function ( x ) {
						return x !== v;
					} );
					redrawTab();
				} } } ),
			] );
		} ).concat( [
			el( 'div', { class: 'snn-gs-font-search' }, [ input, results ] ),
			c.values.length ? el( 'label', { class: 'snn-gs-check' }, [
				el( 'input', { type: 'checkbox', checked: c.children ? true : null, on: { change: function ( event ) {
					c.children = event.target.checked;
				} } } ),
				el( 'span', { text: type.children } ),
			] ) : el( 'span', { class: 'snn-gs-hint', text: t.condNeeds } ),
		] ) );
	}

	/** Under the page's fields: the styles that apply to it, a new one for it, and the page's own CSS. */
	function pageMore() {
		var on = ( state.matched || [] ).map( function ( id ) {
			return state.draft.sets.filter( function ( s ) {
				return s.id === id;
			} )[ 0 ];
		} ).filter( Boolean );
		function open( id ) {
			chooseSet( id );
			showTab( 'global' );
		}
		return el( 'section', { class: 'snn-gs-group snn-gs-page-more' }, [
			el( 'h3', { class: 'snn-gs-group-title', text: t.pageMore } ),
			el( 'div', { class: 'snn-gs-page-links' }, [
				el( 'span', { class: 'snn-gs-style-label', text: t.pageStylesOn + ':' } ),
				el( 'button', { type: 'button', class: 'snn-gs-link', text: t.styleDefault, on: { click: function () {
					open( '' );
				} } } ),
			].concat( on.map( function ( set ) {
				return el( 'button', { type: 'button', class: 'snn-gs-link', text: set.name, on: { click: function () {
					open( set.id );
				} } } );
			} ) ) ),
			el( 'p', { class: 'snn-gs-hint', text: t.pageStyleHint } ),
			el( 'div', { class: 'snn-gs-page-links' }, [
				el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-small', text: '+ ' + t.pageStyleNew, disabled: state.draft.sets.length >= cond.max ? true : null, on: { click: function () {
					var title = '';
					try {
						title = window.wp.data.select( 'core/editor' ).getEditedPostAttribute( 'title' );
					} catch ( error ) {
						title = '';
					}
					addSet( { name: freeName( String( title || '' ).slice( 0, 50 ) || t.styleNew ), conditions: [ { exclude: false, type: 'ids', values: [ state.pageId ], children: false } ] } );
					showTab( 'global' );
				} } } ),
				window.snn && window.snn.cssDrawer ? el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-small', text: t.pageCss, on: { click: function () {
					requestClose();
					if ( ! overlay ) {
						window.snn.cssDrawer.open( 'page' );
					}
				} } } ) : null,
			] ),
		] );
	}

	/** The canvas takes the style that is open in the window (or lets it go). */
	function refreshLook() {
		if ( ! inEditor() ) {
			return;
		}
		if ( state && state.entity || ! state ) {
			watchTick();
		} else {
			live.last = '';
		}
	}

	function noteMatched( data ) {
		if ( ! state || ! data || ! data.matched ) {
			return;
		}
		var was = JSON.stringify( state.matched );
		state.matched = data.matched;
		var note = overlay && overlay.querySelector( '.snn-gs-style-note' );
		if ( note && currentSet() ) {
			note.textContent = styleNote( currentSet() );
		}
		if ( was === JSON.stringify( data.matched ) ) {
			return;
		}
		if ( state.tab === 'page' ) {
			redrawTab();
			return;
		}
		// The dots of the style buttons, without touching the field being typed in.
		var pills = overlay && overlay.querySelector( '.snn-gs-style-pills' );
		if ( pills ) {
			var held = pills.contains( document.activeElement ) ? document.activeElement.getAttribute( 'data-style' ) : null;
			Array.prototype.forEach.call( pills.querySelectorAll( '.snn-gs-style-pill' ), function ( old ) {
				old.remove();
			} );
			stylePills().reverse().forEach( function ( pill ) {
				pills.insertBefore( pill, pills.firstChild );
				if ( held !== null && pill.getAttribute( 'data-style' ) === held ) {
					pill.focus();
				}
			} );
		}
	}

	/* ------------------------------------------------------------------
	 * Fonts: install and remove (saved at once)
	 * ---------------------------------------------------------------- */

	function applyFonts( fonts, message ) {
		state.draft.fonts = clone( fonts );
		state.saved.fonts = clone( fonts );
		showTab( state.tab );
		setStatus( message, 'ok' );
	}

	function removeFont( slug ) {
		setStatus( t.loading, '' );
		api( { url: cfg.restUrl + '/fonts/' + encodeURIComponent( slug ), method: 'DELETE' } ).then( function ( response ) {
			applyFonts( response.values.fonts, t.fontRemoved );
		} ).catch( function ( error ) {
			setStatus( ( error && error.message ) || t.error, 'error' );
		} );
	}

	/* ------------------------------------------------------------------
	 * Modal
	 * ---------------------------------------------------------------- */

	function setStatus( text, kind, withReload ) {
		var node = overlay && overlay.querySelector( '.snn-gs-status' );
		if ( ! node ) {
			return;
		}
		node.textContent = text || '';
		node.className = 'snn-gs-status' + ( kind ? ' is-' + kind : '' );
		if ( withReload ) {
			node.appendChild( document.createTextNode( ' ' ) );
			node.appendChild( el( 'button', {
				type: 'button',
				class: 'snn-gs-link',
				text: t.reload,
				on: { click: reloadEditor },
			} ) );
		}
	}

	/* ------------------------------------------------------------------
	 * Search every tab: the menu's search box shows, from every tab, the fields, rows and cards that match
	 * ---------------------------------------------------------------- */

	function matchText( text ) {
		return ! state.query || String( text || '' ).toLowerCase().indexOf( state.query ) !== -1;
	}

	function clearFind() {
		if ( state && state.query ) {
			state.query = '';
			var box = overlay.querySelector( '.snn-gs-find-input' );
			if ( box ) {
				box.value = '';
			}
			overlay.classList.remove( 'is-finding' );
		}
	}

	var findTimer = null;
	function find( text ) {
		window.clearTimeout( findTimer );
		findTimer = window.setTimeout( function () {
			state.query = String( text || '' ).trim().toLowerCase();
			overlay.classList.toggle( 'is-finding', !! state.query );
			showTab( state.tab );
			overlay.querySelector( '.snn-gs-body' ).scrollTop = 0;
		}, 120 );
	}

	/** The words of one item: its text and the values of its fields (a variable's name, a colour's hex). */
	function itemText( node ) {
		var words = node.textContent;
		node.querySelectorAll( 'input, select' ).forEach( function ( input ) {
			words += ' ' + ( input.tagName === 'SELECT' ? ( input.options[ input.selectedIndex ] || {} ).text || '' : input.value || '' );
		} );
		return words;
	}

	/** Hides what does not match in one tab's panel; returns how many matches it kept. */
	function filterPanel( panel ) {
		var hits = 0;
		panel.querySelectorAll( '.snn-gs-acc' ).forEach( function ( acc ) {
			if ( matchText( acc.querySelector( '.snn-gs-acc-title' ).textContent ) ) {
				acc.classList.add( 'is-hit' );
			}
		} );
		panel.querySelectorAll( '.snn-gs-field, .snn-gs-var:not(.snn-gs-list-head), .snn-gs-heading-row, .snn-cm-item' ).forEach( function ( item ) {
			var keep = matchText( itemText( item ) ) || !! item.closest( '.snn-gs-acc.is-hit' );
			item.hidden = ! keep;
			hits += keep ? 1 : 0;
		} );
		// A category line stays only with a row under it.
		panel.querySelectorAll( '.snn-gs-var-group' ).forEach( function ( line ) {
			var next = line.nextElementSibling;
			var any = false;
			while ( next && ! next.classList.contains( 'snn-gs-var-group' ) ) {
				any = any || ( ! next.hidden && next.classList.contains( 'snn-gs-var' ) );
				next = next.nextElementSibling;
			}
			line.hidden = ! any;
		} );
		panel.querySelectorAll( '.snn-gs-acc' ).forEach( function ( acc ) {
			var shown = acc.classList.contains( 'is-hit' ) || !! acc.querySelector( '.snn-gs-field:not([hidden]), .snn-gs-var:not([hidden]), .snn-gs-heading-row:not([hidden])' );
			acc.hidden = ! shown;
			hits += ! shown || acc.querySelector( '.snn-gs-field, .snn-gs-var' ) ? 0 : 1;
		} );
		panel.querySelectorAll( '.snn-cm-group' ).forEach( function ( line ) {
			var next = line.nextElementSibling;
			var any = false;
			while ( next && ! next.classList.contains( 'snn-cm-group' ) ) {
				any = any || ( ! next.hidden && next.classList.contains( 'snn-cm-item' ) );
				next = next.nextElementSibling;
			}
			line.hidden = ! any;
		} );
		panel.querySelectorAll( '.snn-gs-vars-bar, .snn-gs-var-add, .snn-gs-scale, .snn-gs-style, .snn-gs-page-more, .snn-cm-tools, .snn-cm-add, .snn-cm-listhead' ).forEach( function ( node ) {
			node.hidden = true;
		} );
		return hits;
	}

	/** Every tab's matches, one after the other under the tab's name; the menu dims the tabs without one. */
	function renderFind( body ) {
		var own = state.tab;
		var any = false;
		tabs().forEach( function ( tab ) {
			state.tab = tab.id;
			var panel = null;
			var hits = 0;
			try {
				panel = renderPanel( tab.id );
				hits = filterPanel( panel );
			} catch ( error ) {
				hits = 0;
			}
			var button = overlay.querySelector( '#snn-gs-tab-' + tab.id );
			if ( button ) {
				button.classList.toggle( 'is-dim', ! hits );
			}
			if ( hits ) {
				any = true;
				body.appendChild( el( 'div', { class: 'snn-gs-find-head' }, [
					el( 'strong', { text: tab.label } ),
					el( 'button', { type: 'button', class: 'snn-gs-link', text: t.findOpen || 'Open tab', on: { click: function () {
						clearFind();
						showTab( tab.id );
					} } } ),
				] ) );
				body.appendChild( panel );
			}
		} );
		state.tab = own;
		if ( ! any ) {
			body.appendChild( el( 'p', { class: 'snn-gs-hint snn-gs-empty', text: ( t.findNone || 'Nothing in any tab matches “%s”.' ).replace( '%s', state.query ) } ) );
		}
	}

	function showTab( id ) {
		state.tab = id;
		closePicker();
		var bar = overlay.querySelector( '.snn-gs-tabs' );
		Array.prototype.forEach.call( bar.children, function ( button ) {
			var on = button.id === 'snn-gs-tab-' + id;
			button.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			button.tabIndex = on ? 0 : -1;
			// On a phone the tabs are a strip that scrolls sideways: the chosen one comes into view.
			var nav = button.closest( '.snn-gs-nav' );
			if ( on && nav && nav.scrollWidth > nav.clientWidth + 1 ) {
				var r = button.getBoundingClientRect();
				var n = nav.getBoundingClientRect();
				if ( r.left < n.left || r.right > n.right ) {
					nav.scrollLeft += r.left < n.left ? r.left - n.left - 24 : r.right - n.right + 24;
				}
			}
		} );
		var body = overlay.querySelector( '.snn-gs-body' );
		body.innerHTML = '';
		if ( state.query ) {
			renderFind( body );
		} else {
			body.appendChild( renderPanel( id ) );
		}
		// Reset puts the global values back, not the page styles or the classes: it is not offered on their tabs.
		var tab = schema.filter( function ( item ) {
			return item.id === id;
		} )[ 0 ];
		if ( ! state.query ) {
			overlay.querySelectorAll( '.snn-gs-tab.is-dim' ).forEach( function ( b ) {
				b.classList.remove( 'is-dim' );
			} );
		}
		drawEditing();
		overlay.querySelector( '.snn-gs-reset' ).hidden = ! tab || !! tab.page || ( !! currentSet() && STYLE_TABS.indexOf( id ) !== -1 );
	}

	/** The tab strip on a phone: a fade on the side that has more tabs, so a cut-off tab reads as "scroll for more". */
	function edgeTabs() {
		var nav = overlay && overlay.querySelector( '.snn-gs-nav' );
		if ( ! nav ) {
			return;
		}
		var more = nav.scrollWidth > nav.clientWidth + 1;
		nav.classList.toggle( 'has-more-end', more && nav.scrollLeft + nav.clientWidth < nav.scrollWidth - 2 );
		nav.classList.toggle( 'has-more-start', more && nav.scrollLeft > 2 );
	}

	function renderTabs() {
		var bar = overlay.querySelector( '.snn-gs-tabs' );
		var nav = overlay.querySelector( '.snn-gs-nav' );
		if ( nav && ! nav.dataset.edges ) {
			nav.dataset.edges = '1';
			nav.addEventListener( 'scroll', edgeTabs, { passive: true } );
			window.addEventListener( 'resize', edgeTabs );
		}
		window.setTimeout( edgeTabs, 50 );
		bar.innerHTML = '';
		tabs().forEach( function ( tab ) {
			bar.appendChild( el( 'button', {
				type: 'button',
				role: 'tab',
				id: 'snn-gs-tab-' + tab.id,
				class: 'snn-gs-tab' + ( tab.id === 'colors' ? ' is-split' : '' ),
				'aria-controls': 'snn-gs-panel-' + tab.id,
				text: tab.label,
				on: { click: function () {
					clearFind();
					showTab( tab.id );
				} },
			} ) );
		} );
	}

	/* ------------------------------------------------------------------
	 * Live: the editor follows the values without a reload
	 * ---------------------------------------------------------------- */

	/*
	 * The server builds, from a set of values, what the editor shows (live() in global-styles.php): the design stylesheet,
	 * the page styles of this post, the V picker's variables, the view widths and the font weights. applyLive() swaps them
	 * in: the stylesheet text in every document that has it (the canvas iframe and the page), the page styles in the
	 * editor settings, and the shared lists in place (every script holds the same array and objects, so the panel's
	 * pickers, the view buttons and the font weights read the new ones at their next draw).
	 *
	 * While the modal is open, its draft is previewed the same way (previewTick), so Peek shows the page as it would be.
	 * Cancel puts the saved look back; Save makes the draft the new saved look.
	 */
	var live = { last: '', timer: null, loop: null, saved: null, busy: false };

	// The documents that show the page: the canvas iframe. The editor's own page is left alone, so the base size never
	// scales the WordPress interface. Without an iframe (an old canvas), the canvas is the page itself.
	function liveDocs() {
		var frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		try {
			if ( frame && frame.contentDocument ) {
				return [ frame.contentDocument ];
			}
		} catch ( error ) {
			return [];
		}
		return frame ? [] : [ document ];
	}

	function replaceInPlace( target, source ) {
		if ( ! target || ! source ) {
			return;
		}
		if ( Array.isArray( target ) ) {
			target.splice.apply( target, [ 0, target.length ].concat( source ) );
			return;
		}
		Object.keys( target ).forEach( function ( key ) {
			delete target[ key ];
		} );
		Object.assign( target, source );
	}

	function applyLive( data, withData ) {
		if ( ! data || ! inEditor() ) {
			return;
		}
		liveDocs().forEach( function ( doc ) {
			var sheet = doc.getElementById( 'snn-global-inline-css' );
			if ( sheet && typeof data.css === 'string' ) {
				sheet.textContent = data.css;
			}
			var root = doc.getElementById( 'snn-root-size' );
			if ( root ) {
				root.textContent = data.rootSize ? 'html{font-size:' + data.rootSize + '}' : '';
			}
		} );
		// The page styles: a style of the editor settings (page-styles.php editor_styles()), replaced.
		try {
			var be = window.wp.data.select( 'core/block-editor' );
			var styles = ( be.getSettings().styles || [] ).filter( function ( style ) {
				return style.__unstableType !== 'snn-page-styles';
			} );
			if ( data.pageCss ) {
				styles.push( { css: data.pageCss, __unstableType: 'snn-page-styles', isGlobalStyles: false } );
			}
			window.wp.data.dispatch( 'core/block-editor' ).updateSettings( { styles: styles } );
		} catch ( error ) {
			// No block editor store here (the Site Editor home): the stylesheet alone.
		}
		if ( ! withData || ! window.snn || ! window.snn.data ) {
			return;
		}
		var d = window.snn.data;
		replaceInPlace( d.controls && d.controls.variables, data.variables );
		replaceInPlace( d.breakpoints, data.breakpoints );
		replaceInPlace( d.viewNames, data.viewNames );
		window.dispatchEvent( new window.CustomEvent( 'snn-views' ) );
		replaceInPlace( d.fontWeights, data.fontWeights );
		// What the block panel shows in its empty fields (panel/view.js globalLayer).
		replaceInPlace( d.globalBlocks, data.blocks );
		replaceInPlace( d.globalHeadings, data.headings );
		if ( window.snn.starters ) {
			window.snn.starters.refresh( data.blocks );
		}
		// The panel draws again with the new lists: select the selected block once more.
		try {
			var id = window.wp.data.select( 'core/block-editor' ).getSelectedBlockClientId();
			if ( id ) {
				window.wp.data.dispatch( 'core/block-editor' ).selectBlock( id );
			}
		} catch ( error ) {
			// Nothing selected.
		}
	}

	/* The editor switches that apply at once: the top toolbar and full screen (preferences). */
	function applySwitches( editor ) {
		if ( ! editor || ! window.wp || ! window.wp.data ) {
			return;
		}
		try {
			var prefs = window.wp.data.dispatch( 'core/preferences' );
			prefs.set( 'core', 'fixedToolbar', !! editor.enable_top_toolbar );
			if ( editor.disable_fullscreen ) {
				prefs.set( 'core/edit-post', 'fullscreenMode', false );
			}
		} catch ( error ) {
			// No preferences store.
		}
	}

	/**
	 * Colours and variables on the page while they are dragged or typed: their values are written to the canvas here, at the
	 * next frame, over the stylesheet. The server's stylesheet (previewTick) follows and takes this away again.
	 */
	var quick = { last: '', frame: 0 };
	function quickVars() {
		quick.frame = 0;
		if ( ! state || ! state.draft || ! inEditor() ) {
			return;
		}
		var draft = state.draft;
		var key = JSON.stringify( [ draft.colors, draft.variables, draft.dark_mode ] );
		if ( key === quick.last ) {
			return;
		}
		quick.last = key;
		var write = function ( dark ) {
			return draft.colors.map( function ( c ) {
				var own = dark ? c.dark : c.color;
				var all = own ? shadesOf( c, dark ) : {};
				return own ? '--' + c.slug + ':' + own + ';' + Object.keys( all ).map( function ( step ) {
					return '--' + c.slug + '-' + step + ':' + all[ step ] + ';';
				} ).join( '' ) : '';
			} ).join( '' );
		};
		var vars = draft.variables.map( function ( v ) {
			return VAR_NAME_RE.test( v.name ) && cssValueOk( v.value ) ? '--' + v.name + ':' + v.value + ';' : '';
		} ).join( '' );
		var css = ':root:root{' + write( false ) + vars + '}' + ( draft.dark_mode && draft.dark_mode !== 'off' ? ':root:root[data-snn-theme=dark]{' + write( true ) + '}' : '' );
		liveDocs().forEach( function ( doc ) {
			var node = doc.getElementById( 'snn-live-vars' );
			if ( ! node && doc.head ) {
				node = doc.createElement( 'style' );
				node.id = 'snn-live-vars';
				doc.head.appendChild( node );
			}
			if ( node ) {
				node.textContent = css;
			}
		} );
	}
	function quickClear() {
		liveDocs().forEach( function ( doc ) {
			var node = doc.getElementById( 'snn-live-vars' );
			if ( node ) {
				node.parentNode.removeChild( node );
			}
		} );
	}
	[ 'input', 'change', 'click' ].forEach( function ( name ) {
		document.addEventListener( name, function ( event ) {
			if ( overlay && overlay.contains( event.target ) && ! quick.frame ) {
				quick.frame = window.requestAnimationFrame( quickVars );
			}
		} );
	} );

	function draftKey() {
		return state && state.draft ? JSON.stringify( [ globalValues( state.draft ), state.pageId ? pageValues( state.draft.page ) : null ] ) : '';
	}

	function preview( values, page ) {
		var data = { values: values, post: state && state.pageId ? state.pageId : 0, set: ( state && state.set ) || '' };
		if ( page ) {
			data.page = page;
		}
		return api( { url: cfg.restUrl + '/preview', method: 'POST', data: data } );
	}

	// Every 120 ms while the modal is open: a changed draft is sent for a preview, one request at a time.
	function previewTick() {
		if ( ! state || ! state.draft || live.busy ) {
			return;
		}
		var key = draftKey();
		if ( key === live.last ) {
			return;
		}
		live.last = key;
		live.busy = true;
		preview( globalValues( state.draft ), state.pageId ? pageValues( state.draft.page ) : null ).then( function ( data ) {
			live.busy = false;
			if ( state && key === live.last && key === draftKey() ) {
				applyLive( data, false );
				quickClear();
				noteMatched( data );
			}
		} ).catch( function () {
			live.busy = false;
		} );
	}

	function startPreview() {
		if ( ! inEditor() ) {
			return;
		}
		live.last = draftKey(); // The saved look is on the page already.
		live.saved = null;
		quick.last = JSON.stringify( [ state.draft.colors, state.draft.variables, state.draft.dark_mode ] );
		window.clearInterval( live.loop );
		live.loop = window.setInterval( previewTick, 120 );
	}

	// Closing: stop previewing. Without a save the saved look comes back (the draft may have been previewed).
	function stopPreview( saved ) {
		if ( state ) {
			saved = saved && ! state.set;
			state.set = '';
		}
		window.clearInterval( live.loop );
		live.loop = null;
		darkCanvas = false;
		paintTheme();
		window.setTimeout( quickClear, saved ? 1500 : 0 );
		if ( ! inEditor() || ! state || ! state.saved ) {
			return;
		}
		if ( ! saved && live.last !== JSON.stringify( [ globalValues( state.saved ), state.pageId ? pageValues( state.saved.page ) : null ] ) ) {
			preview( globalValues( state.saved ), state.pageId ? pageValues( state.saved.page ) : null ).then( function ( data ) {
				applyLive( data, false );
			} );
		}
	}

	/* Peek: the modal steps aside so the page shows, with the draft drawn on it. */
	function togglePeek() {
		if ( ! overlay ) {
			return;
		}
		var on = ! overlay.classList.contains( 'is-peek' );
		overlay.classList.toggle( 'is-peek', on );
		var button = overlay.querySelector( '.snn-gs-peek' );
		if ( button ) {
			button.textContent = on ? t.peekBack : t.peek;
			button.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		}
	}

	/* ------------------------------------------------------------------
	 * One Save: in the block editor the values are edits of the editor's own records
	 * ---------------------------------------------------------------- */

	/*
	 * In the block editor the modal does not save. The global values are an edit of the core root/site entity (the site
	 * setting snn_global_styles, global-styles.php register_setting()) and the page styles an edit of the post's meta
	 * (_snn_page_styles). The editor's Save stores them with the post, in its "Are you ready to save?" list when the site
	 * changed. Done keeps the edits, Cancel puts back what the modal found, and undo / redo work as for any edit.
	 * Without access to the site setting (no manage_options) and on wp-admin screens, the modal keeps its own Save.
	 *
	 * The canvas follows the edits (watchEntity): any change of the edited values, from the modal, undo, redo, a restore,
	 * is previewed (live() on the server) and drawn. WordPress autosave saves the post only, and publishing site-wide
	 * styles on its own would change the live site, so unsaved global edits are kept in this browser instead (as core
	 * keeps a local backup of the post) and offered back when the editor opens again.
	 */
	function siteValues() {
		try {
			var record = window.wp.data.select( 'core' ).getEditedEntityRecord( 'root', 'site' );
			var v = record && record.snn_global_styles;
			return v && typeof v === 'object' && ! Array.isArray( v ) ? v : null;
		} catch ( error ) {
			return null;
		}
	}

	function savedSiteValues() {
		try {
			var record = window.wp.data.select( 'core' ).getEntityRecord( 'root', 'site' );
			return record && record.snn_global_styles ? record.snn_global_styles : null;
		} catch ( error ) {
			return null;
		}
	}

	function postPageStyles() {
		try {
			var meta = window.wp.data.select( 'core/editor' ).getEditedPostAttribute( 'meta' );
			if ( ! meta || ! Object.prototype.hasOwnProperty.call( meta, '_snn_page_styles' ) ) {
				return null; // Not registered for this post type: the page styles use their own route.
			}
			var v = meta._snn_page_styles;
			// No page styles yet comes back as an empty list (PHP's empty array): the same as an empty object.
			return v && typeof v === 'object' && ! Array.isArray( v ) ? v : {};
		} catch ( error ) {
			return null;
		}
	}

	function siteEdited() {
		try {
			var edits = window.wp.data.select( 'core' ).getEntityRecordEdits( 'root', 'site' );
			return !! ( edits && edits.snn_global_styles !== undefined );
		} catch ( error ) {
			return false;
		}
	}

	function pageEdited() {
		try {
			var edits = window.wp.data.select( 'core/editor' ).getPostEdits();
			return !! ( edits && edits.meta && edits.meta._snn_page_styles !== undefined );
		} catch ( error ) {
			return false;
		}
	}

	function editSite( values ) {
		window.wp.data.dispatch( 'core' ).editEntityRecord( 'root', 'site', undefined, { snn_global_styles: values } );
	}

	function editPage( values ) {
		window.wp.data.dispatch( 'core/editor' ).editPost( { meta: { _snn_page_styles: values } } );
	}

	/** A key of some values that does not depend on the order of their keys (the store can return an equal object). */
	function valueKey( value ) {
		return JSON.stringify( value, function ( key, v ) {
			if ( ! v || typeof v !== 'object' || Array.isArray( v ) ) {
				return v;
			}
			return Object.keys( v ).sort().reduce( function ( out, k ) {
				out[ k ] = v[ k ];
				return out;
			}, {} );
		} );
	}

	function siteKeyNow() {
		var values = siteValues();
		return values ? valueKey( prepare( values ) ) : null;
	}

	function pageKeyNow() {
		return valueKey( pageValues( postPageStyles() ) );
	}

	/** Draws the open tab again, with the scroll and the focused field (and its cursor) where they were. */
	function redrawTab() {
		if ( state.tab === 'classes' && ! state.query ) {
			return; // The Class Manager follows its own store.
		}
		var body = overlay.querySelector( '.snn-gs-body' );
		var list = function () {
			return Array.prototype.slice.call( body.querySelectorAll( 'input, select, button' ) );
		};
		var active = document.activeElement;
		var at = list().indexOf( active );
		var top = body.scrollTop;
		var caret = null;
		try {
			caret = at !== -1 ? active.selectionStart : null;
		} catch ( error ) {
			caret = null;
		}
		showTab( state.tab );
		body.scrollTop = top;
		var next = at !== -1 ? list()[ at ] : null;
		if ( next ) {
			next.focus( { preventScroll: true } );
			if ( typeof caret === 'number' ) {
				try {
					next.setSelectionRange( caret, caret );
				} catch ( error ) {
					// Not a text field.
				}
			}
		}
	}

	/**
	 * Undo, redo or a save changed the stored values while the modal is open: the draft takes them and the tab is drawn
	 * again. Without this the fields keep the undone value and the next edit writes it back.
	 */
	function followStore() {
		var changed = false;
		var siteKey = siteKeyNow();
		if ( siteKey !== null && siteKey !== state.storeSite ) {
			var keep = { fonts: state.draft.fonts, page: state.draft.page }; // Fonts are saved when installed: undo does not remove them.
			state.storeSite = siteKey;
			state.draft = prepare( siteValues() );
			state.draft.fonts = keep.fonts;
			state.draft.page = keep.page;
			if ( state.set && ! currentSet() ) {
				state.set = ''; // The undone step had made this style.
			}
			state.syncSite = JSON.stringify( globalValues( state.draft ) );
			changed = true;
		}
		if ( state.pageId && state.pageMeta ) {
			var pageKey = pageKeyNow();
			if ( pageKey !== state.storePage ) {
				state.storePage = pageKey;
				state.draft.page = pageValues( postPageStyles() );
				state.syncPage = JSON.stringify( pageValues( state.draft.page ) );
				changed = true;
			}
		}
		if ( changed ) {
			redrawTab();
			setStatus( t.entityHint, '' );
		}
		return changed;
	}

	// While the modal is open: a changed draft becomes the edit of the site (and of the post's page styles).
	function syncTick() {
		if ( ! state || ! state.draft || ! state.entity ) {
			return;
		}
		if ( followStore() ) {
			return;
		}
		// A value that is wrong, or half typed, stays in its field: the page keeps the last good one.
		if ( draftKey() !== state.checkedKey ) {
			state.checkedKey = draftKey();
			state.draftOk = ! validate( state.draft ).length;
		}
		if ( ! state.draftOk ) {
			return;
		}
		// The site and the page are edited each only when they changed, so one change makes one edit (and one undo step).
		var siteKey = JSON.stringify( globalValues( state.draft ) );
		if ( siteKey !== state.syncSite ) {
			state.syncSite = siteKey;
			editSite( globalValues( state.draft ) );
			state.storeSite = siteKeyNow();
		}
		if ( state.pageId && state.pageMeta ) {
			var pageKey = JSON.stringify( pageValues( state.draft.page ) );
			if ( pageKey !== state.syncPage ) {
				state.syncPage = pageKey;
				editPage( pageValues( state.draft.page ) );
				state.storePage = pageKeyNow();
			}
		}
	}

	var BACKUP_KEY = 'snn-gs-backup:' + window.location.host;
	var watch = { key: null, timer: null, started: false, backupChecked: false, wroteBackup: false };

	function readBackup() {
		try {
			return JSON.parse( window.localStorage.getItem( BACKUP_KEY ) || 'null' );
		} catch ( error ) {
			return null;
		}
	}

	function writeBackup( data ) {
		try {
			if ( data ) {
				window.localStorage.setItem( BACKUP_KEY, JSON.stringify( data ) );
			} else {
				window.localStorage.removeItem( BACKUP_KEY );
			}
		} catch ( error ) {
			// Storage full or blocked: no backup, the edits still work.
		}
	}

	function currentPostId() {
		try {
			return window.wp.data.select( 'core/editor' ).getCurrentPostId();
		} catch ( error ) {
			return null;
		}
	}

	// A backup from an earlier visit that differs from what is saved: a notice offers it back (core does the same for posts).
	function offerBackup() {
		watch.backupChecked = true;
		var backup = readBackup();
		var saved = savedSiteValues();
		if ( ! backup || ! backup.values || ! saved || siteEdited() ) {
			return;
		}
		if ( JSON.stringify( prepare( backup.values ) ) === JSON.stringify( prepare( saved ) ) ) {
			writeBackup( null );
			return;
		}
		var notices = window.wp.data.dispatch( 'core/notices' );
		notices.createNotice( 'warning', t.backupFound, {
			id: 'snn-gs-backup',
			isDismissible: true,
			actions: [
				{
					label: t.backupRestore,
					onClick: function () {
						editSite( backup.values );
						if ( backup.page && backup.post === currentPostId() ) {
							editPage( backup.page );
						}
						notices.removeNotice( 'snn-gs-backup' );
						notices.createNotice( 'info', t.backupRestored, { type: 'snackbar', id: 'snn-gs-backup-done' } );
					},
				},
				{
					label: t.backupDiscard,
					onClick: function () {
						writeBackup( null );
						notices.removeNotice( 'snn-gs-backup' );
					},
				},
			],
		} );
	}

	function watchTick() {
		var values = siteValues();
		if ( ! values ) {
			return; // The site record is not loaded (or not allowed): nothing to follow.
		}
		if ( ! watch.backupChecked ) {
			offerBackup();
		}
		var page = postPageStyles();
		var set = ( state && state.entity && currentSet() && state.set ) || '';
		var key = JSON.stringify( [ values, page, set ] );
		// The backup: kept while there are unsaved global edits, removed once they are saved or undone.
		var dirty = siteEdited() || pageEdited();
		if ( dirty ) {
			writeBackup( { values: values, page: pageEdited() ? page : null, post: currentPostId(), time: Date.now() } );
			watch.wroteBackup = true;
		} else if ( watch.wroteBackup ) {
			writeBackup( null );
			watch.wroteBackup = false;
		}
		if ( watch.key === null ) {
			watch.key = key; // The page was drawn with these.
			return;
		}
		if ( key === watch.key ) {
			return;
		}
		watch.key = key;
		var post = currentPostId();
		api( { url: cfg.restUrl + '/preview', method: 'POST', data: { values: values, page: page || {}, post: /^\d+$/.test( String( post ) ) ? post : 0, set: set } } ).then( function ( data ) {
			if ( key === watch.key ) {
				applyLive( data, true );
				noteMatched( data );
			}
		} );
	}

	function watchEntity() {
		if ( watch.started || ! inEditor() || ! window.wp || ! window.wp.data || ! window.wp.data.subscribe ) {
			return;
		}
		watch.started = true;
		var wasSaving = false;
		window.wp.data.subscribe( function () {
			window.clearTimeout( watch.timer );
			watch.timer = window.setTimeout( watchTick, 200 );
			// One Save: Publish and Update ask in core's "Are you ready to save?" list, where the site edits can be left out.
			// Save draft saves the post only, so on a draft the unsaved site edits (Global styles, classes, global CSS) are
			// saved here with it. Never on an autosave.
			var editor = window.wp.data.select( 'core/editor' );
			var saving = !! ( editor && editor.isSavingPost && editor.isSavingPost() );
			var status = saving ? editor.getEditedPostAttribute( 'status' ) : '';
			var draftSave = [ 'draft', 'auto-draft', 'pending' ].indexOf( status ) !== -1 && ! editor.isPublishingPost();
			if ( saving && ! wasSaving && draftSave && ! editor.isAutosavingPost() && siteEdited() ) {
				window.wp.data.dispatch( 'core' ).saveEditedEntityRecord( 'root', 'site' );
			}
			wasSaving = saving;
		} );
		// Load the site record once, so the edits, the backup and the preview have it.
		try {
			window.wp.data.resolveSelect( 'core' ).getEntityRecord( 'root', 'site' ).then( watchTick, function () {} );
		} catch ( error ) {
			// Older editor: the first store change loads it.
		}
	}

	function finishEntity() {
		if ( ! state.draft ) {
			closeNow(); // Closed while it was still loading.
			return;
		}
		if ( ! checkDraft() ) {
			return; // Cancel still closes, without the edits.
		}
		syncTick();
		stopSync();
		closeNow();
	}

	function hasErrors() {
		return !! ( ( state && state.draft && validate( state.draft ).length ) || ( overlay && overlay.querySelector( '.snn-gs-hex.is-invalid' ) ) );
	}

	function discardEntity() {
		stopSync();
		if ( draftKey() !== state.openKey ) {
			if ( JSON.stringify( globalValues( state.draft ) ) !== state.openSite ) {
				editSite( state.openRaw );
			}
			if ( state.pageId && state.pageMeta && JSON.stringify( pageValues( state.draft.page ) ) !== state.openPage ) {
				editPage( state.openPageRaw );
			}
		}
		if ( classManager() ) {
			classManager().revert();
		}
		closeNow();
	}

	function cancelEntity() {
		var changed = draftKey() !== state.openKey;
		if ( changed && ! window.confirm( t.discard ) ) {
			return;
		}
		discardEntity();
	}

	function stopSync() {
		window.clearInterval( state && state.syncLoop );
	}

	function isDirty() {
		return !! ( state && state.draft && JSON.stringify( state.draft ) !== JSON.stringify( state.saved ) ) || !! ( classManager() && classManager().dirty() );
	}

	function closeNow() {
		window.clearInterval( live.loop );
		live.loop = null;
		darkCanvas = false;
		paintTheme();
		window.setTimeout( quickClear, 1500 ); // The edited values are drawn by then (watchEntity).
		if ( ! overlay ) {
			return;
		}
		var opener = state && state.opener;
		var entity = state && state.entity;
		closePicker();
		window.clearInterval( state && state.historyLoop );
		overlay.parentNode.removeChild( overlay );
		overlay = null;
		state = null;
		if ( entity ) {
			refreshLook(); // The canvas goes back to the styles the page really has.
		}
		// Opened by the shortcut with nothing focused: the keyboard goes to the button that opens the window.
		if ( ! opener || opener === document.body || ! opener.isConnected ) {
			opener = Array.prototype.filter.call( document.querySelectorAll( 'button[aria-label="' + t.button + '"], .snn-gs-open, #wp-admin-bar-snn-global-styles > a' ), function ( node ) {
				return node.getClientRects().length;
			} )[ 0 ];
		}
		if ( opener && typeof opener.focus === 'function' ) {
			opener.focus();
		}
	}

	function requestClose() {
		// In the block editor closing keeps valid edits (they are saved with the page): the same as Done.
		// When a field is invalid, ask to discard and close instead of trapping the user.
		if ( state && state.entity ) {
			if ( state.draft && hasErrors() ) {
				if ( ! window.confirm( t.discard ) ) {
					checkDraft();
					return;
				}
				discardEntity();
				return;
			}
			finishEntity();
			return;
		}
		if ( isDirty() && ! window.confirm( t.discard ) ) {
			return;
		}
		// Cancel puts the classes back as the window found them, and the saved look on the page.
		if ( classManager() ) {
			classManager().revert();
		}
		stopPreview( false );
		closeNow();
	}

	function reloadEditor() {
		var dirty = false;
		try {
			dirty = !! ( window.wp.data.select( 'core/editor' ).isEditedPostDirty() );
		} catch ( error ) {
			dirty = false;
		}
		if ( dirty && ! window.confirm( t.reloadDirty ) ) {
			return;
		}
		window.location.reload();
	}

	/* ------------------------------------------------------------------
	 * Import and export as JSON (SNN_Global_Styles::export_data() / import_data() write and read the same shape)
	 * ---------------------------------------------------------------- */

	var EXPORT_PARTS = {
		colors: [ 'colors', 'dark_mode' ],
		variables: [ 'variables', 'categories' ],
		typography: [ 'typography', 'fluid' ],
		blocks: [ 'blocks' ],
		sets: [ 'sets' ],
		breakpoints: [ 'breakpoints' ],
		editor: [ 'editor' ],
	};

	function partLabel( part ) {
		return ( t.parts && t.parts[ part ] ) || part;
	}

	/** The window's values as an export file: what is in the window now, so unsaved changes go with it. */
	function exportJson() {
		var v = globalValues( state.draft );
		var values = {};
		Object.keys( EXPORT_PARTS ).forEach( function ( part ) {
			EXPORT_PARTS[ part ].forEach( function ( key ) {
				if ( v[ key ] !== undefined ) {
					values[ key ] = v[ key ];
				}
			} );
		} );
		var data = {
			format: 'snn-global-styles',
			version: 1,
			exported: new Date().toISOString(),
			site: cfg.siteUrl || window.location.origin,
			fonts: ( state.draft.fonts || [] ).map( function ( f ) {
				return { name: f.name, slug: f.slug };
			} ),
			values: values,
		};
		var blob = new window.Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } );
		var a = el( 'a', { href: URL.createObjectURL( blob ), download: 'snn-global-styles-' + new Date().toISOString().slice( 0, 10 ) + '.json' } );
		document.body.appendChild( a );
		a.click();
		window.setTimeout( function () {
			URL.revokeObjectURL( a.href );
			a.remove();
		}, 500 );
		setStatus( t.exportDone || 'Exported. Unsaved changes in the window are in the file too.', 'ok' );
	}

	/** The parts a parsed file holds. */
	function partsIn( data ) {
		var v = data && data.format ? data.values : data;
		return Object.keys( EXPORT_PARTS ).filter( function ( part ) {
			return v && typeof v === 'object' && EXPORT_PARTS[ part ].some( function ( key ) {
				return v[ key ] !== undefined;
			} );
		} );
	}

	/** Import: pick a file, choose its parts, and the cleaned values replace those parts in the window. Done saves; Undo goes back. */
	function importJson() {
		var input = el( 'input', { type: 'file', accept: 'application/json,.json', class: 'snn-gs-import-file', hidden: true } );
		input.addEventListener( 'change', function () {
			var file = input.files && input.files[ 0 ];
			input.remove();
			if ( ! file ) {
				return;
			}
			if ( file.size > 2 * 1024 * 1024 ) {
				setStatus( t.importTooBig || 'The file is larger than 2 MB.', 'error' );
				return;
			}
			file.text().then( function ( text ) {
				var data;
				try {
					data = JSON.parse( text );
				} catch ( error ) {
					setStatus( t.importNotJson || 'This file is not valid JSON.', 'error' );
					return;
				}
				if ( ! data || typeof data !== 'object' || Array.isArray( data ) || ( data.format && data.format !== 'snn-global-styles' ) ) {
					setStatus( t.importFormat || 'This file is not a Global styles export.', 'error' );
					return;
				}
				var found = partsIn( data );
				if ( ! found.length ) {
					setStatus( t.importEmpty || 'Nothing to import in this file.', 'error' );
					return;
				}
				importChooser( data, found, file.name );
			} );
		} );
		overlay.appendChild( input );
		input.click();
	}

	/** The small dialog that says what a file holds and lets the user take some parts of it. */
	function importChooser( data, found, name ) {
		var boxes = found.map( function ( part ) {
			return el( 'label', { class: 'snn-gs-import-part' }, [
				el( 'input', { type: 'checkbox', value: part, checked: part === 'editor' ? null : true } ),
				el( 'span', { text: partLabel( part ) } ),
			] );
		} );
		var msg = el( 'p', { class: 'snn-gs-hint snn-gs-import-msg', role: 'status' } );
		var apply = el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary snn-gs-small snn-gs-import-apply', text: t.importApply || 'Import' } );
		var cancel = el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-small', text: t.cancel } );
		var box = el( 'div', { class: 'snn-gs-import', role: 'dialog', 'aria-modal': 'true', 'aria-label': t.importTitle || 'Import Global styles' }, [
			el( 'h3', { text: t.importTitle || 'Import Global styles' } ),
			el( 'p', { class: 'snn-gs-hint', text: ( t.importFrom || 'From %s. The parts you tick replace the same parts here. Nothing is saved until you press Done; Undo goes back.' ).replace( '%s', name + ( data.site ? ' (' + data.site + ')' : '' ) ) } ),
			el( 'div', { class: 'snn-gs-import-parts' }, boxes ),
			msg,
			el( 'div', { class: 'snn-gs-import-actions' }, [ cancel, apply ] ),
		] );
		var back = el( 'div', { class: 'snn-gs-import-back' }, [ box ] );
		function close() {
			back.remove();
		}
		cancel.addEventListener( 'click', close );
		back.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				event.stopPropagation();
				close();
			}
		} );
		apply.addEventListener( 'click', function () {
			var parts = checkedValues( boxes );
			if ( ! parts.length ) {
				msg.textContent = t.importNone || 'Tick at least one part.';
				return;
			}
			apply.disabled = true;
			msg.textContent = t.importing || 'Importing…';
			api( { url: cfg.restUrl + '/import', method: 'POST', data: { data: data, parts: parts, base: globalValues( state.draft ) } } ).then( function ( out ) {
				var keep = { fonts: state.draft.fonts, page: state.draft.page };
				var next = prepare( out.values );
				next.fonts = keep.fonts;
				next.page = keep.page;
				state.draft = next;
				close();
				showTab( state.tab );
				var text = ( t.importDone || 'Imported: %s. Press Done to keep it.' ).replace( '%s', out.parts.map( partLabel ).join( ', ' ) );
				if ( out.missing_fonts && out.missing_fonts.length ) {
					text += ' ' + ( t.importFonts || 'Fonts not installed here (install them in Typography): %s.' ).replace( '%s', out.missing_fonts.join( ', ' ) );
				}
				setStatus( text, 'ok' );
			} ).catch( function ( error ) {
				apply.disabled = false;
				msg.textContent = ( error && error.message ) || t.importFailed || 'The import failed.';
			} );
		} );
		overlay.appendChild( back );
		apply.focus();
	}

	function resetDraft() {
		// It replaces the values of every tab, so it says what goes first.
		if ( ! window.confirm( String( t.resetAsk ).replace( '%1$d', state.draft.variables.length ).replace( '%2$d', state.draft.colors.length ).replace( '%3$d', state.draft.sets.length ) ) ) {
			return;
		}
		var fonts = state.draft.fonts; // Installed fonts are not defaults: they stay.
		var page = state.draft.page; // The page styles are not global defaults: they stay too.
		state.draft = prepare( cfg.defaults );
		state.draft.fonts = fonts;
		state.draft.page = page;
		showTab( state.tab );
		setStatus( state.entity ? t.resetDoneEditor : t.resetDone, '' );
	}

	function save() {
		if ( state && state.entity ) {
			finishEntity();
			return;
		}
		if ( ! checkDraft() ) {
			return;
		}
		setStatus( t.saving, '' );
		var page = pageValues( state.draft.page );
		var before = state.saved && state.saved.editor ? state.saved.editor : {};
		api( { method: 'POST', data: { values: globalValues( state.draft ), post: state.pageId || 0 } } ).then( function ( response ) {
			if ( ! state.pageId ) {
				return { global: response, page: page };
			}
			return api( { url: cfg.pageUrl + state.pageId, method: 'POST', data: { values: page } } ).then( function ( saved ) {
				return { global: response, page: pageValues( saved.values ) };
			} );
		} ).then( function ( result ) {
			// The classes are saved with the styles (the site setting, as the page's Save would).
			return ( classManager() ? classManager().save() : Promise.resolve() ).then( function () {
				return result;
			} );
		} ).then( function ( result ) {
			state.draft = prepare( result.global.values );
			state.saved = prepare( result.global.values );
			state.draft.page = clone( result.page );
			state.saved.page = clone( result.page );
			showTab( state.tab ); // Redraw, so the fields and the colour list work on the new draft.
			if ( inEditor() ) {
				// The editor takes the saved values at once: stylesheet, page styles, pickers, view widths, switches.
				// The page styles were saved after the global values: their CSS is built again with them.
				var after = result.global.values.editor || {};
				live.last = draftKey();
				preview( globalValues( state.saved ), state.pageId ? pageValues( state.saved.page ) : null ).then( function ( data ) {
					applyLive( data, true );
				} ).catch( function () {
					applyLive( result.global.live, true );
				} );
				applySwitches( after );
				// The core blocks switch changes which blocks are registered: that one still needs a reload.
				if ( !! after.disable_core_blocks !== !! before.disable_core_blocks ) {
					setStatus( t.savedReload, 'ok', true );
				} else {
					setStatus( t.savedEditor, 'ok' );
				}
			} else {
				setStatus( t.saved, 'ok' );
			}
		} ).catch( function () {
			setStatus( t.error, 'error' );
		} );
	}

	/* ------------------------------------------------------------------
	 * Undo and redo inside the window
	 * ---------------------------------------------------------------- */

	/*
	 * In the block editor every change of the window is an edit of the editor's records, so the buttons use the editor's
	 * own undo. They never go past the state the window opened with. On wp-admin screens there is no such history, so the
	 * window keeps its own list of drafts.
	 */
	function canUndo() {
		return state.entity ? draftKey() !== state.openKey || !! ( classManager() && classManager().dirty() ) : state.past.length > 0;
	}

	function canRedo() {
		return state.entity ? state.undone > 0 && !! window.wp.data.select( 'core' ).hasRedo() : state.future.length > 0;
	}

	function step( back ) {
		if ( ! state || ! state.draft || ! ( back ? canUndo() : canRedo() ) ) {
			return;
		}
		if ( state.entity ) {
			syncTick(); // What was typed last is a step too.
			window.wp.data.dispatch( 'core' )[ back ? 'undo' : 'redo' ]();
			state.undone += back ? 1 : -1;
			followStore();
			state.historyKey = draftKey();
		} else {
			( back ? state.future : state.past ).push( JSON.stringify( state.draft ) );
			state.draft = JSON.parse( ( back ? state.past : state.future ).pop() );
			state.historyKey = JSON.stringify( state.draft );
			if ( ! currentSet() ) {
				state.set = '';
			}
			redrawTab();
		}
		drawHistory();
	}

	function drawHistory() {
		overlay.querySelector( '.snn-gs-undo' ).disabled = ! canUndo();
		overlay.querySelector( '.snn-gs-redo' ).disabled = ! canRedo();
	}

	function watchHistory() {
		state.past = [];
		state.future = [];
		state.undone = 0;
		state.historyKey = state.entity ? draftKey() : JSON.stringify( state.draft );
		state.historyLoop = window.setInterval( function () {
			if ( ! state || ! state.draft || ! overlay ) {
				return;
			}
			var key = state.entity ? draftKey() : JSON.stringify( state.draft );
			if ( key !== state.historyKey ) {
				if ( ! state.entity ) {
					state.past.push( state.historyKey );
				}
				state.historyKey = key;
				state.future = [];
				state.undone = 0;
				drawEditing();
			}
			drawHistory();
		}, 400 );
	}

	function tabKeys( event ) {
		var ids = tabs().map( function ( tab ) {
			return tab.id;
		} );
		var index = ids.indexOf( state.tab );
		var next = null;
		if ( event.key === 'ArrowDown' || event.key === 'ArrowRight' ) {
			next = ids[ ( index + 1 ) % ids.length ];
		} else if ( event.key === 'ArrowUp' || event.key === 'ArrowLeft' ) {
			next = ids[ ( index - 1 + ids.length ) % ids.length ];
		}
		if ( next ) {
			event.preventDefault();
			showTab( next );
			overlay.querySelector( '#snn-gs-tab-' + next ).focus();
		}
	}

	function onKeydown( event ) {
		if ( event.key === 'Escape' ) {
			event.stopPropagation();
			requestClose();
			return;
		}
		if ( event.key !== 'Tab' ) {
			return;
		}
		var dialog = overlay.querySelector( '.snn-gs-modal' );
		var items = Array.prototype.filter.call( dialog.querySelectorAll( 'button, input, select, textarea' ), function ( node ) {
			return ! node.disabled && node.tabIndex >= 0;
		} );
		if ( ! items.length ) {
			return;
		}
		var first = items[ 0 ];
		var last = items[ items.length - 1 ];
		if ( event.shiftKey && document.activeElement === first ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	}

	function historyButton( name, label, path, back ) {
		var button = el( 'button', { type: 'button', class: 'snn-gs-tool ' + name, title: label, 'aria-label': label, disabled: true, on: { click: function () {
			step( back );
		} } } );
		button.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' + path + '"/></svg>';
		return button;
	}

	function buildShell() {
		var close = el( 'button', {
			type: 'button',
			class: 'snn-gs-close',
			'aria-label': t.close,
			text: '×',
			on: { click: function () {
				requestClose();
			} },
		} );
		var dialog = el( 'div', {
			class: 'snn-gs-modal',
			role: 'dialog',
			'aria-modal': 'true',
			'aria-labelledby': 'snn-gs-title',
		}, [
			// The tabs are a menu on the left, with the search of every tab at its foot.
			el( 'nav', { class: 'snn-gs-nav' }, [
				el( 'h2', { id: 'snn-gs-title', text: t.title } ),
				el( 'div', { class: 'snn-gs-tabs', role: 'tablist', 'aria-orientation': 'vertical', 'aria-label': t.tabs, on: { keydown: tabKeys } } ),
				el( 'div', { class: 'snn-gs-nav-space' } ),
				el( 'div', { class: 'snn-gs-find' }, [
					el( 'input', { type: 'search', class: 'snn-gs-find-input', placeholder: t.findAll || 'Search all settings', 'aria-label': t.findAll || 'Search all settings', on: {
						input: function ( event ) {
							find( event.target.value );
						},
						keydown: function ( event ) {
							if ( event.key === 'Escape' && event.target.value ) {
								event.stopPropagation();
								event.target.value = '';
								find( '' );
							}
						},
					} } ),
				] ),
			] ),
			el( 'div', { class: 'snn-gs-main' }, [
			el( 'header', { class: 'snn-gs-head' }, [
				el( 'div', { class: 'snn-gs-scope' }, [ el( 'p', { class: 'snn-gs-editing' } ) ] ),
				el( 'div', { class: 'snn-gs-head-tools' }, [
					historyButton( 'snn-gs-undo', t.undo, 'M9 7 4.5 11.5 9 16M5 11.5h9a5 5 0 0 1 0 10h-2', true ),
					historyButton( 'snn-gs-redo', t.redo, 'M15 7l4.5 4.5L15 16M19 11.5h-9a5 5 0 0 0 0 10h2', false ),
					close,
				] ),
			] ),
			el( 'div', { class: 'snn-gs-body' } ),
			el( 'footer', { class: 'snn-gs-foot' }, [
				el( 'div', { class: 'snn-gs-foot-left' }, [
					el( 'p', { class: 'snn-gs-editing' } ), // Shown while the window is folded away (Peek).
					el( 'button', { type: 'button', class: 'snn-gs-link snn-gs-reset', text: t.reset, on: { click: resetDraft } } ),
					el( 'button', { type: 'button', class: 'snn-gs-link snn-gs-history', text: t.history || 'History', on: { click: openHistory } } ),
					state && state.entity ? null : el( 'button', { type: 'button', class: 'snn-gs-link snn-gs-export', text: t.exportJson || 'Export', on: { click: exportJson } } ),
					state && state.entity ? null : el( 'button', { type: 'button', class: 'snn-gs-link snn-gs-import-btn', text: t.importJson || 'Import', on: { click: importJson } } ),
					el( 'p', { class: 'snn-gs-status', role: 'status', 'aria-live': 'polite' } ),
				] ),
				el( 'div', { class: 'snn-gs-foot-right' }, [
					// Phones: Reset, Export and Import fold behind this button, so the footer is one row (global-styles.css).
					el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-more', 'aria-expanded': 'false', 'aria-label': t.moreActions || 'More actions', title: t.moreActions || 'More actions', text: '⋯', on: { click: function ( event ) {
						var foot = event.currentTarget.closest( '.snn-gs-foot' );
						var open = ! foot.classList.contains( 'is-more' );
						foot.classList.toggle( 'is-more', open );
						event.currentTarget.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
					} } } ),
					inEditor() ? el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-peek', 'aria-pressed': 'false', text: t.peek, on: { click: togglePeek } } ) : null,
					el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-cancel', text: t.cancel, on: { click: function () {
						if ( state && state.entity ) {
							cancelEntity();
							return;
						}
						requestClose();
					} } } ),
					el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary', text: t.save, on: { click: save } } ),
				] ),
			] ),
			] ),
		] );
		var root = el( 'div', { class: 'snn-gs-overlay' }, [ dialog ] );
		root.addEventListener( 'keydown', onKeydown );
		// The reason Done was stopped goes once every value is right again.
		root.addEventListener( 'input', function () {
			if ( state && state.errorShown && ! root.querySelector( '.snn-gs-hex.is-invalid' ) && ! validate( state.draft ).length ) {
				state.errorShown = false;
				setStatus( state.entity ? t.entityHint : '', '' );
			}
		} );
		root.addEventListener( 'mousedown', function ( event ) {
			if ( event.target === root && ! root.classList.contains( 'is-peek' ) ) {
				requestClose();
			}
		} );
		return root;
	}

	/**
	 * The page styles of the post open in the editor. A page that cannot be read is treated as not
	 * editable, so a save cannot overwrite its stored styles with empty ones.
	 */
	function loadPage() {
		if ( ! state.pageId ) {
			return Promise.resolve( {} );
		}
		return api( { url: cfg.pageUrl + state.pageId, method: 'GET' } ).then( function ( response ) {
			return pageValues( response.values );
		} ).catch( function () {
			state.pageId = null;
			state.pageError = true;
			return {};
		} );
	}

	/* ------------------------------------------------------------------
	 * History: earlier versions of the saved design (editor/design-history.js)
	 * ---------------------------------------------------------------- */

	/** Design changes that are not saved: in the window, or in the editor's site record (styles, classes, global CSS). */
	function designUnsaved() {
		if ( ! state.entity ) {
			return isDirty();
		}
		syncTick();
		try {
			var edits = window.wp.data.select( 'core' ).getEntityRecordEdits( 'root', 'site' ) || {};
			return [ 'snn_global_styles', 'snn_global_classes', 'snn_global_css' ].some( function ( key ) {
				return edits[ key ] !== undefined;
			} );
		} catch ( error ) {
			return true;
		}
	}

	function openHistory() {
		if ( ! state || ! window.snnDesignHistory ) {
			return;
		}
		if ( ! state.draft ) {
			state.wantHistory = true; // Clicked while the window still loads: it opens as soon as the design is there.
			return;
		}
		window.snnDesignHistory.open( overlay, {
			unsaved: designUnsaved(),
			restored: function ( text ) {
				// The window and the editor read the design again; nothing of the old one may be written back.
				var tab = state.tab;
				var entity = state.entity;
				stopSync();
				if ( ! entity ) {
					stopPreview( true );
				}
				closeNow();
				var fresh = Promise.resolve();
				if ( entity ) {
					var core = window.wp.data.dispatch( 'core' );
					core.invalidateResolution( 'getEntityRecord', [ 'root', 'site' ] );
					fresh = window.wp.data.resolveSelect( 'core' ).getEntityRecord( 'root', 'site' );
				}
				fresh.then( function () {
					openModal( { tab: tab, note: text } );
				} );
			},
		} );
	}

	function openModal( options ) {
		if ( overlay || ! window.wp || ! window.wp.apiFetch ) {
			return;
		}
		state = {
			draft: null,
			saved: null,
			tab: schema.length ? schema[ 0 ].id : '',
			opener: document.activeElement,
			pageId: currentPageId(),
			pageError: false,
			entity: false,
			set: '', // The conditional style the fields edit; '' is the default style.
			matched: null, // The conditional styles that apply to the page in the editor.
		};
		if ( classManager() ) {
			classManager().snapshot();
		}
		overlay = buildShell();
		document.body.appendChild( overlay );
		watchTips( overlay );
		setStatus( t.loading, '' );
		// In the block editor: the site record (edits included), so the modal opens on the unsaved values too.
		var site = Promise.resolve( null );
		if ( inEditor() && window.wp.data && window.wp.data.resolveSelect ) {
			site = window.wp.data.resolveSelect( 'core' ).getEntityRecord( 'root', 'site' ).then( function () {
				return siteValues();
			}, function () {
				return null;
			} );
		}
		Promise.all( [ api( { method: 'GET' } ), site ] ).then( function ( both ) {
			var response = both[ 0 ];
			var edited = both[ 1 ];
			state.entity = !! edited;
			state.draft = prepare( edited || response.values );
			state.saved = prepare( edited || response.values );
			if ( state.entity ) {
				state.openRaw = clone( edited );
				var meta = postPageStyles();
				state.pageMeta = !! ( state.pageId && meta !== null );
				state.openPageRaw = clone( meta || {} );
				return state.pageMeta ? pageValues( meta ) : loadPage();
			}
			return loadPage();
		} ).then( function ( page ) {
			state.draft.page = clone( page );
			state.saved.page = clone( page );
			if ( options && options.tab && tabs().some( function ( tab ) {
				return tab.id === options.tab;
			} ) ) {
				state.tab = options.tab;
			}
			renderTabs();
			showTab( state.tab );
			if ( state.entity ) {
				var done = overlay.querySelector( '.snn-gs-foot .snn-gs-primary' );
				if ( done ) {
					done.textContent = t.done;
				}
				state.openKey = draftKey();
				state.syncSite = JSON.stringify( globalValues( state.draft ) );
				state.syncPage = JSON.stringify( pageValues( state.draft.page ) );
				state.openSite = state.syncSite;
				state.openPage = state.syncPage;
				state.storeSite = siteKeyNow();
				state.storePage = pageKeyNow();
				state.syncLoop = window.setInterval( syncTick, 250 );
				setStatus( t.entityHint, '' );
			} else {
				setStatus( '', '' );
				startPreview();
			}
			if ( options && options.note ) {
				setStatus( options.note, 'ok' );
			}
			if ( state.wantHistory ) {
				state.wantHistory = false;
				openHistory();
			}
			watchHistory();
			if ( inEditor() && state.pageId ) {
				// Which conditional styles this page has, before anything is changed.
				preview( globalValues( state.draft ), pageValues( state.draft.page ) ).then( noteMatched, function () {} );
			}
			var first = overlay && overlay.querySelector( '.snn-gs-tab[aria-selected="true"]' );
			if ( first ) {
				first.focus();
			}
		} ).catch( function () {
			setStatus( t.loadError, 'error' );
		} );
	}

	/* ------------------------------------------------------------------
	 * Entry points: the editor's top-right button and the admin bar item
	 * ---------------------------------------------------------------- */

	/*
	 * The block editor's canvas is an iframe with its own html element, so the root font size
	 * (the base size, which rem units follow) is set there too. Core's own styles do not reach html.
	 */
	function watchCanvas() {
		if ( inEditor() ) {
			// The canvas is light whatever the author's own device prefers; the Colours page can show it dark.
			window.setInterval( paintTheme, 500 );
		}
		if ( ! inEditor() || ! cfg.rootSize ) {
			return;
		}
		var watched = null;
		function apply( frame ) {
			try {
				var doc = frame.contentDocument;
				if ( ! doc || ! doc.head || doc.getElementById( 'snn-root-size' ) ) {
					return;
				}
				var style = doc.createElement( 'style' );
				style.id = 'snn-root-size';
				style.textContent = 'html{font-size:' + cfg.rootSize + '}';
				doc.head.appendChild( style );
			} catch ( error ) {
				// The canvas is not reachable yet. The load listener tries again.
			}
		}
		function check() {
			var frame = document.querySelector( 'iframe[name="editor-canvas"]' );
			if ( ! frame ) {
				return;
			}
			if ( frame !== watched ) {
				watched = frame;
				frame.addEventListener( 'load', function () {
					apply( frame );
				} );
			}
			apply( frame );
		}
		check();
		new MutationObserver( check ).observe( document.body, { childList: true, subtree: true } );
	}

	/*
	 * The editors' pinned items area (where Settings sits) is a SlotFill slot named
	 * PinnedItems/<scope>. The editor bundle does not export its PinnedItems fill, so we fill
	 * the same slot directly with wp.components.Fill, as that component does.
	 */
	function registerToolbarButton() {
		if ( ! inEditor() || ! window.wp || ! wp.plugins || ! wp.plugins.registerPlugin || ! wp.components || ! wp.components.Fill || ! wp.element ) {
			return;
		}
		var h = wp.element.createElement;
		wp.plugins.registerPlugin( 'snn-global-styles', {
			render: function () {
				return h(
					wp.components.Fill,
					{ name: 'PinnedItems/core' },
					h( 'button', {
						type: 'button',
						className: 'components-button has-icon snn-gs-toolbar-button',
						'aria-label': t.button,
						title: t.button + ( /Mac|iP(hone|ad)/.test( window.navigator.platform ) ? ' (⇧⌘G)' : ' (Ctrl+Shift+G)' ),
						onClick: function () {
							openModal();
						},
					}, h( 'svg', {
						xmlns: 'http://www.w3.org/2000/svg',
						width: 24,
						height: 24,
						viewBox: '0 0 24 24',
						'aria-hidden': 'true',
						focusable: 'false',
					}, [
						// A palette: the body with three holes for the paint dots (even-odd fill).
						h( 'path', {
							key: 'palette',
							fill: 'currentColor',
							fillRule: 'evenodd',
							d: 'M12 3a9 9 0 0 0 0 18c1.1 0 1.6-.8 1.6-1.6 0-.4-.2-.8-.4-1-.3-.3-.4-.6-.4-1 0-.9.7-1.6 1.6-1.6H16c2.2 0 4-1.8 4-4 0-4.4-3.6-8.8-8-8.8z' +
								'M7.5 9.5a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 1 0 0-2.4z' +
								'M10.5 5.8a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 1 0 0-2.4z' +
								'M15 6.3a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 1 0 0-2.4z',
						} ),
					] ) )
				);
			},
		} );
	}

	if ( cfg.nonce && window.wp && wp.apiFetch && wp.apiFetch.createNonceMiddleware ) {
		wp.apiFetch.use( wp.apiFetch.createNonceMiddleware( cfg.nonce ) );
	}

	registerToolbarButton();
	watchCanvas();
	watchEntity();

	document.addEventListener( 'click', function ( event ) {
		var link = event.target && event.target.closest ? event.target.closest( '#wp-admin-bar-snn-global-styles a' ) : null;
		if ( link ) {
			event.preventDefault();
			openModal();
		}
	} );

	/*
	 * Shortcut: Ctrl+Shift+G (Cmd+Shift+G), in the editor and in its
	 * canvas (an iframe, whose keys do not reach this document). Pressed again it closes the window, as Done does.
	 */
	function onShortcut( event ) {
		if ( ( event.ctrlKey || event.metaKey ) && event.shiftKey && ! event.altKey && String( event.key ).toLowerCase() === 'g' ) {
			event.preventDefault();
			event.stopPropagation();
			if ( overlay ) {
				requestClose();
			} else {
				openModal();
			}
		}
	}
	document.addEventListener( 'keydown', onShortcut, true );
	if ( inEditor() ) {
		var hooked = new WeakSet();
		window.setInterval( function () {
			liveDocs().forEach( function ( doc ) {
				if ( doc !== document && ! hooked.has( doc ) ) {
					hooked.add( doc );
					doc.addEventListener( 'keydown', onShortcut, true );
				}
			} );
		}, 1500 );
	}

	cfg.open = openModal;
} )();

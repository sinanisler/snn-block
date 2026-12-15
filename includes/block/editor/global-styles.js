/**
 * Global styles: the modal and the toolbar button. See includes/block/global-styles.php.
 *
 * The modal is plain DOM (no React), so it works the same in wp-admin and in the block editor
 * and the Site Editor. The button sits in the editors' pinned items area at the top right, next
 * to Settings. Values are read and saved through REST (snn/v1/global-styles), and fonts are
 * downloaded through snn/v1/global-styles/fonts.
 */
( function () {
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

	/** What is wrong with one field's value, or ''. The same check marks the field while typing and stops Done and Save. */
	function fieldError( field, raw, draft ) {
		var value = String( raw === null || raw === undefined ? '' : raw ).trim().toLowerCase();
		if ( value === '' && field.optional ) {
			return '';
		}
		if ( field.type === 'length' || ( field.type === 'size' && ! draft.fluid[ field.path ] ) ) {
			return LENGTH_RE.test( value ) ? '' : t.lengthError;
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
		function add( tab, text ) {
			errors.push( { tab: tab, text: text } );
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
		// Heading sizes: a length unless fluid.
		[ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ].forEach( function ( tag ) {
			var key = 'typography.headings.' + tag;
			var value = String( getPath( draft, key ) || '' ).trim().toLowerCase();
			if ( draft.fluid[ key ] ? ! fluidValid( draft.fluid[ key ] ) : ! LENGTH_RE.test( value ) ) {
				add( 'typography', tag.toUpperCase() + ': ' + ( draft.fluid[ key ] ? t.fluidError : t.lengthError ) );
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
		if ( errors[ 0 ].tab !== state.tab ) {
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
		[ [ 'min', t.minShort ], [ 'max', t.maxShort ], [ 'minVp', t.minVpShort ], [ 'maxVp', t.maxVpShort ] ].forEach( function ( pair, i ) {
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

	/** A colour on one line: -- name | swatch (click: the picker) + hex | Colours | remove. */
	function colourRow( c, redraw ) {
		var name = cellInput( { class: 'snn-gs-var-name', value: c.slug, maxlength: 80, 'aria-label': t.varName } );
		name.addEventListener( 'change', function ( event ) {
			if ( ! tryRename( c.slug, event.target.value, c, function ( next ) {
				retarget( 'palette', c.slug, next );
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
			} else {
				markInvalid( hex, t.hexError );
			}
		} );
		var picker = el( 'input', { type: 'color', class: 'snn-gs-swatch-in', value: c.color, title: t.colourValue, 'aria-label': t.colourValue, on: { input: function ( event ) {
			c.color = event.target.value;
			hex.value = c.color;
			markInvalid( hex, '' );
		} } } );
		return el( 'div', { class: 'snn-gs-var is-colour' }, [
			el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
			name,
			el( 'div', { class: 'snn-gs-colour-cell' }, [ picker, hex ] ),
			el( 'span' ),
			el( 'span', { class: 'snn-gs-var-kind', text: t.colours } ),
			state.draft.colors.length > 1 ? removeButton( c.slug, function () {
				state.draft.colors.splice( state.draft.colors.indexOf( c ), 1 );
				redraw( true );
			} ) : el( 'span' ),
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
			state.scale = { prefix: 'size-', from: 1, steps: 9, base: 4, minBase: 16, minRatio: 1.2, maxBase: 20, maxRatio: 1.333, minVp: 380, maxVp: 1400, category: 'Spacing', open: false };
		}
		return state.scale;
	}

	/** The steps of a scale: name, min px and max px. Null when a setting is out of range. */
	function scaleSteps( c ) {
		var nums = [ c.from, c.steps, c.base, c.minBase, c.minRatio, c.maxBase, c.maxRatio, c.minVp, c.maxVp ];
		if ( nums.some( function ( n ) {
			return typeof n !== 'number' || ! isFinite( n );
		} ) || c.steps < 1 || c.steps > 30 || c.minBase <= 0 || c.maxBase <= 0 || c.minRatio < 1 || c.minRatio > 3 ||
			c.maxRatio < 1 || c.maxRatio > 3 || c.minVp === c.maxVp || c.minVp < 1 || c.maxVp > 4000 ) {
			return null;
		}
		var out = [];
		for ( var i = 0; i < c.steps; i++ ) {
			var n = c.from + i;
			var power = n - c.base;
			out.push( {
				name: c.prefix + n,
				min: round2( c.minBase * Math.pow( c.minRatio, power ) ),
				max: round2( c.maxBase * Math.pow( c.maxRatio, power ) ),
			} );
		}
		return out;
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
			var draft = state.draft;
			var category = String( c.category || '' ).trim().slice( 0, 40 );
			if ( ! steps || ! VAR_NAME_RE.test( cleanVarName( steps[ 0 ].name ) ) || ! VAR_NAME_RE.test( cleanVarName( steps[ steps.length - 1 ].name ) ) ) {
				setStatus( steps ? t.varNameError : t.scaleError, 'error' );
				return;
			}
			if ( steps.some( function ( x ) {
				return draft.colors.some( function ( col ) {
					return col.slug === cleanVarName( x.name );
				} );
			} ) ) {
				setStatus( t.varNameTaken, 'error' );
				return;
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
					label( t.scaleBase ), num( 'base', { 'aria-label': t.scaleBase, title: t.scaleBase } ),
					label( t.scaleCategory ), category, catList,
				] ),
				el( 'div', { class: 'snn-gs-scale-line' }, [
					label( t.scaleMobile ), num( 'minBase', { 'aria-label': t.scaleMobile + ' px' } ), label( 'px' ), ratio( 'minRatio' ),
					label( t.scaleDesktop ), num( 'maxBase', { 'aria-label': t.scaleDesktop + ' px' } ), label( 'px' ), ratio( 'maxRatio' ),
					label( t.scaleViewports ), num( 'minVp', { 'aria-label': t.minVpShort } ), label( '→' ), num( 'maxVp', { 'aria-label': t.maxVpShort } ),
				] ),
				preview,
				el( 'div', { class: 'snn-gs-scale-actions' }, [ go ] ),
			] ),
		] );
		return details;
	}

	/** The Variables page: categories on the left, the list on the right, search, and an add row. */
	function variablesEditor() {
		var view = varView();
		var draft = state.draft;
		var cats = el( 'div', { class: 'snn-gs-cats' } );
		var list = el( 'div', { class: 'snn-gs-var-list' } );
		var title = el( 'h3', { class: 'snn-gs-vars-title' } );

		function redraw( withCategories ) {
			if ( withCategories ) {
				drawCategories();
			}
			drawList();
		}

		function catButton( id, label ) {
			return el( 'button', {
				type: 'button',
				class: 'snn-gs-cat' + ( view.category === id ? ' is-active' : '' ),
				'aria-pressed': view.category === id ? 'true' : 'false',
				on: { click: function () {
					view.category = id;
					redraw( true );
				} },
			}, [ el( 'span', { class: 'snn-gs-cat-name', text: label } ), el( 'span', { class: 'snn-gs-count', text: String( categoryCount( id ) ) } ) ] );
		}

		function drawCategories() {
			cats.innerHTML = '';
			cats.appendChild( catButton( '*', t.all ) );
			cats.appendChild( catButton( '#colors', t.colours ) );
			draft.categories.forEach( function ( c ) {
				cats.appendChild( catButton( c, c ) );
			} );
			cats.appendChild( catButton( '', t.uncategorised ) );
			var input = el( 'input', {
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
					view.category = name;
					redraw( true );
				} },
			} );
			cats.appendChild( input );
			// The selected category can be renamed or deleted (its variables become uncategorised).
			if ( view.category !== '*' && view.category !== '' && view.category !== '#colors' ) {
				var current = view.category;
				cats.appendChild( el( 'div', { class: 'snn-gs-cat-actions' }, [
					el( 'button', { type: 'button', class: 'snn-gs-link', text: t.rename, on: { click: function () {
						var next = window.prompt( t.renameCategory, current ); // eslint-disable-line no-alert
						next = next === null ? '' : next.trim().slice( 0, 40 );
						if ( ! next || next === current || draft.categories.indexOf( next ) !== -1 ) {
							return;
						}
						draft.categories[ draft.categories.indexOf( current ) ] = next;
						draft.variables.forEach( function ( v ) {
							if ( v.category === current ) {
								v.category = next;
							}
						} );
						view.category = next;
						redraw( true );
					} } } ),
					el( 'button', { type: 'button', class: 'snn-gs-link', text: t.deleteCategory, on: { click: function () {
						draft.categories.splice( draft.categories.indexOf( current ), 1 );
						draft.variables.forEach( function ( v ) {
							if ( v.category === current ) {
								v.category = '';
							}
						} );
						view.category = '*';
						redraw( true );
					} } } ),
				] ) );
			}
		}

		function drawList() {
			var shown = visibleVariables();
			title.textContent = t.variables + ' (' + shown.length + ')';
			list.innerHTML = '';
			if ( ! shown.length ) {
				list.appendChild( el( 'p', { class: 'snn-gs-hint snn-gs-empty', text: t.noVariables } ) );
			}
			shown.forEach( function ( item ) {
				list.appendChild( item.colour ? colourRow( item.colour, redraw ) : variableRow( item.variable, redraw ) );
			} );
		}

		function search( key, placeholder ) {
			return el( 'input', {
				type: 'search',
				class: 'snn-gs-var-search',
				placeholder: placeholder,
				value: view[ key ],
				on: { input: function ( event ) {
					view[ key ] = event.target.value;
					drawList();
				} },
			} );
		}

		// The add row: a name, a value, Add. The new variable goes into the selected category.
		var newName = el( 'input', { type: 'text', class: 'snn-gs-var-name', placeholder: t.varNamePlaceholder, maxlength: 80, spellcheck: 'false', 'aria-label': t.varName } );
		var newValue = el( 'input', { type: 'text', class: 'snn-gs-var-value', placeholder: view.category === '#colors' ? '#7c5cff' : t.varValuePlaceholder, spellcheck: 'false', 'aria-label': t.varValue } );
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
			if ( view.category === '#colors' || /^#[0-9a-fA-F]{6}$/.test( value ) && view.category === '#colors' ) {
				if ( ! /^#[0-9a-fA-F]{6}$/.test( value ) ) {
					setStatus( t.hexError, 'error' );
					newValue.focus();
					return;
				}
				draft.colors.push( { slug: name, color: value.toLowerCase() } );
				newName.value = '';
				newValue.value = '';
				setStatus( '', '' );
				redraw( true );
				newName.focus();
				return;
			}
			if ( ! cssValueOk( value ) ) {
				setStatus( t.varValueError, 'error' );
				newValue.focus();
				return;
			}
			if ( draft.variables.length >= maxVariables ) {
				setStatus( t.varLimit, 'error' );
				return;
			}
			var category = view.category === '*' ? '' : view.category;
			draft.variables.push( { name: name, value: value, category: category } );
			newName.value = '';
			newValue.value = '';
			setStatus( '', '' );
			redraw( true );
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

		drawCategories();
		drawList();

		return el( 'div', { class: 'snn-gs-vars' }, [
			el( 'div', { class: 'snn-gs-vars-cols' }, [
				el( 'aside', { class: 'snn-gs-cats-col' }, [ el( 'h3', { class: 'snn-gs-vars-title', text: t.categories } ), cats ] ),
				el( 'div', { class: 'snn-gs-vars-main' }, [
					scaleGenerator( redraw ),
					el( 'div', { class: 'snn-gs-vars-bar' }, [ title, search( 'include', t.searchInclude ), search( 'exclude', t.searchExclude ) ] ),
					list,
					el( 'div', { class: 'snn-gs-var-add' }, [
						el( 'span', { class: 'snn-gs-var-dashes', text: '--' } ),
						newName,
						newValue,
						el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-primary', text: t.add, on: { click: add } } ),
					] ),
				] ),
			] ),
		] );
	}

	/** The choices of a select. Optional fields start with "Inherit" (the empty value). */
	function fieldOptions( field ) {
		var list = field.optional ? [ { value: '', label: t.inherit } ] : [];
		var draft = state.draft;
		switch ( field.options_from ) {
			case 'palette':
				return list.concat( draft.colors.map( function ( c ) {
					return { value: c.slug, label: c.slug };
				} ) );
			case 'fonts':
				return list.concat( [ { value: 'system', label: t.system } ], ( draft.fonts || [] ).map( function ( f ) {
					return { value: f.slug, label: f.name };
				} ) );
			case 'sizes':
				return list.concat( draft.variables.map( function ( v ) {
					return { value: v.name, label: '--' + v.name };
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
		var value = getPath( state.draft, field.path );
		var current = value === null || value === undefined ? '' : String( value );
		var input;
		// Read state.draft when a change happens, not when the field was drawn: a save replaces the draft.
		var update = function ( next ) {
			setPath( state.draft, field.path, next );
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
				var c = state.draft.colors.filter( function ( x ) {
					return x.slug === slug;
				} )[ 0 ];
				swatch.style.background = c ? c.color : 'transparent';
				swatch.classList.toggle( 'is-empty', ! c );
			};
			input = el( 'select', {
				id: id,
				on: { change: function ( event ) {
					update( event.target.value );
					paint( event.target.value );
				} },
			}, fieldOptions( field ).map( function ( option ) {
				return el( 'option', {
					value: option.value,
					text: option.label,
					selected: String( option.value ) === current ? true : null,
				} );
			} ) );
		} else if ( field.type === 'number' ) {
			// A text field, not type=number: some locales show and type a comma, so a comma is read as a dot.
			input = el( 'input', {
				id: id,
				type: 'text',
				inputmode: 'decimal',
				value: current,
				placeholder: field.optional ? t.inherit : '',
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
				placeholder: field.optional ? t.inherit : '',
				on: { input: function ( event ) {
					update( event.target.value );
				} },
			} );
		}

		if ( field.type !== 'select' ) {
			var mark = function () {
				markInvalid( input, fieldError( field, input.value, state.draft ) );
			};
			input.addEventListener( 'input', mark );
			mark();
		}

		if ( swatch ) {
			paint( current );
			input = el( 'div', { class: 'snn-gs-select-swatch' }, [ swatch, input ] );
		}
		return el( 'div', { class: 'snn-gs-field', title: field.hint || null }, [
			el( 'label', { for: id, text: field.label } ),
			input,
		] );
	}

	/** A variable name: lower case letters, digits and dashes. Empty when nothing usable is left. */
	function variableName( raw ) {
		return String( raw || '' ).trim().toLowerCase().replace( /[^a-z0-9-]+/g, '-' ).replace( /^-+|-+$/g, '' );
	}

	/**
	 * A renamed variable keeps its block defaults: every field whose choices come from `optionsFrom`
	 * and that holds `from` now holds `to`.
	 */
	function retarget( optionsFrom, from, to ) {
		( function walk( nodes ) {
			( nodes || [] ).forEach( function ( node ) {
				( node.fields || [] ).forEach( function ( field ) {
					if ( field.options_from === optionsFrom && getPath( state.draft, field.path ) === from ) {
						setPath( state.draft, field.path, to );
					}
				} );
				walk( node.groups );
			} );
		} )( schema );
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
		var picker = el( 'input', { type: 'color', class: 'snn-gs-swatch-in', value: '#7c5cff', 'aria-label': t.colourValue, on: { input: function ( event ) {
			hex.value = event.target.value;
		} } } );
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
			el( 'div', { class: 'snn-gs-var-add snn-gs-colour-add' }, [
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
			if ( fonts.length >= maxFonts ) {
				setStatus( t.fontLimit, 'error' );
				return;
			}
			download.disabled = true;
			setStatus( t.fontDownloading, '' );
			api( { url: cfg.restUrl + '/fonts', method: 'POST', data: { family: family, weights: weights, subsets: subsets } } ).then( function ( response ) {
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
				el( 'div', { class: 'snn-gs-chips', title: t.fontWeights }, weightChips ),
				el( 'div', { class: 'snn-gs-chips', title: t.subsets }, subsetChips ),
				download,
			] ),
		] );
	}

	/** Heading sizes: one line per level, with a fixed value or the four fluid numbers, and a preview. */
	function headingsGroup( group ) {
		var rows = [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ].map( function ( tag ) {
			var key = 'typography.headings.' + tag;
			var holder = { value: getPath( state.draft, key ), fluid: state.draft.fluid[ key ] };
			var sample = el( 'span', { class: 'snn-gs-heading-sample', text: t.headingPreview + ' ' + tag.toUpperCase() } );
			var headingFont = ( state.draft.fonts || [] ).filter( function ( f ) {
				return f.slug === getPath( state.draft, 'blocks.heading.font' );
			} )[ 0 ];
			if ( headingFont ) {
				sample.style.fontFamily = fontStack( headingFont );
			}
			function apply() {
				setPath( state.draft, key, holder.value );
				// The preview shows the size at the editor's own width, capped for the row.
				sample.style.fontSize = 'min(' + holder.value + ', 30px)';
			}
			var cell;
			if ( holder.fluid ) {
				// fluidCells writes holder.value; keep the draft in step on every edit.
				cell = fluidCells( holder );
				cell.addEventListener( 'input', apply );
			} else {
				cell = cellInput( { class: 'snn-gs-var-value', value: holder.value, placeholder: '2rem', 'aria-label': tag.toUpperCase() }, function ( event ) {
					holder.value = event.target.value;
					markInvalid( event.target, LENGTH_RE.test( holder.value.trim().toLowerCase() ) ? '' : t.lengthError );
					apply();
				} );
				markInvalid( cell, LENGTH_RE.test( String( holder.value || '' ).trim().toLowerCase() ) ? '' : t.lengthError );
			}
			var toggle = el( 'button', {
				type: 'button',
				class: 'snn-gs-fluid-btn' + ( holder.fluid ? ' is-on' : '' ),
				text: '⤢',
				title: t.fluidTitle,
				'aria-pressed': holder.fluid ? 'true' : 'false',
				on: { click: function () {
					if ( holder.fluid ) {
						setPath( state.draft, key, round2( holder.fluid.max ) + 'px' );
						delete state.draft.fluid[ key ];
					} else {
						var f = clone( FLUID_DEFAULT );
						var px = /^(\d+(?:\.\d+)?)px$/.exec( String( holder.value ).trim() );
						if ( px ) {
							f.max = round2( parseFloat( px[ 1 ] ) );
							f.min = round2( f.max * 2 / 3 );
						}
						state.draft.fluid[ key ] = f;
						setPath( state.draft, key, fluidCss( f ) );
					}
					showTab( state.tab );
				} },
			} );
			// The fluid settings live in draft.fluid, so edits there go straight to the draft.
			if ( holder.fluid ) {
				holder.fluid = state.draft.fluid[ key ];
			}
			apply();
			return el( 'div', { class: 'snn-gs-row snn-gs-heading-row' }, [
				el( 'span', { class: 'snn-gs-row-label', text: tag.toUpperCase() } ),
				cell,
				toggle,
				sample,
			] );
		} );
		return el( 'section', { class: 'snn-gs-group snn-gs-compact' }, [
			el( 'h3', { class: 'snn-gs-group-title', text: group.title } ),
			el( 'div', { class: 'snn-gs-rows' }, rows ),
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
	function groupNode( group ) {
		if ( group.fonts ) {
			return fontLibraryGroup( group );
		}
		if ( group.headings ) {
			return headingsGroup( group );
		}
		var children = [];
		if ( group.fields && group.fields.length ) {
			children.push( el( 'div', { class: 'snn-gs-grid' }, group.fields.map( fieldNode ) ) );
		}
		( group.groups || [] ).forEach( function ( child ) {
			children.push( groupNode( child ) );
		} );
		var note = null; // Notes are hover titles on the group title (compact layout).
		if ( group.collapsible ) {
			// Cards are always open: one compact box each, no accordion.
			return el( 'section', { class: 'snn-gs-card' }, [
				el( 'h4', { class: 'snn-gs-card-title', text: group.title, title: group.note || null } ),
			].concat( children ) );
		}
		return el( 'section', { class: 'snn-gs-group' }, [
			el( 'h3', { class: 'snn-gs-group-title', text: group.title, title: group.note || null } ),
		].concat( children ) );
	}

	/** The Class Manager (class-manager.js), in the block editor only: the Classes page edits the editor's class store. */
	function classManager() {
		return inEditor() && window.snn && window.snn.classManager && window.snn.globalClasses ? window.snn.classManager : null;
	}

	/** The pages of the window: the schema's, and Classes where the Class Manager is loaded. */
	function tabs() {
		return classManager() ? schema.concat( [ { id: 'classes', label: t.classes || 'Classes' } ] ) : schema;
	}

	function renderPanel( tabId ) {
		if ( tabId === 'classes' && classManager() ) {
			var cm = el( 'div', { class: 'snn-gs-panel snn-gs-panel-classes', role: 'tabpanel', id: 'snn-gs-panel-classes', 'aria-labelledby': 'snn-gs-tab-classes', tabindex: '0' } );
			cm.appendChild( classManager().mount() );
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
		( tab.groups || [] ).forEach( function ( group ) {
			panel.appendChild( groupNode( group ) );
		} );
		return panel;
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

	function showTab( id ) {
		state.tab = id;
		var bar = overlay.querySelector( '.snn-gs-tabs' );
		Array.prototype.forEach.call( bar.children, function ( button ) {
			var on = button.id === 'snn-gs-tab-' + id;
			button.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			button.tabIndex = on ? 0 : -1;
		} );
		var body = overlay.querySelector( '.snn-gs-body' );
		body.innerHTML = '';
		body.appendChild( renderPanel( id ) );
		// Reset puts the global values back, not the page styles or the classes: it is not offered on their tabs.
		var tab = schema.filter( function ( item ) {
			return item.id === id;
		} )[ 0 ];
		overlay.querySelector( '.snn-gs-reset' ).hidden = ! tab || !! tab.page;
	}

	function renderTabs() {
		var bar = overlay.querySelector( '.snn-gs-tabs' );
		bar.innerHTML = '';
		tabs().forEach( function ( tab ) {
			bar.appendChild( el( 'button', {
				type: 'button',
				role: 'tab',
				id: 'snn-gs-tab-' + tab.id,
				class: 'snn-gs-tab',
				'aria-controls': 'snn-gs-panel-' + tab.id,
				text: tab.label,
				on: { click: function () {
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

	function draftKey() {
		return state && state.draft ? JSON.stringify( [ globalValues( state.draft ), state.pageId ? pageValues( state.draft.page ) : null ] ) : '';
	}

	function preview( values, page ) {
		var data = { values: values, post: state && state.pageId ? state.pageId : 0 };
		if ( page ) {
			data.page = page;
		}
		return api( { url: cfg.restUrl + '/preview', method: 'POST', data: data } );
	}

	// Every 300 ms while the modal is open: a changed draft is sent for a preview, one request at a time.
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
			if ( state && key === live.last ) {
				applyLive( data, false );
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
		window.clearInterval( live.loop );
		live.loop = window.setInterval( previewTick, 300 );
	}

	// Closing: stop previewing. Without a save the saved look comes back (the draft may have been previewed).
	function stopPreview( saved ) {
		window.clearInterval( live.loop );
		live.loop = null;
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
		if ( state.tab === 'classes' ) {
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
		var key = JSON.stringify( [ values, page ] );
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
		api( { url: cfg.restUrl + '/preview', method: 'POST', data: { values: values, page: page || {}, post: post || 0 } } ).then( function ( data ) {
			if ( key === watch.key ) {
				applyLive( data, true );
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

	function cancelEntity() {
		var changed = draftKey() !== state.openKey;
		if ( changed && ! window.confirm( t.discard ) ) {
			return;
		}
		stopSync();
		if ( changed ) {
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

	function stopSync() {
		window.clearInterval( state && state.syncLoop );
	}

	function isDirty() {
		return !! ( state && state.draft && JSON.stringify( state.draft ) !== JSON.stringify( state.saved ) ) || !! ( classManager() && classManager().dirty() );
	}

	function closeNow() {
		window.clearInterval( live.loop );
		live.loop = null;
		if ( ! overlay ) {
			return;
		}
		var opener = state && state.opener;
		overlay.parentNode.removeChild( overlay );
		overlay = null;
		state = null;
		if ( opener && typeof opener.focus === 'function' ) {
			opener.focus();
		}
	}

	function requestClose() {
		// In the block editor closing keeps the edits (they are saved with the page): the same as Done.
		if ( state && state.entity ) {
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

	function resetDraft() {
		// It replaces the values of every tab, so it says what goes first.
		if ( ! window.confirm( String( t.resetAsk ).replace( '%1$d', state.draft.variables.length ).replace( '%2$d', state.draft.colors.length ) ) ) {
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

	function tabKeys( event ) {
		var ids = tabs().map( function ( tab ) {
			return tab.id;
		} );
		var index = ids.indexOf( state.tab );
		var next = null;
		if ( event.key === 'ArrowRight' ) {
			next = ids[ ( index + 1 ) % ids.length ];
		} else if ( event.key === 'ArrowLeft' ) {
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
			el( 'header', { class: 'snn-gs-head' }, [
				el( 'div', {}, [
					el( 'h2', { id: 'snn-gs-title', text: t.title } ),
				] ),
				close,
			] ),
			el( 'div', { class: 'snn-gs-tabs', role: 'tablist', 'aria-label': t.tabs, on: { keydown: tabKeys } } ),
			el( 'div', { class: 'snn-gs-body' } ),
			el( 'footer', { class: 'snn-gs-foot' }, [
				el( 'div', { class: 'snn-gs-foot-left' }, [
					el( 'button', { type: 'button', class: 'snn-gs-link snn-gs-reset', text: t.reset, on: { click: resetDraft } } ),
					el( 'p', { class: 'snn-gs-status', role: 'status', 'aria-live': 'polite' } ),
				] ),
				el( 'div', { class: 'snn-gs-foot-right' }, [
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

	function openModal() {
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
		};
		if ( classManager() ) {
			classManager().snapshot();
		}
		overlay = buildShell();
		document.body.appendChild( overlay );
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
						title: t.button,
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

	cfg.open = openModal;
} )();

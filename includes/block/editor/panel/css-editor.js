/**
 * SNN block editor: the CSS group of the Style tab: the code editor with its selectors and variable completion.
 *
 * Part of the editor split of the old layout-blocks.js (see the change notes).
 */
( function ( wp ) {
	const C = snn.controls;
	const I = snn.layoutIcons;
	const { createElement: h, useEffect, useRef } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { create, insert } = wp.richText;
	const { VARIABLE_GROUPS, options } = snn.panel;

	/** The selectors the CSS group's selector list writes: a rule with the selector goes in at the caret. */
	const CSS_SELECTORS = [
		{ value: '%root%', label: __( 'This block (%root%)', 'snn' ) },
		{ value: '%root%:hover', label: __( 'Hover', 'snn' ) },
		{ value: '%root%:focus-visible', label: __( 'Keyboard focus', 'snn' ) },
		{ value: '%root%::before', label: __( 'Before (::before)', 'snn' ) },
		{ value: '%root%::after', label: __( 'After (::after)', 'snn' ) },
		{ value: '%root% > *', label: __( 'Direct children', 'snn' ) },
	];

	/** What an empty CSS editor starts with: the block's own selector, with the caret inside the rule. */
	const CSS_STARTER = '%root% {\n\t\n}';

		/** The longest custom CSS text that is kept (SNN_Style::CSS_MAX in style.php). */
		const CSS_MAX = 20000;

		/** The custom CSS as the front end prints it (clean_css in style.php): no style or script tags or imports, CSS_MAX characters at most. */
		function cleanCss( value ) {
			let css = String( value || '' ).slice( 0, CSS_MAX );
			let before;
			// Removed until nothing is left to remove, then any < that could open a tag becomes its CSS escape (as the PHP does).
			do {
				before = css;
				css = css.replace( /<\/?\s*(style|script)[^>]*>|<!--|-->|@import[^;]*;?/gi, '' );
			} while ( css !== before );
			return css.replace( /<(?=[A-Za-z\/!?])/g, '\\3c ' ).trim();
		}

		/** A class for one CSS text in the editor. The editor scopes the rules with it, as the front end scopes them with snn-c-<md5>. */
		function cssScope( css ) {
			let hash = 2166136261;
			for ( let i = 0; i < css.length; i++ ) {
				hash = Math.imul( hash ^ css.charCodeAt( i ), 16777619 );
			}
			return 'snn-c-' + ( hash >>> 0 ).toString( 16 );
		}

		/** The custom CSS with the block's class in place of its name: %root% and selector both mean the block (scope_css in layout-blocks.php). */
		function scopeCss( css, selector ) {
			const parts = css.split( /([{};])/ );
			let out = '';
			parts.forEach( ( part, i ) => {
				if ( i % 2 === 0 && parts[ i + 1 ] === '{' ) {
					part = part.replace( /(^|[\s,>+~(])selector(?![\w-])/gi, '$1' + selector );
				}
				out += part;
			} );
			return out.split( '%root%' ).join( selector );
		}

		/**
		 * Where the caret is in a CSS value: inside a rule, after the colon of the current declaration. Also the word
		 * before the caret (var( and the dashes count as part of it) and the place where that word starts.
		 */
		function cssValueAt( cm ) {
			const cur = cm.getCursor();
			const before = cm.getRange( { line: 0, ch: 0 }, cur );
			const open = before.lastIndexOf( '{' );
			const declaration = before.slice( Math.max( open, before.lastIndexOf( ';' ) ) + 1 );
			const line = cm.getLine( cur.line ).slice( 0, cur.ch );
			const word = /(?:var\(\s*)?[\w-]*$/.exec( line )[ 0 ];
			return {
				cur,
				word,
				line,
				from: { line: cur.line, ch: cur.ch - word.length },
				prop: ( /([a-z-]+)\s*:[^:]*$/i.exec( declaration ) || [ '', '' ] )[ 1 ].toLowerCase(),
				inValue: open > before.lastIndexOf( '}' ) && declaration.indexOf( ':' ) !== -1,
			};
		}

		/**
		 * Which kind of variable is listed first for a property (the V picker's rule): sizes for a size property, colours
		 * for everything else. Returns 0 for the kind that comes first and 1 for the other.
		 */
		function kindRank( kind, prop ) {
			const sizeProp = /^(margin|padding|gap|row-gap|column-gap|inset|top|right|bottom|left|width|height|min-width|min-height|max-width|max-height|font-size|line-height|letter-spacing|border-width|border-radius|flex-basis|text-indent|outline-offset)/;
			const sizeFirst = sizeProp.test( prop ) && ! /color|fill|stroke|shadow/.test( prop );
			return ( kind === 'size' ) === sizeFirst ? 0 : 1;
		}

		/** One variable as a completion: its name (--black), a swatch for a colour, and the var() text it writes. */
		function variableCompletion( it ) {
			const name = '--' + it.label;
			return {
				text: it.value,
				displayText: name,
				render: function ( elt ) {
					if ( it.color ) {
						const swatch = document.createElement( 'span' );
						swatch.className = 'snn-swatch';
						swatch.style.background = it.color;
						elt.appendChild( swatch );
					}
					elt.appendChild( document.createTextNode( name ) );
				},
			};
		}

		/**
		 * The autocomplete of the CSS editor. In a value (color: , padding: ) it offers the variables first: the same
		 * colours and sizes the V button lists, filtered by what is typed. Then the CodeMirror keyword list, as before.
		 * Anywhere else it is the keyword list alone.
		 */
		function cssHint( cm, options ) {
			const at = cssValueAt( cm );
			// A lone r at the start of a word is the %root% shortcut (Tab): no list opens for it, so Tab can write %root%.
			if ( /(^|[\s{};,>+~(])r$/.test( at.line ) ) {
				return undefined;
			}
			const helper = cm.getHelper( at.cur, 'hint' );
			const keywords = typeof helper === 'function' ? helper( cm, options ) : null;
			if ( ! at.inValue ) {
				return keywords;
			}
			const typed = at.word.replace( /^var\(\s*/, '' ).replace( /^-+/, '' ).toLowerCase();
			const list = [];
			VARIABLE_GROUPS.slice().sort( ( a, b ) => kindRank( a.kind, at.prop ) - kindRank( b.kind, at.prop ) ).forEach( ( g ) =>
				g.items.forEach( ( it ) => {
					if ( it.label.toLowerCase().indexOf( typed ) !== -1 ) {
						list.push( variableCompletion( it ) );
					}
				} )
			);
			// After var( only variables fit, so the keywords are left out there.
			if ( keywords && keywords.list && ! /^var\(/.test( at.word ) ) {
				keywords.list.forEach( ( word ) => list.push( word ) );
			}
			// The caret is inside an auto-closed var( ): the closing bracket after the caret is replaced with the variable.
			const closes = /^var\(/.test( at.word ) && cm.getRange( at.cur, { line: at.cur.line, ch: at.cur.ch + 1 } ) === ')';
			return { list, from: at.from, to: closes ? { line: at.cur.line, ch: at.cur.ch + 1 } : at.cur };
		}

	/** The custom CSS of a view, where the block keeps it (SNN_Style::block_css()): a site breakpoint's text is in customCssViews. */
	const VIEW_KEY = { Desktop: 'customCss', Tablet: 'customCssTablet', Mobile: 'customCssMobile' };
	const viewCss = ( a, device ) => ( VIEW_KEY[ device ] ? a[ VIEW_KEY[ device ] ] : ( a.customCssViews || {} )[ device ] ) || '';
	function viewCssPatch( a, device, text ) {
		if ( VIEW_KEY[ device ] ) {
			return { [ VIEW_KEY[ device ] ]: text };
		}
		const all = { ...( a.customCssViews || {} ), [ device ]: text };
		if ( ! text ) {
			delete all[ device ];
		}
		return { customCssViews: all };
	}

	/**
	 * A block's whole custom CSS: Desktop, then Tablet and Mobile each in its media query. The same text as
	 * SNN_Style::block_css() in style.php: keep the two in step.
	 */
	function blockCss( a ) {
		let css = cleanCss( a.customCss );
		snn.views.ids().forEach( ( id ) => {
			const text = cleanCss( viewCss( a, snn.views.device( id ) ) );
			if ( text ) {
				css += ( css ? '\n' : '' ) + '@media (max-width:' + parseInt( snn.views.width( snn.views.device( id ) ), 10 ) + 'px){' + text + '}';
			}
		} );
		return css;
	}

	/**
	 * CSSLint for the editor. %root% is not CSS, so it is read as a class of the same length (.root_): the markers stay
	 * on the right columns. The rules are the ones WordPress gives the code editor (settings.csslint).
	 */
	function lintOption( editor ) {
		const CM = window.wp && wp.CodeMirror;
		const base = CM && CM.lint && CM.lint.css;
		if ( ! base || ! window.CSSLint ) {
			return false;
		}
		return {
			getAnnotations: ( text, options ) => base( text.replace( /%root%/g, '.root_' ), options ),
			options: Object.assign( {}, ( editor && editor.csslint ) || {} ),
		};
	}

	/**
	 * A textarea made into the code editor: wp.codeEditor with the variable autocomplete, the %root% Tab shortcut and
	 * lint. onChange gets the text after each change by the author. Returns the CodeMirror, or null without the code
	 * editor (syntax highlighting off in the user's profile).
	 */
	function codeEditor( node, editor, onChange, css = true ) {
		if ( ! node || ! editor || ! window.wp || ! wp.codeEditor ) {
			return null;
		}
		const ed = wp.codeEditor.initialize( node, editor ).codemirror;
		ed.setOption( 'lineWrapping', true );
		ed.on( 'change', ( c, change ) => {
			if ( change.origin !== 'setValue' ) {
				onChange( c.getValue() );
			}
		} );
		// HTML and JavaScript (the Code block): WordPress's own hints and lint for that language, nothing of ours.
		if ( ! css ) {
			return ed;
		}
		// The autocomplete: cssHint (variables in a value, then the keywords). Typing - or ( in a value opens it as well.
		ed.setOption( 'hintOptions', Object.assign( {}, ed.getOption( 'hintOptions' ) || {}, { hint: cssHint, completeSingle: false } ) );
		ed.setOption( 'lint', lintOption( editor ) );
		ed.on( 'inputRead', ( c, change ) => {
			const typed = change.text.join( '' );
			if ( change.origin === '+input' && ( typed === '-' || typed === '(' ) && cssValueAt( c ).inValue ) {
				c.showHint( { completeSingle: false } );
			}
		} );
		// Tab after a lone r (at the start of a word) writes the block's selector. Any other Tab indents.
		ed.setOption(
			'extraKeys',
			Object.assign( {}, ed.getOption( 'extraKeys' ) || {}, {
				Tab: ( c ) => {
					// A completion left open by the r (no list shows for it) would reopen on the new text: close it first.
					if ( c.state.completionActive ) {
						c.state.completionActive.close();
					}
					const at = c.getCursor();
					if ( /(^|[\s{};,>+~(])r$/.test( c.getLine( at.line ).slice( 0, at.ch ) ) ) {
						c.replaceRange( '%root%', { line: at.line, ch: at.ch - 1 }, at );
					} else {
						c.execCommand( 'defaultTab' );
					}
				},
			} )
		);
		return ed;
	}

	/**
	 * Moves the declarations of the plain %root% { } rules into the Style controls: each property that a control writes
	 * (a row of the style table with that CSS property and no composer) and whose value the control takes. The rest stays
	 * as CSS; an emptied rule is removed. Returns { css, attrs, moved: [ property … ] }.
	 */
	function moveToControls( css ) {
		const rows = ( snn.data && snn.data.styleTable ) || [];
		const byProp = {};
		rows.forEach( ( row ) => {
			const rule = row[ 4 ] || {};
			if ( row[ 1 ] && ! rule.compose && ! byProp[ row[ 1 ] ] ) {
				byProp[ row[ 1 ] ] = row;
			}
		} );
		const attrs = {};
		const moved = [];
		// Only top-level rules whose whole selector is %root% (not inside @media, not %root%:hover).
		let depth = 0;
		let out = '';
		const re = /%root%\s*\{([^{}]*)\}/g;
		let last = 0;
		let m;
		while ( ( m = re.exec( css ) ) ) {
			const before = css.slice( last, m.index );
			for ( let i = 0; i < before.length; i++ ) {
				depth += before[ i ] === '{' ? 1 : before[ i ] === '}' ? -1 : 0;
			}
			const lead = css.slice( 0, m.index ).replace( /\s+$/, '' );
			const startsRule = ! lead || /[{};]$/.test( lead );
			out += before;
			last = re.lastIndex;
			if ( depth !== 0 || ! startsRule ) {
				out += m[ 0 ];
				continue;
			}
			const keep = [];
			m[ 1 ].split( ';' ).forEach( ( decl ) => {
				const d = decl.trim();
				if ( ! d ) {
					return;
				}
				const colon = d.indexOf( ':' );
				const prop = d.slice( 0, colon ).trim().toLowerCase();
				const value = d.slice( colon + 1 ).trim();
				const row = colon > 0 && ! /!important/i.test( value ) ? byProp[ prop ] : null;
				const ok = row ? snn.styleProps.check( row[ 2 ], value, row[ 3 ] || [] ) : '';
				if ( row && ok && attrs[ row[ 0 ] ] === undefined ) {
					attrs[ row[ 0 ] ] = ok;
					moved.push( prop );
				} else {
					keep.push( '\t' + d + ';' );
				}
			} );
			if ( keep.length ) {
				out += '%root% {\n' + keep.join( '\n' ) + '\n}';
			}
		}
		out += css.slice( last );
		return { css: out.replace( /\n{3,}/g, '\n\n' ).trim(), attrs, moved };
	}

	/**
	 * The code editor with its tools: the selector list, Move to controls and Expand, and a counter under the text.
	 * An empty editor starts with %root% { } (with starter). A value set from outside (another block, an undo) reaches the
	 * open editor too. fill: the editor takes the height of its box (the drawer).
	 */
	function CssEditor( { value, onChange, editor, label, starter = true, fill = false, onMove, onExpand, expandLabel, note, lang = 'css', hint, max = CSS_MAX } ) {
		const area = useRef( null );
		const cm = useRef( null );
		const latest = useRef( onChange );
		latest.current = onChange;
		const useCode = !! ( editor && window.wp && wp.codeEditor );
		const text = value || '';

		useEffect( () => {
			if ( ! useCode || ! area.current ) {
				return undefined;
			}
			area.current.value = text;
			const ed = codeEditor( area.current, editor, ( v ) => latest.current( v ), lang === 'css' );
			cm.current = ed;
			if ( fill ) {
				ed.setSize( null, '100%' );
			}
			if ( ! ed.getValue() && starter ) {
				// The selector is there to write in. Nothing is saved until the author types.
				ed.setValue( CSS_STARTER );
				ed.setCursor( { line: 1, ch: 1 } );
			}
			return () => {
				cm.current = null;
				ed.toTextArea();
			};
		}, [] );

		useEffect( () => {
			const ed = cm.current;
			if ( ! ed || text === ed.getValue() || ( ! text && starter && ed.getValue() === CSS_STARTER ) ) {
				return;
			}
			const at = ed.getCursor();
			ed.setValue( text || ( starter ? CSS_STARTER : '' ) );
			if ( text ) {
				ed.setCursor( at );
			} else if ( starter ) {
				ed.setCursor( { line: 1, ch: 1 } );
			}
		}, [ text ] );

		// Writes a rule at the caret: the selector, a brace pair and an empty middle line with the caret on it.
		const insertRule = ( rule ) => {
			const ed = cm.current;
			if ( ed ) {
				const at = ed.getCursor();
				const lead = ed.getLine( at.line ).slice( 0, at.ch ).trim() ? '\n' : '';
				ed.replaceRange( lead + rule, at );
				ed.setCursor( { line: at.line + ( lead ? 1 : 0 ) + 1, ch: 1 } );
				ed.focus();
				return;
			}
			const node = area.current;
			if ( node ) {
				const start = node.selectionStart || 0;
				const end = node.selectionEnd || start;
				const before = node.value.slice( 0, start );
				const lead = before.split( '\n' ).pop().trim() ? '\n' : '';
				latest.current( before + lead + rule + node.value.slice( end ) );
			}
		};

		const field = useCode
			? h( 'textarea', { ref: area, className: 'snn-input snn-css', rows: 12, spellCheck: false, defaultValue: text, 'aria-label': label } )
			: h( 'textarea', {
					ref: area,
					className: 'snn-input snn-css',
					rows: 12,
					spellCheck: false,
					value: text,
					placeholder: starter ? CSS_STARTER : '',
					'aria-label': label,
					onChange: ( e ) => latest.current( e.target.value ),
			  } );

		const count = text.length;
		const level = max && count > max ? 'is-over' : max && count > max * 0.9 ? 'is-near' : '';

		return h(
			'div',
			{ className: 'snn-css-editor' + ( fill ? ' is-fill' : '' ) },
			h(
				'div',
				{ className: 'snn-css-tools' },
				starter
					? h(
							'select',
							{
								className: 'snn-select snn-css-selector',
								value: '',
								'aria-label': __( 'Insert a selector', 'snn' ),
								onChange: ( e ) => e.target.value && insertRule( e.target.value + ' {\n\t\n}' ),
							},
							h( 'option', { value: '' }, __( 'Add rule', 'snn' ) ),
							CSS_SELECTORS.map( ( o ) => h( 'option', { key: o.value, value: o.value }, o.label ) )
					  )
					: h( 'span', { className: 'snn-css-tools-label' }, label ),
				onMove
					? h( 'button', { type: 'button', className: 'snn-css-btn', onClick: onMove, title: __( 'Move the declarations of %root% { } that a Style control can hold into those controls', 'snn' ) }, __( '→ Controls', 'snn' ) )
					: null,
				onExpand
					? h( 'button', { type: 'button', className: 'snn-css-btn snn-css-expand', onClick: onExpand, 'aria-label': expandLabel || __( 'Open in the code drawer (Ctrl+Shift+E)', 'snn' ), title: expandLabel || __( 'Open in the code drawer (Ctrl+Shift+E)', 'snn' ) }, '⤢' )
					: null
			),
			note ? h( 'span', { className: 'snn-css-note' }, note ) : null,
			h( 'div', { className: 'snn-css-field' }, field ),
			h(
				'div',
				{ className: 'snn-css-foot' },
				h( 'span', { className: 'snn-css-hint' }, hint || ( starter ? __( 'Use %root% for this block. Type r and press Tab to insert it.', 'snn' ) : __( 'Plain CSS, printed as written.', 'snn' ) ) ),
				h(
					'span',
					{ className: 'snn-css-count ' + level, title: max ? __( 'Characters used of the limit. Text past the limit is not saved.', 'snn' ) : __( 'Characters', 'snn' ) },
					max ? count.toLocaleString() + ' / ' + max.toLocaleString() : count.toLocaleString()
				)
			)
		);
	}

	/** The view the editor shows (Desktop, Tablet or Mobile). */
	function useDevice() {
		return wp.data.useSelect( ( select ) => snn.views.now( select ), [] );
	}

	/**
	 * The CSS group's page. On the block itself (views: true) each view has its own text: Tablet and Mobile are printed
	 * in their media query, as every other value of those views. A class or a state has one text: in Tablet or Mobile a
	 * note says to write the media query by hand. The pane hands its text to the code drawer too (snn.cssDrawer).
	 */
	function CssPane( { a, set, editor, views = false, scope = '' } ) {
		const device = useDevice();
		const viewOn = views && !! snn.views.key( device );
		const key = viewOn ? VIEW_KEY[ device ] || device : 'customCss';
		const value = viewCss( a, viewOn ? device : 'Desktop' );
		const onChange = ( v ) => set( viewCssPatch( a, viewOn ? device : 'Desktop', v ) );
		const width = viewOn ? snn.views.width( device ) : 0;
		const name = snn.views.name( device );
		const label = ( scope || __( 'Block', 'snn' ) ) + ( viewOn ? ' · ' + name + ' (≤' + width + 'px)' : views ? ' · Desktop' : '' );
		const onMove =
			key === 'customCss'
				? () => {
						const r = moveToControls( value );
						if ( ! r.moved.length ) {
							wp.data.dispatch( 'core/notices' ).createNotice( 'info', __( 'Nothing to move: no declaration of a plain %root% { } rule matches a Style control.', 'snn' ), { type: 'snackbar', id: 'snn-css-move' } );
							return;
						}
						set( Object.assign( {}, r.attrs, { customCss: r.css } ) );
						wp.data.dispatch( 'core/notices' ).createNotice( 'info', sprintf( /* translators: %s: CSS properties */ __( 'Moved to the Style controls: %s', 'snn' ), r.moved.join( ', ' ) ), { type: 'snackbar', id: 'snn-css-move' } );
				  }
				: null;
		const note = ! views && device !== 'Desktop' ? sprintf( /* translators: %s: view name */ __( 'This text is for every view. For %s only, write a @media (max-width: …) rule.', 'snn' ), name ) : viewOn ? sprintf( /* translators: 1: view, 2: width */ __( '%1$s CSS: printed inside @media (max-width: %2$dpx).', 'snn' ), name, width ) : '';

		const binding = { id: label, value, onChange, label, editor, views, onMove, note };
		useEffect( () => {
			snn.cssDrawer && snn.cssDrawer.bind( binding );
		} );
		useEffect( () => () => snn.cssDrawer && snn.cssDrawer.unbind( binding.id ), [ label ] );

		return h(
			'div',
			{ className: 'snn-css-pane' },
			h( CssEditor, {
				key,
				value,
				onChange,
				editor,
				label,
				onMove,
				note,
				onExpand: () => snn.cssDrawer && snn.cssDrawer.open( 'block' ),
			} )
		);
	}

	Object.assign( snn.panel, { CssPane, CssEditor, cleanCss, cssScope, scopeCss, blockCss, viewCss, viewCssPatch, codeEditor, moveToControls, CSS_MAX } );
} )( window.wp );

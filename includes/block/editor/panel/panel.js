/**
 * SNN block editor: the panel (the inspector): the header, the Content and Style tabs, and the sub-panels.
 *
 * Part of the editor split of the old layout-blocks.js (see the change notes).
 */
( function ( wp ) {
	const C = snn.controls;
	const I = snn.layoutIcons;
	const { createElement: h, Fragment, useState, useEffect } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { Row, SwitchRow, Accordion, Select, Segmented, Group, Disclosure, Switch, effectiveValues, tipAttr, closeStep } = C;
	const { HeadIcons, ClassesEditor, AttributesEditor, ConditionsEditor, InteractionsEditor } = snn.blockTools;
	const { AnimationsPane, stateOf } = snn.animationPane;
	const { Button } = wp.components;
	const { create } = wp.richText;
	const data = snn.data.controls || {};
	const { BoxModel, CssPane, Glyph, LayoutFields, POST_TYPE_OPTIONS, QueryFields, STYLE_PAGES, STYLE_LABEL, StyleRow, ViewNote, changedQuery, globalLayer, groupChanged, options } = snn.panel;

	/**
	 * The place in the panel: the tab, the sub-panel (null, or conditions, interactions, animations) and the Style group.
	 * The block's Edit unmounts when another block is selected, so the place is kept here instead. The next block opens
	 * where the last one was left. It lasts for the editor session; a reload starts on Content.
	 */
	const panelPlace = { tab: 'default', sub: null, stylePage: 'layout', state: '', cls: '' };

	/**
	 * A part of the Content tab that the hover state does not change: it is inert while the hover state is on (the wrapper
	 * is dimmed by controls.css). The style rows of the same tab are outside it.
	 */
	function ContentRest( { hovering, children } ) {
		return h(
			'div',
			{
				className: 'snn-content-rest',
				ref: ( el ) => {
					if ( el ) {
						el.inert = !! hovering;
					}
				},
			},
			children
		);
	}

	/**
	 * The layer the Style values are read from while a state is on (hover, focus and the others of SNN_Style::STATES):
	 * the state's values (base and views), with the normal values as their inheritance (__inherit, see controls.js
	 * effectiveValues()).
	 */
	function stateLayer( a, id ) {
		const hs = snn.styleProps.stateValues( a, id );
		return { ...( hs.base || {} ), customCss: hs.css || '', responsive: snn.globalClasses.viewsOf( hs ), __inherit: a };
	}

	/**
	 * Writes a Style value to a state, in the shape a state keeps: a base value, or a view's values (the responsive shape
	 * the panel's helpers write), in the states attribute. One set is one undo step.
	 */
	function stateWriter( a, set, id ) {
		return ( patch ) => {
			const hs = snn.styleProps.stateValues( a, id );
			const next = { base: { ...( hs.base || {} ) }, ...snn.globalClasses.viewsOf( hs ), css: hs.css || '' };
			// A class state keeps its place and label, and stays while it sets nothing (it was added on purpose).
			const isClass = snn.styleProps.isCustomState( id );
			if ( snn.styleProps.isClassState( id ) ) {
				next.on = hs.on || 'self';
			}
			if ( isClass ) {
				next.label = hs.label || '';
			}
			if ( hs.content !== undefined ) {
				next.content = hs.content;
			}
			Object.keys( patch ).forEach( ( k ) => {
				if ( k === 'customCss' ) {
					next.css = patch[ k ] || '';
				} else if ( k === 'responsive' ) {
					const views = patch.responsive || {};
					snn.views.ids().forEach( ( id ) => ( next[ id ] = { ...( views[ id ] || {} ) } ) );
				} else if ( patch[ k ] === '' || patch[ k ] === undefined ) {
					delete next.base[ k ];
				} else {
					next.base[ k ] = patch[ k ];
				}
			} );
			const states = { ...( a.states || {} ) };
			if ( isClass || stateUsed( next ) ) {
				states[ id ] = next;
			} else {
				delete states[ id ];
			}
			set( { states } );
		};
	}

	/** True when a state's values set anything on any level. */
	function stateUsed( hs ) {
		return !! ( hs && ( hs.css || [ 'base' ].concat( snn.views.ids() ).some( ( v ) => Object.keys( hs[ v ] || {} ).length > 0 ) ) );
	}

	/** The states the menu offers, id => selector (SNN_Style::STATES). */
	function stateSelectors() {
		return ( snn.data && snn.data.states ) || { hover: ':hover' };
	}

	/** The states the block sets something in (their menu items show a dot), class states included. */
	function usedStates( a ) {
		return snn.styleProps.stateIds( a ).filter( ( id ) => stateUsed( snn.styleProps.stateValues( a, id ) ) );
	}

	/** The class states of a block, in their order: id, class name, place and label. */
	function classStates( a ) {
		return snn.styleProps.stateIds( a )
			.filter( ( id ) => snn.styleProps.isClassState( id ) )
			.map( ( id ) => {
				const hs = snn.styleProps.stateValues( a, id );
				return { id, name: snn.styleProps.className( id ), on: hs.on || 'self', label: hs.label || '' };
			} );
	}

	/** The selector states of a block, in their order: id, selector text and label. */
	function selStates( a ) {
		return snn.styleProps.stateIds( a )
			.filter( ( id ) => snn.styleProps.isSelState( id ) )
			.map( ( id ) => ( { id, text: snn.styleProps.selText( id ), label: snn.styleProps.stateValues( a, id ).label || '' } ) );
	}

	/** The pseudo-element presets of the state menu: one click adds the selector state and opens it. */
	const PSEUDO_PRESETS = [
		{ text: '&::before', name: __( 'Before', 'snn' ) },
		{ text: '&::after', name: __( 'After', 'snn' ) },
		{ text: '&::placeholder', name: __( 'Placeholder', 'snn' ) },
		{ text: '&::selection', name: __( 'Selection', 'snn' ) },
		{ text: '&::marker', name: __( 'Marker', 'snn' ) },
	];
	/** Examples under the selector field: a click puts them in. */
	const SEL_EXAMPLES = [ '& > svg', '& a', '& a:hover', '&:not(:last-child)', '&:nth-child(3n)', '&:checked', '&:disabled', '&:visited' ];

	/**
	 * The form that adds or changes a selector state: the selector ('&' is this block) and a label. The selector it writes
	 * is checked as it is typed (SNN_Style::sel_state_text()). taken: the selectors the block already has.
	 */
	function SelStateForm( { initial, taken, onSave, onCancel } ) {
		const [ text, setText ] = useState( initial ? initial.text : '' );
		const [ label, setLabel ] = useState( initial ? initial.label : '' );
		const [ error, setError ] = useState( '' );
		const clean = snn.styleProps.selState( text );
		const known = clean && snn.styleProps.selSupported( clean );
		const save = () => {
			if ( ! clean ) {
				setError( __( 'Use a selector with & for this block, such as & > svg, & a or &:nth-child(3n). Each comma part is scoped to the block; braces, ; @ < / and \\ are not allowed, and a pseudo-element must come last.', 'snn' ) );
				return;
			}
			if ( ! known ) {
				setError( __( 'This browser does not know that selector. Check the spelling (for example :nth-child(2n), ::after).', 'snn' ) );
				return;
			}
			if ( taken.indexOf( clean ) !== -1 && ( ! initial || initial.text !== clean ) ) {
				setError( __( 'This block already has a state for that selector.', 'snn' ) );
				return;
			}
			onSave( { text: clean, label: label.trim() } );
		};
		return h(
			'div',
			{ className: 'snn-class-form' },
			h( 'label', { className: 'snn-class-form__label' }, __( 'Selector (& = this block)', 'snn' ) ),
			h( 'input', {
				type: 'text',
				className: 'snn-class-form__input is-code',
				value: text,
				placeholder: '& > svg',
				autoFocus: true,
				spellCheck: false,
				onChange: ( e ) => {
					setText( e.target.value );
					setError( '' );
				},
				onKeyDown: ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						save();
					}
				},
			} ),
			h(
				'div',
				{ className: 'snn-class-form__chips' },
				h( 'span', { className: 'snn-class-form__hint' }, __( 'Examples', 'snn' ) ),
				SEL_EXAMPLES.map( ( c ) =>
					h( 'button', { key: c, type: 'button', className: 'snn-class-chip' + ( c === clean ? ' is-on' : '' ), onClick: () => {
						setText( c );
						setError( '' );
					} }, c )
				)
			),
			h( 'code', { className: 'snn-class-form__sel' + ( text && ! known ? ' is-bad' : '' ) }, clean ? clean.replace( /&/g, 'this-block' ) + ( known ? '' : '  ✕ ' + __( 'unknown to the browser', 'snn' ) ) : text ? __( 'Not a selector this field takes', 'snn' ) : 'this-block > svg' ),
			h( 'label', { className: 'snn-class-form__label' }, __( 'Label (optional)', 'snn' ) ),
			h( 'input', { type: 'text', className: 'snn-class-form__input', value: label, placeholder: __( 'Icon', 'snn' ), onChange: ( e ) => setLabel( e.target.value ) } ),
			error ? h( 'p', { className: 'snn-class-form__error', role: 'alert' }, error ) : null,
			h(
				'div',
				{ className: 'snn-class-form__actions' },
				h( 'button', { type: 'button', className: 'snn-class-btn', onClick: onCancel }, __( 'Cancel', 'snn' ) ),
				h( 'button', { type: 'button', className: 'snn-class-btn is-primary', onClick: save }, initial ? __( 'Save', 'snn' ) : __( 'Add state', 'snn' ) )
			)
		);
	}

	/**
	 * Under the Style head while a state is on: the Content field of a ::before/::after state, the note when a ::before
	 * state meets the block's overlay (which is the block's ::before), and the transition hint (a hover that has values on a
	 * block with no transition snaps; one button adds 0.3s to the block or class being styled).
	 */
	function StateExtras( { a, L, set, Lset, stateNow, selNow, onPick } ) {
		const sp = snn.styleProps;
		const hs = sp.stateValues( a, stateNow );
		const out = [];
		if ( selNow && sp.allBeforeAfter( selNow.text ) ) {
			out.push(
				h(
					'div',
					{ key: 'content', className: 'snn-state-content' },
					h( 'label', { className: 'snn-class-form__label', htmlFor: 'snn-state-content' }, __( 'Content', 'snn' ) ),
					h( 'input', {
						id: 'snn-state-content',
						type: 'text',
						className: 'snn-class-form__input',
						value: hs.content || '',
						placeholder: __( 'Empty: a box to style (line, overlay, badge)', 'snn' ),
						onChange: ( e ) => {
							const states = { ...( a.states || {} ) };
							states[ stateNow ] = { ...hs, content: e.target.value };
							set( { states } );
						},
					} )
				)
			);
		}
		if ( selNow && sp.hasBefore( selNow.text ) && sp.overlay( a ).length ) {
			const afterId = sp.SEL_PREFIX + '&::after';
			out.push(
				h(
					'p',
					{ key: 'overlay', className: 'snn-hint snn-state-warn', role: 'status' },
					__( 'This block has an overlay, and the overlay is its ::before, so this state is not drawn. Use ::after instead.', 'snn' ),
					' ',
					( a.states || {} )[ afterId ] || selNow.text !== '&::before' ? null : h( 'button', { type: 'button', className: 'snn-link-btn', onClick: () => {
						const states = {};
						Object.keys( a.states || {} ).forEach( ( k ) => {
							states[ k === stateNow ? afterId : k ] = a.states[ k ];
						} );
						set( { states } );
						onPick( afterId );
					} }, __( 'Move to ::after', 'snn' ) )
				)
			);
		}
		if ( selNow && sp.hasAfter( selNow.text ) && sp.shapes( a ).length ) {
			out.push( h( 'p', { key: 'shapes', className: 'snn-hint snn-state-warn', role: 'status' }, __( 'This block has a shape divider, and that is its ::after, so this state is not drawn. Use ::before instead.', 'snn' ) ) );
		}
		const live = [ 'hover', 'focus', 'focus-within', 'active' ].indexOf( stateNow ) !== -1 || ( selNow && ! sp.targetsOther( selNow.text ) && /:(hover|focus|active)/.test( selNow.text ) );
		const lhs = sp.stateValues( L, stateNow );
		const used = !! ( lhs && [ 'base' ].concat( snn.views.ids() ).some( ( v ) => Object.keys( lhs[ v ] || {} ).length ) );
		const hasTransition = !! ( L.transitionDuration || ( L.__classes || [] ).some( ( c ) => c.layer && c.layer.transitionDuration ) );
		if ( live && used && ! hasTransition ) {
			out.push(
				h(
					'p',
					{ key: 'transition', className: 'snn-hint snn-state-tip' },
					__( 'No transition: this state snaps on and off.', 'snn' ),
					' ',
					h( 'button', { type: 'button', className: 'snn-link-btn', onClick: () => Lset( { transitionDuration: '0.3s' } ) }, __( 'Add 0.3s', 'snn' ) )
				)
			);
		}
		return out.length ? h( Fragment, null, out ) : null;
	}

	/** Where a class state's class sits, as the menu and the form name it. */
	const CLASS_ON = [
		{ value: 'self', label: __( 'This block', 'snn' ) },
		{ value: 'parent', label: __( 'Parent', 'snn' ) },
		{ value: 'ancestor', label: __( 'Ancestor', 'snn' ) },
	];

	/** The selector a class state writes, with "this-block" for the block (shown in the form and the menu). */
	function classSelector( name, on ) {
		const n = '.' + ( name || 'class' );
		return on === 'parent' ? n + ' > this-block' : on === 'ancestor' ? n + ' this-block' : 'this-block' + n;
	}

	/**
	 * The classes the page already uses, for the class state form: every class an interaction adds, removes or toggles,
	 * and every class written in a block's Classes field. The editor's own (snn-) are left out.
	 */
	function pageClasses() {
		const store = wp.data.select( 'core/block-editor' );
		const seen = {};
		const add = ( text ) =>
			String( text || '' )
				.split( /\s+/ )
				.filter( ( c ) => c && c.indexOf( 'snn-' ) !== 0 && snn.styleProps.CLASS_NAME_OK.test( c ) )
				.forEach( ( c ) => {
					seen[ c ] = ( seen[ c ] || 0 ) + 1;
				} );
		( store.getClientIdsWithDescendants ? store.getClientIdsWithDescendants() : [] ).forEach( ( cid ) => {
			const at = store.getBlockAttributes( cid ) || {};
			( Array.isArray( at.interactions ) ? at.interactions : [] ).forEach( ( ix ) => {
				if ( /Class$/.test( ix.action || '' ) ) {
					add( ix.value );
				}
			} );
			add( at.cssClasses );
		} );
		return Object.keys( seen ).sort( ( x, y ) => seen[ y ] - seen[ x ] ).slice( 0, 12 );
	}

	/**
	 * The form that adds or changes a class state: the class, where it sits (this block, parent, ancestor), and a label for
	 * the menu. The selector it writes is shown as it is typed. taken: the class names the block already has a state for.
	 */
	function ClassStateForm( { initial, taken, onSave, onCancel } ) {
		const [ name, setName ] = useState( initial ? initial.name : '' );
		const [ on, setOn ] = useState( initial ? initial.on : 'ancestor' );
		const [ label, setLabel ] = useState( initial ? initial.label : '' );
		const [ error, setError ] = useState( '' );
		const suggestions = wp.element.useMemo( pageClasses, [] );
		const clean = name.trim().replace( /^\./, '' );
		const save = () => {
			if ( ! snn.styleProps.CLASS_NAME_OK.test( clean ) ) {
				setError( __( 'Use a class name: letters, numbers, - and _, not starting with a number.', 'snn' ) );
				return;
			}
			if ( taken.indexOf( clean ) !== -1 && ( ! initial || initial.name !== clean ) ) {
				setError( __( 'This block already has a state for that class.', 'snn' ) );
				return;
			}
			onSave( { name: clean, on, label: label.trim() } );
		};
		return h(
			'div',
			{ className: 'snn-class-form' },
			h( 'label', { className: 'snn-class-form__label' }, __( 'Class', 'snn' ) ),
			h( 'input', {
				type: 'text',
				className: 'snn-class-form__input is-code',
				value: name,
				placeholder: 'is-open',
				autoFocus: true,
				spellCheck: false,
				onChange: ( e ) => {
					setName( e.target.value );
					setError( '' );
				},
				onKeyDown: ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						save();
					}
				},
			} ),
			suggestions.length
				? h(
						'div',
						{ className: 'snn-class-form__chips' },
						h( 'span', { className: 'snn-class-form__hint' }, __( 'Used on this page', 'snn' ) ),
						suggestions.map( ( c ) =>
							h( 'button', { key: c, type: 'button', className: 'snn-class-chip' + ( c === clean ? ' is-on' : '' ), onClick: () => {
								setName( c );
								setError( '' );
							} }, c )
						)
				  )
				: null,
			h( 'label', { className: 'snn-class-form__label' }, __( 'Class is on', 'snn' ) ),
			h(
				'div',
				{ className: 'snn-class-seg', role: 'radiogroup' },
				CLASS_ON.map( ( o ) =>
					h( 'button', { key: o.value, type: 'button', role: 'radio', 'aria-checked': on === o.value ? 'true' : 'false', className: on === o.value ? 'is-on' : '', onClick: () => setOn( o.value ) }, o.label )
				)
			),
			h( 'code', { className: 'snn-class-form__sel' }, classSelector( clean, on ) ),
			h( 'label', { className: 'snn-class-form__label' }, __( 'Label (optional)', 'snn' ) ),
			h( 'input', { type: 'text', className: 'snn-class-form__input', value: label, placeholder: __( 'Open', 'snn' ), onChange: ( e ) => setLabel( e.target.value ) } ),
			error ? h( 'p', { className: 'snn-class-form__error', role: 'alert' }, error ) : null,
			h(
				'div',
				{ className: 'snn-class-form__actions' },
				h( 'button', { type: 'button', className: 'snn-class-btn', onClick: onCancel }, __( 'Cancel', 'snn' ) ),
				h( 'button', { type: 'button', className: 'snn-class-btn is-primary', onClick: save }, initial ? __( 'Save', 'snn' ) : __( 'Add state', 'snn' ) )
			)
		);
	}

	/** The groups and names of the state menu. A state the server adds without a name here shows its selector. */
	const STATE_MENU = [
		{ title: __( 'Common', 'snn' ), ids: [ 'hover', 'focus', 'active', 'focus-within' ] },
		{ title: __( 'Structure', 'snn' ), ids: [ 'first', 'last', 'odd', 'even' ] },
	];
	const STATE_NAMES = {
		hover: __( 'Hover', 'snn' ),
		focus: __( 'Focus', 'snn' ),
		active: __( 'Active', 'snn' ),
		'focus-within': __( 'Focus inside', 'snn' ),
		first: __( 'First', 'snn' ),
		last: __( 'Last', 'snn' ),
		odd: __( 'Odd', 'snn' ),
		even: __( 'Even', 'snn' ),
	};

	/** The cursor glyph of the states button (the Bricks selector button is the model). */
	function CursorGlyph() {
		return h(
			'svg',
			{ viewBox: '0 0 24 24', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false' },
			h( 'path', { d: 'M2.8 2.8l8.4 19.1a.75.75 0 0 0 1.4-.1l1.9-7.2a1.5 1.5 0 0 1 1.1-1.1l7.2-1.9a.75.75 0 0 0 .1-1.4L3.8 1.8a.75.75 0 0 0-1 1z', fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinejoin: 'round' } )
		);
	}

	/**
	 * The ID bar of the header: the block's ID (read only: IDs are set by themselves), the state being edited as a chip
	 * with its selector and an x back to Normal, and the states button that opens the state menu. disabled: the block
	 * has no states (supports.hover false); the bar then shows the ID only.
	 */
	function StateBar( { id, target, onClear, actions, state, used, disabled, onPick, classList, onSaveClass, onRemoveClass, selList, onSaveSel, onRemoveSel } ) {
		const { usePopoverClose, usePopPlacement, inBody } = C;
		const [ open, setOpen ] = useState( false );
		// The class state form: null, 'new', or the id of the class state being changed.
		const [ form, setForm ] = useState( null );
		const wrap = wp.element.useRef( null );
		const pop = wp.element.useRef( null );
		usePopoverClose( open, [ wrap, pop ], () => setOpen( false ), pop );
		usePopPlacement( open, wrap, pop );
		const selectors = stateSelectors();
		const pick = ( v ) => {
			setOpen( false );
			setForm( null );
			onPick( v );
		};
		const classes = classList || [];
		const sels = selList || [];
		const current = classes.find( ( c ) => c.id === state );
		const currentSel = sels.find( ( c ) => c.id === state );
		// The selector form: null, 'new', or the id of the selector state being changed.
		const [ selForm, setSelForm ] = useState( null );
		const selItem = ( c ) =>
			h(
				'div',
				{ key: c.id, className: 'snn-pop-item snn-state-item snn-class-item' + ( state === c.id ? ' is-on' : '' ) },
				h(
					'button',
					{ type: 'button', className: 'snn-class-item__pick', 'aria-pressed': state === c.id ? 'true' : 'false', onClick: () => pick( state === c.id ? '' : c.id ) },
					c.label ? h( 'span', { className: 'snn-state-name' }, c.label ) : null,
					h( 'code', { className: 'snn-state-sel' + ( c.label ? '' : ' is-alone' ), title: c.text }, c.text ),
					used.indexOf( c.id ) !== -1 ? h( 'span', { className: 'snn-state-used', 'aria-label': __( 'Has values', 'snn' ) } ) : null
				),
				h( 'button', { type: 'button', className: 'snn-class-item__act', 'aria-label': __( 'Change selector state', 'snn' ), title: __( 'Change', 'snn' ), onClick: () => setSelForm( c.id ) }, '✎' ),
				h( 'button', { type: 'button', className: 'snn-class-item__act', 'aria-label': __( 'Delete selector state', 'snn' ), title: __( 'Delete', 'snn' ), onClick: () => onRemoveSel( c.id ) }, '×' )
			);
		const presetItem = ( p ) => {
			const sid = snn.styleProps.SEL_PREFIX + p.text;
			return h(
				'button',
				{
					key: sid,
					type: 'button',
					className: 'snn-pop-item snn-state-item' + ( state === sid ? ' is-on' : '' ),
					'aria-pressed': state === sid ? 'true' : 'false',
					onClick: () => {
						if ( state === sid ) {
							pick( '' );
							return;
						}
						pick( sels.some( ( c ) => c.id === sid ) ? sid : onSaveSel( '', { text: p.text, label: '' } ) );
					},
				},
				h( 'span', { className: 'snn-state-name' }, p.name ),
				h( 'code', { className: 'snn-state-sel' }, p.text.slice( 1 ) ),
				used.indexOf( sid ) !== -1 ? h( 'span', { className: 'snn-state-used', 'aria-label': __( 'Has values', 'snn' ) } ) : null
			);
		};
		const presetIds = PSEUDO_PRESETS.map( ( p ) => snn.styleProps.SEL_PREFIX + p.text );
		const classItem = ( c ) =>
			h(
				'div',
				{ key: c.id, className: 'snn-pop-item snn-state-item snn-class-item' + ( state === c.id ? ' is-on' : '' ) },
				h(
					'button',
					{ type: 'button', className: 'snn-class-item__pick', 'aria-pressed': state === c.id ? 'true' : 'false', onClick: () => pick( state === c.id ? '' : c.id ) },
					h( 'span', { className: 'snn-state-name' }, c.label || '.' + c.name ),
					h( 'code', { className: 'snn-state-sel' }, classSelector( c.name, c.on ).replace( 'this-block', '' ).trim() || '.' + c.name ),
					used.indexOf( c.id ) !== -1 ? h( 'span', { className: 'snn-state-used', 'aria-label': __( 'Has values', 'snn' ) } ) : null
				),
				h( 'button', { type: 'button', className: 'snn-class-item__act', 'aria-label': __( 'Change class state', 'snn' ), title: __( 'Change', 'snn' ), onClick: () => setForm( c.id ) }, '✎' ),
				h( 'button', { type: 'button', className: 'snn-class-item__act', 'aria-label': __( 'Delete class state', 'snn' ), title: __( 'Delete', 'snn' ), onClick: () => onRemoveClass( c.id ) }, '×' )
			);
		const item = ( sid ) =>
			h(
				'button',
				{
					key: sid,
					type: 'button',
					className: 'snn-pop-item snn-state-item' + ( state === sid ? ' is-on' : '' ),
					'aria-pressed': state === sid ? 'true' : 'false',
					onClick: () => pick( state === sid ? '' : sid ),
				},
				h( 'span', { className: 'snn-state-name' }, STATE_NAMES[ sid ] || selectors[ sid ] ),
				h( 'code', { className: 'snn-state-sel' }, selectors[ sid ] ),
				used.indexOf( sid ) !== -1 ? h( 'span', { className: 'snn-state-used', 'aria-label': __( 'Has values', 'snn' ) } ) : null
			);
		const known = STATE_MENU.reduce( ( all, g ) => all.concat( g.ids ), [] );
		const other = Object.keys( selectors ).filter( ( sid ) => known.indexOf( sid ) === -1 );
		const groups = STATE_MENU.concat( other.length ? [ { title: __( 'Other', 'snn' ), ids: other } ] : [] );
		return h(
			'div',
			{ className: 'snn-state-bar' + ( state ? ' is-state' : '' ), ref: wrap },
			h(
				'div',
				{ className: 'snn-state-id' },
				target || h( 'span', { className: 'snn-state-hash' }, '#' + ( id || '' ) ),
				state
					? h(
							'span',
							{ className: 'snn-state-chip' + ( current || currentSel ? ' is-class' : '' ), title: current ? classSelector( current.name, current.on ) : currentSel ? currentSel.text.replace( /^&/, 'this-block' ) : STATE_NAMES[ state ] || '' },
							current ? ( current.on === 'self' ? '.' : current.on === 'parent' ? '> .' : '↑ .' ) + current.name : currentSel ? currentSel.text : selectors[ state ] || state
					  )
					: null,
				state
					? h( 'button', { type: 'button', className: 'snn-state-clear', 'aria-label': __( 'Back to Normal', 'snn' ), title: __( 'Back to Normal', 'snn' ), onClick: () => onPick( '' ) }, '×' )
					: onClear
						? h( 'button', { type: 'button', className: 'snn-state-clear', 'aria-label': __( 'Deselect the class', 'snn' ), title: __( 'Deselect: style the block again', 'snn' ), onClick: onClear }, '×' )
						: null,
				actions || null
			),
			disabled
				? null
				: h(
						'button',
						{
							type: 'button',
							className: 'snn-bt-head-btn snn-state-btn' + ( open || state ? ' is-on' : '' ) + ( used.length ? ' is-used' : '' ),
							'aria-label': __( 'States', 'snn' ),
							'aria-expanded': open ? 'true' : 'false',
							...tipAttr( 'head.states' ),
							onClick: () => setOpen( ! open ),
						},
						h( CursorGlyph ),
						used.length ? h( 'span', { className: 'snn-bt-head-dot', 'aria-hidden': 'true' } ) : null
				  ),
			open
				? inBody(
						h(
							'div',
							{ className: 'snn-pop snn-panel snn-state-pop', ref: pop, role: 'dialog', 'aria-label': __( 'States', 'snn' ) },
							state
								? h( 'button', { type: 'button', className: 'snn-pop-item snn-state-item', onClick: () => pick( '' ) }, h( 'span', { className: 'snn-state-name' }, __( 'Normal', 'snn' ) ) )
								: null,
							groups.map( ( g ) =>
								h(
									Fragment,
									{ key: g.title },
									h( 'div', { className: 'snn-state-group' }, g.title ),
									g.ids.filter( ( sid ) => selectors[ sid ] ).map( item )
								)
							),
							h( 'div', { className: 'snn-state-group' }, __( 'Class states', 'snn' ) ),
							form
								? h( ClassStateForm, {
										key: form,
										initial: form === 'new' ? null : classes.find( ( c ) => c.id === form ),
										taken: classes.map( ( c ) => c.name ),
										onCancel: () => setForm( null ),
										onSave: ( v ) => {
											const next = onSaveClass( form === 'new' ? '' : form, v );
											setForm( null );
											pick( next );
										},
								  } )
								: h(
										Fragment,
										null,
										classes.map( classItem ),
										h( 'button', { type: 'button', className: 'snn-pop-item snn-state-item snn-class-add', onClick: () => setForm( 'new' ) }, '+ ' + __( 'Add class state', 'snn' ) )
								  ),
							onSaveSel
								? h(
										Fragment,
										null,
										h( 'div', { className: 'snn-state-group' }, __( 'Pseudo-elements', 'snn' ) ),
										PSEUDO_PRESETS.map( presetItem ),
										h( 'div', { className: 'snn-state-group' }, __( 'Selector states', 'snn' ) ),
										selForm
											? h( SelStateForm, {
													key: selForm,
													initial: selForm === 'new' ? null : sels.find( ( c ) => c.id === selForm ),
													taken: sels.map( ( c ) => c.text ),
													onCancel: () => setSelForm( null ),
													onSave: ( v ) => {
														const next = onSaveSel( selForm === 'new' ? '' : selForm, v );
														setSelForm( null );
														pick( next );
													},
											  } )
											: h(
													Fragment,
													null,
													sels.filter( ( c ) => presetIds.indexOf( c.id ) === -1 || c.label ).map( selItem ),
													h( 'button', { type: 'button', className: 'snn-pop-item snn-state-item snn-class-add', onClick: () => setSelForm( 'new' ) }, '+ ' + __( 'Add selector', 'snn' ) )
											  )
								  )
								: null
						)
				  )
				: null
		);
	}

	/**
	 * The ↑ button in the panel head (backlog #3): a click selects the parent block (Alt+↑ does the same, block-nav.js).
	 * Holding it, or a right-click, opens the chain of parents (Section › Container › Div) to jump to any of them.
	 */
	function ParentNav( { clientId } ) {
		const { usePopoverClose, usePopPlacement, inBody } = C;
		const [ open, setOpen ] = useState( false );
		const wrap = wp.element.useRef( null );
		const pop = wp.element.useRef( null );
		const timer = wp.element.useRef( 0 );
		const held = wp.element.useRef( false );
		usePopoverClose( open, [ wrap, pop ], () => setOpen( false ), pop );
		usePopPlacement( open, wrap, pop );
		const chain = wp.data.useSelect(
			( select ) => {
				const s = select( 'core/block-editor' );
				return s.getBlockParents( clientId ).concat( [ clientId ] ).map( ( id ) => {
					const type = wp.blocks.getBlockType( s.getBlockName( id ) );
					const at = s.getBlockAttributes( id ) || {};
					return { id, title: type ? type.title : s.getBlockName( id ), htmlId: at.htmlId || '' };
				} );
			},
			[ clientId ]
		);
		const parent = chain.length > 1 ? chain[ chain.length - 2 ] : null;
		// The menu opens under the pointer (on a hold, or on the right button's press): a click that ends that same press
		// is not a choice.
		const openedAt = wp.element.useRef( 0 );
		const openMenu = () => {
			openedAt.current = Date.now();
			setOpen( true );
		};
		const go = ( id ) => {
			if ( Date.now() - openedAt.current < 350 ) {
				return;
			}
			setOpen( false );
			wp.data.dispatch( 'core/block-editor' ).selectBlock( id );
		};
		const stop = () => window.clearTimeout( timer.current );
		return h(
			Fragment,
			null,
			h(
				'button',
				{
					type: 'button',
					ref: wrap,
					className: 'snn-bt-head-btn snn-parent-btn' + ( open ? ' is-on' : '' ),
					disabled: ! parent,
					'aria-label': parent ? sprintf( /* translators: %s: block name */ __( 'Select the parent: %s', 'snn' ), parent.title ) : __( 'No parent block', 'snn' ),
					'aria-haspopup': 'menu',
					'aria-expanded': open ? 'true' : 'false',
					title: parent ? sprintf( /* translators: %s: block name */ __( 'Select the parent: %s (Alt+↑). Hold or right-click for all parents.', 'snn' ), parent.title ) : __( 'No parent block', 'snn' ),
					onPointerDown: ( e ) => {
						if ( e.button !== 0 ) {
							return;
						}
						held.current = false;
						stop();
						timer.current = window.setTimeout( () => {
							held.current = true;
							openMenu();
						}, 400 );
					},
					onPointerUp: stop,
					onPointerLeave: stop,
					onClick: () => {
						if ( held.current ) {
							held.current = false;
							return;
						}
						if ( parent ) {
							go( parent.id );
						}
					},
					onContextMenu: ( e ) => {
						e.preventDefault();
						openMenu();
					},
					onKeyDown: ( e ) => {
						if ( e.key === 'ArrowDown' && parent ) {
							e.preventDefault();
							openMenu();
							openedAt.current = 0;
						}
					},
				},
				h( 'svg', { viewBox: '0 0 16 16', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false' }, h( 'path', { d: 'M8 13V3M3.5 7.5 8 3l4.5 4.5', fill: 'none', stroke: 'currentColor', strokeWidth: 1.6, strokeLinecap: 'round', strokeLinejoin: 'round' } ) )
			),
			open
				? inBody(
						h(
							'div',
							{ className: 'snn-pop snn-panel snn-parent-pop', ref: pop, role: 'menu', 'aria-label': __( 'Parent blocks', 'snn' ) },
							h( 'div', { className: 'snn-state-group' }, __( 'Parents', 'snn' ) ),
							chain.map( ( b, i ) =>
								h(
									'button',
									{
										key: b.id,
										type: 'button',
										role: 'menuitem',
										autoFocus: i === chain.length - 2,
										className: 'snn-pop-item snn-parent-item' + ( b.id === clientId ? ' is-on' : '' ),
										style: { paddingInlineStart: 8 + i * 10 + 'px' },
										onClick: () => go( b.id ),
									},
									h( 'span', null, b.title ),
									b.htmlId ? h( 'code', null, '#' + b.htmlId ) : null
								)
							)
						)
				  )
				: null
		);
	}

	/**
	 * The target of the selector bar (Bricks's selector box is the model): the selector the Style values are written to,
	 * #id (the block itself, the default) or .class (one of the block's global classes, in the class colour). A click
	 * opens the picker: the block's ID, the block's classes and the site's classes. Typing finds or creates a class;
	 * "#name" renames the ID. A double click, or Rename in the actions menu (renaming), turns the target into an input.
	 */
	function SelectorTarget( { id, ids, byId, all, active, onActivate, onAdd, renaming, onStartRename, onRename, onRenameEnd } ) {
		const { usePopoverClose, usePopPlacement, inBody } = C;
		const G = snn.globalClasses;
		const [ open, setOpen ] = useState( false );
		const [ query, setQuery ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const [ hi, setHi ] = useState( 0 );
		const wrap = wp.element.useRef( null );
		const pop = wp.element.useRef( null );
		usePopoverClose( open, [ wrap, pop ], () => setOpen( false ), pop );
		usePopPlacement( open, wrap, pop );
		const cur = active ? byId[ active ] : null;
		const typed = query.trim();
		const wantsId = typed.indexOf( '#' ) === 0;
		const newId = wantsId ? snn.panel.cleanId( typed.slice( 1 ) ) : '';
		const q = wantsId ? '' : typed.replace( /^\./, '' ).toLowerCase();
		const match = ( c ) => ! q || c.name.toLowerCase().indexOf( q ) !== -1;
		const mine = ids.map( ( x ) => byId[ x ] ).filter( Boolean );
		const others = wantsId ? [] : all.filter( ( c ) => ids.indexOf( c.id ) === -1 && match( c ) );
		const exact = all.some( ( c ) => c.name.toLowerCase() === q );
		const canCreate = !! q && ! exact;
		const canRenameId = !! newId && newId !== id;
		// The items the keys move through: rename the ID, then the site's classes that match, then create a class. A match
		// comes before Create, so Enter on part of a name picks the class instead of making a near-duplicate.
		const createItem = { create: true };
		const items = ( canRenameId ? [ { rename: true } ] : [] ).concat( others.slice( 0, 60 ) ).concat( canCreate ? [ createItem ] : [] );
		const close = () => {
			setOpen( false );
			setQuery( '' );
			setError( '' );
			setHi( 0 );
		};
		const choose = ( item ) => {
			if ( ! item ) {
				return;
			}
			if ( item.rename ) {
				const why = onRename( 'id', newId );
				if ( why ) {
					setError( why );
					return;
				}
			} else if ( item.create ) {
				const [ name, why ] = G.validName( typed );
				if ( ! name ) {
					setError( why );
					return;
				}
				closeStep();
				onAdd( G.create( name ), true );
			} else {
				closeStep();
				onAdd( item.id, true );
			}
			close();
		};
		const hiOf = ( item ) => items.indexOf( item ) === hi;

		if ( renaming ) {
			const start = renaming === 'class' && cur ? cur.name : id || '';
			const finish = ( e ) => {
				const why = onRename( renaming, e.target.value );
				if ( why ) {
					setError( why );
					return;
				}
				setError( '' );
				onRenameEnd();
			};
			return h(
				'span',
				{ className: 'snn-sel-rename' },
				h( 'span', { className: 'snn-sel-prefix', 'aria-hidden': 'true' }, renaming === 'class' ? '.' : '#' ),
				h( 'input', {
					type: 'text',
					className: 'snn-sel-input' + ( error ? ' is-error' : '' ),
					defaultValue: start,
					autoFocus: true,
					spellCheck: false,
					title: error || undefined,
					'aria-label': renaming === 'class' ? __( 'Class name', 'snn' ) : __( 'CSS ID', 'snn' ),
					'aria-invalid': error ? 'true' : 'false',
					onFocus: ( e ) => e.target.select(),
					onKeyDown: ( e ) => {
						if ( e.key === 'Enter' ) {
							e.preventDefault();
							finish( e );
						} else if ( e.key === 'Escape' ) {
							e.preventDefault();
							setError( '' );
							onRenameEnd();
						}
					},
					onBlur: () => {
						setError( '' );
						onRenameEnd();
					},
				} ),
				// The reason a rename was refused, visible (not only as the field's title).
				error ? h( 'span', { className: 'snn-sel-rename-error', role: 'alert' }, error ) : null
			);
		}

		const label = cur
			? h( Fragment, null, cur.locked ? h( 'span', { className: 'snn-gc-lock', 'aria-label': __( 'Locked', 'snn' ) }, '🔒' ) : null, '.' + cur.name )
			: '#' + ( id || '' );
		return h(
			Fragment,
			null,
			h(
				'button',
				{
					type: 'button',
					ref: wrap,
					className: 'snn-sel-target' + ( cur ? ' is-cls' : '' ) + ( open ? ' is-open' : '' ),
					'aria-expanded': open ? 'true' : 'false',
					'aria-haspopup': 'dialog',
					title: cur
						? sprintf( /* translators: %s: class name */ __( 'Styling .%s: every block with this class changes; the block’s own values still win. Click to pick another selector, double-click to rename.', 'snn' ), cur.name )
						: __( 'Styling this block. Click to add or pick a class, double-click to rename the ID.', 'snn' ),
					onClick: () => ( open ? close() : setOpen( true ) ),
					onDoubleClick: () => {
						if ( ! cur || ! cur.locked ) {
							close();
							onStartRename( cur ? 'class' : 'id' );
						}
					},
				},
				label
			),
			open
				? inBody(
						h(
							'div',
							{ className: 'snn-pop snn-panel snn-gc-pop', ref: pop, role: 'dialog', 'aria-label': __( 'Selectors', 'snn' ) },
							h( 'input', {
								type: 'text',
								className: 'snn-gc-input',
								value: query,
								autoFocus: true,
								spellCheck: false,
								placeholder: __( 'Class name, or #id …', 'snn' ),
								'aria-label': __( 'Class name or ID', 'snn' ),
								onChange: ( e ) => {
									setQuery( e.target.value );
									setError( '' );
									setHi( 0 );
								},
								onKeyDown: ( e ) => {
									if ( e.key === 'ArrowDown' ) {
										e.preventDefault();
										setHi( Math.min( hi + 1, items.length - 1 ) );
									} else if ( e.key === 'ArrowUp' ) {
										e.preventDefault();
										setHi( Math.max( hi - 1, 0 ) );
									} else if ( e.key === 'Enter' ) {
										e.preventDefault();
										choose( items[ hi ] );
									} else if ( e.key === 'Escape' ) {
										close();
									}
								},
							} ),
							error ? h( 'p', { className: 'snn-gc-error', role: 'alert' }, error ) : null,
							canRenameId
								? h(
										'button',
										{ type: 'button', className: 'snn-pop-item snn-gc-item is-create' + ( hiOf( items[ 0 ] ) ? ' is-hi' : '' ), onClick: () => choose( items[ 0 ] ) },
										h( 'span', null, __( 'Rename ID to', 'snn' ) + ' ' ),
										h( 'code', null, '#' + newId )
								  )
								: null,
							others.length ? null : canCreate
								? h(
										'button',
										{ type: 'button', className: 'snn-pop-item snn-gc-item is-create' + ( hiOf( createItem ) ? ' is-hi' : '' ), onClick: () => choose( createItem ) },
										h( 'span', null, __( 'Create', 'snn' ) + ' ' ),
										h( 'code', null, '.' + typed.replace( /^\./, '' ) )
								  )
								: null,
							wantsId && ! canRenameId ? h( 'p', { className: 'snn-gc-empty' }, __( 'Type the new ID after #, then press Enter.', 'snn' ) ) : null,
							h( 'div', { className: 'snn-state-group' }, __( 'Element ID', 'snn' ) ),
							h(
								'button',
								{ type: 'button', className: 'snn-pop-item snn-gc-item is-mine' + ( cur ? '' : ' is-on' ), onClick: () => {
									onActivate( '' );
									close();
								} },
								h( 'code', null, '#' + ( id || '' ) )
							),
							mine.length
								? h(
										Fragment,
										null,
										h( 'div', { className: 'snn-state-group' }, sprintf( /* translators: %d: count */ __( 'Block classes (%d)', 'snn' ), mine.length ) ),
										mine.map( ( c ) =>
											h( 'button', { key: c.id, type: 'button', className: 'snn-pop-item snn-gc-item is-mine' + ( active === c.id ? ' is-on' : '' ), onClick: () => {
												onActivate( c.id );
												close();
											} }, h( 'code', null, '.' + c.name ), c.locked ? h( 'span', { className: 'snn-gc-lock', 'aria-label': __( 'Locked', 'snn' ) }, '🔒' ) : null )
										)
								  )
								: null,
							wantsId
								? null
								: h(
										Fragment,
										null,
										h( 'div', { className: 'snn-state-group' }, sprintf( /* translators: 1: shown, 2: all */ __( 'Global classes (%1$d/%2$d)', 'snn' ), others.length, all.length ) ),
										others.length
											? others.slice( 0, 60 ).map( ( c ) =>
													h(
														'button',
														{ key: c.id, type: 'button', className: 'snn-pop-item snn-gc-item' + ( hiOf( c ) ? ' is-hi' : '' ), onClick: () => choose( c ) },
														h( 'code', null, '.' + c.name ),
														c.locked ? h( 'span', { className: 'snn-gc-lock', 'aria-label': __( 'Locked', 'snn' ) }, '🔒' ) : null
													)
											  )
											: h( 'p', { className: 'snn-gc-empty' }, all.length ? __( 'No class matches.', 'snn' ) : __( 'No global classes yet. Type a name to create one.', 'snn' ) ),
										others.length ? canCreate
								? h(
										'button',
										{ type: 'button', className: 'snn-pop-item snn-gc-item is-create' + ( hiOf( createItem ) ? ' is-hi' : '' ), onClick: () => choose( createItem ) },
										h( 'span', null, __( 'Create', 'snn' ) + ' ' ),
										h( 'code', null, '.' + typed.replace( /^\./, '' ) )
								  )
								: null : null
								  )
						)
				  )
				: null
		);
	}

	/**
	 * The block's global classes as chips under the selector bar, in one wrapping row (Bricks stacks them; a row is
	 * shorter). A click makes the class the target, a second click goes back to the block; x takes it off the block.
	 * Nothing shows while the block has no class: the selector bar adds them.
	 */
	function ClassChips( { ids, byId, active, onActivate, onRemove } ) {
		const G = snn.globalClasses;
		if ( ! ids.length ) {
			return null;
		}
		return h(
			'div',
			{ className: 'snn-gc-bar' },
			ids.map( ( id ) => {
				const c = byId[ id ];
				const on = active === id;
				return h(
					'span',
					{ key: id, className: 'snn-gc-chip' + ( on ? ' is-on' : '' ) + ( c ? '' : ' is-missing' ) + ( c && c.locked ? ' is-locked' : '' ) },
					h(
						'button',
						{
							type: 'button',
							className: 'snn-gc-chip__name',
							'aria-pressed': on ? 'true' : 'false',
							title: c ? ( on ? __( 'Editing this class. Click to edit the block again.', 'snn' ) : __( 'Edit this class', 'snn' ) ) : G.trashedName( id ) ? __( 'This class is in the trash. Restore it in the Class Manager.', 'snn' ) : __( 'This class was deleted.', 'snn' ),
							disabled: ! c,
							onClick: () => onActivate( on ? '' : id ),
						},
						c && c.locked ? h( 'span', { className: 'snn-gc-lock', 'aria-label': __( 'Locked', 'snn' ) }, '🔒' ) : null,
						c ? '.' + c.name : G.trashedName( id ) ? sprintf( /* translators: %s: class name */ __( '.%s (in trash)', 'snn' ), G.trashedName( id ) ) : __( '(deleted)', 'snn' )
					),
					h( 'button', { type: 'button', className: 'snn-gc-chip__x', 'aria-label': sprintf( /* translators: %s: class name */ __( 'Remove %s from this block', 'snn' ), c ? c.name : id ), title: __( 'Remove', 'snn' ), onClick: () => onRemove( id ) }, '×' )
				);
			} )
		);
	}

	/**
	 * The actions of the selector bar's target, behind one button (Bricks's "b" menu): copy the selector, copy, paste and
	 * reset its styles, move the block's own styles into the active class, rename. items: { label, run, off }.
	 */
	function SelectorActions( { items } ) {
		const { usePopoverClose, usePopPlacement, inBody } = C;
		const [ open, setOpen ] = useState( false );
		const wrap = wp.element.useRef( null );
		const pop = wp.element.useRef( null );
		usePopoverClose( open, [ wrap, pop ], () => setOpen( false ), pop );
		usePopPlacement( open, wrap, pop );
		return h(
			Fragment,
			null,
			h(
				'button',
				{
					type: 'button',
					ref: wrap,
					className: 'snn-sel-more' + ( open ? ' is-on' : '' ),
					'aria-label': __( 'Selector actions', 'snn' ),
					'aria-expanded': open ? 'true' : 'false',
					title: __( 'Copy, paste, reset, rename', 'snn' ),
					onClick: () => setOpen( ! open ),
				},
				'⋯'
			),
			open
				? inBody(
						h(
							'div',
							{ className: 'snn-pop snn-panel snn-sel-pop', ref: pop, role: 'menu', 'aria-label': __( 'Selector actions', 'snn' ) },
							items.map( ( it ) =>
								h(
									'button',
									{
										key: it.label,
										type: 'button',
										role: 'menuitem',
										className: 'snn-pop-item snn-sel-act',
										disabled: !! it.off,
										onClick: () => {
											setOpen( false );
											it.run();
										},
									},
									it.label
								)
							)
						)
				  )
				: null
		);
	}

	/** A panel state kept across blocks (see panelPlace): the same pair as useState, and the new value is saved. */
	function usePlace( key ) {
		const [ value, setNow ] = useState( panelPlace[ key ] );
		return [
			value,
			( next ) => {
				panelPlace[ key ] = next;
				setNow( next );
			},
		];
	}

	/** Advanced: the custom classes and the custom attributes. Every block has them. */
	function AdvancedGroup( { a, set } ) {
		return h(
			Disclosure,
			{ title: __( 'Advanced', 'snn' ), tip: 'group.advanced' },
			h(
				Row,
				{ label: __( 'Classes', 'snn' ), tip: 'classes' },
				h( ClassesEditor, { value: a.cssClasses, onChange: ( v ) => set( { cssClasses: v } ) } )
			),
			h(
				Row,
				{ label: __( 'Attributes', 'snn' ), tip: 'attributes', changed: ( a.customAttributes || [] ).length > 0 },
				h( AttributesEditor, {
					value: Array.isArray( a.customAttributes ) ? a.customAttributes : [],
					onChange: ( v ) => set( { customAttributes: v } ),
				} )
			),
			// Google and Bing read data-nosnippet on these elements only.
			[ 'div', 'section', 'span' ].includes( a.tagName )
				? h( SwitchRow, { label: __( 'Do not quote', 'snn' ), tip: 'noSnippet', checked: !! a.noSnippet, onChange: ( v ) => set( { noSnippet: v } ) } )
				: null
		);
	}

	/**
	 * The Content tab of a block without its own pane: its element (the tag), its link (the a tag), its layout (only the
	 * layout blocks that hold children: Section, Container, Div) and its query loop (only the blocks that offer one).
	 */
	function GenericPane( { a, set, def, parent, device, base, layoutA, layoutSet, hovering, stateLabel, onAllLayout } ) {
		const [ openQuery, setOpenQuery ] = useState( false );
		const q = a.query;
		const setQ = ( patch ) => set( { query: { ...q, ...patch } } );
		const LinkGroup = snn.linkFields && snn.linkFields.LinkGroup;
		// The layout settings are style values: while the hover state is on they are its values (layoutA, layoutSet). The
		// other settings here are not part of the state, so they are inert until the panel is back on Normal (the wrapper below).
		const layout = def.supports.children
			? h(
					Group,
					{ title: __( 'Layout', 'snn' ), tip: 'group.layout' },
					h( LayoutFields, { a: layoutA || a, set: layoutSet || set, base, device, parent, brief: true } ),
					h( 'button', { type: 'button', className: 'snn-more-rows', onClick: onAllLayout }, __( 'All layout settings', 'snn' ) + ' →' )
			  )
			: null;
		return h(
			'div',
			{ className: 'snn-pane' },
			hovering ? h( 'p', { className: 'snn-hint' }, sprintf( /* translators: %s: a state name, such as Hover */ __( 'The %s state is on: the layout settings change it. The settings below are not part of it, so they are off until you go back to Normal.', 'snn' ), stateLabel ) ) : null,
			layout,
			h(
				ContentRest,
				{ hovering },
				h(
					Group,
					{ title: __( 'Element', 'snn' ), tip: 'group.element' },
					h(
						Row,
						{ label: __( 'HTML tag', 'snn' ), changed: a.tagName !== def.tag, tip: 'tagName' },
						h( Select, {
							label: __( 'HTML tag', 'snn' ),
							value: a.tagName,
							tip: 'tagName',
							options: def.tags.map( ( t ) => ( { value: t, label: t } ) ),
							onChange: ( v ) => set( { tagName: v } ),
						} )
					)
				),
				// The a tag: the link's URL, new tab, rel and ARIA label (controls/link-fields.js).
				def.supports.link && 'a' === a.tagName && LinkGroup ? h( LinkGroup, { a, set } ) : null,
				def.supports.loop
					? h(
							Group,
							{ title: __( 'Query loop', 'snn' ), tip: 'group.query' },
							h( SwitchRow, {
								label: __( 'Query loop', 'snn' ),
								tip: 'queryLoop',
								checked: q.enabled,
								onChange: ( v ) => {
									setQ( { enabled: v } );
									if ( v ) {
										setOpenQuery( true );
									}
								},
							} ),
							h(
								Accordion,
								{
									title: __( 'Query', 'snn' ),
									open: openQuery,
									onToggle: setOpenQuery,
									disabled: ! q.enabled,
									changed: changedQuery( q ),
									tip: q.enabled ? 'query' : 'queryOff',
								},
								h( QueryFields, { q, setQ } )
							)
					  )
					: null,
				h( AdvancedGroup, { a, set } )
			)
		);
	}

	/**
	 * The inspector, as in the version 12 layout: the header (the Conditions, Interactions and Animations buttons, the
	 * view), then the Content and Style tabs. A block with its own parts (def's editor, see registerBlock) shows its
	 * own Content pane; every other block shows GenericPane. The Style tab is the same for every block, and its Layout
	 * group (flex and grid) is there for every block. Conditions, Interactions and Animations open on their own, in
	 * place of the whole panel.
	 */
	function Panel( { a, set, def, parts, parent, device, base, clientId, context } ) {
		// The tab, the sub-panel and the Style group are kept across blocks (see panelPlace).
		const [ tab, setTab ] = usePlace( 'tab' );
		const [ sub, setSub ] = usePlace( 'sub' );
		const [ stylePage, setStylePage ] = usePlace( 'stylePage' );
		const [ stateOn, setStateOn ] = usePlace( 'state' );
		// The global class being edited (its id), kept across blocks: a block that carries it opens on it.
		const [ clsOn, setClsOn ] = usePlace( 'cls' );
		// The component bind context for the rows (controls.js BindMark): which block, state and layer is edited.
		const bindKeys = wp.element.useMemo( () => {
			const out = {};
			Object.keys( ( wp.blocks.getBlockType( def.name ) || {} ).attributes || {} ).forEach( ( k ) => ( out[ k ] = true ) );
			return out;
		}, [ def.name ] );
		const G = snn.globalClasses;
		const { store: gStore, byId: gById } = G.useStore();
		const blockCls = Array.isArray( a.globalClasses ) ? a.globalClasses : [];
		const clsNow = clsOn && blockCls.indexOf( clsOn ) !== -1 && gById[ clsOn ] ? gById[ clsOn ] : null;
		// The layer the Style values belong to: the active class (as a block's attributes), or the block itself. A locked
		// class is shown but not written.
		// The block's own values read its classes' values as their inheritance (controls.js classValue): an empty field shows
		// what a class gives it, grey. Only read: writes go through set, which never sees __classes.
		const clsLayers = clsNow ? [] : blockCls.filter( ( id ) => gById[ id ] ).map( ( id ) => ( { name: gById[ id ].name, layer: G.layer( gById[ id ] ) } ) );
		// Under the classes: what Global styles gives this block (view.js globalLayer), read the same way.
		const L = clsNow ? G.layer( clsNow ) : { ...a, __classes: clsLayers, __globals: globalLayer( def.name, a ) };
		const Lset = clsNow ? ( clsNow.locked ? () => {} : G.writer( clsNow ) ) : set;
		// The states are for the Style values. A block with supports.hover false has none (its states button is not shown).
		const noHover = def.supports && def.supports.hover === false;
		// A class has the element states (hover, focus ...); class states are the block's own.
		const stateKnown = stateOn && ( stateSelectors()[ stateOn ] || ( ! clsNow && snn.styleProps.isCustomState( stateOn ) && a.states && a.states[ stateOn ] ) );
		const stateNow = ! noHover && stateKnown ? stateOn : '';
		// True while any state is edited (the name is kept: the block panes read it as "a state is on").
		const hovering = !! stateNow;
		// What the Style values are read and written as: the state's layer while a state is on, else the layer itself.
		const sa = hovering ? stateLayer( L, stateNow ) : L;
		const sset = hovering ? stateWriter( L, Lset, stateNow ) : Lset;
		// What the block type starts with: not a change, so no dot on the Style groups. A class or a state starts empty.
		const typeDefaults = {};
		if ( ! clsNow && ! hovering ) {
			Object.entries( ( wp.blocks.getBlockType( def.name ) || {} ).attributes || {} ).forEach( ( [ k, spec ] ) => ( typeDefaults[ k ] = spec.default ) );
		}
		const classNow = snn.styleProps.isClassState( stateNow ) ? classStates( a ).find( ( c ) => c.id === stateNow ) : null;
		const selNow = snn.styleProps.isSelState( stateNow ) ? { text: snn.styleProps.selText( stateNow ), label: snn.styleProps.stateValues( a, stateNow ).label || '' } : null;
		const stateLabel = hovering ? ( classNow ? classNow.label || '.' + classNow.name : selNow ? selNow.label || selNow.text : STATE_NAMES[ stateNow ] || stateSelectors()[ stateNow ] ) : '';
		const tabNow = tab;
		// The canvas draws the hover state of this block while it is on: a class the canvas's hover rule also matches
		// (register.js). Set again when the block's hover values change, since a re-render of the block can reset its class.
		useEffect( () => {
			const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
			const doc = frame && frame.contentDocument ? frame.contentDocument : document;
			const el = doc.getElementById( 'block-' + clientId );
			if ( ! el ) {
				return undefined;
			}
			if ( ! stateNow ) {
				return undefined;
			}
			const cls = snn.styleProps.forceClass( stateNow );
			el.classList.add( cls );
			return () => el.classList.remove( cls );
		}, [ stateNow, clientId, a.states ] );
		const conditions = Array.isArray( a.conditions ) ? a.conditions : [];
		const interactions = Array.isArray( a.interactions ) ? a.interactions : [];
		const gsapCount = stateOf( a ).tweens.length;
		const SUB_TITLES = {
			conditions: __( 'Conditions', 'snn' ),
			interactions: __( 'Interactions', 'snn' ),
			animations: __( 'Animations', 'snn' ),
		};
		const tabButton = ( id, label ) =>
			h(
				'button',
				{
					type: 'button',
					role: 'tab',
					className: 'snn-tab',
					...tipAttr( id === 'default' ? 'tab.content' : 'tab.style' ),
					'aria-selected': tabNow === id ? 'true' : 'false',
					onClick: () => setTab( id ),
				},
				label
			);

		// The selector bar (StateBar with SelectorTarget and SelectorActions): what the Style values are written to, and
		// the actions on it. renaming: '' or the kind ('id', 'class') the target's input renames.
		const [ renaming, setRenaming ] = useState( '' );
		const [ find, setFind ] = useState( '' );
		const activateCls = ( id ) => {
			setClsOn( id );
			setRenaming( '' );
			if ( id ) {
				setSub( null );
				setTab( 'style' );
			}
		};
		const ownCount = Object.keys( G.ownStyles( clientId ) ).length;
		// The blocks on this page that use the active class: counted for the line under the selector and the Move item.
		const clsIdNow = clsNow ? clsNow.id : '';
		const pageUses = wp.data.useSelect( ( s ) => {
			if ( ! clsIdNow ) {
				return 0;
			}
			const be = s( 'core/block-editor' );
			return be.getClientIdsWithDescendants().filter( ( cid ) => ( ( be.getBlockAttributes( cid ) || {} ).globalClasses || [] ).indexOf( clsIdNow ) !== -1 ).length;
		}, [ clsIdNow ] );
		// Shown only while the class is the target: a visible warning, because the hover text is not seen on touch screens.
		const selNote = clsNow
			? h(
					'div',
					{ className: 'snn-sel-note' },
					sprintf(
						/* translators: 1: class name, 2: count of blocks on this page */
						_n( 'Editing the class .%1$s. Every block with this class changes: %2$d block on this page.', 'Editing the class .%1$s. Every block with this class changes: %2$d blocks on this page.', pageUses, 'snn' ),
						clsNow.name,
						pageUses
					)
			  )
			: null;
		const copyText = ( text ) => {
			try {
				window.navigator.clipboard.writeText( text ).catch( () => {} );
			} catch ( e ) {
				// No clipboard access (an insecure page): nothing to copy to.
			}
		};
		// Renames the ID or the active class; returns '' or why not.
		const renameSelector = ( kind, raw ) => {
			if ( kind === 'class' ) {
				if ( ! clsNow || clsNow.locked ) {
					return '';
				}
				if ( String( raw || '' ).trim().replace( /^\./, '' ) === clsNow.name ) {
					return '';
				}
				closeStep();
				return G.rename( clsNow.id, raw );
			}
			const v = snn.panel.cleanId( String( raw || '' ).trim().replace( /^#/, '' ) );
			if ( ! v || /^[0-9-]/.test( v ) ) {
				return __( 'Use letters, numbers, - and _, starting with a letter.', 'snn' );
			}
			if ( v === a.htmlId ) {
				return '';
			}
			const be = wp.data.select( 'core/block-editor' );
			if ( be.getClientIdsWithDescendants().some( ( cid ) => cid !== clientId && ( be.getBlockAttributes( cid ) || {} ).htmlId === v ) ) {
				return __( 'Another block has this ID.', 'snn' );
			}
			closeStep();
			// The references to the old ID (backlog: ID rename check): #old in the custom CSS, the interactions and the
			// animations of every block on the page follow the rename, so nothing points to an ID that is gone.
			const prev = a.htmlId;
			let refs = 0;
			const own = {};
			if ( prev ) {
				const re = new RegExp( '#' + prev.replace( /[-]/g, '\\-' ) + '(?![A-Za-z0-9_-])', 'g' );
				const swap = ( value ) => {
					if ( value === undefined || value === null || value === '' ) {
						return undefined;
					}
					const text = typeof value === 'string' ? value : JSON.stringify( value );
					const hits = text.match( re );
					if ( ! hits ) {
						return undefined;
					}
					refs += hits.length;
					const out = text.replace( re, '#' + v );
					return typeof value === 'string' ? out : JSON.parse( out );
				};
				be.getClientIdsWithDescendants().forEach( ( cid ) => {
					const at = be.getBlockAttributes( cid ) || {};
					const patch = {};
					[ 'customCss', 'customCssTablet', 'customCssMobile', 'customCssViews', 'backgroundVideo', 'backgroundVideoPoster', 'backgroundVideoMobile', 'interactions', 'gsapTweens', 'gsapScroll' ].forEach( ( key ) => {
						const next = swap( at[ key ] );
						if ( next !== undefined ) {
							patch[ key ] = next;
						}
					} );
					if ( Object.keys( patch ).length ) {
						if ( cid === clientId ) {
							Object.assign( own, patch );
						} else {
							wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( [ cid ], patch );
						}
					}
				} );
			}
			set( { ...own, htmlId: v } );
			if ( refs ) {
				wp.data.dispatch( 'core/notices' ).createNotice( 'info', sprintf( /* translators: 1: old ID, 2: new ID, 3: count */ __( 'ID renamed from #%1$s to #%2$s; %3$d reference(s) in custom CSS, interactions or animations were updated too.', 'snn' ), prev, v, refs ), { type: 'snackbar', id: 'snn-id-rename' } );
			}
			return '';
		};
		// The block's own style values back to the block's defaults; its class states stay (as moveToClass does).
		const resetOwnStyles = () => {
			const own = G.ownStyles( clientId );
			const defsA = ( wp.blocks.getBlockType( def.name ) || {} ).attributes || {};
			const patch = {};
			Object.keys( own ).forEach( ( k ) => {
				const d = defsA[ k ] && defsA[ k ].default;
				patch[ k ] = d === undefined ? undefined : JSON.parse( JSON.stringify( d ) );
			} );
			if ( 'states' in patch ) {
				const keep = {};
				Object.keys( a.states || {} ).forEach( ( st ) => snn.styleProps.isCustomState( st ) && ( keep[ st ] = a.states[ st ] ) );
				if ( Object.keys( keep ).length ) {
					patch.states = keep;
				}
			}
			closeStep();
			set( patch );
		};
		const clip = snn.styleClipboard;
		const canPaste = !! ( clip && clip.get() );
		const selectorActions = clsNow
			? [
					{ label: __( 'Copy class name', 'snn' ), run: () => copyText( '.' + clsNow.name ) },
					{ label: __( 'Copy styles', 'snn' ), run: () => G.copyStyles( clsNow.id ) },
					{ label: __( 'Paste styles', 'snn' ), off: ! canPaste || clsNow.locked, run: () => {
						closeStep();
						G.pasteStyles( clsNow.id );
					} },
					{ label: sprintf( /* translators: 1: count of block styles, 2: class name */ _n( 'Move %1$d block style into .%2$s', 'Move %1$d block styles into .%2$s', ownCount, 'snn' ), ownCount, clsNow.name ) + ' (' + sprintf( /* translators: %d: count of blocks on this page */ _n( 'changes %d block', 'changes %d blocks', pageUses, 'snn' ), pageUses ) + ' on this page)', off: ! ownCount || clsNow.locked, run: () => {
						closeStep();
						G.moveToClass( clientId, clsNow.id );
					} },
					{ label: __( 'Reset styles', 'snn' ), off: clsNow.locked, run: () => {
						closeStep();
						G.resetStyles( clsNow.id );
					} },
					{ label: __( 'Rename class', 'snn' ), off: clsNow.locked, run: () => setRenaming( 'class' ) },
			  ]
			: [
					{ label: __( 'Copy CSS ID', 'snn' ), run: () => copyText( '#' + ( a.htmlId || '' ) ) },
					{ label: __( 'Copy styles', 'snn' ), off: ! ownCount, run: () => clip.copyBlock( clientId ) },
					{ label: __( 'Paste styles', 'snn' ), off: ! canPaste, run: () => {
						closeStep();
						set( clip.get() );
					} },
					{ label: __( 'Reset styles', 'snn' ), off: ! ownCount, run: resetOwnStyles },
					{ label: __( 'Rename ID', 'snn' ), run: () => setRenaming( 'id' ) },
			  ];
		const header = h(
			'div',
			{ className: 'snn-head' },
			h(
				'div',
				{ className: 'snn-bt-name-row' },
				h( 'div', { className: 'snn-name-wrap' }, h( ParentNav, { clientId } ), h( 'div', { className: 'snn-name' }, def.title ) ),
				h( HeadIcons, {
					conditions: conditions.length,
					interactions: interactions.length,
					animations: gsapCount,
					open: sub,
					onOpen: ( v ) => {
						if ( v ) {
							setStateOn( '' );
						}
						setSub( v );
					},
				} )
			),
			h( StateBar, {
				id: a.htmlId,
				target: h( SelectorTarget, {
					id: a.htmlId,
					ids: blockCls,
					byId: gById,
					all: gStore.classes,
					active: clsNow ? clsNow.id : '',
					onActivate: activateCls,
					onAdd: ( id, activate ) => {
						if ( blockCls.indexOf( id ) === -1 ) {
							set( { globalClasses: blockCls.concat( [ id ] ) } );
						}
						if ( activate ) {
							activateCls( id );
						}
					},
					renaming,
					onStartRename: setRenaming,
					onRename: renameSelector,
					onRenameEnd: () => setRenaming( '' ),
				} ),
				onClear: clsNow ? () => activateCls( '' ) : null,
				actions: h( SelectorActions, { items: selectorActions } ),
				state: stateNow,
				used: noHover ? [] : usedStates( L ),
				disabled: noHover,
				classList: clsNow ? [] : classStates( a ),
				// Adds a class state, or changes one (its class, place or label); the values move with it and the order is kept.
				onSaveClass: ( oldId, v ) => {
					const newId = 'class:' + v.name;
					const states = {};
					const src = a.states || {};
					let placed = false;
					Object.keys( src ).forEach( ( k ) => {
						if ( k === oldId ) {
							states[ newId ] = { ...src[ k ], on: v.on, label: v.label };
							placed = true;
						} else if ( k !== newId ) {
							states[ k ] = src[ k ];
						}
					} );
					if ( ! placed ) {
						states[ newId ] = { on: v.on, label: v.label, base: {}, css: '' };
					}
					closeStep();
					set( { states } );
					return newId;
				},
				selList: clsNow ? null : selStates( a ),
				onSaveSel: clsNow
					? null
					: ( oldId, v ) => {
							const newId = snn.styleProps.SEL_PREFIX + v.text;
							const states = {};
							const src = a.states || {};
							let placed = false;
							Object.keys( src ).forEach( ( k ) => {
								if ( k === oldId ) {
									states[ newId ] = { ...src[ k ], label: v.label };
									placed = true;
								} else if ( k !== newId ) {
									states[ k ] = src[ k ];
								}
							} );
							if ( ! placed ) {
								states[ newId ] = src[ newId ] || { label: v.label, base: {}, css: '' };
							}
							closeStep();
							set( { states } );
							return newId;
					  },
				onRemoveSel: ( id ) => {
					const states = { ...( a.states || {} ) };
					delete states[ id ];
					closeStep();
					set( { states } );
					if ( stateOn === id ) {
						setStateOn( '' );
					}
				},
				onRemoveClass: ( id ) => {
					const states = { ...( a.states || {} ) };
					delete states[ id ];
					closeStep();
					set( { states } );
					if ( stateOn === id ) {
						setStateOn( '' );
					}
				},
				onPick: ( v ) => {
					if ( v ) {
						setSub( null );
					}
					setStateOn( v );
				},
			} ),
			selNote,
			h( ClassChips, {
				ids: blockCls,
				byId: gById,
				active: clsNow ? clsNow.id : '',
				onActivate: activateCls,
				onRemove: ( id ) => {
					closeStep();
					set( { globalClasses: blockCls.filter( ( x ) => x !== id ) } );
					if ( clsOn === id ) {
						setClsOn( '' );
					}
				},
			} ),
			h( ViewNote )
		);

		// Content: the block's own pane, or the generic one. The advanced group comes after a pane of its own.
		// pick: a discrete change of the block's own settings (a choice, a switch, an icon) is one undo step of its own;
		// set stays for typing, so a run of typing in one field is one step.
		const pick = ( patch ) => {
			closeStep();
			set( patch );
		};
		const own = parts && parts.Pane ? h( parts.Pane, { a, set, pick, def, device, parent, base, clientId, context, styleA: sa, styleSet: sset, hovering } ) : null;
		const defaultPane = own
			? h( Fragment, null, hovering ? h( 'p', { className: 'snn-hint' }, sprintf( /* translators: %s: a state name, such as Hover */ __( 'The %s state is on: the style settings here change it. The other settings are not part of it, so they are off until you go back to Normal.', 'snn' ), stateLabel ) ) : null, own, h( 'div', { className: 'snn-pane' }, h( AdvancedGroup, { a, set } ) ) )
			: h( GenericPane, { a, set, def, parent, device, base, layoutA: sa, layoutSet: sset, hovering, stateLabel, onAllLayout: () => {
				setFind( '' );
				setStylePage( 'layout' );
				setTab( 'style' );
			} } );

		// Style: one group at a time, chosen on the rail of icons (as Bricks does). The group's sections follow, one
		// under another. Every value is per view: a view shows the value it sets, or the one it inherits.
				const pages = STYLE_PAGES;
		const page = pages.find( ( p ) => p.id === stylePage ) || pages[ 0 ];
		const rowFor = ( row ) => {
			if ( 'LAYOUT' === row ) {
				return h( LayoutFields, { key: 'layout', a: sa, set: sset, base, device, parent } );
			}
			return typeof row === 'string'
				? h( StyleRow, { key: row, a: sa, set: sset, device, k: row } )
				: h( BoxModel, { key: row.box, a: sa, set: sset, device, box: row } );
		};
		// Search settings (Bricks's field at the panel foot): while it holds text, the Style tab shows every row that
		// matches from all groups, under its group and section, in place of one group. The rows are the real controls.
		const findQ = find.trim().toLowerCase();
		const kebab = ( k ) => k.replace( /[A-Z]/g, ( m ) => '-' + m.toLowerCase() );
		const ALIAS = { bg: 'background', radius: 'border-radius', colour: 'color', round: 'radius', space: 'margin padding gap spacing', spacing: 'margin padding gap', size: 'size width height', blend: 'mix-blend', anim: 'animation', z: 'z-index', layer: 'z-index' };
		const terms = findQ ? findQ.split( /\s+/ ).map( ( w ) => ( w + ' ' + ( ALIAS[ w ] || '' ) ).trim().split( ' ' ) ) : [];
		const rowText = ( row ) => {
			if ( 'LAYOUT' === row ) {
				return 'layout display flex grid direction wrap align justify columns rows column-gap row-gap gap order grow shrink basis';
			}
			if ( typeof row === 'string' ) {
				return ( STYLE_LABEL[ row ] || row ) + ' ' + kebab( row );
			}
			return row.label + ' ' + row.box + ' ' + row.keys.map( kebab ).join( ' ' );
		};
		const found = ( text ) => terms.every( ( alts ) => alts.some( ( t ) => text.indexOf( t ) !== -1 ) );
		const findResults = findQ
			? pages
					.filter( ( p ) => p.kind !== 'css' )
					.reduce( ( out, p ) => {
						p.sections.forEach( ( sec ) => {
							const where = ( p.label + ' ' + sec.title ).toLowerCase();
							const rows = sec.rows.filter( ( row ) => found( ( rowText( row ) + ' ' + where ).toLowerCase() ) );
							if ( rows.length ) {
								out.push( h( Group, { key: p.id + sec.title, title: p.label === sec.title ? sec.title : p.label + ' › ' + sec.title, tip: sec.tip }, rows.map( rowFor ) ) );
							}
						} );
						return out;
					}, [] )
					.concat( found( 'css custom code' ) ? [ h( Group, { key: 'css', title: 'CSS' }, h( CssPane, { a: sa, set: sset, editor: data.cssEditor, views: ! clsNow && ! hovering, scope: clsNow ? '.' + clsNow.name : hovering ? stateLabel : '' } ) ) ] : [] )
			: null;
		const stylePane = h(
			'div',
			{ className: 'snn-pane snn-style' },
			h(
				'div',
				{ className: 'snn-rail' },
				h( Segmented, {
					label: __( 'Style groups', 'snn' ),
					value: page.id,
					options: pages.map( ( p ) => ( {
						value: p.id,
						label: p.label,
						glyph: p.text ? h( 'span', { className: 'snn-glyph-text', 'aria-hidden': 'true' }, p.text ) : h( Glyph, { name: p.glyph } ),
						changed: groupChanged( sa, p, typeDefaults ),
						tip: 'style.' + p.id,
					} ) ),
					onChange: ( v ) => {
						setFind( '' );
						setStylePage( v );
					},
				} )
			),
			h(
				'div',
				{ className: 'snn-page-head' },
				h( 'span', Object.assign( { className: 'snn-page-title' }, findQ ? {} : tipAttr( 'style.' + page.id ) ), findQ ? sprintf( /* translators: %s: search text */ __( 'Settings matching “%s”', 'snn' ), find.trim() ) : page.label ),
				clsNow ? h( 'span', { className: 'snn-gc-badge' + ( clsNow.locked ? ' is-locked' : '' ) }, ( clsNow.locked ? '🔒 ' : '' ) + '.' + clsNow.name ) : null,
				hovering ? h( 'span', { className: 'snn-hover-badge' }, sprintf( /* translators: %s: a state name, such as Hover */ __( '%s state', 'snn' ), stateLabel ) ) : null
			),
			clsNow && clsNow.locked
				? h( 'p', { className: 'snn-hint snn-gc-hint' }, __( 'This class is locked. Unlock it in Global Styles → Classes to change it.', 'snn' ) )
				: null,
			hovering ? h( StateExtras, { a, L, set, Lset, stateNow, selNow, onPick: setStateOn } ) : null,
			h(
				ContentRest,
				{ hovering: !! ( clsNow && clsNow.locked ) },
				findQ
					? findResults.length
						? findResults
						: h( 'p', { className: 'snn-hint snn-find-none' }, __( 'No setting matches. Try another word, such as radius, shadow or gap.', 'snn' ) )
					: page.kind === 'css'
					? h( CssPane, { a: sa, set: sset, editor: data.cssEditor, views: ! clsNow && ! hovering, scope: clsNow ? '.' + clsNow.name : hovering ? stateLabel : '' } )
					: page.sections.map( ( s ) => h( Group, { key: s.title, title: s.title === page.label ? '' : s.title, tip: s.tip }, s.rows.map( rowFor ) ) )
			)
		);

		// Conditions, Interactions or Animations open: only that panel shows, under the icons that open and close it.
		// The view and the tabs are hidden.
		if ( sub ) {
			return h(
				'div',
				{ className: 'snn-panel' },
				h(
					'div',
					{ className: 'snn-head' },
					h(
						'div',
						{ className: 'snn-bt-name-row' },
						h( 'div', { className: 'snn-name' }, SUB_TITLES[ sub ] ),
						h( HeadIcons, { conditions: conditions.length, interactions: interactions.length, animations: gsapCount, open: sub, onOpen: setSub } )
					)
				),
				// The clear way back: Content and Style come back (the icon above does the same).
				h(
					'button',
					{ type: 'button', className: 'snn-sub-back-row', onClick: () => setSub( null ) },
					h( 'span', { className: 'snn-sub-back-arrow', 'aria-hidden': 'true' }, '←' ),
					sprintf( /* translators: %s: the block name, such as Div */ __( 'Back to %s', 'snn' ), def.title )
				),
				h(
					'div',
					{ className: 'snn-bt-sub-body' },
					sub === 'conditions'
						? h( ConditionsEditor, { sets: conditions, onChange: ( v ) => set( { conditions: v } ) } )
						: sub === 'animations'
							? h( AnimationsPane, { attrs: a, clientId, title: def.title, onChange: ( v ) => set( { gsapTweens: v.tweens, gsapScroll: v.scroll } ) } )
							: h( InteractionsEditor, { items: interactions, onChange: ( v ) => set( { interactions: v } ) } )
				)
			);
		}

		return h(
			C.BindContext.Provider,
			{ value: { clientId, state: stateNow, cls: !! clsNow, keys: bindKeys } },
			h(
			'div',
			{ className: 'snn-panel' + ( clsNow ? ' is-cls' : '' ) },
			header,
			h( 'div', { className: 'snn-tabs', role: 'tablist' }, tabButton( 'default', __( 'Content', 'snn' ) ), tabButton( 'style', __( 'Style', 'snn' ) ) ),
			// Search settings: at the top, under the tabs, and sticky, so it is there without scrolling to the end.
			h(
				'div',
				{ className: 'snn-find' + ( findQ ? ' is-on' : '' ) },
				h( 'input', {
					type: 'search',
					className: 'snn-find-input',
					value: find,
					spellCheck: false,
					placeholder: __( 'Search settings', 'snn' ),
					'aria-label': __( 'Search settings', 'snn' ),
					onChange: ( e ) => {
						setFind( e.target.value );
						if ( e.target.value.trim() && tabNow !== 'style' ) {
							setTab( 'style' );
						}
					},
					onKeyDown: ( e ) => {
						if ( e.key === 'Escape' && find ) {
							e.preventDefault();
							e.stopPropagation();
							setFind( '' );
						}
					},
				} )
			),
			tabNow === 'default' ? defaultPane : stylePane
			)
		);
	}

	/**
	 * True when a block setting differs from its registered default (base: the block's defaults, the Pane's base prop).
	 * Objects and lists are compared by their JSON. This is what the blue dot of a Content row shows.
	 */
	function isChanged( a, base, key ) {
		const v = a[ key ];
		const d = base ? base[ key ] : undefined;
		if ( v !== null && typeof v === 'object' ) {
			return JSON.stringify( v ) !== JSON.stringify( d === undefined ? ( Array.isArray( v ) ? [] : {} ) : d );
		}
		return ( v === undefined ? '' : v ) !== ( d === undefined ? '' : d );
	}

	/**
	 * The HTML tag row of a block's own Pane: the tags of its definition (def.tags, from block.php), without a for a
	 * block that can be a link (its element is an a when a URL is set, see SNN_Block_Link). The dot compares with def.tag.
	 */
	function TagRow( { a, set, def } ) {
		const linkable = def.supports && def.supports.link;
		const tags = def.tags.filter( ( t ) => ! ( linkable && t === 'a' ) );
		const value = tags.indexOf( a.tagName ) !== -1 ? a.tagName : def.tag;
		return h(
			Row,
			{ label: __( 'HTML tag', 'snn' ), changed: value !== def.tag, tip: 'tagName' },
			h( Select, { label: __( 'HTML tag', 'snn' ), tip: 'tagName', value, options: tags.map( ( t ) => ( { value: t, label: t } ) ), onChange: ( v ) => set( { tagName: v } ) } )
		);
	}

	/** The query's badge text on the canvas: its title, its post type and its count. */
	function badgeText( q ) {
		if ( q.source === 'field' ) {
			const loop = ( ( ( snn.data.controls || {} ).dynamic || {} ).loops || [] ).find( ( f ) => f.value === q.field );
			return __( 'Query loop', 'snn' ) + ' · ' + ( loop ? loop.label.split( ' · ' )[ 0 ] : q.field );
		}
		const type = POST_TYPE_OPTIONS.find( ( o ) => o.value === q.postType );
		return __( 'Query loop', 'snn' ) + ' · ' + ( type ? type.label : q.postType ) + ' · ' + ( q.perPage || '10' );
	}


	Object.assign( snn.panel, { Panel, badgeText, ContentRest, TagRow, isChanged } );
} )( window.wp );

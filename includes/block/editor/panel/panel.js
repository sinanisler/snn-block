/**
 * SNN block editor: the panel (the inspector): the header, the Content and Style tabs, and the sub-panels.
 *
 * Part of the editor split of the old layout-blocks.js (see the change notes).
 */
( function ( wp ) {
	const C = snn.controls;
	const I = snn.layoutIcons;
	const { createElement: h, Fragment, useState, useEffect } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { Row, SwitchRow, Accordion, Select, Segmented, Group, Disclosure, Switch, effectiveValues, tipAttr, closeStep } = C;
	const { HeadIcons, ClassesEditor, AttributesEditor, ConditionsEditor, InteractionsEditor } = snn.blockTools;
	const { AnimationsPane, stateOf } = snn.animationPane;
	const { Button } = wp.components;
	const { create } = wp.richText;
	const data = snn.data.controls || {};
	const { BoxModel, CssPane, Glyph, LayoutFields, POST_TYPE_OPTIONS, QueryFields, STYLE_PAGES, StyleRow, ViewSwitch, changedQuery, groupChanged, options } = snn.panel;

	/**
	 * The place in the panel: the tab, the sub-panel (null, or conditions, interactions, animations) and the Style group.
	 * The block's Edit unmounts when another block is selected, so the place is kept here instead. The next block opens
	 * where the last one was left. It lasts for the editor session; a reload starts on Content.
	 */
	const panelPlace = { tab: 'default', sub: null, stylePage: 'layout', state: '' };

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
		return { ...( hs.base || {} ), customCss: hs.css || '', responsive: { tablet: hs.tablet || {}, mobile: hs.mobile || {} }, __inherit: a };
	}

	/**
	 * Writes a Style value to a state, in the shape a state keeps: a base value, or a view's values (the responsive shape
	 * the panel's helpers write), in the states attribute. One set is one undo step.
	 */
	function stateWriter( a, set, id ) {
		return ( patch ) => {
			const hs = snn.styleProps.stateValues( a, id );
			const next = { base: { ...( hs.base || {} ) }, tablet: { ...( hs.tablet || {} ) }, mobile: { ...( hs.mobile || {} ) }, css: hs.css || '' };
			// A class state keeps its place and label, and stays while it sets nothing (it was added on purpose).
			const isClass = snn.styleProps.isClassState( id );
			if ( isClass ) {
				next.on = hs.on || 'self';
				next.label = hs.label || '';
			}
			Object.keys( patch ).forEach( ( k ) => {
				if ( k === 'customCss' ) {
					next.css = patch[ k ] || '';
				} else if ( k === 'responsive' ) {
					const views = patch.responsive || {};
					next.tablet = { ...( views.tablet || {} ) };
					next.mobile = { ...( views.mobile || {} ) };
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
		return !! ( hs && ( hs.css || [ 'base', 'tablet', 'mobile' ].some( ( v ) => Object.keys( hs[ v ] || {} ).length > 0 ) ) );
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
	function StateBar( { id, state, used, disabled, onPick, classList, onSaveClass, onRemoveClass } ) {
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
		const current = classes.find( ( c ) => c.id === state );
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
				h( 'span', { className: 'snn-state-hash' }, '#' + ( id || '' ) ),
				state
					? h(
							'span',
							{ className: 'snn-state-chip' + ( current ? ' is-class' : '' ), title: current ? classSelector( current.name, current.on ) : STATE_NAMES[ state ] || '' },
							current ? ( current.on === 'self' ? '.' : current.on === 'parent' ? '> .' : '↑ .' ) + current.name : selectors[ state ] || state
					  )
					: null,
				state
					? h( 'button', { type: 'button', className: 'snn-state-clear', 'aria-label': __( 'Back to Normal', 'snn' ), onClick: () => onPick( '' ) }, '×' )
					: null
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
			)
		);
	}

	/**
	 * The Content tab of a block without its own pane: its element (the tag), its link (the a tag), its layout (only the
	 * layout blocks that hold children: Section, Container, Div) and its query loop (only the blocks that offer one).
	 */
	function GenericPane( { a, set, def, parent, device, base, layoutA, layoutSet, hovering, stateLabel } ) {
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
					h( LayoutFields, { a: layoutA || a, set: layoutSet || set, base, device, parent } )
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
		// The states are for the Style values. A block with supports.hover false has none (its states button is not shown).
		const noHover = def.supports && def.supports.hover === false;
		const stateKnown = stateOn && ( stateSelectors()[ stateOn ] || ( snn.styleProps.isClassState( stateOn ) && a.states && a.states[ stateOn ] ) );
		const stateNow = ! noHover && stateKnown ? stateOn : '';
		// True while any state is edited (the name is kept: the block panes read it as "a state is on").
		const hovering = !! stateNow;
		// What the Style values are read and written as: the state's layer while a state is on, else the block itself.
		const sa = hovering ? stateLayer( a, stateNow ) : a;
		const sset = hovering ? stateWriter( a, set, stateNow ) : set;
		const classNow = snn.styleProps.isClassState( stateNow ) ? classStates( a ).find( ( c ) => c.id === stateNow ) : null;
		const stateLabel = hovering ? ( classNow ? classNow.label || '.' + classNow.name : STATE_NAMES[ stateNow ] || stateSelectors()[ stateNow ] ) : '';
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

		const header = h(
			'div',
			{ className: 'snn-head' },
			h(
				'div',
				{ className: 'snn-bt-name-row' },
				h( 'div', { className: 'snn-name' }, def.title ),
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
				state: stateNow,
				used: noHover ? [] : usedStates( a ),
				disabled: noHover,
				classList: classStates( a ),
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
						states[ newId ] = { on: v.on, label: v.label, base: {}, tablet: {}, mobile: {}, css: '' };
					}
					closeStep();
					set( { states } );
					return newId;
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
			h( ViewSwitch, null )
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
			: h( GenericPane, { a, set, def, parent, device, base, layoutA: sa, layoutSet: sset, hovering, stateLabel } );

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
						changed: groupChanged( sa, p ),
						tip: 'style.' + p.id,
					} ) ),
					onChange: setStylePage,
				} )
			),
			h(
				'div',
				{ className: 'snn-page-head' },
				h( 'span', Object.assign( { className: 'snn-page-title' }, tipAttr( 'style.' + page.id ) ), page.label ),
				hovering ? h( 'span', { className: 'snn-hover-badge' }, sprintf( /* translators: %s: a state name, such as Hover */ __( '%s state', 'snn' ), stateLabel ) ) : null
			),
			page.kind === 'css'
				? h( CssPane, { a: sa, set: sset, editor: data.cssEditor } )
				: page.sections.map( ( s ) => h( Group, { key: s.title, title: s.title, tip: s.tip }, s.rows.map( rowFor ) ) )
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
			'div',
			{ className: 'snn-panel' },
			header,
			h( 'div', { className: 'snn-tabs', role: 'tablist' }, tabButton( 'default', __( 'Content', 'snn' ) ), tabButton( 'style', __( 'Style', 'snn' ) ) ),
			tabNow === 'default' ? defaultPane : stylePane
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
		const type = POST_TYPE_OPTIONS.find( ( o ) => o.value === q.postType );
		return __( 'Query loop', 'snn' ) + ' · ' + ( type ? type.label : q.postType ) + ' · ' + ( q.perPage || '10' );
	}


	Object.assign( snn.panel, { Panel, badgeText, ContentRest, TagRow, isChanged } );
} )( window.wp );

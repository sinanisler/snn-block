/**
 * SNN block tools for the block editor: the parts of the panel header and of its sub-panels.
 *
 *   HeadIcons           the Conditions and Interactions buttons, and the GSAP animations button when the GSAP
 *                       setting is on: top right of the panel, in that order
 *   ClassesEditor       the custom classes as tokens: a space, Enter or leaving the field makes each name a token
 *   AttributesEditor    the custom attributes: name and value rows, names checked the way the server checks them
 *   (the sub-panels open in place of the tabs: layout-blocks.js shows only the open panel)
 *   ConditionsEditor    sets of conditions: the sets are alternatives (Or), the rows in a set all hold (And)
 *   InteractionsEditor  when a trigger happens, do an action on this element or on the one with an ID
 *                       (Start animation plays a normal animation: fade in, slide, zoom...)
 *   (the GSAP animations pane is controls/animation-pane.js, not here)
 *
 * Loaded before layout-blocks.js (see includes/block/layout-blocks.php), which uses these parts in its panel.
 * The catalogs (conditions, triggers, actions) come from block-tools.php through snnBlockToolsData.
 * Exposes snn.blockTools. Uses wp.element only, so it runs on the editor's own React.
 */
( function ( wp, C ) {
	const { createElement: h, Fragment, useState, useRef } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { Row, Select, TextField, tipAttr } = C;
	const data = snn.data.blockTools || {};
	const CATALOG = data.conditions || [];
	const GROUPS = data.groups || {};
	const CLASS_ACTIONS = data.classActions || [];
	const GROUP_ACTIONS = data.groupActions || [];
	const INTERVAL = data.intervalMs || { default: 5000, min: 500, max: 60000 };
	const ATTR_ACTIONS = data.attrActions || [];
	const STORAGE_ACTIONS = data.storageActions || [];
	const STORAGE_CHECKS = data.storageChecks || [];
	/** Triggers that can run once or every time. */
	const REPEATABLE = [ 'enterView', 'leaveView', 'scroll' ];
	const STORES = [
		{ value: 'local', label: __( 'Kept (local storage)', 'snn' ) },
		{ value: 'session', label: __( 'This visit (session storage)', 'snn' ) },
	];

	/** A browser storage key: letters, digits and - _ . */
	function sanitizeKey( v ) {
		return String( v || '' ).replace( /[^A-Za-z0-9_.-]/g, '' ).slice( 0, 60 );
	}

	/** An attribute name: lower case letters, digits and - _ : . ; on… and style are refused by the server too. */
	function sanitizeAttr( v ) {
		return String( v || '' ).toLowerCase().replace( /[^a-z0-9_:.-]/g, '' ).slice( 0, 60 );
	}

	function attrRefused( name ) {
		return !! name && ( name.indexOf( 'on' ) === 0 || [ 'style', 'srcdoc', 'formaction', 'xlink:href' ].indexOf( name ) !== -1 || ! /^[a-z]/.test( name ) );
	}

	/** A plain text input of the interaction card. */
	function Plain( { value, placeholder, label, tip, onChange, prefix } ) {
		const input = h( 'input', {
			type: 'text',
			className: 'snn-input',
			value: value || '',
			placeholder,
			spellCheck: false,
			'aria-label': label,
			...tipAttr( tip ),
			onChange: ( e ) => onChange( e.target.value ),
		} );
		return prefix ? h( 'div', { className: 'snn-bt-idwrap' }, h( 'span', { className: 'snn-bt-hash', 'aria-hidden': 'true' }, prefix ), input ) : input;
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	/** A CSS ID: letters, digits, hyphen and underscore only. */
	function sanitizeId( v ) {
		return String( v || '' ).replace( /[^A-Za-z0-9_-]/g, '' );
	}

	/** Class names as typed: letters, digits, hyphen and underscore. A space or a line break separates names. */
	function cleanClassText( v ) {
		return String( v || '' ).replace( /[^A-Za-z0-9_\-\s]/g, '' ).replace( /\s/g, ' ' );
	}

	/** Class names typed in one field: spaces between names are kept. */
	function sanitizeClassList( v ) {
		return String( v || '' ).replace( /[^A-Za-z0-9_\- ]/g, '' );
	}

	/* ------------------------------------------------------------------
	 * Glyphs: 16 px line icons, drawn in the panel's colour
	 * ---------------------------------------------------------------- */

	function glyph( name ) {
		const parts = {
			conditions: [
				h( 'path', { key: 'a', d: 'M8 2.5 13.5 5.2 8 7.9 2.5 5.2Z' } ),
				h( 'path', { key: 'b', d: 'M2.5 8.2 8 10.9l5.5-2.7' } ),
				h( 'path', { key: 'c', d: 'M2.5 11.1 8 13.8l5.5-2.7' } ),
			],
			// A bolt: something happens. (The cursor is the States button's.)
			interactions: [ h( 'path', { key: 'a', d: 'M9.2 1.8 3.6 9h3.9l-.7 5.2L12.4 7H8.5z' } ) ],
			// Two sparkles: the GSAP animations
			animations: [
				h( 'path', { key: 'a', d: 'M6 2.5Q6.6 5.6 9.5 6.25Q6.6 6.9 6 10Q5.4 6.9 2.5 6.25Q5.4 5.6 6 2.5Z' } ),
				h( 'path', { key: 'b', d: 'M12 9.2Q12.2 10.8 13.8 11Q12.2 11.2 12 12.8Q11.8 11.2 10.2 11Q11.8 10.8 12 9.2Z' } ),
			],
			// Query loop: two arrows that repeat the block (the List View badge; the panel has the switch, not an icon)
			loop: [
				h( 'path', { key: 'a', d: 'M2.5 6.5v-1a2 2 0 0 1 2-2h7' } ),
				h( 'path', { key: 'b', d: 'M9.5 1.5 12 3.5 9.5 5.5' } ),
				h( 'path', { key: 'c', d: 'M13.5 9.5v1a2 2 0 0 1-2 2h-7' } ),
				h( 'path', { key: 'd', d: 'M6.5 14.5 4 12.5l2.5-2' } ),
			],
			back: [ h( 'path', { key: 'a', d: 'M10 3.5 5.5 8l4.5 4.5' } ) ],
			close: [ h( 'path', { key: 'a', d: 'M4 4l8 8M12 4l-8 8' } ) ],
		};
		return h( 'svg', { className: 'snn-bt-icon', viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' }, ...( parts[ name ] || [] ) );
	}

	function RemoveButton( { label, onClick, tip } ) {
		return h( 'button', { type: 'button', className: 'snn-bt-x', 'aria-label': label, ...tipAttr( tip ), onClick }, glyph( 'close' ) );
	}

	/* ------------------------------------------------------------------
	 * Header
	 * ---------------------------------------------------------------- */

	/**
	 * The Conditions and Interactions buttons, and the GSAP animations button when the GSAP setting is on.
	 * open: the sub-panel shown (or null). A dot marks a block that uses them.
	 */
	function HeadIcons( { conditions, interactions, animations, open, onOpen, hover } ) {
		// The hover state: an H button that switches the Style values to the hover state (hover: { on, used, onToggle }).
		// Its dot shows when the block has a hover value. Not given for the Code block (it has no hover).
		const hoverBtn = hover
			? h(
					'button',
					{
						key: 'hover',
						type: 'button',
						className: 'snn-bt-head-btn snn-bt-head-hover' + ( hover.on ? ' is-on' : '' ) + ( hover.used ? ' is-used' : '' ),
						...tipAttr( 'head.hover' ),
						'aria-label': __( 'Hover state', 'snn' ),
						'aria-pressed': hover.on ? 'true' : 'false',
						onClick: hover.onToggle,
					},
					h( 'span', { className: 'snn-bt-head-letter', 'aria-hidden': 'true' }, 'H' ),
					hover.used ? h( 'span', { className: 'snn-bt-head-dot', 'aria-hidden': 'true' } ) : null
			  )
			: null;
		const items = [
			{ key: 'conditions', label: __( 'Conditions', 'snn' ), count: conditions, name: 'conditions' },
			{ key: 'interactions', label: __( 'Interactions', 'snn' ), count: interactions, name: 'interactions' },
			...( data.gsap ? [ { key: 'animations', label: __( 'Animations', 'snn' ), count: animations, name: 'animations' } ] : [] ),
		].map( ( it ) => ( { ...it, used: it.count > 0 } ) );
		return h(
			'div',
			{ className: 'snn-bt-head-icons', role: 'group', 'aria-label': __( 'Element settings', 'snn' ) },
			hoverBtn,
			items.map( ( it ) =>
				h(
					'button',
					{
						key: it.key,
						type: 'button',
						className: 'snn-bt-head-btn' + ( open === it.key ? ' is-on' : '' ) + ( it.used ? ' is-used' : '' ),
						...tipAttr( 'head.' + it.key ),
						// The count is part of the name, so a screen reader hears "Conditions, 2 set".
						'aria-label': it.used ? sprintf( /* translators: 1: Conditions, Interactions or Animations, 2: how many */ __( '%1$s, %2$d set', 'snn' ), it.label, it.count ) : it.label,
						'aria-pressed': open === it.key ? 'true' : 'false',
						onClick: () => onOpen( open === it.key ? null : it.key ),
					},
					glyph( it.name ),
					// A small number on the icon: how many conditions, interactions or animations the block has.
					it.used ? h( 'span', { className: 'snn-bt-head-count', 'aria-hidden': 'true' }, it.count > 9 ? '9+' : String( it.count ) ) : null
				)
			)
		);
	}

	/** The custom classes, as tokens. A space, Enter or leaving the field makes the word typed a token. Backspace in an
	 *  empty field takes the last token back into the field, to edit it. The stored value is still one space-separated string. */
	function ClassesEditor( { value, onChange } ) {
		const [ draft, setDraft ] = useState( '' );
		const field = useRef( null );
		const names = String( value || '' ).split( /\s+/ ).filter( Boolean );
		/* Adds the words that are new: a name already there is not added twice. */
		const addWords = ( words ) => {
			const next = names.slice();
			words.forEach( ( w ) => {
				if ( w && next.indexOf( w ) === -1 ) {
					next.push( w );
				}
			} );
			if ( next.length !== names.length ) {
				onChange( next.join( ' ' ) );
			}
		};
		const commitDraft = () => {
			addWords( cleanClassText( draft ).split( ' ' ) );
			setDraft( '' );
		};
		const remove = ( n ) => onChange( names.filter( ( x ) => x !== n ).join( ' ' ) );
		return h(
			'div',
			{
				className: 'snn-bt-tokens',
				onMouseDown: ( e ) => {
					// A click on the empty part of the field focuses the input, as a text field does.
					if ( e.target === e.currentTarget && field.current ) {
						e.preventDefault();
						field.current.focus();
					}
				},
			},
			names.map( ( n ) =>
				h(
					'span',
					{ key: n, className: 'snn-bt-token' },
					n,
					h( RemoveButton, { label: __( 'Remove class', 'snn' ) + ' ' + n, tip: 'classRemove', onClick: () => remove( n ) } )
				)
			),
			h( 'input', {
				ref: field,
				type: 'text',
				className: 'snn-bt-token-input',
				value: draft,
				placeholder: names.length ? '' : __( 'Add classes', 'snn' ),
				spellCheck: false,
				autoComplete: 'off',
				'aria-label': __( 'Classes', 'snn' ),
			...tipAttr( 'classes' ),
				onChange: ( e ) => {
					// Every space ends a word: the words before the last space become tokens, the rest stays in the field.
					const parts = cleanClassText( e.target.value ).split( ' ' );
					const last = parts.pop();
					addWords( parts );
					setDraft( last );
				},
				onKeyDown: ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						commitDraft();
					} else if ( e.key === 'Backspace' && draft === '' && names.length ) {
						e.preventDefault();
						const last = names[ names.length - 1 ];
						onChange( names.slice( 0, -1 ).join( ' ' ) );
						setDraft( last );
					}
				},
				onBlur: commitDraft,
			} )
		);
	}

	/* ------------------------------------------------------------------
	 * Custom attributes
	 * ---------------------------------------------------------------- */

	/** The rule the PHP side applies (SNN_Layout_Blocks::clean_attributes): a plain name, or data- or aria-. */
	const ATTR_NAME = /^(data-|aria-)?[a-z][a-z0-9_-]{0,58}$/;

	function attrNameAllowed( n ) {
		return ATTR_NAME.test( n ) && n.indexOf( 'on' ) !== 0 && [ 'class', 'id', 'style' ].indexOf( n ) === -1;
	}

	/** Name and value rows. A name that the server would drop is marked, and is not written. */
	function AttributesEditor( { value, onChange } ) {
		const rows = Array.isArray( value ) ? value : [];
		const setAt = ( i, patch ) => onChange( rows.map( ( r, j ) => ( j === i ? { ...r, ...patch } : r ) ) );
		const removeAt = ( i ) => onChange( rows.filter( ( r, j ) => j !== i ) );
		const add = () => onChange( rows.concat( [ { name: '', value: '' } ] ) );
		return h(
			'div',
			{ className: 'snn-bt-attrs' },
			rows.map( ( r, i ) => {
				const name = String( r.name || '' );
				const bad = name !== '' && ! attrNameAllowed( name );
				return h(
					'div',
					{ key: i, className: 'snn-bt-attr' + ( bad ? ' is-bad' : '' ) },
					h(
						'div',
						{ className: 'snn-bt-attr-top' },
						h( 'input', {
							type: 'text',
							className: 'snn-input',
							value: name,
							placeholder: __( 'Name', 'snn' ),
							spellCheck: false,
							'aria-label': __( 'Attribute name', 'snn' ),
							...( bad
								? { 'data-snn-tip-name': __( 'Not allowed', 'snn' ), 'data-snn-tip-text': __( 'Use data-, aria- or a plain name. No on*, class, id or style.', 'snn' ) }
								: tipAttr( 'attrName' ) ),
							onChange: ( e ) => setAt( i, { name: e.target.value.toLowerCase().replace( /[^a-z0-9_-]/g, '' ) } ),
						} ),
						h( RemoveButton, { label: __( 'Remove attribute', 'snn' ), tip: 'attrRemove', onClick: () => removeAt( i ) } )
					),
					h( 'input', {
						type: 'text',
						className: 'snn-input',
						value: r.value || '',
						placeholder: __( 'Value', 'snn' ),
						spellCheck: false,
						'aria-label': __( 'Attribute value', 'snn' ),
						...tipAttr( 'attrValue' ),
						onChange: ( e ) => setAt( i, { value: e.target.value } ),
					} )
				);
			} ),
			rows.length < 20
				? h( 'button', { type: 'button', className: 'snn-bt-link', onClick: add, ...tipAttr( 'attrAdd' ) }, __( 'Add attribute', 'snn' ) )
				: null
		);
	}

	/* ------------------------------------------------------------------
	 * Conditions
	 * ---------------------------------------------------------------- */

	/** The first choice of a condition: its first operator and its first option (or nothing for free text). */
	function freshCondition( def ) {
		return {
			key: def.key,
			compare: def.compare.length ? def.compare[ 0 ].value : '==',
			value: def.options && def.options.length ? def.options[ 0 ].value : '',
		};
	}

	function findCondition( key ) {
		return CATALOG.find( ( c ) => c.key === key ) || CATALOG[ 0 ];
	}

	/** The value field of a condition, by its kind: a date, a choice, or free text with the dynamic data button. */
	function valueField( def, c, onPatch ) {
		// A yes or no check, and is empty / is not empty, need no value.
		if ( def.value === 'none' || c.compare === 'empty' || c.compare === 'empty_not' ) {
			return null;
		}
		const inputs = { date: 'date', time: 'time', datetime: 'datetime-local' };
		if ( inputs[ def.value ] ) {
			return h( 'input', {
				type: inputs[ def.value ],
				className: 'snn-input',
				value: c.value || '',
				'aria-label': def.label,
				...tipAttr( 'conditionValue' ),
				onChange: ( e ) => onPatch( { value: e.target.value } ),
			} );
		}
		if ( def.options && def.options.length ) {
			return h( Select, { tip: 'conditionValue',
				value: c.value,
				options: def.options,
				label: def.label,
				onChange: ( v ) => onPatch( { value: v } ),
			} );
		}
		return h( TextField, { tip: 'conditionValue',
			label: def.label,
			value: c.value || '',
			placeholder: def.placeholder || __( 'value', 'snn' ),
			inputMode: def.value === 'number' ? 'decimal' : undefined,
			onChange: ( v ) => onPatch( { value: v } ),
		} );
	}

	/** One condition: its key on the first line; its dynamic data (if it has one), then operator and value. */
	function ConditionRow( { c, onKey, onPatch, onRemove } ) {
		const def = findCondition( c.key );
		return h(
			'div',
			{ className: 'snn-bt-cond' },
			h(
				'div',
				{ className: 'snn-bt-cond-line' },
				h(
					'select',
					{
						className: 'snn-select',
						value: def.key,
						'aria-label': __( 'Condition', 'snn' ),
							...tipAttr( 'conditionField' ),
						onChange: ( e ) => onKey( e.target.value ),
					},
					Object.keys( GROUPS ).map( ( g ) => {
						const items = CATALOG.filter( ( x ) => x.group === g );
						return items.length
							? h(
									'optgroup',
									{ key: g, label: GROUPS[ g ] },
									items.map( ( x ) => h( 'option', { key: x.key, value: x.key }, x.label ) )
							  )
							: null;
					} )
				),
				h( RemoveButton, { label: __( 'Remove condition', 'snn' ), tip: 'conditionRemove', onClick: onRemove } )
			),
			def.left
				? h(
						'div',
						{ className: 'snn-bt-cond-line' },
						def.leftLabel
							? h( 'input', {
									type: 'text',
									className: 'snn-input',
									value: c.dynamic || '',
									placeholder: def.leftPlaceholder || '',
									spellCheck: false,
									'aria-label': def.leftLabel,
									title: def.leftLabel,
									...tipAttr( 'conditionLeft' ),
									onChange: ( e ) => onPatch( { dynamic: e.target.value.replace( /[^A-Za-z0-9_.:\-\[\]]/g, '' ) } ),
							  } )
							: h( TextField, {
									label: __( 'Dynamic data', 'snn' ), tip: 'conditionField',
									value: c.dynamic || '',
									placeholder: '{post_title}',
									onChange: ( v ) => onPatch( { dynamic: v } ),
							  } )
				  )
				: null,
			h(
				'div',
				{ className: 'snn-bt-cond-line' },
				h(
					'div',
					{ className: 'snn-bt-cond-compare' },
					h( Select, {
						value: c.compare,
						options: def.compare,
						label: __( 'Compare', 'snn' ), tip: 'conditionCompare',
						onChange: ( v ) => onPatch( { compare: v } ),
					} )
				),
				h( 'div', { className: 'snn-bt-cond-value' }, valueField( def, c, onPatch ) )
			)
		);
	}

	/**
	 * The sets of conditions. A set holds when all its rows hold (And); the block shows when any set holds
	 * (Or). With no set, the block always shows, and the hint says so.
	 */
	function ConditionsEditor( { sets, onChange } ) {
		const list = Array.isArray( sets ) ? sets : [];
		const replaceAt = ( si, ci, next ) => onChange( list.map( ( set, i ) => ( i !== si ? set : set.map( ( c, j ) => ( j !== ci ? c : next ) ) ) ) );
		const patchAt = ( si, ci, change ) => replaceAt( si, ci, { ...list[ si ][ ci ], ...change } );
		const removeAt = ( si, ci ) =>
			onChange(
				list
					.map( ( set, i ) => ( i !== si ? set : set.filter( ( _, j ) => j !== ci ) ) )
					.filter( ( set ) => set.length > 0 )
			);
		const addTo = ( si ) => onChange( list.map( ( set, i ) => ( i === si ? [ ...set, freshCondition( findCondition( 'user_logged_in' ) ) ] : set ) ) );
		const addOrGroup = () => onChange( [ ...list, [ freshCondition( findCondition( 'user_logged_in' ) ) ] ] );
		const start = () => onChange( [ [ freshCondition( findCondition( 'user_logged_in' ) ) ] ] );

		const body = [];
		list.forEach( ( set, si ) => {
			if ( si > 0 ) {
				body.push( h( 'div', { key: 'or' + si, className: 'snn-bt-join' }, __( 'Or', 'snn' ) ) );
			}
			body.push(
				h(
					'div',
					{ key: 'set' + si, className: 'snn-bt-set' },
					set.map( ( c, ci ) =>
						h(
							Fragment,
							{ key: 'c' + ci },
							ci > 0 ? h( 'div', { className: 'snn-bt-join' }, __( 'And', 'snn' ) ) : null,
							h( ConditionRow, {
								c,
								onKey: ( key ) => replaceAt( si, ci, freshCondition( findCondition( key ) ) ),
								onPatch: ( change ) => patchAt( si, ci, change ),
								onRemove: () => removeAt( si, ci ),
							} )
						)
					),
					h( 'button', { type: 'button', className: 'snn-bt-link', onClick: () => addTo( si ), ...tipAttr( 'conditionAdd' ) }, __( 'Add condition', 'snn' ) )
				)
			);
		} );

		return h(
			'div',
			{ className: 'snn-bt-conds' },
			list.length
				? body
				: h( 'p', { className: 'snn-hint' }, __( 'Shown always. Add a condition to show this element only when it holds.', 'snn' ) ),
			h(
				'div',
				{ className: 'snn-bt-conds-end' },
				list.length
					? h( 'button', { type: 'button', className: 'snn-bt-link', onClick: addOrGroup, ...tipAttr( 'conditionAddGroup' ) }, __( 'Add Or group', 'snn' ) )
					: h( 'button', { type: 'button', className: 'snn-bt-link', onClick: start, ...tipAttr( 'conditionAdd' ) }, __( 'Add condition', 'snn' ) )
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Interactions
	 * ---------------------------------------------------------------- */

	/**
	 * The interactions. Each one: when (the trigger), do (the action), on (this element, or the element with
	 * the ID typed), and the class names for the class actions.
	 */
	function InteractionsEditor( { items, onChange } ) {
		const list = Array.isArray( items ) ? items : [];
		const triggers = data.triggers || [];
		const actions = data.actions || [];
		const animationTypes = data.animationTypes || [];
		const msDefault = ( data.animationMs && data.animationMs.default ) || 1000;
		const setAt = ( i, change ) => onChange( list.map( ( it, j ) => ( j === i ? { ...it, ...change } : it ) ) );
		const removeAt = ( i ) => onChange( list.filter( ( _, j ) => j !== i ) );
		// Changing the action: a class action keeps the class names, anything else starts empty. Start animation
		// also sets the trigger to the viewport and the default times.
		const changeAction = ( i, v ) => {
			const prev = list[ i ] || {};
			const keep = CLASS_ACTIONS.indexOf( v ) !== -1 && CLASS_ACTIONS.indexOf( prev.action ) !== -1;
			const change = { action: v, value: keep ? prev.value : '' };
			if ( ATTR_ACTIONS.indexOf( v ) === -1 ) {
				change.attr = undefined;
			}
			if ( STORAGE_ACTIONS.indexOf( v ) === -1 ) {
				change.key = undefined;
				change.store = undefined;
			} else {
				change.store = prev.store || 'local';
				change.key = prev.key || '';
			}
			if ( v === 'startAnimation' ) {
				change.trigger = 'enterView';
				change.duration = prev.duration !== undefined ? prev.duration : msDefault;
				change.delay = prev.delay !== undefined ? prev.delay : 0;
			}
			setAt( i, change );
		};
		const add = () => onChange( [ ...list, { trigger: 'click', action: 'hide', target: 'self', value: '' } ] );

		return h(
			'div',
			{ className: 'snn-bt-acts' },
			list.length === 0
				? h( 'p', { className: 'snn-hint' }, __( 'Nothing happens yet. When a trigger happens, do an action.', 'snn' ) )
				: null,
			list.map( ( it, i ) => {
				const isClass = CLASS_ACTIONS.indexOf( it.action ) !== -1;
				const isGroup = GROUP_ACTIONS.indexOf( it.action ) !== -1;
				const isAttr = ATTR_ACTIONS.indexOf( it.action ) !== -1;
				const isStorage = STORAGE_ACTIONS.indexOf( it.action ) !== -1;
				const check = it.if || null;
				const byClass = typeof it.target === 'string' && it.target.charAt( 0 ) === '.';
				const custom = it.target !== 'self' && ! byClass;
				const group = String( it.value || '' ).split( /\s+/ ).filter( Boolean );
				return h(
					'div',
					{ key: i, className: 'snn-bt-card' },
					h(
						'div',
						{ className: 'snn-bt-card-head' },
						h( 'span', null, __( 'Interaction', 'snn' ) + ' ' + ( i + 1 ) ),
						h( RemoveButton, { label: __( 'Remove interaction', 'snn' ), tip: 'interactionRemove', onClick: () => removeAt( i ) } )
					),
					h( Row, { label: __( 'When', 'snn' ), tip: 'interactionTrigger' }, h( Select, { value: it.trigger, options: triggers, tip: 'interactionTrigger', label: __( 'Trigger', 'snn' ), onChange: ( v ) => setAt( i, v === 'interval' ? { trigger: v, every: it.every || INTERVAL.default } : v === 'scroll' ? { trigger: v, offset: it.offset || '300px', dir: it.dir || 'down' } : { trigger: v } ) } ) ),
					it.trigger === 'scroll'
						? h(
								Fragment,
								{ key: 'scroll' },
								h( Row, { label: __( 'At', 'snn' ), tip: 'interactionOffset' }, h( Plain, { value: it.offset, placeholder: '300px', label: __( 'Scroll point', 'snn' ), tip: 'interactionOffset', onChange: ( v ) => setAt( i, { offset: v.replace( /[^0-9pxvh%]/gi, '' ).toLowerCase() } ) } ) ),
								h( Row, { label: __( 'Going', 'snn' ), tip: 'interactionDir' }, h( Select, { value: it.dir || 'down', options: [ { value: 'down', label: __( 'Down past it', 'snn' ) }, { value: 'up', label: __( 'Back up past it', 'snn' ) } ], label: __( 'Direction', 'snn' ), tip: 'interactionDir', onChange: ( v ) => setAt( i, { dir: v } ) } ) )
						  )
						: null,
					REPEATABLE.indexOf( it.trigger ) !== -1
						? h( Row, { label: __( 'Runs', 'snn' ), tip: 'interactionRepeat' }, h( Select, { value: it.repeat ? '1' : '', options: [ { value: '', label: __( 'Once', 'snn' ) }, { value: '1', label: __( 'Every time', 'snn' ) } ], label: __( 'Runs', 'snn' ), tip: 'interactionRepeat', onChange: ( v ) => setAt( i, { repeat: v ? true : undefined } ) } ) )
						: null,
					it.trigger === 'interval'
						? h(
								Row,
								{ label: __( 'Every', 'snn' ), tip: 'interactionEvery' },
								h( MsField, { value: it.every, placeholder: String( INTERVAL.default ), label: __( 'Every', 'snn' ), tip: 'interactionEvery', onChange: ( v ) => setAt( i, { every: v } ) } )
						  )
						: null,
					h( Row, { label: __( 'Do', 'snn' ), tip: 'interactionAction' }, h( Select, { value: it.action, options: actions, tip: 'interactionAction', label: __( 'Action', 'snn' ), onChange: ( v ) => changeAction( i, v ) } ) ),
					isStorage ? null : h(
						Row,
						{ label: __( 'On', 'snn' ), tip: 'interactionTarget' },
						h( Select, {
							value: byClass ? 'class' : custom ? 'custom' : 'self',
							options: [
								{ value: 'self', label: __( 'This element', 'snn' ) },
								{ value: 'custom', label: __( 'Element with ID', 'snn' ) },
								{ value: 'class', label: __( 'Elements with class', 'snn' ) },
							],
							label: __( 'Target', 'snn' ), tip: 'interactionTarget',
							onChange: ( v ) => setAt( i, { target: v === 'self' ? 'self' : v === 'class' ? '.' : '' } ),
						} )
					),
					custom && ! isStorage
						? h(
								Row,
								{ label: __( 'ID', 'snn' ), tip: 'interactionTargetId' },
								h(
									'div',
									{ className: 'snn-bt-idwrap' },
									h( 'span', { className: 'snn-bt-hash', 'aria-hidden': 'true' }, '#' ),
									h( 'input', {
										type: 'text',
										className: 'snn-input',
										value: it.target === 'self' ? '' : it.target || '',
										placeholder: __( 'my-id', 'snn' ),
										spellCheck: false,
										'aria-label': __( 'Target ID', 'snn' ),
											...tipAttr( 'interactionTargetId' ),
										onChange: ( e ) => setAt( i, { target: sanitizeId( e.target.value ) } ),
									} )
								)
						  )
						: null,
					byClass && ! isStorage
						? h(
								Row,
								{ label: __( 'Class', 'snn' ), tip: 'interactionTargetClass' },
								h(
									'div',
									{ className: 'snn-bt-idwrap' },
									h( 'span', { className: 'snn-bt-hash', 'aria-hidden': 'true' }, '.' ),
									h( 'input', {
										type: 'text',
										className: 'snn-input',
										value: it.target.slice( 1 ),
										placeholder: __( 'tab-btn', 'snn' ),
										spellCheck: false,
										'aria-label': __( 'Target class', 'snn' ),
										...tipAttr( 'interactionTargetClass' ),
										onChange: ( e ) => setAt( i, { target: '.' + sanitizeClassList( e.target.value ).split( ' ' )[ 0 ] } ),
									} )
								)
						  )
						: null,
					it.action === 'startAnimation'
						? h(
							Fragment,
							{ key: 'anim' },
							h(
								Row,
								{ label: __( 'Animation', 'snn' ), tip: 'interactionAnimation' },
								h( Select, {
									value: it.value || '',
									options: [ { value: '', label: __( 'Choose', 'snn' ) } ].concat( animationTypes ), tip: 'interactionAnimation',
									label: __( 'Animation', 'snn' ),
									onChange: ( v ) => setAt( i, { value: v } ),
								} )
							),
							h(
								Row,
								{ label: __( 'Duration', 'snn' ), tip: 'interactionDuration' },
								h( MsField, {
									value: it.duration,
									placeholder: String( msDefault ),
									label: __( 'Duration', 'snn' ),
									tip: 'interactionDuration',
									onChange: ( v ) => setAt( i, { duration: v } ),
								} )
							),
							h(
								Row,
								{ label: __( 'Delay', 'snn' ), tip: 'interactionDelay' },
								h( MsField, {
									value: it.delay,
									placeholder: '0',
									label: __( 'Delay', 'snn' ),
									tip: 'interactionDelay',
									onChange: ( v ) => setAt( i, { delay: v } ),
								} )
							)
						)
						: null,
					isClass
						? h(
								Row,
								{ label: isGroup ? __( 'Group', 'snn' ) : __( 'Class', 'snn' ), tip: isGroup ? 'interactionGroup' : 'interactionClass' },
								h( 'input', {
									type: 'text',
									className: 'snn-input',
									value: it.value || '',
									placeholder: isGroup ? __( 'at-1 at-2 at-3', 'snn' ) : __( 'class-name', 'snn' ),
									spellCheck: false,
									'aria-label': __( 'Class', 'snn' ),
										...tipAttr( 'interactionClass' ),
									onChange: ( e ) => setAt( i, { value: sanitizeClassList( e.target.value ) } ),
								} )
						  )
						: null,
					it.action === 'toggleClass' && it.trigger === 'click'
						? h(
								Row,
								{ label: __( 'Says', 'snn' ), tip: 'interactionState' },
								h( Select, {
									value: it.state || '',
									options: [
										{ value: '', label: __( 'Automatic', 'snn' ) },
										{ value: 'expanded', label: __( 'Open or closed', 'snn' ) },
										{ value: 'pressed', label: __( 'On or off', 'snn' ) },
										{ value: 'none', label: __( 'Nothing', 'snn' ) },
									],
									label: __( 'Says', 'snn' ),
									tip: 'interactionState',
									onChange: ( v ) => setAt( i, { state: v || undefined } ),
								} )
						  )
						: null,
					isAttr
						? h(
								Fragment,
								{ key: 'attr' },
								h( Row, { label: __( 'Attribute', 'snn' ), tip: 'interactionAttr' }, h( Plain, { value: it.attr, placeholder: 'aria-expanded', label: __( 'Attribute name', 'snn' ), tip: 'interactionAttr', onChange: ( v ) => setAt( i, { attr: sanitizeAttr( v ) } ) } ) ),
								attrRefused( it.attr ) ? h( 'p', { className: 'snn-hint snn-bt-warn' }, __( 'Event handlers (on…) and style cannot be set here. Use an attribute name such as aria-expanded, data-state or hidden.', 'snn' ) ) : null,
								it.action === 'setAttribute'
									? h( Row, { label: __( 'Value', 'snn' ), tip: 'interactionAttrValue' }, h( Plain, { value: it.value, placeholder: 'true', label: __( 'Attribute value', 'snn' ), tip: 'interactionAttrValue', onChange: ( v ) => setAt( i, { value: v } ) } ) )
									: null
						  )
						: null,
					isStorage
						? h(
								Fragment,
								{ key: 'store' },
								h( Row, { label: __( 'Storage', 'snn' ), tip: 'interactionStore' }, h( Select, { value: it.store || 'local', options: STORES, label: __( 'Storage', 'snn' ), tip: 'interactionStore', onChange: ( v ) => setAt( i, { store: v } ) } ) ),
								h( Row, { label: __( 'Key', 'snn' ), tip: 'interactionKey' }, h( Plain, { value: it.key, placeholder: 'popup-seen', label: __( 'Storage key', 'snn' ), tip: 'interactionKey', onChange: ( v ) => setAt( i, { key: sanitizeKey( v ) } ) } ) ),
								it.action === 'storageSet'
									? h( Row, { label: __( 'Value', 'snn' ), tip: 'interactionKeyValue' }, h( Plain, { value: it.value, placeholder: '1', label: __( 'Storage value', 'snn' ), tip: 'interactionKeyValue', onChange: ( v ) => setAt( i, { value: v } ) } ) )
									: null
						  )
						: null,
					h(
						Row,
						{ label: __( 'Only if', 'snn' ), tip: 'interactionIf' },
						h( Select, {
							value: check ? check.compare : '',
							options: [ { value: '', label: __( 'Always', 'snn' ) } ].concat( STORAGE_CHECKS.map( ( x ) => ( { value: x.value, label: __( 'Storage key', 'snn' ) + ' ' + x.label } ) ) ),
							label: __( 'Only if', 'snn' ),
							tip: 'interactionIf',
							onChange: ( v ) => setAt( i, { if: v ? { store: check ? check.store : 'local', key: check ? check.key : '', compare: v, value: check ? check.value : '' } : undefined } ),
						} )
					),
					check
						? h(
								Fragment,
								{ key: 'if' },
								h( Row, { label: __( 'Storage', 'snn' ), tip: 'interactionStore' }, h( Select, { value: check.store || 'local', options: STORES, label: __( 'Storage', 'snn' ), tip: 'interactionStore', onChange: ( v ) => setAt( i, { if: { ...check, store: v } } ) } ) ),
								h( Row, { label: __( 'Key', 'snn' ), tip: 'interactionKey' }, h( Plain, { value: check.key, placeholder: 'popup-seen', label: __( 'Storage key to check', 'snn' ), tip: 'interactionKey', onChange: ( v ) => setAt( i, { if: { ...check, key: sanitizeKey( v ) } } ) } ) ),
								check.compare !== 'exists' && check.compare !== 'missing'
									? h( Row, { label: __( 'Value', 'snn' ), tip: 'interactionKeyValue' }, h( Plain, { value: check.value, placeholder: '3', label: __( 'Value to compare', 'snn' ), tip: 'interactionKeyValue', onChange: ( v ) => setAt( i, { if: { ...check, value: v } } ) } ) )
									: null
						  )
						: null,
					it.action === 'setClass'
						? h(
								Row,
								{ label: __( 'Set', 'snn' ), tip: 'interactionPick' },
								h( Select, {
									value: it.pick || '',
									options: [ { value: '', label: group.length ? __( 'Choose', 'snn' ) : __( 'Write the group first', 'snn' ) } ].concat( group.map( ( g ) => ( { value: g, label: g } ) ) ),
									label: __( 'Set', 'snn' ),
									tip: 'interactionPick',
									onChange: ( v ) => setAt( i, { pick: v } ),
								} )
						  )
						: null
				);
			} ),
			h( 'button', { type: 'button', className: 'snn-bt-link', onClick: add, ...tipAttr( 'interactionAdd' ) }, __( 'Add interaction', 'snn' ) )
		);
	}

	/** A time in milliseconds: a number field with the unit after it. Empty means the default (the placeholder). */
	function MsField( { value, placeholder, label, tip, onChange } ) {
		return h(
			'div',
			{ className: 'snn-bt-idwrap' },
			h( 'input', {
				type: 'number',
				className: 'snn-input',
				min: 0,
				max: data.animationMs && data.animationMs.max ? data.animationMs.max : 10000,
				step: 50,
				value: value === undefined || value === null ? '' : value,
				placeholder,
				'aria-label': label,
				...tipAttr( tip ),
				onChange: ( e ) => onChange( e.target.value ),
			} ),
			h( 'span', { className: 'snn-bt-unit' }, 'ms' )
		);
	}

	snn.blockTools = {
		HeadIcons,
		ClassesEditor,
		AttributesEditor,
		ConditionsEditor,
		InteractionsEditor,
		sanitizeId,
		glyph,
	};
} )( window.wp, snn.controls );

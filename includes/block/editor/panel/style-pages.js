/**
 * SNN block editor: the Style tab: the groups on the rail, their rows, the box for margin and padding, the gradient stops.
 *
 * Part of the editor split of the old layout-blocks.js (see the change notes).
 */
( function ( wp ) {
	const C = snn.controls;
	const I = snn.layoutIcons;
	const { createElement: h, useState } = wp.element;
	const { __ } = wp.i18n;
	const { Row, SwitchRow, Select, TextField, Dot, Switch, ViewRow, inheritedValue, effectiveValues, pickMedia, setValue, tipAttr, tableSpec, resetValue, closeStep, typingStep } = C;
	const { create } = wp.richText;
	const { allViews, KeywordLength, VARIABLE_GROUPS, ViewValue, options, setHere, setMany, str } = snn.panel;

	/** The overflow choices of the Visibility group. */
	const OVERFLOW_OPTIONS = [
		{ value: 'visible', label: __( 'Visible', 'snn' ) },
		{ value: 'hidden', label: __( 'Hidden', 'snn' ) },
		{ value: 'clip', label: __( 'Clip', 'snn' ) },
		{ value: 'auto', label: __( 'Auto (scroll when needed)', 'snn' ) },
		{ value: 'scroll', label: __( 'Scroll', 'snn' ) },
	];

	/**
	 * A choice of keywords, or a length of its own (background size). Custom is the last choice: it opens a length field
	 * under the choice. A length the view already holds opens Custom by itself. Choosing Custom clears a keyword, so the
	 * canvas and the front end show the same thing (the browser's default until a length is typed).
	 */
	/**
	 * The stops a view shows: its saved list (JSON), or, with nothing saved, two empty stops. The list is written whole,
	 * so a stop is never saved without its colour.
	 */
	function stopsOf( raw, a ) {
		try {
			const list = JSON.parse( raw || 'null' );
			if ( Array.isArray( list ) && list.length ) {
				return list.map( ( s ) => {
					const item = s && typeof s === 'object' ? s : {};
					return { color: str( item.color ), stop: str( item.stop ) };
				} );
			}
		} catch ( e ) {
			// Not a list: two empty stops show instead.
		}
		return [ { color: '', stop: '' }, { color: '', stop: '' } ];
	}

	/**
	 * The colour stops of a gradient: a repeater, one or more stops (a gradient needs two colours, so two at least). Each
	 * stop is a colour with an optional position; Add appends a stop, the cross removes one (not below two).
	 */
	/** Six dots: the grip of a colour stop (drag it to reorder the stops). */
	function GripIcon() {
		const dots = [ [ 5.5, 4 ], [ 10.5, 4 ], [ 5.5, 8 ], [ 10.5, 8 ], [ 5.5, 12 ], [ 10.5, 12 ] ];
		return h(
			'svg',
			{ className: 'snn-grip-icon', viewBox: '0 0 16 16', width: 12, height: 12, 'aria-hidden': 'true', focusable: 'false' },
			dots.map( ( d, i ) => h( 'circle', { key: i, cx: d[ 0 ], cy: d[ 1 ], r: 1.2, fill: 'currentColor' } ) )
		);
	}

	function GradientStops( { a, set, device, typingAs } ) {
		const [ drag, setDrag ] = useState( null ); // { from, over } while a stop is dragged, otherwise null
		const own = setHere( a, device, 'gradientStops' );
		const stops = stopsOf( own !== undefined ? own : inheritedValue( a, device, 'gradientStops' ).value, a );
		// The whole list is written at each change, so a stop added before its colour is typed stays in the list.
		// A typed change (a colour or a position) joins the typing in that field; add, remove and move are discrete steps.
		const write = ( list, key ) => {
			if ( key ) {
				typingStep( key );
			} else {
				closeStep();
			}
			setValue( a, set, device, 'gradientStops', JSON.stringify( list ) );
		};
		const replace = ( i, patch ) => write( stops.map( ( s, j ) => ( j === i ? { ...s, ...patch } : s ) ), ( typingAs || device ) + ':stop' + i + ':' + Object.keys( patch )[ 0 ] );
		// Moves the stop at from to the place of to: a drop, or an arrow key on a grip.
		const move = ( from, to ) => {
			if ( from === to || to < 0 || to >= stops.length ) {
				return;
			}
			const list = stops.slice();
			const [ item ] = list.splice( from, 1 );
			list.splice( to, 0, item );
			write( list );
		};
		return h(
			ViewRow,
			{ label: __( 'Color stops', 'snn' ), device, tip: 'gradientStops', own: ! typingAs && own !== undefined, onReset: () => resetValue( a, set, device, 'gradientStops' ) },
			h(
				'div',
				{ className: 'snn-stops' },
				stops.map( ( s, i ) =>
					h(
						'div',
						{
							key: i,
							className: 'snn-stop' + ( drag && drag.over === i && drag.from !== i ? ' is-over' : '' ),
							onDragOver: ( e ) => {
								if ( drag ) {
									e.preventDefault();
									if ( drag.over !== i ) {
										setDrag( { ...drag, over: i } );
									}
								}
							},
							onDrop: ( e ) => {
								e.preventDefault();
								if ( drag ) {
									move( drag.from, i );
								}
								setDrag( null );
							},
						},
						h( TextField, { label: __( 'Color', 'snn' ) + ' ' + ( i + 1 ), tip: 'gradientStops', value: s.color, kind: 'color', type: 'color', swatch: true, variables: VARIABLE_GROUPS, onChange: ( v ) => replace( i, { color: v } ) } ),
						h( TextField, { label: __( 'Stop', 'snn' ) + ' ' + ( i + 1 ), tip: 'gradientStops', value: s.stop, unit: '%', type: 'percent', onChange: ( v ) => replace( i, { stop: v } ) } ),
						h(
							'span',
							{
								className: 'snn-stop-grip',
								role: 'button',
								tabIndex: 0,
								draggable: true,
								'aria-label': __( 'Move color stop', 'snn' ) + ' ' + ( i + 1 ),
								title: __( 'Drag to reorder, or press the up and down arrow keys', 'snn' ),
								onDragStart: ( e ) => {
									e.dataTransfer.effectAllowed = 'move';
									e.dataTransfer.setData( 'text/plain', String( i ) );
									setDrag( { from: i, over: i } );
								},
								onDragEnd: () => setDrag( null ),
								onKeyDown: ( e ) => {
									if ( e.key !== 'ArrowUp' && e.key !== 'ArrowDown' ) {
										return;
									}
									e.preventDefault();
									const to = e.key === 'ArrowUp' ? i - 1 : i + 1;
									const box = e.currentTarget.closest( '.snn-stops' );
									move( i, to );
									// The stop moves, and the focus goes with it to its new place.
									window.setTimeout( () => {
										const grip = box ? box.querySelectorAll( '.snn-stop-grip' )[ to ] : null;
										if ( grip ) {
											grip.focus();
										}
									}, 0 );
								},
							},
							h( GripIcon )
						),
						stops.length > 2
							? h( 'button', { type: 'button', className: 'snn-stop-remove', 'aria-label': __( 'Remove color stop', 'snn' ), onClick: () => write( stops.filter( ( x, j ) => j !== i ) ) }, '×' )
							: null
					)
				),
				h(
					'button',
					{ type: 'button', className: 'snn-stop-add', onClick: () => write( stops.concat( [ { color: stops[ stops.length - 1 ].color, stop: '' } ] ) ) },
					__( 'Add color stop', 'snn' )
				)
			)
		);
	}

	/**
	 * The Style tab, laid out as Bricks does it: a rail of group icons, one group at a time, and the group's
	 * sections one under another. A row is a property of the table (style-props.php) or a view value. A box is
	 * the four sides of margin or padding, shown as a 2 by 2 grid (BoxModel below).
	 */
	const BOX_MARGIN = { box: 'margin', label: __( 'Margin', 'snn' ), keys: [ 'marginTop', 'marginRight', 'marginBottom', 'marginLeft' ] };

	const BOX_PADDING = { box: 'padding', label: __( 'Padding', 'snn' ), keys: [ 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ] };

	// The border's widths and the corners: the same box. all: the property that sets the four at once (the CSS shorthand).
	const BOX_BORDER = { box: 'borderWidth', all: 'borderWidth', label: __( 'Border width', 'snn' ), keys: [ 'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth' ] };

	const BOX_RADIUS = { box: 'borderRadius', all: 'borderRadius', corners: true, label: __( 'Radius', 'snn' ), keys: [ 'borderTopLeftRadius', 'borderTopRightRadius', 'borderBottomRightRadius', 'borderBottomLeftRadius' ] };

	const CORNER_LABEL = [ __( 'Top left', 'snn' ), __( 'Top right', 'snn' ), __( 'Bottom right', 'snn' ), __( 'Bottom left', 'snn' ) ];

	const CORNER_AREA = [ 'tl', 'tr', 'br', 'bl' ];

	const SIDE_LABEL = [ __( 'Top', 'snn' ), __( 'Right', 'snn' ), __( 'Bottom', 'snn' ), __( 'Left', 'snn' ) ];

	// Where each side sits in the box (layout-blocks.js BoxModel, controls.css .snn-box-grid): the same order as SIDE_LABEL.
	const BOX_AREA = [ 'top', 'right', 'bottom', 'left' ];

	const STYLE_PAGES = [
		{
			id: 'layout',
			label: __( 'Layout', 'snn' ),
			short: __( 'Layout', 'snn' ),
			glyph: 'layout',
			sections: [
				{ tip: 'sec.flexgrid', title: __( 'Flex and grid', 'snn' ), rows: [ 'LAYOUT' ] },
			],
		},
		{
			id: 'spacing',
			label: __( 'Spacing', 'snn' ),
			short: __( 'Spacing', 'snn' ),
			glyph: 'spacing',
			sections: [
				{ tip: 'sec.spacing', title: __( 'Spacing', 'snn' ), rows: [ BOX_MARGIN, BOX_PADDING, 'gap' ] },
			],
		},
		{
			id: 'size',
			label: __( 'Size', 'snn' ),
			short: __( 'Size', 'snn' ),
			glyph: 'size',
			sections: [
				{ tip: 'sec.sizing', title: __( 'Size', 'snn' ), rows: [ 'width', 'minWidth', 'maxWidth', 'maxWidthOff', 'height', 'minHeight', 'maxHeight', 'aspectRatio' ] },
			],
		},
		{
			id: 'position',
			label: __( 'Position and effects', 'snn' ),
			short: __( 'Position', 'snn' ),
			glyph: 'position',
			sections: [
				{ tip: 'sec.positioning', title: __( 'Position', 'snn' ), rows: [ 'position', 'top', 'right', 'bottom', 'left', 'zIndex' ] },
				{ tip: 'sec.effects', title: __( 'Visibility', 'snn' ), rows: [ 'opacity', 'overflow', 'visibility' ] },
				{ tip: 'sec.snap', title: __( 'Scrolling', 'snn' ), rows: [ 'scrollSnapType', 'scrollSnapAlign', 'scrollbarWidth' ] },
				// Rare rules: folded until opened or until one of them holds a value.
				{ tip: 'sec.misc', title: __( 'More', 'snn' ), more: true, rows: [ 'cursor', 'pointerEvents', 'mixBlendMode', 'isolation', 'perspective', 'perspectiveOrigin' ] },
			],
		},
		{
			id: 'typography',
			label: __( 'Typography', 'snn' ),
			short: __( 'Text', 'snn' ),
			glyph: 'typography',
			sections: [
				{ tip: 'sec.text', title: __( 'Text', 'snn' ), rows: [ 'color', 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'fontVariationSettings' ] },
				{ tip: 'sec.alignment', title: __( 'Alignment', 'snn' ), rows: [ 'textAlign', 'textTransform' ] },
				{ tip: 'sec.textSpacing', title: __( 'Spacing', 'snn' ), rows: [ 'lineHeight', 'letterSpacing' ] },
				{ tip: 'sec.more', title: __( 'More', 'snn' ), rows: [ 'textDecoration', 'textWrap', 'whiteSpace', 'writingMode', 'textOrientation' ] },
				{ tip: 'sec.textColumns', title: __( 'Text columns', 'snn' ), rows: [ 'columnCount', 'columnWidth', 'textColumnGap', 'columnRuleWidth', 'columnRuleStyle', 'columnRuleColor', 'columnsSpan', 'breakInside' ] },
				{ tip: 'sec.textShadow', title: __( 'Text shadow', 'snn' ), rows: [ 'textShadowX', 'textShadowY', 'textShadowBlur', 'textShadowColor', 'textShadow' ] },
			],
		},
		{
			id: 'background',
			short: __( 'Backgr.', 'snn' ),
			label: __( 'Background', 'snn' ),
			glyph: 'background',
			sections: [
				{ tip: 'sec.colour', title: __( 'Color', 'snn' ), rows: [ 'backgroundColor' ] },
				{ tip: 'sec.image', title: __( 'Image', 'snn' ), rows: [ 'backgroundImage', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat', 'backgroundAttachment', 'backgroundBlendMode' ] },
				{ tip: 'sec.overlay', title: __( 'Overlay', 'snn' ), rows: [ 'overlayColor' ] },
				{ tip: 'sec.layers', title: __( 'Layers', 'snn' ), rows: [ 'backgroundLayers' ] },
				{ tip: 'sec.video', title: __( 'Video', 'snn' ), rows: [ 'backgroundVideo' ] },
				{ tip: 'sec.shapes', title: __( 'Shape dividers', 'snn' ), rows: [ 'shapeTop', 'shapeBottom', 'shapeFront' ] },
			],
		},
		{
			id: 'gradient',
			short: __( 'Gradient', 'snn' ),
			label: __( 'Gradient', 'snn' ),
			glyph: 'gradient',
			sections: [
				{ tip: 'sec.gradient', title: __( 'Gradient', 'snn' ), rows: [ 'gradientApply', 'gradientType', 'gradientAngle', 'gradientPosition', 'gradientStops' ] },
			],
		},
		{
			id: 'border',
			short: __( 'Border', 'snn' ),
			label: __( 'Border', 'snn' ),
			glyph: 'border',
			sections: [
				{ tip: 'sec.border', title: __( 'Border', 'snn' ), rows: [ BOX_BORDER, 'borderStyle', 'borderColor', BOX_RADIUS ] },
				{ tip: 'sec.shadow', title: __( 'Box shadow', 'snn' ), rows: [ 'boxShadowX', 'boxShadowY', 'boxShadowBlur', 'boxShadowSpread', 'boxShadowColor' ] },
				{ tip: 'sec.outline', title: __( 'Outline', 'snn' ), rows: [ 'outlineWidth', 'outlineStyle', 'outlineColor', 'outlineOffset' ] },
				{ tip: 'sec.clip', title: __( 'Clip path', 'snn' ), rows: [ 'clipPath' ] },
			],
		},
		{
			id: 'transform',
			short: __( 'Transform', 'snn' ),
			label: __( 'Transform', 'snn' ),
			glyph: 'transform',
			sections: [
				{ tip: 'sec.transform', title: __( 'Transform', 'snn' ), rows: [ 'transformOrigin', 'translateX', 'translateY', 'rotate', 'scale', 'skewX', 'skewY' ] },
			],
		},
		{
			id: 'filters',
			short: __( 'Filters', 'snn' ),
			label: __( 'Filters', 'snn' ),
			glyph: 'filters',
			sections: [
				{ tip: 'sec.filter', title: __( 'Filter', 'snn' ), rows: [ 'filterBlur', 'filterBrightness', 'filterContrast', 'filterGrayscale', 'filterHueRotate', 'filterInvert', 'filterSaturate', 'filterSepia' ] },
				{ tip: 'sec.backdrop', title: __( 'Backdrop filter', 'snn' ), rows: [ 'backdropBlur', 'backdropSaturate', 'backdropBrightness' ] },
			],
		},
		{
			id: 'motion',
			short: __( 'Motion', 'snn' ),
			label: __( 'Motion', 'snn' ),
			glyph: 'motion',
			sections: [
				{ tip: 'sec.transition', title: __( 'Transition', 'snn' ), rows: [ 'transitionProperty', 'transitionDuration', 'transitionTiming', 'transitionDelay' ] },
				{ tip: 'sec.animation', title: __( 'Animation', 'snn' ), rows: [ 'animationName', 'animationDuration', 'animationDelay', 'animationTiming', 'animationIterations', 'animationDirection', 'animationFill', 'animationPlayState' ] },
			],
		},
		{
			id: 'css',
			short: __( 'CSS', 'snn' ),
			label: __( 'CSS', 'snn' ),
			text: 'CSS',
			kind: 'css',
			sections: [],
		},
	];

	/** The paths of the icons: the rail's group icons, the text align and transform rows, and the link toggle. */
	const GLYPHS = {
		layout: [ 'M2.5 2.5h11v11h-11z', 'M2.5 6.5h11', 'M6.5 6.5v7' ],
		spacing: [ { d: 'M2.5 2.5h11v11h-11z', dash: true }, 'M5.5 5.5h5v5h-5z' ],
		size: [ 'M2.5 13.5 13.5 2.5', 'M9 2.5h4.5V7', 'M7 13.5H2.5V9' ],
		position: [ 'M8 1.5v3', 'M8 11.5v3', 'M1.5 8h3', 'M11.5 8h3', 'M8 5a3 3 0 1 1 0 6 3 3 0 0 1 0-6z' ],
		typography: [ 'M3 13.5 7 2.5l4 11', 'M4.7 9.5h4.6' ],
		background: [ 'M2.5 2.5h11v11h-11z', 'M3.5 12 6.3 8.6l2.2 2.3 1.5-1.5 2.5 2.6' ],
		gradient: [ { d: 'M8 2.5a5.5 5.5 0 0 1 0 11z', fill: true }, 'M8 2.5a5.5 5.5 0 0 0 0 11 5.5 5.5 0 0 0 0-11z' ],
		border: [ { d: 'M2.5 2.5h11v11h-11z', dash: true } ],
		transform: [ 'M2.5 8h11', 'M5.5 5.5 3 8l2.5 2.5', 'M10.5 5.5 13 8l-2.5 2.5' ],
		filters: [ 'M2.5 3h11l-4.3 5.5v4l-2.4-1.5v-2.5z' ],
		motion: [ 'M2 5.5h4', 'M1.5 8h3', 'M2 10.5h4', 'M10 4.5a3.5 3.5 0 1 1 0 7 3.5 3.5 0 0 1 0-7z' ],
		link: [ 'M6.5 9.5a2.5 2.5 0 0 0 3.5 0l2-2a2.5 2.5 0 0 0-3.5-3.5l-.7.7', 'M9.5 6.5a2.5 2.5 0 0 0-3.5 0l-2 2a2.5 2.5 0 0 0 3.5 3.5l.7-.7' ],
		alignLeft: [ 'M2 3.5h11', 'M2 6.5h7', 'M2 9.5h9', 'M2 12.5h6' ],
		alignCenter: [ 'M2.5 3.5h11', 'M4.5 6.5h7', 'M3 9.5h10', 'M5 12.5h6' ],
		alignRight: [ 'M2 3.5h11', 'M7 6.5h6', 'M5 9.5h8', 'M8 12.5h5' ],
		alignJustify: [ 'M2 3.5h12', 'M2 6.5h12', 'M2 9.5h12', 'M2 12.5h12' ],
		none: [ 'M3.5 8h9' ],
	};

	/** An icon from GLYPHS, in a 16 by 16 box. A path is a d string, or { d, fill } (a filled half) or { d, dash }. */
	function Glyph( { name } ) {
		return h(
			'svg',
			{ className: 'snn-glyph', viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' },
			( GLYPHS[ name ] || [] ).map( ( p, i ) => {
				if ( typeof p === 'string' ) {
					return h( 'path', { key: i, d: p } );
				}
				return h( 'path', {
					key: i,
					d: p.d,
					fill: p.fill ? 'currentColor' : 'none',
					fillOpacity: p.fill ? 0.35 : undefined,
					strokeDasharray: p.dash ? '2 1.6' : undefined,
				} );
			} )
		);
	}

	/** The choices of the icon rows in the Typography group. */
	const TEXT_ALIGN_OPTIONS = [
		{ value: 'left', label: __( 'Left', 'snn' ), glyph: h( Glyph, { name: 'alignLeft' } ) },
		{ value: 'center', label: __( 'Centre', 'snn' ), glyph: h( Glyph, { name: 'alignCenter' } ) },
		{ value: 'right', label: __( 'Right', 'snn' ), glyph: h( Glyph, { name: 'alignRight' } ) },
		{ value: 'justify', label: __( 'Justify', 'snn' ), glyph: h( Glyph, { name: 'alignJustify' } ) },
	];

	const TEXT_TRANSFORM_OPTIONS = [
		{ value: 'none', label: __( 'None', 'snn' ), glyph: h( Glyph, { name: 'none' } ) },
		{ value: 'capitalize', label: __( 'Capitalise', 'snn' ), glyph: h( 'span', { className: 'snn-seg-text' }, 'Aa' ) },
		{ value: 'uppercase', label: __( 'Uppercase', 'snn' ), glyph: h( 'span', { className: 'snn-seg-text' }, 'AA' ) },
		{ value: 'lowercase', label: __( 'Lowercase', 'snn' ), glyph: h( 'span', { className: 'snn-seg-text' }, 'aa' ) },
	];

	/** The label of each Style row. */
	const STYLE_LABEL = {
		marginTop: __( 'Margin top', 'snn' ), marginRight: __( 'Margin right', 'snn' ), marginBottom: __( 'Margin bottom', 'snn' ), marginLeft: __( 'Margin left', 'snn' ),
		paddingTop: __( 'Padding top', 'snn' ), paddingBottom: __( 'Padding bottom', 'snn' ), paddingLeft: __( 'Padding left', 'snn' ), paddingRight: __( 'Padding right', 'snn' ), gap: __( 'Gap', 'snn' ),
		width: __( 'Width', 'snn' ), minWidth: __( 'Min. width', 'snn' ), maxWidth: __( 'Max. width', 'snn' ), height: __( 'Height', 'snn' ), minHeight: __( 'Min. height', 'snn' ), maxHeight: __( 'Max. height', 'snn' ), aspectRatio: __( 'Aspect ratio', 'snn' ),
		position: __( 'Position', 'snn' ), top: __( 'Top', 'snn' ), right: __( 'Right', 'snn' ), bottom: __( 'Bottom', 'snn' ), left: __( 'Left', 'snn' ), zIndex: __( 'Z-index', 'snn' ), scrollSnapAlign: __( 'Snap align', 'snn' ),
		opacity: __( 'Opacity', 'snn' ), overflow: __( 'Overflow', 'snn' ), overflowX: __( 'Overflow X', 'snn' ), overflowY: __( 'Overflow Y', 'snn' ), visibility: __( 'Visibility', 'snn' ), cursor: __( 'Cursor', 'snn' ), isolation: __( 'Isolation', 'snn' ), mixBlendMode: __( 'Blend mode', 'snn' ), pointerEvents: __( 'Pointer events', 'snn' ), perspective: __( 'Perspective', 'snn' ), perspectiveOrigin: __( 'Origin', 'snn' ),
		color: __( 'Color', 'snn' ), fontFamily: __( 'Font family', 'snn' ), fontSize: __( 'Font size', 'snn' ), fontWeight: __( 'Font weight', 'snn' ), fontStyle: __( 'Font style', 'snn' ), lineHeight: __( 'Line height', 'snn' ), letterSpacing: __( 'Letter spacing', 'snn' ), textAlign: __( 'Text align', 'snn' ), textTransform: __( 'Text transform', 'snn' ), textDecoration: __( 'Decoration', 'snn' ), textWrap: __( 'Text wrap', 'snn' ), whiteSpace: __( 'White space', 'snn' ), textShadow: __( 'Custom shadow', 'snn' ), textShadowX: __( 'Shadow x', 'snn' ), textShadowY: __( 'Shadow y', 'snn' ), textShadowBlur: __( 'Shadow blur', 'snn' ), textShadowColor: __( 'Shadow color', 'snn' ), fontVariationSettings: __( 'Font axes', 'snn' ),
		writingMode: __( 'Writing mode', 'snn' ), textOrientation: __( 'Letters', 'snn' ), columnCount: __( 'Columns', 'snn' ), columnWidth: __( 'Column width', 'snn' ), textColumnGap: __( 'Column gap', 'snn' ), columnRuleWidth: __( 'Line width', 'snn' ), columnRuleStyle: __( 'Line style', 'snn' ), columnRuleColor: __( 'Line color', 'snn' ), columnsSpan: __( 'Span in columns', 'snn' ), breakInside: __( 'Break inside', 'snn' ),
		outlineWidth: __( 'Outline width', 'snn' ), outlineStyle: __( 'Outline style', 'snn' ), outlineColor: __( 'Outline color', 'snn' ), outlineOffset: __( 'Offset', 'snn' ), clipPath: __( 'Shape', 'snn' ),
		backgroundLayers: __( 'Background layers', 'snn' ), backgroundVideo: __( 'Background video', 'snn' ), shapeTop: __( 'Top shape', 'snn' ), shapeBottom: __( 'Bottom shape', 'snn' ), shapeFront: __( 'Shapes in front', 'snn' ),
		backgroundColor: __( 'Color', 'snn' ), backgroundImage: __( 'Image URL', 'snn' ), backgroundSize: __( 'Size', 'snn' ), backgroundPosition: __( 'Position', 'snn' ), backgroundRepeat: __( 'Repeat', 'snn' ), backgroundAttachment: __( 'Attachment', 'snn' ), backgroundBlendMode: __( 'Blend mode', 'snn' ), overlayColor: __( 'Overlay color', 'snn' ),
		gradientApply: __( 'Apply to', 'snn' ), gradientType: __( 'Type', 'snn' ), gradientAngle: __( 'Angle', 'snn' ),
		borderWidth: __( 'Border width', 'snn' ), borderTopWidth: __( 'Top width', 'snn' ), borderRightWidth: __( 'Right width', 'snn' ), borderBottomWidth: __( 'Bottom width', 'snn' ), borderLeftWidth: __( 'Left width', 'snn' ), borderStyle: __( 'Border style', 'snn' ), borderColor: __( 'Border color', 'snn' ), borderRadius: __( 'Radius', 'snn' ),
		boxShadowX: __( 'Shadow x', 'snn' ), boxShadowY: __( 'Shadow y', 'snn' ), boxShadowBlur: __( 'Shadow blur', 'snn' ), boxShadowSpread: __( 'Shadow spread', 'snn' ), boxShadowColor: __( 'Shadow color', 'snn' ),
		transformOrigin: __( 'Origin', 'snn' ), translateX: __( 'Move x', 'snn' ), translateY: __( 'Move y', 'snn' ), rotate: __( 'Rotate', 'snn' ), scale: __( 'Scale', 'snn' ), skewX: __( 'Skew x', 'snn' ), skewY: __( 'Skew y', 'snn' ),
		filterBlur: __( 'Blur', 'snn' ), filterBrightness: __( 'Brightness', 'snn' ), filterContrast: __( 'Contrast', 'snn' ), filterGrayscale: __( 'Grayscale', 'snn' ), filterHueRotate: __( 'Hue rotate', 'snn' ), filterInvert: __( 'Invert', 'snn' ), filterSaturate: __( 'Saturate', 'snn' ), filterSepia: __( 'Sepia', 'snn' ), backdropBlur: __( 'Blur', 'snn' ), backdropSaturate: __( 'Saturate', 'snn' ), backdropBrightness: __( 'Brightness', 'snn' ), gradientPosition: __( 'Shape', 'snn' ), scrollSnapType: __( 'Snap type', 'snn' ), scrollbarWidth: __( 'Scroll bar', 'snn' ),
		transitionProperty: __( 'Property', 'snn' ), transitionDuration: __( 'Duration', 'snn' ), transitionTiming: __( 'Timing', 'snn' ), transitionDelay: __( 'Delay', 'snn' ), animationName: __( 'Animation', 'snn' ), animationDuration: __( 'Duration', 'snn' ), animationDelay: __( 'Delay', 'snn' ), animationTiming: __( 'Timing', 'snn' ), animationIterations: __( 'Repeat', 'snn' ), animationDirection: __( 'Direction', 'snn' ), animationFill: __( 'Fill', 'snn' ), animationPlayState: __( 'Play state', 'snn' ),
	};

	/** The unit a row shows after its field (sizes show px). */
	const STYLE_UNIT = { opacity: '%', gradientAngle: 'deg', rotate: 'deg', skewX: 'deg', skewY: 'deg', filterBrightness: '%', filterContrast: '%', filterGrayscale: '%', filterInvert: '%', filterSaturate: '%', filterSepia: '%', filterHueRotate: 'deg', backdropSaturate: '%', backdropBrightness: '%', transitionDuration: 's', transitionDelay: 's', animationDuration: 's', animationDelay: 's' };

	/** The rows that are colours, whatever the table says (the background colour is a view value). */
	const STYLE_COLOUR = [ 'backgroundColor' ];

	/** The view values that are not in the table: their types. */
	const STYLE_EXTRA = { gap: 'size', paddingTop: 'size', paddingBottom: 'size', maxWidth: 'size', opacity: 'number' };

	/** The types a size field shows px for. */
	const STYLE_SIZE = [ 'length', 'margin', 'size', 'sizenone', 'width', 'lengthnormal', 'keywordlength' ];

	/**
	 * The default of a choice: what the front end draws with nothing written. The background size default is cover (an
	 * image with no size is drawn at cover, see style-props.php declarations()); the repeat default is repeat.
	 */
	/** What a size field shows when nothing sets it, where that is not 0 (the CSS initial value). */
	const STYLE_EMPTY = { width: 'auto', height: 'auto', maxWidth: 'none', maxHeight: 'none', top: 'auto', right: 'auto', bottom: 'auto', left: 'auto', fontSize: '', columnWidth: 'auto', textColumnGap: '1em' };

	const STYLE_INITIAL = { backgroundSize: 'cover', backgroundRepeat: 'repeat', outlineStyle: 'solid', columnRuleStyle: 'solid' };

	/** The rows the table's types decide: a select for keywords, a colour field, a size field, or a plain field. */
	/**
	 * Overflow, with Overflow X and Y behind a small "X / Y" toggle under it (backlog #8). The two rows show by themselves
	 * when either of them holds a value on any view, so a set value is never hidden.
	 */
	function OverflowRows( { a, set, device, label } ) {
		const [ open, setOpen ] = useState( false );
		const has = ( k ) => ( a[ k ] !== undefined && a[ k ] !== '' ) || snn.views.ids().some( ( v ) => a.responsive && a.responsive[ v ] && a.responsive[ v ][ k ] !== undefined && a.responsive[ v ][ k ] !== '' );
		const show = open || has( 'overflowX' ) || has( 'overflowY' );
		return h(
			wp.element.Fragment,
			null,
			h( ViewValue, { a, set, device, k: 'overflow', label, kind: 'select', options: OVERFLOW_OPTIONS } ),
			show
				? [
						h( ViewValue, { key: 'x', a, set, device, k: 'overflowX', label: __( 'Overflow X', 'snn' ), kind: 'select', options: OVERFLOW_OPTIONS } ),
						h( ViewValue, { key: 'y', a, set, device, k: 'overflowY', label: __( 'Overflow Y', 'snn' ), kind: 'select', options: OVERFLOW_OPTIONS } ),
				  ]
				: h( 'button', { type: 'button', className: 'snn-more-rows', onClick: () => setOpen( true ) }, __( '+ Overflow X / Y', 'snn' ) )
		);
	}

	/** The focal point of the background image: a 3 by 3 grid of positions over the Position field (backlog #13). */
	const FOCAL = [ 'left top', 'center top', 'right top', 'left center', 'center center', 'right center', 'left bottom', 'center bottom', 'right bottom' ];
	function FocalRow( { a, set, device, label } ) {
		const own = setHere( a, device, 'backgroundPosition' );
		const now = own !== undefined ? String( own ) : String( inheritedValue( a, device, 'backgroundPosition' ).value || '' );
		return h(
			wp.element.Fragment,
			null,
			h( ViewValue, { a, set, device, k: 'backgroundPosition', label, placeholder: 'center center' } ),
			h(
				'div',
				{ className: 'snn-focal', role: 'group', 'aria-label': __( 'Focal point', 'snn' ) },
				FOCAL.map( ( pos ) =>
					h( 'button', {
						key: pos,
						type: 'button',
						className: 'snn-focal-dot' + ( now === pos ? ' is-on' : '' ),
						title: pos,
						'aria-label': pos,
						'aria-pressed': now === pos ? 'true' : 'false',
						onClick: () => {
							closeStep();
							setValue( a, set, device, 'backgroundPosition', now === pos ? '' : pos );
						},
					} )
				)
			)
		);
	}

	/** The weights the chosen font has (its installed faces); null for the system font or a font that is not installed. */
	function fontWeightsOf( a, device ) {
		const own = setHere( a, device, 'fontFamily' );
		const fam = own !== undefined ? String( own ) : String( inheritedValue( a, device, 'fontFamily' ).value || '' );
		const m = /^var\(--font-([a-z0-9-]+)\)$/.exec( fam );
		if ( ! m ) {
			return null;
		}
		const font = ( snn.data.fontWeights || {} )[ m[ 1 ] ];
		if ( ! Array.isArray( font ) || ! font.length ) {
			return null;
		}
		// A variable font gives a range ("100 900"): every hundred inside it counts.
		const out = [];
		font.forEach( ( w ) => {
			const r = String( w ).split( /\s+/ ).map( Number );
			for ( let x = 100; x <= 900; x += 100 ) {
				if ( r.length > 1 ? x >= r[ 0 ] && x <= r[ 1 ] : x === r[ 0 ] ) {
					out.push( String( x ) );
				}
			}
		} );
		return out.length ? out : null;
	}

	/** The address in an image or video value: url(...) or a plain one. '' for anything else. */
	function mediaUrl( value ) {
		const m = /^url\(\s*["']?([^"'()\s]+)["']?\s*\)$/.exec( String( value || '' ).trim() );
		const src = m ? m[ 1 ] : String( value || '' ).trim();
		return /^(https?:\/\/|\/)[^\s"'<>]+$/.test( src ) ? src : '';
	}

	/** A label over a control inside a layer: the same look as a row, without a view mark of its own. */
	function LayerRow( { label, children } ) {
		return h( 'div', { className: 'snn-row' }, h( 'span', { className: 'snn-row-label' }, label ), h( 'div', { className: 'snn-row-control' }, children ) );
	}

	const pairsOf = ( key ) => ( tableSpec( key ).options || [] ).map( ( o ) => ( { value: o, label: o.charAt( 0 ).toUpperCase() + o.slice( 1 ) } ) );

	/** What a new layer starts with, by its type. */
	const NEW_LAYER = {
		image: { type: 'image', image: '' },
		gradient: { type: 'gradient', gradient: 'linear', angle: '180', stops: [ { color: 'rgba(0, 0, 0, 0)', stop: '0' }, { color: 'rgba(0, 0, 0, 0.6)', stop: '100' } ] },
		color: { type: 'color', color: 'rgba(0, 0, 0, 0.3)' },
	};
	const LAYER_NAME = { image: __( 'Image', 'snn' ), gradient: __( 'Gradient', 'snn' ), color: __( 'Color', 'snn' ) };

	/**
	 * The background layers: a list, the first one on top (background_layers() in style-props.php). A layer is an image, a
	 * gradient or a colour with its own size, position, repeat, attachment and blend mode. A view keeps a whole list.
	 */
	function LayersRow( { a, set, device } ) {
		const own = setHere( a, device, 'backgroundLayers' );
		let list = [];
		try {
			list = JSON.parse( ( own !== undefined ? own : inheritedValue( a, device, 'backgroundLayers' ).value ) || '[]' );
		} catch ( e ) {
			list = [];
		}
		list = ( Array.isArray( list ) ? list : [] ).filter( ( x ) => x && typeof x === 'object' && NEW_LAYER[ x.type ] );
		const write = ( next, key ) => {
			if ( key ) {
				typingStep( device + ':layer:' + key );
			} else {
				closeStep();
			}
			// An empty list on a view hides the layers of a wider one; on Desktop it is no value.
			setValue( a, set, device, 'backgroundLayers', next.length || ( device !== 'Desktop' && inheritedValue( a, device, 'backgroundLayers' ).value ) ? JSON.stringify( next ) : '' );
		};
		const patch = ( i, p, typed ) => write( list.map( ( x, j ) => {
			if ( j !== i ) {
				return x;
			}
			const next = { ...x, ...p };
			Object.keys( p ).forEach( ( k ) => ( p[ k ] === '' || p[ k ] === undefined ) && delete next[ k ] );
			return next;
		} ), typed ? i + Object.keys( p )[ 0 ] : '' );
		const move = ( i, to ) => {
			const next = list.slice();
			next.splice( to, 0, next.splice( i, 1 )[ 0 ] );
			write( next );
		};
		const tool = ( label, text, onClick, disabled ) => h( 'button', { type: 'button', className: 'snn-layer-tool', 'aria-label': label, title: label, onClick, disabled: !! disabled }, text );
		const choice = ( i, x, key, label, optionsKey, first ) => h( LayerRow, { label }, h( Select, { label, value: x[ key ] || first, options: pairsOf( optionsKey ), onChange: ( v ) => patch( i, { [ key ]: v === first ? '' : v } ) } ) );
		const fields = ( x, i ) => {
			const out = [];
			if ( x.type === 'image' ) {
				out.push( h( TextField, { key: 'image', label: __( 'Image URL', 'snn' ), value: x.image || '', media: true, placeholder: __( 'Choose an image', 'snn' ), onChange: ( v ) => patch( i, { image: v }, true ) } ) );
			} else if ( x.type === 'color' ) {
				out.push( h( TextField, { key: 'color', label: __( 'Color', 'snn' ), value: x.color || '', kind: 'color', type: 'color', swatch: true, variables: VARIABLE_GROUPS, onChange: ( v ) => patch( i, { color: v }, true ) } ) );
			} else {
				out.push(
					h( LayerRow, { key: 'gradient', label: __( 'Type', 'snn' ) }, h( Select, { label: __( 'Type', 'snn' ), value: x.gradient || 'linear', options: [ { value: 'linear', label: __( 'Linear', 'snn' ) }, { value: 'radial', label: __( 'Radial', 'snn' ) } ], onChange: ( v ) => patch( i, { gradient: v } ) } ) ),
					x.gradient === 'radial'
						? h( LayerRow, { key: 'shape', label: __( 'Shape', 'snn' ) }, h( TextField, { label: __( 'Shape', 'snn' ), value: x.shape || '', dynamic: false, placeholder: 'circle at 50% 50%', onChange: ( v ) => patch( i, { shape: v }, true ) } ) )
						: h( LayerRow, { key: 'angle', label: __( 'Angle', 'snn' ) }, h( TextField, { label: __( 'Angle', 'snn' ), value: x.angle || '', type: 'number', unit: 'deg', placeholder: '180', onChange: ( v ) => patch( i, { angle: v }, true ) } ) ),
					h( GradientStops, { key: 'stops', a: { gradientStops: JSON.stringify( x.stops || [] ) }, device: 'Desktop', typingAs: device + ':layer' + i, set: ( p ) => setValue( a, set, device, 'backgroundLayers', JSON.stringify( list.map( ( y, j ) => ( j === i ? { ...y, stops: JSON.parse( p.gradientStops || '[]' ) } : y ) ) ) ) } )
				);
			}
			if ( x.type !== 'color' ) {
				out.push(
					h( LayerRow, { key: 'size', label: __( 'Size', 'snn' ) }, h( KeywordLength, { label: __( 'Size', 'snn' ), value: x.size || '', options: pairsOf( 'backgroundSize' ), fallback: x.type === 'image' ? 'cover' : 'auto', unit: ' px', onKeyword: ( v ) => patch( i, { size: v } ), onLength: ( v ) => patch( i, { size: v }, true ) } ) ),
					h( LayerRow, { key: 'position', label: __( 'Position', 'snn' ) }, h( TextField, { label: __( 'Position', 'snn' ), value: x.position || '', dynamic: false, placeholder: x.type === 'image' ? 'center center' : '0% 0%', onChange: ( v ) => patch( i, { position: v }, true ) } ) ),
					h( wp.element.Fragment, { key: 'repeat' }, choice( i, x, 'repeat', __( 'Repeat', 'snn' ), 'backgroundRepeat', x.type === 'image' ? 'no-repeat' : 'repeat' ) ),
					h( wp.element.Fragment, { key: 'attachment' }, choice( i, x, 'attachment', __( 'Attachment', 'snn' ), 'backgroundAttachment', 'scroll' ) )
				);
			}
			out.push( h( wp.element.Fragment, { key: 'blend' }, choice( i, x, 'blend', __( 'Blend mode', 'snn' ), 'backgroundBlendMode', 'normal' ) ) );
			return out;
		};
		return h(
			'div',
			{ className: 'snn-layers' },
			list.map( ( x, i ) =>
				h(
					'div',
					{ key: i, className: 'snn-layer' + ( x.off ? ' is-off' : '' ) },
					h(
						'div',
						{ className: 'snn-layer-head' },
						h( 'span', { className: 'snn-layer-name' }, i + 1 + '. ' + LAYER_NAME[ x.type ], own !== undefined ? h( Dot ) : null ),
						tool( __( 'Move up', 'snn' ), '↑', () => move( i, i - 1 ), i === 0 ),
						tool( __( 'Move down', 'snn' ), '↓', () => move( i, i + 1 ), i === list.length - 1 ),
						tool( x.off ? __( 'Show layer', 'snn' ) : __( 'Hide layer', 'snn' ), x.off ? '○' : '●', () => patch( i, { off: x.off ? '' : '1' } ) ),
						tool( __( 'Remove layer', 'snn' ), '×', () => write( list.filter( ( y, j ) => j !== i ) ) )
					),
					x.off ? null : fields( x, i )
				)
			),
			h(
				'div',
				{ className: 'snn-layer-add' },
				list.length < 8
					? Object.keys( NEW_LAYER ).map( ( type ) =>
							h( 'button', { key: type, type: 'button', className: 'snn-stop-add', onClick: () => {
								if ( type === 'image' ) {
									// The library opens at once; the layer is added with the picture.
									pickMedia( ( v ) => write( [ { ...NEW_LAYER.image, image: v } ].concat( list ) ) );
									return;
								}
								write( [ NEW_LAYER[ type ] ].concat( list ) );
							} }, '+ ' + LAYER_NAME[ type ] )
					  )
					: h( 'p', { className: 'snn-hint' }, __( 'Eight layers is the most a block takes.', 'snn' ) ),
				own !== undefined ? h( 'button', { type: 'button', className: 'snn-reset', onClick: () => resetValue( a, set, device, 'backgroundLayers', '' ), ...tipAttr( 'reset' ) }, __( 'Reset', 'snn' ) ) : null
			)
		);
	}

	/** The ready-made clip paths, each drawn as its own button. The value is plain CSS, so it can be changed by hand. */
	const CLIPS = [
		[ __( 'Circle', 'snn' ), 'circle(50%)' ],
		[ __( 'Ellipse', 'snn' ), 'ellipse(50% 35%)' ],
		[ __( 'Rounded', 'snn' ), 'inset(0 round 24px)' ],
		[ __( 'Triangle', 'snn' ), 'polygon(50% 0, 100% 100%, 0 100%)' ],
		[ __( 'Diamond', 'snn' ), 'polygon(50% 0, 100% 50%, 50% 100%, 0 50%)' ],
		[ __( 'Hexagon', 'snn' ), 'polygon(25% 0, 75% 0, 100% 50%, 75% 100%, 25% 100%, 0 50%)' ],
		[ __( 'Slanted', 'snn' ), 'polygon(0 0, 100% 0, 100% 85%, 0 100%)' ],
		[ __( 'Parallelogram', 'snn' ), 'polygon(15% 0, 100% 0, 85% 100%, 0 100%)' ],
		[ __( 'Arrow', 'snn' ), 'polygon(0 0, 80% 0, 100% 50%, 80% 100%, 0 100%)' ],
		[ __( 'Star', 'snn' ), 'polygon(50% 0, 61% 35%, 98% 35%, 68% 57%, 79% 91%, 50% 70%, 21% 91%, 32% 57%, 2% 35%, 39% 35%)' ],
	];

	/** A grid of drawn choices. The one that is set is pressed; a second click clears it. */
	function Drawn( { label, now, items, onPick } ) {
		return h(
			'div',
			{ className: 'snn-drawn', role: 'group', 'aria-label': label },
			items.map( ( it ) => h( 'button', { key: it.value, type: 'button', className: 'snn-drawn-item' + ( now === it.value ? ' is-on' : '' ), 'aria-pressed': now === it.value ? 'true' : 'false', 'aria-label': it.label, title: it.label, onClick: () => onPick( now === it.value ? '' : it.value ) }, it.glyph ) )
		);
	}

	const SHAPE_NAMES = { wave: __( 'Wave', 'snn' ), waves: __( 'Waves', 'snn' ), curve: __( 'Curve', 'snn' ), 'curve-in': __( 'Curve inwards', 'snn' ), tilt: __( 'Tilt', 'snn' ), triangle: __( 'Triangle', 'snn' ), 'triangle-in': __( 'Triangle inwards', 'snn' ), arrow: __( 'Arrow', 'snn' ), zigzag: __( 'Zigzag', 'snn' ), mountains: __( 'Mountains', 'snn' ), steps: __( 'Steps', 'snn' ) };

	/** One shape divider: the drawn shapes, and, with one chosen, its colour, height, width and mirror. */
	function ShapeRows( { a, set, device, side, label } ) {
		const k = 'shape' + side;
		const own = setHere( a, device, k );
		const inherited = inheritedValue( a, device, k );
		const now = own !== undefined ? own : inherited.value;
		const row = ( snn.data.styleTable || [] ).find( ( x ) => x[ 0 ] === 'shapeTop' );
		const draw = ( row && row[ 4 ].shapes ) || {};
		const items = Object.keys( draw ).map( ( name ) => ( {
			value: name,
			label: SHAPE_NAMES[ name ] || name,
			glyph: h( 'svg', { viewBox: '0 0 1200 120', preserveAspectRatio: 'none', 'aria-hidden': 'true', focusable: 'false', dangerouslySetInnerHTML: { __html: side === 'Bottom' ? '<g transform="translate(0 120) scale(1 -1)">' + draw[ name ] + '</g>' : draw[ name ] } } ),
		} ) );
		const v = ( name, text, props ) => h( ViewValue, { key: name, a, set, device, k: k + name, label: text, ...props } );
		return h(
			wp.element.Fragment,
			null,
			h( ViewRow, { label, device, tip: k, own: own !== undefined, from: inherited.from, onReset: () => resetValue( a, set, device, k, '' ) }, h( Drawn, { label, now, items, onPick: ( x ) => {
				closeStep();
				setValue( a, set, device, k, x );
			} } ) ),
			now
				? [
						v( 'Color', __( 'Color', 'snn' ), { kind: 'color', placeholder: '#ffffff' } ),
						v( 'Height', __( 'Height', 'snn' ), { kind: 'size', unit: ' px', placeholder: '80' } ),
						v( 'Width', __( 'Width', 'snn' ), { unit: '%', placeholder: '100' } ),
						v( 'Flip', __( 'Mirror', 'snn' ), { kind: 'switch' } ),
				  ]
				: null
		);
	}

	/** The background video of the block itself (not of a class or a state): the file, its poster, and phones. */
	function VideoRows( { a, set } ) {
		const block = wp.data.select( 'core/block-editor' ).getSelectedBlock();
		const def = block && ( snn.data.definitions || [] ).find( ( d ) => d.name === block.name );
		if ( ! a.__globals || ! def || ! def.supports.children ) {
			return h( 'p', { className: 'snn-hint' }, a.__globals ? __( 'A background video is for a Section, Container or Div.', 'snn' ) : __( 'The video belongs to the block itself, not to a class or a state.', 'snn' ) );
		}
		const src = String( a.backgroundVideo || '' );
		const pick = () => {
			const frame = wp.media( { title: __( 'Choose a video', 'snn' ), library: { type: 'video' }, multiple: false } );
			frame.on( 'select', () => {
				const file = frame.state().get( 'selection' ).first().toJSON();
				closeStep();
				set( { backgroundVideo: file.url } );
			} );
			frame.open();
		};
		const typed = ( k ) => ( v ) => {
			typingStep( k );
			set( { [ k ]: v } );
		};
		const bad = src && src.indexOf( '{' ) === -1 && ( ! mediaUrl( src ) || /(youtube\.com|youtu\.be|vimeo\.com)/i.test( src ) );
		return h(
			wp.element.Fragment,
			null,
			h( Row, { label: __( 'Video file', 'snn' ), changed: !! src, tip: 'backgroundVideo' }, h( TextField, { label: __( 'Video file', 'snn' ), value: src, placeholder: 'https://…/video.mp4', onChange: typed( 'backgroundVideo' ) } ) ),
			h( 'div', { className: 'snn-layer-add' }, h( 'button', { type: 'button', className: 'snn-stop-add', onClick: pick }, __( 'Choose from the media library', 'snn' ) ), src ? h( 'button', { type: 'button', className: 'snn-stop-add', onClick: () => {
				closeStep();
				set( { backgroundVideo: '', backgroundVideoPoster: '', backgroundVideoMobile: '' } );
			} }, __( 'Remove', 'snn' ) ) : null ),
			bad ? h( 'p', { className: 'snn-hint snn-state-warn', role: 'status' }, __( 'Use the address of a video file (MP4 or WebM). YouTube and Vimeo pages do not work here.', 'snn' ) ) : null,
			src ? h( Row, { label: __( 'Poster', 'snn' ), changed: !! a.backgroundVideoPoster, tip: 'backgroundVideoPoster' }, h( TextField, { label: __( 'Poster', 'snn' ), value: a.backgroundVideoPoster || '', media: true, onChange: typed( 'backgroundVideoPoster' ) } ) ) : null,
			src ? h( SwitchRow, { label: __( 'Play on phones', 'snn' ), tip: 'backgroundVideoMobile', checked: a.backgroundVideoMobile !== '0', changed: a.backgroundVideoMobile === '0', onChange: ( on ) => {
				closeStep();
				set( { backgroundVideoMobile: on ? '' : '0' } );
			} } ) : null
		);
	}

	const TEXT_COLUMN_ROWS = [ 'columnCount', 'columnWidth', 'textColumnGap', 'columnRuleWidth', 'columnRuleStyle', 'columnRuleColor' ];

	function StyleRow( { a, set, device, k } ) {
		const label = STYLE_LABEL[ k ] || k;
		if ( k === 'backgroundLayers' ) {
			return h( LayersRow, { a, set, device } );
		}
		if ( k === 'backgroundVideo' ) {
			return h( VideoRows, { a, set } );
		}
		if ( k === 'shapeTop' || k === 'shapeBottom' ) {
			return h( ShapeRows, { a, set, device, label, side: k.slice( 5 ) } );
		}
		if ( k === 'shapeFront' ) {
			const shown = effectiveValues( a, device );
			return shown.shapeTop || shown.shapeBottom ? h( ViewValue, { a, set, device, k, label, kind: 'switch' } ) : null;
		}
		if ( k === 'clipPath' ) {
			const own = setHere( a, device, k );
			const now = own !== undefined ? own : inheritedValue( a, device, k ).value;
			return h(
				wp.element.Fragment,
				null,
				h( Drawn, { label: __( 'Clip path', 'snn' ), now, items: CLIPS.map( ( c ) => ( { label: c[ 0 ], value: c[ 1 ], glyph: h( 'span', { className: 'snn-drawn-clip', style: { clipPath: c[ 1 ].replace( '24px', '6px' ) } } ) } ) ), onPick: ( v ) => {
					closeStep();
					setValue( a, set, device, k, v );
				} } ),
				h( ViewValue, { a, set, device, k, label, placeholder: 'polygon(0 0, 100% 0, 100% 85%, 0 100%)' } )
			);
		}
		if ( TEXT_COLUMN_ROWS.indexOf( k ) !== -1 && /(flex|grid)$/.test( effectiveValues( a, device ).display || '' ) ) {
			return k === 'columnCount' ? h( 'p', { className: 'snn-hint' }, __( 'This box is flex or grid, and those ignore text columns. Set them on a Text block, or set Display to Block.', 'snn' ) ) : null;
		}
		if ( k === 'backgroundPosition' ) {
			return h( FocalRow, { a, set, device, label } );
		}
		if ( k === 'gradientStops' ) {
			return h( GradientStops, { a, set, device } );
		}
		if ( k === 'maxWidthOff' ) {
			// Base only, not per view. Centred is the default, so the flag is empty for every block that has a max width today.
			const off = a.maxWidthOff === '1' || a.maxWidthOff === true;
			// It only acts with a max. width of the block or of one of its classes: the auto margins come with that value.
			const limited = allViews().some( ( d ) => {
				const own = setHere( a, d, 'maxWidth' );
				const under = own === undefined ? inheritedValue( a, d, 'maxWidth' ) : null;
				const v = own !== undefined ? own : under.from === 'Global styles' ? '' : under.value;
				return v !== undefined && v !== '' && v !== 'none';
			} );
			if ( ! limited ) {
				return null;
			}
			return h( SwitchRow, {
				label: __( 'Centre the block', 'snn' ),
				tip: 'maxWidthCentre',
				checked: ! off,
				changed: off,
				onChange: ( on ) => {
					closeStep();
					set( { maxWidthOff: on ? '' : '1' } );
				},
			} );
		}
		if ( k === 'overflow' ) {
			return h( OverflowRows, { a, set, device, label } );
		}
		if ( k === 'textAlign' ) {
			return h( ViewValue, { a, set, device, k, label, kind: 'icons', options: TEXT_ALIGN_OPTIONS } );
		}
		if ( k === 'textTransform' ) {
			return h( ViewValue, { a, set, device, k, label, kind: 'icons', options: TEXT_TRANSFORM_OPTIONS } );
		}
		const spec = ( snn.data.styleTable || [] ).find( ( row ) => row[ 0 ] === k );
		const type = STYLE_COLOUR.indexOf( k ) !== -1 ? 'color' : spec ? spec[ 2 ] : STYLE_EXTRA[ k ] || 'text';
		// A keyword, or a size that also takes keywords (background size: cover, contain, auto), is a choice.
		// Every row has an options list (empty for the sizes), so the test is for a list with items.
		if ( type === 'keyword' || ( spec && Array.isArray( spec[ 3 ] ) && spec[ 3 ].length > 0 ) ) {
			let options = ( spec ? spec[ 3 ] : [] ).map( ( o ) => ( { value: o, label: o.charAt( 0 ).toUpperCase() + o.slice( 1 ) } ) );
			// Font weight: only the weights the chosen font has (backlog #14); a weight already set stays in the list.
			if ( k === 'fontWeight' ) {
				const weights = fontWeightsOf( a, device );
				const set_ = setHere( a, device, 'fontWeight' );
				if ( weights ) {
					options = options.filter( ( o ) => o.value === 'normal' || weights.indexOf( o.value ) !== -1 || o.value === String( set_ ) );
				}
			}
			// No animation is a choice of its own: the presets have no empty one, so the list would show its first preset.
			if ( k === 'animationName' ) {
				options = [ { value: '', label: __( 'None', 'snn' ) } ].concat( options );
			}
			// The default is the CSS initial value: shown when nothing is written, and chosen on Desktop it clears the value.
			const dflt = STYLE_INITIAL[ k ] !== undefined ? STYLE_INITIAL[ k ] : options[ 0 ].value;
			if ( type === 'keywordlength' ) {
				return h( ViewValue, { a, set, device, k, label, kind: 'keywordlength', options, dflt, fallback: dflt, unit: ' px', clearDefault: true } );
			}
			return h( ViewValue, { a, set, device, k, label, kind: 'select', options, dflt, fallback: dflt, clearDefault: true } );
		}
		if ( type === 'color' ) {
			return h( ViewValue, { a, set, device, k, label, kind: 'color' } );
		}
		if ( STYLE_SIZE.indexOf( type ) !== -1 || type === 'size' ) {
			return h( ViewValue, { a, set, device, k, label, unit: ' px', kind: 'size', placeholder: STYLE_EMPTY[ k ] === undefined ? '0' : STYLE_EMPTY[ k ] } );
		}
		// An image address (background image): the media library button sits in its field.
		if ( type === 'url' ) {
			return h( ViewValue, { a, set, device, k, label, media: true } );
		}
		return h( ViewValue, { a, set, device, k, label, unit: STYLE_UNIT[ k ] } );
	}

	/** The property names a Style group shows, boxes included. */
	/** The settings of the Flex and grid section (its LAYOUT row): each one a property of the table. */
const LAYOUT_KEYS = [ 'display', 'flexDirection', 'flexWrap', 'justifyContent', 'alignItems', 'gap', 'columnGap', 'rowGap', 'gridColumns', 'gridRows', 'gridAutoColumns', 'gridAutoRows', 'gridAreas', 'gridAutoFlow', 'gridDense', 'justifyItems', 'alignContent', 'alignSelf', 'justifySelf', 'order', 'flexGrow', 'flexShrink', 'flexBasis', 'columnSpan', 'rowSpan', 'columnStart', 'rowStart', 'gridArea' ];

function pageKeys( page ) {
		return page.sections.reduce( ( all, s ) => all.concat( s.rows.reduce( ( ks, r ) => ks.concat( 'LAYOUT' === r ? LAYOUT_KEYS : typeof r === 'string' ? [ r ] : r.keys.concat( r.all ? [ r.all ] : [] ) ), [] ) ), [] );
	}

	/**
	 * True when a Style group holds a value on any view, so its rail icon shows a dot. The CSS group counts its text.
	 * defaults: what the block type starts with (display, direction …), which is not a change. Empty for a class or a state.
	 */
	function groupChanged( a, page, defaults = {} ) {
		if ( page.kind === 'css' ) {
			return !! ( a.customCss || a.customCssTablet || a.customCssMobile || Object.keys( a.customCssViews || {} ).length );
		}
		return pageKeys( page ).some( ( k ) => allViews().some( ( d ) => {
			const v = setHere( a, d, k );
			return v !== undefined && ! ( d === 'Desktop' && defaults[ k ] !== undefined && String( v ) === String( defaults[ k ] ) );
		} ) );
	}

	/**
	 * Margin or padding: the four sides as a 2 by 2 grid. Linked, one edit sets all four. Each side shows the value
	 * the view sets; the value it inherits is its placeholder. A dot marks a side the view sets.
	 */
	function BoxModel( { a, set, device, box } ) {
		const keys = box.keys;
		const all = box.all;
		const labels = box.corners ? CORNER_LABEL : SIDE_LABEL;
		const ownAll = all ? setHere( a, device, all ) : undefined;
		const anyOwn = ownAll !== undefined || keys.some( ( k ) => setHere( a, device, k ) !== undefined );
		const sidesOwn = keys.some( ( k ) => setHere( a, device, k ) !== undefined );
		// The link mode (backlog #7, as in Bricks): '' each side alone, 'opposite' top+bottom and left+right, 'all' four.
		// A box with a shorthand starts linked, unless a side has its own value.
		const [ mode, setLinked ] = useState( null );
		const linked = mode !== null ? mode : all && ! sidesOwn ? 'all' : '';
		const change = ( k, v ) => {
			const i = keys.indexOf( k );
			const pair = [ keys[ i ], keys[ ( i + 2 ) % 4 ] ];
			typingStep( device + ':' + ( linked === 'all' ? box.box : linked === 'opposite' ? pair.join( '+' ) : k ) );
			if ( linked === 'all' ) {
				// The shorthand holds the one value; sides of their own would hide it.
				setMany( a, set, device, all ? [ [ all, v ] ].concat( sidesOwn ? keys.map( ( key ) => [ key, '' ] ) : [] ) : keys.map( ( key ) => [ key, v ] ) );
				return;
			}
			const touched = linked === 'opposite' ? pair : [ k ];
			if ( ownAll !== undefined ) {
				// One side changes: the shorthand becomes the four sides, so the others keep their value and this one can be cleared.
				setMany( a, set, device, [ [ all, '' ] ].concat( keys.map( ( key ) => {
					const own = setHere( a, device, key );
					return [ key, touched.indexOf( key ) !== -1 ? v : own !== undefined ? own : ownAll ];
				} ) ) );
			} else if ( linked === 'opposite' ) {
				setMany( a, set, device, pair.map( ( key ) => [ key, v ] ) );
			} else {
				setValue( a, set, device, k, v );
			}
		};
		const modeButton = ( mode, label, tip, icon ) =>
			h(
				'button',
				{
					type: 'button',
					className: 'snn-box-link' + ( linked === mode ? ' is-on' : '' ),
					'aria-pressed': linked === mode ? 'true' : 'false',
					...tipAttr( tip ),
					'aria-label': label,
					onClick: () => setLinked( linked === mode ? '' : mode ),
				},
				icon
			);
		// Two arrows, up-down and left-right: the opposite sides move together.
		const OPPOSITE_ICON = h( 'svg', { viewBox: '0 0 16 16', width: 14, height: 14, 'aria-hidden': 'true', focusable: 'false', fill: 'none', stroke: 'currentColor', strokeWidth: 1.4 }, h( 'path', { d: 'M8 2v12M5.5 4.5 8 2l2.5 2.5M5.5 11.5 8 14l2.5-2.5M2 8h3M11 8h3' } ) );
		return h(
			'div',
			{ className: 'snn-box' },
			h(
				'div',
				{ className: 'snn-box-head' },
				h( 'span', Object.assign( { className: 'snn-box-title' }, tipAttr( box.box ) ), box.label, anyOwn ? h( Dot ) : null ),
				h(
					'span',
					{ className: 'snn-box-tools' },
					box.corners ? null : modeButton( 'opposite', __( 'Link the opposite sides', 'snn' ), 'boxLinkOpposite', OPPOSITE_ICON ),
					modeButton( 'all', box.corners ? __( 'Link the four corners', 'snn' ) : __( 'Link the four sides', 'snn' ), box.corners ? 'boxLinkCorners' : 'boxLink', h( Glyph, { name: 'link' } ) ),
					anyOwn
						? h(
								'button',
								{
									type: 'button',
									className: 'snn-reset',
									onClick: () => {
										closeStep();
										setMany( a, set, device, keys.concat( all ? [ all ] : [] ).map( ( key ) => [ key, '' ] ) );
									},
										...tipAttr( 'reset' ),
								},
								__( 'Reset', 'snn' )
						  )
						: null
				)
			),
			h(
				'div',
				{ className: 'snn-box-grid' + ( box.corners ? ' is-corners' : ' is-sides' ) },
				keys.map( ( k, i ) => {
					const side = setHere( a, device, k );
					const own = side !== undefined ? side : ownAll;
					let inherited = inheritedValue( a, device, k );
					if ( all && ( inherited.value === undefined || inherited.value === '' ) ) {
						inherited = inheritedValue( a, device, all );
						// Global styles can hold one to four values (8px 0): each corner shows its own.
						if ( inherited.from === 'Global styles' ) {
							const parts = String( inherited.value ).split( /\s+(?![^(]*\))/ );
							inherited = { ...inherited, value: parts[ i ] || parts[ i - 2 ] || parts[ 0 ] };
						}
					}
					return h(
						'div',
						{ key: k, className: 'snn-box-cell snn-box-' + ( box.corners ? CORNER_AREA : BOX_AREA )[ i ], title: own === undefined && inherited.from === 'Global styles' ? __( 'From Global styles', 'snn' ) : undefined },
						own !== undefined ? h( 'span', { className: 'snn-box-mark', 'aria-hidden': 'true' }, h( Dot ) ) : null,
						h( TextField, {
							label: box.label + ' ' + labels[ i ], tip: k, type: tableSpec( k ).type,
							value: own !== undefined ? String( own ) : '',
							placeholder: inherited.value !== undefined && inherited.value !== '' ? String( inherited.value ) : '0',
							unit: ' px',
							variables: VARIABLE_GROUPS,
							kind: 'size',
							onChange: ( v ) => change( k, v ),
						} )
					);
				} )
			),
		);
	}


	Object.assign( snn.panel, { STYLE_PAGES, STYLE_LABEL, mediaUrl, Glyph, StyleRow, groupChanged, BoxModel } );
} )( window.wp );

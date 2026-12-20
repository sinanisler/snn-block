/**
 * SNN Icon block, the editor side: the Content tab (Icon, Colour, Size and Link, as the Bricks icon element) and the
 * icon on the canvas. The front end is block.php in this folder: keep the two in step. The picker is shared (controls/icon-picker.js).
 * Registers snn.blocks['snn/icon'] for register.js.
 */
( function ( wp ) {
	const { createElement: h } = wp.element;
	const { __ } = wp.i18n;
	const { Group, Row } = snn.controls;
	const { IconField, IconGlyph, hasIcon } = snn.iconPicker;
	const { LinkGroup, NameWarning } = snn.linkFields;
	// The empty box on the canvas (an iframe, so its look is written here).
	const EMPTY = { display: 'inline-flex', alignItems: 'center', justifyContent: 'center', minHeight: 40, padding: '8px 12px', border: '1px dashed #8c8f94', color: '#646970', fontSize: 12, fontFamily: 'system-ui, sans-serif' };

	/**
	 * The size the icon is drawn at when Size is empty: the glyph's font size on the canvas (it falls back to 1em of
	 * the block), so the field shows the real size as its placeholder. '1em' when the canvas is not there yet.
	 */
	function shownSize( clientId ) {
		try {
			const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
			const doc = frame ? frame.contentDocument : document;
			const glyph = clientId && doc && doc.querySelector( '[data-block="' + clientId + '"] .snn-icon' );
			const px = glyph ? parseFloat( doc.defaultView.getComputedStyle( glyph ).fontSize ) : 0;
			return px ? String( Math.round( px * 10 ) / 10 ) : '1em';
		} catch ( e ) {
			return '1em';
		}
	}

	function Pane( { a, set, pick, def, base, styleA, styleSet, device, hovering, clientId } ) {
		// The colour and size are style values: on the hover state while it is on (styleA, styleSet), and per view like the others.
		// The dot of the icon compares with the registered default icon (the heart), so a new block shows none.
		const { ViewValue: V, ContentRest: Rest, TagRow, isChanged } = snn.panel;
		const sa = styleA || a;
		const sset = styleSet || set;
		return h(
			'div',
			{ className: 'snn-pane' },
			h( NameWarning, { a, hasText: false } ),
			h(
				Group,
				{ title: __( 'Icon', 'snn' ) },
				h( Rest, { hovering }, h( Row, { bindKey: 'icon', label: __( 'Icon', 'snn' ), changed: isChanged( a, base, 'icon' ) }, h( IconField, { value: a.icon, onChange: ( v ) => pick( { icon: v } ) } ) ) ),
				h( V, { a: sa, set: sset, device, k: 'iconColor', label: __( 'Color', 'snn' ), kind: 'color' } ),
				h( V, { a: sa, set: sset, device, k: 'iconSize', label: __( 'Size', 'snn' ), unit: ' px', kind: 'size', placeholder: shownSize( clientId ) } ),
				a.linkUrl
					? null
					: h( Rest, { hovering }, h( TagRow, { a, set: pick, def } ) )
			),
			h( Rest, { hovering }, h( LinkGroup, { a, set } ) )
		);
	}

	/** The icon on the canvas: its size and colour are the block's variables (see the table), the icon inside it. Empty: a dashed box to click. */
	function Canvas( { a, tag, rootProps } ) {
		const root = rootProps || {};
		const shownTag = a.linkUrl ? 'a' : tag === 'a' ? 'span' : tag;
		return h(
			shownTag,
			{ ...root, style: root.style, className: [ root.className, 'snn-icon-root' ].filter( Boolean ).join( ' ' ) },
			hasIcon( a.icon )
				? h( IconGlyph, { icon: a.icon } )
				: h( 'span', { className: 'snn-icon-empty', style: EMPTY }, __( 'Choose an icon in the panel', 'snn' ) )
		);
	}

	snn.registerBlock( 'snn/icon', { Pane, Canvas } );
} )( window.wp );

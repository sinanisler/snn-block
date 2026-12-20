/**
 * The Link group, shared by the blocks that can be a link (Button and Icon today): URL (dynamic tags work), Open in
 * new tab, Rel and ARIA label. With a URL the block's element is an a (utilities/links.php). Exposes snn.linkFields.
 */
( function ( wp ) {
	const { createElement: h } = wp.element;
	const { __ } = wp.i18n;
	const { Group, Row, SwitchRow, TextField } = snn.controls;

	function LinkGroup( { a, set } ) {
		const url = a.linkUrl || '';
		return h(
			Group,
			{ title: __( 'Link', 'snn' ) },
			h(
				Row,
				{ bindKey: 'linkUrl', label: __( 'URL', 'snn' ), changed: !! url },
				h( TextField, { value: url, label: __( 'Link URL', 'snn' ), placeholder: 'https://', onChange: ( v ) => set( { linkUrl: v } ) } )
			),
			url
				? [
						h( SwitchRow, { bindKey: 'linkNewTab', key: 'tab', label: __( 'Open in new tab', 'snn' ), checked: !! a.linkNewTab, onChange: ( v ) => set( { linkNewTab: v } ) } ),
						h(
							Row,
							{ bindKey: 'linkRel', key: 'rel', label: __( 'Rel', 'snn' ), changed: !! a.linkRel },
							h( TextField, { value: a.linkRel || '', label: __( 'Rel', 'snn' ), placeholder: 'nofollow', onChange: ( v ) => set( { linkRel: v } ) } )
						),
				  ]
				: null,
			// The accessible name: of the link, or of the element without one (an icon-only button such as a slider arrow).
			h(
				Row,
				{ bindKey: 'linkAriaLabel', key: 'aria', label: __( 'ARIA label', 'snn' ), changed: !! a.linkAriaLabel },
				h( TextField, { value: a.linkAriaLabel || '', label: __( 'ARIA label', 'snn' ), onChange: ( v ) => set( { linkAriaLabel: v } ) } )
			)
		);
	}

	/**
	 * A warning while something people can press has an icon but no text and no accessible label: a screen reader would
	 * only say "button" or "link". Pressable: a link, a button tag, or a block with a click interaction.
	 */
	function NameWarning( { a, hasText } ) {
		const named = !! String( a.linkAriaLabel || '' ).trim() || ( a.customAttributes || [] ).some( ( row ) => row && /^aria-label(ledby)?$/.test( row.name ) && row.value );
		const pressable = !! a.linkUrl || a.tagName === 'button' || ( a.interactions || [] ).some( ( it ) => it && it.trigger === 'click' );
		return hasText || named || ! pressable
			? null
			: h( 'p', { className: 'snn-hint snn-hint-warning', role: 'status' }, __( 'Screen readers cannot name this: it has no text. Fill in ARIA label below, for example "Open menu".', 'snn' ) );
	}

	snn.linkFields = { LinkGroup, NameWarning };
} )( window.wp );

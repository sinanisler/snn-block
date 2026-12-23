/**
 * SNN Search block, the editor side: the Content tab (texts and the button) and the form on the canvas, which does not
 * search. The front end is block.php in this folder: keep the two in step.
 */
( function ( wp ) {
	const { createElement: h } = wp.element;
	const { __ } = wp.i18n;
	const { Group, Row, SwitchRow, TextField } = snn.controls;
	const words = () => ( snn.data.blocks || {} ).search || {};

	function Pane( { a, set, pick, base, hovering } ) {
		const { isChanged, ContentRest: Rest, VARIABLE_GROUPS } = snn.panel;
		const text = ( key, label, placeholder ) =>
			h( Row, { bindKey: key, label, changed: isChanged( a, base, key ) }, h( TextField, { value: a[ key ] || '', label, placeholder, onChange: ( v ) => set( { [ key ]: v } ) } ) );
		const color = ( key, label ) =>
			h( Row, { bindKey: key, label, changed: isChanged( a, base, key ) }, h( TextField, { value: a[ key ] || '', label, kind: 'color', type: 'color', swatch: true, variables: VARIABLE_GROUPS || [], onChange: ( v ) => set( { [ key ]: v } ) } ) );
		return h(
			'div',
			{ className: 'snn-pane' },
			h(
				Rest,
				{ hovering },
				h(
					Group,
					{ title: __( 'Search', 'snn' ) },
					text( 'placeholder', __( 'Placeholder', 'snn' ), words().placeholder ),
					text( 'label', __( 'Accessible label', 'snn' ), __( 'Search the website', 'snn' ) )
				),
				h(
					Group,
					{ title: __( 'Button', 'snn' ) },
					h( SwitchRow, { bindKey: 'buttonHidden', label: __( 'Hide the button', 'snn' ), checked: !! a.buttonHidden, onChange: ( v ) => pick( { buttonHidden: v } ) } ),
					a.buttonHidden ? null : text( 'buttonText', __( 'Text', 'snn' ), words().button ),
					a.buttonHidden ? null : color( 'buttonBackground', __( 'Background', 'snn' ) ),
					a.buttonHidden ? null : color( 'buttonColor', __( 'Text color', 'snn' ) )
				)
			)
		);
	}

	/** A div stands in for the form, and the field cannot be typed in: a click on the canvas selects the block. */
	function Canvas( { a, rootProps } ) {
		const style = {};
		if ( a.buttonBackground ) {
			style.background = a.buttonBackground;
			style.borderColor = a.buttonBackground;
		}
		if ( a.buttonColor ) {
			style.color = a.buttonColor;
		}
		return h(
			'div',
			rootProps || {},
			h( 'input', { className: 'snn-search-field', type: 'search', placeholder: a.placeholder || words().placeholder, 'aria-label': a.label || __( 'Search the website', 'snn' ), readOnly: true, tabIndex: -1, style: { pointerEvents: 'none' } } ),
			a.buttonHidden ? null : h( 'span', { className: 'snn-search-button', style }, a.buttonText || words().button )
		);
	}

	snn.registerBlock( 'snn/search', { Pane, Canvas } );
} )( window.wp );

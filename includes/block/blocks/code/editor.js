/**
 * SNN Code block, the editor side: the Content tab (HTML, CSS and JavaScript in code editors, the HTML tag and Render
 * without wrapper, as the Bricks code element without PHP) and the code on the canvas. The canvas shows the HTML and
 * the CSS; the JavaScript runs on the front end only. The front end is block.php in this folder. Registers snn.blocks['snn/code'].
 *
 * The code editors are the ones WordPress uses for its own code fields (wp.codeEditor, CodeMirror); their settings come
 * from snn.data.blocks.code (editor_data() in block.php). Without them (syntax highlighting off) the fields are textareas.
 */
( function ( wp ) {
	const { createElement: h, useEffect, useRef } = wp.element;
	const { __ } = wp.i18n;
	const { Group, SwitchRow } = snn.controls;
	const data = ( snn.data.blocks || {} ).code || {};
	// The empty box on the canvas (the canvas is an iframe, so its look is written here, as the Image block does).
	const EMPTY = { display: 'inline-flex', alignItems: 'center', justifyContent: 'center', minHeight: 40, padding: '8px 12px', border: '1px dashed #8c8f94', color: '#646970', fontSize: 12, fontFamily: 'system-ui, sans-serif' };

	/** One code field. mode: html, css or js (its settings in snnBlockData.code.editors). */
	function CodeArea( { value, onChange, mode, label } ) {
		const area = useRef( null );
		const cm = useRef( null );
		const latest = useRef( onChange );
		latest.current = onChange;
		const settings = data.editors && data.editors[ mode ];
		const useCode = !! ( settings && wp.codeEditor );

		useEffect( () => {
			const node = area.current;
			if ( ! useCode || ! node ) {
				return undefined;
			}
			node.value = value || '';
			const ed = wp.codeEditor.initialize( node, settings ).codemirror;
			ed.on( 'change', () => latest.current( ed.getValue() ) );
			cm.current = ed;
			return () => {
				cm.current = null;
				ed.toTextArea();
			};
		}, [] );

		// A value set from outside (another block, an undo) reaches the open editor.
		useEffect( () => {
			const ed = cm.current;
			if ( ed && ( value || '' ) !== ed.getValue() ) {
				ed.setValue( value || '' );
			}
		}, [ value ] );

		return h(
			'div',
			{ className: 'snn-code-area' },
			h(
				'div',
				{ className: 'snn-code-label' },
				h( 'span', null, label ),
				snn.cssDrawer
					? h( 'button', { type: 'button', className: 'snn-css-btn snn-css-expand snn-code-expand', onClick: () => snn.cssDrawer.open( 'code-' + mode ), title: __( 'Open in the code drawer (Ctrl+Shift+E)', 'snn' ), 'aria-label': label + ': ' + __( 'open in the code drawer', 'snn' ) }, '⤢' )
					: null
			),
			useCode
				? h( 'textarea', { ref: area, 'aria-label': label, defaultValue: value || '' } )
				: h( 'textarea', { className: 'snn-code-plain', 'aria-label': label, spellCheck: false, value: value || '', onChange: ( e ) => onChange( e.target.value ) } )
		);
	}

	function Pane( { a, set, pick, def } ) {
		const { TagRow } = snn.panel;
		return h(
			'div',
			{ className: 'snn-pane' },
			h(
				Group,
				{ title: __( 'Code', 'snn' ) },
				data.canUnfiltered === false
					? h( 'p', { className: 'snn-code-note' }, __( 'Your role cannot save scripts: WordPress removes them when the page is saved.', 'snn' ) )
					: null,
				h( CodeArea, { mode: 'html', label: 'HTML', value: a.code, onChange: ( v ) => set( { code: v } ) } ),
				h( CodeArea, { mode: 'css', label: 'CSS', value: a.cssCode, onChange: ( v ) => set( { cssCode: v } ) } ),
				h( CodeArea, { mode: 'js', label: 'JavaScript', value: a.jsCode, onChange: ( v ) => set( { jsCode: v } ) } ),
				h( 'p', { className: 'snn-code-note' }, __( 'The code is printed as written. JavaScript runs on the front end only.', 'snn' ) ),
				h( SwitchRow, { bindKey: 'noWrapper', label: __( 'No wrapper', 'snn' ), checked: !! a.noWrapper, onChange: ( v ) => pick( { noWrapper: v } ) } ),
				// Without the element nothing carries the block's ID, classes, Style values, custom attributes, interactions
				// or animations: the front end prints the code alone (bare() in block.php). Conditions still apply.
				a.noWrapper
					? h( 'p', { className: 'snn-code-note' }, __( 'No wrapper: the ID, classes, Style values, attributes, interactions and animations of this block are not printed. Conditions still apply.', 'snn' ) )
					: h( TagRow, { a, set: pick, def } )
			)
		);
	}

	/**
	 * The HTML and the CSS on the canvas, in the block's element. Empty: a dashed box that says where the code goes.
	 * Without a wrapper the element is display: contents, so the code's own elements sit in the parent's layout (a
	 * grid cell, a flex item) as they do on the front end, where nothing is around them.
	 */
	function Canvas( { a, tag, rootProps } ) {
		const root = rootProps || {};
		const props = { ...root, className: [ root.className, 'snn-code-root' ].filter( Boolean ).join( ' ' ) };
		const html = ( a.code || '' ) + ( a.cssCode && a.cssCode.trim() ? '<style>' + a.cssCode + '</style>' : '' );
		if ( ! html.trim() ) {
			return h( tag, props, h( 'span', { className: 'snn-code-empty', style: EMPTY }, __( 'Code: write HTML, CSS and JavaScript in the panel', 'snn' ) ) );
		}
		if ( a.noWrapper ) {
			props.style = { ...( root.style || {} ), display: 'contents' };
		}
		return h( a.noWrapper ? 'div' : tag, { ...props, dangerouslySetInnerHTML: { __html: html } } );
	}

	snn.registerBlock( 'snn/code', { Pane, Canvas } );
} )( window.wp );

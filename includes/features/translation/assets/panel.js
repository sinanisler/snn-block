/** Block editor: the languages of this page with their state, to translate or to view. Asked again after each save. */
( function () {
	const el = wp.element.createElement;
	const { useState, useEffect } = wp.element;
	const { __ } = wp.i18n;
	const COLOURS = { on: '#00a32a', warn: '#dba617', draft: '#a7aaad', off: 'transparent' };

	function Languages() {
		const { id, saving, fresh } = wp.data.useSelect( ( select ) => {
			const s = select( 'core/editor' );
			return { id: s.getCurrentPostId(), saving: s.isSavingPost() && ! s.isAutosavingPost(), fresh: s.getEditedPostAttribute( 'status' ) === 'auto-draft' };
		}, [] );
		const [ rows, setRows ] = useState( null );
		const [ error, setError ] = useState( '' );
		useEffect( () => {
			if ( saving || fresh || ! id ) {
				return;
			}
			let here = true;
			wp.apiFetch( { path: '/snn/v1/translation/status?doc=' + id } ).then(
				( list ) => here && ( setRows( list ), setError( '' ) ),
				( e ) => here && setError( e.message )
			);
			return () => ( here = false );
		}, [ id, saving, fresh ] );

		let body;
		if ( fresh ) {
			body = el( 'p', null, __( 'Save the page first, then translate it.', 'snn' ) );
		} else if ( error ) {
			body = el( 'p', { role: 'alert' }, error );
		} else if ( ! rows ) {
			body = el( 'p', null, __( 'Loading…', 'snn' ) );
		} else {
			body = el(
				'ul',
				{ style: { margin: 0 } },
				rows.map( ( r ) =>
					el(
						'li',
						{ key: r.code, style: { display: 'flex', alignItems: 'center', gap: '8px', margin: 0, padding: '6px 0', borderTop: '1px solid #e0e0e0' } },
						el( 'span', { 'aria-hidden': true, style: { flex: 'none', width: '8px', height: '8px', borderRadius: '50%', boxSizing: 'border-box', border: '1px solid ' + ( r.state === 'off' ? '#8c8f94' : COLOURS[ r.state ] ), background: COLOURS[ r.state ] } } ),
						el( 'span', { style: { flex: 1, minWidth: 0 } }, el( 'strong', { lang: r.code, style: { display: 'block', fontWeight: 600 } }, r.name ), el( 'span', { style: { color: '#646970', fontSize: '12px' } }, r.text ) ),
						r.view && el( 'a', { href: r.view, target: '_blank', rel: 'noreferrer', 'aria-label': __( 'View', 'snn' ) + ': ' + r.name }, __( 'View', 'snn' ) ),
						el( 'a', { href: r.edit, 'aria-label': __( 'Translate', 'snn' ) + ': ' + r.name }, __( 'Translate', 'snn' ) )
					)
				)
			);
		}
		return el( wp.editor.PluginDocumentSettingPanel, { name: 'snn-languages', title: __( 'Translations', 'snn' ) }, body );
	}

	wp.plugins.registerPlugin( 'snn-translation-panel', { render: Languages, icon: 'translation' } );
} )();

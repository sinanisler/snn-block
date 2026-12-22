/**
 * SNN Settings → Redirects. Everything acts at once. Route: snn/v1/redirects (admin.php).
 */
( function ( wp ) {
	const { createElement: h, Fragment, useState, useEffect, useRef } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const api = ( data ) => wp.apiFetch( { path: '/snn/v1/redirects', method: data ? 'POST' : 'GET', data } );
	let uid = 0;
	const useId = () => useState( () => 'snn-redirects-' + ++uid )[ 0 ];

	const Card = ( { title, text, children } ) => h( 'section', { className: 'snn-seo-card' }, title && h( 'h2', null, title ), text && h( 'p', null, text ), children );
	const Button = ( { primary, link, danger, ...p } ) => h( 'button', { type: 'button', className: ( link ? 'button-link' : 'button' ) + ( primary ? ' button-primary' : '' ) + ( danger ? ' button-link-delete' : '' ), ...p } );

	function Field( { label, value, onChange, note, wrong, area, options, tags, ...rest } ) {
		const id = useId();
		const box = useRef();
		const common = { id, value: value === undefined || value === null ? '' : value, onChange: ( e ) => onChange( e.target.value ), ref: box, ...rest };
		const insert = ( tag ) => {
			const el = box.current;
			const at = el.selectionStart === undefined ? el.value.length : el.selectionStart;
			onChange( el.value.slice( 0, at ) + tag + el.value.slice( el.selectionEnd || at ) );
			setTimeout( () => { el.focus(); el.setSelectionRange( at + tag.length, at + tag.length ); }, 0 );
		};
		return h( 'div', { className: 'snn-seo-field' },
			tags
				? h( 'div', { className: 'snn-seo-head' }, h( 'label', { htmlFor: id }, label ),
					h( 'select', { 'aria-label': __( 'Insert a tag', 'snn' ), value: '', onChange: ( e ) => e.target.value && insert( e.target.value ) },
						h( 'option', { value: '' }, __( '+ Tag', 'snn' ) ),
						tags.map( ( t ) => h( 'option', { key: t[ 0 ], value: '{' + t[ 0 ] + '}' }, t[ 1 ] ) ) ) )
				: h( 'label', { htmlFor: id }, label ),
			options ? h( 'select', common, options.map( ( o ) => h( 'option', { key: o[ 0 ], value: o[ 0 ] }, o[ 1 ] ) ) ) : area ? h( 'textarea', { rows: 3, ...common } ) : h( 'input', { type: 'text', ...common } ),
			wrong && h( 'small', { className: 'is-wrong', role: 'alert' }, wrong ),
			note && h( 'small', null, note )
		);
	}

	const Toggle = ( { on, onChange, label, note, children } ) => h( 'label', { className: 'snn-seo-switch' },
		h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: !! on, onChange: ( e ) => onChange( e.target.checked ) } ),
		h( 'span', null, h( 'b', null, label ), note && h( 'em', null, note ), children ) );

	const Message = ( { kind, children, onClose } ) => h( 'div', { className: 'snn-seo-message is-' + kind, role: 'status' }, h( 'span', null, children ), onClose && h( Button, { link: true, onClick: onClose }, __( 'Close', 'snn' ) ) );

	/* Redirects */

	const CODES = [ [ 301, __( 'Moved for good (301)', 'snn' ) ], [ 302, __( 'For now (302)', 'snn' ) ], [ 307, __( 'For now, strict (307)', 'snn' ) ], [ 410, __( 'Gone (410)', 'snn' ) ] ];

	function csvRows( text ) {
		const t = text.trim();
		if ( t[ 0 ] === '[' ) {
			return JSON.parse( t ).map( ( r ) => ( { from: r.from, to: r.to, code: r.code || 301 } ) );
		}
		return t.split( /\r?\n/ ).map( ( line ) => {
			const cells = ( line.match( /("([^"]|"")*"|[^,;\t]*)([,;\t]|$)/g ) || [] ).map( ( c ) => c.replace( /[,;\t]$/, '' ).trim().replace( /^"|"$/g, '' ).replace( /""/g, '"' ) );
			return { from: cells[ 0 ], to: cells[ 1 ], code: parseInt( cells[ 2 ], 10 ) || 301 };
		} ).filter( ( r ) => r.from && ! /^(from|source|old)/i.test( r.from ) );
	}

	function Redirects() {
		const [ data, setData ] = useState( null );
		const blank = { id: 0, from: '', to: '', code: 301 };
		const [ form, setForm ] = useState( blank );
		const [ error, setError ] = useState( '' );
		const [ note, setNote ] = useState( '' );
		const [ find, setFind ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const file = useRef();
		const top = useRef();
		useEffect( () => { api().then( setData, ( e ) => setError( e.message ) ); }, [] );
		const act = ( body, then ) => {
			setBusy( true );
			setError( '' );
			setNote( '' );
			return api( body ).then( ( d ) => { setData( d ); if ( then ) { then( d ); } }, ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const save = ( e ) => {
			e.preventDefault();
			act( { do: 'save', ...form }, () => { setForm( blank ); setNote( __( 'Redirect saved.', 'snn' ) ); } );
		};
		const fill = ( next ) => { setForm( { ...blank, ...next } ); setError( '' ); top.current.scrollIntoView( { block: 'center' } ); top.current.querySelector( 'input' ).focus( { preventScroll: true } ); };
		const read = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			if ( f ) {
				f.text().then( ( t ) => {
					let rows;
					try { rows = csvRows( t ); } catch ( x ) { setError( __( 'This file cannot be read.', 'snn' ) ); return; }
					act( { do: 'import', rows }, ( d ) => { setNote( sprintf( _n( '%d redirect added.', '%d redirects added.', d.added, 'snn' ), d.added ) ); if ( d.errors.length ) { setError( d.errors.join( ' · ' ) ); } } );
				} );
			}
		};
		const download = () => {
			const cell = ( v ) => '"' + String( v ).replace( /"/g, '""' ) + '"';
			const a = document.createElement( 'a' );
			a.href = URL.createObjectURL( new Blob( [ 'from,to,code\n' + data.rules.map( ( r ) => [ r.from, r.to, r.code ].map( cell ).join( ',' ) ).join( '\n' ) ], { type: 'text/csv' } ) );
			a.download = 'redirects.csv';
			a.click();
			URL.revokeObjectURL( a.href );
		};
		if ( ! data ) {
			return error ? h( Message, { kind: 'error' }, error ) : h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) );
		}
		const rules = data.rules.filter( ( r ) => ! find || ( r.from + r.to ).toLowerCase().includes( find.toLowerCase() ) );
		return h( Fragment, null,
			h( 'h1', { style: { marginBottom: 16 } }, __( 'Redirects', 'snn' ) ),
			note && h( Message, { kind: 'good', onClose: () => setNote( '' ) }, note ),
			h( Card, { title: form.id ? __( 'Change redirect', 'snn' ) : __( 'New redirect', 'snn' ) },
				h( 'form', { className: 'snn-seo-new', onSubmit: save, ref: top, style: { marginTop: 12 } },
					h( Field, { label: __( 'Old address', 'snn' ), value: form.from, onChange: ( v ) => setForm( { ...form, from: v } ), placeholder: '/old-page/', required: true } ),
					form.code !== 410 ? h( Field, { label: __( 'New address', 'snn' ), value: form.to, onChange: ( v ) => setForm( { ...form, to: v } ), placeholder: '/new-page/', required: true } ) : h( 'span', { className: 'snn-seo-soft' }, __( 'Tells search engines to forget the page.', 'snn' ) ),
					h( Field, { label: __( 'Kind', 'snn' ), value: form.code, onChange: ( v ) => setForm( { ...form, code: parseInt( v, 10 ) } ), options: CODES } ),
					h( 'div', null, h( 'button', { type: 'submit', className: 'button button-primary', disabled: busy }, form.id ? __( 'Save', 'snn' ) : __( 'Add', 'snn' ) ), form.id > 0 && h( Fragment, null, ' ', h( Button, { link: true, onClick: () => setForm( blank ) }, __( 'Cancel', 'snn' ) ) ) ) ),
				error && h( 'div', { style: { marginTop: 12 } }, h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ) ),
				h( 'p', { className: 'snn-seo-soft', style: { margin: '12px 0 0' } }, __( '/old/* moves everything below /old/. An address that starts with ~ is a pattern, for example ~^/news/(\\d+) to /blog/$1.', 'snn' ) ) ),
			h( Card, { title: __( 'Not found', 'snn' ), text: __( 'Addresses visitors asked for that do not exist. Only counted: no IP addresses are stored.', 'snn' ) },
				data.missing.length === 0 ? h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, data.settings.count ? __( 'None so far.', 'snn' ) : __( 'Counting is off.', 'snn' ) )
					: h( Fragment, null, h( 'div', { className: 'snn-seo-wrap-table' }, h( 'table', { className: 'snn-seo-table' },
						h( 'thead', null, h( 'tr', null, h( 'th', null, __( 'Address', 'snn' ) ), h( 'th', null, __( 'Visits', 'snn' ) ), h( 'th', null, __( 'Probably meant', 'snn' ) ), h( 'th', null ) ) ),
						h( 'tbody', null, data.missing.map( ( m ) => h( 'tr', { key: m.path }, h( 'td', null, m.path, h( 'em', null, [ m.last, m.referrer && sprintf( __( 'from %s', 'snn' ), m.referrer ) ].filter( Boolean ).join( ' · ' ) ) ), h( 'td', { className: 'is-number' }, m.hits ), h( 'td', null, m.suggest || '—' ),
							h( 'td', null, h( Button, { disabled: busy, onClick: () => fill( { from: m.path, to: m.suggest } ) }, __( 'Redirect', 'snn' ) ), ' ', h( Button, { link: true, disabled: busy, onClick: () => act( { do: 'forget', path: m.path } ) }, __( 'Remove', 'snn' ) ) ) ) ) ) ) ),
					h( 'p', { style: { margin: '10px 0 0' } }, h( Button, { link: true, danger: true, onClick: () => window.confirm( __( 'Empty this list?', 'snn' ) ) && act( { do: 'clear' } ) }, __( 'Empty the list', 'snn' ) ) ) ) ),
			h( Card, { title: __( 'Redirects', 'snn' ) },
				h( 'div', { className: 'snn-seo-bar', style: { marginTop: 10 } },
					h( 'input', { type: 'search', className: 'is-wide', placeholder: __( 'Search', 'snn' ), 'aria-label': __( 'Search', 'snn' ), value: find, onChange: ( e ) => setFind( e.target.value ) } ),
					h( 'input', { type: 'file', accept: '.csv,.txt,.json', ref: file, hidden: true, onChange: read } ),
					h( Button, { onClick: () => file.current.click(), title: __( 'Columns: from, to, code', 'snn' ) }, __( 'Import CSV', 'snn' ) ),
					data.rules.length > 0 && h( Button, { onClick: download }, __( 'Export CSV', 'snn' ) ) ),
				rules.length === 0 ? h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, find ? __( 'Nothing found.', 'snn' ) : __( 'No redirects yet.', 'snn' ) )
					: h( 'div', { className: 'snn-seo-wrap-table' }, h( 'table', { className: 'snn-seo-table' },
						h( 'thead', null, h( 'tr', null, h( 'th', null, __( 'Old', 'snn' ) ), h( 'th', null, __( 'New', 'snn' ) ), h( 'th', null, __( 'Used', 'snn' ) ), h( 'th', null ) ) ),
						h( 'tbody', null, rules.slice( 0, 300 ).map( ( r ) => h( 'tr', { key: r.id }, h( 'td', null, r.from ), h( 'td', null, r.code === 410 ? __( 'Gone', 'snn' ) : r.to, r.code !== 301 && r.code !== 410 && h( 'em', null, r.code ) ), h( 'td', { className: 'is-number' }, r.hits, r.last && h( 'em', null, r.last ) ),
							h( 'td', null, h( Button, { disabled: busy, onClick: () => fill( r ) }, __( 'Edit', 'snn' ) ), ' ', h( Button, { link: true, danger: true, disabled: busy, onClick: () => window.confirm( sprintf( __( 'Delete the redirect for %s?', 'snn' ), r.from ) ) && act( { do: 'delete', id: r.id } ) }, __( 'Delete', 'snn' ) ) ) ) ) ) ) ) ),
			h( Card, null,
				h( Toggle, { on: data.settings.auto, onChange: ( v ) => act( { do: 'settings', settings: { auto: v } } ), label: __( 'Redirect the old address when a page gets a new one', 'snn' ) } ),
				h( Toggle, { on: data.settings.count, onChange: ( v ) => act( { do: 'settings', settings: { count: v } } ), label: __( 'Count addresses that are not found', 'snn' ) } ) )
		);
	}

	const root = document.getElementById( 'snn-redirects' );
	if ( root ) {
		wp.element.createRoot( root ).render( h( Redirects ) );
	}
} )( window.wp );

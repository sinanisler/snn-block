/**
 * SNN Settings → SEO. One screen, one tab at a time; settings are kept together and saved with the bar at the bottom.
 * Pages, redirects and tools act at once. Data: window.snnSeo (admin.php). Routes: rest.php.
 */
( function ( wp ) {
	const { createElement: h, Fragment, useState, useEffect, useRef, useCallback } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const D = window.snnSeo;
	const api = ( path, data, method ) => wp.apiFetch( { path: '/snn/v1/seo/' + path, method: method || ( data ? 'POST' : 'GET' ), data } );
	let uid = 0;
	const useId = () => useState( () => 'snn-seo-' + ++uid )[ 0 ];

	/* Small parts */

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

	const cut = ( s, n ) => ( s.length > n ? s.slice( 0, n ).replace( /\s+\S*$/, '' ) + ' …' : s );
	const Meter = ( { text, max } ) => h( 'span', { className: 'snn-seo-meter' }, h( 'b', { className: text.length > max ? 'is-long' : '', style: { width: Math.min( 100, ( text.length / max ) * 100 ) + '%' } } ) );
	const Result = ( { url, title, text } ) => h( 'div', { className: 'snn-seo-result' }, h( 'i', null, ( url || D.home ).replace( /^https?:\/\//, '' ).replace( /\/$/, '' ).split( '/' ).join( ' › ' ) ), h( 'strong', null, cut( title || '', 60 ) ), h( 'span', null, cut( text || '', 160 ) || __( 'No description', 'snn' ) ) );

	/** A template with the values of a real page, as an example. */
	const example = ( template, sample ) => ( template || '' ).replace( /\{([a-z_]+)[^}]*\}/g, ( m, t ) => ( { ...D.site, ...sample }[ t ] || '' ) ).replace( /\s+/g, ' ' ).trim().replace( /^[-–|·]\s+|\s+[-–|·]$/g, '' );

	const SITE_TAGS = [ [ 'site_title', __( 'Site title', 'snn' ) ], [ 'site_tagline', __( 'Tagline', 'snn' ) ] ];
	const POST_TAGS = [ [ 'the_title', __( 'Title', 'snn' ) ], [ 'the_excerpt', __( 'Excerpt or first sentences', 'snn' ) ], [ 'the_category', __( 'First category', 'snn' ) ], [ 'the_author', __( 'Author', 'snn' ) ], [ 'the_date', __( 'Date', 'snn' ) ], ...SITE_TAGS ];
	const LIST_TAGS = [ [ 'the_archive_title', __( 'Name of the list', 'snn' ) ], [ 'the_archive_description', __( 'Its description', 'snn' ) ], ...SITE_TAGS ];
	const TERM_TAGS = [ [ 'term_name', __( 'Name', 'snn' ) ], [ 'term_description', __( 'Its description', 'snn' ) ], ...SITE_TAGS ];

	function Picture( { id, onChange, logo } ) {
		const [ known, setKnown ] = useState( D.pictures );
		const choose = () => {
			const frame = wp.media( { title: __( 'Choose a picture', 'snn' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => {
				const a = frame.state().get( 'selection' ).first().toJSON();
				D.pictures[ a.id ] = { url: ( a.sizes && a.sizes.medium ? a.sizes.medium : a ).url, name: a.filename };
				setKnown( { ...D.pictures } );
				onChange( a.id );
			} );
			frame.open();
		};
		const now = id ? known[ id ] : null;
		return h( 'div', { className: 'snn-seo-picture' + ( logo ? ' is-logo' : '' ) },
			now && h( 'img', { src: now.url, alt: '' } ),
			h( 'div', null, now && h( 'div', { className: 'snn-seo-soft', style: { marginBottom: 6 } }, now.name ),
				h( Button, { onClick: choose }, now ? __( 'Change', 'snn' ) : __( 'Choose picture', 'snn' ) ), ' ', now && h( Button, { link: true, danger: true, onClick: () => onChange( 0 ) }, __( 'Remove', 'snn' ) ) ) );
	}

	/* Overview */

	function Overview( { go } ) {
		const [ data, setData ] = useState( null );
		const [ left, setLeft ] = useState( null );
		const [ open, setOpen ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const alive = useRef( true );
		const run = useCallback( async ( ids ) => {
			const total = ids.length;
			setError( '' );
			try {
				for ( let i = 0; i < total && alive.current; i += 5 ) {
					setLeft( [ i, total ] );
					await api( 'scan', { ids: ids.slice( i, i + 5 ) } );
				}
				const next = await api( 'overview' );
				if ( alive.current ) {
					setData( next );
				}
			} catch ( e ) {
				setError( e.message );
			}
			setLeft( null );
		}, [] );
		useEffect( () => {
			alive.current = true;
			api( 'overview' ).then( ( d ) => {
				if ( ! alive.current ) {
					return;
				}
				setData( d );
				if ( d.stale.length ) {
					run( d.stale );
				}
			}, ( e ) => setError( e.message ) );
			return () => { alive.current = false; };
		}, [] );
		if ( ! data ) {
			return error ? h( Message, { kind: 'error' }, error ) : h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) );
		}
		const count = ( level ) => data.groups.filter( ( g ) => g.level === level ).reduce( ( n, g ) => n + g.total, 0 );
		const setup = data.setup;
		return h( Fragment, null,
			error && h( Message, { kind: 'error' }, error ),
			h( 'div', { className: 'snn-seo-numbers' },
				[ [ data.total, __( 'pages', 'snn' ) ], [ data.total - data.hidden, __( 'can be found', 'snn' ) ], [ count( 'fix' ), __( 'to fix', 'snn' ) ], [ count( 'hint' ), __( 'hints', 'snn' ) ] ].map( ( n ) => h( 'div', { key: n[ 1 ] }, h( 'b', null, n[ 0 ] ), h( 'span', null, n[ 1 ] ) ) ) ),
			left && h( 'div', { className: 'snn-seo-bar', role: 'status' }, h( 'span', null, sprintf( __( 'Checking %1$d of %2$d pages', 'snn' ), left[ 0 ], left[ 1 ] ) ), h( 'div', { className: 'snn-seo-progress' }, h( 'b', { style: { width: ( left[ 0 ] / left[ 1 ] ) * 100 + '%' } } ) ) ),
			setup.length > 0 && h( Card, { title: __( 'Set up', 'snn' ) }, h( 'ul', { className: 'snn-seo-list' }, setup.map( ( s, i ) => h( 'li', { key: i }, h( 'span', null, h( 'span', { className: 'snn-seo-dot is-' + s.level, style: { display: 'inline-block', marginRight: 10 } } ), s.text ), s.link ? h( 'a', { href: s.link }, s.action ) : h( Button, { link: true, onClick: () => go( s.tab ) }, s.action ) ) ) ) ),
			h( Card, { title: __( 'Pages', 'snn' ) },
				data.groups.length === 0 && ! left && h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'Nothing to fix. Changed pages are checked when you open this screen.', 'snn' ) ),
				h( 'div', { className: data.groups.length ? 'snn-seo-rows' : '' }, data.groups.map( ( g ) => h( 'div', { className: 'snn-seo-row', key: g.id },
					h( 'div', { className: 'snn-seo-row-head' },
						h( 'span', { className: 'snn-seo-dot is-' + g.level, title: g.level === 'fix' ? __( 'To fix', 'snn' ) : __( 'Hint', 'snn' ) } ),
						h( 'button', { type: 'button', className: 'snn-seo-row-open', 'aria-expanded': open === g.id, onClick: () => setOpen( open === g.id ? '' : g.id ) }, h( 'b', null, g.label ), h( 'span', null, g.why ) ),
						h( 'span', { className: 'snn-seo-chip' }, sprintf( _n( '%d page', '%d pages', g.total, 'snn' ), g.total ) ) ),
					open === g.id && h( 'div', { className: 'snn-seo-row-body' }, h( 'ul', { className: 'snn-seo-list' }, g.pages.map( ( p ) => h( 'li', { key: p.id }, h( 'span', null, h( 'a', { href: p.edit }, p.title || __( '(no title)', 'snn' ) ), h( 'em', null, [ p.type, p.count > 1 && g.id !== 'title_same' && p.count + ' ×', p.detail ].filter( Boolean ).join( ' · ' ) ) ), h( 'a', { href: p.view }, __( 'View', 'snn' ) ) ) ) ),
						g.id === 'desc_auto' && h( 'p', { style: { margin: '12px 0 0' } }, h( Button, { onClick: () => go( 'pages', 'no_desc' ) }, __( 'Write descriptions', 'snn' ) ) ) ) ) ) ) ),
			! left && h( 'p', { className: 'snn-seo-soft' }, h( Button, { link: true, onClick: () => api( 'overview' ).then( ( d ) => run( d.stale.length ? d.stale : [] ) ) }, __( 'Check changed pages again', 'snn' ) ) )
		);
	}

	/* Pages: titles and descriptions of many pages */

	function PageRow( { row, draft, setDraft, onSaved } ) {
		const [ open, setOpen ] = useState( false );
		const [ busy, setBusy ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const own = { ...row.own, ...draft };
		const change = ( key, value ) => setDraft( { ...draft, [ key ]: value } );
		const write = () => {
			setBusy( 'ai' );
			setError( '' );
			api( 'write', { kind: row.kind, id: row.id } ).then( ( r ) => setDraft( { ...draft, ...r } ), ( e ) => setError( e.message ) ).then( () => setBusy( '' ) );
		};
		const save = () => {
			setBusy( 'save' );
			setError( '' );
			api( 'save', { kind: row.kind, id: row.id, fields: own } ).then( ( r ) => { onSaved( r ); setOpen( false ); }, ( e ) => setError( e.message ) ).then( () => setBusy( '' ) );
		};
		const title = own.title && ! own.title.includes( '{' ) ? own.title : row.title;
		const text = own.description && ! own.description.includes( '{' ) ? own.description : row.desc;
		return h( 'div', { className: 'snn-seo-row' },
			h( 'div', { className: 'snn-seo-row-head' },
				h( 'button', { type: 'button', className: 'snn-seo-row-open', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, h( 'b', null, row.name || __( '(no title)', 'snn' ) ), h( 'span', null, text || __( 'No description', 'snn' ) ) ),
				draft && h( 'span', { className: 'snn-seo-chip is-new' }, __( 'Not saved', 'snn' ) ),
				! draft && row.hidden && h( 'span', { className: 'snn-seo-chip' }, __( 'Hidden', 'snn' ) ),
				! draft && ! row.hidden && ! row.own.description && h( 'span', { className: 'snn-seo-chip' }, __( 'Automatic', 'snn' ) ) ),
			open && h( 'div', { className: 'snn-seo-row-body' },
				h( Result, { url: row.view, title, text } ),
				h( Field, { label: __( 'Title', 'snn' ), value: own.title, onChange: ( v ) => change( 'title', v ), placeholder: row.own.title ? '' : row.title, tags: row.kind === 'term' ? TERM_TAGS : POST_TAGS, note: h( Meter, { text: title, max: 60 } ) } ),
				h( Field, { label: __( 'Description', 'snn' ), area: true, value: own.description, onChange: ( v ) => change( 'description', v ), placeholder: row.own.description ? '' : row.desc, note: h( Meter, { text, max: 160 } ) } ),
				h( Toggle, { on: ! own.noindex, onChange: ( v ) => change( 'noindex', ! v ), label: __( 'Show in search results', 'snn' ) } ),
				error && h( Message, { kind: 'error' }, error ),
				h( 'div', { className: 'snn-seo-bar', style: { margin: '14px 0 0' } },
					h( Button, { primary: true, disabled: ! draft || !! busy, onClick: save }, busy === 'save' ? __( 'Saving…', 'snn' ) : __( 'Save', 'snn' ) ),
					D.ai && h( Button, { disabled: !! busy, onClick: write }, busy === 'ai' ? __( 'Writing…', 'snn' ) : __( 'Write with AI', 'snn' ) ),
					h( 'span', { className: 'is-wide' } ), row.edit && h( 'a', { href: row.edit }, __( 'Edit page', 'snn' ) ) ) ) );
	}

	function Pages( { filter: first } ) {
		const [ of, setOf ] = useState( ( D.types.find( ( t ) => t.name === 'page' ) || D.types[ 0 ] ).name );
		const [ filter, setFilter ] = useState( first || '' );
		const [ search, setSearch ] = useState( '' );
		const [ page, setPage ] = useState( 1 );
		const [ data, setData ] = useState( null );
		const [ drafts, setDrafts ] = useState( {} );
		const [ run, setRun ] = useState( null );
		const [ error, setError ] = useState( '' );
		const stop = useRef( false );
		const load = () => api( 'pages?' + new URLSearchParams( { of, filter, search, page } ) ).then( setData, ( e ) => setError( e.message ) );
		useEffect( () => {
			const t = setTimeout( load, search ? 300 : 0 );
			return () => clearTimeout( t );
		}, [ of, filter, search, page ] );
		useEffect( () => () => { stop.current = true; }, [] );
		const key = ( r ) => r.kind + r.id;
		const put = ( r, d ) => setDrafts( ( all ) => { const n = { ...all }; if ( d ) { n[ key( r ) ] = d; } else { delete n[ key( r ) ]; } return n; } );
		const saved = ( r ) => { put( r, null ); setData( ( d ) => ( { ...d, rows: d.rows.map( ( x ) => ( key( x ) === key( r ) ? r : x ) ) } ) ); };
		const missing = data ? data.rows.filter( ( r ) => ! r.own.description && ! r.hidden && ! drafts[ key( r ) ] ) : [];
		const open = data ? data.rows.filter( ( r ) => drafts[ key( r ) ] ) : [];
		const each = async ( list, word, fn ) => {
			stop.current = false;
			setError( '' );
			try {
				for ( let i = 0; i < list.length && ! stop.current; i++ ) {
					setRun( [ word, i, list.length ] );
					await fn( list[ i ] );
				}
			} catch ( e ) {
				setError( e.message );
			}
			setRun( null );
		};
		const pick = ( fn ) => ( e ) => { fn( e.target.value ); setPage( 1 ); };
		return h( Fragment, null,
			h( 'div', { className: 'snn-seo-bar' },
				h( 'select', { 'aria-label': __( 'Kind of page', 'snn' ), value: of, onChange: pick( setOf ) }, D.types.concat( D.taxes ).map( ( t ) => h( 'option', { key: t.name, value: t.name }, t.label ) ) ),
				h( 'select', { 'aria-label': __( 'Filter', 'snn' ), value: filter, onChange: pick( setFilter ) }, h( 'option', { value: '' }, __( 'All', 'snn' ) ), h( 'option', { value: 'no_desc' }, __( 'Without own description', 'snn' ) ), h( 'option', { value: 'hidden' }, __( 'Hidden', 'snn' ) ) ),
				h( 'input', { type: 'search', className: 'is-wide', placeholder: __( 'Search', 'snn' ), 'aria-label': __( 'Search', 'snn' ), value: search, onChange: pick( setSearch ) } ),
				D.ai && missing.length > 0 && ! run && h( Button, { onClick: () => each( missing, __( 'Writing', 'snn' ), async ( r ) => { const t = await api( 'write', { kind: r.kind, id: r.id } ); put( r, r.own.title ? { description: t.description } : t ); } ) }, sprintf( _n( 'Write %d with AI', 'Write %d with AI', missing.length, 'snn' ), missing.length ) ),
				open.length > 0 && ! run && h( Button, { primary: true, onClick: () => each( open, __( 'Saving', 'snn' ), async ( r ) => saved( await api( 'save', { kind: r.kind, id: r.id, fields: { ...r.own, ...drafts[ key( r ) ] } } ) ) ) }, sprintf( _n( 'Save %d', 'Save %d', open.length, 'snn' ), open.length ) ),
				run && h( Fragment, null, h( 'span', { role: 'status' }, run[ 0 ] + ' ' + ( run[ 1 ] + 1 ) + ' / ' + run[ 2 ] ), h( Button, { onClick: () => { stop.current = true; } }, __( 'Stop', 'snn' ) ) ) ),
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			! data ? h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) )
				: data.rows.length === 0 ? h( Card, null, h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'No pages here.', 'snn' ) ) )
					: h( 'div', { className: 'snn-seo-rows', style: { background: '#fff' } }, data.rows.map( ( r ) => h( PageRow, { key: key( r ), row: r, draft: drafts[ key( r ) ], setDraft: ( d ) => put( r, d ), onSaved: saved } ) ) ),
			data && data.pages > 1 && h( 'div', { className: 'snn-seo-bar', style: { marginTop: 14 } }, h( Button, { disabled: page < 2, onClick: () => setPage( page - 1 ) }, __( 'Back', 'snn' ) ), h( 'span', null, page + ' / ' + data.pages ), h( Button, { disabled: page >= data.pages, onClick: () => setPage( page + 1 ) }, __( 'Next', 'snn' ) ) )
		);
	}

	/* Texts: the templates */

	function TemplateRow( { item, set, change, archive } ) {
		const [ open, setOpen ] = useState( false );
		const put = ( key ) => ( v ) => change( { ...set, [ key ]: v } );
		const tags = archive === undefined ? TERM_TAGS : POST_TAGS;
		return h( 'div', { className: 'snn-seo-row' },
			h( 'div', { className: 'snn-seo-row-head' },
				h( 'button', { type: 'button', className: 'snn-seo-row-open', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, h( 'b', null, item.label ), h( 'span', null, example( set.title, item.sample ) ) ),
				h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: set.index, onChange: ( e ) => put( 'index' )( e.target.checked ), 'aria-label': sprintf( __( 'Show %s in search results', 'snn' ), item.label ), title: __( 'Show in search results', 'snn' ) } ) ),
			open && h( 'div', { className: 'snn-seo-row-body' },
				h( Field, { label: __( 'Title', 'snn' ), value: set.title, onChange: put( 'title' ), tags } ),
				h( Field, { label: __( 'Description', 'snn' ), value: set.desc, onChange: put( 'desc' ), tags, note: cut( example( set.desc, item.sample ), 160 ) } ),
				!! archive && h( 'div', { className: 'snn-seo-two' },
					h( Field, { label: __( 'Title of the list page', 'snn' ), value: set.archive_title, onChange: put( 'archive_title' ), tags: LIST_TAGS } ),
					h( Field, { label: __( 'Description of the list page', 'snn' ), value: set.archive_desc, onChange: put( 'archive_desc' ), tags: LIST_TAGS } ) ),
				archive !== undefined && h( Field, { label: __( 'Kind of page', 'snn' ), value: set.schema, onChange: put( 'schema' ), options: [ [ 'WebPage', __( 'Page', 'snn' ) ], [ 'Article', __( 'Article', 'snn' ) ], [ 'BlogPosting', __( 'Blog post', 'snn' ) ], [ 'NewsArticle', __( 'News article', 'snn' ) ] ], note: __( 'Tells search engines what it is. Articles also name their author and dates.', 'snn' ) } ),
				set.index && h( Toggle, { on: set.sitemap, onChange: put( 'sitemap' ), label: __( 'List in the sitemap', 'snn' ) } ) ) );
	}

	function Texts( { s, set } ) {
		const row = ( group ) => ( name, value ) => set( { [ group ]: { ...s[ group ], [ name ]: value } } );
		return h( Fragment, null,
			h( Card, { title: __( 'Home page', 'snn' ) },
				D.front ? h( 'p', { style: { margin: 0 } }, __( 'Your home page is a page of its own.', 'snn' ), ' ', h( 'a', { href: D.front }, __( 'Edit its title and description there', 'snn' ) ) )
					: h( Fragment, null, h( Result, { title: example( s.home_title ), text: example( s.home_desc ) } ),
						h( Field, { label: __( 'Title', 'snn' ), value: s.home_title, onChange: ( v ) => set( { home_title: v } ), tags: SITE_TAGS } ),
						h( Field, { label: __( 'Description', 'snn' ), value: s.home_desc, onChange: ( v ) => set( { home_desc: v } ), tags: SITE_TAGS } ) ) ),
			h( Card, { title: __( 'Content', 'snn' ), text: __( 'How titles are built when a page has none of its own. The switch shows or hides the whole kind in search results.', 'snn' ) },
				h( 'div', { className: 'snn-seo-rows' }, D.types.map( ( t ) => h( TemplateRow, { key: t.name, item: t, archive: t.archive, set: { ...t.set, ...s.types[ t.name ] }, change: ( v ) => row( 'types' )( t.name, v ) } ) ) ) ),
			D.taxes.length > 0 && h( Card, { title: __( 'Categories and tags', 'snn' ), text: __( 'Empty ones are always hidden.', 'snn' ) },
				h( 'div', { className: 'snn-seo-rows' }, D.taxes.map( ( t ) => h( TemplateRow, { key: t.name, item: t, set: { ...t.set, ...s.taxes[ t.name ] }, change: ( v ) => row( 'taxes' )( t.name, v ) } ) ) ) ),
			h( Card, { title: __( 'Picture for shared links', 'snn' ), text: __( 'Used when a page has no picture of its own. Best at 1200 × 630 pixels.', 'snn' ) },
				h( Picture, { id: s.image, onChange: ( v ) => set( { image: v } ) } ) ),
			h( Card, { title: __( 'Other pages', 'snn' ) },
				h( Toggle, { on: s.author_index, onChange: ( v ) => set( { author_index: v } ), label: __( 'Show author pages in search results', 'snn' ) } ),
				h( Toggle, { on: s.date_index, onChange: ( v ) => set( { date_index: v } ), label: __( 'Show date archives in search results', 'snn' ), note: __( 'They repeat the blog, so most sites hide them.', 'snn' ) } ),
				h( 'details', { style: { marginTop: 12 } }, h( 'summary', null, __( 'Their titles', 'snn' ) ),
					h( Field, { label: __( 'Author', 'snn' ), value: s.author_title, onChange: ( v ) => set( { author_title: v } ), tags: [ [ 'author_name', __( 'Name', 'snn' ) ], ...SITE_TAGS ] } ),
					h( Field, { label: __( 'Date archive', 'snn' ), value: s.date_title, onChange: ( v ) => set( { date_title: v } ), tags: [ [ 'date', __( 'Date', 'snn' ) ], ...SITE_TAGS ] } ),
					h( Field, { label: __( 'Search', 'snn' ), value: s.search_title, onChange: ( v ) => set( { search_title: v } ), tags: [ [ 'search_query', __( 'Search words', 'snn' ) ], ...SITE_TAGS ] } ),
					h( Field, { label: __( 'Page not found', 'snn' ), value: s.notfound_title, onChange: ( v ) => set( { notfound_title: v } ), tags: SITE_TAGS } ),
					h( Field, { label: __( 'First breadcrumb', 'snn' ), value: s.breadcrumbs_home, onChange: ( v ) => set( { breadcrumbs_home: v } ), placeholder: __( 'Home', 'snn' ), note: __( 'Show breadcrumbs anywhere with the tag {breadcrumbs} in a text block.', 'snn' ) } ) ) )
		);
	}

	/* Business */

	function Business( { s, set } ) {
		const b = s.business;
		const put = ( key ) => ( v ) => set( { business: { ...b, [ key ]: v } } );
		const [ seen, setSeen ] = useState( null );
		useEffect( () => {
			const t = setTimeout( () => api( 'business', { business: b } ).then( setSeen, () => {} ), 400 );
			return () => clearTimeout( t );
		}, [ b ] );
		const field = ( key, label, extra ) => h( Field, { key, label, value: b[ key ], onChange: put( key ), ...extra } );
		return h( Fragment, null,
			h( Card, { title: __( 'Who is behind this website?', 'snn' ), text: __( 'Search engines use this for the business box, the logo and the name next to results.', 'snn' ) },
				h( Field, { label: __( 'It belongs to', 'snn' ), value: b.kind, onChange: put( 'kind' ), options: [ [ 'local', __( 'A business people can visit', 'snn' ) ], [ 'organization', __( 'A company or organisation', 'snn' ) ], [ 'person', __( 'A person', 'snn' ) ] ] } ),
				h( 'div', { className: 'snn-seo-two' }, field( 'name', __( 'Name', 'snn' ), { placeholder: D.site.site_title } ), b.kind === 'local' && field( 'type', __( 'Kind of business', 'snn' ), { options: Object.entries( D.local ) } ) ),
				h( 'div', { className: 'snn-seo-field' }, h( 'span', { className: 'snn-seo-label' }, b.kind === 'person' ? __( 'Photo', 'snn' ) : __( 'Logo', 'snn' ) ), h( Picture, { id: b.logo, logo: true, onChange: put( 'logo' ) } ) ) ),
			b.kind !== 'person' && h( Card, { title: __( 'Address', 'snn' ) },
				field( 'street', __( 'Street and number', 'snn' ) ),
				h( 'div', { className: 'snn-seo-two' }, field( 'postcode', __( 'Postcode', 'snn' ) ), field( 'city', __( 'City', 'snn' ) ), field( 'region', __( 'State or region', 'snn' ) ), field( 'country', __( 'Country code', 'snn' ), { placeholder: 'DE', maxLength: 2 } ) ) ),
			h( Card, { title: __( 'Contact', 'snn' ) },
				h( 'div', { className: 'snn-seo-two' }, field( 'phone', __( 'Phone', 'snn' ), { placeholder: '+49 30 1234567' } ), field( 'email', __( 'Email', 'snn' ) ) ),
				b.kind === 'local' && h( 'div', { className: 'snn-seo-two' }, field( 'hours', __( 'Opening hours', 'snn' ), { placeholder: 'Mo-Fr 08:00-18:00, Sa 09:00-13:00', wrong: seen && seen.wrong.length ? sprintf( __( 'Not understood: %s', 'snn' ), seen.wrong.join( ', ' ) ) : '' } ), field( 'price', __( 'Price level', 'snn' ), { placeholder: '€€' } ) ),
				h( Field, { label: __( 'Profiles', 'snn' ), area: true, value: Array.isArray( b.profiles ) ? b.profiles.join( '\n' ) : b.profiles, onChange: put( 'profiles' ), placeholder: 'https://www.instagram.com/…', note: __( 'One address per line: Instagram, LinkedIn, Google Maps.', 'snn' ) } ),
				h( Field, { label: __( 'Account on X', 'snn' ), value: s.twitter, onChange: ( v ) => set( { twitter: v } ), placeholder: '@name' } ) ),
			seen && h( 'details', null, h( 'summary', null, __( 'What search engines read', 'snn' ) ), h( 'pre', null, JSON.stringify( seen.data, null, 2 ) ) )
		);
	}

	/* Search engines */

	function Engines( { s, set, saved } ) {
		const [ robots, setRobots ] = useState( '' );
		const [ own, setOwn ] = useState( '' !== s.robots_own );
		useEffect( () => { api( 'robots' ).then( ( r ) => setRobots( r.text ), () => {} ); }, [ saved ] );
		const verify = ( key, label ) => h( Field, { key, label, value: s.verify[ key ], onChange: ( v ) => set( { verify: { ...s.verify, [ key ]: v } } ) } );
		return h( Fragment, null,
			h( Card, { title: __( 'Be found', 'snn' ) },
				h( Toggle, { on: s.sitemap, onChange: ( v ) => set( { sitemap: v } ), label: __( 'Sitemap', 'snn' ), note: __( 'The list of pages for search engines. Hidden pages are left out.', 'snn' ) }, s.sitemap && h( 'a', { href: D.sitemap, target: '_blank', rel: 'noreferrer' }, D.sitemap ) ),
				h( Toggle, { on: s.indexnow, onChange: ( v ) => set( { indexnow: v } ), label: __( 'Report changes at once (IndexNow)', 'snn' ), note: __( 'Sends the address of a changed page to Bing, Yandex and others. Google does not take part.', 'snn' ) } ) ),
			h( Card, { title: __( 'AI services', 'snn' ) },
				h( Toggle, { on: s.bots_search, onChange: ( v ) => set( { bots_search: v } ), label: __( 'AI search may read the site', 'snn' ), note: __( 'ChatGPT, Claude and Perplexity can answer with a link to you.', 'snn' ) } ),
				h( Toggle, { on: s.bots_train, onChange: ( v ) => set( { bots_train: v } ), label: __( 'AI models may learn from the site', 'snn' ), note: __( 'Off asks GPTBot, ClaudeBot, Google-Extended and others to stay away. It does not change Google Search.', 'snn' ) } ),
				h( Toggle, { on: s.llms, onChange: ( v ) => set( { llms: v } ), label: 'llms.txt', note: __( 'A list of your pages for AI tools that look for it. Google Search ignores it.', 'snn' ) }, s.llms && h( 'a', { href: D.llms, target: '_blank', rel: 'noreferrer' }, D.llms ) ),
				s.llms && h( 'details', null, h( 'summary', null, __( 'Write my own llms.txt', 'snn' ) ), h( Field, { label: __( 'Text', 'snn' ), area: true, rows: 8, value: s.llms_own, onChange: ( v ) => set( { llms_own: v } ), note: __( 'Empty: the list is made from your pages.', 'snn' ) } ) ) ),
			h( Card, { title: __( 'Prove that the site is yours', 'snn' ), text: __( 'Paste the code or the whole meta tag from the webmaster tools.', 'snn' ) },
				h( 'div', { className: 'snn-seo-two' }, verify( 'google', 'Google Search Console' ), verify( 'bing', 'Bing Webmaster Tools' ), verify( 'pinterest', 'Pinterest' ), verify( 'yandex', 'Yandex' ) ) ),
			h( Card, { title: 'robots.txt' },
				D.folder && h( 'p', { className: 'snn-seo-soft', style: { marginTop: 0 } }, __( 'This site is in a folder. Crawlers read robots.txt only from the main address of the domain, so copy the text there.', 'snn' ) ),
				own ? h( Field, { label: __( 'My own file', 'snn' ), area: true, rows: 10, value: s.robots_own, onChange: ( v ) => set( { robots_own: v } ), note: __( 'Replaces everything, the switches above included.', 'snn' ) } ) : h( 'pre', null, robots ),
				h( 'p', { style: { margin: '10px 0 0' } }, h( Button, { link: true, onClick: () => { set( { robots_own: own ? '' : robots } ); setOwn( ! own ); } }, own ? __( 'Back to the automatic file', 'snn' ) : __( 'Write my own', 'snn' ) ) ) )
		);
	}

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

	function Redirects( { s, set } ) {
		const [ data, setData ] = useState( null );
		const blank = { id: 0, from: '', to: '', code: 301 };
		const [ form, setForm ] = useState( blank );
		const [ error, setError ] = useState( '' );
		const [ note, setNote ] = useState( '' );
		const [ find, setFind ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const file = useRef();
		const top = useRef();
		useEffect( () => { api( 'redirects' ).then( setData, ( e ) => setError( e.message ) ); }, [] );
		const act = ( body, then ) => {
			setBusy( true );
			setError( '' );
			setNote( '' );
			return api( 'redirects', body ).then( ( d ) => { setData( d ); if ( then ) { then( d ); } }, ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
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
			note && h( Message, { kind: 'good', onClose: () => setNote( '' ) }, note ),
			D.redirects && h( Card, { title: form.id ? __( 'Change redirect', 'snn' ) : __( 'New redirect', 'snn' ) },
				h( 'form', { className: 'snn-seo-new', onSubmit: save, ref: top, style: { marginTop: 12 } },
					h( Field, { label: __( 'Old address', 'snn' ), value: form.from, onChange: ( v ) => setForm( { ...form, from: v } ), placeholder: '/old-page/', required: true } ),
					form.code !== 410 ? h( Field, { label: __( 'New address', 'snn' ), value: form.to, onChange: ( v ) => setForm( { ...form, to: v } ), placeholder: '/new-page/', required: true } ) : h( 'span', { className: 'snn-seo-soft' }, __( 'Tells search engines to forget the page.', 'snn' ) ),
					h( Field, { label: __( 'Kind', 'snn' ), value: form.code, onChange: ( v ) => setForm( { ...form, code: parseInt( v, 10 ) } ), options: CODES } ),
					h( 'div', null, h( 'button', { type: 'submit', className: 'button button-primary', disabled: busy }, form.id ? __( 'Save', 'snn' ) : __( 'Add', 'snn' ) ), form.id > 0 && h( Fragment, null, ' ', h( Button, { link: true, onClick: () => setForm( blank ) }, __( 'Cancel', 'snn' ) ) ) ) ),
				error && h( 'div', { style: { marginTop: 12 } }, h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ) ),
				h( 'p', { className: 'snn-seo-soft', style: { margin: '12px 0 0' } }, __( '/old/* moves everything below /old/. An address that starts with ~ is a pattern, for example ~^/news/(\\d+) to /blog/$1.', 'snn' ) ) ),
			D.missing && h( Card, { title: __( 'Not found', 'snn' ), text: __( 'Addresses visitors asked for that do not exist. Only counted: no IP addresses are stored.', 'snn' ) },
				data.missing.length === 0 ? h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, s.log_404 ? __( 'None so far.', 'snn' ) : __( 'Counting is off.', 'snn' ) )
					: h( Fragment, null, h( 'div', { className: 'snn-seo-wrap-table' }, h( 'table', { className: 'snn-seo-table' },
						h( 'thead', null, h( 'tr', null, h( 'th', null, __( 'Address', 'snn' ) ), h( 'th', null, __( 'Visits', 'snn' ) ), h( 'th', null, __( 'Probably meant', 'snn' ) ), h( 'th', null ) ) ),
						h( 'tbody', null, data.missing.map( ( m ) => h( 'tr', { key: m.path }, h( 'td', null, m.path, h( 'em', null, [ m.last, m.referrer && sprintf( __( 'from %s', 'snn' ), m.referrer ) ].filter( Boolean ).join( ' · ' ) ) ), h( 'td', { className: 'is-number' }, m.hits ), h( 'td', null, m.suggest || '—' ),
							h( 'td', null, D.redirects && h( Button, { disabled: busy, onClick: () => fill( { from: m.path, to: m.suggest } ) }, __( 'Redirect', 'snn' ) ), ' ', h( Button, { link: true, disabled: busy, onClick: () => act( { do: 'forget', path: m.path } ) }, __( 'Remove', 'snn' ) ) ) ) ) ) ) ),
					h( 'p', { style: { margin: '10px 0 0' } }, h( Button, { link: true, danger: true, onClick: () => window.confirm( __( 'Empty this list?', 'snn' ) ) && act( { do: 'clear' } ) }, __( 'Empty the list', 'snn' ) ) ) ) ),
			D.redirects && h( Card, { title: __( 'Redirects', 'snn' ) },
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
				D.redirects && h( Toggle, { on: s.auto_redirect, onChange: ( v ) => set( { auto_redirect: v } ), label: __( 'Redirect the old address when a page gets a new one', 'snn' ) } ),
				D.missing && h( Toggle, { on: s.log_404, onChange: ( v ) => set( { log_404: v } ), label: __( 'Count addresses that are not found', 'snn' ) } ) )
		);
	}

	/* Tools */

	function Tools( { s, set, replace } ) {
		const [ busy, setBusy ] = useState( '' );
		const [ note, setNote ] = useState( null );
		const file = useRef();
		const imports = Object.entries( D.imports );
		const take = ( key ) => {
			setBusy( key );
			api( 'import', { source: key } ).then( ( r ) => setNote( [ 'good', sprintf( __( 'Taken over: %1$d pages, %2$d categories or tags, %3$d redirects.', 'snn' ), r.posts, r.terms, r.redirects ) ] ), ( e ) => setNote( [ 'error', e.message ] ) ).then( () => setBusy( '' ) );
		};
		const download = () => {
			const a = document.createElement( 'a' );
			a.href = URL.createObjectURL( new Blob( [ JSON.stringify( s, null, 2 ) ], { type: 'application/json' } ) );
			a.download = 'snn-seo-settings.json';
			a.click();
			URL.revokeObjectURL( a.href );
		};
		const read = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			if ( f ) {
				f.text().then( ( t ) => { const v = JSON.parse( t ); if ( ! v || typeof v !== 'object' || ! v.home_title ) { throw new Error(); } set( v ); setNote( [ 'good', __( 'Read. Look at the tabs, then save.', 'snn' ) ] ); } ).catch( () => setNote( [ 'error', __( 'This is not a file with SEO settings.', 'snn' ) ] ) );
			}
		};
		return h( Fragment, null,
			note && h( Message, { kind: note[ 0 ], onClose: () => setNote( null ) }, note[ 1 ] ),
			h( Card, { title: __( 'From another SEO plugin', 'snn' ), text: imports.length ? __( 'Titles, descriptions, hidden pages and redirects. Values you already have here stay, and the data of the plugin is not touched.', 'snn' ) : __( 'No data of Yoast SEO, Rank Math or SEOPress was found.', 'snn' ) },
				imports.map( ( [ key, i ] ) => h( 'p', { key, style: { margin: '0 0 8px' } }, h( Button, { disabled: !! busy, onClick: () => take( key ) }, busy === key ? __( 'Working…', 'snn' ) : sprintf( __( 'Take over from %1$s (%2$d pages)', 'snn' ), i.name, i.count ) ) ) ) ),
			h( Card, { title: __( 'AI', 'snn' ) },
				! D.aiReady ? h( 'p', { style: { margin: 0 } }, __( 'AI can write titles and descriptions.', 'snn' ), ' ', h( 'a', { href: D.aiUrl }, __( 'Switch it on in AI Settings', 'snn' ) ) )
					: h( Fragment, null, h( Toggle, { on: s.ai, onChange: ( v ) => set( { ai: v } ), label: __( 'AI may write titles and descriptions', 'snn' ), note: __( 'Always as a suggestion that you save yourself.', 'snn' ) } ),
						s.ai && h( Field, { label: __( 'Notes for the AI', 'snn' ), area: true, value: s.ai_notes, onChange: ( v ) => set( { ai_notes: v } ), placeholder: __( 'For example: we say "du". Mention Berlin when it fits.', 'snn' ) } ) ) ),
			h( Card, { title: __( 'Privacy', 'snn' ) }, h( Toggle, { on: s.hide_author, onChange: ( v ) => set( { hide_author: v } ), label: __( 'Hide author names in link previews', 'snn' ), note: __( 'Discord, Slack and Telegram then show the name of the website.', 'snn' ) } ) ),
			h( Card, { title: __( 'Settings', 'snn' ) },
				h( 'div', { className: 'snn-seo-bar', style: { margin: '10px 0 0' } },
					h( Button, { onClick: download }, __( 'Download', 'snn' ) ), h( 'input', { type: 'file', accept: '.json', ref: file, hidden: true, onChange: read } ), h( Button, { onClick: () => file.current.click() }, __( 'Load a file', 'snn' ) ), h( 'span', { className: 'is-wide' } ),
					h( Button, { link: true, onClick: () => api( 'settings', { settings: { enabled: false } } ).then( replace ) }, __( 'Switch SEO off', 'snn' ) ),
					h( Button, { link: true, danger: true, onClick: () => window.confirm( __( 'Reset all SEO settings? Titles and descriptions of single pages stay.', 'snn' ) ) && api( 'reset', {} ).then( replace ) }, __( 'Reset', 'snn' ) ) ) )
		);
	}

	/* The screen */

	function App() {
		const [ saved, setSaved ] = useState( D.settings );
		const [ s, setS ] = useState( D.settings );
		const [ error, setError ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ filter, setFilter ] = useState( '' );
		const seo = D.seo && saved.enabled;
		const tabs = [
			seo && [ 'overview', __( 'Overview', 'snn' ) ],
			seo && [ 'pages', __( 'Pages', 'snn' ) ],
			seo && [ 'texts', __( 'Titles', 'snn' ) ],
			seo && [ 'business', __( 'Business', 'snn' ) ],
			seo && [ 'engines', __( 'Search engines', 'snn' ) ],
			( D.redirects || D.missing ) && [ 'redirects', __( 'Redirects', 'snn' ) ],
			seo && [ 'tools', __( 'Tools', 'snn' ) ],
		].filter( Boolean );
		const read = () => window.location.hash.slice( 1 );
		const [ tab, setTab ] = useState( read );
		useEffect( () => { const f = () => setTab( read() ); window.addEventListener( 'hashchange', f ); return () => window.removeEventListener( 'hashchange', f ); }, [] );
		const bar = useRef();
		const dirty = JSON.stringify( s ) !== JSON.stringify( saved );
		useEffect( () => {
			const f = ( e ) => { if ( dirty ) { e.preventDefault(); e.returnValue = ''; } };
			window.addEventListener( 'beforeunload', f );
			return () => window.removeEventListener( 'beforeunload', f );
		}, [ dirty ] );
		const go = ( to, f ) => { setFilter( f || '' ); window.location.hash = to; setTab( to ); window.scrollTo( 0, 0 ); };
		const replace = ( next ) => { setSaved( next ); setS( next ); };
		const save = ( patch ) => {
			setBusy( true );
			setError( '' );
			return api( 'settings', { settings: { ...s, ...patch } } ).then( replace, ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const set = ( patch ) => setS( ( old ) => ( { ...old, ...patch } ) );
		const start = D.seo && ! saved.enabled;
		const now = tabs.find( ( t ) => t[ 0 ] === tab ) ? tab : start ? '' : ( tabs[ 0 ] || [ '' ] )[ 0 ];
		useEffect( () => {
			const el = bar.current && bar.current.querySelector( '[aria-selected="true"]' );
			if ( el ) { bar.current.scrollLeft = el.offsetLeft - ( bar.current.clientWidth - el.offsetWidth ) / 2; }
		}, [ now ] );
		const key = ( e ) => {
			const i = tabs.findIndex( ( t ) => t[ 0 ] === now ) + ( { ArrowRight: 1, ArrowLeft: -1 }[ e.key ] || 0 );
			if ( tabs[ i ] && tabs[ i ][ 0 ] !== now ) { go( tabs[ i ][ 0 ] ); e.currentTarget.children[ i ].focus(); }
		};
		const screens = {
			overview: () => h( Overview, { go } ),
			pages: () => h( Pages, { filter } ),
			texts: () => h( Texts, { s, set } ),
			business: () => h( Business, { s, set } ),
			engines: () => h( Engines, { s, set, saved } ),
			redirects: () => h( Redirects, { s, set } ),
			tools: () => h( Tools, { s, set, replace } ),
		};
		return h( Fragment, null,
			h( 'h1', { className: 'wp-heading-inline' }, __( 'SEO', 'snn' ) ),
			D.other && h( Message, { kind: 'error' }, sprintf( __( '%s is active and prints the same tags, so this part rests. Take over its data under Tools, then deactivate it.', 'snn' ), D.other ) ),
			tabs.length > 1 || ( tabs.length === 1 && start ) ? h( 'div', { className: 'snn-seo-tabs', ref: bar, role: 'tablist', onKeyDown: key }, start && h( 'button', { type: 'button', role: 'tab', 'aria-selected': now === '', onClick: () => go( '' ) }, __( 'Start', 'snn' ) ), tabs.map( ( t ) => h( 'button', { key: t[ 0 ], type: 'button', role: 'tab', 'aria-selected': now === t[ 0 ], tabIndex: now === t[ 0 ] ? 0 : -1, onClick: () => go( t[ 0 ] ) }, t[ 1 ] ) ) ) : null,
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			now === '' && start && h( 'section', { className: 'snn-seo-card snn-seo-start' }, h( 'h2', null, __( 'Help people find this website', 'snn' ) ), h( 'p', null, __( 'Titles, descriptions, a sitemap, share pictures and structured data. It works right away; you can refine everything later.', 'snn' ) ), h( 'p', { style: { marginTop: 24 } }, h( Button, { primary: true, className: 'button button-primary button-hero', disabled: busy, onClick: () => save( { enabled: true } ).then( () => go( 'overview' ) ) }, __( 'Switch SEO on', 'snn' ) ) ) ),
			now !== '' && h( 'div', { key: now, role: 'tabpanel' }, screens[ now ]() ),
			dirty && h( 'div', { className: 'snn-seo-save', role: 'status' }, h( 'span', null, __( 'Not saved yet', 'snn' ) ), h( Button, { disabled: busy, onClick: () => setS( saved ) }, __( 'Discard', 'snn' ) ), h( Button, { primary: true, disabled: busy, onClick: () => save( {} ) }, busy ? __( 'Saving…', 'snn' ) : __( 'Save', 'snn' ) ) )
		);
	}

	const root = document.getElementById( 'snn-seo' );
	if ( root ) {
		wp.element.createRoot( root ).render( h( App ) );
	}
} )( window.wp );

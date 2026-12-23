/**
 * The SEO panel. In the block editor its values are post meta (_snn_seo_*), so they are saved, undone and restored with
 * the page. In the classic editor and on categories it writes hidden fields that the form saves. The preview and the
 * checks come from the server and use the text as it stands on the screen.
 */
( function ( wp ) {
	const D = window.snnSeoEditor;
	const S = window.snnSeoShared;
	const Sidebar = wp.editor && wp.editor.PluginSidebar;
	if ( ! D.form && ( ! Sidebar || ! wp.plugins ) ) {
		return;
	}
	const { createElement: h, Fragment, useState, useEffect, useRef } = wp.element;
	const { TabPanel, TextControl, TextareaControl, ToggleControl, SelectControl, Button, Notice, Spinner } = wp.components;
	const { __, _n, sprintf } = wp.i18n;
	const api = ( path, data ) => wp.apiFetch( { path: '/snn/v1/seo/' + path, method: 'POST', data } );
	const K = '_snn_seo_';
	const FIELDS = [ 'title', 'description', 'noindex', 'nofollow', 'canonical', 'social_title', 'social_description', 'social_image', 'type', 'data' ];

	const icon = h( 'svg', { width: 24, height: 24, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, strokeLinecap: 'round', 'aria-hidden': true }, h( 'circle', { cx: 10.5, cy: 10.5, r: 5.75 } ), h( 'path', { d: 'M15 15l4.5 4.5' } ) );

	const Meter = ( { now, max, unit } ) => h( 'div', { className: 'snn-seo-meter' + ( now > max ? ' is-long' : '' ) }, h( 'i', { style: { width: Math.min( 100, ( now / max ) * 100 ) + '%' } } ), h( 'span', null, sprintf( unit, now, max ) ) );

	/* Where the values live: the block editor's store, or a form. Both give the same object. */

	function useBlocks() {
		const post = wp.data.useSelect( ( select ) => {
			const e = select( 'core/editor' );
			return { id: e.getCurrentPostId(), title: e.getEditedPostAttribute( 'title' ), excerpt: e.getEditedPostAttribute( 'excerpt' ), featured: e.getEditedPostAttribute( 'featured_media' ), meta: e.getEditedPostAttribute( 'meta' ) || {}, blocks: select( 'core/block-editor' ).getBlocks() };
		}, [] );
		const { editPost } = wp.data.useDispatch( 'core/editor' );
		return {
			...post,
			kind: 'post',
			get: ( name ) => post.meta[ K + name ],
			put: ( values ) => editPost( { meta: Object.fromEntries( Object.entries( values ).map( ( [ k, v ] ) => [ K + k, v ] ) ) } ),
			text: () => wp.data.select( 'core/editor' ).getEditedPostContent(),
			change: post.blocks,
		};
	}

	const read = ( id ) => ( document.getElementById( id ) || {} ).value;
	const written = () => {
		const mce = window.tinymce && window.tinymce.get( 'content' );
		return mce && ! mce.isHidden() ? mce.getContent() : read( 'content' ) || '';
	};
	function useForm() {
		const [ values, setValues ] = useState( D.form.values );
		const [ turn, setTurn ] = useState( 0 );
		useEffect( () => {
			let timer;
			const again = () => { clearTimeout( timer ); timer = setTimeout( () => setTurn( ( n ) => n + 1 ), 400 ); };
			const names = [ 'title', 'name', 'content', 'excerpt', 'description' ];
			const typed = ( e ) => names.includes( e.target.id ) && again();
			document.addEventListener( 'input', typed );
			const hook = ( editor ) => editor.id === 'content' && editor.on( 'input change', again );
			if ( window.tinymce ) {
				window.tinymce.editors.forEach( hook );
				window.tinymce.on( 'AddEditor', ( e ) => hook( e.editor ) );
			}
			const box = document.getElementById( 'postimagediv' );
			const watch = box && new MutationObserver( again );
			if ( watch ) { watch.observe( box, { childList: true, subtree: true } ); }
			return () => { document.removeEventListener( 'input', typed ); if ( watch ) { watch.disconnect(); } };
		}, [] );
		const term = D.form.kind === 'term';
		return {
			id: D.form.id,
			kind: D.form.kind,
			title: read( term ? 'name' : 'title' ),
			excerpt: read( term ? 'description' : 'excerpt' ),
			featured: Math.max( 0, parseInt( read( '_thumbnail_id' ), 10 ) || 0 ),
			blocks: [],
			get: ( name ) => values[ name ],
			put: ( v ) => setValues( ( old ) => ( { ...old, ...v } ) ),
			text: () => ( term ? undefined : written() ),
			change: turn,
			hidden: h( Fragment, null, h( 'input', { type: 'hidden', name: 'snn_seo[all]', value: 1 } ), FIELDS.map( ( f ) => h( 'input', { key: f, type: 'hidden', name: 'snn_seo[' + f + ']', value: values[ f ] === true ? 1 : values[ f ] || '' } ) ) ),
		};
	}

	/** The block a problem is about, on the page itself (not inside a component): its clientId, or ''. */
	function culprit( id, blocks ) {
		const flat = [];
		const walk = ( list ) => list.forEach( ( b ) => { flat.push( b ); walk( b.innerBlocks ); } );
		walk( blocks );
		const heads = flat.map( ( b ) => [ b, parseInt( ( ( b.attributes.tagName || '' ).match( /^h([1-6])$/ ) || [] )[ 1 ], 10 ) ] ).filter( ( x ) => x[ 1 ] );
		let hit;
		if ( id === 'h1_many' ) {
			hit = heads.filter( ( x ) => x[ 1 ] === 1 )[ 1 ];
		} else if ( id === 'h1_none' ) {
			hit = heads[ 0 ];
		} else if ( id === 'order' ) {
			hit = heads.find( ( x, i ) => i && x[ 1 ] > heads[ i - 1 ][ 1 ] + 1 );
		} else if ( id === 'alt' ) {
			const media = wp.data.select( 'core' );
			hit = [ flat.find( ( b ) => {
				if ( b.name !== 'snn/image' || b.attributes.altText || b.attributes.altDecorative || b.attributes.imageDynamic ) {
					return false;
				}
				const picture = b.attributes.imageId ? media.getEntityRecord( 'postType', 'attachment', b.attributes.imageId ) : null;
				return ! picture || ! picture.alt_text;
			} ) ];
		}
		return hit && hit[ 0 ] ? hit[ 0 ].clientId : '';
	}

	function TagMenu( { tags, onPick } ) {
		return h( 'select', { className: 'snn-seo-tag', 'aria-label': __( 'Insert a tag', 'snn' ), value: '', onChange: ( e ) => e.target.value && onPick( e.target.value ) }, h( 'option', { value: '' }, __( '+ Tag', 'snn' ) ), tags.map( ( t ) => h( 'option', { key: t[ 0 ], value: '{' + t[ 0 ] + '}' }, t[ 1 ] ) ) );
	}

	/** JSON that is only kept while it can be read. */
	function OwnData( { value, onChange } ) {
		const [ text, setText ] = useState( value || '' );
		const [ bad, setBad ] = useState( false );
		const change = ( v ) => {
			setText( v );
			let good = v.trim() === '';
			try {
				const d = JSON.parse( v );
				good = !! d && typeof d === 'object';
			} catch ( e ) {} // Not finished yet.
			setBad( ! good );
			if ( good ) {
				onChange( v.trim() );
			}
		};
		return h( 'div', null,
			h( 'div', { className: 'snn-seo-label' }, h( 'span', null, __( 'Own data (JSON-LD)', 'snn' ) ), h( 'select', { className: 'snn-seo-tag', 'aria-label': __( 'Insert an example', 'snn' ), value: '', onChange: ( e ) => e.target.value && change( JSON.stringify( S.EXAMPLES[ e.target.value ], null, 2 ) ) }, h( 'option', { value: '' }, __( '+ Example', 'snn' ) ), [ [ 'Event', __( 'Event', 'snn' ) ], [ 'JobPosting', __( 'Job', 'snn' ) ], [ 'Recipe', __( 'Recipe', 'snn' ) ], [ 'VideoObject', __( 'Video', 'snn' ) ] ].map( ( o ) => h( 'option', { key: o[ 0 ], value: o[ 0 ] }, o[ 1 ] ) ) ) ),
			h( TextareaControl, { __nextHasNoMarginBottom: true, className: 'snn-seo-code', label: __( 'Own data (JSON-LD)', 'snn' ), hideLabelFromVision: true, rows: text ? 10 : 3, value: text, onChange: change, help: bad ? __( 'This is not finished JSON yet; the last readable version is kept.', 'snn' ) : __( 'Events, jobs, recipes, videos. Only what visitors can see on the page.', 'snn' ) } ) );
	}

	function Links( { store } ) {
		const [ list, setList ] = useState( null );
		const [ done, setDone ] = useState( '' );
		useEffect( () => { let on = true; api( 'links', { id: store.id, content: store.text() } ).then( ( r ) => on && setList( r ), () => on && setList( [] ) ); return () => { on = false; }; }, [] );
		return list && list.length > 0 && h( 'div', { className: 'snn-seo-links' }, h( 'b', null, __( 'Mentioned here, but not linked', 'snn' ) ), list.map( ( l ) => h( 'div', { key: l.url }, h( 'a', { href: l.url, target: '_blank', rel: 'noreferrer' }, l.title ), h( Button, { variant: 'link', onClick: () => navigator.clipboard.writeText( l.url ).then( () => setDone( l.url ) ) }, done === l.url ? __( 'Copied', 'snn' ) : __( 'Copy address', 'snn' ) ) ) ) );
	}

	function InGoogle( { store } ) {
		const [ r, setR ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const ask = () => { setBusy( true ); api( 'inspect', { id: store.id, kind: store.kind } ).then( setR, ( e ) => setR( { error: e.message } ) ).then( () => setBusy( false ) ); };
		return h( 'div', { className: 'snn-seo-inspect' },
			h( Button, { variant: 'secondary', isBusy: busy, disabled: busy, onClick: ask }, __( 'Ask Google about this page', 'snn' ) ),
			r && ( r.error ? h( Notice, { status: 'error', isDismissible: false }, r.error ) : h( 'p', null, h( 'b', null, r.found ? __( 'In Google', 'snn' ) : __( 'Not in Google', 'snn' ) ), ' · ', r.state, r.crawled && h( Fragment, null, h( 'br' ), sprintf( __( 'Last read: %s', 'snn' ), new Date( r.crawled ).toLocaleDateString() ) ), r.link && h( Fragment, null, h( 'br' ), h( 'a', { href: r.link, target: '_blank', rel: 'noreferrer' }, __( 'Open in Search Console', 'snn' ) ) ) ) ) );
	}

	function Panel( { use } ) {
		const store = use();
		const { get, put } = store;
		const term = store.kind === 'term';
		const set = ( name ) => ( value ) => put( { [ name ]: value } );
		const [ seen, setSeen ] = useState( null );
		const [ wait, setWait ] = useState( true );
		const [ error, setError ] = useState( '' );
		const [ writing, setWriting ] = useState( false );
		const [ phone, setPhone ] = useState( false );
		const [ deep, setDeep ] = useState( false );
		const turn = useRef( 0 );
		const fields = {};
		FIELDS.forEach( ( f ) => { fields[ f ] = get( f ); } );

		useEffect( () => {
			const mine = ++turn.current;
			setWait( true );
			const timer = setTimeout( () => {
				api( 'preview', { id: store.id, kind: store.kind, title: store.title, excerpt: store.excerpt, featured: store.featured, content: store.text(), fields, checks: ! term, deep } ).then(
					( r ) => { if ( mine === turn.current ) { setSeen( r ); setError( '' ); setWait( false ); } },
					( e ) => { if ( mine === turn.current ) { setError( e.message ); setWait( false ); } }
				);
			}, seen && ! deep ? 700 : 0 );
			return () => clearTimeout( timer );
		}, [ store.title, store.excerpt, store.featured, store.change, JSON.stringify( fields ), deep ] );

		if ( ! seen ) {
			return h( 'div', { className: 'snn-seo-panel' }, store.hidden, error ? h( Notice, { status: 'error', isDismissible: false }, error ) : h( Spinner ) );
		}
		const write = () => {
			setWriting( true );
			setError( '' );
			api( 'write', { id: store.id, kind: store.kind, title: store.title, content: store.text() } ).then( ( r ) => put( { title: r.title, description: r.description } ), ( e ) => setError( e.message ) ).then( () => setWriting( false ) );
		};
		const choose = () => {
			const frame = wp.media( { title: __( 'Choose a picture', 'snn' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => set( 'social_image' )( frame.state().get( 'selection' ).first().id ) );
			frame.open();
		};
		const path = ( seen.url || '' ).replace( /^https?:\/\//, '' ).replace( /\/$/, '' ).split( '/' );
		const fixes = seen.report ? seen.report.checks.filter( ( c ) => c.level === 'fix' ).length : 0;
		const field = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
		const tags = term ? S.TERM : S.POST;
		const add = ( name ) => ( tag ) => put( { [ name ]: ( ( get( name ) || '' ) + ' ' + tag ).trim() } );
		const label = ( name, text ) => h( 'div', { className: 'snn-seo-label' }, h( 'span', { 'aria-hidden': true }, text ), h( TagMenu, { tags, onPick: add( name ) } ) );
		const max = phone ? 120 : 160;

		const screens = {
			google: () => h( Fragment, null,
				h( 'div', { className: 'snn-seo-google' + ( phone ? ' is-phone' : '' ) },
					h( 'div', { className: 'snn-seo-google-site' }, D.icon ? h( 'img', { src: D.icon, alt: '' } ) : h( 'b', null, ( D.site[ 0 ] || '' ).toUpperCase() ), h( 'span', null, D.site, h( 'br' ), path.join( ' › ' ) ) ),
					h( 'strong', null, S.cutTitle( seen.title, phone ? 640 : S.WIDTH ) ), h( 'p', null, seen.description ? S.cut( seen.description, max ) : __( 'No description yet: the page has no text.', 'snn' ) ),
					seen.noindex && h( 'em', null, __( 'Hidden: this page is not shown in search results.', 'snn' ) ) ),
				h( 'div', { className: 'snn-seo-buttons' }, h( Button, { size: 'small', isPressed: ! phone, onClick: () => setPhone( false ) }, __( 'Computer', 'snn' ) ), h( Button, { size: 'small', isPressed: phone, onClick: () => setPhone( true ) }, __( 'Phone', 'snn' ) ) ),
				h( 'div', null, label( 'title', __( 'Title', 'snn' ) ), h( TextControl, { ...field, label: __( 'Title', 'snn' ), hideLabelFromVision: true, value: get( 'title' ) || '', placeholder: seen.title, onChange: set( 'title' ) } ) ),
				h( Meter, { now: S.width( seen.title ), max: S.WIDTH, unit: __( '%1$d of about %2$d pixels', 'snn' ) } ),
				h( 'div', null, label( 'description', __( 'Description', 'snn' ) ), h( TextareaControl, { ...field, label: __( 'Description', 'snn' ), hideLabelFromVision: true, rows: 3, value: get( 'description' ) || '', placeholder: seen.description || '', onChange: set( 'description' ) } ) ),
				h( Meter, { now: seen.description.length, max: 160, unit: __( '%1$d of about %2$d characters', 'snn' ) } ),
				h( 'p', { className: 'snn-seo-note' }, __( 'Empty fields are filled from the page.', 'snn' ) ),
				D.ai && h( Button, { variant: 'secondary', isBusy: writing, disabled: writing, onClick: write }, writing ? __( 'Writing…', 'snn' ) : __( 'Write with AI', 'snn' ) )
			),
			social: () => h( Fragment, null,
				h( 'div', { className: 'snn-seo-share' }, seen.image ? h( 'img', { src: seen.image, alt: '' } ) : h( 'div', null, __( 'No picture', 'snn' ) ), h( 'span', null, h( 'small', null, path[ 0 ] ), h( 'b', null, get( 'social_title' ) || seen.title ), S.cut( get( 'social_description' ) || seen.description, 110 ) ) ),
				h( 'div', { className: 'snn-seo-buttons' }, h( Button, { variant: 'secondary', onClick: choose }, get( 'social_image' ) ? __( 'Change picture', 'snn' ) : __( 'Choose another picture', 'snn' ) ), get( 'social_image' ) > 0 && h( Button, { variant: 'tertiary', isDestructive: true, onClick: () => set( 'social_image' )( 0 ) }, __( 'Remove', 'snn' ) ) ),
				h( TextControl, { ...field, label: __( 'Title when shared', 'snn' ), value: get( 'social_title' ) || '', placeholder: seen.title, onChange: set( 'social_title' ) } ),
				h( TextareaControl, { ...field, label: __( 'Text when shared', 'snn' ), rows: 3, value: get( 'social_description' ) || '', placeholder: seen.description, onChange: set( 'social_description' ) } )
			),
			check: () => h( Fragment, null,
				h( 'ul', { className: 'snn-seo-checks' }, ( seen.report ? seen.report.checks : [] ).map( ( c ) => {
					const block = culprit( c.id, store.blocks );
					const more = c.id === 'broken' ? seen.report.broken : c.id === 'lang' ? seen.report.lang : [];
					return h( 'li', { key: c.id }, h( 'i', { className: 'is-' + c.level } ), h( 'span', null, c.label + ( c.count > 1 ? ' (' + c.count + ')' : '' ), c.why && h( 'small', null, c.why ), more.map( ( x ) => h( 'small', { key: x }, x ) ), block && h( Button, { variant: 'link', onClick: () => wp.data.dispatch( 'core/block-editor' ).selectBlock( block ) }, __( 'Show the block', 'snn' ) ) ) );
				} ) ),
				h( Links, { store } ),
				D.google && h( InGoogle, { store } )
			),
			more: () => h( Fragment, null,
				h( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Show in search results', 'snn' ), checked: ! get( 'noindex' ), onChange: ( v ) => set( 'noindex' )( ! v ) } ),
				h( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Search engines may follow the links', 'snn' ), checked: ! get( 'nofollow' ), onChange: ( v ) => set( 'nofollow' )( ! v ) } ),
				! term && h( SelectControl, { ...field, label: __( 'Kind of page', 'snn' ), value: get( 'type' ) || '', onChange: set( 'type' ), options: [ { value: '', label: { WebPage: __( 'Automatic (page)', 'snn' ), Service: __( 'Automatic (service)', 'snn' ) }[ D.schema ] || __( 'Automatic (article)', 'snn' ) }, { value: 'WebPage', label: __( 'Page', 'snn' ) }, { value: 'AboutPage', label: __( 'About us', 'snn' ) }, { value: 'ContactPage', label: __( 'Contact', 'snn' ) }, { value: 'Service', label: __( 'Service', 'snn' ) }, { value: 'Article', label: __( 'Article', 'snn' ) }, { value: 'BlogPosting', label: __( 'Blog post', 'snn' ) }, { value: 'NewsArticle', label: __( 'News article', 'snn' ) } ] } ),
				h( TextControl, { ...field, label: __( 'Original address (canonical)', 'snn' ), type: 'url', value: get( 'canonical' ) || '', placeholder: seen.url, onChange: set( 'canonical' ), help: __( 'Only when this page is a copy of another one.', 'snn' ) } ),
				! term && h( OwnData, { value: get( 'data' ), onChange: set( 'data' ) } )
			),
		};
		const list = [ { name: 'google', title: 'Google' }, { name: 'social', title: __( 'Sharing', 'snn' ) }, ! term && { name: 'check', title: fixes ? sprintf( __( 'Check (%d)', 'snn' ), fixes ) : __( 'Check', 'snn' ) }, { name: 'more', title: __( 'More', 'snn' ) } ].filter( Boolean );
		return h( 'div', { className: 'snn-seo-panel', 'aria-busy': wait },
			store.hidden,
			error && h( Notice, { status: 'error', onRemove: () => setError( '' ) }, error ),
			h( TabPanel, { tabs: list, onSelect: ( name ) => setDeep( name === 'check' ) }, ( tab ) => h( 'div', { className: 'snn-seo-tab', key: tab.name }, screens[ tab.name ]() ) )
		);
	}

	if ( D.form ) {
		const root = document.getElementById( 'snn-seo-form' );
		if ( root ) {
			document.querySelectorAll( '.snn-seo-plain' ).forEach( ( row ) => row.remove() );
			const row = document.getElementById( 'snn-seo-form-row' );
			if ( row ) {
				row.hidden = false;
			}
			root.className = 'is-form';
			root.textContent = '';
			wp.element.createRoot( root ).render( h( Panel, { use: useForm } ) );
		}
		return;
	}
	wp.plugins.registerPlugin( 'snn-seo', {
		icon,
		render: () => h( Fragment, null,
			wp.editor.PluginSidebarMoreMenuItem && h( wp.editor.PluginSidebarMoreMenuItem, { target: 'snn-seo', icon }, 'SEO' ),
			h( Sidebar, { name: 'snn-seo', title: 'SEO', icon }, h( Panel, { use: useBlocks } ) ) ),
	} );
} )( window.wp );

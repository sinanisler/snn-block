/**
 * The SEO panel of the block editor. Its values are post meta (_snn_seo_*), so they are saved, undone and restored with
 * the page. The preview and the checks come from the server and use the text as it stands in the editor.
 */
( function ( wp ) {
	const Sidebar = wp.editor && wp.editor.PluginSidebar;
	if ( ! Sidebar || ! wp.plugins ) {
		return;
	}
	const { createElement: h, Fragment, useState, useEffect, useRef } = wp.element;
	const { TabPanel, TextControl, TextareaControl, ToggleControl, SelectControl, Button, Notice, Spinner } = wp.components;
	const { useSelect, useDispatch } = wp.data;
	const { __, sprintf } = wp.i18n;
	const D = window.snnSeoEditor;
	const api = ( path, data ) => wp.apiFetch( { path: '/snn/v1/seo/' + path, method: 'POST', data } );
	const K = '_snn_seo_';
	const FIELDS = [ 'title', 'description', 'noindex', 'nofollow', 'canonical', 'social_title', 'social_description', 'social_image', 'type' ];
	const cut = ( s, n ) => ( s.length > n ? s.slice( 0, n ).replace( /\s+\S*$/, '' ) + ' …' : s );

	const icon = h( 'svg', { width: 24, height: 24, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.5, strokeLinecap: 'round', 'aria-hidden': true }, h( 'circle', { cx: 10.5, cy: 10.5, r: 5.75 } ), h( 'path', { d: 'M15 15l4.5 4.5' } ) );

	const Meter = ( { text, max } ) => h( 'div', { className: 'snn-seo-meter' + ( text.length > max ? ' is-long' : '' ) }, h( 'i', { style: { width: Math.min( 100, ( text.length / max ) * 100 ) + '%' } } ), h( 'span', null, sprintf( __( '%1$d of about %2$d characters', 'snn' ), text.length, max ) ) );

	function Panel() {
		const post = useSelect( ( select ) => {
			const e = select( 'core/editor' );
			return { id: e.getCurrentPostId(), title: e.getEditedPostAttribute( 'title' ), excerpt: e.getEditedPostAttribute( 'excerpt' ), featured: e.getEditedPostAttribute( 'featured_media' ), meta: e.getEditedPostAttribute( 'meta' ) || {}, blocks: select( 'core/block-editor' ).getBlocks() };
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const get = ( name ) => post.meta[ K + name ];
		const set = ( name ) => ( value ) => editPost( { meta: { [ K + name ]: value } } );
		const [ seen, setSeen ] = useState( null );
		const [ wait, setWait ] = useState( true );
		const [ error, setError ] = useState( '' );
		const [ writing, setWriting ] = useState( false );
		const turn = useRef( 0 );
		const fields = {};
		FIELDS.forEach( ( f ) => { fields[ f ] = get( f ); } );
		const text = () => wp.data.select( 'core/editor' ).getEditedPostContent();

		useEffect( () => {
			const mine = ++turn.current;
			setWait( true );
			const timer = setTimeout( () => {
				api( 'preview', { id: post.id, title: post.title, excerpt: post.excerpt, featured: post.featured, content: text(), fields, checks: true } ).then(
					( r ) => { if ( mine === turn.current ) { setSeen( r ); setError( '' ); setWait( false ); } },
					( e ) => { if ( mine === turn.current ) { setError( e.message ); setWait( false ); } }
				);
			}, seen ? 700 : 0 );
			return () => clearTimeout( timer );
		}, [ post.title, post.excerpt, post.featured, post.blocks, JSON.stringify( fields ) ] );

		if ( ! seen ) {
			return h( 'div', { className: 'snn-seo-panel' }, error ? h( Notice, { status: 'error', isDismissible: false }, error ) : h( Spinner ) );
		}
		const write = () => {
			setWriting( true );
			setError( '' );
			api( 'write', { id: post.id, title: post.title, content: text() } ).then( ( r ) => editPost( { meta: { [ K + 'title' ]: r.title, [ K + 'description' ]: r.description } } ), ( e ) => setError( e.message ) ).then( () => setWriting( false ) );
		};
		const choose = () => {
			const frame = wp.media( { title: __( 'Choose a picture', 'snn' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => set( 'social_image' )( frame.state().get( 'selection' ).first().id ) );
			frame.open();
		};
		const path = seen.url.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ).split( '/' );
		const fixes = seen.report ? seen.report.checks.filter( ( c ) => c.level === 'fix' ).length : 0;
		const field = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

		const screens = {
			google: () => h( Fragment, null,
				h( 'div', { className: 'snn-seo-google' },
					h( 'div', { className: 'snn-seo-google-site' }, D.icon ? h( 'img', { src: D.icon, alt: '' } ) : h( 'b', null, ( D.site[ 0 ] || '' ).toUpperCase() ), h( 'span', null, D.site, h( 'br' ), path.join( ' › ' ) ) ),
					h( 'strong', null, cut( seen.title, 60 ) ), h( 'p', null, seen.description ? cut( seen.description, 160 ) : __( 'No description yet: the page has no text.', 'snn' ) ),
					seen.noindex && h( 'em', null, __( 'Hidden: this page is not shown in search results.', 'snn' ) ) ),
				h( TextControl, { ...field, label: __( 'Title', 'snn' ), value: get( 'title' ) || '', placeholder: seen.title, onChange: set( 'title' ) } ),
				h( Meter, { text: seen.title, max: 60 } ),
				h( TextareaControl, { ...field, label: __( 'Description', 'snn' ), rows: 3, value: get( 'description' ) || '', placeholder: seen.description || '', onChange: set( 'description' ) } ),
				h( Meter, { text: seen.description, max: 160 } ),
				h( 'p', { className: 'snn-seo-note' }, __( 'Empty fields are filled from the page.', 'snn' ) ),
				D.ai && h( Button, { variant: 'secondary', isBusy: writing, disabled: writing, onClick: write }, writing ? __( 'Writing…', 'snn' ) : __( 'Write with AI', 'snn' ) )
			),
			social: () => h( Fragment, null,
				h( 'div', { className: 'snn-seo-share' }, seen.image ? h( 'img', { src: seen.image, alt: '' } ) : h( 'div', null, __( 'No picture', 'snn' ) ), h( 'span', null, h( 'small', null, path[ 0 ] ), h( 'b', null, get( 'social_title' ) || seen.title ), cut( get( 'social_description' ) || seen.description, 110 ) ) ),
				h( 'div', { className: 'snn-seo-buttons' }, h( Button, { variant: 'secondary', onClick: choose }, get( 'social_image' ) ? __( 'Change picture', 'snn' ) : __( 'Choose another picture', 'snn' ) ), get( 'social_image' ) > 0 && h( Button, { variant: 'tertiary', isDestructive: true, onClick: () => set( 'social_image' )( 0 ) }, __( 'Remove', 'snn' ) ) ),
				h( TextControl, { ...field, label: __( 'Title when shared', 'snn' ), value: get( 'social_title' ) || '', placeholder: seen.title, onChange: set( 'social_title' ) } ),
				h( TextareaControl, { ...field, label: __( 'Text when shared', 'snn' ), rows: 3, value: get( 'social_description' ) || '', placeholder: seen.description, onChange: set( 'social_description' ) } )
			),
			check: () => h( 'ul', { className: 'snn-seo-checks' }, ( seen.report ? seen.report.checks : [] ).map( ( c ) => h( 'li', { key: c.id }, h( 'i', { className: 'is-' + c.level } ), h( 'span', null, c.label + ( c.count > 1 ? ' (' + c.count + ')' : '' ), c.why && h( 'small', null, c.why ) ) ) ) ),
			more: () => h( Fragment, null,
				h( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Show in search results', 'snn' ), checked: ! get( 'noindex' ), onChange: ( v ) => set( 'noindex' )( ! v ) } ),
				h( ToggleControl, { __nextHasNoMarginBottom: true, label: __( 'Search engines may follow the links', 'snn' ), checked: ! get( 'nofollow' ), onChange: ( v ) => set( 'nofollow' )( ! v ) } ),
				h( SelectControl, { ...field, label: __( 'Kind of page', 'snn' ), value: get( 'type' ) || '', onChange: set( 'type' ), options: [ { value: '', label: D.schema === 'WebPage' ? __( 'Automatic (page)', 'snn' ) : __( 'Automatic (article)', 'snn' ) }, { value: 'WebPage', label: __( 'Page', 'snn' ) }, { value: 'AboutPage', label: __( 'About us', 'snn' ) }, { value: 'ContactPage', label: __( 'Contact', 'snn' ) }, { value: 'Article', label: __( 'Article', 'snn' ) }, { value: 'BlogPosting', label: __( 'Blog post', 'snn' ) }, { value: 'NewsArticle', label: __( 'News article', 'snn' ) } ] } ),
				h( TextControl, { ...field, label: __( 'Original address (canonical)', 'snn' ), type: 'url', value: get( 'canonical' ) || '', placeholder: seen.url, onChange: set( 'canonical' ), help: __( 'Only when this page is a copy of another one.', 'snn' ) } )
			),
		};
		return h( 'div', { className: 'snn-seo-panel', 'aria-busy': wait },
			error && h( Notice, { status: 'error', onRemove: () => setError( '' ) }, error ),
			h( TabPanel, { tabs: [ { name: 'google', title: 'Google' }, { name: 'social', title: __( 'Sharing', 'snn' ) }, { name: 'check', title: fixes ? sprintf( __( 'Check (%d)', 'snn' ), fixes ) : __( 'Check', 'snn' ) }, { name: 'more', title: __( 'More', 'snn' ) } ] }, ( tab ) => h( 'div', { className: 'snn-seo-tab' }, screens[ tab.name ]() ) )
		);
	}

	wp.plugins.registerPlugin( 'snn-seo', {
		icon,
		render: () => h( Fragment, null,
			wp.editor.PluginSidebarMoreMenuItem && h( wp.editor.PluginSidebarMoreMenuItem, { target: 'snn-seo', icon }, 'SEO' ),
			h( Sidebar, { name: 'snn-seo', title: 'SEO', icon }, h( Panel ) ) ),
	} );
} )( window.wp );

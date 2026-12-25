/* SNN Settings → Post Types & Taxonomies. The data comes from admin.php (window.snnContentModel). */
( function () {
	'use strict';
	const { __, _n, sprintf } = wp.i18n;
	const D = window.snnContentModel, app = document.getElementById( 'cm-app' );
	const $ = ( s, r ) => ( r || document ).querySelector( s );
	const e = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } )[ c ] );
	const copy = ( x ) => JSON.parse( JSON.stringify( x ) );
	const ic = ( n ) => `<span class="dashicons dashicons-${ e( n ) }" aria-hidden="true"></span>`;
	const slugify = ( s, max, keep ) => String( s ).toLowerCase().replace( /ä/g, 'ae' ).replace( /ö/g, 'oe' ).replace( /ü/g, 'ue' ).replace( /ß/g, 'ss' ).replace( /ı/g, 'i' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( keep || /[^a-z0-9_]+/g, '-' ).replace( /^-+|-+$/g, '' ).slice( 0, max );
	const guessOne = ( s ) => ( /^en/.test( document.documentElement.lang ) ? ( /people$/i.test( s ) ? s.replace( /people$/i, ( m ) => ( m[ 0 ] === 'P' ? 'Person' : 'person' ) ) : /ies$/i.test( s ) ? s.replace( /ies$/i, 'y' ) : /(sh|ch|x|ss)es$/i.test( s ) ? s.replace( /es$/i, '' ) : /[^s]s$/i.test( s ) ? s.slice( 0, -1 ) : s ) : s );
	const words = ( v ) => [ ...new Set( v.split( ',' ).map( ( s ) => s.trim() ).filter( Boolean ) ) ];
	const none = () => __( '(no label)', 'snn' );

	/* ---------- names and tooltips ---------- */
	const SUP = [
		[ 'title', __( 'Title', 'snn' ), __( 'Title field. The permalink is made from it.', 'snn' ) ],
		[ 'editor', __( 'Editor', 'snn' ), __( 'Content editor. The block editor also needs Show in REST.', 'snn' ) ],
		[ 'thumbnail', __( 'Thumbnail', 'snn' ), __( 'Featured image.', 'snn' ) ],
		[ 'excerpt', __( 'Excerpt', 'snn' ), __( 'Manual excerpt field.', 'snn' ) ],
		[ 'author', __( 'Author', 'snn' ), __( 'Author selection and author column.', 'snn' ) ],
		[ 'comments', __( 'Comments', 'snn' ), __( 'Comments and the discussion settings.', 'snn' ) ],
		[ 'notes', __( 'Notes', 'snn' ), __( 'Editorial notes on blocks inside the block editor. Not visible to visitors. Needs Editor.', 'snn' ) ],
		[ 'revisions', __( 'Revisions', 'snn' ), __( 'Stores earlier versions of each post.', 'snn' ) ],
		[ 'custom-fields', __( 'Custom Fields', 'snn' ), __( 'Post meta in the editor and the REST API.', 'snn' ) ],
		[ 'page-attributes', __( 'Page Attributes', 'snn' ), __( 'Order (menu_order), and Parent if Hierarchical is on.', 'snn' ) ],
	];
	// The names of the arguments are the ones of WordPress in every language.
	const ARG = [
		[ 'public', 'Public', __( 'Single URLs, archive and search on the front end. Off: private, only usable in your own loops.', 'snn' ) ],
		[ 'has_archive', 'Has Archive', __( 'Archive at the rewrite slug, uses the archive-{slug} template. Needs Public.', 'snn' ) ],
		[ 'hierarchical', 'Hierarchical', __( 'Parent and child posts, like Pages. The Parent field needs Page Attributes.', 'snn' ) ],
		[ 'show_ui', 'Show UI', __( 'Admin screens to list and edit posts.', 'snn' ) ],
		[ 'show_in_menu', 'Show in Menu', __( 'Own entry in the admin menu. Needs Show UI.', 'snn' ) ],
		[ 'show_in_nav_menus', 'Show in Nav Menus', __( 'Posts can be selected in navigation menus.', 'snn' ) ],
		[ 'show_in_rest', 'Show in REST', __( 'REST API endpoint. Off: the classic editor opens instead of the block editor.', 'snn' ) ],
		[ 'show_order', 'Show Order', __( 'Sortable Order column (menu_order) in the post list. An SNN option, not a register_post_type argument.', 'snn' ) ],
	];
	const TARG = [
		[ 'hierarchical', 'Hierarchical', __( 'On: like categories, with parent terms and checkboxes. Off: like tags, typed in freely.', 'snn' ) ],
		[ 'public', 'Public', __( 'Term archives on the front end.', 'snn' ) ],
		[ 'show_admin_column', 'Show Admin Column', __( 'Column with the terms in the post list.', 'snn' ) ],
		[ 'show_in_rest', 'Show in REST', __( 'REST API endpoint. Needed for the term panel in the block editor.', 'snn' ) ],
	];
	const tip = ( t ) => `<button type="button" class="cm-q" data-tip="${ e( t ) }" aria-label="${ e( t ) }">?</button>`;

	/* ---------- state ---------- */
	// uid: a type or taxonomy keeps it when its slug changes. t:event for the ones that are saved, n1 for new ones.
	let n = 0;
	const uid = () => 'n' + ( ++n );
	function load() {
		const types = D.types.map( ( t ) => ( { ...t, uid: 't:' + t.slug, was: t.slug, own: true, supports: Object.fromEntries( t.supports.map( ( s ) => [ s, 1 ] ) ) } ) ).concat( D.other.map( ( t ) => ( { ...t, uid: 't:' + t.slug, own: false, active: true, args: { public: t.public, show_ui: t.ui } } ) ) );
		const taxes = D.taxes.map( ( x ) => ( { ...x, uid: 'x:' + x.slug, was: x.slug, own: true, types: x.post_types.map( ( s ) => 't:' + s ), add: '' } ) ).concat( D.foreign.map( ( x ) => ( { ...x, uid: 'x:' + x.slug, own: false, active: true, types: x.post_types.map( ( s ) => 't:' + s ), names: [], args: { hierarchical: x.hierarchical } } ) ) );
		return { types, taxes, convert: {}, presets: {} };
	}
	let S = load(), undoS = null, timer, drag = null;
	const saved = copy( S );
	const U = { open: null, at: null, q: '', menu: null, sys: false, dlg: null, busy: false, note: null, bad: {} };
	const NOTE = 'snn-cm-note';
	const ty = ( i ) => S.types.find( ( t ) => t.uid === i ), tx = ( i ) => S.taxes.find( ( x ) => x.uid === i );
	const one = ( i ) => ty( i ) || tx( i ), isType = ( i ) => !! ty( i ), cur = () => U.open && one( U.open );
	const isNew = ( o ) => o.own && ! o.was, dirty = () => JSON.stringify( S ) !== JSON.stringify( saved );
	const oldOf = ( o ) => [ ...saved.types, ...saved.taxes ].find( ( x ) => x.uid === o.uid );
	const taxOf = ( t ) => S.taxes.filter( ( x ) => x.types.includes( t.uid ) );
	const grpOf = ( t ) => ( D.groups || [] ).filter( ( g ) => t.was !== undefined ? t.was && g.types.includes( t.was ) : g.types.includes( t.slug ) );
	const kindOf = ( o ) => ( o.supports || o.icon ? 'types' : 'taxes' );

	/** What is wrong: field => text. The server checks everything again. */
	function problems( o ) {
		const r = {}, kind = kindOf( o ), max = kind === 'types' ? 20 : 32, list = S[ kind ];
		if ( ! o.own ) return r;
		if ( ! o.plural.trim() ) r.plural = __( 'Plural Label is required.', 'snn' );
		if ( ! o.singular.trim() ) r.singular = __( 'Singular Label is required.', 'snn' );
		if ( ! o.slug ) r.slug = __( 'Slug is required.', 'snn' );
		else if ( o.slug !== o.was && D.taken[ kind ].includes( o.slug ) ) r.slug = sprintf( /* translators: %s: slug */ __( '“%s” is already used by WordPress or a plugin. Choose another slug.', 'snn' ), o.slug );
		else if ( list.some( ( x ) => x !== o && ( x.slug === o.slug || ( x.was === o.slug && x.was !== x.slug ) ) ) ) r.slug = sprintf( /* translators: %s: slug */ __( '“%s” is used twice.', 'snn' ), o.slug );
		else if ( o.slug.length > max ) r.slug = sprintf( /* translators: 1: slug, 2: number of characters */ __( '“%1$s” is too long. The limit is %2$d characters.', 'snn' ), o.slug, max );
		if ( o.active && o.args.public ) {
			const old = oldOf( o ), same = old && old.rewrite === o.rewrite && old.active && old.args.public;
			const twin = ! same && [ ...S.types, ...S.taxes ].find( ( x ) => x !== o && x.own && x.active && x.args.public && x.rewrite === o.rewrite );
			if ( ! o.rewrite ) r.rewrite = __( 'Rewrite Slug is required.', 'snn' );
			else if ( twin ) r.rewrite = sprintf( /* translators: 1: address, 2: slug of a post type or taxonomy */ __( '/%1$s/ is already used by “%2$s”.', 'snn' ), o.rewrite, twin.slug );
		}
		if ( kind === 'taxes' && ! o.types.length ) r.post_types = __( 'Select at least one post type.', 'snn' );
		return { ...( U.bad[ o.uid ] || {} ), ...r };
	}
	const isBad = ( o ) => Object.keys( problems( o ) ).length > 0;
	const clash = ( t ) => t.own && t.active && t.args.public && t.args.has_archive && D.pages[ t.rewrite ];

	/* ---------- the list ---------- */
	const chev = ( o ) => `<span class="dashicons dashicons-arrow-${ o ? 'up' : 'down' }-alt2 cm-chev" aria-hidden="true"></span>`;
	const badge = ( t, c ) => `<span class="cm-badge ${ c || '' }">${ t }</span>`;
	const marks = ( o ) => ( isNew( o ) ? badge( __( 'unsaved', 'snn' ), 'un' ) : '' ) + ( o.active ? '' : badge( __( 'inactive', 'snn' ) ) ) + ( o.own && ! o.args.public ? badge( __( 'private', 'snn' ) ) : '' ) + ( isBad( o ) ? badge( __( 'error', 'snn' ), 'er' ) : '' );
	const swich = ( o, at ) => ( o.own ? `<input type="checkbox" class="cm-sw" data-sw="${ e( o.uid ) }" id="sw-${ e( o.uid + ( at || '' ) ) }" ${ o.active ? 'checked' : '' } role="switch" aria-label="${ e( sprintf( /* translators: %s: name of a post type */ __( '%s: Active', 'snn' ), o.plural ) ) }">` : '<span></span>' );
	function actions( o, at ) {
		const key = o.uid + '|' + ( at || '' ), t = isType( o.uid ), live = ! isNew( o ) && o.active && ( ! t || o.args.show_ui );
		const list = U.menu !== key ? '' : `<span class="cm-pop">${ o.own ? `<button type="button" data-act="edit" data-v="${ e( o.uid ) }" data-at="${ e( at || '' ) }">${ __( 'Edit', 'snn' ) }</button>` : '' }${ t ? `<button type="button" data-act="addtax" data-v="${ e( o.uid ) }">${ __( 'Add Taxonomy', 'snn' ) }</button>` : '' }${ live ? `<a href="${ screenOf( o ) }">${ t ? __( 'View Posts', 'snn' ) : __( 'Manage Terms', 'snn' ) }</a>` : '' }${ o.own ? `<button type="button" data-act="dup" data-v="${ e( o.uid ) }">${ __( 'Duplicate', 'snn' ) }</button><button type="button" class="red" data-act="del" data-v="${ e( o.uid ) }">${ __( 'Delete…', 'snn' ) }</button>` : '' }</span>`;
		return `<span class="cm-km"><button type="button" class="cm-kb" data-act="menu" data-v="${ e( key ) }" id="kb-${ e( key ) }" aria-label="${ e( sprintf( /* translators: %s: name */ __( 'Actions for %s', 'snn' ), o.plural ) ) }" aria-expanded="${ U.menu === key }">${ ic( 'ellipsis' ) }</button>${ list }</span>`;
	}
	const screenOf = ( o ) => { const s = encodeURIComponent( o.was || o.slug ); if ( isType( o.uid ) ) return e( D.admin + ( s === 'attachment' ? 'upload.php' : 'edit.php?post_type=' + s ) ); const t = o.types.map( ty ).find( Boolean ); return e( D.admin + 'edit-tags.php?taxonomy=' + s + ( t && t.slug !== 'post' ? '&post_type=' + encodeURIComponent( t.was || t.slug ) : '' ) ); };
	const nTerms = ( c ) => sprintf( /* translators: %d: number of terms */ _n( '%d term', '%d terms', c, 'snn' ), c );
	const preset = ( t ) => D.presets[ S.presets[ t.uid ] ];
	function rowT( t ) {
		const open = U.open === t.uid, gr = grpOf( t ), add = preset( t ), key = e( t.uid );
		const fields = gr.map( ( g ) => `${ e( g.title ) } (${ g.fields.length })` ).concat( add ? [ `${ e( t.singular ) } (${ add.fields.length })` ] : [] ).join( ', ' );
		return `<div class="cm-it ${ t.active ? '' : 'off' }" ${ t.own ? `data-row="${ key }"` : '' }><div class="cm-ln ${ open ? 'on' : '' }" data-line="nm-${ key }">${ t.own ? `<button type="button" class="cm-grip" draggable="true" data-grip="${ key }" id="gr-${ key }" aria-label="${ e( sprintf( /* translators: %s: name */ __( 'Move %s, arrow keys up and down', 'snn' ), t.plural ) ) }" title="${ e( __( 'Drag to sort, or use the arrow keys', 'snn' ) ) }">⠿</button>` : '<span></span>' }${ ic( t.icon ) }<button type="button" class="cm-nm" data-act="open" data-v="${ key }" id="nm-${ key }" aria-expanded="${ open }"><b>${ e( t.plural ) || none() }</b>${ marks( t ) }</button><span class="c0"><code>${ e( t.slug ) || '–' }</code></span><span class="c1">${ t.count || 0 }</span><span class="c2">${ fields || '–' }</span>${ swich( t ) }${ actions( t ) }${ chev( open ) }</div>${ open ? setT( t ) : '' }${ taxOf( t ).map( ( x ) => rowX( x, t ) ).join( '' ) }</div>`;
	}
	function rowX( x, t ) {
		const at = t ? t.uid : '', here = U.open === x.uid && ( ! U.at || U.at === at ), key = e( x.uid + at ), more = x.types.filter( ( i ) => i !== at ).map( ( i ) => ty( i )?.plural ).filter( Boolean );
		return `<div class="cm-ln cm-tx ${ here ? 'on' : '' } ${ x.active ? '' : 'off' }" data-line="nx-${ key }"><span></span>${ ic( x.args.hierarchical ? 'category' : 'tag' ) }<button type="button" class="cm-nm" data-act="open" data-v="${ e( x.uid ) }" data-at="${ e( at ) }" id="nx-${ key }" aria-expanded="${ here }"><b>${ e( x.plural ) || none() }</b>${ marks( x ) }${ more.length ? `<small>${ e( sprintf( /* translators: %s: names of post types */ __( 'also: %s', 'snn' ), more.join( ', ' ) ) ) }</small>` : '' }</button><span class="c0"><code>${ e( x.slug ) || '–' }</code></span><span class="c1">${ nTerms( x.count || 0 ) }</span><span class="c2"></span>${ swich( x, at ) }${ actions( x, at ) }${ chev( here ) }</div>${ here ? setX( x ) : '' }`;
	}
	const cards = () => Object.entries( D.presets ).map( ( [ k, p ] ) => `<button type="button" class="cm-card" data-act="add" data-v="${ k }">${ ic( p.type.icon ) }<span><b>${ e( p.type.plural ) }</b><small>${ holds( p ) }</small></span></button>` ).join( '' );
	const holds = ( p ) => [ D.groups ? sprintf( /* translators: %d: number of fields */ _n( '%d field', '%d fields', p.fields.length, 'snn' ), p.fields.length ) : '', p.tax ? __( '1 taxonomy', 'snn' ) : '' ].filter( Boolean ).join( ', ' );
	function list() {
		const q = U.q.toLowerCase(), hit = ( t ) => ! q || [ t.plural, t.singular, t.slug, ...taxOf( t ).flatMap( ( x ) => [ x.plural, x.slug ] ) ].join( ' ' ).toLowerCase().includes( q );
		const own = S.types.filter( ( t ) => t.own && hit( t ) ), sys = S.types.filter( ( t ) => ! t.own && hit( t ) ), any = S.types.some( ( t ) => t.own );
		const inSys = U.open && ( isType( U.open ) ? ! cur().own : U.at && ty( U.at ) && ! ty( U.at ).own ), show = U.sys || q || inSys, lost = S.taxes.filter( ( x ) => x.own && ! x.types.some( ty ) );
		return `<div class="cm-box"><div class="cm-bar"><input type="search" id="cm-q" placeholder="${ e( __( 'Search post types, taxonomies, slugs', 'snn' ) ) }" aria-label="${ e( __( 'Search', 'snn' ) ) }" value="${ e( U.q ) }"></div>
		<div class="cm-ln cm-hd"><span></span><span></span><span>${ __( 'Label', 'snn' ) }</span><span class="c0">${ __( 'Slug', 'snn' ) }</span><span class="c1">${ __( 'Count', 'snn' ) }</span><span class="c2">${ __( 'Field Groups', 'snn' ) }</span><span>${ __( 'Active', 'snn' ) }</span><span></span><span></span></div>
		${ any ? own.map( rowT ).join( '' ) || `<p class="cm-none">${ __( 'No results.', 'snn' ) }</p>` : `<div class="cm-none"><p>${ __( 'No custom post types yet.', 'snn' ) }</p><div class="cm-cards"><button type="button" class="cm-card" data-act="add" data-v="own">${ ic( 'plus-alt2' ) }<span><b>${ __( 'Empty Post Type', 'snn' ) }</b><small>${ __( 'No preset', 'snn' ) }</small></span></button>${ cards() }</div></div>` }
		${ lost.map( ( x ) => rowX( x, null ) ).join( '' ) }
		<div class="cm-sec"><button type="button" data-act="sys" id="cm-sys" aria-expanded="${ !! show }">${ ic( show ? 'arrow-down-alt2' : 'arrow-right-alt2' ) } ${ __( 'Built-in and plugins', 'snn' ) }</button> <small>${ e( sys.map( ( t ) => t.plural ).join( ', ' ) ) }</small></div>${ show ? sys.map( rowT ).join( '' ) : '' }</div>`;
	}

	/* ---------- settings of one ---------- */
	const inp = ( o, k, label, about, err, note, attr ) => `<div class="cm-f"><span class="cm-lb"><label for="p-${ k }">${ label }</label>${ tip( about ) }</span><input type="text" data-p="${ k }" id="p-${ k }" value="${ e( o[ k ] ) }" ${ err ? 'aria-invalid="true" aria-describedby="b-' + k + '"' : '' } ${ attr || '' }>${ err ? `<small class="bad" id="b-${ k }">${ e( err ) }</small>` : note ? `<small class="warn">${ e( note ) }</small>` : '' }</div>`;
	const boxes = ( arr, base, val, dis ) => `<div class="cm-cks">${ arr.map( ( [ k, l, t ] ) => `<div><label class="${ dis[ k ] ? 'dis' : '' }"><input type="checkbox" data-c="${ base }.${ k }" id="c-${ base }-${ k }" ${ val[ k ] ? 'checked' : '' } ${ dis[ k ] ? 'disabled' : '' }>${ l }</label>${ tip( t ) }</div>` ).join( '' ) }</div>`;
	const wa = ( inner ) => `<div class="cm-msg wa">${ inner }</div>`;
	function names( o, t ) {
		const er = problems( o ), old = oldOf( o ), a = o.count || 0;
		const moves = ! isNew( o ) && o.slug !== o.was ? ( t ? sprintf( /* translators: 1: number of posts, 2: old slug */ _n( '%1$d post will be migrated from “%2$s”', '%1$d posts will be migrated from “%2$s”', a, 'snn' ), a, o.was ) : sprintf( /* translators: 1: number of terms, 2: old slug */ _n( '%1$d term will be migrated from “%2$s”', '%1$d terms will be migrated from “%2$s”', a, 'snn' ), a, o.was ) ) : '';
		const urls = old && old.rewrite !== o.rewrite && old.args.public && old.active ? sprintf( D.forward ? /* translators: %s: old address */ __( 'URLs change, 301 redirect from /%s/', 'snn' ) : /* translators: %s: old address */ __( 'URLs change. /%s/ will answer “not found”', 'snn' ), old.rewrite ) : '';
		return inp( o, 'plural', __( 'Plural Label', 'snn' ), t ? __( 'Admin menu, list and archive title. Used for: All Events, Search Events, No Events found.', 'snn' ) : __( 'Admin menu, column and panel title.', 'snn' ), er.plural ) + inp( o, 'singular', __( 'Singular Label', 'snn' ), t ? __( 'One post. Used for: Add Event, Edit Event, View Event.', 'snn' ) : __( 'One term. Used for: Add Service, Edit Service, Parent Service.', 'snn' ), er.singular )
			+ inp( o, 'slug', __( 'Slug', 'snn' ), t ? __( 'Post type key for register_post_type(), up to 20 characters. If you change it, posts, taxonomies and field groups are migrated.', 'snn' ) : __( 'Taxonomy key for register_taxonomy(), up to 32 characters. If you change it, terms and field groups are migrated.', 'snn' ), er.slug, moves, 'spellcheck="false" autocapitalize="off"' )
			+ inp( o, 'rewrite', __( 'Rewrite Slug', 'snn' ), sprintf( /* translators: %s: example address */ __( 'URL base: %s. Independent of the slug.', 'snn' ), D.home + '/' + ( o.rewrite || '…' ) + '/…/' ), er.rewrite, urls, 'spellcheck="false" autocapitalize="off"' + ( o.args.public ? '' : ' disabled' ) );
	}
	const foot = ( o ) => { const t = isType( o.uid ); return `<div class="cm-end">${ ! isNew( o ) && o.active && ( ! t || o.args.show_ui ) ? `<a href="${ screenOf( o ) }">${ t ? __( 'View Posts', 'snn' ) : __( 'Manage Terms', 'snn' ) }</a>` : '' }<button type="button" class="link" data-act="dup" data-v="${ e( o.uid ) }">${ __( 'Duplicate', 'snn' ) }</button><button type="button" class="link red" data-act="del" data-v="${ e( o.uid ) }">${ __( 'Delete…', 'snn' ) }</button></div>`; };
	function setT( t ) {
		if ( ! t.own ) return `<div class="cm-set"><p class="muted">${ t.core ? __( 'Registered by WordPress. Labels and arguments are read-only. Taxonomies and field groups can be attached.', 'snn' ) : __( 'Registered by a plugin. Labels and arguments are read-only. Taxonomies and field groups can be attached.', 'snn' ) }</p>${ relations( t ) }</div>`;
		const a = t.args, w = [];
		if ( a.hierarchical && ! t.supports[ 'page-attributes' ] ) w.push( __( 'Hierarchical is on, but without Page Attributes there is no Parent field.', 'snn' ) );
		if ( a.show_order && ! t.supports[ 'page-attributes' ] ) w.push( __( 'Show Order needs Page Attributes to edit the order.', 'snn' ) );
		if ( ! a.show_in_rest && t.supports.editor ) w.push( __( 'Without Show in REST the classic editor opens. SNN blocks are not available.', 'snn' ) );
		return `<div class="cm-set"><div class="cm-g g5"><div class="cm-f"><span class="cm-lb">${ __( 'Icon', 'snn' ) }</span><button type="button" class="cm-ico" data-act="icons" id="cm-ico" aria-label="${ e( sprintf( /* translators: %s: name of an icon */ __( 'Select dashicon, now %s', 'snn' ), t.icon ) ) }" title="dashicons-${ e( t.icon ) }">${ ic( t.icon ) }</button></div>${ names( t, true ) }</div>
		${ clash( t ) ? wa( `<p>${ e( sprintf( /* translators: 1: title of a page, 2: address */ __( 'The page “%1$s” already uses /%2$s/. The archive would override it.', 'snn' ), D.pages[ t.rewrite ], t.rewrite ) ) }</p><button type="button" class="button" data-act="keep">${ __( 'Disable archive', 'snn' ) }</button>` ) : '' }
		<div class="cm-part"><h3>${ __( 'Supports', 'snn' ) }</h3>${ boxes( SUP, 'supports', t.supports, { notes: ! t.supports.editor } ) }</div>
		<div class="cm-part"><h3>${ __( 'Arguments', 'snn' ) }</h3>${ boxes( ARG, 'args', a, { has_archive: ! a.public, show_in_menu: ! a.show_ui } ) }</div>
		${ w.length ? wa( `<p>${ w.map( e ).join( '<br>' ) }</p>` ) : '' }${ relations( t ) }${ foot( t ) }</div>`;
	}
	function relations( t ) {
		const free = S.taxes.filter( ( x ) => x.own && ! x.types.includes( t.uid ) ), gr = grpOf( t ), tax = taxOf( t ), add = preset( t ), ready = ! isNew( t ) && t.active && t.slug === t.was;
		const tpl = ( kind ) => { const name = kind + '-' + t.slug, url = D.templates[ name ]; return `<div><small>${ __( 'Template', 'snn' ) }</small><span><code>${ e( name ) }</code> ${ url ? '' : `<span class="muted">${ sprintf( /* translators: %s: name of a template */ __( 'not created, uses %s', 'snn' ), '<code>' + kind + '</code>' ) }</span>` }</span>${ url ? `<a href="${ e( url ) }">${ __( 'Edit', 'snn' ) }</a>` : ready ? `<button type="button" class="link" data-act="template" data-v="${ e( name ) }">${ __( 'Create', 'snn' ) }</button>` : `<span class="muted">${ __( 'after saving', 'snn' ) }</span>` }</div>`; };
		const fields = D.admin + 'admin.php?page=snn-custom-fields';
		return `<div class="cm-part"><h3>${ __( 'Relations', 'snn' ) }</h3><div class="cm-con"><div><small>${ __( 'Taxonomies', 'snn' ) }</small><span>${ tax.map( ( x ) => `${ e( x.plural ) || none() } <code>${ e( x.slug ) }</code>` ).join( ', ' ) || '–' }</span><span>${ free.length ? `<select data-link="${ e( t.uid ) }" aria-label="${ e( __( 'Attach an existing taxonomy', 'snn' ) ) }"><option value="">${ __( 'Attach…', 'snn' ) }</option>${ free.map( ( x ) => `<option value="${ e( x.uid ) }">${ e( x.plural ) }</option>` ).join( '' ) }</select> ` : '' }<button type="button" class="link" data-act="addtax" data-v="${ e( t.uid ) }">${ __( 'Add New', 'snn' ) }</button></span></div>
		${ D.groups ? `<div><small>${ __( 'Field Groups', 'snn' ) }</small><span>${ gr.map( ( g ) => `<a href="${ e( fields + '&group=' + encodeURIComponent( g.id ) ) }">${ e( g.title ) }</a> <span class="muted">${ e( g.fields.filter( Boolean ).join( ', ' ) ) }</span>` ).concat( add ? [ `${ e( t.singular ) } <span class="muted">${ e( add.fields.map( ( f ) => f.label ).join( ', ' ) ) }</span>` ] : [] ).join( '<br>' ) || '–' }</span><a href="${ e( fields ) }">${ __( 'Custom Fields', 'snn' ) }</a></div>` : '' }
		${ t.own && t.args.public ? tpl( 'single' ) + ( t.args.has_archive ? tpl( 'archive' ) : '' ) : '' }</div></div>`;
	}
	function setX( x ) {
		if ( ! x.own ) return `<div class="cm-set"><p class="muted">${ __( 'Registered by WordPress or a plugin. Read-only.', 'snn' ) }</p></div>`;
		const er = problems( x ), gone = x.types.filter( ( i ) => ! ty( i ) );
		return `<div class="cm-set"><div class="cm-g g4">${ names( x, false ) }</div>
		<div class="cm-part"><h3>${ __( 'Post Types', 'snn' ) }</h3><div class="cm-cks">${ S.types.map( ( t ) => [ t.uid, t.plural || none() ] ).concat( gone.map( ( i ) => [ i, i.slice( 2 ) + ' ' + __( '(not registered)', 'snn' ) ] ) ).map( ( [ i, l ] ) => `<div><label><input type="checkbox" data-use="${ e( i ) }" id="u-${ e( i ) }" ${ x.types.includes( i ) ? 'checked' : '' }>${ e( l ) }</label></div>` ).join( '' ) }</div>${ er.post_types ? `<small class="bad">${ e( er.post_types ) }</small>` : '' }</div>
		<div class="cm-part"><h3>${ __( 'Arguments', 'snn' ) }</h3>${ boxes( TARG, 'args', x.args, {} ) }</div>
		<div class="cm-part"><div class="cm-f"><span class="cm-lb"><label for="cm-terms">${ __( 'Add Terms', 'snn' ) }</label>${ tip( __( 'Separated by commas. Created when you save. Sorting, parents and deleting: Manage Terms.', 'snn' ) ) }</span><input type="text" data-terms id="cm-terms" value="${ e( x.add ) }" placeholder="${ e( __( 'Concert, Workshop, Talk', 'snn' ) ) }">${ x.names && x.names.length ? `<small>${ e( nTerms( x.count ) + ': ' + x.names.join( ', ' ) + ( x.count > x.names.length ? ' …' : '' ) ) }</small>` : '' }</div></div>${ foot( x ) }</div>`;
	}

	/* ---------- dialogs ---------- */
	const dlg = document.createElement( 'dialog' ), tipEl = document.createElement( 'div' ), toastEl = document.createElement( 'div' );
	dlg.className = 'snn-cm-dlg'; dlg.setAttribute( 'aria-labelledby', 'cm-dt' ); tipEl.id = 'cm-tip'; tipEl.hidden = true; toastEl.id = 'cm-toast'; toastEl.hidden = true; toastEl.setAttribute( 'role', 'status' );
	document.getElementById( 'snn-cm' ).append( dlg, tipEl, toastEl );
	const used = ( p ) => S.types.some( ( t ) => t.slug === p.type.slug ) || D.taken.types.includes( p.type.slug );
	const fresh = ( slug, kind, max ) => { const has = ( s ) => D.taken[ kind ].includes( s ) || S[ kind ].some( ( x ) => x.slug === s || x.was === s ); let s = slug, i = 2; while ( has( s ) ) s = slug.slice( 0, max - 3 ) + '-' + i++; return s; };
	function newType( v, p ) { const o = { uid: uid(), was: '', own: true, active: true, count: 0, icon: p?.icon || 'admin-post', ...v }; o.args = { ...D.new.type, ...( p?.args || {} ) }; o.supports = Object.fromEntries( ( p?.supports || D.new.supports ).map( ( s ) => [ s, 1 ] ) ); return o; }
	const newTax = ( v ) => ( { uid: uid(), was: '', own: true, active: true, count: 0, names: [], add: '', args: { ...D.new.tax }, ...v } );
	const putType = ( t ) => { const i = S.types.findIndex( ( x ) => ! x.own ); S.types.splice( i < 0 ? S.types.length : i, 0, t ); };
	const putTax = ( x ) => { const i = S.taxes.findIndex( ( y ) => ! y.own ); S.taxes.splice( i < 0 ? S.taxes.length : i, 0, x ); };
	function choose( k ) { const p = D.presets[ k ]; U.dlg = { k: 'add', i: k, plural: p ? p.type.plural : '', singular: p ? p.type.singular : '', slug: p ? p.type.slug : '', free: ! p, tax: !! p?.tax, fld: !! ( p && D.groups ), types: [] }; }
	function draft() {
		const d = U.dlg, tax = d.i === 'tax', slug = slugify( d.slug || d.singular, tax ? 32 : 20 );
		return ( tax ? newTax : newType )( { plural: d.plural.trim(), singular: d.singular.trim(), slug, rewrite: slugify( tax ? d.singular : d.plural, 60 ), types: d.types }, D.presets[ d.i ]?.type );
	}
	function dialog() {
		const d = U.dlg; if ( ! d ) { if ( dlg.open ) dlg.close(); dlg.innerHTML = ''; return; }
		dlg.classList.toggle( 'sm', d.k !== 'add' );
		const top = ( t ) => `<div class="cm-dt"><h2 id="cm-dt">${ t }</h2><button type="button" class="cm-kb" data-act="close" id="cm-dx" aria-label="${ e( __( 'Close', 'snn' ) ) }">${ ic( 'no-alt' ) }</button></div>`, cancel = `<button type="button" class="link" data-act="close">${ __( 'Cancel', 'snn' ) }</button>`;
		let h = '';
		if ( d.k === 'add' ) {
			const p = D.presets[ d.i ], tax = d.i === 'tax', o = draft(), er = d.plural ? problems( o ) : {}, page = ! tax && o.args.public && o.args.has_archive && D.pages[ o.rewrite ];
			d.err = ! o.plural || ! o.singular || Object.keys( er ).length > 0;
			const pick = ( k, i, t, s ) => `<button type="button" data-act="pick" data-v="${ k }" id="pk-${ k }" class="${ d.i === k ? 'on' : '' }" aria-pressed="${ d.i === k }">${ ic( i ) }<span><b>${ e( t ) }</b><small>${ e( s ) }</small></span></button>`;
			h = top( __( 'Add New', 'snn' ) ) + `<div class="cm-pick"><div class="cm-pl">${ pick( 'own', 'plus-alt2', __( 'Empty Post Type', 'snn' ), __( 'No preset', 'snn' ) ) }${ pick( 'tax', 'category', __( 'Taxonomy', 'snn' ), __( 'For existing post types', 'snn' ) ) }<h3>${ __( 'Presets', 'snn' ) }</h3>${ Object.entries( D.presets ).map( ( [ k, x ] ) => pick( k, x.type.icon, x.type.plural, used( x ) ? __( 'Slug already registered', 'snn' ) : holds( x ) ) ).join( '' ) }</div><div class="cm-pr">
			<div class="cm-g"><label class="cm-f"><span>${ __( 'Plural Label', 'snn' ) }</span><input type="text" data-d="plural" id="d-plural" value="${ e( d.plural ) }" placeholder="${ e( tax ? __( 'Regions', 'snn' ) : __( 'Recipes', 'snn' ) ) }"></label><label class="cm-f"><span>${ __( 'Singular Label', 'snn' ) }</span><input type="text" data-d="singular" id="d-singular" value="${ e( d.singular ) }" placeholder="${ e( tax ? __( 'Region', 'snn' ) : __( 'Recipe', 'snn' ) ) }"></label></div>
			${ o.slug ? `<div>${ __( 'Slug', 'snn' ) } <code>${ e( o.slug ) }</code> &nbsp; ${ o.args.public ? `${ __( 'Rewrite Slug', 'snn' ) } <code>${ e( o.rewrite ) }</code>` : '' }</div>` : '' }
			${ er.slug || er.rewrite ? `<div class="cm-msg err"><p>${ e( er.slug || er.rewrite ) }</p></div>` : page ? wa( `<p>${ e( sprintf( /* translators: 1: title of a page, 2: address */ __( 'The page “%1$s” already uses /%2$s/. Has Archive starts off.', 'snn' ), page, o.rewrite ) ) }</p>` ) : '' }
			${ tax ? `<fieldset><legend>${ __( 'Post Types', 'snn' ) }</legend><div class="cm-cks">${ S.types.map( ( t ) => `<div><label><input type="checkbox" data-dt="${ e( t.uid ) }" id="dt-${ e( t.uid ) }" ${ d.types.includes( t.uid ) ? 'checked' : '' }>${ e( t.plural ) }</label></div>` ).join( '' ) }</div></fieldset>` : '' }
			${ p ? `<div><h3>${ __( 'Included', 'snn' ) }</h3>${ p.tax ? `<label class="cm-inc"><input type="checkbox" data-dc="tax" ${ d.tax ? 'checked' : '' }><span><b>${ e( sprintf( /* translators: %s: name of a taxonomy */ __( 'Taxonomy: %s', 'snn' ), p.tax.plural ) ) }</b><small>${ e( p.tax.terms.join( ', ' ) ) }</small></span></label>` : '' }${ D.groups ? `<label class="cm-inc"><input type="checkbox" data-dc="fld" ${ d.fld ? 'checked' : '' }><span><b>${ e( sprintf( /* translators: %s: name of a field group */ __( 'Field Group: %s', 'snn' ), o.singular ) ) }</b><small>${ e( p.fields.map( ( f ) => f.label ).join( ', ' ) ) }</small></span></label>` : '' }</div>` : '' }</div></div><div class="cm-df"><button type="button" class="button button-primary" data-act="doadd" id="cm-doadd" ${ d.err ? 'disabled' : '' }>${ tax ? __( 'Add Taxonomy', 'snn' ) : __( 'Add Post Type', 'snn' ) }</button>${ cancel }</div>`;
		} else if ( d.k === 'del' ) {
			const o = one( d.v ), t = isType( d.v ), c = o.count || 0, opt = ( v, l, s, more ) => `<div class="cm-row"><input type="radio" name="cm-how" data-how="${ v }" id="h-${ v }" ${ d.how === v ? 'checked' : '' }><div><label for="h-${ v }"><b>${ l }</b></label><small>${ s }</small>${ more || '' }</div></div>`;
			h = top( e( sprintf( /* translators: %s: name of a post type or taxonomy */ __( 'Delete %s?', 'snn' ), o.plural || none() ) ) ) + `<div class="cm-db">${ isNew( o ) || ! c ? `<p>${ __( 'It is empty. Nothing else is affected.', 'snn' ) }</p>` : t ? `<fieldset><legend>${ e( sprintf( /* translators: %d: number of posts */ _n( '%d post uses this post type', '%d posts use this post type', c, 'snn' ), c ) ) }</legend>${ o.active ? opt( 'off', __( 'Deactivate only', 'snn' ), __( 'Not registered, but settings and posts are kept', 'snn' ) ) : '' }${ opt( 'convert', __( 'Convert posts to another post type', 'snn' ), __( 'Content and post meta are kept', 'snn' ), d.how === 'convert' ? `<select data-to aria-label="${ e( __( 'Target post type', 'snn' ) ) }">${ S.types.filter( ( x ) => x !== o && x.slug !== 'attachment' && ( x.own || x.args.public ) ).map( ( x ) => `<option value="${ e( x.uid ) }" ${ d.to === x.uid ? 'selected' : '' }>${ e( x.plural ) }</option>` ).join( '' ) }</select>` : '' ) }${ opt( 'keep', __( 'Delete the post type, keep posts in the database', 'snn' ), e( sprintf( /* translators: %s: slug */ __( 'Posts are back when “%s” is registered again', 'snn' ), o.was ) ) ) }</fieldset>` : `<p>${ e( sprintf( /* translators: 1: "3 terms", 2: slug */ __( 'Posts are not affected. %1$s stay in the database and are back when “%2$s” is registered again.', 'snn' ), nTerms( c ), o.was ) ) }</p>` }</div><div class="cm-df"><button type="button" class="button ${ d.how === 'off' ? 'button-primary' : 'cm-del' }" data-act="dodel">${ d.how === 'off' ? __( 'Deactivate', 'snn' ) : __( 'Delete', 'snn' ) }</button>${ cancel }</div>`;
		} else if ( d.k === 'icons' ) {
			const q = ( d.q || '' ).toLowerCase(), now = cur().icon;
			h = top( __( 'Dashicons', 'snn' ) ) + `<div class="cm-bar"><input type="search" data-iq id="cm-iq" placeholder="${ e( __( 'Search icons…', 'snn' ) ) }" aria-label="${ e( __( 'Search icons…', 'snn' ) ) }" value="${ e( d.q || '' ) }"></div><div class="cm-db cm-ig">${ D.icons.filter( ( i ) => i.includes( q ) ).map( ( i ) => `<button type="button" data-act="icon" data-v="${ i }" title="${ i }" aria-label="${ i }" aria-pressed="${ i === now }">${ ic( i ) }</button>` ).join( '' ) || `<p>${ __( 'No results.', 'snn' ) }</p>` }</div>`;
		}
		const y = $( '.cm-pl', dlg )?.scrollTop || 0; dlg.innerHTML = h; if ( ! dlg.open ) dlg.showModal(); if ( $( '.cm-pl', dlg ) ) $( '.cm-pl', dlg ).scrollTop = y;
	}

	/* ---------- drawing ---------- */
	function draw( focus ) {
		tipEl.hidden = true;
		const a = document.activeElement, id = focus || a?.id, sel = ! focus && a?.matches?.( 'input[type="text"],input[type="search"]' ) ? [ a.selectionStart, a.selectionEnd ] : null, d = dirty(), errs = [ ...S.types, ...S.taxes ].filter( isBad );
		app.innerHTML = ( U.note ? `<div class="cm-msg ${ U.note.kind }" role="${ U.note.kind === 'err' ? 'alert' : 'status' }"><p>${ e( U.note.text ) }</p>${ U.note.reload ? `<button type="button" class="button" data-act="reload">${ __( 'Reload', 'snn' ) }</button>` : `<button type="button" class="link" data-act="hide">${ __( 'Close', 'snn' ) }</button>` }</div>` : '' ) + list() + `<div class="cm-save ${ d ? 'on' : '' }"><button type="button" class="button button-primary" data-act="save" id="cm-save" ${ d && ! U.busy ? '' : 'disabled' }>${ U.busy ? __( 'Saving…', 'snn' ) : __( 'Save Changes', 'snn' ) }</button>${ d ? `<button type="button" class="link" data-act="discard">${ __( 'Discard', 'snn' ) }</button>` : '' }<span class="${ errs.length ? 'bad' : 'muted' }">${ errs.length ? e( sprintf( /* translators: %s: names */ __( 'Errors in: %s', 'snn' ), errs.map( ( o ) => o.plural || none() ).join( ', ' ) ) ) : d ? __( 'Unsaved changes', 'snn' ) : __( 'All changes saved', 'snn' ) }</span></div>`;
		dialog();
		const f = id && document.getElementById( id ); if ( f && f !== document.activeElement ) f.focus( { preventScroll: true } );
		if ( f && sel && f.setSelectionRange ) f.setSelectionRange( ...sel );
	}
	function toast( text, undo ) { clearTimeout( timer ); toastEl.innerHTML = `<span>${ e( text ) }</span>${ undo ? `<button type="button" data-act="undo">${ __( 'Undo', 'snn' ) }</button>` : '' }`; toastEl.hidden = false; timer = setTimeout( () => { toastEl.hidden = true; }, undo ? 9000 : 4500 ); }
	const reveal = ( id ) => requestAnimationFrame( () => document.getElementById( id )?.scrollIntoView( { block: 'nearest', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } ) );
	const openIt = ( u, at ) => { U.open = u; U.at = at || null; U.menu = null; };
	const say = ( o ) => { try { sessionStorage.setItem( NOTE, JSON.stringify( o ) ); } catch ( x ) {} };

	function send() {
		const err = [ ...S.types, ...S.taxes ].find( isBad );
		if ( err ) { openIt( err.uid, isType( err.uid ) ? null : err.types[ 0 ] ); toast( __( 'Not saved. Please fix the error first.', 'snn' ) ); const id = 'p-' + Object.keys( problems( err ) )[ 0 ]; reveal( id ); return id; }
		const slugOf = ( i ) => ( ty( i ) ? ty( i ).slug : i.slice( 2 ) ), types = S.types.filter( ( t ) => t.own ), taxes = S.taxes.filter( ( x ) => x.own );
		const pack = ( o, more ) => ( { slug: o.slug, was: o.was, plural: o.plural, singular: o.singular, rewrite: o.rewrite, active: o.active, args: o.args, ...more } );
		const data = { types: types.map( ( t ) => pack( t, { icon: t.icon, supports: SUP.map( ( s ) => s[ 0 ] ).filter( ( k ) => t.supports[ k ] ) } ) ), taxes: taxes.map( ( x ) => pack( x, { post_types: x.types.map( slugOf ), terms: words( x.add ) } ) ), convert: Object.fromEntries( Object.entries( S.convert ).map( ( [ from, to ] ) => [ from, slugOf( to ) ] ) ), presets: Object.fromEntries( Object.entries( S.presets ).filter( ( [ i ] ) => ty( i ) ).map( ( [ i, p ] ) => [ ty( i ).slug, { preset: p } ] ) ) };
		U.busy = true; U.note = null; U.bad = {};
		wp.apiFetch( { path: '/snn/v1/content-model', method: 'POST', data: { do: 'save', digest: D.digest, data: JSON.stringify( data ) } } ).then( () => {
			// The menu of the admin area changes too: the page loads again.
			const o = cur(); say( { kind: 'ok', text: __( 'Saved. Permalinks updated.', 'snn' ), open: o ? ( isType( o.uid ) ? 't:' : 'x:' ) + o.slug : null, at: U.at && ty( U.at ) ? 't:' + ty( U.at ).slug : null } );
			window.removeEventListener( 'beforeunload', leave ); window.location.reload();
		} ).catch( ( x ) => {
			U.busy = false; const bad = x.data?.problems || {};
			Object.entries( bad ).forEach( ( [ k, text ] ) => { const [ kind, i, field ] = k.split( '.' ), o = ( kind === 'types' ? types : taxes )[ i ]; if ( o ) ( U.bad[ o.uid ] = U.bad[ o.uid ] || {} )[ field ] = text; } );
			const o = [ ...types, ...taxes ].find( ( y ) => U.bad[ y.uid ] ); if ( o ) openIt( o.uid, isType( o.uid ) ? null : o.types[ 0 ] );
			U.note = { kind: 'err', text: x.message || __( 'Nothing was saved. Please try again.', 'snn' ), reload: x.data?.status === 409 }; draw(); app.scrollIntoView( { block: 'nearest' } );
		} );
	}
	const leave = ( ev ) => { if ( dirty() ) ev.preventDefault(); };
	const keep = () => { undoS = copy( S ); };

	const A = {
		open: ( v, b ) => { const at = b.dataset.at || null; if ( U.open === v && ( U.at || null ) === at ) { U.open = U.at = null; } else { openIt( v, at ); reveal( b.id ); } },
		edit: ( v, b ) => { openIt( v, b.dataset.at ); reveal( 'p-plural' ); }, menu: ( v ) => { U.menu = U.menu === v ? null : v; }, sys: () => { U.sys = ! U.sys; }, hide: () => { U.note = null; }, reload: () => { window.removeEventListener( 'beforeunload', leave ); window.location.reload(); },
		icons: () => { U.dlg = { k: 'icons' }; return 'cm-iq'; }, icon: ( v ) => { cur().icon = v; U.dlg = null; return 'cm-ico'; }, keep: () => { cur().args.has_archive = false; }, close: () => { const add = U.dlg?.k === 'add'; U.dlg = null; return add ? 'cm-add' : null; },
		add: ( v ) => { choose( v ); return 'd-plural'; }, pick: ( v ) => { choose( v ); return v === 'own' || v === 'tax' ? 'd-plural' : 'pk-' + v; },
		addtax: ( v ) => { const x = newTax( { plural: '', singular: '', slug: '', rewrite: '', types: [ v ] } ); putTax( x ); openIt( x.uid, v ); reveal( 'p-plural' ); return 'p-plural'; },
		doadd: () => {
			const d = U.dlg, p = D.presets[ d.i ], o = draft();
			if ( d.i === 'tax' ) { putTax( o ); openIt( o.uid, d.types[ 0 ] ); } else {
				delete o.types; if ( D.pages[ o.rewrite ] ) o.args.has_archive = false; putType( o ); if ( d.fld ) S.presets[ o.uid ] = d.i;
				if ( d.tax ) { const slug = fresh( p.tax.slug, 'taxes', 32 ); let way = slugify( p.tax.singular, 60 ); if ( [ ...S.types, ...S.taxes ].some( ( x ) => x.own && x.rewrite === way ) ) way = o.rewrite + '-' + way; putTax( newTax( { plural: p.tax.plural, singular: p.tax.singular, slug, rewrite: way, types: [ o.uid ], add: p.tax.terms.join( ', ' ) } ) ); }
				openIt( o.uid );
			}
			U.dlg = null; toast( sprintf( /* translators: %s: name */ __( '%s added, not saved yet.', 'snn' ), o.plural ) ); const id = ( d.i === 'tax' ? 'nx-' + o.uid + d.types[ 0 ] : 'nm-' + o.uid ); reveal( id ); return id;
		},
		dup: ( v ) => { const t = isType( v ), o = copy( one( v ) ), kind = t ? 'types' : 'taxes', max = t ? 20 : 32; o.uid = uid(); o.was = ''; o.count = 0; o.names = []; o.plural = sprintf( /* translators: %s: name */ __( '%s copy', 'snn' ), o.plural ); o.singular = sprintf( /* translators: %s: name */ __( '%s copy', 'snn' ), o.singular ); o.slug = fresh( slugify( o.slug + '-copy', max ), kind, max ); o.rewrite = o.slug; t ? putType( o ) : putTax( o ); if ( t ) S.taxes.forEach( ( x ) => { if ( x.own && x.types.includes( v ) ) x.types.push( o.uid ); } ); openIt( o.uid, t ? null : o.types[ 0 ] ); reveal( 'p-plural' ); return 'p-plural'; },
		del: ( v ) => { const o = one( v ); U.menu = null; U.dlg = { k: 'del', v, how: isType( v ) && o.count && o.active && ! isNew( o ) ? 'off' : 'keep', to: S.types.find( ( x ) => x.uid !== v && x.slug !== 'attachment' && ( x.own || x.args.public ) )?.uid }; },
		dodel: () => {
			const d = U.dlg, o = one( d.v ), t = isType( d.v ); keep(); U.dlg = null;
			if ( d.how === 'off' ) { o.active = false; toast( sprintf( /* translators: %s: name */ __( '%s deactivated, not saved yet.', 'snn' ), o.plural ), 1 ); return; }
			if ( t ) { S.types = S.types.filter( ( x ) => x !== o ); S.taxes.forEach( ( x ) => { if ( x.own ) x.types = x.types.filter( ( i ) => i !== o.uid ); } ); S.taxes = S.taxes.filter( ( x ) => x.types.length || ! isNew( x ) ); delete S.presets[ o.uid ]; if ( o.was && d.how === 'convert' ) { S.convert[ o.was ] = d.to; ty( d.to ).count = ( ty( d.to ).count || 0 ) + o.count; } } else S.taxes = S.taxes.filter( ( x ) => x !== o );
			// Posts that were to go to this type have to go somewhere else.
			Object.entries( S.convert ).forEach( ( [ from, to ] ) => { if ( to === o.uid ) { if ( d.how === 'convert' ) S.convert[ from ] = d.to; else delete S.convert[ from ]; } } );
			U.open = U.at = null; toast( sprintf( /* translators: %s: name */ __( '%s deleted, not saved yet.', 'snn' ), o.plural || none() ), 1 );
		},
		undo: () => { if ( undoS ) { S = undoS; undoS = null; U.open = null; toastEl.hidden = true; } }, discard: () => { keep(); S = copy( saved ); U.open = null; U.bad = {}; toast( __( 'Changes discarded.', 'snn' ), 1 ); },
		template: ( v ) => { if ( dirty() ) { toast( __( 'Save your changes first.', 'snn' ) ); return; } wp.apiFetch( { path: '/snn/v1/content-model', method: 'POST', data: { do: 'template', slug: v } } ).then( ( r ) => { window.location.href = r.url; } ).catch( ( x ) => toast( x.message ) ); },
		save: send,
	};

	/* ---------- events ---------- */
	const wrap = document.getElementById( 'snn-cm' );
	function showTip( b, pin ) { showTip.pin = pin ? b : null; if ( ! b ) { tipEl.hidden = true; return; } showTip.at = Date.now(); const host = dlg.open ? dlg : wrap; if ( tipEl.parentNode !== host ) host.append( tipEl ); tipEl.textContent = b.dataset.tip; tipEl.hidden = false; const r = b.getBoundingClientRect(), w = tipEl.offsetWidth, h = tipEl.offsetHeight; tipEl.style.left = Math.max( 8, Math.min( window.innerWidth - w - 8, r.left + r.width / 2 - w / 2 ) ) + 'px'; tipEl.style.top = ( r.top - h - 8 < 40 ? r.bottom + 8 : r.top - h - 8 ) + 'px'; }
	[ [ 'mouseover', 'mouseout' ], [ 'focusin', 'focusout' ] ].forEach( ( [ on, off ] ) => { wrap.addEventListener( on, ( ev ) => { const b = ev.target.closest( '.cm-q' ); if ( b ) showTip( b, showTip.pin === b ); } ); wrap.addEventListener( off, ( ev ) => { if ( ev.target.closest( '.cm-q' ) && ! showTip.pin ) showTip(); } ); } ); // A tap keeps it open until the next one.
	document.addEventListener( 'scroll', () => { if ( Date.now() - ( showTip.at || 0 ) > 400 ) showTip(); }, true );
	document.addEventListener( 'click', ( ev ) => { if ( U.menu && ! ev.target.closest( '.cm-km' ) ) { U.menu = null; draw(); } } );
	document.getElementById( 'cm-add' ).addEventListener( 'click', () => draw( A.add( 'own' ) ) );
	wrap.addEventListener( 'click', ( ev ) => {
		const q = ev.target.closest( '.cm-q' ); if ( q ) { showTip( q, true ); return; }
		showTip();
		if ( ev.target === dlg ) { U.dlg = null; draw(); return; }
		let b = ev.target.closest( '[data-act]' );
		if ( ! b && ! ev.target.closest( 'button,input,select,a,label,.cm-pop' ) ) { const l = ev.target.closest( '[data-line]' ); b = l && document.getElementById( l.dataset.line ); }
		if ( ! b ) return;
		if ( U.menu && b.dataset.act !== 'menu' ) U.menu = null;
		draw( A[ b.dataset.act ]( b.dataset.v, b ) || undefined );
	} );
	wrap.addEventListener( 'input', ( ev ) => {
		const t = ev.target, d = t.dataset, o = cur(), composing = ev.isComposing;
		if ( t.id === 'cm-q' ) U.q = t.value;
		else if ( 'iq' in d ) U.dlg.q = t.value;
		else if ( d.d ) { const g = U.dlg; g[ d.d ] = t.value; if ( d.d === 'singular' ) { g.typed = true; } else if ( ! g.typed && g.free ) g.singular = guessOne( t.value ); }
		else if ( d.p && o ) {
			const type = isType( o.uid ), max = type ? 20 : 32; o.auto = o.auto || ( isNew( o ) ? { singular: ! o.singular, slug: ! o.slug, rewrite: ! o.rewrite } : {} );
			o[ d.p ] = d.p === 'slug' ? t.value.toLowerCase().replace( /[^a-z0-9_-]+/g, '-' ).slice( 0, max ) : d.p === 'rewrite' ? t.value.toLowerCase().replace( /[^a-z0-9_/-]+/g, '-' ) : t.value; o.auto[ d.p ] = false; delete U.bad[ o.uid ];
			if ( d.p === 'plural' && o.auto.singular ) o.singular = guessOne( t.value );
			if ( o.auto.slug && [ 'plural', 'singular' ].includes( d.p ) ) o.slug = slugify( o.singular, max );
			if ( o.auto.rewrite && d.p !== 'rewrite' ) o.rewrite = type ? slugify( o.plural, 60 ) : o.slug;
		} else if ( 'terms' in d && o ) o.add = t.value;
		else return;
		if ( ! composing ) draw();
	} );
	wrap.addEventListener( 'compositionend', () => setTimeout( draw ) );
	wrap.addEventListener( 'change', ( ev ) => {
		const t = ev.target, d = t.dataset, o = cur();
		if ( d.sw ) { const x = one( d.sw ); x.active = t.checked; if ( ! x.active && x.count && isType( x.uid ) ) toast( sprintf( /* translators: 1: name, 2: number of posts */ _n( '%1$s inactive. %2$d post stays in the database.', '%1$s inactive. %2$d posts stay in the database.', x.count, 'snn' ), x.plural, x.count ) ); }
		else if ( d.c ) { const [ a, b ] = d.c.split( '.' ); if ( a === 'supports' ) { t.checked ? o.supports[ b ] = 1 : delete o.supports[ b ]; if ( b === 'editor' && ! t.checked ) delete o.supports.notes; } else o.args[ b ] = t.checked; delete U.bad[ o.uid ]; }
		else if ( d.use ) { o.types = t.checked ? [ ...o.types, d.use ] : o.types.filter( ( x ) => x !== d.use ); if ( ! o.types.includes( U.at ) ) U.at = o.types.find( ty ) || null; }
		else if ( d.link ) { if ( t.value ) tx( t.value ).types.push( d.link ); }
		else if ( d.dt ) U.dlg.types = t.checked ? [ ...U.dlg.types, d.dt ] : U.dlg.types.filter( ( x ) => x !== d.dt );
		else if ( d.dc ) U.dlg[ d.dc ] = t.checked;
		else if ( d.how ) U.dlg.how = d.how;
		else if ( 'to' in d ) { U.dlg.to = t.value; return; }
		else return;
		draw();
	} );
	dlg.addEventListener( 'cancel', ( ev ) => { ev.preventDefault(); draw( A.close() || undefined ); } );
	wrap.addEventListener( 'keydown', ( ev ) => {
		if ( ev.key === 'Escape' ) { showTip(); if ( U.menu ) { const id = 'kb-' + U.menu; U.menu = null; draw( id ); } }
		const g = ev.target.dataset?.grip;
		if ( g && ( ev.key === 'ArrowUp' || ev.key === 'ArrowDown' ) ) { ev.preventDefault(); const own = S.types.filter( ( t ) => t.own ), i = own.findIndex( ( t ) => t.uid === g ), j = i + ( ev.key === 'ArrowUp' ? -1 : 1 ); if ( own[ j ] ) { [ own[ i ], own[ j ] ] = [ own[ j ], own[ i ] ]; S.types = [ ...own, ...S.types.filter( ( t ) => ! t.own ) ]; draw(); } }
		if ( ev.key === 'Enter' && ev.target.dataset?.d && U.dlg && ! U.dlg.err ) { ev.preventDefault(); draw( A.doadd() ); }
	} );
	const clear = () => app.querySelectorAll( '.over' ).forEach( ( x ) => x.classList.remove( 'over' ) );
	app.addEventListener( 'dragstart', ( ev ) => { const g = ev.target.dataset?.grip; if ( g ) { drag = g; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData( 'text/plain', g ); ev.dataTransfer.setDragImage( ev.target.closest( '.cm-ln' ), 10, 10 ); } } );
	app.addEventListener( 'dragover', ( ev ) => { const r = drag && ev.target.closest( '[data-row]' ); if ( r ) { ev.preventDefault(); clear(); r.classList.add( 'over' ); } } );
	app.addEventListener( 'drop', ( ev ) => { const r = drag && ev.target.closest( '[data-row]' ); if ( r ) { ev.preventDefault(); if ( r.dataset.row !== drag ) { const t = ty( drag ); S.types = S.types.filter( ( x ) => x !== t ); S.types.splice( S.types.findIndex( ( x ) => x.uid === r.dataset.row ), 0, t ); } } drag = null; draw(); } );
	app.addEventListener( 'dragend', () => { drag = null; clear(); } );
	window.addEventListener( 'beforeunload', leave );
	try { const m = JSON.parse( sessionStorage.getItem( NOTE ) ); sessionStorage.removeItem( NOTE ); if ( m ) { U.note = m; if ( m.open && one( m.open ) ) openIt( m.open, m.at ); } } catch ( x ) {}
	draw();
} )();

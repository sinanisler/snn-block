/* SNN Settings → Admin Design. The data comes from admin.php (window.snnDesign). Nothing is stored before Save. */
( function () {
	'use strict';
	const { __, _n, sprintf } = wp.i18n;
	const D = window.snnDesign, root = document.getElementById( 'snn-ad-app' );
	if ( ! D || ! root ) return;
	const $ = ( id ) => document.getElementById( 'ad-' + id );
	const e = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } )[ c ] );
	const clone = ( x ) => JSON.parse( JSON.stringify( x ) );
	const NOTE = 'snn-ad-note';

	/** Makes an element: props, attributes, data-*; text; into a parent. */
	function mk( tag, props, parent ) {
		const el = document.createElement( tag );
		Object.entries( props || {} ).forEach( ( [ k, v ] ) => {
			if ( v === undefined ) return;
			if ( k === 'text' ) el.textContent = v;
			else if ( k === 'data' ) Object.assign( el.dataset, v );
			else if ( k in el && k !== 'style' && k !== 'role' && k !== 'list' ) el[ k ] = v;
			else el.setAttribute( k, v );
		} );
		parent && parent.append( el );
		return el;
	}
	const icon = ( name, parent ) => ( /^(data:|https?:)/.test( name ) ? mk( 'img', { src: name, alt: '', className: 'im' }, parent ) : mk( 'span', { className: 'dashicons dashicons-' + name, 'aria-hidden': 'true' }, parent ) );

	/** The icon as it stands in the real menu: WordPress and some plugins draw it there. */
	const drawn = {};
	Object.entries( D.entries ).forEach( ( [ k, x ] ) => {
		const box = x.id && ! D.settings.menu.items[ k ]?.icon && document.getElementById( x.id )?.querySelector( '.wp-menu-image' );
		if ( ! box ) return;
		const svg = box.querySelector( 'svg' ), bg = getComputedStyle( box ).backgroundImage;
		if ( svg ) drawn[ k ] = () => { const s = svg.cloneNode( true ); s.setAttribute( 'class', 'svgi' ); return s; };
		else if ( bg && bg !== 'none' ) drawn[ k ] = () => mk( 'span', { className: 'svgi', style: `background:${ bg.replace( /"/g, "'" ) } center/contain no-repeat` } );
	} );
	const iconFor = ( k, parent ) => ( drawn[ k ] && ! S.menu.items[ k ]?.icon ? parent.append( drawn[ k ]() ) : icon( iconOf( k ), parent ) );

	/* ---------- state ---------- */
	const STD = D.standard.menu.size, PRE = { compact: { w: 160, py: 3, fs: 13, is: 16, px: 10, sp: 2, g: 4 }, standard: STD, roomy: { w: 220, py: 11, fs: 15, is: 20, px: 14, sp: 6, g: 16 } };
	// PHP sends an empty list where an object is meant.
	const obj = ( x ) => ( Array.isArray( x ) ? Object.assign( {}, x ) : x || {} );
	const S = clone( D.settings );
	S.menu.items = obj( S.menu.items );
	Object.values( S.menu.items ).forEach( ( i ) => { i.hide = obj( i.hide ); } );
	S.dash.boxes = obj( S.dash.boxes );
	S.menu.tree = clone( D.tree );
	S.title = D.title;
	let saved, hist = [], tab = [ 'brand', 'menu', 'login', 'dash' ].includes( location.hash.slice( 1 ) ) ? location.hash.slice( 1 ) : 'brand', part = 'size', open = '', role = D.roles.administrator ? 'administrator' : Object.keys( D.roles )[ 0 ], phone = window.innerWidth < 760, act = '', busy = false;
	const snap = () => JSON.stringify( S );
	const dirty = () => snap() !== saved;
	function push( from ) { const c = from || snap(); if ( hist[ hist.length - 1 ] !== c ) hist.push( c ); if ( hist.length > 60 ) hist.shift(); }
	const restore = ( json ) => { const o = JSON.parse( json ); Object.keys( S ).forEach( ( k ) => delete S[ k ] ); Object.assign( S, o ); };
	const item = ( k ) => ( S.menu.items[ k ] = S.menu.items[ k ] || { hide: {} } );
	const linkOf = ( k ) => S.menu.links.find( ( l ) => l.id === k );
	const E = ( k ) => D.entries[ k ];
	const name = ( k ) => ( linkOf( k ) ? linkOf( k ).name : S.menu.items[ k ]?.name || E( k )?.n || '' );
	const iconOf = ( k ) => ( linkOf( k ) ? linkOf( k ).icon || 'admin-links' : S.menu.items[ k ]?.icon || E( k )?.i || 'admin-generic' );
	const hideOf = ( k ) => S.menu.items[ k ]?.hide?.[ role ] || '';
	const may = ( k ) => !! linkOf( k ) || ( E( k )?.r || [] ).includes( role );
	const exists = ( k ) => !! linkOf( k ) || !! E( k );
	const safe = ( k ) => role === 'administrator' && [ 'snn-settings', 'snn-settings>snn-admin-design' ].includes( k );

	/* ---------- the frame, drawn once ---------- */
	const field = ( id, label, type, more ) => `<label class="t"><span>${ label }</span>${ type === 'area' ? `<textarea id="ad-${ id }" rows="2"></textarea>` : `<input type="text" id="ad-${ id }" ${ more || '' }>` }</label>`;
	const check = ( id, label ) => `<label class="ck"><input type="checkbox" id="ad-${ id }"> ${ label }</label>`;
	const colour = ( id, label ) => `<div class="col"><label for="ad-${ id }">${ label }</label><button type="button" class="link" id="ad-${ id }-0">${ __( 'Standard', 'snn' ) }</button><input type="color" id="ad-${ id }"></div>`;
	const picture = ( id, label ) => `<div class="t"><span>${ label }</span><div class="row"><img class="th" id="ad-${ id }-v" alt="" hidden><button type="button" class="button" id="ad-${ id }">${ __( 'Choose picture', 'snn' ) }</button><button type="button" class="link" id="ad-${ id }-0">${ __( 'Remove', 'snn' ) }</button></div></div>`;
	const TABS = { brand: __( 'Brand', 'snn' ), menu: __( 'Menu', 'snn' ), login: __( 'Login', 'snn' ), dash: __( 'Dashboard', 'snn' ) };
	const PARTS = { size: __( 'Size', 'snn' ), order: __( 'Order and names', 'snn' ), bar: __( 'Top bar', 'snn' ), roles: __( 'Roles', 'snn' ) };
	root.innerHTML = `<div id="ad-note" aria-live="polite"></div>
	<div class="head"><label>${ __( 'Show as', 'snn' ) } <select id="ad-role">${ Object.entries( D.roles ).map( ( [ k, l ] ) => `<option value="${ e( k ) }">${ e( l ) }</option>` ).join( '' ) }</select></label><button type="button" class="button" id="ad-undo">${ __( 'Undo', 'snn' ) }</button><button type="button" class="button" id="ad-reset">${ __( 'WordPress standard', 'snn' ) }</button></div>
	<div class="wrapx"><section class="panel"><div class="tabs" role="tablist">${ Object.entries( TABS ).map( ( [ k, l ] ) => `<button type="button" role="tab" id="ad-tab-${ k }" data-tab="${ k }">${ l }</button>` ).join( '' ) }</div>
	<div class="pn" data-pane="brand"><p>${ __( 'Set once. The menu, the login page and the dashboard use it.', 'snn' ) }</p>${ field( 'name', __( 'Name', 'snn' ), '', `placeholder="${ e( D.site ) }"` ) }${ picture( 'logo', __( 'Logo', 'snn' ) ) }${ check( 'inmenu', __( 'Show above the menu too', 'snn' ) ) }
		<h3>${ __( 'Colors', 'snn' ) }</h3>${ colour( 'cmenu', __( 'Menu and top bar', 'snn' ) ) }${ colour( 'csub', __( 'Submenu', 'snn' ) ) }${ colour( 'cactive', __( 'Active entry and buttons', 'snn' ) ) }<p>${ __( 'Text turns black or white by itself, so it stays readable.', 'snn' ) }</p>
		<h3>${ __( 'Texts', 'snn' ) }</h3>${ field( 'footer', __( 'Footer in the admin area', 'snn' ), 'area' ) }${ field( 'title', __( 'Name of the SNN Settings', 'snn' ) ) }${ check( 'plain', __( 'Take “WordPress” and its version out of titles and footer', 'snn' ) ) }</div>
	<div data-pane="menu"><div class="pn pn0"><div class="seg">${ Object.entries( PARTS ).map( ( [ k, l ] ) => `<button type="button" data-part="${ k }">${ l }</button>` ).join( '' ) }</div></div>
		<div class="pn" data-sub="size"><div class="seg" id="ad-pre"></div><div id="ad-sl"></div>
			<label class="t"><span>${ __( 'Menu', 'snn' ) }</span><select id="ad-mode"><option value="">${ __( 'Open, with names', 'snn' ) }</option><option value="1">${ __( 'Icons only', 'snn' ) }</option></select></label>
			<label class="t"><span>${ __( 'Submenus', 'snn' ) }</span><select id="ad-subs"><option value="active">${ __( 'Open only where you are', 'snn' ) }</option><option value="all">${ __( 'All open', 'snn' ) }</option><option value="none">${ __( 'Closed', 'snn' ) }</option></select></label>
			${ check( 'titles', __( 'Titles above the groups', 'snn' ) ) }${ check( 'counters', __( 'Counters, such as new comments', 'snn' ) ) }<p>${ __( 'Phones keep the normal sizes: low entries are hard to tap.', 'snn' ) }</p></div>
		<div class="pn" data-sub="order"><p>${ __( 'Drag the dots, or use the arrows. The eye hides an entry for the role chosen above. The three dots open everything else.', 'snn' ) }</p><div id="ad-list"></div><div class="row"><button type="button" class="button" id="ad-addl">${ __( 'Add link', 'snn' ) }</button><button type="button" class="button" id="ad-addd">${ __( 'Add divider', 'snn' ) }</button></div><p class="soft">${ __( 'If the menu ever goes wrong, this address shows you the plain one for an hour:', 'snn' ) } <code>${ e( D.rescue ) }</code></p></div>
		<div class="pn" data-sub="bar"><p>${ __( 'What everybody sees at the top, in the admin area and on the website.', 'snn' ) }</p><div id="ad-bars"></div><h3>${ __( 'Own links', 'snn' ) }</h3><div id="ad-blinks"></div><button type="button" class="button" id="ad-addb">${ __( 'Add link', 'snn' ) }</button><h3>${ __( 'On the website', 'snn' ) }</h3>${ check( 'toggle', __( 'Button to hide the bar (also Ctrl+I)', 'snn' ) ) }${ check( 'mega', __( 'The whole admin menu as a drop-down, for administrators', 'snn' ) ) }</div>
		<div class="pn" data-sub="roles"><p>${ __( 'Forms of the website still work for people without the admin area.', 'snn' ) }</p><table class="roles"><thead><tr><th>${ __( 'Role', 'snn' ) }</th><th>${ __( 'Top bar on the website', 'snn' ) }</th><th>${ __( 'Admin area', 'snn' ) }</th></tr></thead><tbody id="ad-rt"></tbody></table></div></div>
	<div class="pn" data-pane="login"><label class="t"><span>${ __( 'Layout', 'snn' ) }</span><select id="ad-lay"><option value="center">${ __( 'Form in the middle', 'snn' ) }</option><option value="left">${ __( 'Form left, picture right', 'snn' ) }</option><option value="right">${ __( 'Form right, picture left', 'snn' ) }</option></select></label>${ picture( 'limg', __( 'Background picture', 'snn' ) ) }${ colour( 'lcol', __( 'Background color', 'snn' ) ) }${ field( 'ltext', __( 'Text under the form', 'snn' ), 'area' ) }${ field( 'llink', __( 'The logo leads to', 'snn' ), '', `placeholder="${ e( D.home ) }"` ) }${ check( 'lback', __( 'Link back to the website', 'snn' ) ) }${ check( 'llang', __( 'Choice of language', 'snn' ) ) }<p>${ __( 'Logo and button color come from Brand.', 'snn' ) } ${ D.security ? `<a href="${ e( D.security ) }">${ __( 'Robots check, login limit, hidden address and redirect: Security', 'snn' ) }</a>` : '' }</p></div>
	<div class="pn" data-pane="dash">${ field( 'welcome', __( 'Welcome', 'snn' ), '', `placeholder="${ e( __( 'Good to see you, {first_name}', 'snn' ) ) }"` ) }<p>${ __( '{first_name} becomes the name of the person.', 'snn' ) }</p><h3>${ __( 'Large buttons', 'snn' ) }</h3><div id="ad-btns"></div><button type="button" class="button" id="ad-addq">${ __( 'Add button', 'snn' ) }</button>
		<h3>${ __( 'Boxes', 'snn' ) }</h3><div class="seg" id="ad-mode2"></div><div id="ad-boxes"></div>
		<h3>${ __( 'Own content', 'snn' ) }</h3>${ field( 'dtitle', __( 'Heading', 'snn' ) ) }<textarea id="ad-dtext" rows="8" aria-label="${ e( __( 'Own content', 'snn' ) ) }"></textarea><p>${ __( 'Formatted text, pictures, HTML and shortcodes. {first_name} and {homepage_url} work here too.', 'snn' ) }</p><div class="t"><span>${ __( 'Who sees it', 'snn' ) }</span><div id="ad-droles" class="chips"></div></div></div>
	</section><section class="pv" id="ad-pv" aria-label="${ e( __( 'Preview', 'snn' ) ) }"><div id="ad-adm"><div class="bar" id="ad-bar"></div><div class="bd"><nav class="mn" id="ad-mn" aria-label="${ e( __( 'Preview of the menu', 'snn' ) ) }"></nav><div class="ct" id="ad-ct"></div></div></div><div class="lgw" id="ad-lgw"><div id="ad-lgf"></div></div><div class="st"><span id="ad-st" aria-live="polite"></span><span id="ad-dev"><button type="button" class="button" data-dev="0">${ __( 'Computer', 'snn' ) }</button> <button type="button" class="button" data-dev="1">${ __( 'Phone', 'snn' ) }</button></span></div></section></div>
	<div class="save" id="ad-save"><button type="button" class="button button-primary" id="ad-go">${ __( 'Save changes', 'snn' ) }</button><span id="ad-state"></span></div><button type="button" class="button button-primary" id="ad-jump">${ __( 'See the preview', 'snn' ) }</button>`;

	/* ---------- small parts ---------- */
	function lum( h ) { const v = [ 1, 3, 5 ].map( ( i ) => { const x = parseInt( h.substr( i, 2 ), 16 ) / 255; return x <= .03928 ? x / 12.92 : Math.pow( ( x + .055 ) / 1.055, 2.4 ); } ); return .2126 * v[ 0 ] + .7152 * v[ 1 ] + .0722 * v[ 2 ]; }
	const on = ( h ) => ( 1.05 / ( lum( h ) + .05 ) >= ( lum( h ) + .05 ) / .05 ? '#ffffff' : '#000000' );
	const darker = ( h, p ) => '#' + [ 1, 3, 5 ].map( ( i ) => Math.round( parseInt( h.substr( i, 2 ), 16 ) * ( 1 - p ) ).toString( 16 ).padStart( 2, '0' ) ).join( '' );
	/** A text field: one step of Undo for one visit of the field. */
	function bind( el, get, set ) {
		el.value = get();
		let p;
		el.onfocus = () => { p = snap(); };
		el.oninput = () => { set( el.value ); show(); };
		el.onchange = () => { if ( p && p !== snap() ) push( p ); p = snap(); bar(); };
	}
	function tick( el, get, set, after ) { el.checked = !! get(); el.onchange = () => { push(); set( el.checked ); after ? after() : show(); bar(); }; }
	function choose( el, get, set ) { el.value = get(); el.onchange = () => { push(); set( el.value ); show(); bar(); }; }
	function hue( id, get, set, std ) {
		const el = $( id ), no = $( id + '-0' );
		el.value = get() || std; no.hidden = ! get();
		let p;
		el.onfocus = el.onclick = () => { p = snap(); };
		el.oninput = () => { set( el.value ); no.hidden = false; show(); };
		el.onchange = () => { if ( p && p !== snap() ) push( p ); p = snap(); bar(); };
		no.onclick = () => { push(); set( '' ); draw(); };
	}
	function pick( id, get, set, title ) {
		const v = $( id + '-v' ), no = $( id + '-0' );
		v.hidden = no.hidden = ! get(); if ( get() ) v.src = get(); else v.removeAttribute( 'src' );
		$( id ).onclick = () => {
			const f = wp.media( { title, library: { type: 'image' }, multiple: false } );
			f.on( 'select', () => { push(); set( f.state().get( 'selection' ).first().toJSON().url ); draw(); } );
			f.open();
		};
		no.onclick = () => { push(); set( '' ); draw(); };
	}
	function iconButton( parent, get, set, label, k ) {
		const b = mk( 'button', { type: 'button', className: 'icb', title: __( 'Change icon', 'snn' ), 'aria-label': label }, parent );
		k ? iconFor( k, b ) : icon( get(), b );
		b.onclick = () => {
			const d = mk( 'dialog', { className: 'icons' }, root ), h = mk( 'div', { className: 'row' }, d ), q = mk( 'input', { type: 'search', placeholder: __( 'Search icons', 'snn' ), 'aria-label': __( 'Search icons', 'snn' ) }, h );
			mk( 'button', { type: 'button', className: 'button', text: __( 'Close', 'snn' ) }, h ).onclick = () => d.close();
			const g = mk( 'div', { className: 'grid' }, d );
			const fill = () => { g.textContent = ''; D.icons.filter( ( n ) => n.includes( q.value.toLowerCase().trim() ) ).forEach( ( n ) => { const x = mk( 'button', { type: 'button', title: n, 'aria-label': n, 'aria-pressed': String( n === get() ) }, g ); icon( n, x ); x.onclick = () => { push(); set( n ); d.close(); draw(); }; } ); };
			q.oninput = fill; fill(); d.onclose = () => d.remove(); d.showModal(); q.focus();
		};
	}
	function chips( box, get, set, empty ) {
		box.textContent = '';
		Object.entries( D.roles ).forEach( ( [ k, l ] ) => {
			const c = mk( 'label', {}, box ), i = mk( 'input', { type: 'checkbox', checked: get().includes( k ) }, c );
			c.append( ' ' + l );
			i.onchange = () => { push(); set( i.checked ? [ ...get(), k ] : get().filter( ( x ) => x !== k ) ); show(); bar(); };
		} );
		empty && mk( 'small', { text: empty }, box );
	}

	/* ---------- size ---------- */
	const SL = [ [ 'w', __( 'Menu width', 'snn' ), 1 ], [ 'py', __( 'Entry height', 'snn' ), 1 ], [ 'fs', __( 'Text size', 'snn' ), .5 ], [ 'is', __( 'Icon size', 'snn' ), 1 ], [ 'px', __( 'Space left', 'snn' ), 1 ], [ 'sp', __( 'Submenu height', 'snn' ), 1 ], [ 'g', __( 'Space between groups', 'snn' ), 1 ] ];
	const same = ( a, b ) => SL.every( ( [ k ] ) => +a[ k ] === +b[ k ] );
	function presets() {
		const box = $( 'pre' ); box.textContent = '';
		[ [ 'compact', __( 'Compact', 'snn' ) ], [ 'standard', __( 'Standard', 'snn' ) ], [ 'roomy', __( 'Roomy', 'snn' ) ] ].forEach( ( [ k, l ] ) => { mk( 'button', { type: 'button', text: l, 'aria-pressed': String( same( PRE[ k ], S.menu.size ) ) }, box ).onclick = () => { push(); S.menu.size = clone( PRE[ k ] ); draw(); }; } );
	}
	function size() {
		presets();
		const box = $( 'sl' ); box.textContent = '';
		SL.forEach( ( [ k, label, step ] ) => {
			const [ min, max ] = D.limits[ k ], d = mk( 'div', { className: 's' }, box ); mk( 'label', { text: label, htmlFor: 'ad-r-' + k }, d );
			const r = mk( 'input', { type: 'range', min, max, step, id: 'ad-r-' + k }, d ), n = mk( 'input', { type: 'number', min, max, step, 'aria-label': sprintf( /* translators: %s: name of a size */ __( '%s in pixels', 'snn' ), label ) }, d ); mk( 'i', { text: 'px' }, d );
			r.value = n.value = S.menu.size[ k ];
			let first = true;
			const set = ( ev ) => {
				let v = parseFloat( ev.target.value );
				if ( isNaN( v ) ) { if ( ev.type === 'change' ) n.value = S.menu.size[ k ]; return; }
				if ( ev.target === n && ev.type === 'input' && ( v < min || v > max ) ) return;
				v = Math.min( max, Math.max( min, v ) );
				if ( first && v !== +S.menu.size[ k ] ) { push(); first = false; }
				S.menu.size[ k ] = v; r.value = v; if ( ev.target !== n || ev.type === 'change' ) n.value = v;
				presets(); show();
			};
			r.oninput = n.oninput = set; r.onchange = n.onchange = ( ev ) => { set( ev ); first = true; bar(); };
		} );
		$( 'mode' ).value = S.menu.icons_only ? '1' : ''; $( 'mode' ).onchange = () => { push(); S.menu.icons_only = !! $( 'mode' ).value; show(); bar(); };
		choose( $( 'subs' ), () => S.menu.subs, ( v ) => { S.menu.subs = v; } );
		tick( $( 'titles' ), () => S.menu.titles, ( v ) => { S.menu.titles = v; } );
		tick( $( 'counters' ), () => S.menu.counters, ( v ) => { S.menu.counters = v; } );
	}

	/* ---------- order ---------- */
	const at = ( k ) => { for ( let i = 0; i < S.menu.tree.length; i++ ) { const x = S.menu.tree[ i ]; if ( x.k === k ) return [ S.menu.tree, i, null ]; const j = ( x.s || [] ).indexOf( k ); if ( j > -1 ) return [ x.s, j, x ]; } };
	const take = ( k ) => { const f = at( k ), x = f[ 0 ].splice( f[ 1 ], 1 )[ 0 ]; return typeof x === 'string' ? { k: x, s: [] } : x; };
	function place( k, target, before ) {
		const f = at( k ), t = at( target );
		if ( ! f || ! t || k === target || t[ 2 ]?.k === k ) return;
		const x = f[ 2 ] ? null : f[ 0 ][ f[ 1 ] ];
		if ( t[ 2 ] && x && ( x.div || x.s.length ) ) { say( x.div ? __( 'A divider stays in the main menu.', 'snn' ) : __( 'An entry with its own submenu stays in the main menu.', 'snn' ), 'wa' ); return; }
		push();
		const y = take( k ), n = at( target );
		n[ 0 ].splice( n[ 1 ] + ( before ? 0 : 1 ), 0, n[ 2 ] ? y.k : y );
		draw();
	}
	function step( k, d ) {
		const f = at( k ), to = f[ 1 ] + d;
		if ( to < 0 || to >= f[ 0 ].length ) return;
		push(); f[ 0 ].splice( to, 0, f[ 0 ].splice( f[ 1 ], 1 )[ 0 ] ); draw();
		const b = [ ...$( 'list' ).querySelectorAll( '.it' ) ].find( ( x ) => x.dataset.k === k )?.querySelector( `[data-d="${ d }"]` );
		b && ! b.disabled && b.focus();
	}
	function drag( h, row, k ) {
		h.onpointerdown = ( ev ) => {
			ev.preventDefault();
			let t = null, before = true;
			row.classList.add( 'drag' );
			const clear = () => root.querySelectorAll( '.up,.dn' ).forEach( ( x ) => x.classList.remove( 'up', 'dn' ) );
			const move = ( m ) => {
				clear(); t = null;
				const el = document.elementFromPoint( m.clientX, m.clientY )?.closest( '#ad-list .it' );
				if ( el && el !== row ) { const r = el.getBoundingClientRect(); before = m.clientY < r.top + r.height / 2; t = el.dataset.k; el.classList.add( before ? 'up' : 'dn' ); }
				if ( m.clientY < 60 ) window.scrollBy( 0, -14 );
				if ( m.clientY > window.innerHeight - 70 ) window.scrollBy( 0, 14 );
			};
			const end = ( u ) => { removeEventListener( 'pointermove', move ); removeEventListener( 'pointerup', end ); removeEventListener( 'pointercancel', end ); clear(); row.classList.remove( 'drag' ); if ( t && u.type === 'pointerup' ) place( k, t, before ); };
			addEventListener( 'pointermove', move ); addEventListener( 'pointerup', end ); addEventListener( 'pointercancel', end );
		};
	}
	function line( x, parent, box ) {
		const div = ! parent && x.div, k = parent ? x : x.k;
		if ( ! div && ! exists( k ) ) return;
		const hid = div ? '' : hideOf( k ), cannot = ! div && ! may( k ), own = linkOf( k ), row = mk( 'div', { className: 'it' + ( parent ? ' sub' : '' ) + ( hid || cannot ? ' off' : '' ) + ( div ? ' div' : '' ), data: { k } }, box ), ln = mk( 'div', { className: 'ln' }, row );
		drag( mk( 'span', { className: 'hd', text: '⠿', title: __( 'Drag', 'snn' ), 'aria-hidden': 'true' }, ln ), row, k );
		if ( parent || div ) mk( 'span', {}, ln );
		else iconButton( ln, () => iconOf( k ), ( v ) => { own ? own.icon = v : item( k ).icon = v; }, sprintf( /* translators: %s: name of a menu entry */ __( 'Icon of %s', 'snn' ), name( k ) ), k );
		const orig = div ? '' : own ? own.name : E( k ).n, i = mk( 'input', { type: 'text', placeholder: div ? __( 'Divider, title if you like', 'snn' ) : orig, 'aria-label': div ? __( 'Title of the divider', 'snn' ) : sprintf( /* translators: %s: name of a menu entry */ __( 'Name of %s', 'snn' ), orig ) }, ln );
		bind( i, () => ( div ? x.t : name( k ) ), ( v ) => { if ( div ) x.t = v; else if ( own ) own.name = v; else if ( v.trim() && v !== orig ) item( k ).name = v; else if ( S.menu.items[ k ] ) delete S.menu.items[ k ].name; } );
		const a = mk( 'span', { className: 'ac' }, ln ), f = at( k ), label = div ? __( 'divider', 'snn' ) : name( k );
		const ib = ( ic, title, fn, no, data ) => { const b = mk( 'button', { type: 'button', className: 'ic', title, 'aria-label': title + ': ' + label, disabled: !! no, data }, a ); icon( ic, b ); b.onclick = fn; return b; };
		if ( D.new.includes( k ) ) mk( 'em', { className: 'new', text: __( 'new', 'snn' ) }, a );
		ib( 'arrow-up-alt2', __( 'Up', 'snn' ), () => step( k, -1 ), f[ 1 ] === 0, { d: -1 } );
		ib( 'arrow-down-alt2', __( 'Down', 'snn' ), () => step( k, 1 ), f[ 1 ] === f[ 0 ].length - 1, { d: 1 } );
		if ( div ) mk( 'span', { className: 'gap' }, a );
		else ib( hid || cannot ? 'hidden' : 'visibility', cannot ? __( 'This role has no right for it', 'snn' ) : safe( k ) ? __( 'Always there for administrators', 'snn' ) : hid ? __( 'Show', 'snn' ) : __( 'Hide', 'snn' ), () => { push(); const h = item( k ); h.hide = h.hide || {}; if ( hid ) delete h.hide[ role ]; else h.hide[ role ] = 'hide'; draw(); }, cannot || safe( k ) ).setAttribute( 'aria-pressed', String( !! hid ) );
		ib( 'ellipsis', __( 'More', 'snn' ), () => { open = open === k ? '' : k; list(); } ).setAttribute( 'aria-expanded', String( open === k ) );
		if ( open === k ) more( k, x, parent, div, own, hid, row, orig );
		if ( ! parent && x.s && x.s.length && ( open === k || x.s.includes( open ) ) ) x.s.forEach( ( y ) => line( y, x, box ) );
	}
	function more( k, x, parent, div, own, hid, row, orig ) {
		const o = mk( 'div', { className: 'more' }, row );
		if ( hid && role !== 'administrator' && k !== 'index.php' && ! own ) {
			const l = mk( 'label', {}, o ), c = mk( 'input', { type: 'checkbox', checked: hid === 'block' }, l );
			l.append( ' ' + __( 'Close the page too', 'snn' ) ); c.onchange = () => { push(); item( k ).hide[ role ] = c.checked ? 'block' : 'hide'; bar(); };
		}
		if ( own ) {
			const l = mk( 'label', { className: 'wide' }, o ); l.append( __( 'Address', 'snn' ) + ' ' ); bind( mk( 'input', { type: 'text', placeholder: 'https://' }, l ), () => own.url, ( v ) => { own.url = v; } );
			const b = mk( 'label', {}, o ), c = mk( 'input', { type: 'checkbox' }, b ); b.append( ' ' + __( 'Open in a new tab', 'snn' ) ); tick( c, () => own.blank, ( v ) => { own.blank = v; } );
		}
		if ( ! div && ( parent || ! x.s.length ) ) {
			const l = mk( 'label', {}, o ); l.append( __( 'Place', 'snn' ) + ' ' ); const s = mk( 'select', {}, l );
			s.add( new Option( __( 'Main menu', 'snn' ), '' ) );
			S.menu.tree.forEach( ( q ) => { if ( ! q.div && q.k !== k && exists( q.k ) ) s.add( new Option( sprintf( /* translators: %s: name of a menu entry */ __( 'Under %s', 'snn' ), name( q.k ) ), q.k ) ); } );
			s.value = parent ? parent.k : '';
			s.onchange = () => { push(); const y = take( k ); if ( s.value ) S.menu.tree.find( ( q ) => q.k === s.value ).s.push( k ); else S.menu.tree.splice( S.menu.tree.indexOf( parent ) + 1, 0, y ); draw(); };
		}
		if ( ! div && ! own && ( S.menu.items[ k ]?.name || S.menu.items[ k ]?.icon ) ) mk( 'button', { type: 'button', className: 'button', text: sprintf( /* translators: %s: name of a menu entry */ __( 'Back to “%s” and its icon', 'snn' ), orig ) }, o ).onclick = () => { push(); delete S.menu.items[ k ].name; delete S.menu.items[ k ].icon; draw(); };
		if ( div || own ) mk( 'button', { type: 'button', className: 'button', text: __( 'Remove', 'snn' ) }, o ).onclick = () => { push(); take( k ); S.menu.links = S.menu.links.filter( ( l ) => l.id !== k ); open = ''; draw(); };
		if ( ! parent && x.s && x.s.length > 1 ) mk( 'small', { text: __( 'A click on the main entry opens the first one below it.', 'snn' ) }, o );
	}
	function list() { const b = $( 'list' ); b.textContent = ''; S.menu.tree.forEach( ( x ) => line( x, null, b ) ); }

	/* ---------- top bar, roles ---------- */
	function rows( box, items, build ) { box.textContent = ''; items.forEach( ( x, i ) => { const r = mk( 'div', { className: 'q' }, box ); build( x, i, r ); mk( 'button', { type: 'button', className: 'ic', title: __( 'Remove', 'snn' ), 'aria-label': __( 'Remove', 'snn' ) + ': ' + x.name }, r ).append( icon( 'no-alt' ) ); r.lastChild.onclick = () => { push(); items.splice( i, 1 ); draw(); }; } ); }
	function barPane() {
		const b = $( 'bars' ); b.textContent = '';
		Object.entries( D.bar ).forEach( ( [ id, l ] ) => { const c = mk( 'label', { className: 'ck' }, b ), i = mk( 'input', { type: 'checkbox' }, c ); c.append( ' ' + l ); tick( i, () => ! S.bar.hide.includes( id ), ( v ) => { S.bar.hide = v ? S.bar.hide.filter( ( x ) => x !== id ) : [ ...S.bar.hide, id ]; } ); } );
		rows( $( 'blinks' ), S.bar.links, ( x, i, r ) => { bind( mk( 'input', { type: 'text', placeholder: __( 'Name', 'snn' ), 'aria-label': __( 'Name', 'snn' ) }, r ), () => x.name, ( v ) => { x.name = v; } ); bind( mk( 'input', { type: 'text', placeholder: 'https://', 'aria-label': __( 'Address', 'snn' ) }, r ), () => x.url, ( v ) => { x.url = v; } ); } );
		tick( $( 'toggle' ), () => S.bar.toggle, ( v ) => { S.bar.toggle = v; } ); tick( $( 'mega' ), () => S.bar.mega, ( v ) => { S.bar.mega = v; } );
		const t = $( 'rt' ); t.textContent = '';
		Object.entries( D.roles ).forEach( ( [ k, l ] ) => {
			const r = mk( 'tr', {}, t ); mk( 'th', { text: l, scope: 'row' }, r );
			[ 'no_bar', 'no_admin' ].forEach( ( key, n ) => { const i = mk( 'input', { type: 'checkbox', 'aria-label': l + ': ' + ( n ? __( 'Admin area', 'snn' ) : __( 'Top bar on the website', 'snn' ) ), disabled: !! n && k === 'administrator' }, mk( 'td', {}, r ) ); tick( i, () => ! S.bar[ key ].includes( k ), ( v ) => { S.bar[ key ] = v ? S.bar[ key ].filter( ( x ) => x !== k ) : [ ...S.bar[ key ], k ]; } ); } );
		} );
	}

	/* ---------- brand, login ---------- */
	function brandPane() {
		const b = S.brand, l = S.login;
		bind( $( 'name' ), () => b.name, ( v ) => { b.name = v; } ); bind( $( 'footer' ), () => b.footer, ( v ) => { b.footer = v; } ); bind( $( 'title' ), () => S.title, ( v ) => { S.title = v; } );
		pick( 'logo', () => b.logo, ( v ) => { b.logo = v; }, __( 'Logo', 'snn' ) ); tick( $( 'inmenu' ), () => b.in_menu, ( v ) => { b.in_menu = v; } ); tick( $( 'plain' ), () => b.plain, ( v ) => { b.plain = v; } );
		hue( 'cmenu', () => b.menu, ( v ) => { b.menu = v; }, '#1e1e1e' ); hue( 'csub', () => b.sub, ( v ) => { b.sub = v; }, b.menu ? darker( b.menu, .25 ) : '#0c0c0c' ); hue( 'cactive', () => b.active, ( v ) => { b.active = v; }, '#3858e9' );
		choose( $( 'lay' ), () => l.layout, ( v ) => { l.layout = v; } ); pick( 'limg', () => l.image, ( v ) => { l.image = v; }, __( 'Background picture', 'snn' ) ); hue( 'lcol', () => l.color, ( v ) => { l.color = v; }, '#f0f0f1' );
		bind( $( 'ltext' ), () => l.text, ( v ) => { l.text = v; } ); bind( $( 'llink' ), () => l.link, ( v ) => { l.link = v; } ); tick( $( 'lback' ), () => l.back, ( v ) => { l.back = v; } ); tick( $( 'llang' ), () => l.lang, ( v ) => { l.lang = v; } );
	}

	/* ---------- dashboard ---------- */
	const ed = () => window.tinymce && window.tinymce.get( 'ad-dtext' );
	function editor() {
		const api = wp.oldEditor || wp.editor, area = $( 'dtext' );
		area.value = S.dash.text;
		if ( editor.done || ! api || ! api.initialize ) return;
		// WordPress prints the settings of its editor after this script.
		if ( ! api.getDefaultSettings ) { document.readyState === 'complete' || addEventListener( 'load', editor, { once: true } ); return; }
		editor.done = true;
		let p;
		const changed = ( v ) => { if ( v !== S.dash.text ) { S.dash.text = v; show(); } };
		area.addEventListener( 'focus', () => { p = snap(); } ); area.addEventListener( 'input', () => changed( area.value ) ); area.addEventListener( 'change', () => { if ( p && p !== snap() ) push( p ); p = snap(); bar(); } );
		api.initialize( 'ad-dtext', { mediaButtons: true, quicktags: true, tinymce: { wpautop: true, height: 220, toolbar1: 'formatselect,bold,italic,bullist,numlist,link,alignleft,aligncenter,undo,redo', setup: ( t ) => { t.on( 'focus', () => { p = snap(); } ); t.on( 'keyup change undo redo SetContent', ( ev ) => { if ( ! ev.initial && t.initialized ) { t.save(); changed( area.value ); } } ); t.on( 'blur', () => { if ( p && p !== snap() ) push( p ); p = snap(); } ); } } } );
	}
	function dashPane() {
		const d = S.dash;
		bind( $( 'welcome' ), () => d.welcome, ( v ) => { d.welcome = v; } ); bind( $( 'dtitle' ), () => d.title, ( v ) => { d.title = v; } );
		chips( $( 'droles' ), () => d.text_roles, ( v ) => { d.text_roles = v; }, __( 'Nothing ticked: everybody.', 'snn' ) );
		rows( $( 'btns' ), d.buttons, ( x, i, r ) => {
			r.className = 'q qb'; iconButton( r, () => x.icon || 'admin-links', ( v ) => { x.icon = v; }, __( 'Icon', 'snn' ) );
			bind( mk( 'input', { type: 'text', placeholder: __( 'Text of the button', 'snn' ), 'aria-label': __( 'Text of the button', 'snn' ) }, r ), () => x.name, ( v ) => { x.name = v; } );
			const s = mk( 'select', { 'aria-label': __( 'Leads to', 'snn' ) }, r ); s.add( new Option( __( 'Own address', 'snn' ), '' ) );
			D.first.forEach( ( t ) => { if ( t.div || t.k === 'index.php' ) return; const g = mk( 'optgroup', { label: E( t.k ).n }, s ); ( t.s.length ? t.s.filter( E ) : [ t.k ] ).forEach( ( k ) => g.append( new Option( E( k ).n, k ) ) ); } );
			s.value = x.to; if ( s.selectedIndex < 0 ) s.value = '';
			s.onchange = () => { push(); const o = s.selectedOptions[ 0 ]; if ( ! x.name.trim() && s.value ) x.name = o.textContent; x.to = s.value; if ( ! x.icon && s.value ) x.icon = String( E( s.value.split( '>' )[ 0 ] )?.i || '' ).replace( /^(data:|https?:).*/, '' ); draw(); };
			if ( ! x.to ) bind( mk( 'input', { type: 'text', placeholder: 'https://', className: 'ur', 'aria-label': __( 'Address', 'snn' ) }, r ), () => x.url, ( v ) => { x.url = v; } );
		} );
		const m = $( 'mode2' ); m.textContent = '';
		[ [ 'all', __( 'All boxes', 'snn' ) ], [ 'own', __( 'Choose', 'snn' ) ], [ 'none', __( 'No boxes', 'snn' ) ] ].forEach( ( [ k, l ] ) => { mk( 'button', { type: 'button', text: l, 'aria-pressed': String( d.mode === k ) }, m ).onclick = () => { push(); d.mode = k; draw(); }; } );
		const b = $( 'boxes' ); b.textContent = '';
		if ( d.mode === 'none' ) mk( 'p', { text: __( 'Every box is off, also those of plugins you install later.', 'snn' ) }, b );
		if ( d.mode === 'all' ) mk( 'p', { text: __( 'Everything WordPress and your plugins show.', 'snn' ) }, b );
		if ( d.mode !== 'own' ) return;
		Object.entries( D.boxes ).forEach( ( [ id, l ] ) => {
			const r = mk( 'div', { className: 'bx' }, b ), v = d.boxes[ id ] ?? ( d.new || id in KNOWN ? 'all' : 'none' ), s = mk( 'select', { 'aria-label': l } );
			mk( 'span', { text: l }, r ); r.append( s );
			[ [ 'all', __( 'Everybody', 'snn' ) ], [ 'none', __( 'Nobody', 'snn' ) ], [ 'some', __( 'Some roles', 'snn' ) ] ].forEach( ( [ k, t ] ) => s.add( new Option( t, k ) ) );
			s.value = Array.isArray( v ) ? 'some' : v; s.onchange = () => { push(); d.boxes[ id ] = s.value === 'some' ? [ 'administrator' ].filter( ( x ) => D.roles[ x ] ) : s.value; draw(); };
			if ( Array.isArray( v ) ) chips( mk( 'div', { className: 'chips' }, r ), () => d.boxes[ id ], ( x ) => { d.boxes[ id ] = x; } );
		} );
		const c = mk( 'label', { className: 'ck' }, b ), i = mk( 'input', { type: 'checkbox' }, c ); c.append( ' ' + __( 'Show boxes of plugins I install later', 'snn' ) ); tick( i, () => d.new, ( v ) => { d.new = v; }, draw );
	}
	const KNOWN = { welcome_panel: 1, dashboard_right_now: 1, dashboard_activity: 1, dashboard_quick_press: 1, dashboard_primary: 1, dashboard_site_health: 1 };
	/** Plugins add their boxes only on the dashboard itself: it is opened once in the background. */
	function findBoxes() {
		if ( findBoxes.done ) return; findBoxes.done = true;
		fetch( D.dash, { credentials: 'same-origin' } ).then( () => wp.apiFetch( { path: '/snn/v1/admin-design', method: 'POST', data: { do: 'boxes' } } ) ).then( ( r ) => { D.boxes = r.boxes; dashPane(); show(); } ).catch( () => {} );
	}

	/* ---------- preview ---------- */
	function menuView() {
		const m = $( 'mn' ), z = S.menu.size, v = $( 'pv' ).style, b = S.brand, bg = b.menu || '#1e1e1e', ac = b.active || '#3858e9', sb = b.sub || ( b.menu ? darker( b.menu, .25 ) : '#0c0c0c' );
		SL.forEach( ( [ k ] ) => v.setProperty( '--' + k, z[ k ] + 'px' ) );
		Object.entries( { si: ( +z.px + +z.is + 8 ) + 'px', bg, tx: on( bg ), ac, at: on( ac ), sb, st: on( sb ) } ).forEach( ( [ k, x ] ) => v.setProperty( '--' + k, x ) );
		m.className = 'mn' + ( S.menu.icons_only ? ' icons' : '' ); m.textContent = '';
		if ( b.in_menu && ! S.menu.icons_only ) { const l = mk( 'div', { className: 'logo', text: b.logo ? '' : b.name || D.site }, m ); if ( b.logo ) mk( 'img', { src: b.logo, alt: '' }, l ); }
		let gap = null, count = 0, now = tab === 'dash' ? 'index.php' : act;
		const tops = S.menu.tree.filter( ( x ) => ! x.div && exists( x.k ) && may( x.k ) && ! hideOf( x.k ) );
		if ( ! tops.some( ( x ) => x.k === now ) ) now = ( tops.find( ( x ) => x.s.length && x.k !== 'index.php' ) || tops[ 0 ] )?.k;
		S.menu.tree.forEach( ( x ) => {
			if ( x.div ) { gap = x; return; }
			if ( ! tops.includes( x ) ) return;
			if ( gap && count ) mk( 'div', S.menu.titles && gap.t ? { className: 'gt', text: gap.t } : { className: 'gp' }, m );
			gap = null; count++;
			const cur = x.k === now, d = mk( 'div', { className: cur ? 'on' : '' }, m ), t = mk( 'button', { type: 'button', className: 'x', title: name( x.k ) }, d );
			iconFor( x.k, t ); const nm = mk( 'span', { className: 'nm', text: name( x.k ) }, t ); if ( S.menu.counters && E( x.k )?.c && E( x.k ).c !== '0' ) mk( 'span', { className: 'bdg', text: E( x.k ).c }, nm );
			if ( cur ) t.setAttribute( 'aria-current', 'page' );
			t.onclick = () => { act = x.k; show(); };
			const kids = x.s.filter( ( y ) => exists( y ) && may( y ) && ! hideOf( y ) );
			if ( kids.length && ( S.menu.subs === 'all' || ( S.menu.subs === 'active' && cur ) ) ) { const s = mk( 'div', { className: 'sb' }, d ); kids.forEach( ( y ) => mk( 'span', { text: name( y ) }, s ) ); }
		} );
		return [ now, count ];
	}
	function barView() { const b = $( 'bar' ); b.textContent = ''; Object.entries( D.bar ).forEach( ( [ id, l ] ) => { if ( ! S.bar.hide.includes( id ) && ! [ 'updates' ].includes( id ) ) id === 'wp-logo' ? icon( 'wordpress', b ) : mk( 'span', { text: id === 'site-name' ? D.site : l }, b ); } ); S.bar.links.forEach( ( l ) => l.name && mk( 'span', { text: l.name }, b ) ); mk( 'span', { className: 'e', text: D.me }, b ); }
	function pageView( now ) {
		const c = $( 'ct' ), d = S.dash; c.textContent = '';
		if ( tab === 'dash' || now === 'index.php' ) {
			mk( 'h2', { text: d.welcome.replace( /\{first_name\}/g, D.me ) || __( 'Dashboard', 'snn' ) }, c );
			const q = d.buttons.filter( ( x ) => x.name && ( x.to ? E( x.to ) && may( x.to ) && ! hideOf( x.to ) : x.url ) );
			if ( q.length ) { const g = mk( 'div', { className: 'gos' }, c ); q.forEach( ( x ) => { const b = mk( 'span', { className: 'go' }, g ); if ( x.icon ) icon( x.icon, b ); b.append( x.name ); } ); }
			const text = new DOMParser().parseFromString( d.text, 'text/html' ).body.textContent.trim();
			if ( ( text || /<img|\[/.test( d.text ) ) && ( ! d.text_roles.length || d.text_roles.includes( role ) ) ) { const w = mk( 'div', { className: 'w' }, c ); d.title && mk( 'b', { text: d.title }, w ); mk( 'div', { text: text.slice( 0, 300 ) }, w ); }
			const w = mk( 'div', { className: 'wg' }, c );
			Object.entries( D.boxes ).forEach( ( [ id, l ] ) => { const v = d.boxes[ id ] ?? ( d.new || id in KNOWN ? 'all' : 'none' ); if ( d.mode === 'all' || ( d.mode === 'own' && ( Array.isArray( v ) ? v.includes( role ) : v === 'all' ) ) ) { const x = mk( 'div', { className: 'w' }, w ); mk( 'b', { text: l }, x ); mk( 'i', {}, x ); mk( 'i', {}, x ); } } );
		} else { mk( 'h2', { text: name( now ) }, c ); mk( 'div', { className: 'w', text: __( 'Click an entry on the left to see its submenu.', 'snn' ) }, c ); mk( 'div', { className: 'w tall' }, c ); }
		mk( 'div', { className: 'fo', text: new DOMParser().parseFromString( S.brand.footer, 'text/html' ).body.textContent || ( S.brand.plain ? '' : __( 'Thank you for creating with WordPress.', 'snn' ) ) }, c );
	}
	/** The real login page in a frame; the new look is put in without saving. */
	let lt, frame;
	function loginView() {
		const box = $( 'lgf' );
		if ( ! frame ) { frame = mk( 'iframe', { src: D.login, title: __( 'Your login page', 'snn' ), tabIndex: -1 }, box ); frame.inert = true; frame.onload = () => loginView(); }
		box.className = phone ? 'ph' : '';
		const W = phone ? 390 : 1200, w = Math.min( $( 'lgw' ).clientWidth - ( phone ? 32 : 0 ), phone ? 390 : 9999 ), k = Math.min( 1, w / W );
		frame.style.cssText = `width:${ W }px;height:${ phone ? 760 : 900 }px;transform:scale(${ k })`; box.style.cssText = `width:${ W * k }px;height:${ ( phone ? 760 : 900 ) * k }px`;
		clearTimeout( lt );
		lt = setTimeout( () => wp.apiFetch( { path: '/snn/v1/admin-design', method: 'POST', data: { do: 'login', settings: JSON.stringify( S ) } } ).then( ( r ) => {
			const d = frame.contentDocument, css = d && d.getElementById( 'snn-login-css' );
			if ( ! css ) return;
			css.textContent = r.css; const t = d.querySelector( '.snn-login-text' ); if ( t ) t.innerHTML = r.text;
			const h = d.querySelector( '.login h1 a' ); if ( h && ( S.brand.name || S.brand.logo ) ) h.textContent = r.name;
			const g = d.querySelector( '.language-switcher' ); if ( g ) g.hidden = ! S.login.lang;
		} ).catch( () => {} ), 180 );
	}
	function show() {
		const login = tab === 'login';
		$( 'adm' ).hidden = login; $( 'lgw' ).hidden = $( 'dev' ).hidden = ! login;
		if ( login ) { $( 'st' ).textContent = __( 'Your login page.', 'snn' ) + ' '; loginView(); root.querySelectorAll( '[data-dev]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( !! +b.dataset.dev === phone ) ) ); bar(); return; }
		const [ now, count ] = menuView(); barView(); pageView( now );
		const h = Math.round( [ ...$( 'mn' ).children ].reduce( ( s, x ) => s + x.getBoundingClientRect().height, 0 ) + 2 * S.menu.size.g );
		$( 'st' ).textContent = sprintf( /* translators: 1: number of entries, 2: height, 3: width */ _n( '%1$d entry, %2$d px high, %3$d px wide.', '%1$d entries, %2$d px high, %3$d px wide.', count, 'snn' ), count, h, S.menu.icons_only ? 36 : S.menu.size.w ) + ' ' + ( h <= 736 ? __( 'Fits a laptop screen without scrolling.', 'snn' ) : __( 'Needs scrolling on a laptop screen.', 'snn' ) );
		bar();
	}

	/* ---------- frame ---------- */
	function bar() { const d = dirty(); $( 'save' ).classList.toggle( 'on', d ); $( 'go' ).disabled = ! d || busy; $( 'state' ).textContent = busy ? __( 'Saving…', 'snn' ) : d ? __( 'Not saved yet', 'snn' ) : __( 'Everything is saved', 'snn' ); $( 'undo' ).disabled = ! hist.length; }
	function say( text, kind ) { const n = $( 'note' ); n.textContent = ''; if ( text ) { const m = mk( 'div', { className: 'msg ' + ( kind || 'ok' ) }, n ); mk( 'p', { text }, m ); } }
	function draw() { size(); list(); barPane(); brandPane(); dashPane(); if ( ed() && ed().initialized && ed().getContent() !== S.dash.text ) { ed().setContent( window.switchEditors ? window.switchEditors.wpautop( S.dash.text ) : S.dash.text ); } else if ( ! ed() ) $( 'dtext' ).value = S.dash.text; show(); }
	function go( t ) {
		tab = t;
		root.querySelectorAll( '[data-tab]' ).forEach( ( b ) => { b.setAttribute( 'aria-selected', String( b.dataset.tab === t ) ); } );
		root.querySelectorAll( '[data-pane]' ).forEach( ( p ) => { p.hidden = p.dataset.pane !== t; } );
		root.querySelectorAll( '[data-part]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b.dataset.part === part ) ) );
		root.querySelectorAll( '[data-sub]' ).forEach( ( p ) => { p.hidden = p.dataset.sub !== part; } );
		history.replaceState( null, '', '#' + t );
		if ( t === 'dash' ) { editor(); findBoxes(); }
		show();
	}
	root.addEventListener( 'click', ( ev ) => { const b = ev.target.closest( '[data-tab],[data-part],[data-dev]' ); if ( ! b ) return; if ( b.dataset.tab ) go( b.dataset.tab ); else if ( b.dataset.part ) { part = b.dataset.part; go( 'menu' ); } else { phone = !! +b.dataset.dev; show(); } } );
	root.querySelector( '[role=tablist]' ).addEventListener( 'keydown', ( ev ) => { const k = Object.keys( TABS ), i = k.indexOf( tab ) + ( { ArrowRight: 1, ArrowLeft: -1 }[ ev.key ] || 0 ); if ( k[ i ] && k[ i ] !== tab ) { go( k[ i ] ); $( 'tab-' + tab ).focus(); } } );
	$( 'role' ).value = role; $( 'role' ).onchange = () => { role = $( 'role' ).value; list(); show(); };
	$( 'undo' ).onclick = () => { if ( hist.length ) { restore( hist.pop() ); draw(); } };
	$( 'reset' ).onclick = () => { push(); const d = clone( D.standard ); if ( tab === 'brand' ) S.brand = d.brand; else if ( tab === 'login' ) S.login = d.login; else if ( tab === 'dash' ) { S.dash = d.dash; S.dash.boxes = {}; } else if ( part === 'order' ) { S.menu.items = {}; S.menu.links = []; S.menu.tree = clone( D.first ); } else if ( part === 'size' ) Object.assign( S.menu, { size: d.menu.size, icons_only: false, subs: 'active', titles: false, counters: true } ); else S.bar = part === 'bar' ? { ...d.bar, no_bar: S.bar.no_bar, no_admin: S.bar.no_admin } : { ...S.bar, no_bar: [], no_admin: [] }; draw(); say( __( 'This part is back to WordPress standard. It counts when you save.', 'snn' ), 'wa' ); };
	const id = () => Math.random().toString( 36 ).slice( 2, 10 );
	$( 'addl' ).onclick = () => { push(); const k = 'link-' + id(); S.menu.links.push( { id: k, name: __( 'New link', 'snn' ), url: '', icon: 'admin-links', blank: false } ); S.menu.tree.push( { k, s: [] } ); open = k; draw(); };
	$( 'addd' ).onclick = () => { push(); S.menu.tree.push( { k: 'div-' + id(), div: 1, t: __( 'New group', 'snn' ) } ); draw(); };
	$( 'addb' ).onclick = () => { push(); S.bar.links.push( { name: '', url: '' } ); draw(); };
	$( 'addq' ).onclick = () => { push(); S.dash.buttons.push( { name: '', icon: '', to: '', url: '' } ); draw(); };
	$( 'jump' ).onclick = () => ( $( 'jump' ).dataset.up ? window.scrollTo( 0, 0 ) : $( 'pv' ).scrollIntoView() );
	addEventListener( 'scroll', () => { const u = $( 'pv' ).getBoundingClientRect().top < window.innerHeight / 2; $( 'jump' ).dataset.up = u ? '1' : ''; $( 'jump' ).textContent = u ? __( 'Back to the settings', 'snn' ) : __( 'See the preview', 'snn' ); }, { passive: true } );
	addEventListener( 'resize', () => tab === 'login' && loginView() );
	addEventListener( 'beforeunload', ( ev ) => { if ( dirty() && ! busy ) ev.preventDefault(); } );

	/** The same as WordPress's own order: then nothing is stored, and new plugins sort themselves in as usual. */
	const untouched = () => JSON.stringify( S.menu.tree.map( ( x ) => [ x.k, x.div ? x.t : x.s ] ) ) === JSON.stringify( D.first.map( ( x ) => [ x.k, x.div ? x.t : x.s ] ) );
	$( 'go' ).onclick = () => {
		busy = true; bar();
		const out = clone( S );
		out.menu.tree = untouched() ? [] : out.menu.tree; out.menu.known = Object.keys( D.entries ).filter( ( k ) => ! D.entries[ k ].div );
		wp.apiFetch( { path: '/snn/v1/admin-design', method: 'POST', data: { do: 'save', settings: JSON.stringify( out ), title: S.title } } ).then( () => {
			saved = snap(); try { sessionStorage.setItem( NOTE, JSON.stringify( { part, role } ) ); } catch ( x ) {}
			window.location.reload(); // The menu around this page changes too.
		} ).catch( ( x ) => { busy = false; bar(); say( x.message || __( 'That did not work. Please try again.', 'snn' ), 'err' ); } );
	};

	saved = snap();
	draw(); saved = snap();
	try { const n = JSON.parse( sessionStorage.getItem( NOTE ) ); if ( n ) { sessionStorage.removeItem( NOTE ); part = PARTS[ n.part ] ? n.part : part; if ( D.roles[ n.role ] ) { role = n.role; $( 'role' ).value = role; list(); } say( __( 'Saved.', 'snn' ) ); } } catch ( x ) {}
	if ( D.paused ) { say( __( 'You see the plain admin area for an hour. Your design is still there for everybody else.', 'snn' ), 'wa' ); mk( 'a', { className: 'button', href: D.admin + '?snn_design=on', text: __( 'Switch the design on again', 'snn' ) }, $( 'note' ).firstChild ); }
	go( tab );
} )();

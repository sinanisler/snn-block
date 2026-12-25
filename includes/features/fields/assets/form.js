/* The fields where people fill them in. Each .snn-fields holds one group (data-group) and sends its values as JSON. */
( function () {
	'use strict';
	const { __, sprintf } = wp.i18n;
	const e = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } )[ c ] );
	const forms = [];
	const MANY = [ 'gallery', 'related', 'rows', 'choices' ];
	const empty = ( v ) => v === undefined || v === null || v === '' || v === '0' || ( Array.isArray( v ) ? ! v.length : typeof v === 'object' && ! v.url && ! v.address && ! v.lat );
	const newId = () => Math.random().toString( 36 ).slice( 2, 8 ).padEnd( 6, 'x' );

	function Form( root ) {
		const data = JSON.parse( root.dataset.group ), out = root.querySelector( 'input[type=hidden]' ), box = document.createElement( 'div' );
		const fields = data.fields, media = data.media, posts = data.posts, first = JSON.stringify( data.values );
		let vals = JSON.parse( first ), miss = [], found = {};
		root.removeAttribute( 'data-group' );
		root.append( box );

		/* A place in the values: "price" or "program/2/time". */
		const spot = ( path ) => { const p = path.split( '/' ), k = p.pop(); let o = vals; p.forEach( ( x ) => { o = o[ x ]; } ); return [ o, k ]; };
		const get = ( path ) => { const [ o, k ] = spot( path ); return o[ k ]; };
		const store = () => { out.value = JSON.stringify( vals ); document.dispatchEvent( new CustomEvent( 'snn-fields-change' ) ); };
		const set = ( path, v ) => { const [ o, k ] = spot( path ); o[ k ] = v; store(); };
		const fieldAt = ( path ) => { const p = path.split( '/' ), f = fields.find( ( x ) => x.name === p[ 0 ] ); return p.length > 2 ? f.fields.find( ( x ) => x.name === p[ 2 ] ) : f; };

		function shown( f ) {
			const c = f.showIf;
			if ( ! c ) return true;
			const on = fields.find( ( x ) => x.name === c.field );
			if ( ! on || ! shown( on ) ) return false;
			const v = vals[ c.field ];
			if ( c.op === 'filled' ) return ! empty( v );
			if ( c.op === 'empty' ) return empty( v );
			const eq = Array.isArray( v ) ? v.map( String ).includes( c.value ) : ( on.type === 'toggle' ? String( v || '0' ) : String( v ?? '' ) ) === c.value;
			return c.op === 'not' ? ! eq : eq;
		}
		const b = ( act, path, label, more, cls ) => `<button type="button" class="${ cls || 'button' }" data-do="${ act }" data-path="${ e( path ) }" ${ more || '' }>${ label }</button>`;
		const thumb = ( id ) => { const m = media[ id ]; return m && m.thumb ? `<img src="${ e( m.thumb ) }" alt="${ e( m.alt || m.title ) }">` : `<span class="snn-ff-file"><span class="dashicons dashicons-media-default" aria-hidden="true"></span>${ e( m ? m.title : id ) }</span>`; };
		const sort = ( path, i, name ) => `data-sort="${ e( path ) }" data-i="${ i }" draggable="true" data-name="${ e( name ) }"`;
		const upBtn = ( path, i, name, sign ) => b( 'up', path, sign || '↑', `data-i="${ i }" ${ i ? '' : 'disabled' } aria-label="${ e( sprintf( /* translators: %s: what is moved */ __( 'Move %s forward', 'snn' ), name ) ) }"`, 'link' );
		const outBtn = ( path, i, name ) => b( 'out', path, __( 'Remove', 'snn' ), `data-i="${ i }" aria-label="${ e( sprintf( /* translators: %s: what is removed */ __( 'Remove %s', 'snn' ), name ) ) }"`, 'link red' );

		function input( f, path, id ) {
			const v = get( path ), a = `data-v="${ e( path ) }" id="${ id }"`;
			switch ( f.type ) {
				case 'textarea': return `<textarea rows="3" ${ a }>${ e( v ) }</textarea>`;
				case 'rich': return `<textarea class="snn-ff-rich" ${ a }>${ e( v ) }</textarea>`;
				case 'number': return `<span class="snn-ff-unit"><input type="text" inputmode="decimal" ${ a } value="${ e( v ) }">${ f.unit ? `<span>${ e( f.unit ) }</span>` : '' }</span>`;
				case 'email': case 'date': case 'time': return `<input type="${ f.type }" ${ a } value="${ e( v ) }">`;
				case 'datetime': return `<input type="datetime-local" ${ a } value="${ e( String( v || '' ).replace( ' ', 'T' ) ) }">`;
				case 'choice': return f.look === 'buttons' ? `<span class="snn-ff-line" role="radiogroup" aria-label="${ e( f.label ) }">${ f.options.map( ( c, i ) => `<label><input type="radio" name="${ id }" data-v="${ e( path ) }" value="${ e( c[ 0 ] ) }" ${ String( v ) === c[ 0 ] ? 'checked' : '' }> ${ e( c[ 1 ] ) }</label>` ).join( '' ) }${ v && ! f.required ? b( 'clear', path, __( 'Clear', 'snn' ), '', 'link' ) : '' }</span>` : `<select ${ a }><option value="">${ __( 'Please choose', 'snn' ) }</option>${ f.options.map( ( c ) => `<option value="${ e( c[ 0 ] ) }" ${ String( v ) === c[ 0 ] ? 'selected' : '' }>${ e( c[ 1 ] ) }</option>` ).join( '' ) }</select>`;
				case 'choices': return `<span class="snn-ff-line" role="group" aria-label="${ e( f.label ) }">${ f.options.map( ( c ) => `<label><input type="checkbox" data-many="${ e( path ) }" value="${ e( c[ 0 ] ) }" ${ ( v || [] ).includes( c[ 0 ] ) ? 'checked' : '' }> ${ e( c[ 1 ] ) }</label>` ).join( '' ) }</span>`;
				case 'toggle': return `<label class="snn-ff-line"><input type="checkbox" id="${ id }" data-toggle="${ e( path ) }" ${ v === '1' ? 'checked' : '' }> ${ __( 'Yes', 'snn' ) }</label>`;
				case 'color': return v ? `<span class="snn-ff-line"><input type="color" ${ a } value="${ e( v ) }"><code>${ e( v ) }</code>${ b( 'clear', path, __( 'Remove', 'snn' ), '', 'link red' ) }</span>` : `<span class="snn-ff-line">${ b( 'color', path, __( 'Choose a color', 'snn' ), `id="${ id }"` ) }<span class="snn-ff-soft">${ __( 'None', 'snn' ) }</span></span>`;
				case 'image': case 'file': return `<div class="snn-ff-gal">${ v ? `<figure>${ thumb( v ) }<span class="snn-ff-line">${ b( 'clear', path, __( 'Remove', 'snn' ), '', 'link red' ) }</span></figure>` : '' }${ b( 'media', path, v ? __( 'Replace', 'snn' ) : f.type === 'image' ? __( 'Choose image', 'snn' ) : __( 'Choose file', 'snn' ), `id="${ id }"` ) }</div>`;
				case 'gallery': return `<div class="snn-ff-gal">${ ( v || [] ).map( ( m, i ) => { const n = media[ m ] ? media[ m ].alt || media[ m ].title : m; return `<figure ${ sort( path, i, n ) }>${ thumb( m ) }<span class="snn-ff-line">${ upBtn( path, i, n, '←' ) }${ outBtn( path, i, n ) }</span></figure>`; } ).join( '' ) }${ b( 'media', path, __( 'Add images', 'snn' ), `id="${ id }" data-several="1"` ) }</div>`;
				case 'link': { const l = v || {}; return `<div class="snn-ff-link"><input type="text" ${ a } data-part="url" placeholder="https://" value="${ e( l.url ) }"><input type="text" data-v="${ e( path ) }" data-part="text" aria-label="${ e( f.label + ': ' + __( 'Text of the link', 'snn' ) ) }" placeholder="${ e( __( 'Text of the link', 'snn' ) ) }" value="${ e( l.text ) }"><label><input type="checkbox" data-part="tab" data-v="${ e( path ) }" ${ l.tab ? 'checked' : '' }> ${ __( 'New tab', 'snn' ) }</label></div>`; }
				case 'map': { const l = v || {}; return `<div class="snn-ff-link"><input type="text" ${ a } data-part="address" placeholder="${ e( __( 'Street, city', 'snn' ) ) }" value="${ e( l.address ) }">${ b( 'findplace', path, __( 'Find on the map', 'snn' ) ) }${ l.lat ? b( 'clear', path, __( 'Remove', 'snn' ), '', 'link red' ) : '' }</div>${ l.lat ? `<div class="snn-ff-map" data-map="${ e( path ) }"></div>` : '' }<p class="snn-ff-soft" data-said="${ e( path ) }">${ l.lat ? __( 'Drag the point to the exact place.', 'snn' ) : __( 'The address is looked up at OpenStreetMap when you press the button.', 'snn' ) }</p>`; }
				case 'related': { const on = ( v || [] ).map( String ); return `<div class="snn-ff-rel"><div>${ on.map( ( p, i ) => `<div class="snn-ff-pick" ${ sort( path, i, posts[ p ] ) }><span class="grip" aria-hidden="true">⠿</span><b>${ e( posts[ p ] ) }</b>${ upBtn( path, i, posts[ p ] ) }${ outBtn( path, i, posts[ p ] ) }</div>` ).join( '' ) || `<p class="snn-ff-soft">${ __( 'Nothing chosen yet.', 'snn' ) }</p>` }</div><div><input type="search" id="${ id }" data-find="${ e( path ) }" data-type="${ e( f.target ) }" placeholder="${ e( sprintf( /* translators: %s: name of a post type */ __( 'Search %s', 'snn' ), f.many ) ) }" value="${ e( ( found[ path ] || {} ).q ) }"><div class="snn-ff-found" data-found="${ e( path ) }">${ foundList( path ) }</div></div></div>`; }
				case 'rows': return `<div class="snn-ff-rows">${ ( v || [] ).map( ( r, i ) => { const n = sprintf( /* translators: %d: number of a row */ __( 'row %d', 'snn' ), i + 1 ); return `<div class="snn-ff-row" ${ sort( path, i, n ) }><span class="grip" aria-hidden="true">⠿</span><div class="snn-ff">${ f.fields.map( ( s ) => one( s, `${ path }/${ i }/${ s.name }`, `${ id }-${ r._id }-${ s.name }` ) ).join( '' ) }</div><span class="snn-ff-acts">${ upBtn( path, i, n ) }${ outBtn( path, i, n ) }</span></div>`; } ).join( '' ) }${ b( 'addrow', path, e( f.button || __( 'Add row', 'snn' ) ), `id="${ id }"` ) }</div>`;
			}
			return `<input type="text" ${ a } value="${ e( v ) }">`;
		}
		function one( f, path, id ) {
			if ( f.type === 'note' ) return `<div class="snn-ff-one is-note"><h4>${ e( f.label ) }</h4>${ f.help ? `<div>${ f.help }</div>` : '' }</div>`;
			const w = Math.max( 10, +f.width || 100 ), tag = [ 'choices', 'gallery', 'rows' ].includes( f.type ) || f.look === 'buttons' ? 'span' : 'label', bad = miss.includes( path );
			return `<div class="snn-ff-one${ bad ? ' is-missing' : '' }" style="--w:${ w }%"><${ tag } class="snn-ff-label" ${ tag === 'label' ? `for="${ id }"` : '' }>${ e( f.label ) }${ f.required ? ` <em>${ __( 'required', 'snn' ) }</em>` : '' }</${ tag }>${ input( f, path, id ) }${ f.help ? `<div class="snn-ff-help">${ f.help }</div>` : '' }</div>`;
		}
		const uid = 'snnf' + forms.length;
		function draw( focus ) {
			box.innerHTML = `<div class="snn-ff">${ fields.filter( shown ).map( ( f, i ) => one( f, f.name, `${ uid }-${ f.name || i }` ) ).join( '' ) }</div>`;
			box.querySelectorAll( '.snn-ff-rich' ).forEach( ( t ) => {
				window.initSnnRichTextEditor( t );
				const wrap = t.closest( '.snn-ff-one' ), path = t.dataset.v, take = () => setTimeout( () => { if ( get( path ) !== t.value ) set( path, t.value ); }, 0 );
				[ 'input', 'keyup', 'click', 'change', 'focusout' ].forEach( ( n ) => wrap.addEventListener( n, take ) );
			} );
			box.querySelectorAll( '[data-map]' ).forEach( map );
			if ( focus ) { const t = box.querySelector( focus ); if ( t ) t.focus(); }
		}
		const redraw = ( focus ) => { store(); draw( focus ); };

		/* ---------- places ---------- */
		function map( el ) {
			const path = el.dataset.map, p = [ +get( path ).lat, +get( path ).lng ];
			const m = window.L.map( el, { scrollWheelZoom: false } ).setView( p, 15 );
			window.L.tileLayer( 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap', maxZoom: 19 } ).addTo( m );
			const pin = window.L.marker( p, { draggable: true, keyboard: true, icon: window.L.divIcon( { className: 'snn-ff-pin', html: '<span class="dashicons dashicons-location"></span>', iconSize: [ 32, 32 ], iconAnchor: [ 16, 30 ] } ) } ).addTo( m );
			const to = ( ll ) => { const v = { ...get( path ), lat: ll.lat.toFixed( 6 ), lng: ll.lng.toFixed( 6 ) }; pin.setLatLng( ll ); set( path, v ); };
			pin.on( 'dragend', () => to( pin.getLatLng() ) );
			m.on( 'click', ( ev ) => to( ev.latlng ) );
			new ResizeObserver( () => m.invalidateSize() ).observe( el );
		}
		function findPlace( path ) {
			const v = get( path ) || {}, said = box.querySelector( `[data-said="${ CSS.escape( path ) }"]` );
			if ( ! ( v.address || '' ).trim() ) { said.textContent = __( 'Please type an address first.', 'snn' ); return; }
			said.textContent = __( 'Looking…', 'snn' );
			fetch( 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent( v.address ) ).then( ( r ) => r.json() ).then( ( r ) => {
				if ( ! r[ 0 ] ) { said.textContent = __( 'This address was not found. Try it with the city only, then drag the point.', 'snn' ); return; }
				set( path, { address: v.address, lat: ( +r[ 0 ].lat ).toFixed( 6 ), lng: ( +r[ 0 ].lon ).toFixed( 6 ) } ); draw();
			} ).catch( () => { said.textContent = __( 'OpenStreetMap does not answer. Please try again later.', 'snn' ); } );
		}

		/* ---------- related posts ---------- */
		function foundList( path ) {
			const r = found[ path ], on = ( get( path ) || [] ).map( String );
			if ( ! r || ! r.list ) return '';
			const free = r.list.filter( ( p ) => ! on.includes( String( p.id ) ) );
			return free.map( ( p ) => b( 'choose', path, '+ ' + e( p.title ), `data-id="${ p.id }" data-title="${ e( p.title ) }"`, 'pick' ) ).join( '' ) || `<p class="snn-ff-soft">${ __( 'Nothing more found.', 'snn' ) }</p>`;
		}
		function find( input ) {
			const path = input.dataset.find, q = input.value;
			found[ path ] = { ...( found[ path ] || {} ), q };
			clearTimeout( found[ path ].timer );
			found[ path ].timer = setTimeout( () => wp.apiFetch( { path: `/snn/v1/fields/posts?type=${ encodeURIComponent( input.dataset.type ) }&search=${ encodeURIComponent( q ) }` } ).then( ( list ) => {
				if ( found[ path ].q !== q ) return;
				found[ path ].list = list; const el = box.querySelector( `[data-found="${ CSS.escape( path ) }"]` ); if ( el ) el.innerHTML = foundList( path );
			} ).catch( () => {} ), q ? 250 : 0 );
		}

		/* ---------- media ---------- */
		function choose( btn ) {
			const path = btn.dataset.path, f = fieldAt( path ), several = !! btn.dataset.several;
			const frame = wp.media( { title: f.label, multiple: several ? 'add' : false, library: f.type === 'file' ? {} : { type: 'image' }, button: { text: __( 'Choose', 'snn' ) } } );
			frame.on( 'select', () => {
				const got = frame.state().get( 'selection' ).toJSON();
				got.forEach( ( m ) => { media[ m.id ] = { thumb: m.type === 'image' ? ( ( m.sizes && ( m.sizes.thumbnail || m.sizes.medium ) ) || m ).url : '', title: m.filename || m.title, alt: m.alt }; } );
				const [ o, k ] = spot( path );
				o[ k ] = several ? [ ...( o[ k ] || [] ), ...got.map( ( m ) => m.id ).filter( ( id ) => ! ( o[ k ] || [] ).includes( id ) ) ] : got[ 0 ] ? got[ 0 ].id : o[ k ];
				redraw( `[data-do=media][data-path="${ CSS.escape( path ) }"]` );
			} );
			// Pictures that are there already come first, not the upload.
			frame.on( 'open', () => { if ( frame.content.mode() === 'upload' ) frame.content.mode( 'browse' ); } );
			frame.open();
		}
		const DO = {
			media: choose, clear( x ) { set( x.dataset.path, '' ); draw(); }, color( x ) { set( x.dataset.path, '#3858e9' ); draw( `[data-v="${ CSS.escape( x.dataset.path ) }"]` ); },
			findplace( x ) { findPlace( x.dataset.path ); },
			up( x ) { const v = get( x.dataset.path ), i = +x.dataset.i; [ v[ i - 1 ], v[ i ] ] = [ v[ i ], v[ i - 1 ] ]; redraw( `[data-do=up][data-path="${ CSS.escape( x.dataset.path ) }"][data-i="${ i - 1 }"]` ); },
			out( x ) { get( x.dataset.path ).splice( +x.dataset.i, 1 ); redraw(); },
			choose( x ) { const p = x.dataset.path; posts[ x.dataset.id ] = x.dataset.title; set( p, [ ...( get( p ) || [] ), x.dataset.id ] ); draw( `[data-find="${ CSS.escape( p ) }"]` ); },
			addrow( x ) { const p = x.dataset.path, v = get( p ) || [], row = { _id: newId() }; fieldAt( p ).fields.forEach( ( s ) => { row[ s.name ] = MANY.includes( s.type ) ? [] : ''; } ); v.push( row ); set( p, v ); draw(); const el = [ ...box.querySelectorAll( `[data-sort="${ CSS.escape( p ) }"]` ) ].pop(), i = el && el.querySelector( 'input,select,textarea,button:not([disabled])' ); if ( i ) i.focus(); },
		};
		box.addEventListener( 'click', ( ev ) => { const x = ev.target.closest( '[data-do]' ); if ( x && ! x.disabled ) DO[ x.dataset.do ]( x ); } );
		const depends = ( name ) => fields.some( ( f ) => f.showIf && f.showIf.field === name );
		box.addEventListener( 'input', ( ev ) => {
			const t = ev.target, d = t.dataset;
			if ( d.find ) { find( t ); return; }
			if ( ! d.v || t.type === 'radio' || t.type === 'checkbox' || t.classList.contains( 'snn-ff-rich' ) ) return;
			if ( d.part ) set( d.v, { ...( get( d.v ) || {} ), [ d.part ]: t.value } );
			else set( d.v, t.type === 'text' && t.inputMode === 'decimal' ? t.value.replace( ',', '.' ) : t.value );
			if ( t.type === 'color' ) { const c = t.parentNode.querySelector( 'code' ); if ( c ) c.textContent = t.value; }
		} );
		box.addEventListener( 'change', ( ev ) => {
			const t = ev.target, d = t.dataset;
			if ( d.many ) { const v = get( d.many ) || []; set( d.many, t.checked ? [ ...v, t.value ] : v.filter( ( x ) => x !== t.value ) ); if ( depends( d.many ) ) draw( `[data-many="${ CSS.escape( d.many ) }"][value="${ CSS.escape( t.value ) }"]` ); } else if ( d.toggle ) { set( d.toggle, t.checked ? '1' : '0' ); if ( depends( d.toggle ) ) draw( `[data-toggle="${ CSS.escape( d.toggle ) }"]` ); } else if ( d.part === 'tab' ) set( d.v, { ...( get( d.v ) || {} ), tab: t.checked } ); else if ( d.v && t.type === 'radio' ) { set( d.v, t.value ); draw( `[data-v="${ CSS.escape( d.v ) }"][value="${ CSS.escape( t.value ) }"]` ); } else if ( d.v && depends( d.v ) ) draw( `[data-v="${ CSS.escape( d.v ) }"]` );
		} );
		box.addEventListener( 'focusin', ( ev ) => { if ( ev.target.dataset.find && ! ( found[ ev.target.dataset.find ] || {} ).list ) find( ev.target ); } );
		// Enter would send the whole form, or a comment box of the editor.
		box.addEventListener( 'keydown', ( ev ) => { if ( ev.key !== 'Enter' || ev.target.tagName !== 'INPUT' ) return; const d = ev.target.dataset; if ( d.find || d.part === 'address' ) { ev.preventDefault(); if ( d.part ) findPlace( d.v ); } } );
		let drag = null;
		const over = ( ev ) => { const l = drag && ev.target.closest( '[data-sort]' ); return l && l.dataset.sort === drag.path ? l : null; };
		const clear = () => box.querySelectorAll( '.is-over' ).forEach( ( x ) => x.classList.remove( 'is-over' ) );
		box.addEventListener( 'dragstart', ( ev ) => { if ( ev.target.closest( 'input,textarea,[contenteditable]' ) ) { ev.preventDefault(); return; } const l = ev.target.closest( '[data-sort]' ); if ( l ) { drag = { path: l.dataset.sort, i: +l.dataset.i }; ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData( 'text/plain', '' ); ev.stopPropagation(); } } );
		box.addEventListener( 'dragover', ( ev ) => { const l = over( ev ); clear(); if ( l ) { ev.preventDefault(); ev.stopPropagation(); l.classList.add( 'is-over' ); } } );
		box.addEventListener( 'drop', ( ev ) => { const l = over( ev ); if ( ! l ) return; ev.preventDefault(); ev.stopPropagation(); const v = get( drag.path ), [ x ] = v.splice( drag.i, 1 ); v.splice( +l.dataset.i, 0, x ); drag = null; redraw(); } );
		box.addEventListener( 'dragend', () => { drag = null; clear(); } );
		// Text can be selected with the mouse inside a row: the row is not dragged from there.
		box.addEventListener( 'pointerdown', ( ev ) => { const l = ev.target.closest( '[data-sort]' ); if ( l ) l.draggable = ! ev.target.closest( 'input,textarea,select,[contenteditable],.snn-ff-map' ); } );

		this.root = root;
		this.missing = () => {
			const list = [];
			fields.filter( shown ).forEach( ( f ) => {
				if ( f.required && f.type !== 'note' && f.type !== 'toggle' && empty( vals[ f.name ] ) && vals[ f.name ] !== '0' ) list.push( [ f.name, f.label ] );
				if ( f.type === 'rows' ) ( vals[ f.name ] || [] ).forEach( ( r, i ) => f.fields.forEach( ( s ) => { if ( s.required && s.type !== 'toggle' && empty( r[ s.name ] ) && r[ s.name ] !== '0' ) list.push( [ `${ f.name }/${ i }/${ s.name }`, `${ f.label } ${ i + 1 }: ${ s.label }` ] ); } ) );
			} );
			return list;
		};
		this.mark = ( list ) => { const next = list.map( ( x ) => x[ 0 ] ); if ( next.join() !== miss.join() ) { miss = next; box.querySelectorAll( '.is-missing' ).forEach( ( x ) => x.classList.remove( 'is-missing' ) ); miss.forEach( ( p ) => { const el = box.querySelector( `[data-v="${ CSS.escape( p ) }"],[data-path="${ CSS.escape( p ) }"],[data-find="${ CSS.escape( p ) }"],[data-many="${ CSS.escape( p ) }"]` ); if ( el ) el.closest( '.snn-ff-one' ).classList.add( 'is-missing' ); } ); } };
		this.reset = () => { vals = JSON.parse( first ); miss = []; found = {}; redraw(); };
		out.value = JSON.stringify( vals );
		draw();
	}
	function start() { document.querySelectorAll( '.snn-fields[data-group]' ).forEach( ( el ) => { forms.push( new Form( el ) ); } ); }

	/* ---------- required fields ---------- */
	const all = ( within ) => forms.filter( ( f ) => ! within || within.contains( f.root ) );
	const check = ( within ) => all( within ).flatMap( ( f ) => { const l = f.missing(); f.mark( l ); return l.map( ( x ) => x[ 1 ] ); } );
	const ask = ( names ) => sprintf( /* translators: %s: labels of fields */ __( 'Please fill in: %s', 'snn' ), names.join( ', ' ) );
	document.addEventListener( 'submit', ( ev ) => {
		const by = ev.submitter;
		if ( ! all( ev.target ).length || ( by && [ 'save-post', 'post-preview' ].includes( by.id ) ) ) return;
		const names = check( ev.target );
		if ( names.length ) { ev.preventDefault(); ev.stopImmediatePropagation(); const m = ev.target.querySelector( '.is-missing' ); if ( m ) m.scrollIntoView( { block: 'center' } ); window.alert( ask( names ) ); }
	}, true );
	function editor() {
		const data = window.wp.data, ed = data && data.select( 'core/editor' );
		if ( ! ed || ! document.body.classList.contains( 'block-editor-page' ) ) return;
		// WordPress keeps the area below the content closed until somebody opens it: with fields in it, it starts open.
		const prefs = data.select( 'core/preferences' );
		if ( prefs && prefs.get( 'core/edit-post', 'metaBoxesMainIsOpen' ) === undefined ) data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'metaBoxesMainIsOpen', true );
		let locked = '';
		const run = () => {
			const live = [ 'publish', 'future', 'private' ].includes( ed.getEditedPostAttribute( 'status' ) ) || ( ed.isPublishSidebarOpened && ed.isPublishSidebarOpened() ), names = live ? check() : [], text = names.length ? ask( names ) : '';
			if ( text === locked ) return;
			const was = locked; locked = text;
			if ( text ) { if ( ! was ) data.dispatch( 'core/editor' ).lockPostSaving( 'snn-fields' ); data.dispatch( 'core/notices' ).createWarningNotice( text, { id: 'snn-fields', isDismissible: false } ); } else { data.dispatch( 'core/editor' ).unlockPostSaving( 'snn-fields' ); data.dispatch( 'core/notices' ).removeNotice( 'snn-fields' ); }
		};
		let wait = 0; const soon = () => { if ( ! wait ) wait = setTimeout( () => { wait = 0; run(); }, 150 ); };
		data.subscribe( soon ); document.addEventListener( 'snn-fields-change', soon );
	}
	function ready() {
		start(); editor();
		// A new category is added without a new page: the fields start again.
		if ( window.jQuery ) window.jQuery( document ).on( 'ajaxSuccess', ( ev, xhr, s ) => { if ( s && typeof s.data === 'string' && /action=add-tag/.test( s.data ) && ! /wp_error/.test( xhr.responseText ) ) all( document.getElementById( 'addtag' ) ).forEach( ( f ) => f.reset() ); } );
	}
	document.readyState === 'loading' ? document.addEventListener( 'DOMContentLoaded', ready ) : ready();
} )();

/* The start page of SNN Settings: search, export, import with a preview, and the switches of the features. */
( function () {
	'use strict';
	const { __, _n, sprintf } = wp.i18n, $ = ( s, r = document ) => r.querySelector( s ), all = ( s, r = document ) => [ ...r.querySelectorAll( s ) ];
	const e = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } )[ c ] );
	const page = $( '#snn-start' ); if ( ! page ) return;

	/* Search */
	const plain = ( s ) => s.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
	const rows = all( '.st-group li', page ).map( ( li ) => ( { li, finds: JSON.parse( li.dataset.find ) } ) ), q = $( '#st-q' ), none = $( '#st-none' );
	function search() {
		const words = plain( q.value ).split( /\s+/ ).filter( Boolean ); let n = 0;
		rows.forEach( ( { li, finds } ) => {
			const hit = words.every( ( w ) => finds.some( ( f ) => plain( f ).includes( w ) ) ), more = $( 'small', li );
			const why = words.length ? finds.slice( 1 ).filter( ( f ) => words.some( ( w ) => plain( f ).includes( w ) ) ) : [];
			li.hidden = ! hit; more.hidden = ! hit || ! why.length; more.textContent = why.join( ', ' ); n += hit ? 1 : 0;
		} );
		all( '.st-group', page ).forEach( ( g ) => { g.hidden = ! $( 'li:not([hidden])', g ); } );
		$( '#st-move' ).hidden = $( '#st-features' ).hidden = !! words.length;
		none.hidden = n > 0 || ! words.length; none.textContent = none.hidden ? '' : __( 'Nothing found.', 'snn' );
	}
	q.addEventListener( 'input', search );
	q.addEventListener( 'keydown', ( ev ) => {
		if ( ev.key === 'Escape' ) { q.value = ''; search(); }
		if ( ev.key === 'Enter' && q.value.trim() ) { const a = $( '.st-group:not([hidden]) li:not([hidden]) a', page ); if ( a ) a.click(); }
	} );

	/* Features: only what is off is sent. */
	const boxes = all( '.st-toggles label' ), sync = ( l ) => { $( '[type=hidden]', l ).disabled = $( '[type=checkbox]', l ).checked; };
	boxes.forEach( ( l ) => $( '[type=checkbox]', l ).addEventListener( 'change', () => sync( l ) ) );
	all( '[data-all]' ).forEach( ( b ) => b.addEventListener( 'click', () => boxes.forEach( ( l ) => { $( '[type=checkbox]', l ).checked = !! b.dataset.all; sync( l ); } ) ) );

	/* Export and import */
	const panel = $( '#st-panel' ), file = $( '#st-file' ), ask = ( data ) => wp.apiFetch( { path: '/snn/v1/settings-transfer', method: 'POST', data } );
	const fail = ( x ) => { panel.innerHTML = `<p class="st-err" role="alert">${ e( x.message || __( 'That did not work. Please try again.', 'snn' ) ) }</p>`; };
	const picked = () => all( '[data-area]:checked', panel ).map( ( i ) => i.dataset.area );
	const wait = () => { panel.innerHTML = `<p>${ __( 'Loading…', 'snn' ) }</p>`; };
	const list = ( items ) => `<ul>${ items.map( ( t ) => `<li>${ e( t ) }</li>` ).join( '' ) }</ul>`;

	$( '#st-export' ).addEventListener( 'click', () => {
		panel.innerHTML = `<fieldset class="st-pick"><legend>${ __( 'What goes into the file', 'snn' ) }</legend>${ Object.entries( window.snnStart.areas ).map( ( [ id, l ] ) => `<label><input type="checkbox" data-area="${ e( id ) }" checked> ${ e( l ) }</label>` ).join( '' ) }</fieldset><p class="st-buttons"><button type="button" class="button button-primary" id="st-get">${ __( 'Download file', 'snn' ) }</button> <button type="button" class="button" data-close>${ __( 'Cancel', 'snn' ) }</button></p>`;
		$( '#st-get' ).addEventListener( 'click', () => {
			const areas = picked(); if ( ! areas.length ) return;
			wait();
			ask( { do: 'export', areas } ).then( ( r ) => {
				const a = document.createElement( 'a' ); a.href = URL.createObjectURL( new Blob( [ JSON.stringify( r.file, null, 1 ) ], { type: 'application/json' } ) );
				a.download = `snn-settings-${ window.snnStart.name || 'website' }-${ new Date().toISOString().slice( 0, 10 ) }.json`; a.click(); setTimeout( () => URL.revokeObjectURL( a.href ), 5000 );
				panel.innerHTML = `<p role="status">${ __( 'The file is ready. Treat it as confidential: it shows how your website is protected.', 'snn' ) }</p>`;
			} ).catch( fail );
		} );
	} );
	panel.addEventListener( 'click', ( ev ) => { if ( 'close' in ev.target.dataset ) { panel.innerHTML = ''; file.value = ''; } } );

	file.addEventListener( 'change', () => {
		if ( ! file.files[ 0 ] ) return;
		wait();
		file.files[ 0 ].text().then( ( text ) => ask( { do: 'preview', file: text } ).then( ( r ) => {
			const can = r.areas.filter( ( a ) => ! a.error && a.changes.length ), same = r.areas.filter( ( a ) => ! a.error && ! a.changes.length ), bad = r.areas.filter( ( a ) => a.error );
			panel.innerHTML = `<h3>${ e( sprintf( /* translators: %s: address of a website */ __( 'Settings from %s', 'snn' ), r.site.replace( /^https?:\/\/|\/$/g, '' ) ) ) }</h3><p class="snn-seo-soft">${ __( 'Settings in the file replace the ones here. Redirects, snippets, roles, cookie services and AI presets that are only here stay. Each change can be undone with History on its page.', 'snn' ) }</p>` +
				can.map( ( a ) => `<div class="st-area"><label><input type="checkbox" data-area="${ e( a.area ) }" ${ a.warnings.length ? '' : 'checked' }> <b>${ e( a.label ) }</b> <span class="snn-seo-soft">${ e( sprintf( /* translators: %d: number */ _n( '%d change', '%d changes', a.changes.length, 'snn' ), a.changes.length ) ) }</span></label>${ a.warnings.map( ( w ) => `<p class="st-warn">${ e( w ) }</p>` ).join( '' ) }<details><summary>${ __( 'What would change', 'snn' ) }</summary>${ list( a.changes ) }</details></div>` ).join( '' ) +
				( same.length ? `<p class="snn-seo-soft">${ e( sprintf( /* translators: %s: names of pages */ __( 'Already the same: %s.', 'snn' ), same.map( ( a ) => a.label ).join( ', ' ) ) ) }</p>` : '' ) +
				bad.map( ( a ) => `<p class="st-err">${ e( a.label ) }: ${ e( a.error ) }</p>` ).join( '' ) +
				`<p class="st-buttons">${ can.length ? `<button type="button" class="button button-primary" id="st-put">${ __( 'Import', 'snn' ) }</button> ` : '' }<button type="button" class="button" data-close>${ can.length ? __( 'Cancel', 'snn' ) : __( 'Close', 'snn' ) }</button></p>`;
			const put = $( '#st-put' );
			if ( ! put ) return;
			const free = () => { put.disabled = ! picked().length; }; free(); panel.addEventListener( 'change', free );
			put.addEventListener( 'click', () => {
				const areas = picked(); wait();
				ask( { do: 'import', file: text, areas } ).then( ( d ) => {
					const good = d.areas.filter( ( a ) => ! a.error );
					file.value = '';
					panel.innerHTML = ( good.length ? `<p class="st-ok" role="status">${ e( sprintf( /* translators: %s: names of pages */ __( 'Imported: %s.', 'snn' ), good.map( ( a ) => a.label ).join( ', ' ) ) ) }</p>` : '' ) + d.areas.filter( ( a ) => a.error ).map( ( a ) => `<p class="st-err" role="alert">${ e( a.label ) }: ${ e( a.error ) }</p>` ).join( '' );
				} ).catch( fail );
			} );
		} ) ).catch( fail );
	} );
} )();

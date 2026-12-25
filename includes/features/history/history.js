/* The button "History" beside the title of a settings page: earlier versions, what changed, and going back. */
( function () {
	'use strict';
	const { __, sprintf } = wp.i18n;
	let button = document.getElementById( 'snn-history' );
	if ( ! button ) {
		if ( ! window.snnHistoryArea ) return;
		button = document.createElement( 'button' );
		button.type = 'button'; button.id = 'snn-history'; button.className = 'page-title-action'; button.textContent = __( 'History', 'snn' );
		button.dataset.area = window.snnHistoryArea; button.dataset.parts = 'settings';
		// Some pages draw their title themselves, later or again.
		const place = () => { const h = document.querySelector( '#wpbody-content .wrap h1' ); if ( h && h.nextElementSibling !== button ) h.after( button ); };
		place(); new MutationObserver( place ).observe( document.getElementById( 'wpbody-content' ), { childList: true, subtree: true } );
	}
	const e = ( s ) => String( s ?? '' ).replace( /[&<>"']/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } )[ c ] );
	const PARTS = window.snnHistoryParts, own = button.dataset.parts.split( ' ' ), area = button.dataset.area, NOTE = 'snn-history-note';
	const ask = ( data ) => wp.apiFetch( { path: '/snn/v1/settings-history', method: 'POST', data: { area, ...data } } );
	const dlg = document.createElement( 'dialog' );
	dlg.className = 'snn-hist'; dlg.setAttribute( 'aria-labelledby', 'snn-hist-t' );
	document.body.append( dlg );
	let list = [], all = false, plan = null, error = '', busy = false;

	const who = ( v ) => ( v.source === 'before' ? __( 'Before the first recorded change', 'snn' ) : [ v.source === 'mcp' ? sprintf( /* translators: %s: name of an assistant */ __( 'Assistant: %s', 'snn' ), v.agent || 'MCP' ) : v.source === 'cli' ? 'WP-CLI' : '', v.user ].filter( Boolean ).join( ', ' ) );
	const when = ( v ) => new Date( v.time ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } );
	const lines = ( changes ) => `<ul>${ changes.map( ( c ) => `<li>${ Object.keys( PARTS ).length < 2 ? '' : `<small>${ e( PARTS[ c.part ] ) }</small> ` }${ e( c.text ) }</li>` ).join( '' ) }</ul>`;
	const mine = ( v, i ) => all || v.source === 'before' || i === 0 || v.changes.some( ( c ) => own.includes( c.part ) );

	function draw( focus ) {
		const head = `<div class="sh-t"><h2 id="snn-hist-t">${ plan ? e( sprintf( /* translators: %s: date and time */ __( 'Restore the version of %s', 'snn' ), when( plan.v ) ) ) : __( 'History', 'snn' ) }</h2><button type="button" data-h="close" aria-label="${ e( __( 'Close', 'snn' ) ) }"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></div>${ error ? `<p class="sh-err" role="alert">${ e( error ) }</p>` : '' }`;
		if ( plan ) {
			dlg.innerHTML = head + `<div class="sh-b">${ Object.keys( PARTS ).length < 2 ? '' : `<fieldset><legend>${ __( 'Restore', 'snn' ) }</legend>${ Object.entries( PARTS ).map( ( [ k, l ] ) => `<label><input type="checkbox" data-part="${ k }" ${ plan.parts.includes( k ) ? 'checked' : '' }> ${ e( l ) }</label>` ).join( '' ) }</fieldset>` }<h3>${ __( 'This would change now', 'snn' ) }</h3>${ busy ? `<p>${ __( 'Loading…', 'snn' ) }</p>` : plan.changes.length ? lines( plan.changes ) : `<p>${ __( 'Nothing. These settings are the same today.', 'snn' ) }</p>` }${ plan.warnings.map( ( w ) => `<p class="sh-wa">${ e( w ) }</p>` ).join( '' ) }</div><div class="sh-f"><button type="button" class="button button-primary" data-h="restore" ${ busy || ! plan.changes.length ? 'disabled' : '' }>${ __( 'Restore', 'snn' ) }</button><button type="button" class="button" data-h="back" id="sh-back">${ __( 'Back', 'snn' ) }</button><small>${ __( 'Restoring can be undone: the version of now stays in the history.', 'snn' ) }</small></div>`;
		} else {
			const show = list.filter( mine );
			dlg.innerHTML = head + `<div class="sh-b">${ busy ? `<p>${ __( 'Loading…', 'snn' ) }</p>` : show.length ? show.map( ( v ) => `<div class="sh-v"><div><b>${ e( when( v ) ) }</b>${ v.current ? `<span>${ __( 'Current', 'snn' ) }</span>` : '' } <small>${ e( who( v ) ) }${ v.restored ? ' · ' + __( 'restored', 'snn' ) : '' }</small>${ v.changes.length ? lines( v.changes ) : '' }</div>${ v.current ? '' : `<button type="button" class="button" data-h="look" data-v="${ v.version }" aria-label="${ e( sprintf( /* translators: %s: date and time */ __( 'Restore the version of %s', 'snn' ), when( v ) ) ) }">${ __( 'Restore…', 'snn' ) }</button>` }</div>` ).join( '' ) : `<p>${ __( 'No changes recorded yet. From now on every saved change is kept here, the last 100.', 'snn' ) }</p>` }</div><div class="sh-f">${ list.length > list.filter( ( v, i ) => v.source === 'before' || i === 0 || v.changes.some( ( c ) => own.includes( c.part ) ) ).length ? `<label><input type="checkbox" data-all ${ all ? 'checked' : '' }> ${ __( 'Show changes of all three: post types, taxonomies, field groups', 'snn' ) }</label>` : '' }</div>`;
		}
		if ( focus ) dlg.querySelector( focus )?.focus();
	}
	const fail = ( x ) => { busy = false; error = x.message || __( 'That did not work. Please try again.', 'snn' ); draw(); };
	function look() {
		if ( ! plan.parts.length ) { plan.changes = []; plan.warnings = []; draw(); return; }
		busy = true; const p = plan;
		ask( { do: 'preview', version: p.v.version, parts: p.parts } ).then( ( r ) => { if ( plan !== p ) return; busy = false; plan.changes = r.changes; plan.warnings = r.warnings; draw( '#sh-back' ); } ).catch( fail );
		draw();
	}
	button.addEventListener( 'click', () => { plan = null; error = ''; busy = true; draw(); dlg.showModal(); ask( { do: 'list' } ).then( ( r ) => { busy = false; list = r.versions; draw(); } ).catch( fail ); } );
	dlg.addEventListener( 'click', ( ev ) => {
		if ( ev.target === dlg ) { dlg.close(); return; }
		const b = ev.target.closest( '[data-h]' ); if ( ! b ) return;
		error = '';
		if ( b.dataset.h === 'close' ) dlg.close();
		if ( b.dataset.h === 'back' ) { plan = null; draw(); }
		if ( b.dataset.h === 'look' ) { plan = { v: list.find( ( v ) => v.version === +b.dataset.v ), parts: [ ...own ], changes: [], warnings: [] }; look(); }
		if ( b.dataset.h === 'restore' ) { busy = true; draw(); ask( { do: 'restore', version: plan.v.version, parts: plan.parts } ).then( () => { try { sessionStorage.setItem( NOTE, '1' ); } catch ( x ) {} window.location.reload(); } ).catch( fail ); }
	} );
	dlg.addEventListener( 'change', ( ev ) => {
		if ( 'all' in ev.target.dataset ) { all = ev.target.checked; draw( '[data-all]' ); }
		const p = ev.target.dataset.part; if ( p ) { plan.parts = ev.target.checked ? [ ...plan.parts, p ] : plan.parts.filter( ( x ) => x !== p ); look(); }
	} );
	try { if ( sessionStorage.getItem( NOTE ) ) { sessionStorage.removeItem( NOTE ); const p = document.createElement( 'div' ); p.className = 'notice notice-success'; p.setAttribute( 'role', 'status' ); p.innerHTML = `<p>${ e( __( 'Version restored.', 'snn' ) ) }</p>`; ( document.querySelector( '.wp-header-end' ) || button ).after( p ); } } catch ( x ) {}
} )();

/** SNN Settings → Security Settings: recommended switches, the REST search, and the reminder to save. */
( function ( cfg ) {
	const form = document.getElementById( 'snn-sec-form' );
	if ( ! form ) {
		return;
	}
	const bar = form.querySelector( '.snn-seo-save' );
	const dirty = () => { bar.classList.add( 'is-dirty' ); bar.querySelector( 'span' ).textContent = cfg.dirty; };
	form.addEventListener( 'input', ( e ) => { if ( e.target.id !== 'snn-endpoint-search' ) { dirty(); } } );
	const good = document.getElementById( 'snn-sec-good' );
	if ( good ) {
		good.addEventListener( 'click', () => {
			cfg.good.forEach( ( name ) => { const box = form.querySelector( '[name="snn_security_options[' + name + ']"]' ); if ( ! box.checked ) { box.checked = true; box.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } } );
			dirty();
			bar.querySelector( '#submit' ).focus();
		} );
	}

	/* A link to a place inside closed details opens them. */
	const search = document.getElementById( 'snn-endpoint-search' );
	const closed = document.getElementById( 'snn-sec-closed' );
	const found = document.getElementById( 'snn-sec-found' );
	const line = ( route, text, act ) => {
		const li = document.createElement( 'li' ), code = document.createElement( 'code' ), button = document.createElement( 'button' );
		code.textContent = route;
		button.type = 'button';
		button.className = 'button-link';
		button.textContent = text;
		button.setAttribute( 'aria-label', text + ': ' + route );
		button.addEventListener( 'click', act );
		li.append( code, button );
		return li;
	};
	const is = () => [ ...closed.querySelectorAll( 'input' ) ].map( ( i ) => i.value );
	closed.addEventListener( 'click', ( e ) => { if ( e.target.matches( 'button' ) ) { e.target.closest( 'li' ).remove(); dirty(); draw(); } } );
	let all = null;
	function draw() {
		const q = search.value.trim().toLowerCase();
		found.replaceChildren();
		if ( ! q || ! all ) {
			return;
		}
		const now = is(), hits = all.filter( ( r ) => r.toLowerCase().includes( q ) && ! now.includes( r ) );
		hits.slice( 0, 30 ).forEach( ( route ) => found.append( line( route, cfg.block, () => {
			const li = line( route, cfg.free, () => {} ), input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = 'snn_security_options[disabled_rest_endpoints][]';
			input.value = route;
			li.append( input );
			closed.append( li );
			dirty();
			draw();
			search.focus();
		} ) ) );
		if ( hits.length > 30 || ! hits.length ) {
			const li = document.createElement( 'li' );
			li.textContent = hits.length ? cfg.more.replace( '%d', hits.length - 30 ) : cfg.none;
			found.append( li );
		}
	}
	search.addEventListener( 'focus', () => { if ( ! all ) { all = []; fetch( cfg.ajax, { credentials: 'same-origin' } ).then( ( r ) => r.json() ).then( ( d ) => { all = d.data; draw(); }, () => { all = null; } ); } } );
	search.addEventListener( 'input', draw );
	search.addEventListener( 'keydown', ( e ) => { if ( e.key === 'Enter' ) { e.preventDefault(); } } );
} )( window.snnSecurity );

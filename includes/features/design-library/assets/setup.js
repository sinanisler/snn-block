/* SNN Settings → Website Setup. The choices are here; the preview on the right is drawn by the website (setup.php). */
( function () {
	'use strict';
	const D = window.snnSetup, { __, sprintf, _n } = wp.i18n, root = document.getElementById( 'snn-setup' );
	if ( ! D || ! root ) return;
	const esc = ( s ) => String( s ).replace( /[&<>"]/g, ( c ) => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[ c ] ) );
	const copy = ( x ) => JSON.parse( JSON.stringify( x ) );
	const asObject = ( x ) => ( Array.isArray( x ) ? {} : x );
	const fresh = ( trade ) => { const s = copy( D.trades[ trade ].start ); s.tones = asObject( s.tones ); return s; };
	let S = D.saved ? copy( D.saved ) : fresh( 'bakery' );
	S.tones = asObject( S.tones );
	if ( ! S.name && D.name ) S.name = D.name;
	let step = 0, from = 0, page = 'home', width = 1280, done = null, busy = false, colors = null, touched = !! D.saved, brought = '';
	if ( D.saved ) from = Math.max( 0, Math.floor( D.trades[ S.trade ].designs.indexOf( S.design ) / 3 ) * 3 );

	const NAMES = {
		sections: { hero: __( 'Opener', 'snn' ), services: __( 'Services', 'snn' ), story: __( 'About', 'snn' ), steps: __( 'How it works', 'snn' ), numbers: __( 'Numbers', 'snn' ), quote: __( 'Customer quote', 'snn' ), cta: __( 'Call to action', 'snn' ) },
		tones: { light: __( 'Light', 'snn' ), soft: __( 'Soft', 'snn' ), dark: __( 'Dark', 'snn' ), accent: __( 'Main color', 'snn' ) },
		goals: { enquiries: __( 'Get enquiries', 'snn' ), sell: __( 'Sell something', 'snn' ), bookings: __( 'Take bookings', 'snn' ), publish: __( 'Publish articles', 'snn' ), work: __( 'Show my work', 'snn' ) },
		text: { s: __( 'Small', 'snn' ), m: __( 'Normal', 'snn' ), l: __( 'Large', 'snn' ) },
		space: { tight: __( 'Tight', 'snn' ), normal: __( 'Normal', 'snn' ), airy: __( 'Airy', 'snn' ) },
		shape: { sharp: __( 'Sharp', 'snn' ), soft: __( 'Soft', 'snn' ), round: __( 'Round', 'snn' ) },
	};
	const family = ( slug ) => ( 'system' === slug ? 'system-ui, sans-serif' : `'SNN ${ D.fonts[ slug ] }', sans-serif` );
	/** The same test as the server's, or close to it: something@something.xx */
	const mailOk = () => ! S.details.email || /^[^\s@,;<>"]+@[^\s@,;<>"]+\.[^\s@.,;<>"]{2,}$/.test( S.details.email.trim() );
	const mailNote = () => { const el = body.querySelector( '#ss-mail' ); if ( el ) el.textContent = mailOk() ? '' : __( 'This email address is not complete. It is left out until it is.', 'snn' ); };
	const business = () => S.name || D.trades[ S.trade ].business;

	/* The frame */
	root.innerHTML = `<section class="side" aria-label="${ esc( __( 'Setup', 'snn' ) ) }"><div class="top"><span id="ss-no"></span><button type="button" class="link" id="ss-out"></button></div><div class="prog"><i></i></div><div class="body" tabindex="-1"></div><div class="foot"><button type="button" class="button" id="ss-back">${ esc( __( 'Back', 'snn' ) ) }</button><button type="button" class="button see" id="ss-see">${ esc( __( 'Preview', 'snn' ) ) }</button><button type="button" class="button button-primary" id="ss-next">${ esc( __( 'Next', 'snn' ) ) }</button></div></section>
	<section class="show" aria-label="${ esc( __( 'Preview of your website', 'snn' ) ) }"><div class="bar"><select id="ss-page" aria-label="${ esc( __( 'Page in the preview', 'snn' ) ) }"></select><div class="seg" id="ss-dev"><button type="button" data-w="1280" aria-pressed="true">${ esc( __( 'Desktop', 'snn' ) ) }</button><button type="button" data-w="768" aria-pressed="false">${ esc( __( 'Tablet', 'snn' ) ) }</button><button type="button" data-w="390" aria-pressed="false">${ esc( __( 'Mobile', 'snn' ) ) }</button></div></div><div class="stage"><div class="busy" role="status" hidden>${ esc( __( 'Loading …', 'snn' ) ) }</div></div></section>`;
	const $ = ( q ) => root.querySelector( q ), body = $( '.body' ), stage = $( '.stage' );

	/* ---- The preview ---- */
	const address = ( s, p ) => D.preview + '&p=' + p + '&s=' + btoa( unescape( encodeURIComponent( JSON.stringify( s ) ) ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	let frame = null, next = null, timer = 0, goTo = '';
	/** A frame as wide as the screen it shows, scaled down when there is less room. */
	function fit() {
		const w = stage.clientWidth, h = stage.clientHeight, pad = width >= 1280 ? 0 : 20, z = Math.min( 1, ( w - pad * 2 ) / width );
		stage.querySelectorAll( 'iframe' ).forEach( ( f ) => {
			f.style.width = width + 'px';
			f.style.height = Math.ceil( ( h - pad ) / z ) + 'px';
			f.style.transform = `scale(${ z }) translateX(-50%)`;
			f.style.top = pad + 'px';
		} );
		body.querySelectorAll( '.th .box' ).forEach( ( b ) => { const k = b.clientWidth / 1280; b.firstElementChild.style.transform = `scale(${ k })`; b.style.height = Math.round( 760 * k ) + 'px'; } );
	}
	/** Draws the page again in a second frame and changes them when it is ready, at the same place. */
	function draw( wait = 0 ) {
		clearTimeout( timer );
		timer = setTimeout( () => {
			if ( next ) next.remove();
			const f = document.createElement( 'iframe' );
			next = f;
			f.className = 'wait';
			f.title = __( 'Preview of your website', 'snn' );
			f.src = address( S, page );
			f.dataset.page = page;
			const kit = JSON.stringify( S.kit );
			$( '.busy' ).hidden = false;
			f.onload = () => {
				if ( f !== next ) return;
				const same = frame && frame.dataset.page === f.dataset.page;
				if ( same ) f.contentWindow.scrollTo( 0, frame.contentWindow.scrollY );
				const el = goTo && f.contentDocument.getElementById( 'section-' + goTo );
				if ( el ) f.contentWindow.scrollTo( 0, Math.max( 0, el.getBoundingClientRect().top + f.contentWindow.scrollY - 80 ) );
				goTo = '';
				f.classList.remove( 'wait' );
				const old = frame;
				frame = f;
				next = null;
				$( '.busy' ).hidden = true;
				if ( kit !== JSON.stringify( S.kit ) ) restyle(); // Chosen while the page was still loading.
				if ( old ) setTimeout( () => old.remove(), 200 );
			};
			stage.append( f );
			fit();
		}, wait );
	}
	/** Colors, fonts and sizes only change the style sheet of the page that is there. */
	let ask = 0, cssTimer = 0;
	function restyle( wait = 0 ) {
		clearTimeout( cssTimer );
		cssTimer = setTimeout( () => {
			const n = ++ask;
			wp.apiFetch( { path: '/snn/v1/setup', method: 'POST', data: { do: 'css', choices: S } } ).then( ( r ) => {
				if ( n !== ask ) return;
				colors = r.colors;
				[ frame, next ].forEach( ( f ) => { const el = f && f.contentDocument && f.contentDocument.getElementById( 'snn-global-inline-css' ); if ( el ) el.textContent = r.css; } );
				contrast();
			} ).catch( () => draw() );
		}, wait );
	}
	function contrast() {
		const el = body.querySelector( '#ss-contrast' );
		if ( ! el || ! colors ) return;
		const same = colors[ 'primary-text' ] === colors.primary;
		el.innerHTML = same ? esc( __( 'Your main color can be read well on this background.', 'snn' ) ) : esc( __( 'Your main color is too weak for small text on this background. Buttons keep it, links use a stronger tone:', 'snn' ) ) + ` <i style="display:inline-block;width:14px;height:14px;vertical-align:-2px;border:1px solid rgba(0,0,0,.2);background:${ colors[ 'primary-text' ] }"></i>`;
	}
	window.addEventListener( 'message', ( e ) => { if ( e.origin === location.origin && e.data && e.data.snnSetup ) { const p = e.data.snnSetup; if ( [ ...$( '#ss-page' ).options ].some( ( o ) => o.value === p ) ) { page = p; pages(); draw(); } } } );
	window.addEventListener( 'resize', fit );
	function pages() {
		const list = [ 'home', ...D.pagelist.filter( ( p ) => S.pages.includes( p ) && 'blog' !== p ), ...( S.legal ? [ 'imprint', 'privacy' ] : [] ) ];
		if ( ! list.includes( page ) ) page = 'home';
		$( '#ss-page' ).innerHTML = list.map( ( p ) => `<option value="${ p }"${ p === page ? ' selected' : '' }>${ esc( D.pages[ p ] ) }</option>` ).join( '' );
	}

	/* ---- The steps ---- */
	const btn = ( key, value, label, on, sub = '' ) => `<button type="button" class="o" data-${ key }="${ esc( value ) }" aria-pressed="${ !! on }">${ label }${ sub ? `<small>${ esc( sub ) }</small>` : '' }</button>`;
	const head = ( title, text ) => `<h1>${ esc( title ) }</h1><p>${ esc( text ) }</p>`;
	const STEPS = [
		[ __( 'Your website', 'snn' ), () => head( __( 'What is your website for?', 'snn' ), __( 'Texts, pictures and pages follow from this. You can change everything later.', 'snn' ) )
			+ ( D.done ? `<div class="note">${ esc( sprintf( /* translators: %s: date and time */ __( 'You made a website with this setup on %s.', 'snn' ), D.done.time ) ) } ${ esc( __( 'When you finish it again, the new one replaces it: its pages go to the trash.', 'snn' ) ) }${ D.done.changed ? ' <b>' + esc( sprintf( /* translators: %d: number */ _n( '%d of these pages was changed since.', '%d of these pages were changed since.', D.done.changed, 'snn' ), D.done.changed ) ) + '</b>' : '' }<br><button type="button" class="link" data-act="undo">${ esc( __( 'Take it back now', 'snn' ) ) }</button></div>` : D.fresh ? '' : `<div class="note warn">${ esc( __( 'This website has a design already. Finishing the setup changes its colors, fonts, header, footer and start page. You can take that back.', 'snn' ) ) }${ D.ready ? '' : `<br><button type="button" class="link" data-act="skip">${ esc( __( 'Keep my design and only add the patterns', 'snn' ) ) }</button>` }</div>` )
			+ `<label class="f" for="ss-name">${ esc( __( 'Name of your business or project', 'snn' ) ) }</label><input type="text" id="ss-name" data-in="name" maxlength="80" value="${ esc( S.name ) }" placeholder="${ esc( D.trades[ S.trade ].business ) }">
			<h2>${ esc( __( 'What fits best?', 'snn' ) ) }</h2><div class="op c2">${ Object.entries( D.trades ).map( ( [ k, t ] ) => btn( 'trade', k, esc( t.name ), k === S.trade ) ).join( '' ) }</div>
			<h2>${ esc( __( 'Your main goal', 'snn' ) ) }</h2><div class="op c2">${ Object.entries( NAMES.goals ).map( ( [ k, n ] ) => btn( 'goal', k, esc( n ), k === S.goal ) ).join( '' ) }</div>` ],
		[ __( 'Colors', 'snn' ), () => head( __( 'Your colors', 'snn' ), __( 'Choose a palette. All other colors are worked out from it, so everything stays readable.', 'snn' ) )
			+ `<div class="op c2">${ Object.entries( D.palettes ).map( ( [ k, p ] ) => btn( 'palette', k, `<span class="sw"><i style="background:${ p[ 1 ] }"></i><i style="background:${ p[ 2 ] }"></i></span>${ esc( p[ 0 ] ) }`, p[ 1 ] === S.kit.primary && p[ 2 ] === S.kit.accent ) ).join( '' ) }</div>
			<h2>${ esc( __( 'Background', 'snn' ) ) }</h2><div class="op c3">${ Object.entries( D.grounds ).map( ( [ k, g ] ) => btn( 'kit-ground', k, `<span class="sw"><i style="background:${ g[ 1 ] }"></i></span>${ esc( g[ 0 ] ) }`, k === S.kit.ground ) ).join( '' ) }</div>
			<h2>${ esc( __( 'Your own colors', 'snn' ) ) }</h2><div class="op c2"><label class="own"><input type="color" data-color="primary" value="${ S.kit.primary }">${ esc( __( 'Main color', 'snn' ) ) }</label><label class="own"><input type="color" data-color="accent" value="${ S.kit.accent }">${ esc( __( 'Second color', 'snn' ) ) }</label></div><div class="note" id="ss-contrast" role="status"></div>` ],
		[ __( 'Design', 'snn' ), () => { const f = D.trades[ S.trade ].designs; return head( __( 'Which design feels right?', 'snn' ), __( 'Three that suit you, in your colors. Fonts, sizes and layouts can be changed in the next steps.', 'snn' ) )
			+ `<div class="op" style="gap:16px">${ [ 0, 1, 2 ].map( ( i ) => { const k = f[ ( from + i ) % f.length ]; return `<button type="button" class="o th" data-design="${ k }" aria-pressed="${ k === S.design }"><span class="box"><iframe src="${ address( { ...S, ...design( k ) }, 'home' ) }" tabindex="-1" aria-hidden="true" loading="lazy"></iframe></span><span class="n">${ esc( D.designs[ k ].name ) }</span></button>`; } ).join( '' ) }</div><p style="margin-top:14px"><button type="button" class="button" data-act="others">${ esc( __( 'Show three others', 'snn' ) ) }</button></p>`; } ],
		[ __( 'Fonts', 'snn' ), () => head( __( 'Your fonts', 'snn' ), __( 'Each pair fits together. The files are stored on your website, nothing is loaded from Google.', 'snn' ) )
			+ `<div class="op">${ Object.entries( D.pairs ).map( ( [ k, p ] ) => btn( 'kit-pair', k, `<span style="display:block;font:${ p[ 3 ] } 22px/1.25 ${ family( p[ 1 ] ) };letter-spacing:${ p[ 4 ] };overflow-wrap:anywhere">${ esc( business() ) }</span><span style="display:block;font:14px/1.5 ${ family( p[ 2 ] ) };margin:3px 0 4px">${ esc( __( 'This is how longer text looks on your pages.', 'snn' ) ) }</span>`, k === S.kit.pair, p[ 0 ] + ': ' + ( 'system' === p[ 1 ] ? __( 'font of the device', 'snn' ) : D.fonts[ p[ 1 ] ] + ( p[ 1 ] !== p[ 2 ] ? ' + ' + D.fonts[ p[ 2 ] ] : '' ) ) ) ).join( '' ) }</div>` ],
		[ __( 'Sizes and corners', 'snn' ), () => head( __( 'Sizes and corners', 'snn' ), __( 'One choice changes the whole scale, on every page and every screen.', 'snn' ) )
			+ `<h2>${ esc( __( 'Text size', 'snn' ) ) }</h2><div class="op c3">${ Object.keys( D.text ).map( ( k ) => btn( 'kit-text', k, esc( NAMES.text[ k ] ), k === S.kit.text, D.text[ k ][ 0 ] + ' px' ) ).join( '' ) }</div><h2>${ esc( __( 'Space', 'snn' ) ) }</h2><div class="op c3">${ Object.keys( NAMES.space ).map( ( k ) => btn( 'kit-space', k, esc( NAMES.space[ k ] ), k === S.kit.space ) ).join( '' ) }</div><h2>${ esc( __( 'Corners', 'snn' ) ) }</h2><div class="op c3">${ Object.keys( D.shape ).map( ( k ) => btn( 'kit-shape', k, `<span style="display:block;height:30px;border:2px solid;border-width:2px 0 0 2px;border-radius:${ Math.min( D.shape[ k ][ 1 ], 22 ) }px 0 0 0;margin-bottom:7px"></span>${ esc( NAMES.shape[ k ] ) }`, k === S.kit.shape ) ).join( '' ) }</div>` ],
		[ __( 'Pages', 'snn' ), () => head( __( 'Build your pages', 'snn' ), __( 'Try other layouts for the start page. Your texts stay.', 'snn' ) )
			+ Object.entries( D.sections ).map( ( [ k, l ] ) => { const off = S.off.includes( k ), n = NAMES.sections[ k ]; return `<div class="row"><div><b>${ esc( n ) }</b><label class="ck" style="min-height:0"><input type="checkbox" data-show="${ k }"${ off ? '' : ' checked' }>${ esc( __( 'Show', 'snn' ) ) }</label></div><div${ off ? ' hidden' : '' }>${ l.length > 1 ? `<button type="button" class="q" data-turn="${ k },-1" aria-label="${ esc( sprintf( /* translators: %s: section */ __( '%s: previous layout', 'snn' ), n ) ) }">←</button>` : '' }<span>${ esc( D.layouts[ S.layouts[ k ] ] ) }</span>${ l.length > 1 ? `<button type="button" class="q" data-turn="${ k },1" aria-label="${ esc( sprintf( /* translators: %s: section */ __( '%s: next layout', 'snn' ), n ) ) }">→</button>` : '' }<select data-tone="${ k }" aria-label="${ esc( sprintf( /* translators: %s: section */ __( '%s: tone', 'snn' ), n ) ) }">${ Object.entries( NAMES.tones ).map( ( [ t, label ] ) => `<option value="${ t }"${ ( S.tones[ k ] || 'light' ) === t ? ' selected' : '' }>${ esc( label ) }</option>` ).join( '' ) }</select></div></div>`; } ).join( '' )
			+ `<h2>${ esc( __( 'More pages', 'snn' ) ) }</h2>${ D.pagelist.map( ( p ) => `<label class="ck"><input type="checkbox" data-page="${ p }"${ S.pages.includes( p ) ? ' checked' : '' }>${ esc( D.pages[ p ] ) }</label>` ).join( '' ) }<label class="ck"><input type="checkbox" data-legal${ S.legal ? ' checked' : '' }>${ esc( D.pages.imprint + ', ' + D.pages.privacy ) }</label><p class="hint">${ esc( __( 'Most websites in Germany need both.', 'snn' ) ) }</p>` ],
		[ __( 'Your details', 'snn' ), () => head( __( 'How can people reach you?', 'snn' ), __( 'This goes into the footer, the contact page and the imprint. Empty fields are left out.', 'snn' ) )
			+ [ [ 'phone', __( 'Phone', 'snn' ), 'text' ], [ 'email', __( 'Email', 'snn' ), 'email' ], [ 'address', __( 'Address', 'snn' ), 'text' ], [ 'hours', __( 'Opening hours', 'snn' ), 'text' ] ].map( ( [ k, n, t ] ) => `<label class="f" for="ss-${ k }">${ esc( n ) }</label><input type="${ t }" id="ss-${ k }" data-detail="${ k }" maxlength="160" value="${ esc( S.details[ k ] ) }" placeholder="${ esc( D.sample[ k ] ) }"${ 'email' === k ? ' aria-describedby="ss-mail"' : '' }>${ 'email' === k ? '<p class="hint" id="ss-mail" role="status" style="color:#b32d2e"></p>' : '' }` ).join( '' ) ],
		[ __( 'Finish', 'snn' ), () => {
			const d = { ...S.details, email: mailOk() ? S.details.email.trim() : '' }, open = ! ( S.name && d.address && d.email );
			const item = ( a, b ) => `<li><span>${ esc( a ) }</span><small>${ esc( b ) }</small></li>`;
			return head( __( 'Ready to make your website', 'snn' ), __( 'It will be public at once. Every text, picture and layout can be changed afterwards.', 'snn' ) )
				+ `<ul class="list">${ item( __( 'Design', 'snn' ), D.designs[ S.design ].name + ', ' + D.pairs[ S.kit.pair ][ 0 ] ) }${ item( __( 'Pages', 'snn' ), String( 1 + S.pages.length + ( S.legal ? 2 : 0 ) ) ) }${ item( __( 'Name', 'snn' ), S.name || __( 'missing', 'snn' ) ) }${ item( __( 'Contact', 'snn' ), d.phone || d.email || d.address ? [ d.phone, d.email ].filter( Boolean ).join( ', ' ) || d.address : __( 'missing', 'snn' ) ) }</ul>
				<div class="note warn">${ esc( __( 'The texts, prices, numbers and the customer quote are examples. Replace them before you show the website to anyone.', 'snn' ) ) }${ S.legal ? ' ' + esc( open ? __( 'Imprint and privacy stay drafts: name, address and email are needed first.', 'snn' ) : __( 'Privacy stays a draft until you add your text.', 'snn' ) ) : '' }</div>
				<div class="acts"><button type="button" class="button button-primary" data-act="apply">${ esc( __( 'Make my website', 'snn' ) ) }</button></div><p class="hint" id="ss-error" role="alert" style="color:#b32d2e"></p>`; } ],
	];
	const design = ( k ) => { const d = copy( D.designs[ k ] ); return { design: k, kit: { ...S.kit, ...d.kit }, header: d.header, layouts: d.layouts, tones: asObject( d.tones ) }; };

	function screenDone() {
		$( '#ss-no' ).textContent = __( 'Your website is ready', 'snn' );
		$( '.prog i' ).style.width = '100%';
		body.innerHTML = head( __( 'Your website is ready', 'snn' ), __( 'These are normal pages now. Open one and click into a text to change it.', 'snn' ) )
			+ `<ul class="list">${ done.pages.map( ( p ) => `<li><span>${ esc( p.title ) }${ p.draft ? ` <small>(${ esc( __( 'Draft', 'snn' ) ) })</small>` : '' }</span><span style="white-space:nowrap">${ p.view ? `<a href="${ esc( p.view ) }" target="_blank" rel="noopener">${ esc( __( 'View', 'snn' ) ) }</a> &nbsp; ` : '' }<a href="${ esc( p.edit ) }">${ esc( __( 'Edit', 'snn' ) ) }</a></span></li>` ).join( '' ) }</ul>${ done.pages.some( ( p ) => p.draft ) ? `<div class="note">${ esc( __( 'Drafts are not in the footer yet. Add their links there when you publish them.', 'snn' ) ) }</div>` : '' }
			<div class="acts"><a class="button button-primary" href="${ esc( done.home ) }">${ esc( __( 'Look at my website', 'snn' ) ) }</a><a class="button" href="${ esc( done.parts ) }">${ esc( __( 'Edit header and footer', 'snn' ) ) }</a><button type="button" class="button" data-act="again">${ esc( __( 'Back to my choices', 'snn' ) ) }</button><button type="button" class="link" data-act="undo">${ esc( __( 'Take everything back', 'snn' ) ) }</button></div>`;
		$( '#ss-next' ).hidden = $( '#ss-back' ).hidden = true;
		$( '#ss-out' ).textContent = __( 'Close', 'snn' );
	}
	function show( top ) {
		if ( done ) return screenDone();
		$( '#ss-no' ).textContent = sprintf( /* translators: 1: number of the step, 2: number of steps, 3: name of the step */ __( 'Step %1$d of %2$d: %3$s', 'snn' ), step + 1, STEPS.length, STEPS[ step ][ 0 ] );
		$( '.prog i' ).style.width = ( step + 1 ) / STEPS.length * 100 + '%';
		$( '#ss-out' ).textContent = step || touched || ! D.fresh ? __( 'Close', 'snn' ) : __( 'Skip, I know WordPress', 'snn' );
		$( '#ss-back' ).hidden = false;
		$( '#ss-back' ).style.visibility = step ? '' : 'hidden';
		$( '#ss-next' ).hidden = step === STEPS.length - 1;
		const y = body.scrollTop;
		body.innerHTML = STEPS[ step ][ 1 ]();
		body.scrollTop = top ? 0 : y;
		if ( top ) body.focus( { preventScroll: true } );
		if ( 1 === step ) contrast();
		mailNote();
		pages();
		fit();
	}
	/** Draws the step again and gives the focus back to what was used. */
	function again( el ) {
		const a = [ ...el.attributes ].find( ( x ) => x.name.startsWith( 'data-' ) );
		show();
		const now = a && body.querySelector( `[${ a.name }="${ CSS.escape( a.value ) }"]` );
		if ( now ) now.focus( { preventScroll: true } );
	}

	const post = ( data ) => wp.apiFetch( { path: '/snn/v1/setup', method: 'POST', data } );
	function act( what, el ) {
		if ( busy ) return;
		if ( 'others' === what ) { from = ( from + 3 ) % D.trades[ S.trade ].designs.length; return show(); }
		if ( 'again' === what ) { done = null; step = 2; location.reload(); return; }
		if ( 'undo' === what && ! window.confirm( __( 'Take the last setup back? Its pages go to the trash. Header, footer, start page and design are as they were before.', 'snn' ) ) ) return;
		busy = true;
		el.disabled = true;
		const label = el.textContent;
		el.textContent = 'apply' === what ? __( 'Making your website …', 'snn' ) : __( 'One moment …', 'snn' );
		post( { do: what, choices: S } ).then( ( r ) => {
			busy = false;
			if ( 'undo' === what || 'skip' === what ) { window.onbeforeunload = null; location.href = 'skip' === what ? D.newPage : location.href; return; }
			window.onbeforeunload = null;
			done = r;
			// The website shows no page title above the design, so the editor hides it too (its switch "Hide Title").
			try { r.pages.forEach( ( p ) => window.localStorage.setItem( 'snn-hide-title-' + new URL( p.edit, location.href ).searchParams.get( 'post' ), '1' ) ); } catch ( e ) {}
			screenDone();
			body.scrollTop = 0;
			body.focus();
		} ).catch( ( e ) => {
			busy = false;
			el.disabled = false;
			el.textContent = label;
			const box = body.querySelector( '#ss-error' );
			if ( box ) box.textContent = ( e && e.message ) || __( 'That did not work. Please try again.', 'snn' ); else window.alert( ( e && e.message ) || __( 'That did not work. Please try again.', 'snn' ) );
		} );
	}

	const change = () => { touched = true; window.onbeforeunload = () => true; };
	body.addEventListener( 'click', ( e ) => {
		const b = e.target.closest( 'button' );
		if ( ! b || b.disabled ) return;
		const d = b.dataset, kit = Object.keys( d ).find( ( k ) => k.startsWith( 'kit' ) );
		if ( d.act ) return act( d.act, b );
		change();
		if ( d.trade ) {
			const keep = { name: S.name, goal: S.goal, details: S.details, pages: S.pages, legal: S.legal }, was = D.trades[ S.trade ].start.kit, own = {};
			// Colors the person chose stay. Only the suggestion of the trade changes.
			if ( S.kit.primary !== was.primary || S.kit.accent !== was.accent ) { own.primary = S.kit.primary; own.accent = S.kit.accent; }
			if ( S.kit.ground !== was.ground ) own.ground = S.kit.ground;
			S = Object.assign( fresh( d.trade ), keep );
			Object.assign( S.kit, own );
			from = 0;
			draw();
		} else if ( d.goal ) {
			S.goal = d.goal;
			const p = D.goals[ d.goal ];
			// The page of the goal before goes again when only that goal had brought it.
			if ( brought && brought !== p ) S.pages = S.pages.filter( ( x ) => x !== brought );
			if ( brought !== p ) brought = '';
			if ( ! S.pages.includes( p ) ) { brought = p; S.pages = D.pagelist.filter( ( x ) => x === p || S.pages.includes( x ) ); }
			draw();
		} else if ( d.palette ) {
			[ , S.kit.primary, S.kit.accent ] = D.palettes[ d.palette ];
			restyle();
		} else if ( kit ) {
			S.kit[ kit.slice( 3 ).toLowerCase() ] = d[ kit ];
			restyle();
		} else if ( d.design ) {
			Object.assign( S, design( d.design ) );
			page = 'home';
			body.querySelectorAll( '[data-design]' ).forEach( ( x ) => x.setAttribute( 'aria-pressed', x === b ) );
			pages();
			return draw();
		} else if ( d.turn ) {
			const [ k, n ] = d.turn.split( ',' ), l = D.sections[ k ];
			S.layouts[ k ] = l[ ( l.indexOf( S.layouts[ k ] ) + Number( n ) + l.length ) % l.length ];
			page = 'home';
			goTo = k;
			draw();
		}
		again( b );
	} );
	body.addEventListener( 'input', ( e ) => {
		const d = e.target.dataset;
		if ( d.in ) { S.name = e.target.value; change(); draw( 500 ); }
		if ( d.detail ) { S.details[ d.detail ] = e.target.value; if ( 'email' !== d.detail || mailOk() ) mailNote(); change(); draw( 600 ); }
		if ( d.color ) { S.kit[ d.color ] = e.target.value; change(); restyle( 60 ); }
	} );
	body.addEventListener( 'change', ( e ) => {
		const t = e.target, d = t.dataset;
		if ( d.color ) return again( t );
		if ( 'email' === d.detail ) return mailNote();
		if ( d.show ) { S.off = t.checked ? S.off.filter( ( x ) => x !== d.show ) : [ ...S.off, d.show ]; goTo = t.checked ? d.show : ''; page = 'home'; }
		else if ( d.page ) brought = '', S.pages = D.pagelist.filter( ( p ) => ( p === d.page ? t.checked : S.pages.includes( p ) ) );
		else if ( undefined !== d.legal ) S.legal = t.checked;
		else if ( d.tone ) { S.tones[ d.tone ] = t.value; goTo = d.tone; page = 'home'; }
		else return;
		change();
		draw();
		again( t );
	} );
	$( '#ss-next' ).onclick = () => { step++; show( true ); };
	$( '#ss-back' ).onclick = () => { step--; show( true ); };
	$( '#ss-out' ).onclick = ( e ) => { if ( ! done && ! step && ! touched && D.fresh ) act( 'skip', e.currentTarget ); else location.href = D.admin; };
	$( '#ss-page' ).onchange = ( e ) => { page = e.target.value; draw(); };
	$( '#ss-dev' ).onclick = ( e ) => { const b = e.target.closest( 'button' ); if ( ! b ) return; [ ...e.currentTarget.children ].forEach( ( x ) => x.setAttribute( 'aria-pressed', x === b ) ); width = Number( b.dataset.w ); fit(); };
	$( '#ss-see' ).onclick = ( e ) => { const on = root.classList.toggle( 'seeing' ); e.currentTarget.textContent = on ? __( 'Back to the steps', 'snn' ) : __( 'Preview', 'snn' ); if ( on && 1280 === width && window.innerWidth < 700 ) $( '#ss-dev [data-w="390"]' ).click(); fit(); };

	show( true );
	draw();
	restyle();
} )();

/** SNN Settings → Security Settings, part "Login and forms" (admin.php). */
( function ( $, cfg ) {
	const type = document.getElementById( 'snn_captcha_type' );
	const limit = document.getElementById( 'snn_enable_limit_login' );
	if ( ! type ) {
		return;
	}
	const show = () => {
		document.querySelectorAll( '[data-captcha]' ).forEach( ( el ) => { el.hidden = ! el.dataset.captcha.split( ' ' ).includes( type.value ); } );
		document.querySelectorAll( '[data-limit]' ).forEach( ( el ) => { el.hidden = ! limit.checked; } );
	};
	const hidden = document.getElementById( 'snn_enable_custom_login_url' );
	const slug = document.getElementById( 'snn_custom_login_slug' );
	if ( hidden ) {
		const both = () => { document.querySelector( '[data-address]' ).hidden = ! hidden.checked; };
		hidden.addEventListener( 'change', both );
		both();
		slug.addEventListener( 'input', () => { slug.value = slug.value.toLowerCase().replace( /[^a-z0-9-]/g, '' ); } );
	}
	type.addEventListener( 'change', show );
	limit.addEventListener( 'change', show );
	show();

	const site = document.getElementById( 'snn_turnstile_site_key' );
	const secret = document.getElementById( 'snn_turnstile_secret_key' );
	const button = document.getElementById( 'snn-turnstile-test' );
	const box = document.getElementById( 'snn-turnstile-box' );
	const say = ( text, kind ) => {
		const s = document.createElement( 'span' );
		s.className = kind || '';
		s.textContent = text;
		document.getElementById( 'snn-turnstile-result' ).replaceChildren( s );
	};
	let widget;
	const end = ( text, kind ) => {
		say( text, kind );
		button.disabled = false;
		if ( widget !== undefined ) {
			window.turnstile.remove( widget );
			widget = undefined;
		}
		box.replaceChildren();
	};
	const load = () => window.turnstile ? Promise.resolve() : new Promise( ( ok, no ) => {
		const s = document.createElement( 'script' );
		s.src = cfg.script + '?render=explicit';
		s.onload = ok;
		s.onerror = no;
		document.head.append( s );
	} );
	button.addEventListener( 'click', () => {
		if ( ! site.value.trim() || ! ( secret.value.trim() || secret.dataset.saved ) ) {
			say( cfg.both, 'is-bad' );
			return;
		}
		button.disabled = true;
		say( cfg.wait );
		load().then( () => {
			const place = document.createElement( 'div' );
			box.replaceChildren( place );
			widget = window.turnstile.render( place, {
				sitekey: site.value.trim(),
				callback: ( token ) => $.post( cfg.ajax, { action: 'snn_turnstile_test', nonce: cfg.nonce, site: site.value.trim(), secret: secret.value.trim(), token } )
					.done( ( r ) => end( r.data || cfg.load, r.success ? 'is-good' : 'is-bad' ) )
					.fail( () => end( cfg.load, 'is-bad' ) ),
				'error-callback': () => { end( cfg.site, 'is-bad' ); return true; },
			} );
		} ).catch( () => end( window.turnstile ? cfg.site : cfg.load, 'is-bad' ) );
	} );
} )( window.jQuery, window.snnLogin );

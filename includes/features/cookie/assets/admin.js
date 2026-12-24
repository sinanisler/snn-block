/**
 * SNN Settings → Cookie Settings. Changes are a draft until "Save"; the preview beside it shows the real banner.
 * Data: window.snnCookies (admin.php). Route: snn/v1/cookies.
 */
( function ( wp ) {
	const { createElement: h, Fragment, useState, useEffect, useRef, useMemo } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const api = ( data ) => wp.apiFetch( { path: '/snn/v1/cookies', method: 'POST', data } );
	const first = window.snnCookies;
	let uid = 0;
	const useId = () => useState( () => 'snn-ck-' + ++uid )[ 0 ];
	const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

	const Card = ( { title, text, children, className, ...rest } ) => h( 'section', { className: 'snn-seo-card' + ( className ? ' ' + className : '' ), ...rest }, title && h( 'h2', null, title ), text && h( 'p', null, text ), children );
	const Button = ( { primary, link, danger, ...p } ) => h( 'button', { type: 'button', className: ( link ? 'button-link' : 'button' ) + ( primary ? ' button-primary' : '' ) + ( danger ? ' button-link-delete' : '' ), ...p } );
	const Message = ( { kind, children, onClose } ) => h( 'div', { className: 'snn-seo-message is-' + kind, role: kind === 'error' ? 'alert' : 'status' }, h( 'span', null, children ), onClose && h( Button, { link: true, onClick: onClose }, __( 'Close', 'snn' ) ) );
	const Toggle = ( { on, onChange, label, note } ) => h( 'label', { className: 'snn-seo-switch' },
		h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: !! on, onChange: ( e ) => onChange( e.target.checked ) } ),
		h( 'span', null, h( 'b', null, label ), note && h( 'em', null, note ) ) );
	function Field( { label, value, onChange, note, options, type = 'text', rows, wrong, ...rest } ) {
		const id = useId();
		const common = { id, value: value === undefined || value === null ? '' : value, onChange: ( e ) => onChange( e.target.value ), ...rest };
		return h( 'div', { className: 'snn-seo-field' }, h( 'label', { htmlFor: id }, label ),
			options ? h( 'select', common, options.map( ( o ) => h( 'option', { key: o[ 0 ], value: o[ 0 ] }, o[ 1 ] ) ) ) : rows ? h( 'textarea', { rows, ...common } ) : h( 'input', { type, ...common } ),
			wrong && h( 'small', { className: 'is-wrong' }, wrong ), note && h( 'small', null, note ) );
	}
	function Range( { label, value, onChange, min, max, step = 1, unit = 'px' } ) {
		const id = useId();
		return h( 'div', { className: 'snn-ck-range' }, h( 'label', { htmlFor: id }, label ), h( 'input', { id, type: 'range', min, max, step, value: Math.min( value, max ), onChange: ( e ) => onChange( Number( e.target.value ) ) } ), h( 'output', { htmlFor: id }, value + unit ) );
	}

	/* Colours */

	const light = ( hex ) => [ 0.2126, 0.7152, 0.0722 ].reduce( ( sum, part, i ) => { const c = parseInt( hex.slice( 1 + 2 * i, 3 + 2 * i ), 16 ) / 255; return sum + part * ( c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) ); }, 0 );
	const contrast = ( a, b ) => { const x = [ light( a ), light( b ) ].sort( ( m, n ) => n - m ); return ( x[ 0 ] + 0.05 ) / ( x[ 1 ] + 0.05 ); };
	const alpha = ( hex, a ) => 'rgba(' + [ 1, 3, 5 ].map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) ).join( ',' ) + ',' + a + ')';

	/* The preview: the real banner in a small website */

	function Preview( { draft, view, setView } ) {
		const [ phone, setPhone ] = useState( false );
		const [ html, setHtml ] = useState( '' );
		const [ width, setWidth ] = useState( 0 );
		const box = useRef();
		const turn = useRef( 0 );
		useEffect( () => {
			const now = ++turn.current;
			const wait = setTimeout( () => api( { do: 'preview', settings: draft, view } ).then( ( d ) => now === turn.current && setHtml( d.html ), () => {} ), html ? 220 : 0 );
			return () => clearTimeout( wait );
		}, [ JSON.stringify( [ draft.look, draft.texts, draft.services, draft.css, draft.imprint, draft.privacy, draft.yes, draft.no ] ), view ] );
		useEffect( () => {
			const watch = new ResizeObserver( ( e ) => setWidth( e[ 0 ].contentRect.width ) );
			watch.observe( box.current );
			return () => watch.disconnect();
		}, [] );
		const w = phone ? 390 : 1180;
		const tall = phone ? 740 : 780;
		const scale = Math.min( 1, ( width || 500 ) / w, phone ? 0.8 : 1 );
		return h( 'aside', { className: 'snn-ck-preview', 'aria-label': __( 'Preview', 'snn' ) },
			h( 'div', { className: 'snn-ck-bar' },
				h( 'div', { className: 'snn-ck-seg', role: 'group', 'aria-label': __( 'What to show', 'snn' ) }, [ [ 'first', __( 'First view', 'snn' ) ], [ 'choose', __( 'Choices', 'snn' ) ], [ 'cover', __( 'Blocked video', 'snn' ) ] ].map( ( v ) => h( 'button', { key: v[ 0 ], type: 'button', 'aria-pressed': view === v[ 0 ], onClick: () => setView( v[ 0 ] ) }, v[ 1 ] ) ) ),
				h( 'div', { className: 'snn-ck-seg', role: 'group', 'aria-label': __( 'Screen', 'snn' ) }, [ [ false, __( 'Computer', 'snn' ) ], [ true, __( 'Phone', 'snn' ) ] ].map( ( v ) => h( 'button', { key: String( v[ 0 ] ), type: 'button', 'aria-pressed': phone === v[ 0 ], onClick: () => setPhone( v[ 0 ] ) }, v[ 1 ] ) ) ) ),
			h( 'div', { ref: box, className: 'snn-ck-stage' + ( phone ? ' is-phone' : '' ), style: { height: tall * scale } },
				html && h( 'iframe', { title: __( 'Preview of the cookie banner', 'snn' ), srcDoc: html, style: { width: w, height: tall, transform: 'scale(' + scale + ')', marginLeft: phone ? ( ( width || 0 ) - w * scale ) / 2 : 0 } } ) ) );
	}

	/* Look */

	const FIT = { box: { width: 420, overlay: false }, bar: { overlay: false, edge: 'bottom' }, floating_bar: { width: 1040, overlay: false, edge: 'bottom' }, modal: { width: 480, overlay: true }, panel: { width: 400, side: 'right', overlay: false } };

	function Look( { draft, set, data } ) {
		const look = draft.look;
		const put = ( patch, own ) => set( { look: { ...look, ...patch, ...( own ? { preset: 'custom' } : {} ) } } );
		const colors = [ [ 'bg', __( 'Background', 'snn' ) ], [ 'text', __( 'Text', 'snn' ) ], [ 'accent', __( 'Buttons', 'snn' ) ], [ 'on', __( 'Text on buttons', 'snn' ) ] ];
		// A see-through background is checked over a page of the opposite brightness.
		const under = contrast( look.text, '#ffffff' ) < contrast( look.text, '#000000' ) ? 255 : 0;
		const worst = '#' + [ 1, 3, 5 ].map( ( i ) => Math.round( parseInt( look.bg.slice( i, i + 2 ), 16 ) * look.opacity + under * ( 1 - look.opacity ) ).toString( 16 ).padStart( 2, '0' ) ).join( '' );
		const weak = [ [ worst, look.text, __( 'The text is hard to read on this background.', 'snn' ) ], [ look.accent, look.on, __( 'The text on the buttons is hard to read.', 'snn' ) ] ].filter( ( c ) => contrast( c[ 0 ], c[ 1 ] ) < 4.5 );
		const mini = ( v ) => h( 'span', { className: 'snn-ck-mini', style: { background: alpha( v.bg, v.opacity ), color: v.text, borderRadius: v.radius / 2.6, boxShadow: v.shadow === 'none' ? 'none' : undefined, border: v.border ? '1px solid ' + alpha( v.text, 0.25 ) : undefined, backdropFilter: v.blur ? 'blur(5px)' : undefined } },
			h( 'i', null ), h( 'i', null ), h( 'span', null, [ 0, 1 ].map( ( n ) => h( 'b', { key: n, style: { background: v.accent, borderRadius: Math.min( 9, v.button_radius / 2 ) } } ) ) ) );
		return h( Fragment, null,
			h( Card, { title: __( 'Style', 'snn' ), text: __( 'Pick one and you are done. Every style is easy to read and works on phones.', 'snn' ) },
				h( 'div', { className: 'snn-ck-looks', role: 'radiogroup', 'aria-label': __( 'Style', 'snn' ) }, Object.entries( data.looks ).map( ( [ key, p ] ) => h( 'label', { key, className: look.preset === key ? 'is-on' : '' },
					h( 'input', { type: 'radio', name: 'snn-ck-look', checked: look.preset === key, onChange: () => put( { ...p.values, preset: key } ) } ), h( 'span', { className: 'snn-ck-scene' }, mini( p.values ) ), h( 'em', null, p.label ) ) ),
					look.preset === 'custom' && h( 'label', { className: 'is-on' }, h( 'input', { type: 'radio', name: 'snn-ck-look', checked: true, readOnly: true } ), h( 'span', { className: 'snn-ck-scene' }, mini( look ) ), h( 'em', null, __( 'Your own', 'snn' ) ) ) ) ),
			h( Card, { title: __( 'Layout', 'snn' ) },
				h( 'div', { className: 'snn-ck-layouts', role: 'radiogroup', 'aria-label': __( 'Layout', 'snn' ) }, Object.entries( data.layouts ).map( ( [ key, label ] ) => h( 'label', { key, className: look.layout === key ? 'is-on' : '' },
					h( 'input', { type: 'radio', name: 'snn-ck-layout', checked: look.layout === key, onChange: () => put( { layout: key, ...FIT[ key ] } ) } ), h( 'span', { className: 'snn-ck-page is-' + key }, h( 'i', null ) ), h( 'em', null, label ) ) ) ),
				h( 'div', { className: 'snn-ck-three' },
					[ 'box', 'panel' ].includes( look.layout ) && h( Field, { label: __( 'Side', 'snn' ), value: look.side, onChange: ( side ) => put( { side } ), options: [ [ 'left', __( 'Left', 'snn' ) ], look.layout === 'box' && [ 'middle', __( 'Middle', 'snn' ) ], [ 'right', __( 'Right', 'snn' ) ] ].filter( Boolean ) } ),
					[ 'box', 'bar', 'floating_bar' ].includes( look.layout ) && h( Field, { label: __( 'Place', 'snn' ), value: look.edge, onChange: ( edge ) => put( { edge } ), options: [ [ 'bottom', __( 'Bottom', 'snn' ) ], look.layout === 'box' && [ 'middle', __( 'Middle', 'snn' ) ], [ 'top', __( 'Top', 'snn' ) ] ].filter( Boolean ) } ),
					h( Field, { label: __( 'After the choice', 'snn' ), value: look.link, onChange: ( link ) => put( { link } ), options: [ [ 'text', __( 'Small button, left', 'snn' ) ], [ 'text-right', __( 'Small button, right', 'snn' ) ], [ 'icon', __( 'Cookie icon, left', 'snn' ) ], [ 'icon-right', __( 'Cookie icon, right', 'snn' ) ], [ 'none', __( 'Nothing', 'snn' ) ] ] } ) ),
				look.link === 'none' && h( Message, { kind: 'error' }, __( 'Visitors must be able to change their choice. Put a link with the class snn-cookie-change on your website, for example in the footer.', 'snn' ) ),
				h( Toggle, { on: look.overlay, onChange: ( overlay ) => put( { overlay } ), label: __( 'Dim the page behind', 'snn' ), note: __( 'The imprint and the privacy policy are never dimmed, so they can be read first.', 'snn' ) } ),
				h( Toggle, { on: look.icon, onChange: ( icon ) => put( { icon } ), label: __( 'Cookie icon beside the title', 'snn' ) } ) ),
			h( 'details', { className: 'snn-seo-card' }, h( 'summary', null, __( 'Fine-tune', 'snn' ) ),
				h( 'div', { className: 'snn-ck-colors' }, colors.map( ( c ) => h( 'label', { key: c[ 0 ] }, h( 'input', { type: 'color', value: look[ c[ 0 ] ], onChange: ( e ) => put( { [ c[ 0 ] ]: e.target.value }, true ) } ), h( 'span', null, c[ 1 ] ), h( 'code', null, look[ c[ 0 ] ] ) ) ) ),
				weak.map( ( c ) => h( Message, { key: c[ 2 ], kind: 'error' }, c[ 2 ] + ' ' + sprintf( __( 'Contrast %s, needed 4.5.', 'snn' ), contrast( c[ 0 ], c[ 1 ] ).toFixed( 1 ) ) ) ),
				look.layout !== 'bar' && h( Range, { label: __( 'Width', 'snn' ), value: look.width, min: 300, max: look.layout === 'floating_bar' ? 1300 : 640, step: 10, onChange: ( width ) => put( { width } ) } ),
				! [ 'bar', 'panel' ].includes( look.layout ) && h( Range, { label: __( 'Corners', 'snn' ), value: look.radius, min: 0, max: 40, onChange: ( radius ) => put( { radius }, true ) } ),
				h( Range, { label: __( 'Corners of the buttons', 'snn' ), value: Math.min( 30, look.button_radius ), min: 0, max: 30, onChange: ( v ) => put( { button_radius: v === 30 ? 999 : v }, true ) } ),
				h( Range, { label: __( 'Background', 'snn' ), value: Math.round( look.opacity * 100 ), min: 60, max: 100, unit: ' %', onChange: ( v ) => put( { opacity: v / 100 }, true ) } ),
				look.opacity < 1 && h( Range, { label: __( 'Blur behind', 'snn' ), value: look.blur, min: 0, max: 40, onChange: ( blur ) => put( { blur }, true ) } ),
				h( 'div', { className: 'snn-ck-three', style: { marginTop: 14 } }, h( Field, { label: __( 'Shadow', 'snn' ), value: look.shadow, onChange: ( shadow ) => put( { shadow }, true ), options: [ [ 'none', __( 'None', 'snn' ) ], [ 'soft', __( 'Soft', 'snn' ) ], [ 'strong', __( 'Strong', 'snn' ) ] ] } ), h( Field, { label: __( 'Border', 'snn' ), value: look.border ? '1' : '', onChange: ( v ) => put( { border: v === '1' }, true ), options: [ [ '', __( 'None', 'snn' ) ], [ '1', __( 'Thin line', 'snn' ) ] ] } ) ),
				h( Field, { label: __( 'Own CSS', 'snn' ), rows: 5, className: 'code', spellCheck: false, value: draft.css, onChange: ( css ) => set( { css } ), note: __( 'The banner is .snn-cookie-banner, its buttons .snn-button, a blocked video .snn-frame-cover.', 'snn' ) } ) ) );
	}

	/* Texts */

	function Texts( { draft, set, data } ) {
		const put = ( name ) => ( value ) => set( { texts: { ...draft.texts, [ name ]: value } } );
		const line = ( name, label, note ) => h( Field, { label, note, value: draft.texts[ name ], placeholder: data.texts[ name ], onChange: put( name ) } );
		const page = ( name, label ) => h( Field, { label, value: draft[ name ], onChange: ( v ) => set( { [ name ]: parseInt( v, 10 ) } ), options: [ [ 0, data.legal[ name ] ? sprintf( __( 'Automatic: %s', 'snn' ), data.legal[ name ] ) : __( 'Automatic: none found', 'snn' ) ], [ -1, __( 'No link', 'snn' ) ], ...data.pages ] } );
		return h( Fragment, null,
			h( Card, { title: __( 'Text', 'snn' ), text: __( 'Leave a field empty and it fills itself, in the language of the page.', 'snn' ) },
				line( 'title', __( 'Title', 'snn' ) ),
				h( Field, { label: __( 'First text', 'snn' ), rows: 5, value: draft.texts.text, onChange: put( 'text' ), placeholder: __( 'Written from your services: what you use, and who gets the data.', 'snn' ), note: __( 'The authorities expect concrete purposes here. The automatic text names them and stays correct when services change.', 'snn' ) } ) ),
			h( Card, { title: __( 'Legal pages', 'snn' ), text: __( 'Always linked in the banner.', 'snn' ) }, h( 'div', { className: 'snn-seo-two' }, page( 'imprint', __( 'Imprint', 'snn' ) ), page( 'privacy', __( 'Privacy policy', 'snn' ) ) ),
				h( 'details', null, h( 'summary', null, __( 'Other links or text', 'snn' ) ), h( Field, { label: __( 'Instead of the two links', 'snn' ), rows: 3, value: draft.texts.legal, onChange: put( 'legal' ), note: __( 'HTML is allowed.', 'snn' ) } ) ) ),
			h( Card, { title: __( 'Buttons', 'snn' ) }, h( 'div', { className: 'snn-seo-two' }, line( 'accept', __( 'Accept', 'snn' ) ), line( 'deny', __( 'Deny', 'snn' ) ), line( 'choose', __( 'Choose', 'snn' ) ), line( 'save', __( 'Save', 'snn' ) ), line( 'link', __( 'Button after the choice', 'snn' ) ) ) ),
			h( Card, { title: __( 'Blocked videos and maps', 'snn' ) }, h( Field, { label: __( 'Text over blocked content', 'snn' ), value: draft.texts.cover, onChange: put( 'cover' ), placeholder: __( 'If you open it, YouTube receives your IP address.', 'snn' ), note: __( 'Left empty, it names the service.', 'snn' ) } ) ) );
	}

	/* Services */

	const host = ( url ) => { try { return new URL( url ).host; } catch ( e ) { return ''; } };
	const has = ( services, row, ready ) => services.some( ( s ) => s.id && s.id === row.service || s.ready && s.ready === row.key || ( ready[ row.key ] || { urls: [] } ).urls.some( ( u ) => ( s.code || '' ).includes( bare( u ) ) ) || ( s.urls || [] ).concat( ( ready[ s.ready ] || {} ).urls || [] ).some( ( u ) => row.url.replace( /^https?:\/\/(www\.)?/, '' ).indexOf( u.replace( /^https?:\/\/(www\.)?/, '' ) ) === 0 ) );
	const bare = ( u ) => u.replace( /^https?:/, '' );
	/** The ready service that code or addresses of an own service belong to. */
	const guess = ( s, ready ) => ( Object.entries( ready ).find( ( [ , r ] ) => r.urls.some( ( u ) => ( s.code || '' ).includes( bare( u ) ) || ( s.urls || [] ).some( ( x ) => x && bare( x ).indexOf( bare( u ) ) === 0 ) ) ) || [] )[ 0 ];
	const nameOf = ( s, ready ) => s.name || ( ready[ s.ready ] || {} ).name || '';

	function Service( { s, change, remove, close, data } ) {
		const ready = data.ready[ s.ready ];
		const put = ( patch ) => change( { ...s, ...patch } );
		const line = ( name, label, note ) => h( Field, { label, note, value: s[ name ], placeholder: ready ? ready[ name ] : '', onChange: ( v ) => put( { [ name ]: v } ) } );
		const fields = ready ? ready.fields : [];
		const like = ready ? null : data.ready[ guess( s, data.ready ) ];
		const parts = [ 'text', 'provider', 'country', 'storage', 'policy' ];
		return h( 'div', { className: 'snn-ck-edit' },
			like && parts.some( ( p ) => ! s[ p ] && like[ p ] ) && h( 'div', { className: 'snn-seo-message' }, h( 'span', null, sprintf( __( 'This looks like %s.', 'snn' ), like.name ) ), h( Button, { onClick: () => put( Object.fromEntries( parts.map( ( p ) => [ p, s[ p ] || like[ p ] ] ) ) ) }, __( 'Fill in the ready details', 'snn' ) ) ),
			fields.map( ( f ) => h( Field, { key: f.id, label: f.label, value: ( s.ref || {} )[ f.id ], placeholder: f.example, spellCheck: false, onChange: ( v ) => put( { ref: { ...s.ref, [ f.id ]: v.trim() } } ), wrong: ( s.ref || {} )[ f.id ] && ! new RegExp( '^(?:' + f.match + ')$', 'i' ).test( s.ref[ f.id ] ) ? sprintf( __( 'This looks different: %s', 'snn' ), f.example ) : '' } ) ),
			fields.length > 0 && h( 'p', { className: 'snn-seo-soft' }, __( 'With the ID, the theme loads the service after a yes. Leave it empty if another plugin puts the code in: then its addresses wait.', 'snn' ) ),
			ready && ready.hint === 'fonts' && h( Message, { kind: 'good' }, __( 'Better without a question: store the fonts on your server, under Global styles → Fonts. Then nobody outside is asked, and visitors always see the right font.', 'snn' ) ),
			ready && ready.hint === 'gravatar' && h( Message, { kind: 'good' }, __( 'Better without a question: switch these pictures off under Security Settings.', 'snn' ) ),
			h( 'div', { className: 'snn-seo-two' }, line( 'name', __( 'Name', 'snn' ) ), h( Field, { label: __( 'Kind', 'snn' ), value: s.kind, onChange: ( kind ) => put( { kind } ), options: Object.entries( data.kinds ), note: s.kind === 'necessary' ? __( 'Runs without asking. Only for what the website cannot do without.', 'snn' ) : '' } ) ),
			line( 'text', __( 'What it does', 'snn' ) ),
			h( 'div', { className: 'snn-seo-two' }, line( 'provider', __( 'Provider', 'snn' ) ), line( 'country', __( 'Country', 'snn' ) ), line( 'storage', __( 'Stored', 'snn' ), __( 'Names and time, for example: _ga, 2 years', 'snn' ) ), line( 'policy', __( 'Privacy policy (address)', 'snn' ) ) ),
			h( 'details', { open: ! ready || undefined }, h( 'summary', null, __( 'Addresses and code', 'snn' ) ),
				ready && ready.urls.length > 0 && h( 'p', { className: 'snn-seo-soft' }, sprintf( __( 'Waits already: %s', 'snn' ), ready.urls.map( ( u ) => u.replace( /^https:\/\//, '' ) ).join( ', ' ) ) ),
				h( Field, { label: ready ? __( 'More addresses that wait for a yes, one a line', 'snn' ) : __( 'Addresses that wait for a yes, one a line', 'snn' ), rows: 3, spellCheck: false, className: 'code', value: ( s.urls || [] ).join( '\n' ), onChange: ( v ) => put( { urls: v.split( '\n' ) } ), placeholder: 'https://widget.example.com/', note: __( 'The beginning of an address is enough.', 'snn' ) } ),
				! fields.length && h( Fragment, null, h( Field, { label: __( 'Code that runs after a yes', 'snn' ), rows: 5, spellCheck: false, className: 'code', value: s.code, onChange: ( code ) => put( { code } ), placeholder: '<script src="…"></script>' } ),
					s.code && h( Field, { label: __( 'Place of the code', 'snn' ), value: s.pos || 'head', onChange: ( pos ) => put( { pos } ), options: [ [ 'head', __( 'Head', 'snn' ) ], [ 'body_top', __( 'Start of the page', 'snn' ) ], [ 'body_bottom', __( 'End of the page', 'snn' ) ] ] } ) ) ),
			h( 'div', { className: 'snn-ck-acts' }, h( Button, { onClick: close }, __( 'Done', 'snn' ) ), h( Button, { link: true, danger: true, onClick: remove }, __( 'Remove', 'snn' ) ) ) );
	}

	/** Opens the pages one after the other in hidden frames and notes every outside address. */
	async function look( nonce, step ) {
		const pages = await api( { do: 'pages' } );
		const seen = [];
		let next = 0, failed = 0, done = 0;
		const one = ( page ) => new Promise( ( finish ) => {
			const f = document.createElement( 'iframe' );
			f.setAttribute( 'aria-hidden', 'true' );
			f.tabIndex = -1;
			f.style.cssText = 'position:absolute;left:-9999px;top:0;width:1280px;height:900px;visibility:hidden';
			let over = false;
			const end = () => {
				if ( over ) { return; }
				over = true;
				try {
					const w = f.contentWindow;
					const urls = w.performance.getEntriesByType( 'resource' ).map( ( r ) => r.name ).concat( [ ...w.document.querySelectorAll( 'iframe[src],script[src],img[src],link[rel~="stylesheet"][href]' ) ].map( ( el ) => el.src || el.href ) );
					seen.push( { page: page.url, urls: [ ...new Set( urls ) ].filter( ( u ) => /^https?:/.test( u ) && host( u ) !== window.location.host ), cookies: document.cookie.split( '; ' ).map( ( c ) => c.split( '=' )[ 0 ] ) } );
				} catch ( e ) { failed++; }
				f.remove();
				finish();
			};
			f.onload = () => { try { f.contentWindow.scrollTo( 0, 1e6 ); } catch ( e ) {} setTimeout( end, 2200 ); };
			setTimeout( end, 20000 );
			f.src = page.url + ( page.url.includes( '?' ) ? '&' : '?' ) + 'snn-cookie-scan=' + nonce;
			document.body.append( f );
		} );
		const worker = async () => { while ( next < pages.length ) { const page = pages[ next++ ]; step( done, pages.length, page.title ); await one( page ); step( ++done, pages.length, page.title ); } };
		await Promise.all( [ worker(), worker(), worker() ] );
		return { found: ( await api( { do: 'found', seen } ) ).found, failed };
	}

	function Services( { draft, set, data, found, setFound, say } ) {
		const [ open, setOpen ] = useState( '' );
		const [ adding, setAdding ] = useState( false );
		const [ find, setFind ] = useState( '' );
		const [ step, setStep ] = useState( null );
		const list = draft.services;
		const put = ( services ) => set( { services } );
		const add = ( rows ) => {
			const made = rows.map( ( r ) => { const known = data.ready[ r.key ]; return { id: '', tmp: 'n' + ++uid, ready: known ? r.key : '', kind: known ? known.kind : 'functional', name: known ? '' : r.name || '', text: '', provider: '', country: '', storage: '', policy: '', code: '', pos: 'head', urls: known || ! r.url ? [] : [ 'https://' + host( r.url ) + '/' ], ref: {} }; } );
			put( [ ...list, ...made ] );
			setAdding( false );
			setFind( '' );
			if ( made.length === 1 ) { setOpen( made[ 0 ].tmp ); }
		};
		const key = ( s ) => s.id || s.tmp;
		const start = () => {
			setStep( [ 0, 1, '' ] );
			look( data.scan, ( n, of, title ) => setStep( [ n, of, title ] ) ).then( ( d ) => { setFound( d.found ); if ( d.failed ) { say( '', sprintf( _n( '%d page could not be opened in a frame and was left out.', '%d pages could not be opened in a frame and were left out.', d.failed, 'snn' ), d.failed ) ); } }, ( e ) => say( '', e.message ) ).then( () => setStep( null ) );
		};
		const rows = found.rows.filter( ( r ) => ! r.ignored );
		const loose = rows.filter( ( r ) => ! has( list, r, data.ready ) );
		const ignored = found.rows.filter( ( r ) => r.ignored );
		const ignore = ( r, yes ) => api( { do: 'ignore', key: r.key, yes } ).then( ( d ) => setFound( d.found ) );
		const where = ( r ) => r.pages.length === 1 ? sprintf( __( 'on %s', 'snn' ), decodeURI( r.pages[ 0 ] ).replace( data.home, '/' ) ) : sprintf( _n( 'on %d page', 'on %d pages', r.pages.length, 'snn' ), r.pages.length );
		const used = list.map( ( s ) => s.ready );
		const offers = Object.entries( data.ready ).filter( ( [ k, r ] ) => ! used.includes( k ) && ( ! find || ( r.name + ' ' + r.provider ).toLowerCase().includes( find.toLowerCase() ) ) );
		return h( Fragment, null,
			h( Card, { title: __( 'What your website loads from outside', 'snn' ), text: found.time ? sprintf( _n( 'Last check: %1$s, %2$d page.', 'Last check: %1$s, %2$d pages.', found.pages, 'snn' ), new Date( found.time * 1000 ).toLocaleDateString( document.documentElement.lang || undefined ), found.pages ) : __( 'Your browser opens every page once and notes what comes from other servers. An ad blocker hides some of it.', 'snn' ) },
				step ? h( 'div', { className: 'snn-ck-step', role: 'status' }, h( 'div', { className: 'snn-seo-progress' }, h( 'b', { style: { width: 100 * step[ 0 ] / step[ 1 ] + '%' } } ) ), h( 'span', null, sprintf( __( '%1$d of %2$d: %3$s', 'snn' ), step[ 0 ], step[ 1 ], step[ 2 ] ) ) )
					: h( Button, { primary: ! found.time, onClick: start }, found.time ? __( 'Check again', 'snn' ) : __( 'Check all pages', 'snn' ) ),
				! step && found.time > 0 && ( loose.length ? h( Fragment, null,
					h( 'ul', { className: 'snn-ck-list is-loose' }, loose.map( ( r ) => h( 'li', { key: r.key }, h( 'span', { className: 'snn-ck-name' }, h( 'b', null, r.name ), r.new && h( 'i', { className: 'snn-seo-chip is-new' }, __( 'New', 'snn' ) ), h( 'small', null, [ data.kinds[ r.kind ], where( r ), ! r.known && __( 'unknown to us', 'snn' ) ].filter( Boolean ).join( ' · ' ) ) ),
						h( 'span', { className: 'snn-ck-acts' }, h( Button, { onClick: () => add( [ r ] ), 'aria-label': sprintf( __( 'Add %s', 'snn' ), r.name ) }, __( 'Add', 'snn' ) ), h( Button, { link: true, onClick: () => ignore( r, true ), 'aria-label': sprintf( __( 'Ignore %s', 'snn' ), r.name ) }, __( 'Ignore', 'snn' ) ) ) ) ) ),
					loose.length > 1 && h( Button, { primary: true, onClick: () => add( loose ) }, sprintf( __( 'Add all %d', 'snn' ), loose.length ) ) )
					: h( 'p', { className: 'snn-ck-ok' }, rows.length ? sprintf( _n( 'The service found is in the banner.', 'All %d services found are in the banner.', rows.length, 'snn' ), rows.length ) : __( 'Nothing comes from other servers.', 'snn' ) ) ),
				! step && ignored.length > 0 && h( 'details', null, h( 'summary', null, sprintf( __( 'Ignored (%d)', 'snn' ), ignored.length ) ), h( 'ul', { className: 'snn-ck-list' }, ignored.map( ( r ) => h( 'li', { key: r.key }, h( 'span', { className: 'snn-ck-name' }, r.name ), h( Button, { link: true, onClick: () => ignore( r, false ) }, __( 'Show again', 'snn' ) ) ) ) ) ) ),
			h( Card, { title: sprintf( __( 'In the banner (%d)', 'snn' ), list.length ) },
				Object.entries( data.kinds ).map( ( [ kind, label ] ) => { const own = list.filter( ( s ) => s.kind === kind ); return own.length ? h( Fragment, { key: kind }, h( 'h3', { className: 'snn-ck-kind' }, label ), h( 'ul', { className: 'snn-ck-list' }, own.map( ( s ) => {
					const ready = data.ready[ s.ready ];
					const empty = ready && ready.fields.length && ready.fields.some( ( f ) => ! ( s.ref || {} )[ f.id ] );
					const lacks = ! ready && ( ! s.provider || ! s.storage || ! s.text );
					const isOpen = open === key( s );
					return h( 'li', { key: key( s ), className: isOpen ? 'is-open' : '' }, h( 'span', { className: 'snn-ck-name' }, h( 'b', null, nameOf( s, data.ready ) || __( 'New service', 'snn' ) ), h( 'small', null, [ s.provider || ready && ready.provider, empty && __( 'without ID: its addresses wait', 'snn' ), lacks && __( 'details missing', 'snn' ) ].filter( Boolean ).join( ' · ' ) ) ),
						! isOpen && h( Button, { onClick: () => setOpen( key( s ) ), 'aria-label': sprintf( __( 'Edit %s', 'snn' ), nameOf( s, data.ready ) ) }, __( 'Edit', 'snn' ) ),
						isOpen && h( Service, { s, data, change: ( v ) => put( list.map( ( x ) => x === s ? v : x ) ), remove: () => { put( list.filter( ( x ) => x !== s ) ); setOpen( '' ); }, close: () => setOpen( '' ) } ) );
				} ) ) ) : null; } ),
				! list.length && ! adding && h( 'p', { className: 'snn-seo-soft' }, __( 'No service yet. Check your pages above, or add one here.', 'snn' ) ),
				adding ? h( 'div', { className: 'snn-ck-add' }, h( 'div', { className: 'snn-seo-bar' }, h( 'input', { type: 'search', className: 'is-wide', autoFocus: true, placeholder: __( 'Search, for example Google', 'snn' ), 'aria-label': __( 'Search services', 'snn' ), value: find, onChange: ( e ) => setFind( e.target.value ) } ), h( Button, { onClick: () => add( [ { key: '', name: '' } ] ) }, __( 'Own service', 'snn' ) ), h( Button, { link: true, onClick: () => setAdding( false ) }, __( 'Cancel', 'snn' ) ) ),
					h( 'div', { className: 'snn-ck-offers' }, offers.map( ( [ k, r ] ) => h( 'button', { key: k, type: 'button', onClick: () => add( [ { key: k } ] ) }, h( 'b', null, r.name ), h( 'span', null, data.kinds[ r.kind ] ) ) ) ),
					! offers.length && h( 'p', { className: 'snn-seo-soft' }, __( 'Not among the ready ones. Take “Own service”.', 'snn' ) ),
					h( 'p', { className: 'snn-seo-soft' }, sprintf( __( 'Texts of the ready services: %s. Have them checked once by a lawyer.', 'snn' ), data.read ) ) )
					: h( Button, { onClick: () => setAdding( true ) }, __( 'Add a service', 'snn' ) ) ) );
	}

	/* Options */

	function Options( { draft, set, data, take, say, dirty } ) {
		const file = useRef();
		const flag = ( name, label, note ) => h( Toggle, { on: draft[ name ], onChange: ( v ) => set( { [ name ]: v } ), label, note } );
		const months = [ 1, 3, 6, 9, 12, 18, 24 ].map( ( n ) => [ n, sprintf( _n( '%d month', '%d months', n, 'snn' ), n ) ] );
		const copy = ( text ) => navigator.clipboard.writeText( text ).then( () => say( __( 'Copied.', 'snn' ) ), () => {} );
		const download = () => {
			const { rev, on, imprint, privacy, ...rest } = draft; // eslint-disable-line no-unused-vars
			const a = document.createElement( 'a' );
			a.href = URL.createObjectURL( new Blob( [ JSON.stringify( { snn_cookie_banner: 2, ...rest }, null, 1 ) ], { type: 'application/json' } ) );
			a.download = 'cookie-banner.json';
			a.click();
			URL.revokeObjectURL( a.href );
		};
		const read = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			if ( f ) {
				f.text().then( ( t ) => { const d = JSON.parse( t ); if ( ! d.snn_cookie_banner ) { throw new Error(); } const { snn_cookie_banner, v, rev, on, imprint, privacy, ...rest } = d; set( rest ); say( __( 'Loaded. Look at the preview, then save.', 'snn' ) ); } ).catch( () => say( '', __( 'This file is not from the cookie banner.', 'snn' ) ) ); // eslint-disable-line no-unused-vars
			}
		};
		return h( Fragment, null,
			h( Card, { title: __( 'How long a choice counts', 'snn' ) }, h( 'div', { className: 'snn-seo-two' }, h( Field, { label: __( 'After a yes', 'snn' ), value: draft.yes, options: months, onChange: ( v ) => set( { yes: parseInt( v, 10 ) } ) } ), h( Field, { label: __( 'After a no', 'snn' ), value: draft.no, options: months, onChange: ( v ) => set( { no: parseInt( v, 10 ) } ) } ) ),
				h( 'p', { className: 'snn-seo-soft' }, __( 'A new service is asked about by itself. After a big change you can ask everybody again.', 'snn' ) ),
				h( Button, { disabled: dirty, onClick: () => window.confirm( __( 'Ask every visitor again, whatever they chose?', 'snn' ) ) && api( { do: 'again' } ).then( ( d ) => { take( d ); say( __( 'Everybody is asked again from now on.', 'snn' ) ); } ) }, __( 'Ask everybody again', 'snn' ) ), dirty && h( 'span', { className: 'snn-seo-soft', style: { marginLeft: 10 } }, __( 'Save first.', 'snn' ) ) ),
			h( Card, { title: __( 'Pass the answer on', 'snn' ), text: __( 'Plugins that use the WP Consent API hear the answer by themselves. WooCommerce is never touched.', 'snn' ) },
				flag( 'google', __( 'Google consent mode', 'snn' ), __( 'Google hears “denied” until the visitor chooses, then the answer for Statistics and for Marketing.', 'snn' ) ),
				flag( 'clarity', __( 'Microsoft Clarity consent mode', 'snn' ) ) ),
			h( Card, { title: __( 'Watch', 'snn' ) },
				flag( 'check', __( 'Look at ten pages every week', 'snn' ), __( 'A new outside service shows up on the dashboard.', 'snn' ) ),
				draft.check && flag( 'mail', __( 'Also by mail', 'snn' ), data.mail ),
				flag( 'count', __( 'Count accepted and denied per day', 'snn' ), __( 'Three numbers a day. No visitor, no IP address.', 'snn' ) ) ),
			h( Card, { title: __( 'Logged-in people', 'snn' ) }, flag( 'hide_users', __( 'No banner for them', 'snn' ) ), flag( 'still', __( 'No services for them', 'snn' ), __( 'So your own visits are not counted.', 'snn' ) ) ),
			h( Card, { title: __( 'For your privacy policy', 'snn' ), text: __( 'This prints all services with purpose, provider and storage time, always as in the banner.', 'snn' ) }, h( 'div', { className: 'snn-ck-acts' }, h( 'code', null, '{cookie_list}' ), h( Button, { onClick: () => copy( '{cookie_list}' ) }, __( 'Copy for a Text block', 'snn' ) ), h( Button, { onClick: () => copy( '[snn_cookie_list]' ) }, __( 'Copy as shortcode', 'snn' ) ) ) ),
			h( Card, { title: __( 'Take it to the next website', 'snn' ), text: __( 'Services, texts and look in one file. IDs such as G-… are in it too.', 'snn' ) }, h( 'div', { className: 'snn-ck-acts' }, h( Button, { onClick: download }, __( 'Download', 'snn' ) ), h( 'input', { type: 'file', accept: '.json', hidden: true, ref: file, onChange: read } ), h( Button, { onClick: () => file.current.click() }, __( 'Load a file', 'snn' ) ) ) ) );
	}

	/* Numbers and history */

	function Numbers( { data } ) {
		const days = Object.entries( data.days ).slice( 0, 30 );
		const sum = days.reduce( ( a, d ) => a.map( ( n, i ) => n + d[ 1 ][ i ] ), [ 0, 0, 0 ] );
		const total = sum[ 0 ] + sum[ 1 ] + sum[ 2 ];
		const part = ( n ) => total ? Math.round( 100 * n / total ) + ' %' : '–';
		const names = [ __( 'Accepted all', 'snn' ), __( 'Denied', 'snn' ), __( 'Chose some', 'snn' ) ];
		const date = ( d ) => new Date( d + 'T12:00:00' ).toLocaleDateString( document.documentElement.lang || undefined );
		return h( Fragment, null,
			h( Card, { title: __( 'The last 30 days', 'snn' ), text: total ? sprintf( _n( '%d answer. Visitors who did not answer are not counted.', '%d answers. Visitors who did not answer are not counted.', total, 'snn' ), total ) : __( 'No answers yet.', 'snn' ) },
				total > 0 && h( Fragment, null, h( 'div', { className: 'snn-ck-sum' }, sum.map( ( n, i ) => h( 'div', { key: i, className: 'is-' + i }, h( 'b', null, part( n ) ), h( 'span', null, names[ i ] + ' · ' + n ) ) ) ),
					h( 'div', { className: 'snn-ck-share', 'aria-hidden': true }, sum.map( ( n, i ) => n > 0 && h( 'i', { key: i, className: 'is-' + i, style: { flexGrow: n } } ) ) ),
					h( 'details', null, h( 'summary', null, __( 'Day by day', 'snn' ) ), h( 'table', { className: 'snn-ck-days' }, h( 'thead', null, h( 'tr', null, h( 'th', null, __( 'Day', 'snn' ) ), names.map( ( n ) => h( 'th', { key: n }, n ) ) ) ), h( 'tbody', null, days.map( ( d ) => h( 'tr', { key: d[ 0 ] }, h( 'td', null, date( d[ 0 ] ) ), d[ 1 ].map( ( n, i ) => h( 'td', { key: i }, n ) ) ) ) ) ) ) ) ),
			h( Card, { title: __( 'What visitors saw', 'snn' ), text: __( 'Every version of the banner with its date, in case somebody asks. No visitor is recorded.', 'snn' ) },
				data.history.length === 0 ? h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'Starts with the next save.', 'snn' ) )
					: h( 'ul', { className: 'snn-ck-list' }, data.history.map( ( v ) => h( 'li', { key: v.time }, h( 'details', null, h( 'summary', null, v.when, ' · ', v.on ? sprintf( _n( '%d service', '%d services', v.services.length, 'snn' ), v.services.length ) : __( 'banner off', 'snn' ) ), h( 'p', null, v.text ), h( 'ul', null, v.services.map( ( s, i ) => h( 'li', { key: i }, h( 'b', null, s.name ), ' (' + data.kinds[ s.kind ] + ')', s.provider && ', ' + s.provider ) ) ) ) ) ) ) ) );
	}

	/* The screen */

	const TABS = [ [ 'services', __( 'Services', 'snn' ) ], [ 'look', __( 'Look', 'snn' ) ], [ 'texts', __( 'Texts', 'snn' ) ], [ 'options', __( 'Options', 'snn' ) ], [ 'numbers', __( 'Numbers and history', 'snn' ) ] ];

	function Screen() {
		const [ data, setData ] = useState( first );
		const [ draft, setDraft ] = useState( first.settings );
		const [ found, setFound ] = useState( first.found );
		const [ tab, setTab ] = useState( () => ( TABS.find( ( t ) => '#' + t[ 0 ] === window.location.hash ) || TABS[ 0 ] )[ 0 ] );
		const [ view, setView ] = useState( 'first' );
		const [ note, setNote ] = useState( [ '', '' ] );
		const [ busy, setBusy ] = useState( false );
		const dirty = useMemo( () => ! same( draft, data.settings ), [ draft, data ] );
		const say = ( good, bad ) => setNote( [ good || '', bad || '' ] );
		const set = ( patch ) => { setDraft( ( d ) => ( { ...d, ...patch } ) ); say(); };
		const take = ( d ) => { setData( d ); setDraft( d.settings ); setFound( d.found ); };
		useEffect( () => {
			const stay = ( e ) => { e.preventDefault(); e.returnValue = ''; };
			if ( dirty ) { window.addEventListener( 'beforeunload', stay ); }
			return () => window.removeEventListener( 'beforeunload', stay );
		}, [ dirty ] );
		const save = ( patch ) => { setBusy( true ); return api( { do: 'save', settings: { ...draft, ...patch } } ).then( ( d ) => { take( d ); say( __( 'Saved. Clear your page cache if you use one.', 'snn' ) ); }, ( e ) => say( '', e.message ) ).then( () => setBusy( false ) ); };
		const go = ( t ) => { setTab( t ); window.history.replaceState( null, '', '#' + t ); };
		const keys = ( e, i ) => {
			const to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: TABS.length - 1 }[ e.key ];
			if ( to !== undefined ) { e.preventDefault(); const t = ( to + TABS.length ) % TABS.length; go( TABS[ t ][ 0 ] ); e.currentTarget.parentNode.children[ t ].focus(); }
		};
		const loose = found.rows.filter( ( r ) => ! r.ignored && ! has( draft.services, r, data.ready ) ).length;
		const state = ! draft.on ? __( 'The banner is off. Listed services load without asking.', 'snn' ) : loose ? sprintf( _n( 'The banner is on. %d service found is not in it yet.', 'The banner is on. %d services found are not in it yet.', loose, 'snn' ), loose ) : found.time ? __( 'The banner is on, and every service found is in it.', 'snn' ) : __( 'The banner is on. Check your pages to see what they load.', 'snn' );
		const parts = { services: Services, look: Look, texts: Texts, options: Options, numbers: Numbers };
		const split = tab === 'look' || tab === 'texts';
		return h( Fragment, null,
			h( 'div', { className: 'snn-ck-top' }, h( 'label', null, h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: draft.on, onChange: ( e ) => set( { on: e.target.checked } ) } ), h( 'b', null, __( 'Cookie banner', 'snn' ) ) ), h( 'span', { className: draft.on && ! loose ? '' : 'is-open' }, state ) ),
			h( 'div', { className: 'snn-seo-tabs', role: 'tablist' }, TABS.map( ( t, i ) => h( 'button', { key: t[ 0 ], type: 'button', role: 'tab', id: 'snn-ck-tab-' + t[ 0 ], 'aria-controls': 'snn-ck-panel', 'aria-selected': tab === t[ 0 ], tabIndex: tab === t[ 0 ] ? 0 : -1, onClick: () => go( t[ 0 ] ), onKeyDown: ( e ) => keys( e, i ) }, t[ 1 ] ) ) ),
			note[ 0 ] && h( Message, { kind: 'good', onClose: () => say() }, note[ 0 ] ),
			note[ 1 ] && h( Message, { kind: 'error', onClose: () => say() }, note[ 1 ] ),
			h( 'div', { role: 'tabpanel', id: 'snn-ck-panel', 'aria-labelledby': 'snn-ck-tab-' + tab, className: split ? 'snn-ck-split' : '' },
				h( 'div', null, h( parts[ tab ], { draft, set, data, found, setFound, say, take, dirty } ) ),
				split && h( Preview, { draft, view, setView } ) ),
			dirty && h( 'div', { className: 'snn-seo-save' }, h( 'span', null, __( 'Not saved yet', 'snn' ) ), h( Button, { onClick: () => { setDraft( data.settings ); say(); }, disabled: busy }, __( 'Discard', 'snn' ) ), h( Button, { primary: true, onClick: () => save(), disabled: busy }, busy ? __( 'Saving…', 'snn' ) : __( 'Save', 'snn' ) ) ) );
	}

	const root = document.getElementById( 'snn-cookies' );
	if ( root ) {
		wp.element.createRoot( root ).render( h( Screen ) );
	}
} )( window.wp );

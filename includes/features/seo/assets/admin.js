/**
 * SNN Settings → SEO. One screen, one tab at a time; settings are kept together and saved with the bar at the bottom.
 * Pages and tools act at once. Data: window.snnSeo (admin.php). Routes: rest.php.
 */
( function ( wp ) {
	const { createElement: h, Fragment, useState, useEffect, useRef, useCallback } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const D = window.snnSeo;
	const S = window.snnSeoShared;
	const api = ( path, data, method ) => wp.apiFetch( { path: '/snn/v1/seo/' + path, method: method || ( data ? 'POST' : 'GET' ), data } );
	let uid = 0;
	const useId = () => useState( () => 'snn-seo-' + ++uid )[ 0 ];

	/* Small parts */

	const Card = ( { title, text, children } ) => h( 'section', { className: 'snn-seo-card' }, title && h( 'h2', null, title ), text && h( 'p', null, text ), children );
	const Button = ( { primary, link, danger, ...p } ) => h( 'button', { type: 'button', className: ( link ? 'button-link' : 'button' ) + ( primary ? ' button-primary' : '' ) + ( danger ? ' button-link-delete' : '' ), ...p } );

	function Field( { label, value, onChange, note, wrong, area, options, tags, ...rest } ) {
		const id = useId();
		const box = useRef();
		const common = { id, value: value === undefined || value === null ? '' : value, onChange: ( e ) => onChange( e.target.value ), ref: box, ...rest };
		const insert = ( tag ) => {
			const el = box.current;
			const at = el.selectionStart === undefined ? el.value.length : el.selectionStart;
			onChange( el.value.slice( 0, at ) + tag + el.value.slice( el.selectionEnd || at ) );
			setTimeout( () => { el.focus(); el.setSelectionRange( at + tag.length, at + tag.length ); }, 0 );
		};
		return h( 'div', { className: 'snn-seo-field' },
			tags
				? h( 'div', { className: 'snn-seo-head' }, h( 'label', { htmlFor: id }, label ),
					h( 'select', { 'aria-label': __( 'Insert a tag', 'snn' ), value: '', onChange: ( e ) => e.target.value && insert( e.target.value ) },
						h( 'option', { value: '' }, __( '+ Tag', 'snn' ) ),
						tags.map( ( t ) => h( 'option', { key: t[ 0 ], value: '{' + t[ 0 ] + '}' }, t[ 1 ] ) ) ) )
				: h( 'label', { htmlFor: id }, label ),
			options ? h( 'select', common, options.map( ( o ) => h( 'option', { key: o[ 0 ], value: o[ 0 ] }, o[ 1 ] ) ) ) : area ? h( 'textarea', { rows: 3, ...common } ) : h( 'input', { type: 'text', ...common } ),
			wrong && h( 'small', { className: 'is-wrong', role: 'alert' }, wrong ),
			note && h( 'small', null, note )
		);
	}

	const Toggle = ( { on, onChange, label, note, children } ) => h( 'label', { className: 'snn-seo-switch' },
		h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: !! on, onChange: ( e ) => onChange( e.target.checked ) } ),
		h( 'span', null, h( 'b', null, label ), note && h( 'em', null, note ), children ) );

	const Message = ( { kind, children, onClose } ) => h( 'div', { className: 'snn-seo-message is-' + kind, role: 'status' }, h( 'span', null, children ), onClose && h( Button, { link: true, onClick: onClose }, __( 'Close', 'snn' ) ) );

	const { cut, cutTitle } = S;
	const Meter = ( { now, max } ) => h( 'span', { className: 'snn-seo-meter' }, h( 'b', { className: now > max ? 'is-long' : '', style: { width: Math.min( 100, ( now / max ) * 100 ) + '%' } } ) );
	const Result = ( { url, title, text } ) => h( 'div', { className: 'snn-seo-result' }, h( 'i', null, ( url || D.home ).replace( /^https?:\/\//, '' ).replace( /\/$/, '' ).split( '/' ).join( ' › ' ) ), h( 'strong', null, cutTitle( title || '' ) ), h( 'span', null, cut( text || '', 160 ) || __( 'No description', 'snn' ) ) );

	/** A template with the values of a real page, as an example. */
	const example = ( template, sample, sep ) => ( template || '' ).split( ' - ' ).join( ' ' + ( sep || '-' ) + ' ' ).replace( /\{([a-z_]+)[^}]*\}/g, ( m, t ) => ( { ...D.site, ...sample }[ t ] || '' ) ).replace( /\s+/g, ' ' ).trim().replace( /^[-–|·›]\s+|\s+[-–|·›]$/g, '' );

	const { SITE: SITE_TAGS, POST: POST_TAGS, LIST: LIST_TAGS, TERM: TERM_TAGS } = S;

	function Picture( { id, onChange, logo } ) {
		const [ known, setKnown ] = useState( D.pictures );
		const choose = () => {
			const frame = wp.media( { title: __( 'Choose a picture', 'snn' ), library: { type: 'image' }, multiple: false } );
			frame.on( 'select', () => {
				const a = frame.state().get( 'selection' ).first().toJSON();
				D.pictures[ a.id ] = { url: ( a.sizes && a.sizes.medium ? a.sizes.medium : a ).url, name: a.filename };
				setKnown( { ...D.pictures } );
				onChange( a.id );
			} );
			frame.open();
		};
		const now = id ? known[ id ] : null;
		return h( 'div', { className: 'snn-seo-picture' + ( logo ? ' is-logo' : '' ) },
			now && h( 'img', { src: now.url, alt: '' } ),
			h( 'div', null, now && h( 'div', { className: 'snn-seo-soft', style: { marginBottom: 6 } }, now.name ),
				h( Button, { onClick: choose }, now ? __( 'Change', 'snn' ) : __( 'Choose picture', 'snn' ) ), ' ', now && h( Button, { link: true, danger: true, onClick: () => onChange( 0 ) }, __( 'Remove', 'snn' ) ) ) );
	}

	/* Overview */

	function Overview( { go } ) {
		const [ data, setData ] = useState( null );
		const [ left, setLeft ] = useState( null );
		const [ open, setOpen ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const alive = useRef( true );
		const run = useCallback( async ( ids ) => {
			const total = ids.length;
			setError( '' );
			try {
				for ( let i = 0; i < total && alive.current; i += 5 ) {
					setLeft( [ i, total ] );
					await api( 'scan', { ids: ids.slice( i, i + 5 ) } );
				}
				const next = await api( 'overview' );
				if ( alive.current ) {
					setData( next );
				}
			} catch ( e ) {
				setError( e.message );
			}
			setLeft( null );
		}, [] );
		useEffect( () => {
			alive.current = true;
			api( 'overview' ).then( ( d ) => {
				if ( ! alive.current ) {
					return;
				}
				setData( d );
				if ( d.stale.length ) {
					run( d.stale );
				}
			}, ( e ) => setError( e.message ) );
			return () => { alive.current = false; };
		}, [] );
		if ( ! data ) {
			return error ? h( Message, { kind: 'error' }, error ) : h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) );
		}
		const count = ( level ) => data.groups.filter( ( g ) => g.level === level ).reduce( ( n, g ) => n + g.total, 0 );
		const setup = data.setup;
		return h( Fragment, null,
			error && h( Message, { kind: 'error' }, error ),
			h( 'div', { className: 'snn-seo-numbers' },
				[ [ data.total, __( 'pages', 'snn' ) ], [ data.found, __( 'can be found', 'snn' ) ], [ data.troubled, __( 'pages with problems', 'snn' ) ], [ count( 'hint' ), __( 'hints', 'snn' ) ] ].map( ( n ) => h( 'div', { key: n[ 1 ] }, h( 'b', null, n[ 0 ] ), h( 'span', null, n[ 1 ] ) ) ) ),
			data.more > 0 && h( Message, { kind: 'info' }, sprintf( __( 'Only the %1$d pages changed last are checked; %2$d older ones are not.', 'snn' ), data.total, data.more ) ),
			left && h( 'div', { className: 'snn-seo-bar', role: 'status' }, h( 'span', null, sprintf( __( 'Checking %1$d of %2$d pages', 'snn' ), left[ 0 ], left[ 1 ] ) ), h( 'div', { className: 'snn-seo-progress' }, h( 'b', { style: { width: ( left[ 0 ] / left[ 1 ] ) * 100 + '%' } } ) ) ),
			D.admin && setup.length > 0 && h( Card, { title: __( 'Set up', 'snn' ) }, h( 'ul', { className: 'snn-seo-list' }, setup.map( ( s, i ) => h( 'li', { key: i }, h( 'span', null, h( 'span', { className: 'snn-seo-dot is-' + s.level, style: { display: 'inline-block', marginRight: 10 } } ), s.text ), s.link ? h( 'a', { href: s.link }, s.action ) : h( Button, { link: true, onClick: () => go( s.tab ) }, s.action ) ) ) ) ),
			h( Card, { title: __( 'Pages', 'snn' ) },
				data.groups.length === 0 && ! left && h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'Nothing to fix. Changed pages are checked when you open this screen.', 'snn' ) ),
				h( 'div', { className: data.groups.length ? 'snn-seo-rows' : '' }, data.groups.map( ( g ) => h( 'div', { className: 'snn-seo-row', key: g.id },
					h( 'div', { className: 'snn-seo-row-head' },
						h( 'span', { className: 'snn-seo-dot is-' + g.level, title: g.level === 'fix' ? __( 'To fix', 'snn' ) : __( 'Hint', 'snn' ) } ),
						h( 'button', { type: 'button', className: 'snn-seo-row-open', 'aria-expanded': open === g.id, onClick: () => setOpen( open === g.id ? '' : g.id ) }, h( 'b', null, g.label ), h( 'span', null, g.why ) ),
						h( 'span', { className: 'snn-seo-chip' }, sprintf( _n( '%d page', '%d pages', g.total, 'snn' ), g.total ) ) ),
					open === g.id && h( 'div', { className: 'snn-seo-row-body' }, h( 'ul', { className: 'snn-seo-list' }, g.pages.map( ( p ) => h( 'li', { key: p.id }, h( 'span', null, h( 'a', { href: p.edit }, p.title || __( '(no title)', 'snn' ) ), h( 'em', null, [ p.type, p.count > 1 && g.id !== 'title_same' && p.count + ' ×', p.detail ].filter( Boolean ).join( ' · ' ) ) ), h( 'a', { href: p.view }, __( 'View', 'snn' ) ) ) ) ),
						g.id === 'desc_auto' && h( 'p', { style: { margin: '12px 0 0' } }, h( Button, { onClick: () => go( 'pages', 'no_desc' ) }, __( 'Write descriptions', 'snn' ) ) ),
						g.id === 'title_same' && h( 'p', { style: { margin: '12px 0 0' } }, h( Button, { onClick: () => go( 'pages', 'same' ) }, __( 'Edit titles', 'snn' ) ) ),
						g.id === 'broken' && D.redirects && h( 'p', { style: { margin: '12px 0 0' } }, h( 'a', { className: 'button', href: D.redirects }, __( 'Redirects', 'snn' ) ) ),
						g.id === 'alt' && h( AltTexts ) ) ) ) ) ),
			! left && h( 'p', { className: 'snn-seo-soft' }, data.last > 0 && sprintf( __( 'Last check: %s.', 'snn' ), new Date( data.last * 1000 ).toLocaleString() ) + ' ' + __( 'Changed pages are checked by themselves, all others once a week.', 'snn' ) + ' ', h( Button, { link: true, onClick: () => api( 'overview' ).then( ( d ) => run( d.stale.length ? d.stale : [] ) ) }, __( 'Check changed pages again', 'snn' ) ) )
		);
	}

	/** Pictures of the library without an alt text: written here, or by AI as a suggestion. */
	function AltTexts() {
		const [ list, setList ] = useState( null );
		const [ texts, setTexts ] = useState( {} );
		const [ busy, setBusy ] = useState( 0 );
		const [ error, setError ] = useState( '' );
		useEffect( () => { api( 'pictures' ).then( setList, ( e ) => setError( e.message ) ); }, [] );
		const act = ( id, call, then ) => { setBusy( id ); setError( '' ); call.then( then, ( e ) => setError( e.message ) ).then( () => setBusy( 0 ) ); };
		if ( ! list || ! list.length ) {
			return error ? h( Message, { kind: 'error' }, error ) : null;
		}
		return h( 'div', { className: 'snn-seo-alts' }, h( 'h3', null, __( 'These pictures', 'snn' ) ), h( 'p', { className: 'snn-seo-soft' }, __( 'The text is saved with the picture and counts wherever it is used without one of its own. Pictures that are only decoration are marked in the block.', 'snn' ) ),
			error && h( Message, { kind: 'error' }, error ),
			list.map( ( p ) => h( 'div', { key: p.id, className: 'snn-seo-alt' }, h( 'img', { src: p.url, alt: '', loading: 'lazy' } ),
				h( Field, { label: p.name, value: texts[ p.id ] || '', onChange: ( v ) => setTexts( { ...texts, [ p.id ]: v } ), placeholder: __( 'What is to be seen?', 'snn' ) } ),
				D.ai && h( Button, { disabled: !! busy, onClick: () => act( p.id, api( 'write-alt', { id: p.id } ), ( r ) => setTexts( { ...texts, [ p.id ]: r.text } ) ) }, busy === p.id ? __( 'Working…', 'snn' ) : __( 'Write with AI', 'snn' ) ),
				h( Button, { primary: true, disabled: !! busy || ! ( texts[ p.id ] || '' ).trim(), onClick: () => act( p.id, api( 'alt', { id: p.id, text: texts[ p.id ] } ), () => setList( list.filter( ( x ) => x.id !== p.id ) ) ) }, __( 'Save', 'snn' ) ) ) ) );
	}

	/* Results: what Google and Bing show, and the connection to them */

	const num = ( n ) => ( n || 0 ).toLocaleString();
	const rate = ( r ) => ( r.impressions ? ( ( r.clicks / r.impressions ) * 100 ).toFixed( 1 ) + ' %' : '–' );

	function Curve( { days } ) {
		const [ over, setOver ] = useState( null );
		const top = Math.max( 1, ...days.map( ( d ) => d.clicks ) );
		const x = ( i ) => ( i / ( days.length - 1 ) ) * 100;
		const y = ( d ) => 38 - ( d.clicks / top ) * 34;
		const day = over === null ? null : days[ over ];
		return h( 'div', { className: 'snn-seo-curve' },
			h( 'svg', { viewBox: '0 0 100 40', preserveAspectRatio: 'none', role: 'img', 'aria-label': __( 'Clicks per day', 'snn' ), onMouseLeave: () => setOver( null ), onMouseMove: ( e ) => { const b = e.currentTarget.getBoundingClientRect(); setOver( Math.max( 0, Math.min( days.length - 1, Math.round( ( ( e.clientX - b.left ) / b.width ) * ( days.length - 1 ) ) ) ) ); } },
				h( 'polyline', { points: days.map( ( d, i ) => x( i ) + ',' + y( d ) ).join( ' ' ), fill: 'none', vectorEffect: 'non-scaling-stroke' } ), day && h( 'line', { x1: x( over ), x2: x( over ), y1: 0, y2: 40, vectorEffect: 'non-scaling-stroke' } ) ),
			h( 'span', null, day ? new Date( day.key ).toLocaleDateString() + ': ' + sprintf( _n( '%s click', '%s clicks', day.clicks, 'snn' ), num( day.clicks ) ) : sprintf( __( 'Clicks per day, at most %s', 'snn' ), num( top ) ) ) );
	}

	function Service( { name, title, text, state, children, onDone } ) {
		const [ key, setKey ] = useState( '' );
		const [ sites, setSites ] = useState( null );
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( '' );
		const file = useRef();
		const send = ( data ) => {
			setBusy( true );
			setError( '' );
			return api( 'connect', { service: name, ...data } ).then( ( r ) => { setSites( r.sites ); setKey( '' ); onDone( r ); }, ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		return h( Card, { title, text: state.on ? '' : text },
			error && h( Message, { kind: 'error' }, error ),
			state.lost && h( Message, { kind: 'error' }, __( 'The stored key can no longer be read, probably after a move of the website. Enter it again.', 'snn' ) ),
			state.on ? h( Fragment, null,
				h( 'p', { style: { marginTop: 0 } }, state.site ? h( Fragment, null, h( 'span', { className: 'snn-seo-dot is-ok', style: { display: 'inline-block', marginRight: 8 } } ), sprintf( __( 'Connected: %s', 'snn' ), state.site.replace( 'sc-domain:', '' ) ) ) : __( 'The key works, but this website is not among the ones it may see.', 'snn' ), state.email && h( 'em', { className: 'snn-seo-soft', style: { display: 'block', fontStyle: 'normal' } }, state.email ) ),
				sites && sites.length > 0 && h( Field, { label: __( 'Website', 'snn' ), value: state.site, onChange: ( v ) => v && send( { site: v } ), options: [ [ '', '–' ], ...sites.map( ( x ) => [ x, x ] ) ] } ),
				h( Button, { disabled: busy, onClick: () => send( {} ) }, busy ? __( 'Working…', 'snn' ) : __( 'Check the connection', 'snn' ) ), ' ',
				! state.fixed && h( Button, { link: true, danger: true, disabled: busy, onClick: () => window.confirm( __( 'Disconnect? The key and the numbers are deleted here.', 'snn' ) ) && send( { off: true } ) }, __( 'Disconnect', 'snn' ) ) )
				: h( Fragment, null, children,
					name === 'google' ? h( Fragment, null, h( 'input', { type: 'file', accept: '.json,application/json', ref: file, hidden: true, onChange: ( e ) => { const f = e.target.files[ 0 ]; e.target.value = ''; if ( f ) { f.text().then( ( t ) => send( { key: t } ) ); } } } ), h( Button, { primary: true, disabled: busy, onClick: () => file.current.click() }, busy ? __( 'Working…', 'snn' ) : __( 'Choose the key file', 'snn' ) ) )
						: h( Fragment, null, h( Field, { label: __( 'API key', 'snn' ), value: key, onChange: setKey, type: 'password', autoComplete: 'off' } ), h( Button, { primary: true, disabled: busy || ! key.trim(), onClick: () => send( { key } ) }, busy ? __( 'Working…', 'snn' ) : __( 'Connect', 'snn' ) ) ) ) );
	}

	function Results() {
		const [ data, setData ] = useState( null );
		const [ error, setError ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		useEffect( () => { api( 'results' ).then( setData, ( e ) => setError( e.message ) ); }, [] );
		if ( ! data ) {
			return error ? h( Message, { kind: 'error' }, error ) : h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) );
		}
		const g = data.google;
		const b = data.bing;
		const c = data.connect;
		const refresh = () => { setBusy( true ); api( 'refresh', {} ).then( setData, ( e ) => setError( e.message ) ).then( () => setBusy( false ) ); };
		const against = ( now, before ) => ( before ? h( 'em', null, ( now >= before ? '+' : '−' ) + Math.abs( Math.round( ( ( now - before ) / before ) * 100 ) ) + ' %' ) : null );
		const list = ( rows, note, action ) => h( 'ul', { className: 'snn-seo-list' }, rows.map( ( p ) => h( 'li', { key: p.key }, h( 'span', null, h( 'a', { href: p.key, target: '_blank', rel: 'noreferrer' }, p.path || p.key ), h( 'em', null, note( p ) ) ), p.edit && h( 'a', { href: p.edit }, action ) ) ) );
		return h( Fragment, null,
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			data.errors.map( ( e ) => h( Message, { key: e, kind: 'error' }, e ) ),
			g && h( Fragment, null,
				h( 'div', { className: 'snn-seo-numbers' }, [ [ num( g.now.clicks ), __( 'clicks', 'snn' ), against( g.now.clicks, g.before.clicks ) ], [ num( g.now.impressions ), __( 'times shown', 'snn' ), against( g.now.impressions, g.before.impressions ) ], [ rate( g.now ), __( 'clicked', 'snn' ) ], [ g.ai ? num( g.ai.clicks ) : '–', __( 'clicks from AI answers', 'snn' ) ] ].map( ( n ) => h( 'div', { key: n[ 1 ] }, h( 'b', null, n[ 0 ], n[ 2 ] ), h( 'span', null, n[ 1 ] ) ) ) ),
				h( 'div', { className: 'snn-seo-bar' }, h( 'span', { className: 'snn-seo-soft is-wide' }, sprintf( __( 'Google, %1$s to %2$s, against the 28 days before', 'snn' ), new Date( g.from ).toLocaleDateString(), new Date( g.to ).toLocaleDateString() ) ), D.admin && h( Button, { disabled: busy, onClick: refresh }, busy ? __( 'Working…', 'snn' ) : __( 'Refresh', 'snn' ) ) ),
				g.days.length > 2 && h( Card, null, h( Curve, { days: g.days } ) ),
				g.chances.length > 0 && h( Card, { title: __( 'Pages with the best chance', 'snn' ), text: __( 'Shown often, clicked less than your average. A better title or description can help.', 'snn' ) }, list( g.chances, ( p ) => [ sprintf( __( '%s times shown', 'snn' ), num( p.impressions ) ), sprintf( __( '%s clicked', 'snn' ), rate( p ) ), sprintf( __( 'position %s', 'snn' ), p.position ), p.words[ 0 ] && '"' + p.words[ 0 ] + '"' ].filter( Boolean ).join( ' · ' ), __( 'Improve', 'snn' ) ) ),
				g.losing.length > 0 && h( Card, { title: __( 'Losing clicks', 'snn' ) }, list( g.losing, ( p ) => sprintf( __( '%1$s clicks, %2$s before', 'snn' ), num( p.clicks ), num( p.before ) ), __( 'Open', 'snn' ) ) ),
				g.pages.length > 0 && h( Card, { title: __( 'Best pages', 'snn' ) }, list( g.pages, ( p ) => [ sprintf( _n( '%s click', '%s clicks', p.clicks, 'snn' ), num( p.clicks ) ), sprintf( __( 'position %s', 'snn' ), p.position ), p.ai > 0 && sprintf( __( '%s from AI answers', 'snn' ), num( p.ai ) ) ].filter( Boolean ).join( ' · ' ), __( 'Open', 'snn' ) ) ),
				g.words.length > 0 && h( Card, { title: __( 'What people searched for', 'snn' ) }, h( 'ul', { className: 'snn-seo-list' }, g.words.map( ( w ) => h( 'li', { key: w.key }, h( 'span', null, w.key ), h( 'span', { className: 'snn-seo-soft' }, num( w.clicks ) + ' / ' + num( w.impressions ) ) ) ) ) ),
				! g.pages.length && h( Card, null, h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'Google has no numbers for this website yet. A new property needs a few days.', 'snn' ) ) ) ),
			b && h( Card, { title: 'Bing', text: sprintf( __( '%1$s clicks, %2$s times shown in 28 days', 'snn' ), num( b.clicks ), num( b.impressions ) ) }, h( 'ul', { className: 'snn-seo-list' }, b.words.slice( 0, 10 ).map( ( w ) => h( 'li', { key: w.key }, h( 'span', null, w.key ), h( 'span', { className: 'snn-seo-soft' }, num( w.clicks ) + ' / ' + num( w.impressions ) ) ) ) ), h( 'p', { style: { marginBottom: 0 } }, h( 'a', { href: 'https://www.bing.com/webmasters/aiperformance', target: '_blank', rel: 'noreferrer' }, __( 'See in Bing where Copilot names your site', 'snn' ) ) ) ),
			D.admin ? h( Fragment, null,
				h( Service, { name: 'google', title: 'Google Search Console', state: c.google, onDone: setData, text: __( 'See clicks, search words and AI answers here. Google sends numbers only, nothing about single visitors.', 'snn' ) },
					h( 'ol', { className: 'snn-seo-steps' },
						h( 'li', null, __( 'In Google Cloud, create a project and switch on the "Google Search Console API".', 'snn' ), ' ', h( 'a', { href: 'https://console.cloud.google.com/apis/library/searchconsole.googleapis.com', target: '_blank', rel: 'noreferrer' }, 'Google Cloud' ) ),
						h( 'li', null, __( 'Create a service account, and a key for it of the type JSON. Use a separate key for every website.', 'snn' ) ),
						h( 'li', null, __( 'In Search Console, Settings, Users, add the address of the service account. "Restricted" is enough; "Full" also lets it hand in the sitemap.', 'snn' ) ),
						h( 'li', null, __( 'Choose the key file here. It is stored encrypted and never shown again.', 'snn' ) ) ) ),
				h( Service, { name: 'bing', title: 'Bing Webmaster Tools', state: c.bing, onDone: setData, text: __( 'Bing also feeds Copilot. The key is in Bing Webmaster Tools under Settings, API access.', 'snn' ) } ) )
				: ! g && ! b && h( Card, null, h( 'p', { style: { margin: 0 } }, __( 'An administrator can connect Google and Bing here.', 'snn' ) ) )
		);
	}

	/* Pages: titles and descriptions of many pages */

	function PageRow( { row, draft, setDraft, onSaved } ) {
		const [ open, setOpen ] = useState( false );
		const [ busy, setBusy ] = useState( '' );
		const [ error, setError ] = useState( '' );
		const own = { ...row.own, ...draft };
		const change = ( key, value ) => setDraft( { ...draft, [ key ]: value } );
		const write = () => {
			setBusy( 'ai' );
			setError( '' );
			api( 'write', { kind: row.kind, id: row.id } ).then( ( r ) => setDraft( { ...draft, ...r } ), ( e ) => setError( e.message ) ).then( () => setBusy( '' ) );
		};
		const save = () => {
			setBusy( 'save' );
			setError( '' );
			api( 'save', { kind: row.kind, id: row.id, fields: own } ).then( ( r ) => { onSaved( r ); setOpen( false ); }, ( e ) => setError( e.message ) ).then( () => setBusy( '' ) );
		};
		const title = own.title && ! own.title.includes( '{' ) ? own.title : row.title;
		const text = own.description && ! own.description.includes( '{' ) ? own.description : row.desc;
		return h( 'div', { className: 'snn-seo-row' },
			h( 'div', { className: 'snn-seo-row-head' },
				h( 'button', { type: 'button', className: 'snn-seo-row-open', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, h( 'b', null, row.name || __( '(no title)', 'snn' ) ), h( 'span', null, text || __( 'No description', 'snn' ) ) ),
				draft && h( 'span', { className: 'snn-seo-chip is-new' }, __( 'Not saved', 'snn' ) ),
				! draft && row.hidden && h( 'span', { className: 'snn-seo-chip' }, __( 'Hidden', 'snn' ) ),
				! draft && ! row.hidden && ! row.own.description && h( 'span', { className: 'snn-seo-chip' }, __( 'Automatic', 'snn' ) ) ),
			open && h( 'div', { className: 'snn-seo-row-body' },
				h( Result, { url: row.view, title, text } ),
				h( Field, { label: __( 'Title', 'snn' ), value: own.title, onChange: ( v ) => change( 'title', v ), placeholder: row.own.title ? '' : row.title, tags: row.kind === 'term' ? TERM_TAGS : POST_TAGS, note: h( Meter, { now: S.width( title ), max: S.WIDTH } ) } ),
				h( Field, { label: __( 'Description', 'snn' ), area: true, value: own.description, onChange: ( v ) => change( 'description', v ), placeholder: row.own.description ? '' : row.desc, note: h( Meter, { now: text.length, max: 160 } ) } ),
				h( Toggle, { on: ! own.noindex, onChange: ( v ) => change( 'noindex', ! v ), label: __( 'Show in search results', 'snn' ) } ),
				error && h( Message, { kind: 'error' }, error ),
				h( 'div', { className: 'snn-seo-bar', style: { margin: '14px 0 0' } },
					h( Button, { primary: true, disabled: ! draft || !! busy, onClick: save }, busy === 'save' ? __( 'Saving…', 'snn' ) : __( 'Save', 'snn' ) ),
					D.ai && h( Button, { disabled: !! busy, onClick: write }, busy === 'ai' ? __( 'Writing…', 'snn' ) : __( 'Write with AI', 'snn' ) ),
					h( 'span', { className: 'is-wide' } ), row.edit && h( 'a', { href: row.edit }, __( 'Edit page', 'snn' ) ) ) ) );
	}

	function Pages( { filter: first } ) {
		const [ of, setOf ] = useState( ( D.types.find( ( t ) => t.name === 'page' ) || D.types[ 0 ] ).name );
		const [ filter, setFilter ] = useState( first || '' );
		const [ search, setSearch ] = useState( '' );
		const [ page, setPage ] = useState( 1 );
		const [ data, setData ] = useState( null );
		const [ drafts, setDrafts ] = useState( {} );
		const [ run, setRun ] = useState( null );
		const [ error, setError ] = useState( '' );
		const stop = useRef( false );
		const load = () => api( 'pages?' + new URLSearchParams( { of, filter, search, page } ) ).then( setData, ( e ) => setError( e.message ) );
		useEffect( () => {
			const t = setTimeout( load, search ? 300 : 0 );
			return () => clearTimeout( t );
		}, [ of, filter, search, page ] );
		useEffect( () => () => { stop.current = true; }, [] );
		const key = ( r ) => r.kind + r.id;
		const put = ( r, d ) => setDrafts( ( all ) => { const n = { ...all }; if ( d ) { n[ key( r ) ] = d; } else { delete n[ key( r ) ]; } return n; } );
		const saved = ( r ) => { put( r, null ); setData( ( d ) => ( { ...d, rows: d.rows.map( ( x ) => ( key( x ) === key( r ) ? r : x ) ) } ) ); };
		const missing = data ? data.rows.filter( ( r ) => ! r.own.description && ! r.hidden && ! drafts[ key( r ) ] ) : [];
		const open = data ? data.rows.filter( ( r ) => drafts[ key( r ) ] ) : [];
		const each = async ( list, word, fn ) => {
			stop.current = false;
			setError( '' );
			try {
				for ( let i = 0; i < list.length && ! stop.current; i++ ) {
					setRun( [ word, i, list.length ] );
					await fn( list[ i ] );
				}
			} catch ( e ) {
				setError( e.message );
			}
			setRun( null );
		};
		const pick = ( fn ) => ( e ) => { fn( e.target.value ); setPage( 1 ); };
		return h( Fragment, null,
			h( 'div', { className: 'snn-seo-bar' },
				h( 'select', { 'aria-label': __( 'Kind of page', 'snn' ), value: of, onChange: pick( ( v ) => { setOf( v ); setFilter( '' ); } ) }, D.types.concat( D.taxes ).map( ( t ) => h( 'option', { key: t.name, value: t.name }, t.label ) ) ),
				h( 'select', { 'aria-label': __( 'Filter', 'snn' ), value: filter, onChange: pick( setFilter ) }, h( 'option', { value: '' }, __( 'All', 'snn' ) ), h( 'option', { value: 'no_desc' }, __( 'Without own description', 'snn' ) ), ! D.taxes.find( ( t ) => t.name === of ) && [ [ 'long', __( 'Title too long', 'snn' ) ], [ 'same', __( 'Same title', 'snn' ) ], [ 'no_image', __( 'No share picture', 'snn' ) ] ].map( ( o ) => h( 'option', { key: o[ 0 ], value: o[ 0 ] }, o[ 1 ] ) ), h( 'option', { value: 'hidden' }, __( 'Hidden', 'snn' ) ) ),
				h( 'input', { type: 'search', className: 'is-wide', placeholder: __( 'Search', 'snn' ), 'aria-label': __( 'Search', 'snn' ), value: search, onChange: pick( setSearch ) } ),
				D.ai && missing.length > 0 && ! run && h( Button, { onClick: () => each( missing, __( 'Writing', 'snn' ), async ( r ) => { const t = await api( 'write', { kind: r.kind, id: r.id } ); put( r, r.own.title ? { description: t.description } : t ); } ) }, sprintf( _n( 'Write %d with AI', 'Write %d with AI', missing.length, 'snn' ), missing.length ) ),
				open.length > 0 && ! run && h( Button, { primary: true, onClick: () => each( open, __( 'Saving', 'snn' ), async ( r ) => saved( await api( 'save', { kind: r.kind, id: r.id, fields: { ...r.own, ...drafts[ key( r ) ] } } ) ) ) }, sprintf( _n( 'Save %d', 'Save %d', open.length, 'snn' ), open.length ) ),
				run && h( Fragment, null, h( 'span', { role: 'status' }, run[ 0 ] + ' ' + ( run[ 1 ] + 1 ) + ' / ' + run[ 2 ] ), h( Button, { onClick: () => { stop.current = true; } }, __( 'Stop', 'snn' ) ) ) ),
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			! data ? h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) )
				: data.rows.length === 0 ? h( Card, null, h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'No pages here.', 'snn' ) ) )
					: h( 'div', { className: 'snn-seo-rows', style: { background: '#fff' } }, data.rows.map( ( r ) => h( PageRow, { key: key( r ), row: r, draft: drafts[ key( r ) ], setDraft: ( d ) => put( r, d ), onSaved: saved } ) ) ),
			data && data.pages > 1 && h( 'div', { className: 'snn-seo-bar', style: { marginTop: 14 } }, h( Button, { disabled: page < 2, onClick: () => setPage( page - 1 ) }, __( 'Back', 'snn' ) ), h( 'span', null, page + ' / ' + data.pages ), h( Button, { disabled: page >= data.pages, onClick: () => setPage( page + 1 ) }, __( 'Next', 'snn' ) ) )
		);
	}

	/* Texts: the templates */

	function TemplateRow( { item, set, change, archive, sep } ) {
		const [ open, setOpen ] = useState( false );
		const put = ( key ) => ( v ) => change( { ...set, [ key ]: v } );
		const tags = archive === undefined ? TERM_TAGS : POST_TAGS;
		return h( 'div', { className: 'snn-seo-row' },
			h( 'div', { className: 'snn-seo-row-head' },
				h( 'button', { type: 'button', className: 'snn-seo-row-open', 'aria-expanded': open, onClick: () => setOpen( ! open ) }, h( 'b', null, item.label ), h( 'span', null, example( set.title, item.sample, sep ) ) ),
				h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: set.index, onChange: ( e ) => put( 'index' )( e.target.checked ), 'aria-label': sprintf( __( 'Show %s in search results', 'snn' ), item.label ), title: __( 'Show in search results', 'snn' ) } ) ),
			open && h( 'div', { className: 'snn-seo-row-body' },
				h( Field, { label: __( 'Title', 'snn' ), value: set.title, onChange: put( 'title' ), tags } ),
				h( Field, { label: __( 'Description', 'snn' ), value: set.desc, onChange: put( 'desc' ), tags, note: cut( example( set.desc, item.sample ), 160 ) } ),
				!! archive && h( 'div', { className: 'snn-seo-two' },
					h( Field, { label: __( 'Title of the list page', 'snn' ), value: set.archive_title, onChange: put( 'archive_title' ), tags: LIST_TAGS } ),
					h( Field, { label: __( 'Description of the list page', 'snn' ), value: set.archive_desc, onChange: put( 'archive_desc' ), tags: LIST_TAGS } ) ),
				archive !== undefined && h( Field, { label: __( 'Kind of page', 'snn' ), value: set.schema, onChange: put( 'schema' ), options: [ [ 'WebPage', __( 'Page', 'snn' ) ], [ 'Service', __( 'Service', 'snn' ) ], [ 'Article', __( 'Article', 'snn' ) ], [ 'BlogPosting', __( 'Blog post', 'snn' ) ], [ 'NewsArticle', __( 'News article', 'snn' ) ] ], note: __( 'Tells search engines what it is. Articles also name their author and dates.', 'snn' ) } ),
				set.index && h( Toggle, { on: set.sitemap, onChange: put( 'sitemap' ), label: __( 'List in the sitemap', 'snn' ) } ) ) );
	}

	function Texts( { s, set } ) {
		const row = ( group ) => ( name, value ) => set( { [ group ]: { ...s[ group ], [ name ]: value } } );
		return h( Fragment, null,
			h( Card, { title: __( 'Home page', 'snn' ) },
				D.front ? h( 'p', { style: { margin: 0 } }, __( 'Your home page is a page of its own.', 'snn' ), ' ', h( 'a', { href: D.front }, __( 'Edit its title and description there', 'snn' ) ) )
					: h( Fragment, null, h( Result, { title: example( s.home_title, {}, s.sep ), text: example( s.home_desc ) } ),
						h( Field, { label: __( 'Title', 'snn' ), value: s.home_title, onChange: ( v ) => set( { home_title: v } ), tags: SITE_TAGS } ),
						h( Field, { label: __( 'Description', 'snn' ), value: s.home_desc, onChange: ( v ) => set( { home_desc: v } ), tags: SITE_TAGS } ) ),
				h( Field, { label: __( 'Character between the parts of a title', 'snn' ), value: s.sep, onChange: ( v ) => set( { sep: v } ), options: [ '-', '–', '|', '·', '›' ].map( ( c ) => [ c, c ] ) } ) ),
			h( Card, { title: __( 'Content', 'snn' ), text: __( 'How titles are built when a page has none of its own. The switch shows or hides the whole kind in search results.', 'snn' ) },
				h( 'div', { className: 'snn-seo-rows' }, D.types.map( ( t ) => h( TemplateRow, { key: t.name, item: t, archive: t.archive, sep: s.sep, set: { ...t.set, ...s.types[ t.name ] }, change: ( v ) => row( 'types' )( t.name, v ) } ) ) ) ),
			D.taxes.length > 0 && h( Card, { title: __( 'Categories and tags', 'snn' ), text: __( 'Empty ones are always hidden.', 'snn' ) },
				h( 'div', { className: 'snn-seo-rows' }, D.taxes.map( ( t ) => h( TemplateRow, { key: t.name, item: t, sep: s.sep, set: { ...t.set, ...s.taxes[ t.name ] }, change: ( v ) => row( 'taxes' )( t.name, v ) } ) ) ) ),
			h( Card, { title: __( 'Other pages', 'snn' ) },
				h( Toggle, { on: s.author_index, onChange: ( v ) => set( { author_index: v } ), label: __( 'Show author pages in search results', 'snn' ), note: __( 'Authors without posts are always hidden.', 'snn' ) } ),
				h( Toggle, { on: s.date_index, onChange: ( v ) => set( { date_index: v } ), label: __( 'Show date archives in search results', 'snn' ), note: __( 'They repeat the blog, so most sites hide them.', 'snn' ) } ),
				h( 'details', { style: { marginTop: 12 } }, h( 'summary', null, __( 'Their titles', 'snn' ) ),
					h( Field, { label: __( 'Author', 'snn' ), value: s.author_title, onChange: ( v ) => set( { author_title: v } ), tags: [ [ 'author_name', __( 'Name', 'snn' ) ], ...SITE_TAGS ] } ),
					h( Field, { label: __( 'Date archive', 'snn' ), value: s.date_title, onChange: ( v ) => set( { date_title: v } ), tags: [ [ 'date', __( 'Date', 'snn' ) ], ...SITE_TAGS ] } ),
					h( Field, { label: __( 'Search', 'snn' ), value: s.search_title, onChange: ( v ) => set( { search_title: v } ), tags: [ [ 'search_query', __( 'Search words', 'snn' ) ], ...SITE_TAGS ] } ),
					h( Field, { label: __( 'Page not found', 'snn' ), value: s.notfound_title, onChange: ( v ) => set( { notfound_title: v } ), tags: SITE_TAGS } )  ) )
		);
	}

	/* Sharing */

	function Sharing( { s, set } ) {
		const [ drawn, setDrawn ] = useState( null );
		useEffect( () => {
			if ( ! s.share_auto ) {
				return;
			}
			const t = setTimeout( () => api( 'share', { color: s.share_color } ).then( setDrawn, () => {} ), 400 );
			return () => clearTimeout( t );
		}, [ s.share_auto, s.share_color ] );
		return h( Fragment, null,
			h( Card, { title: __( 'Which picture is shown', 'snn' ), text: __( 'The first of these: the picture chosen for sharing, the featured picture, the first large picture on the page, a drawn one, the default.', 'snn' ) },
				D.draw && h( Toggle, { on: s.share_auto, onChange: ( v ) => set( { share_auto: v } ), label: __( 'Draw a picture when a page has none', 'snn' ), note: __( 'Title, website name and logo on your colour. Made on your own server.', 'snn' ) } ),
				s.share_auto && h( Fragment, null,
					h( 'div', { className: 'snn-seo-field snn-seo-color' }, h( 'label', { htmlFor: 'snn-seo-color' }, __( 'Colour', 'snn' ) ), h( 'input', { id: 'snn-seo-color', type: 'color', value: s.share_color || D.color, onChange: ( e ) => set( { share_color: e.target.value } ) } ), s.share_color && h( Button, { link: true, onClick: () => set( { share_color: '' } ) }, __( 'Use the primary colour of the palette', 'snn' ) ) ),
					drawn && ( drawn.url ? h( 'img', { className: 'snn-seo-drawn', src: drawn.url, alt: __( 'Example of a drawn picture', 'snn' ), width: 1200, height: 630 } ) : h( 'p', { className: 'snn-seo-soft' }, __( 'The title of the newest page has letters the font does not know, so no picture is drawn for it.', 'snn' ) ) ) ) ),
			h( Card, { title: __( 'Default picture', 'snn' ), text: __( 'Best at 1200 × 630 pixels.', 'snn' ) }, h( Picture, { id: s.image, onChange: ( v ) => set( { image: v } ) } ) ),
			h( Card, { title: __( 'Networks', 'snn' ) },
				h( Field, { label: __( 'Account on X', 'snn' ), value: s.twitter, onChange: ( v ) => set( { twitter: v } ), placeholder: '@name' } ),
				h( Toggle, { on: s.hide_author, onChange: ( v ) => set( { hide_author: v } ), label: __( 'Hide author names in link previews', 'snn' ), note: __( 'Discord, Slack and Telegram then show the name of the website.', 'snn' ) } ) )
		);
	}

	/* Business */

	/** Opening hours as one row a day; a text that does not fit into rows stays a text. */
	function Hours( { value, onChange, wrong } ) {
		const [ days, setDays ] = useState( () => S.readHours( value ) );
		useEffect( () => { if ( ! days || S.writeHours( days ) !== value ) { setDays( S.readHours( value ) ); } }, [ value ] ); // Discard, or a file.
		if ( ! days ) {
			return h( Field, { label: __( 'Opening hours', 'snn' ), value, onChange, placeholder: 'Mo-Fr 08:00-18:00, Sa 09:00-13:00', wrong } );
		}
		const put = ( next ) => { setDays( next ); onChange( S.writeHours( next ) ); };
		const change = ( d, i, n, v ) => put( days.map( ( day, x ) => ( x === d ? day.map( ( t, y ) => ( y === i ? t.map( ( old, z ) => ( z === n ? v : old ) ) : t ) ) : day ) ) );
		const list = ( d, times ) => put( days.map( ( day, x ) => ( x === d ? times : day ) ) );
		return h( 'fieldset', { className: 'snn-seo-hours' }, h( 'legend', { className: 'screen-reader-text' }, __( 'Opening hours', 'snn' ) ),
			days.map( ( day, d ) => h( 'div', { key: d },
				h( 'label', null, h( 'input', { type: 'checkbox', checked: day.length > 0, onChange: ( e ) => list( d, e.target.checked ? ( ( days[ d - 1 ] || [] ).length ? days[ d - 1 ].map( ( t ) => [ ...t ] ) : [ [ '09:00', '18:00' ] ] ) : [] ) } ), S.DAYS[ d ][ 1 ] ),
				day.length ? h( 'span', null, day.map( ( t, i ) => h( 'span', { key: i }, [ __( 'From', 'snn' ), __( 'to', 'snn' ) ].map( ( word, n ) => h( 'input', { key: n, type: 'time', 'aria-label': S.DAYS[ d ][ 1 ] + ' ' + word, value: t[ n ], onChange: ( e ) => change( d, i, n, e.target.value ) } ) ) ) ), day.length < 2 ? h( Button, { link: true, onClick: () => list( d, [ [ day[ 0 ][ 0 ], '12:00' ], [ '13:00', day[ 0 ][ 1 ] ] ] ) }, __( 'Add a break', 'snn' ) ) : h( Button, { link: true, onClick: () => list( d, [ [ day[ 0 ][ 0 ], day[ 1 ][ 1 ] ] ] ) }, __( 'No break', 'snn' ) ) ) : h( 'span', { className: 'snn-seo-soft' }, __( 'Closed', 'snn' ) ) ) ) );
	}

	function Places( { list, onChange } ) {
		const put = ( i, key ) => ( v ) => onChange( list.map( ( p, x ) => ( x === i ? { ...p, [ key ]: v } : p ) ) );
		return h( Card, { title: __( 'More locations', 'snn' ), text: __( 'Branches with an address of their own.', 'snn' ) },
			list.map( ( p, i ) => h( 'div', { key: i, className: 'snn-seo-place' }, h( 'div', { className: 'snn-seo-two' }, [ [ 'name', __( 'Name', 'snn' ) ], [ 'street', __( 'Street and number', 'snn' ) ], [ 'postcode', __( 'Postcode', 'snn' ) ], [ 'city', __( 'City', 'snn' ) ], [ 'phone', __( 'Phone', 'snn' ) ], [ 'hours', __( 'Opening hours', 'snn' ) ] ].map( ( f ) => h( Field, { key: f[ 0 ], label: f[ 1 ], value: p[ f[ 0 ] ], onChange: put( i, f[ 0 ] ), placeholder: f[ 0 ] === 'hours' ? 'Mo-Fr 08:00-18:00' : '' } ) ) ), h( Button, { link: true, danger: true, onClick: () => onChange( list.filter( ( x, y ) => y !== i ) ) }, __( 'Remove location', 'snn' ) ) ) ),
			h( Button, { onClick: () => onChange( [ ...list, { name: '', street: '', postcode: '', city: '', phone: '', hours: '' } ] ) }, __( 'Add a location', 'snn' ) ) );
	}

	function Business( { s, set } ) {
		const b = s.business;
		const put = ( key ) => ( v ) => set( { business: { ...b, [ key ]: v } } );
		const [ seen, setSeen ] = useState( null );
		useEffect( () => {
			const t = setTimeout( () => api( 'business', { business: b } ).then( setSeen, () => {} ), 400 );
			return () => clearTimeout( t );
		}, [ b ] );
		const field = ( key, label, extra ) => h( Field, { key, label, value: b[ key ], onChange: put( key ), ...extra } );
		return h( Fragment, null,
			h( Card, { title: __( 'Who is behind this website?', 'snn' ), text: __( 'Search engines use this for the business box, the logo and the name next to results.', 'snn' ) },
				h( Field, { label: __( 'It belongs to', 'snn' ), value: b.kind, onChange: put( 'kind' ), options: [ [ 'local', __( 'A business people can visit', 'snn' ) ], [ 'organization', __( 'A company or organisation', 'snn' ) ], [ 'person', __( 'A person', 'snn' ) ] ] } ),
				h( 'div', { className: 'snn-seo-two' }, field( 'name', __( 'Name', 'snn' ), { placeholder: D.site.site_title } ), b.kind === 'local' && field( 'type', __( 'Kind of business', 'snn' ), { options: Object.entries( D.local ) } ) ),
				h( 'div', { className: 'snn-seo-field' }, h( 'span', { className: 'snn-seo-label' }, b.kind === 'person' ? __( 'Photo', 'snn' ) : __( 'Logo', 'snn' ) ), h( Picture, { id: b.logo, logo: true, onChange: put( 'logo' ) } ) ) ),
			b.kind !== 'person' && h( Card, { title: __( 'Address', 'snn' ) },
				field( 'street', __( 'Street and number', 'snn' ) ),
				h( 'div', { className: 'snn-seo-two' }, field( 'postcode', __( 'Postcode', 'snn' ) ), field( 'city', __( 'City', 'snn' ) ), field( 'region', __( 'State or region', 'snn' ) ), field( 'country', __( 'Country code', 'snn' ), { placeholder: 'DE', maxLength: 2 } ) ),
				b.kind === 'local' && field( 'geo', __( 'Position on the map', 'snn' ), { placeholder: '52.5200, 13.4050', note: __( 'In Google Maps, right-click the place: the first line are these numbers.', 'snn' ) } ) ),
			h( Card, { title: __( 'Contact', 'snn' ) },
				h( 'div', { className: 'snn-seo-two' }, field( 'phone', __( 'Phone', 'snn' ), { placeholder: '+49 30 1234567' } ), field( 'email', __( 'Email', 'snn' ) ) ),
				b.kind === 'local' && field( 'price', __( 'Price level', 'snn' ), { placeholder: '€€' } ),
				h( Field, { label: __( 'Profiles', 'snn' ), area: true, value: Array.isArray( b.profiles ) ? b.profiles.join( '\n' ) : b.profiles, onChange: put( 'profiles' ), placeholder: 'https://www.instagram.com/…', note: __( 'One address per line: Instagram, LinkedIn, Google Maps.', 'snn' ) } ) ),
			b.kind === 'local' && h( Card, { title: __( 'Opening hours', 'snn' ) },
				h( Hours, { value: b.hours, onChange: put( 'hours' ), wrong: seen && seen.wrong.length ? sprintf( __( 'Not understood: %s', 'snn' ), seen.wrong.join( ', ' ) ) : '' } ),
				h( Field, { label: __( 'Holidays and other exceptions', 'snn' ), area: true, value: b.special, onChange: put( 'special' ), placeholder: '2026-12-24 10:00-14:00\n2026-12-25 closed', note: __( 'One day per line.', 'snn' ), wrong: seen && seen.special.length ? sprintf( __( 'Not understood: %s', 'snn' ), seen.special.join( ', ' ) ) : '' } ) ),
			b.kind === 'local' && h( Places, { list: b.places, onChange: put( 'places' ) } ),
			seen && h( 'details', null, h( 'summary', null, __( 'What search engines read', 'snn' ) ), h( 'pre', null, JSON.stringify( seen.data, null, 2 ) ) )
		);
	}

	/* Crawling */

	function Engines( { s, set, saved } ) {
		const [ robots, setRobots ] = useState( '' );
		const [ own, setOwn ] = useState( '' !== s.robots_own );
		const [ maps, setMaps ] = useState( null );
		const [ sent, setSent ] = useState( null );
		useEffect( () => { api( 'robots' ).then( ( r ) => setRobots( r.text ), () => {} ); }, [ saved ] );
		useEffect( () => { api( 'sitemaps' ).then( setMaps, () => {} ); }, [] );
		const connected = D.connect && ( D.connect.google.on || D.connect.bing.on );
		const hand = () => { setSent( 'wait' ); api( 'handin', {} ).then( ( r ) => { setSent( r ); api( 'sitemaps' ).then( setMaps, () => {} ); }, ( e ) => setSent( { google: e.message } ) ); };
		const verify = ( key, label ) => h( Field, { key, label, value: s.verify[ key ], onChange: ( v ) => set( { verify: { ...s.verify, [ key ]: v } } ) } );
		return h( Fragment, null,
			h( Card, { title: __( 'Be found', 'snn' ) },
				h( Toggle, { on: s.sitemap, onChange: ( v ) => set( { sitemap: v } ), label: __( 'Sitemap', 'snn' ), note: __( 'The list of pages for search engines. Hidden pages are left out.', 'snn' ) }, s.sitemap && h( 'a', { href: D.sitemap, target: '_blank', rel: 'noreferrer' }, D.sitemap ) ),
				s.sitemap && connected && h( 'div', { className: 'snn-seo-handin' }, h( Button, { disabled: sent === 'wait', onClick: hand }, sent === 'wait' ? __( 'Working…', 'snn' ) : __( 'Hand in the sitemap', 'snn' ) ),
					sent && sent !== 'wait' && Object.entries( sent ).map( ( [ k, v ] ) => h( 'span', { key: k, role: 'status' }, ( k === 'google' ? 'Google' : 'Bing' ) + ': ' + ( v || __( 'received', 'snn' ) ) ) ),
					! sent && maps && maps.google && h( 'span', { className: 'snn-seo-soft' }, maps.google.error ? maps.google.error : sprintf( __( 'Google read it on %1$s, %2$d errors.', 'snn' ), maps.google.time ? new Date( maps.google.time ).toLocaleDateString() : '–', maps.google.errors ) ) ),
				h( Toggle, { on: s.indexnow, onChange: ( v ) => set( { indexnow: v } ), label: __( 'Report changes at once (IndexNow)', 'snn' ), note: __( 'Sends the address of a changed page to Bing, Yandex and others. Google does not take part.', 'snn' ) } ),
				s.indexnow && maps && maps.log.length > 0 && h( 'details', null, h( 'summary', null, __( 'Last answers', 'snn' ) ), h( 'ul', { className: 'snn-seo-list' }, maps.log.map( ( l, i ) => h( 'li', { key: i }, h( 'span', null, h( 'span', { className: 'snn-seo-dot is-' + ( l.code === 200 || l.code === 202 ? 'ok' : 'fix' ), style: { display: 'inline-block', marginRight: 8 } } ), l.first, l.count > 1 && sprintf( __( ' and %d more', 'snn' ), l.count - 1 ), h( 'em', null, new Date( l.time * 1000 ).toLocaleString() + ' · ' + ( { 200: __( 'accepted', 'snn' ), 202: __( 'accepted, key is being checked', 'snn' ), 403: __( 'the key file could not be read', 'snn' ), 422: __( 'the address does not belong to this website', 'snn' ), 429: __( 'too many at once', 'snn' ), 0: l.note || __( 'not reached', 'snn' ) }[ l.code ] || l.code ) ) ) ) ) ) ) ),
			h( Card, { title: __( 'Prove that the site is yours', 'snn' ), text: __( 'Paste the code or the whole meta tag from the webmaster tools.', 'snn' ) },
				h( 'div', { className: 'snn-seo-two' }, verify( 'google', 'Google Search Console' ), verify( 'bing', 'Bing Webmaster Tools' ), verify( 'pinterest', 'Pinterest' ), verify( 'yandex', 'Yandex' ) ) ),
			h( Card, { title: 'robots.txt' },
				D.folder && h( 'p', { className: 'snn-seo-soft', style: { marginTop: 0 } }, __( 'This site is in a folder. Crawlers read robots.txt only from the main address of the domain, so copy the text there.', 'snn' ) ),
				own ? h( Field, { label: __( 'My own file', 'snn' ), area: true, rows: 10, value: s.robots_own, onChange: ( v ) => set( { robots_own: v } ), note: __( 'Replaces everything, the switches above included.', 'snn' ) } ) : h( 'pre', null, robots ),
				h( 'p', { style: { margin: '10px 0 0' } }, h( Button, { link: true, onClick: () => { set( { robots_own: own ? '' : robots } ); setOwn( ! own ); } }, own ? __( 'Back to the automatic file', 'snn' ) : __( 'Write my own', 'snn' ) ) ) )
		);
	}

	/* AI */

	function Ai( { s, set } ) {
		return h( Fragment, null,
			h( Card, { title: __( 'May AI learn from the site?', 'snn' ) },
				h( Toggle, { on: s.bots_train, onChange: ( v ) => set( { bots_train: v } ), label: __( 'AI models may learn from the site', 'snn' ), note: __( 'Off writes one shared line for all companies that read it, and one for each that does not yet. It also keeps the site out of answers in the Gemini app, because Google uses one switch for both. Google Search does not change.', 'snn' ) } ) ),
			h( Card, { title: __( 'May AI answer with the site?', 'snn' ), text: __( 'Answers name your site and link to it. Off makes you hard to find there.', 'snn' ) },
				h( Toggle, { on: s.bots_search, onChange: ( v ) => set( { bots_search: v } ), label: __( 'ChatGPT, Claude, Perplexity, Mistral, DuckDuckGo and others', 'snn' ), note: __( 'A request to their crawlers. Some still open a page when a person asks for it.', 'snn' ) } ),
				h( Field, { label: __( 'Copilot and Bing', 'snn' ), value: s.bing_answers, onChange: ( v ) => set( { bing_answers: v } ), options: [ [ 'all', __( 'Yes', 'snn' ) ], [ 'own', __( 'Only in Microsoft\'s own products', 'snn' ) ], [ 'no', __( 'No', 'snn' ) ] ], note: __( 'Bing follows this from 1 February 2027. Normal Bing results do not change.', 'snn' ) } ),
				h( 'div', { className: 'snn-seo-field' }, h( 'span', { className: 'snn-seo-label' }, __( 'Google AI Overviews and AI Mode', 'snn' ) ), h( 'span', null, __( 'Only Google can switch this: in Search Console under Settings, Search generative AI.', 'snn' ), ' ', h( 'a', { href: 'https://search.google.com/search-console/settings', target: '_blank', rel: 'noreferrer' }, __( 'Open Search Console', 'snn' ) ) ) ),
				h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'A single part of a page: choose "Do not quote" under Advanced in a Section, Container or Div.', 'snn' ) ) ),
			h( Card, { title: 'llms.txt', text: __( 'A list of your pages for AI tools that look for it. Google Search ignores it.', 'snn' ) },
				h( Toggle, { on: s.llms, onChange: ( v ) => set( { llms: v } ), label: __( 'Offer llms.txt', 'snn' ) }, s.llms && h( 'a', { href: D.llms, target: '_blank', rel: 'noreferrer' }, D.llms ) ),
				! s.llms && D.woo && D.woo.llms && h( Toggle, { on: s.llms_woo, onChange: ( v ) => set( { llms_woo: v } ), label: __( 'Let WooCommerce offer its own', 'snn' ), note: __( 'It tells AI assistants how to read the shop.', 'snn' ) } ),
				s.llms && h( 'details', null, h( 'summary', null, __( 'Write my own llms.txt', 'snn' ) ), h( Field, { label: __( 'Text', 'snn' ), area: true, rows: 8, value: s.llms_own, onChange: ( v ) => set( { llms_own: v } ), note: __( 'Empty: the list is made from your pages.', 'snn' ) } ) ) ),
			h( Card, { title: __( 'AI writing', 'snn' ) },
				! D.aiReady ? h( 'p', { style: { margin: 0 } }, __( 'AI can write titles, descriptions and alt texts.', 'snn' ), ' ', h( 'a', { href: D.aiUrl }, __( 'Switch it on in AI Settings', 'snn' ) ) )
					: h( Fragment, null, h( Toggle, { on: s.ai, onChange: ( v ) => set( { ai: v } ), label: __( 'AI may write titles, descriptions and alt texts', 'snn' ), note: __( 'Always as a suggestion that you save yourself.', 'snn' ) } ),
						s.ai && h( Field, { label: __( 'Notes for the AI', 'snn' ), area: true, value: s.ai_notes, onChange: ( v ) => set( { ai_notes: v } ), placeholder: __( 'For example: we say "du". Mention Berlin when it fits.', 'snn' ) } ) ) ),
			D.woo && D.woo.ai && h( Card, { title: __( 'AI shopping', 'snn' ) }, h( 'p', { style: { margin: 0 } }, __( 'WooCommerce checks how well AI assistants can read your shop.', 'snn' ), ' ', h( 'a', { href: D.woo.ai }, __( 'Open AI tools', 'snn' ) ) ) )
		);
	}

	/* Tools */

	function Tools( { s, set, replace } ) {
		const [ busy, setBusy ] = useState( '' );
		const [ note, setNote ] = useState( null );
		const file = useRef();
		const imports = Object.entries( D.imports );
		const [ plan, setPlan ] = useState( null );
		const look = ( key ) => { setBusy( key ); api( 'import', { source: key, dry: true } ).then( ( r ) => setPlan( { key, ...r } ), ( e ) => setNote( [ 'error', e.message ] ) ).then( () => setBusy( '' ) ); };
		const take = ( key ) => {
			setBusy( key );
			api( 'import', { source: key } ).then( ( r ) => { setNote( [ 'good', sprintf( __( 'Taken over: %1$d pages, %2$d categories or tags, %3$d redirects, %4$d title patterns.', 'snn' ), r.posts, r.terms, r.redirects, r.patterns ) ] ); setPlan( null ); if ( r.settings ) { replace( r.settings ); } }, ( e ) => setNote( [ 'error', e.message ] ) ).then( () => setBusy( '' ) );
		};
		const download = () => {
			const a = document.createElement( 'a' );
			a.href = URL.createObjectURL( new Blob( [ JSON.stringify( s, null, 2 ) ], { type: 'application/json' } ) );
			a.download = 'snn-seo-settings.json';
			a.click();
			URL.revokeObjectURL( a.href );
		};
		const read = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			if ( f ) {
				f.text().then( ( t ) => { const v = JSON.parse( t ); if ( ! v || typeof v !== 'object' || ! v.home_title ) { throw new Error(); } set( v ); setNote( [ 'good', __( 'Read. Look at the tabs, then save.', 'snn' ) ] ); } ).catch( () => setNote( [ 'error', __( 'This is not a file with SEO settings.', 'snn' ) ] ) );
			}
		};
		return h( Fragment, null,
			note && h( Message, { kind: note[ 0 ], onClose: () => setNote( null ) }, note[ 1 ] ),
			h( Card, { title: __( 'From another SEO plugin', 'snn' ), text: imports.length ? __( 'Titles, descriptions, hidden pages and redirects. Values you already have here stay, and the data of the plugin is not touched.', 'snn' ) : __( 'No data of Yoast SEO, Rank Math, SEOPress or All in One SEO was found.', 'snn' ) },
				imports.map( ( [ key, i ] ) => h( 'p', { key, style: { margin: '0 0 8px' } }, h( Button, { disabled: !! busy, onClick: () => look( key ) }, busy === key ? __( 'Working…', 'snn' ) : sprintf( __( 'Look at the data of %1$s (%2$d pages)', 'snn' ), i.name, i.count ) ) ) ),
				plan && h( 'div', { className: 'snn-seo-plan' }, h( 'p', null, sprintf( __( 'This would change %1$d pages, %2$d categories or tags, %3$d title patterns, and add up to %4$d redirects.', 'snn' ), plan.posts, plan.terms, plan.patterns, plan.redirects ) ), plan.sample.length > 0 && h( 'ul', { className: 'snn-seo-list' }, plan.sample.map( ( x, i ) => h( 'li', { key: i }, h( 'span', null, x.value, h( 'em', null, x.page + ' · ' + ( x.field === 'title' ? __( 'Title', 'snn' ) : __( 'Description', 'snn' ) ) ) ) ) ) ), h( 'p', { style: { marginBottom: 0 } }, h( Button, { primary: true, disabled: !! busy || ! ( plan.posts + plan.terms + plan.patterns + plan.redirects ), onClick: () => take( plan.key ) }, __( 'Take over', 'snn' ) ), ' ', h( Button, { onClick: () => setPlan( null ) }, __( 'Cancel', 'snn' ) ) ) ) ),
			h( Card, { title: __( 'Breadcrumbs', 'snn' ), text: __( 'Show them anywhere with the tag {breadcrumbs} in a text block.', 'snn' ) }, h( Field, { label: __( 'Name of the first one', 'snn' ), value: s.breadcrumbs_home, onChange: ( v ) => set( { breadcrumbs_home: v } ), placeholder: __( 'Home', 'snn' ) } ) ),
			h( Card, { title: __( 'Settings', 'snn' ) },
				h( 'div', { className: 'snn-seo-bar', style: { margin: '10px 0 0' } },
					h( Button, { onClick: download }, __( 'Download', 'snn' ) ), h( 'input', { type: 'file', accept: '.json', ref: file, hidden: true, onChange: read } ), h( Button, { onClick: () => file.current.click() }, __( 'Load a file', 'snn' ) ), h( 'span', { className: 'is-wide' } ),
					h( Button, { link: true, onClick: () => api( 'settings', { settings: { enabled: false } } ).then( replace ) }, __( 'Switch SEO off', 'snn' ) ),
					h( Button, { link: true, danger: true, onClick: () => window.confirm( __( 'Reset all SEO settings? Titles and descriptions of single pages stay.', 'snn' ) ) && api( 'reset', {} ).then( replace ) }, __( 'Reset', 'snn' ) ) ) )
		);
	}

	/* The screen */

	function App() {
		const [ saved, setSaved ] = useState( D.settings );
		const [ s, setS ] = useState( D.settings );
		const [ error, setError ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const [ filter, setFilter ] = useState( '' );
		const seo = D.seo && saved.enabled;
		const tabs = [
			seo && [ 'overview', __( 'Overview', 'snn' ) ],
			seo && [ 'results', __( 'Results', 'snn' ) ],
			seo && [ 'pages', __( 'Pages', 'snn' ) ],
			seo && D.admin && [ 'texts', __( 'Titles', 'snn' ) ],
			seo && D.admin && [ 'sharing', __( 'Sharing', 'snn' ) ],
			seo && D.admin && [ 'business', __( 'Business', 'snn' ) ],
			seo && D.admin && [ 'crawling', __( 'Crawling', 'snn' ) ],
			seo && D.admin && [ 'ai', __( 'AI', 'snn' ) ],
			seo && D.admin && [ 'tools', __( 'Tools', 'snn' ) ],
		].filter( Boolean );
		const read = () => window.location.hash.slice( 1 ).replace( /^engines$/, 'crawling' ); // Its name until 23 Dec 2026.
		const [ tab, setTab ] = useState( read );
		useEffect( () => { const f = () => setTab( read() ); window.addEventListener( 'hashchange', f ); return () => window.removeEventListener( 'hashchange', f ); }, [] );
		const bar = useRef();
		const dirty = JSON.stringify( s ) !== JSON.stringify( saved );
		useEffect( () => {
			const f = ( e ) => { if ( dirty ) { e.preventDefault(); e.returnValue = ''; } };
			window.addEventListener( 'beforeunload', f );
			return () => window.removeEventListener( 'beforeunload', f );
		}, [ dirty ] );
		const go = ( to, f ) => { setFilter( f || '' ); window.location.hash = to; setTab( to ); window.scrollTo( 0, 0 ); };
		const replace = ( next ) => { setSaved( next ); setS( next ); };
		const save = ( patch ) => {
			setBusy( true );
			setError( '' );
			return api( 'settings', { settings: { ...s, ...patch } } ).then( replace, ( e ) => setError( e.message ) ).then( () => setBusy( false ) );
		};
		const set = ( patch ) => setS( ( old ) => ( { ...old, ...patch } ) );
		const start = D.seo && ! saved.enabled;
		const now = tabs.find( ( t ) => t[ 0 ] === tab ) ? tab : start ? '' : ( tabs[ 0 ] || [ '' ] )[ 0 ];
		useEffect( () => {
			const el = bar.current && bar.current.querySelector( '[aria-selected="true"]' );
			if ( el ) { bar.current.scrollLeft = el.offsetLeft - ( bar.current.clientWidth - el.offsetWidth ) / 2; }
		}, [ now ] );
		const key = ( e ) => {
			const i = tabs.findIndex( ( t ) => t[ 0 ] === now ) + ( { ArrowRight: 1, ArrowLeft: -1 }[ e.key ] || 0 );
			if ( tabs[ i ] && tabs[ i ][ 0 ] !== now ) { go( tabs[ i ][ 0 ] ); e.currentTarget.children[ i ].focus(); }
		};
		const screens = {
			overview: () => h( Overview, { go } ),
			pages: () => h( Pages, { filter } ),
			texts: () => h( Texts, { s, set } ),
			business: () => h( Business, { s, set } ),
			results: () => h( Results ),
			sharing: () => h( Sharing, { s, set } ),
			crawling: () => h( Engines, { s, set, saved } ),
			ai: () => h( Ai, { s, set } ),
			tools: () => h( Tools, { s, set, replace } ),
		};
		return h( Fragment, null,
			h( 'h1', { className: 'wp-heading-inline' }, __( 'SEO', 'snn' ) ),
			D.other && h( Message, { kind: 'error' }, sprintf( __( '%s is active and prints the same tags, so this part rests. Take over its data under Tools, then deactivate it.', 'snn' ), D.other ) ),
			tabs.length > 1 || ( tabs.length === 1 && start ) ? h( 'div', { className: 'snn-seo-tabs', ref: bar, role: 'tablist', onKeyDown: key }, start && h( 'button', { type: 'button', role: 'tab', 'aria-selected': now === '', onClick: () => go( '' ) }, __( 'Start', 'snn' ) ), tabs.map( ( t ) => h( 'button', { key: t[ 0 ], type: 'button', role: 'tab', 'aria-selected': now === t[ 0 ], tabIndex: now === t[ 0 ] ? 0 : -1, onClick: () => go( t[ 0 ] ) }, t[ 1 ] ) ) ) : null,
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			now === '' && start && h( 'section', { className: 'snn-seo-card snn-seo-start' }, h( 'h2', null, __( 'Help people find this website', 'snn' ) ), h( 'p', null, __( 'Titles, descriptions, a sitemap, share pictures and structured data. It works right away; you can refine everything later.', 'snn' ) ), h( 'p', { style: { marginTop: 24 } }, h( Button, { primary: true, className: 'button button-primary button-hero', disabled: busy, onClick: () => save( { enabled: true } ).then( () => go( 'overview' ) ) }, __( 'Switch SEO on', 'snn' ) ) ) ),
			now !== '' && h( 'div', { key: now, role: 'tabpanel' }, screens[ now ]() ),
			dirty && h( 'div', { className: 'snn-seo-save', role: 'status' }, h( 'span', null, __( 'Not saved yet', 'snn' ) ), h( Button, { disabled: busy, onClick: () => setS( saved ) }, __( 'Discard', 'snn' ) ), h( Button, { primary: true, disabled: busy, onClick: () => save( {} ) }, busy ? __( 'Saving…', 'snn' ) : __( 'Save', 'snn' ) ) )
		);
	}

	const root = document.getElementById( 'snn-seo' );
	if ( root ) {
		wp.element.createRoot( root ).render( h( App ) );
	}
} )( window.wp );

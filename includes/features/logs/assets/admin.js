/**
 * SNN Settings → Activity Logs (window.snnActivity) and → Search Logs (window.snnSearches). Routes: snn/v1/activity and
 * snn/v1/searches.
 */
( function ( wp ) {
	const { createElement: h, Fragment, useState, useEffect, useRef } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const post = ( path, data ) => wp.apiFetch( { path: '/snn/v1/' + path, method: 'POST', data } );
	let uid = 0;
	const useId = () => useState( () => 'snn-log-' + ++uid )[ 0 ];
	const Card = ( { title, text, children, ...rest } ) => h( 'section', { className: 'snn-seo-card', ...rest }, title && h( 'h2', null, title ), text && h( 'p', null, text ), children );
	const Button = ( { primary, link, danger, ...p } ) => h( 'button', { type: 'button', className: ( link ? 'button-link' : 'button' ) + ( primary ? ' button-primary' : '' ) + ( danger ? ' button-link-delete' : '' ), ...p } );
	const Message = ( { kind, children, onClose } ) => h( 'div', { className: 'snn-seo-message is-' + kind, role: kind === 'error' ? 'alert' : 'status' }, h( 'span', null, children ), onClose && h( Button, { link: true, onClick: onClose }, __( 'Close', 'snn' ) ) );
	const Toggle = ( { on, onChange, label, note } ) => h( 'label', { className: 'snn-seo-switch' },
		h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: !! on, onChange: ( e ) => onChange( e.target.checked ) } ),
		h( 'span', null, h( 'b', null, label ), note && h( 'em', null, note ) ) );
	const lang = document.documentElement.lang || undefined;
	const iso = ( d ) => [ d.getFullYear(), String( d.getMonth() + 1 ).padStart( 2, '0' ), String( d.getDate() ).padStart( 2, '0' ) ].join( '-' );
	const ago = ( n ) => { const d = new Date(); d.setDate( d.getDate() - n ); return iso( d ); };
	const dayName = ( d ) => d === ago( 0 ) ? __( 'Today', 'snn' ) : d === ago( 1 ) ? __( 'Yesterday', 'snn' ) : new Date( d + 'T12:00:00' ).toLocaleDateString( lang, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } );
	const shortDay = ( d ) => ! d ? '' : d === ago( 0 ) ? __( 'today', 'snn' ) : new Date( d + 'T12:00:00' ).toLocaleDateString( lang );

	/* Activity */

	function Entry( { e } ) {
		const [ open, setOpen ] = useState( false );
		return h( 'li', { className: e.mark ? 'is-' + e.mark : '' },
			h( 'span', { className: 'snn-log-time' }, e.time ),
			h( 'span', { className: 'snn-log-who' }, e.user || '–' ),
			h( 'span', { className: 'snn-log-what' }, h( 'b', null, e.action ), e.n > 1 && h( 'i', { className: 'snn-seo-chip', title: sprintf( __( '%d times within ten minutes', 'snn' ), e.n ) }, '×' + e.n ), ' ', e.link ? h( 'a', { href: e.link }, e.object || '#' + e.id ) : e.object,
				open && h( 'pre', null, e.details ) ),
			e.details && h( Button, { link: true, 'aria-expanded': open, onClick: () => setOpen( ! open ) }, open ? __( 'Less', 'snn' ) : __( 'Details', 'snn' ) ) );
	}

	function Activity() {
		const [ data, setData ] = useState( window.snnActivity );
		const [ q, setQ ] = useState( { find: '', person: '', kind: '', from: '', to: '' } );
		const [ span, setSpan ] = useState( '' );
		const [ tab, setTab ] = useState( window.location.hash === '#settings' ? 'settings' : 'entries' );
		const [ note, setNote ] = useState( [ '', '' ] );
		const [ busy, setBusy ] = useState( false );
		const turn = useRef( 0 );
		const ask = ( skip ) => {
			const now = ++turn.current;
			setBusy( true );
			return wp.apiFetch( { path: wp.url.addQueryArgs( '/snn/v1/activity', { ...q, skip } ) } ).then( ( d ) => { if ( now === turn.current ) { setData( ( o ) => ( { ...o, all: d.all, entries: skip ? o.entries.concat( d.entries ) : d.entries } ) ); } }, ( e ) => setNote( [ '', e.message ] ) ).then( () => now === turn.current && setBusy( false ) );
		};
		const started = useRef( false );
		useEffect( () => {
			if ( ! started.current ) { started.current = true; return; }
			const wait = setTimeout( () => ask( 0 ), 250 );
			return () => clearTimeout( wait );
		}, [ JSON.stringify( q ) ] );
		const pick = ( v ) => { setSpan( v ); setQ( { ...q, ...( v === 'own' ? { from: ago( 30 ), to: ago( 0 ) } : { from: v === '' ? '' : ago( Number( v ) ), to: v === '1' ? ago( 1 ) : '' } ) } ); };
		const days = [];
		data.entries.forEach( ( e ) => { if ( ! days.length || days[ days.length - 1 ][ 0 ] !== e.day ) { days.push( [ e.day, [] ] ); } days[ days.length - 1 ][ 1 ].push( e ); } );
		const filtered = Object.values( q ).some( Boolean );
		const TABS = [ [ 'entries', __( 'Entries', 'snn' ) ], [ 'settings', __( 'Settings', 'snn' ) ] ];
		const go = ( t ) => { setTab( t ); setNote( [ '', '' ] ); window.history.replaceState( null, '', '#' + t ); };
		return h( Fragment, null,
			h( 'div', { className: 'snn-seo-tabs', role: 'tablist' }, TABS.map( ( t, i ) => h( 'button', { key: t[ 0 ], type: 'button', role: 'tab', 'aria-selected': tab === t[ 0 ], tabIndex: tab === t[ 0 ] ? 0 : -1, onClick: () => go( t[ 0 ] ), onKeyDown: ( e ) => { if ( [ 'ArrowRight', 'ArrowLeft' ].includes( e.key ) ) { e.preventDefault(); go( TABS[ 1 - i ][ 0 ] ); e.currentTarget.parentNode.children[ 1 - i ].focus(); } } }, t[ 1 ] ) ) ),
			note[ 0 ] && h( Message, { kind: 'good', onClose: () => setNote( [ '', '' ] ) }, note[ 0 ] ),
			note[ 1 ] && h( Message, { kind: 'error', onClose: () => setNote( [ '', '' ] ) }, note[ 1 ] ),
			tab === 'settings' ? h( Settings, { data, save: ( v ) => post( 'activity', v ).then( ( d ) => { setData( d ); setNote( [ v.do === 'clear' ? __( 'The log is empty.', 'snn' ) : __( 'Saved.', 'snn' ), '' ] ); }, ( e ) => setNote( [ '', e.message ] ) ) } )
				: h( Fragment, null,
					! data.on && h( Message, { kind: 'error' }, __( 'The log is off. Nothing new is written.', 'snn' ) ),
					h( 'div', { className: 'snn-seo-bar snn-log-filter' },
						h( 'input', { type: 'search', className: 'is-wide', placeholder: __( 'Search', 'snn' ), 'aria-label': __( 'Search', 'snn' ), value: q.find, onChange: ( e ) => setQ( { ...q, find: e.target.value } ) } ),
						h( 'select', { 'aria-label': __( 'Person', 'snn' ), value: q.person, onChange: ( e ) => setQ( { ...q, person: e.target.value } ) }, h( 'option', { value: '' }, __( 'Everybody', 'snn' ) ), data.people.map( ( p ) => h( 'option', { key: p[ 0 ], value: p[ 0 ] }, p[ 1 ] ) ) ),
						h( 'select', { 'aria-label': __( 'Kind', 'snn' ), value: q.kind, onChange: ( e ) => setQ( { ...q, kind: e.target.value } ) }, h( 'option', { value: '' }, __( 'Everything', 'snn' ) ), h( 'option', { value: 'red' }, __( 'Only serious', 'snn' ) ), Object.entries( data.groups ).map( ( [ k, g ] ) => h( 'optgroup', { key: k, label: g.label }, h( 'option', { value: k }, sprintf( __( 'All: %s', 'snn' ), g.label ) ), g.types.filter( ( t ) => t[ 2 ] ).map( ( t ) => h( 'option', { key: t[ 0 ], value: t[ 0 ] }, t[ 1 ] ) ) ) ) ),
						h( 'select', { 'aria-label': __( 'Time', 'snn' ), value: span, onChange: ( e ) => pick( e.target.value ) }, [ [ '', __( 'Any time', 'snn' ) ], [ '0', __( 'Today', 'snn' ) ], [ '1', __( 'Yesterday', 'snn' ) ], [ '7', __( 'Last 7 days', 'snn' ) ], [ '30', __( 'Last 30 days', 'snn' ) ], [ 'own', __( 'From … to …', 'snn' ) ] ].map( ( o ) => h( 'option', { key: o[ 0 ], value: o[ 0 ] }, o[ 1 ] ) ) ),
						span === 'own' && h( Fragment, null, [ 'from', 'to' ].map( ( side ) => h( 'input', { key: side, type: 'date', 'aria-label': side === 'from' ? __( 'From', 'snn' ) : __( 'To', 'snn' ), value: q[ side ], onChange: ( e ) => setQ( { ...q, [ side ]: e.target.value } ) } ) ) ),
						data.all > 0 && h( 'a', { className: 'button', href: wp.url.addQueryArgs( data.csv, q ) }, __( 'Export CSV', 'snn' ) ) ),
					h( 'p', { className: 'snn-seo-soft', role: 'status' }, sprintf( _n( '%s entry', '%s entries', data.all, 'snn' ), data.all.toLocaleString( lang ) ) ),
					data.entries.length ? days.map( ( [ d, list ] ) => h( Fragment, { key: d }, h( 'h2', { className: 'snn-log-day' }, dayName( d ) ), h( 'ul', { className: 'snn-log-list' }, list.map( ( e ) => h( Entry, { key: e.id, e } ) ) ) ) )
						: h( Card, null, h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, filtered ? __( 'Nothing found.', 'snn' ) : __( 'Nothing has been written yet.', 'snn' ) ) ),
					data.all > data.entries.length && h( 'p', null, h( Button, { disabled: busy, onClick: () => ask( data.entries.length ) }, sprintf( __( 'Show more (%s left)', 'snn' ), ( data.all - data.entries.length ).toLocaleString( lang ) ) ) ) ) );
	}

	function Settings( { data, save } ) {
		const all = Object.values( data.groups ).flatMap( ( g ) => g.types );
		const [ on, setOn ] = useState( data.on );
		const [ days, setDays ] = useState( data.days );
		const [ most, setMost ] = useState( data.most );
		const [ types, setTypes ] = useState( () => all.filter( ( t ) => t[ 2 ] ).map( ( t ) => t[ 0 ] ) );
		const a = useId(), b = useId();
		const flip = ( t, yes ) => setTypes( yes ? [ ...types, t ] : types.filter( ( x ) => x !== t ) );
		const good = types.length === data.good.length && data.good.every( ( t ) => types.includes( t ) );
		const spans = [ 7, 30, 90, 180, 365 ];
		return h( Fragment, null,
			h( Card, null, h( Toggle, { on, onChange: setOn, label: __( 'Write down what happens', 'snn' ), note: __( 'Who did what, and when. No IP address and no browser is stored.', 'snn' ) } ),
				h( 'div', { className: 'snn-seo-two', style: { marginTop: 14 } },
					h( 'div', { className: 'snn-seo-field' }, h( 'label', { htmlFor: a }, __( 'Keep entries for', 'snn' ) ), h( 'select', { id: a, value: days, onChange: ( e ) => setDays( Number( e.target.value ) ) }, ( spans.includes( days ) ? spans : [ ...spans, days ].sort( ( x, y ) => x - y ) ).map( ( n ) => h( 'option', { key: n, value: n }, sprintf( _n( '%d day', '%d days', n, 'snn' ), n ) ) ) ) ),
					h( 'div', { className: 'snn-seo-field' }, h( 'label', { htmlFor: b }, __( 'At most', 'snn' ) ), h( 'input', { id: b, type: 'number', min: 10, max: 100000, step: 10, value: most, onChange: ( e ) => setMost( e.target.value ) } ) ) ) ),
			h( Card, { title: __( 'What is written down', 'snn' ), text: __( 'The recommended choice shows after a break-in or a mistake what happened, without too many entries.', 'snn' ) },
				h( 'p', null, h( Button, { disabled: good, onClick: () => setTypes( data.good ) }, good ? __( 'Recommended is chosen', 'snn' ) : __( 'Choose what is recommended', 'snn' ) ) ),
				Object.entries( data.groups ).map( ( [ k, g ] ) => { const n = g.types.filter( ( t ) => types.includes( t[ 0 ] ) ).length; return h( 'details', { key: k, className: 'snn-log-kinds' }, h( 'summary', null, g.label, h( 'span', null, sprintf( __( '%1$d of %2$d', 'snn' ), n, g.types.length ) ) ), h( 'div', null, g.types.map( ( t ) => h( 'label', { key: t[ 0 ], className: t[ 3 ] ? 'is-' + t[ 3 ] : '' }, h( 'input', { type: 'checkbox', checked: types.includes( t[ 0 ] ), onChange: ( e ) => flip( t[ 0 ], e.target.checked ) } ), h( 'span', null, t[ 1 ] ) ) ) ) ); } ) ),
			h( 'div', { className: 'snn-ck-acts snn-log-acts' }, h( Button, { primary: true, onClick: () => save( { do: 'save', on, days, most, types } ) }, __( 'Save', 'snn' ) ),
				h( Button, { link: true, danger: true, onClick: () => window.confirm( __( 'Delete all entries? This cannot be undone.', 'snn' ) ) && save( { do: 'clear' } ) }, __( 'Empty the log', 'snn' ) ) ) );
	}

	/* Searches */

	function Lead( { w, act, close, data } ) {
		const [ to, setTo ] = useState( w.lead );
		const [ pages, setPages ] = useState( [] );
		const [ wrong, setWrong ] = useState( '' );
		const id = useId();
		const box = useRef();
		useEffect( () => { box.current.focus(); }, [] );
		useEffect( () => {
			const word = to.replace( /[\/-]+/g, ' ' ).trim();
			if ( word.length < 2 ) { return; }
			const wait = setTimeout( () => wp.apiFetch( { path: '/wp/v2/search?per_page=8&type=post&search=' + encodeURIComponent( word ) } ).then( ( l ) => setPages( l.map( ( p ) => [ p.url.replace( data.home, '' ), p.title ] ) ), () => {} ), 250 );
			return () => clearTimeout( wait );
		}, [ to ] );
		return h( 'form', { className: 'snn-log-lead', onSubmit: ( e ) => { e.preventDefault(); act( { do: 'lead', word: w.word, to }, close, setWrong ); } },
			h( 'label', { htmlFor: id }, sprintf( __( 'Who searches for “%s” goes straight to', 'snn' ), w.word ) ),
			h( 'div', null, h( 'input', { ref: box, id, type: 'text', list: id + 'l', autoComplete: 'off', placeholder: '/contact/', value: to, onChange: ( e ) => setTo( e.target.value ) } ), h( 'datalist', { id: id + 'l' }, pages.map( ( p ) => h( 'option', { key: p[ 0 ], value: p[ 0 ] }, p[ 1 ] ) ) ),
				h( 'button', { type: 'submit', className: 'button button-primary' }, __( 'Save', 'snn' ) ), h( Button, { link: true, onClick: close }, __( 'Cancel', 'snn' ) ) ),
			wrong && h( 'small', { className: 'is-wrong', role: 'alert' }, wrong ), h( 'small', null, __( 'Empty the field to show the normal results again.', 'snn' ) ) );
	}

	function Searches() {
		const [ data, setData ] = useState( window.snnSearches );
		const [ span, setSpan ] = useState( 'all' );
		const [ find, setFind ] = useState( '' );
		const [ open, setOpen ] = useState( 0 );
		const [ shown, setShown ] = useState( { none: 20, some: 50 } );
		const [ error, setError ] = useState( '' );
		const act = ( body, then, wrong ) => post( 'searches', body ).then( ( d ) => { setData( d ); setError( '' ); if ( then ) { then(); } }, ( e ) => ( wrong || setError )( e.message ) );
		const words = data.words.filter( ( w ) => w[ span ] > 0 && ( ! find || w.word.includes( find.toLowerCase() ) ) ).sort( ( a, b ) => b[ span ] - a[ span ] || ( b.last > a.last ? 1 : -1 ) );
		const none = words.filter( ( w ) => w.found === 0 && ! w.lead ), some = words.filter( ( w ) => w.found !== 0 || w.lead );
		const top = Math.max( 1, ...words.map( ( w ) => w[ span ] ) );
		const row = ( w ) => h( 'li', { key: w.id },
			h( 'span', { className: 'snn-log-word' }, h( 'b', null, w.word ), h( 'i', { 'aria-hidden': true, style: { width: 100 * w[ span ] / top + '%' } } ), h( 'small', null, [ sprintf( _n( 'searched %d time', 'searched %d times', w[ span ], 'snn' ), w[ span ] ), w.last && sprintf( __( 'last %s', 'snn' ), shortDay( w.last ) ), w.lead ? sprintf( __( 'goes to %s', 'snn' ), w.lead ) : w.found > 0 && sprintf( _n( '%d result', '%d results', w.found, 'snn' ), w.found ) ].filter( Boolean ).join( ' · ' ) ) ),
			open !== w.id && h( 'span', { className: 'snn-log-acts' },
				w.found === 0 && ! w.lead && h( 'a', { className: 'button', href: data.make + encodeURIComponent( w.word.charAt( 0 ).toUpperCase() + w.word.slice( 1 ) ) }, __( 'Make a page', 'snn' ) ),
				h( Button, { onClick: () => setOpen( w.id ), 'aria-label': sprintf( __( 'Send “%s” to a page', 'snn' ), w.word ) }, w.lead ? __( 'Change', 'snn' ) : __( 'Send to a page…', 'snn' ) ),
				h( Button, { link: true, onClick: () => act( { do: 'remove', ids: [ w.id ] } ), 'aria-label': sprintf( __( 'Remove “%s”', 'snn' ), w.word ) }, __( 'Remove', 'snn' ) ) ),
			open === w.id && h( Lead, { w, act, data, close: () => setOpen( 0 ) } ) );
		const list = ( all, name ) => h( Fragment, null, h( 'ul', { className: 'snn-log-words' }, all.slice( 0, shown[ name ] ).map( row ) ), all.length > shown[ name ] && h( 'p', null, h( Button, { onClick: () => setShown( { ...shown, [ name ]: shown[ name ] + 50 } ) }, sprintf( __( 'Show more (%s left)', 'snn' ), all.length - shown[ name ] ) ) ) );
		return h( Fragment, null,
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			h( Card, null, h( Toggle, { on: data.on, onChange: ( on ) => { setData( { ...data, on } ); act( { do: 'on', on } ); }, label: __( 'Count searches', 'snn' ), note: __( 'Only the word, how often, and how many results. Nothing about the visitor. Your own searches do not count.', 'snn' ) } ) ),
			data.words.length === 0 ? h( Card, null, h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, data.on ? __( 'Nobody has searched yet.', 'snn' ) : __( 'Switch it on to see what visitors look for.', 'snn' ) ) )
				: h( Fragment, null,
					h( 'div', { className: 'snn-seo-bar' }, h( 'input', { type: 'search', className: 'is-wide', placeholder: __( 'Search in the words', 'snn' ), 'aria-label': __( 'Search in the words', 'snn' ), value: find, onChange: ( e ) => setFind( e.target.value ) } ), h( 'select', { 'aria-label': __( 'Time', 'snn' ), value: span, onChange: ( e ) => setSpan( e.target.value ) }, h( 'option', { value: 'month' }, __( 'This month', 'snn' ) ), h( 'option', { value: 'three' }, __( 'Last three months', 'snn' ) ), h( 'option', { value: 'all' }, __( 'All', 'snn' ) ) ) ),
					h( Card, { title: sprintf( __( 'Searched, but nothing found (%d)', 'snn' ), none.length ), text: __( 'What visitors miss. Write a page about it, or send them to the one that fits.', 'snn' ) }, none.length ? list( none, 'none' ) : h( 'p', { className: 'snn-log-ok' }, __( 'Every search had a result.', 'snn' ) ) ),
					h( Card, { title: sprintf( __( 'What visitors look for (%d)', 'snn' ), some.length ) }, some.length ? list( some, 'some' ) : h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'Nothing found.', 'snn' ) ) ),
					h( 'p', null, h( Button, { link: true, danger: true, onClick: () => window.confirm( __( 'Delete all words and their numbers? This cannot be undone.', 'snn' ) ) && act( { do: 'clear' } ) }, __( 'Empty the list', 'snn' ) ) ) ) );
	}

	[ [ 'snn-activity', Activity ], [ 'snn-searches', Searches ] ].forEach( ( [ id, Part ] ) => { const root = document.getElementById( id ); if ( root ) { wp.element.createRoot( root ).render( h( Part ) ); } } );
} )( window.wp );

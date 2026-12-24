/**
 * SNN Settings → Redirects. Three tabs: Not found, Redirects, Settings. Everything acts at once.
 * Route: snn/v1/redirects (admin.php). Whether an address works is asked from here with HEAD, so the real website answers.
 */
( function ( wp ) {
	const { createElement: h, Fragment, useState, useEffect, useRef } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const api = ( data ) => wp.apiFetch( { path: '/snn/v1/redirects', method: data ? 'POST' : 'GET', data } );
	const PART = 50; // rows shown at once
	let uid = 0;
	const useId = () => useState( () => 'snn-redirects-' + ++uid )[ 0 ];

	const Card = ( { title, text, children } ) => h( 'section', { className: 'snn-seo-card' }, title && h( 'h2', null, title ), text && h( 'p', null, text ), children );
	const Button = ( { primary, link, danger, ...p } ) => h( 'button', { type: 'button', className: ( link ? 'button-link' : 'button' ) + ( primary ? ' button-primary' : '' ) + ( danger ? ' button-link-delete' : '' ), ...p } );
	const Message = ( { kind, children, onClose } ) => h( 'div', { className: 'snn-seo-message is-' + kind, role: 'error' === kind ? 'alert' : 'status' }, h( 'span', null, children ), onClose && h( Button, { link: true, onClick: onClose }, __( 'Close', 'snn' ) ) );
	const Toggle = ( { on, onChange, label, note } ) => h( 'label', { className: 'snn-seo-switch' },
		h( 'input', { type: 'checkbox', className: 'snn-seo-toggle', checked: !! on, onChange: ( e ) => onChange( e.target.checked ) } ),
		h( 'span', null, h( 'b', null, label ), note && h( 'em', null, note ) ) );

	const CODES = [ [ 301, __( 'Moved for good (301)', 'snn' ) ], [ 302, __( 'For now (302)', 'snn' ) ], [ 307, __( 'For now, strict (307)', 'snn' ) ], [ 410, __( 'Gone (410)', 'snn' ) ] ];

	/* Does an address of this website answer? Asked once per address, four at a time. */

	let home = '';
	const answers = {};
	const queue = [];
	let running = 0;
	function next() {
		if ( running >= 4 || ! queue.length ) {
			return;
		}
		const [ path, done ] = queue.shift();
		running++;
		fetch( home + path, { method: 'HEAD', credentials: 'omit', cache: 'no-store', referrerPolicy: 'same-origin' } ).then( ( r ) => r.status, () => 0 ).then( ( status ) => { running--; done( status ); next(); } );
		next();
	}
	const ask = ( path ) => answers[ path ] || ( answers[ path ] = new Promise( ( done ) => { queue.push( [ path, done ] ); next(); } ) );
	const inside = ( to ) => to.indexOf( home + '/' ) === 0 ? to.slice( home.length ) : ( /^\/(?!\/)/.test( to ) ? to : '' );
	const checkable = ( to ) => inside( to ) && ! /\/\*$|\$\d/.test( to );

	function csvRows( text ) {
		const t = text.replace( /^\uFEFF/, '' ).trim();
		if ( t[ 0 ] === '[' ) {
			return JSON.parse( t ).map( ( r ) => ( { from: r.from, to: r.to, code: r.code || 301 } ) );
		}
		return t.split( /\r?\n/ ).map( ( line ) => {
			const cells = ( line.match( /("([^"]|"")*"|[^,;\t]*)([,;\t]|$)/g ) || [] ).map( ( c ) => c.replace( /[,;\t]$/, '' ).trim().replace( /^"|"$/g, '' ).replace( /""/g, '"' ) );
			return { from: cells[ 0 ], to: cells[ 1 ], code: parseInt( cells[ 2 ], 10 ) || 301 };
		} ).filter( ( r ) => r.from && ! /^(from|source|old)/i.test( r.from ) );
	}

	const day = ( d ) => {
		if ( ! d ) {
			return '';
		}
		const now = new Date();
		const today = [ now.getFullYear(), String( now.getMonth() + 1 ).padStart( 2, '0' ), String( now.getDate() ).padStart( 2, '0' ) ].join( '-' );
		return d === today ? __( 'today', 'snn' ) : new Date( d + 'T12:00:00' ).toLocaleDateString( document.documentElement.lang || undefined );
	};
	const host = ( url ) => { try { return new URL( url ).host.replace( /^www\./, '' ); } catch ( e ) { return url; } };

	/** The new address, with the pages of the website to choose from while typing. */
	function Target( { value, onChange, ...rest } ) {
		const id = useId();
		const [ pages, setPages ] = useState( [] );
		useEffect( () => {
			const word = value.replace( /[\/-]+/g, ' ' ).trim();
			if ( word.length < 2 || /^https?:/i.test( value ) ) {
				return;
			}
			const wait = setTimeout( () => wp.apiFetch( { path: '/wp/v2/search?per_page=8&type=post&search=' + encodeURIComponent( word ) } ).then( ( list ) => setPages( list.map( ( p ) => [ inside( p.url ) || p.url, p.title ] ) ), () => {} ), 250 );
			return () => clearTimeout( wait );
		}, [ value ] );
		return h( Fragment, null,
			h( 'input', { type: 'text', value, list: id, autoComplete: 'off', placeholder: '/new-page/', onChange: ( e ) => onChange( e.target.value ), ...rest } ),
			h( 'datalist', { id }, pages.map( ( p ) => h( 'option', { key: p[ 0 ], value: p[ 0 ] }, p[ 1 ] ) ) ) );
	}

	/** Adds or changes one redirect. A target that does not exist is pointed out before it is saved. */
	function Form( { rule, fixed, act, busy, onDone, onCancel } ) {
		const id = useId();
		const [ form, setForm ] = useState( { id: 0, from: '', to: '', code: 301, ...rule } );
		const [ wrong, setWrong ] = useState( '' );
		const [ missing, setMissing ] = useState( false );
		const [ checking, setChecking ] = useState( false );
		const box = useRef();
		useEffect( () => { const el = box.current.querySelector( fixed ? 'input:not([readonly])' : 'input' ); if ( rule && el ) { el.focus(); } }, [] );
		const set = ( patch ) => { setForm( { ...form, ...patch } ); setMissing( false ); };
		const save = async ( e, anyway ) => {
			if ( e ) {
				e.preventDefault();
			}
			setWrong( '' );
			if ( ! anyway && form.code !== 410 && checkable( form.to ) ) {
				setChecking( true );
				delete answers[ inside( form.to ) ];
				const status = await ask( inside( form.to ) );
				setChecking( false );
				if ( status === 404 || status === 410 ) {
					setMissing( true );
					return;
				}
			}
			act( { do: 'save', id: form.id, from: form.from, to: form.to, code: form.code }, ( d ) => {
				if ( ! form.id ) {
					setForm( { id: 0, from: '', to: '', code: 301 } );
				}
				setMissing( false );
				onDone( d.straight ? sprintf( __( 'Redirect saved. The new address was a redirect itself, so visitors go straight to %s.', 'snn' ), d.straight ) : __( 'Redirect saved.', 'snn' ) );
			}, setWrong );
		};
		return h( 'form', { onSubmit: save, ref: box, noValidate: true },
			h( 'div', { className: 'snn-seo-new' },
				h( 'div', { className: 'snn-seo-field' }, h( 'label', { htmlFor: id + 'f' }, __( 'Old address', 'snn' ) ), h( 'input', { id: id + 'f', type: 'text', value: form.from, readOnly: !! fixed, placeholder: '/old-page/', onChange: ( e ) => set( { from: e.target.value } ) } ) ),
				h( 'div', { className: 'snn-seo-field' }, h( 'label', { htmlFor: id + 't' }, __( 'New address', 'snn' ) ), form.code === 410 ? h( 'input', { id: id + 't', type: 'text', disabled: true, value: __( 'none, the page is gone', 'snn' ) } ) : h( Target, { id: id + 't', value: form.to, onChange: ( to ) => set( { to } ) } ) ),
				h( 'div', { className: 'snn-seo-field' }, h( 'label', { htmlFor: id + 'k' }, __( 'Kind', 'snn' ) ), h( 'select', { id: id + 'k', value: form.code, onChange: ( e ) => set( { code: parseInt( e.target.value, 10 ) } ) }, CODES.map( ( c ) => h( 'option', { key: c[ 0 ], value: c[ 0 ] }, c[ 1 ] ) ) ) ) ),
			wrong && h( Message, { kind: 'error' }, wrong ),
			missing && h( Message, { kind: 'error' }, sprintf( __( 'There is no page at %s. Choose another address, or save it anyway.', 'snn' ), form.to ) ),
			h( 'div', { className: 'snn-r-formacts' },
				h( 'button', { type: 'submit', className: 'button button-primary', disabled: busy || checking }, form.id ? __( 'Save', 'snn' ) : __( 'Add redirect', 'snn' ) ),
				missing && h( Button, { disabled: busy, onClick: () => save( null, true ) }, __( 'Save anyway', 'snn' ) ),
				onCancel && h( Button, { link: true, onClick: onCancel }, __( 'Cancel', 'snn' ) ) ) );
	}

	const More = ( { all, shown, onClick } ) => all > shown ? h( 'p', { className: 'snn-r-more' }, h( Button, { onClick }, sprintf( __( 'Show more (%d left)', 'snn' ), all - shown ) ) ) : null;

	/* Not found */

	function Missing( { data, act, busy, say } ) {
		const [ open, setOpen ] = useState( '' );
		const [ picked, setPicked ] = useState( [] );
		const [ to, setTo ] = useState( '' );
		const [ shown, setShown ] = useState( {} );
		const list = data.missing;
		// An address that answers again leaves the list by itself.
		useEffect( () => {
			let here = true;
			Promise.all( list.slice( 0, 100 ).map( ( m ) => ask( m.path ).then( ( s ) => s >= 200 && s < 300 ? m.path : '' ) ) ).then( ( found ) => {
				const paths = found.filter( Boolean );
				if ( here && paths.length ) {
					act( { do: 'forget', paths }, () => say( sprintf( _n( '%d address works again and was taken off the list.', '%d addresses work again and were taken off the list.', paths.length, 'snn' ), paths.length ) ) );
				}
			} );
			return () => { here = false; };
		}, [] );
		if ( ! list.length ) {
			return h( Card, null, h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, data.settings.count ? __( 'Nobody asked for an address that does not exist.', 'snn' ) : __( 'Counting is off. You can switch it on under Settings.', 'snn' ) ) );
		}
		const chosen = list.filter( ( m ) => picked.includes( m.path ) );
		const hinted = chosen.filter( ( m ) => m.suggest );
		const many = ( rows ) => act( { do: 'import', rows }, ( d ) => {
			setPicked( [] );
			setTo( '' );
			say( sprintf( _n( '%d redirect added.', '%d redirects added.', d.added, 'snn' ), d.added ), d.errors.join( ' · ' ) );
		} );
		const ignore = ( paths ) => act( { do: 'ignore', paths }, () => { setPicked( [] ); say( sprintf( _n( '%d address will not be listed again. You find it under Settings.', '%d addresses will not be listed again. You find them under Settings.', paths.length, 'snn' ), paths.length ) ); } );
		const visits = ( m ) => [
			m.hits > 0 && sprintf( _n( '%d visit', '%d visits', m.hits, 'snn' ), m.hits ),
			m.bots > 0 && sprintf( _n( '%d by robots', '%d by robots', m.bots, 'snn' ), m.bots ),
			day( m.last ),
		];
		const row = ( m ) => h( 'li', { key: m.path, className: 'snn-r-row' },
			h( 'input', { type: 'checkbox', checked: picked.includes( m.path ), 'aria-label': sprintf( __( 'Select %s', 'snn' ), m.path ), onChange: ( e ) => setPicked( e.target.checked ? [ ...picked, m.path ] : picked.filter( ( p ) => p !== m.path ) ) } ),
			h( 'div', { className: 'snn-r-main' }, h( 'b', null, m.path ), h( 'small', null, [
				m.source ? sprintf( __( 'Link on “%s”', 'snn' ), m.source.title ) : ( m.referrer ? sprintf( __( 'From %s', 'snn' ), host( m.referrer ) ) : '' ),
				...visits( m ),
				m.suggest && sprintf( __( 'probably %s', 'snn' ), m.suggest ),
			].filter( Boolean ).join( ' · ' ) ) ),
			open !== m.path && h( 'div', { className: 'snn-r-acts' },
				m.source && m.source.edit && h( 'a', { className: 'button button-primary', href: m.source.edit, target: '_blank', rel: 'noopener' }, __( 'Edit page', 'snn' ) ),
				m.source && ! m.source.edit && h( 'a', { className: 'button', href: m.source.url, target: '_blank', rel: 'noopener' }, __( 'View page', 'snn' ) ),
				! m.source && m.suggest && h( Button, { primary: true, disabled: busy, onClick: () => act( { do: 'save', from: m.path, to: m.suggest, code: 301 }, () => say( sprintf( __( '%1$s now leads to %2$s.', 'snn' ), m.path, m.suggest ) ) ) }, sprintf( __( 'Redirect to %s', 'snn' ), m.suggest ) ),
				h( Button, { disabled: busy, onClick: () => setOpen( m.path ), 'aria-label': sprintf( __( 'Redirect %s', 'snn' ), m.path ) }, ! m.source && m.suggest ? __( 'Other…', 'snn' ) : __( 'Redirect…', 'snn' ) ),
				h( Button, { link: true, disabled: busy, onClick: () => ignore( [ m.path ] ), 'aria-label': sprintf( __( 'Ignore %s', 'snn' ), m.path ) }, __( 'Ignore', 'snn' ) ) ),
			open === m.path && h( 'div', { className: 'snn-r-form' }, h( Form, { rule: { from: m.path, to: m.suggest }, fixed: true, act, busy, onDone: ( t ) => { setOpen( '' ); say( t ); }, onCancel: () => setOpen( '' ) } ) ) );
		const group = ( name ) => {
			const rows = list.filter( ( m ) => m.group === name );
			const upTo = shown[ name ] || PART;
			return [ rows, h( Fragment, null, h( 'ul', { className: 'snn-r-list' }, rows.slice( 0, upTo ).map( row ) ), h( More, { all: rows.length, shown: upTo, onClick: () => setShown( { ...shown, [ name ]: upTo + PART } ) } ) ) ];
		};
		const [ own, ownList ] = group( 'own' );
		const [ people, peopleList ] = group( 'people' );
		const [ bots, botsList ] = group( 'bots' );
		return h( Fragment, null,
			chosen.length > 0 && h( 'div', { className: 'snn-r-pick', role: 'group', 'aria-label': __( 'Selected addresses', 'snn' ) },
				h( 'span', null, sprintf( _n( '%d selected', '%d selected', chosen.length, 'snn' ), chosen.length ) ),
				hinted.length > 0 && h( Button, { primary: true, disabled: busy, onClick: () => many( hinted.map( ( m ) => ( { from: m.path, to: m.suggest } ) ) ) }, sprintf( _n( 'Use the suggestion (%d)', 'Use the suggestions (%d)', hinted.length, 'snn' ), hinted.length ) ),
				h( Target, { value: to, onChange: setTo, 'aria-label': __( 'New address for all selected', 'snn' ) } ),
				h( Button, { disabled: busy || ! to.trim(), onClick: () => many( chosen.map( ( m ) => ( { from: m.path, to } ) ) ) }, __( 'Redirect all', 'snn' ) ),
				h( Button, { disabled: busy, onClick: () => ignore( chosen.map( ( m ) => m.path ) ) }, __( 'Ignore', 'snn' ) ),
				h( Button, { link: true, onClick: () => setPicked( [] ) }, __( 'Cancel', 'snn' ) ) ),
			own.length > 0 && h( Card, { title: __( 'Links on your own website', 'snn' ), text: __( 'Repair the link on the page itself, then no redirect is needed.', 'snn' ) }, ownList ),
			h( Card, { title: __( 'Visitors from outside', 'snn' ) }, people.length ? peopleList : h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, __( 'None.', 'snn' ) ) ),
			bots.length > 0 && h( 'details', { className: 'snn-seo-card' }, h( 'summary', null, sprintf( __( 'Robots and files (%d)', 'snn' ), bots.length ) ), h( 'p', { className: 'snn-seo-soft' }, __( 'Asked for by search engines and browsers. In most cases there is nothing to do.', 'snn' ) ), botsList ) );
	}

	/* Redirects */

	function Status( { rule } ) {
		const [ state, setState ] = useState( null );
		const to = rule.to;
		const ends = rule.chain;
		useEffect( () => {
			let here = true;
			setState( null );
			if ( rule.code !== 410 && ! ends && checkable( to ) ) {
				ask( inside( to ) ).then( ( s ) => here && setState( s ) );
			}
			return () => { here = false; };
		}, [ to, rule.code, ends && ends[ 0 ] ] );
		const used = rule.hits ? sprintf( _n( 'used %d time', 'used %d times', rule.hits, 'snn' ), rule.hits ) + ( rule.last ? ', ' + sprintf( __( 'last %s', 'snn' ), day( rule.last ) ) : '' ) : __( 'not used yet', 'snn' );
		let text = '';
		let kind = '';
		if ( rule.code === 410 ) {
			text = __( 'Gone (410)', 'snn' );
		} else if ( ends ) {
			kind = 'is-bad';
			text = ends[ 0 ] === '' ? sprintf( __( '%s is gone', 'snn' ), to ) : sprintf( _n( 'One detour: %1$s leads on to %2$s', 'Detours: %1$s leads on to %2$s', ends[ 1 ], 'snn' ), to, ends[ 0 ] );
		} else if ( ! inside( to ) ) {
			text = __( 'Another website, not checked', 'snn' );
		} else if ( ! checkable( to ) ) {
			text = __( 'Many addresses, not checked', 'snn' );
		} else if ( state === null ) {
			text = __( 'Checking…', 'snn' );
		} else if ( state === 404 || state === 410 ) {
			kind = 'is-bad';
			text = __( 'The new address does not exist', 'snn' );
		} else if ( state >= 200 && state < 400 ) {
			kind = 'is-good';
			text = __( 'Works', 'snn' );
		} else {
			kind = state ? 'is-bad' : '';
			text = state ? sprintf( __( 'The new address answers with error %d', 'snn' ), state ) : __( 'Could not be checked', 'snn' );
		}
		return h( 'small', { className: kind }, text + ( rule.code === 302 || rule.code === 307 ? ' · ' + __( 'for now', 'snn' ) : '' ) + ' · ' + used );
	}

	function Rules( { data, act, busy, say } ) {
		const [ open, setOpen ] = useState( 0 );
		const [ find, setFind ] = useState( '' );
		const [ picked, setPicked ] = useState( [] );
		const [ shown, setShown ] = useState( PART );
		const [ step, setStep ] = useState( '' );
		const [ test, setTest ] = useState( '' );
		const [ answer, setAnswer ] = useState( null );
		const file = useRef();
		const last = useRef( 0 ); // a slow answer never replaces a newer question
		const read = ( e ) => {
			const f = e.target.files[ 0 ];
			e.target.value = '';
			if ( f ) {
				f.text().then( async ( t ) => {
					let rows;
					try { rows = csvRows( t ); } catch ( x ) { say( '', __( 'This file cannot be read.', 'snn' ) ); return; }
					if ( ! rows.length ) { say( '', __( 'No redirects were found in this file. Columns: from, to, code.', 'snn' ) ); return; }
					let added = 0;
					let errors = [];
					for ( let i = 0; i < rows.length; i += 100 ) {
						setStep( sprintf( __( 'Importing %1$d of %2$d…', 'snn' ), i, rows.length ) );
						let ok = false;
						await act( { do: 'import', rows: rows.slice( i, i + 100 ), more: i + 100 < rows.length }, ( d ) => { ok = true; added += d.added; errors = errors.concat( d.errors ); } );
						if ( ! ok ) { break; }
					}
					setStep( '' );
					say( sprintf( _n( '%d redirect added.', '%d redirects added.', added, 'snn' ), added ), errors.length ? sprintf( _n( '%d line was left out:', '%d lines were left out:', errors.length, 'snn' ), errors.length ) + ' ' + errors.slice( 0, 10 ).join( ' · ' ) + ( errors.length > 10 ? ' …' : '' ) : '' );
				} );
			}
		};
		const download = () => {
			const cell = ( v ) => '"' + String( v ).replace( /"/g, '""' ) + '"';
			const a = document.createElement( 'a' );
			a.href = URL.createObjectURL( new Blob( [ 'from,to,code\n' + data.rules.map( ( r ) => [ r.from, r.to, r.code ].map( cell ).join( ',' ) ).join( '\n' ) ], { type: 'text/csv' } ) );
			a.download = 'redirects.csv';
			a.click();
			URL.revokeObjectURL( a.href );
		};
		const tryIt = async ( e ) => {
			e.preventDefault();
			const address = test.trim();
			if ( ! address ) {
				return;
			}
			const turn = ++last.current;
			const d = await api( { do: 'trace', address } ).catch( ( x ) => ( { error: x.message } ) );
			const path = inside( address ) || '/' + address.replace( /^\/+/, '' );
			let text = '';
			if ( d.error ) {
				text = d.error;
			} else if ( d.elsewhere ) {
				text = __( 'This address belongs to another website.', 'snn' );
			} else if ( ! d.rule ) {
				delete answers[ path ];
				const status = await ask( path );
				text = status === 404 ? __( 'No redirect answers, and there is no page: visitors see the “not found” page.', 'snn' ) : __( 'No redirect is needed: the page exists.', 'snn' );
			} else if ( d.rule.code === 410 ) {
				text = sprintf( __( 'The rule %s says: gone (410).', 'snn' ), d.rule.from );
			} else {
				text = d.to === '' ? sprintf( __( 'The rule %s answers, but its new address is gone.', 'snn' ), d.rule.from ) : sprintf( __( 'The rule %1$s sends visitors to %2$s.', 'snn' ), d.rule.from, d.to );
			}
			if ( turn === last.current ) {
				setAnswer( text );
			}
		};
		const rules = data.rules.filter( ( r ) => ! find || ( r.from + ' ' + r.to ).toLowerCase().includes( find.toLowerCase() ) );
		const long = data.rules.filter( ( r ) => r.chain && r.chain[ 0 ] !== '' ).map( ( r ) => r.id );
		return h( Fragment, null,
			h( Card, { title: __( 'New redirect', 'snn' ) }, h( Form, { act, busy, onDone: say } ),
				h( 'p', { className: 'snn-seo-soft', style: { margin: '14px 0 0' } }, __( '/old/* moves everything below /old/. An address that starts with ~ is a pattern, for example ~^/news/(\\d+) to /blog/$1.', 'snn' ) ) ),
			picked.length > 0 && h( 'div', { className: 'snn-r-pick', role: 'group', 'aria-label': __( 'Selected redirects', 'snn' ) },
				h( 'span', null, sprintf( _n( '%d selected', '%d selected', picked.length, 'snn' ), picked.length ) ),
				h( Button, { danger: true, disabled: busy, onClick: () => window.confirm( sprintf( _n( 'Delete %d redirect?', 'Delete %d redirects?', picked.length, 'snn' ), picked.length ) ) && act( { do: 'delete', ids: picked }, () => setPicked( [] ) ) }, __( 'Delete', 'snn' ) ),
				h( Button, { link: true, onClick: () => setPicked( [] ) }, __( 'Cancel', 'snn' ) ) ),
			h( Card, { title: sprintf( __( 'Redirects (%d)', 'snn' ), data.rules.length ) },
				h( 'div', { className: 'snn-seo-bar', style: { marginTop: 10 } },
					h( 'input', { type: 'search', className: 'is-wide', placeholder: __( 'Search', 'snn' ), 'aria-label': __( 'Search', 'snn' ), value: find, onChange: ( e ) => { setFind( e.target.value ); setShown( PART ); } } ),
					long.length > 1 && h( Button, { disabled: busy, onClick: () => act( { do: 'shorten', ids: long }, ( d ) => say( sprintf( _n( '%d redirect now leads straight to its page.', '%d redirects now lead straight to their pages.', d.shortened, 'snn' ), d.shortened ) ) ) }, sprintf( __( 'Remove all detours (%d)', 'snn' ), long.length ) ),
					h( 'input', { type: 'file', accept: '.csv,.txt,.json', ref: file, hidden: true, onChange: read } ),
					h( Button, { disabled: busy || !! step, onClick: () => file.current.click(), title: __( 'Columns: from, to, code', 'snn' ) }, step || __( 'Import CSV', 'snn' ) ),
					data.rules.length > 0 && h( Button, { onClick: download }, __( 'Export CSV', 'snn' ) ) ),
				rules.length === 0 ? h( 'p', { className: 'snn-seo-soft', style: { margin: 0 } }, find ? __( 'Nothing found.', 'snn' ) : __( 'No redirects yet.', 'snn' ) )
					: h( 'ul', { className: 'snn-r-list' }, rules.slice( 0, shown ).map( ( r ) => h( 'li', { key: r.id, className: 'snn-r-row' },
						h( 'input', { type: 'checkbox', checked: picked.includes( r.id ), 'aria-label': sprintf( __( 'Select %s', 'snn' ), r.from ), onChange: ( e ) => setPicked( e.target.checked ? [ ...picked, r.id ] : picked.filter( ( p ) => p !== r.id ) ) } ),
						h( 'div', { className: 'snn-r-main' }, h( 'b', null, r.from ), r.code !== 410 && ' → ' + r.to, h( Status, { rule: r } ) ),
						open !== r.id && h( 'div', { className: 'snn-r-acts' },
							r.chain && r.chain[ 0 ] !== '' && h( Button, { primary: true, disabled: busy, onClick: () => act( { do: 'shorten', ids: [ r.id ] }, () => say( sprintf( __( '%1$s now leads straight to %2$s.', 'snn' ), r.from, r.chain[ 0 ] ) ) ) }, __( 'Remove detour', 'snn' ) ),
							h( Button, { disabled: busy, onClick: () => setOpen( r.id ), 'aria-label': sprintf( __( 'Edit %s', 'snn' ), r.from ) }, __( 'Edit', 'snn' ) ),
							h( Button, { link: true, danger: true, disabled: busy, 'aria-label': sprintf( __( 'Delete %s', 'snn' ), r.from ), onClick: () => window.confirm( sprintf( __( 'Delete the redirect for %s?', 'snn' ), r.from ) ) && act( { do: 'delete', ids: [ r.id ] } ) }, __( 'Delete', 'snn' ) ) ),
						open === r.id && h( 'div', { className: 'snn-r-form' }, h( Form, { rule: { id: r.id, from: r.from, to: r.to, code: r.code }, act, busy, onDone: ( t ) => { setOpen( 0 ); say( t ); }, onCancel: () => setOpen( 0 ) } ) ) ) ) ),
				h( More, { all: rules.length, shown, onClick: () => setShown( shown + PART ) } ) ),
			h( Card, { title: __( 'Try an address', 'snn' ), text: __( 'Shows which rule answers and where visitors arrive.', 'snn' ) },
				h( 'form', { className: 'snn-r-try', onSubmit: tryIt }, h( 'input', { type: 'text', value: test, placeholder: '/old-page/', 'aria-label': __( 'Address to try', 'snn' ), onChange: ( e ) => { last.current++; setTest( e.target.value ); setAnswer( null ); } } ), h( 'button', { type: 'submit', className: 'button' }, __( 'Try', 'snn' ) ) ),
				answer && h( 'p', { className: 'snn-r-answer', role: 'status' }, answer ) ) );
	}

	/* Settings */

	function Settings( { data, act, busy } ) {
		const set = ( settings ) => act( { do: 'settings', settings } );
		const s = data.settings;
		return h( Fragment, null,
			h( Card, null,
				h( Toggle, { on: s.auto, onChange: ( auto ) => set( { auto } ), label: __( 'Redirect the old address when a page gets a new one', 'snn' ) } ),
				h( Toggle, { on: s.count, onChange: ( count ) => set( { count } ), label: __( 'Count addresses that are not found', 'snn' ), note: __( 'Only counts. No IP address and no browser is stored. The 300 addresses asked for last are kept.', 'snn' ) } ),
				h( Toggle, { on: s.mail, onChange: ( mail ) => set( { mail } ), label: __( 'Weekly mail', 'snn' ), note: sprintf( __( 'To %s, only when people missed an address more than 10 times.', 'snn' ), data.mail ) } ) ),
			data.edit404 && h( Card, { title: __( '404 page', 'snn' ), text: __( 'What visitors see when an address does not exist. Every text can be changed in the Site Editor.', 'snn' ) }, h( 'div', { className: 'snn-r-acts' }, h( 'a', { className: 'button', href: data.edit404 }, __( 'Edit page', 'snn' ) ), h( 'a', { href: home + '/this-page-does-not-exist/?preview=1', target: '_blank', rel: 'noopener' }, __( 'View', 'snn' ) ) ) ),
			h( Card, { title: sprintf( __( 'Ignored addresses (%d)', 'snn' ), data.ignored.length ), text: __( 'These are not counted and not listed.', 'snn' ) },
				data.ignored.length > 0 && h( 'ul', { className: 'snn-r-list' }, data.ignored.map( ( p ) => h( 'li', { key: p, className: 'snn-r-row' }, h( 'div', { className: 'snn-r-main' }, p ), h( 'div', { className: 'snn-r-acts' }, h( Button, { disabled: busy, onClick: () => act( { do: 'unignore', path: p } ), 'aria-label': sprintf( __( 'Count %s again', 'snn' ), p ) }, __( 'Count again', 'snn' ) ) ) ) ) ) ),
			data.missing.length > 0 && h( 'p', null, h( Button, { link: true, danger: true, disabled: busy, onClick: () => window.confirm( __( 'Empty the list of addresses that were not found?', 'snn' ) ) && act( { do: 'clear' } ) }, __( 'Empty the “Not found” list', 'snn' ) ) ) );
	}

	function Redirects() {
		const [ data, setData ] = useState( null );
		const [ tab, setTab ] = useState( () => ( { '#redirects': 'rules', '#settings': 'settings' }[ window.location.hash ] || 'missing' ) );
		const [ error, setError ] = useState( '' );
		const [ note, setNote ] = useState( '' );
		const [ busy, setBusy ] = useState( false );
		const take = ( d ) => { home = d.home; setData( d ); };
		useEffect( () => { api().then( take, ( e ) => setError( e.message ) ); }, [] );
		const say = ( good, bad ) => { setNote( good || '' ); setError( bad || '' ); };
		/** Sends one action. wrong: who shows the error, else the top of the page. */
		const act = ( body, then, wrong ) => {
			setBusy( true );
			say();
			return api( body ).then( ( d ) => { if ( d.rules ) { take( d ); } if ( then ) { then( d ); } }, ( e ) => ( wrong || setError )( e.message ) ).then( () => setBusy( false ) );
		};
		if ( ! data ) {
			return error ? h( Message, { kind: 'error' }, error ) : h( 'p', { className: 'snn-seo-soft' }, __( 'Loading…', 'snn' ) );
		}
		const todo = data.missing.filter( ( m ) => m.group !== 'bots' ).length;
		const tabs = [ [ 'missing', sprintf( __( 'Not found (%d)', 'snn' ), todo ), Missing, '#not-found' ], [ 'rules', sprintf( __( 'Redirects (%d)', 'snn' ), data.rules.length ), Rules, '#redirects' ], [ 'settings', __( 'Settings', 'snn' ), Settings, '#settings' ] ];
		const go = ( t ) => { setTab( t[ 0 ] ); say(); window.history.replaceState( null, '', t[ 3 ] ); };
		const keys = ( e, i ) => {
			const to = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[ e.key ];
			if ( to !== undefined ) {
				e.preventDefault();
				const t = ( to + tabs.length ) % tabs.length;
				go( tabs[ t ] );
				e.currentTarget.parentNode.children[ t ].focus();
			}
		};
		const Now = tabs.find( ( t ) => t[ 0 ] === tab )[ 2 ];
		return h( Fragment, null,
			h( 'h1', null, __( 'Redirects', 'snn' ) ),
			h( 'div', { className: 'snn-seo-tabs', role: 'tablist' }, tabs.map( ( t, i ) => h( 'button', { key: t[ 0 ], type: 'button', role: 'tab', id: 'snn-r-tab-' + t[ 0 ], 'aria-controls': 'snn-r-panel', 'aria-selected': tab === t[ 0 ], tabIndex: tab === t[ 0 ] ? 0 : -1, onClick: () => go( t ), onKeyDown: ( e ) => keys( e, i ) }, t[ 1 ] ) ) ),
			note && h( Message, { kind: 'good', onClose: () => setNote( '' ) }, note ),
			error && h( Message, { kind: 'error', onClose: () => setError( '' ) }, error ),
			h( 'div', { role: 'tabpanel', id: 'snn-r-panel', 'aria-labelledby': 'snn-r-tab-' + tab }, h( Now, { data, act, busy, say } ) ) );
	}

	const root = document.getElementById( 'snn-redirects' );
	if ( root ) {
		wp.element.createRoot( root ).render( h( Redirects ) );
	}
} )( window.wp );

/**
 * The translation editor: source and translation side by side, saved as you go, with a live preview.
 * Plain wp.element (no build step). Data: window.snnTranslation (admin.php).
 *
 * segs   what the server knows of each text: source, translation, status (new, done, changed), ai (an unchecked draft).
 * rows   what the screen adds: value (as typed), dirty, saving, error (not saved), aiError, working, undo.
 */
( function () {
	const { createElement: el, useState, useEffect, useLayoutEffect, useRef, createRoot, Fragment, memo } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const data = window.snnTranslation;
	const root = document.getElementById( 'snn-tr-editor' );
	if ( ! data || ! root ) {
		return;
	}

	const mod = /Mac|iPhone|iPad/.test( window.navigator.platform ) ? '⌘' : 'Ctrl+';
	const PARTS = /(<\/?\d+\/?>|\{[a-z][a-z0-9_]*(?::[^{}]*)?(?:\s+@[^{}]*)?\s*\})/; // Markers and dynamic tags.
	// The words in a dynamic tag that may be translated ({post_title @fallback:'No title'}) do not count when tags are compared.
	const bare = ( text ) => text.replace( /@(fallback|before|after|prev[-_]text|next[-_]text|prev|next):(?:'[^']*'|[^\s{}]*)/g, "@$1:''" );
	const plain = ( text ) => text.replace( /<\/?\d+\/?>/g, '' ).replace( /&lt;(\/?\d+\/?)&gt;/g, '<$1>' ).replace( /\s+/g, ' ' ).trim();
	const elementId = ( key ) => ( key.indexOf( '|' ) > 0 ? key.split( '|' )[ 0 ].split( '#' )[ 0 ] : '' );
	const post = ( route, body ) => wp.apiFetch( { path: '/snn/v1/translation/' + route, method: 'POST', data: { doc: data.doc, lang: data.lang, ...body } } );
	// How many rows are drawn at first: a plugin can have ten thousand texts.
	const PAGE = 100;
	const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

	// The lengths search engines show; longer ones are cut off there.
	const LIMITS = { 'meta:_snn_seo_title': 60, 'meta:_snn_seo_description': 160 };

	/* Formatting markers */

	// Formatting markers as small chips, so the source reads like text.
	function chips( text, prefix ) {
		return text.split( PARTS ).map( ( part, i ) => ( i % 2 ? el( 'code', { key: ( prefix || '' ) + i }, part.replace( /[<>]/g, '' ) ) : part ) );
	}

	// The markers and dynamic tags of the source that the translation does not have (yet).
	function missing( seg, value ) {
		if ( seg.type === 'url' || ! value.trim() ) {
			return [];
		}
		const out = [];
		seg.shown.split( PARTS ).forEach( ( part, i ) => {
			if ( ! ( i % 2 ) || out.some( ( m ) => m.close === part ) ) {
				return;
			}
			if ( seg.type !== 'rich' && part[ 0 ] === '<' ) {
				return;
			}
			const open = part.match( /^<(\d+)>$/ );
			const close = open && seg.shown.includes( '</' + open[ 1 ] + '>' ) ? '</' + open[ 1 ] + '>' : '';
			const inside = close ? seg.shown.split( part )[ 1 ].split( close )[ 0 ].replace( /<\/?\d+\/?>/g, '' ) : '';
			const noOpen = ! bare( value ).includes( bare( part ) );
			if ( close && noOpen && ! value.includes( close ) ) {
				out.push( { open: part, close, label: inside } );
			} else if ( noOpen ) {
				out.push( { open: part, close: '', label: '' } );
			}
			if ( close && ! noOpen && ! value.includes( close ) ) {
				out.push( { open: close, close: '', label: '' } );
			}
		} );
		return out;
	}

	/* What changed in the source: the words that went and the ones that came. */
	function diff( from, to ) {
		const a = from.split( /(\s+)/ );
		const b = to.split( /(\s+)/ );
		if ( a.length * b.length > 200000 ) {
			return null;
		}
		const len = Array.from( { length: a.length + 1 }, () => new Uint16Array( b.length + 1 ) );
		for ( let i = a.length - 1; i >= 0; i-- ) {
			for ( let j = b.length - 1; j >= 0; j-- ) {
				len[ i ][ j ] = a[ i ] === b[ j ] ? len[ i + 1 ][ j + 1 ] + 1 : Math.max( len[ i + 1 ][ j ], len[ i ][ j + 1 ] );
			}
		}
		const before = [];
		const after = [];
		let i = 0;
		let j = 0;
		while ( i < a.length || j < b.length ) {
			if ( i < a.length && j < b.length && a[ i ] === b[ j ] ) {
				before.push( chips( a[ i++ ], i + '-' ) );
				after.push( chips( b[ j++ ], j + '-' ) );
			} else if ( j < b.length && ( i === a.length || len[ i ][ j + 1 ] >= len[ i + 1 ][ j ] ) ) {
				after.push( el( 'ins', { key: 'i' + j }, chips( b[ j++ ] ) ) );
			} else {
				before.push( el( 'del', { key: 'd' + i }, chips( a[ i++ ] ) ) );
			}
		}
		return { before, after };
	}

	/* One text */

	const NAMES = {
		new: __( 'To translate', 'snn' ),
		done: __( 'Translated', 'snn' ),
		changed: __( 'Source changed', 'snn' ),
		dirty: __( 'Typing…', 'snn' ),
		saving: __( 'Saving…', 'snn' ),
		error: __( 'Not saved', 'snn' ),
		ai: __( 'AI draft', 'snn' ),
		pack: data.lang === 'en' ? __( 'Original', 'snn' ) : __( 'Language pack', 'snn' ),
		working: __( 'AI is translating…', 'snn' ),
	};

	const Row = memo( function ( { seg, state, same, aiBusy, layout, act } ) {
		const ref = useRef();
		const value = state.value;
		useLayoutEffect( () => {
			const t = ref.current;
			t.style.height = 'auto';
			t.style.height = t.scrollHeight + 2 + 'px';
		}, [ value, layout ] );

		const keys = ( e ) => {
			const m = e.ctrlKey || e.metaKey;
			if ( m && e.key === 'Enter' ) {
				e.preventDefault();
				act.confirm( seg.key );
				act.move( seg.key, 1, true );
			} else if ( m && ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) ) {
				e.preventDefault();
				act.move( seg.key, e.key === 'ArrowDown' ? 1 : -1 );
			} else if ( m && e.key.toLowerCase() === 'i' ) {
				e.preventDefault();
				act.fill( seg.key, seg.shown );
			}
		};
		// Puts a marker at the cursor, or a pair of them around the selected words.
		const insert = ( m ) => {
			const t = ref.current;
			const from = t.selectionStart;
			const to = m.close ? t.selectionEnd : from;
			act.change( seg.key, value.slice( 0, from ) + m.open + value.slice( from, to ) + m.close + value.slice( to ) );
			setTimeout( () => {
				t.focus();
				t.setSelectionRange( from + m.open.length, to + m.open.length );
			} );
		};

		const lost = missing( seg, value );
		const status = state.working ? 'working' : state.error ? 'error' : state.saving ? 'saving' : state.dirty ? 'dirty' : seg.ai ? 'ai' : seg.pack ? 'pack' : seg.status;
		const changes = seg.before ? diff( seg.before, seg.shown ) : null;
		const limit = LIMITS[ seg.key ];
		const length = [ ...value ].length;
		const link = ( label, onClick, more ) => el( 'button', { type: 'button', className: 'button-link', onClick, ...more }, label );
		return el(
			'div',
			{ className: 'snn-tr-row is-' + status, 'data-key': seg.key },
			el(
				'div',
				{ className: 'snn-tr-meta' },
				el( 'span', null, seg.label ),
				el( 'span', { className: 'snn-tr-status' }, status === 'dirty' && lost.length ? __( 'Formatting missing', 'snn' ) : NAMES[ status ] )
			),
			el(
				'div',
				{ className: 'snn-tr-pair' },
				el(
					'div',
					{ className: 'snn-tr-source', dir: 'auto' },
					changes ? changes.after : chips( seg.shown ),
					seg.note ? el( 'small', null, seg.note ) : null,
					seg.before ? el( 'small', null, __( 'Before:', 'snn' ) + ' ', changes ? changes.before : chips( seg.before ) ) : null
				),
				el(
					'div',
					null,
					el( 'textarea', {
						ref,
						rows: 1,
						dir: seg.type === 'url' || ! data.rtl ? 'ltr' : 'rtl',
						lang: data.lang,
						value,
						readOnly: !! state.working,
						placeholder: seg.type === 'url' ? __( 'Same link', 'snn' ) : __( 'Translation', 'snn' ),
						'aria-label': seg.label + ': ' + seg.shown.slice( 0, 80 ),
						'aria-invalid': !! state.error,
						onChange: ( e ) => act.change( seg.key, e.target.value ),
						onFocus: () => act.focus( seg.key ),
						onBlur: () => act.leave( seg.key ),
						onKeyDown: keys,
					} ),
					lost.length
						? el(
								'div',
								{ className: 'snn-tr-lost' },
								lost.some( ( m ) => m.close ) ? __( 'Select the matching words, then click:', 'snn' ) : __( 'Still to place:', 'snn' ),
								lost.map( ( m ) =>
									el(
										'button',
										{ key: m.open, type: 'button', onMouseDown: ( e ) => e.preventDefault(), onClick: () => insert( m ) },
										el( 'code', null, m.open.replace( /[<>]/g, '' ) ),
										m.label ? ' ' + m.label : null
									)
								)
						  )
						: null,
					limit && length
						? el( 'div', { className: 'snn-tr-length' + ( length > limit ? ' is-over' : '' ) }, length + ' / ' + limit + ( length > limit ? ' · ' + __( 'search engines may cut it off', 'snn' ) : '' ) )
						: null,
					state.error || state.aiError ? el( 'p', { className: 'snn-tr-error', role: 'alert' }, state.error || state.aiError ) : null,
					el(
						'div',
						{ className: 'snn-tr-tools' },
						( seg.status === 'changed' || seg.ai ) && value && ! state.dirty
							? el( 'button', { type: 'button', className: 'button button-small snn-tr-ok', onClick: () => act.confirm( seg.key ) }, '✓ ' + ( seg.ai ? __( 'Looks good', 'snn' ) : __( 'Still correct', 'snn' ) ) )
							: null,
						state.undo ? link( __( 'Undo', 'snn' ), () => act.undo( seg.key ) ) : null,
						data.ai && ! data.ai.missing && seg.type !== 'url'
							? link( value ? __( 'Translate again with AI', 'snn' ) : __( 'Translate with AI', 'snn' ), () => act.ai( seg.key ), { disabled: aiBusy } )
							: null,
						seg.mine && ! state.dirty ? link( __( 'Remove my text', 'snn' ), () => act.fill( seg.key, '' ) ) : null,
						value !== seg.shown ? link( __( 'Copy source', 'snn' ), () => act.fill( seg.key, seg.shown ) ) : null,
						same
							? /* translators: %d: number of texts */
							  link( sprintf( _n( 'Use for %d more with the same text', 'Use for %d more with the same text', same, 'snn' ), same ), () => act.spread( seg.key ) )
							: null
					)
				)
			)
		);
	} );

	/* The editor */

	function Editor() {
		const [ segs, drawSegs ] = useState( data.segments );
		const [ rows, drawRows ] = useState( () => Object.fromEntries( data.segments.map( ( s ) => [ s.key, { value: s.target } ] ) ) );
		const [ filter, setFilterNow ] = useState( 'all' );
		const [ search, setSearchNow ] = useState( () => ( data.segments.find( ( s ) => s.key === data.text ) || { shown: '' } ).shown );
		const [ area, setAreaNow ] = useState( '' );
		const [ limit, setLimit ] = useState( PAGE );
		// Texts worked on since the filter was chosen: they stay in the list although they no longer match it.
		const [ kept, setKept ] = useState( () => new Set() );
		const [ pending, setPending ] = useState( data.unpublished );
		const [ online, setOnline ] = useState( data.live );
		const [ publishing, setPublishing ] = useState( false );
		// { text, type: info, success or error, actions: [ label, function or address ] }
		const [ message, setMessage ] = useState( null );
		const [ width, setWidth ] = useState( 'desktop' );
		const [ showPreview, setShowPreview ] = useState( window.innerWidth > 1100 );
		const [ layout, setLayout ] = useState( 0 );
		// A running "translate all": { done, total, note, stopping }.
		const [ aiRun, setAiRun ] = useState( null );
		const [ aiOne, setAiOne ] = useState( false );
		const frame = useRef();
		const stop = useRef( false );
		// The newest values, changed at once and drawn later: timers, saves and Publish never work with a stale copy.
		const live = useRef( { rows, segs } );
		live.current.aiRun = aiRun;
		const setRows = ( fn ) => drawRows( ( live.current.rows = fn( live.current.rows ) ) );
		const setSegs = ( fn ) => drawSegs( ( live.current.segs = fn( live.current.segs ) ) );
		const timers = useRef( {} );
		const queue = useRef( Promise.resolve() );
		const reload = useRef( null );
		const focused = useRef( '' );

		const segOf = ( key ) => live.current.segs.find( ( s ) => s.key === key );
		const patch = ( key, change ) => setRows( ( r ) => ( { ...r, [ key ]: { ...r[ key ], ...change } } ) );
		const say = ( text, type, actions ) => setMessage( text ? { text, type: type || 'info', actions: actions || [] } : null );
		const setFilter = ( id ) => {
			setKept( new Set() );
			setLimit( PAGE );
			setFilterNow( id );
		};
		const setSearch = ( text ) => {
			setKept( new Set() );
			setLimit( PAGE );
			setSearchNow( text );
		};
		const setArea = ( id ) => {
			setKept( new Set() );
			setLimit( PAGE );
			setAreaNow( id );
		};
		const keep = ( key ) => setKept( ( k ) => ( k.has( key ) ? k : new Set( k ).add( key ) ) );

		const refreshPreview = () => {
			clearTimeout( reload.current );
			reload.current = setTimeout( () => {
				if ( frame.current ) {
					const win = frame.current.contentWindow;
					frame.current.dataset.scroll = win.scrollY;
					win.location.reload();
				}
			}, 600 );
		};

		/* Saving */

		// Saves run one after another, so an older value can never arrive after a newer one.
		const save = ( key, confirm ) => {
			clearTimeout( timers.current[ key ] );
			queue.current = queue.current.then( async () => {
				const row = live.current.rows[ key ];
				const seg = segOf( key );
				if ( ! seg || ( ! row.dirty && ! confirm ) ) {
					return;
				}
				const sent = row.value;
				patch( key, { saving: true, dirty: false, error: '', aiError: '' } );
				try {
					const res = await post( 'save', { key, target: sent, hash: seg.hash, draft: !! row.draft } );
					setSegs( ( all ) => all.map( ( s ) => ( s.key === key ? { ...s, ...res, before: '' } : s ) ) );
					// Keep what was typed while the request ran.
					setRows( ( r ) => ( { ...r, [ key ]: { ...r[ key ], saving: false, value: r[ key ].value === sent ? res.target : r[ key ].value } } ) );
					setPending( true );
					refreshPreview();
				} catch ( e ) {
					patch( key, { saving: false, dirty: true, error: e.message } );
				}
			} );
			return queue.current;
		};

		const isDirty = ( k ) => live.current.rows[ k ].dirty;
		const saveAll = async () => {
			Object.keys( live.current.rows ).filter( isDirty ).forEach( ( k ) => save( k ) );
			await queue.current;
		};
		// While a marker is still missing the text is not finished: nothing is sent, and the row says what is missing.
		const saveIfWhole = ( key ) => {
			if ( ! missing( segOf( key ), live.current.rows[ key ].value ).length ) {
				save( key );
			}
		};

		const change = ( key, value ) => {
			patch( key, { value, dirty: true, error: '', aiError: '', draft: false } );
			clearTimeout( timers.current[ key ] );
			timers.current[ key ] = setTimeout( () => saveIfWhole( key ), 1500 );
		};

		const snapshot = ( key ) => ( { value: live.current.rows[ key ].value, ai: !! segOf( key ).ai } );

		// Replaces a whole translation at once, which can be undone.
		const fill = ( key, value ) => {
			const undo = snapshot( key );
			keep( key );
			change( key, value );
			patch( key, { undo } );
			clearTimeout( timers.current[ key ] );
			timers.current[ key ] = setTimeout( () => save( key ), 0 );
		};

		const undo = ( key ) => {
			const old = live.current.rows[ key ].undo;
			keep( key );
			patch( key, { value: old.value, draft: old.ai, dirty: true, error: '', aiError: '', undo: null } );
			timers.current[ key ] = setTimeout( () => save( key ), 0 );
		};

		const sameAs = ( seg, all, now ) =>
			all.filter( ( s ) => s.key !== seg.key && s.hash === seg.hash && s.type === seg.type && now[ s.key ].value !== now[ seg.key ].value );

		/* AI */

		// Sends texts to the AI and takes over what it saved. $replace: the person asked for this very text.
		const askAi = async ( keys, replace ) => {
			const mark = ( working ) => setRows( ( r ) => ( { ...r, ...Object.fromEntries( keys.map( ( k ) => [ k, { ...r[ k ], working } ] ) ) } ) );
			mark( true );
			try {
				const res = await post( 'ai', { keys, replace } );
				const saved = res.saved || {};
				const errors = res.errors || {};
				setSegs( ( all ) => all.map( ( s ) => ( saved[ s.key ] ? { ...s, ...saved[ s.key ], before: '' } : s ) ) );
				setRows( ( r ) => {
					const next = { ...r };
					keys.forEach( ( k ) => {
						const row = { ...next[ k ], working: false };
						// In a run, a text someone is typing in meanwhile stays theirs.
						if ( saved[ k ] && ( replace || ! row.dirty ) ) {
							Object.assign( row, { value: saved[ k ].target, dirty: false, error: '', aiError: '' } );
						} else if ( errors[ k ] ) {
							row.aiError = errors[ k ];
						}
						next[ k ] = row;
					} );
					return next;
				} );
				if ( Object.keys( saved ).length ) {
					setPending( true );
					refreshPreview();
				}
				return { saved: Object.keys( saved ).length, failed: Object.keys( errors ).length };
			} catch ( e ) {
				mark( false );
				throw e;
			}
		};

		const aiRow = async ( key ) => {
			clearTimeout( timers.current[ key ] );
			const old = snapshot( key );
			keep( key );
			setAiOne( true );
			say( '' );
			patch( key, { error: '', aiError: '' } );
			try {
				await queue.current;
				const res = await askAi( [ key ], true );
				if ( res.saved && old.value ) {
					patch( key, { undo: old } );
				}
			} catch ( e ) {
				patch( key, { aiError: e.message } );
			}
			setAiOne( false );
		};

		const open = ( list ) => list.filter( ( s ) => s.type !== 'url' && s.status !== 'done' );

		// The open texts in steps the service can answer in one go. Equal texts share a step, so they are paid for once.
		const steps = () => {
			const list = open( scope() ).filter( ( s ) => ! isDirty( s.key ) );
			const first = {};
			list.forEach( ( s, i ) => ( first[ s.hash ] = first[ s.hash ] ?? i ) );
			const out = [];
			let chars = 0;
			list.map( ( s, i ) => [ first[ s.hash ], i, s ] )
				.sort( ( a, b ) => a[ 0 ] - b[ 0 ] || a[ 1 ] - b[ 1 ] )
				.forEach( ( [ , , s ] ) => {
					const last = out[ out.length - 1 ];
					if ( ! last || last.length >= data.ai.batch || chars + s.shown.length > data.ai.chars ) {
						out.push( [ s.key ] );
						chars = 0;
					} else {
						last.push( s.key );
					}
					chars += s.shown.length;
				} );
			return out;
		};

		// Of a page all texts; of a plugin those in the list, so one can choose what to pay for.
		const scope = () => ( data.bundle ? live.current.visible : live.current.segs );

		const aiAll = async () => {
			const many = open( scope() ).length;
			/* translators: %s: number of texts */
			if ( many > 300 && ! window.confirm( sprintf( __( 'Translate %s texts with AI? This uses the credit of your AI account and takes a while. To do less, filter or search the list first.', 'snn' ), many.toLocaleString() ) ) ) {
				return;
			}
			stop.current = false;
			say( '' );
			setAiRun( { done: 0, total: 0 } );
			await saveAll();
			const todo = steps();
			const total = todo.reduce( ( n, s ) => n + s.length, 0 );
			let done = 0;
			let saved = 0;
			let failed = 0;
			let fails = 0; // Failures in a row.
			let problem = '';
			while ( todo.length && ! stop.current ) {
				const keys = todo.shift();
				setAiRun( { done, total } );
				try {
					const res = await askAi( keys, false );
					saved += res.saved;
					failed += res.failed;
					done += keys.length;
					fails = 0;
				} catch ( e ) {
					fails++;
					const info = e.data || {};
					// Cut off, unreadable, or no answer at all in time: a smaller step often works.
					const smaller = [ 'snn_tr_ai_long', 'snn_tr_ai_format', 'invalid_json', 'fetch_error' ].includes( e.code );
					if ( fails > 3 || ! ( smaller || info.retry ) ) {
						problem = e.message;
						break;
					}
					if ( smaller && keys.length > 1 ) {
						const half = Math.ceil( keys.length / 2 );
						todo.unshift( keys.slice( 0, half ), keys.slice( half ) );
					} else {
						todo.unshift( keys );
					}
					for ( let s = info.after || 4 * fails; s > 0 && ! stop.current; s-- ) {
						/* translators: %d: seconds */
						setAiRun( { done, total, note: sprintf( __( 'AI is busy. Next try in %d s', 'snn' ), s ) } );
						await wait( 1000 );
					}
				}
			}
			setAiRun( null );
			const text = [];
			if ( problem ) {
				text.push( problem );
			}
			if ( saved || ! problem ) {
				/* translators: %d: number of texts */
				text.push( sprintf( _n( 'AI translated %d text.', 'AI translated %d texts.', saved, 'snn' ), saved ) );
			}
			if ( failed ) {
				/* translators: %d: number of texts */
				text.push( sprintf( _n( '%d text needs you: its row says why.', '%d texts need you: their rows say why.', failed, 'snn' ), failed ) );
			}
			if ( done < total ) {
				/* translators: %d: number of texts */
				text.push( sprintf( _n( '%d text is still open.', '%d texts are still open.', total - done, 'snn' ), total - done ) );
			}
			const actions = [];
			if ( saved ) {
				actions.push( [ __( 'Check the drafts', 'snn' ), () => setFilter( 'ai' ) ] );
			}
			if ( failed ) {
				actions.push( [ __( 'Show what is open', 'snn' ), () => setFilter( 'open' ) ] );
			}
			if ( problem && data.ai.settings ) {
				actions.push( [ __( 'AI Settings', 'snn' ), data.ai.settings ] );
			}
			say( text.join( ' ' ), problem ? 'error' : 'info', actions );
		};

		const approve = async ( keys ) => {
			try {
				const res = await post( 'approve', { keys } );
				const ok = new Set( res.approved );
				setSegs( ( all ) => all.map( ( s ) => ( ok.has( s.key ) ? { ...s, ai: false } : s ) ) );
				setKept( new Set() );
				/* translators: %d: number of texts */
				say( sprintf( _n( '%d draft marked as checked.', '%d drafts marked as checked.', ok.size, 'snn' ), ok.size ), 'success' );
			} catch ( e ) {
				say( e.message, 'error' );
			}
		};

		/* Moving about */

		const textarea = ( key ) => document.querySelector( '.snn-tr-row[data-key="' + window.CSS.escape( key ) + '"] textarea' );

		const goTo = ( key ) => {
			const field = textarea( key );
			if ( field ) {
				field.closest( '.snn-tr-row' ).scrollIntoView( { block: 'center' } );
				field.focus( { preventScroll: true } );
			}
		};

		const matches = ( s ) => {
			const row = rows[ s.key ];
			const byFilter = {
				all: true,
				open: ( s.type !== 'url' && s.status !== 'done' ) || !! ( row.error || row.aiError ),
				changed: s.status === 'changed',
				ai: s.ai,
				mine: s.mine,
			};
			return byFilter[ filter ] && ( area === '' || String( s.area ) === area ) && ( ! needle || ( s.shown + ' ' + row.value + ' ' + s.label ).toLowerCase().includes( needle ) );
		};
		const needle = search.trim().toLowerCase();
		const visible = segs.filter( ( s ) => kept.has( s.key ) || matches( s ) );
		live.current.visible = visible;
		const listed = visible.slice( 0, limit );

		// To the next text of the list; $work: to the next one that needs a person (untranslated, changed or an AI draft).
		const move = ( key, step, work ) => {
			const list = visible.map( ( s ) => s.key );
			for ( let i = list.indexOf( key ) + step; i >= 0 && i < list.length; i += step ) {
				const seg = segOf( list[ i ] );
				if ( ! work || seg.ai || ( seg.status !== 'done' && seg.type !== 'url' ) ) {
					if ( i >= limit ) {
						setLimit( i + PAGE );
					}
					setTimeout( () => goTo( list[ i ] ) );
					return;
				}
			}
			if ( work ) {
				say( __( 'That was the last one in this list.', 'snn' ) );
			}
		};

		const point = ( key ) => {
			const id = elementId( key );
			if ( ( id || key.startsWith( 'text:' ) ) && frame.current ) {
				const text = plain( live.current.rows[ key ].value || segOf( key ).shown );
				frame.current.contentWindow.postMessage( { snnTrShow: id, text }, window.location.origin );
			}
		};

		// One object for all rows: a row is drawn again only when its own text changes, also on a page with many hundreds.
		const act = useRef( {} ).current;
		const now = useRef();
		now.current = {
			change,
			fill,
			undo,
			move,
			ai: aiRow,
			confirm: ( key ) => {
				keep( key );
				const seg = segOf( key );
				if ( isDirty( key ) || ( live.current.rows[ key ].value && ( seg.ai || seg.status === 'changed' ) ) ) {
					patch( key, { draft: false } );
					save( key, true );
				}
			},
			leave: ( key ) => isDirty( key ) && saveIfWhole( key ),
			focus: ( key ) => {
				focused.current = key;
				keep( key );
				point( key );
			},
			spread: ( key ) => {
				const seg = segOf( key );
				const value = live.current.rows[ key ].value;
				sameAs( seg, live.current.segs, live.current.rows ).forEach( ( s ) => fill( s.key, value ) );
			},
		};
		if ( ! act.change ) {
			Object.keys( now.current ).forEach( ( name ) => ( act[ name ] = ( ...args ) => now.current[ name ]( ...args ) ) );
		}

		useEffect( () => {
			if ( data.text ) {
				goTo( data.text );
			}
		}, [] );
		useEffect( () => {
			const listen = ( e ) => {
				if ( e.origin !== window.location.origin || ! e.data || ! Array.isArray( e.data.snnTr ) ) {
					return;
				}
				const list = live.current.segs;
				const id = e.data.snnTr.find( ( x ) => list.some( ( s ) => elementId( s.key ) === x ) );
				const texts = e.data.texts || [];
				const shows = ( s ) => texts.includes( plain( s.shown ) ) || ( s.target && texts.includes( plain( s.target ) ) );
				const own = list.filter( ( s ) => id && elementId( s.key ) === id );
				const hit = own.find( shows ) || own[ 0 ] || list.find( ( s ) => s.key.startsWith( 'text:' ) && shows( s ) );
				if ( ! hit ) {
					say(
						data.parts.length
							? __( 'That text does not belong to this page itself. Look under "Also on this page".', 'snn' )
							: __( 'That text cannot be translated here.', 'snn' )
					);
					return;
				}
				const key = hit.key;
				if ( ! textarea( key ) ) {
					setFilter( 'all' );
					setSearchNow( '' );
				}
				setLimit( ( n ) => Math.max( n, list.indexOf( hit ) + PAGE ) );
				setTimeout( () => goTo( key ) );
			};
			const leave = ( e ) => {
				if ( live.current.aiRun || Object.values( live.current.rows ).some( ( r ) => r.dirty || r.saving ) ) {
					e.preventDefault();
					e.returnValue = '';
				}
			};
			const size = () => setLayout( ( n ) => n + 1 );
			window.addEventListener( 'message', listen );
			window.addEventListener( 'beforeunload', leave );
			window.addEventListener( 'resize', size );
			return () => {
				window.removeEventListener( 'message', listen );
				window.removeEventListener( 'beforeunload', leave );
				window.removeEventListener( 'resize', size );
			};
		}, [] );
		useEffect( () => setLayout( ( n ) => n + 1 ), [ showPreview ] );

		/* Publishing */

		const counted = segs.filter( ( s ) => s.type !== 'url' );
		const done = counted.filter( ( s ) => s.status === 'done' ).length;
		const drafts = counted.filter( ( s ) => s.ai ).length;
		const changed = segs.filter( ( s ) => s.status === 'changed' ).length;
		const unsaved = Object.values( rows ).some( ( r ) => r.dirty );
		const saving = Object.values( rows ).some( ( r ) => r.saving );

		const publish = async () => {
			setPublishing( true );
			try {
				await saveAll();
				if ( Object.values( live.current.rows ).some( ( r ) => r.dirty || r.error ) ) {
					setFilter( 'open' );
					Object.keys( live.current.rows ).filter( isDirty ).forEach( keep );
					throw new Error( __( 'Not published: some texts could not be saved. They are listed below with the reason.', 'snn' ) );
				}
				await post( 'publish', {} );
				setPending( false );
				const all = live.current.segs.filter( ( s ) => s.type !== 'url' );
				const none = data.bundle ? all.every( ( s ) => ! s.mine ) : all.every( ( s ) => ! s.target );
				const left = all.filter( ( s ) => s.status === 'new' ).length;
				setOnline( ! none );
				say(
					data.bundle ? ( none ? __( 'Published. There are no texts of yours: the plugin shows its own.', 'snn' ) : __( 'Published. The website and the admin area show your texts now.', 'snn' ) ) : [
						none ? __( 'Published without any translation: visitors see the source.', 'snn' ) : __( 'Published. Visitors see this translation now.', 'snn' ),
						/* translators: 1: number of texts, 2: language */
						left && ! none ? sprintf( _n( '%1$d text without a translation still shows in %2$s.', '%1$d texts without a translation still show in %2$s.', left, 'snn' ), left, data.source ) : '',
					].join( ' ' ),
					'success',
					data.view ? [ [ __( 'View page', 'snn' ), data.view ] ] : []
				);
			} catch ( e ) {
				say( e.message, 'error' );
			}
			setPublishing( false );
		};

		const takeOffline = async () => {
			if ( ! window.confirm( __( 'Take this translation off the site? Your work stays here, and Publish brings it back.', 'snn' ) ) ) {
				return;
			}
			try {
				await post( 'unpublish', {} );
				setOnline( false );
				setPending( true );
				say( data.bundle ? __( 'Your texts are offline. The language pack or the original shows again.', 'snn' ) : __( 'The translation is offline. Visitors see the source.', 'snn' ), 'success' );
			} catch ( e ) {
				say( e.message, 'error' );
			}
		};

		const importPo = async ( e ) => {
			const file = e.target.files[ 0 ];
			e.target.value = '';
			if ( ! file ) {
				return;
			}
			say( __( 'Reading the file…', 'snn' ) );
			try {
				await saveAll();
				const body = new window.FormData();
				body.append( 'doc', data.doc );
				body.append( 'lang', data.lang );
				body.append( 'file', file );
				const res = await wp.apiFetch( { path: '/snn/v1/translation/import', method: 'POST', body } );
				const text = [
					/* translators: %d: number of texts */
					sprintf( _n( '%d translation taken over.', '%d translations taken over.', res.taken, 'snn' ), res.taken ),
					/* translators: 1: number of equal texts, 2: number of texts the plugin does not have */
					sprintf( __( '%1$d were the same already, %2$d are not in this plugin.', 'snn' ), res.same, res.unknown ),
					/* translators: %d: number of texts */
					res.errors ? sprintf( _n( '%d was refused because a placeholder or formatting is missing.', '%d were refused because a placeholder or formatting is missing.', res.errors, 'snn' ), res.errors ) : '',
				].join( ' ' );
				say( text, 'success', res.taken ? [ [ __( 'Show them', 'snn' ), () => window.location.reload() ] ] : [] );
			} catch ( err ) {
				say( err.message, 'error' );
			}
		};

		/* The screen */

		const groups = [];
		listed.forEach( ( s ) => {
			if ( ! groups.length || groups[ groups.length - 1 ].name !== s.group ) {
				groups.push( { name: s.group, items: [] } );
			}
			groups[ groups.length - 1 ].items.push( s );
		} );
		const twins = {};
		segs.forEach( ( s ) => ( twins[ s.type + s.hash ] = ( twins[ s.type + s.hash ] || 0 ) + 1 ) );
		const sameCount = ( s ) => ( twins[ s.type + s.hash ] > 1 && s.status === 'done' && ! s.ai && ! rows[ s.key ].dirty ? sameAs( s, segs, rows ).length : 0 );

		const openCount = segs.filter( ( s ) => ( s.type !== 'url' && s.status !== 'done' ) || rows[ s.key ].error || rows[ s.key ].aiError ).length;
		const listedDrafts = visible.filter( ( s ) => s.ai && ! rows[ s.key ].dirty ).map( ( s ) => s.key );
		const toTranslate = open( data.bundle ? visible : segs ).length;
		const mine = segs.filter( ( s ) => s.mine ).length;
		const share = ( n ) => ( counted.length ? ( 100 * n ) / counted.length : 0 ) + '%';

		const tab = ( id, label, count ) =>
			el( 'button', { type: 'button', className: filter === id ? 'is-on' : '', 'aria-pressed': filter === id, onClick: () => setFilter( id ) }, label, el( 'b', null, count ) );

		const aiControl = () => {
			if ( ! data.ai ) {
				return null;
			}
			if ( aiRun ) {
				return el(
					'div',
					{ className: 'snn-tr-run', role: 'status' },
					el( 'i', { className: 'snn-tr-bar' }, el( 'b', { style: { width: ( aiRun.total ? Math.max( 4, ( 100 * aiRun.done ) / aiRun.total ) : 4 ) + '%' } } ) ),
					/* translators: 1: translated, 2: all */
					el( 'span', null, aiRun.stopping ? __( 'Finishing this step…', 'snn' ) : aiRun.note || sprintf( __( 'AI: %1$d of %2$d', 'snn' ), aiRun.done, aiRun.total ) ),
					el(
						'button',
						{
							type: 'button',
							className: 'button snn-tr-stop',
							disabled: !! aiRun.stopping,
							onClick: () => {
								stop.current = true;
								setAiRun( ( r ) => ( { ...r, stopping: true } ) );
							},
						},
						__( 'Stop', 'snn' )
					)
				);
			}
			if ( data.ai.missing ) {
				return data.ai.settings ? el( 'a', { className: 'button snn-tr-ai', href: data.ai.settings, title: data.ai.missing }, __( 'Finish AI setup', 'snn' ) ) : null;
			}
			return toTranslate
				? el(
						'button',
						{ type: 'button', className: 'button snn-tr-ai', disabled: aiOne || publishing, onClick: aiAll },
						/* translators: %d: number of texts */
						'✨ ' + sprintf( __( 'Translate %d with AI', 'snn' ), toTranslate )
				  )
				: null;
		};

		return el(
			Fragment,
			null,
			el(
				'header',
				{ className: 'snn-tr-top' },
				el(
					'div',
					{ className: 'snn-tr-head' },
					el( 'a', { href: data.back, className: 'snn-tr-back', 'aria-label': __( 'Back to all content', 'snn' ) }, '←' ),
					el(
						'div',
						{ className: 'snn-tr-title' },
						el( 'h1', null, data.title ),
						el(
							'div',
							null,
							el( 'span', { className: 'snn-tr-live' + ( online ? ' is-on' : '' ) }, online ? ( pending ? __( 'Online, with unpublished changes', 'snn' ) : __( 'Online', 'snn' ) ) : __( 'Not published', 'snn' ) ),
							online && data.view ? el( 'a', { href: data.view, target: '_blank', rel: 'noopener' }, __( 'View page', 'snn' ) ) : null,
							online && data.canPublish ? el( 'button', { type: 'button', className: 'button-link', onClick: takeOffline }, __( 'Take offline', 'snn' ) ) : null
						)
					),
					el(
						'label',
						{ className: 'snn-tr-lang' },
						data.source + ' →',
						el(
							'select',
							{
								'aria-label': __( 'Language', 'snn' ),
								value: data.lang,
								onChange: ( e ) => {
									window.location.href = data.languages.find( ( l ) => l.code === e.target.value ).url;
								},
							},
							data.languages.map( ( l ) => el( 'option', { key: l.code, value: l.code }, l.name ) )
						)
					),
					el(
						'div',
						{ className: 'snn-tr-progress' },
						el( 'i', { className: 'snn-tr-bar' }, el( 'b', { style: { width: share( done - drafts ) } } ), el( 'b', { className: 'is-draft', style: { width: share( drafts ) } } ) ),
						/* translators: 1: translated, 2: all */
						el( 'span', null, sprintf( __( '%1$d of %2$d', 'snn' ), done, counted.length ) ),
						el( 'em', null, saving ? __( 'Saving…', 'snn' ) : unsaved ? __( 'Not saved yet', 'snn' ) : __( 'Saved', 'snn' ) )
					),
					data.preview
						? el( 'button', { type: 'button', className: 'button', 'aria-pressed': showPreview, onClick: () => setShowPreview( ! showPreview ) }, showPreview ? __( 'Hide preview', 'snn' ) : __( 'Preview', 'snn' ) )
						: null,
					aiControl(),
					data.canPublish
						? el(
								'button',
								{ type: 'button', className: 'button button-primary', disabled: publishing || !! aiRun || ( ! pending && ! unsaved ), onClick: publish },
								publishing ? __( 'Publishing…', 'snn' ) : __( 'Publish', 'snn' )
						  )
						: null
				),
				message
					? el(
							'div',
							{ className: 'snn-tr-message is-' + message.type, role: message.type === 'error' ? 'alert' : 'status' },
							el( 'p', null, message.text ),
							message.actions.map( ( [ label, to ] ) =>
								typeof to === 'string'
									? el( 'a', { key: label, className: 'button button-small', href: to, target: '_blank', rel: 'noopener' }, label )
									: el(
											'button',
											{
												key: label,
												type: 'button',
												className: 'button button-small',
												onClick: () => {
													to();
													say( '' );
													window.scrollTo( 0, 0 );
												},
											},
											label
									  )
							),
							el( 'button', { type: 'button', className: 'snn-tr-close', 'aria-label': __( 'Close', 'snn' ), onClick: () => say( '' ) }, '×' )
					  )
					: null
			),
			data.bundle
				? el(
						'div',
						{ className: 'snn-tr-file' },
						data.bundle.old ? el( 'a', { href: data.back }, __( 'This plugin was updated: scan it again to find new texts', 'snn' ) ) : null,
						el( 'a', { className: 'button button-small', href: data.bundle.export }, __( 'Export .po', 'snn' ) ),
						el( 'label', { className: 'button button-small' }, __( 'Import .po', 'snn' ), el( 'input', { type: 'file', accept: '.po', onChange: importPo } ) )
				  )
				: null,
			data.parts.length
				? el(
						'nav',
						{ className: 'snn-tr-parts', 'aria-label': __( 'Also on this page', 'snn' ) },
						el( 'span', null, __( 'Also on this page', 'snn' ) ),
						data.parts.map( ( p ) =>
							el(
								'a',
								{ key: p.url, href: p.url, className: p.done === p.total && p.live ? 'is-done' : '' },
								p.title,
								el( 'b', null, p.done === p.total ? ( p.live ? '✓' : __( 'not published', 'snn' ) ) : p.done + ' / ' + p.total )
							)
						)
				  )
				: null,
			el(
				'div',
				{ className: 'snn-tr-body' + ( showPreview && data.preview ? ' has-preview' : '' ) },
				el(
					'main',
					null,
					el(
						'div',
						{ className: 'snn-tr-filters' },
						tab( 'all', __( 'All', 'snn' ), segs.length ),
						tab( 'open', __( 'Needs work', 'snn' ), openCount ),
						changed || filter === 'changed' ? tab( 'changed', __( 'Source changed', 'snn' ), changed ) : null,
						drafts || filter === 'ai' ? tab( 'ai', __( 'AI drafts', 'snn' ), drafts ) : null,
						data.bundle && ( mine || filter === 'mine' ) ? tab( 'mine', __( 'Your texts', 'snn' ), mine ) : null,
						data.bundle
							? el(
									'select',
									{ value: area, 'aria-label': __( 'Where the text is used', 'snn' ), onChange: ( e ) => setArea( e.target.value ) },
									el( 'option', { value: '' }, __( 'Everywhere', 'snn' ) ),
									el( 'option', { value: '0' }, __( 'Website', 'snn' ) ),
									el( 'option', { value: '1' }, __( 'Website or admin area', 'snn' ) ),
									el( 'option', { value: '2' }, __( 'Admin area', 'snn' ) )
							  )
							: null,
						el( 'input', { type: 'search', value: search, placeholder: __( 'Search…', 'snn' ), 'aria-label': __( 'Search', 'snn' ), onChange: ( e ) => setSearch( e.target.value ) } )
					),
					filter === 'ai' && listedDrafts.length && ! aiRun
						? el(
								'div',
								{ className: 'snn-tr-review' },
								/* translators: %s: keyboard shortcut */
								el( 'span', null, sprintf( __( 'Read each draft: %s confirms it and goes to the next.', 'snn' ), mod + 'Enter' ) ),
								/* translators: %d: number of drafts */
								el( 'button', { type: 'button', className: 'button', onClick: () => approve( listedDrafts ) }, sprintf( _n( 'Mark %d as checked', 'Mark all %d as checked', listedDrafts.length, 'snn' ), listedDrafts.length ) )
						  )
						: null,
					groups.map( ( g, i ) =>
						el(
							'section',
							{ key: g.name + i },
							el( 'h2', null, g.name ),
							g.items.map( ( seg ) => el( Row, { key: seg.key, seg, state: rows[ seg.key ], same: sameCount( seg ), aiBusy: aiOne || !! aiRun, layout, act } ) )
						)
					),
					visible.length > limit
						? el(
								'p',
								{ className: 'snn-tr-more' },
								/* translators: 1: listed, 2: all */
								el( 'span', null, sprintf( __( '%1$s of %2$s', 'snn' ), limit.toLocaleString(), visible.length.toLocaleString() ) ),
								/* translators: %d: number of texts */
								el( 'button', { type: 'button', className: 'button', onClick: () => setLimit( limit + PAGE ) }, sprintf( __( 'Show %d more', 'snn' ), Math.min( PAGE, visible.length - limit ) ) )
						  )
						: null,
					! visible.length
						? el(
								'p',
								{ className: 'snn-tr-empty' },
								! segs.length
									? data.bundle
										? __( 'No texts yet: scan this plugin or theme first, under Plugins and themes.', 'snn' )
										: __( 'No texts yet. For theme and plugin texts, visit a translated page while logged in.', 'snn' )
									: needle
									? __( 'No text matches your search.', 'snn' )
									: filter === 'open'
									? __( 'Everything is translated.', 'snn' )
									: filter === 'ai'
									? __( 'All drafts are checked.', 'snn' )
									: __( 'Nothing to show here.', 'snn' )
						  )
						: null,
					/* translators: %s: Ctrl or the Mac's command key */
					el( 'p', { className: 'snn-tr-keys' }, sprintf( __( '%1$sEnter: confirm and go to the next · %1$s↑↓: move · %1$sI: copy source', 'snn' ), mod ) )
				),
				data.preview && showPreview
					? el(
							'aside',
							null,
							el(
								'div',
								{ className: 'snn-tr-widths' },
								[ [ 'desktop', __( 'Desktop', 'snn' ) ], [ 'mobile', __( 'Mobile', 'snn' ) ] ].map( ( [ id, label ] ) =>
									el( 'button', { key: id, type: 'button', className: width === id ? 'is-on' : '', 'aria-pressed': width === id, onClick: () => setWidth( id ) }, label )
								)
							),
							el( Preview, { frame, width, onReady: () => focused.current && point( focused.current ) } )
					  )
					: null
			)
		);
	}

	// The page at a real screen width, scaled into the column.
	function Preview( { frame, width, onReady } ) {
		const box = useRef();
		const [ size, setSize ] = useState( { w: 600, h: 600 } );
		useEffect( () => {
			const watch = new ResizeObserver( () => box.current && setSize( { w: box.current.clientWidth, h: box.current.clientHeight } ) );
			watch.observe( box.current );
			return () => watch.disconnect();
		}, [] );
		const page = width === 'mobile' ? 390 : 1280;
		const scale = Math.min( 1, size.w / page );
		return el(
			'div',
			{ ref: box, className: 'snn-tr-frame' },
			el( 'iframe', {
				ref: frame,
				title: __( 'Preview', 'snn' ),
				src: data.preview,
				style: { width: page, height: size.h / scale, transform: 'scale(' + scale + ')', left: Math.max( 0, ( size.w - page * scale ) / 2 ) },
				onLoad: ( e ) => {
					const y = Number( e.target.dataset.scroll || 0 );
					if ( y ) {
						e.target.contentWindow.scrollTo( 0, y );
					}
					onReady();
				},
			} )
		);
	}

	createRoot( root ).render( el( Editor ) );
} )();

/**
 * The translation editor: source and translation side by side, saved as you go, with a live preview.
 * Plain wp.element (no build step). Data: window.snnTranslation (admin.php).
 */
( function () {
	const { createElement: el, useState, useEffect, useRef, createRoot, Fragment } = wp.element;
	const { __, sprintf } = wp.i18n;
	const data = window.snnTranslation;
	const root = document.getElementById( 'snn-tr-editor' );
	if ( ! data || ! root ) {
		return;
	}

	const elementId = ( key ) => ( key.indexOf( '|' ) > 0 ? key.split( '|' )[ 0 ].split( '#' )[ 0 ] : '' );

	// Formatting markers as small chips, so the source reads like text.
	function chips( text ) {
		return text.split( /(<\/?\d+\/?>|\{[^{}]+\})/ ).map( ( part, i ) =>
			i % 2 ? el( 'code', { key: i }, part.replace( /[<>]/g, '' ) ) : part
		);
	}

	function Row( { seg, state, onChange, onSave, onFocus, onMove, onAi, aiBusy } ) {
		const ref = useRef();
		useEffect( () => {
			const t = ref.current;
			t.style.height = 'auto';
			t.style.height = t.scrollHeight + 2 + 'px';
		} );
		const keys = ( e ) => {
			const mod = e.ctrlKey || e.metaKey;
			if ( mod && e.key === 'Enter' ) {
				e.preventDefault();
				onSave( seg.key );
				onMove( seg.key, 1, true );
			} else if ( mod && ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) ) {
				e.preventDefault();
				onMove( seg.key, e.key === 'ArrowDown' ? 1 : -1 );
			} else if ( mod && e.key.toLowerCase() === 'i' ) {
				e.preventDefault();
				onChange( seg.key, seg.shown );
			}
		};
		const status = state.working ? 'working' : state.error ? 'error' : state.saving ? 'saving' : state.dirty ? 'dirty' : seg.ai ? 'ai' : seg.status;
		const names = {
			new: __( 'To translate', 'snn' ),
			done: __( 'Translated', 'snn' ),
			changed: __( 'Source changed', 'snn' ),
			dirty: __( 'Typing…', 'snn' ),
			saving: __( 'Saving…', 'snn' ),
			error: __( 'Not saved', 'snn' ),
			ai: __( 'AI draft', 'snn' ),
			working: __( 'AI is translating…', 'snn' ),
		};
		return el(
			'div',
			{ className: 'snn-tr-row is-' + status, 'data-key': seg.key },
			el( 'div', { className: 'snn-tr-meta' }, el( 'span', null, seg.label ), el( 'span', { className: 'snn-tr-status' }, names[ status ] ) ),
			el(
				'div',
				{ className: 'snn-tr-pair' },
				el(
					'div',
					{ className: 'snn-tr-source' },
					chips( seg.shown ),
					seg.before ? el( 'small', null, __( 'Before:', 'snn' ) + ' ', chips( seg.before ) ) : null
				),
				el(
					'div',
					null,
					el( 'textarea', {
						ref,
						rows: 1,
						dir: data.rtl ? 'rtl' : 'ltr',
						lang: data.lang,
						value: state.value,
						placeholder: seg.type === 'url' ? __( 'Same link', 'snn' ) : __( 'Translation', 'snn' ),
						'aria-label': seg.label,
						onChange: ( e ) => onChange( seg.key, e.target.value ),
						onFocus: () => onFocus( seg.key ),
						onBlur: () => onSave( seg.key ),
						onKeyDown: keys,
					} ),
					el(
						'div',
						{ className: 'snn-tr-tools' },
						el( 'button', { type: 'button', className: 'button-link', onClick: () => onChange( seg.key, seg.shown, true ) }, __( 'Copy source', 'snn' ) ),
						data.ai && seg.type !== 'url'
							? el( 'button', { type: 'button', className: 'button-link', disabled: aiBusy, onClick: () => onAi( seg.key ) }, __( 'Translate with AI', 'snn' ) )
							: null,
						( seg.status === 'changed' || seg.ai ) && state.value
							? el( 'button', { type: 'button', className: 'button-link snn-tr-ok', onClick: () => onSave( seg.key, true ) }, seg.ai ? __( 'Looks good', 'snn' ) : __( 'Still correct', 'snn' ) )
							: null
					),
					state.error ? el( 'p', { className: 'snn-tr-error', role: 'alert' }, state.error ) : null
				)
			)
		);
	}

	function Editor() {
		const [ segs, setSegs ] = useState( data.segments );
		const [ rows, setRows ] = useState( () => Object.fromEntries( data.segments.map( ( s ) => [ s.key, { value: s.target } ] ) ) );
		const [ filter, setFilter ] = useState( 'all' );
		const [ search, setSearch ] = useState( '' );
		const [ pending, setPending ] = useState( data.unpublished );
		const [ publishing, setPublishing ] = useState( false );
		const [ message, setMessage ] = useState( '' );
		const [ width, setWidth ] = useState( 'desktop' );
		const [ showPreview, setShowPreview ] = useState( window.innerWidth > 1100 );
		const frame = useRef();
		// A running "translate all": { done, total }.
		const [ aiRun, setAiRun ] = useState( null );
		const [ aiOne, setAiOne ] = useState( false );
		const stop = useRef( false );
		// The newest values, readable from timers and saves without stale copies.
		const live = useRef( { rows, segs } );
		live.current = { rows, segs };
		const timers = useRef( {} );
		const queue = useRef( Promise.resolve() );
		const reload = useRef( null );

		const patch = ( key, change ) => setRows( ( r ) => ( { ...r, [ key ]: { ...r[ key ], ...change } } ) );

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

		// Saves run one after another, so an older value can never arrive after a newer one.
		const save = ( key, confirm ) => {
			clearTimeout( timers.current[ key ] );
			queue.current = queue.current.then( async () => {
				const row = live.current.rows[ key ];
				const seg = live.current.segs.find( ( s ) => s.key === key );
				if ( ! seg || ( ! row.dirty && ! confirm ) ) {
					return;
				}
				const sent = row.value;
				patch( key, { saving: true, dirty: false, error: '' } );
				try {
					const res = await wp.apiFetch( {
						path: '/snn/v1/translation/save',
						method: 'POST',
						data: { doc: data.doc, lang: data.lang, key, target: sent, hash: seg.hash },
					} );
					setSegs( ( all ) => all.map( ( s ) => ( s.key === key ? { ...s, target: res.target, status: res.status, before: '', ai: false } : s ) ) );
					// Keep what was typed while the request ran.
					setRows( ( r ) => ( { ...r, [ key ]: { ...r[ key ], saving: false, value: r[ key ].value === sent ? res.target : r[ key ].value } } ) );
					setPending( true );
					setMessage( '' );
					refreshPreview();
				} catch ( e ) {
					patch( key, { saving: false, dirty: true, error: e.message } );
				}
			} );
			return queue.current;
		};

		const change = ( key, value, now ) => {
			patch( key, { value, dirty: true, error: '' } );
			clearTimeout( timers.current[ key ] );
			timers.current[ key ] = setTimeout( () => save( key ), now ? 0 : 1500 );
		};

		// Sends texts to the AI and takes over what it saved. Text being typed is never replaced.
		const askAi = async ( keys, replace ) => {
			const mark = ( working ) => setRows( ( r ) => ( { ...r, ...Object.fromEntries( keys.map( ( k ) => [ k, { ...r[ k ], working } ] ) ) } ) );
			mark( true );
			try {
				const res = await wp.apiFetch( { path: '/snn/v1/translation/ai', method: 'POST', data: { doc: data.doc, lang: data.lang, keys, replace } } );
				const saved = res.saved || {};
				const errors = res.errors || {};
				setSegs( ( all ) => all.map( ( s ) => ( saved[ s.key ] ? { ...s, ...saved[ s.key ], before: '' } : s ) ) );
				setRows( ( r ) => {
					const next = { ...r };
					keys.forEach( ( k ) => {
						const row = { ...next[ k ], working: false };
						if ( saved[ k ] && ! row.dirty ) {
							row.value = saved[ k ].target;
							row.error = '';
						} else if ( errors[ k ] ) {
							row.error = errors[ k ];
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
			setAiOne( true );
			setMessage( '' );
			try {
				await save( key );
				await askAi( [ key ], true );
			} catch ( e ) {
				patch( key, { error: e.message } );
			}
			setAiOne( false );
		};

		const open = ( list ) => list.filter( ( s ) => s.type !== 'url' && s.status !== 'done' );

		const aiAll = async () => {
			stop.current = false;
			setMessage( '' );
			await Promise.all( Object.keys( live.current.rows ).filter( ( k ) => live.current.rows[ k ].dirty ).map( ( k ) => save( k ) ) );
			const keys = open( live.current.segs ).map( ( s ) => s.key );
			let saved = 0;
			let failed = 0;
			try {
				for ( let i = 0; i < keys.length && ! stop.current; i += data.ai.batch ) {
					setAiRun( { done: i, total: keys.length } );
					const res = await askAi( keys.slice( i, i + data.ai.batch ), false );
					saved += res.saved;
					failed += res.failed;
				}
				/* translators: 1: translated texts, 2: texts that failed */
				setMessage( sprintf( __( 'AI translated %1$d texts; %2$d need your attention. Check them, then publish.', 'snn' ), saved, failed ) );
			} catch ( e ) {
				setMessage( e.message );
			}
			setAiRun( null );
		};

		const textarea = ( key ) => document.querySelector( '.snn-tr-row[data-key="' + CSS.escape( key ) + '"] textarea' );

		const move = ( key, step, onlyOpen ) => {
			const list = visible.map( ( s ) => s.key );
			for ( let i = list.indexOf( key ) + step; i >= 0 && i < list.length; i += step ) {
				const seg = segs.find( ( s ) => s.key === list[ i ] );
				if ( ! onlyOpen || seg.status !== 'done' ) {
					textarea( list[ i ] ).focus();
					return;
				}
			}
		};

		const point = ( key ) => {
			const id = elementId( key );
			if ( id && frame.current ) {
				frame.current.contentWindow.postMessage( { snnTrShow: id }, window.location.origin );
			}
		};

		useEffect( () => {
			const listen = ( e ) => {
				if ( e.origin !== window.location.origin || ! e.data || typeof e.data.snnTr !== 'string' ) {
					return;
				}
				const seg = live.current.segs.find( ( s ) => elementId( s.key ) === e.data.snnTr );
				const field = seg && textarea( seg.key );
				if ( field ) {
					field.scrollIntoView( { block: 'center' } );
					field.focus( { preventScroll: true } );
				}
			};
			const leave = ( e ) => {
				if ( Object.values( live.current.rows ).some( ( r ) => r.dirty || r.saving ) ) {
					e.preventDefault();
					e.returnValue = '';
				}
			};
			window.addEventListener( 'message', listen );
			window.addEventListener( 'beforeunload', leave );
			return () => {
				window.removeEventListener( 'message', listen );
				window.removeEventListener( 'beforeunload', leave );
			};
		}, [] );

		const publish = async () => {
			setPublishing( true );
			await Promise.all( Object.keys( live.current.rows ).filter( ( k ) => live.current.rows[ k ].dirty ).map( ( k ) => save( k ) ) );
			await queue.current;
			try {
				if ( Object.values( live.current.rows ).some( ( r ) => r.error ) ) {
					throw new Error( __( 'Some texts could not be saved. Correct them, then publish.', 'snn' ) );
				}
				await wp.apiFetch( { path: '/snn/v1/translation/publish', method: 'POST', data: { doc: data.doc, lang: data.lang } } );
				setPending( false );
				setMessage( __( 'Published. Visitors see this translation now.', 'snn' ) );
			} catch ( e ) {
				setMessage( e.message );
			}
			setPublishing( false );
		};

		const counted = segs.filter( ( s ) => s.type !== 'url' );
		const done = counted.filter( ( s ) => s.status === 'done' ).length;
		const percent = counted.length ? Math.floor( ( 100 * done ) / counted.length ) : 0;
		const needle = search.trim().toLowerCase();
		const visible = segs.filter(
			( s ) =>
				( filter === 'all' || ( filter === 'open' ? s.status !== 'done' && s.type !== 'url' : filter === 'ai' ? s.ai : s.status === 'changed' ) ) &&
				( ! needle || ( s.shown + ' ' + rows[ s.key ].value + ' ' + s.label ).toLowerCase().includes( needle ) )
		);
		const groups = [];
		visible.forEach( ( s ) => {
			if ( ! groups.length || groups[ groups.length - 1 ].name !== s.group ) {
				groups.push( { name: s.group, items: [] } );
			}
			groups[ groups.length - 1 ].items.push( s );
		} );

		const tab = ( id, label ) =>
			el( 'button', { type: 'button', className: filter === id ? 'is-on' : '', 'aria-pressed': filter === id, onClick: () => setFilter( id ) }, label );

		return el(
			Fragment,
			null,
			el(
				'header',
				{ className: 'snn-tr-head' },
				el( 'a', { href: data.back, className: 'snn-tr-back', 'aria-label': __( 'Back to all content', 'snn' ) }, '←' ),
				el( 'div', { className: 'snn-tr-title' }, el( 'h1', null, data.title ), el( 'span', null, data.source + ' → ' ) ),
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
				),
				el(
					'div',
					{ className: 'snn-tr-progress' },
					el( 'i', { className: 'snn-tr-bar' }, el( 'b', { style: { width: percent + '%' } } ) ),
					/* translators: 1: translated, 2: all */
					sprintf( __( '%1$d of %2$d', 'snn' ), done, counted.length )
				),
				data.preview
					? el( 'button', { type: 'button', className: 'button', 'aria-pressed': showPreview, onClick: () => setShowPreview( ! showPreview ) }, __( 'Preview', 'snn' ) )
					: null,
				data.ai && ( aiRun || open( segs ).length )
					? aiRun
						? el(
								'button',
								{ type: 'button', className: 'button snn-tr-ai', onClick: () => ( stop.current = true ) },
								/* translators: 1: translated, 2: all */
								sprintf( __( 'Translating %1$d of %2$d… Stop', 'snn' ), aiRun.done, aiRun.total )
						  )
						: el(
								'button',
								{ type: 'button', className: 'button snn-tr-ai', disabled: aiOne, onClick: aiAll },
								/* translators: %d: number of texts */
								sprintf( __( '✨ Translate %d with AI', 'snn' ), open( segs ).length )
						  )
					: null,
				data.canPublish
					? el(
							'button',
							{ type: 'button', className: 'button button-primary', disabled: publishing || !! aiRun || ( ! pending && ! Object.values( rows ).some( ( r ) => r.dirty ) ), onClick: publish },
							publishing ? __( 'Publishing…', 'snn' ) : __( 'Publish', 'snn' )
					  )
					: null
			),
			message ? el( 'div', { className: 'notice notice-info inline', role: 'status' }, el( 'p', null, message ) ) : null,
			el(
				'div',
				{ className: 'snn-tr-body' + ( showPreview && data.preview ? ' has-preview' : '' ) },
				el(
					'main',
					null,
					el(
						'div',
						{ className: 'snn-tr-filters' },
						tab( 'all', __( 'All', 'snn' ) ),
						tab( 'open', __( 'Needs work', 'snn' ) ),
						tab( 'changed', __( 'Source changed', 'snn' ) ),
						segs.some( ( s ) => s.ai ) || filter === 'ai' ? tab( 'ai', __( 'AI drafts', 'snn' ) ) : null,
						el( 'input', { type: 'search', value: search, placeholder: __( 'Search…', 'snn' ), 'aria-label': __( 'Search', 'snn' ), onChange: ( e ) => setSearch( e.target.value ) } )
					),
					groups.map( ( g, i ) =>
						el(
							'section',
							{ key: g.name + i },
							el( 'h2', null, g.name ),
							g.items.map( ( seg ) =>
								el( Row, { key: seg.key, seg, state: rows[ seg.key ], onChange: change, onSave: save, onFocus: point, onMove: move, onAi: aiRow, aiBusy: aiOne || !! aiRun } )
							)
						)
					),
					! visible.length
						? el(
								'p',
								{ className: 'snn-tr-empty' },
								segs.length ? __( 'Nothing to show here.', 'snn' ) : __( 'No texts yet. For theme and plugin texts, visit a translated page while logged in.', 'snn' )
						  )
						: null,
					el( 'p', { className: 'snn-tr-keys' }, __( 'Ctrl+Enter: save and go to the next open text · Ctrl+↑↓: move · Ctrl+I: copy source', 'snn' ) )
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
							el( Preview, { frame, width } )
					  )
					: null
			)
		);
	}

	// The page at a real screen width, scaled into the column.
	function Preview( { frame, width } ) {
		const box = useRef();
		const [ size, setSize ] = useState( { w: 600, h: 600 } );
		useEffect( () => {
			const watch = new ResizeObserver( () => setSize( { w: box.current.clientWidth, h: box.current.clientHeight } ) );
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
				},
			} )
		);
	}

	createRoot( root ).render( el( Editor ) );
} )();

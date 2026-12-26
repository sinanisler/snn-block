/**
 * The translation editor: source and translation side by side, saved as you go, with a live preview.
 * Plain wp.element (no build step). Data: window.snnTranslation (admin.php).
 *
 * segs   what the server knows of each text: source, translation, status (new, done, changed), ai (nobody has checked it:
 *        1 from AI, 2 from the memory, 3 by a translator, waits for a review), ask (a reviewer's note: text, who).
 * rows   what the screen adds: value (as typed), dirty, saving, error (not saved), aiError, working, undo.
 *
 * The list is one line a text (Row). What one can do with the current text is in the bar at the bottom (Bar).
 */
( function () {
	const { createElement: el, useState, useEffect, useLayoutEffect, useMemo, useRef, createRoot, Fragment, memo } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const data = window.snnTranslation;
	const root = document.getElementById( 'snn-tr-editor' );
	if ( ! data || ! root ) {
		return;
	}

	const mod = /Mac|iPhone|iPad/.test( window.navigator.platform ) ? '⌘' : 'Ctrl+';
	const { Field, show, plain, unused, kindOf, colourOf, hasToken, escape, unescape } = window.snnTrRich;
	const TAGS = /(\{[a-z][a-z0-9_]*(?::[^{}]*)?(?:\s+@(?:'[^']*'|"[^"]*"|[^{}'"])*)?\s*\})/; // Dynamic tags.
	// The words in a dynamic tag that may be translated ({post_title @fallback:'No title'}) do not count when tags are compared.
	const bare = ( text ) => text.replace( /@(fallback|before|after|then|else|with|prev[-_]text|next[-_]text|prev|next):(?:'[^']*'|"[^"]*"|[^\s{}]*)/g, "@$1:''" );
	// A text of a component or pattern in the page has its document in front: 1243~pricing-btn|text.
	const keyIn = ( key ) => key.replace( /^\d+~/, '' );
	const docOf = ( key ) => ( /^(\d+)~/.exec( key ) || [ '', data.doc ] )[ 1 ];
	const inDoc = ( doc, key ) => ( doc === data.doc ? key : doc + '~' + key );
	const elementId = ( key ) => ( keyIn( key ).indexOf( '|' ) > 0 ? keyIn( key ).split( '|' )[ 0 ].split( '#' )[ 0 ] : '' );
	const post = ( route, body ) => wp.apiFetch( { path: '/snn/v1/translation/' + route, method: 'POST', data: { doc: data.doc, lang: data.lang, ...body } } );
	const partOf = ( id ) => data.shared.find( ( x ) => x.doc === id );
	// How many rows are drawn at first: a plugin can have ten thousand texts.
	const PAGE = 100;
	// What this person chose last time, on this device.
	const remembered = ( name ) => {
		try {
			return window.localStorage.getItem( 'snn-tr-' + name );
		} catch ( e ) {
			return null;
		}
	};
	const remember = ( name, value ) => {
		try {
			window.localStorage.setItem( 'snn-tr-' + name, value );
		} catch ( e ) {} // Private window: it is asked again.
	};
	// A draft this person can say yes to: all of them, but a translator's own texts wait for somebody else.
	const checks = ( seg ) => !! seg.ai && ! ( seg.ai === 3 && data.waits );
	const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

	// The lengths search engines show; longer ones are cut off there.
	const LIMITS = { 'meta:_snn_seo_title': 60, 'meta:_snn_seo_description': 160 };

	// A formatted text of the website can get bold and italic; one of a plugin has only what its source has: formatting, or
	// placeholders to show.
	const isRich = ( seg ) => seg.type === 'rich' && ( !! seg.tags || data.adds || ( hasToken( seg.shown ) && ! seg.shown.includes( '\n' ) ) );

	// What a translation still needs before it can be saved: links and other tags the page counts on, and dynamic tags.
	function missing( seg, value ) {
		if ( isAddress( seg ) || ! value.trim() ) {
			return [];
		}
		const tags = seg.shown.split( TAGS ).filter( ( part, i ) => i % 2 && ! bare( value ).includes( bare( part ) ) );
		return unused( seg, value ).filter( ( u ) => u.need ).concat( tags.map( ( tag ) => ( { tag } ) ) );
	}

	/* What changed in the source: the words that went and the ones that came. */
	function diff( from, to ) {
		from = plain( from );
		to = plain( to );
		if ( from === to ) {
			return null;
		}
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
				before.push( a[ i++ ] );
				after.push( b[ j++ ] );
			} else if ( j < b.length && ( i === a.length || len[ i ][ j + 1 ] >= len[ i + 1 ][ j ] ) ) {
				after.push( el( 'ins', { key: 'i' + j }, b[ j++ ] ) );
			} else {
				before.push( el( 'del', { key: 'd' + i }, a[ i++ ] ) );
			}
		}
		return { before, after };
	}

	/* Links and addresses are optional: they never count as open. */
	const isAddress = ( seg ) => seg.type === 'url' || seg.type === 'slug';
	// The text an address is usually made from: the title of the page, the name of the category.
	const titleOf = ( key ) => ( key === 'post:slug' ? 'post:title' : key.replace( /\|slug$/, '|name' ) );

	/* One text */

	const NAMES = {
		new: __( 'To translate', 'snn' ),
		done: __( 'Translated', 'snn' ),
		changed: __( 'Source changed', 'snn' ),
		dirty: __( 'Typing…', 'snn' ),
		saving: __( 'Saving…', 'snn' ),
		error: __( 'Not saved', 'snn' ),
		ai: __( 'AI draft', 'snn' ),
		memory: __( 'From the memory: please check', 'snn' ),
		wait: data.waits ? __( 'Waits for a check', 'snn' ) : __( 'By a translator: please check', 'snn' ),
		ask: __( 'Has a note', 'snn' ),
		pack: data.lang === 'en' ? __( 'Original', 'snn' ) : __( 'Language pack', 'snn' ),
		same: __( 'Nothing to do: links and addresses are filled in by themselves', 'snn' ),
		working: __( 'AI is translating…', 'snn' ),
	};

	/* What needs a person has a button or a sign here; the words are for screen readers and the tooltip. */
	const SIGNS = { new: '○', done: '✓', changed: '!', dirty: '…', saving: '…', error: '!', lost: '!', ai: '✓', memory: '✓', wait: '✓', ask: '!', pack: '', same: '', working: '…' };

	// Where the browser cannot size a text field by its text, it is measured.
	const SIZED = window.CSS.supports( 'field-sizing', 'content' );

	const rowStatus = ( seg, state, lost ) =>
		state.working ? 'working' : state.error || state.aiError ? 'error' : state.saving ? 'saving' : state.dirty ? ( lost ? 'lost' : 'dirty' ) : seg.ask ? 'ask' : seg.ai === 3 ? 'wait' : seg.ai === 2 ? 'memory' : seg.ai ? 'ai' : seg.pack ? 'pack' : isAddress( seg ) && ! state.value ? 'same' : seg.status;
	const toConfirm = ( seg, state ) => ( seg.status === 'changed' || checks( seg ) ) && !! state.value && ! state.dirty;
	const confirmName = ( seg ) => ( seg.ai ? __( 'Looks good', 'snn' ) : __( 'Still correct', 'snn' ) );

	// What kind of text it is, when that is not plain from the text: "Button", "Alt text", "For 2, 3, 4 …". Not "Text".
	function tagOf( seg ) {
		if ( data.bundle ) {
			return seg.tag;
		}
		const parts = [ ...new Set( seg.label.split( ' · ' ) ) ].filter( ( part ) => part !== __( 'Text', 'snn' ) && part !== seg.group );
		return parts.join( ' · ' );
	}

	// One line of the list. Everything one can do with the text is in the bar at the bottom, so no row ever changes its
	// height while one works, and Tab goes from translation to translation.
	const Row = memo( function ( { seg, state, on, layout, act } ) {
		const ref = useRef();
		const value = state.value;
		useLayoutEffect( () => {
			const t = ref.current;
			if ( ! SIZED && t ) {
				t.style.height = 'auto';
				t.style.height = t.scrollHeight + 2 + 'px';
			}
		}, [ value, layout ] );

		const keys = ( e ) => {
			const m = e.ctrlKey || e.metaKey;
			if ( e.nativeEvent.isComposing || e.keyCode === 229 ) {
				return; // Enter picks a word of a Japanese, Chinese or Korean keyboard.
			}
			if ( e.key === 'Enter' && e.shiftKey && isRich( seg ) ) {
				e.preventDefault();
				e.currentTarget.snnTr.lineBreak();
			} else if ( e.key === 'Enter' && ( m || ( ! e.shiftKey && ! seg.shown.includes( '\n' ) ) ) ) {
				e.preventDefault();
				act.next( seg.key, m );
			} else if ( e.key === 'Tab' && ! m && ! e.altKey ) {
				if ( act.move( seg.key, e.shiftKey ? -1 : 1 ) ) {
					e.preventDefault();
				}
			} else if ( m && ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) ) {
				e.preventDefault();
				act.move( seg.key, e.key === 'ArrowDown' ? 1 : -1 );
			} else if ( e.altKey && ! m && e.code === 'KeyC' ) {
				e.preventDefault();
				act.fill( seg.key, seg.shown );
			} else if ( e.altKey && ! m && e.code === 'KeyM' ) {
				e.preventDefault();
				act.offer( seg.key );
			} else if ( m && e.key === '.' ) {
				e.preventDefault();
				act.tools();
			}
		};

		const lost = missing( seg, value );
		const status = rowStatus( seg, state, state.dirty && lost.length );
		const name = status === 'lost' ? __( 'Formatting missing', 'snn' ) : NAMES[ status ];
		const changes = seg.before ? diff( seg.before, seg.shown ) : null;
		const tag = tagOf( seg );
		const common = {
			className: 'snn-tr-field',
			dir: isAddress( seg ) || ! data.rtl ? 'ltr' : 'rtl',
			lang: data.lang,
			'aria-label': ( tag ? tag + ': ' : '' ) + plain( seg.shown ).slice( 0, 200 ),
			'aria-invalid': !! state.error,
			onFocus: () => act.focus( seg.key ),
			onBlur: () => act.leave( seg.key ),
			onKeyDown: keys,
		};
		return el(
			'div',
			{ className: 'snn-tr-row is-' + status + ( on ? ' is-on' : '' ), 'data-key': seg.key },
			el(
				'div',
				{ className: 'snn-tr-source', dir: 'auto', onClick: () => window.getSelection().isCollapsed && act.goTo( seg.key, 'nearest' ) },
				tag ? el( 'span', { className: 'snn-tr-tag', title: tag }, tag ) : null,
				changes ? changes.after : show( seg.shown, seg, lost.map( ( u ) => u.m ) ),
				seg.ask ? el( 'p', { className: 'snn-tr-ask' }, el( 'b', null, seg.ask.who + ': ' ), seg.ask.text ) : null,
				seg.before ? el( 'small', { className: 'snn-tr-was' }, changes ? [ __( 'Before:', 'snn' ) + ' ', ...changes.before ] : __( 'Only the formatting changed.', 'snn' ) ) : null
			),
			el(
				'div',
				{ className: 'snn-tr-target' },
				isRich( seg )
					? el( Field, { ...common, seg, value, 'aria-readonly': !! state.working, 'data-placeholder': __( 'Translate…', 'snn' ), onChange: ( text ) => act.change( seg.key, text ) } )
					: el( 'textarea', {
							...common,
							ref,
							rows: 1,
							value: seg.type === 'rich' ? unescape( value ) : value,
							readOnly: !! state.working,
							placeholder: seg.type === 'url' ? __( 'Same link', 'snn' ) : seg.type === 'slug' ? ( seg.key.startsWith( 'base:' ) ? __( 'Same address', 'snn' ) : __( 'Made from the title when you publish', 'snn' ) ) : __( 'Translate…', 'snn' ),
							onChange: ( e ) => act.change( seg.key, seg.type === 'rich' ? escape( e.target.value ) : e.target.value ),
					  } ),
				state.error || state.aiError ? el( 'p', { className: 'snn-tr-error', role: 'alert' }, state.error || state.aiError ) : null
			),
			toConfirm( seg, state )
				? el(
						'button',
						{ type: 'button', className: 'button button-small snn-tr-ok', tabIndex: -1, title: name + ' · ' + confirmName( seg ), 'aria-label': confirmName( seg ), onMouseDown: ( e ) => e.preventDefault(), onClick: () => act.confirm( seg.key ) },
						'✓'
				  )
				: el( 'span', { className: 'snn-tr-status', title: name }, el( 'i', { 'aria-hidden': true }, SIGNS[ status ] ), el( 'span', { className: 'screen-reader-text' }, name ) )
		);
	} );

	// The bar at the bottom: what the current text is, and what one can do with it. It keeps the cursor in the text.
	function Bar( { seg, state, at, total, same, aiBusy, nudge, offers, act } ) {
		const [ help, setHelp ] = useState( false );
		// The note a reviewer is writing: null while the field is closed.
		const [ note, setNote ] = useState( null );
		useEffect( () => setNote( null ), [ seg && seg.key ] );
		const sendNote = async () => {
			if ( await act.note( seg.key, note ) ) {
				setNote( null );
			}
		};
		const ref = useRef();
		const stay = ( e ) => e.preventDefault();
		const key = mod.replace( '+', '' );
		const kbd = ( ...k ) => k.map( ( x, i ) => el( 'kbd', { key: i }, x ) );
		const keys = ( e ) => {
			if ( e.target.matches( 'input' ) && e.key !== 'Escape' ) {
				return;
			}
			if ( e.key === 'Escape' && note !== null ) {
				setNote( null );
				act.goTo( seg.key );
			} else if ( e.key === 'Escape' ) {
				e.preventDefault();
				setHelp( false );
				if ( seg ) {
					act.goTo( seg.key );
				}
			} else if ( e.key === 'ArrowRight' || e.key === 'ArrowLeft' ) {
				const all = [ ...ref.current.querySelectorAll( 'button:not(:disabled)' ) ];
				const to = all[ all.indexOf( document.activeElement ) + ( e.key === 'ArrowRight' ? 1 : -1 ) ];
				if ( to ) {
					e.preventDefault();
					to.focus();
				}
			}
		};
		const lost = seg ? missing( seg, state.value ) : [];
		// Bold and italic have their own buttons; a line break is Shift+Enter.
		const free = seg && state.value ? unused( seg, state.value ).filter( ( u ) => ! u.need && ! [ 'bold', 'italic', 'break' ].includes( u.kind ) ) : [];
		const formats = seg && isRich( seg ) ? [ 'bold', 'italic' ].filter( ( kind ) => data.adds || Object.keys( seg.tags || {} ).some( ( m ) => kindOf( m, seg ) === kind ) ) : [];
		const nameOf = ( u ) => ( u.tag ? u.tag : ( u.kind === 'link' ? __( 'Link', 'snn' ) : u.kind ) + ( u.words ? ': ' + ( u.words.length > 30 ? u.words.slice( 0, 28 ) + '…' : u.words ) : '' ) );
		const limit = seg ? LIMITS[ seg.key ] : 0;
		const length = seg ? [ ...state.value ].length : 0;
		const button = ( label, onClick, { primary, ...more } = {} ) => el( 'button', { type: 'button', key: label, className: 'button button-small' + ( primary ? ' button-primary' : '' ), onMouseDown: stay, onClick, ...more }, label );
		return el(
			'div',
			{ className: 'snn-tr-bar-now' + ( nudge ? ' is-nudged' : '' ), ref, onKeyDown: keys, role: 'region', 'aria-label': __( 'Current text', 'snn' ) },
			help
				? el(
						'dl',
						{ className: 'snn-tr-help' },
						[
							[ [ 'Tab' ], __( 'Next text', 'snn' ) ],
							[ [ 'Shift', 'Tab' ], __( 'Previous text', 'snn' ) ],
							[ [ 'Enter' ], __( 'Done, go to the next', 'snn' ) ],
							[ [ 'Shift', 'Enter' ], __( 'New line', 'snn' ) ],
							[ [ key, 'Enter' ], __( 'Done, go to the next that needs work', 'snn' ) ],
							[ [ key, 'B' ], __( 'Bold', 'snn' ) ],
							[ [ key, 'I' ], __( 'Italic', 'snn' ) ],
							[ [ key === '⌘' ? '⌥' : 'Alt', 'C' ], __( 'Copy source', 'snn' ) ],
							data.memory ? [ [ key === '⌘' ? '⌥' : 'Alt', 'M' ], __( 'Use what the memory offers', 'snn' ) ] : null,
							[ [ key, '.' ], __( 'To the buttons of this bar, Esc goes back', 'snn' ) ],
						].filter( Boolean ).map( ( [ k, text ] ) => el( 'div', { key: text }, el( 'dt', null, kbd( ...k ) ), el( 'dd', null, text ) ) ),
						el(
							'div',
							{ className: 'snn-tr-colours' },
							el( 'dt', null, __( 'Colours', 'snn' ) ),
							[ [ 'bold', __( 'Bold', 'snn' ) ], [ 'italic', __( 'Italic', 'snn' ) ], [ 'link', __( 'Link', 'snn' ) ], [ 'code', __( 'Code, placeholder', 'snn' ) ], [ 'other', __( 'Other formatting', 'snn' ) ] ].map( ( [ kind, text ] ) => el( 'dd', { key: kind, 'data-f': kind }, text ) )
						)
				  )
				: null,
			seg && offers.length
				? el(
						'ul',
						{ className: 'snn-tr-offers', 'aria-label': __( 'From the memory', 'snn' ) },
						offers.map( ( o, i ) =>
							el(
								'li',
								{ key: o.id },
								el( 'b', { title: __( 'How much the remembered sentence is like this one', 'snn' ) }, o.percent + '%' ),
								el( 'span', { lang: data.lang, dir: 'auto' }, plain( o.target ), o.percent < 100 ? el( 'small', null, ( diff( o.source, seg.shown ) || { before: [ o.source ] } ).before ) : null ),
								button( __( 'Use', 'snn' ), () => act.fill( seg.key, o.target ), { key: 'use', title: i ? undefined : ( key === '⌘' ? '⌥' : 'Alt+' ) + 'M' } ),
								data.canForget ? el( 'button', { type: 'button', className: 'button-link', onMouseDown: stay, onClick: () => act.forget( seg.key, o.id ) }, __( 'Forget', 'snn' ) ) : null
							)
						)
				  )
				: null,
			seg && note !== null
				? el(
						'form',
						{
							className: 'snn-tr-noting',
							onSubmit: ( e ) => {
								e.preventDefault();
								sendNote();
							},
						},
						el( 'input', { type: 'text', autoFocus: true, maxLength: 1000, value: note, placeholder: __( 'What should be different?', 'snn' ), 'aria-label': __( 'Note for the translator', 'snn' ), onChange: ( e ) => setNote( e.target.value ) } ),
						el( 'button', { type: 'submit', className: 'button button-small button-primary', disabled: ! note.trim() && ! seg.ask }, __( 'Save note', 'snn' ) )
				  )
				: null,
			seg
				? el(
						'div',
						{ className: 'snn-tr-about' },
						lost.length
							? el(
									'div',
									{ className: 'snn-tr-lost' },
									lost.some( ( u ) => u.m ) ? __( 'Select the matching words, then click:', 'snn' ) : __( 'Still to place:', 'snn' ),
									lost.map( ( u ) => button( nameOf( u ), () => act.insert( seg.key, u ), { title: u.m ? seg.tags[ u.m ].tag : undefined, 'data-m': u.m, 'data-f': u.m ? colourOf( u.kind ) : 'code' } ) )
							  )
							: el(
									'span',
									{ className: 'snn-tr-what', title: seg.label + ( seg.note ? ' · ' + seg.note : '' ) },
									el( 'b', null, at + ' / ' + total.toLocaleString() ),
									seg.note ? el( 'em', null, seg.note ) : null,
									[ ...new Set( seg.label.split( ' · ' ) ) ].join( ' · ' )
							  ),
						limit && length
							? el( 'span', { className: 'snn-tr-length' + ( length > limit ? ' is-over' : '' ) }, length + ' / ' + limit + ( length > limit ? ' · ' + __( 'search engines may cut it off', 'snn' ) : '' ) )
							: null
				  )
				: el(
						'span',
						{ className: 'snn-tr-what' },
						/* translators: %s: number of texts */
						el( 'b', null, sprintf( _n( '%s text', '%s texts', total, 'snn' ), total.toLocaleString() ) ),
						__( 'Click a translation to start. Tab goes to the next one, everything is saved while you type.', 'snn' )
				  ),
			el(
				'div',
				{ className: 'snn-tr-tools' },
				formats.map( ( kind ) =>
					button( kind === 'bold' ? el( 'strong', null, 'B' ) : el( 'em', null, 'I' ), () => act.insert( seg.key, { m: kind } ), {
						key: kind,
						'data-f': kind,
						title: ( kind === 'bold' ? __( 'Bold', 'snn' ) : __( 'Italic', 'snn' ) ) + ' (' + key + '+' + ( kind === 'bold' ? 'B' : 'I' ) + ')',
						'aria-label': kind === 'bold' ? __( 'Bold', 'snn' ) : __( 'Italic', 'snn' ),
					} )
				),
				free.map( ( u ) => button( nameOf( u ), () => act.insert( seg.key, u ), { key: 'free' + u.m, 'data-m': u.m, 'data-f': colourOf( u.kind ), title: __( 'Formatting of the source, not used here. You can leave it out.', 'snn' ) + ' ' + seg.tags[ u.m ].tag } ) ),
				seg && toConfirm( seg, state ) ? button( '✓ ' + confirmName( seg ), () => act.confirm( seg.key ), { primary: true } ) : null,
				seg && seg.ask && data.waits && ! state.dirty ? button( __( 'Keep it as it is', 'snn' ), () => act.keepIt( seg.key ) ) : null,
				seg && data.review.on && data.canPublish && state.value && ! state.dirty && ! seg.part && note === null ? button( seg.ask ? __( 'Change the note', 'snn' ) : __( 'Write a note', 'snn' ), () => setNote( seg.ask ? seg.ask.text : '' ) ) : null,
				seg && state.undo ? button( __( 'Undo', 'snn' ), () => act.undo( seg.key ) ) : null,
				seg && same
					? /* translators: %d: number of texts */
					  button( sprintf( _n( 'Use for %d more with the same text', 'Use for %d more with the same text', same, 'snn' ), same ), () => act.spread( seg.key ) )
					: null,
				seg && data.ai && ! data.ai.missing && ! isAddress( seg )
					? button( state.value ? __( 'Translate again with AI', 'snn' ) : __( 'Translate with AI', 'snn' ), () => act.ai( seg.key ), { disabled: aiBusy } )
					: null,
				seg && seg.type === 'slug' && data.segments.some( ( s ) => s.key === titleOf( seg.key ) && s.type !== 'slug' ) ? button( seg.key === 'post:slug' ? __( 'Make from the title', 'snn' ) : __( 'Make from the name', 'snn' ), () => act.address( seg.key ) ) : null,
				seg && seg.mine && ! state.dirty ? button( __( 'Remove my text', 'snn' ), () => act.fill( seg.key, '' ) ) : null,
				seg && state.value !== seg.shown ? button( __( 'Copy source', 'snn' ), () => act.fill( seg.key, seg.shown ) ) : null,
				seg ? button( '↑', () => act.move( seg.key, -1 ), { disabled: at < 2, title: __( 'Previous text', 'snn' ), 'aria-label': __( 'Previous text', 'snn' ) } ) : null,
				seg ? button( '↓', () => act.move( seg.key, 1 ), { disabled: at >= total, title: __( 'Next text', 'snn' ), 'aria-label': __( 'Next text', 'snn' ) } ) : null,
				button( '?', () => setHelp( ! help ), { 'data-help': true, title: __( 'Keyboard shortcuts', 'snn' ), 'aria-label': __( 'Keyboard shortcuts', 'snn' ), 'aria-expanded': help } )
			)
		);
	}

	/* The editor */

	function Editor() {
		const [ segs, drawSegs ] = useState( data.segments );
		const [ rows, drawRows ] = useState( () => Object.fromEntries( data.segments.map( ( s ) => [ s.key, { value: s.target } ] ) ) );
		const [ filter, setFilterNow ] = useState( () => ( data.show === 'ask' && data.segments.some( ( s ) => s.ask ) ? 'ask' : data.show === 'ai' && data.segments.some( checks ) ? 'ai' : 'all' ) );
		const [ review, setReview ] = useState( data.review );
		const [ known, setKnown ] = useState( data.known );
		// What the memory offers: { text key: [ … ] }.
		const [ offers, setOffers ] = useState( {} );
		const [ search, setSearchNow ] = useState( () => ( data.segments.find( ( s ) => s.key === data.text ) || { shown: '' } ).shown );
		const [ area, setAreaNow ] = useState( '' );
		const [ limit, setLimit ] = useState( PAGE );
		// Texts worked on since the filter was chosen: they stay in the list although they no longer match it.
		const [ kept, setKept ] = useState( () => new Set() );
		const [ pending, drawPending ] = useState( data.unpublished );
		const [ online, setOnline ] = useState( data.live );
		// Of each component and pattern: pending, live, tick (publish it with the page), all (also list what this page does not show).
		const [ sharedNow, drawParts ] = useState( () => Object.fromEntries( data.shared.map( ( x ) => [ x.doc, { pending: x.pending, live: x.live, tick: true, all: false } ] ) ) );
		const [ publishing, setPublishing ] = useState( false );
		// { text, type: info, success or error, actions: [ label, function or address ] }
		const [ message, setMessage ] = useState( null );
		const [ width, setWidth ] = useState( 'desktop' );
		const [ showPreview, setShowPreviewNow ] = useState( () => window.innerWidth > 1100 && remembered( 'preview' ) !== 'off' );
		const setShowPreview = ( on ) => {
			remember( 'preview', on ? 'on' : 'off' );
			setShowPreviewNow( on );
		};
		const [ active, setActive ] = useState( '' );
		const [ nudge, setNudge ] = useState( false );
		const top = useRef();
		const more = useRef();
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
		live.current.parts = live.current.parts || sharedNow;
		live.current.pending = live.current.pending ?? pending;
		const setParts = ( fn ) => drawParts( ( live.current.parts = fn( live.current.parts ) ) );
		const setPending = ( on ) => drawPending( ( live.current.pending = on ) );
		const setSegs = ( fn ) => drawSegs( ( live.current.segs = fn( live.current.segs ) ) );
		const timers = useRef( {} );
		const queue = useRef( Promise.resolve() );
		const reload = useRef( null );
		const focused = useRef( '' );

		const segOf = ( key ) => live.current.segs.find( ( s ) => s.key === key );
		const patch = ( key, change ) => setRows( ( r ) => ( { ...r, [ key ]: { ...r[ key ], ...change } } ) );
		const say = ( text, type, actions ) => setMessage( text ? { text, type: type || 'info', actions: actions || [] } : null );
		// A new list is read from its start.
		const toStart = () => {
			// The header stays below the admin bar: so far up that it covers no text.
			const bar = document.getElementById( 'wpadminbar' );
			const y = root.getBoundingClientRect().top + window.scrollY - ( bar ? bar.offsetHeight : 0 );
			if ( window.scrollY > y ) {
				window.scrollTo( 0, y );
			}
		};
		const setFilter = ( id ) => {
			toStart();
			setKept( new Set() );
			setLimit( PAGE );
			setFilterNow( id );
		};
		const setSearch = ( text ) => {
			toStart();
			setKept( new Set() );
			setLimit( PAGE );
			setSearchNow( text );
		};
		const setArea = ( id ) => {
			toStart();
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

		// What is not online yet: the page itself, or a component or pattern in it.
		const touched = ( key ) => ( docOf( key ) === data.doc ? ( setPending( true ), ! data.canPublish && setReview( ( r ) => ( r.state === 'asked' ? { ...r, state: '' } : r ) ) ) : setParts( ( x ) => ( { ...x, [ docOf( key ) ]: { ...x[ docOf( key ) ], pending: true } } ) ) );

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
					const res = await post( 'save', { doc: docOf( key ), key: keyIn( key ), target: sent, hash: seg.hash, draft: row.draft || 0 } );
					setSegs( ( all ) => all.map( ( s ) => ( s.key === key ? { ...s, ...res, before: '', ask: undefined } : s ) ) );
					// Keep what was typed while the request ran.
					setRows( ( r ) => ( { ...r, [ key ]: { ...r[ key ], saving: false, value: r[ key ].value === sent ? res.target : r[ key ].value } } ) );
					touched( key );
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
			patch( key, { value, dirty: true, error: '', aiError: '', draft: 0 } );
			clearTimeout( timers.current[ key ] );
			timers.current[ key ] = setTimeout( () => saveIfWhole( key ), 1500 );
		};

		const snapshot = ( key ) => ( { value: live.current.rows[ key ].value, ai: Number( segOf( key ).ai || 0 ) } );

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
				const from = docOf( keys[ 0 ] ); // steps() never mixes documents.
				const res = await post( 'ai', { doc: from, keys: keys.map( keyIn ), replace } );
				const named = ( list ) => Object.fromEntries( Object.entries( list || {} ).map( ( [ k, v ] ) => [ inDoc( from, k ), v ] ) );
				const saved = named( res.saved );
				const errors = named( res.errors );
				setSegs( ( all ) => all.map( ( s ) => ( saved[ s.key ] ? { ...s, ...saved[ s.key ], before: '', ask: undefined } : s ) ) );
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
					touched( keys[ 0 ] );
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

		const open = ( list ) => list.filter( ( s ) => ! isAddress( s ) && s.status !== 'done' );

		// The open texts in steps the service can answer in one go. Equal texts share a step, so they are paid for once.
		const steps = () => {
			const list = open( scope() ).filter( ( s ) => ! isDirty( s.key ) );
			const first = {};
			const same = ( s ) => ( s.part || '' ) + s.hash;
			list.forEach( ( s, i ) => ( first[ same( s ) ] = first[ same( s ) ] ?? i ) );
			const out = [];
			let chars = 0;
			const order = [ ...new Set( list.map( ( s ) => s.part || '' ) ) ];
			list.map( ( s, i ) => [ first[ same( s ) ], i, s ] )
				.sort( ( a, b ) => order.indexOf( a[ 2 ].part || '' ) - order.indexOf( b[ 2 ].part || '' ) || a[ 0 ] - b[ 0 ] || a[ 1 ] - b[ 1 ] )
				.forEach( ( [ , , s ] ) => {
					const last = out[ out.length - 1 ];
					if ( ! last || docOf( last[ 0 ] ) !== docOf( s.key ) || last.length >= data.ai.batch || chars + s.shown.length > data.ai.chars ) {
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
			// What the memory knows is not paid for again. When it cannot be asked, the AI does it all.
			const remembered = known ? await takeKnown().catch( () => 0 ) : 0;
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
			if ( remembered ) {
				/* translators: %d: number of texts */
				text.push( sprintf( _n( '%d text came from the memory.', '%d texts came from the memory.', remembered, 'snn' ), remembered ) );
			}
			if ( saved || ( ! problem && ! remembered ) ) {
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
			if ( saved || remembered ) {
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
				const ok = new Set();
				for ( const from of new Set( keys.map( docOf ) ) ) {
					const res = await post( 'approve', { doc: from, keys: keys.filter( ( k ) => docOf( k ) === from ).map( keyIn ) } );
					res.approved.forEach( ( k ) => ok.add( inDoc( from, k ) ) );
				}
				setSegs( ( all ) => all.map( ( s ) => ( ok.has( s.key ) ? { ...s, ai: data.waits ? 3 : 0, ask: undefined } : s ) ) );
				setKept( new Set() );
				/* translators: %d: number of texts */
				say( sprintf( _n( '%d draft marked as checked.', '%d drafts marked as checked.', ok.size, 'snn' ), ok.size ), 'success' );
			} catch ( e ) {
				say( e.message, 'error' );
			}
		};

		/* The memory and the review */

		// Texts whose very sentence was translated on another page: as drafts, a person still looks at them.
		const takeKnown = async () => {
			let n = 0;
			const keys = open( live.current.segs ).filter( ( s ) => ! isDirty( s.key ) ).map( ( s ) => s.key );
			for ( const from of new Set( keys.map( docOf ) ) ) {
				const res = await post( 'memory', { doc: from, keys: keys.filter( ( k ) => docOf( k ) === from ).map( keyIn ) } );
				const saved = Object.fromEntries( Object.entries( res.saved || {} ).map( ( [ k, v ] ) => [ inDoc( from, k ), v ] ) );
				const list = Object.keys( saved );
				if ( list.length ) {
					n += list.length;
					setSegs( ( all ) => all.map( ( s ) => ( saved[ s.key ] ? { ...s, ...saved[ s.key ], before: '', ask: undefined } : s ) ) );
					setRows( ( r ) => ( { ...r, ...Object.fromEntries( list.map( ( k ) => [ k, { ...r[ k ], value: saved[ k ].target, dirty: false, error: '', aiError: '' } ] ) ) } ) );
					touched( list[ 0 ] );
				}
			}
			setKnown( 0 );
			refreshPreview();
			return n;
		};
		const fillKnown = async () => {
			say( '' );
			try {
				await saveAll();
				const n = await takeKnown();
				/* translators: %d: number of texts */
				say( sprintf( _n( '%d text was filled in from the memory.', '%d texts were filled in from the memory.', n, 'snn' ), n ), 'info', n ? [ [ __( 'Check them', 'snn' ), () => setFilter( 'ai' ) ] ] : [] );
			} catch ( e ) {
				say( e.message, 'error' );
			}
		};

		const askOffers = async ( key ) => {
			const seg = segOf( key );
			if ( ! data.memory || ! seg || isAddress( seg ) || ( seg.status === 'done' && ! seg.ai ) || offers[ key ] ) {
				return;
			}
			setOffers( ( o ) => ( { ...o, [ key ]: [] } ) );
			try {
				const res = await post( 'memory', { doc: docOf( key ), key: keyIn( key ) } );
				setOffers( ( o ) => ( { ...o, [ key ]: res.offers } ) );
			} catch ( e ) {} // The memory is a help: without it one just types.
		};

		// A translator is done, or a reviewer sends it back.
		const sendFor = async ( route ) => {
			setPublishing( true );
			try {
				await saveAll();
				if ( Object.values( live.current.rows ).some( ( r ) => r.dirty || r.error ) ) {
					setFilter( 'open' );
					Object.keys( live.current.rows ).filter( isDirty ).forEach( keep );
					throw new Error( __( 'Some texts could not be saved. They are listed below with the reason.', 'snn' ) );
				}
				setReview( await post( route, {} ) );
				if ( route === 'ask' ) {
					// Its complete components and patterns go along.
					for ( const x of data.shared.filter( ( y ) => y.can && ! y.publish && live.current.parts[ y.doc ].pending ) ) {
						await post( 'ask', { doc: x.doc } ).catch( () => {} );
					}
				}
				say( route === 'ask' ? __( 'Sent. Somebody checks it and publishes it.', 'snn' ) : __( 'Sent back with your notes.', 'snn' ), 'success' );
			} catch ( e ) {
				say( e.message, 'error' );
			}
			setPublishing( false );
		};

		/* Moving about */

		const textarea = ( key ) => document.querySelector( '.snn-tr-row[data-key="' + window.CSS.escape( key ) + '"] .snn-tr-field' );

		// The cursor goes to the end of the text. With the keyboard the list moves only as far as it must.
		const goTo = ( key, block ) => {
			const field = textarea( key );
			if ( field ) {
				field.closest( '.snn-tr-row' ).scrollIntoView( { block: block || 'center' } );
				field.focus( { preventScroll: true } );
				if ( field.setSelectionRange ) {
					field.setSelectionRange( field.value.length, field.value.length );
				} else {
					window.getSelection().selectAllChildren( field );
					window.getSelection().collapseToEnd();
				}
			}
		};

		const needle = search.trim().toLowerCase();
		const matches = ( s ) => {
			const row = rows[ s.key ];
			const byFilter = {
				all: true,
				open: ( ! isAddress( s ) && s.status !== 'done' ) || !! ( row.error || row.aiError ),
				changed: s.status === 'changed',
				ai: checks( s ),
				ask: !! s.ask,
				mine: s.mine,
			};
			return ( ! s.away || sharedNow[ s.part ].all ) && byFilter[ filter ] && ( area === '' || String( s.area ) === area ) && ( ! needle || ( s.shown + ' ' + row.value + ' ' + s.label ).toLowerCase().includes( needle ) );
		};
		const visible = useMemo( () => segs.filter( ( s ) => kept.has( s.key ) || matches( s ) ), [ segs, rows, kept, filter, needle, area, sharedNow ] );
		live.current.visible = visible;
		const listed = visible.slice( 0, limit );

		// To the next text of the list; $work: to the next one that needs a person (untranslated, changed, a draft or one with a note).
		// Returns false when there is none.
		const move = ( key, step, work ) => {
			const list = visible.map( ( s ) => s.key );
			for ( let i = list.indexOf( key ) + step; i >= 0 && i < list.length; i += step ) {
				const seg = segOf( list[ i ] );
				if ( ! work || checks( seg ) || ( seg.ask && data.waits ) || ( seg.status !== 'done' && ! isAddress( seg ) ) ) {
					if ( i >= limit ) {
						setLimit( i + PAGE );
						setTimeout( () => goTo( list[ i ], 'nearest' ) );
					} else {
						goTo( list[ i ], work ? 'center' : 'nearest' ); // At once: two quick Tabs are two texts.
					}
					return true;
				}
			}
			if ( work ) {
				say( __( 'That was the last one in this list.', 'snn' ) );
			}
			return false;
		};

		const point = ( key ) => {
			const id = elementId( key );
			if ( ( id || keyIn( key ).startsWith( 'text:' ) ) && frame.current ) {
				const text = plain( live.current.rows[ key ].value || segOf( key ).shown );
				frame.current.contentWindow.postMessage( { snnTrShow: id, text }, window.location.origin );
			}
		};

		// One object for all rows: a row is drawn again only when its own text changes, also on a page with many hundreds.
		const act = useRef( {} ).current;
		const now = useRef();
		now.current = {
			change,
			address: ( key ) => {
				const title = live.current.rows[ titleOf( key ) ].value;
				if ( title.trim() ) {
					fill( key, title );
				} else {
					say( __( 'Translate the title first.', 'snn' ) );
				}
			},
			fill,
			undo,
			move,
			goTo,
			// Enter: done with this text. One that still misses a marker keeps the cursor, and the bar shows what to place.
			next: ( key, work ) => {
				if ( missing( segOf( key ), live.current.rows[ key ].value ).length ) {
					setNudge( true );
					setTimeout( () => setNudge( false ), 600 );
					return;
				}
				now.current.confirm( key );
				move( key, 1, work );
			},
			tools: () => {
				const first = document.querySelector( '.snn-tr-bar-now button:not(:disabled)' );
				if ( first ) {
					first.focus();
				}
			},
			// Formatting around the selected words, or a dynamic tag at the cursor.
			insert: ( key, what ) => {
				const t = textarea( key );
				if ( t.snnTr ) {
					t.focus();
					if ( what.tag ) {
						t.snnTr.insert( what.tag );
					} else {
						t.snnTr.format( what.m );
					}
					return;
				}
				t.focus();
				t.setRangeText( what.tag, t.selectionStart, t.selectionEnd, 'end' );
				change( key, t.value );
			},
			ai: aiRow,
			keepIt: ( key ) => {
				keep( key );
				save( key, true );
			},
			offer: ( key ) => offers[ key ] && offers[ key ][ 0 ] && fill( key, offers[ key ][ 0 ].target ),
			forget: async ( key, id ) => {
				try {
					await post( 'forget', { id } );
					setOffers( ( o ) => ( { ...o, [ key ]: o[ key ].filter( ( x ) => x.id !== id ) } ) );
				} catch ( e ) {
					say( e.message, 'error' );
				}
			},
			note: async ( key, text ) => {
				try {
					await post( 'note', { doc: docOf( key ), key: keyIn( key ), text } );
					setSegs( ( all ) => all.map( ( s ) => ( s.key === key ? { ...s, ai: text.trim() ? 3 : s.ai, ask: text.trim() ? { text: text.trim(), who: __( 'You', 'snn' ) } : undefined } : s ) ) );
					keep( key );
					return true;
				} catch ( e ) {
					say( e.message, 'error' );
					return false;
				}
			},
			confirm: ( key ) => {
				keep( key );
				const seg = segOf( key );
				if ( isDirty( key ) || ( live.current.rows[ key ].value && ( checks( seg ) || seg.status === 'changed' ) ) ) {
					patch( key, { draft: 0 } );
					save( key, true );
				}
			},
			leave: ( key ) => isDirty( key ) && saveIfWhole( key ),
			focus: ( key ) => {
				focused.current = key;
				setActive( key );
				keep( key );
				point( key );
				askOffers( key );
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
				// From the innermost element outwards. A second copy of a component has -2 behind its IDs.
				const near = e.data.snnTr.flatMap( ( x ) => list.filter( ( s ) => elementId( s.key ) && ( elementId( s.key ) === x || ( s.part && elementId( s.key ) === x.replace( /-\d+$/, '' ) ) ) ) );
				const texts = e.data.texts || [];
				const shows = ( s ) => texts.includes( plain( s.shown ) ) || ( s.target && texts.includes( plain( s.target ) ) );
				const hit = near.find( shows ) || list.find( ( s ) => keyIn( s.key ).startsWith( 'text:' ) && shows( s ) ) || near.find( ( s ) => ! s.part );
				if ( ! hit ) {
					say(
						data.parts.length
							? __( 'That text does not belong to this page itself. Look under "Also on this page".', 'snn' )
							: __( 'That text cannot be translated here.', 'snn' )
					);
					return;
				}
				const key = hit.key;
				if ( hit.away ) {
					setParts( ( x ) => ( { ...x, [ hit.part ]: { ...x[ hit.part ], all: true } } ) );
				}
				if ( ! textarea( key ) ) {
					setFilter( 'all' );
					setSearchNow( '' );
				}
				setLimit( ( n ) => Math.max( n, list.indexOf( hit ) + PAGE ) );
				setTimeout( () => {
					goTo( key );
					// Safari leaves the cursor in the preview when the row was only just drawn.
					setTimeout( () => {
						if ( document.activeElement === frame.current ) {
							frame.current.blur();
							goTo( key );
						}
					}, 60 );
				} );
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
		// The headings and the preview stick right below the header, whatever its height; the bar stays above a phone's keyboard.
		useEffect( () => {
			const style = root.style;
			const watch = new ResizeObserver( () => style.setProperty( '--head', top.current.offsetHeight + 'px' ) );
			watch.observe( top.current );
			const view = window.visualViewport;
			const keyboard = () => style.setProperty( '--keyboard', Math.max( 0, Math.round( window.innerHeight - view.height - view.offsetTop ) ) + 'px' );
			if ( view ) {
				view.addEventListener( 'resize', keyboard );
				view.addEventListener( 'scroll', keyboard );
			}
			return () => {
				watch.disconnect();
				if ( view ) {
					view.removeEventListener( 'resize', keyboard );
					view.removeEventListener( 'scroll', keyboard );
				}
			};
		}, [] );
		// The next hundred rows come before one reaches the end.
		useEffect( () => {
			if ( ! more.current ) {
				return;
			}
			const watch = new window.IntersectionObserver( ( all ) => all.some( ( x ) => x.isIntersecting ) && setLimit( ( n ) => n + PAGE ), { rootMargin: '600px' } );
			watch.observe( more.current );
			return () => watch.disconnect();
		}, [ limit, visible.length > limit ] );
		// Good news leaves by itself.
		useEffect( () => {
			if ( ! message || message.type !== 'success' ) {
				return;
			}
			const timer = setTimeout( () => setMessage( ( m ) => ( m === message ? null : m ) ), 10000 );
			return () => clearTimeout( timer );
		}, [ message ] );

		/* Publishing */

		// Counted again only when a text was saved: going from text to text stays quick with ten thousand of them.
		const { counted, done, drafts, allDrafts, notes, changed, mine, twins } = useMemo( () => {
			const own = segs.filter( ( s ) => ! isAddress( s ) && ! s.part );
			const same = {};
			segs.forEach( ( s ) => ( same[ s.type + s.hash ] = ( same[ s.type + s.hash ] || 0 ) + 1 ) );
			return {
				counted: own,
				done: own.filter( ( s ) => s.status === 'done' ).length,
				drafts: own.filter( ( s ) => s.ai ).length,
				allDrafts: segs.filter( ( s ) => checks( s ) && ! s.away ).length,
				notes: segs.filter( ( s ) => s.ask && ! s.away ).length,
				changed: segs.filter( ( s ) => s.status === 'changed' && ! s.away ).length,
				mine: segs.filter( ( s ) => s.mine ).length,
				twins: same,
			};
		}, [ segs ] );
		const unsaved = Object.values( rows ).some( ( r ) => r.dirty );
		const saving = Object.values( rows ).some( ( r ) => r.saving );

		// To the next open text of the page, wherever it is: filter and search give way.
		const nextOpen = ( part ) => {
			const all = live.current.segs;
			const from = all.findIndex( ( s ) => s.key === focused.current );
			const pageOpen = all.some( ( s ) => ! s.part && ! isAddress( s ) && s.status !== 'done' && ! isDirty( s.key ) );
			const isOpen = ( s ) => ! isAddress( s ) && s.status !== 'done' && ! isDirty( s.key ) && ( part ? s.part === part && ( ! s.away || live.current.parts[ part ].all ) : ! s.away && ( ! pageOpen || ! s.part ) );
			const next = all.slice( from + 1 ).find( isOpen ) || all.find( isOpen );
			if ( ! next ) {
				return;
			}
			if ( ! textarea( next.key ) ) {
				setFilter( 'all' );
				setSearchNow( '' );
				setAreaNow( '' );
				setLimit( ( n ) => Math.max( n, all.indexOf( next ) + PAGE ) );
			}
			setTimeout( () => goTo( next.key ) );
		};
		const leftIn = ( list ) => list.filter( ( s ) => ! s.part && ! isAddress( s ) && s.status !== 'done' ).length;
		const blocked = ( n ) =>
			/* translators: %d: number of texts */
			say( sprintf( _n( '%d text is still open. You can publish when everything is translated.', '%d texts are still open. You can publish when everything is translated.', n, 'snn' ), n ), 'info', [ [ __( 'Go to the next one', 'snn' ), () => nextOpen(), true ] ] );

		// With a review on, nothing goes online that nobody has checked.
		const unchecked = review.on ? segs.filter( ( s ) => s.ai && ! s.part ).length : 0;
		const uncheckedNow = ( n ) =>
			/* translators: %d: number of texts */
			say( sprintf( _n( '%d text still has to be checked.', '%d texts still have to be checked.', n, 'snn' ), n ), 'info', [ [ __( 'Check them', 'snn' ), () => setFilter( 'ai' ) ] ] );

		const publish = async () => {
			setPublishing( true );
			try {
				await saveAll();
				const missingNow = leftIn( live.current.segs );
				if ( data.whole && missingNow && ! Object.values( live.current.rows ).some( ( r ) => r.dirty || r.error ) ) {
					blocked( missingNow );
					setPublishing( false );
					return;
				}
				if ( Object.values( live.current.rows ).some( ( r ) => r.dirty || r.error ) ) {
					setFilter( 'open' );
					Object.keys( live.current.rows ).filter( isDirty ).forEach( keep );
					throw new Error( __( 'Not published: some texts could not be saved. They are listed below with the reason.', 'snn' ) );
				}
				const also = data.shared.filter( ( x ) => canGo( x ) && live.current.parts[ x.doc ].tick );
				const res = live.current.pending || ! also.length || ! online ? await post( 'publish', {} ) : {};
				for ( const x of also ) {
					await post( 'publish', { doc: x.doc } );
					setParts( ( all ) => ( { ...all, [ x.doc ]: { ...all[ x.doc ], pending: false, live: true } } ) );
				}
				Object.entries( res.addresses || {} ).forEach( ( [ key, value ] ) => {
					if ( segOf( key ) && ! live.current.rows[ key ].value ) {
						patch( key, { value } );
						setSegs( ( list ) => list.map( ( s ) => ( s.key === key ? { ...s, target: value, status: 'done' } : s ) ) );
					}
				} );
				const view = res.view || data.view;
				data.view = data.view && view;
				setPending( false );
				setReview( ( r ) => ( { ...r, state: '' } ) );
				const all = live.current.segs.filter( ( s ) => ! isAddress( s ) && ! s.part );
				const none = data.bundle ? all.every( ( s ) => ! s.mine ) : all.every( ( s ) => ! s.target );
				const left = all.filter( ( s ) => s.status === 'new' ).length;
				const shared = data.shared.filter( ( x ) => ! also.includes( x ) && notOnline( x ) ).concat( data.parts.filter( ( p ) => p.own && ( p.done < p.total || ! p.live ) ) );
				setOnline( ! none );
				say(
					data.bundle ? ( none ? __( 'Published. There are no texts of yours: the plugin shows its own.', 'snn' ) : __( 'Published. The website and the admin area show your texts now.', 'snn' ) ) : [
						none ? __( 'Published without any translation: visitors see the source.', 'snn' ) : __( 'Published. Visitors see this translation now.', 'snn' ),
						/* translators: 1: number of texts, 2: language */
						/* translators: %s: names of components */
						also.length ? sprintf( __( 'Also published: %s.', 'snn' ), also.map( ( x ) => x.title ).join( ', ' ) ) : '',
						// Components, patterns and the header are translated on their own.
						shared.length ? /* translators: %s: names */ sprintf( __( 'Still in the source language on this page: %s.', 'snn' ), shared.map( ( p ) => p.title ).join( ', ' ) ) : '',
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
		const sameCount = ( s ) => ( twins[ s.type + s.hash ] > 1 && s.status === 'done' && ! s.ai && ! rows[ s.key ].dirty ? sameAs( s, segs, rows ).length : 0 );

		const openCount = useMemo( () => segs.filter( ( s ) => ! s.away && ( ( ! isAddress( s ) && s.status !== 'done' ) || rows[ s.key ].error || rows[ s.key ].aiError ) ).length, [ segs, rows ] );
		const listedDrafts = visible.filter( ( s ) => checks( s ) && ! s.ask && ! rows[ s.key ].dirty ).map( ( s ) => s.key );
		const toTranslate = open( data.bundle ? visible : segs ).length;
		const current = visible.find( ( s ) => s.key === active );
		const total = counted.length;
		const left = total - done;
		// 100 only when nothing is left.
		const percent = total ? Math.floor( ( 100 * done ) / total ) : 100;
		const stale = counted.filter( ( s ) => s.status === 'changed' ).length;
		const stop100 = data.whole && left > 0;
		const openOf = ( x, away ) => ( x.can ? live.current.segs.filter( ( s ) => s.part === x.doc && !! s.away === away && ! isAddress( s ) && s.status !== 'done' ).length : away ? 0 : x.open );
		// Complete, and not online as it is now.
		const canGo = ( x ) => x.publish && x.can && live.current.parts[ x.doc ].pending && ! openOf( x, false ) && ! openOf( x, true ) && ! ( review.on && live.current.segs.some( ( s ) => s.part === x.doc && s.ai ) );
		const notOnline = ( x ) => openOf( x, false ) > 0 || ! live.current.parts[ x.doc ].live;
		const usedOn = ( n ) =>
			n > 1
				? /* translators: %d: number of pages */ sprintf( _n( 'Used on %d page. A change shows on all of them.', 'Used on %d pages. A change shows on all of them.', n, 'snn' ), n )
				: __( 'Used on one page.', 'snn' );
		const showAll = ( id, all ) => setParts( ( x ) => ( { ...x, [ id ]: { ...x[ id ], all } } ) );
		const goReady = data.shared.filter( ( x ) => canGo( x ) );
		const goTicked = goReady.filter( ( x ) => sharedNow[ x.doc ].tick );
		// What visitors will still read in the source language, and what goes online together with the page.
		const sharedLine = () => {
			const lines = data.shared.flatMap( ( x ) => {
				const here = openOf( x, false );
				const away = openOf( x, true );
				if ( here ) {
					return [
						el(
							'span',
							{ key: x.doc, className: 'is-open' },
							/* translators: 1: component, 2: number of texts */
							sprintf( _n( '%1$s: %2$d text still shows in the source language', '%1$s: %2$d texts still show in the source language', here, 'snn' ), x.title, here ),
							x.can ? el( 'button', { type: 'button', className: 'button-link', onClick: () => nextOpen( x.doc ) }, __( 'Go to it', 'snn' ) ) : ' · ' + __( 'someone with more rights has to translate it', 'snn' )
						),
					];
				}
				if ( away && sharedNow[ x.doc ].pending ) {
					return [
						el(
							'span',
							{ key: x.doc, className: 'is-open' },
							/* translators: 1: component, 2: number of texts */
							sprintf( _n( '%1$s goes online when %2$d more text is done, which this page does not show', '%1$s goes online when %2$d more texts are done, which this page does not show', away, 'snn' ), x.title, away ),
							el(
								'button',
								{
									type: 'button',
									className: 'button-link',
									onClick: () => {
										showAll( x.doc, true );
										setTimeout( () => nextOpen( x.doc ), 50 );
									},
								},
								__( 'Show them', 'snn' )
							)
						),
					];
				}
				return canGo( x )
					? [
							el(
								'label',
								{ key: x.doc },
								el( 'input', { type: 'checkbox', checked: sharedNow[ x.doc ].tick, onChange: ( e ) => setParts( ( all ) => ( { ...all, [ x.doc ]: { ...all[ x.doc ], tick: e.target.checked } } ) ) } ),
								/* translators: %s: component */
								sprintf( __( 'Also publish %s', 'snn' ), x.title ),
								/* translators: %d: number of pages */
								el( 'em', null, sprintf( _n( 'used on %d page', 'used on %d pages', x.used, 'snn' ), x.used ) )
							),
					  ]
					: [];
			} );
			return lines.length ? el( 'div', { className: 'snn-tr-shared-line', role: 'group', 'aria-label': __( 'Shared parts of this page', 'snn' ) }, lines ) : null;
		};
		const groupHead = ( g, key ) => {
			const x = g.name.startsWith( 'shared:' ) && partOf( g.name.slice( 7 ) );
			if ( ! x ) {
				return el( 'h2', { key }, g.name );
			}
			const away = segs.filter( ( s ) => s.part === x.doc && s.away ).length;
			return el(
				'h2',
				{ key, className: 'is-shared' },
				el( 'span', { className: 'dashicons dashicons-admin-links', 'aria-hidden': true } ),
				/* translators: %s: component */
				el( 'b', null, sprintf( __( 'Shared: %s', 'snn' ), x.title ) ),
				el( 'span', null, usedOn( x.used ) ),
				away
					? el( 'button', { type: 'button', className: 'button-link', 'aria-expanded': sharedNow[ x.doc ].all, onClick: () => showAll( x.doc, ! sharedNow[ x.doc ].all ) },
							sharedNow[ x.doc ].all
								? __( 'Only the texts of this page', 'snn' )
								: /* translators: %d: number of texts */ sprintf( _n( '%d more text, not on this page', '%d more texts, not on this page', away, 'snn' ), away )
					  )
					: null,
				el( 'a', { href: x.url }, __( 'Open alone', 'snn' ) )
			);
		};
		/* translators: 1: translated, 2: all */
		const progressText = sprintf( __( '%1$s of %2$s texts', 'snn' ), done.toLocaleString(), total.toLocaleString() );
		const progress = () =>
			el(
				'div',
				{ className: 'snn-tr-progress' + ( left ? '' : ' is-full' ) },
				el( 'strong', null, percent + '%' ),
				el(
					'div',
					{ className: 'snn-tr-parts-bar', role: 'progressbar', 'aria-label': __( 'Translated', 'snn' ), 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': percent, 'aria-valuetext': progressText },
					[ [ 'done', done - drafts, __( 'Translated', 'snn' ) ], [ 'ai', drafts, __( 'To check', 'snn' ) ], [ 'changed', stale, __( 'Source changed', 'snn' ) ], [ 'new', left - stale, __( 'To translate', 'snn' ) ] ].map( ( [ id, n, label ] ) =>
						el( 'b', { key: id, className: 'is-' + id, title: label + ': ' + n.toLocaleString(), style: { flexGrow: n, minWidth: n ? 4 : 0 } } )
					)
				),
				el( 'span', null, progressText ),
				left
					? /* translators: %s: number of texts */
					  el( 'button', { type: 'button', className: 'button button-small', onClick: () => nextOpen() }, sprintf( _n( '%s left: go to it', '%s left: next one', left, 'snn' ), left.toLocaleString() ) )
					: el( 'span', { className: 'snn-tr-ready' + ( unchecked && data.canPublish ? ' is-check' : '' ) }, unchecked && data.canPublish ? /* translators: %d: number of texts */ sprintf( __( '%d to check', 'snn' ), unchecked ) : '✓ ' + ( ( pending || goTicked.length ) && data.canPublish ? __( 'Ready to publish', 'snn' ) : __( 'Complete', 'snn' ) ) )
			);

		const tab = ( id, label, count ) =>
			el( 'button', { type: 'button', className: filter === id ? 'is-on' : '', 'aria-pressed': filter === id, onClick: () => setFilter( id ) }, label, el( 'b', null, count.toLocaleString() ) );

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
				{ className: 'snn-tr-top', ref: top },
				el(
					'div',
					{ className: 'snn-tr-head' },
					el( 'a', { href: data.back, className: 'snn-tr-back', 'aria-label': data.backTo ? /* translators: %s: page */ sprintf( __( 'Back to %s', 'snn' ), data.backTo ) : __( 'Back to all content', 'snn' ), title: data.backTo || undefined }, '←' ),
					el(
						'div',
						{ className: 'snn-tr-title' },
						el( 'h1', null, data.title ),
						el(
							'div',
							null,
							el( 'span', { className: 'snn-tr-live' + ( online ? ' is-on' : '' ) }, online ? ( pending ? __( 'Online, with unpublished changes', 'snn' ) : __( 'Online', 'snn' ) ) : __( 'Not published', 'snn' ) ),
							el( 'em', { className: 'snn-tr-saved', role: 'status' }, saving ? __( 'Saving…', 'snn' ) : unsaved ? __( 'Not saved yet', 'snn' ) : __( 'Saved', 'snn' ) ),
							null !== data.used ? el( 'span', null, data.used ? usedOn( data.used ) : __( 'Not used on any page.', 'snn' ) ) : null,
							online && data.view ? el( 'a', { href: data.view, target: '_blank', rel: 'noopener' }, __( 'View page', 'snn' ) ) : null,
							online && data.canPublish ? el( 'button', { type: 'button', className: 'button-link', onClick: takeOffline }, __( 'Take offline', 'snn' ) ) : null,
							data.bundle
								? el(
										'span',
										{ className: 'snn-tr-file' },
										el( 'a', { href: data.bundle.export }, __( 'Export .po', 'snn' ) ),
										el( 'label', null, __( 'Import .po', 'snn' ), el( 'input', { type: 'file', accept: '.po', onChange: importPo } ) ),
										data.bundle.old ? el( 'a', { href: data.back, className: 'is-changed' }, __( 'Updated: scan it again', 'snn' ) ) : null
								  )
								: null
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
					data.preview
						? el( 'button', { type: 'button', className: 'button', 'aria-pressed': showPreview, onClick: () => setShowPreview( ! showPreview ) }, showPreview ? __( 'Hide preview', 'snn' ) : __( 'Preview', 'snn' ) )
						: null,
					known && toTranslate && ! aiRun
						? el(
								'button',
								{ type: 'button', className: 'button snn-tr-known', disabled: aiOne || publishing, onClick: fillKnown, title: __( 'Sentences you have translated on other pages', 'snn' ) },
								/* translators: %d: number of texts */
								sprintf( __( 'Fill %d from memory', 'snn' ), known )
						  )
						: null,
					aiControl(),
					data.canPublish
						? el(
								'button',
								{
									type: 'button',
									className: 'button button-primary' + ( stop100 || unchecked ? ' is-waiting' : '' ),
									disabled: publishing || !! aiRun || ( ! stop100 && ! pending && ! unsaved && ! goTicked.length ),
									// Not switched off: a click says why it waits, and leads to the next open text.
									'aria-disabled': stop100 || unchecked > 0,
									title: stop100 ? __( 'You can publish when everything is translated.', 'snn' ) : undefined,
									onClick: () => ( stop100 && ! unsaved ? blocked( left ) : unchecked && ! unsaved ? uncheckedNow( unchecked ) : publish() ),
								},
								publishing ? __( 'Publishing…', 'snn' ) : __( 'Publish', 'snn' )
						  )
						: ! data.bundle && data.whole
						? el(
								'button',
								{
									type: 'button',
									className: 'button button-primary' + ( stop100 || allDrafts || notes ? ' is-waiting' : '' ),
									disabled: publishing || !! aiRun || ( review.state === 'asked' && ! unsaved ) || ( ! pending && ! unsaved ),
									'aria-disabled': stop100 || allDrafts > 0 || notes > 0,
									onClick: () =>
										stop100 && ! unsaved ? blocked( left ) : allDrafts && ! unsaved ? uncheckedNow( allDrafts ) : notes && ! unsaved ? setFilter( 'ask' ) : sendFor( 'ask' ),
								},
								review.state === 'asked' && ! unsaved ? __( 'Sent for a check', 'snn' ) : __( 'Send for a check', 'snn' )
						  )
						: null
				),
				total ? progress() : null,
				sharedLine(),
				review.state === 'asked' && data.canPublish
					? el(
							'div',
							{ className: 'snn-tr-shared-line snn-tr-asked' },
							/* translators: 1: person, 2: day */
							el( 'span', null, sprintf( __( '%1$s asked for a check on %2$s.', 'snn' ), review.who, review.when ) ),
							allDrafts && filter !== 'ai' ? el( 'button', { type: 'button', className: 'button button-small', onClick: () => setFilter( 'ai' ) }, __( 'Start', 'snn' ) ) : null,
							notes
								? /* translators: %d: number of notes */
								  el( 'button', { type: 'button', className: 'button button-small', disabled: publishing, onClick: () => sendFor( 'back' ) }, sprintf( _n( 'Send back with %d note', 'Send back with %d notes', notes, 'snn' ), notes ) )
								: null
					  )
					: null,
				el(
					'div',
					{ className: 'snn-tr-filters' },
					tab( 'all', __( 'All', 'snn' ), segs.filter( ( s ) => ! s.away || sharedNow[ s.part ].all ).length ),
					tab( 'open', __( 'Needs work', 'snn' ), openCount ),
					changed || filter === 'changed' ? tab( 'changed', __( 'Source changed', 'snn' ), changed ) : null,
					allDrafts || filter === 'ai' ? tab( 'ai', __( 'To check', 'snn' ), allDrafts ) : null,
					notes || filter === 'ask' ? tab( 'ask', __( 'Notes', 'snn' ), notes ) : null,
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
							el( 'span', null, sprintf( __( 'Read each draft: %s confirms it and goes to the next.', 'snn' ), 'Enter' ) ),
							/* translators: %d: number of drafts */
							el( 'button', { type: 'button', className: 'button button-small', onClick: () => approve( listedDrafts ) }, sprintf( _n( 'Mark %d as checked', 'Mark all %d as checked', listedDrafts.length, 'snn' ), listedDrafts.length ) )
					  )
					: null,
			),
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
					groups.map( ( g, i ) =>
						el(
							'section',
							{ key: g.name + i },
							groupHead( g ),
							g.items.map( ( seg ) => el( Row, { key: seg.key, seg, state: rows[ seg.key ], on: seg.key === active, layout, act } ) )
						)
					),
					visible.length > limit
						? el(
								'p',
								{ className: 'snn-tr-more', ref: more },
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
					segs.length ? el( Bar, { seg: current, state: current && rows[ current.key ], at: current ? visible.indexOf( current ) + 1 : 0, total: visible.length, same: current ? sameCount( current ) : 0, aiBusy: aiOne || !! aiRun, nudge, offers: ( current && ( current.status !== 'done' || current.ai ) && ! rows[ current.key ].dirty && offers[ current.key ] ) || [], act } ) : null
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
			),
				message
					? el(
							'div',
							{ className: 'snn-tr-message is-' + message.type, role: message.type === 'error' ? 'alert' : 'status' },
							el( 'p', null, message.text ),
							message.actions.map( ( [ label, to, stay ] ) =>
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
													if ( ! stay ) {
														window.scrollTo( 0, 0 );
													}
												},
											},
											label
									  )
							),
							el( 'button', { type: 'button', className: 'snn-tr-close', 'aria-label': __( 'Close', 'snn' ), onClick: () => say( '' ) }, '×' )
					  )
					: null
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

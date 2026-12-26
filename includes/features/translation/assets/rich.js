/**
 * Formatted text for the translation editor: a text with markers ("Ship <1>faster</1>", see text.php) shown and edited
 * as what it is: bold, italic, links, line breaks. No build step; used by editor.js as window.snnTrRich.
 *
 *   Field   an editable text. It gives and takes the text with markers; the browser's own bold, pasted styles and HTML
 *           never get into it: only the tags of the source and, on the website, bold, italic and line breaks.
 *   show()  the same for reading (the source).
 *
 * seg.tags, from SNN_TR_Text::rules(): marker number => { tag, name, need, once }.
 */
( function () {
	const { createElement: el, useLayoutEffect, useRef } = wp.element;
	const data = window.snnTranslation || {};

	const MARKER = /(<\/?\d+\/?>|<\/?[bi]>|<br\/>)/;
	const LITERAL = /&lt;(\/?\d+\/?|\/?[bi]|br\/)&gt;/g;
	const WRITTEN = /<(\/?\d+\/?|\/?[bi]|br\/)>/g;
	// Text that only looks like a marker ("Press <1>") is kept as &lt;1&gt;.
	const unescape = ( text ) => text.replace( LITERAL, '<$1>' );
	const escape = ( text ) => text.replace( WRITTEN, '&lt;$1&gt;' );
	const plain = ( text ) => unescape( text.split( MARKER ).map( ( part, i ) => ( i % 2 ? ( /^<(br|\d+)\/>$/.test( part ) ? ' ' : '' ) : part ) ).join( '' ) ).replace( /\s+/g, ' ' ).trim();

	/** What a marker is: bold, italic, link, break, or the name of its tag. */
	function kindOf( m, seg ) {
		if ( m === 'b' || m === 'i' || m === 'br' ) {
			return { b: 'bold', i: 'italic', br: 'break' }[ m ];
		}
		const name = ( ( seg.tags || {} )[ m ] || {} ).name || '';
		return { strong: 'bold', b: 'bold', em: 'italic', i: 'italic', a: 'link', br: 'break' }[ name ] || name;
	}
	// The element that shows it. A link is a span: a click must not follow it.
	const SAME = [ 'u', 's', 'del', 'ins', 'small', 'big', 'sub', 'sup', 'mark', 'code', 'kbd' ];
	function elementOf( m, seg ) {
		const kind = kindOf( m, seg );
		return kind === 'bold' ? 'strong' : kind === 'italic' ? 'em' : SAME.includes( kind ) ? kind : 'span';
	}
	const classOf = ( m, seg ) => ( kindOf( m, seg ) === 'link' ? 'is-link' : elementOf( m, seg ) === 'span' ? 'is-tag' : undefined );
	// The colour of a piece, the same in the source and in the translation (admin.css): one per kind, never one per tag.
	const colourOf = ( kind ) => ( [ 'bold', 'italic', 'link' ].includes( kind ) ? kind : [ 'code', 'kbd' ].includes( kind ) ? 'code' : 'other' );
	const titleOf = ( m, seg ) => ( ( seg.tags || {} )[ m ] || {} ).tag;

	/** Text with markers as a tree: strings and { m, kids } ( kids null: stands alone, as a line break or an image ). */
	function parse( text ) {
		const top = { kids: [] };
		const open = [ top ];
		text.split( MARKER ).forEach( ( part, i ) => {
			const into = open[ open.length - 1 ].kids;
			if ( ! ( i % 2 ) ) {
				if ( part ) {
					into.push( unescape( part ) );
				}
				return;
			}
			const m = part.replace( /[<>/]/g, '' );
			if ( part[ 1 ] === '/' ) {
				if ( open.length > 1 && open[ open.length - 1 ].m === m ) {
					open.pop();
				}
			} else if ( part.endsWith( '/>' ) || ! text.includes( '</' + m + '>' ) ) {
				into.push( { m, kids: null, open: ! part.endsWith( '/>' ) } );
			} else {
				const node = { m, kids: [] };
				into.push( node );
				open.push( node );
			}
		} );
		return top.kids;
	}

	/* For reading */

	const TOKEN = /(\{\{\/?\w+\/?\}\}|\{[a-z][a-z0-9_]*(?::[^{}]*)?(?:\s+@(?:'[^']*'|"[^"]*"|[^{}'"])*)?\s*\}|%(?:\d+\$)?[-+0']*\d*(?:\.\d+)?[bcdeEfFgGosuxX](?![a-z]))/;
	// Placeholders stand out: they must be in the translation as they are.
	const isToken = ( part ) => part[ 0 ] === '{' || data.bundle || data.doc === 'strings';
	const hasToken = ( text ) => text.split( TOKEN ).some( ( part, i ) => i % 2 && isToken( part ) );
	const words = ( text, key ) => text.split( TOKEN ).map( ( part, i ) => ( i % 2 && isToken( part ) ? el( 'code', { key: key + '-' + i, 'data-f': 'code' }, part ) : part ) );

	/** lost: the markers the translation still needs; they stand out. */
	function show( text, seg, lost = [] ) {
		const walk = ( nodes, at ) =>
			nodes.map( ( node, i ) => {
				const key = at + '.' + i;
				if ( typeof node === 'string' ) {
					return words( node, key );
				}
				const kind = kindOf( node.m, seg );
				const about = { key, 'data-m': node.m, 'data-f': colourOf( kind ), 'data-lost': lost.includes( node.m ) ? '' : undefined, title: titleOf( node.m, seg ) };
				if ( node.kids === null ) {
					return kind === 'break' ? el( 'br', { key } ) : el( 'span', { ...about, className: 'is-alone' }, kind || node.m );
				}
				return el( elementOf( node.m, seg ), { ...about, className: classOf( node.m, seg ) }, walk( node.kids, key ) );
			} );
		return walk( parse( text ), '' );
	}

	/** The words inside a marker of the source, for its button. */
	function wordsOf( m, seg ) {
		const part = seg.shown.split( '<' + m + '>' )[ 1 ];
		return part ? plain( part.split( '</' + m + '>' )[ 0 ] ) : '';
	}

	/** The markers of the source that a translation does not have: { m, kind, need, words }. */
	function unused( seg, value ) {
		return Object.keys( seg.tags || {} )
			.filter( ( m ) => ! value.includes( '<' + m + '>' ) && ! value.includes( '<' + m + '/>' ) )
			.map( ( m ) => ( { m, kind: kindOf( m, seg ), need: seg.tags[ m ].need, words: wordsOf( m, seg ) } ) );
	}

	/* For editing */

	function build( nodes, seg, into ) {
		nodes.forEach( ( node ) => {
			if ( typeof node === 'string' ) {
				into.append( node );
				return;
			}
			into.append( element( node.m, seg, node.kids, node.open ) );
		} );
	}

	function element( m, seg, kids, open ) {
		const alone = ! kids;
		const br = alone && kindOf( m, seg ) === 'break';
		const node = document.createElement( br ? 'br' : alone ? 'span' : elementOf( m, seg ) );
		node.dataset.m = m;
		if ( ! br ) {
			node.dataset.f = colourOf( kindOf( m, seg ) );
		}
		const title = titleOf( m, seg );
		if ( title ) {
			node.title = title;
		}
		if ( alone && ! br ) {
			node.className = 'is-alone';
			node.contentEditable = 'false';
			node.textContent = kindOf( m, seg ) || m;
			if ( open ) {
				node.dataset.open = '1';
			}
		} else if ( kids ) {
			node.className = classOf( m, seg ) || '';
			build( kids, seg, node );
		}
		return node;
	}

	/** The field as text with markers. What is not ours (a style the browser made up) leaves only its words. */
	function read( root ) {
		const walk = ( node ) => {
			let out = '';
			node.childNodes.forEach( ( n ) => {
				if ( n.nodeType === 3 ) {
					out += escape( n.data );
					return;
				}
				const m = n.dataset && n.dataset.m;
				if ( n.nodeName === 'BR' ) {
					// The browser keeps one at the end of a field, so that its last line can be reached.
					out += m ? ( m === 'br' ? '<br/>' : '<' + m + '/>' ) : '';
				} else if ( n.nodeType !== 1 ) {
					return;
				} else if ( n.className === 'is-alone' ) {
					out += '<' + m + ( n.dataset.open ? '>' : '/>' );
				} else {
					const inside = walk( n );
					out += m && inside ? '<' + m + '>' + inside + '</' + m + '>' : inside;
				}
			} );
			return out;
		};
		// Two pieces of the same formatting side by side are one.
		return walk( root ).replace( /<\/(\d+|[bi])><\1>/g, '' );
	}

	/* The same piece on the other side: under the mouse, or where the cursor is. */

	let lit = [];
	function light( from ) {
		const near = from && ( from.nodeType === 1 ? from : from.parentElement );
		const piece = near && near.closest( '.snn-tr [data-m]' );
		const row = piece && ( piece.closest( '.snn-tr-row' ) || document.querySelector( '.snn-tr-row.is-on' ) );
		const now = row ? [ ...row.querySelectorAll( '[data-m="' + piece.dataset.m + '"]' ) ] : [];
		lit.forEach( ( n ) => now.includes( n ) || n.removeAttribute( 'data-on' ) );
		now.forEach( ( n ) => n.setAttribute( 'data-on', '' ) );
		lit = now;
	}
	const atCursor = () => {
		const at = window.getSelection().anchorNode;
		const field = at && ( at.nodeType === 1 ? at : at.parentElement );
		light( field && field.closest( '.snn-tr-field' ) ? at : null );
	};
	document.addEventListener( 'selectionchange', atCursor );
	document.addEventListener( 'mouseover', ( e ) => ( e.target.closest( '.snn-tr [data-m]' ) ? light( e.target ) : lit.length && atCursor() ) );

	// Placeholders in a field are painted, not wrapped: they stay ordinary text to type in.
	const tokens = window.Highlight && window.CSS.highlights ? new window.Highlight() : null;
	if ( tokens ) {
		window.CSS.highlights.set( 'snn-tr-code', tokens );
	}
	function paint( root, old ) {
		const now = [];
		if ( tokens ) {
			old.forEach( ( range ) => tokens.delete( range ) );
			const walk = root && document.createTreeWalker( root, 4 );
			for ( let n = walk && walk.nextNode(); n; n = walk.nextNode() ) {
				let at = 0;
				n.data.split( TOKEN ).forEach( ( part, i ) => {
					if ( i % 2 && isToken( part ) ) {
						const range = document.createRange();
						range.setStart( n, at );
						range.setEnd( n, at + part.length );
						tokens.add( range );
						now.push( range );
					}
					at += part.length;
				} );
			}
		}
		return now;
	}

	const inside = ( root, node ) => root === node || root.contains( node );

	function rangeIn( root ) {
		const s = window.getSelection();
		return s.rangeCount && inside( root, s.getRangeAt( 0 ).commonAncestorContainer ) ? s.getRangeAt( 0 ) : null;
	}

	function select( range ) {
		const s = window.getSelection();
		s.removeAllRanges();
		s.addRange( range );
	}

	// The cursor as a number of characters, to find it again after the field was drawn anew.
	function caret( root ) {
		const range = rangeIn( root );
		if ( ! range ) {
			return -1;
		}
		const all = document.createRange();
		all.setStart( root, 0 );
		all.setEnd( range.endContainer, range.endOffset );
		return all.toString().length;
	}
	function place( root, at ) {
		const range = document.createRange();
		range.selectNodeContents( root );
		range.collapse( false );
		if ( at >= 0 ) {
			const walk = document.createTreeWalker( root, 4 );
			for ( let left = at, n = walk.nextNode(); n; n = walk.nextNode() ) {
				if ( left <= n.length ) {
					range.setStart( n, left );
					range.collapse( true );
					break;
				}
				left -= n.length;
			}
		} else if ( root.lastChild && root.lastChild.nodeName === 'BR' && ! root.lastChild.dataset.m ) {
			range.setStartBefore( root.lastChild );
			range.collapse( true );
		}
		select( range );
	}

	const Field = ( { seg, value, onChange, api, ...props } ) => {
		const ref = useRef();
		const state = useRef( {} ).current;
		state.seg = seg.tags ? seg : { ...seg, tags: {} };
		state.change = onChange;

		if ( ! state.start ) {
			// What the field holds, as last read or drawn; and its own undo, as the browser's does not know our changes.
			Object.assign( state, { value: null, past: [], next: [], time: 0, range: null, tokens: [] } );

			state.draw = ( text, at ) => {
				const root = ref.current;
				root.replaceChildren();
				build( parse( text ), state.seg, root );
				state.tidy();
				state.value = text;
				if ( document.activeElement === root ) {
					place( root, at === undefined ? -1 : at );
				}
			};
			state.tidy = () => {
				const root = ref.current;
				// The browser may leave an empty piece of text behind what was put in.
				while ( root.lastChild && root.lastChild.nodeType === 3 && ! root.lastChild.data ) {
					root.lastChild.remove();
				}
				const last = root.lastChild;
				if ( last && last.nodeName === 'BR' && last.dataset.m ) {
					root.append( document.createElement( 'br' ) );
				}
				root.toggleAttribute( 'data-empty', ! read( root ) );
				state.tokens = paint( root, state.tokens );
			};
			// Takes over what is in the field now. $step: undo goes back to before this change.
			state.take = ( step ) => {
				const text = read( ref.current );
				if ( text === state.value ) {
					return;
				}
				const now = Date.now();
				if ( step || now - state.time > 600 ) {
					state.past.push( [ state.value, state.at ] );
				}
				state.time = step ? 0 : now;
				state.next = [];
				state.value = text;
				state.at = caret( ref.current );
				state.tidy();
				state.change( text );
			};
			state.go = ( from, to ) => {
				const step = from.pop();
				if ( step ) {
					to.push( [ state.value, caret( ref.current ) ] );
					state.time = 0;
					state.draw( step[ 0 ], step[ 1 ] );
					state.change( step[ 0 ] );
				}
			};
			state.insert = ( node ) => {
				const range = rangeIn( ref.current );
				if ( ! range ) {
					return;
				}
				range.deleteContents();
				node.normalize(); // Without empty pieces of text.
				const last = node.nodeType === 11 ? node.lastChild : node;
				if ( last ) {
					range.insertNode( node );
					state.tidy(); // First: behind a line break at the very end there is no place for the cursor.
					if ( inside( ref.current, last ) ) {
						range.setStartAfter( last );
						range.collapse( true );
					} else {
						range.selectNodeContents( ref.current );
						range.collapse( false );
					}
					select( range );
				}
				state.take( true );
			};
			// A line break: one of the source that is still free, or a new one.
			state.lineBreak = () => {
				const breaks = Object.keys( state.seg.tags || {} ).filter( ( m ) => kindOf( m, state.seg ) === 'break' );
				const free = breaks.find( ( m ) => ! state.value.includes( '<' + m + '/>' ) ) || ( data.adds ? 'br' : breaks[ 0 ] );
				state.insert( free ? element( free, state.seg ) : document.createTextNode( '\n' ) );
			};

			/*
			 * Puts formatting around the selected words, or takes it off when they have it. $what: a marker number of the
			 * source, 'bold' or 'italic'. Bold is the source's own bold as long as that is free, so its colour and class stay.
			 */
			state.format = ( what ) => {
				const root = ref.current;
				if ( document.activeElement !== root ) {
					root.focus();
				}
				let range = rangeIn( root );
				if ( state.range && inside( root, state.range.commonAncestorContainer ) ) {
					range = state.range;
				}
				if ( ! range ) {
					return;
				}
				const { seg: now } = state;
				const kind = what === 'bold' || what === 'italic' ? what : kindOf( what, now );
				const up = ( node, test ) => {
					for ( let n = node; n && n !== root; n = n.parentNode ) {
						if ( n.dataset && n.dataset.m && test( n ) ) {
							return n;
						}
					}
					return null;
				};
				if ( ( now.tags[ what ] || {} ).name !== undefined && ! now.shown.includes( '</' + what + '>' ) ) {
					select( range );
					if ( kind === 'break' ) {
						state.insert( element( what, now ) );
					} else {
						state.insert( element( what, now, null, now.shown.includes( '<' + what + '>' ) ) );
					}
					return;
				}
				// Already so: off again.
				const has = up( range.commonAncestorContainer, ( n ) => kindOf( n.dataset.m, now ) === kind );
				if ( has && ( what === kind || has.dataset.m === String( what ) ) ) {
					const first = has.firstChild;
					const last = has.lastChild;
					has.replaceWith( ...has.childNodes );
					if ( first ) {
						range.setStartBefore( first );
						range.setEndAfter( last );
						select( range );
					}
					state.take( true );
					return;
				}
				let m = String( what );
				if ( what === kind ) {
					const own = Object.keys( now.tags ).filter( ( k ) => kindOf( k, now ) === kind && now.shown.includes( '</' + k + '>' ) );
					m = own.find( ( k ) => ! state.value.includes( '<' + k + '>' ) ) || ( data.adds ? { bold: 'b', italic: 'i' }[ kind ] : own.find( ( k ) => ! now.tags[ k ].once ) );
					if ( ! m ) {
						return;
					}
				}
				if ( range.collapsed ) {
					// No selection: the word at the cursor.
					const n = range.startContainer;
					const text = n.nodeType === 3 ? n.data : '';
					const from = text.slice( 0, range.startOffset ).search( /[^\s]*$/ );
					const to = range.startOffset + text.slice( range.startOffset ).search( /\s|$/ );
					if ( text && to > from ) {
						range.setStart( n, from );
						range.setEnd( n, to );
					} else {
						range.insertNode( document.createTextNode( wordsOf( m, now ) || '…' ) );
					}
				}
				// The spaces at its ends stay outside, and a link is never cut in two.
				const s = range.startContainer;
				const e = range.endContainer;
				if ( s.nodeType === 3 && e.nodeType === 3 ) {
					while ( range.startOffset < s.length && /\s/.test( s.data[ range.startOffset ] ) && ! ( s === e && range.startOffset + 1 >= range.endOffset ) ) {
						range.setStart( s, range.startOffset + 1 );
					}
					while ( range.endOffset > 1 && /\s/.test( e.data[ range.endOffset - 1 ] ) && ! ( s === e && range.endOffset - 1 <= range.startOffset ) ) {
						range.setEnd( e, range.endOffset - 1 );
					}
				}
				const whole = ( n ) => ( now.tags[ n.dataset.m ] || {} ).need && ! n.contains( range.commonAncestorContainer );
				for ( let n = up( range.startContainer, whole ); n; n = up( range.startContainer, whole ) ) {
					range.setStartBefore( n );
				}
				for ( let n = up( range.endContainer, whole ); n; n = up( range.endContainer, whole ) ) {
					range.setEndAfter( n );
				}
				const node = element( m, now, [] );
				node.append( range.extractContents() );
				node.querySelectorAll( '[data-m]' ).forEach( ( n ) => kindOf( n.dataset.m, now ) === kind && n.replaceWith( ...n.childNodes ) );
				range.insertNode( node );
				root.querySelectorAll( '[data-m]:not(br):empty' ).forEach( ( n ) => n.remove() );
				root.normalize();
				range.selectNodeContents( node );
				select( range );
				state.take( true );
			};

			// What is pasted leaves its styles behind. Bold and italic come along where they are allowed, and so do our own
			// markers when the text comes from a field with the same ones.
			state.paste = ( clip ) => {
				const html = clip.getData( 'text/html' );
				const now = state.seg;
				if ( ! html ) {
					state.insert( document.createTextNode( clip.getData( 'text/plain' ).replace( /\s*\r?\n\s*/g, now.shown.includes( '\n' ) ? '\n' : ' ' ) ) );
					return;
				}
				const page = new window.DOMParser().parseFromString( html, 'text/html' );
				page.querySelectorAll( 'style, script, title' ).forEach( ( n ) => n.remove() );
				const walk = ( node ) => {
					const out = document.createDocumentFragment();
					node.childNodes.forEach( ( n ) => {
						if ( n.nodeType === 3 ) {
							// Safari and Word write the spaces next to formatting as &nbsp;. One inside a text (10 kg) is meant.
							out.append( n.data.replace( /[^\S\u00a0]*\n[^\S\u00a0]*/g, ' ' ).replace( /^\u00a0|\u00a0$/g, ' ' ) );
						} else if ( n.nodeType === 1 ) {
							const own = n.dataset.m;
							const kids = walk( n );
							const known = own && ( now.tags[ own ] || ( data.adds && [ 'b', 'i', 'br' ].includes( own ) ) );
							const free = known && ( ! now.tags[ own ] || ! now.tags[ own ].once || ! state.value.includes( '<' + own ) );
							const style = n.getAttribute( 'style' ) || '';
							// Google Docs wraps everything in <b style="font-weight:normal">.
							const bold = /^(STRONG|B|H[1-6])$/.test( n.nodeName ) ? ! /font-weight:\s*(normal|400)/.test( style ) : /font-weight:\s*(bold|[6-9]00)/.test( style );
							const m = free ? own : ! own && data.adds && bold ? 'b' : ! own && data.adds && ( /^(EM|I)$/.test( n.nodeName ) || /font-style:\s*italic/.test( style ) ) ? 'i' : '';
							if ( n.nodeName === 'BR' ) {
								if ( m ) {
									out.append( element( m, now ) );
								} else {
									out.append( ' ' );
								}
							} else if ( n.className === 'is-alone' ) {
								if ( m ) {
									out.append( element( m, now, null, n.dataset.open ) );
								}
							} else if ( m && kids.textContent.trim() ) {
								const wrap = element( m, now, [] );
								wrap.append( kids );
								out.append( wrap );
							} else {
								out.append( kids );
							}
						}
					} );
					return out;
				};
				state.insert( walk( page.body ) );
			};
			state.start = true;
		}

		useLayoutEffect( () => {
			if ( value !== state.value ) {
				state.draw( value );
			}
		}, [ value ] );

		useLayoutEffect( () => {
			const root = ref.current;
			const typed = ( e ) => {
				const how = e.inputType;
				if ( how === 'formatBold' || how === 'formatItalic' ) {
					e.preventDefault();
					if ( state.can( how === 'formatBold' ? 'bold' : 'italic' ) ) {
						state.format( how === 'formatBold' ? 'bold' : 'italic' );
					}
				} else if ( how === 'historyUndo' || how === 'historyRedo' ) {
					e.preventDefault();
					state.go( how === 'historyUndo' ? state.past : state.next, how === 'historyUndo' ? state.next : state.past );
				} else if ( how === 'insertParagraph' || how === 'insertLineBreak' ) {
					e.preventDefault(); // Where a phone's keyboard sends no key.
					state.lineBreak();
				} else if ( how.startsWith( 'format' ) || how === 'insertFromDrop' || how === 'insertLink' ) {
					e.preventDefault();
				}
			};
			const moved = () => {
				const range = rangeIn( root );
				if ( range ) {
					state.range = range.cloneRange();
				}
			};
			state.can = ( kind ) => data.adds || Object.keys( state.seg.tags ).some( ( m ) => kindOf( m, state.seg ) === kind );
			root.addEventListener( 'beforeinput', typed );
			document.addEventListener( 'selectionchange', moved );
			// For the bar: editor.js finds the field and calls these.
			root.snnTr = { format: state.format, lineBreak: state.lineBreak, insert: ( text ) => state.insert( document.createTextNode( text ) ) };
			return () => {
				root.removeEventListener( 'beforeinput', typed );
				document.removeEventListener( 'selectionchange', moved );
				paint( null, state.tokens );
			};
		}, [] );

		return el( 'div', {
			...props,
			ref,
			role: 'textbox',
			'aria-multiline': true,
			contentEditable: ! props[ 'aria-readonly' ],
			suppressContentEditableWarning: true,
			onInput: () => state.take(),
			onPaste: ( e ) => {
				e.preventDefault();
				state.paste( e.clipboardData );
			},
			onKeyDown: ( e ) => {
				const m = ( e.ctrlKey || e.metaKey ) && ! e.altKey;
				const key = e.key.toLowerCase();
				if ( m && ( key === 'b' || key === 'i' ) && ! e.shiftKey ) {
					e.preventDefault();
					if ( state.can( key === 'b' ? 'bold' : 'italic' ) ) {
						state.format( key === 'b' ? 'bold' : 'italic' );
					}
				} else if ( m && ( key === 'z' || key === 'y' ) ) {
					e.preventDefault();
					const back = key === 'z' && ! e.shiftKey;
					state.go( back ? state.past : state.next, back ? state.next : state.past );
				} else if ( m && key === 'u' ) {
					e.preventDefault();
				} else if ( props.onKeyDown ) {
					props.onKeyDown( e );
				}
			},
		} );
	};

	window.snnTrRich = { Field, show, plain, unused, kindOf, colourOf, hasToken, escape, unescape };
} )();

/**
 * The History of the Global styles window: earlier versions of the design (Global styles, classes, global CSS), what is
 * different in each, and putting one back. Server: includes/block/features/design-history.php.
 *
 * window.snnDesignHistory.open( host, options ) draws it over the window. options:
 *   unsaved   true when the window or the editor holds design changes that are not saved: a version can be looked at, not
 *             put back, because the next save would overwrite it
 *   restored  called after a version was put back, with the text to show
 */
( function () {
	'use strict';

	var cfg = window.snnDesignHistoryData || {};
	var t = cfg.i18n || {};

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'text' ) {
				node.textContent = value;
			} else if ( key === 'click' ) {
				node.addEventListener( 'click', value );
			} else {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function button( text, click, primary ) {
		return el( 'button', { type: 'button', class: 'snn-gs-button snn-gs-small' + ( primary ? ' snn-gs-primary' : '' ), text: text, click: click } );
	}

	function link( text, click, label ) {
		return el( 'button', { type: 'button', class: 'snn-gs-link', text: text, 'aria-label': label || null, click: click } );
	}

	function api( path, options ) {
		return window.wp.apiFetch( Object.assign( { url: cfg.restUrl + path }, options || {} ) );
	}

	/** "Today, 14:05", "Yesterday, 9:12", else the date. */
	function when( iso ) {
		var date = new Date( iso );
		var now = new Date();
		var day = function ( d ) {
			return new Date( d.getFullYear(), d.getMonth(), d.getDate() ).getTime();
		};
		var days = Math.round( ( day( now ) - day( date ) ) / 864e5 );
		var lang = cfg.lang || undefined;
		var time = date.toLocaleTimeString( lang, { hour: 'numeric', minute: '2-digit' } );
		if ( days === 0 ) {
			return t.today + ', ' + time;
		}
		if ( days === 1 ) {
			return t.yesterday + ', ' + time;
		}
		return date.toLocaleDateString( lang, { day: 'numeric', month: 'short', year: date.getFullYear() === now.getFullYear() ? undefined : 'numeric' } ) + ', ' + time;
	}

	function open( host, options ) {
		var opener = document.activeElement;
		var body = el( 'div', { class: 'snn-dh-body' } );
		var status = el( 'p', { class: 'snn-gs-hint snn-dh-status', role: 'status', 'aria-live': 'polite' } );
		var title = el( 'h3', { text: t.title, tabindex: '-1' } );
		var box = el( 'div', { class: 'snn-dh', role: 'dialog', 'aria-modal': 'true', 'aria-label': t.title }, [
			el( 'div', { class: 'snn-dh-head' }, [ title, el( 'button', { type: 'button', class: 'snn-gs-close', 'aria-label': t.close, text: '×', click: close } ) ] ),
			status,
			body,
		] );
		var back = el( 'div', { class: 'snn-gs-import-back snn-dh-back' }, [ box ] );
		var versions = [];
		var labels = {};

		function close() {
			back.remove();
			if ( opener && opener.isConnected ) {
				opener.focus();
			}
		}

		function say( text, error ) {
			status.textContent = text || '';
			status.classList.toggle( 'is-error', !! error );
		}

		function failed( error ) {
			say( ( error && error.message ) || t.failed, true );
		}

		back.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				event.stopPropagation();
				close();
				return;
			}
			if ( event.key !== 'Tab' ) {
				return;
			}
			event.stopPropagation(); // The window behind keeps its own Tab circle.
			var items = Array.prototype.filter.call( box.querySelectorAll( 'button, input' ), function ( node ) {
				return ! node.disabled && node.getClientRects().length;
			} );
			var first = items[ 0 ];
			var last = items[ items.length - 1 ];
			if ( event.shiftKey && ( document.activeElement === first || document.activeElement === title ) ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && document.activeElement === last ) {
				event.preventDefault();
				first.focus();
			}
		} );
		back.addEventListener( 'mousedown', function ( event ) {
			event.stopPropagation(); // A click beside it closes the history, not the window.
			if ( event.target === back ) {
				close();
			}
		} );

		/* The list */

		function nameForm( value, save, cancel ) {
			var input = el( 'input', { type: 'text', class: 'snn-dh-name', maxlength: '100', value: value, placeholder: t.namePlaceholder, 'aria-label': t.name } );
			var form = el( 'form', { class: 'snn-dh-form' }, [ input, el( 'button', { type: 'submit', class: 'snn-gs-button snn-gs-small', text: t.save } ), cancel ? button( t.cancel, cancel ) : null ] );
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				save( input.value.trim() );
			} );
			window.setTimeout( function () {
				if ( cancel ) {
					input.focus();
				}
			}, 0 );
			return form;
		}

		function take( data ) {
			versions = data.versions;
			drawList();
		}

		function row( v ) {
			var who = v.by ? ( v.source === 'mcp' ? t.byAi.replace( '%s', v.by ) : v.by ) : '';
			var text = v.source === 'restore' ? t.restoredRow + ( v.text ? ' ' + v.text : '' ) : v.text;
			var item = el( 'li', { class: 'snn-dh-row' + ( v.now ? ' is-now' : '' ) + ( v.name ? ' is-named' : '' ), 'data-id': v.id } );
			var naming = function () {
				var old = item.querySelector( '.snn-dh-actions' );
				old.replaceWith( nameForm( v.name, function ( name ) {
					api( '/' + v.id, { method: 'POST', data: { name: name } } ).then( function ( data ) {
						say( name ? t.named : t.unnamed );
						take( data );
					} ).catch( failed );
				}, drawList ) );
			};
			item.appendChild( el( 'div', { class: 'snn-dh-what' }, [
				v.name ? el( 'strong', { class: 'snn-dh-label', text: v.name } ) : null,
				el( 'p', { class: 'snn-dh-meta' }, [
					el( 'time', { datetime: v.time, title: new Date( v.time ).toLocaleString(), text: when( v.time ) } ),
					who ? ' · ' + who : '',
					v.now ? el( 'span', { class: 'snn-dh-now', text: t.now } ) : null,
				] ),
				el( 'p', { class: 'snn-dh-text', text: text } ),
			] ) );
			item.appendChild( el( 'div', { class: 'snn-dh-actions' }, [
				link( v.name ? t.rename : t.name, naming, ( v.name ? t.rename : t.name ) + ': ' + when( v.time ) ),
				v.now ? null : button( t.look, function () {
					look( v );
				} ),
			] ) );
			return item;
		}

		function drawList() {
			title.textContent = t.title;
			body.textContent = '';
			body.appendChild( el( 'div', { class: 'snn-dh-new' }, [
				el( 'p', { class: 'snn-gs-hint', text: t.intro.replace( '%d', cfg.max ) } ),
				nameForm( '', function ( name ) {
					if ( ! name ) {
						say( t.nameNeeded, true );
						return;
					}
					api( '', { method: 'POST', data: { name: name } } ).then( function ( data ) {
						say( t.named );
						take( data );
					} ).catch( failed );
				} ),
			] ) );
			if ( ! versions.length ) {
				body.appendChild( el( 'p', { class: 'snn-dh-empty', text: t.empty } ) );
				return;
			}
			body.appendChild( el( 'ul', { class: 'snn-dh-list' }, versions.map( row ) ) );
		}

		/* One version: what would change, and putting it back */

		function value( text, part ) {
			var out = [];
			if ( part === 'colors' ) {
				( text.match( /#[0-9a-f]{3,8}/gi ) || [] ).forEach( function ( hex ) {
					var chip = el( 'span', { class: 'snn-dh-chip', 'aria-hidden': 'true' } );
					chip.style.backgroundColor = hex;
					out.push( chip );
				} );
			}
			out.push( text.length > 90 ? text.slice( 0, 90 ) + '…' : text );
			return el( 'span', { class: 'snn-dh-value', title: text.length > 90 ? text : null }, out );
		}

		function change( c ) {
			var parts = [ el( 'code', { text: c.name } ), ' ' ];
			if ( c.what === 'changed' && c.from ) {
				parts.push( value( c.from, c.part ), ' → ', value( c.to || t.nothing, c.part ) );
			} else if ( c.what === 'added' ) {
				parts.push( el( 'em', { text: t.comes } ), ' ', c.to ? value( c.to, c.part ) : '' );
			} else if ( c.what === 'removed' ) {
				parts.push( el( 'em', { text: c.part === 'classes' ? t.toTrash : t.goes } ), ' ', c.from ? value( c.from, c.part ) : '' );
			} else if ( c.to ) {
				parts.push( value( c.to, c.part ) );
			}
			return el( 'li', {}, parts );
		}

		function look( v ) {
			say( t.loading );
			api( '/' + v.id ).then( function ( plan ) {
				say( '' );
				title.textContent = t.versionOf.replace( '%s', v.name || when( v.time ) );
				body.textContent = '';
				var here = [];
				plan.changes.forEach( function ( c ) {
					if ( here.indexOf( c.part ) === -1 ) {
						here.push( c.part );
					}
				} );
				body.appendChild( el( 'p', { class: 'snn-gs-hint', text: here.length ? t.lookIntro : t.same } ) );
				var warn = el( 'div', { class: 'snn-dh-warn', role: 'status' } );
				var boxes = [];
				var restore = button( t.restore, function () {
					restore.disabled = true;
					say( t.restoring );
					api( '/' + v.id + '/restore', { method: 'POST', data: { parts: chosen() } } ).then( function ( done ) {
						if ( ! done.restored ) {
							restore.disabled = false;
							say( t.same );
							return;
						}
						opener = null;
						close();
						options.restored( t.done );
					} ).catch( function ( error ) {
						restore.disabled = false;
						failed( error );
					} );
				}, true );
				function chosen() {
					var on = boxes.filter( function ( b ) {
						return b.checked;
					} ).map( function ( b ) {
						return b.value;
					} );
					return on.length === boxes.length ? [] : on; // Everything: the whole version.
				}
				function warnings( list ) {
					warn.textContent = '';
					if ( ! list.length ) {
						return;
					}
					warn.appendChild( el( 'strong', { text: t.warning } ) );
					warn.appendChild( el( 'ul', {}, list.slice( 0, 12 ).map( function ( text ) {
						return el( 'li', { text: text } );
					} ).concat( list.length > 12 ? [ el( 'li', { text: '+' + ( list.length - 12 ) } ) ] : [] ) ) );
				}
				var asked = 0;
				function again() {
					var on = chosen();
					var some = boxes.some( function ( b ) {
						return b.checked;
					} );
					restore.disabled = ! some || options.unsaved;
					if ( ! some ) {
						warnings( [] );
						return;
					}
					var mine = ++asked;
					api( '/' + v.id + '?' + on.map( function ( p ) {
						return 'parts[]=' + p;
					} ).join( '&' ) ).then( function ( next ) {
						if ( mine === asked ) {
							warnings( next.warnings );
						}
					} ).catch( failed );
				}
				here.forEach( function ( part ) {
					var list = plan.changes.filter( function ( c ) {
						return c.part === part;
					} );
					var input = el( 'input', { type: 'checkbox', value: part, checked: true } );
					input.addEventListener( 'change', again );
					boxes.push( input );
					body.appendChild( el( 'section', { class: 'snn-dh-part' }, [
						el( 'label', {}, [ input, el( 'strong', { text: labels[ part ] || part } ), el( 'span', { class: 'snn-dh-count', text: String( list.length ) } ) ] ),
						el( 'ul', {}, list.slice( 0, 30 ).map( change ).concat( list.length > 30 ? [ el( 'li', { text: '+' + ( list.length - 30 ) } ) ] : [] ) ),
					] ) );
				} );
				warnings( plan.warnings );
				body.appendChild( warn );
				if ( options.unsaved && here.length ) {
					body.appendChild( el( 'p', { class: 'snn-dh-unsaved', text: t.unsaved } ) );
				}
				restore.disabled = ! here.length || options.unsaved;
				body.appendChild( el( 'div', { class: 'snn-dh-foot' }, [ button( t.back, function () {
					say( '' );
					drawList();
					title.focus();
				} ), restore ] ) );
				body.scrollTop = 0;
				title.focus();
			} ).catch( failed );
		}

		host.appendChild( back );
		title.focus();
		say( t.loading );
		api( '' ).then( function ( data ) {
			say( '' );
			labels = data.parts;
			take( data );
		} ).catch( failed );
	}

	window.snnDesignHistory = { open: open };
} )();

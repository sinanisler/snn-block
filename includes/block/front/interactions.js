/**
 * SNN interactions: the front end script for the interactions set on the SNN layout blocks.
 *
 * Each block that has interactions carries them in data-snn-interactions (written by
 * includes/block/block-tools.php). A trigger (a click, the mouse entering or leaving, the element
 * entering the viewport once, or the page loading) runs an action on the block itself or on the element
 * with the CSS ID given: show, hide, toggle, add or remove classes, scroll to it, or start an animation.
 *
 * Start animation plays one of the normal animations (fade in, slide, zoom, bounce and so on) with the Web
 * Animations API, so it needs no GSAP. The names follow Bricks. A name with "In" in it starts hidden
 * (data-snn-hidden-on-load) and shows when it runs, as Bricks does. The GSAP animations are a separate
 * system (assets/js/snn-animate.js).
 *
 * Hidden elements get the class snn-is-hidden. The rules are added here, so no stylesheet is needed.
 */
( function () {
	'use strict';

	var HIDDEN = 'snn-is-hidden';
	var HIDDEN_ON_LOAD = 'data-snn-hidden-on-load';

	/* ------------------------------------------------------------------
	 * The normal animations: keyframes for element.animate(). The keys are the values
	 * of block-tools.php (animation_types). A key with no keyframes here does nothing.
	 * ---------------------------------------------------------------- */

	/** Where a slide or fade comes from (In) and where it goes (Out), as percentages of the element's size. */
	var IN = { Up: [ 0, 100 ], Down: [ 0, -100 ], Left: [ -100, 0 ], Right: [ 100, 0 ] };
	var OUT = { Up: [ 0, -100 ], Down: [ 0, 100 ], Left: [ -100, 0 ], Right: [ 100, 0 ] };

	function move( p ) {
		return 'translate3d(' + p[ 0 ] + '%,' + p[ 1 ] + '%,0)';
	}

	/** A flip around the X or Y axis: In turns from 90 degrees to flat, Out turns from flat to 90 degrees. */
	function flip( axis, inward ) {
		var flat = { opacity: 1, transform: 'perspective(400px) rotate' + axis + '(0deg)' };
		var turned = { opacity: 0, transform: 'perspective(400px) rotate' + axis + '(90deg)' };
		return inward ? [ turned, flat ] : [ flat, turned ];
	}

	/** Shakes 10 steps along one axis, 10 px each way, as Bricks' shake presets do. */
	function shake( axis ) {
		var out = [];
		for ( var i = 0; i <= 10; i++ ) {
			var v = i === 0 || i === 10 ? 0 : i % 2 ? -10 : 10;
			out.push( { transform: axis === 'x' ? 'translate3d(' + v + 'px,0,0)' : 'translate3d(0,' + v + 'px,0)', offset: i / 10 } );
		}
		return out;
	}

	/** Keyframes from a list of values, each placed at its offset (0 to 1). */
	function steps( values, offsets, css, origin ) {
		return values.map( function ( v, i ) {
			var frame = { transform: css( v ), offset: offsets[ i ] };
			if ( origin ) {
				frame.transformOrigin = origin;
			}
			return frame;
		} );
	}

	var PRESETS = {
		fadeIn: [ { opacity: 0 }, { opacity: 1 } ],
		fadeOut: [ { opacity: 1 }, { opacity: 0 } ],
		zoomIn: [ { opacity: 0, transform: 'scale3d(.3,.3,.3)' }, { opacity: 1, transform: 'none' } ],
		zoomOut: [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale3d(.3,.3,.3)' } ],
		rotateIn: [ { opacity: 0, transform: 'rotate(-200deg)' }, { opacity: 1, transform: 'rotate(0deg)' } ],
		rotateOut: [ { opacity: 1, transform: 'rotate(0deg)' }, { opacity: 0, transform: 'rotate(200deg)' } ],
		flipInX: flip( 'X', true ),
		flipInY: flip( 'Y', true ),
		flipOutX: flip( 'X', false ),
		flipOutY: flip( 'Y', false ),
		bounce: steps( [ 0, 0, -30, -15, -8, -4, -2, 0 ], [ 0, 0.2, 0.4, 0.53, 0.7, 0.8, 0.9, 1 ], function ( y ) {
			return 'translate3d(0,' + y + 'px,0)';
		} ),
		pulse: [ { transform: 'scale3d(1,1,1)' }, { transform: 'scale3d(1.05,1.05,1.05)', offset: 0.5 }, { transform: 'scale3d(1,1,1)' } ],
		flash: [ { opacity: 1 }, { opacity: 0, offset: 0.25 }, { opacity: 1, offset: 0.5 }, { opacity: 0, offset: 0.75 }, { opacity: 1 } ],
		shakeX: shake( 'x' ),
		shakeY: shake( 'y' ),
		swing: steps( [ 0, 15, -10, 5, -5, 0 ], [ 0, 0.2, 0.4, 0.6, 0.8, 1 ], function ( d ) {
			return 'rotate(' + d + 'deg)';
		}, 'top center' ),
		wobble: [
			{ transform: 'none' },
			{ transform: 'translate3d(-25%,0,0) rotate(-5deg)', offset: 0.15 },
			{ transform: 'translate3d(20%,0,0) rotate(3deg)', offset: 0.3 },
			{ transform: 'translate3d(-15%,0,0) rotate(-3deg)', offset: 0.45 },
			{ transform: 'translate3d(10%,0,0) rotate(2deg)', offset: 0.6 },
			{ transform: 'translate3d(-5%,0,0) rotate(-1deg)', offset: 0.75 },
			{ transform: 'none' },
		],
		heartBeat: [
			{ transform: 'scale3d(1,1,1)' },
			{ transform: 'scale3d(1.3,1.3,1.3)', offset: 0.14 },
			{ transform: 'scale3d(1,1,1)', offset: 0.28 },
			{ transform: 'scale3d(1.3,1.3,1.3)', offset: 0.42 },
			{ transform: 'scale3d(1,1,1)', offset: 0.7 },
			{ transform: 'scale3d(1,1,1)' },
		],
	};
	[ 'Up', 'Down', 'Left', 'Right' ].forEach( function ( d ) {
		PRESETS[ 'fadeIn' + d ] = [ { opacity: 0, transform: move( IN[ d ] ) }, { opacity: 1, transform: 'none' } ];
		PRESETS[ 'fadeOut' + d ] = [ { opacity: 1, transform: 'none' }, { opacity: 0, transform: move( OUT[ d ] ) } ];
		PRESETS[ 'slideIn' + d ] = [ { transform: move( IN[ d ] ) }, { transform: 'none' } ];
		PRESETS[ 'slideOut' + d ] = [ { transform: 'none' }, { transform: move( OUT[ d ] ) } ];
	} );

	/* ------------------------------------------------------------------
	 * Running an action
	 * ---------------------------------------------------------------- */

	function addRule() {
		var style = document.createElement( 'style' );
		style.textContent = '.' + HIDDEN + '{display:none!important}[' + HIDDEN_ON_LOAD + ']{opacity:0}';
		document.head.appendChild( style );
	}

	/** The elements an action acts on: the block itself, the element with the given ID, or every element with a class (.name). */
	function targetsOf( el, spec ) {
		if ( ! spec.target || spec.target === 'self' ) {
			return [ el ];
		}
		if ( spec.target.charAt( 0 ) === '.' ) {
			return Array.prototype.slice.call( document.getElementsByClassName( spec.target.slice( 1 ) ) );
		}
		var t = document.getElementById( spec.target );
		return t ? [ t ] : [];
	}

	/**
	 * A group action: the target keeps one class of its group. Set one adds the picked class; Next and Previous move from
	 * the class it has to the one after or before it, round the group (from none: the first, or the last).
	 */
	function setInGroup( t, spec ) {
		var group = names( spec.value );
		if ( ! group.length ) {
			return;
		}
		var now = -1;
		group.forEach( function ( n, i ) {
			if ( now === -1 && t.classList.contains( n ) ) {
				now = i;
			}
		} );
		var next;
		if ( spec.action === 'setClass' ) {
			next = spec.pick;
		} else if ( spec.action === 'nextClass' ) {
			next = group[ now === -1 ? 0 : ( now + 1 ) % group.length ];
		} else {
			next = group[ now === -1 ? group.length - 1 : ( now - 1 + group.length ) % group.length ];
		}
		group.forEach( function ( n ) {
			if ( n !== next ) {
				t.classList.remove( n );
			}
		} );
		if ( next ) {
			t.classList.add( next );
		}
	}

	function names( value ) {
		return String( value || '' ).split( /\s+/ ).filter( Boolean );
	}

	/** Start animation: plays the animation once on the target, after its delay, for its duration (both in ms). */
	function play( t, spec ) {
		t.removeAttribute( HIDDEN_ON_LOAD );
		var frames = PRESETS[ spec.value ];
		if ( ! frames || typeof t.animate !== 'function' ) {
			return;
		}
		t.animate( frames, {
			duration: typeof spec.duration === 'number' ? spec.duration : 1000,
			delay: typeof spec.delay === 'number' ? spec.delay : 0,
			easing: 'ease',
			fill: 'both',
		} );
	}

	/* ------------------------------------------------------------------
	 * Browser storage: keys are stored as snn:<key>, so they never meet other scripts' keys
	 * ---------------------------------------------------------------- */

	function store( kind ) {
		try {
			return kind === 'session' ? window.sessionStorage : window.localStorage;
		} catch ( e ) {
			return null; // Storage can be blocked (private mode, a cookie setting): then storage actions do nothing.
		}
	}

	function readStore( kind, key ) {
		var s = store( kind );
		try {
			return s ? s.getItem( 'snn:' + key ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function writeStore( kind, key, value ) {
		var s = store( kind );
		try {
			if ( ! s ) {
				return;
			}
			if ( value === null ) {
				s.removeItem( 'snn:' + key );
			} else {
				s.setItem( 'snn:' + key, String( value ) );
			}
		} catch ( e ) {}
	}

	/** "Only if": whether the storage check of an interaction holds. No check: it always runs. */
	function allowed( spec ) {
		var c = spec.if;
		if ( ! c || ! c.key ) {
			return true;
		}
		var v = readStore( c.store, c.key );
		var want = String( c.value === undefined ? '' : c.value );
		switch ( c.compare ) {
			case 'missing':
				return v === null;
			case '==':
				return v !== null && v === want;
			case '!=':
				return v === null || v !== want;
			case '<':
			case '>':
				var a = parseFloat( v === null ? '0' : v );
				var b = parseFloat( want );
				if ( isNaN( a ) || isNaN( b ) ) {
					return false;
				}
				return c.compare === '<' ? a < b : a > b;
			default:
				return v !== null; // exists
		}
	}

	function run( el, spec ) {
		if ( ! allowed( spec ) ) {
			return;
		}
		// Storage actions change the browser, not an element: they run once, whatever the target.
		if ( /^storage/.test( spec.action ) ) {
			runStorage( spec );
			return;
		}
		targetsOf( el, spec ).forEach( function ( t ) {
			runOn( t, spec );
		} );
	}

	function runStorage( spec ) {
		if ( ! spec.key ) {
			return;
		}
		if ( spec.action === 'storageSet' ) {
			writeStore( spec.store, spec.key, spec.value === undefined ? '' : spec.value );
		} else if ( spec.action === 'storageRemove' ) {
			writeStore( spec.store, spec.key, null );
		} else if ( spec.action === 'storageIncrement' ) {
			var n = parseFloat( readStore( spec.store, spec.key ) || '0' );
			writeStore( spec.store, spec.key, ( isNaN( n ) ? 0 : n ) + 1 );
		}
	}

	/** An attribute name the server allowed; checked again here, so a hand-edited page cannot set an event handler. */
	function safeAttr( name ) {
		name = String( name || '' ).toLowerCase();
		return /^[a-z][a-z0-9_:.-]{0,59}$/.test( name ) && name.indexOf( 'on' ) !== 0 && [ 'style', 'srcdoc', 'formaction', 'xlink:href' ].indexOf( name ) === -1 ? name : '';
	}

	function safeValue( name, value ) {
		value = String( value === undefined || value === null ? '' : value );
		if ( [ 'href', 'src', 'action', 'poster', 'data' ].indexOf( name ) !== -1 && /^\s*(javascript|data|vbscript):/i.test( value ) ) {
			return null;
		}
		return value;
	}

	/** Hidden by our class, or by its own display: none (a block set to None in the panel). */
	function isShown( t ) {
		return ! t.classList.contains( HIDDEN ) && window.getComputedStyle( t ).display !== 'none';
	}

	function setShown( t, on ) {
		t.classList.toggle( HIDDEN, ! on );
		if ( on && window.getComputedStyle( t ).display === 'none' ) {
			t.style.display = 'revert'; // Its own style hides it: the display its element has by nature.
		}
	}

	function runOn( t, spec ) {
		var list = names( spec.value );
		switch ( spec.action ) {
			case 'show':
				setShown( t, true );
				break;
			case 'hide':
				setShown( t, false );
				break;
			case 'toggle':
				setShown( t, ! isShown( t ) );
				break;
			case 'setAttribute':
				var setName = safeAttr( spec.attr );
				var setValue = setName ? safeValue( setName, spec.value ) : null;
				if ( setName && setValue !== null ) {
					t.setAttribute( setName, setValue );
				}
				break;
			case 'removeAttribute':
				if ( safeAttr( spec.attr ) ) {
					t.removeAttribute( safeAttr( spec.attr ) );
				}
				break;
			case 'toggleAttribute':
				if ( safeAttr( spec.attr ) ) {
					t.toggleAttribute( safeAttr( spec.attr ) );
				}
				break;
			case 'focusElement':
				if ( ! t.matches( NATIVE + ',[tabindex]' ) ) {
					t.setAttribute( 'tabindex', '-1' ); // So a div can take focus, without entering the tab order.
				}
				t.focus( { preventScroll: false } );
				break;
			case 'toggleClass':
				list.forEach( function ( n ) {
					t.classList.toggle( n );
				} );
				break;
			case 'addClass':
				list.forEach( function ( n ) {
					t.classList.add( n );
				} );
				break;
			case 'startAnimation':
				play( t, spec );
				break;
			case 'setClass':
			case 'nextClass':
			case 'prevClass':
				setInGroup( t, spec );
				break;
			case 'removeClass':
				list.forEach( function ( n ) {
					t.classList.remove( n );
				} );
				break;
			case 'scrollTo':
				t.scrollIntoView( { behavior: 'smooth', block: 'start' } );
				break;
		}
	}

	/** An In animation on the block itself starts hidden, so it does not show before its trigger (Bricks' rule). */
	function markHidden( el, spec ) {
		if ( spec.action === 'startAnimation' && ( ! spec.target || spec.target === 'self' ) && String( spec.value || '' ).indexOf( 'In' ) !== -1 ) {
			el.setAttribute( HIDDEN_ON_LOAD, '' );
		}
	}

	/* ------------------------------------------------------------------
	 * Keyboard and screen readers
	 * ---------------------------------------------------------------- */

	var NATIVE = 'a[href],button,input,select,textarea,summary';

	/**
	 * Makes a block with a click interaction work without a mouse: a div or a span gets the button role, a place in the tab
	 * order, and Enter and Space. Not a block that holds links, buttons or other clickable blocks (a menu that closes on a
	 * click inside it): those are reached on their own. Returns whether the block itself can be pressed.
	 */
	function operable( el ) {
		if ( el.matches( NATIVE ) || el.hasAttribute( 'data-snn-key' ) ) {
			return true;
		}
		if ( el.querySelector( NATIVE + ',[tabindex],[contenteditable],[data-snn-interactions*=\'"trigger":"click"\']' ) ) {
			return false;
		}
		el.setAttribute( 'data-snn-key', '' );
		if ( ! el.hasAttribute( 'tabindex' ) ) {
			el.setAttribute( 'tabindex', '0' );
		}
		if ( ! el.hasAttribute( 'role' ) || el.getAttribute( 'role' ) === 'img' ) {
			el.setAttribute( 'role', 'button' );
		}
		el.addEventListener( 'keydown', function ( event ) {
			if ( event.target === el && ! event.repeat && ( event.key === 'Enter' || event.key === ' ' ) ) {
				event.preventDefault(); // Space would scroll the page.
				el.click();
			}
		} );
		return true;
	}

	var CLOSED = /(^|[-_])(hidden|closed?|collapsed)($|[-_])/;
	var OPEN = /(^|[-_])(open(ed)?|expanded|visible|shown?)($|[-_])/;

	/**
	 * The state of a toggle, kept in step with the class on its target however that class changes: aria-expanded (open or
	 * closed), aria-pressed (on or off) or aria-checked (a block with the switch or checkbox role). spec.state picks one;
	 * without it the class name decides.
	 */
	function announce( el, spec ) {
		var target = targetsOf( el, spec )[ 0 ];
		if ( spec.action === 'toggle' ) {
			announceShown( el, target );
			return;
		}
		var name = names( spec.value )[ 0 ];
		if ( spec.action !== 'toggleClass' || spec.state === 'none' || ! target || ! name || el.hasAttribute( 'data-snn-state' ) ) {
			return;
		}
		var closed = CLOSED.test( name );
		var kind = spec.state || ( closed || OPEN.test( name ) ? 'expanded' : 'pressed' );
		var attr = 'aria-' + kind;
		if ( /^(switch|checkbox)$/.test( el.getAttribute( 'role' ) || '' ) ) {
			attr = 'aria-checked';
		} else if ( kind === 'pressed' && el.matches( 'a' ) && el.getAttribute( 'role' ) !== 'button' ) {
			return; // A link has no pressed state.
		}
		el.setAttribute( 'data-snn-state', '' );
		var read = function () {
			el.setAttribute( attr, String( target.classList.contains( name ) !== closed ) );
		};
		read();
		if ( attr === 'aria-expanded' && target.id && ! target.contains( el ) && ! el.hasAttribute( 'aria-controls' ) ) {
			el.setAttribute( 'aria-controls', target.id );
		}
		new MutationObserver( read ).observe( target, { attributes: true, attributeFilter: [ 'class' ] } );
	}

	/** Show or hide (toggle): the button says whether its target is open, also when something else opens or closes it. */
	function announceShown( el, target ) {
		if ( ! target || target === el || el.hasAttribute( 'data-snn-state' ) ) {
			return;
		}
		el.setAttribute( 'data-snn-state', '' );
		var read = function () {
			el.setAttribute( 'aria-expanded', String( isShown( target ) ) );
		};
		read();
		if ( target.id && ! target.contains( el ) && ! el.hasAttribute( 'aria-controls' ) ) {
			el.setAttribute( 'aria-controls', target.id );
		}
		new MutationObserver( read ).observe( target, { attributes: true, attributeFilter: [ 'class', 'style' ] } );
	}

	/** Enters or leaves the viewport: once, or every time with repeat. Leaving counts only after the block was seen. */
	function viewTrigger( el, spec, go, entering ) {
		if ( ! ( 'IntersectionObserver' in window ) ) {
			if ( entering ) {
				go();
			}
			return;
		}
		var seen = false;
		var observer = new IntersectionObserver(
			function ( entries ) {
				entries.forEach( function ( entry ) {
					var fire = entering ? entry.isIntersecting : seen && ! entry.isIntersecting;
					if ( entry.isIntersecting ) {
						seen = true;
					}
					if ( fire ) {
						if ( ! spec.repeat ) {
							observer.unobserve( entry.target );
						}
						go();
					}
				} );
			},
			{ threshold: entering ? 0.1 : 0 }
		);
		observer.observe( el );
	}

	/** The scroll point of a Page scrolled to trigger, in px: 300 or 300px, 50% of the page's scroll length, 100vh of the window's height. */
	function scrollPoint( offset ) {
		var m = /^(\d+)(px|%|vh)?$/.exec( String( offset || '300' ) );
		var n = m ? parseFloat( m[ 1 ] ) : 300;
		var unit = m && m[ 2 ] ? m[ 2 ] : 'px';
		if ( unit === '%' ) {
			return ( document.documentElement.scrollHeight - window.innerHeight ) * n / 100;
		}
		if ( unit === 'vh' ) {
			return window.innerHeight * n / 100;
		}
		return n;
	}

	/**
	 * Page scrolled to: runs when the page passes the point, going down (or up, with dir up). Once, or every time it is
	 * passed again with repeat. A page opened below the point counts as passed going down.
	 */
	function scrollTrigger( spec, go ) {
		var up = spec.dir === 'up';
		var done = false;
		var below = window.scrollY >= scrollPoint( spec.offset );
		var check = function () {
			if ( done ) {
				return;
			}
			var now = window.scrollY >= scrollPoint( spec.offset );
			if ( now !== below ) {
				below = now;
				if ( now !== up ) {
					go();
					if ( ! spec.repeat ) {
						done = true;
						window.removeEventListener( 'scroll', onScroll );
					}
				}
			}
		};
		var waiting = false;
		var onScroll = function () {
			if ( ! waiting ) {
				waiting = true;
				window.requestAnimationFrame( function () {
					waiting = false;
					check();
				} );
			}
		};
		window.addEventListener( 'scroll', onScroll, { passive: true } );
		if ( below && ! up ) {
			go();
			if ( ! spec.repeat ) {
				done = true;
				window.removeEventListener( 'scroll', onScroll );
			}
		}
	}

	function arm( el, spec ) {
		var go = function () {
			run( el, spec );
		};
		switch ( spec.trigger ) {
			case 'click':
				el.addEventListener( 'click', go );
				if ( operable( el ) ) {
					announce( el, spec );
				}
				break;
			case 'mouseenter':
				el.addEventListener( 'mouseenter', go );
				break;
			case 'mouseleave':
				el.addEventListener( 'mouseleave', go );
				break;
			case 'dblclick':
				el.addEventListener( 'dblclick', go );
				break;
			case 'focus':
				// focusin: focus on the block or on anything inside it (a field of a form, a link of a menu).
				el.addEventListener( 'focusin', function ( event ) {
					if ( ! event.relatedTarget || ! el.contains( event.relatedTarget ) ) {
						go();
					}
				} );
				break;
			case 'blur':
				// When focus leaves the block and everything inside it.
				el.addEventListener( 'focusout', function ( event ) {
					if ( ! event.relatedTarget || ! el.contains( event.relatedTarget ) ) {
						go();
					}
				} );
				break;
			case 'formSubmit':
				el.addEventListener( 'submit', go ); // The form is still sent; the action runs before.
				break;
			case 'formChange':
				el.addEventListener( 'change', go );
				break;
			case 'formInput':
				el.addEventListener( 'input', go );
				break;
			case 'mouseleaveWindow':
				// The pointer leaves the page through the top edge (towards the tabs or the address bar): once per page view.
				var left = false;
				document.documentElement.addEventListener( 'mouseleave', function ( event ) {
					if ( ! left && event.clientY <= 0 ) {
						left = true;
						go();
					}
				} );
				break;
			case 'scroll':
				scrollTrigger( spec, go );
				break;
			case 'leaveView':
				viewTrigger( el, spec, go, false );
				break;
			case 'pageLoad':
				go();
				break;
			case 'interval':
				// Repeats every so many ms. It waits while the pointer is over the block or focus is inside it, and while
				// the page is in a background tab.
				var held = false;
				el.addEventListener( 'mouseenter', function () {
					held = true;
				} );
				el.addEventListener( 'mouseleave', function () {
					held = false;
				} );
				window.setInterval( function () {
					if ( held || document.hidden || el.contains( document.activeElement ) ) {
						return;
					}
					go();
				}, Math.max( 500, typeof spec.every === 'number' ? spec.every : 5000 ) );
				break;
			case 'enterView':
				viewTrigger( el, spec, go, true );
				break;
		}
	}

	function init() {
		addRule();
		document.querySelectorAll( '[data-snn-interactions]' ).forEach( function ( el ) {
			var list;
			try {
				list = JSON.parse( el.getAttribute( 'data-snn-interactions' ) );
			} catch ( e ) {
				return;
			}
			if ( ! Array.isArray( list ) ) {
				return;
			}
			list.forEach( function ( spec ) {
				markHidden( el, spec );
				arm( el, spec );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();

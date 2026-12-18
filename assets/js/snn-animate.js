/**
 * SNN Animate: the GSAP runtime of the blocks. Every element with data-snn-anim (one line of JSON, written by
 * SNN_Animation::block_attribute in includes/block/features/animation.php) gets one GSAP timeline:
 *
 *   { trigger: { on, start, end, scrub, once, markers, loop, pin, trigger, devices },
 *     tweens:  [ { start, duration, stagger, staggerFrom, ease, target, split, decimals, from, to, <screen>: { timing, from, to } } ] }
 *
 * Each tween is placed on the timeline at its start. Its targets are the element, its children, or a selector inside it;
 * a split cuts the text into words, chars or lines first. from and to take any GSAP property; blur is the filter blur in
 * px, counter counts the number in the text, and the value -overflow (or overflow) is how far the element runs past its
 * parent. A screen (a view of Global styles) can set its own timing, values and Scroll Trigger; they apply there and on
 * every narrower screen, as the styles do (gsap.matchMedia rebuilds on a change).
 *
 * The Scroll Trigger plays the timeline (scrub off), or ties it to the scroll (scrub on, or the seconds it lags), between
 * start and end, and may pin. Off, the timeline plays once the element comes into view, and Loop repeats it.
 *
 * window.snnAnimate: init( root ) builds every element in root; preview( el, spec, options ) builds one paused timeline
 * with no trigger, for the editor's timeline dock (options.children: the elements a children target means there).
 */
( function () {
	'use strict';

	/**
	 * The screens: desktop and the views of Global styles, widest first, each id => the widest width it covers
	 * (window.snnAnimateViews, from SNN_Animation::runtime_views(); the editor reads snn.data.breakpoints). A value set on a
	 * screen is used there and on every narrower screen, as the styles do.
	 */
	function screens() {
		let v = window.snnAnimateViews;
		if ( ! v && window.snn && window.snn.data && window.snn.data.breakpoints ) {
			v = Object.assign( { desktop: 0 }, window.snn.data.breakpoints );
		}
		v = v || { desktop: 0, tablet: 991, mobile: 478 };
		return Object.keys( v ).filter( ( k ) => k !== 'desktop' ).sort( ( a, b ) => v[ b ] - v[ a ] ).reduce( ( out, k ) => ( out[ k ] = v[ k ], out ), { desktop: 0 } );
	}

	/** The media query of each screen: from just above the next narrower one, up to its own width. */
	function media() {
		const s = screens();
		const ids = Object.keys( s );
		const out = {};
		ids.forEach( ( id, i ) => {
			const below = ids[ i + 1 ] ? s[ ids[ i + 1 ] ] : 0;
			const parts = [];
			if ( below ) {
				parts.push( '(min-width: ' + ( below + 0.02 ) + 'px)' );
			}
			if ( id !== 'desktop' ) {
				parts.push( '(max-width: ' + s[ id ] + 'px)' );
			}
			out[ id ] = parts.join( ' and ' ) || 'all';
		} );
		return out;
	}

	/** The screens whose own values count on a screen, widest first: every one at least as wide, then itself. */
	function layers( device ) {
		const ids = Object.keys( screens() ).filter( ( id ) => id !== 'desktop' );
		const at = ids.indexOf( device );
		return at < 0 ? [] : ids.slice( 0, at + 1 );
	}

	/** A tween as a screen plays it: its timing and values with those of the wider screens and its own laid over them. */
	function tweenOn( tw, device ) {
		const out = Object.assign( {}, tw, { from: Object.assign( {}, tw.from || {} ), to: Object.assign( {}, tw.to || {} ) } );
		layers( device ).forEach( ( id ) => {
			const o = tw[ id ];
			if ( ! o ) {
				return;
			}
			[ 'start', 'duration', 'stagger', 'staggerFrom', 'ease' ].forEach( ( k ) => {
				if ( o[ k ] !== undefined && o[ k ] !== '' ) {
					out[ k ] = o[ k ];
				}
			} );
			Object.assign( out.from, o.from || {} );
			Object.assign( out.to, o.to || {} );
		} );
		return out;
	}

	/** The Scroll Trigger as a screen uses it. */
	function triggerOn( trigger, device ) {
		const out = Object.assign( {}, TRIGGER_DEFAULTS, trigger || {} );
		layers( device ).forEach( ( id ) => Object.assign( out, ( ( trigger && trigger.views ) || {} )[ id ] || {} ) );
		return out;
	}
	const TRIGGER_DEFAULTS = { on: true, start: 'top 80%', end: 'bottom 20%', scrub: false, once: true, markers: false, loop: false, pin: false, trigger: 'self', devices: {} };

	function gsapReady() {
		return !! ( window.gsap && window.ScrollTrigger );
	}

	/* ------------------------------------------------------------------
	 * Targets and text splits
	 * ---------------------------------------------------------------- */

	/** The element's children that are content (not style, script or template tags). */
	function contentChildren( el ) {
		return Array.prototype.filter.call( el.children, ( c ) => ! /^(STYLE|SCRIPT|TEMPLATE|LINK|META)$/.test( c.tagName ) );
	}

	function targetsOf( el, target, opts ) {
		if ( target === 'children' ) {
			const kids = opts && opts.children ? opts.children : contentChildren( el );
			return kids.length ? kids : [ el ];
		}
		if ( target && target !== 'self' ) {
			try {
				const found = el.querySelectorAll( target );
				if ( found.length ) {
					return Array.prototype.slice.call( found );
				}
			} catch ( e ) {
				// A selector the browser does not take: the element itself.
			}
		}
		return [ el ];
	}

	/**
	 * Cuts the text of an element into words or chars. Text nodes are split; an element inside (a link, a styled span)
	 * stays whole and moves as one word, so its own style (a gradient on the text) is kept. Spaces stay plain text,
	 * so a line never starts with a space. Returns the pieces and a function that puts the original back.
	 */
	function splitText( el, type ) {
		const original = el.innerHTML;
		const pieces = [];
		const piece = ( text ) => {
			const s = document.createElement( 'span' );
			s.className = 'snn-split';
			s.style.display = 'inline-block';
			s.textContent = text;
			pieces.push( s );
			return s;
		};
		Array.prototype.slice.call( el.childNodes ).forEach( ( node ) => {
			if ( node.nodeType === 3 ) {
				const frag = document.createDocumentFragment();
				node.textContent.split( /(\s+)/ ).forEach( ( part ) => {
					if ( part === '' ) {
						return;
					}
					if ( /^\s+$/.test( part ) ) {
						frag.appendChild( document.createTextNode( part ) );
					} else if ( type === 'chars' ) {
						const word = document.createElement( 'span' );
						word.style.display = 'inline-block';
						word.style.whiteSpace = 'nowrap';
						Array.from( part ).forEach( ( ch ) => word.appendChild( piece( ch ) ) );
						frag.appendChild( word );
					} else {
						frag.appendChild( piece( part ) );
					}
				} );
				node.parentNode.replaceChild( frag, node );
			} else if ( node.nodeType === 1 && node.tagName !== 'BR' ) {
				if ( window.getComputedStyle( node ).display === 'inline' ) {
					node.style.display = 'inline-block';
				}
				pieces.push( node );
			}
		} );
		return {
			pieces,
			revert: () => {
				el.innerHTML = original;
			},
		};
	}

	/** Lines: the words grouped by the line they sit on, each line wrapped in a block span. */
	function splitLines( el ) {
		const words = splitText( el, 'words' );
		const lines = [];
		let top = null;
		let line = null;
		words.pieces.forEach( ( w ) => {
			const t = w.offsetTop;
			if ( line === null || Math.abs( t - top ) > 2 ) {
				top = t;
				line = document.createElement( 'span' );
				line.className = 'snn-split-line';
				line.style.display = 'block';
				w.parentNode.insertBefore( line, w );
				lines.push( line );
			}
			// The space before the word goes with it, so the line keeps its spacing.
			const prev = w.previousSibling;
			if ( prev && prev.nodeType === 3 && prev !== line && line.childNodes.length ) {
				line.appendChild( prev );
			}
			line.appendChild( w );
		} );
		el.querySelectorAll( '.snn-split-line' ).forEach( ( l ) => {
			const next = l.nextSibling;
			if ( next && next.nodeType === 3 && /^\s+$/.test( next.textContent ) ) {
				next.remove();
			}
		} );
		return { pieces: lines, revert: words.revert };
	}

	/* ------------------------------------------------------------------
	 * Values
	 * ---------------------------------------------------------------- */

	/** How far an element runs past its parent's width (0 when it fits). A pin's spacer is not the parent. */
	function overflowOf( el ) {
		let parent = el.parentElement;
		while ( parent && parent.classList.contains( 'pin-spacer' ) ) {
			parent = parent.parentElement;
		}
		return parent ? Math.max( 0, el.scrollWidth - parent.clientWidth ) : 0;
	}

	/** The GSAP vars of one side: blur becomes the filter, the overflow words become functions measured on refresh. */
	function varsOf( values ) {
		const out = {};
		Object.keys( values || {} ).forEach( ( k ) => {
			const v = values[ k ];
			if ( k === 'counter' ) {
				return;
			}
			if ( k === 'blur' ) {
				out.filter = 'blur(' + parseFloat( v ) + 'px)';
				return;
			}
			if ( v === '-overflow' || v === 'overflow' ) {
				const sign = v === '-overflow' ? -1 : 1;
				out[ k ] = ( i, t ) => sign * overflowOf( t );
				return;
			}
			out[ k ] = v;
		} );
		return out;
	}


	/** Writes a counted number into the target's text, in place of its first number (the prefix and suffix stay). */
	function counterSetter( target, decimals ) {
		const original = target.textContent;
		const match = original.match( /-?\d[\d,.]*/ );
		return ( n ) => {
			const text = Number( n ).toLocaleString( undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals } );
			target.textContent = match ? original.slice( 0, match.index ) + text + original.slice( match.index + match[ 0 ].length ) : text;
		};
	}

	/* ------------------------------------------------------------------
	 * The timeline
	 * ---------------------------------------------------------------- */

	/**
	 * Builds the timeline of one element for one screen. Returns { tl, revert } (revert puts split texts back; GSAP's
	 * matchMedia reverts the tweens themselves).
	 */
	function buildTimeline( el, spec, device, opts ) {
		const gsap = window.gsap;
		const tl = gsap.timeline( { paused: true } );
		const reverts = [];
		const touched = new Set();
		( spec.tweens || [] ).forEach( ( raw ) => {
			const tw = tweenOn( raw, device );
			let targets;
			if ( tw.split ) {
				const host = targetsOf( el, tw.target === 'children' ? 'self' : tw.target, opts );
				targets = [];
				host.forEach( ( h ) => {
					const s = tw.split === 'lines' ? splitLines( h ) : splitText( h, tw.split );
					reverts.push( s.revert );
					targets = targets.concat( s.pieces );
				} );
				if ( ! targets.length ) {
					return;
				}
			} else {
				targets = targetsOf( el, tw.target, opts );
			}
			const sides = { from: tw.from, to: tw.to };
			const at = Number( tw.start ) || 0;
			const duration = Math.max( 0.01, Number( tw.duration ) || 1 );
			const ease = tw.ease || 'power2.out';
			const stagger = tw.stagger > 0 ? { each: Number( tw.stagger ), from: tw.staggerFrom || 'start' } : 0;

			// The counter: a number counted from its from to its to value, written into each target's text.
			if ( sides.to.counter !== undefined || sides.from.counter !== undefined ) {
				const c0 = Number( sides.from.counter ) || 0;
				const c1 = sides.to.counter !== undefined ? Number( sides.to.counter ) : c0;
				const decimals = Number( tw.decimals ) || 0;
				targets.forEach( ( t, i ) => {
					const set = counterSetter( t, decimals );
					const state = { n: c0 };
					set( c0 );
					tl.to( state, { n: c1, duration, ease, onUpdate: () => set( state.n ) }, at + ( stagger ? stagger.each * i : 0 ) );
				} );
			}

			const from = varsOf( sides.from );
			const to = varsOf( sides.to );
			const hasFrom = Object.keys( from ).length > 0;
			const hasTo = Object.keys( to ).length > 0;
			if ( ! hasFrom && ! hasTo ) {
				return;
			}
			// Only the first tween on a target shows its from values before it plays; a later one starts from where the
			// one before it ended.
			const first = targets.every( ( t ) => ! touched.has( t ) );
			targets.forEach( ( t ) => touched.add( t ) );
			const vars = Object.assign( {}, to, { duration, ease, stagger, immediateRender: first } );
			if ( hasFrom && hasTo ) {
				tl.fromTo( targets, from, vars, at );
			} else if ( hasFrom ) {
				tl.from( targets, Object.assign( {}, from, { duration, ease, stagger, immediateRender: first } ), at );
			} else {
				tl.to( targets, vars, at );
			}
		} );
		return {
			tl,
			revert: () => reverts.reverse().forEach( ( r ) => r() ),
		};
	}

	/** The element a trigger watches: the block, its parent, or the first match of a selector on the page. */
	function triggerElement( el, trigger ) {
		if ( ! trigger || trigger === 'self' ) {
			return el;
		}
		if ( trigger === 'parent' ) {
			return el.parentElement || el;
		}
		try {
			return document.querySelector( trigger ) || el;
		} catch ( e ) {
			return el;
		}
	}

	/** A start or end with the overflow word: a function, measured on every refresh. */
	function position( value, el ) {
		if ( typeof value === 'string' && value.indexOf( 'overflow' ) !== -1 ) {
			return () => value.replace( /overflow/g, String( overflowOf( el ) ) );
		}
		return value;
	}

	/** Builds one element on one screen, with its Scroll Trigger (or play when in view). */
	function setup( el, spec, device ) {
		const trig = triggerOn( spec.trigger, device );
		const built = buildTimeline( el, spec, device, null );
		const tl = built.tl;
		const watch = triggerElement( el, trig.trigger );
		const measured = JSON.stringify( spec ).indexOf( 'overflow' ) !== -1;
		if ( trig.on ) {
			const scrub = trig.scrub === true ? true : Number( trig.scrub ) > 0 ? Number( trig.scrub ) : false;
			window.ScrollTrigger.create( {
				trigger: watch,
				start: position( trig.start, el ),
				end: position( trig.end, el ),
				scrub,
				pin: trig.pin ? el : false,
				// ScrollTrigger turns the spacing off when the parent is a flex box, and our layout blocks are: the page
				// would run on under the pinned block. Always keep the room it scrolls through.
				pinSpacing: trig.pin ? true : undefined,
				anticipatePin: trig.pin ? 1 : 0,
				markers: !! trig.markers,
				animation: tl,
				// Measured values (overflow) are measured again on refresh. Only then: a refresh that invalidates also
				// drops the start values of staggered pieces that have not played yet.
				invalidateOnRefresh: measured,
				// Without scrub the trigger plays the timeline: once, or again (and back) each time it is passed.
				toggleActions: scrub ? undefined : trig.once ? 'play none none none' : 'play none none reverse',
				once: ! scrub && !! trig.once,
			} );
		} else {
			if ( trig.loop ) {
				tl.repeat( -1 ).yoyo( true );
			}
			// In view: the trigger watches the parent's box, which the element's own from values (a slide from above the
			// screen) do not move, so a block that starts off-screen still plays.
			const box = el.parentElement && el.parentElement !== document.body ? el.parentElement : el;
			window.ScrollTrigger.create( {
				trigger: window.getComputedStyle( el ).position === 'fixed' ? document.documentElement : box,
				start: 'top 95%',
				once: true,
				onEnter: () => tl.play(),
			} );
		}
		return built.revert;
	}

	function parse( el ) {
		try {
			const spec = JSON.parse( el.getAttribute( 'data-snn-anim' ) || 'null' );
			return spec && Array.isArray( spec.tweens ) && spec.tweens.length ? spec : null;
		} catch ( e ) {
			return null;
		}
	}

	/** Builds every animated element in root, once. Each screen gets its own build; a change of screen rebuilds. */
	function init( root ) {
		if ( ! gsapReady() ) {
			return;
		}
		const gsap = window.gsap;
		gsap.registerPlugin( window.ScrollTrigger );
		( root || document ).querySelectorAll( '[data-snn-anim]' ).forEach( ( el ) => {
			if ( el._snnAnim ) {
				return;
			}
			const spec = parse( el );
			if ( ! spec ) {
				return;
			}
			const devices = Object.assign( {}, ( spec.trigger && spec.trigger.devices ) || {} );
			const mm = gsap.matchMedia();
			const queries = media();
			Object.keys( queries ).forEach( ( device ) => {
				if ( devices[ device ] === false ) {
					return;
				}
				mm.add( queries[ device ], () => setup( el, spec, device ) );
			} );
			el._snnAnim = mm;
		} );
	}

	/** The editor's preview: one paused timeline with no trigger (the dock moves its time). Returns { tl, revert }. */
	function preview( el, spec, opts ) {
		if ( ! gsapReady() || ! spec || ! Array.isArray( spec.tweens ) ) {
			return null;
		}
		const ctx = window.gsap.context( () => {} );
		let built = null;
		ctx.add( () => {
			built = buildTimeline( el, spec, ( opts && opts.device ) || 'desktop', opts || null );
		} );
		const trig = triggerOn( spec.trigger, ( opts && opts.device ) || 'desktop' );
		if ( ! trig.on && trig.loop ) {
			built.tl.repeat( -1 ).yoyo( true );
		}
		return {
			tl: built.tl,
			revert: () => {
				ctx.revert();
				built.revert();
			},
		};
	}

	window.snnAnimate = { init, preview, buildTimeline, tweenOn, triggerOn, layers, media, version: 3 };

	function start() {
		// The editor builds its own previews; the canvas never plays by itself.
		if ( document.body && document.body.classList.contains( 'block-editor-page' ) ) {
			return;
		}
		init( document );
		// Lenis moves the page itself, so ScrollTrigger hears of every Lenis scroll.
		if ( window.lenis && typeof window.lenis.on === 'function' && window.ScrollTrigger ) {
			window.lenis.on( 'scroll', window.ScrollTrigger.update );
		}
		// Fonts and images change the layout after load: measure again.
		window.addEventListener( 'load', () => window.ScrollTrigger && window.ScrollTrigger.refresh() );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();

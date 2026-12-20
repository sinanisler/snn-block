/**
 * SNN GSAP pane: the Animations sub-panel of a block (the Animations icon). Its side panel edits one animation of the
 * block (the Animation fields and the Properties) and the block's Scroll Trigger.
 *
 * The timeline is a dock under the canvas. It has one lane for the top block of the selected block's tree, one for each
 * block under it that has animations, and one for the selected block itself. The lanes are grouped by what starts them:
 * each Scroll Trigger is its own group (its element, start and end, scrub and pin are written on the group's head), and
 * the blocks that play when in view share one. Click a lane name to select that block, click a bar to edit that
 * animation on the right, drag a bar to move it, drag its right edge to resize it, drag the ruler to scrub,
 * double-click a lane to add an animation there. Play runs every lane on the canvas together with the front end's own
 * builder (assets/js/snn-animate.js, window.snnAnimate.preview), without the triggers.
 *
 * What is written here is what the front end plays: the attributes become data-snn-anim as JSON
 * (SNN_Animation::block_attribute in animation.php). A preset is not stored; picking one writes its values.
 *
 * Loaded in the block editor (see includes/block/layout-blocks.php). Exposes snn.animationPane.
 * Uses wp.element, wp.data, wp.blocks and wp.components, so it runs on the editor's own React and data store.
 */
( function ( wp, C ) {
	const { createElement: h, createPortal, Fragment, useState, useRef, useEffect, useLayoutEffect } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { ResizableBox } = wp.components;
	const { dispatch, useSelect } = wp.data;
	const { getBlockType } = wp.blocks;
	const { Row, Select, Accordion, Switch, AnimationPicker, tipAttr } = C;
	const DATA = snn.data.animation || {};
	const EASES = DATA.eases || [ 'power2.out' ];
	const MORE_PROPS = DATA.moreProps || [];
	const PRESET_GROUPS = ( snn.data.controls || {} ).animations || [];
	// The values each preset writes (animation-presets.php, through SNN_Animation::options), by its value.
	const PATCH_OF = {};
	PRESET_GROUPS.forEach( ( g ) => g.items.forEach( ( i ) => {
		PATCH_OF[ i.value ] = i.patch || null;
	} ) );
	// The lane names: the left column of the timeline, in px.
	const LABEL_W = 120;
	const LANE_MAX = 20;
	// The timeline dock: its height in px, kept in the browser between sessions.
	const DOCK_KEY = 'snn-anp-dock-height';
	// About what the dock's head, transport, ruler, one lane and the hint take: nothing is cut off at this height.
	const DOCK_MIN = 220;
	const DOCK_DEFAULT = 260;

	function loadDockHeight() {
		try {
			const v = parseInt( window.localStorage.getItem( DOCK_KEY ), 10 );
			return v >= DOCK_MIN ? v : DOCK_DEFAULT;
		} catch ( e ) {
			return DOCK_DEFAULT;
		}
	}

	function saveDockHeight( v ) {
		try {
			window.localStorage.setItem( DOCK_KEY, String( v ) );
		} catch ( e ) {
			// The height is then kept for this page only.
		}
	}

	/** The rows Properties always shows, with the value the other side takes when one side is typed first. */
	const BASE_PROPS = [
		{ key: 'x', def: 0 },
		{ key: 'y', def: 0 },
		{ key: 'opacity', def: 1 },
		{ key: 'scale', def: 1 },
		{ key: 'rotation', def: 0 },
		{ key: 'blur', def: 0 },
	];
	const BASE_KEYS = BASE_PROPS.map( ( p ) => p.key );

	/** The Scroll Trigger of a block that has none set: the same as SNN_Animation::clean_scroll. */
	const DEFAULT_SCROLL = {
		on: true,
		start: 'top 80%',
		end: 'bottom 20%',
		scrub: false,
		once: true,
		markers: false,
		loop: false,
		pin: false,
		trigger: 'self',
		devices: {},
	};

	/** The screens of the animations: desktop and the views of Global styles, widest first. */
	const screenIds = () => [ 'desktop' ].concat( snn.views.ids() );
	const screenName = ( id ) => ( id === 'desktop' ? __( 'Desktop', 'snn' ) : snn.views.name( snn.views.device( id ) ) );
	/** The view the editor shows, as a screen id. */
	const useScreen = () => useSelect( ( select ) => snn.views.key( snn.views.now( select ) ) || 'desktop', [] );
	/** The screens a screen inherits from, widest first (itself not included). */
	const wider = ( id ) => ( id === 'desktop' ? [] : snn.views.ids().slice( 0, Math.max( 0, snn.views.ids().indexOf( id ) ) ) );
	const TIMING = [ 'start', 'duration', 'stagger', 'staggerFrom', 'ease' ];
	/** A tween as a screen plays it, from desktop down to the screen (upto: true includes the screen itself). */
	function tweenAt( t, id, upto ) {
		const out = { ...t, from: { ...( t.from || {} ) }, to: { ...( t.to || {} ) } };
		wider( id ).concat( upto && id !== 'desktop' ? [ id ] : [] ).forEach( ( v ) => {
			const own = t[ v ] || {};
			TIMING.forEach( ( k ) => own[ k ] !== undefined && ( out[ k ] = own[ k ] ) );
			Object.assign( out.from, own.from || {} );
			Object.assign( out.to, own.to || {} );
		} );
		return out;
	}
	/** The Scroll Trigger as a screen uses it (upto: with the screen's own values). */
	function scrollAt( sc, id, upto ) {
		const out = { ...sc };
		wider( id ).concat( upto && id !== 'desktop' ? [ id ] : [] ).forEach( ( v ) => Object.assign( out, ( sc.views || {} )[ v ] || {} ) );
		return out;
	}

	function hasMotion( t ) {
		const filled = ( o ) => !! o && Object.keys( o ).length > 0;
		return filled( t.from ) || filled( t.to ) || Object.keys( t ).some( ( d ) => /^(tablet|mobile|bp-)/.test( d ) && t[ d ] && ( filled( t[ d ].from ) || filled( t[ d ].to ) ) );
	}

	/** What the pane shows for a block: its tweens and Scroll Trigger. */
	function stateOf( a ) {
		const raw = a.gsapScroll && typeof a.gsapScroll === 'object' && ! Array.isArray( a.gsapScroll ) ? a.gsapScroll : {};
		const scroll = { ...DEFAULT_SCROLL, ...raw, devices: { ...DEFAULT_SCROLL.devices, ...( raw.devices || {} ) } };
		const tweens = Array.isArray( a.gsapTweens ) ? a.gsapTweens : [];
		return { tweens, scroll };
	}

	/** The object the runtime reads ({ trigger, tweens }): the same shape as SNN_Animation::spec. */
	function specOf( tweens, scroll ) {
		return { trigger: { ...DEFAULT_SCROLL, ...( scroll || {} ) }, tweens: ( tweens || [] ).filter( hasMotion ) };
	}

	/** Whether a block loops: Loop belongs to the Scroll Trigger being off, on the front end and in the preview. */
	function loops( sc ) {
		return !! sc.loop && ! sc.on;
	}

	/* ------------------------------------------------------------------
	 * Small parts
	 * ---------------------------------------------------------------- */

	function icon( name ) {
		const paths = {
			rewind: [ 'M3 3h1.6v10H3z', 'M13 3 6.5 8l6.5 5z' ],
			play: [ 'M5 3l8 5-8 5z' ],
			pause: [ 'M4.5 3h2.4v10H4.5z', 'M9.1 3h2.4v10H9.1z' ],
		};
		return h(
			'svg',
			{ className: 'snn-anp-icon', viewBox: '0 0 16 16', 'aria-hidden': 'true', focusable: 'false' },
			( paths[ name ] || [] ).map( ( d, i ) => h( 'path', { key: i, d, fill: 'currentColor' } ) )
		);
	}

	/**
	 * A number typed in a text field. The text stays as typed ("0.", "-") while the field has the focus; it takes
	 * the value again on leaving. onCommit gets the number, or null when the field is cleared.
	 */
	function NumField( { value, label, placeholder, tip, onCommit } ) {
		const shown = value === undefined || value === null ? '' : String( value );
		const [ text, setText ] = useState( shown );
		const [ focused, setFocused ] = useState( false );
		useEffect( () => {
			if ( ! focused ) {
				setText( shown );
			}
		}, [ shown, focused ] );
		return h( 'input', {
			type: 'text',
			inputMode: 'decimal',
			className: 'snn-input snn-anp-num',
			value: text,
			placeholder: placeholder || '',
			spellCheck: false,
			autoComplete: 'off',
			'aria-label': label,
			...( tip ? tipAttr( tip ) : {} ),
			onFocus: () => setFocused( true ),
			onBlur: () => {
				setFocused( false );
				setText( shown );
			},
			onChange: ( e ) => {
				const v = e.target.value.trim();
				setText( e.target.value );
				if ( v === '' ) {
					onCommit( null );
				} else if ( /^-?(\d+\.?\d*|\.\d+)$/.test( v ) ) {
					onCommit( parseFloat( v ) );
				}
			},
		} );
	}

	/** The curve of an ease, drawn on the canvas: the same look as the timeline's lines. */
	function drawCurve( canvas, ease ) {
		if ( ! canvas || ! window.gsap || ! window.gsap.parseEase ) {
			return;
		}
		const x = canvas.getContext( '2d' );
		const W = canvas.width;
		const H = canvas.height;
		x.clearRect( 0, 0, W, H );
		x.strokeStyle = '#e0e0e0';
		x.lineWidth = 1;
		x.beginPath();
		x.moveTo( 0, H - 6 );
		x.lineTo( W, H - 6 );
		x.moveTo( 0, 6 );
		x.lineTo( W, 6 );
		x.stroke();
		const f = window.gsap.parseEase( ease );
		// A canvas cannot read CSS variables: the admin colour scheme's accent, read from the page.
		x.strokeStyle = getComputedStyle( document.body ).getPropertyValue( '--wp-admin-theme-color' ).trim() || '#3858e9';
		x.lineWidth = 2;
		x.beginPath();
		for ( let i = 0; i <= W; i++ ) {
			const y = H - 6 - f( i / W ) * ( H - 12 );
			if ( i ) {
				x.lineTo( i, y );
			} else {
				x.moveTo( i, y );
			}
		}
		x.stroke();
	}

	/**
	 * A new tween: no property values, so it plays nothing until a preset is picked or a value is typed.
	 * Its timing starts at the given start, 0.7 s, power2.out.
	 */
	function newTween( start ) {
		return {
			start: Math.round( Math.max( 0, start ) * 20 ) / 20,
			duration: 0.7,
			stagger: 0,
			staggerFrom: 'start',
			ease: 'power2.out',
			target: 'self',
			split: '',
			decimals: 0,
			from: {},
			to: {},
		};
	}

	/** The name of a tween on its bar: its split and target, then the properties it sets. */
	function tweenName( t ) {
		const keys = [ ...new Set( Object.keys( t.from || {} ).concat( Object.keys( t.to || {} ) ) ) ];
		const head = [ t.split ? t.split : '', t.target && t.target !== 'self' ? '→ ' + t.target : '' ].filter( Boolean ).join( ' ' );
		const body = keys.length ? keys.join( ' ' ) : '–';
		return head ? head + ': ' + body : body;
	}

	/** The name of a block on its lane: its name in the list view (metadata.name), else the title of its block type. */
	function nameOf( name, attrs ) {
		const meta = attrs && attrs.metadata;
		return ( meta && meta.name ) || ( getBlockType( name ) || {} ).title || name;
	}

	/*
	 * Which animation of a block the fields on the right show (its index in the block's list). The dock sets it when a bar
	 * is picked; the pane of that block re-reads it.
	 */
	const picks = {};
	const pickListeners = new Set();

	function pickTween( clientId, i ) {
		picks[ clientId ] = i;
		pickListeners.forEach( ( fn ) => fn() );
	}

	function usePickedTween( clientId ) {
		const [ , bump ] = useState( 0 );
		useEffect( () => {
			const fn = () => bump( ( n ) => n + 1 );
			pickListeners.add( fn );
			return () => {
				pickListeners.delete( fn );
			};
		}, [] );
		return picks[ clientId ] || 0;
	}

	/* The sections of the pane (Properties, Timeline, Scroll Trigger): open or closed, kept across blocks as the panel is. */
	const sections = { props: true, timeline: true, scroll: true };

	/*
	 * The preview on the canvas: each lane's block, with the runtime's own instance. One clock moves them all (seekPreview
	 * sets every instance to the same time), so the lanes play together, and a looping block keeps going as on the front
	 * end. It is kept here, not in the dock, and the dock takes it down when it unmounts (the dock is remounted when
	 * another block is selected).
	 */
	const preview = { items: [], key: '', pos: 0, playing: false, looping: false, raf: 0, view: null };

	/** The block's element on the canvas (in the editor's iframe), or null. */
	function canvasEl( clientId ) {
		const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		const doc = frame && frame.contentDocument ? frame.contentDocument : document;
		return doc.querySelector( '[data-block="' + clientId + '"]' );
	}

	/** The child blocks of a block on the canvas: on the front end these are the element's children (a children target). */
	function childBlocks( el ) {
		return [ ...el.querySelectorAll( '[data-block]' ) ].filter( ( c ) => c.parentElement && c.parentElement.closest( '[data-block]' ) === el );
	}

	/** Puts the canvas back as it was before the preview: each build reverts its tweens and its split texts. */
	function restorePreview() {
		preview.items.forEach( ( it ) => {
			try {
				it.inst.revert();
			} catch ( e ) {
				// The element is gone already.
			}
		} );
		preview.items = [];
		preview.key = '';
		preview.looping = false;
	}

	/**
	 * Builds the preview from a list of { clientId, spec, loop }: what each lane plays, and whether it loops. Returns true
	 * when at least one block can play. Nothing is built again while the lanes and their elements stay the same.
	 */
	function buildPreview( list ) {
		const key = ( preview.screen || 'desktop' ) + '\n' + list.map( ( x ) => x.clientId + '|' + JSON.stringify( x.spec ) ).join( '\n' );
		if ( key === preview.key && preview.items.every( ( it ) => it.el.isConnected ) ) {
			return preview.items.length > 0;
		}
		restorePreview();
		preview.key = key;
		preview.looping = list.some( ( x ) => x.loop );
		if ( ! list.length || ! window.snnAnimate || typeof window.snnAnimate.preview !== 'function' ) {
			return false;
		}
		list.forEach( ( x ) => {
			const el = canvasEl( x.clientId );
			if ( ! el ) {
				return;
			}
			// A children target means the child blocks here: WordPress puts wrappers and style tags between them.
			const inst = window.snnAnimate.preview( el, x.spec, { children: childBlocks( el ), device: preview.screen || 'desktop' } );
			if ( ! inst ) {
				return;
			}
			inst.tl.pause( 0 );
			preview.items.push( { el, inst } );
		} );
		return preview.items.length > 0;
	}

	/** Sets every block's preview to the same time, and moves the playhead of the dock. */
	function seekPreview( t ) {
		preview.pos = t;
		preview.items.forEach( ( it ) => {
			it.inst.tl.pause();
			it.inst.tl.totalTime( Math.max( 0, t ) );
		} );
		if ( preview.view ) {
			preview.view.onTime( t );
		}
	}

	/** Stops the clock. */
	function stopPreview() {
		if ( preview.raf ) {
			window.cancelAnimationFrame( preview.raf );
		}
		preview.raf = 0;
		if ( ! preview.playing ) {
			return;
		}
		preview.playing = false;
		if ( preview.view ) {
			preview.view.onPlaying( false );
		}
	}

	/**
	 * Plays from the playhead. Without a looping block it stops at the end of the last lane (and starts again from the
	 * start when the playhead is already there). With one, the clock keeps going until Pause, as the block does.
	 */
	function playPreview( end ) {
		if ( preview.playing || end <= 0 ) {
			return;
		}
		if ( ! preview.looping && preview.pos >= end - 1e-6 ) {
			preview.pos = 0;
		}
		preview.playing = true;
		if ( preview.view ) {
			preview.view.onPlaying( true );
		}
		let last = window.performance.now();
		const step = ( now ) => {
			preview.raf = 0;
			const next = preview.pos + Math.max( 0, now - last ) / 1000;
			last = now;
			const t = preview.looping ? next : Math.min( end, next );
			seekPreview( t );
			if ( ! preview.looping && t >= end ) {
				stopPreview();
			} else {
				preview.raf = window.requestAnimationFrame( step );
			}
		};
		preview.raf = window.requestAnimationFrame( step );
	}

	/** Writes a block's animations and Scroll Trigger (the attributes the sub-panel writes for the selected block). */
	function writeTweens( clientId, tweens, scroll ) {
		dispatch( 'core/block-editor' ).updateBlockAttributes( clientId, { gsapTweens: tweens, gsapScroll: scroll } );
	}

	/* ------------------------------------------------------------------
	 * The timeline dock
	 * ---------------------------------------------------------------- */

	/**
	 * The dock under the canvas. Its lanes: the top block of the selected block's tree, every block under it that has
	 * animations, and the selected block itself. One time line for all of them.
	 */
	/** How far a tween's stagger spreads its children past its own duration: the last child starts this much later. */
	function spreadOf( t, kids ) {
		return t.stagger > 0 && kids > 1 ? t.stagger * ( kids - 1 ) : 0;
	}

	/** When a lane ends on a screen: its last tween, with the stagger of its children. */
	function laneEnd( l, screen ) {
		return l.st.tweens.reduce( ( m, t ) => {
			const tw = tweenAt( t, screen, true );
			return Math.max( m, tw.start + tw.duration + spreadOf( tw, l.kids ) );
		}, 0 );
	}

	/**
	 * What starts a lane's block: its group on the timeline. A Scroll Trigger on the block itself is a group of its own;
	 * one on the parent or a selector is shared by every block that names the same element and range. The blocks that
	 * play when in view share one group. Returns { key, label }.
	 */
	function groupOf( l, screen ) {
		const sc = scrollAt( l.st.scroll, screen, true );
		if ( ! l.st.tweens.length ) {
			return { key: 'none', label: __( 'No animation', 'snn' ) };
		}
		if ( sc.devices && sc.devices[ screen ] === false ) {
			return { key: 'off-' + screen, label: sprintf( /* translators: %s: view name */ __( 'Off on %s', 'snn' ), screenName( screen ) ) };
		}
		if ( ! sc.on ) {
			return { key: 'view' + ( sc.loop ? '-loop' : '' ), label: sc.loop ? __( 'Plays when in view · loops', 'snn' ) : __( 'Plays when in view', 'snn' ) };
		}
		const who = sc.trigger === 'self' || ! sc.trigger ? l.label : sc.trigger === 'parent' ? __( 'parent of', 'snn' ) + ' ' + l.label : sc.trigger;
		const scrub = sc.scrub === true ? __( 'scrub', 'snn' ) : Number( sc.scrub ) > 0 ? __( 'scrub', 'snn' ) + ' ' + sc.scrub + 's' : sc.once ? __( 'plays once', 'snn' ) : __( 'plays, reverses', 'snn' );
		const parts = [ __( 'Scroll', 'snn' ) + ': ' + who, sc.start + ' → ' + sc.end, scrub ];
		if ( sc.pin ) {
			parts.push( __( 'pin', 'snn' ) );
		}
		const owner = sc.trigger === 'self' || ! sc.trigger ? l.clientId : sc.trigger === 'parent' ? 'parent:' + l.parentId : sc.trigger;
		return { key: [ 'scroll', owner, sc.start, sc.end, String( sc.scrub ), sc.once ? 'once' : 'rev', sc.pin ? 'pin' : '' ].join( '|' ), label: parts.join( ' · ' ) };
	}

	function TimelineDock( { clientId, onClose } ) {
		// The blocks of the tree, top block first (the store's own block objects, so a change in one re-renders the dock).
		const blocks = useSelect(
			( select ) => {
				const be = select( 'core/block-editor' );
				let top = clientId;
				for ( let p = be.getBlockRootClientId( top ); p; p = be.getBlockRootClientId( top ) ) {
					top = p;
				}
				const out = [];
				const walk = ( b ) => {
					if ( b ) {
						out.push( b );
						( b.innerBlocks || [] ).forEach( walk );
					}
				};
				walk( be.getBlock( top ) );
				return out;
			},
			[ clientId ]
		);
		const parentOf = {};
		blocks.forEach( ( b ) => ( b.innerBlocks || [] ).forEach( ( c ) => {
			parentOf[ c.clientId ] = b.clientId;
		} ) );
		const picked = usePickedTween( clientId );
		// The preview and timeline bars follow the view the editor shows.
		const screen = useScreen();
		preview.screen = screen;
		const [ playing, setPlaying ] = useState( preview.playing );
		const [ width, setWidth ] = useState( 600 );
		const [ drag, setDrag ] = useState( null );
		// The page of the ruler: the time it starts at is page * total (see showTime).
		const [ page, setPage ] = useState( 0 );
		const tlRef = useRef( null );
		const rulerRef = useRef( null );
		const phRef = useRef( null );
		const timeRef = useRef( null );
		const latest = useRef( null );

		const lanes = blocks
			.map( ( b ) => ( { clientId: b.clientId, parentId: parentOf[ b.clientId ] || '', name: b.name, attrs: b.attributes || {}, kids: ( b.innerBlocks || [] ).length, st: stateOf( b.attributes || {} ) } ) )
			.filter( ( l ) => l.st.tweens.length > 0 || l.clientId === clientId );
		// Two blocks of one kind get numbers on their lanes: Text 1, Text 2.
		const names = lanes.map( ( l ) => nameOf( l.name, l.attrs ) );
		const count = {};
		names.forEach( ( n ) => {
			count[ n ] = ( count[ n ] || 0 ) + 1;
		} );
		const seen = {};
		lanes.forEach( ( l, i ) => {
			const n = names[ i ];
			seen[ n ] = ( seen[ n ] || 0 ) + 1;
			l.label = count[ n ] > 1 ? n + ' ' + seen[ n ] : n;
		} );

		const top = blocks[ 0 ];
		const selected = lanes.find( ( l ) => l.clientId === clientId ) || { st: { tweens: [], scroll: DEFAULT_SCROLL } };
		const selCount = selected.st.tweens.length;
		const cur = selCount ? Math.min( picked, selCount - 1 ) : -1;
		const end = lanes.reduce( ( m, l ) => Math.max( m, laneEnd( l, screen ) ), 0 );
		const total = Math.max( 1.5, end ) + 0.2;
		const k = Math.max( 40, width - LABEL_W ) / total;
		const pageStart = page * total;
		const looping = lanes.some( ( l ) => l.st.tweens.length > 0 && loops( l.st.scroll ) );
		latest.current = { lanes, clientId, end, total, k, page, looping };

		const laneOf = ( id ) => latest.current.lanes.find( ( l ) => l.clientId === id );
		const selectBlock = ( id ) => {
			if ( id !== latest.current.clientId ) {
				dispatch( 'core/block-editor' ).selectBlock( id );
			}
		};
		const previewList = () =>
			latest.current.lanes
				.filter( ( l ) => l.st.tweens.length > 0 )
				.map( ( l ) => ( { clientId: l.clientId, spec: specOf( l.st.tweens, l.st.scroll ), loop: loops( l.st.scroll ) } ) )
				.filter( ( x ) => x.spec.tweens.length > 0 );

		/*
		 * The ruler shows one page at a time, a page as long as the ruler (total). The page follows the playhead, so a
		 * looping block keeps moving on past the ruler, and the bars and the playhead stay where their time is.
		 */
		const showTime = ( t ) => {
			const L = latest.current;
			const n = Math.max( 0, Math.floor( t / L.total + 1e-9 ) );
			if ( n !== L.page ) {
				setPage( n );
			}
			if ( phRef.current ) {
				phRef.current.style.left = LABEL_W + ( t - n * L.total ) * L.k + 'px';
			}
			if ( timeRef.current ) {
				timeRef.current.textContent = L.looping ? t.toFixed( 2 ) + ' s, looping' : t.toFixed( 2 ) + ' / ' + L.end.toFixed( 2 ) + 's';
			}
		};
		// The playhead and the time follow the preview; after a change the last position stays.
		useEffect( () => {
			showTime( preview.pos );
		} );

		// This dock is the preview's view while it is mounted. Unmounting takes the preview down.
		useEffect( () => {
			const view = { onTime: showTime, onPlaying: setPlaying };
			preview.view = view;
			return () => {
				if ( preview.view === view ) {
					preview.view = null;
				}
				stopPreview();
				restorePreview();
			};
		}, [] );

		// The timeline's width follows the dock.
		useLayoutEffect( () => {
			const el = tlRef.current;
			if ( ! el ) {
				return undefined;
			}
			const measure = () => setWidth( el.clientWidth || 600 );
			measure();
			if ( typeof ResizeObserver === 'undefined' ) {
				return undefined;
			}
			const ro = new ResizeObserver( measure );
			ro.observe( el );
			return () => ro.disconnect();
		}, [] );

		const seek = ( t ) => {
			stopPreview();
			buildPreview( previewList() );
			seekPreview( Math.max( 0, t ) );
		};
		const onPlay = () => {
			if ( preview.playing ) {
				stopPreview();
				return;
			}
			if ( buildPreview( previewList() ) ) {
				playPreview( latest.current.end );
			}
		};
		const onRewind = () => seek( 0 );

		// Drags on the ruler scrub. A bar moves or resizes; the change is written when the mouse is let go.
		const scrubStart = ( e ) => {
			e.preventDefault();
			const rect = rulerRef.current ? rulerRef.current.getBoundingClientRect() : null;
			const at = ( x ) =>
				latest.current.page * latest.current.total +
				Math.min( latest.current.total, Math.max( 0, ( x - ( rect ? rect.left : 0 ) ) / latest.current.k ) );
			seek( at( e.clientX ) );
			const move = ( m ) => seek( at( m.clientX ) );
			const up = () => {
				window.removeEventListener( 'pointermove', move );
				window.removeEventListener( 'pointerup', up );
			};
			window.addEventListener( 'pointermove', move );
			window.addEventListener( 'pointerup', up );
		};
		const barStart = ( e, id, i, resize ) => {
			e.preventDefault();
			e.stopPropagation();
			const lane = laneOf( id );
			if ( ! lane || ! lane.st.tweens[ i ] ) {
				return;
			}
			const tw = tweenAt( lane.st.tweens[ i ], screen, true );
			const x0 = e.clientX;
			const snap = ( v ) => Math.round( v * 20 ) / 20;
			let next = null;
			let moved = false;
			const move = ( m ) => {
				const dx = m.clientX - x0;
				if ( Math.abs( dx ) > 2 ) {
					moved = true;
				}
				const d = dx / latest.current.k;
				next = resize
					? { start: tw.start, duration: Math.max( 0.05, snap( tw.duration + d ) ) }
					: { start: Math.max( 0, snap( tw.start + d ) ), duration: tw.duration };
				setDrag( { clientId: id, i, ...next } );
			};
			const up = () => {
				window.removeEventListener( 'pointermove', move );
				window.removeEventListener( 'pointerup', up );
				setDrag( null );
				if ( ! moved || ! next ) {
					// A click: the animation is picked and its block selected, so the fields on the right show it.
					pickTween( id, i );
					selectBlock( id );
					return;
				}
				const now = laneOf( id );
				if ( now ) {
					const patch = resize ? { duration: next.duration } : { start: next.start };
					writeTweens( id, now.st.tweens.map( ( x, j ) => ( j === i ? ( screen === 'desktop' ? { ...x, ...patch } : { ...x, [ screen ]: { ...( x[ screen ] || {} ), ...patch } } ) : x ) ), now.st.scroll );
				}
			};
			window.addEventListener( 'pointermove', move );
			window.addEventListener( 'pointerup', up );
		};
		const addAt = ( id, start ) => {
			const lane = laneOf( id );
			if ( ! lane || lane.st.tweens.length >= LANE_MAX ) {
				return;
			}
			const at = start === undefined ? lane.st.tweens.reduce( ( m, t ) => { const tw = tweenAt( t, screen, true ); return Math.max( m, tw.start + tw.duration ); }, 0 ) : start;
			writeTweens( id, [ ...lane.st.tweens, newTween( at ) ], lane.st.scroll );
			pickTween( id, lane.st.tweens.length );
			selectBlock( id );
		};

		/* ---------- the transport ---------- */
		const has = lanes.some( ( l ) => l.st.tweens.length > 0 );
		const transport = h(
			'div',
			{ className: 'snn-anp-transport' },
			h(
				'button',
				{ type: 'button', className: 'snn-anp-round', 'aria-label': __( 'Rewind', 'snn' ), ...tipAttr( 'anim.rewind' ), disabled: ! has, onClick: onRewind },
				icon( 'rewind' )
			),
			h(
				'button',
				{
					type: 'button',
					className: 'snn-anp-round is-primary',
					'aria-label': playing ? __( 'Pause', 'snn' ) : __( 'Play', 'snn' ),
					...tipAttr( 'anim.play' ),
					disabled: ! has,
					onClick: onPlay,
				},
				icon( playing ? 'pause' : 'play' )
			),
			h( 'span', { className: 'snn-anp-time', ref: timeRef } ),
			h(
				'button',
				{ type: 'button', className: 'snn-bt-link snn-anp-add', disabled: selCount >= LANE_MAX, onClick: () => addAt( clientId ), ...tipAttr( 'anim.add' ) },
				__( 'Add animation', 'snn' )
			)
		);

		/* ---------- the ruler and the lanes ---------- */
		const ticks = [];
		const step = total > 6 ? 1 : 0.5;
		for ( let n = Math.floor( pageStart / step + 1e-9 ); n * step - pageStart <= total + 1e-6; n++ ) {
			const s = n * step;
			const at = ( s - pageStart ) * k;
			if ( at < -1e-6 ) {
				continue;
			}
			ticks.push( h( 'i', { key: 't' + n, className: 'snn-anp-tick', style: { left: at + 'px' } } ) );
			if ( s % 1 === 0 ) {
				ticks.push( h( 'b', { key: 'l' + n, className: 'snn-anp-tick-label', style: { left: at + 'px' } }, s + 's' ) );
			}
		}
		const laneRow = ( l ) => {
			const isSel = l.clientId === clientId;
			const isOff = l.st.scroll.devices && l.st.scroll.devices[ screen ] === false;
			const bars = l.st.tweens.map( ( t, i ) => {
				const tw = tweenAt( t, screen, true );
				const hasOwn = screen !== 'desktop' && t[ screen ] && ( t[ screen ].start !== undefined || t[ screen ].duration !== undefined || t[ screen ].stagger !== undefined );
				const v = drag && drag.clientId === l.clientId && drag.i === i ? { ...tw, start: drag.start, duration: drag.duration } : tw;
				return h(
					'div',
					{
						key: i,
						className: 'snn-anp-bar' + ( isSel && i === cur ? ' is-on' : '' ) + ( hasOwn ? ' is-screen' : '' ),
						style: { left: ( v.start - pageStart ) * k + 'px', width: Math.max( 8, v.duration * k ) + 'px' },
						...tipAttr( 'anim.bar' ),
						onPointerDown: ( e ) => barStart( e, l.clientId, i, false ),
					},
					h( 'span', { className: 'snn-anp-bar-text' }, tweenName( tw ) ),
					// The stagger's spread: a light tail after the bar, as far as the last child starts later.
					spreadOf( tw, l.kids ) > 0 ? h( 'span', { className: 'snn-anp-tail', 'aria-hidden': 'true', style: { width: spreadOf( tw, l.kids ) * k + 'px' } } ) : null,
					h( 'span', { className: 'snn-anp-rz', onPointerDown: ( e ) => barStart( e, l.clientId, i, true ) } )
				);
			} );
			return h(
				'div',
				{ key: l.clientId, className: 'snn-anp-row' + ( isSel ? ' is-sel' : '' ) + ( isOff ? ' is-off' : '' ) },
				h(
					'button',
					{ type: 'button', className: 'snn-anp-name', ...tipAttr( 'anim.lane' ), onClick: () => selectBlock( l.clientId ) },
					l.label
				),
				h(
					'div',
					{
						className: 'snn-anp-lane',
						onDoubleClick: ( e ) => {
							if ( e.target === e.currentTarget ) {
								addAt( l.clientId, pageStart + e.nativeEvent.offsetX / k );
							}
						},
					},
					bars
				)
			);
		};
		// The lanes in tree order, a head row before each change of group (what starts the blocks below it).
		const groupedRows = () => {
			const out = [];
			let last = null;
			lanes.forEach( ( l ) => {
				const g = groupOf( l, screen );
				if ( g.key !== last ) {
					last = g.key;
					out.push( h( 'div', { key: 'g-' + l.clientId, className: 'snn-anp-group', title: g.label }, g.label ) );
				}
				out.push( laneRow( l ) );
			} );
			return out;
		};
		const timeline = h(
			'div',
			{ className: 'snn-anp-tl', ref: tlRef },
			h( 'div', { className: 'snn-anp-ruler', ref: rulerRef, onPointerDown: scrubStart, ...tipAttr( 'anim.ruler' ) }, ticks ),
			h( 'div', { className: 'snn-anp-rows' }, groupedRows() ),
			h( 'div', { className: 'snn-anp-ph', ref: phRef } )
		);
		const hint = h(
			'p',
			{ className: 'snn-anp-hint snn-anp-dock-hint' },
			selCount
				? __( 'Drag a bar to move it, its right edge to resize. Click a bar or a name to edit it on the right. Double-click a lane to add there.', 'snn' )
				: __( 'No animation on this block yet. Double-click its lane, or use Add animation.', 'snn' )
		);

		return h(
			Fragment,
			null,
			h(
				'div',
				{ className: 'snn-anp-dock-head' },
				h( 'span', { className: 'snn-anp-dock-name' }, __( 'Timeline', 'snn' ) ),
				screen !== 'desktop' ? h( 'span', { className: 'snn-anp-dock-screen' }, screenName( screen ) ) : null,
				top ? h( 'span', { className: 'snn-anp-dock-block' }, nameOf( top.name, top.attributes ) ) : null,
				h(
					'button',
					{ type: 'button', className: 'snn-anp-dock-close', 'aria-label': __( 'Close the timeline', 'snn' ), onClick: onClose },
					'×'
				)
			),
			h( 'div', { className: 'snn-anp-dock-body' }, transport, timeline, hint )
		);
	}

	/* ------------------------------------------------------------------
	 * The side panel
	 * ---------------------------------------------------------------- */

	/** A value typed in a text field: a number when it reads as one, else the text (a colour, 50%, circle(...)). */
	function ValField( { value, label, placeholder, tip, onCommit } ) {
		const shown = value === undefined || value === null ? '' : String( value );
		const [ text, setText ] = useState( shown );
		const [ focused, setFocused ] = useState( false );
		useEffect( () => {
			if ( ! focused ) {
				setText( shown );
			}
		}, [ shown, focused ] );
		const commit = ( raw ) => {
			const v = raw.trim();
			if ( v === '' ) {
				onCommit( null );
			} else if ( /^-?(\d+\.?\d*|\.\d+)$/.test( v ) ) {
				onCommit( parseFloat( v ) );
			} else {
				onCommit( v );
			}
		};
		return h( 'input', {
			type: 'text',
			className: 'snn-input snn-anp-num',
			value: text,
			placeholder: placeholder || '',
			spellCheck: false,
			autoComplete: 'off',
			'aria-label': label,
			...( tip ? tipAttr( tip ) : {} ),
			onFocus: () => setFocused( true ),
			onBlur: ( e ) => {
				setFocused( false );
				commit( e.target.value );
			},
			onKeyDown: ( e ) => {
				if ( e.key === 'Enter' ) {
					commit( e.target.value );
				}
			},
			onChange: ( e ) => {
				setText( e.target.value );
				// Numbers are written as they are typed; a text is written on Enter or on leaving the field.
				const v = e.target.value.trim();
				if ( v === '' || /^-?(\d+\.?\d*|\.\d+)$/.test( v ) ) {
					commit( v );
				}
			},
		} );
	}

	/** A select of a few words, and a text field for a selector when the last option ("custom") is picked. */
	function TargetField( { value, words, label, placeholder, onChange } ) {
		const isWord = words.some( ( w ) => w.value === value );
		const [ custom, setCustom ] = useState( ! isWord );
		useEffect( () => {
			setCustom( ! isWord );
		}, [ value, isWord ] );
		const selected = custom ? '__custom' : value;
		return h(
			'div',
			{ className: 'snn-anp-target' },
			h( Select, {
				value: selected,
				options: words.concat( [ { value: '__custom', label: __( 'Selector…', 'snn' ) } ] ),
				label,
				onChange: ( v ) => {
					if ( v === '__custom' ) {
						setCustom( true );
					} else {
						setCustom( false );
						onChange( v );
					}
				},
			} ),
			custom
				? h( 'input', {
						type: 'text',
						className: 'snn-input',
						value: isWord ? '' : value,
						placeholder: placeholder || '.class or #id',
						spellCheck: false,
						'aria-label': label,
						onChange: ( e ) => onChange( e.target.value.trim() === '' ? words[ 0 ].value : e.target.value ),
				  } )
				: null
		);
	}

	/**
	 * The Animations sub-panel. The fields show the animation picked in the timeline (Animation, Properties), and the Scroll
	 * Trigger of the block. attrs: the block's attributes. onChange({ tweens, scroll }) writes them back. clientId: the block.
	 */
	function AnimationsPane( { attrs, clientId, onChange } ) {
		const st = stateOf( attrs || {} );
		const tweens = st.tweens;
		const scroll = st.scroll;
		const picked = usePickedTween( clientId );
		const [ , bump ] = useState( 0 );
		const [ dockHeight, setDockHeight ] = useState( loadDockHeight );
		const [ dockHost, setDockHost ] = useState( null );
		// The screen the fields edit: the view the editor shows (the top bar, or the buttons above Properties).
		const device = useScreen();
		const setDevice = ( id ) => snn.views.go( id === 'desktop' ? 'Desktop' : snn.views.device( id ) );
		// Properties added in this session that have no value yet, so their row shows.
		const [ added, setAdded ] = useState( [] );
		const [ newKey, setNewKey ] = useState( '' );
		const curveRef = useRef( null );
		const cur = tweens.length ? Math.min( picked, tweens.length - 1 ) : -1;
		const tween = cur >= 0 ? tweens[ cur ] : null;
		const open = sections;
		const setOpen = ( patch ) => {
			Object.assign( sections, patch );
			bump( ( n ) => n + 1 );
		};

		const commit = ( nextTweens, nextScroll ) => onChange( { tweens: nextTweens, scroll: nextScroll || scroll } );
		const setTween = ( i, patch ) => commit( tweens.map( ( t, j ) => ( j === i ? { ...t, ...patch } : t ) ) );
		const setScroll = ( patch ) => commit( tweens, { ...scroll, ...patch } );

		useEffect( () => {
			try {
				drawCurve( curveRef.current, tween ? tweenAt( tween, device, true ).ease : 'none' );
			} catch ( e ) {
				// An ease GSAP does not know yet (still being typed): no curve.
			}
		}, [ tween ? tweenAt( tween, device, true ).ease : '', cur, device ] );

		/*
		 * The timeline dock: a box at the bottom of the editor's content column, between the list view and the sidebar,
		 * above the breadcrumb footer. It exists while the Timeline is open. The column gets a class that lets the canvas
		 * give up the room the dock takes.
		 */
		useLayoutEffect( () => {
			if ( ! open.timeline ) {
				return undefined;
			}
			const column = document.querySelector( '.interface-interface-skeleton__content' );
			if ( ! column ) {
				return undefined;
			}
			const node = document.createElement( 'div' );
			node.className = 'snn-anp-host';
			column.appendChild( node );
			column.classList.add( 'snn-anp-docked' );
			setDockHost( node );
			return () => {
				column.classList.remove( 'snn-anp-docked' );
				node.remove();
				setDockHost( null );
			};
		}, [ open.timeline ] );

		const removeTween = () => {
			commit( tweens.filter( ( _, j ) => j !== cur ) );
			pickTween( clientId, Math.max( 0, cur - 1 ) );
		};

		/* A preset: its values are written into the animation (and its Scroll Trigger part into the block's). */
		const applyPreset = ( token ) => {
			const patch = PATCH_OF[ token ];
			if ( ! patch || ! tween ) {
				return;
			}
			const tp = patch.tween || {};
			const next = { ...tween };
			[ 'split', 'start', 'duration', 'stagger', 'ease' ].forEach( ( k ) => {
				if ( tp[ k ] !== undefined ) {
					next[ k ] = tp[ k ];
				}
			} );
			next.from = { ...( tween.from || {} ), ...( tp.from || {} ) };
			next.to = { ...( tween.to || {} ), ...( tp.to || {} ) };
			const sp = patch.scroll || {};
			const nextScroll = Object.keys( sp ).length ? { ...scroll, ...sp, devices: { ...scroll.devices, ...( sp.devices || {} ) } } : scroll;
			commit( tweens.map( ( t, j ) => ( j === cur ? next : t ) ), nextScroll );
		};

		/* The from and to of the screen being edited: the tween's own (desktop), or its tablet or mobile values. */
		const levelOf = ( t ) => ( device === 'desktop' ? { from: t.from || {}, to: t.to || {} } : { from: ( t[ device ] || {} ).from || {}, to: ( t[ device ] || {} ).to || {} } );
		/** Writes the screen's own part of the tween: a patch of its keys; an empty one is taken away, and so is an empty screen. */
		const writeScreen = ( own ) => {
			const next = { ...( tween[ device ] || {} ), ...own };
			Object.keys( next ).forEach( ( k ) => ( next[ k ] === null || next[ k ] === undefined || ( typeof next[ k ] === 'object' && ! Object.keys( next[ k ] ).length ) ) && delete next[ k ] );
			const patch = { ...tween };
			if ( Object.keys( next ).length ) {
				patch[ device ] = next;
			} else {
				delete patch[ device ];
			}
			commit( tweens.map( ( t, j ) => ( j === cur ? patch : t ) ) );
		};
		const writeLevel = ( from, to ) => ( device === 'desktop' ? setTween( cur, { from, to } ) : writeScreen( { from, to } ) );
		/* A timing field: the tween's own on desktop, the screen's own elsewhere (null: back to the wider screen's). */
		const under = tween ? tweenAt( tween, device, false ) : {};
		const timingOf = ( k ) => ( device === 'desktop' ? tween[ k ] : ( tween[ device ] || {} )[ k ] );
		const setTiming = ( k, v ) => ( device === 'desktop' ? v !== null && setTween( cur, { [ k ]: v } ) : writeScreen( { [ k ]: v } ) );
		const timingHint = ( k ) => ( device === 'desktop' || under[ k ] === undefined ? undefined : String( under[ k ] ) );
		const scrollUnder = scrollAt( scroll, device, false );
		const scrollNow = scrollAt( scroll, device, true );
		const ownScroll = device === 'desktop' ? null : ( scroll.views || {} )[ device ] || {};
		/* A Scroll Trigger setting: the block's own on desktop, the screen's own elsewhere (null: back to the wider screen's). */
		const setScrollAt = ( k, v ) => {
			if ( device === 'desktop' ) {
				setScroll( { [ k ]: v } );
				return;
			}
			const mine = { ...ownScroll, [ k ]: v };
			if ( v === null || v === '' ) {
				delete mine[ k ];
			}
			const views = { ...( scroll.views || {} ), [ device ]: mine };
			if ( ! Object.keys( mine ).length ) {
				delete views[ device ];
			}
			setScroll( { views } );
		};

		/* A property: its from or to value. On desktop the other side takes the default when it has none. */
		const setProp = ( side, key, v ) => {
			const lv = levelOf( tween );
			const mine = { ...lv[ side ] };
			const other = { ...lv[ side === 'from' ? 'to' : 'from' ] };
			if ( v === null ) {
				delete mine[ key ];
			} else {
				mine[ key ] = v;
				const base = BASE_PROPS.find( ( p ) => p.key === key );
				if ( device === 'desktop' && base && other[ key ] === undefined ) {
					other[ key ] = base.def;
				}
			}
			if ( side === 'from' ) {
				writeLevel( mine, other );
			} else {
				writeLevel( other, mine );
			}
		};
		const removeProp = ( key ) => {
			const lv = levelOf( tween );
			const from = { ...lv.from };
			const to = { ...lv.to };
			delete from[ key ];
			delete to[ key ];
			setAdded( added.filter( ( k ) => k !== key ) );
			writeLevel( from, to );
		};
		const addProp = () => {
			const key = newKey.trim();
			if ( /^[a-zA-Z][a-zA-Z0-9]{0,39}$/.test( key ) && BASE_KEYS.indexOf( key ) === -1 && added.indexOf( key ) === -1 ) {
				setAdded( added.concat( [ key ] ) );
			}
			setNewKey( '' );
		};

		/* ---------- the tween ---------- */
		const usesCounter = tween && [ tween.from, tween.to ].some( ( o ) => o && o.counter !== undefined );
		const tweenBody = tween
			? [
					h( Row, { key: 'preset', label: __( 'Preset', 'snn' ), tip: 'anim.presets' },
						h( AnimationPicker, {
							value: '',
							multiple: false,
							groups: PRESET_GROUPS,
							tip: 'anim.presets',
							onChange: ( v ) => applyPreset( Array.isArray( v ) ? v[ v.length - 1 ] : v ),
						} )
					),
					h( 'p', { key: 'preset-hint', className: 'snn-anp-hint' }, __( 'A preset writes its values into Properties; edit them there.', 'snn' ) ),
					h( Row, { key: 'start', label: __( 'Start', 'snn' ), tip: 'anim.start' },
						h( NumField, { value: timingOf( 'start' ), placeholder: timingHint( 'start' ), label: __( 'Start', 'snn' ), tip: 'anim.start', onCommit: ( v ) => setTiming( 'start', v === null ? null : Math.max( 0, v ) ) } )
					),
					h( Row, { key: 'duration', label: __( 'Duration', 'snn' ), tip: 'anim.duration' },
						h( NumField, { value: timingOf( 'duration' ), placeholder: timingHint( 'duration' ), label: __( 'Duration', 'snn' ), tip: 'anim.duration', onCommit: ( v ) => setTiming( 'duration', v === null ? null : Math.max( 0.01, v ) ) } )
					),
					h( Row, { key: 'target', label: __( 'Target', 'snn' ), changed: !! tween.target && tween.target !== 'self' },
						h( TargetField, {
							value: tween.target || 'self',
							label: __( 'Target', 'snn' ),
							words: [ { value: 'self', label: __( 'This block', 'snn' ) }, { value: 'children', label: __( 'Its children', 'snn' ) } ],
							onChange: ( v ) => setTween( cur, { target: v } ),
						} )
					),
					h( Row, { key: 'split', label: __( 'Split text', 'snn' ), changed: !! tween.split },
						h( Select, {
							value: tween.split || '',
							options: [
								{ value: '', label: __( 'No split', 'snn' ) },
								{ value: 'words', label: __( 'Words', 'snn' ) },
								{ value: 'chars', label: __( 'Letters', 'snn' ) },
								{ value: 'lines', label: __( 'Lines', 'snn' ) },
							],
							label: __( 'Split text', 'snn' ),
							onChange: ( v ) => setTween( cur, { split: v } ),
						} )
					),
					h( Row, { key: 'stagger', label: __( 'Stagger', 'snn' ), tip: 'anim.stagger' },
						h( NumField, { value: timingOf( 'stagger' ), placeholder: timingHint( 'stagger' ), label: __( 'Stagger', 'snn' ), tip: 'anim.stagger', onCommit: ( v ) => setTiming( 'stagger', v === null ? null : Math.max( 0, v ) ) } )
					),
					tweenAt( tween, device, true ).stagger > 0
						? h( Row, { key: 'sfrom', label: __( 'Stagger from', 'snn' ), changed: !! tween.staggerFrom && tween.staggerFrom !== 'start' },
								h( Select, {
									value: tweenAt( tween, device, true ).staggerFrom || 'start',
									options: ( DATA.staggerFrom || [ 'start', 'center', 'end', 'edges', 'random' ] ).map( ( v ) => ( { value: v, label: v } ) ),
									label: __( 'Stagger from', 'snn' ),
									onChange: ( v ) => setTiming( 'staggerFrom', v ),
								} )
						  )
						: null,
					h( Row, { key: 'ease', label: __( 'Ease', 'snn' ), tip: 'anim.ease' },
						h( Fragment, null,
							h( 'input', {
								type: 'text',
								className: 'snn-input',
								list: 'snn-anp-eases',
								value: timingOf( 'ease' ) || '',
								placeholder: timingHint( 'ease' ),
								spellCheck: false,
								'aria-label': __( 'Ease', 'snn' ),
								onChange: ( e ) => setTiming( 'ease', e.target.value.replace( /[^a-zA-Z0-9.(), ]/g, '' ) || ( device === 'desktop' ? 'none' : null ) ),
							} ),
							h( 'datalist', { id: 'snn-anp-eases' }, EASES.map( ( e ) => h( 'option', { key: e, value: e } ) ) )
						)
					),
					h( 'canvas', { key: 'curve', ref: curveRef, className: 'snn-anp-curve', width: 240, height: 36, 'aria-hidden': 'true' } ),
					usesCounter
						? h( Row, { key: 'decimals', label: __( 'Decimals', 'snn' ) },
								h( NumField, { value: tween.decimals || 0, label: __( 'Decimals', 'snn' ), onCommit: ( v ) => v !== null && setTween( cur, { decimals: Math.min( 4, Math.max( 0, Math.round( v ) ) ) } ) } )
						  )
						: null,
					h(
						'button',
						{ key: 'remove', type: 'button', className: 'snn-bt-link snn-anp-danger', onClick: removeTween, ...tipAttr( 'anim.remove' ) },
						__( 'Remove animation', 'snn' )
					),
			  ]
			: null;

		/* ---------- the properties ---------- */
		const lv = tween ? levelOf( tween ) : { from: {}, to: {} };
		const desk = tween ? tweenAt( tween, device, false ) : { from: {}, to: {} };
		const extraKeys = tween
			? [ ...new Set( Object.keys( desk.from ).concat( Object.keys( desk.to ), Object.keys( lv.from ), Object.keys( lv.to ), added ) ) ].filter( ( k ) => BASE_KEYS.indexOf( k ) === -1 )
			: [];
		const propRow = ( key, removable ) =>
			h(
				Fragment,
				{ key },
				h(
					'span',
					{ className: 'snn-anp-prop' },
					key,
					removable ? h( 'button', { type: 'button', className: 'snn-anp-x', 'aria-label': __( 'Remove', 'snn' ) + ' ' + key, onClick: () => removeProp( key ) }, '×' ) : null
				),
				h( ValField, {
					value: lv.from[ key ],
					label: key + ' ' + __( 'from', 'snn' ),
					placeholder: device !== 'desktop' && desk.from[ key ] !== undefined ? String( desk.from[ key ] ) : '–',
					tip: 'anim.from',
					onCommit: ( v ) => setProp( 'from', key, v ),
				} ),
				h( ValField, {
					value: lv.to[ key ],
					label: key + ' ' + __( 'to', 'snn' ),
					placeholder: device !== 'desktop' && desk.to[ key ] !== undefined ? String( desk.to[ key ] ) : '–',
					tip: 'anim.to',
					onCommit: ( v ) => setProp( 'to', key, v ),
				} )
			);
		const propsBody = tween
			? h(
					Fragment,
					null,
					h(
						'div',
						{ className: 'snn-anp-devices', role: 'group', 'aria-label': __( 'Screen', 'snn' ) },
						screenIds().map( ( d ) => [ d, screenName( d ) ] ).map( ( [ d, label ] ) =>
							h(
								'button',
								{
									key: d,
									type: 'button',
									className: 'snn-anp-device' + ( device === d ? ' is-on' : '' ) + ( d !== 'desktop' && tween[ d ] ? ' is-used' : '' ),
									'aria-pressed': device === d ? 'true' : 'false',
									onClick: () => setDevice( d ),
								},
								label
							)
						)
					),
					device !== 'desktop' ? h( 'p', { className: 'snn-anp-hint' }, __( 'Values here apply on this screen and every narrower one. Empty fields keep the value of the wider screen, shown in grey. This switch is the editor’s view switch.', 'snn' ) ) : null,
					h(
						'div',
						{ className: 'snn-anp-grid' },
						h( 'span', { className: 'snn-anp-h' }, __( 'Property', 'snn' ) ),
						h( 'span', { className: 'snn-anp-h' }, __( 'From', 'snn' ) ),
						h( 'span', { className: 'snn-anp-h' }, __( 'To', 'snn' ) ),
						BASE_KEYS.map( ( k ) => propRow( k, false ) ),
						extraKeys.map( ( k ) => propRow( k, true ) )
					),
					h(
						'div',
						{ className: 'snn-anp-add-prop' },
						h( 'input', {
							type: 'text',
							className: 'snn-input',
							list: 'snn-anp-props',
							value: newKey,
							placeholder: __( 'Add property: scaleX, color, clipPath, counter…', 'snn' ),
							spellCheck: false,
							'aria-label': __( 'Add property', 'snn' ),
							onChange: ( e ) => setNewKey( e.target.value.replace( /[^a-zA-Z0-9]/g, '' ) ),
							onKeyDown: ( e ) => {
								if ( e.key === 'Enter' ) {
									addProp();
								}
							},
						} ),
						h( 'datalist', { id: 'snn-anp-props' }, MORE_PROPS.map( ( k ) => h( 'option', { key: k, value: k } ) ) ),
						h( 'button', { type: 'button', className: 'snn-bt-link', onClick: addProp }, __( 'Add', 'snn' ) )
					),
					h( 'p', { className: 'snn-anp-hint' }, __( 'Any GSAP property. Values: numbers, or text such as 50%, #ff5d8f, circle(0% at 50% 50%), random(-6,6). -overflow is how far the block runs past its parent. counter counts the number in the text.', 'snn' ) )
			  )
			: null;

		/* ---------- the Scroll Trigger (one for the block) ---------- */
		const scrollChanged = JSON.stringify( scroll ) !== JSON.stringify( DEFAULT_SCROLL );
		const scrubOn = scrollNow.scrub === true || Number( scrollNow.scrub ) > 0;
		const scrollBody = h(
			Fragment,
			null,
			h( Row, { label: __( 'Scroll Trigger', 'snn' ), changed: ! scroll.on, tip: 'scroll.on' },
				h( Switch, { checked: scroll.on, label: __( 'Scroll Trigger', 'snn' ), tip: 'scroll.on', onChange: ( v ) => setScroll( { on: v } ) } )
			),
			h(
				'div',
				{ className: scroll.on ? '' : 'snn-anp-off' },
				h( Row, { label: __( 'Trigger', 'snn' ), changed: scroll.trigger !== 'self' },
					h( TargetField, {
						value: scroll.trigger || 'self',
						label: __( 'Trigger', 'snn' ),
						words: [ { value: 'self', label: __( 'This block', 'snn' ) }, { value: 'parent', label: __( 'Its parent', 'snn' ) } ],
						placeholder: '#section-id',
						onChange: ( v ) => setScroll( { trigger: v } ),
					} )
				),
				h(
					'div',
					{ className: 'snn-anp-two' },
					h( 'label', { className: 'snn-anp-field' }, h( 'span', { className: 'snn-row-label', ...tipAttr( 'scroll.start' ) }, __( 'Start', 'snn' ) ),
						h( 'input', { type: 'text', className: 'snn-input', value: ownScroll ? ownScroll.start || '' : scroll.start, placeholder: ownScroll ? scrollUnder.start : undefined, maxLength: 40, spellCheck: false, 'aria-label': __( 'Start', 'snn' ), onChange: ( e ) => setScrollAt( 'start', e.target.value.replace( /[^a-z0-9 %+\-.=]/gi, '' ) ) } )
					),
					h( 'label', { className: 'snn-anp-field' }, h( 'span', { className: 'snn-row-label', ...tipAttr( 'scroll.end' ) }, __( 'End', 'snn' ) ),
						h( 'input', { type: 'text', className: 'snn-input', value: ownScroll ? ownScroll.end || '' : scroll.end, placeholder: ownScroll ? scrollUnder.end : undefined, maxLength: 40, spellCheck: false, 'aria-label': __( 'End', 'snn' ), onChange: ( e ) => setScrollAt( 'end', e.target.value.replace( /[^a-z0-9 %+\-.=]/gi, '' ) ) } )
					)
				),
				h( Row, { label: __( 'Scrub with scroll', 'snn' ), changed: scrubOn, tip: 'scroll.scrub' },
					h( Switch, { checked: scrubOn, label: __( 'Scrub with scroll', 'snn' ), tip: 'scroll.scrub', onChange: ( v ) => setScrollAt( 'scrub', ownScroll && v === ( scrollUnder.scrub === true || Number( scrollUnder.scrub ) > 0 ) ? null : v ) } )
				),
				scrubOn
					? h( Row, { label: __( 'Smoothing (s)', 'snn' ), changed: scrollNow.scrub !== true },
							h( NumField, {
								value: scrollNow.scrub === true ? '' : scrollNow.scrub,
								placeholder: __( 'none', 'snn' ),
								label: __( 'Smoothing (s)', 'snn' ),
								onCommit: ( v ) => setScrollAt( 'scrub', v === null || v <= 0 ? true : Math.min( 10, v ) ),
							} )
					  )
					: h( Row, { label: __( 'Play once', 'snn' ), changed: ownScroll ? ownScroll.once !== undefined : ! scroll.once, tip: 'scroll.once' },
							h( Switch, { checked: !! scrollNow.once, label: __( 'Play once', 'snn' ), tip: 'scroll.once', onChange: ( v ) => setScrollAt( 'once', ownScroll && v === !! scrollUnder.once ? null : v ) } )
					  ),
				h( Row, { label: __( 'Pin', 'snn' ), changed: ownScroll ? ownScroll.pin !== undefined : scroll.pin },
					h( Switch, { checked: !! scrollNow.pin, label: __( 'Pin', 'snn' ), onChange: ( v ) => setScrollAt( 'pin', ownScroll && v === !! scrollUnder.pin ? null : v ) } )
				),
				h( Row, { label: __( 'Show markers', 'snn' ), changed: scroll.markers, tip: 'scroll.markers' },
					h( Switch, { checked: scroll.markers, label: __( 'Show markers', 'snn' ), tip: 'scroll.markers', onChange: ( v ) => setScroll( { markers: v } ) } )
				)
			),
			h(
				'div',
				{ className: scroll.on ? 'snn-anp-off' : '' },
				h( Row, { label: __( 'Loop timeline', 'snn' ), changed: scroll.loop, tip: 'scroll.loop' },
					h( Switch, { checked: scroll.loop, label: __( 'Loop timeline', 'snn' ), tip: 'scroll.loop', onChange: ( v ) => setScroll( { loop: v } ) } )
				)
			),
			ownScroll ? h( 'p', { key: 'own', className: 'snn-anp-hint' }, sprintf( /* translators: %s: view name */ __( 'Start, end, scrub, play once and pin set here apply on %s and narrower screens. Empty fields keep the wider screen’s value.', 'snn' ), screenName( device ) ) ) : null,
			screenIds().map( ( d ) => [ d, sprintf( /* translators: %s: view name */ __( 'Play on %s', 'snn' ), screenName( d ) ) ] ).map( ( [ d, label ] ) =>
				h( Row, { key: d, label, changed: scroll.devices[ d ] === false },
					h( Switch, { checked: scroll.devices[ d ] !== false, label, onChange: ( v ) => setScroll( { devices: { ...scroll.devices, [ d ]: v } } ) } )
				)
			),
			h(
				'p',
				{ className: 'snn-anp-hint' },
				scroll.on
					? __( 'Plays as the trigger scrolls between start and end; with scrub it follows the scroll. End +=overflow lasts as long as the block runs past its parent.', 'snn' )
					: __( 'Plays once the block is in view. Loop repeats it.', 'snn' )
			)
		);

		/* The dock's height: at least DOCK_MIN, at most 80% of the content column, which the canvas keeps the rest of. */
		const dockMax = dockHost && dockHost.parentElement ? Math.max( DOCK_MIN, Math.round( dockHost.parentElement.clientHeight * 0.8 ) ) : DOCK_DEFAULT;
		const dockH = Math.min( Math.max( dockHeight, DOCK_MIN ), dockMax );
		const dock =
			dockHost && open.timeline
				? createPortal(
						h(
							ResizableBox,
							{
								className: 'snn-anp-dock',
								size: { width: '100%', height: dockH },
								minHeight: DOCK_MIN,
								maxHeight: dockMax,
								enable: { top: true, right: false, bottom: false, left: false, topLeft: false, topRight: false, bottomLeft: false, bottomRight: false },
								onResizeStop: ( e, dir, el ) => {
									const v = Math.round( el.offsetHeight );
									setDockHeight( v );
									saveDockHeight( v );
								},
							},
							h( TimelineDock, { clientId, onClose: () => setOpen( { timeline: false } ) } )
						),
						dockHost
				  )
				: null;

		// Order: the Animation fields first, always open (no header, no accordion), then Properties, then the Timeline (its
		// dock is under the canvas), then the Scroll Trigger.
		return h(
			'div',
			{ className: 'snn-anp' },
			tween ? h( 'div', { className: 'snn-acc' }, h( 'div', { className: 'snn-acc-body' }, tweenBody ) ) : null,
			tween
				? h( Accordion, { title: __( 'Properties', 'snn' ), open: open.props, changed: hasMotion( tween ), onToggle: ( v ) => setOpen( { props: v } ) }, propsBody )
				: null,
			h(
				Accordion,
				{ title: __( 'Timeline', 'snn' ), open: open.timeline, changed: tweens.length > 0, tip: 'anim.timeline', onToggle: ( v ) => setOpen( { timeline: v } ) },
				h( 'p', { className: 'snn-anp-hint' }, __( 'Shown below the canvas. Close it here or with its × button.', 'snn' ) ),
				dock
			),
			// Only with an animation to trigger (or with settings left from one, so they can be changed back).
			( tweens.length > 0 || scrollChanged ) && h( Accordion, { title: __( 'Scroll Trigger', 'snn' ), open: open.scroll, changed: scrollChanged, tip: 'scroll.on', onToggle: ( v ) => setOpen( { scroll: v } ) }, scrollBody )
		);
	}

	snn.animationPane = {
		AnimationsPane,
		stateOf,
		specOf,
	};
} )( window.wp, snn.controls );

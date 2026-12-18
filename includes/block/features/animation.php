<?php
/**
 * GSAP animations of the blocks (the Animations icon). A block keeps a list of tweens (gsapTweens) and one Scroll
 * Trigger (gsapScroll). They are written on the element as one JSON value, data-snn-anim, and the runtime
 * (assets/js/snn-animate.js) builds a GSAP timeline straight from it: no text format in between.
 *
 * A tween: start (its place on the block's timeline, s), duration, stagger and where the stagger starts, an ease (any
 * GSAP ease), a target (the block, its children, or a CSS selector inside it), a text split (words, chars, lines),
 * the from and to values (any GSAP property; a value is a number or a short text), and tablet and mobile values that
 * replace them on those screens. The pseudo property counter counts a number in the text (decimals sets its places);
 * the value -overflow (or overflow) is how far the element runs past its parent, measured on every refresh.
 *
 * The Scroll Trigger: on or off (off plays the timeline once the block is in view, Loop repeats it), start, end
 * (+=overflow is the overflow distance), scrub (off, on, or a number: the seconds it lags), play once, markers, pin,
 * the element that triggers (the block, its parent, or a selector), and the screens it plays on.
 *
 * The presets (animation-presets.php) are plain from and to values: picking one in the pane writes them into the
 * tween, so what a block plays is always what its fields show. A block never stores a preset.
 *
 * The animations are on only when the GSAP setting is on (Interactions and Animations settings, features/
 * interactions.php). That setting loads GSAP, ScrollTrigger and the runtime on every front-end page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Animation {

	/** The most animations one block may carry. */
	const MAX = 20;

	/** The most properties on one side (from or to) of a tween. */
	const MAX_PROPS = 30;

	/** The easings the pane suggests. Any GSAP ease may be typed. */
	const EASES = array(
		'none', 'power1.out', 'power2.out', 'power3.out', 'power4.out', 'power1.in', 'power2.in', 'power3.in', 'power4.in',
		'power1.inOut', 'power2.inOut', 'power3.inOut', 'power4.inOut', 'back.out(1.7)', 'back.in(1.7)', 'back.inOut(1.7)',
		'elastic.out(1,0.4)', 'elastic.inOut(1,0.4)', 'bounce.out', 'bounce.inOut', 'expo.out', 'expo.inOut', 'circ.out',
		'circ.inOut', 'sine.out', 'sine.inOut', 'steps(8)',
	);

	/** The properties the pane always shows (the first rows of Properties). blur is the filter blur in px. */
	const BASE_PROPS = array( 'x', 'y', 'opacity', 'scale', 'rotation', 'blur' );

	/** More properties the pane suggests when one is added. Any GSAP or CSS property in camelCase may be typed. */
	const MORE_PROPS = array(
		'xPercent', 'yPercent', 'scaleX', 'scaleY', 'rotationX', 'rotationY', 'skewX', 'skewY', 'transformOrigin',
		'transformPerspective', 'autoAlpha', 'color', 'backgroundColor', 'borderColor', 'borderRadius', 'clipPath',
		'filter', 'width', 'height', 'letterSpacing', 'counter',
	);

	/** Keys a tween may not set as a property: GSAP's own options, which the fields set, and the callbacks. */
	const DENIED_PROPS = array(
		'duration', 'delay', 'ease', 'stagger', 'repeat', 'repeatDelay', 'repeatRefresh', 'yoyo', 'yoyoEase', 'paused',
		'immediateRender', 'overwrite', 'runBackwards', 'startAt', 'scrollTrigger', 'keyframes', 'id', 'data', 'lazy',
		'inherit', 'callbackScope', 'reversed', 'innerHTML', 'outerHTML', 'textContent', 'innerText',
	);

	/** The text splits. '' is none. */
	const SPLITS = array( '', 'words', 'chars', 'lines' );

	/** Where a stagger starts. */
	const STAGGER_FROM = array( 'start', 'center', 'end', 'edges', 'random' );

	/** The screens besides desktop are the views of Global styles (SNN_Global_Styles::views()): Tablet, Mobile and the added ones. */
	const VIEW_ID = '/^(tablet|mobile|bp-[a-z0-9]{2,16})$/';

	/** The timing a screen may set for itself; empty keeps the wider screen's. */
	const TIMING = array( 'start', 'duration', 'stagger', 'staggerFrom', 'ease' );

	/** The Scroll Trigger settings a screen may set for itself. */
	const SCROLL_VIEW = array( 'start', 'end', 'scrub', 'once', 'pin' );

	/** Every screen id: desktop and the views, widest first. */
	public static function devices() {
		return array_merge( array( 'desktop' ), array_keys( SNN_Style::view_widths() ) );
	}

	/** The preset list, once read. */
	private static $rows = null;

	/* ------------------------------------------------------------------
	 * The pane's data
	 * ---------------------------------------------------------------- */

	/**
	 * The presets as the pane shows them: groups in order, each item with a value (its index, which the picker keys on),
	 * its label, and the values it writes (patch: { tween: { from, to, split } }).
	 */
	public static function options() {
		$groups = array();
		foreach ( self::rows() as $i => $row ) {
			$group = (string) ( $row['group'] ?? '' );
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array( 'label' => $group, 'items' => array() );
			}
			$tween = array(
				'from' => self::clean_values( $row['from'] ?? array() ),
				'to'   => self::clean_values( $row['to'] ?? array() ),
			);
			if ( ! empty( $row['split'] ) && in_array( $row['split'], self::SPLITS, true ) ) {
				$tween['split'] = $row['split'];
			}
			$groups[ $group ]['items'][] = array(
				'value' => 'p' . $i,
				'label' => (string) ( $row['label'] ?? '' ),
				'patch' => array( 'tween' => $tween ),
			);
		}
		return array_values( $groups );
	}

	/** What the pane needs from the server: the suggested eases and properties, and the base rows. */
	public static function editor_data() {
		return array(
			'eases'       => self::EASES,
			'props'       => self::BASE_PROPS,
			'moreProps'   => self::MORE_PROPS,
			'splits'      => self::SPLITS,
			'staggerFrom' => self::STAGGER_FROM,
			'devices'     => self::devices(),
		);
	}

	/* ------------------------------------------------------------------
	 * Cleaning (registry.php runs these on every block's attributes)
	 * ---------------------------------------------------------------- */

	/** The tweens, kept in the order given. A tween with nothing to play is dropped. */
	public static function clean_tweens( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$tween = self::clean_tween( $row );
			if ( null !== $tween ) {
				$out[] = $tween;
			}
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}

	/** One tween, or null when it has nothing to play. */
	public static function clean_tween( array $row ) {
		$tween = array(
			'start'       => self::number( $row['start'] ?? 0, 0, 120, 0 ),
			'duration'    => self::number( $row['duration'] ?? 1, 0.01, 60, 1 ),
			'stagger'     => self::number( $row['stagger'] ?? 0, 0, 10, 0 ),
			'staggerFrom' => in_array( $row['staggerFrom'] ?? '', self::STAGGER_FROM, true ) ? $row['staggerFrom'] : 'start',
			'ease'        => self::ease( $row['ease'] ?? '' ),
			'target'      => self::target( $row['target'] ?? '', array( 'self', 'children' ), 'self' ),
			'split'       => in_array( $row['split'] ?? '', self::SPLITS, true ) ? (string) ( $row['split'] ?? '' ) : '',
			'decimals'    => (int) self::number( $row['decimals'] ?? 0, 0, 4, 0 ),
			'from'        => self::clean_values( $row['from'] ?? array() ),
			'to'          => self::clean_values( $row['to'] ?? array() ),
		);
		$has = array() !== $tween['from'] || array() !== $tween['to'];
		// A screen's own values: kept for any view id (a breakpoint removed later keeps its values until it comes back).
		foreach ( $row as $device => $o ) {
			if ( ! is_string( $device ) || ! preg_match( self::VIEW_ID, $device ) || ! is_array( $o ) ) {
				continue;
			}
			$d = array_filter( array(
				'from' => self::clean_values( $o['from'] ?? array() ),
				'to'   => self::clean_values( $o['to'] ?? array() ),
			) );
			$has = $has || array() !== $d;
			$d  += self::clean_timing( $o );
			if ( array() !== $d ) {
				$tween[ $device ] = $d;
			}
		}
		return $has ? $tween : null;
	}

	/** The timing a screen sets for itself: only what it sets. */
	private static function clean_timing( array $o ) {
		$out = array();
		if ( isset( $o['start'] ) && is_numeric( $o['start'] ) ) {
			$out['start'] = self::number( $o['start'], 0, 120, 0 );
		}
		if ( isset( $o['duration'] ) && is_numeric( $o['duration'] ) ) {
			$out['duration'] = self::number( $o['duration'], 0.01, 60, 1 );
		}
		if ( isset( $o['stagger'] ) && is_numeric( $o['stagger'] ) ) {
			$out['stagger'] = self::number( $o['stagger'], 0, 10, 0 );
		}
		if ( in_array( $o['staggerFrom'] ?? '', self::STAGGER_FROM, true ) ) {
			$out['staggerFrom'] = $o['staggerFrom'];
		}
		if ( isset( $o['ease'] ) && is_string( $o['ease'] ) && self::ease( $o['ease'] ) === trim( (string) $o['ease'] ) ) {
			$out['ease'] = self::ease( $o['ease'] );
		}
		return $out;
	}

	/** The Scroll Trigger of a block. */
	public static function clean_scroll( $value ) {
		$v       = is_array( $value ) ? $value : array();
		$devices = array();
		$given   = isset( $v['devices'] ) && is_array( $v['devices'] ) ? $v['devices'] : array();
		foreach ( $given as $d => $on ) {
			if ( 'desktop' === $d || ( is_string( $d ) && preg_match( self::VIEW_ID, $d ) ) ) {
				$devices[ $d ] = self::flag( $given, $d, true );
			}
		}
		foreach ( self::devices() as $d ) {
			$devices[ $d ] = $devices[ $d ] ?? true;
		}
		// A screen's own start, end, scrub, play once and pin.
		$views = array();
		foreach ( isset( $v['views'] ) && is_array( $v['views'] ) ? $v['views'] : array() as $d => $o ) {
			if ( ! is_string( $d ) || ! preg_match( self::VIEW_ID, $d ) || ! is_array( $o ) ) {
				continue;
			}
			$own = array();
			foreach ( array( 'start', 'end' ) as $k ) {
				if ( isset( $o[ $k ] ) && '' !== self::position( $o[ $k ], '' ) ) {
					$own[ $k ] = self::position( $o[ $k ], '' );
				}
			}
			if ( isset( $o['scrub'] ) ) {
				$own['scrub'] = self::scrub( $o['scrub'] );
			}
			foreach ( array( 'once', 'pin' ) as $k ) {
				if ( isset( $o[ $k ] ) ) {
					$own[ $k ] = self::flag( $o, $k, false );
				}
			}
			if ( $own ) {
				$views[ $d ] = $own;
			}
		}
		$out = array(
			'on'      => self::flag( $v, 'on', true ),
			'start'   => self::position( $v['start'] ?? '', 'top 80%' ),
			'end'     => self::position( $v['end'] ?? '', 'bottom 20%' ),
			'scrub'   => self::scrub( $v['scrub'] ?? false ),
			'once'    => self::flag( $v, 'once', true ),
			'markers' => self::flag( $v, 'markers', false ),
			'loop'    => self::flag( $v, 'loop', false ),
			'pin'     => self::flag( $v, 'pin', false ),
			'trigger' => self::target( $v['trigger'] ?? '', array( 'self', 'parent' ), 'self' ),
			'devices' => $devices,
		);
		if ( $views ) {
			$out['views'] = $views;
		}
		return $out;
	}

	/** The screens of the runtime, widest first: id => the widest width it covers in px (0: desktop, no limit). */
	public static function runtime_views() {
		return array( 'desktop' => 0 ) + SNN_Style::view_widths();
	}

	/* ------------------------------------------------------------------
	 * The front end
	 * ---------------------------------------------------------------- */

	/** The data-snn-anim value of a block: its Scroll Trigger and tweens as one line of JSON, or '' when it has none. */
	public static function block_attribute( array $attributes ) {
		$spec = self::spec( $attributes['gsapTweens'] ?? array(), $attributes['gsapScroll'] ?? array() );
		return null === $spec ? '' : (string) wp_json_encode( $spec, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/** The object the runtime reads: { trigger, tweens }, or null when there is nothing to play. */
	public static function spec( $tweens, $scroll ) {
		$tweens = self::clean_tweens( $tweens );
		if ( array() === $tweens ) {
			return null;
		}
		return array(
			'trigger' => self::clean_scroll( $scroll ),
			'tweens'  => $tweens,
		);
	}

	/* ------------------------------------------------------------------
	 * Small checks
	 * ---------------------------------------------------------------- */

	/** The from or to values of a tween: camelCase keys, numbers or short texts. */
	public static function clean_values( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( $value as $key => $v ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9]{0,39}$/', $key ) || in_array( $key, self::DENIED_PROPS, true ) || preg_match( '/^on[A-Z]/', $key ) ) {
				continue;
			}
			$clean = self::value( $v );
			if ( null === $clean ) {
				continue;
			}
			$out[ $key ] = $clean;
			if ( count( $out ) >= self::MAX_PROPS ) {
				break;
			}
		}
		return $out;
	}

	/** A value: a finite number (rounded to 4 places), a numeric text as a number, or a safe text of up to 120 characters. */
	private static function value( $v ) {
		if ( is_bool( $v ) ) {
			return null;
		}
		if ( is_int( $v ) || is_float( $v ) || ( is_string( $v ) && is_numeric( trim( $v ) ) ) ) {
			$n = (float) $v;
			return is_finite( $n ) ? round( $n, 4 ) : null;
		}
		if ( ! is_string( $v ) ) {
			return null;
		}
		$v = trim( $v );
		if ( '' === $v || strlen( $v ) > 120 || preg_match( '/[<>{};`\\\\]|javascript:|expression\(|url\(/i', $v ) ) {
			return null;
		}
		return $v;
	}

	/** An ease: one of GSAP's eases (power2.out, back.out(1.7), steps(8)). Anything else gives power2.out. */
	private static function ease( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		$named = '/^(none|linear|power[0-4]|quad|cubic|quart|quint|strong|back|elastic|bounce|circ|expo|sine)(\.(in|out|inOut))?(\([0-9., ]*\))?$/';
		return strlen( $v ) <= 40 && ( preg_match( $named, $v ) || preg_match( '/^steps\(\d{1,3}\)$/', $v ) ) ? $v : 'power2.out';
	}

	/** A target or trigger: one of the words given, or a CSS selector. Anything else gives the default. */
	private static function target( $v, array $words, $default ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( '' === $v ) {
			return $default;
		}
		if ( in_array( $v, $words, true ) ) {
			return $v;
		}
		return strlen( $v ) <= 100 && preg_match( '/^[#.a-zA-Z0-9_\- >:\[\]="\'*,+~()]+$/', $v ) && ! preg_match( '/[<{};]/', $v ) ? $v : $default;
	}

	/** Scrub: false, true, or the seconds it lags (0.1 to 10). */
	private static function scrub( $v ) {
		if ( true === $v || 'true' === $v || 1 === $v ) {
			return true;
		}
		if ( is_numeric( $v ) && (float) $v > 0 ) {
			return min( 10, max( 0.1, round( (float) $v, 2 ) ) );
		}
		return false;
	}

	/** A number between min and max, rounded to three places. Anything that is not a number gives the default. */
	private static function number( $value, $min, $max, $default ) {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}
		return min( $max, max( $min, round( (float) $value, 3 ) ) );
	}

	/** A flag: true, 1, '1' or 'true' is on. Missing gives the default. */
	private static function flag( array $v, $key, $default ) {
		return isset( $v[ $key ] ) ? in_array( $v[ $key ], array( true, 1, '1', 'true' ), true ) : $default;
	}

	/** Start or end: a ScrollTrigger position such as "top 80%", "top+=100px" or "+=overflow". Anything else gives the default. */
	private static function position( $v, $default ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		return preg_match( '/^[a-z0-9 %+\-.=]{1,40}$/i', $v ) ? $v : $default;
	}

	/**
	 * True when the GSAP setting is on. The panel shows the Animations icon only then, and a block writes its
	 * data-snn-anim only then. Without the features file (its feature is off), it is always false.
	 */
	public static function enabled() {
		if ( ! function_exists( 'snn_get_interactions_settings' ) ) {
			return false;
		}
		$settings = snn_get_interactions_settings();
		return is_array( $settings ) && ! empty( $settings['enqueue_gsap'] );
	}

	/** The rows of the preset list, read once. */
	private static function rows() {
		if ( null === self::$rows ) {
			$rows       = include __DIR__ . '/animation-presets.php';
			self::$rows = is_array( $rows ) ? $rows : array();
		}
		return self::$rows;
	}
}

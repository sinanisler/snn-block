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
 * The presets (animation-presets.php) are no longer stored: picking one in the pane writes its values into the tween,
 * so what a block plays is always what its fields show. preset_patch() turns a preset into those values; the same
 * function moves blocks saved with presets into the new shape (engine/migrations.php, version 3).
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

	/** The screens (the runtime's media queries: desktop 991px and up, tablet 768 to 990, mobile up to 767). */
	const DEVICES = array( 'desktop', 'tablet', 'mobile' );

	/** The preset groups the pane lists. The others (timing, scroll, devices) have their own fields now. */
	const HIDDEN_GROUPS = array( 'Timing', 'Scroll', 'Devices' );

	/** The list, once read: array of [ group, value, label ]. */
	private static $rows = null;

	/* ------------------------------------------------------------------
	 * The pane's data
	 * ---------------------------------------------------------------- */

	/** The presets as the pane shows them: groups in order, each item with the values it writes into a tween. */
	public static function options() {
		$groups = array();
		foreach ( self::rows() as $row ) {
			list( $group, $value, $label ) = $row;
			if ( in_array( $group, self::HIDDEN_GROUPS, true ) ) {
				continue;
			}
			if ( ! isset( $groups[ $group ] ) ) {
				$groups[ $group ] = array( 'label' => $group, 'items' => array() );
			}
			$groups[ $group ]['items'][] = array(
				'value' => $value,
				'label' => $label,
				'patch' => self::preset_patch( $value ),
			);
		}
		return array_values( $groups );
	}

	/** What the pane needs from the server: the suggested eases and properties, the base rows, and the preset patches. */
	public static function editor_data() {
		$patches = array();
		foreach ( self::rows() as $row ) {
			$patches[ $row[1] ] = self::preset_patch( $row[1] );
		}
		return array(
			'eases'       => self::EASES,
			'props'       => self::BASE_PROPS,
			'moreProps'   => self::MORE_PROPS,
			'splits'      => self::SPLITS,
			'staggerFrom' => self::STAGGER_FROM,
			'devices'     => self::DEVICES,
			'patches'     => $patches,
		);
	}

	/* ------------------------------------------------------------------
	 * Cleaning (registry.php runs these on every block's attributes)
	 * ---------------------------------------------------------------- */

	/**
	 * The tweens, kept in the order given. A tween still carrying presets (saved before version 3 and not migrated yet)
	 * gets their values here, so it plays the same; their Scroll Trigger part is applied by the migration only.
	 */
	public static function clean_tweens( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( ! empty( $row['presets'] ) && is_array( $row['presets'] ) ) {
				$row = self::apply_presets( $row )['tween'];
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
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$o = isset( $row[ $device ] ) && is_array( $row[ $device ] ) ? $row[ $device ] : array();
			$d = array(
				'from' => self::clean_values( $o['from'] ?? array() ),
				'to'   => self::clean_values( $o['to'] ?? array() ),
			);
			if ( array() !== $d['from'] || array() !== $d['to'] ) {
				$tween[ $device ] = $d;
				$has              = true;
			}
		}
		return $has ? $tween : null;
	}

	/** The Scroll Trigger of a block. */
	public static function clean_scroll( $value ) {
		$v       = is_array( $value ) ? $value : array();
		$devices = array();
		foreach ( self::DEVICES as $d ) {
			$devices[ $d ] = self::flag( isset( $v['devices'] ) && is_array( $v['devices'] ) ? $v['devices'] : array(), $d, true );
		}
		return array(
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
	 * Presets: the older token text, turned into tween values
	 * ---------------------------------------------------------------- */

	/**
	 * The values a preset (or any older data-animate token text) stands for: { tween: { from, to, and any of split,
	 * start, duration, stagger, ease }, scroll: { any of on, start, end, scrub, once, markers, loop, pin, devices } }.
	 * Commas inside brackets (rgba(), circle()) do not split the text.
	 */
	public static function preset_patch( $token ) {
		$tween  = array( 'from' => array(), 'to' => array() );
		$scroll = array();
		$parts  = preg_split( '/,(?![^()]*\))/', (string) $token );
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			if ( preg_match( '/^style_(start|end)-([a-zA-Z-]+)\s*:\s*(.+)$/', $part, $m ) ) {
				self::put_css( $tween[ 'start' === $m[1] ? 'from' : 'to' ], $m[2], trim( $m[3] ) );
				continue;
			}
			if ( preg_match( '/^style_(start|end)-([a-zA-Z-]+)\((.+)\)$/', $part, $m ) ) {
				self::put_css( $tween[ 'start' === $m[1] ? 'from' : 'to' ], $m[2], trim( $m[3] ) );
				continue;
			}
			$i = strpos( $part, ':' );
			if ( false === $i ) {
				continue;
			}
			$k = trim( substr( $part, 0, $i ) );
			$v = trim( substr( $part, $i + 1 ) );
			switch ( $k ) {
				case 'splittext':
					$tween['split'] = 'word' === $v ? 'words' : ( 'line' === $v ? 'lines' : 'chars' );
					break;
				case 'pin':
				case 'markers':
				case 'once':
				case 'loop':
					$scroll[ $k ] = 'true' === $v;
					break;
				case 'scrub':
					$scroll['scrub'] = self::scrub( 'true' === $v ? true : ( 'false' === $v ? false : $v ) );
					break;
				case 'scroll':
					$scroll['on'] = 'false' !== $v;
					break;
				case 'start':
				case 'end':
					$scroll[ $k ] = self::legacy_position( $v );
					break;
				case 'duration':
				case 'stagger':
					$tween[ $k ] = (float) $v;
					break;
				case 't_start':
				case 'delay':
					$tween['start'] = ( $tween['start'] ?? 0 ) + (float) $v;
					break;
				case 'ease':
					$tween['ease'] = $v;
					break;
				case 'desktop':
				case 'tablet':
				case 'mobile':
					if ( 'false' === $v ) {
						$scroll['devices'][ $k ] = false;
					}
					break;
				case 'x':
				case 'y':
					$tween['from'][ $k ] = (float) $v;
					$tween['to'][ $k ]   = 0;
					break;
				case 'r':
				case 'rotate':
					$tween['from']['rotation'] = (float) $v;
					$tween['to']['rotation']   = 0;
					break;
				case 's':
				case 'scale':
					$tween['from']['scale'] = (float) $v;
					$tween['to']['scale']   = 1;
					break;
				case 'o':
				case 'opacity':
					$tween['from']['opacity'] = (float) $v;
					$tween['to']['opacity']   = 1;
					break;
				case 'trigger':
				case 'rand':
				case 'toggleClass':
				case 'pinSpacing':
					break;
				default:
					// A plain CSS declaration (backface-visibility: hidden): set on both sides.
					if ( preg_match( '/^[a-z-]+$/i', $k ) ) {
						self::put_css( $tween['from'], $k, $v );
						self::put_css( $tween['to'], $k, $v );
					}
			}
		}
		return array(
			'tween'  => $tween,
			'scroll' => $scroll,
		);
	}

	/**
	 * A tween with presets, with their values applied in order: { tween, scroll }. The preset values come first and the
	 * tween's own from and to values win; the presets list goes. A stagger without a split staggered the children.
	 */
	public static function apply_presets( array $row ) {
		$scroll = array();
		$from   = array();
		$to     = array();
		$timing = array();
		foreach ( (array) ( $row['presets'] ?? array() ) as $token ) {
			if ( ! is_string( $token ) ) {
				continue;
			}
			$p      = self::preset_patch( $token );
			$from   = array_merge( $from, $p['tween']['from'] );
			$to     = array_merge( $to, $p['tween']['to'] );
			$timing = array_merge( $timing, array_diff_key( $p['tween'], array( 'from' => 1, 'to' => 1 ) ) );
			$scroll = array_replace_recursive( $scroll, $p['scroll'] );
		}
		unset( $row['presets'] );
		$row         = array_merge( $timing, $row );
		$row['from'] = array_merge( $from, is_array( $row['from'] ?? null ) ? $row['from'] : array() );
		$row['to']   = array_merge( $to, is_array( $row['to'] ?? null ) ? $row['to'] : array() );
		if ( ! empty( $timing['split'] ) ) {
			$row['split'] = $timing['split'];
		}
		return array(
			'tween'  => $row,
			'scroll' => $scroll,
		);
	}

	/**
	 * The migration of version 3: every tween's presets become values, their Scroll Trigger parts go into the block's
	 * Scroll Trigger, a tween that staggered without a split now targets the children, and the old scrub (a trigger
	 * without scrub scrubbed anyway in the old runtime) is kept as written.
	 */
	public static function migrate( array $a ) {
		if ( ! isset( $a['gsapTweens'] ) || ! is_array( $a['gsapTweens'] ) ) {
			return $a;
		}
		$scroll = isset( $a['gsapScroll'] ) && is_array( $a['gsapScroll'] ) ? $a['gsapScroll'] : array();
		$out    = array();
		foreach ( $a['gsapTweens'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$old = ! array_key_exists( 'target', $row );
			if ( array_key_exists( 'presets', $row ) ) {
				$r      = self::apply_presets( $row );
				$row    = $r['tween'];
				$scroll = array_replace_recursive( $scroll, $r['scroll'] );
			}
			if ( $old && ( (float) ( $row['stagger'] ?? 0 ) ) > 0 && empty( $row['split'] ) ) {
				$row['target'] = 'children';
			}
			$out[] = $row;
		}
		$a['gsapTweens'] = $out;
		if ( array() !== $scroll || array_key_exists( 'gsapScroll', $a ) ) {
			$a['gsapScroll'] = $scroll;
		}
		return $a;
	}

	/** One CSS declaration of the older text, as tween values: a transform becomes GSAP's own transform keys. */
	private static function put_css( array &$side, $css, $value ) {
		$css = strtolower( trim( $css ) );
		if ( 'transform' === $css ) {
			preg_match_all( '/([a-zA-Z0-9]+)\(([^)]*)\)/', $value, $fns, PREG_SET_ORDER );
			foreach ( $fns as $fn ) {
				$name = $fn[1];
				$args = array_map( 'trim', explode( ',', $fn[2] ) );
				switch ( $name ) {
					case 'translateX':
						self::put_length( $side, 'x', 'xPercent', $args[0] );
						break;
					case 'translateY':
						self::put_length( $side, 'y', 'yPercent', $args[0] );
						break;
					case 'translate':
					case 'translate3d':
						self::put_length( $side, 'x', 'xPercent', $args[0] );
						if ( isset( $args[1] ) ) {
							self::put_length( $side, 'y', 'yPercent', $args[1] );
						}
						break;
					case 'scale':
					case 'scale3d':
						if ( isset( $args[1] ) && $args[1] !== $args[0] ) {
							$side['scaleX'] = (float) $args[0];
							$side['scaleY'] = (float) $args[1];
						} else {
							$side['scale'] = (float) $args[0];
						}
						break;
					case 'scaleX':
					case 'scaleY':
						$side[ $name ] = (float) $args[0];
						break;
					case 'rotate':
					case 'rotateZ':
						$side['rotation'] = (float) $args[0];
						break;
					case 'rotateX':
						$side['rotationX'] = (float) $args[0];
						break;
					case 'rotateY':
						$side['rotationY'] = (float) $args[0];
						break;
					case 'skew':
					case 'skewX':
						$side['skewX'] = (float) $args[0];
						if ( 'skew' === $name && isset( $args[1] ) ) {
							$side['skewY'] = (float) $args[1];
						}
						break;
					case 'skewY':
						$side['skewY'] = (float) $args[0];
						break;
					case 'perspective':
						$side['transformPerspective'] = (float) $args[0];
						break;
				}
			}
			return;
		}
		if ( 'filter' === $css && preg_match( '/^blur\(\s*(-?[\d.]+)px\s*\)$/', $value, $m ) ) {
			$side['blur'] = (float) $m[1];
			return;
		}
		$key = lcfirst( str_replace( ' ', '', ucwords( str_replace( '-', ' ', $css ) ) ) );
		if ( 'clippath' === strtolower( $key ) ) {
			$key = 'clipPath';
		}
		$side[ $key ] = is_numeric( $value ) ? (float) $value : $value;
	}

	/** A translate length: px (or no unit) is x/y in px, a percent is xPercent/yPercent, anything else stays text. */
	private static function put_length( array &$side, $key, $percent_key, $v ) {
		if ( preg_match( '/^(-?[\d.]+)%$/', $v, $m ) ) {
			$side[ $percent_key ] = (float) $m[1];
		} elseif ( preg_match( '/^(-?[\d.]+)(px)?$/', $v, $m ) ) {
			$side[ $key ] = (float) $m[1];
		} else {
			$side[ $key ] = $v;
		}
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

	/** An ease: a GSAP ease name with its arguments. Anything else gives power2.out. */
	private static function ease( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		return preg_match( '/^[a-zA-Z][a-zA-Z0-9.]*(\([0-9., ]*\))?$/', $v ) && strlen( $v ) <= 40 ? $v : 'power2.out';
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

	/** An old start or end: a percent is "top N%", a number "top+=N", anything else as written. */
	private static function legacy_position( $v ) {
		if ( preg_match( '/^\d+(\.\d+)?%$/', $v ) ) {
			return 'top ' . $v;
		}
		if ( preg_match( '/^\d+(\.\d+)?(px)?$/i', $v ) ) {
			return 'top+=' . $v;
		}
		return $v;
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

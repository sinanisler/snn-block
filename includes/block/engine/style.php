<?php
/**
 * The style of a block as the front end prints it: the declarations of the property table (style-props.php), the media
 * rules of the views that set their own values, and the block's custom CSS.
 *
 * The old helper names (gap, size_value, color and so on) stay here as wrappers over the table's checks, so the callers
 * that use them (the MCP report, the tests) keep working. The editor mirrors this file in editor/style-props.js.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Style {

	/** The longest custom CSS text a block, class or state keeps (characters). */
	const CSS_MAX = 20000;

	/** The layout choices: the table's option lists (style-props.php). */
	const DISPLAYS       = SNN_Style_Props::DISPLAYS;
	const FLEX_DIRECTION = SNN_Style_Props::FLEX_DIRECTION;
	const FLEX_WRAP      = SNN_Style_Props::FLEX_WRAP;
	const JUSTIFY        = SNN_Style_Props::JUSTIFY;
	const ALIGN          = SNN_Style_Props::ALIGN;
	const ALIGN_CONTENT  = SNN_Style_Props::ALIGN_CONTENT;
	const JUSTIFY_ITEMS  = SNN_Style_Props::JUSTIFY_ITEMS;
	const GRID_FLOW      = SNN_Style_Props::GRID_FLOW;
	const ALIGN_SELF     = SNN_Style_Props::ALIGN_SELF;
	const JUSTIFY_SELF   = SNN_Style_Props::JUSTIFY_SELF;
	const OVERFLOW       = SNN_Style_Props::OVERFLOW;

	/**
	 * The views and their widths in px, widest first: Tablet, Mobile and the breakpoints the site adds (SNN_Global_Styles::views()). A value a view
	 * sets applies up to its width: Tablet to 991 px, Mobile to 478 px by default.
	 */
	public static function view_widths() {
		return SNN_Global_Styles::views();
	}

	/** The keys a view may set are the table's keys (SNN_Style_Props::keys()); nothing else is listed here. */
	const VIEW_KEYS = array();

	/** The declarations of a block's style: the table's, with the view flag (see SNN_Style_Props::declarations()). */
	public static function style( array $a, array $dyn = array(), $view = false ) {
		return implode( ';', SNN_Style_Props::declarations( $a, $dyn, $view ) );
	}

	/* ------------------------------------------------------------------
	 * Helper names kept for the callers that use them: each is the table's check for that type.
	 * ---------------------------------------------------------------- */

	/** A length for spacing and width (SNN_Style_Props::check). A bare number is px. Negative values are dropped. */
	public static function size_value( $value ) {
		return SNN_Style_Props::check( 'size', $value );
	}

	/** An opacity from 0 to 100 (a percentage), written as 0 to 1. Anything else is dropped. */
	public static function opacity( $value ) {
		return SNN_Style_Props::check( 'opacity', $value );
	}

	/** A gap is a length or a spacing variable. */
	public static function gap( $value ) {
		return SNN_Style_Props::check( 'length', $value );
	}

	/** The CSS named colors (name:hex). The same list as color-picker.js. */
	const NAMED_COLORS = 'aliceblue:f0f8ff antiquewhite:faebd7 aqua:00ffff aquamarine:7fffd4 azure:f0ffff beige:f5f5dc bisque:ffe4c4 black:000000 blanchedalmond:ffebcd blue:0000ff blueviolet:8a2be2 brown:a52a2a burlywood:deb887 cadetblue:5f9ea0 chartreuse:7fff00 chocolate:d2691e coral:ff7f50 cornflowerblue:6495ed cornsilk:fff8dc crimson:dc143c cyan:00ffff darkblue:00008b darkcyan:008b8b darkgoldenrod:b8860b darkgray:a9a9a9 darkgreen:006400 darkgrey:a9a9a9 darkkhaki:bdb76b darkmagenta:8b008b darkolivegreen:556b2f darkorange:ff8c00 darkorchid:9932cc darkred:8b0000 darksalmon:e9967a darkseagreen:8fbc8f darkslateblue:483d8b darkslategray:2f4f4f darkslategrey:2f4f4f darkturquoise:00ced1 darkviolet:9400d3 deeppink:ff1493 deepskyblue:00bfff dimgray:696969 dimgrey:696969 dodgerblue:1e90ff firebrick:b22222 floralwhite:fffaf0 forestgreen:228b22 fuchsia:ff00ff gainsboro:dcdcdc ghostwhite:f8f8ff gold:ffd700 goldenrod:daa520 gray:808080 green:008000 greenyellow:adff2f grey:808080 honeydew:f0fff0 hotpink:ff69b4 indianred:cd5c5c indigo:4b0082 ivory:fffff0 khaki:f0e68c lavender:e6e6fa lavenderblush:fff0f5 lawngreen:7cfc00 lemonchiffon:fffacd lightblue:add8e6 lightcoral:f08080 lightcyan:e0ffff lightgoldenrodyellow:fafad2 lightgray:d3d3d3 lightgreen:90ee90 lightgrey:d3d3d3 lightpink:ffb6c1 lightsalmon:ffa07a lightseagreen:20b2aa lightskyblue:87cefa lightslategray:778899 lightslategrey:778899 lightsteelblue:b0c4de lightyellow:ffffe0 lime:00ff00 limegreen:32cd32 linen:faf0e6 magenta:ff00ff maroon:800000 mediumaquamarine:66cdaa mediumblue:0000cd mediumorchid:ba55d3 mediumpurple:9370db mediumseagreen:3cb371 mediumslateblue:7b68ee mediumspringgreen:00fa9a mediumturquoise:48d1cc mediumvioletred:c71585 midnightblue:191970 mintcream:f5fffa mistyrose:ffe4e1 moccasin:ffe4b5 navajowhite:ffdead navy:000080 oldlace:fdf5e6 olive:808000 olivedrab:6b8e23 orange:ffa500 orangered:ff4500 orchid:da70d6 palegoldenrod:eee8aa palegreen:98fb98 paleturquoise:afeeee palevioletred:db7093 papayawhip:ffefd5 peachpuff:ffdab9 peru:cd853f pink:ffc0cb plum:dda0dd powderblue:b0e0e6 purple:800080 rebeccapurple:663399 red:ff0000 rosybrown:bc8f8f royalblue:4169e1 saddlebrown:8b4513 salmon:fa8072 sandybrown:f4a460 seagreen:2e8b57 seashell:fff5ee sienna:a0522d silver:c0c0c0 skyblue:87ceeb slateblue:6a5acd slategray:708090 slategrey:708090 snow:fffafa springgreen:00ff7f steelblue:4682b4 tan:d2b48c teal:008080 thistle:d8bfd8 tomato:ff6347 turquoise:40e0d0 violet:ee82ee wheat:f5deb3 white:ffffff whitesmoke:f5f5f5 yellow:ffff00 yellowgreen:9acd32';

	/** name => #hex of the CSS named colors. */
	public static function named_colors() {
		static $map = null;
		if ( null === $map ) {
			$map = array();
			foreach ( explode( ' ', self::NAMED_COLORS ) as $pair ) {
				list( $n, $h ) = explode( ':', $pair );
				$map[ $n ] = '#' . $h;
			}
		}
		return $map;
	}

	/**
	 * A colour: any CSS colour value. Hex, a named colour, transparent, currentColor, or one call of a colour function
	 * (rgb, hsl, hwb, lab, lch, oklab, oklch, color(), color-mix(), light-dark(), var()) with numbers, var(--x), calc()
	 * and the colour words inside: relative colours (oklch(from var(--x) l c h / 50%)) and mixes included. Only these
	 * characters, words and balanced brackets pass, so nothing else reaches the stylesheet. The same rule as
	 * snn.colorPicker.valid() (controls/color-picker.js). '' when it is not one.
	 */
	public static function color( $value ) {
		$value = trim( (string) $value );
		return self::is_color( $value ) ? $value : '';
	}

	public static function is_color( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v || strlen( $v ) > 400 ) {
			return false;
		}
		if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $v ) ) {
			return true;
		}
		if ( ! preg_match( '/^[a-z0-9#.,%()\s\/+\-*_]+$/i', $v ) ) {
			return false;
		}
		$s     = strtolower( $v );
		$named = self::named_colors();
		if ( isset( $named[ $s ] ) || 'transparent' === $s || 'currentcolor' === $s ) {
			return true;
		}
		$top   = array( 'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix', 'var', 'light-dark' );
		$funcs = array_merge( $top, array( 'calc', 'min', 'max', 'clamp', 'round', 'abs', 'sign', 'mod', 'rem', 'pow', 'sqrt', 'sin', 'cos', 'tan', 'exp', 'log', 'hypot' ) );
		$words = explode( ' ', 'from in none hsl hwb lab lch oklab oklch srgb srgb-linear display-p3 a98-rgb prophoto-rgb rec2020 xyz xyz-d50 xyz-d65 shorter longer increasing decreasing hue r g b h s l w c a x y z alpha transparent currentcolor e pi infinity nearest up down to-zero' );
		if ( ! preg_match( '/^([a-z-]+)\(/', $s, $m ) || ! in_array( $m[1], $top, true ) ) {
			return false;
		}
		$depth = 0;
		$len   = strlen( $s );
		for ( $i = 0; $i < $len; $i++ ) {
			if ( '(' === $s[ $i ] ) {
				$depth++;
			} elseif ( ')' === $s[ $i ] ) {
				$depth--;
				if ( $depth < 0 || ( 0 === $depth && $i !== $len - 1 ) ) {
					return false;
				}
			}
			if ( $depth > 8 ) {
				return false;
			}
		}
		if ( $depth ) {
			return false;
		}
		$s = preg_replace( '/var\(\s*--[a-z_][a-z0-9_-]*\s*/', 'var( ', $s );
		if ( false !== strpos( $s, '--' ) ) {
			return false;
		}
		$s = preg_replace( '/#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})(?![0-9a-z])/', ' ', $s );
		if ( false !== strpos( $s, '#' ) ) {
			return false;
		}
		$s  = preg_replace( '/(?<![a-z0-9_-])[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?(deg|grad|rad|turn|%)?(?![a-z0-9])/', ' ', $s );
		$ok = true;
		$s  = preg_replace_callback(
			'/([a-z][a-z0-9-]*)\s*\(/',
			function ( $m ) use ( $funcs, &$ok ) {
				if ( ! in_array( $m[1], $funcs, true ) ) {
					$ok = false;
				}
				return ' ( ';
			},
			$s
		);
		$s = preg_replace_callback(
			'/[a-z_][a-z0-9_-]*/',
			function ( $m ) use ( $words, $named, &$ok ) {
				if ( ! in_array( $m[0], $words, true ) && ! isset( $named[ $m[0] ] ) ) {
					$ok = false;
				}
				return ' ';
			},
			$s
		);
		return $ok && ! preg_match( '/\d/', $s );
	}

	/** A grid column count (1 to 12) is that many equal columns. Anything else is a track template. */
	public static function columns( $value ) {
		return SNN_Style_Props::check( 'columns', $value );
	}

	/** A track template, such as 1fr 2fr or repeat(auto-fill, minmax(240px, 1fr)). */
	public static function template( $value ) {
		return SNN_Style_Props::check( 'template', $value );
	}

	/** A span for a grid item: 1 to 12, or nothing. */
	public static function span( $value ) {
		return SNN_Style_Props::check( 'span', $value );
	}

	/** A grid line for an item: 1 to 99, or nothing. */
	public static function line( $value ) {
		return SNN_Style_Props::check( 'line', $value );
	}

	/** Where an item sits on a grid line (start, span, or both). */
	public static function placement( $start, $span ) {
		return SNN_Style_Props::placement( $start, $span );
	}

	/** An order for a flex or grid item: a whole number, up to three digits. */
	public static function integer( $value ) {
		return SNN_Style_Props::check( 'order', $value );
	}

	/** A grid area name: a letter, then letters, digits, underscores or hyphens. */
	public static function ident( $value ) {
		return SNN_Style_Props::check( 'ident', $value );
	}

	/** The rows of a grid's areas: quoted names, one string per row. */
	public static function areas( $value ) {
		return SNN_Style_Props::check( 'areas', $value );
	}

	/** A non-negative number, for flex grow and shrink. */
	public static function number( $value ) {
		return SNN_Style_Props::check( 'flexnumber', $value );
	}

	/** A flex basis: auto, or a length or spacing variable. */
	public static function length_or_auto( $value ) {
		return SNN_Style_Props::check( 'lengthauto', $value );
	}

	/* ------------------------------------------------------------------
	 * Views
	 * ---------------------------------------------------------------- */

	/**
	 * The values each view sets: only the table's keys, only the views in view_widths(), and only values that are not
	 * empty. The values themselves are checked where they are written (declarations()).
	 */
	public static function clean_responsive( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( array_keys( self::view_widths() ) as $view ) {
			if ( ! isset( $value[ $view ] ) || ! is_array( $value[ $view ] ) ) {
				continue;
			}
			$own = array();
			foreach ( SNN_Style_Props::keys() as $key ) {
				if ( isset( $value[ $view ][ $key ] ) && is_scalar( $value[ $view ][ $key ] ) && '' !== (string) $value[ $view ][ $key ] ) {
					$own[ $key ] = mb_substr( (string) $value[ $view ][ $key ], 0, SNN_Style_Props::max_length( $key ) );
				}
			}
			if ( $own ) {
				$out[ $view ] = $own;
			}
		}
		return $out;
	}

	/** The declarations as a property => value map, the last value of a property winning, as the browser reads them. */
	private static function last_values( array $decls ) {
		$map = array();
		foreach ( $decls as $decl ) {
			$colon = strpos( $decl, ':' );
			if ( false !== $colon ) {
				$map[ substr( $decl, 0, $colon ) ] = substr( $decl, $colon + 1 );
			}
		}
		return $map;
	}

	/**
	 * The media rules for the views that set their own values. Each view's rule holds only the declarations that change
	 * from the layer above it: the base rule for the first view, the view before it for the next. A value the layer above
	 * already gives is left out. Returns '' when no view changes a value. The class is a placeholder until the caller
	 * fills it in.
	 */
	public static function view_rules( array $a, array $dyn ) {
		$own    = is_array( $a['responsive'] ?? null ) ? $a['responsive'] : array();
		$css    = '';
		$merge  = $a;
		// What the layer above prints: the base rule (no view flag), then each view's rule (with the view flag).
		$above  = SNN_Style_Props::declarations( $a, $dyn, false );
		$before = SNN_Style_Props::overlay( $a );
		$after  = SNN_Style_Props::shapes( $a );
		foreach ( self::view_widths() as $view => $width ) {
			if ( empty( $own[ $view ] ) ) {
				continue;
			}
			$merge = array_merge( $merge, $own[ $view ] );
			$now   = SNN_Style_Props::declarations( $merge, $dyn, true );
			$body  = '';
			// A property is written when its last value differs from the layer above. A property can be written twice in one
			// style (a fixed max-width sets the side margins, and an explicit margin after them); the last one counts, as in
			// the browser, so the comparison is per property, not per declaration.
			$above_values = self::last_values( $above );
			$diff         = array();
			foreach ( self::last_values( $now ) as $prop => $value ) {
				if ( ! isset( $above_values[ $prop ] ) || $above_values[ $prop ] !== $value ) {
					$diff[] = $prop . ':' . $value;
				}
			}
			if ( $diff ) {
				$body .= '.%CLASS%{' . implode( ';', $diff ) . '}';
			}
			// The view's overlay: its own ::before, or none when this view has no overlay but the layer above had one.
			$overlay = SNN_Style_Props::overlay( $merge );
			if ( $overlay !== $before ) {
				$body .= '.%CLASS%::before{' . ( $overlay ? implode( ';', $overlay ) : 'content:none' ) . '}';
			}
			// The view's shape dividers (the ::after), the same way.
			$shapes = SNN_Style_Props::shapes( $merge );
			if ( $shapes !== $after ) {
				$body .= '.%CLASS%::after{' . ( $shapes ? implode( ';', $shapes ) : 'content:none' ) . '}';
			}
			if ( '' !== $body ) {
				$css .= '@media (max-width:' . $width . 'px){' . $body . '}';
			}
			$above  = $now;
			$before = $overlay;
			$after  = $shapes;
		}
		return $css;
	}

	/* ------------------------------------------------------------------
	 * Element states
	 * ---------------------------------------------------------------- */

	/** The levels a state value can be set on: the base, and the views (the same widths as the views). */
	public static function state_levels() {
		return array_merge( array( 'base' ), array_keys( self::view_widths() ) );
	}

	/**
	 * One state's values, cleaned: array( 'base' => array( key => value ), 'tablet' => ..., 'mobile' => ..., 'css' => '' ).
	 * Only the table's keys, and only values that are not empty. The values are checked where they are written. The css
	 * is the state's custom CSS, with %root% the block in that state (see state_rules()). This is the shape of a style
	 * layer: a global class will keep its values the same way.
	 */
	public static function clean_state( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( self::state_levels() as $level ) {
			if ( ! isset( $value[ $level ] ) || ! is_array( $value[ $level ] ) ) {
				continue;
			}
			$own = array();
			foreach ( SNN_Style_Props::keys() as $key ) {
				if ( isset( $value[ $level ][ $key ] ) && is_scalar( $value[ $level ][ $key ] ) && '' !== (string) $value[ $level ][ $key ] ) {
					$own[ $key ] = mb_substr( (string) $value[ $level ][ $key ], 0, SNN_Style_Props::max_length( $key ) );
				}
			}
			if ( $own ) {
				$out[ $level ] = $own;
			}
		}
		$css = isset( $value['css'] ) && is_string( $value['css'] ) ? self::clean_css( $value['css'] ) : '';
		if ( '' !== $css ) {
			$out['css'] = $css;
		}
		return $out;
	}

	/**
	 * The element states, in the order their rules are printed (a later state wins where two apply at once: a pressed
	 * button is also hovered, so Active comes after Hover). Each is kept in the states attribute:
	 * states = array( 'hover' => array( 'base' => ..., 'css' => ... ), 'focus' => ... ). The editor's state menu reads this list.
	 */
	const STATES = array(
		'first'        => ':first-child',
		'last'         => ':last-child',
		'odd'          => ':nth-child(odd)',
		'even'         => ':nth-child(even)',
		'hover'        => ':hover',
		'focus-within' => ':focus-within',
		'focus'        => ':focus-visible',
		'active'       => ':active',
	);

	/**
	 * Class states: a state that applies while a class is present, on the block itself or on a block around it. Kept in the
	 * states attribute after the element states, under 'class:<name>', in the order the author added them:
	 * states = array( 'class:is-open' => array( 'on' => 'ancestor', 'label' => 'Open', 'base' => ..., 'css' => ... ) ).
	 *   on  self      the block has the class           .is-open.%CLASS%
	 *       parent    the block's parent has it          .is-open > .%CLASS%
	 *       ancestor  any block around it has it         .is-open .%CLASS%
	 * They are printed after the element states, so a class state wins over hover where both apply.
	 */
	const CLASS_STATE_PREFIX = 'class:';
	const CLASS_STATE_ON     = array( 'self', 'parent', 'ancestor' );
	const MAX_CLASS_STATES   = 12;

	/** A class name a class state may use: a CSS identifier, at most 64 characters. '' for anything else. */
	public static function class_state_name( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_match( '/^-?[_a-zA-Z][_a-zA-Z0-9-]{0,63}$/', $value ) ? $value : '';
	}

	/** True when a state id is a class state ('class:is-open'). */
	public static function is_class_state( $id ) {
		return is_string( $id ) && 0 === strpos( $id, self::CLASS_STATE_PREFIX );
	}

	/**
	 * Selector states (backlog #17): a state written as a selector, '&' for the block. One field covers a child
	 * (& > svg, & a), a typed pseudo-class (&:nth-child(3n), &:not(:last-child), &:checked) and a pseudo-element
	 * (&::before, &::after, &::placeholder, &::selection, &::marker). Kept under 'sel:<selector>', after the class states:
	 * states = array( 'sel:&::after' => array( 'label' => '', 'content' => '→', 'base' => ..., 'css' => ... ) ).
	 * Any selector is accepted as long as it stays one scoped rule: every comma part starts with & (one is added when it
	 * is missing), and there is no { } ; @ < \ / or line break, brackets and quotes close, and a pseudo-element only ends a
	 * part. Whether the browser knows it is checked in the editor (CSS.supports); an unknown one simply matches nothing.
	 * ::before/::after get the Content field (written as a CSS string, default ""). The overlay is the block's ::before,
	 * so a &::before state is not printed while the block has an overlay (the panel says so: use ::after).
	 */
	const SEL_STATE_PREFIX = 'sel:';
	const MAX_SEL_STATES   = 12;

	/** True when a state id is a selector state ('sel:& > svg'). */
	public static function is_sel_state( $id ) {
		return is_string( $id ) && 0 === strpos( $id, self::SEL_STATE_PREFIX );
	}

	/** True for the states a block adds itself (class and selector states): kept on the block, never on a global class. */
	public static function is_custom_state( $id ) {
		return self::is_class_state( $id ) || self::is_sel_state( $id );
	}

	/**
	 * A selector state's selector, normalised ('& > svg', '&::after', '& a, &:hover'), or '' when it is not allowed (see
	 * above). A part typed without & gets one: ':hover' → '&:hover', 'svg' → '& svg'. The editor's copy is selState().
	 */
	public static function sel_state_text( $value ) {
		$v = is_string( $value ) ? trim( preg_replace( '/\s+/', ' ', $value ) ) : '';
		if ( '' === $v || strlen( $v ) > 300 || preg_match( '#[{};@<\\\\/\x00-\x1F\x7F]#', $v ) ) {
			return '';
		}
		$parts = self::sel_split( $v );
		if ( ! $parts ) {
			return '';
		}
		$out = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				return '';
			}
			if ( '&' !== $part[0] ) {
				$part = ( ':' === $part[0] || '[' === $part[0] || '.' === $part[0] || '#' === $part[0] ) ? '&' . $part : '& ' . $part;
			}
			$part = preg_replace( '/^&\s*([>+~])\s*/', '& $1 ', $part );
			// & only at the start, followed by a combinator, a class, an id, a pseudo or an attribute (not '&a').
			if ( '&' === $part || false !== strpos( $part, '&', 1 ) || ! preg_match( '/^&[\s>+~.#:\[]/', $part ) ) {
				return '';
			}
			// A pseudo-element only at the end of its part.
			if ( preg_match( '/::[a-zA-Z-]+(?=.)/', $part ) && ! preg_match( '/::[a-zA-Z-]+(\([^()]*\))?$/', $part ) ) {
				return '';
			}
			if ( substr_count( $part, '::' ) > 1 ) {
				return '';
			}
			$out[] = $part;
		}
		return implode( ', ', $out );
	}

	/** The comma parts of a selector at the top level, or array() when a bracket or quote does not close. */
	public static function sel_split( $v ) {
		$parts = array();
		$cur   = '';
		$round = 0;
		$square = 0;
		$quote = '';
		foreach ( str_split( (string) $v ) as $ch ) {
			if ( $quote ) {
				$quote = $ch === $quote ? '' : $quote;
			} elseif ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
			} elseif ( '(' === $ch ) {
				++$round;
			} elseif ( ')' === $ch ) {
				--$round;
			} elseif ( '[' === $ch ) {
				++$square;
			} elseif ( ']' === $ch ) {
				--$square;
			} elseif ( ',' === $ch && ! $round && ! $square ) {
				$parts[] = $cur;
				$cur     = '';
				continue;
			}
			if ( $round < 0 || $square < 0 ) {
				return array();
			}
			$cur .= $ch;
		}
		if ( $quote || $round || $square ) {
			return array();
		}
		$parts[] = $cur;
		return $parts;
	}

	/**
	 * True when a state's selector styles another element than the block in any of its parts: a combinator after the
	 * block (& > svg, & a) or a pseudo-element (&::after). A pseudo-class on the block itself (&:nth-child(3n)) is the block.
	 */
	public static function sel_targets_other( $selector ) {
		foreach ( self::sel_split( $selector ) as $part ) {
			$flat = preg_replace( '/"[^"]*"|\'[^\']*\'/', '', $part );
			do {
				$prev = $flat;
				$flat = preg_replace( '/\([^()]*\)|\[[^\[\]]*\]/', '', $flat );
			} while ( $flat !== $prev );
			if ( preg_match( '/::|[\s>+~]/', trim( $flat ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** The pseudo-element every part of a selector ends in ('before', 'after' ...), or '' when they differ or have none. */
	public static function sel_pseudo_element( $text ) {
		$found = null;
		foreach ( self::sel_split( (string) $text ) as $part ) {
			$el = preg_match( '/::([a-zA-Z-]+)$/', trim( $part ), $m ) ? strtolower( $m[1] ) : '';
			if ( null !== $found && $found !== $el ) {
				return '';
			}
			$found = $el;
		}
		return (string) $found;
	}

	/** True when every part of a selector ends in ::before or ::after (they take the Content field). */
	public static function sel_all_before_after( $text ) {
		$parts = self::sel_split( (string) $text );
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/::(before|after)$/i', trim( $part ) ) ) {
				return false;
			}
		}
		return (bool) $parts;
	}

	/** True when any part of a selector ends in ::before (the overlay's place). */
	public static function sel_has_before( $text ) {
		foreach ( self::sel_split( (string) $text ) as $part ) {
			if ( preg_match( '/::before$/i', trim( $part ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** True when any part of a selector ends in ::after (the shape dividers' place). */
	public static function sel_has_after( $text ) {
		foreach ( self::sel_split( (string) $text ) as $part ) {
			if ( preg_match( '/::after$/i', trim( $part ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** The Content of a ::before/::after state as a CSS string: " and \ escaped, < as \3c, no line breaks. */
	public static function content_value( $text ) {
		$text = is_scalar( $text ) ? mb_substr( preg_replace( '/[\x00-\x1F\x7F]/', ' ', (string) $text ), 0, 200 ) : '';
		return '"' . str_replace( array( '\\', '"', '<' ), array( '\\\\', '\\"', '\\3c ' ), $text ) . '"';
	}

	/**
	 * The selector of a state, with %CLASS% for the block's class: the element state's pseudo-class after the block, or
	 * the class of a class state where it sits. '' for an unknown state.
	 */
	public static function state_selector( $id, array $state = array() ) {
		if ( isset( self::STATES[ $id ] ) ) {
			return '.%CLASS%' . self::STATES[ $id ];
		}
		if ( self::is_sel_state( $id ) ) {
			$text = self::sel_state_text( substr( $id, strlen( self::SEL_STATE_PREFIX ) ) );
			if ( '' === $text ) {
				return '';
			}
			$sel = array();
			foreach ( self::sel_split( $text ) as $part ) {
				$sel[] = '.%CLASS%' . substr( trim( $part ), 1 );
			}
			return implode( ',', $sel );
		}
		if ( ! self::is_class_state( $id ) ) {
			return '';
		}
		$name = self::class_state_name( substr( $id, strlen( self::CLASS_STATE_PREFIX ) ) );
		if ( '' === $name ) {
			return '';
		}
		switch ( $state['on'] ?? 'self' ) {
			case 'parent':
				return '.' . $name . '>.%CLASS%';
			case 'ancestor':
				return '.' . $name . ' .%CLASS%';
		}
		return '.%CLASS%.' . $name;
	}

	/**
	 * The states attribute, cleaned: each known element state, cleaned by clean_state() (one that sets nothing is left
	 * out), then the class states in their order. A class state is kept even while it sets nothing, so the state the
	 * author added stays in the menu; its place (on) and its label are kept with it.
	 */
	public static function clean_states( $value ) {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( array_keys( self::STATES ) as $id ) {
			if ( isset( $value[ $id ] ) ) {
				$state = self::clean_state( $value[ $id ] );
				if ( $state ) {
					$out[ $id ] = $state;
				}
			}
		}
		$count = 0;
		foreach ( $value as $id => $raw ) {
			if ( ! self::is_class_state( $id ) || ! is_array( $raw ) || $count >= self::MAX_CLASS_STATES ) {
				continue;
			}
			$name = self::class_state_name( substr( $id, strlen( self::CLASS_STATE_PREFIX ) ) );
			if ( '' === $name ) {
				continue;
			}
			$on    = in_array( $raw['on'] ?? '', self::CLASS_STATE_ON, true ) ? $raw['on'] : 'self';
			$label = is_scalar( $raw['label'] ?? null ) ? mb_substr( sanitize_text_field( (string) $raw['label'] ), 0, 60 ) : '';
			$out[ self::CLASS_STATE_PREFIX . $name ] = array_merge( array( 'on' => $on, 'label' => $label ), self::clean_state( $raw ) );
			++$count;
		}
		// The selector states, in their order, kept while they set nothing (added on purpose), like the class states.
		$count = 0;
		foreach ( $value as $id => $raw ) {
			if ( ! self::is_sel_state( $id ) || ! is_array( $raw ) || $count >= self::MAX_SEL_STATES ) {
				continue;
			}
			$text = self::sel_state_text( substr( $id, strlen( self::SEL_STATE_PREFIX ) ) );
			if ( '' === $text || isset( $out[ self::SEL_STATE_PREFIX . $text ] ) ) {
				continue;
			}
			$label = is_scalar( $raw['label'] ?? null ) ? mb_substr( sanitize_text_field( (string) $raw['label'] ), 0, 60 ) : '';
			$keep  = array( 'label' => $label );
			if ( self::sel_all_before_after( $text ) && is_scalar( $raw['content'] ?? null ) ) {
				$keep['content'] = mb_substr( preg_replace( '/[\x00-\x1F\x7F]/', ' ', (string) $raw['content'] ), 0, 200 );
			}
			$out[ self::SEL_STATE_PREFIX . $text ] = array_merge( $keep, self::clean_state( $raw ) );
			++$count;
		}
		return $out;
	}

	/** The values of one state. */
	public static function state_values( array $a, $id ) {
		return isset( $a['states'][ $id ] ) && is_array( $a['states'][ $id ] ) ? $a['states'][ $id ] : array();
	}

	/** The hover rules (see state_rules()). */
	public static function hover_rules( array $a, array $dyn ) {
		return self::state_rules( $a, $dyn, 'hover' );
	}

	/** The rules of every state the block sets, in the order of STATES. */
	public static function all_state_rules( array $a, array $dyn ) {
		$css = '';
		foreach ( array_keys( self::STATES ) as $id ) {
			$css .= self::state_rules( $a, $dyn, $id );
		}
		// The class states, after the element states and in their own order.
		foreach ( array_keys( is_array( $a['states'] ?? null ) ? $a['states'] : array() ) as $id ) {
			if ( self::is_class_state( $id ) ) {
				$css .= self::state_rules( $a, $dyn, $id );
			}
		}
		// The selector states last, in their own order.
		foreach ( array_keys( is_array( $a['states'] ?? null ) ? $a['states'] : array() ) as $id ) {
			if ( self::is_sel_state( $id ) ) {
				$css .= self::state_rules( $a, $dyn, $id );
			}
		}
		return $css;
	}

	/**
	 * The rules of one state: what it changes, on the base and on each view. A state value wins over the normal value of
	 * its level, and a state value of a view wins over the state's base value. The rule for a level holds only the
	 * declarations that differ from the normal style of that level (the same comparison as view_rules()). Written with
	 * the placeholder %CLASS% for the block's class, as view_rules() is. Returns '' when the state sets nothing.
	 */
	public static function state_rules( array $a, array $dyn, $id ) {
		$raw    = self::state_values( $a, $id );
		$sel    = self::state_selector( $id, $raw );
		$hover  = '' === $sel ? array() : self::clean_state( $raw );
		// A pseudo-element state: ::before/::after are drawn with their Content (default ""), even with no other value.
		$pseudo  = self::is_sel_state( $id ) ? self::sel_pseudo_element( $sel ) : '';
		$content = in_array( $pseudo, array( 'before', 'after' ), true ) || ( self::is_sel_state( $id ) && self::sel_all_before_after( $sel ) );
		// The overlay is the block's ::before: a ::before state is not printed while the block has one.
		if ( self::is_sel_state( $id ) && self::sel_has_before( $sel ) && SNN_Style_Props::overlay( $a ) ) {
			return '';
		}
		if ( self::is_sel_state( $id ) && self::sel_has_after( $sel ) && SNN_Style_Props::shapes( $a ) ) {
			return '';
		}
		if ( ! $hover && ! $content ) {
			return '';
		}
		// A selector state on another element (a child, or a pseudo-element) starts from nothing: its values are compared
		// with an empty style, not with the block's (the svg inside a button does not have the button's padding).
		if ( self::is_sel_state( $id ) && self::sel_targets_other( $sel ) ) {
			$a = array();
		}
		$own   = is_array( $a['responsive'] ?? null ) ? $a['responsive'] : array();
		$views = self::view_widths();
		$css   = '';
		$base  = $hover['base'] ?? array();
		// Each level is compared with the layers that apply below it at the same width, in the browser's order: the normal
		// values of the level, then the state's base (a state rule is more specific than the normal rules), then the state
		// of the views above. The rule of a level holds what it changes on those.
		// The base level compares in full (view mode): display block is skipped on a normal rule, but a state that turns a
		// hidden block back to block must write it.
		$levels = array( array( null, $a, array_merge( $a, $base ), true ) );
		$below  = $a;
		$held   = $base;
		foreach ( array_keys( $views ) as $view ) {
			$below    = array_merge( $below, $own[ $view ] ?? array() );
			$lower    = array_merge( $below, $held );
			$levels[] = array( $view, $lower, array_merge( $lower, $hover[ $view ] ?? array() ), true );
			$held     = array_merge( $held, $hover[ $view ] ?? array() );
		}
		foreach ( $levels as $level ) {
			list( $view, $normal, $hovered, $is_view ) = $level;
			list( $decls, $before, $after ) = self::hover_parts( $normal, $hovered, $dyn, $is_view );
			if ( self::is_sel_state( $id ) ) {
				// A pseudo-element has no ::before of its own (the overlay part belongs to the block).
				$before = '';
				$after  = '';
				if ( $content && null === $view ) {
					$decls = 'content:' . self::content_value( $raw['content'] ?? '' ) . ( '' === $decls ? '' : ';' . $decls );
				}
			}
			$body = '';
			if ( '' !== $decls ) {
				$body .= $sel . '{' . $decls . '}';
			}
			if ( '' !== $before ) {
				$body .= $sel . '::before{' . $before . '}';
			}
			if ( '' !== $after ) {
				$body .= $sel . '::after{' . $after . '}';
			}
			if ( '' === $body ) {
				continue;
			}
			$css .= null === $view ? $body : '@media (max-width:' . $views[ $view ] . 'px){' . $body . '}';
		}
		// The state's own CSS: its rules, with the block in that state for %root%.
		if ( ! empty( $hover['css'] ) ) {
			$css .= self::scope_css( $hover['css'], $sel );
		}
		return $css;
	}
	/**
	 * What a hover changes on one level, as two parts: the declarations of the block, and the declarations of its ::before
	 * (the overlay). A property is written when its last value differs from the normal level's last value. Both are ''
	 * when the hover changes nothing there.
	 *
	 * @return string[] The declarations, then the overlay's declarations.
	 */
	private static function hover_parts( array $normal, array $hovered, $dyn, $view ) {
		$normal_values = self::last_values( SNN_Style_Props::declarations( $normal, $dyn, $view ) );
		$diff          = array();
		foreach ( self::last_values( SNN_Style_Props::declarations( $hovered, $dyn, $view ) ) as $prop => $value ) {
			if ( ! isset( $normal_values[ $prop ] ) || $normal_values[ $prop ] !== $value ) {
				$diff[] = $prop . ':' . $value;
			}
		}
		// The overlay (Apply to: Overlay): the hover's ::before, or none when the hover takes the overlay away.
		$overlay_normal = SNN_Style_Props::overlay( $normal );
		$overlay_hover  = SNN_Style_Props::overlay( $hovered );
		$before         = '';
		if ( $overlay_normal !== $overlay_hover ) {
			$before = $overlay_hover ? implode( ';', $overlay_hover ) : 'content:none';
		}
		// The shape dividers (the ::after), the same way.
		$shapes_normal = SNN_Style_Props::shapes( $normal );
		$shapes_hover  = SNN_Style_Props::shapes( $hovered );
		$after         = $shapes_normal === $shapes_hover ? '' : ( $shapes_hover ? implode( ';', $shapes_hover ) : 'content:none' );
		return array( implode( ';', $diff ), $before, $after );
	}

	/* ------------------------------------------------------------------
	 * Custom CSS
	 * ---------------------------------------------------------------- */

	/**
	 * Custom CSS: text of up to CSS_MAX characters. Markup that would end the style element, and imports, are removed.
	 * The rules use %root% for the block. The editor shows a counter and warns before the limit (css-editor.js).
	 */
	public static function clean_css( $value ) {
		$value = is_string( $value ) ? substr( $value, 0, self::CSS_MAX ) : '';
		// Removed until nothing is left to remove: one pass would leave the tag that </st</style>yle> closes up into.
		do {
			$before = $value;
			$value  = (string) preg_replace( '/<\/?\s*(style|script)[^>]*>|<!--|-->|@import[^;]*;?/i', '', $value );
		} while ( $value !== $before );
		// No markup at all: a < that could open or close a tag is written as its CSS escape, so nothing in the text
		// can end the style element. A comparison in a media query (width < 600px) is followed by a space and stays.
		$value = (string) preg_replace( '/<(?=[A-Za-z\/!?])/', '\\\\3c ', $value );
		return trim( $value );
	}

	/**
	 * The custom CSS with the block's class in place of its name. %root% and selector both mean the block. selector
	 * counts only where a rule names its selector (the text before a {), so .selector, #selector and a value such as
	 * "selector" are left as they are. The editor's copy is scopeCss() in editor/panel/css-editor.js: keep the two in step.
	 */
	public static function scope_css( $css, $selector ) {
		$parts = preg_split( '/([{};])/', $css, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 && isset( $parts[ $i + 1 ] ) && '{' === $parts[ $i + 1 ] ) {
				$part = preg_replace( '/(^|[\s,>+~(])selector(?![\w-])/i', '$1' . $selector, $part );
			}
			$out .= $part;
		}
		return str_replace( '%root%', $selector, $out );
	}

	/**
	 * The custom CSS a block writes, cleaned by clean_css(). Anyone who can edit the block may write it, so there is no
	 * role check here. The rules go through %root% (see SNN_Block_Render::element()).
	 */
	public static function custom_css_text( $css ) {
		return is_string( $css ) ? self::clean_css( $css ) : '';
	}

	/**
	 * A block's whole custom CSS: the Desktop text, then the Tablet and Mobile texts each in the media query of its view
	 * (the Global Styles breakpoints). Each text is cleaned on its own. The editor's copy is blockCss() in css-editor.js.
	 */
	public static function block_css( array $a ) {
		$css   = self::custom_css_text( $a['customCss'] ?? '' );
		$views = self::view_widths();
		$keys  = array( 'tablet' => 'customCssTablet', 'mobile' => 'customCssMobile' );
		foreach ( array_keys( $views ) as $view ) {
			// A breakpoint the site added keeps its text in customCssViews, by its id.
			$text = self::custom_css_text( isset( $keys[ $view ] ) ? ( $a[ $keys[ $view ] ] ?? '' ) : ( $a['customCssViews'][ $view ] ?? '' ) );
			if ( '' !== $text && ! empty( $views[ $view ] ) ) {
				$css .= ( '' !== $css ? "\n" : '' ) . '@media (max-width:' . (int) $views[ $view ] . 'px){' . $text . '}';
			}
		}
		return $css;
	}
}

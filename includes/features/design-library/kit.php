<?php
/**
 * Design presets: a colour palette, a background, a pair of fonts, sizes and corners, worked out into Global styles.
 * Every preset fills the same names (--primary, --space-m, --radius-card ...), so every pattern fits every preset, and
 * a later change of the palette changes the whole website. Docs: docs/design-library.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_Kit {

	const START = array( 'ground' => 'white', 'primary' => '#2f55e8', 'accent' => '#f2b84b', 'pair' => 'neutral', 'text' => 'm', 'space' => 'normal', 'shape' => 'soft' );

	/** Text size: base in px, ratio of the scale. */
	const TEXT  = array( 's' => array( 15, 1.18 ), 'm' => array( 17, 1.25 ), 'l' => array( 19, 1.3 ) );
	const SPACE = array( 'tight' => 0.75, 'normal' => 1, 'airy' => 1.35 );
	/** Corners in px: buttons, cards, pictures. */
	const SHAPE = array( 'sharp' => array( 0, 0, 0 ), 'soft' => array( 4, 10, 18 ), 'round' => array( 999, 22, 36 ) );
	const VIEW  = array( 390, 1440 );

	/** Main and second colour. */
	public static function palettes() {
		return array(
			'blue'    => array( __( 'Blue', 'snn' ), '#2f55e8', '#f2b84b' ),
			'sea'     => array( __( 'Deep sea', 'snn' ), '#0b5563', '#ef8354' ),
			'forest'  => array( __( 'Forest', 'snn' ), '#2c6e49', '#e9c46a' ),
			'rust'    => array( __( 'Rust', 'snn' ), '#9a4418', '#e0a458' ),
			'berry'   => array( __( 'Berry', 'snn' ), '#8a2f5a', '#f0a6a0' ),
			'signal'  => array( __( 'Signal', 'snn' ), '#ffc21a', '#16181d' ),
			'violet'  => array( __( 'Violet', 'snn' ), '#6a45f5', '#22d3ee' ),
			'neutral' => array( __( 'Neutral', 'snn' ), '#1f2329', '#8a93a3' ),
		);
	}

	/** Background and text. */
	public static function grounds() {
		return array(
			'white' => array( __( 'White', 'snn' ), '#ffffff', '#16181d' ),
			'cool'  => array( __( 'Cool grey', 'snn' ), '#f4f6f9', '#151a24' ),
			'cream' => array( __( 'Cream', 'snn' ), '#fbf6ec', '#2b1d14' ),
			'rose'  => array( __( 'Rose', 'snn' ), '#fbf3f2', '#3a2229' ),
			'dark'  => array( __( 'Dark', 'snn' ), '#0e1016', '#f3f4f8' ),
		);
	}

	/** Font pairs: name, headings, text, weight and letter spacing of headings. */
	public static function pairs() {
		return array(
			'neutral'   => array( __( 'Neutral', 'snn' ), 'system', 'system', '700', '-0.01em' ),
			'clear'     => array( __( 'Clear', 'snn' ), 'manrope', 'manrope', '700', '-0.02em' ),
			'strong'    => array( __( 'Strong', 'snn' ), 'archivo', 'archivo', '800', '-0.03em' ),
			'warm'      => array( __( 'Warm', 'snn' ), 'platypi', 'dm-sans', '500', '-0.02em' ),
			'classic'   => array( __( 'Classic', 'snn' ), 'besley', 'manrope', '600', '-0.01em' ),
			'light'     => array( __( 'Light', 'snn' ), 'jost', 'jost', '500', '-0.01em' ),
			'technical' => array( __( 'Technical', 'snn' ), 'jetbrains-mono', 'manrope', '600', '-0.04em' ),
		);
	}

	/** The fonts in assets/fonts: name, and file => weight. */
	const FONTS = array(
		'manrope'        => array( 'Manrope', array( 'manrope.woff2' => '200 800' ) ),
		'archivo'        => array( 'Archivo', array( 'archivo.woff2' => '100 900' ) ),
		'platypi'        => array( 'Platypi', array( 'platypi.woff2' => '300 800' ) ),
		'dm-sans'        => array( 'DM Sans', array( 'dm-sans-400.woff2' => '400', 'dm-sans-700.woff2' => '700' ) ),
		'besley'         => array( 'Besley', array( 'besley.woff2' => '400 900' ) ),
		'jost'           => array( 'Jost', array( 'jost.woff2' => '100 900' ) ),
		'jetbrains-mono' => array( 'JetBrains Mono', array( 'jetbrains-mono.woff2' => '100 800' ) ),
	);

	public static function fonts_url() {
		return SNN_URL . 'includes/features/design-library/assets/fonts/';
	}

	/** A choice with only known values; what is missing or wrong is the start value. */
	public static function clean( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = self::START;
		foreach ( array( 'ground' => self::grounds(), 'pair' => self::pairs(), 'text' => self::TEXT, 'space' => self::SPACE, 'shape' => self::SHAPE ) as $key => $known ) {
			if ( isset( $in[ $key ] ) && is_string( $in[ $key ] ) && isset( $known[ $in[ $key ] ] ) ) {
				$out[ $key ] = $in[ $key ];
			}
		}
		foreach ( array( 'primary', 'accent' ) as $key ) {
			$hex = SNN_Global_Styles::hex( $in[ $key ] ?? '' );
			if ( $hex && 7 === strlen( $hex ) ) {
				$out[ $key ] = strtolower( $hex );
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Colours
	 * ---------------------------------------------------------------- */

	private static function rgb( $hex ) {
		return array( hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ) );
	}

	public static function mix( $a, $b, $part ) {
		$b = self::rgb( $b );
		return vsprintf( '#%02x%02x%02x', array_map( fn( $v, $i ) => (int) round( $v + ( $b[ $i ] - $v ) * $part ), self::rgb( $a ), array( 0, 1, 2 ) ) );
	}

	private static function light( $hex ) {
		$f = array_map( fn( $v ) => $v / 255 <= 0.03928 ? $v / 255 / 12.92 : pow( ( $v / 255 + 0.055 ) / 1.055, 2.4 ), self::rgb( $hex ) );
		return 0.2126 * $f[0] + 0.7152 * $f[1] + 0.0722 * $f[2];
	}

	/** Contrast of two colours, 1 to 21. */
	public static function contrast( $a, $b ) {
		$x = self::light( $a );
		$y = self::light( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/** The colour, moved towards $end until it can be read on every ground (4.5 to 1). */
	private static function readable( $color, array $grounds, $end ) {
		for ( $p = 0; $p <= 1.001; $p += 0.04 ) {
			$now = self::mix( $color, $end, min( 1, $p ) );
			if ( min( array_map( fn( $g ) => self::contrast( $now, $g ), $grounds ) ) >= 4.55 ) {
				return $now;
			}
		}
		return $end;
	}

	public static function colors( array $choice ) {
		$c = self::clean( $choice );
		list( , $bg, $text ) = self::grounds()[ $c['ground'] ];
		$dark    = self::light( $bg ) < 0.2;
		$end     = $dark ? '#ffffff' : '#000000';
		$surface = $dark ? self::mix( $bg, '#ffffff', 0.07 ) : ( 'white' === $c['ground'] ? '#f5f6f8' : self::mix( $bg, '#ffffff', 0.65 ) );
		// A button must be seen on its background, whatever color was chosen.
		$main = $c['primary'];
		for ( $p = 0.04; $p <= 1 && self::contrast( $main, $bg ) < ( $dark ? 3 : 1.3 ); $p += 0.04 ) {
			$main = self::mix( $c['primary'], $end, $p );
		}
		return array(
			'background'   => $bg,
			'surface'      => $surface,
			'text'         => $text,
			'text-soft'    => self::readable( self::mix( $text, $bg, 0.36 ), array( $bg, $surface ), $end ),
			'line'         => self::mix( $bg, $text, 0.14 ),
			'primary'      => $main,
			'on-primary'   => self::contrast( '#ffffff', $main ) >= 4.5 ? '#ffffff' : ( self::contrast( '#14161b', $main ) >= 4.5 ? '#14161b' : '#000000' ),
			'primary-text' => self::readable( $main, array( $bg, $surface ), $end ),
			'accent'       => $c['accent'],
			'dark'         => $dark ? '#05060a' : self::mix( $text, '#000000', 0.1 ),
			'on-dark'      => '#ffffff',
		);
	}

	/* ------------------------------------------------------------------
	 * Global styles
	 * ---------------------------------------------------------------- */

	private static function num( $n ) {
		return rtrim( rtrim( number_format( $n, 2, '.', '' ), '0' ), '.' );
	}

	/** One size, growing with the screen. */
	private static function size( $name, $min, $max, $category = '' ) {
		$min = round( $min, 1 );
		$max = round( $max, 1 );
		if ( $min === $max ) {
			return array( 'name' => $name, 'value' => self::num( $min ) . 'px', 'category' => $category );
		}
		$k = ( $max - $min ) / ( self::VIEW[1] - self::VIEW[0] );
		return array(
			'name'     => $name,
			'value'    => sprintf( 'clamp(%spx, calc(%spx + %svw), %spx)', self::num( $min ), self::num( $min - $k * self::VIEW[0] ), self::num( $k * 100 ), self::num( $max ) ),
			'category' => $category,
			'fluid'    => array( 'min' => $min, 'max' => $max, 'minVp' => self::VIEW[0], 'maxVp' => self::VIEW[1] ),
		);
	}

	/** The parts of Global styles a choice sets. */
	public static function values( array $choice ) {
		$c      = self::clean( $choice );
		$colors = self::colors( $c );
		$pair   = self::pairs()[ $c['pair'] ];
		$sp     = self::SPACE[ $c['space'] ];
		$round  = self::SHAPE[ $c['shape'] ];
		list( $base, $ratio ) = self::TEXT[ $c['text'] ];
		$names = array( 'text' => __( 'Text sizes', 'snn' ), 'space' => __( 'Spaces', 'snn' ), 'radius' => __( 'Corners', 'snn' ), 'shadow' => __( 'Shadows', 'snn' ), 'width' => __( 'Widths', 'snn' ), 'font' => __( 'Fonts', 'snn' ) );
		$step  = fn( $n ) => array( $base * pow( 1 + ( $ratio - 1 ) * 0.62, $n ), $base * pow( $ratio, $n ) );

		$vars = array( self::size( 'text-xs', 13, 13, $names['text'] ), self::size( 'text-s', $base - 2, $base - 2, $names['text'] ), self::size( 'text-m', $base, $base, $names['text'] ) );
		foreach ( array( 'text-l' => 1, 'text-xl' => 2, 'text-display' => 6.4 ) as $name => $n ) {
			$vars[] = self::size( $name, $step( $n )[0], $step( $n )[1], $names['text'] );
		}
		foreach ( array( 'xs' => array( 6, 8 ), 's' => array( 12, 16 ), 'm' => array( 18, 24 ), 'l' => array( 28, 40 ), 'xl' => array( 40, 64 ) ) as $name => $s ) {
			$vars[] = self::size( 'space-' . $name, $s[0] * $sp, $s[1] * $sp, $names['space'] );
		}
		$vars[] = self::size( 'section-space', 56 * $sp, 112 * $sp, $names['space'] );
		$vars[] = self::size( 'gutter', 20, 32, $names['space'] );
		foreach ( array( 'radius-button', 'radius-card', 'radius-picture' ) as $i => $name ) {
			$vars[] = array( 'name' => $name, 'value' => $round[ $i ] . 'px', 'category' => $names['radius'] );
		}
		$shade  = 'dark' === $c['ground'] ? '0, 0, 0, 0.5' : implode( ', ', self::rgb( $colors['text'] ) ) . ', 0.1';
		$vars[] = array( 'name' => 'shadow-s', 'value' => '0 1px 3px rgba(' . $shade . ')', 'category' => $names['shadow'] );
		$vars[] = array( 'name' => 'shadow-l', 'value' => '0 18px 48px rgba(' . $shade . ')', 'category' => $names['shadow'] );
		$vars[] = array( 'name' => 'width-text', 'value' => '720px', 'category' => $names['width'] );
		$vars[] = array( 'name' => 'width-page', 'value' => '1200px', 'category' => $names['width'] );

		// The two fonts by their part, for the few places outside headings that take one (the name in the header).
		$vars[] = array( 'name' => 'font-heading', 'value' => 'var(--font-' . $pair[1] . ')', 'category' => $names['font'] );
		$vars[] = array( 'name' => 'font-body', 'value' => 'var(--font-' . $pair[2] . ')', 'category' => $names['font'] );

		$heads = array();
		$fluid = array();
		foreach ( array( 5.2, 4, 2.7, 1.8, 1, 0.5 ) as $i => $n ) {
			$s = self::size( '', $step( $n )[0], $step( $n )[1] );
			$heads[ 'h' . ( $i + 1 ) ] = $s['value'];
			$fluid[ 'typography.headings.h' . ( $i + 1 ) ] = $s['fluid'];
		}
		return array(
			'colors'     => array_map( fn( $slug, $hex ) => array( 'slug' => $slug, 'color' => $hex ), array_keys( $colors ), $colors ),
			'categories' => array_values( $names ),
			'variables'  => $vars,
			'typography' => array( 'headings' => $heads ),
			'fluid'      => $fluid,
			'blocks'     => array(
				'site'    => array( 'color_text' => 'text', 'color_background' => 'background', 'font' => $pair[2], 'base_size' => $base . 'px', 'line_height' => '1.6' ),
				'link'    => array( 'color_text' => 'primary-text' ),
				'heading' => array( 'color_text' => 'text', 'font' => $pair[1], 'weight' => $pair[3], 'line_height' => '1.12', 'letter_spacing' => $pair[4] ),
			),
		);
	}

	/**
	 * A choice laid over Global styles: its names get its values, everything else on the website stays. $missing: only
	 * names that are not there yet are added, nothing is changed.
	 */
	public static function lay( array $values, array $choice, $missing = false ) {
		$new = self::values( $choice );
		foreach ( array( 'colors' => 'slug', 'variables' => 'name' ) as $list => $key ) {
			$at = array_flip( array_column( $values[ $list ] ?? array(), $key ) );
			foreach ( $new[ $list ] as $row ) {
				if ( ! isset( $at[ $row[ $key ] ] ) ) {
					$values[ $list ][] = $row;
				} elseif ( ! $missing ) {
					$values[ $list ][ $at[ $row[ $key ] ] ] = $row;
				}
			}
		}
		$values['categories'] = array_values( array_unique( array_merge( $values['categories'] ?? array(), $new['categories'] ) ) );
		if ( ! $missing ) {
			$values['typography']['headings'] = $new['typography']['headings'];
			$values['fluid'] = $new['fluid'] + ( $values['fluid'] ?? array() );
			foreach ( $new['blocks'] as $block => $set ) {
				$values['blocks'][ $block ] = $set + ( $values['blocks'][ $block ] ?? array() );
			}
		}
		return $values;
	}

	/** Whether nobody has made a design here yet. */
	public static function untouched() {
		$saved = get_option( SNN_Global_Styles::OPTION );
		return ! is_array( $saved ) || ! array_diff( array_column( (array) ( $saved['colors'] ?? array() ), 'slug' ), array( 'black', 'white' ) );
	}

	/** Global styles to start from: what is saved, or nothing but black and white on an untouched website. */
	public static function base() {
		$values = SNN_Global_Styles::get_values();
		if ( self::untouched() ) {
			$values['variables']  = array();
			$values['categories'] = array();
		}
		return $values;
	}

	/** Whether the names the patterns use are all here. */
	public static function ready() {
		$have = SNN_Global_Styles::get_values();
		$need = self::values( self::START );
		return ! array_diff( array_column( $need['colors'], 'slug' ), array_column( $have['colors'], 'slug' ) )
			&& ! array_diff( array_column( $need['variables'], 'name' ), array_column( $have['variables'], 'name' ) )
			&& ! array_diff( array_column( self::classes(), 'name' ), array_column( SNN_Global_Classes::get()['classes'], 'name' ) );
	}

	/* ------------------------------------------------------------------
	 * Global classes: buttons, cards and the tones of a section
	 * ---------------------------------------------------------------- */

	public static function classes() {
		$tone = fn( $id, $css, array $base = array() ) => array( 'id' => $id, 'name' => $id, 'style' => array( 'base' => $base + array( 'backgroundColor' => 'var(--background)', 'color' => 'var(--text)' ), 'css' => $css ) );
		$btn  = array( 'paddingTop' => '0.75em', 'paddingBottom' => '0.75em', 'paddingLeft' => '1.35em', 'paddingRight' => '1.35em', 'fontSize' => 'var(--text-s)', 'fontWeight' => '600', 'lineHeight' => '1.3', 'textDecoration' => 'none', 'borderWidth' => '1px', 'borderStyle' => 'solid', 'borderRadius' => 'var(--radius-button)' );
		return array(
			array( 'id' => 'btn-main', 'name' => 'btn', 'style' => array( 'base' => $btn + array( 'backgroundColor' => 'var(--primary)', 'color' => 'var(--on-primary)', 'borderColor' => 'var(--primary)' ), 'css' => "%root%:hover {\n\tbox-shadow: inset 0 0 0 99px rgb(0 0 0 / 0.08);\n}" ) ),
			array( 'id' => 'btn-line', 'name' => 'btn-outline', 'style' => array( 'base' => $btn + array( 'backgroundColor' => 'transparent', 'color' => 'var(--text)', 'borderColor' => 'var(--text)' ), 'css' => "%root%:hover {\n\tbox-shadow: inset 0 0 0 1px currentColor;\n}" ) ),
			array( 'id' => 'card-box', 'name' => 'card', 'style' => array( 'base' => array( 'backgroundColor' => 'var(--surface)', 'borderRadius' => 'var(--radius-card)', 'paddingTop' => 'var(--space-l)', 'paddingBottom' => 'var(--space-l)', 'paddingLeft' => 'var(--space-m)', 'paddingRight' => 'var(--space-m)' ) ) ),
			$tone( 'tone-soft', "%root% .card {\n\tbackground-color: var(--background);\n}", array( 'backgroundColor' => 'var(--surface)' ) ),
			$tone( 'tone-dark', "%root% {\n\t--background: var(--dark);\n\t--text: var(--on-dark);\n\t--text-soft: color-mix(in srgb, var(--on-dark) 80%, var(--dark));\n\t--surface: color-mix(in srgb, var(--on-dark) 9%, var(--dark));\n\t--line: color-mix(in srgb, var(--on-dark) 25%, var(--dark));\n\t--primary-text: var(--on-dark);\n}\n%root% .btn {\n\tbackground-color: var(--on-dark);\n\tcolor: var(--dark);\n\tborder-color: var(--on-dark);\n}" ),
			$tone( 'tone-accent', "%root% {\n\t--background: var(--primary);\n\t--text: var(--on-primary);\n\t--text-soft: var(--on-primary);\n\t--surface: var(--primary);\n\t--line: var(--on-primary);\n\t--primary-text: var(--on-primary);\n}\n%root% .card {\n\tborder: 1px solid var(--on-primary);\n}\n%root% .btn {\n\tbackground-color: var(--on-primary);\n\tcolor: var(--primary);\n\tborder-color: var(--on-primary);\n}" ),
		);
	}

	/** The store of the global classes with ours in it. A class that is there already, by name, stays as it is. */
	public static function lay_classes( array $store ) {
		$names = array_column( $store['classes'] ?? array(), 'name' );
		$bin   = array_column( array_column( $store['trash'] ?? array(), 'class' ), 'id' );
		$cat   = 'snn-design';
		foreach ( self::classes() as $class ) {
			if ( in_array( $class['name'], $names, true ) ) {
				continue;
			}
			if ( in_array( $class['id'], $bin, true ) ) {
				$store['trash'] = array_values( array_filter( $store['trash'], fn( $t ) => $t['class']['id'] !== $class['id'] ) );
			}
			$store['classes'][] = $class + array( 'category' => $cat, 'locked' => false );
		}
		if ( ! in_array( $cat, array_column( $store['categories'] ?? array(), 'id' ), true ) ) {
			$store['categories'][] = array( 'id' => $cat, 'name' => __( 'Design presets', 'snn' ) );
		}
		return $store;
	}

	/* ------------------------------------------------------------------
	 * Saving
	 * ---------------------------------------------------------------- */

	/** Puts the fonts of a choice on the website. */
	public static function install_fonts( array $choice ) {
		$pair = self::pairs()[ self::clean( $choice )['pair'] ];
		foreach ( array_unique( array( $pair[1], $pair[2] ) ) as $slug ) {
			if ( 'system' === $slug || in_array( $slug, array_column( SNN_Global_Styles::get_values()['fonts'], 'slug' ), true ) ) {
				continue;
			}
			$faces = array();
			foreach ( self::FONTS[ $slug ][1] as $file => $weight ) {
				$faces[] = array( 'bytes' => (string) file_get_contents( __DIR__ . '/assets/fonts/' . $file ), 'weight' => $weight, 'style' => 'normal', 'subset' => 'latin' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a file of the theme.
			}
			$done = SNN_Global_Styles::install_font_files( self::FONTS[ $slug ][0], $faces );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return true;
	}

	/**
	 * Saves a choice: fonts, Global styles, classes. The design before stays in the design history. $missing: only adds
	 * what the patterns need and changes nothing.
	 */
	public static function save( array $choice, $missing = false ) {
		$base = self::base(); // Before the fonts: they are the first thing saved.
		if ( ! $missing ) {
			$ok = self::install_fonts( $choice );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}
		SNN_Global_Styles::save( self::lay( $base, $choice, $missing ) );
		SNN_Global_Classes::save( self::lay_classes( SNN_Global_Classes::get() ) );
		SNN_Design_History::record();
		return self::ready() ? true : new WP_Error( 'snn_design', __( 'The design could not be saved.', 'snn' ), array( 'status' => 500 ) );
	}
}

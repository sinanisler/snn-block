<?php
/**
 * Global styles: the site's colours, fonts, sizes, widths and the default styles of the blocks.
 * Part of includes/block (see blocks.php).
 *
 * How it works
 * - One option, snn_global_styles, holds the values. Every save is sanitised.
 * - No theme.json. site_css() writes the only design stylesheet (handle snn-global): @font-face,
 *   the variables (--black, --size-20, --font-inter), the root size, the site and block defaults and
 *   the heading sizes. It loads on the front end and in the editor canvas. Core's style system is
 *   switched off in includes/features/clean-slate.php.
 * - Fonts: Google Fonts are downloaded to this site (fonts.php) and listed in the option. Each
 *   font gets its @font-face rules and a variable (--font-{slug}), with no request to Google.
 * - Block defaults: block-defaults.php lists the blocks and their fields. Each value becomes a
 *   rule on the block's class inside :where(), so a block's own settings always override it.
 * - Editing: one modal. It opens from a button at the top right of the block editor and the
 *   Site Editor canvas, and from the admin bar on wp-admin screens. The modal talks to REST:
 *   snn/v1/global-styles (values) and snn/v1/global-styles/fonts (install and remove a font).
 *   Capability: edit_theme_options.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Global_Styles {

	const OPTION     = 'snn_global_styles';
	const REST_NS    = 'snn/v1';
	const REST_ROUTE = '/global-styles';
	const MAX_COLORS = 100;
	const MAX_FONTS  = 12;
	/** The breakpoints a site can add beside Tablet and Mobile. */
	const MAX_VIEWS  = 6;
	const MAX_UPLOADS = 20;
	const MAX_VARIABLES  = 500;
	const MAX_CATEGORIES = 50;
	/** A variable name, without the leading --: any valid custom property name. No prefix is forced. */
	const VAR_NAME_RE = '/^[A-Za-z0-9_][A-Za-z0-9_-]{0,79}$/';
	/** The paths a fluid size can belong to: a size variable, or a heading size. */
	const FLUID_PATH_RE = '/^typography\.headings\.h[1-6]$/';
	const LENGTH_RE  = '/^(0|\d+(\.\d+)?(px|rem|em|%|vw|vh|ch|vmin|vmax))$/';
	const FAMILY_RE  = '/^[A-Za-z][A-Za-z0-9 ]{0,59}$/';

	/** A face's weight: 400, or a range for a variable font: 100 900. */
	const WEIGHT_RE = '/^[1-9]00( [1-9]00)?$/';

	/** Google Fonts subsets the font routes accept. */
	const SUBSETS = array( 'latin', 'latin-ext', 'cyrillic', 'cyrillic-ext', 'greek', 'greek-ext', 'vietnamese' );

	/** The @font-face formats a stored face can have (from its file: WOFF2, WOFF, TrueType, OpenType). */
	const FORMATS = array( 'woff2', 'woff', 'truetype', 'opentype' );

	/** The format of a stored font file, from its extension. */
	public static function format_from_src( $src ) {
		$ext = strtolower( pathinfo( (string) wp_parse_url( (string) $src, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		$map = array( 'woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype' );
		return $map[ $ext ] ?? 'woff2';
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_item' ), 90 );
		// Our own stylesheet, the only design CSS: the front end, and the editor canvas
		// (enqueue_block_assets runs for both and prints into the canvas iframe unchanged).
		add_action( 'enqueue_block_assets', array( __CLASS__, 'enqueue_site_css' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_site_css' ), 1 );
		// One Save: the values are a site setting too, so the block editor edits them as the core root/site entity and
		// its own Save stores them with the post (see register_setting()).
		add_action( 'init', array( __CLASS__, 'register_setting' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_setting' ) );
		add_filter( 'rest_pre_get_setting', array( __CLASS__, 'rest_get_setting' ), 10, 3 );
		add_filter( 'rest_pre_update_setting', array( __CLASS__, 'rest_update_setting' ), 10, 4 );
	}

	/**
	 * The values as a site setting in the REST API (/wp/v2/settings, the editor's root/site entity). Read: get_values()
	 * (with the editor switches). Write: save(), the same path as the modal's own route, so the values are cleaned, the
	 * switches go to their option and the font list stays as installed. The settings route needs manage_options; a user
	 * without it uses the modal's own Save (snn/v1/global-styles).
	 */
	public static function register_setting() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		register_setting(
			'snn',
			self::OPTION,
			array(
				'type'         => 'object',
				'label'        => __( 'Global styles', 'snn' ),
				'description'  => __( 'Colors, variables, fonts and block defaults of the SNN Block theme.', 'snn' ),
				'default'      => array(),
				'show_in_rest' => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
				),
			)
		);
	}

	public static function rest_get_setting( $result, $name, $args ) {
		return self::OPTION === $name ? self::get_values() : $result;
	}

	public static function rest_update_setting( $result, $name, $value, $args ) {
		if ( self::OPTION !== $name ) {
			return $result;
		}
		if ( ! self::can_edit() ) {
			return false;
		}
		self::save( is_array( $value ) ? $value : array() );
		return true;
	}

	public static function can_edit() {
		return current_user_can( 'edit_theme_options' );
	}

	/* ------------------------------------------------------------------
	 * Values
	 * ---------------------------------------------------------------- */

	/** The defaults: black and white only. Every key here is a key of the stored values. */
	public static function defaults() {
		return array(
			// A colour's name is its variable name (--black). There is no separate label.
			'colors'     => array(
				array( 'slug' => 'black', 'color' => '#000000' ),
				array( 'slug' => 'white', 'color' => '#ffffff' ),
			),
			// Dark mode: off, auto (follows the visitor's device) or button (light until the visitor switches).
			'dark_mode'  => 'off',
			'fonts'      => array(),
			// Variables: any name and any CSS value, in categories. A fluid variable is a clamp between two
			// viewport widths (its settings in px). The starter set is an example and can be deleted.
			'categories' => array( 'Sizes' ),
			'variables'  => array(
				array( 'name' => 'size-10', 'value' => '0.5rem', 'category' => 'Sizes' ),
				array( 'name' => 'size-20', 'value' => '0.875rem', 'category' => 'Sizes' ),
				array( 'name' => 'size-30', 'value' => '1rem', 'category' => 'Sizes' ),
				array( 'name' => 'size-40', 'value' => '1.5rem', 'category' => 'Sizes' ),
				array( 'name' => 'size-50', 'value' => '2.25rem', 'category' => 'Sizes' ),
				array( 'name' => 'size-60', 'value' => '3rem', 'category' => 'Sizes' ),
				array( 'name' => 'size-70', 'value' => '4rem', 'category' => 'Sizes' ),
			),
			'typography' => array(
				'headings' => array(
					'h1' => '2.5rem',
					'h2' => '2rem',
					'h3' => '1.5rem',
					'h4' => '1.25rem',
					'h5' => '1.125rem',
					'h6' => '1rem',
				),
			),
			// Fluid sizes: a clamp between two viewport widths, keyed by path (see fluid_css()).
			'fluid'      => array(),
			// The widths of the Tablet and Mobile views of every block, in px (see breakpoints_from()).
			'breakpoints' => array( 'tablet' => 991, 'mobile' => 478 ),
			'blocks'     => SNN_Block_Defaults::defaults(),
			// Conditional styles: more styles with the places they apply to (style-sets.php).
			'sets'       => array(),
			'editor'     => SNN_Block_Editor_Settings::defaults(),
		);
	}

	/** Heading and button weights. */
	public static function weights() {
		return array( '100', '200', '300', '400', '500', '600', '700', '800', '900' );
	}

	/** The stored values, sanitised. Fonts come from the stored list. */
	public static function get_values() {
		$stored = get_option( self::OPTION, array() );
		$values = self::sanitize( is_array( $stored ) ? $stored : array(), true );
		// The editor switches live in the block editor option, shared with the settings page.
		$values['editor'] = SNN_Block_Editor_Settings::values();
		return $values;
	}

	/**
	 * Sanitise a whole set of values. Missing or invalid parts fall back to the defaults.
	 *
	 * @param bool $fonts_from_input Take the fonts from $input. Otherwise they are the stored
	 *                               fonts, so a palette save cannot change the font list.
	 */
	public static function sanitize( $input, $fonts_from_input = false ) {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();

		// Colours: the palette. A slug is kept when given (so block references survive a rename),
		// otherwise it comes from the name. Slugs stay unique.
		$colors = array();
		foreach ( is_array( $input['colors'] ?? null ) ? $input['colors'] : array() as $item ) {
			if ( count( $colors ) >= self::MAX_COLORS || ! is_array( $item ) ) {
				continue;
			}
			$hex  = self::hex( $item['color'] ?? '' );
			// The variable name is the slug. An old "name" field is read only when there is no slug.
			$slug = sanitize_title( (string) ( $item['slug'] ?? ( $item['name'] ?? '' ) ) );
			if ( null === $hex || '' === $slug ) {
				continue;
			}
			$unique = $slug;
			$n      = 2;
			while ( in_array( $unique, array_column( $colors, 'slug' ), true ) ) {
				$unique = $slug . '-' . $n;
				$n++;
			}
			$colour = array( 'slug' => $unique, 'color' => $hex );
			$dark   = self::hex( $item['dark'] ?? '' );
			if ( null !== $dark ) {
				$colour['dark'] = $dark;
			}
			if ( rest_sanitize_boolean( $item['shades'] ?? false ) ) {
				$colour['shades'] = true;
			}
			$colors[] = $colour;
		}
		if ( ! $colors ) {
			$colors = $d['colors'];
		}

		// Fonts: the installed Google Fonts (see the font routes).
		$fonts = self::clean_fonts( $fonts_from_input ? ( $input['fonts'] ?? array() ) : self::stored_fonts() );

		// Typography sizes and heading sizes.
		$t          = is_array( $input['typography'] ?? null ) ? $input['typography'] : array();
		$typography = array(
			'headings' => self::lengths( $t['headings'] ?? null, $d['typography']['headings'] ),
		);


		// Fluid sizes: a clamp between two viewport widths, for a size variable or a heading. The value
		// is written from these settings below, so the two cannot disagree (a stored clamp is read back
		// through them, since a clamp is not a plain length).
		$fluid = array();
		foreach ( is_array( $input['fluid'] ?? null ) ? $input['fluid'] : array() as $path => $f ) {
			$settings = self::fluid_settings( $f );
			if ( is_string( $path ) && preg_match( self::FLUID_PATH_RE, $path ) && null !== $settings ) {
				$fluid[ $path ] = $settings;
			}
		}

		// Variables and their categories. Old values (a sizes map and fluid settings under sizes.*) are read
		// once into the category "Sizes". A missing list is the starter set; an empty list stays empty.
		$vars = self::sanitize_variables( $input, $d, array_column( $colors, 'slug' ) );
		$sizes = array();
		foreach ( $vars['variables'] as $var ) {
			$sizes[ $var['name'] ] = $var['value'];
		}

		// Palette colors removed by this save: values that point to them (the slug or var(--slug)) go too, in the block
		// defaults and in the conditional styles. Without this a removed "black" would live on as #000000.
		$gone = array_diff( self::colour_slugs( self::stored_colors() ), self::colour_slugs( $colors ) );
		if ( $gone ) {
			foreach ( array( 'blocks', 'sets' ) as $part ) {
				if ( isset( $input[ $part ] ) && is_array( $input[ $part ] ) ) {
					$input[ $part ] = self::drop_colours( $input[ $part ], $gone );
				}
			}
		}

		// Block defaults, against the choices above.
		$refs   = array(
			'colors'  => self::colour_slugs( $colors ),
			'fonts'   => array_merge( array( 'system' ), array_column( $fonts, 'slug' ) ),
			'sizes'   => array_keys( $sizes ),
			'weights' => self::weights(),
		);
		$breakpoints  = self::breakpoints_from( $input['breakpoints'] ?? null );
			$views        = array_keys( self::views( $breakpoints ) );
			$seed_missing = ! ( isset( $input['blocks'] ) && is_array( $input['blocks'] ) );
			$blocks       = SNN_Block_Defaults::sanitize( $input['blocks'] ?? array(), $refs, $views, $seed_missing );

		// A heading size can be a variable too; one that is gone falls back to the default size.
		foreach ( $typography['headings'] as $tag => $size ) {
			$raw = $t['headings'][ $tag ] ?? '';
			$typography['headings'][ $tag ] = SNN_Block_Defaults::clean_value( 'length', is_scalar( $raw ) ? $raw : '', '', $refs ) ?: $d['typography']['headings'][ $tag ];
		}

		$out = array(
			'colors'     => $colors,
			'dark_mode'  => in_array( $input['dark_mode'] ?? '', array( 'auto', 'button' ), true ) ? $input['dark_mode'] : 'off',
			'fonts'      => $fonts,
			'categories' => $vars['categories'],
			'variables'  => $vars['variables'],
			// Every variable's name and CSS value (read by the block defaults and the editor's picker).
			'sizes'      => $sizes,
			'typography' => $typography,
			'fluid'      => array(),
			'breakpoints' => $breakpoints,
			'blocks'     => $blocks,
			'sets'       => SNN_Style_Sets::sanitize( $input['sets'] ?? array(), $refs, $views ),
		);
		// A fluid setting is kept only when its size exists, and its value becomes the clamp.
		foreach ( $fluid as $path => $settings ) {
			$parts = explode( '.', $path );
			// "typography.headings.h1": a heading size.
			if ( 3 === count( $parts ) && isset( $out[ $parts[0] ][ $parts[1] ][ $parts[2] ] ) ) {
				$out[ $parts[0] ][ $parts[1] ][ $parts[2] ] = self::fluid_css( $settings );
				$out['fluid'][ $path ]                      = $settings;
			}
		}
		return $out;
	}

	/**
	 * Sanitise the variables and categories.
	 *
	 * A name is any valid custom property name (letters, digits, _ and -, written without the leading --).
	 * No prefix or suffix is added. A name taken by a colour or by an earlier variable is dropped. A value
	 * is any CSS value without the characters that could end a rule or a style element. A fluid variable
	 * keeps its four settings and its value is the clamp written from them.
	 *
	 * @return array{categories: string[], variables: array[]}
	 */
	/** The palette as stored now (before this save), for the colors a save removes. */
	private static function stored_colors() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) && is_array( $stored['colors'] ?? null ) ? $stored['colors'] : array();
	}

	/** The keys of the color fields (text, background, hover, focus ring ...): only these can name a palette color. */
	private static function colour_keys() {
		static $keys = null;
		if ( null === $keys ) {
			$keys = array_keys( array_filter( SNN_Block_Defaults::fields(), function ( $f ) {
				return 'color' === ( $f['type'] ?? '' );
			} ) );
		}
		return $keys;
	}

	/** $values without the color fields that name one of the $gone palette slugs (as the slug or as var(--slug)). */
	private static function drop_colours( array $values, array $gone ) {
		foreach ( $values as $k => $v ) {
			if ( is_array( $v ) ) {
				$values[ $k ] = self::drop_colours( $v, $gone );
			} elseif ( is_string( $v ) && in_array( $k, self::colour_keys(), true ) ) {
				$name = preg_match( '/^var\(\s*--([A-Za-z0-9_-]+)\s*\)$/', trim( $v ), $m ) ? $m[1] : trim( $v );
				if ( in_array( $name, $gone, true ) ) {
					unset( $values[ $k ] );
				}
			}
		}
		return $values;
	}

	public static function sanitize_variables( array $input, array $d, array $color_names ) {
		$raw_vars = null;
		if ( isset( $input['variables'] ) && is_array( $input['variables'] ) ) {
			$raw_vars = array_values( $input['variables'] );
			$raw_cats = is_array( $input['categories'] ?? null ) ? $input['categories'] : array();
		} elseif ( isset( $input['sizes'] ) && is_array( $input['sizes'] ) && $input['sizes'] ) {
			// Values from before variables: one category, with the fluid settings that belonged to them.
			$raw_vars = array();
			$old      = is_array( $input['fluid'] ?? null ) ? $input['fluid'] : array();
			foreach ( $input['sizes'] as $name => $value ) {
				$raw_vars[] = array(
					'name'     => (string) $name,
					'value'    => is_scalar( $value ) ? (string) $value : '',
					'category' => 'Sizes',
					'fluid'    => $old[ 'sizes.' . $name ] ?? null,
				);
			}
			$raw_cats = array( 'Sizes' );
		}
		if ( null === $raw_vars ) {
			return array( 'categories' => $d['categories'], 'variables' => $d['variables'] );
		}

		$categories = array();
		foreach ( $raw_cats as $cat ) {
			$cat = self::category_name( $cat );
			if ( '' !== $cat && ! in_array( $cat, $categories, true ) && count( $categories ) < self::MAX_CATEGORIES ) {
				$categories[] = $cat;
			}
		}

		$variables = array();
		$taken     = array_flip( $color_names );
		foreach ( $raw_vars as $item ) {
			if ( count( $variables ) >= self::MAX_VARIABLES || ! is_array( $item ) ) {
				continue;
			}
			$name = self::variable_name( $item['name'] ?? '' );
			if ( '' === $name || isset( $taken[ $name ] ) ) {
				continue;
			}
			$fluid = self::fluid_settings( $item['fluid'] ?? null );
			$value = null !== $fluid ? self::fluid_css( $fluid ) : self::css_value( $item['value'] ?? '' );
			if ( '' === $value ) {
				continue;
			}
			$category = self::category_name( $item['category'] ?? '' );
			if ( '' !== $category && ! in_array( $category, $categories, true ) ) {
				if ( count( $categories ) < self::MAX_CATEGORIES ) {
					$categories[] = $category;
				} else {
					$category = '';
				}
			}
			$var = array( 'name' => $name, 'value' => $value, 'category' => $category );
			if ( null !== $fluid ) {
				$var['fluid'] = $fluid;
			}
			$variables[]    = $var;
			$taken[ $name ] = true;
		}
		return array( 'categories' => $categories, 'variables' => $variables );
	}

	/** A variable name as stored: no leading --, only the characters a custom property name may use here. '' when invalid. */
	public static function variable_name( $raw ) {
		$name = preg_replace( '/^--/', '', trim( (string) $raw ) );
		return preg_match( self::VAR_NAME_RE, $name ) ? $name : '';
	}

	/** A category name: plain text, 40 characters at most. */
	private static function category_name( $raw ) {
		return is_scalar( $raw ) ? mb_substr( trim( sanitize_text_field( (string) $raw ) ), 0, 40 ) : '';
	}

	/**
	 * A CSS value for a variable: any value (a length, a colour, a shadow, a gradient, a font stack, var()),
	 * 400 characters at most, without ; { } < > \\ or comments, so it cannot end the declaration, the rule
	 * or the style element. Brackets must balance.
	 */
	public static function css_value( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$value = trim( preg_replace( '/\s+/', ' ', (string) $raw ) );
		if ( '' === $value || strlen( $value ) > 400 || preg_match( '#[;{}<>\\\\]|/\*|\*/#', $value ) ) {
			return '';
		}
		if ( substr_count( $value, '(' ) !== substr_count( $value, ')' ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * The widths of the Tablet and Mobile views, in px: whole numbers, Tablet from 320 to 1920 and Mobile from 200 up to one
	 * less than Tablet (a Mobile at or above Tablet would overlap it). A value outside its range is the default.
	 */
	public static function breakpoints_from( $value ) {
		$value  = is_array( $value ) ? $value : array();
		$tablet = self::whole( $value['tablet'] ?? null, 320, 1920, 991 );
		$mobile = self::whole( $value['mobile'] ?? null, 200, 1919, 478 );
		if ( $mobile >= $tablet ) {
			$mobile = $tablet - 1;
		}
		$out   = array(
			'tablet' => $tablet,
			'mobile' => $mobile,
		);
		// The site's own breakpoints: a name and a width no other view has. The id stays when the name or the width changes.
		$extra = array();
		foreach ( is_array( $value['extra'] ?? null ) ? $value['extra'] : array() as $item ) {
			$id    = is_array( $item ) ? (string) ( $item['id'] ?? '' ) : '';
			$width = is_array( $item ) ? self::whole( $item['width'] ?? null, 200, 2560, 0 ) : 0;
			$taken = array_merge( array( $tablet, $mobile ), array_column( $extra, 'width' ) );
			if ( count( $extra ) >= self::MAX_VIEWS || ! preg_match( '/^bp-[a-z0-9]{2,16}$/', $id ) || ! $width || in_array( $width, $taken, true ) || in_array( $id, array_column( $extra, 'id' ), true ) ) {
				continue;
			}
			$name    = self::category_name( $item['name'] ?? '' );
			$extra[] = array( 'id' => $id, 'name' => '' !== $name ? $name : $width . 'px', 'width' => $width );
		}
		if ( $extra ) {
			$out['extra'] = $extra;
		}
		return $out;
	}

	/**
	 * Every view as id => width in px, widest first: Tablet, Mobile and the breakpoints the site added. A value set on a view
	 * applies up to its width, so each view lies over the wider ones.
	 */
	public static function views( $breakpoints = null ) {
		$b   = null === $breakpoints ? self::breakpoints() : $breakpoints;
		$out = array( 'tablet' => $b['tablet'], 'mobile' => $b['mobile'] );
		foreach ( $b['extra'] ?? array() as $view ) {
			$out[ $view['id'] ] = $view['width'];
		}
		arsort( $out );
		return $out;
	}

	/** The name of every view, by id. */
	public static function view_names( $breakpoints = null ) {
		$b   = null === $breakpoints ? self::breakpoints() : $breakpoints;
		$out = array( 'tablet' => __( 'Tablet', 'snn' ), 'mobile' => __( 'Mobile', 'snn' ) );
		foreach ( $b['extra'] ?? array() as $view ) {
			$out[ $view['id'] ] = $view['name'];
		}
		return $out;
	}

	/** The breakpoints as they are stored, sanitised (the widths the front end and the editor use). */
	public static function breakpoints() {
		$stored = get_option( self::OPTION, array() );
		return self::breakpoints_from( is_array( $stored ) ? ( $stored['breakpoints'] ?? null ) : null );
	}

	/** A whole number from min to max, or the default when the value is not one of those. */
	private static function whole( $value, $min, $max, $default ) {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}
		$x = (int) round( (float) $value );
		return ( $x >= $min && $x <= $max ) ? $x : $default;
	}

	public static function hex( $value ) {
		$value = strtolower( trim( (string) $value ) );
		return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value ) ? $value : null;
	}

	/** A CSS length with a unit, or 0. Returns $default when the value is not one. */
	public static function length( $value, $default ) {
		$value = strtolower( trim( (string) $value ) );
		return preg_match( self::LENGTH_RE, $value ) ? $value : $default;
	}

	/** A map of lengths: each key of $defaults, with its own fallback. */
	private static function lengths( $value, $defaults ) {
		$value = is_array( $value ) ? $value : array();
		$out   = array();
		foreach ( $defaults as $key => $default ) {
			$out[ $key ] = self::length( $value[ $key ] ?? null, $default );
		}
		return $out;
	}

	/** A number between $min and $max, without trailing zeros. */
	public static function number( $value, $min, $max ) {
		$x = is_numeric( $value ) ? (float) $value : $min;
		$x = min( max( $x, $min ), $max );
		return rtrim( rtrim( sprintf( '%.2f', $x ), '0' ), '.' );
	}

	/* ------------------------------------------------------------------
	 * Fonts: the stored list, and the install and remove steps
	 * ---------------------------------------------------------------- */

	private static function stored_fonts() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) && isset( $stored['fonts'] ) && is_array( $stored['fonts'] ) ? $stored['fonts'] : array();
	}

	/** Font files live in WordPress's font directory. Only files under it are accepted, and the theme's own (preview of the setup). */
	private static function font_dirs() {
		$dir = wp_get_font_dir();
		return array(
			'url'  => trailingslashit( $dir['url'] ),
			'path' => trailingslashit( $dir['path'] ),
		);
	}

	private static function clean_fonts( $fonts ) {
		$out   = array();
		$slugs = array();
		$dirs  = self::font_dirs();
		foreach ( is_array( $fonts ) ? $fonts : array() as $font ) {
			if ( count( $out ) >= self::MAX_FONTS || ! is_array( $font ) ) {
				continue;
			}
			$name = trim( preg_replace( '/\s+/', ' ', (string) ( $font['name'] ?? '' ) ) );
			$slug = sanitize_title( $name );
			if ( ! preg_match( self::FAMILY_RE, $name ) || '' === $slug || in_array( $slug, $slugs, true ) ) {
				continue;
			}
			$faces = array();
			foreach ( is_array( $font['faces'] ?? null ) ? $font['faces'] : array() as $face ) {
				if ( ! is_array( $face ) ) {
					continue;
				}
				$weight = (string) ( $face['weight'] ?? '' );
				$src    = (string) ( $face['src'] ?? '' );
				$range  = (string) ( $face['unicode_range'] ?? '' );
				if ( ! preg_match( self::WEIGHT_RE, $weight ) || ( 0 !== strpos( $src, $dirs['url'] ) && 0 !== strpos( $src, SNN_Design_Kit::fonts_url() ) ) || ! preg_match( '/^[A-Za-z0-9._\-\/:%]+$/', $src ) ) {
					continue;
				}
				$format = (string) ( $face['format'] ?? '' );
				if ( ! in_array( $format, self::FORMATS, true ) ) {
					$format = self::format_from_src( $src );
				}
				$faces[] = array(
					'weight'        => $weight,
					'style'         => 'italic' === ( $face['style'] ?? '' ) ? 'italic' : 'normal',
					'subset'        => sanitize_key( (string) ( $face['subset'] ?? '' ) ),
					'src'           => $src,
					'format'        => $format,
					'unicode_range' => preg_match( '/^U\+[0-9A-Fa-f?]+(-[0-9A-Fa-f?]+)?(,\s*U\+[0-9A-Fa-f?]+(-[0-9A-Fa-f?]+)?)*$/', $range ) ? $range : '',
				);
			}
			if ( ! $faces ) {
				continue;
			}
			$out[]   = array( 'name' => $name, 'slug' => $slug, 'faces' => $faces );
			$slugs[] = $slug;
		}
		return $out;
	}

	/** Save a sanitised set of values and clear the theme.json caches. */
	private static function write( array $values ) {
		update_option( self::OPTION, $values, true );
		WP_Theme_JSON_Resolver::clean_cached_data();
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache(); // Also drops the cached global stylesheet (a persistent object cache keeps it otherwise).
		}
	}

	/** Save the values sent by the modal. Returns the saved values. */
	public static function save( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::sanitize( $input );
		self::write( $clean );
		if ( is_array( $input['editor'] ?? null ) ) {
			SNN_Block_Editor_Settings::save( $input['editor'] );
		}
		$clean['editor'] = SNN_Block_Editor_Settings::values();
		return $clean;
	}

	/** The root font size: the base size of the site, set on the html element too (rem units follow it). */
	public static function root_size( $post_id = 0 ) {
		// A page's own base size wins, as on the front end (page-styles.php front_styles() prints html{font-size}).
		if ( $post_id > 0 ) {
			$page = SNN_Page_Styles::get( (int) $post_id );
			if ( ! empty( $page['base_size'] ) ) {
				return (string) $page['base_size'];
			}
		}
		$values = SNN_Style_Sets::resolve( self::get_values(), SNN_Style_Sets::for_post( (int) $post_id ) );
		return (string) ( $values['blocks']['site']['base_size'] ?? '' );
	}



	/** Delete font files that neither the design of now nor a version of the design history names. */
	public static function delete_unused_font_files( array $urls ) {
		$used = SNN_Design_History::kept_fonts();
		foreach ( self::stored_fonts() as $font ) {
			$used = array_merge( $used, array_column( (array) ( $font['faces'] ?? array() ), 'src' ) );
		}
		self::delete_font_files( array_diff( $urls, $used ) );
	}

	/** Fonts of an earlier version, without the faces whose file is gone. Returns array( fonts, names of fonts that lost a face ). */
	public static function fonts_with_files( array $fonts ) {
		$dirs = self::font_dirs();
		$lost = array();
		foreach ( $fonts as $i => $font ) {
			$faces = array_values( array_filter( (array) ( $font['faces'] ?? array() ), function ( $face ) use ( $dirs ) {
				$src = (string) ( $face['src'] ?? '' );
				return 0 === strpos( $src, $dirs['url'] ) && file_exists( $dirs['path'] . substr( $src, strlen( $dirs['url'] ) ) );
			} ) );
			if ( count( $faces ) < count( (array) ( $font['faces'] ?? array() ) ) ) {
				$lost[] = (string) ( $font['name'] ?? '' );
			}
			$fonts[ $i ]['faces'] = $faces;
		}
		return array( array_values( array_filter( $fonts, function ( $font ) {
			return ! empty( $font['faces'] );
		} ) ), $lost );
	}

	/** Writes a cleaned set of values with its fonts: only for the design history. */
	public static function restore( array $values ) {
		self::write( $values );
	}

	/** Delete font files that are under the font directory. */
	private static function delete_font_files( array $urls ) {
		$dirs = self::font_dirs();
		foreach ( $urls as $url ) {
			if ( 0 === strpos( (string) $url, $dirs['url'] ) ) {
				wp_delete_file( $dirs['path'] . substr( (string) $url, strlen( $dirs['url'] ) ) );
			}
		}
	}

	/**
	 * Download a Google Font to this site and add it to the list.
	 *
	 * @param string   $family  Family name as on Google Fonts.
	 * @param string[] $weights 100 to 900.
	 * @param string[] $subsets Google Fonts subsets.
	 * @param string[] $styles  normal and/or italic (default normal).
	 * @param bool     $merge   When the family is installed already, add these faces to it instead of failing.
	 * @return array|WP_Error The saved values.
	 */
	public static function install_font( $family, $weights, $subsets, $styles = array( 'normal' ), $merge = false ) {
		$family = trim( preg_replace( '/\s+/', ' ', (string) $family ) );
		if ( ! preg_match( self::FAMILY_RE, $family ) ) {
			return new WP_Error( 'snn_font_name', __( 'Use the family name as on Google Fonts, with letters, digits and spaces only, for example Inter or Playfair Display.', 'snn' ), array( 'status' => 400 ) );
		}
		$check = self::can_install( $family, $merge );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$weights = array_values( array_unique( array_filter( array_map( function ( $w ) {
			return preg_match( '/^[1-9]00$/', (string) $w ) ? (string) $w : null;
		}, (array) $weights ) ) ) );
		sort( $weights );
		if ( ! $weights ) {
			return new WP_Error( 'snn_font_weights', __( 'Choose at least one weight.', 'snn' ), array( 'status' => 400 ) );
		}
		$subsets = array_values( array_intersect( (array) $subsets, self::SUBSETS ) );
		if ( ! $subsets ) {
			$subsets = array( 'latin' );
		}
		$styles = array_values( array_intersect( array( 'normal', 'italic' ), (array) $styles ) );
		if ( ! $styles ) {
			$styles = array( 'normal' );
		}

		// Google Fonts sometimes answers with no faces for a moment. One retry after a second.
		for ( $try = 0; $try < 2; $try++ ) {
			$faces = snn_font_google_faces( $family, $weights, $styles, $subsets );
			$empty = is_wp_error( $faces ) ? 'google_fonts_empty' === $faces->get_error_code() : ! $faces;
			if ( ! $empty ) {
				break;
			}
			if ( 0 === $try ) {
				sleep( 1 );
			}
		}
		if ( is_wp_error( $faces ) ) {
			return $faces;
		}
		if ( ! $faces ) {
			return new WP_Error( 'snn_font_none', __( 'Google Fonts has no files for these weights and subsets.', 'snn' ), array( 'status' => 404 ) );
		}

		$prepared = array();
		foreach ( $faces as $face ) {
			$bytes = snn_font_download( $face['url'] );
			if ( is_wp_error( $bytes ) ) {
				return $bytes;
			}
			$prepared[] = array(
				'bytes'         => $bytes,
				'weight'        => $face['weight'],
				'style'         => $face['style'],
				'subset'        => $face['subset'],
				'unicode_range' => $face['unicode_range'],
			);
		}
		return self::install_font_files( $family, $prepared, $merge );
	}

	/**
	 * Install font files that are already in memory (from Google, an https URL or base64) and add them to the list. The
	 * one write path for fonts: the modal's route, the MCP abilities and the VPS tools all end here.
	 *
	 * @param string $family Family name.
	 * @param array  $faces  List of { bytes, weight, style, unicode_range, subset? }.
	 * @param bool   $merge  Add to an installed family (a face with the same weight, style and range is replaced).
	 * @return array|WP_Error The saved values.
	 */
	public static function install_font_files( $family, array $faces, $merge = false ) {
		$family = trim( preg_replace( '/\s+/', ' ', (string) $family ) );
		if ( ! preg_match( self::FAMILY_RE, $family ) ) {
			return new WP_Error( 'snn_font_name', __( 'A family name uses letters, digits and spaces only, and starts with a letter.', 'snn' ), array( 'status' => 400 ) );
		}
		$check = self::can_install( $family, $merge );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$slug    = sanitize_title( $family );
		$stored  = array();
		$written = array();
		foreach ( $faces as $i => $face ) {
			$weight = (string) ( $face['weight'] ?? '400' );
			$style  = 'italic' === ( $face['style'] ?? '' ) ? 'italic' : 'normal';
			if ( ! preg_match( self::WEIGHT_RE, $weight ) ) {
				self::delete_font_files( $written );
				return new WP_Error( 'snn_font_weights', sprintf( 'Weight "%s" is not a number from 100 to 900 in steps of 100.', $weight ), array( 'status' => 400 ) );
			}
			$bytes = snn_font_check_bytes( $face['bytes'] ?? '' );
			if ( is_wp_error( $bytes ) ) {
				self::delete_font_files( $written );
				return $bytes;
			}
			$subset = sanitize_key( (string) ( $face['subset'] ?? '' ) );
			$label  = '' !== $subset ? $subset : 'f' . ( $i + 1 );
			$url    = snn_font_store( $bytes, $slug . '-' . str_replace( ' ', '-', $weight ) . ( 'italic' === $style ? '-italic' : '' ) . '-' . $label . '.' . snn_font_extension( $bytes ) );
			if ( is_wp_error( $url ) ) {
				self::delete_font_files( $written );
				return $url;
			}
			$written[] = $url;
			$stored[]  = array(
				'weight'        => $weight,
				'style'         => $style,
				'subset'        => $subset,
				'src'           => $url,
				'format'        => snn_font_format( $bytes ),
				'unicode_range' => (string) ( $face['unicode_range'] ?? '' ),
			);
		}
		if ( ! $stored ) {
			return new WP_Error( 'snn_font_none', __( 'No font files to install.', 'snn' ), array( 'status' => 400 ) );
		}
		$result = self::add_font( $family, $stored );
		if ( is_wp_error( $result ) ) {
			self::delete_font_files( $written );
		}
		return $result;
	}

	/**
	 * Add faces whose files are already in the font directory to the list. An installed family keeps its other faces; a
	 * face with the same weight, style and range is replaced (its old file goes when no version of the history names it).
	 *
	 * @param array $faces List of { weight, style, subset, src, format, unicode_range }.
	 * @return array|WP_Error The saved values.
	 */
	public static function add_font( $family, array $faces ) {
		$family = trim( preg_replace( '/\s+/', ' ', (string) $family ) );
		$slug   = sanitize_title( $family );
		$values = self::get_values();
		$key    = function ( $face ) {
			return ( $face['weight'] ?? '' ) . '|' . ( $face['style'] ?? 'normal' ) . '|' . ( $face['unicode_range'] ?? '' );
		};
		$merged   = array();
		$replaced = array();
		$index    = null;
		foreach ( $values['fonts'] as $i => $font ) {
			if ( $font['slug'] === $slug ) {
				$index = $i;
				foreach ( $font['faces'] as $face ) {
					$merged[ $key( $face ) ] = $face;
				}
			}
		}
		foreach ( $faces as $face ) {
			$k = $key( $face );
			if ( isset( $merged[ $k ] ) && $merged[ $k ]['src'] !== $face['src'] ) {
				$replaced[] = $merged[ $k ]['src'];
			}
			$merged[ $k ] = $face;
		}
		$entry = array( 'name' => null === $index ? $family : $values['fonts'][ $index ]['name'], 'slug' => $slug, 'faces' => array_values( $merged ) );
		if ( null === $index ) {
			$values['fonts'][] = $entry;
		} else {
			$values['fonts'][ $index ] = $entry;
		}
		$clean = self::sanitize( $values, true );
		$saved = null;
		foreach ( $clean['fonts'] as $font ) {
			if ( $font['slug'] === $slug ) {
				$saved = $font;
			}
		}
		if ( null === $saved || count( $saved['faces'] ) < count( $entry['faces'] ) ) {
			return new WP_Error( 'snn_font_invalid', __( 'The font files could not be saved.', 'snn' ), array( 'status' => 500 ) );
		}
		self::write( $clean );
		SNN_Design_History::record(); // The version before this keeps the old files.
		self::delete_unused_font_files( $replaced );
		return $clean;
	}

	/** Whether a family can be installed: new and under the limit, or installed already and $merge is on. */
	private static function can_install( $family, $merge ) {
		$slug   = sanitize_title( $family );
		$values = self::get_values();
		if ( in_array( $slug, array_column( $values['fonts'], 'slug' ), true ) ) {
			return $merge ? true : new WP_Error( 'snn_font_exists', __( 'This font is already installed.', 'snn' ), array( 'status' => 409 ) );
		}
		if ( count( $values['fonts'] ) >= self::MAX_FONTS ) {
			return new WP_Error( 'snn_font_limit', __( 'Remove a font before adding another.', 'snn' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Change some of the values and save them: objects merge key by key, lists and plain values replace. The fonts are
	 * not changed here (use install_font(), add_font(), remove_font()), so their files always match the list.
	 *
	 * @return array The saved values.
	 */
	public static function patch( array $partial ) {
		unset( $partial['fonts'], $partial['sizes'] );
		$values = self::merge( self::get_values(), $partial );
		// A heading sent as a plain size stops being fluid, unless its fluid settings are sent too; otherwise the stored
		// clamp would win over the new size.
		foreach ( array_keys( (array) ( $partial['typography']['headings'] ?? array() ) ) as $tag ) {
			$path = 'typography.headings.' . $tag;
			if ( ! isset( $partial['fluid'][ $path ] ) ) {
				unset( $values['fluid'][ $path ] );
			}
		}
		return self::save( $values );
	}

	/** Objects merge key by key; lists (and anything else) replace. */
	public static function merge( array $current, array $patch ) {
		foreach ( $patch as $key => $value ) {
			if ( is_array( $value ) && isset( $current[ $key ] ) && is_array( $current[ $key ] ) && ! array_is_list( $value ) && ! array_is_list( $current[ $key ] ) ) {
				$current[ $key ] = self::merge( $current[ $key ], $value );
			} else {
				$current[ $key ] = $value;
			}
		}
		return $current;
	}

	/** Remove a font from the list. Its files go when no version of the design history names them. Block defaults that used it fall back. */
	public static function remove_font( $slug ) {
		$values = self::get_values();
		$found  = null;
		$keep   = array();
		foreach ( $values['fonts'] as $font ) {
			if ( $font['slug'] === $slug ) {
				$found = $font;
			} else {
				$keep[] = $font;
			}
		}
		if ( null === $found ) {
			return new WP_Error( 'snn_font_missing', __( 'No installed font has that name.', 'snn' ), array( 'status' => 404 ) );
		}
		$values['fonts'] = $keep;
		$clean           = self::sanitize( $values, true );
		self::write( $clean );
		SNN_Design_History::record(); // The version before this keeps the files, so it can be put back.
		self::delete_unused_font_files( array_column( $found['faces'], 'src' ) );
		return $clean;
	}

	/* ------------------------------------------------------------------
	 * Our stylesheet (no theme.json: see includes/features/clean-slate.php)
	 * ---------------------------------------------------------------- */

	/** The CSS selector of each block-default target. :where() keeps it at zero specificity, so a block's own style always wins. */
	public static function target_selector( $key, $target ) {
		$map = array(
			'styles'           => 'body',
			'elements.link'    => ':where(a)',
			'elements.heading' => ':where(h1,h2,h3,h4,h5,h6)',
			'elements.h1'      => ':where(h1)',
			'elements.h2'      => ':where(h2)',
			'elements.h3'      => ':where(h3)',
			'elements.h4'      => ':where(h4)',
			'elements.h5'      => ':where(h5)',
			'elements.h6'      => ':where(h6)',
			'blocks.core/paragraph' => ':where(p)',
			'blocks.core/list'      => ':where(ul,ol)',
			'blocks.core/quote'     => ':where(blockquote)',
			'blocks.core/button'    => ':where(.wp-block-button__link)',
			'blocks.core/group'     => ':where(.wp-block-group)',
		);
		if ( isset( $map[ $target ] ) ) {
			return $map[ $target ];
		}
		if ( 'snn/container' === $key ) {
			return self::CONTAINER;
		}
		if ( 0 === strpos( $key, 'snn/' ) ) {
			return ':where(.wp-block-snn-' . sanitize_html_class( substr( $key, 4 ) ) . ')';
		}
		return '';
	}

	/** Every Container but those of an imported HTML design (snn-plain), whose own CSS lays them out. */
	const CONTAINER = ':where(.wp-block-snn-container:not(.snn-plain))';

	/**
	 * A width or height set on a block is its whole size: padding and border are inside it, so a full-width block with
	 * padding never sticks out of a phone's screen. A word longer than its line breaks (German and Turkish have many).
	 */
	const SIZING = ':where([class*="wp-block-snn-"]:not(.snn-plain)){box-sizing:border-box}:where(.wp-block-snn-text,.wp-block-snn-button){overflow-wrap:break-word}';

	/** The CSS property of each block-default field path. */
	const FIELD_PROPERTY = array(
		'color.text'            => 'color',
		'color.background'      => 'background-color',
		'typography.fontFamily' => 'font-family',
		'typography.fontSize'   => 'font-size',
		'typography.fontWeight' => 'font-weight',
		'typography.lineHeight' => 'line-height',
		'spacing.padding'       => 'padding',
		'spacing.blockGap'      => 'gap',
		'dimensions.maxWidth'   => 'max-width',
		'border.radius'         => 'border-radius',
		// The Icon block reads these two variables (engine/style-props.php iconSize, iconColor).
		'icon.color'            => '--snn-icon-color',
		'icon.size'             => '--snn-icon-size',
		'typography.textDecoration' => 'text-decoration',
		'outline.color'         => 'outline-color',
		'outline.width'         => 'outline-width',
		'outline.offset'        => 'outline-offset',
		'typography.letterSpacing' => 'letter-spacing',
		'typography.textTransform' => 'text-transform',
	);

	/** The CSS stack of a font slug: the system stack, or the installed family with a fallback. */
	public static function font_stack( $slug, array $v ) {
		foreach ( $v['fonts'] as $font ) {
			if ( $font['slug'] === $slug ) {
				return '"' . $font['name'] . '", sans-serif';
			}
		}
		return SNN_Block_Defaults::SYSTEM_FONT;
	}

	/**
	 * The variables as CSS custom properties: --size-20, --black, --font-inter. No WordPress prefix.
	 */
	public static function variables_css( array $v ) {
		$declarations = array( '--font-system:' . SNN_Block_Defaults::SYSTEM_FONT );
		foreach ( $v['fonts'] as $font ) {
			$declarations[] = '--font-' . $font['slug'] . ':' . self::font_stack( $font['slug'], $v );
		}
		foreach ( $v['colors'] as $c ) {
			$declarations[] = '--' . $c['slug'] . ':' . $c['color'];
			foreach ( self::shades( $c ) as $step => $hex ) {
				$declarations[] = '--' . $c['slug'] . '-' . $step . ':' . $hex;
			}
		}
		foreach ( $v['variables'] as $var ) {
			$declarations[] = '--' . $var['name'] . ':' . $var['value'];
		}
		return ':root{' . implode( ';', $declarations ) . '}';
	}

	/** The shades of a colour: step => how far it is mixed, to white below 500 and to black above. 500 is the colour itself. */
	const SHADES = array( 50 => 0.95, 100 => 0.88, 200 => 0.72, 300 => 0.52, 400 => 0.26, 500 => 0, 600 => 0.16, 700 => 0.34, 800 => 0.5, 900 => 0.65 );

	/**
	 * The shades of a palette colour as step => hex, or none when they are off. Dark: from the colour's dark value, turned
	 * round, so step 50 is again the one nearest to the page and 900 the one that stands out most.
	 */
	public static function shades( array $c, $dark = false ) {
		if ( empty( $c['shades'] ) || ( $dark && empty( $c['dark'] ) ) ) {
			return array();
		}
		$hex = ltrim( $dark ? $c['dark'] : $c['color'], '#' );
		$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
		$rgb = array_map( 'hexdec', str_split( $hex, 2 ) );
		$out = array();
		foreach ( self::SHADES as $step => $mix ) {
			$to           = ( $step < 500 ) !== (bool) $dark ? 255 : 0;
			$out[ $step ] = vsprintf( '#%02x%02x%02x', array_map( function ( $x ) use ( $mix, $to ) {
				return (int) round( $x + ( $to - $x ) * $mix );
			}, $rgb ) );
		}
		return $out;
	}

	/** Every colour name a field can hold: the palette and its shades. */
	public static function colour_slugs( array $colors ) {
		$out = array();
		foreach ( $colors as $c ) {
			$out[] = $c['slug'];
			foreach ( array_keys( self::shades( $c ) ) as $step ) {
				$out[] = $c['slug'] . '-' . $step;
			}
		}
		return $out;
	}

	/**
	 * Dark mode: the dark values of the palette, on the html element. data-snn-theme="light" or "dark" is the visitor's own
	 * choice (front/theme-mode.js) and wins over the device. color-scheme gives form fields and scroll bars, and a page
	 * without its own background, the browser's dark look. '' while dark mode is off.
	 */
	public static function dark_css( array $v ) {
		$mode = $v['dark_mode'] ?? 'off';
		if ( 'off' === $mode ) {
			return '';
		}
		$dark = array( 'color-scheme:dark' );
		foreach ( $v['colors'] as $c ) {
			if ( ! empty( $c['dark'] ) ) {
				$dark[] = '--' . $c['slug'] . ':' . $c['dark'];
				foreach ( self::shades( $c, true ) as $step => $hex ) {
					$dark[] = '--' . $c['slug'] . '-' . $step . ':' . $hex;
				}
			}
		}
		$dark = implode( ';', $dark );
		return ':root{color-scheme:light}' . ( 'auto' === $mode ? '@media (prefers-color-scheme:dark){:root:not([data-snn-theme=light]){' . $dark . '}}' : '' ) . ':root[data-snn-theme=dark]{' . $dark . '}';
	}

	/** @font-face rules of the installed fonts (files on this site). */
	public static function font_faces_css( array $v ) {
		$css = '';
		foreach ( $v['fonts'] as $font ) {
			foreach ( $font['faces'] as $face ) {
				$css .= '@font-face{font-family:"' . $font['name'] . '";font-style:' . $face['style'] . ';font-weight:' . $face['weight']
					. ';font-display:swap;src:url("' . esc_url_raw( $face['src'] ) . '") format("' . ( $face['format'] ?? 'woff2' ) . '")'
					. ( '' !== (string) $face['unicode_range'] ? ';unicode-range:' . $face['unicode_range'] : '' ) . '}';
			}
		}
		return $css;
	}

	/**
	 * The whole design stylesheet of the site: fonts, variables, the root size, the site and block
	 * defaults and the heading sizes. The same text on the front end and in the editor canvas.
	 *
	 * @param array|null $place Where it is shown (SNN_Style_Sets::current()): the conditional styles that apply there are
	 *                          laid over the default. Null: the default style alone.
	 * @param string     $force A conditional style to show whatever its conditions say.
	 */
	public static function site_css( array $v, $place = null, $force = '' ) {
		if ( null !== $place ) {
			$v = SNN_Style_Sets::resolve( $v, $place, $force );
		}
		$css  = self::font_faces_css( $v ) . self::variables_css( $v ) . self::dark_css( $v );
		$root = (string) ( $v['blocks']['site']['base_size'] ?? '' );
		if ( '' !== $root ) {
			$css .= 'html{font-size:' . $root . '}';
		}
		$css .= 'body{margin:0}' . self::SIZING;
		// A Container fills its parent and is centred; its maximum width is a Block styles value. Any value of a class or of
		// the block wins. The panel shows these as its empty fields' values (globalLayer() in editor/panel/view.js).
		$css .= self::CONTAINER . '{width:100%;margin-left:auto;margin-right:auto}';

			$entries = SNN_Block_Defaults::entries();
			$fields  = SNN_Block_Defaults::fields();
			$rules   = self::collect_block_rules( $entries, $fields, $v['blocks'] ?? array() );
			foreach ( $v['typography']['headings'] as $tag => $size ) {
				$rules[ ':where(' . $tag . ')' ][] = 'font-size:' . $size;
			}
			foreach ( $rules as $selector => $declarations ) {
				$css .= $selector . '{' . implode( ';', $declarations ) . '}';
			}
			// Per-screen block overrides: one @media block per view, sorted widest-first so narrower screens win.
			foreach ( self::views( self::breakpoints_from( $v['breakpoints'] ?? null ) ) as $view_id => $width ) {
				$view_blocks = array();
				foreach ( $entries as $key => $entry ) {
					if ( ! empty( $v['blocks'][ $key ]['responsive'][ $view_id ] ) ) {
						$view_blocks[ $key ] = $v['blocks'][ $key ]['responsive'][ $view_id ];
					}
				}
				if ( ! $view_blocks ) {
					continue;
				}
				$view_css = '';
				if ( ! empty( $view_blocks['site']['base_size'] ) ) {
					$view_css .= 'html{font-size:' . $view_blocks['site']['base_size'] . '}';
				}
				$view_rules = self::collect_block_rules( $entries, $fields, $view_blocks, $rules );
				foreach ( $view_rules as $selector => $declarations ) {
					$view_css .= $selector . '{' . implode( ';', $declarations ) . '}';
				}
				if ( '' !== $view_css ) {
					$css .= '@media (max-width:' . (int) $width . 'px){' . $view_css . '}';
				}
			}
			return $css;
		}

		/** Collect selector => declarations[] for a map of blockKey => fieldValues. */
		private static function collect_block_rules( array $entries, array $fields, array $blocks_map, array $base_rules = array() ) {
			$rules = array();
			foreach ( $entries as $key => $entry ) {
				if ( empty( $blocks_map[ $key ] ) || ! is_array( $blocks_map[ $key ] ) ) {
					continue;
				}
				$selector = self::target_selector( $key, $entry['target'] );
				if ( '' === $selector ) {
					continue;
				}
				foreach ( $entry['fields'] as $name ) {
					$value = $blocks_map[ $key ][ $name ] ?? '';
					$prop  = self::FIELD_PROPERTY[ $fields[ $name ]['path'] ] ?? '';
					if ( '' === $value || '' === $prop ) {
						continue;
					}
					switch ( $fields[ $name ]['type'] ) {
						case 'color':
							$value = SNN_Block_Defaults::color_css( $value );
							break;
						case 'font':
							$value = 'var(--font-' . $value . ')';
							break;
					}
					// A state's rule counts for nothing too, and comes after the entry's base rule (the order of its fields).
					$state = $fields[ $name ]['state'] ?? '';
					$at    = '' === $state ? $selector : substr( $selector, 0, -1 ) . $state . ')';
					// A focus ring with a colour or a width is a solid line, 2px unless a width is set (skip if base already set it).
					if ( in_array( $prop, array( 'outline-color', 'outline-width' ), true ) && ! isset( $rules[ $at ] ) && ! isset( $base_rules[ $at ] ) ) {
						$rules[ $at ] = array( 'outline-style:solid', 'outline-width:2px' );
					}
					$rules[ $at ][] = $prop . ':' . $value;
				}
			}
			return $rules;
		}

		/** The stylesheet for a page that holds the canvas without an iframe: variables and fonts as they are, every rule inside the canvas. */
		private static function canvas_only( $css ) {
			$at    = strpos( $css, 'body{margin:0}' );
			$head  = preg_replace( '/html\{font-size:[^}]*\}$/', '', substr( $css, 0, $at ) );
			$rules = preg_replace( '/html\{font-size:[^}]*\}/', '', substr( $css, $at ) );
			$rules = preg_replace( '/(^|\}|\{)body\{/', '$1:where(.editor-styles-wrapper){', $rules );
			$rules = preg_replace( '/(^|\}|\{)(:where\((?!\.editor-styles-wrapper))/', '$1:where(.editor-styles-wrapper) $2', $rules );
			$rules = preg_replace( '/@media \([^)]+\)\{\}/', '', $rules );
			return $head . $rules;
		}

	/** Prints the stylesheet once per page (front end and editor canvas). Values are checked when they are saved. */
	public static function enqueue_site_css() {
		if ( wp_style_is( 'snn-global', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'snn-global', false, array(), null );
		$v   = self::get_values();
		$css = self::site_css( $v, SNN_Style_Sets::current() );
		// Core runs this hook twice for the block editor: for the canvas iframe (with its own scripts and styles off) and
		// for the page around it. That page is WordPress's interface: it gets the rules inside a canvas only, so a dark
		// style never colours the editor's own headings, text or font size.
		if ( is_admin() && wp_should_load_block_editor_scripts_and_styles() ) {
			$css = self::canvas_only( str_replace( self::dark_css( $v ), '', $css ) ); // The admin page itself is never dark.
		}
		wp_add_inline_style( 'snn-global', $css );
		wp_enqueue_style( 'snn-global' );
	}

	/**
	 * The CSS of a fluid size: clamp(min, calc(intercept + slope * 100vw), max). The size is min at the
	 * minimum viewport and max at the maximum viewport, and it stays between min and max outside them.
	 * All numbers are px. The editor (global-styles.js) writes the same string, so both show one value.
	 */
	public static function fluid_css( array $f ) {
		$lo = min( $f['min'], $f['max'] );
		$hi = max( $f['min'], $f['max'] );
		if ( $f['maxVp'] === $f['minVp'] ) {
			return self::css_px( $f['min'] );
		}
		$slope     = ( $f['max'] - $f['min'] ) / ( $f['maxVp'] - $f['minVp'] );
		$intercept = $f['min'] - $slope * $f['minVp'];
		$vw        = $slope * 100;
		$operator  = $vw < 0 ? ' - ' : ' + ';
		return 'clamp(' . self::css_px( $lo ) . ', calc(' . self::css_px( $intercept ) . $operator . self::css_px( abs( $vw ), 'vw' ) . '), ' . self::css_px( $hi ) . ')';
	}

	/** A fluid size's four settings as numbers (px), or null when one is missing or out of range. */
	public static function fluid_settings( $f ) {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$read = function ( $value, $min, $max ) {
			return is_numeric( $value ) && (float) $value >= $min && (float) $value <= $max ? round( (float) $value, 2 ) : null;
		};
		$min   = $read( $f['min'] ?? null, 0, 1000 );
		$max   = $read( $f['max'] ?? null, 0, 1000 );
		$min_v = $read( $f['minVp'] ?? null, 1, 4000 );
		$max_v = $read( $f['maxVp'] ?? null, 1, 4000 );
		if ( null === $min || null === $max || null === $min_v || null === $max_v || $min_v === $max_v ) {
			return null;
		}
		return array(
			'min'   => $min,
			'max'   => $max,
			'minVp' => $min_v,
			'maxVp' => $max_v,
		);
	}

	/** A number in px (or another unit), without trailing zeros. */
	private static function css_px( $x, $unit = 'px' ) {
		$x = abs( $x ) < 0.005 ? 0 : $x; // no "-0"
		return self::number( $x, -100000, 100000 ) . $unit;
	}

	/* ------------------------------------------------------------------
	 * REST
	 * ---------------------------------------------------------------- */

	public static function register_routes() {
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_read' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'rest_save' ),
					'permission_callback' => array( __CLASS__, 'can_edit' ),
					'args'                => array(
						'values' => array( 'type' => 'object', 'required' => true ),
					),
				),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE . '/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'values' => array( 'type' => 'object', 'required' => true ),
				),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE . '/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_import' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'data'  => array( 'type' => 'object', 'required' => true ),
					'parts' => array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'string' ) ),
					'base'  => array( 'type' => 'object' ),
				),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE . '/fonts',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_install_font' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'family'  => array( 'type' => 'string', 'required' => true ),
					'weights' => array( 'type' => 'array', 'required' => true ),
					'subsets' => array( 'type' => 'array', 'default' => array( 'latin' ) ),
					'styles'  => array( 'type' => 'array', 'default' => array( 'normal' ) ),
					'merge'   => array( 'type' => 'boolean', 'default' => false ),
				),
			)
		);
		// Font files from the user's computer, as multipart: files[], and weights[] and styles[] in the same order.
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE . '/fonts/upload',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_upload_font' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'family'  => array( 'type' => 'string', 'required' => true ),
					'weights' => array( 'type' => 'array', 'required' => true, 'items' => array( 'type' => 'string' ) ),
					'styles'  => array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'string' ) ),
				),
			)
		);
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE . '/fonts/(?P<slug>[a-z0-9-]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'rest_remove_font' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Import and export as JSON
	 * ---------------------------------------------------------------- */

	const EXPORT_FORMAT = 'snn-global-styles';

	/** The parts of an export, and the keys of the values each one holds. Fonts are files of a site: they are listed, never written. */
	public static function export_parts() {
		return array(
			'colors'      => array( 'colors', 'dark_mode' ),
			'variables'   => array( 'variables', 'categories' ),
			'typography'  => array( 'typography', 'fluid' ),
			'blocks'      => array( 'blocks' ),
			'sets'        => array( 'sets' ),
			'breakpoints' => array( 'breakpoints' ),
			'editor'      => array( 'editor' ),
		);
	}

	/** A JSON-ready export of the saved values (or of the given ones). */
	public static function export_data( $values = null ) {
		$values = is_array( $values ) ? $values : self::get_values();
		$out    = array();
		foreach ( self::export_parts() as $keys ) {
			foreach ( $keys as $key ) {
				if ( array_key_exists( $key, $values ) ) {
					$out[ $key ] = $values[ $key ];
				}
			}
		}
		return array(
			'format'   => self::EXPORT_FORMAT,
			'version'  => 1,
			'exported' => gmdate( 'c' ),
			'site'     => home_url( '/' ),
			'fonts'    => array_values( array_map( function ( $f ) {
				return array( 'name' => $f['name'], 'slug' => $f['slug'] );
			}, $values['fonts'] ?? array() ) ),
			'values'   => $out,
		);
	}

	/**
	 * Read an export into values. $base: the values it lands on (the window's draft; the saved values when null). Only the
	 * chosen parts are taken (every part in the file when none is chosen). Everything is cleaned as a save cleans it, so a
	 * value this site cannot use (a font it has not installed, a broken colour) falls back as it would on a save.
	 *
	 * @return array|WP_Error { values, parts, missing_fonts, editor }
	 */
	public static function import_data( $data, array $parts = array(), $base = null ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'snn_import_format', __( 'This file is not a Global styles export.', 'snn' ), array( 'status' => 400 ) );
		}
		// A bare set of values (no wrapper) is read too.
		$in = isset( $data['format'] ) ? $data['values'] ?? null : $data;
		if ( isset( $data['format'] ) && self::EXPORT_FORMAT !== $data['format'] ) {
			return new WP_Error( 'snn_import_format', __( 'This file is not a Global styles export.', 'snn' ), array( 'status' => 400 ) );
		}
		if ( isset( $data['version'] ) && (int) $data['version'] > 1 ) {
			return new WP_Error( 'snn_import_version', __( 'This file comes from a newer version of the theme. Update the theme first.', 'snn' ), array( 'status' => 400 ) );
		}
		$known = self::export_parts();
		$found = array();
		foreach ( $known as $part => $keys ) {
			foreach ( $keys as $key ) {
				if ( is_array( $in ) && array_key_exists( $key, $in ) ) {
					$found[] = $part;
					break;
				}
			}
		}
		if ( ! $found ) {
			return new WP_Error( 'snn_import_empty', __( 'Nothing to import: the file holds no colors, variables, typography, block styles, conditional styles, breakpoints or editor switches.', 'snn' ), array( 'status' => 400 ) );
		}
		$take   = $parts ? array_values( array_intersect( $found, $parts ) ) : $found;
		if ( ! $take ) {
			return new WP_Error( 'snn_import_none', __( 'Choose at least one part that the file holds.', 'snn' ), array( 'status' => 400 ) );
		}
		$merged = is_array( $base ) ? $base : self::get_values();
		foreach ( $take as $part ) {
			foreach ( $known[ $part ] as $key ) {
				if ( array_key_exists( $key, $in ) ) {
					$merged[ $key ] = $in[ $key ];
				}
			}
		}
		// Colors and variables are read before the fields that use them, so one import can bring both.
		$clean  = self::sanitize( $merged );
		$editor = in_array( 'editor', $take, true ) && is_array( $in['editor'] ?? null ) ? array_intersect_key( array_map( 'rest_sanitize_boolean', $in['editor'] ), array_flip( SNN_Block_Editor_Settings::SWITCHES ) ) : null;
		$clean['editor'] = array_merge( SNN_Block_Editor_Settings::values(), is_array( $base['editor'] ?? null ) ? array_map( 'rest_sanitize_boolean', $base['editor'] ) : array(), $editor ?: array() );
		$have    = array_column( $clean['fonts'], 'slug' );
		$missing = array();
		foreach ( (array) ( $data['fonts'] ?? array() ) as $f ) {
			if ( is_array( $f ) && ! in_array( sanitize_title( (string) ( $f['slug'] ?? '' ) ), $have, true ) ) {
				$missing[] = sanitize_text_field( (string) ( $f['name'] ?? $f['slug'] ?? '' ) );
			}
		}
		return array(
			'values'        => $clean,
			'parts'         => $take,
			'found'         => $found,
			'missing_fonts' => array_values( array_filter( $missing ) ),
		);
	}

	/** POST snn/v1/global-styles/import: the values an export gives, cleaned, without saving them. The window shows them; Done saves. */
	public static function rest_import( WP_REST_Request $request ) {
		$base = $request->get_param( 'base' );
		$out  = self::import_data( $request->get_param( 'data' ), array_map( 'sanitize_key', (array) $request->get_param( 'parts' ) ), is_array( $base ) ? $base : null );
		return is_wp_error( $out ) ? $out : rest_ensure_response( $out );
	}

	public static function rest_read() {
		return rest_ensure_response( self::payload() );
	}

	public static function rest_save( WP_REST_Request $request ) {
		self::save( $request->get_param( 'values' ) );
		$out         = self::payload();
		$out['live'] = self::live( $out['values'], (int) $request->get_param( 'post' ) );
		return rest_ensure_response( $out );
	}

	/**
	 * POST snn/v1/global-styles/preview: what the editor shows for a set of values, without saving them. The modal sends
	 * its draft while it is edited and the editor draws it (see live()). The values are cleaned as a save cleans them;
	 * the fonts are the installed ones.
	 */
	public static function rest_preview( WP_REST_Request $request ) {
		$values           = self::sanitize( (array) $request->get_param( 'values' ) );
		$values['editor'] = SNN_Block_Editor_Settings::values();
		$page             = $request->get_param( 'page' );
		return rest_ensure_response( self::live( $values, (int) $request->get_param( 'post' ), is_array( $page ) ? $page : null, sanitize_key( (string) $request->get_param( 'set' ) ) ) );
	}

	/**
	 * Everything the open editor needs to show a set of values without a reload: the design stylesheet (css), the page
	 * styles of the post being edited (pageCss, a rule on the canvas body), the V picker's variables, the view widths
	 * and the weights of each installed font. The editor swaps these in place (applyLive() in editor/global-styles.js).
	 *
	 * @param array      $values  Cleaned global values.
	 * @param int        $post_id The post being edited, for its page styles (0: none).
	 * @param array|null $page    Page style values to use instead of the stored ones (a draft).
	 * @param string     $set     The conditional style open in the window: it is shown whatever its conditions say.
	 */
	public static function live( array $values, $post_id = 0, $page = null, $set = '' ) {
		$place   = SNN_Style_Sets::for_post( $post_id );
		$matched = array_column( SNN_Style_Sets::matching( $values['sets'] ?? array(), $place ), 'id' );
		$values  = SNN_Style_Sets::resolve( $values, $place, $set );
		$page_values = null;
		if ( null !== $page ) {
			$page_values = SNN_Page_Styles::sanitize( $page );
		} elseif ( $post_id > 0 ) {
			$page_values = SNN_Page_Styles::get( $post_id );
		}
		$declarations = $page_values ? SNN_Page_Styles::declarations( $page_values ) : '';
		return array(
			'css'         => self::site_css( $values ),
			// The conditional styles that apply to this post by their own conditions.
			'matched'     => $matched,
			// The page's own base size wins over the site's, as on the front end.
			'rootSize'    => (string) ( ! empty( $page_values['base_size'] ) ? $page_values['base_size'] : ( $values['blocks']['site']['base_size'] ?? '' ) ),
			'pageCss'     => '' !== $declarations ? ':root body.editor-styles-wrapper{' . $declarations . '}' : '',
			'variables'   => SNN_Block_Editor_Assets::variables( $values ),
			'breakpoints' => self::views( self::breakpoints_from( $values['breakpoints'] ?? null ) ),
			'viewNames'   => self::view_names( self::breakpoints_from( $values['breakpoints'] ?? null ) ),
			'fontWeights' => SNN_Block_Editor_Assets::font_weights( $values['fonts'] ?? array() ),
			'blocks'      => (object) ( $values['blocks'] ?? array() ),
			'headings'    => (object) ( $values['typography']['headings'] ?? array() ),
			'editor'      => $values['editor'] ?? array(),
		);
	}

	public static function rest_install_font( WP_REST_Request $request ) {
		$result = self::install_font( $request->get_param( 'family' ), (array) $request->get_param( 'weights' ), (array) $request->get_param( 'subsets' ), (array) $request->get_param( 'styles' ), (bool) $request->get_param( 'merge' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::payload() );
	}

	/**
	 * POST snn/v1/global-styles/fonts/upload: font files chosen in the window. Each one is checked by its first bytes and
	 * stored in the font directory, as a Google Font is. An installed family gets the new faces added.
	 */
	public static function rest_upload_font( WP_REST_Request $request ) {
		$files   = $request->get_file_params()['files'] ?? null;
		$weights = array_values( (array) $request->get_param( 'weights' ) );
		$styles  = array_values( (array) $request->get_param( 'styles' ) );
		$faces   = array();
		if ( ! is_array( $files ) || ! is_array( $files['tmp_name'] ?? null ) || ! $files['tmp_name'] ) {
			return new WP_Error( 'snn_font_none', __( 'Choose at least one font file.', 'snn' ), array( 'status' => 400 ) );
		}
		if ( count( $files['tmp_name'] ) > self::MAX_UPLOADS ) {
			return new WP_Error( 'snn_font_many', __( 'Upload 20 font files at most at once.', 'snn' ), array( 'status' => 400 ) );
		}
		$seen = array();
		foreach ( array_values( $files['tmp_name'] ) as $i => $tmp ) {
			$name = sanitize_file_name( (string) ( $files['name'][ $i ] ?? '' ) );
			if ( UPLOAD_ERR_OK !== ( $files['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( $tmp ) ) {
				/* translators: %s: file name */
				return new WP_Error( 'snn_font_upload', sprintf( __( '%s could not be uploaded. It may be too large for this server.', 'snn' ), $name ), array( 'status' => 400 ) );
			}
			$bytes = filesize( $tmp ) <= SNN_FONT_MAX_BYTES ? snn_font_check_bytes( file_get_contents( $tmp ) ) : new WP_Error( 'font_size', __( 'The font file is empty or larger than 5 MB.', 'snn' ) );
			if ( is_wp_error( $bytes ) ) {
				return new WP_Error( $bytes->get_error_code(), $name . ': ' . $bytes->get_error_message(), array( 'status' => 400 ) );
			}
			$weight = (string) ( $weights[ $i ] ?? '400' );
			$style  = 'italic' === ( $styles[ $i ] ?? '' ) ? 'italic' : 'normal';
			if ( isset( $seen[ $weight . $style ] ) ) {
				/* translators: %s: file name */
				return new WP_Error( 'snn_font_twice', sprintf( __( '%s has the same weight and style as another file.', 'snn' ), $name ), array( 'status' => 400 ) );
			}
			$seen[ $weight . $style ] = true;
			$faces[] = array( 'bytes' => $bytes, 'weight' => $weight, 'style' => $style, 'unicode_range' => '' );
		}
		$result = self::install_font_files( $request->get_param( 'family' ), $faces, true );
		return is_wp_error( $result ) ? $result : rest_ensure_response( self::payload() );
	}

	public static function rest_remove_font( WP_REST_Request $request ) {
		$result = self::remove_font( (string) $request->get_param( 'slug' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::payload() );
	}

	private static function payload() {
		return array(
			'values'   => self::get_values(),
			'defaults' => self::defaults(),
		);
	}

	/* ------------------------------------------------------------------
	 * The modal's form: one schema, read by the script. Paths point into the values.
	 * ---------------------------------------------------------------- */

	public static function schema() {
		$weights = array_map( function ( $w ) {
			return array( 'value' => $w, 'label' => $w );
		}, self::weights() );

		// A size: a length, or a fluid clamp (the Fluid switch under it).
		$size = function ( $path, $label ) {
			return array( 'path' => $path, 'label' => $label, 'type' => 'size' );
		};

		$cards = self::cards( $weights );

		return array(
			self::global_tab( $cards ),
			SNN_Page_Styles::tab( $weights ),
			self::blocks_tab( $cards ),
			array(
				'id'      => 'colors',
				'label'   => __( 'Colors', 'snn' ),
				'palette' => true,
				'groups'  => array(
					array(
						'title'  => __( 'Dark mode', 'snn' ),
						'open'   => false,
						'dark'   => true,
						'fields' => array(
							array(
								'path'    => 'dark_mode',
								'label'   => __( 'Dark mode', 'snn' ),
								'type'    => 'select',
								'options' => array(
									array( 'value' => 'off', 'label' => __( 'Off', 'snn' ) ),
									array( 'value' => 'auto', 'label' => __( 'Follow the visitor’s device', 'snn' ) ),
									array( 'value' => 'button', 'label' => __( 'Only with a switch button', 'snn' ) ),
								),
							),
						),
					),
				),
			),
			array(
				'id'        => 'variables',
				'label'     => __( 'Variables', 'snn' ),
				'variables' => true,
			),
			array(
				'id'     => 'typography',
				'label'  => __( 'Typography', 'snn' ),
				'groups' => array(
					array(
						'title' => __( 'Font library', 'snn' ),
						'fonts' => true,
					),
					array(
						'title'    => __( 'Heading sizes', 'snn' ),
						'headings' => true,
					),
					array(
						'title'  => __( 'Each heading level', 'snn' ),
						'styled' => true,
						'open'   => true,
						'note'   => __( 'Weight, line height, letter spacing and case of one level. Empty fields take Site, Headings, all levels.', 'snn' ),
						'groups' => $cards['levels'],
					),
				),
			),
		);
	}

	/**
	 * The block cards, split by kind: the site card (the global site styles), the global cards (links,
	 * headings), our own blocks and the core blocks.
	 */
	private static function cards( array $weights ) {
		$cards = array(
			'site'   => null,
			'global' => array(),
			'ours'   => array(),
			'core'   => array(),
			'levels' => array(),
		);
		foreach ( SNN_Block_Defaults::entries() as $key => $entry ) {
			$card = self::entry_card( $key, $entry, $weights );
			if ( $entry['level'] ) {
				$cards['levels'][] = $card + array( 'styled' => true );
			} elseif ( 0 === strpos( $key, 'core/' ) ) {
				$cards['core'][] = $card;
			} elseif ( 0 === strpos( $key, 'snn/' ) ) {
				$cards['ours'][] = $card;
			} elseif ( 'site' === $key ) {
				$cards['site'] = $card;
			} else {
				$cards['global'][] = $card;
			}
		}
		return $cards;
	}

	/** The Global styles tab: the editor switches, then the global site styles with links and headings inside. */
	private static function global_tab( array $cards ) {
		return array(
			'id'     => 'global',
			'label'  => __( 'Site', 'snn' ),
			'groups' => array_merge(
				array(
				array(
					'title'  => __( 'Editor and blocks', 'snn' ),
					'open'   => true,
					'fields' => array(
						array(
							'path'  => 'editor.disable_core_blocks',
							'label' => __( 'Disable core blocks', 'snn' ),
							'type'  => 'switch',
							'hint'  => __( 'On by default. WordPress’s own blocks, theme blocks like Site Title and Query Loop too, are not offered in the inserter. WooCommerce blocks and ours stay. Content that already uses them still shows and edits.', 'snn' ),
						),
						array(
							'path'  => 'editor.enable_top_toolbar',
							'label' => __( 'Top toolbar: all blocks and document tools in one place', 'snn' ),
							'type'  => 'switch',
							'hint'  => __( 'The top toolbar is on in every block editor.', 'snn' ),
						),
						array(
							'path'  => 'editor.disable_fullscreen',
							'label' => __( 'Disable full screen mode', 'snn' ),
							'type'  => 'switch',
							'hint'  => __( 'Full screen mode is off in every block editor, so the admin menu stays visible.', 'snn' ),
						),
					),
				),
					array(
						'title'  => $cards['site']['title'],
						'set'    => true,
						'open'   => true,
						'fields' => $cards['site']['fields'],
					),
				),
				array_map(
					function ( $card ) {
						return $card + array( 'styled' => true ); // Links and headings: style fields, shown in every style.
					},
					$cards['global']
				),
				array(
				array(
					'title'  => __( 'Breakpoints', 'snn' ),
					'open'   => false,
					'views'  => true,
					'fields' => array(
						array(
							'path'  => 'breakpoints.tablet',
							'label' => __( 'Tablet view: up to (px)', 'snn' ),
							'type'  => 'number',
							'min'   => 320,
							'max'   => 1920,
							'step'  => 1,
							'hint'  => __( 'The widest screen that uses the Tablet values of a block.', 'snn' ),
						),
						array(
							'path'  => 'breakpoints.mobile',
							'label' => __( 'Mobile view: up to (px)', 'snn' ),
							'type'  => 'number',
							'min'   => 200,
							'max'   => 1919,
							'step'  => 1,
							'hint'  => __( 'The widest screen that uses the Mobile values. It must be narrower than Tablet.', 'snn' ),
						),
					),
				),
				)
			),
		);
	}

	/** The Block styles tab: our blocks, then the core block styles (collapsed, at the bottom). */
	private static function blocks_tab( array $cards ) {
		return array(
			'id'     => 'blocks',
			'label'  => __( 'Block styles', 'snn' ),
			'groups' => array(
				array(
					'title'  => __( 'Blocks', 'snn' ),
					'groups' => $cards['ours'],
				),
			),
		);
	}

	/**
	 * The schema items of some fields. $base is the path they sit under: blocks.{name} for a block.
	 * Every field is optional: an empty value means "inherit".
	 */
	public static function field_items( $base, array $names, array $weights ) {
		$fields = SNN_Block_Defaults::fields();
		$items  = array();
		foreach ( $names as $name ) {
			$item = array(
				'path'     => $base . '.' . $name,
				'label'    => $fields[ $name ]['label'],
				'optional' => true,
			);
			if ( ! empty( $fields[ $name ]['state'] ) ) {
				$item['state'] = $fields[ $name ]['state']; // Hover, focus or pressed: its own small tab in the card.
			}
			switch ( $fields[ $name ]['type'] ) {
				case 'color':
					// A palette colour or shade, a variable (V), or any CSS colour from the picker or typed.
					$item += array( 'type' => 'color', 'options_from' => 'palette', 'variables' => true );
					break;
				case 'font':
					$item += array( 'type' => 'select', 'options_from' => 'fonts' );
					break;
				case 'weight':
					// The weights the chosen font has (the block sidebar does the same); every weight when it is unknown.
					$item += array( 'type' => 'select', 'options' => $weights, 'options_from' => 'weights' );
					break;
				case 'underline':
					$item += array( 'type' => 'select', 'options' => array( array( 'value' => 'underline', 'label' => __( 'Underline', 'snn' ) ), array( 'value' => 'none', 'label' => __( 'None', 'snn' ) ), array( 'value' => 'line-through', 'label' => __( 'Line through', 'snn' ) ), array( 'value' => 'overline', 'label' => __( 'Overline', 'snn' ) ) ) );
					break;
				case 'transform':
					$item += array( 'type' => 'select', 'options' => array( array( 'value' => 'none', 'label' => __( 'As typed', 'snn' ) ), array( 'value' => 'uppercase', 'label' => __( 'UPPERCASE', 'snn' ) ), array( 'value' => 'lowercase', 'label' => __( 'lowercase', 'snn' ) ), array( 'value' => 'capitalize', 'label' => __( 'Capitalize Words', 'snn' ) ) ) );
					break;
				case 'letter':
					// normal, a length below or above zero (-0.02em), or a variable (V).
					$item += array( 'type' => 'letter', 'variables' => true );
					break;
				case 'line':
					// A number (0.8 to 3), normal, a length or a variable (V): what the block sidebar's line height takes.
					$item += array( 'type' => 'line', 'variables' => true, 'min' => 0.8, 'max' => 3 );
					break;
				case 'box':
					$item += array( 'type' => 'box', 'variables' => true );
					break;
				default:
					$item += array( 'type' => 'length', 'variables' => true );
			}
			$items[] = $item;
		}
		return $items;
	}

	/** One block or element of the registry, as a card: its title, its note and its fields. */
	private static function entry_card( $key, array $entry, array $weights ) {
		return array(
			'title'       => $entry['label'],
			'key'         => $key,
			'collapsible' => true,
			'open'        => $entry['open'],
			'note'        => $entry['planned'] ? __( 'Not built yet. These defaults apply once the block exists.', 'snn' ) : (string) ( $entry['note'] ?? '' ),
			'fields'      => self::field_items( 'blocks.' . $key, $entry['fields'], $weights ),
		);
	}

	/* ------------------------------------------------------------------
	 * Scripts, admin bar
	 * ---------------------------------------------------------------- */

	public static function enqueue_editor() {
		if ( self::can_edit() ) {
			self::enqueue_assets( array( 'wp-plugins', 'wp-element', 'wp-editor', 'wp-api-fetch', 'wp-i18n', 'wp-data' ), true );
		}
	}

	public static function enqueue_admin() {
		if ( ! self::can_edit() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return; // The block editor loads its own copy (enqueue_editor).
		}
		self::enqueue_assets( array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ), false );
	}

	private static function enqueue_assets( array $deps, $in_editor ) {
		$css = 'includes/block/editor/global-styles.css';
		$js  = 'includes/block/editor/global-styles.js';
		$ver_css = SNN_Block_Tools::version( $css );
		$ver_js  = SNN_Block_Tools::version( $js );

		wp_enqueue_style( 'snn-global-styles', SNN_URL . $css, array(), $ver_css );
		// The installed fonts, so the modal can preview each one in its own face.
		wp_add_inline_style( 'snn-global-styles', self::font_faces_css( self::get_values() ) );
		// The panel's quick tooltips. The block editor has them already; wp-admin screens get the same script here.
		if ( ! $in_editor ) {
			$tips = 'includes/block/controls/tooltips.js';
			wp_enqueue_script( 'snn-tooltips', SNN_URL . $tips, array( 'wp-i18n' ), SNN_Block_Tools::version( $tips ), true );
			wp_add_inline_script( 'snn-tooltips', 'window.snn=window.snn||{};', 'before' );
			$deps[] = 'snn-tooltips';
		}
		// The V picker's one ordering rule, shared with the block sidebar (it guards against a second load).
		$order = 'includes/block/controls/var-order.js';
		wp_enqueue_script( 'snn-var-order-gs', SNN_URL . $order, array(), SNN_Block_Tools::version( $order ), true );
		$deps[] = 'snn-var-order-gs';
		// The one color popover, the same as the block sidebar's (it guards against a second load).
		$cp = 'includes/block/controls/color-picker';
		wp_enqueue_style( 'snn-color-picker-gs', SNN_URL . $cp . '.css', array(), SNN_Block_Tools::version( $cp . '.css' ) );
		wp_enqueue_script( 'snn-color-picker-gs', SNN_URL . $cp . '.js', array( 'wp-i18n' ), SNN_Block_Tools::version( $cp . '.js' ), true );
		$deps[] = 'snn-color-picker-gs';
		$history = 'includes/block/editor/design-history.js';
		wp_enqueue_script( 'snn-design-history', SNN_URL . $history, array( 'wp-api-fetch' ), SNN_Block_Tools::version( $history ), true );
		wp_localize_script(
			'snn-design-history',
			'snnDesignHistoryData',
			array(
				'restUrl' => rest_url( self::REST_NS . SNN_Design_History::REST_ROUTE ),
				'max'     => SNN_Design_History::MAX,
				'lang'    => str_replace( '_', '-', get_user_locale() ),
				'i18n'    => array(
					'title'           => __( 'Design history', 'snn' ),
					/* translators: %d: number of versions */
					'intro'           => __( 'Every saved change of Global styles, classes and global CSS is kept here, the last %d versions. A version with a name stays until you remove the name.', 'snn' ),
					'name'            => __( 'Name', 'snn' ),
					'rename'          => __( 'Rename', 'snn' ),
					'namePlaceholder' => __( 'Name the design as it is now, for example Before redesign', 'snn' ),
					'nameNeeded'      => __( 'Type a name first.', 'snn' ),
					'named'           => __( 'Named. This version stays.', 'snn' ),
					'unnamed'         => __( 'Name removed.', 'snn' ),
					'save'            => __( 'Save', 'snn' ),
					'cancel'          => __( 'Cancel', 'snn' ),
					'close'           => __( 'Close', 'snn' ),
					'back'            => __( 'Back to the list', 'snn' ),
					'now'             => __( 'Now', 'snn' ),
					'today'           => __( 'Today', 'snn' ),
					'yesterday'       => __( 'Yesterday', 'snn' ),
					/* translators: %s: name of the AI assistant */
					'byAi'            => __( '%s (AI)', 'snn' ),
					'restoredRow'     => __( 'Earlier version put back.', 'snn' ),
					'look'            => __( 'Compare', 'snn' ),
					/* translators: %s: name or time of a version */
					'versionOf'       => __( 'Version: %s', 'snn' ),
					'lookIntro'       => __( 'This is what changes when you go back to this version. Untick a part to keep it as it is now.', 'snn' ),
					'same'            => __( 'Nothing to change: the design is like this version.', 'snn' ),
					'comes'           => __( 'comes back', 'snn' ),
					'goes'            => __( 'goes', 'snn' ),
					'toTrash'         => __( 'goes to the trash', 'snn' ),
					'nothing'         => __( 'nothing', 'snn' ),
					'warning'         => __( 'Still in use:', 'snn' ),
					'unsaved'         => __( 'You have design changes that are not saved. Save the page or undo them first, then you can go back to this version.', 'snn' ),
					'restore'         => __( 'Go back to this version', 'snn' ),
					'restoring'       => __( 'Going back…', 'snn' ),
					'done'            => __( 'The earlier version is back and saved. The design before it is in the history.', 'snn' ),
					'loading'         => __( 'Loading…', 'snn' ),
					'empty'           => __( 'No versions yet. The first one is made when the design changes.', 'snn' ),
					'failed'          => __( 'That did not work. Try again.', 'snn' ),
				),
			)
		);
		$deps[] = 'snn-design-history';
		wp_enqueue_script( 'snn-global-styles', SNN_URL . $js, $deps, $ver_js, true );
		wp_localize_script(
			'snn-global-styles',
			'snnGlobalStyles',
			array(
				'restUrl'   => rest_url( self::REST_NS . self::REST_ROUTE ),
				'siteUrl'   => home_url( '/' ),
					'pageUrl'   => rest_url( SNN_Page_Styles::REST_NS . '/page-styles/' ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'defaults'  => self::defaults(),
				'schema'    => self::schema(),
				'maxColors' => self::MAX_COLORS,
				'maxVariables' => self::MAX_VARIABLES,
				'maxFonts'  => self::MAX_FONTS,
				'maxViews'  => self::MAX_VIEWS,
				'shades'    => self::SHADES,
				'rootSize'  => self::root_size( (int) get_the_ID() ),
				'conditions' => SNN_Style_Sets::editor_data(),
				'subsets'   => self::SUBSETS,
				'inEditor'  => (bool) $in_editor,
				'tips'      => self::tips(),
				'i18n'      => array(
					'button'           => __( 'Global styles', 'snn' ),
					'viewsTitle'       => __( 'More breakpoints', 'snn' ),
					'viewsHint'        => __( 'Each one is a view of its own, in the top bar and in every Style field. Its values apply up to its width and lie over the wider views.', 'snn' ),
					'viewAdd'          => __( 'Add breakpoint', 'snn' ),
					'viewName'         => __( 'Name', 'snn' ),
					'viewWidth'        => __( 'Up to (px)', 'snn' ),
					/* translators: %s: breakpoint name */
					'viewRemoveAsk'    => __( 'Remove the breakpoint "%s"? Values set on it stop applying.', 'snn' ),
					'viewError'        => __( 'A breakpoint needs a whole number from 200 to 2560 that no other view uses.', 'snn' ),
					'viewDefaults'     => array( array( __( 'Laptop', 'snn' ), 1280 ), array( __( 'Large phone', 'snn' ), 640 ), array( __( 'Large desktop', 'snn' ), 1600 ) ),
					'shades'           => __( 'Shades', 'snn' ),
					/* translators: %s: colour name */
					'shadesTip'        => __( 'Adds ten shades as variables: --%1$s-50 to --%1$s-900', 'snn' ),
					'darkValue'        => __( 'Dark', 'snn' ),
					'darkTip'          => __( 'The color in dark mode. Empty: the same color as in light mode.', 'snn' ),
					'darkAdd'          => __( 'Set a dark color', 'snn' ),
					'darkClear'        => __( 'Same as light', 'snn' ),
					'darkHint'         => __( 'A color with a dark value changes by itself. To let visitors switch, give any button the CSS class snn-dark-toggle.', 'snn' ),
					'darkPreview'      => __( 'Show the page in dark mode here', 'snn' ),
					'title'            => __( 'Global styles', 'snn' ),
					'intro'            => __( 'Global styles apply to the whole site, page styles to one page, and block styles to every block of a kind. Saved values apply on the front end and in the block editor.', 'snn' ),
					'close'            => __( 'Close', 'snn' ),
					'save'             => __( 'Save', 'snn' ),
					'saving'           => __( 'Saving…', 'snn' ),
					'saved'            => __( 'Saved.', 'snn' ),
					'savedEditor'      => __( 'Saved. The editor is up to date.', 'snn' ),
					'savedReload'      => __( 'Saved. Reload the editor to apply the core blocks switch.', 'snn' ),
					'peek'             => __( 'Peek at the page', 'snn' ),
					'done'             => __( 'Done', 'snn' ),
					'entityHint'       => __( 'Changes show on the page at once. Save the page to keep them.', 'snn' ),
					'backupFound'      => __( 'Unsaved Global styles changes from your last visit were kept in this browser.', 'snn' ),
					'backupRestore'    => __( 'Restore them', 'snn' ),
					'backupDiscard'    => __( 'Discard', 'snn' ),
					'backupRestored'   => __( 'Global styles changes restored. Save the page to keep them.', 'snn' ),
					'peekBack'         => __( 'Back to the styles', 'snn' ),
					'reload'           => __( 'Reload', 'snn' ),
					'reloadDirty'      => __( 'You have unsaved changes in this post. Save the post first, or reload and lose them?', 'snn' ),
					'cancel'           => __( 'Cancel', 'snn' ),
					'classes'          => __( 'Classes', 'snn' ),
					'reset'            => __( 'Reset to defaults', 'snn' ),
					'resetDone'        => __( 'Defaults loaded. Save to apply them.', 'snn' ),
					'resetDoneEditor'  => __( 'Defaults loaded. Save the page to keep them, or Cancel to go back.', 'snn' ),
					/* translators: 1: number of variables, 2: number of colours, 3: number of conditional styles */
					'resetAsk'         => __( 'Reset Global styles to the theme defaults? This replaces your %1$d variables, %2$d colors, heading sizes, block styles and site styles, and deletes your %3$d conditional styles. Page styles, classes and installed fonts stay.', 'snn' ),
					'loading'          => __( 'Loading…', 'snn' ),
					'error'            => __( 'Could not save. Try again.', 'snn' ),
					'loadError'        => __( 'Could not load the global styles.', 'snn' ),
					'discard'          => __( 'Close without saving your changes?', 'snn' ),
					'inherit'          => __( 'Inherit', 'snn' ),
					'addColour'        => __( 'Add color', 'snn' ),
					'addSize'          => __( 'Add size', 'snn' ),
					'variablesHint'    => __( 'A variable is a name and any CSS value: a size, a color, a shadow, a font stack. Use it anywhere as var(--name). Name it as you like: letters, digits, - and _. A fluid variable scales between two viewport widths; its values are in px.', 'snn' ),
					'variables'        => __( 'Variables', 'snn' ),
					'categories'       => __( 'Categories', 'snn' ),
					'all'              => __( 'All', 'snn' ),
					'uncategorised'    => __( 'Uncategorized', 'snn' ),
					'newCategory'      => __( 'New category, then Enter', 'snn' ),
					'rename'           => __( 'Rename', 'snn' ),
					'renameCategory'   => __( 'New name for this category', 'snn' ),
					'deleteCategory'   => __( 'Delete category', 'snn' ),
					'searchInclude'    => __( 'Name contains', 'snn' ),
					'searchExclude'    => __( 'Name does not contain', 'snn' ),
					'varName'          => __( 'Variable name', 'snn' ),
					'fluidMobile'      => __( 'Mobile', 'snn' ),
					'fluidDesktop'     => __( 'Desktop', 'snn' ),
					'fluidFrom'        => __( 'From', 'snn' ),
					'fluidTo'          => __( 'To (px)', 'snn' ),
					'fluidMobileTip'   => __( 'Fluid: the size on small screens, in px', 'snn' ),
					'fluidDesktopTip'  => __( 'Fluid: the size on large screens, in px', 'snn' ),
					'fluidFromTip'     => __( 'Fluid: the screen width where it starts to grow, in px', 'snn' ),
					'fluidToTip'       => __( 'Fluid: the screen width where it stops growing, in px', 'snn' ),
					'sizeOrFluid'      => __( 'Size, or fluid', 'snn' ),
					'preview2'         => __( 'Preview', 'snn' ),
					'undo'             => __( 'Undo', 'snn' ),
					'redo'             => __( 'Redo', 'snn' ),
					'clearField'       => __( 'Clear: inherit again', 'snn' ),
					'inheritFrom'      => __( 'Inherit: %s', 'snn' ),
					'pickVariable'     => __( 'Use a variable', 'snn' ),
					'searchVariables'  => __( 'Search variables', 'snn' ),
					'noMatch'          => __( 'No match.', 'snn' ),
					'boxError'         => __( 'Use one to four lengths, for example 12px or 12px 24px, or a variable of this site.', 'snn' ),
					'pageCss'          => __( 'Custom CSS of this page', 'snn' ),
					'pageMore'         => __( 'More for this page', 'snn' ),
					'pageStyleNew'     => __( 'New style for this page', 'snn' ),
					'pageStyleHint'    => __( 'A style can also change links, headings and blocks, on this page only or wherever its conditions match.', 'snn' ),
					'pageStylesOn'     => __( 'Styles on this page', 'snn' ),
					'styleEdit'        => __( 'Edit style', 'snn' ),
					'editing'          => __( 'Editing:', 'snn' ),
					'editingPage'      => __( 'Editing this page only:', 'snn' ),
					'editingShared'    => __( 'Shared by the whole site and every style', 'snn' ),
					/* translators: 1: style name, 2: count */
					'styleCount'       => __( '%1$s sets %2$d values here', 'snn' ),
					/* translators: %s: style name */
					'styleSite'        => __( 'Site styles of %s', 'snn' ),
					'styleNotHereShort' => __( 'Does not apply to this page.', 'snn' ),
					'styleDefault'     => __( 'Default (whole site)', 'snn' ),
					'styleAdd'         => __( 'New conditional style', 'snn' ),
					'styleNew'         => __( 'New style', 'snn' ),
					'styleName'        => __( 'Name', 'snn' ),
					'styleOn'          => __( 'On', 'snn' ),
					'styleOff'         => __( 'off', 'snn' ),
					'styleDuplicate'   => __( 'Duplicate', 'snn' ),
					'styleDelete'      => __( 'Delete', 'snn' ),
					'styleDeleteAsk'   => __( 'Delete the style "%s"?', 'snn' ),
					'styleCopy'        => __( '%s copy', 'snn' ),
					'styleHint'        => __( 'It is laid over the default style where its conditions match. Empty fields keep the default value. With several matches the more specific one wins, then the later one in the list.', 'snn' ),
					'styleNoPlace'     => __( 'No conditions yet: this style applies nowhere.', 'snn' ),
					'styleOffNote'     => __( 'This style is off.', 'snn' ),
					'styleHere'        => __( 'Applies to this page.', 'snn' ),
					'styleNotHere'     => __( 'Does not apply to this page. The editor shows it only while it is open here.', 'snn' ),
					'conditions'       => __( 'Conditions', 'snn' ),
					'condAdd'          => __( 'Add condition', 'snn' ),
					'condInclude'      => __( 'Include', 'snn' ),
					'condExclude'      => __( 'Exclude', 'snn' ),
					'condSearch'       => __( 'Search by name', 'snn' ),
					'condNeeds'        => __( 'Choose at least one, or this condition matches nothing.', 'snn' ),
					'varValue'         => __( 'Value', 'snn' ),
					'varCategory'      => __( 'Category', 'snn' ),
					'varNamePlaceholder' => __( 'name', 'snn' ),
					'varValuePlaceholder' => __( 'value, e.g. 24px or #ff5500', 'snn' ),
					'varNameError'     => __( 'Use letters, digits, - and _ only (up to 80 characters).', 'snn' ),
					'varNameTaken'     => __( 'A color or another variable already has this name.', 'snn' ),
					'varValueError'    => __( 'Enter a CSS value without ; { } < > or comments.', 'snn' ),
					'varLimit'         => __( 'The limit of 500 variables is reached.', 'snn' ),
					'noVariables'      => __( 'No variables here yet.', 'snn' ),
					'add'              => __( 'Add', 'snn' ),
					'colourLimit'      => __( 'The limit of 100 colors is reached.', 'snn' ),
					'scaleTitle'       => __( 'Generate a scale', 'snn' ),
					'scaleNames'       => __( 'Names', 'snn' ),
					'scaleFrom'        => __( 'from', 'snn' ),
					'scaleSteps'       => __( 'steps', 'snn' ),
					'scaleBase'        => __( 'Base step', 'snn' ),
					'scaleMobile'      => __( 'Mobile', 'snn' ),
					'scaleDesktop'     => __( 'Desktop', 'snn' ),
					'scaleViewports'   => __( 'Viewports', 'snn' ),
					'scaleRatio'       => __( 'ratio', 'snn' ),
					'scaleCategory'    => __( 'Category', 'snn' ),
					'scaleGenerate'    => __( 'Generate %d variables', 'snn' ),
					'scaleDone'        => __( '%d variables generated. Save to keep them.', 'snn' ),
					'scaleError'       => __( 'Check the numbers: sizes above 0, ratios from 1 to 3, two different viewport widths, 1 to 30 steps.', 'snn' ),
					'preview'          => __( 'The quick brown fox jumps over the lazy dog', 'snn' ),
					'headingPreview'   => __( 'Heading', 'snn' ),
					'subsets'          => __( 'Character sets', 'snn' ),
					'fontSearch'       => __( 'Search Google Fonts — Inter, Playfair…', 'snn' ),
					'weightsShort'     => __( 'weights', 'snn' ),
					'italic'           => __( 'italic', 'snn' ),
					'installed'        => __( 'installed', 'snn' ),
					'colours'          => __( 'Colors', 'snn' ),
					'hexError'         => __( 'A color needs a hex value, for example #7c5cff.', 'snn' ),
					'fluidTitle'       => __( 'Fluid: scales between two viewport widths', 'snn' ),
					'minShort'         => __( 'min px', 'snn' ),
					'maxShort'         => __( 'max px', 'snn' ),
					'minVpShort'       => __( 'from vp', 'snn' ),
					'maxVpShort'       => __( 'to vp', 'snn' ),
					'fluid'            => __( 'Fluid', 'snn' ),
					'minSize'          => __( 'Min size', 'snn' ),
					'maxSize'          => __( 'Max size', 'snn' ),
					'minViewport'      => __( 'Min viewport', 'snn' ),
					'maxViewport'      => __( 'Max viewport', 'snn' ),
					'fluidError'       => __( 'A fluid size needs numbers: sizes from 0 to 1000 px, viewports from 1 to 4000 px, and two different viewport widths.', 'snn' ),
					'sizeName'         => __( 'Variable name', 'snn' ),
					'sizeNameError'    => __( 'A variable name can use letters, digits and dashes. It must be new.', 'snn' ),
					'newColour'        => __( 'Color', 'snn' ),
					'remove'           => __( 'Remove', 'snn' ),
					'colourName'       => __( 'Color name', 'snn' ),
					'colourValue'      => __( 'Color value', 'snn' ),
					'paletteHint'      => __( 'Each color is a variable named by its name, for example --black. It is used in every color field, on the front end and in the editor.', 'snn' ),
					'nameNeeded'       => __( 'Every color needs a name.', 'snn' ),
					'history'          => __( 'History', 'snn' ),
					'exportJson'       => __( 'Export', 'snn' ),
					'importJson'       => __( 'Import', 'snn' ),
					'exportDone'       => __( 'Exported. Unsaved changes in the window are in the file too.', 'snn' ),
					'importTitle'      => __( 'Import Global styles', 'snn' ),
					'importFrom'       => __( 'From %s. The parts you tick replace the same parts here. Nothing is saved until you press Done; Undo goes back.', 'snn' ),
					'importApply'      => __( 'Import', 'snn' ),
					'importing'        => __( 'Importing…', 'snn' ),
					'importNone'       => __( 'Tick at least one part.', 'snn' ),
					'importDone'       => __( 'Imported: %s. Press Done to keep it.', 'snn' ),
					'importFonts'      => __( 'Fonts not installed here (install them in Typography): %s.', 'snn' ),
					'importFailed'     => __( 'The import failed.', 'snn' ),
					'importNotJson'    => __( 'This file is not valid JSON.', 'snn' ),
					'importFormat'     => __( 'This file is not a Global styles export.', 'snn' ),
					'importEmpty'      => __( 'Nothing to import in this file.', 'snn' ),
					'importTooBig'     => __( 'The file is larger than 2 MB.', 'snn' ),
					'parts'            => array(
						'colors'      => __( 'Colors and dark mode', 'snn' ),
						'variables'   => __( 'Variables', 'snn' ),
						'typography'  => __( 'Heading sizes', 'snn' ),
						'blocks'      => __( 'Site and block styles', 'snn' ),
						'sets'        => __( 'Conditional styles', 'snn' ),
						'breakpoints' => __( 'Breakpoints', 'snn' ),
						'editor'      => __( 'Editor switches', 'snn' ),
					),
					'hscaleTitle'      => __( 'Heading scale', 'snn' ),
					'hscaleHint'       => __( 'H6 is the base size. Each level above is one ratio step larger. Mobile and desktop can have their own base and ratio; between the two widths the sizes grow smoothly.', 'snn' ),
					'hscaleApply'      => __( 'Apply to H1–H6', 'snn' ),
					'hscaleDone'       => __( 'H1 to H6 now follow the scale.', 'snn' ),
					'hscaleError'      => __( 'Base sizes above 0 (up to 200px), ratios from 1 to 3, and the small screen narrower than the wide one.', 'snn' ),
					'letterError'      => __( 'Use normal, a length such as -0.02em, 0.05em or 1px (up to 2em or 40px), or a variable (V).', 'snn' ),
					'lengthError'      => __( 'Use a number with a unit, for example 1rem, 16px or 0, or a variable of this site.', 'snn' ),
					'scaleMode'        => __( 'Scale', 'snn' ),
					'scaleLinear'      => __( 'Linear: n × px', 'snn' ),
					'scaleRatio'       => __( 'Ratio (type scale)', 'snn' ),
					'scalePerStep'     => __( 'Pixels per step: step n is n times this', 'snn' ),
					'scalePerStepShort' => __( 'px × n', 'snn' ),
					'scaleOne'         => __( 'Single variable', 'snn' ),
					'scaleOneDone'     => __( 'Added --%s', 'snn' ),
					'lineError'        => __( 'Use a number from 0.8 to 3, normal, a length such as 24px, or a variable.', 'snn' ),
					'fontsTitle'       => __( 'Fonts', 'snn' ),
					'colorError'       => __( 'Use a color of the palette, a variable (V), or a CSS color: #hex, rgb(), hsl(), transparent.', 'snn' ),
					'pickColour'       => __( 'Pick a color', 'snn' ),
					'customColour'     => __( 'Custom color', 'snn' ),
					'paletteTitle'     => __( 'Palette', 'snn' ),
					'colourHint'       => __( 'Or type #hex, rgb(), hsl(), transparent, or use V for a variable.', 'snn' ),
					/* translators: 1: lowest number, 2: highest number */
					'rangeError'       => __( 'Use a number from %1$s to %2$s.', 'snn' ),
					'fontsHint'        => __( 'Google Fonts with open licences can be downloaded here. The files are saved on this site, so the page never asks Google for them. Every font then appears in the font menu of every block.', 'snn' ),
					'noFonts'          => __( 'No Google Fonts installed yet.', 'snn' ),
					'fontFamily'       => __( 'Family name', 'snn' ),
					'fontFamilyHint'   => __( 'As on Google Fonts, for example Inter or Playfair Display.', 'snn' ),
					'fontWeights'      => __( 'Weights', 'snn' ),
					'fontSubsets'      => __( 'Character sets', 'snn' ),
					'fontDownload'     => __( 'Download font', 'snn' ),
					'fontDownloading'  => __( 'Downloading from Google Fonts…', 'snn' ),
					'fontInstalled'    => __( 'Font downloaded. It is now in every font menu.', 'snn' ),
					'fontInstalledEditor' => __( 'Font downloaded. Reload the editor to use it in the font menus.', 'snn' ),
					'fontRemoved'      => __( 'Font removed.', 'snn' ),
					'fontRemove'       => __( 'Remove', 'snn' ),
					'fontNameNeeded'   => __( 'Type the family name first.', 'snn' ),
					'fontError'        => __( 'The font could not be downloaded. Check the name and the weights.', 'snn' ),
					'fontUpload'       => __( 'Upload font files', 'snn' ),
					'fontUploadHint'   => __( 'WOFF2 is best: the smallest files. WOFF, TTF and OTF work too. Use only fonts whose licence allows web use.', 'snn' ),
					'fontUploadSave'   => __( 'Add font', 'snn' ),
					'fontUploading'    => __( 'Uploading…', 'snn' ),
					'fontUploaded'     => __( 'Font added. It is now in every font menu.', 'snn' ),
					'fontUploadedEditor' => __( 'Font added. Reload the editor to use it in the font menus.', 'snn' ),
					'fontUploadError'  => __( 'The font could not be uploaded.', 'snn' ),
					'fontFamilyError'  => __( 'A family name uses letters, digits and spaces only, and starts with a letter.', 'snn' ),
					'fontVariable'     => __( 'Variable (100 to 900)', 'snn' ),
					'fontWeight'       => __( 'Weight', 'snn' ),
					'fontStyle'        => __( 'Style', 'snn' ),
					'fontNormal'       => __( 'normal', 'snn' ),
					'fontNoItalic'     => __( 'This family has no italic on Google Fonts.', 'snn' ),
					'fontLimit'        => __( 'Remove a font before adding another.', 'snn' ),
					'system'           => __( 'System', 'snn' ),
					'tabs'             => __( 'Global styles sections', 'snn' ),
					'moreActions'      => __( 'More actions', 'snn' ),
					'pageNone'         => __( 'Open a page or post in the block editor to style it. Its styles apply to that page only.', 'snn' ),
					'pageLoadError'    => __( 'Could not load the page styles. Reopen the editor and try again.', 'snn' ),
				),
			)
		);
	}

	/**
	 * The quick tooltips of the window (the panel's own, controls/tooltips.js): a short description per field, by the last
	 * part of its path, and per control, by a CSS selector. The name is the field's own label.
	 */
	public static function tips() {
		return array(
			'fields'   => array(
				'disable_core_blocks'     => __( 'Hides WordPress’s own blocks in the inserter, theme blocks like Site Title and Query Loop too. Blocks of plugins such as WooCommerce stay. Pages that use them still work.', 'snn' ),
				'enable_top_toolbar'      => __( 'Shows the block toolbar at the top of the editor instead of over the block.', 'snn' ),
				'disable_fullscreen'      => __( 'Keeps the WordPress admin menu visible in the editor.', 'snn' ),
				'tablet'                  => __( 'The widest screen that uses the Tablet values of a block, in px.', 'snn' ),
				'mobile'                  => __( 'The widest screen that uses the Mobile values. Narrower than Tablet.', 'snn' ),
				'color_text'              => __( 'The color of the text. Empty: inherited from the level above.', 'snn' ),
				'color_background'        => __( 'The background color. Empty: none, or the level above.', 'snn' ),
				'font'                    => __( 'The font family. Fonts come from the Typography tab.', 'snn' ),
				'base_size'               => __( 'The size of normal text. rem sizes are measured from it.', 'snn' ),
				'size'                    => __( 'The font size: a length such as 1rem, or a variable.', 'snn' ),
				'line_height'             => __( 'The space between lines: a number (1.5 is one and a half times the text size), normal, a length such as 24px, or a variable.', 'snn' ),
				'weight'                  => __( 'How bold the text is: 400 normal, 700 bold.', 'snn' ),
				'underline'               => __( 'Whether links are underlined.', 'snn' ),
				'letter_spacing'          => __( 'The space between letters: normal, a length such as -0.02em (tighter) or 0.05em (wider), or a variable. em follows the text size.', 'snn' ),
				'transform'               => __( 'Shows the text in capitals, small letters or with each word capitalized. The text itself stays as typed.', 'snn' ),
				'hover_color_text'        => __( 'The text color while the mouse is over it.', 'snn' ),
				'hover_underline'         => __( 'The underline while the mouse is over it.', 'snn' ),
				'hover_color_background'  => __( 'The background while the mouse is over it.', 'snn' ),
				'focus_color'             => __( 'The ring shown when it is reached with the Tab key. Keep it visible for keyboard users.', 'snn' ),
				'focus_width'             => __( 'The thickness of the focus ring. 2px when empty.', 'snn' ),
				'focus_offset'            => __( 'The space between the element and its focus ring.', 'snn' ),
				'active_color_text'       => __( 'The text color while it is pressed.', 'snn' ),
				'active_color_background' => __( 'The background while it is pressed.', 'snn' ),
				'padding'                 => __( 'The space inside the edge: one to four lengths, top right bottom left.', 'snn' ),
				'max_width'               => __( 'The widest it gets. It stays centred.', 'snn' ),
				'block_gap'               => __( 'The space between the blocks inside it.', 'snn' ),
				'radius'                  => __( 'Round corners: one to four lengths.', 'snn' ),
				'icon_color'              => __( 'The color of the icon.', 'snn' ),
				'icon_size'               => __( 'The size of the icon.', 'snn' ),
				'body_class'              => __( 'Extra CSS classes on the body of this page only.', 'snn' ),
				'dark_mode'               => __( 'Off; follow the visitor’s device setting; or only after a click on an element with the class snn-dark-toggle.', 'snn' ),
			),
			'controls' => array(
				array( '.snn-gs-var .snn-gs-var-name, .snn-gs-var-add .snn-gs-var-name', __( 'Name', 'snn' ), __( 'The variable’s name. Use it as var(--name). Renaming updates the fields that use it.', 'snn' ) ),
				array( '.snn-gs-var:not(.is-color) input.snn-gs-var-value, .snn-gs-var-add input.snn-gs-var-value', __( 'Value', 'snn' ), __( 'Any CSS value: 24px, #ff5500, a shadow, a font stack.', 'snn' ) ),
				array( '.snn-gs-color-cell input.snn-gs-hex, .snn-gs-color-cell input[type=color]', __( 'Color', 'snn' ), __( 'The color in light mode. Click the swatch for the picker, or type a hex code.', 'snn' ) ),
				array( '.snn-gs-dark-cell', __( 'Dark', 'snn' ), __( 'The color in dark mode. Empty: the same as light.', 'snn' ) ),
				array( '.snn-gs-shade-switch', __( 'Shades', 'snn' ), __( 'Adds ten lighter and darker shades as variables, from -50 to -900.', 'snn' ) ),
				array( '.snn-gs-shade-row', __( 'Shades', 'snn' ), __( 'From 50, the lightest, to 900, the darkest. The second row is dark mode.', 'snn' ) ),
				array( '.snn-gs-fluid-btn', __( 'Fluid', 'snn' ), __( 'Grows with the screen: a size on phones, another on desktops, and in between on the way.', 'snn' ) ),
				array( '.snn-gs-var-cat', __( 'Category', 'snn' ), __( 'The group the variable is listed in, here and in the V picker.', 'snn' ) ),
				array( '.snn-gs-icon-button, .snn-gs-clear', __( 'Remove', 'snn' ), '' ),
				array( '.snn-gs-v', __( 'Variables', 'snn' ), __( 'Pick a variable of this site.', 'snn' ) ),
				array( '.snn-gs-view input[inputmode=numeric]', __( 'Up to (px)', 'snn' ), __( 'The widest screen this breakpoint covers. Its values apply there and on narrower screens.', 'snn' ) ),
				array( '.snn-gs-view input:not([inputmode])', __( 'Name', 'snn' ), __( 'The name of the view in the top bar and the panel.', 'snn' ) ),
				array( '.snn-gs-tab', '', __( 'Ctrl + arrow keys move between the tabs.', 'snn' ) ),
				array( '.snn-gs-close', __( 'Close', 'snn' ), __( 'Closes the window. Unsaved changes are asked about first.', 'snn' ) ),
				array( '.snn-gs-foot .snn-gs-cancel', __( 'Cancel', 'snn' ), __( 'Closes the window and puts back what it found.', 'snn' ) ),
				array( '.snn-gs-foot .snn-gs-primary', '', __( 'Keeps your changes. In the block editor they are stored with the page’s Save.', 'snn' ) ),
				array( '.snn-gs-style-add, .snn-gs-page-more .snn-gs-small:first-child', __( 'Conditional style', 'snn' ), __( 'A second set of these values that applies only where its conditions match, such as one page or all posts.', 'snn' ) ),
				array( '.snn-gs-style-pill, .snn-gs-link', '', __( 'The style these fields edit. Default applies to the whole site.', 'snn' ) ),
				array( '.snn-gs-page-more .snn-gs-small:not(:first-child)', '', __( 'CSS for this page only. It opens in the code drawer.', 'snn' ) ),
				array( '.snn-gs-views > .snn-gs-button', __( 'Add breakpoint', 'snn' ), __( 'A new view, such as Laptop or Large phone. It gets a button in the top bar.', 'snn' ) ),
				array( '.snn-gs-color-add .snn-gs-primary, .snn-gs-var-add .snn-gs-primary', __( 'Add', 'snn' ), __( 'Adds it to the list. Enter does the same.', 'snn' ) ),
				array( '.snn-gs-dark-tools .snn-gs-switch', __( 'Dark preview', 'snn' ), __( 'Shows the page in dark mode here, in the editor only. Visitors are not affected.', 'snn' ) ),
				array( '.snn-gs-cat', '', __( 'Shows only this category. The number is how many it holds.', 'snn' ) ),
				array( '.snn-gs-cat-new', __( 'New category', 'snn' ), __( 'Type a name, then Enter.', 'snn' ) ),
				array( '.snn-gs-var-search', __( 'Search', 'snn' ), __( 'Shows only the names that contain or leave out this text.', 'snn' ) ),
				array( '.snn-gs-scale-prefix', __( 'Names', 'snn' ), __( 'The start of every name, then a number: size-1, size-2 …', 'snn' ) ),
				array( '.snn-gs-scale .snn-gs-num, .snn-gs-scale-cat, .snn-gs-ratio', '', __( 'A setting of the scale. Each step is the one before times the ratio; mobile and desktop can grow at different ratios.', 'snn' ) ),
				array( '.snn-gs-scale .snn-gs-primary', '', __( 'Adds the scale as fluid variables. Existing names are replaced.', 'snn' ) ),
				array( '.snn-gs-font-input', __( 'Font family', 'snn' ), __( 'Type a Google Fonts name. The files are saved on this site, so visitors never contact Google.', 'snn' ) ),
				array( '.snn-gs-font-add .snn-gs-primary', '', __( 'Downloads the chosen weights to this site.', 'snn' ) ),
				array( '.snn-gs-upload-file', __( 'Upload font files', 'snn' ), __( 'WOFF2, WOFF, TTF or OTF files from your computer. The weight and italic are read from the file names.', 'snn' ) ),
				array( '.snn-gs-heading-row input', __( 'Heading size', 'snn' ), __( 'The font size of this heading level, or a fluid size with the button next to it.', 'snn' ) ),
				array( '.snn-gs-peek', __( 'Peek', 'snn' ), __( 'Hides the window for a moment so you can see the page with your changes.', 'snn' ) ),
				array( '.snn-gs-reset', __( 'Reset to defaults', 'snn' ), __( 'Loads the theme defaults. Nothing is lost until you save.', 'snn' ) ),
			),
		);
	}

	public static function admin_bar_item( $wp_admin_bar ) {
		if ( ! is_admin() || ! self::can_edit() ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'    => 'snn-global-styles',
				'title' => '<span class="ab-icon dashicons dashicons-admin-appearance" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Global styles', 'snn' ) . '</span>',
				'href'  => '#',
				'meta'  => array( 'class' => 'snn-gs-admin-bar' ),
			)
		);
	}
}

SNN_Global_Styles::init();

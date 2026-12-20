<?php
/**
 * Block defaults: the default styles of each block. The Blocks tab of the global styles sets them.
 *
 * An entry is a block (or a site element: the whole site, links, headings) and the fields its
 * defaults use. SNN_Global_Styles::site_css() prints each value inside a zero-specificity :where()
 * rule, so every block of that type gets it and a block's own settings still win.
 *
 * Our own blocks (snn/*) are listed as they are built; Code has no defaults (its look is its own code). Other code can
 * add entries with the filter snn/block_defaults.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Block_Defaults {

	/** The browser's own font stack, the default for the whole site and the headings. */
	/** The fields of one heading level. Its size is in Typography, Heading sizes (typography.headings). */
	const LEVEL_FIELDS = array( 'weight', 'line_height', 'letter_spacing', 'transform', 'font', 'color_text' );

	const SYSTEM_FONT = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';

	/**
	 * The fields. type: colour, font, weight, line (line height), length (a CSS length, or a variable of the site:
	 * var(--size-30)), box (one to four lengths, as CSS writes a padding). path: which CSS property it is
	 * (SNN_Global_Styles::FIELD_PROPERTY).
	 */
	public static function fields() {
		return array(
			'color_text'       => array( 'label' => __( 'Text color', 'snn' ), 'type' => 'color', 'path' => 'color.text' ),
			'color_background' => array( 'label' => __( 'Background color', 'snn' ), 'type' => 'color', 'path' => 'color.background' ),
			'font'             => array( 'label' => __( 'Font', 'snn' ), 'type' => 'font', 'path' => 'typography.fontFamily' ),
			'base_size'        => array( 'label' => __( 'Base font size', 'snn' ), 'type' => 'length', 'path' => 'typography.fontSize' ),
			'size'             => array( 'label' => __( 'Size', 'snn' ), 'type' => 'length', 'path' => 'typography.fontSize' ),
			'weight'           => array( 'label' => __( 'Weight', 'snn' ), 'type' => 'weight', 'path' => 'typography.fontWeight' ),
			'line_height'      => array( 'label' => __( 'Line height', 'snn' ), 'type' => 'line', 'path' => 'typography.lineHeight' ),
			'padding'          => array( 'label' => __( 'Padding', 'snn' ), 'type' => 'box', 'path' => 'spacing.padding' ),
			'block_gap'        => array( 'label' => __( 'Gap between items', 'snn' ), 'type' => 'length', 'path' => 'spacing.blockGap' ),
			'max_width'        => array( 'label' => __( 'Maximum width', 'snn' ), 'type' => 'length', 'path' => 'dimensions.maxWidth' ),
			'radius'           => array( 'label' => __( 'Corner radius', 'snn' ), 'type' => 'box', 'path' => 'border.radius' ),
			'icon_color'       => array( 'label' => __( 'Icon color', 'snn' ), 'type' => 'color', 'path' => 'icon.color' ),
			'icon_size'        => array( 'label' => __( 'Icon size', 'snn' ), 'type' => 'length', 'path' => 'icon.size' ),
			'underline'        => array( 'label' => __( 'Underline', 'snn' ), 'type' => 'underline', 'path' => 'typography.textDecoration' ),
			'letter_spacing'   => array( 'label' => __( 'Letter spacing', 'snn' ), 'type' => 'letter', 'path' => 'typography.letterSpacing' ),
			'transform'        => array( 'label' => __( 'Letter case', 'snn' ), 'type' => 'transform', 'path' => 'typography.textTransform' ),
			// The fields of a state: the same properties, on the element while it is hovered, focused with the keyboard or pressed.
			'hover_color_text'        => array( 'label' => __( 'Hover text', 'snn' ), 'type' => 'color', 'path' => 'color.text', 'state' => ':hover' ),
			'hover_color_background'  => array( 'label' => __( 'Hover background', 'snn' ), 'type' => 'color', 'path' => 'color.background', 'state' => ':hover' ),
			'hover_underline'         => array( 'label' => __( 'Hover underline', 'snn' ), 'type' => 'underline', 'path' => 'typography.textDecoration', 'state' => ':hover' ),
			'focus_color'             => array( 'label' => __( 'Focus ring', 'snn' ), 'type' => 'color', 'path' => 'outline.color', 'state' => ':focus-visible' ),
			'focus_width'             => array( 'label' => __( 'Focus ring width', 'snn' ), 'type' => 'length', 'path' => 'outline.width', 'state' => ':focus-visible' ),
			'focus_offset'            => array( 'label' => __( 'Focus ring distance', 'snn' ), 'type' => 'length', 'path' => 'outline.offset', 'state' => ':focus-visible' ),
			'active_color_text'       => array( 'label' => __( 'Pressed text', 'snn' ), 'type' => 'color', 'path' => 'color.text', 'state' => ':active' ),
			'active_color_background' => array( 'label' => __( 'Pressed background', 'snn' ), 'type' => 'color', 'path' => 'color.background', 'state' => ':active' ),
		);
	}

	/**
	 * The entries, in the order of the Blocks tab. target: where the defaults go in styles
	 * ('styles' for the whole site, 'elements.link', 'elements.heading', or 'blocks.{name}').
	 */
	public static function entries() {
		$entries = array(
			'site'           => array( 'label' => __( 'Site styles', 'snn' ), 'target' => 'styles', 'open' => true, 'fields' => array( 'color_text', 'color_background', 'font', 'base_size', 'line_height', 'letter_spacing' ) ),
			'link'           => array( 'label' => __( 'Links', 'snn' ), 'target' => 'elements.link', 'fields' => array( 'color_text', 'underline', 'hover_color_text', 'hover_underline', 'focus_color', 'focus_width', 'focus_offset' ) ),
			'heading'        => array( 'label' => __( 'Headings, all levels', 'snn' ), 'target' => 'elements.heading', 'fields' => array( 'color_text', 'font', 'weight', 'line_height', 'letter_spacing', 'transform' ) ),
			// One card per heading level (Typography tab). Its values come after "Headings, all levels", so a level wins.
			'h1'             => array( 'label' => 'H1', 'target' => 'elements.h1', 'level' => true, 'fields' => self::LEVEL_FIELDS ),
			'h2'             => array( 'label' => 'H2', 'target' => 'elements.h2', 'level' => true, 'fields' => self::LEVEL_FIELDS ),
			'h3'             => array( 'label' => 'H3', 'target' => 'elements.h3', 'level' => true, 'fields' => self::LEVEL_FIELDS ),
			'h4'             => array( 'label' => 'H4', 'target' => 'elements.h4', 'level' => true, 'fields' => self::LEVEL_FIELDS ),
			'h5'             => array( 'label' => 'H5', 'target' => 'elements.h5', 'level' => true, 'fields' => self::LEVEL_FIELDS ),
			'h6'             => array( 'label' => 'H6', 'target' => 'elements.h6', 'level' => true, 'fields' => self::LEVEL_FIELDS ),
			'core/paragraph' => array( 'label' => __( 'Paragraph', 'snn' ), 'fields' => array( 'color_text', 'font', 'size', 'weight', 'line_height' ) ),
			'core/list'      => array( 'label' => __( 'List', 'snn' ), 'fields' => array( 'color_text', 'font', 'size', 'line_height' ) ),
			'core/quote'     => array( 'label' => __( 'Quote', 'snn' ), 'fields' => array( 'color_text', 'color_background', 'font', 'size', 'padding' ) ),
			'core/button'    => array( 'label' => __( 'Button', 'snn' ), 'fields' => array( 'color_background', 'color_text', 'font', 'size', 'weight', 'padding' ) ),
			'core/group'     => array( 'label' => __( 'Group', 'snn' ), 'fields' => array( 'color_background', 'padding', 'block_gap' ) ),
			'snn/section'    => array( 'label' => __( 'Section', 'snn' ), 'fields' => array( 'color_background', 'color_text', 'padding' ) ),
			'snn/container'  => array( 'label' => __( 'Container', 'snn' ), 'fields' => array( 'max_width', 'block_gap', 'padding' ) ),
			'snn/div'        => array( 'label' => __( 'Div', 'snn' ), 'fields' => array( 'color_background', 'color_text', 'padding', 'radius' ) ),
			'snn/text'       => array( 'label' => __( 'Text', 'snn' ), 'fields' => array( 'color_text', 'font', 'size', 'weight', 'line_height' ) ),
			'snn/button'     => array( 'label' => __( 'Button', 'snn' ), 'fields' => array( 'color_background', 'color_text', 'font', 'size', 'weight', 'line_height', 'padding', 'radius', 'hover_color_background', 'hover_color_text', 'focus_color', 'focus_width', 'focus_offset', 'active_color_background', 'active_color_text' ), 'note' => __( 'A color set on a button itself wins over these, in every state. For hover and pressed colors on new buttons, set the background and text color here too.', 'snn' ) ),
			'snn/image'      => array( 'label' => __( 'Image', 'snn' ), 'fields' => array( 'max_width', 'radius' ) ),
			'snn/icon'       => array( 'label' => __( 'Icon', 'snn' ), 'fields' => array( 'icon_color', 'icon_size' ) ),
		);
		foreach ( $entries as $key => $entry ) {
			$entries[ $key ]['target'] = $entry['target'] ?? 'blocks.' . $key;
			$entries[ $key ]['open']   = ! empty( $entry['open'] );
			$entries[ $key ]['planned'] = ! empty( $entry['planned'] );
			$entries[ $key ]['level']   = ! empty( $entry['level'] );
		}
		return apply_filters( 'snn/block_defaults', $entries );
	}

		/** The starting values: black text on white, black links, white text on black buttons. */
		public static function defaults() {
			return array(
				'site'          => array( 'color_text' => 'black', 'color_background' => 'white', 'font' => 'system', 'base_size' => '15px', 'line_height' => '1.6' ),
				'link'          => array( 'color_text' => 'black' ),
				'heading'       => array( 'font' => 'system', 'weight' => '700', 'line_height' => '1.2' ),
				'snn/container' => array( 'max_width' => '1200px' ),
				'core/button'   => array( 'color_background' => 'black', 'color_text' => 'white', 'weight' => '600' ),
			);
		}

		/**
		 * Sanitise the block defaults (sparse: only non-empty values are kept, with per-screen overrides under responsive).
		 * $refs holds the valid choices: colors, fonts, sizes and weights.
		 * $views holds the valid view IDs (tablet, mobile, bp-*). Empty means use SNN_Global_Styles::views().
		 * $seed_missing: when true (fresh install / reset), missing base keys fall back to defaults().
		 */
		public static function sanitize( $input, array $refs, array $views = array(), $seed_missing = false ) {
			return self::sanitize_entries( $input, $refs, $views, true, $seed_missing );
		}

		/** The values of a conditional style (style-sets.php): only the fields that are set, and no defaults. */
		public static function sanitize_set( $input, array $refs, array $views = array() ) {
			return self::sanitize_entries( $input, $refs, $views, false, false );
		}

		/** Shared sparse + responsive sanitizer for both default block styles and conditional style sets. */
		private static function sanitize_entries( $input, array $refs, array $views, $with_defaults, $seed_missing ) {
			$input    = is_array( $input ) ? $input : array();
			$defaults = $with_defaults ? self::defaults() : array();
			$fields   = self::fields();
			$views    = $views ?: array_keys( SNN_Global_Styles::views() );
			$out      = array();
			foreach ( self::entries() as $key => $entry ) {
				$raw_entry = is_array( $input[ $key ] ?? null ) ? $input[ $key ] : array();
				$item      = array();
				foreach ( $entry['fields'] as $name ) {
					$default = $defaults[ $key ][ $name ] ?? '';
					$raw     = isset( $raw_entry[ $name ] ) && is_scalar( $raw_entry[ $name ] ) ? $raw_entry[ $name ] : ( $seed_missing ? $default : '' );
					$value   = self::clean_value( $fields[ $name ]['type'], $raw, $default, $refs );
					if ( '' !== $value ) {
						$item[ $name ] = $value;
					}
				}
				if ( is_array( $raw_entry['responsive'] ?? null ) ) {
					$resp = array();
					foreach ( $raw_entry['responsive'] as $view_id => $view_fields ) {
						if ( ! in_array( $view_id, $views, true ) || ! is_array( $view_fields ) ) {
							continue;
						}
						$v_out = array();
						foreach ( $entry['fields'] as $name ) {
							$raw   = isset( $view_fields[ $name ] ) && is_scalar( $view_fields[ $name ] ) ? $view_fields[ $name ] : '';
							$value = self::clean_value( $fields[ $name ]['type'], $raw, '', $refs );
							if ( '' !== $value ) {
								$v_out[ $name ] = $value;
							}
						}
						if ( $v_out ) {
							$resp[ $view_id ] = $v_out;
						}
					}
					if ( $resp ) {
						$item['responsive'] = $resp;
					}
				}
				if ( $item ) {
					$out[ $key ] = $item;
				}
			}
			return $out;
		}

	/** A variable the site has: a variable, a palette colour or shade, or a font (font-system, font-{slug}). */
	private static function known_var( $name, array $refs ) {
		if ( in_array( $name, $refs['sizes'] ?? array(), true ) || in_array( $name, $refs['colors'] ?? array(), true ) ) {
			return true;
		}
		return 0 === strpos( $name, 'font-' ) && in_array( substr( $name, 5 ), $refs['fonts'] ?? array( 'system' ), true );
	}

	/** A length, or a variable of the site. A bare variable name (text-m) is how a size was stored before: it becomes var(--text-m). */
	private static function clean_length( $value, array $refs ) {
		$sizes = $refs['sizes'] ?? array();
		if ( in_array( $value, $sizes, true ) ) {
			return 'var(--' . $value . ')';
		}
		if ( preg_match( '/^var\(\s*--([A-Za-z0-9_-]+)\s*\)$/', $value, $m ) ) {
			// Any variable of the site, colours and fonts included: the V picker offers them all in every field.
			return self::known_var( $m[1], $refs ) ? 'var(--' . $m[1] . ')' : '';
		}
		return (string) SNN_Global_Styles::length( $value, '' );
	}

	/**
	 * A colour: a palette colour or shade (stored by its slug, as before), var(--name) of a palette colour or of any
	 * variable of the site, or any CSS colour (SNN_Style::color(): every format, color-mix(), relative colours, var() inside).
	 * '' when it is none of these.
	 */
	private static function clean_color( $value, array $refs ) {
		$colors = $refs['colors'] ?? array();
		$vars   = $refs['sizes'] ?? array(); // Every variable's name (SNN_Global_Styles::sanitize()).
		if ( in_array( $value, $colors, true ) ) {
			return $value;
		}
		if ( preg_match( '/^var\(\s*--([A-Za-z0-9_-]+)\s*\)$/', $value, $m ) ) {
			if ( in_array( $m[1], $colors, true ) ) {
				return $m[1]; // The palette's own form: the slug.
			}
			return self::known_var( $m[1], $refs ) ? 'var(--' . $m[1] . ')' : '';
		}
		if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return strtolower( $value );
		}
		$word  = strtolower( $value );
		$named = SNN_Style::named_colors();
		if ( 'transparent' === $word || 'currentcolor' === $word ) {
			return 'currentcolor' === $word ? 'currentColor' : $word;
		}
		if ( isset( $named[ $word ] ) ) {
			return $named[ $word ]; // A bare word would read as a palette slug (color_css()), so it is kept as its hex.
		}
		// Any other CSS colour: rgb() to oklch(), color-mix(), relative colours, var() inside (SNN_Style::color()).
		return SNN_Style::color( $value );
	}

	/** The CSS of a stored colour: a palette slug becomes var(--slug); anything else is already CSS. */
	public static function color_css( $value ) {
		$value = (string) $value;
		return preg_match( '/^[a-z0-9][a-z0-9-]*$/', $value ) && 'transparent' !== $value ? 'var(--' . $value . ')' : $value;
	}

	public static function clean_value( $type, $value, $default, array $refs ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 'color' === $type ) {
			$clean = self::clean_color( $value, $refs );
			if ( '' !== $clean ) {
				return $clean;
			}
			return '' !== $default && '' !== self::clean_color( $default, $refs ) ? $default : '';
		}
		$lists = array(
			'font' => $refs['fonts'],
		);
		if ( isset( $lists[ $type ] ) ) {
			if ( in_array( $value, $lists[ $type ], true ) ) {
				return $value;
			}
			return in_array( $default, $lists[ $type ], true ) ? $default : '';
		}
		switch ( $type ) {
			case 'weight':
				return in_array( $value, $refs['weights'], true ) ? $value : '';
			case 'underline':
				return in_array( $value, array( 'none', 'underline', 'line-through', 'overline' ), true ) ? $value : '';
			case 'transform':
				return in_array( $value, array( 'none', 'uppercase', 'lowercase', 'capitalize' ), true ) ? $value : '';
			case 'letter':
				// normal, a variable of the site, or a length that may be below zero (-0.02em, 1px): up to 2em/rem/ch, 40px.
				$value = strtolower( str_replace( ',', '.', $value ) );
				if ( 'normal' === $value ) {
					return $value;
				}
				if ( preg_match( '/^-?(\d*\.?\d+)(px|rem|em|ch)?$/', $value, $m ) ) {
					$unit = $m[2] ?? '';
					if ( '' === $unit ) {
						return 0.0 === (float) $m[1] ? '0' : '';
					}
					return abs( (float) $value ) <= ( 'px' === $unit ? 40 : 2 ) ? $value : '';
				}
				return 0 === strpos( $value, 'var(' ) ? self::clean_length( $value, $refs ) : '';
			case 'line':
				// A number (0.8 to 3), normal, a variable of the site, or a length (24px, 1.5rem).
				$num = str_replace( ',', '.', $value ); // A comma is a decimal separator in some locales.
				if ( is_numeric( $num ) ) {
					return SNN_Global_Styles::number( $num, 0.8, 3 );
				}
				return 'normal' === $value ? $value : self::clean_length( $value, $refs );
			case 'length':
				$clean = self::clean_length( $value, $refs );
				return '' !== $clean ? $clean : $default;
			case 'box':
				$parts = array_map( function ( $part ) use ( $refs ) {
					return self::clean_length( $part, $refs );
				}, preg_split( '/\s+(?![^(]*\))/', $value ) );
				return count( $parts ) <= 4 && ! in_array( '', $parts, true ) ? implode( ' ', $parts ) : $default;
		}
		return '';
	}
}

/**
 * Core's Additional CSS is off for every block. It is the customCSS block support (WordPress 7.0 and later), a
 * textarea in the Advanced panel. Our own Custom CSS is the CSS group of the Style tab (layout-blocks.js, and the
 * customCss attribute in layout-blocks.php). With the support off, core hides the panel and stops printing the CSS
 * that a block already holds in its style.css attribute.
 */
add_filter( 'register_block_type_args', 'snn_block_customcss_off' );

/**
 * @param array $args The block type's arguments, with the block.json settings merged in.
 * @return array
 */
function snn_block_customcss_off( $args ) {
	if ( ! isset( $args['supports'] ) || ! is_array( $args['supports'] ) ) {
		$args['supports'] = array();
	}
	$args['supports']['customCSS'] = false;
	return $args;
}

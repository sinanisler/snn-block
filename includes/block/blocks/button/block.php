<?php
/**
 * Button (snn/button): the text, the link and the icon, as the Bricks button element: Text, HTML tag (when there is
 * no link), Link, and Icon with its position, gap, space between, size and colour. Bricks' Size, Style, Circle and
 * Outline come from its theme styles; here the Style tab does that job.
 *
 * The look a new button starts with is STARTER: values written on the block, so each one can be changed or cleared.
 * style.css in this folder holds no look, only the browser reset of the button tag and the icon's gap.
 * The editor's canvas (editor.js) draws the same button: keep the two in step.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Button_Block extends SNN_Block {

	/** The tags without a link. With a link the element is an a. */
	const TAGS = array( 'span', 'button', 'div', 'a' );

	const ICON_POSITION = array( 'right', 'left' );

	/** What a new button starts with (the inserter), and what a button from before version 3 gets where it set nothing. */
	const STARTER = array(
		'alignItems'      => 'center',
		'justifyContent'  => 'center',
		'iconGap'         => '0.5em',
		'paddingTop'      => '0.75em',
		'paddingRight'    => '1.5em',
		'paddingBottom'   => '0.75em',
		'paddingLeft'     => '1.5em',
		'backgroundColor' => '#000000',
		'color'           => '#ffffff',
		'lineHeight'      => '1.2',
		'textDecoration'  => 'none',
		'cursor'          => 'pointer',
	);

	public static function definition() {
		return array(
			'name'   => 'snn/button',
			'title'  => __( 'Button', 'snn' ),
			'tag'    => 'span',
			'tags'   => self::TAGS,
			'icon'   => 'button',
			'order'  => 60,
			'kind'   => 'button',
			// The text and the icon sit in a row, centred on each other.
			'layout' => array(
				'display'       => 'inline-flex',
				'flexDirection' => 'row',
			),
			'starter'  => self::STARTER,
			'starterGlobal' => array(
				'color_background' => array( 'drop' => array( 'backgroundColor' ) ),
				'color_text'       => array( 'drop' => array( 'color' ) ),
				'line_height'      => array( 'drop' => array( 'lineHeight' ) ),
				'padding'          => array( 'drop' => array( 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft' ) ),
			),
			'look'     => self::STARTER, // for migrate in editor.js: the filter on starter must not reach old buttons
			// The Link group (SNN_Block_Link): the registry adds its attributes and cleans them.
			'supports' => array( 'link' => true ),
		);
	}

	/**
	 * Version 3: the look left style.css and became values of the block. An older button gets each value it had from the
	 * stylesheet and did not set itself, so it looks as before. Not a button with the snn-plain class (it had no look), nor
	 * one with a global class (the stylesheet was weaker than the class, a value of the block is stronger).
	 * The editor's copy is migrate in editor.js.
	 */
	public static function migrate( array $raw, $from ) {
		$classes = preg_split( '/\s+/', is_string( $raw['cssClasses'] ?? null ) ? $raw['cssClasses'] : '' );
		if ( $from >= 3 || in_array( 'snn-plain', $classes, true ) || ! empty( $raw['globalClasses'] ) ) {
			return $raw;
		}
		$look = self::STARTER;
		// The stylesheet had border: 0, so a style without a width drew no border.
		if ( '' !== (string) ( $raw['borderStyle'] ?? '' ) ) {
			$look['borderWidth'] = '0';
		}
		foreach ( $look as $key => $value ) {
			if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] ) {
				$raw[ $key ] = $value;
			}
		}
		return $raw;
	}

	public static function attributes() {
		return array(
			'text'         => array( 'type' => 'string', 'default' => 'Button' ),
			'icon'         => array( 'type' => 'object', 'default' => array() ),
			'iconPosition' => array( 'type' => 'string', 'default' => 'right' ),
			'iconSpace'    => array( 'type' => 'boolean', 'default' => false ),
		);
	}

	public static function translatable() {
		return array(
			'text' => 'rich',
			'iconPosition' => 'none',
		);
	}

	public static function clean( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		// The icon's size, colour and gap are style values (the property table), cleaned by the engine.
		return array(
			'text'         => is_string( $raw['text'] ?? null ) ? $raw['text'] : 'Button',
			'icon'         => SNN_Icons::clean( $raw['icon'] ?? array() ),
			'iconPosition' => self::pick( $raw['iconPosition'] ?? '', self::ICON_POSITION, 'right' ),
			'iconSpace'    => self::flag( $raw['iconSpace'] ?? false ),
		);
	}

	/**
	 * What the engine changes on the element: the tag (a with a link, and never a without one), the link attributes,
	 * and the gap and space between of the icon.
	 */
	public static function element( array $a, array $dyn ) {
		$link  = SNN_Block_Link::element_attrs( $a, $dyn );
		$tag   = $link ? 'a' : ( 'a' === $a['tagName'] ? 'span' : $a['tagName'] );
		$attrs = $link ? $link : array();
		if ( 'button' === $tag ) {
			$attrs['type'] = 'button';
		}
		// The Link group's accessible label names a button without a link too (an icon-only arrow or dot).
		if ( ! $link && '' !== trim( (string) ( $a['linkAriaLabel'] ?? '' ) ) ) {
			$attrs['aria-label'] = SNN_Dynamic_Data::render( $a['linkAriaLabel'], $dyn, 'plain' );
		}
		$css = array();
		if ( $a['icon'] ) {
			if ( $a['iconSpace'] ) {
				$css[] = 'justify-content:space-between';
			}
		}
		return array( 'tag' => $tag, 'attrs' => $attrs, 'style' => $css );
	}

	/** The text (tags filled in, the formats wp_kses_post allows) and the icon on its side. */
	public static function render( array $a, array $dyn ) {
		$text = '' !== $a['text'] ? '<span class="snn-button-text">' . wp_kses_post( SNN_Dynamic_Data::render( $a['text'], $dyn, 'html' ) ) . '</span>' : '';
		$icon = SNN_Icons::html( $a['icon'] );
		return 'left' === $a['iconPosition'] ? $icon . $text : $text . $icon;
	}
}

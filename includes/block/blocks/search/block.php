<?php
/**
 * Search (snn/search): a search form for the website: the field and its button. The results come on WordPress's search page
 * (?s=…), which the search template shows.
 *
 * The Style tab styles the form around them. The field and the button take its text colour, so they can be read on any
 * background; the button has two colours of its own. style.css holds only what the form needs to work.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Search_Block extends SNN_Block {

	const TAGS = array( 'form' );

	public static function definition() {
		return array(
			'name'     => 'snn/search',
			'title'    => __( 'Search', 'snn' ),
			'tag'      => 'form',
			'tags'     => self::TAGS,
			'icon'     => 'search',
			'category' => 'design',
			'order'    => 75,
			'layout'   => array(
				'display'       => 'flex',
				'flexDirection' => 'row',
			),
			'starter'  => array(
				'width'  => '100%',
				'gap'    => '8px',
			),
			'supports' => array(
				'children' => false,
				'loop'     => false,
				'link'     => false,
				'hover'    => true,
			),
		);
	}

	public static function attributes() {
		return array(
			'label'            => array( 'type' => 'string', 'default' => '' ),
			'placeholder'      => array( 'type' => 'string', 'default' => '' ),
			'buttonText'       => array( 'type' => 'string', 'default' => '' ),
			'buttonHidden'     => array( 'type' => 'boolean', 'default' => false ),
			'buttonBackground' => array( 'type' => 'string', 'default' => '' ),
			'buttonColor'      => array( 'type' => 'string', 'default' => '' ),
		);
	}

	public static function translatable() {
		return array(
			'label'            => 'text',
			'placeholder'      => 'text',
			'buttonText'       => 'text',
			'buttonBackground' => 'none',
			'buttonColor'      => 'none',
		);
	}

	public static function clean( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'label'            => self::text( $raw['label'] ?? null, 200 ),
			'placeholder'      => self::text( $raw['placeholder'] ?? null, 200 ),
			'buttonText'       => self::text( $raw['buttonText'] ?? null, 100 ),
			'buttonHidden'     => self::flag( $raw['buttonHidden'] ?? false ),
			'buttonBackground' => SNN_Style::color( self::str( $raw['buttonBackground'] ?? '' ) ),
			'buttonColor'      => SNN_Style::color( self::str( $raw['buttonColor'] ?? '' ) ),
		);
	}

	public static function element( array $a, array $dyn ) {
		return array(
			'attrs' => array(
				'role'   => 'search',
				'method' => 'get',
				'action' => home_url( '/' ),
			),
		);
	}

	/** The field with its name for screen readers, and the button. Empty texts are the theme's own words, in the page's language. */
	public static function render( array $a, array $dyn ) {
		$text   = fn( $key, $default ) => '' !== $a[ $key ] ? SNN_Dynamic_Data::render( $a[ $key ], $dyn, 'plain' ) : $default;
		$id     = wp_unique_id( 'snn-search-' );
		$colour = ( '' !== $a['buttonBackground'] ? 'background:' . $a['buttonBackground'] . ';border-color:' . $a['buttonBackground'] . ';' : '' ) . ( '' !== $a['buttonColor'] ? 'color:' . $a['buttonColor'] . ';' : '' );
		$html   = sprintf(
			'<label class="screen-reader-text" for="%1$s">%2$s</label><input class="snn-search-field" id="%1$s" type="search" name="s" value="%3$s" placeholder="%4$s" required>',
			esc_attr( $id ),
			esc_html( $text( 'label', __( 'Search the website', 'snn' ) ) ),
			esc_attr( is_search() ? get_search_query( false ) : '' ),
			esc_attr( $text( 'placeholder', __( 'What are you looking for?', 'snn' ) ) )
		);
		if ( ! $a['buttonHidden'] ) {
			$html .= sprintf( '<button class="snn-search-button" type="submit"%s>%s</button>', '' !== $colour ? ' style="' . esc_attr( $colour ) . '"' : '', esc_html( $text( 'buttonText', __( 'Search', 'snn' ) ) ) );
		}
		return $html;
	}

	public static function editor_data() {
		return array(
			'placeholder' => __( 'What are you looking for?', 'snn' ),
			'button'      => __( 'Search', 'snn' ),
		);
	}
}

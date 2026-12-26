<?php
/**
 * The pattern library: layouts made of our blocks. A layout is a function that takes content and gives block objects (the
 * form of the native MCP tools), so one layout serves the block inserter, the setup and an assistant, and another layout
 * can take the same content. Layouts use only the names of SNN_Design_Kit, never a fixed colour or size.
 *
 * Content: eyebrow, title, text, buttons [ [label, address] ], picture, items [ ... ]. Every part may be missing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The builder of the MCP, needed here also when the AI features are off.
require_once SNN_PATH . 'includes/ai/native/class-snn-native-check.php';
require_once SNN_PATH . 'includes/ai/native/class-snn-native-tree.php';

class SNN_Patterns {

	const TONES = array( 'light', 'soft', 'dark', 'accent' );

	/** id => name, category, purpose (for the search of an assistant), example content (a key of SNN_Patterns_Content::example()). */
	public static function all() {
		static $all = null;
		if ( null === $all ) {
			$all = array(
				'hero-split'       => array( __( 'Split with picture', 'snn' ), 'hero', 'start of a page, headline beside a picture', 'hero' ),
				'hero-centred'     => array( __( 'Centred with wide picture', 'snn' ), 'hero', 'start of a page, short headline', 'hero' ),
				'hero-large'       => array( __( 'Oversized type', 'snn' ), 'hero', 'start of a page without a picture, bold', 'hero' ),
				'hero-card'        => array( __( 'Card on picture', 'snn' ), 'hero', 'start of a page, strong picture', 'hero' ),
				'hero-photo'       => array( __( 'Full-width photo with text', 'snn' ), 'hero', 'start of a page, atmosphere', 'hero' ),
				'services-cards'   => array( __( 'Three cards', 'snn' ), 'services', 'services, features, advantages', 'services' ),
				'services-bento'   => array( __( 'Bento', 'snn' ), 'services', 'services or features, the first one matters most', 'services' ),
				'services-list'    => array( __( 'List with lines', 'snn' ), 'services', 'services or features, calm', 'services' ),
				'story-right'      => array( __( 'Text with picture right', 'snn' ), 'about', 'about, story, one topic', 'story' ),
				'story-left'       => array( __( 'Text with picture left', 'snn' ), 'about', 'about, story, one topic', 'story' ),
				'steps-numbers'    => array( __( 'Steps with numbers', 'snn' ), 'steps', 'how it works, process', 'steps' ),
				'numbers-row'      => array( __( 'Numbers in a row', 'snn' ), 'numbers', 'key figures, facts', 'numbers' ),
				'numbers-lines'    => array( __( 'Numbers with lines', 'snn' ), 'numbers', 'key figures, facts', 'numbers' ),
				'quote-large'      => array( __( 'One large quote', 'snn' ), 'quotes', 'testimonial', 'quote' ),
				'quote-card'       => array( __( 'Quote in a card', 'snn' ), 'quotes', 'testimonial', 'quote' ),
				'team-cards'       => array( __( 'Team cards', 'snn' ), 'team', 'people, staff', 'team' ),
				'pricing-cards'    => array( __( 'Price cards', 'snn' ), 'pricing', 'plans, packages', 'pricing' ),
				'pricing-list'     => array( __( 'Price list', 'snn' ), 'pricing', 'menu, treatments, single prices', 'prices' ),
				'faq-columns'      => array( __( 'Questions in two columns', 'snn' ), 'faq', 'questions and answers', 'faq' ),
				'gallery-grid'     => array( __( 'Picture grid', 'snn' ), 'gallery', 'pictures, work, projects', 'gallery' ),
				'contact-cards'    => array( __( 'Contact cards', 'snn' ), 'contact', 'phone, email, address', 'contact' ),
				'contact-split'    => array( __( 'Address beside a picture', 'snn' ), 'contact', 'address and opening hours', 'contact' ),
				'cta-row'          => array( __( 'Text left, button right', 'snn' ), 'cta', 'call to action', 'cta' ),
				'cta-centred'      => array( __( 'Centred with button', 'snn' ), 'cta', 'call to action', 'cta' ),
				'title-plain'      => array( __( 'Title with introduction', 'snn' ), 'text', 'start of an inside page', 'title' ),
				'text-plain'       => array( __( 'Text with headings', 'snn' ), 'text', 'imprint, privacy, terms, long text', 'plain' ),
				'header-row'       => array( __( 'Name left, menu right', 'snn' ), 'header', 'header', 'header' ),
				'header-centred'   => array( __( 'Name above the menu', 'snn' ), 'header', 'header', 'header' ),
				'footer-columns'   => array( __( 'Three columns', 'snn' ), 'footer', 'footer', 'footer' ),
				'footer-simple'    => array( __( 'One centred column', 'snn' ), 'footer', 'footer', 'footer' ),
			);
		}
		return $all;
	}

	public static function categories() {
		return array(
			'hero'     => __( 'Openers', 'snn' ),
			'services' => __( 'Services and features', 'snn' ),
			'about'    => __( 'About', 'snn' ),
			'steps'    => __( 'How it works', 'snn' ),
			'numbers'  => __( 'Numbers', 'snn' ),
			'quotes'   => __( 'Customer quotes', 'snn' ),
			'team'     => __( 'Team', 'snn' ),
			'pricing'  => __( 'Prices', 'snn' ),
			'faq'      => __( 'Questions and answers', 'snn' ),
			'gallery'  => __( 'Gallery', 'snn' ),
			'contact'  => __( 'Contact', 'snn' ),
			'cta'      => __( 'Call to action', 'snn' ),
			'text'     => __( 'Titles and text', 'snn' ),
			'header'   => __( 'Header', 'snn' ),
			'footer'   => __( 'Footer', 'snn' ),
		);
	}

	/** One layout as block objects. */
	public static function nodes( $id, array $c, $tone = 'light' ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return array();
		}
		$c   += array( 'eyebrow' => '', 'title' => '', 'text' => '', 'buttons' => array(), 'picture' => '', 'items' => array() );
		$node = call_user_func( array( __CLASS__, str_replace( '-', '_', $id ) ), $c );
		$node['name'] = self::categories()[ $all[ $id ][1] ];
		if ( 'light' !== $tone && in_array( $tone, self::TONES, true ) ) {
			$node['classes'] = array( 'tone-' . $tone );
		}
		return array( $node );
	}

	/** Block objects as block markup, or an error with every mistake. */
	public static function markup( array $nodes ) {
		$errors = array();
		$blocks = SNN_Native_Tree::to_blocks( $nodes, $errors );
		$errors = array_merge( $errors, SNN_Native_Tree::structure_errors( $blocks ) );
		return $errors ? new WP_Error( 'snn_pattern', implode( "\n", array_slice( $errors, 0, 10 ) ), array( 'status' => 500 ) ) : serialize_blocks( $blocks );
	}

	/* ------------------------------------------------------------------
	 * Parts
	 * ---------------------------------------------------------------- */

	private static function t( $tag, $text, array $set = array() ) {
		return array( 'block' => 'text', 'tag' => $tag, 'text' => $text, 'set' => $set + array( 'margin' => '0' ) );
	}

	/** For names, emails and addresses: one long word breaks instead of making the page wider than a phone. */
	const ANYWHERE = array( 'css' => "%root% {\n\toverflow-wrap: anywhere;\n}" );

	/** Small grey text. */
	private static function soft( $text, array $set = array() ) {
		return self::t( 'p', $text, $set + array( 'color' => 'var(--text-soft)' ) );
	}

	private static function div( array $set, array $children, $tag = 'div' ) {
		return array( 'block' => 'div', 'tag' => $tag, 'set' => $set, 'children' => array_values( array_filter( $children ) ) );
	}

	private static function stack( array $children, $gap = 'm', array $set = array() ) {
		return self::div( $set + array( 'display' => 'flex', 'flexDirection' => 'column', 'gap' => 'var(--space-' . $gap . ')' ), $children );
	}

	private static function grid( array $children, $min = '260px', $tag = 'div' ) {
		return self::div( array( 'display' => 'grid', 'gridColumns' => 'repeat(auto-fit, minmax(min(100%, ' . $min . '), 1fr))', 'gap' => 'var(--space-m)', 'width' => '100%' ) + ( 'ul' === $tag ? array( 'margin' => '0', 'padding' => '0' ) : array() ), $children, $tag );
	}

	private static function card( array $children, $gap = 'xs', array $set = array() ) {
		return array( 'classes' => array( 'card' ) ) + self::stack( $children, $gap, $set );
	}

	private static function section( array $children, $gap = 'l', array $set = array(), array $box = array() ) {
		return array(
			'block'    => 'section',
			'set'      => $set + array( 'paddingTop' => 'var(--section-space)', 'paddingBottom' => 'var(--section-space)', 'paddingLeft' => 'var(--gutter)', 'paddingRight' => 'var(--gutter)' ),
			'children' => array( array( 'block' => 'container', 'set' => $box + array( 'maxWidth' => 'var(--width-page)', 'gap' => 'var(--space-' . $gap . ')' ), 'children' => array_values( array_filter( $children ) ) ) ),
		);
	}

	private static function buttons( array $c, array $set = array() ) {
		$out = array();
		foreach ( array_slice( $c['buttons'], 0, 3 ) as $i => $b ) {
			$out[] = array( 'block' => 'button', 'text' => $b[0], 'classes' => array( $i ? 'btn-outline' : 'btn' ), 'set' => array( 'linkUrl' => $b[1] ?? '#' ) );
		}
		return $out ? self::div( $set + array( 'display' => 'flex', 'flexWrap' => 'wrap', 'gap' => 'var(--space-s)' ), $out ) : null;
	}

	/** A picture: a name of our photos, an id of the media library, or an address. */
	private static function picture( $picture, $ratio = '4/3', array $set = array(), $eager = false ) {
		$p = SNN_Patterns_Content::picture( $picture );
		if ( ! $p ) {
			return null;
		}
		return array( 'block' => 'image', 'text' => $p['alt'], 'set' => $set + $p['set'] + array( 'captionType' => 'none', 'width' => '100%', 'aspectRatio' => $ratio, 'objectFit' => 'cover', 'stretch' => true, 'borderRadius' => 'var(--radius-picture)', 'overflow' => 'hidden' ) + ( $eager ? array( 'loading' => 'eager' ) : array() ) );
	}

	private static function eyebrow( array $c, array $set = array() ) {
		return '' === $c['eyebrow'] ? null : self::t( 'p', $c['eyebrow'], $set + array( 'color' => 'var(--primary-text)', 'fontSize' => 'var(--text-s)', 'fontWeight' => '600' ) );
	}

	private static function intro( array $c, $tag, array $title = array(), array $set = array(), array $text = array() ) {
		return self::stack( array( self::eyebrow( $c ), '' === $c['title'] ? null : self::t( $tag, $c['title'], $title + array( 'textWrap' => 'balance' ) ), '' === $c['text'] ? null : self::soft( $c['text'], $text ) ), 's', $set + array( 'maxWidth' => 'var(--width-text)', 'marginLeft' => '0', 'marginRight' => '0' ) );
	}

	private static function two( array $children, $align = 'center' ) {
		return self::div( array( 'display' => 'grid', 'gridColumns' => 'repeat(auto-fit, minmax(min(100%, 340px), 1fr))', 'gap' => 'var(--space-xl)', 'alignItems' => $align, 'width' => '100%' ), $children );
	}

	/* ------------------------------------------------------------------
	 * Openers
	 * ---------------------------------------------------------------- */

	private static function hero_split( $c ) {
		return self::section( array( self::two( array( self::stack( array( self::intro( $c, 'h1', array(), array(), array( 'fontSize' => 'var(--text-l)' ) ), self::buttons( $c ) ), 'l' ), self::picture( $c['picture'], '4/3', array(), true ) ) ) ) );
	}

	private static function hero_centred( $c ) {
		$mid = array( 'textAlign' => 'center' );
		return self::section( array( self::stack( array( self::intro( $c, 'h1', $mid, $mid + array( 'marginLeft' => 'auto', 'marginRight' => 'auto' ), array( 'fontSize' => 'var(--text-l)' ) ), self::buttons( $c, array( 'justifyContent' => 'center' ) ) ), 'l', array( 'width' => '100%' ) ), self::picture( $c['picture'], '21/9', array(), true ) ), 'xl' );
	}

	private static function hero_large( $c ) {
		return self::section( array( self::eyebrow( $c ), self::t( 'h1', $c['title'], array( 'fontSize' => 'var(--text-display)', 'lineHeight' => '1', 'textWrap' => 'balance' ) ), self::two( array( self::soft( $c['text'], array( 'fontSize' => 'var(--text-l)' ) ), self::buttons( $c ) ) ) ), 'xl' );
	}

	private static function hero_card( $c ) {
		$area = array( 'gridArea' => 'stack' );
		$card = self::card( array( self::intro( $c, 'h1' ), self::buttons( $c ) ), 'm', $area + array( 'alignSelf' => 'flex-end', 'position' => 'relative', 'zIndex' => '1', 'marginTop' => 'var(--space-xl)', 'marginBottom' => 'var(--space-m)', 'marginLeft' => 'var(--space-m)', 'marginRight' => 'var(--space-m)', 'maxWidth' => '600px', 'boxShadowY' => '18px', 'boxShadowBlur' => '48px', 'boxShadowColor' => 'rgba(0, 0, 0, 0.18)' ) );
		return self::section( array( self::div( array( 'display' => 'grid', 'gridAreas' => '"stack"', 'gridColumns' => 'minmax(0, 1fr)', 'width' => '100%', 'minHeight' => '600px' ), array( self::picture( $c['picture'], 'auto', $area + array( 'height' => '100%', 'minHeight' => '100%' ), true ), $card ) ) ), 'l', array( 'paddingTop' => 'var(--space-l)' ) );
	}

	private static function hero_photo( $c ) {
		$p    = SNN_Patterns_Content::picture( $c['picture'] );
		$node = self::section( array( self::intro( $c, 'h1', array(), array(), array( 'fontSize' => 'var(--text-l)' ) ), self::buttons( $c ) ), 'l', array( 'position' => 'relative', 'isolation' => 'isolate', 'overflow' => 'hidden', 'minHeight' => 'min(80vh, 720px)', 'justifyContent' => 'flex-end' ) );
		if ( $p ) {
			// The picture is a block of its own under the text, so it is changed like every picture.
			array_unshift( $node['children'], array( 'block' => 'image', 'text' => $p['alt'], 'set' => $p['set'] + array( 'captionType' => 'none', 'loading' => 'eager', 'position' => 'absolute', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'width' => '100%', 'height' => '100%', 'objectFit' => 'cover', 'stretch' => true, 'zIndex' => '-2' ) ) );
			$node['css'] = "%root%::before {\n\tcontent: \"\";\n\tposition: absolute;\n\tinset: 0;\n\tz-index: -1;\n\tbackground: linear-gradient(to top, var(--background) 12%, color-mix(in srgb, var(--background) 86%, transparent) 62%, color-mix(in srgb, var(--background) 45%, transparent));\n}";
		}
		return $node;
	}

	/* ------------------------------------------------------------------
	 * Sections
	 * ---------------------------------------------------------------- */

	private static function item( $i, $big = false ) {
		return array( self::t( 'h3', $i[0] ?? '', $big ? array() : array( 'fontSize' => 'var(--text-l)', 'lineHeight' => '1.25' ) ), empty( $i[1] ) ? null : self::soft( $i[1] ) );
	}

	private static function services_cards( $c ) {
		return self::section( array( self::intro( $c, 'h2' ), self::grid( array_map( fn( $i ) => self::card( self::item( $i ) ), $c['items'] ) ) ) );
	}

	private static function services_bento( $c ) {
		$cards = array();
		foreach ( $c['items'] as $n => $i ) {
			$card = self::card( self::item( $i, 0 === $n ), 'xs', 0 === $n ? array( 'justifyContent' => 'flex-end', 'minHeight' => '280px' ) : array() );
			if ( 0 === $n ) {
				$card['css'] = "@media (min-width: 768px) {\n\t%root% {\n\t\tgrid-row: span " . max( 1, count( $c['items'] ) - 1 ) . ";\n\t}\n}";
			}
			$cards[] = $card;
		}
		$grid           = self::div( array( 'display' => 'grid', 'gridColumns' => '1.7fr 1fr', 'gap' => 'var(--space-m)', 'width' => '100%' ), $cards );
		$grid['tablet'] = array( 'gridColumns' => '1fr' );
		return self::section( array( self::intro( $c, 'h2' ), $grid ) );
	}

	private static function services_list( $c ) {
		return self::section( array( self::intro( $c, 'h2' ), self::div( array( 'width' => '100%' ), array_map( fn( $i ) => self::div( array( 'display' => 'grid', 'gridColumns' => 'repeat(auto-fit, minmax(min(100%, 300px), 1fr))', 'gap' => 'var(--space-xs) var(--space-l)', 'paddingTop' => 'var(--space-m)', 'paddingBottom' => 'var(--space-m)', 'borderTopWidth' => '1px', 'borderStyle' => 'solid', 'borderRightWidth' => '0', 'borderBottomWidth' => '0', 'borderLeftWidth' => '0', 'borderColor' => 'var(--line)' ), self::item( $i ) ), $c['items'] ) ) ) );
	}

	private static function story( $c, $left ) {
		$parts = array( self::stack( array( self::intro( $c, 'h2' ), self::buttons( $c ) ), 'l' ), self::picture( $c['picture'] ) );
		return self::section( array( self::two( $left ? array_reverse( $parts ) : $parts ) ) );
	}

	private static function story_right( $c ) {
		return self::story( $c, false );
	}

	private static function story_left( $c ) {
		return self::story( $c, true );
	}

	private static function steps_numbers( $c ) {
		$n = 0;
		return self::section( array( self::intro( $c, 'h2' ), self::grid( array_map( function ( $i ) use ( &$n ) {
			return self::stack( array_merge( array( self::t( 'span', (string) ++$n, array( 'fontSize' => 'var(--text-xl)', 'fontWeight' => '700', 'lineHeight' => '1', 'color' => 'var(--primary-text)', 'paddingBottom' => 'var(--space-s)', 'borderBottomWidth' => '1px', 'borderStyle' => 'solid', 'borderTopWidth' => '0', 'borderLeftWidth' => '0', 'borderRightWidth' => '0', 'borderColor' => 'var(--line)' ) ) ), self::item( $i ) ), 'xs' );
		}, $c['items'] ) ) ) );
	}

	private static function numbers( $c, array $set ) {
		$has = '' !== $c['title'] || '' !== $c['text'];
		return self::section( array( $has ? self::intro( $c, 'h2' ) : null, self::grid( array_map( fn( $i ) => self::stack( array( self::t( 'p', $i[0] ?? '', array( 'fontFamily' => 'var(--font-heading)', 'fontSize' => 'var(--text-display)', 'fontWeight' => '600', 'lineHeight' => '1', 'letterSpacing' => '-0.02em' ) ), self::soft( $i[1] ?? '' ) ), 'xs', $set ), $c['items'] ), '220px' ) ) );
	}

	private static function numbers_row( $c ) {
		return self::numbers( $c, array() );
	}

	private static function numbers_lines( $c ) {
		return self::numbers( $c, array( 'paddingTop' => 'var(--space-m)', 'borderTopWidth' => '1px', 'borderStyle' => 'solid', 'borderRightWidth' => '0', 'borderBottomWidth' => '0', 'borderLeftWidth' => '0', 'borderColor' => 'var(--text)' ) );
	}

	private static function quote( $c, $size, $card ) {
		$mid  = array( 'textAlign' => 'center' );
		$text = array( self::t( 'blockquote', $c['title'], $mid + array( 'fontFamily' => 'var(--font-heading)', 'fontSize' => $size, 'lineHeight' => '1.3', 'fontWeight' => '500', 'textWrap' => 'balance' ) ), '' === $c['text'] ? null : self::soft( $c['text'], $mid ) );
		$box  = array( 'maxWidth' => '900px', 'marginLeft' => 'auto', 'marginRight' => 'auto', 'width' => '100%' );
		return self::section( array( $card ? self::card( $text, 'm', $box ) : self::stack( $text, 'm', $box ) ) );
	}

	private static function quote_large( $c ) {
		return self::quote( $c, 'var(--text-xl)', false );
	}

	private static function quote_card( $c ) {
		return self::quote( $c, 'var(--text-l)', true );
	}

	private static function team_cards( $c ) {
		return self::section( array( self::intro( $c, 'h2' ), self::grid( array_map( fn( $i ) => self::stack( array( self::picture( $i[2] ?? '', '1/1' ), self::stack( self::item( $i ), 'xs' ) ), 's' ), $c['items'] ), '220px' ) ) );
	}

	private static function pricing_cards( $c ) {
		return self::section( array( self::intro( $c, 'h2' ), self::grid( array_map( fn( $i ) => self::card( array(
			self::t( 'h3', $i[0] ?? '', array( 'fontSize' => 'var(--text-l)' ) ),
			self::t( 'p', $i[1] ?? '', array( 'fontSize' => 'var(--text-xl)', 'fontWeight' => '700', 'lineHeight' => '1.2' ) ),
			self::div( array( 'margin' => '0', 'paddingTop' => '0', 'paddingBottom' => 'var(--space-s)', 'paddingRight' => '0', 'paddingLeft' => '1.2em', 'flexGrow' => '1' ), array_map( fn( $x ) => self::t( 'li', $x, array( 'color' => 'var(--text-soft)' ) ), (array) ( $i[2] ?? array() ) ), 'ul' ),
			empty( $i[3] ) ? null : array( 'block' => 'button', 'text' => $i[3][0], 'classes' => array( 'btn' ), 'set' => array( 'linkUrl' => $i[3][1] ?? '#', 'alignSelf' => 'flex-start' ) ),
		), 's' ), $c['items'] ) ) ) );
	}

	private static function pricing_list( $c ) {
		return self::section( array( self::intro( $c, 'h2' ), self::div( array( 'width' => '100%', 'margin' => '0', 'padding' => '0' ), array_map( fn( $i ) => array( 'css' => "%root% {\n\tlist-style: none;\n}" ) + self::div( array( 'display' => 'flex', 'justifyContent' => 'space-between', 'alignItems' => 'baseline', 'gap' => 'var(--space-m)', 'paddingTop' => 'var(--space-s)', 'paddingBottom' => 'var(--space-s)', 'borderBottomWidth' => '1px', 'borderStyle' => 'solid', 'borderTopWidth' => '0', 'borderRightWidth' => '0', 'borderLeftWidth' => '0', 'borderColor' => 'var(--line)' ), array(
			self::stack( array( self::t( 'p', $i[0] ?? '', array( 'fontWeight' => '600' ) ), empty( $i[2] ) ? null : self::soft( $i[2], array( 'fontSize' => 'var(--text-s)' ) ) ), 'xs' ),
			self::t( 'p', $i[1] ?? '', array( 'whiteSpace' => 'nowrap' ) ),
		), 'li' ), $c['items'] ), 'ul' ) ), 'l', array(), array( 'maxWidth' => '860px' ) );
	}

	private static function faq_columns( $c ) {
		return self::section( array( self::intro( $c, 'h2' ), self::div( array( 'display' => 'grid', 'gridColumns' => 'repeat(auto-fit, minmax(min(100%, 340px), 1fr))', 'gap' => 'var(--space-l) var(--space-xl)', 'width' => '100%' ), array_map( fn( $i ) => self::stack( self::item( $i ), 'xs' ), $c['items'] ) ) ) );
	}

	private static function gallery_grid( $c ) {
		return self::section( array( '' === $c['title'] ? null : self::intro( $c, 'h2' ), self::grid( array_map( fn( $p ) => self::picture( is_array( $p ) ? $p[0] : $p, '4/3' ), $c['items'] ), '280px' ) ) );
	}

	/* ------------------------------------------------------------------
	 * Contact and calls to action
	 * ---------------------------------------------------------------- */

	/** One way to reach you: label, text, address of the link. */
	private static function reach( $i ) {
		return array( self::t( 'h3', $i[0] ?? '', array( 'fontSize' => 'var(--text-s)', 'color' => 'var(--text-soft)', 'letterSpacing' => '0' ) ), self::ANYWHERE + self::t( 'p', $i[1] ?? '', array( 'fontSize' => 'var(--text-l)' ) + ( empty( $i[2] ) ? array() : array( 'linkUrl' => $i[2] ) ) ) );
	}

	private static function contact_cards( $c ) {
		return self::section( array( '' === $c['title'] ? null : self::intro( $c, 'h2' ), self::grid( array_map( fn( $i ) => self::card( self::reach( $i ) ), $c['items'] ) ) ) );
	}

	private static function contact_split( $c ) {
		return self::section( array( self::two( array( self::stack( array_merge( array( '' === $c['title'] ? null : self::intro( $c, 'h2' ) ), array_map( fn( $i ) => self::stack( self::reach( $i ), 'xs' ), $c['items'] ), array( self::buttons( $c ) ) ), 'm' ), self::picture( $c['picture'] ) ) ) ) );
	}

	private static function cta_row( $c ) {
		return self::section( array( self::div( array( 'display' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'space-between', 'alignItems' => 'center', 'gap' => 'var(--space-l)', 'width' => '100%' ), array( self::intro( $c, 'h2', array(), array( 'flexBasis' => '420px', 'flexGrow' => '1' ) ), self::buttons( $c ) ) ) ) );
	}

	private static function cta_centred( $c ) {
		$mid = array( 'textAlign' => 'center' );
		return self::section( array( self::intro( $c, 'h2', $mid, $mid + array( 'marginLeft' => 'auto', 'marginRight' => 'auto', 'width' => '100%' ) ), self::buttons( $c, array( 'justifyContent' => 'center', 'width' => '100%' ) ) ), 'm' );
	}

	/* ------------------------------------------------------------------
	 * Titles and text
	 * ---------------------------------------------------------------- */

	private static function title_plain( $c ) {
		return self::section( array( self::intro( $c, 'h1', array(), array(), array( 'fontSize' => 'var(--text-l)' ) ) ), 'l', array( 'paddingBottom' => '0' ) );
	}

	private static function text_plain( $c ) {
		$parts = array( '' === $c['title'] ? null : self::t( 'h1', $c['title'] ), '' === $c['text'] ? null : self::t( 'p', $c['text'] ) );
		foreach ( $c['items'] as $i ) {
			$parts[] = self::t( 'h2', $i[0], array( 'fontSize' => 'var(--text-xl)', 'marginTop' => 'var(--space-m)' ) );
			$parts[] = self::ANYWHERE + self::t( 'p', $i[1] ?? '' );
		}
		return self::section( $parts, 's', array(), array( 'maxWidth' => 'var(--width-text)' ) );
	}

	/* ------------------------------------------------------------------
	 * Header and footer. items: [ label, address ]
	 * ---------------------------------------------------------------- */

	private static function links( array $items, array $set ) {
		return array_map( fn( $i ) => self::t( 'span', $i[0], $set + array( 'linkUrl' => $i[1], 'color' => 'var(--text)' ) ), $items );
	}

	/** The logo of the website, or its name when there is none. */
	private static function brand( array $set = array() ) {
		return array(
			array( 'block' => 'image', 'text' => '{site_title}', 'set' => array( 'imageDynamic' => '{get_custom_logo:url}', 'captionType' => 'none', 'loading' => 'eager', 'linkTo' => 'url', 'linkUrl' => '{site_url}', 'width' => '150px', 'conditions' => snn_pattern_if( '{get_custom_logo:url}', 'empty_not' ) ) ),
			self::ANYWHERE + self::t( 'span', '{site_title}', $set + array( 'linkUrl' => '{site_url}', 'color' => 'var(--text)', 'fontFamily' => 'var(--font-heading)', 'fontSize' => 'var(--text-l)', 'fontWeight' => '700', 'lineHeight' => '1.2', 'conditions' => snn_pattern_if( '{get_custom_logo:url}', 'empty' ) ) ),
		);
	}

	/** Until the Menu block exists: links in a nav, folded behind a button on small screens. */
	private static function menu( array $items, array $set = array() ) {
		$nav = array( 'id' => 'main-menu', 'name' => __( 'Menu', 'snn' ) ) + self::div( $set + array( 'display' => 'flex', 'flexWrap' => 'wrap', 'alignItems' => 'center', 'gap' => 'var(--space-xs) var(--space-m)', 'customAttributes' => array( array( 'name' => 'aria-label', 'value' => __( 'Main menu', 'snn' ) ) ) ), self::links( $items, array( 'fontSize' => 'var(--text-s)', 'fontWeight' => '500' ) ), 'nav' );
		$nav['tablet'] = array( 'display' => 'none', 'width' => '100%' );
		$nav['css']    = "@media (max-width: 991px) {\n\t%root%.is-open {\n\t\tdisplay: flex;\n\t\tflex-direction: column;\n\t\talign-items: stretch;\n\t\tgap: 0;\n\t}\n\t%root% a {\n\t\tdisplay: block;\n\t\tpadding: 12px 0;\n\t\tborder-top: 1px solid var(--line);\n\t}\n}\n%root% a {\n\ttext-decoration: none;\n}\n%root% a:hover {\n\ttext-decoration: underline;\n\ttext-underline-offset: 0.3em;\n}";
		return array(
			array( 'block' => 'button', 'tag' => 'button', 'name' => __( 'Menu button', 'snn' ), 'text' => __( 'Menu', 'snn' ), 'classes' => array( 'btn-outline' ), 'set' => array( 'display' => 'none', 'interactions' => array( array( 'trigger' => 'click', 'action' => 'toggleClass', 'target' => 'main-menu', 'value' => 'is-open', 'state' => 'expanded' ) ) ), 'tablet' => array( 'display' => 'inline-flex' ) ),
			$nav,
		);
	}

	private static function bar( array $children, array $box ) {
		return self::section( $children, 'm', array( 'paddingTop' => 'var(--space-s)', 'paddingBottom' => 'var(--space-s)', 'borderBottomWidth' => '1px', 'borderStyle' => 'solid', 'borderTopWidth' => '0', 'borderRightWidth' => '0', 'borderLeftWidth' => '0', 'borderColor' => 'var(--line)' ), $box ) + array( 'tag' => 'div' );
	}

	private static function header_row( $c ) {
		return self::bar( array_merge( self::brand(), self::menu( $c['items'] ) ), array( 'flexDirection' => 'row', 'flexWrap' => 'wrap', 'alignItems' => 'center', 'justifyContent' => 'space-between' ) );
	}

	private static function header_centred( $c ) {
		return self::bar( array_merge( self::brand( array( 'fontSize' => 'var(--text-xl)' ) ), self::menu( $c['items'], array( 'justifyContent' => 'center' ) ) ), array( 'alignItems' => 'center', 'gap' => 'var(--space-s)' ) );
	}

	private static function footer_section( array $children, $gap = 'l', array $box = array() ) {
		return self::section( $children, $gap, array( 'paddingTop' => 'var(--space-xl)', 'paddingBottom' => 'var(--space-l)', 'fontSize' => 'var(--text-s)', 'borderTopWidth' => '1px', 'borderStyle' => 'solid', 'borderRightWidth' => '0', 'borderBottomWidth' => '0', 'borderLeftWidth' => '0', 'borderColor' => 'var(--line)' ), $box ) + array( 'tag' => 'div' );
	}

	private static function copyright( array $set = array() ) {
		return self::ANYWHERE + self::soft( '© {wp_date:Y} {site_title}', $set );
	}

	private static function footer_columns( $c ) {
		return self::footer_section( array(
			self::grid( array(
				self::stack( array_merge( self::brand(), array( '' === $c['text'] ? null : self::soft( $c['text'] ) ) ), 's' ),
				$c['contact'] ?? array() ? self::stack( array_map( fn( $i ) => self::ANYWHERE + self::soft( $i[1], empty( $i[2] ) ? array() : array( 'linkUrl' => $i[2] ) ), $c['contact'] ), 'xs' ) : null,
				self::stack( self::links( $c['items'], array() ), 'xs' ),
			), '220px' ),
			self::copyright(),
		), 'xl' );
	}

	private static function footer_simple( $c ) {
		$mid = array( 'textAlign' => 'center' );
		return self::footer_section( array_merge( self::brand(), array(
			self::div( array( 'display' => 'flex', 'flexWrap' => 'wrap', 'justifyContent' => 'center', 'gap' => 'var(--space-xs) var(--space-m)' ), self::links( $c['items'], array() ) ),
			$c['contact'] ?? array() ? self::ANYWHERE + self::soft( implode( ' · ', array_column( $c['contact'], 1 ) ), $mid ) : null,
			self::copyright( $mid ),
		) ), 'm', array( 'alignItems' => 'center' ) );
	}

	/* ------------------------------------------------------------------
	 * The block inserter
	 * ---------------------------------------------------------------- */

	public static function init() {
		// The patterns are made only when the editor asks for them, so no page of the website pays for them.
		add_filter( 'rest_pre_dispatch', function ( $result, $server, $request ) {
			if ( 0 === strpos( $request->get_route(), '/wp/v2/block-patterns/' ) ) {
				self::register();
			}
			return $result;
		}, 10, 3 );
		// WordPress 7.0 opens an inserted pattern in a mode where only its texts can be changed (owner, 20 Dec 2026: not here).
		add_filter( 'block_editor_settings_all', function ( $settings ) {
			$settings['disableContentOnlyForUnsyncedPatterns'] = true;
			return $settings;
		} );
	}

	public static function register() {
		static $done = false;
		if ( $done || ! SNN_Design_Kit::ready() ) {
			return;
		}
		$done = true;
		foreach ( self::categories() as $slug => $label ) {
			register_block_pattern_category( 'snn-' . $slug, array( 'label' => 'SNN: ' . $label ) );
		}
		foreach ( self::all() as $id => $p ) {
			$markup = self::markup( self::nodes( $id, SNN_Patterns_Content::example( $p[3] ), 'footer' === $p[1] ? 'dark' : 'light' ) );
			if ( ! is_wp_error( $markup ) ) {
				register_block_pattern( 'snn-library/' . $id, array( 'title' => $p[0], 'description' => $p[2], 'categories' => array( 'snn-' . $p[1] ), 'content' => $markup, 'viewportWidth' => 1280 ) + ( in_array( $p[1], array( 'header', 'footer' ), true ) ? array( 'blockTypes' => array( 'core/template-part/' . $p[1] ) ) : array() ) );
			}
		}
	}
}

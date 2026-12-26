<?php
/**
 * Text (snn/text): one element whose content is a rich text, with no inner blocks: a paragraph, a heading, a div or
 * a span. The editor side is editor.js in this folder (the rich text and its toolbar).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Text_Block extends SNN_Block {

	/** The tags a Text block offers: paragraphs and headings, a div and a span. */
	const TAGS = array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'li', 'blockquote', 'figcaption' );

	public static function definition() {
		return array(
			'name'  => 'snn/text',
			'title' => __( 'Text', 'snn' ),
			'tag'   => 'p',
			'tags'  => self::TAGS,
			'icon'  => 'editor-paragraph',
			'order' => 40,
			// Link to (backlog #12): the Link group; with the a tag the whole element is the link, with any other tag
			// the text is wrapped in an a inside it (a heading keeps its tag).
			'supports' => array( 'link' => true ),
		);
	}

	public static function attributes() {
		return array(
			'content'       => array( 'type' => 'string', 'default' => '' ),
			// Dynamic source (backlog #12): a dynamic tag such as {the_title} that replaces the text when set.
			'dynamicSource' => array( 'type' => 'string', 'default' => '' ),
		);
	}

	public static function translatable() {
		return array(
			'content' => 'rich',
			'dynamicSource' => 'rich',
		);
	}

	public static function clean( $raw ) {
		$source = is_array( $raw ) && is_string( $raw['dynamicSource'] ?? null ) ? trim( $raw['dynamicSource'] ) : '';
		return array(
			'content'       => is_array( $raw ) && is_string( $raw['content'] ?? null ) ? $raw['content'] : '',
			'dynamicSource' => mb_substr( $source, 0, 300 ),
		);
	}

	/** Tags that print whole paragraphs and blocks. A p cannot hold them (the browser closes it), so the element is a div. */
	const BLOCK_TAGS = '/\{(the_content|post_content|wp_list_comments|post_comments|(the_)?archive_description|term_description|cookie_list)\b|\{[^}]*\s@format:[uo]l|^\s*\{do_shortcode:[^{}]*\}\s*$/';

	public static function element( array $a, array $dyn ) {
		$text = '' !== ( $a['dynamicSource'] ?? '' ) ? $a['dynamicSource'] : $a['content'];
		return 'p' === $a['tagName'] && preg_match( self::BLOCK_TAGS, $text ) ? array( 'tag' => 'div' ) : array();
	}

	/**
	 * The text: the rich text the editor saved, with only the formats wp_kses_post allows (bold, italic, links and so
	 * on). Tags such as {the_title} are filled in when the page is shown, as WordPress prints them (dynamic-data.php).
	 */
	public static function render( array $a, array $dyn ) {
		$text = '' !== ( $a['dynamicSource'] ?? '' ) ? $a['dynamicSource'] : $a['content'];
		$html = SNN_Dynamic_Data::html( $text, $dyn );
		// Link to: with a tag other than a, the text is wrapped in a link inside the element.
		if ( 'a' !== ( $a['tagName'] ?? '' ) && '' !== ( $a['linkUrl'] ?? '' ) ) {
			$link = SNN_Block_Link::element_attrs( $a, $dyn );
			if ( $link ) {
				$attrs = '';
				foreach ( $link as $name => $value ) {
					$attrs .= ' ' . $name . '="' . esc_attr( $value ) . '"';
				}
				$html = '<a class="snn-text-link"' . $attrs . '>' . $html . '</a>';
			}
		}
		return $html;
	}
}

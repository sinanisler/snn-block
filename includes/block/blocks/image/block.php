<?php
/**
 * Image (snn/image): one picture from the media library, a dynamic value or a custom URL, with sources for other
 * breakpoints, the aspect ratio, object fit and position, a caption, loading, stretch and a link. The settings are the
 * Bricks image element's, without its overlay and without Unsplash.
 *
 * The engine draws the element around this picture, with its Style groups. The panel and the canvas are editor.js
 * in this folder, and the lightbox is front.js. The canvas draws the same picture: keep the two in step.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Image_Block extends SNN_Block {

	/** The HTML tags the element offers. figure is the default. */
	const TAGS = array( 'figure', 'div' );

	const CAPTION = array( 'none', 'attachment', 'custom' );
	const LOADING = array( 'lazy', 'eager' );

	/** Link to: none, a lightbox on the page, the attachment page, the media file, or a custom URL. */
	const LINK = array( 'none', 'lightbox', 'attachment', 'media', 'url' );

	/** A source's breakpoint: one of the two views of the panel (SNN_Style::view_widths()), or a custom media query. */
	const SOURCE = array( 'tablet', 'mobile', 'custom' );

	const MAX_SOURCES = 10;


	/**
	 * A custom media query: one or more (feature: value) conditions joined by and, with an optional media type first,
	 * such as (min-width: 1200px) or screen and (max-width: 600px). Anything else is dropped.
	 */
	const MEDIA = '/^(?:(?:all|screen|print|speech)\s+and\s+)?(?:\([a-z-]{1,30}\s*:\s*[a-z0-9.%-]{1,20}\)(?:\s+and\s+)?)+$/i';

	public static function definition() {
		return array(
			'name'  => 'snn/image',
			'title' => __( 'Image', 'snn' ),
			'tag'   => 'figure',
			'tags'  => self::TAGS,
			'icon'  => 'format-image',
			'order' => 50,
		);
	}

	/** The image is a figure, which browsers give a margin. A margin set in Style comes after this one and wins. */
	public static function element( array $a, array $dyn ) {
		return array( 'style' => array( 'margin:0' ) );
	}

	/** The lightbox script (front.js) is needed only by a picture that opens in the lightbox. */
	public static function uses_front( array $a ) {
		return 'lightbox' === $a['linkTo'];
	}

	/**
	 * Which photo searches the editor offers (Browse Pixabay, Browse Unsplash), and which the featured image offers:
	 * that one imports the pick, so it needs upload_files as well. No key is sent.
	 */
	public static function editor_data() {
		$providers = self::providers();
		$can_up    = current_user_can( 'upload_files' );
		return array(
			'providers' => $providers,
			'featured'  => array(
				'pixabay'  => $can_up && $providers['pixabay'],
				'unsplash' => $can_up && $providers['unsplash'],
			),
		);
	}

	/**
	 * The attributes, with their defaults. The engine registers them, and the editor gets the same list in its
	 * block definitions (see SNN_Block_Editor_Assets).
	 */
	public static function attributes() {
		return array(
			'imageId'        => array( 'type' => 'number', 'default' => 0 ),
			'imageUrl'       => array( 'type' => 'string', 'default' => '' ),
			'imageDynamic'   => array( 'type' => 'string', 'default' => '' ),
			'imageCustomUrl' => array( 'type' => 'string', 'default' => '' ),
			'sources'        => array( 'type' => 'array', 'default' => array() ),
			'captionType'    => array( 'type' => 'string', 'default' => 'attachment' ),
			'captionCustom'  => array( 'type' => 'string', 'default' => '' ),
			'loading'        => array( 'type' => 'string', 'default' => 'lazy' ),
			'stretch'        => array( 'type' => 'boolean', 'default' => false ),
			'linkTo'         => array( 'type' => 'string', 'default' => 'none' ),
			'linkUrl'        => array( 'type' => 'string', 'default' => '' ),
			'linkNewTab'     => array( 'type' => 'boolean', 'default' => false ),
			// From a photo search (image-search.php): the alt text of the photo, and where it came from (kept as data, not printed).
			'imageAlt'       => array( 'type' => 'string', 'default' => '' ),
			'imageSource'    => array( 'type' => 'object', 'default' => array() ),
			// The alt text of this use of the picture (dynamic tags work), and Decorative: an empty alt on purpose.
			'altText'        => array( 'type' => 'string', 'default' => '' ),
			'altDecorative'  => array( 'type' => 'boolean', 'default' => false ),
		);
	}

	/** The settings, cleaned: the right type, allowed values, and the defaults for anything missing. */
	public static function translatable() {
		return array(
			'altText' => 'text',
			'captionCustom' => 'text',
			'linkUrl' => 'url',
			'imageAlt' => 'none',
			'imageUrl' => 'none',
			'imageDynamic' => 'none',
			'imageCustomUrl' => 'none',
			'captionType' => 'none',
			'loading' => 'none',
			'linkTo' => 'none',
		);
	}

	public static function clean( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::attributes() as $key => $spec ) {
			$out[ $key ] = $raw[ $key ] ?? $spec['default'];
		}
		$out['imageId']        = absint( $out['imageId'] );
		$out['imageUrl']       = self::url( $out['imageUrl'] );
		$out['imageDynamic']   = self::text( $out['imageDynamic'], 300 );
		$out['imageCustomUrl'] = self::plain_text( $out['imageCustomUrl'], 2000 );
		$out['sources']        = self::clean_sources( $out['sources'] );
		$out['captionType']    = self::pick( $out['captionType'], self::CAPTION, 'attachment' );
		$out['captionCustom']  = self::plain_text( $out['captionCustom'], 300 );
		$out['loading']        = self::pick( $out['loading'], self::LOADING, 'lazy' );
		$out['stretch']        = self::flag( $out['stretch'] );
		$out['linkTo']         = self::pick( $out['linkTo'], self::LINK, 'none' );
		$out['linkUrl']        = self::plain_text( $out['linkUrl'], 2000 );
		$out['linkNewTab']     = self::flag( $out['linkNewTab'] );
		$out['imageAlt']       = self::plain_text( $out['imageAlt'], 300 );
		$out['imageSource']    = self::clean_source( $out['imageSource'] );
		$out['altText']        = self::plain_text( $out['altText'], 300 );
		$out['altDecorative']  = self::flag( $out['altDecorative'] );
		return $out;
	}

	/**
	 * The HTML inside the element: the picture (with its sources when there are any), the link around it, and the
	 * caption. Empty when there is no picture. $dyn is the loop's post, index and count, which the tags read.
	 */
	public static function render( array $a, array $dyn ) {
		$main = self::main_image( $a, $dyn );
		if ( null === $main ) {
			return '';
		}
		$html    = self::img_tag( $main, $a, self::img_style( $a ), self::alt( $a, $dyn, $main ) );
		$sources = self::sources_html( $a['sources'] );
		if ( '' !== $sources ) {
			$html = '<picture>' . $sources . $html . '</picture>';
		}
		$link = self::link( $a, $dyn, $main );
		if ( null !== $link ) {
			$href = esc_url( $link['href'] );
			if ( '' !== $href ) {
				$html = '<a href="' . $href . '"' . $link['attrs'] . '>' . $html . '</a>';
			}
		}
		$caption = self::caption( $a, $dyn, $main );
		if ( '' !== $caption ) {
			$html .= '<figcaption>' . esc_html( $caption ) . '</figcaption>';
		}
		return $html;
	}

	/**
	 * The picture: the dynamic value first (a URL or a tag such as {featured_image}), then the custom URL, then the
	 * picture from the library. Returns array( 'id' => attachment ID or 0, 'url' => a plain URL ), or null for none.
	 */
	private static function main_image( array $a, array $dyn ) {
		if ( '' !== $a['imageDynamic'] ) {
			$picture = self::from_url( SNN_Dynamic_Data::render( $a['imageDynamic'], $dyn, 'plain' ) );
			if ( $picture ) {
				return $picture;
			}
		}
		if ( '' !== $a['imageCustomUrl'] ) {
			$picture = self::from_url( SNN_Dynamic_Data::render( $a['imageCustomUrl'], $dyn, 'plain' ) );
			if ( $picture ) {
				return $picture;
			}
		}
		if ( $a['imageId'] && wp_attachment_is_image( $a['imageId'] ) ) {
			return array( 'id' => $a['imageId'], 'url' => '' );
		}
		return '' !== $a['imageUrl'] ? self::from_url( $a['imageUrl'] ) : null;
	}

	/**
	 * A URL as a picture, or null when the text is not one. It must be an absolute or protocol-relative address, or a
	 * root-relative path, so a tag that resolves to plain text (a title, say) gives no picture. An attachment of this
	 * site gets its sizes and alt text.
	 */
	private static function from_url( $url ) {
		$url = trim( (string) $url );
		if ( ! preg_match( '#^(https?:)?//|^/#i', $url ) ) {
			return null;
		}
		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return null;
		}
		$id = attachment_url_to_postid( $url );
		if ( $id && wp_attachment_is_image( $id ) ) {
			return array( 'id' => $id, 'url' => '' );
		}
		return array( 'id' => 0, 'url' => $url );
	}

	/**
	 * The alt text: empty when the picture is decorative; else the panel's Alt text (dynamic tags resolved); else the
	 * library's alt text for a library picture; else the alt kept from a photo search or an import (imageAlt).
	 */
	public static function alt( array $a, array $dyn, array $main ) {
		if ( $a['altDecorative'] ) {
			return '';
		}
		if ( '' !== $a['altText'] ) {
			$alt = trim( wp_strip_all_tags( SNN_Dynamic_Data::render( $a['altText'], $dyn, 'plain' ) ) );
			if ( '' !== $alt ) {
				return $alt;
			}
		}
		if ( $main['id'] ) {
			return trim( (string) get_post_meta( $main['id'], '_wp_attachment_image_alt', true ) );
		}
		return $a['imageAlt'];
	}

	/** The img element. A library picture comes from WordPress, with its sizes; the alt is always ours (alt()). */
	private static function img_tag( array $main, array $a, $style, $alt ) {
		if ( $main['id'] ) {
			return wp_get_attachment_image(
				$main['id'],
				'full',
				false,
				array(
					'alt'      => $alt,
					'loading'  => $a['loading'],
					'decoding' => 'async',
					'style'    => $style,
				)
			);
		}
		return '<img src="' . esc_url( $main['url'] ) . '" alt="' . esc_attr( $alt ) . '" loading="' . esc_attr( $a['loading'] ) . '" decoding="async" style="' . esc_attr( $style ) . '">';
	}

	/**
	 * The inline style of the picture: stretch, object fit and position, and the aspect ratio. Each value was checked
	 * by clean(). Vertical align top stops the gap under an inline picture. The display is not set here, because the
	 * accessibility widget (assets/js/snn-accessibility.js) clears the inline display of every image on the page.
	 */
	private static function img_style( array $a ) {
		$css = $a['stretch']
			? array( 'vertical-align:top', 'width:100%', 'height:100%', 'max-width:100%' )
			: array( 'vertical-align:top', 'max-width:100%', 'height:auto' );
		return implode( ';', $css );
	}

	/**
	 * The source elements of the picture. A named breakpoint is a max-width query of that view's width. The browser
	 * takes the first source that matches, so the narrowest comes first, then the custom queries in their order.
	 */
	private static function sources_html( array $sources ) {
		$widths = SNN_Style::view_widths();
		$named  = array();
		$custom = array();
		foreach ( $sources as $row ) {
			$url = $row['imageId'] && wp_attachment_is_image( $row['imageId'] ) ? wp_get_attachment_image_url( $row['imageId'], 'full' ) : $row['imageUrl'];
			if ( ! $url ) {
				continue;
			}
			if ( 'custom' === $row['breakpoint'] ) {
				$custom[] = array( 'media' => $row['media'], 'url' => $url );
			} else {
				$named[] = array( 'width' => (int) $widths[ $row['breakpoint'] ], 'url' => $url );
			}
		}
		usort(
			$named,
			function ( $x, $y ) {
				return $x['width'] <=> $y['width'];
			}
		);
		$html = '';
		foreach ( $named as $s ) {
			$html .= '<source media="(max-width: ' . $s['width'] . 'px)" srcset="' . esc_url( $s['url'] ) . '">';
		}
		foreach ( $custom as $s ) {
			$html .= '<source media="' . esc_attr( $s['media'] ) . '" srcset="' . esc_url( $s['url'] ) . '">';
		}
		return $html;
	}

	/**
	 * The link around the picture, or null for none. Lightbox opens the picture on the page (image-lightbox.js), and
	 * the other links open their page or file, in a new tab when set.
	 */
	private static function link( array $a, array $dyn, array $main ) {
		$full = $main['id'] ? (string) wp_get_attachment_url( $main['id'] ) : $main['url'];
		$new  = $a['linkNewTab'] ? ' target="_blank" rel="noopener"' : '';
		switch ( $a['linkTo'] ) {
			case 'lightbox':
				if ( '' === $full ) {
					return null;
				}
				return array( 'href' => $full, 'attrs' => ' data-snn-lightbox' );
			case 'media':
				return '' === $full ? null : array( 'href' => $full, 'attrs' => $new );
			case 'attachment':
				return $main['id'] ? array( 'href' => get_attachment_link( $main['id'] ), 'attrs' => $new ) : null;
			case 'url':
				$href = trim( SNN_Dynamic_Data::render( $a['linkUrl'], $dyn, 'plain' ) );
				return '' === $href ? null : array( 'href' => $href, 'attrs' => $new );
		}
		return null;
	}

	/** The caption: the attachment's caption, or the custom caption (with its tags filled in). */
	private static function caption( array $a, array $dyn, array $main ) {
		if ( 'attachment' === $a['captionType'] ) {
			return $main['id'] ? trim( (string) wp_get_attachment_caption( $main['id'] ) ) : '';
		}
		if ( 'custom' === $a['captionType'] ) {
			return trim( SNN_Dynamic_Data::render( $a['captionCustom'], $dyn, 'plain' ) );
		}
		return '';
	}

	/** Where a searched photo came from: the provider, and for Unsplash the photographer and links. Kept as data, never printed. */
	private static function clean_source( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		if ( 'unsplash' !== ( $raw['provider'] ?? '' ) ) {
			return array(
				'provider'  => '',
				'author'    => '',
				'authorUrl' => '',
				'photoUrl'  => '',
			);
		}
		return array(
			'provider'  => 'unsplash',
			'author'    => self::text( $raw['author'] ?? '', 120 ),
			'authorUrl' => self::unsplash_url( $raw['authorUrl'] ?? '' ),
			'photoUrl'  => self::unsplash_url( $raw['photoUrl'] ?? '' ),
		);
	}

	/** An https link on unsplash.com or one of its subdomains, or '' for anything else. */
	private static function unsplash_url( $value ) {
		$value = is_string( $value ) ? esc_url_raw( $value ) : '';
		return preg_match( '#^https://([a-z0-9-]+\.)*unsplash\.com/#i', $value ) ? $value : '';
	}

	/**
	 * Which photo searches the editor offers. A provider is on when its integration is loaded and its key is saved.
	 * The keys themselves are never sent to the editor.
	 */
	public static function providers() {
		return array(
			'pixabay'  => class_exists( 'SNN_Pixabay' ) && '' !== (string) get_option( 'snn_pixabay_api_key', '' ),
			'unsplash' => class_exists( 'SNN_Unsplash' ) && SNN_Unsplash::configured(),
		);
	}

	/** The sources, cleaned: a breakpoint, a media query for a custom one, and an image (library or URL). Rows without an image are dropped. */
	private static function clean_sources( $rows ) {
		$out  = array();
		$rows = is_array( $rows ) ? array_slice( array_values( $rows ), 0, self::MAX_SOURCES ) : array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( is_string( $row['breakpoint'] ?? null ) && 0 === strpos( $row['breakpoint'], 'bp-' ) && ! isset( SNN_Style::view_widths()[ $row['breakpoint'] ] ) ) {
				continue; // A breakpoint the site removed: its picture must not move to another view.
			}
			$kind  = self::pick( $row['breakpoint'] ?? '', array_merge( self::SOURCE, array_keys( SNN_Style::view_widths() ) ), 'tablet' );
			$media = 'custom' === $kind ? self::matching( $row['media'] ?? '', self::MEDIA ) : '';
			$id    = absint( $row['imageId'] ?? 0 );
			$url   = self::url( $row['imageUrl'] ?? '' );
			if ( ( ! $id && '' === $url ) || ( 'custom' === $kind && '' === $media ) ) {
				continue;
			}
			$out[] = array(
				'breakpoint' => $kind,
				'media'      => $media,
				'imageId'    => $id,
				'imageUrl'   => $url,
			);
		}
		return $out;
	}

	/** The trimmed value when it matches the pattern, or '' when it does not. */
	private static function matching( $value, $pattern ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_match( $pattern, $value ) ? $value : '';
	}

}

<?php
/**
 * The texts of a post.
 *
 * One walk over the blocks finds them (segments()) and writes them back (apply()), so both always agree on the keys.
 * A key is the block's htmlId, '|' and the field: content, linkUrl, attr:title, props.p_title,
 * props.p_link.linkUrl. A second block with the same ID gets #2. Post fields are post:title, post:excerpt and
 * meta:<key>. The texts of a component's variants are variant:<property>.<choice>.<node>|<path>.
 * WordPress's own blocks, plugin blocks and classic content have no lasting IDs: their HTML is cut into the pieces
 * people read, and a piece is known by its text (text:<hash>). It keeps its translation wherever it moves, and shows the
 * source again when it is rewritten.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Document {

	/** Custom attributes whose value is read by people. */
	const ATTRIBUTES = array( 'title', 'aria-label', 'placeholder', 'alt' );

	/** Post types that are parts of pages: no title, excerpt or SEO fields of their own. */
	const PARTS = array( 'snn_component', 'wp_block', 'wp_template_part', 'wp_template', 'wp_navigation' );

	/** What the text settings of a component can hold: attribute => type. */
	const PROPS = array(
		'content'       => 'rich',
		'text'          => 'rich',
		'dynamicSource' => 'rich',
		'altText'       => 'text',
		'captionCustom' => 'text',
		'linkAriaLabel' => 'text',
		'linkUrl'       => 'url',
	);

	/** Tags that stand inside a sentence. Any other tag ends the piece of text before it. */
	const INLINE = array( 'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'img', 'ins', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strike', 'strong', 'sub', 'sup', 'time', 'tt', 'u', 'var', 'wbr' );
	/** Tags whose inside is not text. */
	const CLOSED = array( 'script', 'style', 'svg', 'textarea', 'iframe', 'template', 'noscript' );
	/** Blocks whose HTML is code, as in the Code block. */
	const CODE = array( 'core/html', 'core/shortcode', 'core/code' );
	/** Texts that WordPress's own blocks keep in their settings instead of their HTML. */
	const CORE_ATTRS = array(
		'core/search'                    => array( 'label', 'placeholder', 'buttonText' ),
		'core/read-more'                 => array( 'content' ),
		'core/post-excerpt'              => array( 'moreText' ),
		'core/query-pagination-previous' => array( 'label' ),
		'core/query-pagination-next'     => array( 'label' ),
		'core/comments-pagination-previous' => array( 'label' ),
		'core/comments-pagination-next'  => array( 'label' ),
		'core/navigation-link'           => array( 'label', 'title', 'description', 'url' ),
		'core/navigation-submenu'        => array( 'label', 'title', 'description', 'url' ),
		'core/home-link'                 => array( 'label' ),
		'core/social-link'               => array( 'label' ),
		'core/post-navigation-link'      => array( 'label' ),
		'core/post-terms'                => array( 'prefix', 'suffix' ),
		'core/post-author'               => array( 'byline' ),
	);
	/** The same for WooCommerce's blocks (cart, checkout, mini cart), whichever they are. */
	const SHOP_ATTRS = array( 'title', 'description', 'label', 'buttonLabel', 'buttonText', 'cartButtonLabel', 'checkoutButtonLabel', 'placeOrderButtonLabel', 'placeholder' );
	/** Settings of other blocks that hold formatting or an address; the rest is plain text. */
	const ATTR_TYPES = array( 'label' => 'rich', 'description' => 'rich', 'url' => 'url' );

	/** key => array( type, value (as saved), label, group ). */
	public static function segments( WP_Post $post ) {
		$out = array();
		$add = function ( $key, $type, $value, $label, $group ) use ( &$out ) {
			$value = (string) $value;
			if ( 'url' === $type ) {
				$trim = trim( $value );
				if ( '' === $trim || '#' === $trim[0] || preg_match( '/^\{[^{}]*\}$/', $trim ) ) {
					return;
				}
			} elseif ( ! SNN_TR_Text::has_words( $value ) ) {
				return;
			}
			$out[ $key ] = compact( 'type', 'value', 'label', 'group' );
		};

		if ( ! in_array( $post->post_type, self::PARTS, true ) ) {
			$page = __( 'Page', 'snn' );
			$add( 'post:title', 'text', $post->post_title, __( 'Title', 'snn' ), $page );
			if ( SNN_TR_Paths::has_path( $post ) ) {
				$out['post:slug'] = array( 'type' => 'slug', 'value' => rawurldecode( $post->post_name ), 'label' => __( 'Address', 'snn' ), 'group' => $page );
			}
			$add( 'post:excerpt', 'text', $post->post_excerpt, __( 'Excerpt', 'snn' ), $page );
			$add( 'meta:_snn_seo_title', 'text', get_post_meta( $post->ID, '_snn_seo_title', true ), __( 'SEO title', 'snn' ), $page );
			$add( 'meta:_snn_seo_description', 'text', get_post_meta( $post->ID, '_snn_seo_description', true ), __( 'SEO description', 'snn' ), $page );
			$add( 'meta:_snn_seo_social_title', 'text', get_post_meta( $post->ID, '_snn_seo_social_title', true ), __( 'Title when shared', 'snn' ), $page );
			$add( 'meta:_snn_seo_social_description', 'text', get_post_meta( $post->ID, '_snn_seo_social_description', true ), __( 'Text when shared', 'snn' ), $page );
		}

		SNN_TR_Fields::segments( $post, $add );

		$blocks = parse_blocks( $post->post_content );
		self::walk(
			$blocks,
			function ( $fields, $label, $group ) use ( $add ) {
				foreach ( $fields as $f ) {
					$add( $f['key'], $f['type'], $f['value'], $label . ' · ' . $f['label'], $group );
				}
				return null;
			},
			function ( $type, $value, $label, $group ) use ( $add ) {
				$add( self::text_key( $type, $value ), $type, $value, $label, $group );
				return null;
			}
		);
		if ( SNN_Components::POST_TYPE === $post->post_type ) {
			self::variants(
				SNN_Components::props( $post->ID ),
				function ( $key, $type, $value, $label ) use ( $add ) {
					$add( $key, $type, $value, $label, __( 'Variants', 'snn' ) );
					return null;
				}
			);
		}
		return $out;
	}

	/** key => source value of the block texts (no post fields). */
	public static function segments_of( array $blocks ) {
		$out = array();
		self::walk(
			$blocks,
			function ( $fields ) use ( &$out ) {
				foreach ( $fields as $f ) {
					$out[ $f['key'] ] = $f['value'];
				}
				return null;
			},
			function ( $type, $value ) use ( &$out ) {
				$out[ self::text_key( $type, $value ) ] = $value;
				return null;
			}
		);
		return $out;
	}

	/** The blocks with translations (key => stored target) written in. */
	public static function apply( array $blocks, array $targets ) {
		self::walk(
			$blocks,
			function ( $fields, $label, $group, $attrs ) use ( $targets ) {
				$changed = false;
				foreach ( $fields as $f ) {
					$new = self::target( $targets, $f['key'], $f['type'], $f['value'] );
					if ( null !== $new ) {
						$attrs   = self::write( $attrs, $f['path'], $new );
						$changed = true;
					}
				}
				return $changed ? $attrs : null;
			},
			function ( $type, $value ) use ( $targets ) {
				return self::target( $targets, self::text_key( $type, $value ), $type, $value );
			}
		);
		return $blocks;
	}

	/** The blocks with $fn( key, type, value ) in place of each text; null keeps it. */
	public static function rewrite( array $blocks, callable $fn ) {
		self::walk(
			$blocks,
			function ( $fields, $label, $group, $attrs ) use ( $fn ) {
				$changed = false;
				foreach ( $fields as $f ) {
					$new = $fn( $f['key'], $f['type'], $f['value'] );
					if ( null !== $new ) {
						$attrs   = self::write( $attrs, $f['path'], $new );
						$changed = true;
					}
				}
				return $changed ? $attrs : null;
			},
			function ( $type, $value ) use ( $fn ) {
				return $fn( self::text_key( $type, $value ), $type, $value );
			}
		);
		return $blocks;
	}

	/** The same for the texts a component's variants set. */
	public static function rewrite_variants( array $props, callable $fn ) {
		return self::variants( $props, $fn );
	}

	/** A component's properties with the translated texts of its variants. */
	public static function apply_variants( array $props, array $targets ) {
		return self::variants(
			$props,
			function ( $key, $type, $value ) use ( $targets ) {
				return self::target( $targets, $key, $type, $value );
			}
		);
	}

	/** The translation as it is written into the page, or null to keep the source. */
	private static function target( array $targets, $key, $type, $value ) {
		$new = $targets[ $key ] ?? '';
		if ( '' !== $new && 'rich' === $type ) {
			$new = (string) SNN_TR_Text::join( $new, $value );
		}
		return '' === $new || $new === $value ? null : $new;
	}

	/** The texts of some HTML that is not in a block: calls $swap( type, text, attribute name ), returns it with the answers. */
	public static function html( $html, callable $swap ) {
		return self::html_texts( $html, function ( $type, $text, $more = '' ) use ( $swap ) {
			return $swap( $type, $text, $more );
		} );
	}

	public static function text_key( $type, $value ) {
		return 'text:' . md5( $type . $value );
	}

	/** Calls $fn( key, type, value, label ) for every text a variant's choice sets; returns the properties with its answers. */
	private static function variants( array $props, callable $fn ) {
		foreach ( $props as &$prop ) {
			if ( 'variant' !== $prop['type'] ) {
				continue;
			}
			foreach ( $prop['options'] as &$option ) {
				$label = $prop['label'] . ' · ' . $option['label'];
				foreach ( $option['sets'] as &$set ) {
					$parts = explode( '.', $set['path'] );
					$last  = end( $parts );
					$key   = 'variant:' . $prop['id'] . '.' . $option['value'] . '.' . $set['node'] . '|' . $set['path'];
					if ( isset( self::PROPS[ $last ] ) && is_string( $set['value'] ) ) {
						$set['value'] = $fn( $key, self::PROPS[ $last ], $set['value'], $label ) ?? $set['value'];
					} elseif ( ( '@link' === $last || '@image' === $last ) && is_array( $set['value'] ) ) {
						foreach ( array_intersect_key( self::PROPS, $set['value'] ) as $sub => $type ) {
							if ( is_string( $set['value'][ $sub ] ) ) {
								$set['value'][ $sub ] = $fn( $key . '.' . $sub, $type, $set['value'][ $sub ], $label ) ?? $set['value'][ $sub ];
							}
						}
					}
				}
				unset( $set );
			}
			unset( $option );
		}
		unset( $prop );
		return $props;
	}

	private static function write( array $attrs, $path, $value ) {
		if ( 'library:caption' === $path ) {
			$attrs['captionType']   = 'custom';
			$attrs['captionCustom'] = $value;
			return $attrs;
		}
		if ( 0 === strpos( $path, 'attr:' ) ) {
			$name = substr( $path, 5 );
			foreach ( (array) ( $attrs['customAttributes'] ?? array() ) as $i => $row ) {
				if ( strtolower( trim( (string) ( $row['name'] ?? '' ) ) ) === $name ) {
					$attrs['customAttributes'][ $i ]['value'] = $value;
				}
			}
			return $attrs;
		}
		$ref = &$attrs;
		foreach ( explode( '.', $path ) as $p ) {
			if ( ! is_array( $ref ) ) {
				$ref = array();
			}
			$ref = &$ref[ $p ];
		}
		$ref = $value;
		unset( $ref );
		return $attrs;
	}

	/**
	 * Calls $fn( fields, block label, group, attributes ) for every SNN block with text; it returns new attributes or null.
	 * Calls $html( type, value, label, group ) for every text of the other blocks; it returns the new text or null.
	 */
	private static function walk( array &$blocks, callable $fn, callable $html ) {
		$seen    = array();
		$section = 0;
		foreach ( $blocks as &$top ) {
			if ( empty( $top['blockName'] ) ) {
				// Classic content: HTML outside any block.
				self::visit( $top, $fn, $html, $seen, __( 'Page content', 'snn' ), '0' );
				continue;
			}
			++$section;
			/* translators: %d: number of a top-level part of the page */
			self::visit( $top, $fn, $html, $seen, sprintf( __( 'Section %d', 'snn' ), $section ), (string) $section );
		}
		unset( $top );
	}

	private static function visit( array &$block, callable $fn, callable $html, array &$seen, $group, $position ) {
		$name = (string) $block['blockName'];
		if ( 0 === strpos( $name, 'snn/' ) ) {
			$attrs = is_array( $block['attrs'] ) ? $block['attrs'] : array();
			if ( SNN_Components::BLOCK !== $name && SNN_Components::SLOT !== $name && isset( SNN_Blocks::definitions()[ $name ] ) ) {
				// Old attribute shapes are brought up to date first, so a translation is written where it is read.
				$attrs          = SNN_Block_Migrations::run( $attrs, SNN_Blocks::class_of( $name ) );
				$block['attrs'] = $attrs;
			}
			$id          = ! empty( $attrs['htmlId'] ) && is_string( $attrs['htmlId'] ) ? $attrs['htmlId'] : '@' . $position;
			$seen[ $id ] = ( $seen[ $id ] ?? 0 ) + 1;
			$base        = $seen[ $id ] > 1 ? $id . '#' . $seen[ $id ] : $id;

			list( $label, $fields ) = self::fields( $name, $attrs );
			if ( $fields ) {
				foreach ( $fields as &$f ) {
					$f['key'] = $base . '|' . $f['path'];
				}
				unset( $f );
				$new = $fn( $fields, $label, $group, $attrs );
				if ( null !== $new ) {
					$block['attrs'] = $new;
				}
			}
		} elseif ( ! in_array( $name, self::CODE, true ) ) {
			self::other_block( $block, $name, $html, $group );
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$i = 0;
			foreach ( $block['innerBlocks'] as &$inner ) {
				self::visit( $inner, $fn, $html, $seen, $group, $position . '.' . ( ++$i ) );
			}
			unset( $inner );
		}
	}

	/** The texts of a block that is not ours: its HTML and, for some, its settings. */
	private static function other_block( array &$block, $name, callable $html, $group ) {
		$type  = '' !== $name ? WP_Block_Type_Registry::get_instance()->get_registered( $name ) : null;
		$label = $type && $type->title ? $type->title : __( 'Text', 'snn' );
		$swap  = function ( $kind, $value, $more = '' ) use ( $html, $label, $group ) {
			return $html( $kind, $value, '' !== $more ? $label . ' · ' . $more : $label, $group );
		};
		foreach ( $block['innerContent'] as &$chunk ) {
			if ( is_string( $chunk ) ) {
				$chunk = self::html_texts( $chunk, $swap );
			}
		}
		unset( $chunk );
		$menu = 0 === strpos( $name, 'core/navigation-' );
		foreach ( self::CORE_ATTRS[ $name ] ?? ( 0 === strpos( $name, 'woocommerce/' ) ? self::SHOP_ATTRS : array() ) as $attr ) {
			$value = $block['attrs'][ $attr ] ?? '';
			$kind  = $menu ? ( self::ATTR_TYPES[ $attr ] ?? 'text' ) : 'text';
			if ( is_string( $value ) && '' !== $value && ( 'url' === $kind || SNN_TR_Text::has_words( $value ) ) ) {
				$block['attrs'][ $attr ] = $swap( $kind, $value, $attr ) ?? $value;
			}
		}
	}

	/** Calls $swap( type, value, attribute name ) for each piece of text of some HTML; returns it with the answers. */
	private static function html_texts( $html, callable $swap ) {
		if ( ! preg_match( '/\p{L}/u', $html ) ) {
			return $html;
		}
		$out    = '';
		$run    = '';
		$closed = '';
		$flush  = function () use ( &$out, &$run, $swap ) {
			$out .= self::html_run( $run, $swap );
			$run  = '';
		};
		foreach ( wp_html_split( $html ) as $i => $part ) {
			if ( '' !== $closed ) {
				$out .= $part;
				if ( $i % 2 && preg_match( '#^</' . $closed . '\b#i', $part ) ) {
					$closed = '';
				}
				continue;
			}
			if ( 0 === $i % 2 ) {
				// An empty line starts a new paragraph in classic content.
				foreach ( preg_split( '/(\r?\n[ \t]*\r?\n)/', $part, -1, PREG_SPLIT_DELIM_CAPTURE ) as $k => $piece ) {
					if ( $k % 2 ) {
						$flush();
						$out .= $piece;
					} else {
						$run .= $piece;
					}
				}
				continue;
			}
			$tag = preg_match( '#^</?([a-z][a-z0-9-]*)#i', $part, $m ) ? strtolower( $m[1] ) : '';
			if ( in_array( $tag, self::INLINE, true ) || ( '' === $tag && ! preg_match( '/^<[!?]/', $part ) ) ) {
				$run .= $part;
				continue;
			}
			$flush();
			$out .= $part;
			if ( in_array( $tag, self::CLOSED, true ) && '/' !== $part[1] && '/>' !== substr( $part, -2 ) ) {
				$closed = $tag;
			}
		}
		$flush();

		// The labels in its tags.
		$parts = wp_html_split( $out );
		foreach ( $parts as $i => &$part ) {
			if ( $i % 2 && preg_match( '/^<[a-z]/i', $part ) ) {
				$part = preg_replace_callback(
					'/(\s(' . implode( '|', self::ATTRIBUTES ) . ')=")([^"]+)"/i',
					function ( $m ) use ( $swap ) {
						$value = html_entity_decode( $m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
						$new   = SNN_TR_Text::has_words( $value ) ? $swap( 'text', $value, strtolower( $m[2] ) ) : null;
						return null === $new ? $m[0] : $m[1] . esc_attr( $new ) . '"';
					},
					$part
				);
			}
		}
		unset( $part );
		return implode( '', $parts );
	}

	/** One piece of text with its inline tags. Tags around all of it, such as a button's link, stay out of the translation. */
	private static function html_run( $run, callable $swap ) {
		// A shortcode on its own is not a text.
		if ( ! SNN_TR_Text::has_words( preg_replace( '/\[[^\]]*\]/', '', $run ) ) ) {
			return $run;
		}
		$before = '';
		$after  = '';
		do {
			preg_match( '/^(\s*)(.*?)(\s*)$/s', $run, $m );
			$before .= $m[1];
			$after   = $m[3] . $after;
			$run     = $m[2];
			$split   = SNN_TR_Text::split( $run );
			$around  = preg_match( '#^<(\d+)>.*</\1>$#s', $split['text'], $n );
			if ( $around ) {
				$open    = $split['tags'][ '<' . $n[1] . '>' ];
				$close   = $split['tags'][ '</' . $n[1] . '>' ];
				$before .= $open;
				$after   = $close . $after;
				$run     = substr( $run, strlen( $open ), -strlen( $close ) );
			}
		} while ( $around );

		// HTML that does not come back the same (a tag closed in another piece) is left alone.
		$plain = function ( $v ) {
			return html_entity_decode( (string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		};
		if ( $plain( SNN_TR_Text::join( $split['text'], $run ) ) !== $plain( $run ) ) {
			return $before . $run . $after;
		}
		return $before . ( $swap( 'rich', $run ) ?? $run ) . $after;
	}

	/** The text fields of one block: array( label, list of array( path, type, value, label ) ). */
	private static function fields( $name, array $attrs ) {
		$fields = array();
		$field  = function ( $path, $type, $value, $label ) use ( &$fields ) {
			if ( is_string( $value ) && '' !== $value ) {
				$fields[] = compact( 'path', 'type', 'value', 'label' );
			}
		};

		if ( SNN_Components::BLOCK === $name ) {
			self::component_fields( $attrs, $field );
			return array( __( 'Component', 'snn' ), $fields );
		}
		if ( ! isset( SNN_Blocks::definitions()[ $name ] ) ) {
			return array( '', array() );
		}
		$def   = SNN_Blocks::definition( $name );
		$clean = SNN_Blocks::clean( $attrs, $name ); // Values and defaults, as the page renders them.
		$types = (array) call_user_func( array( $def['class'], 'translatable' ) );
		if ( $def['supports']['link'] ) {
			$types += SNN_Block_Link::translatable();
		}
		$labels = array(
			'content'       => __( 'Text', 'snn' ),
			'dynamicSource' => __( 'Text', 'snn' ),
			'text'          => __( 'Text', 'snn' ),
			'altText'       => __( 'Alt text', 'snn' ),
			'captionCustom' => __( 'Caption', 'snn' ),
			'linkUrl'       => __( 'Link address', 'snn' ),
			'linkAriaLabel' => __( 'Accessible label', 'snn' ),
		);
		foreach ( $types as $key => $type ) {
			if ( 'none' === $type ) {
				continue;
			}
			$value = $clean[ $key ] ?? '';
			// Only what the page shows.
			if ( 'content' === $key && ! empty( $clean['dynamicSource'] ) ) {
				continue;
			}
			if ( 'snn/image' === $name ) {
				if ( 'captionCustom' === $key && 'custom' !== $clean['captionType'] ) {
					continue;
				}
				if ( 'linkUrl' === $key && 'url' !== $clean['linkTo'] ) {
					continue;
				}
				if ( 'altText' === $key ) {
					if ( $clean['altDecorative'] ) {
						continue;
					}
					if ( '' === $value ) {
						// The alt text the page falls back to: the library's, or the one kept from an import.
						$value = $clean['imageId'] ? (string) get_post_meta( $clean['imageId'], '_wp_attachment_image_alt', true ) : $clean['imageAlt'];
					}
				}
			}
			$field( $key, $type, $value, $labels[ $key ] ?? $key );
		}
		// The caption of the media library, which an image shows unless told otherwise.
		if ( 'snn/image' === $name && 'attachment' === $clean['captionType'] && $clean['imageId'] && '' === $clean['imageDynamic'] && '' === $clean['imageCustomUrl'] ) {
			$field( 'library:caption', 'text', trim( (string) wp_get_attachment_caption( $clean['imageId'] ) ), __( 'Caption', 'snn' ) );
		}
		foreach ( $clean['customAttributes'] as $row ) {
			if ( in_array( $row['name'], self::ATTRIBUTES, true ) ) {
				$field( 'attr:' . $row['name'], 'text', $row['value'], $row['name'] );
			}
		}
		return array( $def['title'], $fields );
	}

	/** The texts an instance of a component sets itself. Its master's own texts are translated on the master. */
	private static function component_fields( array $attrs, callable $field ) {
		$values = is_array( $attrs['props'] ?? null ) ? $attrs['props'] : array();
		if ( ! $values ) {
			return;
		}
		$master = (int) ( $attrs['componentId'] ?? 0 );
		foreach ( SNN_Components::props( $master ) as $prop ) {
			$id = $prop['id'];
			if ( 'variant' === $prop['type'] || ! isset( $values[ $id ] ) ) {
				continue;
			}
			$sets = self::prop_sets( $master, $prop );
			if ( isset( self::PROPS[ $sets ] ) && is_string( $values[ $id ] ) ) {
				$field( 'props.' . $id, self::PROPS[ $sets ], $values[ $id ], $prop['label'] );
			} elseif ( ( '@link' === $sets || '@image' === $sets ) && is_array( $values[ $id ] ) ) {
				foreach ( '@link' === $sets ? array( 'linkUrl', 'linkAriaLabel' ) : array( 'altText' ) as $sub ) {
					$field( 'props.' . $id . '.' . $sub, self::PROPS[ $sub ], $values[ $id ][ $sub ] ?? '', $prop['label'] );
				}
			}
		}
	}

	/** The attribute with text that a property sets in the end, also through components inside its component. '' for none. */
	private static function prop_sets( $master, array $prop, $depth = 0 ) {
		foreach ( $prop['bindings'] as $binding ) {
			$parts = explode( '.', $binding['path'] );
			$last  = end( $parts );
			if ( isset( self::PROPS[ $last ] ) || '@link' === $last || '@image' === $last ) {
				return $last;
			}
			if ( 'props' !== $parts[0] || $depth >= SNN_Components::MAX_DEPTH ) {
				continue;
			}
			$post  = get_post( $master );
			$inner = $post ? (int) SNN_Components::master_value( parse_blocks( $post->post_content ), $binding['node'], 'componentId' ) : 0;
			foreach ( $inner ? SNN_Components::props( $inner ) : array() as $p ) {
				$found = $p['id'] === $last ? self::prop_sets( $inner, $p, $depth + 1 ) : '';
				if ( '' !== $found ) {
					return $found;
				}
			}
		}
		return '';
	}
}

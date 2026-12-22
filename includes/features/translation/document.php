<?php
/**
 * The texts of a post.
 *
 * One walk over the blocks finds them (segments()) and writes them back (apply()), so both always agree on the keys.
 * A key is the block's htmlId, '|' and the field: content, linkUrl, attr:title, props.p_title,
 * props.p_link.linkUrl. A second block with the same ID gets #2. Post fields are post:title, post:excerpt and
 * meta:<key>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Document {

	/** Custom attributes whose value is read by people. */
	const ATTRIBUTES = array( 'title', 'aria-label', 'placeholder', 'alt' );

	/** Post types that are parts of pages: no title, excerpt or SEO fields of their own. */
	const PARTS = array( 'snn_component', 'wp_block', 'wp_template_part' );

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
			$add( 'post:excerpt', 'text', $post->post_excerpt, __( 'Excerpt', 'snn' ), $page );
			$add( 'meta:_snn_seo_title', 'text', get_post_meta( $post->ID, '_snn_seo_title', true ), __( 'SEO title', 'snn' ), $page );
			$add( 'meta:_snn_seo_description', 'text', get_post_meta( $post->ID, '_snn_seo_description', true ), __( 'SEO description', 'snn' ), $page );
			$add( 'meta:_snn_seo_social_title', 'text', get_post_meta( $post->ID, '_snn_seo_social_title', true ), __( 'Title when shared', 'snn' ), $page );
			$add( 'meta:_snn_seo_social_description', 'text', get_post_meta( $post->ID, '_snn_seo_social_description', true ), __( 'Text when shared', 'snn' ), $page );
		}

		$blocks = parse_blocks( $post->post_content );
		self::walk(
			$blocks,
			function ( $fields, $label, $group ) use ( $add ) {
				foreach ( $fields as $f ) {
					$add( $f['key'], $f['type'], $f['value'], $label . ' · ' . $f['label'], $group );
				}
				return null;
			}
		);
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
					$new = $targets[ $f['key'] ] ?? '';
					if ( '' !== $new && 'rich' === $f['type'] ) {
						$new = (string) SNN_TR_Text::join( $new, $f['value'] );
					}
					if ( '' !== $new && $new !== $f['value'] ) {
						$attrs   = self::write( $attrs, $f['path'], $new );
						$changed = true;
					}
				}
				return $changed ? $attrs : null;
			}
		);
		return $blocks;
	}

	private static function write( array $attrs, $path, $value ) {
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

	/** Calls $fn( fields, block label, group, attributes ) for every block with text; it returns new attributes or null. */
	private static function walk( array &$blocks, callable $fn ) {
		$seen    = array();
		$section = 0;
		foreach ( $blocks as &$top ) {
			if ( empty( $top['blockName'] ) ) {
				continue;
			}
			++$section;
			/* translators: %d: number of a top-level part of the page */
			self::visit( $top, $fn, $seen, sprintf( __( 'Section %d', 'snn' ), $section ), (string) $section );
		}
		unset( $top );
	}

	private static function visit( array &$block, callable $fn, array &$seen, $group, $position ) {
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
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$i = 0;
			foreach ( $block['innerBlocks'] as &$inner ) {
				self::visit( $inner, $fn, $seen, $group, $position . '.' . ( ++$i ) );
			}
			unset( $inner );
		}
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
		$types = array(
			'content'       => 'rich',
			'text'          => 'rich',
			'dynamicSource' => 'rich',
			'altText'       => 'text',
			'captionCustom' => 'text',
			'linkAriaLabel' => 'text',
			'linkUrl'       => 'url',
		);
		foreach ( SNN_Components::props( (int) ( $attrs['componentId'] ?? 0 ) ) as $prop ) {
			$id = $prop['id'];
			if ( 'variant' === $prop['type'] || ! isset( $values[ $id ] ) || ! $prop['bindings'] ) {
				continue;
			}
			$parts = explode( '.', $prop['bindings'][0]['path'] );
			$last  = end( $parts );
			if ( isset( $types[ $last ] ) && is_string( $values[ $id ] ) ) {
				$field( 'props.' . $id, $types[ $last ], $values[ $id ], $prop['label'] );
			} elseif ( ( '@link' === $last || '@image' === $last ) && is_array( $values[ $id ] ) ) {
				foreach ( '@link' === $last ? array( 'linkUrl', 'linkAriaLabel' ) : array( 'altText' ) as $sub ) {
					$field( 'props.' . $id . '.' . $sub, $types[ $sub ], $values[ $id ][ $sub ] ?? '', $prop['label'] );
				}
			}
		}
	}
}

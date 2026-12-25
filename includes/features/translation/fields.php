<?php
/**
 * Texts of a post outside its content: the custom fields of SNN Settings → Custom Fields, and what WooCommerce keeps
 * with a product (own attributes and their options, button text, purchase note, descriptions of variations).
 *
 * Fields of Advanced Custom Fields are found by themselves. Those of other plugins: filter snn_translation_fields( array( meta key => text|rich ), WP_Post ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Fields {

	/** Kinds of custom fields people read as sentences. Choices (select, radio) are values that code may compare. */
	const KINDS = array( 'text' => 'text', 'textarea' => 'text', 'rich' => 'html', 'link' => 'link', 'rows' => 'rows' );

	/** meta key => array( kind, label ) of a post. */
	private static function custom( WP_Post $post ) {
		static $cache = array();
		if ( ! isset( $cache[ $post->ID ] ) ) {
			$out = array();
			foreach ( class_exists( 'SNN_Fields' ) ? SNN_Fields::groups_for( 'post', $post->post_type ) : array() as $g ) {
				$out += self::texts( $g['fields'] );
			}
			$out += self::acf( $post );
			foreach ( (array) apply_filters( 'snn_translation_fields', array(), $post ) as $key => $kind ) {
				$out[ $key ] = array( 'rich' === $kind ? 'html' : 'text', $key );
			}
			$cache[ $post->ID ] = $out;
		}
		return $cache[ $post->ID ];
	}

	/** The fields of a group that hold texts: name => array( kind, label, parts of a row ). */
	private static function texts( array $fields ) {
		$out = array();
		foreach ( $fields as $f ) {
			if ( isset( self::KINDS[ $f['type'] ] ) ) {
				$out[ $f['name'] ] = array( self::KINDS[ $f['type'] ], $f['label'], 'rows' === $f['type'] ? self::texts( $f['fields'] ) : array() );
			}
		}
		return $out;
	}

	/** The texts of an options page's fields, with the translation of the whole site. */
	public static function page_texts( callable $fn, $only = '' ) {
		$value = null;
		foreach ( class_exists( 'SNN_Fields' ) ? SNN_Fields::groups_for( 'option' ) : array() as $g ) {
			foreach ( self::texts( $g['fields'] ) as $name => $f ) {
				if ( '' === $only || $only === $name ) {
					$value = self::walk( 'option:' . $name, $f[0], get_option( 'snn_opt_' . $name, '' ), $g['title'] . ' · ' . $f[1], $fn, $f[2] );
				}
			}
		}
		return $value;
	}

	/** Advanced Custom Fields: its texts by the names they are saved under (a field in a group: group_field, in a repeater: rows_0_field). */
	private static function acf( WP_Post $post ) {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return array();
		}
		$out  = array();
		$walk = function ( $fields, $before, $label ) use ( &$walk, &$out, $post ) {
			foreach ( is_array( $fields ) ? $fields : array() as $f ) {
				$name = $before . $f['name'];
				$text = ( '' !== $label ? $label . ' · ' : '' ) . $f['label'];
				if ( in_array( $f['type'], array( 'text', 'textarea' ), true ) ) {
					$out[ $name ] = array( 'text', $text );
				} elseif ( 'wysiwyg' === $f['type'] ) {
					$out[ $name ] = array( 'html', $text );
				} elseif ( 'group' === $f['type'] ) {
					$walk( $f['sub_fields'] ?? array(), $name . '_', $text );
				} elseif ( 'repeater' === $f['type'] || 'flexible_content' === $f['type'] ) {
					$rows = get_post_meta( $post->ID, $name, true ); // A repeater keeps their number, flexible content their layouts.
					$rows = is_array( $rows ) ? array_values( $rows ) : array_fill( 0, min( 500, max( 0, (int) $rows ) ), null );
					foreach ( $rows as $i => $layout ) {
						$sub = $f['sub_fields'] ?? array();
						foreach ( null !== $layout ? ( $f['layouts'] ?? array() ) : array() as $l ) {
							$sub = $l['name'] === $layout ? $l['sub_fields'] : $sub;
						}
						$walk( $sub, $name . '_' . $i . '_', $text . ' ' . ( $i + 1 ) );
					}
				}
			}
		};
		foreach ( acf_get_field_groups( array( 'post_id' => $post->ID, 'post_type' => $post->post_type ) ) as $group ) {
			$walk( acf_get_fields( $group ), '', '' );
		}
		return $out;
	}

	/** Calls $fn( key, type, value, label ) for each text of a field's value; returns the value with its answers. */
	private static function walk( $key, $kind, $value, $label, callable $fn, array $parts = array() ) {
		if ( 'link' === $kind ) {
			if ( is_array( $value ) && ! empty( $value['text'] ) ) {
				$value['text'] = self::walk( $key . '.text', 'text', $value['text'], $label, $fn );
			}
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $i => $one ) {
				if ( 'rows' === $kind && is_array( $one ) && isset( $one['_id'] ) ) { // By the ID of the row: its translation stays with it when rows are sorted.
					foreach ( $parts as $name => $f ) {
						if ( isset( $one[ $name ] ) ) {
							$value[ $i ][ $name ] = self::walk( $key . '.' . $one['_id'] . '.' . $name, $f[0], $one[ $name ], $label . ' · ' . $f[1], $fn );
						}
					}
				} else { // A list of the older version, or of another plugin.
					$value[ $i ] = self::walk( $key . '.' . $i, 'rows' === $kind ? ( reset( $parts )[0] ?? 'text' ) : $kind, $one, $label, $fn );
				}
			}
			return $value;
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( 'html' === $kind ) {
			return SNN_TR_Document::html( $value, function ( $type, $text, $more ) use ( $fn, $label ) {
				return $fn( SNN_TR_Document::text_key( $type, $text ), $type, $text, '' !== $more ? $label . ' · ' . $more : $label );
			} );
		}
		return $fn( $key, 'text', $value, $label ) ?? $value;
	}

	public static function segments( WP_Post $post, callable $add ) {
		$group = __( 'Custom fields', 'snn' );
		foreach ( self::custom( $post ) as $name => $f ) {
			self::walk( 'field:' . $name, $f[0], get_post_meta( $post->ID, $name, true ), $f[1], function ( $key, $type, $value, $label ) use ( $add, $group ) {
				$add( $key, $type, $value, $label, $group );
				return null;
			}, $f[2] ?? array() );
		}
		if ( 'product' !== $post->post_type ) {
			return;
		}
		$group = __( 'Product', 'snn' );
		$add( 'product:button_text', 'text', get_post_meta( $post->ID, '_button_text', true ), __( 'Button', 'snn' ), $group );
		$add( 'product:purchase_note', 'rich', get_post_meta( $post->ID, '_purchase_note', true ), __( 'Purchase note', 'snn' ), $group );
		foreach ( (array) get_post_meta( $post->ID, '_product_attributes', true ) as $slug => $a ) {
			if ( ! is_array( $a ) || ! empty( $a['is_taxonomy'] ) ) {
				continue; // Shared attributes are in "Categories, tags and attributes".
			}
			$add( 'product:attribute.' . $slug, 'text', $a['name'] ?? '', __( 'Attribute', 'snn' ), $group );
			foreach ( self::options( $a['value'] ?? '' ) as $option ) {
				$add( 'product:option.' . $slug . '.' . md5( $option ), 'text', $option, (string) ( $a['name'] ?? '' ), $group );
			}
		}
		foreach ( get_children( array( 'post_parent' => $post->ID, 'post_type' => 'product_variation', 'post_status' => array( 'publish', 'private' ) ) ) as $v ) {
			$add( 'product:variation.' . $v->ID, 'rich', get_post_meta( $v->ID, '_variation_description', true ), __( 'Variation', 'snn' ) . ' · ' . $v->post_title, $group );
		}
	}

	private static function options( $value ) {
		return array_values( array_filter( array_map( 'trim', explode( '|', (string) $value ) ), 'strlen' ) );
	}

	/* On the website */

	public static function front() {
		add_filter( 'get_post_metadata', array( __CLASS__, 'meta' ), 11, 4 );
		add_filter( 'snn_fields_option', function ( $value, $name ) {
			$map = SNN_TR_Front::map( 'site' );
			return ! $map || '' === $value ? $value : ( self::page_texts( function ( $k, $type, $text ) use ( $map ) {
				$to = $map[ $k ] ?? '';
				return '' === $to ? null : ( 'rich' === $type ? SNN_TR_Text::join( $to, $text ) : $to );
			}, $name ) ?? $value );
		}, 10, 2 );
		add_filter( 'woocommerce_attribute_label', array( __CLASS__, 'attribute' ), 11, 3 );
		add_filter( 'woocommerce_variation_option_name', array( __CLASS__, 'option' ), 10, 4 );
		add_filter( 'woocommerce_display_product_attributes', array( __CLASS__, 'table' ), 10, 2 );
		add_filter( 'woocommerce_product_get_button_text', array( __CLASS__, 'button' ), 10, 2 );
		add_filter( 'woocommerce_product_get_purchase_note', array( __CLASS__, 'note' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_description', array( __CLASS__, 'variation' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_name', array( __CLASS__, 'variation_name' ), 10, 2 );
		add_filter( 'woocommerce_product_title', array( __CLASS__, 'variation_title' ), 10, 2 );
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'packages' ) );
	}

	public static function meta( $value, $post_id, $key, $single ) {
		static $busy = false;
		if ( $busy || null !== $value || '' === SNN_TR_Front::lang() || '' === (string) $key || '_' === $key[0] ) {
			return $value;
		}
		$post = get_post( $post_id );
		$f    = $post ? ( self::custom( $post )[ $key ] ?? null ) : null;
		$map  = $f ? SNN_TR_Front::map( $post->ID ) : array();
		if ( ! $map ) {
			return $value;
		}
		$busy = true;
		$raw  = get_post_meta( $post->ID, $key, true );
		$busy = false;
		$new  = self::walk( 'field:' . $key, $f[0], $raw, $f[1], function ( $k, $type, $text ) use ( $map ) {
			$to = $map[ $k ] ?? '';
			return '' === $to ? null : ( 'rich' === $type ? SNN_TR_Text::join( $to, $text ) : $to );
		}, $f[2] ?? array() );
		// WordPress takes the first of a list as the single value.
		return $new === $raw ? $value : array( $new );
	}

	/** The product's own map: a variation's texts are kept with its product. */
	private static function map( $product ) {
		$product = is_object( $product ) ? $product : ( $GLOBALS['product'] ?? null );
		return $product instanceof WC_Product ? SNN_TR_Front::map( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ) : array();
	}

	public static function attribute( $label, $name, $product = null ) {
		$new = self::map( $product )[ 'product:attribute.' . sanitize_title( (string) $name ) ] ?? '';
		return '' !== $new ? $new : $label;
	}

	public static function option( $name, $term = null, $attribute = '', $product = null ) {
		if ( is_object( $term ) ) {
			return $name; // lists.php has translated it.
		}
		$new = self::map( $product )[ 'product:option.' . sanitize_title( preg_replace( '/^(?:pa_)?attribute_/', '', (string) $attribute ) ) . '.' . md5( (string) $name ) ] ?? '';
		return '' !== $new ? $new : $name;
	}

	/** The table under "Additional information". */
	public static function table( $rows, $product ) {
		$map = self::map( $product );
		foreach ( $map ? $product->get_attributes() : array() as $slug => $a ) {
			$row = 'attribute_' . sanitize_title_with_dashes( is_object( $a ) ? $a->get_name() : '' );
			if ( ! is_object( $a ) || $a->is_taxonomy() || ! isset( $rows[ $row ] ) ) {
				continue;
			}
			$values = array_map( function ( $v ) use ( $slug, $product ) {
				return esc_html( self::option( $v, null, $slug, $product ) );
			}, $a->get_options() );
			$rows[ $row ]['value'] = wpautop( wptexturize( implode( ', ', $values ) ) );
		}
		return $rows;
	}

	public static function button( $text, $product ) {
		$new = '' !== $text ? ( self::map( $product )['product:button_text'] ?? '' ) : '';
		return '' !== $new ? $new : $text;
	}

	public static function note( $text, $product ) {
		$new = '' !== $text ? ( self::map( $product )['product:purchase_note'] ?? '' ) : '';
		return '' !== $new ? ( SNN_TR_Text::join( $new, $text ) ?? $text ) : $text;
	}

	public static function variation( $text, $product ) {
		$new = '' !== $text ? ( self::map( $product )[ 'product:variation.' . $product->get_id() ] ?? '' ) : '';
		return '' !== $new ? ( SNN_TR_Text::join( $new, $text ) ?? $text ) : $text;
	}

	/** "T-shirt - Blue, S": the name of the product and its options. */
	public static function variation_name( $name, $product ) {
		$map    = self::map( $product );
		$parent = $map ? get_post( $product->get_parent_id() ) : null;
		if ( ! $parent || 0 !== strpos( $name, $parent->post_title ) ) {
			return $name;
		}
		$rest = substr( $name, strlen( $parent->post_title ) );
		if ( 0 === strpos( $rest, ' - ' ) ) {
			$known = array();
			foreach ( $product->get_attributes() as $slug => $value ) {
				if ( is_string( $value ) && '' !== $value ) {
					$known[ $value ] = self::option( $value, null, $slug, $product );
				}
			}
			$rest = ' - ' . implode( ', ', array_map( function ( $v ) use ( $known ) {
				return $known[ $v ] ?? $v;
			}, explode( ', ', substr( $rest, 3 ) ) ) );
		}
		return ( ! empty( $map['post:title'] ) ? $map['post:title'] : $parent->post_title ) . $rest;
	}

	/** A variation in the cart shows the name of its product. */
	public static function variation_title( $title, $product ) {
		$new = $product->get_parent_id() ? ( self::map( $product )['post:title'] ?? '' ) : '';
		return '' !== $new ? $new : $title;
	}

	/** WooCommerce remembers the shipping lines with the product names in them: once per language. */
	public static function packages( $packages ) {
		foreach ( $packages as &$package ) {
			$package['snn_lang'] = SNN_TR_Front::lang();
		}
		return $packages;
	}
}

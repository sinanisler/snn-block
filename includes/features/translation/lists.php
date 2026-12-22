<?php
/**
 * Two documents that belong to no page:
 *   terms  categories, tags and other public taxonomies (name, description, SEO fields), and the labels of WooCommerce's
 *          attributes. Keys: term:<id>|name, attr:<name>|label.
 *   menus  classic menus. Keys: item:<id>|title. An entry without a label of its own shows its page's translated title.
 * The Navigation block keeps its menus as posts (wp_navigation): those are ordinary documents (document.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Lists {

	const DOCS = array( 'terms', 'menus', 'emails' );
	const MAX  = 5000;
	/** Fields of a term kept in its meta: key => type. */
	const TERM_META = array( '_snn_seo_title', '_snn_seo_description', '_snn_seo_social_title', '_snn_seo_social_description' );

	public static function is( $doc ) {
		return in_array( (string) $doc, self::DOCS, true );
	}

	public static function title( $doc ) {
		return array( 'terms' => __( 'Categories, tags and attributes', 'snn' ), 'menus' => __( 'Menus', 'snn' ), 'emails' => __( 'Shop emails', 'snn' ) )[ $doc ];
	}

	public static function can( $doc ) {
		return current_user_can( array( 'terms' => 'manage_categories', 'menus' => 'edit_theme_options', 'emails' => 'manage_woocommerce' )[ $doc ] );
	}

	/** The taxonomies visitors see. WooCommerce's attributes count, also without a page of their own. */
	public static function taxonomies() {
		$out = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $name => $tax ) {
			if ( 'post_format' !== $name && ( $tax->public || 0 === strpos( $name, 'pa_' ) ) ) {
				$out[ $name ] = $tax;
			}
		}
		return (array) apply_filters( 'snn_translation_taxonomies', $out );
	}

	public static function segments( $doc ) {
		if ( 'emails' === $doc ) {
			return SNN_TR_Emails::segments();
		}
		$out = array();
		$add = function ( $key, $type, $value, $label, $group ) use ( &$out ) {
			$value = (string) $value;
			if ( 'url' === $type ? ! in_array( $value[0] ?? '#', array( '#' ), true ) : SNN_TR_Text::has_words( $value ) ) {
				$out[ $key ] = compact( 'type', 'value', 'label', 'group' );
			}
		};
		if ( 'menus' === $doc ) {
			foreach ( wp_get_nav_menus() as $menu ) {
				foreach ( (array) wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'publish' ) ) as $item ) {
					$key = 'item:' . $item->ID . '|';
					if ( '' !== $item->post_title ) {
						$add( $key . 'title', 'rich', $item->post_title, __( 'Label', 'snn' ), $menu->name );
					}
					$add( $key . 'attr_title', 'text', $item->attr_title, __( 'Tooltip', 'snn' ), $menu->name );
					$add( $key . 'description', 'rich', $item->description, __( 'Description', 'snn' ), $menu->name );
					if ( 'custom' === $item->type ) {
						$add( $key . 'url', 'url', $item->url, __( 'Link address', 'snn' ), $menu->name );
					}
				}
			}
			return $out;
		}
		$labels = array( '_snn_seo_title' => __( 'SEO title', 'snn' ), '_snn_seo_description' => __( 'SEO description', 'snn' ), '_snn_seo_social_title' => __( 'Title when shared', 'snn' ), '_snn_seo_social_description' => __( 'Text when shared', 'snn' ) );
		foreach ( function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array() as $attribute ) {
			$add( 'attr:' . $attribute->attribute_name . '|label', 'text', $attribute->attribute_label, __( 'Name', 'snn' ), __( 'Product attributes', 'snn' ) );
		}
		$plinks     = (bool) get_option( 'permalink_structure' );
		foreach ( $plinks ? SNN_TR_Paths::bases() : array() as $base => $label ) {
			$out[ 'base:' . $base . '|slug' ] = array( 'type' => 'slug', 'value' => $base, 'label' => $label, 'group' => __( 'First part of addresses', 'snn' ) );
		}
		$taxonomies = self::taxonomies();
		$terms      = $taxonomies ? get_terms( array( 'taxonomy' => array_keys( $taxonomies ), 'hide_empty' => false, 'number' => self::MAX ) ) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$group = $taxonomies[ $term->taxonomy ]->labels->name;
			$key   = 'term:' . $term->term_id . '|';
			// WordPress keeps names with &amp; in them.
			$add( $key . 'name', 'text', html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), __( 'Name', 'snn' ), $group );
			if ( $plinks && $taxonomies[ $term->taxonomy ]->rewrite && $taxonomies[ $term->taxonomy ]->publicly_queryable ) {
				$out[ $key . 'slug' ] = array( 'type' => 'slug', 'value' => rawurldecode( $term->slug ), 'label' => __( 'Address', 'snn' ), 'group' => $group );
			}
			$add( $key . 'description', 'rich', $term->description, __( 'Description', 'snn' ), $group );
			foreach ( self::TERM_META as $meta ) {
				$add( $key . $meta, 'text', get_term_meta( $term->term_id, $meta, true ), $labels[ $meta ], $group );
			}
		}
		uasort( $out, function ( $a, $b ) {
			return strcmp( $a['group'], $b['group'] );
		} );
		return $out;
	}

	/* On the website */

	public static function front() {
		add_filter( 'get_term', array( __CLASS__, 'term' ) );
		add_filter( 'get_term_metadata', array( __CLASS__, 'term_meta' ), 10, 4 );
		add_filter( 'wp_setup_nav_menu_item', array( __CLASS__, 'menu_item' ) );
		add_filter( 'woocommerce_attribute_label', array( __CLASS__, 'attribute' ), 10, 2 );
	}

	public static function term( $term ) {
		if ( ! $term instanceof WP_Term ) {
			return $term;
		}
		$map  = SNN_TR_Front::map( 'terms' );
		$key  = 'term:' . $term->term_id . '|';
		$name = $map[ $key . 'name' ] ?? '';
		$text = $map[ $key . 'description' ] ?? '';
		if ( '' === $name && '' === $text ) {
			return $term;
		}
		$copy = clone $term; // The cache keeps the source.
		if ( '' !== $name ) {
			$copy->name = esc_html( $name );
		}
		if ( '' !== $text ) {
			$copy->description = SNN_TR_Text::join( $text, $term->description ) ?? $term->description;
		}
		return $copy;
	}

	public static function term_meta( $value, $id, $key, $single ) {
		$new = in_array( $key, self::TERM_META, true ) ? ( SNN_TR_Front::map( 'terms' )[ 'term:' . $id . '|' . $key ] ?? '' ) : '';
		return '' === $new ? $value : ( $single ? $new : array( $new ) );
	}

	public static function attribute( $label, $name ) {
		$new = SNN_TR_Front::map( 'terms' )[ 'attr:' . preg_replace( '/^pa_/', '', (string) $name ) . '|label' ] ?? '';
		return '' !== $new && 0 === strpos( (string) $name, 'pa_' ) ? $new : $label;
	}

	public static function menu_item( $item ) {
		$map = SNN_TR_Front::map( 'menus' );
		$key = 'item:' . ( $item->ID ?? 0 ) . '|';
		foreach ( $map ? array( 'title', 'attr_title', 'description', 'url' ) : array() as $field ) {
			$new = $map[ $key . $field ] ?? '';
			if ( '' !== $new && isset( $item->$field ) ) {
				$item->$field = in_array( $field, array( 'title', 'description' ), true ) ? ( SNN_TR_Text::join( $new, $item->$field ) ?? $item->$field ) : $new;
			}
		}
		return $item;
	}
}

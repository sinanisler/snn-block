<?php
/**
 * The settings: one option (snn_seo). Values of the older single options are read until the first save.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Settings {

	const OPTION = 'snn_seo';

	private static $cache = null;

	public static function defaults() {
		return array(
			'enabled'          => false,
			'ai'               => true,
			'ai_notes'         => '',
			'home_title'       => '{site_title} - {site_tagline}',
			'home_desc'        => '{site_tagline}',
			'types'            => array(),
			'taxes'            => array(),
			'author_title'     => '{author_name} - {site_title}',
			'author_desc'      => '{author_bio}',
			'author_index'     => true,
			'date_index'       => false,
			'date_title'       => '{date} - {site_title}',
			'search_title'     => __( 'Search results for "{search_query}"', 'snn' ) . ' - {site_title}',
			'notfound_title'   => __( 'Page not found', 'snn' ) . ' - {site_title}',
			'image'            => 0,
			'twitter'          => '',
			'hide_author'      => false,
			'share_auto'       => false,
			'share_color'      => '',
			'sep'              => '-',
			'business'         => self::business( array() ),
			'breadcrumbs_home' => '',
			'sitemap'          => true,
			'robots_own'       => '',
			'bots_search'      => true,
			'bots_train'       => true,
			'bing_answers'     => 'all',
			'llms_woo'         => true,
			'llms'             => false,
			'llms_own'         => '',
			'verify'           => array( 'google' => '', 'bing' => '', 'pinterest' => '', 'yandex' => '' ),
			'indexnow'         => false,
			'indexnow_key'     => '',
		);
	}

	/** Public post types with pages of their own. */
	public static function post_types() {
		$types = array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) );
		return (array) apply_filters( 'snn_seo_post_types', array_values( $types ) );
	}

	public static function taxonomies() {
		$list = array_diff( array_filter( get_taxonomies( array( 'public' => true ) ), 'is_taxonomy_viewable' ), array( 'post_format', 'product_shipping_class' ) );
		return (array) apply_filters( 'snn_seo_taxonomies', array_values( $list ) );
	}

	public static function type( $name ) {
		$saved = self::all()['types'][ $name ] ?? array();
		return $saved + array(
			'title'         => '{the_title} - {site_title}',
			'desc'          => '{the_excerpt}',
			'index'         => true,
			'sitemap'       => true,
			'schema'        => 'post' === $name ? 'Article' : 'WebPage',
			'archive_title' => '{the_archive_title} - {site_title}',
			'archive_desc'  => '{the_archive_description}',
		);
	}

	public static function tax( $name ) {
		$saved = self::all()['taxes'][ $name ] ?? array();
		return $saved + array(
			'title'   => '{term_name} - {site_title}',
			'desc'    => '{term_description}',
			'index'   => true,
			'sitemap' => true,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION );
			self::$cache = self::clean( is_array( $stored ) ? $stored : self::legacy() );
		}
		return self::$cache;
	}

	public static function get( $key ) {
		return self::all()[ $key ] ?? null;
	}

	/** Changes some settings; the rest stays. */
	public static function update( array $patch ) {
		$next = self::clean( array_merge( self::all(), $patch ) );
		if ( $next['indexnow'] && '' === $next['indexnow_key'] ) {
			$next['indexnow_key'] = md5( wp_generate_password( 32, false ) );
		}
		update_option( self::OPTION, $next );
		self::$cache = $next;
		SNN_SEO_Sitemap::bump();
		return $next;
	}

	public static function reset() {
		delete_option( self::OPTION );
		foreach ( self::legacy_names() as $name ) {
			delete_option( $name );
		}
		self::$cache = null;
		SNN_SEO_Sitemap::bump();
	}

	public static function flush() {
		self::$cache = null;
	}

	/** Any value as valid settings. */
	public static function clean( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::defaults() as $key => $default ) {
			$value = $raw[ $key ] ?? $default;
			if ( is_bool( $default ) ) {
				$out[ $key ] = rest_sanitize_boolean( $value );
			} elseif ( is_int( $default ) ) {
				$out[ $key ] = absint( $value );
			} elseif ( in_array( $key, array( 'robots_own', 'llms_own', 'ai_notes' ), true ) ) {
				$out[ $key ] = is_string( $value ) ? self::lines( $value ) : '';
			} elseif ( is_string( $default ) ) {
				$out[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $default;
			}
		}
		// An empty template would leave a page without a title.
		foreach ( array( 'home_title', 'author_title', 'date_title', 'search_title', 'notfound_title' ) as $key ) {
			$out[ $key ] = '' !== $out[ $key ] ? $out[ $key ] : self::defaults()[ $key ];
		}
		$out['sep']          = in_array( $out['sep'], array( '-', '|', '·', '–', '›' ), true ) ? $out['sep'] : '-';
		$out['bing_answers'] = in_array( $out['bing_answers'], array( 'all', 'own', 'no' ), true ) ? $out['bing_answers'] : 'all';
		$out['share_color']  = (string) sanitize_hex_color( $out['share_color'] );
		$out['twitter']      = preg_replace( '/[^A-Za-z0-9_]/', '', preg_replace( '#^.*/#', '', $out['twitter'] ) );
		$out['indexnow_key'] = preg_match( '/^[a-f0-9]{32}$/', $out['indexnow_key'] ) ? $out['indexnow_key'] : '';
		$out['business']     = self::business( $raw['business'] ?? array() );
		$out['verify']       = array();
		foreach ( self::defaults()['verify'] as $key => $empty ) {
			$code = (string) ( is_array( $raw['verify'] ?? null ) ? ( $raw['verify'][ $key ] ?? '' ) : '' );
			// The whole meta tag may be pasted: its content is the code.
			$code                  = preg_match( '/content=["\']([^"\']+)/i', $code, $m ) ? $m[1] : $code;
			$out['verify'][ $key ] = preg_replace( '/[^A-Za-z0-9_\-=.]/', '', $code );
		}
		$fields = array( 'types' => array( 'title', 'desc', 'archive_title', 'archive_desc', 'schema' ), 'taxes' => array( 'title', 'desc' ) );
		foreach ( $fields as $group => $texts ) {
			$out[ $group ] = array();
			foreach ( is_array( $raw[ $group ] ?? null ) ? $raw[ $group ] : array() as $name => $row ) {
				$name = sanitize_key( $name );
				$row  = is_array( $row ) ? $row : array();
				$new  = array();
				foreach ( $texts as $text ) {
					if ( isset( $row[ $text ] ) && is_string( $row[ $text ] ) && '' !== trim( $row[ $text ] ) ) {
						$new[ $text ] = sanitize_text_field( $row[ $text ] );
					}
				}
				if ( isset( $new['schema'] ) && ! in_array( $new['schema'], array( 'WebPage', 'Service', 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) {
					unset( $new['schema'] );
				}
				foreach ( array( 'index', 'sitemap' ) as $flag ) {
					if ( isset( $row[ $flag ] ) ) {
						$new[ $flag ] = rest_sanitize_boolean( $row[ $flag ] );
					}
				}
				$out[ $group ][ $name ] = $new;
			}
		}
		return $out;
	}

	/** Text of several lines. Unlike sanitize_textarea_field() it keeps %C3%BC, which addresses in robots.txt need. */
	private static function lines( $text ) {
		return trim( str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( wp_check_invalid_utf8( $text ) ) ) );
	}

	private static function business( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array( 'kind' => in_array( $raw['kind'] ?? '', array( 'organization', 'local', 'person' ), true ) ? $raw['kind'] : 'organization' );
		foreach ( array( 'name', 'type', 'street', 'postcode', 'city', 'region', 'country', 'phone', 'hours', 'price' ) as $key ) {
			$out[ $key ] = isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? sanitize_text_field( $raw[ $key ] ) : '';
		}
		$out['type']     = isset( SNN_SEO_Schema::local_types()[ $out['type'] ] ) ? $out['type'] : 'LocalBusiness';
		$out['country']  = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $out['country'] ), 0, 2 ) );
		$out['special']  = isset( $raw['special'] ) && is_string( $raw['special'] ) ? self::lines( $raw['special'] ) : '';
		$out['geo']      = preg_match( '/^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', is_string( $raw['geo'] ?? null ) ? $raw['geo'] : '', $m ) ? $m[1] . ', ' . $m[2] : '';
		$out['places']   = array();
		foreach ( array_slice( is_array( $raw['places'] ?? null ) ? $raw['places'] : array(), 0, 30 ) as $place ) {
			$row = array();
			foreach ( array( 'name', 'street', 'postcode', 'city', 'phone', 'hours' ) as $key ) {
				$row[ $key ] = is_array( $place ) && is_string( $place[ $key ] ?? null ) ? sanitize_text_field( $place[ $key ] ) : '';
			}
			if ( '' !== implode( '', $row ) ) {
				$out['places'][] = $row;
			}
		}
		$out['email']    = sanitize_email( $raw['email'] ?? '' );
		$out['logo']     = absint( $raw['logo'] ?? 0 );
		$profiles        = $raw['profiles'] ?? '';
		$profiles        = is_array( $profiles ) ? $profiles : preg_split( '/[\s,]+/', (string) $profiles );
		$out['profiles'] = array_values( array_filter( array_map( 'esc_url_raw', $profiles ) ) );
		return $out;
	}

	private static function legacy_names() {
		$names = array( 'enabled', 'ai_enabled', 'post_types_enabled', 'taxonomies_enabled', 'authors_enabled', 'post_type_titles', 'post_type_descriptions', 'archive_titles', 'archive_descriptions', 'taxonomy_titles', 'taxonomy_descriptions', 'author_title', 'author_description', 'search_enabled', 'search_title', 'search_description', 'date_enabled', 'date_title', 'date_description', '404_enabled', '404_title', '404_description', 'sitemap_enabled', 'sitemap_post_types', 'sitemap_taxonomies', 'opengraph_enabled', 'opengraph_default_image', 'post_meta_titles', 'post_meta_descriptions', 'robots_txt_enabled', 'robots_txt_content', 'llms_txt_enabled', 'llms_txt_content', 'oembed_hide_author', 'rewrite_version' );
		return array_map( function ( $n ) {
			return 'snn_seo_' . $n;
		}, $names );
	}

	/** The settings as the older version saved them, in today's shape. */
	private static function legacy() {
		$get = function ( $name, $default = null ) {
			return get_option( 'snn_seo_' . $name, $default );
		};
		$map = function ( $name ) use ( $get ) {
			$value = $get( $name, array() );
			return is_array( $value ) ? $value : array();
		};
		$out = array();
		foreach ( array( 'enabled' => 'enabled', 'ai' => 'ai_enabled', 'author_title' => 'author_title', 'author_desc' => 'author_description', 'search_title' => 'search_title', 'notfound_title' => '404_title', 'date_title' => 'date_title', 'sitemap' => 'sitemap_enabled', 'image' => 'opengraph_default_image', 'llms' => 'llms_txt_enabled', 'llms_own' => 'llms_txt_content', 'hide_author' => 'oembed_hide_author' ) as $new => $old ) {
			$value = $get( $old );
			if ( null !== $value ) {
				$out[ $new ] = $value;
			}
		}
		if ( $get( 'robots_txt_enabled' ) ) {
			$out['robots_own'] = (string) $get( 'robots_txt_content', '' );
		}
		$rows = function ( $flags, $sitemap, array $texts ) {
			$rows  = array();
			$names = array_keys( $flags + $sitemap + array_merge( ...array_values( $texts ) ) );
			foreach ( $names as $name ) {
				if ( '_noindex' === substr( $name, -8 ) ) {
					continue;
				}
				$row = array( 'index' => empty( $flags[ $name . '_noindex' ] ) );
				if ( $sitemap ) {
					$row['sitemap'] = ! empty( $sitemap[ $name ] );
				}
				foreach ( $texts as $key => $values ) {
					if ( ! empty( $values[ $name ] ) ) {
						$row[ $key ] = $values[ $name ];
					}
				}
				$rows[ $name ] = $row;
			}
			return $rows;
		};
		$out['types'] = $rows( $map( 'post_types_enabled' ), $map( 'sitemap_post_types' ), array( 'title' => $map( 'post_type_titles' ), 'desc' => $map( 'post_type_descriptions' ), 'archive_title' => $map( 'archive_titles' ), 'archive_desc' => $map( 'archive_descriptions' ) ) );
		$out['taxes'] = $rows( $map( 'taxonomies_enabled' ), $map( 'sitemap_taxonomies' ), array( 'title' => $map( 'taxonomy_titles' ), 'desc' => $map( 'taxonomy_descriptions' ) ) );
		return $out;
	}
}

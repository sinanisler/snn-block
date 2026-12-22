<?php
/**
 * Takes over what other SEO plugins stored: titles, descriptions, noindex, canonical, social texts and redirects. Their
 * data stays where it is, and a value that already exists here is never replaced.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Import {

	/** source => array( name, meta keys: our field => their key ). */
	public static function sources() {
		return array(
			'yoast'    => array( 'Yoast SEO', array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'noindex' => '_yoast_wpseo_meta-robots-noindex', 'nofollow' => '_yoast_wpseo_meta-robots-nofollow', 'canonical' => '_yoast_wpseo_canonical', 'social_title' => '_yoast_wpseo_opengraph-title', 'social_description' => '_yoast_wpseo_opengraph-description', 'social_image' => '_yoast_wpseo_opengraph-image-id' ) ),
			'rankmath' => array( 'Rank Math', array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'noindex' => 'rank_math_robots', 'nofollow' => 'rank_math_robots', 'canonical' => 'rank_math_canonical_url', 'social_title' => 'rank_math_facebook_title', 'social_description' => 'rank_math_facebook_description', 'social_image' => 'rank_math_facebook_image_id' ) ),
			'seopress' => array( 'SEOPress', array( 'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'noindex' => '_seopress_robots_index', 'nofollow' => '_seopress_robots_follow', 'canonical' => '_seopress_robots_canonical', 'social_title' => '_seopress_social_fb_title', 'social_description' => '_seopress_social_fb_desc', 'social_image' => '_seopress_social_fb_img_attachment_id' ) ),
		);
	}

	/** source => array( name, number of pages with data ), only those found. */
	public static function found() {
		global $wpdb;
		$out = array();
		foreach ( self::sources() as $key => $source ) {
			$keys  = array_values( array_unique( $source[1] ) );
			$marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($marks) AND meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB
			if ( $count ) {
				$out[ $key ] = array( 'name' => $source[0], 'count' => $count );
			}
		}
		return $out;
	}

	/** Their variables as our tags; one we do not have is left out. */
	public static function tags( $text ) {
		$map  = array(
			'title' => '{the_title}', 'post_title' => '{the_title}', 'sitename' => '{site_title}', 'sitetitle' => '{site_title}', 'site_title' => '{site_title}', 'sitedesc' => '{site_tagline}', 'tagline' => '{site_tagline}',
			'sep' => '-', 'separator' => '-', 'excerpt' => '{the_excerpt}', 'excerpt_only' => '{the_excerpt}', 'post_excerpt' => '{the_excerpt}', 'seo_description' => '{the_excerpt}', 'date' => '{the_date}', 'post_date' => '{the_date}', 'modified' => '{the_modified_date}', 'post_modified_date' => '{the_modified_date}',
			'name' => '{the_author}', 'post_author' => '{the_author}', 'category' => '{the_category}', 'primary_category' => '{the_category}', 'post_category' => '{the_category}', 'tag' => '{the_tags}', 'post_tag' => '{the_tags}',
			'term' => '{term_name}', 'term_title' => '{term_name}', '_category_title' => '{term_name}', 'term_description' => '{term_description}', 'category_description' => '{term_description}', 'currentyear' => '{current_wp_date:Y}', 'currentmonth' => '{current_wp_date:F}',
		);
		$text = str_replace( array( '{', '}' ), '', (string) $text );
		$text = preg_replace_callback( '/%%([a-z0-9_\-]+)%%|%([a-z_]+)(?:\([^)]*\))?%/i', function ( $m ) use ( $map ) {
			return $map[ strtolower( '' !== $m[1] ? $m[1] : $m[2] ) ] ?? '';
		}, $text );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** One of their values as ours; '' when there is nothing to take. */
	private static function value( $source, $field, $raw ) {
		if ( 'noindex' === $field || 'nofollow' === $field ) {
			if ( 'rankmath' === $source ) {
				$raw = maybe_unserialize( $raw );
				return is_array( $raw ) && in_array( $field, $raw, true ) ? '1' : '';
			}
			return in_array( $raw, array( '1', 'yes', 1, 'noindex' ), true ) ? '1' : '';
		}
		if ( 'canonical' === $field ) {
			return esc_url_raw( (string) $raw );
		}
		if ( 'social_image' === $field ) {
			return absint( $raw ) ? (string) absint( $raw ) : '';
		}
		return is_scalar( $raw ) ? sanitize_text_field( self::tags( $raw ) ) : '';
	}

	/** Imports everything of one plugin. Returns the numbers of pages, terms and redirects changed. */
	public static function run( $source ) {
		global $wpdb;
		$all = self::sources();
		if ( ! isset( $all[ $source ] ) ) {
			return new WP_Error( 'snn_seo_import', __( 'Nothing to import.', 'snn' ), array( 'status' => 400 ) );
		}
		$done = array( 'posts' => 0, 'terms' => 0, 'redirects' => 0 );
		$keys = $all[ $source ][1];
		foreach ( array( 'post' => $wpdb->postmeta, 'term' => $wpdb->termmeta ) as $type => $table ) {
			$changed = array();
			foreach ( $keys as $field => $key ) {
				if ( 'term' === $type && 'yoast' === $source ) {
					continue;
				}
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$type}_id AS id, meta_value AS value FROM $table WHERE meta_key = %s AND meta_value <> ''", $key ) ); // phpcs:ignore WordPress.DB
				foreach ( $rows as $row ) {
					if ( self::store( $type, (int) $row->id, $field, self::value( $source, $field, $row->value ) ) ) {
						$changed[ $row->id ] = true;
					}
				}
			}
			$done[ $type . 's' ] = count( $changed );
		}
		if ( 'yoast' === $source ) {
			$their = array( 'title' => 'wpseo_title', 'description' => 'wpseo_desc', 'canonical' => 'wpseo_canonical', 'noindex' => 'wpseo_noindex', 'social_title' => 'wpseo_opengraph-title', 'social_description' => 'wpseo_opengraph-description', 'social_image' => 'wpseo_opengraph-image-id' );
			foreach ( (array) get_option( 'wpseo_taxonomy_meta', array() ) as $terms ) {
				foreach ( is_array( $terms ) ? $terms : array() as $id => $values ) {
					$hit = false;
					foreach ( $their as $field => $key ) {
						$hit = self::store( 'term', (int) $id, $field, self::value( $source, $field, $values[ $key ] ?? '' ) ) || $hit;
					}
					$done['terms'] += $hit ? 1 : 0;
				}
			}
		}
		foreach ( class_exists( 'SNN_Redirects' ) ? self::redirects( $source ) : array() as $r ) {
			$done['redirects'] += is_wp_error( SNN_Redirects::save( $r[0], $r[1], $r[2] ) ) ? 0 : 1;
		}
		SNN_SEO_Sitemap::bump();
		return $done;
	}

	private static function store( $type, $id, $field, $value ) {
		$key = '_snn_seo_' . $field;
		if ( '' === $value || ( 'post' === $type ? ! get_post( $id ) : ! get_term( $id ) instanceof WP_Term ) || '' !== (string) get_metadata( $type, $id, $key, true ) ) {
			return false;
		}
		return (bool) update_metadata( $type, $id, $key, wp_slash( $value ) );
	}

	/** Their redirects: list of array( from, to, code ). */
	private static function redirects( $source ) {
		global $wpdb;
		$out = array();
		if ( 'yoast' === $source ) {
			foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $r ) {
				if ( is_array( $r ) && isset( $r['origin'] ) ) {
					$out[] = array( ( 'regex' === ( $r['format'] ?? '' ) ? '~' : '/' ) . ltrim( $r['origin'], '/' ), preg_match( '#^https?://#', $r['url'] ?? '' ) ? $r['url'] : '/' . ltrim( $r['url'] ?? '', '/' ), (int) ( $r['type'] ?? 301 ) );
				}
			}
		} elseif ( 'rankmath' === $source ) {
			$table = $wpdb->prefix . 'rank_math_redirections';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
				foreach ( $wpdb->get_results( "SELECT sources, url_to, header_code FROM $table WHERE status = 'active'" ) as $row ) { // phpcs:ignore WordPress.DB
					foreach ( (array) maybe_unserialize( $row->sources ) as $s ) {
						if ( ! is_array( $s ) || empty( $s['pattern'] ) || ! in_array( $s['comparison'] ?? 'exact', array( 'exact', 'start', 'regex' ), true ) ) {
							continue;
						}
						$pattern = array( 'exact' => '/' . ltrim( $s['pattern'], '/' ), 'start' => '/' . trim( $s['pattern'], '/' ) . '/*', 'regex' => '~' . $s['pattern'] )[ $s['comparison'] ?? 'exact' ];
						$out[]   = array( $pattern, $row->url_to, (int) $row->header_code );
					}
				}
			}
		} else {
			foreach ( get_posts( array( 'post_type' => 'seopress_404', 'posts_per_page' => -1, 'meta_key' => '_seopress_redirections_enabled', 'meta_value' => 'yes', 'suppress_filters' => true ) ) as $post ) { // phpcs:ignore WordPress.DB.SlowDBQuery
				$out[] = array( '/' . ltrim( $post->post_title, '/' ), (string) get_post_meta( $post->ID, '_seopress_redirections_value', true ), (int) get_post_meta( $post->ID, '_seopress_redirections_type', true ) );
			}
		}
		return $out;
	}
}

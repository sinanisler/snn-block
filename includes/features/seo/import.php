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
			'aioseo'   => array( 'All in One SEO', array() ), // A table of its own: aioseo_rows().
		);
	}

	/** source => array( name, number of pages with data ), only those found. */
	public static function found() {
		global $wpdb;
		$out = array();
		foreach ( self::sources() as $key => $source ) {
			if ( ! $source[1] ) {
				$count = count( self::aioseo_rows() );
				if ( $count ) {
					$out[ $key ] = array( 'name' => $source[0], 'count' => $count );
				}
				continue;
			}
			$keys  = array_values( array_unique( $source[1] ) );
			$marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($marks) AND meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB
			if ( $count ) {
				$out[ $key ] = array( 'name' => $source[0], 'count' => $count );
			}
		}
		return $out;
	}

	/** The pages All in One SEO has values for: list of array( id, our field => value ). */
	private static function aioseo_rows() {
		global $wpdb;
		$rows  = array();
		$table = $wpdb->prefix . 'aioseo_posts';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			foreach ( $wpdb->get_results( "SELECT * FROM $table", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB
				$own = empty( $r['robots_default'] );
				$row = array_filter( array( 'title' => $r['title'] ?? '', 'description' => $r['description'] ?? '', 'noindex' => $own && ! empty( $r['robots_noindex'] ) ? '1' : '', 'nofollow' => $own && ! empty( $r['robots_nofollow'] ) ? '1' : '', 'canonical' => $r['canonical_url'] ?? '', 'social_title' => $r['og_title'] ?? '', 'social_description' => $r['og_description'] ?? '' ) );
				if ( $row ) {
					$rows[] = array( 'id' => (int) $r['post_id'] ) + $row;
				}
			}
		}
		return $rows;
	}

	/** Title patterns of another plugin as our settings: array( types, taxes ) with title, desc, index. */
	private static function patterns( $source ) {
		$out = array( 'types' => array(), 'taxes' => array() );
		$put = function ( $group, $name, $field, $value ) use ( &$out ) {
			$value = is_string( $value ) ? self::tags( $value ) : '';
			if ( '' !== $value ) {
				$out[ $group ][ $name ][ $field ] = $value;
			}
		};
		$opt = function ( $name ) {
			$value = get_option( $name );
			$value = is_string( $value ) ? json_decode( $value, true ) : $value;
			return is_array( $value ) ? $value : array();
		};
		$all = array( 'types' => SNN_SEO_Settings::post_types(), 'taxes' => SNN_SEO_Settings::taxonomies() );
		$o   = $opt( array( 'yoast' => 'wpseo_titles', 'rankmath' => 'rank-math-options-titles', 'seopress' => 'seopress_titles_option_name', 'aioseo' => 'aioseo_options_dynamic' )[ $source ] );
		foreach ( $all as $group => $names ) {
			$tax = 'taxes' === $group;
			foreach ( $names as $n ) {
				if ( 'yoast' === $source ) {
					$put( $group, $n, 'title', $o[ 'title-' . ( $tax ? 'tax-' : '' ) . $n ] ?? '' );
					$put( $group, $n, 'desc', $o[ 'metadesc-' . ( $tax ? 'tax-' : '' ) . $n ] ?? '' );
					$hide = ! empty( $o[ 'noindex-' . ( $tax ? 'tax-' : '' ) . $n ] );
				} elseif ( 'rankmath' === $source ) {
					$put( $group, $n, 'title', $o[ ( $tax ? 'tax_' : 'pt_' ) . $n . '_title' ] ?? '' );
					$put( $group, $n, 'desc', $o[ ( $tax ? 'tax_' : 'pt_' ) . $n . '_description' ] ?? '' );
					$hide = in_array( 'noindex', (array) ( $o[ ( $tax ? 'tax_' : 'pt_' ) . $n . '_robots' ] ?? array() ), true );
				} elseif ( 'seopress' === $source ) {
					$row = $o[ $tax ? 'seopress_titles_tax_titles' : 'seopress_titles_single_titles' ][ $n ] ?? array();
					$put( $group, $n, 'title', $row['title'] ?? '' );
					$put( $group, $n, 'desc', $row['description'] ?? '' );
					$hide = ! empty( $row['noindex'] );
				} else {
					$row = $o['searchAppearance'][ $tax ? 'taxonomies' : 'postTypes' ][ $n ] ?? array();
					$put( $group, $n, 'title', $row['title'] ?? '' );
					$put( $group, $n, 'desc', $row['metaDescription'] ?? '' );
					$hide = isset( $row['show'] ) && ! $row['show'];
				}
				if ( $hide ) {
					$out[ $group ][ $n ]['index'] = false;
				}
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
		$aio  = array( 'post_title' => 'title', 'site_title' => 'sitename', 'separator_sa' => 'sep', 'tagline' => 'tagline', 'post_excerpt' => 'excerpt', 'post_excerpt_only' => 'excerpt', 'post_content' => 'excerpt', 'author_name' => 'name', 'categories' => 'category', 'taxonomy_title' => 'term', 'category_title' => 'term', 'taxonomy_description' => 'term_description', 'category_description' => 'term_description', 'current_year' => 'currentyear' );
		$text = preg_replace_callback( '/#([a-z][a-z_]+)/', function ( $m ) use ( $aio ) {
			return isset( $aio[ $m[1] ] ) ? '%%' . $aio[ $m[1] ] . '%%' : $m[0];
		}, $text );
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

	/** While true nothing is written: run() only counts and collects examples. */
	private static $dry    = false;
	private static $sample = array();

	/** Imports everything of one plugin. Returns the numbers of pages, terms and redirects changed, and with $dry examples. */
	public static function run( $source, $dry = false ) {
		self::$dry    = $dry;
		self::$sample = array();
		global $wpdb;
		$all = self::sources();
		if ( ! isset( $all[ $source ] ) ) {
			return new WP_Error( 'snn_seo_import', __( 'Nothing to import.', 'snn' ), array( 'status' => 400 ) );
		}
		$done = array( 'posts' => 0, 'terms' => 0, 'redirects' => 0, 'patterns' => 0 );
		foreach ( 'aioseo' === $source ? self::aioseo_rows() : array() as $row ) {
			$hit = false;
			foreach ( $row as $field => $value ) {
				$hit = ( 'id' !== $field && self::store( 'post', $row['id'], $field, self::value( 'yoast', $field, $value ) ) ) || $hit;
			}
			$done['posts'] += $hit ? 1 : 0;
		}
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
			$done[ $type . 's' ] += count( $changed );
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
		// Patterns: only for kinds of pages that still have ours.
		$now  = SNN_SEO_Settings::all();
		$next = array( 'types' => $now['types'], 'taxes' => $now['taxes'] );
		foreach ( self::patterns( $source ) as $group => $rows ) {
			foreach ( $rows as $name => $row ) {
				if ( empty( $now[ $group ][ $name ]['title'] ) && empty( $now[ $group ][ $name ]['desc'] ) ) {
					$next[ $group ][ $name ] = $row + ( $now[ $group ][ $name ] ?? array() );
					++$done['patterns'];
				}
			}
		}
		if ( $done['patterns'] && ! $dry ) {
			SNN_SEO_Settings::update( $next );
		}
		foreach ( class_exists( 'SNN_Redirects' ) ? self::redirects( $source ) : array() as $r ) {
			if ( $dry ) {
				++$done['redirects'];
				continue;
			}
			$done['redirects'] += is_wp_error( SNN_Redirects::save( $r[0], $r[1], $r[2] ) ) ? 0 : 1;
		}
		if ( $dry ) {
			return $done + array( 'sample' => self::$sample );
		}
		SNN_SEO_Sitemap::bump();
		return $done;
	}

	private static function store( $type, $id, $field, $value ) {
		$key = '_snn_seo_' . $field;
		if ( '' === $value || ( 'post' === $type ? ! get_post( $id ) : ! get_term( $id ) instanceof WP_Term ) || '' !== (string) get_metadata( $type, $id, $key, true ) ) {
			return false;
		}
		if ( self::$dry ) {
			if ( count( self::$sample ) < 8 && in_array( $field, array( 'title', 'description' ), true ) ) {
				self::$sample[] = array( 'page' => SNN_SEO_Text::plain( 'post' === $type ? get_the_title( $id ) : get_term( $id )->name ), 'field' => $field, 'value' => $value );
			}
			return true;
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
		} elseif ( 'aioseo' === $source ) {
			$table = $wpdb->prefix . 'aioseo_redirects';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
				foreach ( $wpdb->get_results( "SELECT source_url, target_url, type, regex FROM $table WHERE enabled = 1" ) as $row ) { // phpcs:ignore WordPress.DB
					$out[] = array( $row->regex ? '~' . $row->source_url : '/' . ltrim( $row->source_url, '/' ), $row->target_url, (int) $row->type );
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

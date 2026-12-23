<?php
/**
 * /sitemap.xml: only pages that may be found, with the date of their last change, their pictures and languages. It takes
 * the place of WordPress' wp-sitemap.xml. The addresses are answered before routing, so no permalink rules are needed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Sitemap {

	const PER_PAGE = 500;
	const VERSION  = 'snn_seo_sitemap_v';

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'route' ), 1 );
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'replace_core' ) );
		add_action( 'save_post', array( __CLASS__, 'bump_post' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'bump_post' ), 10, 2 );
		foreach ( array( 'created_term', 'edited_term', 'delete_term', 'update_option_page_on_front', 'update_option_page_for_posts', 'update_option_permalink_structure', 'update_option_snn_translation', 'snn_translation_published', 'snn_translation_unpublished', 'update_option_snn_tr_paths', 'add_option_snn_tr_paths', 'switch_theme' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'bump' ), 10, 0 );
		}
	}

	public static function active() {
		return SNN_SEO::on() && SNN_SEO_Settings::get( 'sitemap' );
	}

	public static function replace_core( $enabled ) {
		return self::active() ? false : $enabled;
	}

	public static function url( $file = 'sitemap.xml' ) {
		return home_url( '/' . $file );
	}

	/** Something changed: the stored files are built again when they are next asked for. */
	public static function bump() {
		update_option( self::VERSION, (string) microtime( true ), true );
	}

	/** Log entries, revisions and drafts of other types do not count. */
	public static function bump_post( $id, $post = null ) {
		if ( $post && in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ) {
			self::bump();
		}
	}

	public static function route( $wp ) {
		$path = (string) $wp->request;
		if ( ! self::active() || ! preg_match( '#^(?:wp-)?sitemap[a-z0-9_\-]*\.(?:xml|xsl)$#', $path ) ) {
			return;
		}
		if ( 0 === strpos( $path, 'wp-sitemap' ) || ( class_exists( 'SNN_TR_Front' ) && '' !== SNN_TR_Front::lang() ) ) {
			wp_safe_redirect( self::url(), 301 );
			exit;
		}
		if ( 'sitemap.xsl' === $path ) {
			header( 'Content-Type: text/xsl; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo self::style(); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		$xml = self::file( $path );
		if ( null === $xml ) {
			return; // Not one of ours: WordPress answers with its 404.
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/** One file, from the store or built now; null: there is no such file. */
	public static function file( $path ) {
		$key = 'snn_seo_map_' . md5( get_option( self::VERSION, '0' ) . '|' . home_url() . '|' . $path );
		$xml = get_transient( $key );
		if ( is_string( $xml ) && '' !== $xml ) {
			return $xml;
		}
		if ( 'sitemap.xml' === $path ) {
			$xml = self::index();
		} elseif ( preg_match( '#^sitemap-([a-z0-9_\-]+)-(\d+)\.xml$#', $path, $m ) ) {
			$urls = self::urls( $m[1], max( 1, (int) $m[2] ) );
			$xml  = $urls ? self::urlset( $urls ) : null;
		} else {
			$xml = null;
		}
		if ( null !== $xml ) {
			set_transient( $key, $xml, 12 * HOUR_IN_SECONDS );
		}
		return $xml;
	}

	/** The parts: name => what it lists. */
	private static function parts() {
		$parts = array( 'main' => 'main' );
		foreach ( SNN_SEO_Settings::post_types() as $type ) {
			$set = SNN_SEO_Settings::type( $type );
			if ( $set['index'] && $set['sitemap'] ) {
				$parts[ $type ] = 'type';
			}
		}
		foreach ( SNN_SEO_Settings::taxonomies() as $tax ) {
			$set = SNN_SEO_Settings::tax( $tax );
			if ( $set['index'] && $set['sitemap'] && ! isset( $parts[ $tax ] ) ) {
				$parts[ $tax ] = 'tax';
			}
		}
		if ( SNN_SEO_Settings::get( 'author_index' ) && ! isset( $parts['author'] ) ) {
			$parts['author'] = 'author';
		}
		return $parts;
	}

	private static function index() {
		$out = '';
		foreach ( self::parts() as $name => $kind ) {
			if ( 'type' === $kind ) {
				foreach ( self::files( $name ) as $i => $date ) {
					$out .= '<sitemap><loc>' . esc_url( self::url( 'sitemap-' . $name . '-' . ( $i + 1 ) . '.xml' ) ) . '</loc>' . ( '' !== $date ? '<lastmod>' . $date . '</lastmod>' : '' ) . "</sitemap>\n";
				}
				continue;
			}
			$urls = self::urls( $name );
			if ( $urls ) {
				$dates = array_filter( array_column( $urls, 'date' ) );
				$out  .= '<sitemap><loc>' . esc_url( self::url( 'sitemap-' . $name . '-1.xml' ) ) . '</loc>' . ( $dates ? '<lastmod>' . max( $dates ) . '</lastmod>' : '' ) . "</sitemap>\n";
			}
		}
		return self::head() . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $out . '</sitemapindex>';
	}

	private static function head() {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<?xml-stylesheet type="text/xsl" href="' . esc_url( self::url( 'sitemap.xsl' ) ) . '"?>' . "\n";
	}

	private static function date( $gmt ) {
		return $gmt && '0000-00-00 00:00:00' !== $gmt ? gmdate( 'Y-m-d\TH:i:s\+00:00', strtotime( $gmt . ' UTC' ) ) : '';
	}

	/** The entries of one file: list of array( url, date, images, languages (code => url) ). */
	public static function urls( $name, $page = 1 ) {
		$kind = self::parts()[ $name ] ?? '';
		if ( 'type' === $kind ) {
			return self::of_type( $name, $page );
		}
		if ( $page > 1 || '' === $kind ) {
			return array();
		}
		return 'main' === $kind ? self::of_archives() : ( 'tax' === $kind ? self::of_tax( $name ) : self::of_authors() );
	}

	/** The files of a post type: list of their last changes. Only IDs and dates are read, not the posts. */
	private static function files( $type ) {
		global $wpdb;
		$out = array();
		for ( $page = 1; $page <= 1000; $page++ ) {
			$ids = get_posts( array( 'fields' => 'ids', 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) + self::args( $type, $page ) );
			if ( ! $ids ) {
				break;
			}
			$list  = implode( ',', array_map( 'intval', $ids ) );
			$other = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = '_snn_seo_canonical' AND meta_value <> '' AND post_id IN ($list)" ); // phpcs:ignore WordPress.DB
			if ( $other >= count( $ids ) && ! self::of_type( $type, $page ) ) {
				break; // Copies only.
			}
			$out[] = self::date( $wpdb->get_var( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE ID IN ($list)" ) ); // phpcs:ignore WordPress.DB
			if ( count( $ids ) < self::PER_PAGE ) {
				break;
			}
		}
		return $out;
	}

	/** The posts of one file. */
	private static function args( $type, $page ) {
		return array(
			'post_type'        => $type,
			'post_status'      => 'publish',
			'posts_per_page'   => self::PER_PAGE,
			'offset'           => ( $page - 1 ) * self::PER_PAGE,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'has_password'     => false,
			'post__not_in'     => array_merge( SNN_SEO_Page::private_pages(), self::stand_ins() ), // phpcs:ignore WordPressVIPMinimum
			'suppress_filters' => false,
			'no_found_rows'    => true,
			'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'OR',
				array( 'key' => '_snn_seo_noindex', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_snn_seo_noindex', 'value' => '1', 'compare' => '!=' ),
			),
		);
	}

	private static function of_type( $type, $page ) {
		$posts = get_posts( self::args( $type, $page ) );
		$out   = array();
		foreach ( $posts as $post ) {
			$canonical = (string) SNN_SEO_Page::field( $post, 'canonical' );
			$url       = get_permalink( $post );
			if ( ! $url || ( '' !== $canonical && untrailingslashit( $canonical ) !== untrailingslashit( $url ) ) ) {
				continue;
			}
			$out[] = array( 'url' => $url, 'date' => self::date( $post->post_modified_gmt ), 'images' => self::images( $post ), 'post' => $post->ID );
		}
		// Every entry of this file was left out, but a later file may have some.
		return $out ? $out : ( count( $posts ) === self::PER_PAGE ? self::of_type( $type, $page + 1 ) : array() );
	}

	/** Pages that stand for an archive are listed with the archives. */
	public static function stand_ins() {
		$ids = array( 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0 );
		if ( function_exists( 'wc_get_page_id' ) ) {
			$ids[] = (int) wc_get_page_id( 'shop' );
		}
		return array_values( array_filter( $ids, function ( $id ) {
			return $id > 0;
		} ) );
	}

	/** The featured picture and the pictures of the page. */
	private static function images( WP_Post $post ) {
		$ids = array( (int) get_post_thumbnail_id( $post ) );
		if ( preg_match_all( '/"imageId":(\d+)|wp-image-(\d+)/', $post->post_content, $m ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $m[1] ), array_map( 'intval', $m[2] ) );
		}
		$out = array();
		foreach ( array_slice( array_unique( array_filter( $ids ) ), 0, 20 ) as $id ) {
			$url = wp_get_attachment_url( $id );
			if ( $url ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	private static function last_change( $type ) {
		global $wpdb;
		return self::date( $wpdb->get_var( $wpdb->prepare( "SELECT MAX(post_modified_gmt) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", $type ) ) );
	}

	/** The home page with latest posts, the posts page, the shop and the other archives. */
	private static function of_archives() {
		$out = array();
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			$out[] = array( 'url' => home_url( '/' ), 'date' => self::last_change( 'post' ) );
		} elseif ( get_option( 'page_for_posts' ) ) {
			$page = get_post( (int) get_option( 'page_for_posts' ) );
			if ( $page && '' === SNN_SEO_Page::hidden( $page ) ) {
				$out[] = array( 'url' => get_permalink( $page ), 'date' => self::last_change( 'post' ) );
			}
		}
		foreach ( SNN_SEO_Settings::post_types() as $type ) {
			$set  = SNN_SEO_Settings::type( $type );
			$link = get_post_type_object( $type )->has_archive && $set['index'] && $set['sitemap'] ? get_post_type_archive_link( $type ) : '';
			$shop = 'product' === $type && function_exists( 'wc_get_page_id' ) ? get_post( max( 0, (int) wc_get_page_id( 'shop' ) ) ) : null;
			$date = $link ? self::last_change( $type ) : '';
			if ( $link && '' !== $date && ( ! $shop || ! SNN_SEO_Page::field( $shop, 'noindex' ) ) ) {
				$out[] = array( 'url' => $link, 'date' => $date );
			}
		}
		return $out;
	}

	private static function of_tax( $tax ) {
		global $wpdb;
		$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true, 'number' => 5000, 'orderby' => 'term_id' ) );
		if ( ! is_array( $terms ) || ! $terms ) {
			return array();
		}
		$dates = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id, MAX(p.post_modified_gmt) AS d FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish' WHERE tt.taxonomy = %s GROUP BY tt.term_id", $tax ), OBJECT_K );
		$out   = array();
		foreach ( $terms as $term ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) && ! SNN_SEO_Page::field( $term, 'noindex' ) && '' === (string) SNN_SEO_Page::field( $term, 'canonical' ) ) {
				$out[] = array( 'url' => $link, 'date' => self::date( $dates[ $term->term_id ]->d ?? '' ) );
			}
		}
		return $out;
	}

	private static function of_authors() {
		$out = array();
		foreach ( get_users( array( 'has_published_posts' => array( 'post' ), 'number' => 1000, 'orderby' => 'ID' ) ) as $user ) {
			$last  = get_posts( array( 'author' => $user->ID, 'posts_per_page' => 1, 'orderby' => 'modified' ) );
			$out[] = array( 'url' => get_author_posts_url( $user->ID ), 'date' => $last ? self::date( $last[0]->post_modified_gmt ) : '' );
		}
		return $out;
	}

	/** The languages an entry can be read in: code => address; empty with one language. */
	private static function languages( array $entry ) {
		if ( ! class_exists( 'SNN_TR_Languages' ) || ! SNN_TR_Languages::targets() ) {
			return array();
		}
		$out = array( SNN_TR_Languages::settings()['default'] => $entry['url'] );
		foreach ( array_keys( SNN_TR_Languages::targets() ) as $code ) {
			if ( empty( $entry['post'] ) || SNN_TR_Store::is_live( $entry['post'], $code ) ) {
				$out[ $code ] = SNN_TR_Front::url( $entry['url'], $code );
			}
		}
		return count( $out ) > 1 ? $out : array();
	}

	private static function urlset( array $urls ) {
		$out = '';
		foreach ( $urls as $entry ) {
			$languages = self::languages( $entry );
			$inside    = '' !== $entry['date'] ? '<lastmod>' . $entry['date'] . '</lastmod>' : '';
			foreach ( $languages as $code => $url ) {
				$inside .= '<xhtml:link rel="alternate" hreflang="' . esc_attr( $code ) . '" href="' . esc_url( $url ) . '"/>';
			}
			foreach ( $entry['images'] ?? array() as $image ) {
				$inside .= '<image:image><image:loc>' . esc_url( $image ) . '</image:loc></image:image>';
			}
			foreach ( $languages ? $languages : array( $entry['url'] ) as $url ) {
				$out .= '<url><loc>' . esc_url( $url ) . '</loc>' . $inside . "</url>\n";
			}
		}
		return self::head() . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n" . $out . '</urlset>';
	}

	/** How the files look when a person opens them. */
	private static function style() {
		return '<?xml version="1.0" encoding="UTF-8"?><xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" exclude-result-prefixes="s"><xsl:output method="html" encoding="UTF-8"/><xsl:template match="/"><html><head><title>' . esc_html__( 'Sitemap', 'snn' ) . '</title><meta name="viewport" content="width=device-width,initial-scale=1"/><style>body{font:15px/1.5 system-ui,sans-serif;color:#1e1e1e;max-width:900px;margin:40px auto;padding:0 20px}h1{font-size:22px}p{color:#646970}table{width:100%;border-collapse:collapse}td{padding:8px 0;border-bottom:1px solid #e0e0e0;overflow-wrap:anywhere}td+td{color:#646970;white-space:nowrap;padding-left:20px;text-align:right}a{color:#3858e9;text-decoration:none}</style></head><body><h1>' . esc_html__( 'Sitemap', 'snn' ) . '</h1><p>' . esc_html__( 'For search engines: the pages of this website and when they last changed.', 'snn' ) . '</p><table><xsl:for-each select="//s:sitemap|//s:url"><tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr></xsl:for-each></table></body></html></xsl:template></xsl:stylesheet>';
	}
}

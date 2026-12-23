<?php
/**
 * Routes snn/v1/seo/…: the settings app (administrators) and the editor panel (whoever may edit the post).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		$admin = function () {
			return current_user_can( 'manage_options' );
		};
		$staff = function () {
			return current_user_can( 'edit_others_posts' );
		};
		$own   = function ( WP_REST_Request $r ) {
			$object = self::object( $r );
			return $object && ( $object instanceof WP_Term ? current_user_can( 'edit_term', $object->term_id ) : current_user_can( 'edit_post', $object->ID ) );
		};
		$pic   = function ( WP_REST_Request $r ) {
			return 'attachment' === get_post_type( (int) $r['id'] ) && current_user_can( 'edit_post', (int) $r['id'] );
		};
		$list  = array(
			'settings'  => array( 'POST', $admin ),
			'overview'  => array( 'GET', $staff ),
			'scan'      => array( 'POST', $staff ),
			'pages'     => array( 'GET', $staff ),
			'results'   => array( 'GET', $staff ),
			'refresh'   => array( 'POST', $admin ),
			'connect'   => array( 'POST', $admin ),
			'handin'    => array( 'POST', $admin ),
			'sitemaps'  => array( 'GET', $admin ),
			'share'     => array( 'POST', $admin ),
			'pictures'  => array( 'GET', $staff ),
			'alt'       => array( 'POST', $pic ),
			'write-alt' => array( 'POST', $pic ),
			'inspect'   => array( 'POST', $own ),
			'links'     => array( 'POST', $own ),
			'business'  => array( 'POST', $admin ),
			'robots'    => array( 'GET', $admin ),
			'import'    => array( 'POST', $admin ),
			'reset'     => array( 'POST', $admin ),
			'save'      => array( 'POST', $own ),
			'preview'   => array( 'POST', $own ),
			'write'     => array( 'POST', $own ),
		);
		foreach ( $list as $route => $about ) {
			register_rest_route( 'snn/v1', '/seo/' . $route, array( 'methods' => $about[0], 'callback' => array( __CLASS__, str_replace( '-', '_', $route ) ), 'permission_callback' => $about[1] ) );
		}
	}

	private static function object( WP_REST_Request $r ) {
		$object = 'term' === $r['kind'] ? get_term( (int) $r['id'] ) : get_post( (int) $r['id'] );
		return $object instanceof WP_Term || $object instanceof WP_Post ? $object : null;
	}

	public static function settings( WP_REST_Request $r ) {
		return SNN_SEO_Settings::update( (array) $r['settings'] );
	}

	public static function overview() {
		return SNN_SEO_Checks::overview();
	}

	/** Checks a few pages; the app asks again until none are left. */
	public static function scan( WP_REST_Request $r ) {
		$ids = array_slice( array_map( 'intval', (array) $r['ids'] ), 0, 5 );
		foreach ( $ids as $id ) {
			SNN_SEO_Checks::scan( $id );
		}
		return array( 'done' => $ids );
	}

	private static function row( $object ) {
		$term = $object instanceof WP_Term;
		$p    = $term ? SNN_SEO_Page::of_term( $object ) : SNN_SEO_Page::of_post( $object );
		$own  = array(
			'title'       => (string) SNN_SEO_Page::field( $object, 'title' ),
			'description' => (string) SNN_SEO_Page::field( $object, 'description' ),
			'noindex'     => (bool) SNN_SEO_Page::field( $object, 'noindex' ),
		);
		return array(
			'kind'   => $term ? 'term' : 'post',
			'id'     => $term ? $object->term_id : $object->ID,
			'name'   => SNN_SEO_Text::plain( $term ? $object->name : get_the_title( $object ) ),
			'edit'   => (string) ( $term ? get_edit_term_link( $object ) : get_edit_post_link( $object, 'raw' ) ),
			'view'   => $p['url'],
			'title'  => $p['title'],
			'desc'   => $p['description'],
			'own'    => $own,
			'hidden' => $p['noindex'],
		);
	}

	/** One page of the list: a post type or taxonomy, search words, and a filter ('', no_desc, hidden). */
	public static function pages( WP_REST_Request $r ) {
		$of     = sanitize_key( $r['of'] );
		$page   = max( 1, (int) $r['page'] );
		$search = sanitize_text_field( (string) $r['search'] );
		$filter = (string) $r['filter'];
		$size   = 20;
		$empty  = function ( $key ) {
			return array( 'relation' => 'OR', array( 'key' => $key, 'compare' => 'NOT EXISTS' ), array( 'key' => $key, 'value' => '' ) );
		};
		$meta   = array();
		if ( 'no_desc' === $filter ) {
			$meta = $empty( '_snn_seo_description' );
		} elseif ( 'no_title' === $filter ) {
			$meta = $empty( '_snn_seo_title' );
		} elseif ( 'hidden' === $filter ) {
			$meta = array( array( 'key' => '_snn_seo_noindex', 'value' => '1' ) );
		}
		$rows = array();
		if ( in_array( $of, SNN_SEO_Settings::taxonomies(), true ) ) {
			$args  = array( 'taxonomy' => $of, 'hide_empty' => false, 'search' => $search, 'meta_query' => $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$total = (int) wp_count_terms( $args );
			$list  = get_terms( $args + array( 'number' => $size, 'offset' => ( $page - 1 ) * $size ) );
		} else {
			$type  = in_array( $of, SNN_SEO_Settings::post_types(), true ) ? $of : 'page';
			$query = new WP_Query( array( 'post_type' => $type, 'post_status' => 'publish', 's' => $search, 'posts_per_page' => $size, 'paged' => $page, 'orderby' => 'modified', 'meta_query' => $meta ) + ( in_array( $filter, array( 'long', 'same', 'no_image' ), true ) ? array( 'post__in' => self::filtered( $type, $filter ) ) : array() ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$total = (int) $query->found_posts;
			$list  = $query->posts;
		}
		foreach ( is_array( $list ) ? $list : array() as $object ) {
			$rows[] = self::row( $object );
		}
		return array( 'rows' => $rows, 'total' => $total, 'pages' => (int) ceil( $total / $size ) );
	}

	/** IDs of the posts a filter finds by reading, not by a query. */
	private static function filtered( $type, $filter ) {
		$out    = array( 0 );
		$titles = array();
		foreach ( get_posts( array( 'post_type' => $type, 'posts_per_page' => SNN_SEO_Checks::MOST, 'has_password' => false ) ) as $post ) {
			$p = SNN_SEO_Page::of_post( $post );
			if ( ( 'long' === $filter && SNN_SEO_Checks::width( $p['title'] ) > SNN_SEO_Checks::WIDTH ) || ( 'no_image' === $filter && ! $p['image'] ) ) {
				$out[] = $post->ID;
			}
			$titles[ mb_strtolower( $p['title'] ) ][] = $post->ID;
		}
		foreach ( 'same' === $filter ? $titles : array() as $ids ) {
			$out = count( $ids ) > 1 ? array_merge( $out, $ids ) : $out;
		}
		return $out;
	}

	public static function save( WP_REST_Request $r ) {
		$object = self::object( $r );
		SNN_SEO_Editor::store( $object, array_intersect_key( (array) $r['fields'], array( 'title' => 1, 'description' => 1, 'noindex' => 1 ) ) );
		return self::row( $object );
	}

	/** The panel's live preview: the post as it stands in the editor, not saved yet. */
	public static function preview( WP_REST_Request $r ) {
		$post = self::object( $r );
		if ( $post instanceof WP_Term ) {
			return self::preview_term( clone $post, $r );
		}
		$post = clone $post;
		foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt' ) as $key => $field ) {
			if ( is_string( $r[ $key ] ) ) {
				$post->$field = $r[ $key ];
			}
		}
		$fields = (array) $r['fields'];
		$over   = function ( $value, $id, $key, $single ) use ( $post, $fields ) {
			$name = 0 === strpos( (string) $key, '_snn_seo_' ) ? substr( $key, 9 ) : '';
			if ( (int) $id !== $post->ID || ! isset( $fields[ $name ], SNN_SEO_Page::FIELDS[ $name ] ) ) {
				return $value;
			}
			$new = SNN_SEO_Editor::clean( $name, $fields[ $name ] );
			return $single ? $new : array( $new );
		};
		add_filter( 'get_post_metadata', $over, 20, 4 );
		$p     = SNN_SEO_Page::of_post( $post );
		$check = $r['checks'] ? SNN_SEO_Checks::report( $post, (bool) $r['deep'] ) : null;
		$image = (int) ( $fields['social_image'] ?? 0 );
		$p['image'] = $image ? $image : ( (int) $r['featured'] ? (int) $r['featured'] : SNN_SEO_Page::content_image( $post ) );
		$share = SNN_SEO_Page::image( $p );
		remove_filter( 'get_post_metadata', $over, 20 );
		$link = 'publish' === $post->post_status ? $p['url'] : home_url( '/' . ( '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title ) ) . '/' );
		return array( 'title' => $p['title'], 'description' => $p['description'], 'url' => $link, 'noindex' => $p['noindex'], 'image' => $share ? $share['url'] : '', 'report' => $check );
	}

	private static function preview_term( WP_Term $term, WP_REST_Request $r ) {
		foreach ( array( 'title' => 'name', 'excerpt' => 'description' ) as $key => $field ) {
			$term->$field = is_string( $r[ $key ] ) ? $r[ $key ] : $term->$field;
		}
		$fields = (array) $r['fields'];
		$over   = function ( $value, $id, $key, $single ) use ( $term, $fields ) {
			$name = 0 === strpos( (string) $key, '_snn_seo_' ) ? substr( $key, 9 ) : '';
			if ( (int) $id !== $term->term_id || ! isset( $fields[ $name ], SNN_SEO_Page::FIELDS[ $name ] ) ) {
				return $value;
			}
			$new = SNN_SEO_Editor::clean( $name, $fields[ $name ] );
			return $single ? $new : array( $new );
		};
		add_filter( 'get_term_metadata', $over, 20, 4 );
		$p     = SNN_SEO_Page::of_term( $term );
		$share = SNN_SEO_Page::image( $p );
		remove_filter( 'get_term_metadata', $over, 20 );
		return array( 'title' => $p['title'], 'description' => $p['description'], 'url' => $p['url'], 'noindex' => $p['noindex'], 'image' => $share ? $share['url'] : '', 'report' => null );
	}

	/* Results of Google and Bing */

	public static function results() {
		$out = SNN_SEO_Results::report();
		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $out['connect'], $out['errors'] );
		}
		return $out + array( 'errors' => array(), 'connect' => null );
	}

	public static function refresh() {
		SNN_SEO_Results::fetch();
		return SNN_SEO_Results::report();
	}

	/** Connects a service, chooses its website, or disconnects it. The key is tried before it is kept. */
	public static function connect( WP_REST_Request $r ) {
		$service = 'bing' === $r['service'] ? 'bing' : 'google';
		$sites   = array( 'SNN_SEO_' . ucfirst( $service ), 'sites' );
		$bad     = function ( $text ) {
			return new WP_Error( 'snn_seo_connect', $text, array( 'status' => 400 ) );
		};
		if ( $r['off'] ) {
			$kept = SNN_SEO_Results::kept();
			unset( $kept[ $service ], $kept[ $service . '_error' ] );
			update_option( SNN_SEO_Results::OPTION, $kept, false );
			SNN_SEO_Connect::put( array( $service => '', $service . '_site' => '' ) );
			return SNN_SEO_Results::report() + array( 'sites' => array() );
		}
		if ( is_string( $r['key'] ) && '' !== trim( $r['key'] ) ) {
			$key = trim( $r['key'] );
			if ( 'google' === $service ) {
				$read = SNN_SEO_Connect::read_key( $key );
				if ( ! $read ) {
					return $bad( __( 'This is not the key file of a service account. It is a .json file with "type": "service_account".', 'snn' ) );
				}
				$key = wp_json_encode( $read );
			} elseif ( ! preg_match( '/^[A-Za-z0-9]{16,128}$/', $key ) ) {
				return $bad( __( 'This is not an API key of Bing.', 'snn' ) );
			}
			$before = get_option( SNN_SEO_Connect::OPTION );
			SNN_SEO_Connect::put( array( $service => SNN_Mail_Crypt::close( $key ), $service . '_site' => '' ) );
			$found = call_user_func( $sites );
			if ( is_wp_error( $found ) ) {
				update_option( SNN_SEO_Connect::OPTION, $before, false );
				return $found;
			}
		} else {
			$found = call_user_func( $sites );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
		}
		$site = in_array( $r['site'], $found, true ) ? $r['site'] : SNN_SEO_Connect::site( $service );
		$site = in_array( $site, $found, true ) ? $site : SNN_SEO_Connect::pick( $found );
		SNN_SEO_Connect::put( array( $service . '_site' => $site ) );
		if ( '' !== $site ) {
			SNN_SEO_Results::fetch();
		}
		return SNN_SEO_Results::report() + array( 'sites' => $found );
	}

	/** Hands the sitemap in at every connected service. */
	public static function handin() {
		$out = array();
		foreach ( array( 'google' => 'SNN_SEO_Google', 'bing' => 'SNN_SEO_Bing' ) as $service => $class ) {
			if ( SNN_SEO_Connect::status()[ $service ]['on'] ) {
				$answer          = call_user_func( array( $class, 'submit' ) );
				$out[ $service ] = is_wp_error( $answer ) ? $answer->get_error_message() : '';
			}
		}
		return $out;
	}

	/** The sitemap at Google, and what IndexNow answered. */
	public static function sitemaps() {
		$google = SNN_SEO_Connect::google() && '' !== SNN_SEO_Connect::site( 'google' ) ? SNN_SEO_Google::sitemap() : false;
		return array( 'google' => is_wp_error( $google ) ? array( 'error' => $google->get_error_message() ) : $google, 'log' => array_values( (array) get_option( SNN_SEO_Crawlers::LOG, array() ) ) );
	}

	public static function inspect( WP_REST_Request $r ) {
		$object = self::object( $r );
		$p      = $object instanceof WP_Term ? SNN_SEO_Page::of_term( $object ) : SNN_SEO_Page::of_post( $object );
		return SNN_SEO_Google::inspect( $p['url'] );
	}

	/** An example of a drawn share picture. */
	public static function share( WP_REST_Request $r ) {
		$last = get_posts( array( 'post_type' => SNN_SEO_Settings::post_types(), 'posts_per_page' => 1 ) );
		return array( 'url' => SNN_SEO_Share::possible() ? SNN_SEO_Share::file( $last ? SNN_SEO_Text::plain( get_the_title( $last[0] ) ) : get_bloginfo( 'name' ), (string) sanitize_hex_color( (string) $r['color'] ) ) : '', 'color' => SNN_SEO_Share::color() );
	}

	/* Links and pictures */

	/** Pages of this site a text could link to: their title is mentioned, and there is no link yet. */
	public static function links( WP_REST_Request $r ) {
		$post = self::object( $r );
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		$post = clone $post;
		if ( is_string( $r['content'] ) ) {
			$post->post_content = $r['content'];
		}
		$words = function ( $text ) {
			preg_match_all( '/\p{L}{4,}/u', mb_strtolower( $text ), $m );
			return array_unique( $m[0] );
		};
		$have = array_flip( $words( $post->post_title . ' ' . SNN_SEO_Text::outline( $post, 40000 ) ) );
		$out  = array();
		foreach ( get_posts( array( 'post_type' => SNN_SEO_Settings::post_types(), 'posts_per_page' => 500, 'post__not_in' => array( $post->ID ), 'has_password' => false ) ) as $other ) { // phpcs:ignore WordPressVIPMinimum
			$title = $words( get_the_title( $other ) );
			$url   = get_permalink( $other );
			$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( ! $title || '' !== SNN_SEO_Page::hidden( $other ) || false !== strpos( $post->post_content, untrailingslashit( $path ) . '/"' ) || false !== strpos( $post->post_content, untrailingslashit( $path ) . '"' ) || false !== strpos( str_replace( '\\/', '/', $post->post_content ), untrailingslashit( $path ) . '\\u0022' ) ) {
				continue;
			}
			$hits = count( array_filter( $title, function ( $w ) use ( $have ) {
				return isset( $have[ $w ] );
			} ) );
			if ( $hits / count( $title ) >= ( count( $title ) > 3 ? 0.6 : 1 ) ) { // A short title: every word.
				$out[] = array( 'title' => SNN_SEO_Text::plain( get_the_title( $other ) ), 'url' => $url, 'hits' => $hits );
			}
		}
		usort( $out, function ( $a, $b ) {
			return $b['hits'] <=> $a['hits'];
		} );
		return array_slice( $out, 0, 5 );
	}

	/** Library pictures without an alt text, as the last checks found them. */
	public static function pictures() {
		global $wpdb;
		$ids = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id DESC LIMIT 3000", SNN_SEO_Checks::META ) ) as $scan ) {
			$ids = array_merge( $ids, (array) ( maybe_unserialize( $scan )['bare'] ?? array() ) );
		}
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			if ( count( $out ) < 50 && 'attachment' === get_post_type( $id ) && '' === trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) && current_user_can( 'edit_post', $id ) ) {
				$out[] = array( 'id' => $id, 'url' => (string) wp_get_attachment_image_url( $id, 'medium' ), 'name' => wp_basename( (string) get_attached_file( $id ) ) );
			}
		}
		return $out;
	}

	public static function alt( WP_REST_Request $r ) {
		update_post_meta( (int) $r['id'], '_wp_attachment_image_alt', wp_slash( sanitize_text_field( (string) $r['text'] ) ) );
		return array( 'saved' => true );
	}

	public static function write_alt( WP_REST_Request $r ) {
		return SNN_SEO_AI::alt( (int) $r['id'] );
	}

	/** AI texts for a post or term; for the editor, with the text as it stands there. */
	public static function write( WP_REST_Request $r ) {
		$object = clone self::object( $r );
		if ( $object instanceof WP_Post ) {
			$object->post_title   = is_string( $r['title'] ) ? $r['title'] : $object->post_title;
			$object->post_content = is_string( $r['content'] ) ? $r['content'] : $object->post_content;
		}
		return SNN_SEO_AI::write( $object );
	}

	public static function business( WP_REST_Request $r ) {
		$clean = SNN_SEO_Settings::clean( array( 'business' => (array) $r['business'] ) )['business'];
		return array( 'data' => SNN_SEO_Schema::publisher( $clean ), 'wrong' => 'local' === $clean['kind'] ? SNN_SEO_Schema::hours( $clean['hours'] )[1] : array(), 'special' => 'local' === $clean['kind'] ? SNN_SEO_Schema::special( $clean['special'] )[1] : array() );
	}

	public static function robots() {
		return array( 'text' => SNN_SEO_Crawlers::robots_now() );
	}

	public static function import( WP_REST_Request $r ) {
		$out = SNN_SEO_Import::run( (string) $r['source'], (bool) $r['dry'] );
		return is_wp_error( $out ) || $r['dry'] ? $out : $out + array( 'settings' => SNN_SEO_Settings::all() );
	}

	public static function reset() {
		SNN_SEO_Settings::reset();
		return SNN_SEO_Settings::all();
	}
}

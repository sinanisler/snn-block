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
		$own   = function ( WP_REST_Request $r ) {
			$object = self::object( $r );
			return $object && ( $object instanceof WP_Term ? current_user_can( 'edit_term', $object->term_id ) : current_user_can( 'edit_post', $object->ID ) );
		};
		$list  = array(
			'settings'  => array( 'POST', $admin ),
			'overview'  => array( 'GET', $admin ),
			'scan'      => array( 'POST', $admin ),
			'pages'     => array( 'GET', $admin ),
			'business'  => array( 'POST', $admin ),
			'robots'    => array( 'GET', $admin ),
			'redirects' => array( 'GET,POST', $admin ),
			'import'    => array( 'POST', $admin ),
			'reset'     => array( 'POST', $admin ),
			'save'      => array( 'POST', $own ),
			'preview'   => array( 'POST', $own ),
			'write'     => array( 'POST', $own ),
		);
		foreach ( $list as $route => $about ) {
			register_rest_route( 'snn/v1', '/seo/' . $route, array( 'methods' => $about[0], 'callback' => array( __CLASS__, $route ), 'permission_callback' => $about[1] ) );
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
			$query = new WP_Query( array( 'post_type' => $type, 'post_status' => 'publish', 's' => $search, 'posts_per_page' => $size, 'paged' => $page, 'orderby' => 'modified', 'meta_query' => $meta ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			$total = (int) $query->found_posts;
			$list  = $query->posts;
		}
		foreach ( is_array( $list ) ? $list : array() as $object ) {
			$rows[] = self::row( $object );
		}
		return array( 'rows' => $rows, 'total' => $total, 'pages' => (int) ceil( $total / $size ) );
	}

	public static function save( WP_REST_Request $r ) {
		$object = self::object( $r );
		SNN_SEO_Editor::store( $object, array_intersect_key( (array) $r['fields'], array( 'title' => 1, 'description' => 1, 'noindex' => 1 ) ) );
		return self::row( $object );
	}

	/** The panel's live preview: the post as it stands in the editor, not saved yet. */
	public static function preview( WP_REST_Request $r ) {
		$post = self::object( $r );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'snn_seo', 'No post.', array( 'status' => 404 ) );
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
		$p['image'] = $image ? $image : (int) ( $r['featured'] ?? $p['image'] );
		$share = SNN_SEO_Page::image( $p );
		remove_filter( 'get_post_metadata', $over, 20 );
		$link = 'publish' === $post->post_status ? $p['url'] : home_url( '/' . ( '' !== $post->post_name ? $post->post_name : sanitize_title( $post->post_title ) ) . '/' );
		return array( 'title' => $p['title'], 'description' => $p['description'], 'url' => $link, 'noindex' => $p['noindex'], 'image' => $share ? $share['url'] : '', 'report' => $check );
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
		return array( 'data' => SNN_SEO_Schema::publisher( $clean ), 'wrong' => 'local' === $clean['kind'] ? SNN_SEO_Schema::hours( $clean['hours'] )[1] : array() );
	}

	public static function robots() {
		return array( 'text' => SNN_SEO_Crawlers::robots_now() );
	}

	public static function redirects( WP_REST_Request $r ) {
		$result = array();
		if ( 'POST' === $r->get_method() ) {
			switch ( (string) $r['do'] ) {
				case 'save':
					$id = SNN_SEO_Redirects::save( $r['from'], $r['to'], (int) $r['code'], (int) $r['id'] );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					break;
				case 'delete':
					SNN_SEO_Redirects::delete( (int) $r['id'] );
					break;
				case 'forget':
					SNN_SEO_Redirects::forget( (string) $r['path'] );
					break;
				case 'clear':
					SNN_SEO_Redirects::clear_missing();
					break;
				case 'import':
					$result = array( 'added' => 0, 'errors' => array() );
					foreach ( array_slice( (array) $r['rows'], 0, 2000 ) as $row ) {
						$done = SNN_SEO_Redirects::save( (string) ( $row['from'] ?? '' ), (string) ( $row['to'] ?? '' ), (int) ( $row['code'] ?? 301 ) );
						if ( is_wp_error( $done ) ) {
							$result['errors'][] = ( $row['from'] ?? '' ) . ': ' . $done->get_error_message();
						} else {
							++$result['added'];
						}
					}
					$result['errors'] = array_slice( $result['errors'], 0, 20 );
			}
		}
		return $result + array( 'rules' => SNN_SEO_Redirects::all(), 'missing' => SNN_SEO_Redirects::missing_on() ? SNN_SEO_Redirects::missing() : array() );
	}

	public static function import( WP_REST_Request $r ) {
		return SNN_SEO_Import::run( (string) $r['source'] );
	}

	public static function reset() {
		SNN_SEO_Settings::reset();
		return SNN_SEO_Settings::all();
	}
}

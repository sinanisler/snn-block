<?php
/**
 * REST: the editor's preview of a query loop. The editor draws the loop's first item itself; the items after it come
 * from here, rendered as the front end renders them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Block_Preview {

	/** The most loop items the editor's preview draws. */
	const PREVIEW_LIMIT = 50;

	/** The post being edited. In the Site Editor it is the name of a template: "snn-block//single". */
	const POST_ID = array(
		'type'    => array( 'integer', 'string' ),
		'default' => 0,
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			SNN_Dynamic_Data::REST_NS,
			'/loop/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_loop_preview' ),
				'permission_callback' => array( 'SNN_Dynamic_Data', 'can_preview' ),
				'args'                => array(
					'block'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'post_id' => self::POST_ID,
				),
			)
		);
	}

	/**
	 * The loop items after the first, rendered as the front end renders them. The editor draws the first item itself
	 * (its tags stay tags, so it is the one to edit) and shows these after it. The block comes as the editor's
	 * serialized markup of one of our blocks with its query on; anything else gives no items.
	 */
	public static function rest_loop_preview( WP_REST_Request $request ) {
		$parsed = parse_blocks( (string) $request['block'] );
		$parsed = $parsed[0] ?? null;
		if ( ! is_array( $parsed ) || ! isset( SNN_Blocks::definitions()[ $parsed['blockName'] ?? '' ] ) ) {
			return rest_ensure_response( array( 'items' => array(), 'styles' => '', 'found' => 0 ) );
		}
		return rest_ensure_response( self::as_shown( $request['post_id'], function () use ( $parsed ) {
			return self::loop_preview( $parsed );
		} ) );
	}

	/** The slug of the template or template part an editor's post ID stands for; '' for a post or nothing. */
	public static function template_slug( $id ) {
		if ( is_string( $id ) && false !== strpos( $id, '//' ) ) {
			return sanitize_title( substr( strrchr( $id, '/' ), 1 ) );
		}
		$post = (int) $id ? get_post( (int) $id ) : null;
		return $post && in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ? $post->post_name : '';
	}

	/**
	 * Runs a callback as the front end would show the page being edited: that post is the current post and the queried
	 * page (the tags read the first, "Exclude current" the second). A template has no post of its own, so it is shown
	 * with an example from the website: the newest entry it is for, or the list it is for. All is put back afterwards.
	 */
	public static function as_shown( $id, callable $run ) {
		global $wp_query;
		$slug = self::template_slug( $id );
		$post = '' === $slug && (int) $id ? get_post( (int) $id ) : null;
		if ( '' === $slug && ! $post ) {
			return $run();
		}
		$saved = $wp_query;
		if ( $post ) {
			$wp_query                    = $saved instanceof WP_Query ? clone $saved : new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- put back below.
			$wp_query->queried_object    = $post;
			$wp_query->queried_object_id = $post->ID;
		} else {
			$wp_query = self::example( $slug ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- put back below.
			$post     = $wp_query->posts[0] ?? null;
		}
		try {
			return $post ? SNN_Dynamic_Data::with_post( $post, $run ) : $run();
		} finally {
			$wp_query = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}

	/** The query of an example page for a template: only what every visitor can see. */
	private static function example( $slug ) {
		list( $kind, $type ) = array_pad( explode( '-', $slug, 2 ), 2, '' );
		$args = array( 'post_status' => 'publish', 'has_password' => false, 'ignore_sticky_posts' => true );
		if ( in_array( $kind, array( 'single', 'page' ), true ) ) {
			$type = 'page' === $kind ? 'page' : ( SNN_Query_Loop::allowed_post_type( $type ) ? $type : 'post' );
			$ids  = get_posts( $args + array( 'post_type' => $type, 'numberposts' => 1, 'fields' => 'ids' ) );
			return new WP_Query( $args + ( 'page' === $type ? array( 'page_id' => $ids[0] ?? -1 ) : array( 'p' => $ids[0] ?? -1, 'post_type' => $type ) ) );
		}
		if ( 'archive' === $kind && SNN_Query_Loop::allowed_post_type( $type ) ) {
			return new WP_Query( $args + array( 'post_type' => $type ) );
		}
		if ( in_array( $kind, array( 'archive', 'category' ), true ) ) {
			$terms = get_terms( array( 'taxonomy' => 'category', 'orderby' => 'count', 'order' => 'DESC', 'number' => 1, 'fields' => 'ids' ) );
			if ( is_array( $terms ) && $terms ) {
				return new WP_Query( $args + array( 'cat' => (int) $terms[0] ) );
			}
		}
		return new WP_Query( $args + array( 'post_type' => 'post' ) );
	}

	/**
	 * The loop items of one parsed block, after the first: the HTML of each, the style elements the first item
	 * printed (a loop prints each rule once, so the later items need them) and the total found.
	 */
	public static function loop_preview( array $parsed ) {
		$block = new WP_Block( $parsed );
		$a     = SNN_Blocks::clean( $block->attributes, $block->name );
		if ( empty( $a['query']['enabled'] ) ) {
			return array( 'items' => array(), 'styles' => '', 'found' => 0 );
		}
		$found = SNN_Query_Loop::posts( $a['query'], SNN_Block_Render::dynamic_context( array() ) );
		$items = SNN_Block_Render::in_loop(
			function () use ( $a, $block, $found ) {
				return SNN_Block_Render::loop_items( $a, $block, array(), $found, self::PREVIEW_LIMIT + 1 );
			}
		);
		$first = (string) array_shift( $items );
		preg_match_all( '#<style>.*?</style>#s', $first, $m );
		return array(
			'items'  => array_values( array_filter( $items, 'strlen' ) ),
			'styles' => implode( '', $m[0] ),
			'found'  => (int) $found['found'],
		);
	}
}

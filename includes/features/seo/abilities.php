<?php
/**
 * SEO for AI assistants (Abilities API, MCP): read and change the SEO of a page or term, check a page, check the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Abilities {

	public static function init() {
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	private static function object( $input ) {
		if ( ! empty( $input['term_id'] ) ) {
			$term = get_term( (int) $input['term_id'] );
			return $term instanceof WP_Term && in_array( $term->taxonomy, SNN_SEO_Settings::taxonomies(), true ) ? $term : new WP_Error( 'not_found', __( 'Term not found.', 'snn' ) );
		}
		$post = get_post( (int) ( $input['post_id'] ?? 0 ) );
		return $post && in_array( $post->post_type, SNN_SEO_Settings::post_types(), true ) ? $post : new WP_Error( 'not_found', __( 'Post not found.', 'snn' ) );
	}

	private static function may( $object, $edit ) {
		if ( $object instanceof WP_Term ) {
			return current_user_can( $edit ? 'edit_term' : 'edit_posts', $object->term_id );
		}
		return current_user_can( $edit ? 'edit_post' : 'read_post', $object->ID );
	}

	private static function describe( $object ) {
		$p   = $object instanceof WP_Term ? SNN_SEO_Page::of_term( $object ) : SNN_SEO_Page::of_post( $object );
		$own = array();
		foreach ( SNN_SEO_Page::FIELDS as $name => $type ) {
			$value        = SNN_SEO_Page::field( $object, $name );
			$own[ $name ] = 'boolean' === $type ? (bool) $value : ( 'integer' === $type ? (int) $value : (string) $value );
		}
		return array( 'url' => $p['url'], 'title' => $p['title'], 'description' => $p['description'], 'visible_to_search_engines' => ! $p['noindex'], 'own_values' => $own );
	}

	public static function register() {
		$target = array(
			'post_id' => array( 'type' => 'integer', 'description' => 'ID of a post, page or product.' ),
			'term_id' => array( 'type' => 'integer', 'description' => 'ID of a category, tag or other term, instead of post_id.' ),
		);
		$denied = function () {
			return new WP_Error( 'permission_denied', __( 'You do not have permission for this.', 'snn' ) );
		};
		$add    = function ( $name, $label, $text, $input, $readonly, $run ) use ( $denied ) {
			wp_register_ability(
				$name,
				array(
					'label'               => $label,
					'description'         => $text,
					'category'            => 'seo',
					'input_schema'        => array( 'type' => 'object', 'properties' => $input, 'default' => array() ),
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => $run,
					'permission_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
					'meta'                => array( 'show_in_rest' => true, 'readonly' => $readonly, 'destructive' => false, 'idempotent' => true ),
				)
			);
		};

		$add( 'snn/get-seo', __( 'Get SEO', 'snn' ), 'Returns the title and description search engines see for a post or term, the own values behind them (empty: the template is used) and whether it can be found.', $target, true, function ( $input ) use ( $denied ) {
			$object = self::object( $input );
			return is_wp_error( $object ) ? $object : ( self::may( $object, false ) ? self::describe( $object ) : $denied() );
		} );

		$fields = array(
			'title'              => array( 'type' => 'string', 'description' => 'Title for search results, at most about 60 characters. Dynamic tags such as {the_title} and {site_title} work. Empty: back to the template.' ),
			'description'        => array( 'type' => 'string', 'description' => 'Meta description, about 120 to 155 characters. Empty: the first sentences of the page.' ),
			'noindex'            => array( 'type' => 'boolean', 'description' => 'true hides the page from search engines and the sitemap.' ),
			'canonical'          => array( 'type' => 'string', 'description' => 'Address of the original, only when this page is a copy.' ),
			'social_title'       => array( 'type' => 'string', 'description' => 'Title when shared, if different.' ),
			'social_description' => array( 'type' => 'string', 'description' => 'Text when shared, if different.' ),
			'social_image'       => array( 'type' => 'integer', 'description' => 'Media library ID of the share picture.' ),
		);
		$add( 'snn/update-seo', __( 'Update SEO', 'snn' ), 'Changes the SEO title, description, visibility, canonical or share texts of one post or term. Only the given fields change.', $target + $fields, false, function ( $input ) use ( $denied, $fields ) {
			$object = self::object( $input );
			if ( is_wp_error( $object ) ) {
				return $object;
			}
			if ( ! self::may( $object, true ) ) {
				return $denied();
			}
			SNN_SEO_Editor::store( $object, array_intersect_key( $input, $fields ) );
			return self::describe( $object );
		} );

		$add( 'snn/analyze-post-seo', __( 'Check the SEO of a page', 'snn' ), 'Checks one page as visitors see it: title, description, headings, alt texts, internal links, amount of text, visibility. Returns a list; level "fix" is a problem, "hint" an improvement.', array( 'post_id' => $target['post_id'] ), true, function ( $input ) use ( $denied ) {
			$object = self::object( array( 'post_id' => $input['post_id'] ?? 0 ) );
			if ( is_wp_error( $object ) ) {
				return $object;
			}
			return self::may( $object, true ) ? self::describe( $object ) + SNN_SEO_Checks::report( $object, true ) : $denied();
		} );

		$add( 'snn/check-seo-quality-title-and-content', __( 'Check the SEO of the site', 'snn' ), 'Lists the SEO problems of the whole site by kind, with the pages concerned. Checks up to "limit" changed pages first; "unchecked" says how many are left, so call it again until it is 0.', array( 'limit' => array( 'type' => 'integer', 'description' => 'Pages to check now, 1 to 20 (default 10).' ) ), true, function ( $input ) use ( $denied ) {
			if ( ! current_user_can( 'edit_others_posts' ) ) {
				return $denied();
			}
			$limit = min( 20, max( 1, (int) ( $input['limit'] ?? 10 ) ) );
			foreach ( array_slice( SNN_SEO_Checks::overview()['stale'], 0, $limit ) as $id ) {
				SNN_SEO_Checks::scan( $id );
			}
			$o      = SNN_SEO_Checks::overview();
			$groups = array();
			foreach ( $o['groups'] as $g ) {
				$groups[] = array( 'id' => $g['id'], 'level' => $g['level'], 'label' => $g['label'], 'total' => $g['total'], 'pages' => array_map( function ( $p ) {
					return array( 'post_id' => $p['id'], 'title' => $p['title'], 'url' => $p['view'], 'detail' => $p['detail'] );
				}, array_slice( $g['pages'], 0, 25 ) ) );
			}
			return array( 'pages' => $o['total'], 'hidden' => $o['hidden'], 'unchecked' => count( $o['stale'] ), 'problems' => $groups, 'settings_to_do' => array_column( $o['setup'], 'text' ) );
		} );
	}
}

if ( snn_feature_enabled( 'snn-seo-settings' ) ) {
	SNN_SEO_Abilities::init();
}

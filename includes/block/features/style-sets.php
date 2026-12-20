<?php
/**
 * Conditional styles: more styles beside the default one of Global styles, each with the conditions that say where it
 * applies (a page, a post type, an archive, the search results ...). Part of includes/block (see blocks.php).
 *
 * How it works
 * - They are stored with the Global styles (snn_global_styles, key "sets"): a name, on or off, its conditions, and only
 *   the values it changes (site styles, links, headings, block styles, heading sizes).
 * - They are layers. The default style always applies; every style whose conditions match is laid over it, the least
 *   specific first, so a style for one page wins over a style for all pages. A value a style does not set falls through
 *   to the one under it. (Bricks loads only the most specific theme style by default, which drops the others' values.)
 * - A condition includes or excludes. A style applies when one include matches and no exclude does. With excludes only
 *   it applies everywhere else. Without conditions it applies nowhere.
 * - SNN_Global_Styles::site_css() prints the merged values, so the page holds one set of rules, not one per style.
 * - Page styles (page-styles.php) still win over every style here.
 *
 * Filter snn/style_set_applies (bool, set, context) changes the answer for one style.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Style_Sets {

	const MAX            = 30;
	const MAX_CONDITIONS = 30;
	const MAX_VALUES     = 100;

	/** The condition types, and how specific each one is (a higher number is laid over a lower one). */
	const SCORE = array(
		'any'          => 2,
		'archive'      => 7,
		'singular'     => 7,
		'terms'        => 8,
		'term_archive' => 8,
		'blog'         => 8,
		'search'       => 8,
		'404'          => 8,
		'front'        => 9,
		'ids'          => 10,
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/* ------------------------------------------------------------------
	 * Values
	 * ---------------------------------------------------------------- */

	/**
	 * Sanitise the list of styles. $refs: the valid choices (SNN_Block_Defaults::sanitize()).
	 * Only values that are set are kept, so an empty field always means "as the default style".
	 */
	public static function sanitize( $input, array $refs, array $views = array() ) {
		$out = array();
		$ids = array();
		foreach ( is_array( $input ) ? $input : array() as $raw ) {
			if ( ! is_array( $raw ) || count( $out ) >= self::MAX ) {
				continue;
			}
			$id = sanitize_key( (string) ( $raw['id'] ?? '' ) );
			while ( '' === $id || in_array( $id, $ids, true ) ) {
				$id = 's' . strtolower( wp_generate_password( 6, false ) );
			}
			$ids[] = $id;
			$name  = mb_substr( trim( sanitize_text_field( is_scalar( $raw['name'] ?? '' ) ? (string) ( $raw['name'] ?? '' ) : '' ) ), 0, 60 );

			$fluid    = array();
			$headings = array();
			foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $tag ) {
				$path     = 'typography.headings.' . $tag;
				$settings = SNN_Global_Styles::fluid_settings( $raw['fluid'][ $path ] ?? null );
				if ( null !== $settings ) {
					$fluid[ $path ]   = $settings;
					$headings[ $tag ] = SNN_Global_Styles::fluid_css( $settings );
					continue;
				}
				$size = SNN_Block_Defaults::clean_value( 'length', is_scalar( $raw['typography']['headings'][ $tag ] ?? '' ) ? ( $raw['typography']['headings'][ $tag ] ?? '' ) : '', '', $refs );
				if ( '' !== $size ) {
					$headings[ $tag ] = $size;
				}
			}

			$out[] = array(
				'id'         => $id,
				'name'       => '' !== $name ? $name : __( 'New style', 'snn' ),
				'on'         => ! isset( $raw['on'] ) || rest_sanitize_boolean( $raw['on'] ),
				'conditions' => self::sanitize_conditions( $raw['conditions'] ?? array() ),
				'blocks'     => SNN_Block_Defaults::sanitize_set( $raw['blocks'] ?? array(), $refs, $views ),
				'typography' => array( 'headings' => $headings ),
				'fluid'      => $fluid,
			);
		}
		return $out;
	}

	private static function sanitize_conditions( $input ) {
		$out = array();
		foreach ( is_array( $input ) ? $input : array() as $raw ) {
			$type = is_array( $raw ) ? (string) ( $raw['type'] ?? '' ) : '';
			if ( ! isset( self::SCORE[ $type ] ) || count( $out ) >= self::MAX_CONDITIONS ) {
				continue;
			}
			$values = array();
			foreach ( is_array( $raw['values'] ?? null ) ? $raw['values'] : array() as $value ) {
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( preg_match( self::value_pattern( $type ), $value ) && ! in_array( $value, $values, true ) && count( $values ) < self::MAX_VALUES ) {
					$values[] = $value;
				}
			}
			$out[] = array(
				'exclude'  => rest_sanitize_boolean( $raw['exclude'] ?? false ),
				'type'     => $type,
				'values'   => $values,
				'children' => rest_sanitize_boolean( $raw['children'] ?? false ),
			);
		}
		return $out;
	}

	/** What one value of a condition looks like: a post ID, a term (category:5), a post type, an archive (type:product). */
	private static function value_pattern( $type ) {
		switch ( $type ) {
			case 'ids':
				return '/^[1-9]\d{0,18}$/';
			case 'terms':
			case 'term_archive':
				return '/^[a-z0-9_-]{1,32}:[1-9]\d{0,18}$/';
			case 'singular':
				return '/^[a-z0-9_-]{1,20}$/';
			case 'archive':
				return '/^(author|date|type:[a-z0-9_-]{1,20}|tax:[a-z0-9_-]{1,32})$/';
		}
		return '/^$/'; // The other types have no values.
	}

	/* ------------------------------------------------------------------
	 * Where the visitor is
	 * ---------------------------------------------------------------- */

	/** The place a page view shows: the keys applies() reads. Nothing set: only "Entire site" matches. */
	private static function place( array $set ) {
		return $set + array( 'front' => false, 'blog' => false, 'search' => false, '404' => false, 'post' => 0, 'post_type' => '', 'archive' => array(), 'term' => '' );
	}

	/** The place of the current front-end request, from its main query. */
	public static function current() {
		if ( is_admin() || ! did_action( 'wp' ) ) {
			return self::for_post( (int) get_the_ID() );
		}
		$out = array( 'front' => is_front_page(), 'blog' => is_home(), 'search' => is_search(), '404' => is_404() );
		if ( is_singular() ) {
			$out['post']      = (int) get_queried_object_id();
			$out['post_type'] = (string) get_post_type( $out['post'] );
		} elseif ( is_home() && get_queried_object_id() ) {
			$out['post'] = (int) get_queried_object_id(); // The page set as the posts page, so "Specific pages" reaches it.
		} elseif ( is_archive() ) {
			$out['archive'] = array( 'any' );
			$object         = get_queried_object();
			if ( is_author() ) {
				$out['archive'][] = 'author';
			} elseif ( is_date() ) {
				$out['archive'][] = 'date';
			} elseif ( $object instanceof WP_Term ) {
				$out['archive'][] = 'tax:' . $object->taxonomy;
				$out['term']      = $object->taxonomy . ':' . $object->term_id;
			}
			if ( is_post_type_archive() ) {
				foreach ( (array) get_query_var( 'post_type' ) as $type ) {
					$out['archive'][] = 'type:' . $type;
				}
			}
		}
		return self::place( $out );
	}

	/** The place of a post's own page, for the editor. */
	public static function for_post( $post_id ) {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return self::place( array() );
		}
		$page = 'page' === get_option( 'show_on_front' );
		$blog = $page && (int) get_option( 'page_for_posts' ) === (int) $post->ID;
		return self::place( array(
			'front'     => $page && (int) get_option( 'page_on_front' ) === (int) $post->ID,
			'blog'      => $blog,
			'post'      => (int) $post->ID,
			'post_type' => $blog ? '' : $post->post_type, // The posts page is a list, not a single page.
		) );
	}

	/* ------------------------------------------------------------------
	 * Matching
	 * ---------------------------------------------------------------- */

	/** How well a condition matches a place: its score, or 0. */
	private static function score( array $c, array $place ) {
		$values = $c['values'];
		$full   = self::SCORE[ $c['type'] ];
		switch ( $c['type'] ) {
			case 'any':
				return $full;
			case 'front':
			case 'blog':
			case 'search':
			case '404':
				return $place[ $c['type'] ] ? $full : 0;
			case 'singular':
				if ( '' === $place['post_type'] ) {
					return 0;
				}
				// No type chosen: every single page, which is less specific than a chosen type.
				return $values ? ( in_array( $place['post_type'], $values, true ) ? $full : 0 ) : 3;
			case 'ids':
				if ( ! $place['post'] ) {
					return 0;
				}
				if ( in_array( (string) $place['post'], $values, true ) ) {
					return $full;
				}
				return $c['children'] && array_intersect( array_map( 'strval', get_post_ancestors( $place['post'] ) ), $values ) ? 8 : 0;
			case 'terms':
				if ( ! $place['post'] || '' === $place['post_type'] ) {
					return 0;
				}
				foreach ( self::split_terms( $values ) as list( $taxonomy, $term_id ) ) {
					$ids = $c['children'] ? array_merge( array( $term_id ), self::children( $term_id, $taxonomy ) ) : array( $term_id );
					if ( true === is_object_in_term( $place['post'], $taxonomy, $ids ) ) {
						return $full;
					}
				}
				return 0;
			case 'term_archive':
				if ( '' === $place['term'] ) {
					return 0;
				}
				if ( in_array( $place['term'], $values, true ) ) {
					return $full;
				}
				list( $here_tax, $here_id ) = explode( ':', $place['term'] );
				foreach ( $c['children'] ? self::split_terms( $values ) : array() as list( $taxonomy, $term_id ) ) {
					if ( $taxonomy === $here_tax && term_is_ancestor_of( $term_id, (int) $here_id, $taxonomy ) ) {
						return $full;
					}
				}
				return 0;
			case 'archive':
				if ( ! $place['archive'] ) {
					return 0;
				}
				return $values ? ( array_intersect( $values, $place['archive'] ) ? $full : 0 ) : 3;
		}
		return 0;
	}

	private static function split_terms( array $values ) {
		return array_map( function ( $value ) {
			$parts = explode( ':', $value );
			return array( $parts[0], (int) $parts[1] );
		}, $values );
	}

	private static function children( $term_id, $taxonomy ) {
		$ids = get_term_children( $term_id, $taxonomy );
		return is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
	}

	/** The specificity a style applies with at a place, or 0 when it does not apply. */
	public static function applies( array $set, array $place ) {
		$best     = 0;
		$includes = 0;
		$excluded = false;
		foreach ( $set['conditions'] as $c ) {
			$score = self::score( $c, $place );
			if ( $c['exclude'] ) {
				$excluded = $excluded || $score > 0;
			} else {
				++$includes;
				$best = max( $best, $score );
			}
		}
		if ( $set['conditions'] && ! $includes ) {
			$best = self::SCORE['any']; // Excludes only: everywhere but there.
		}
		$ok = $set['on'] && ! $excluded && $best > 0;
		return apply_filters( 'snn/style_set_applies', $ok, $set, $place ) ? max( 1, $best ) : 0;
	}

	/** The styles that apply at a place, in the order they are laid over the default: least specific first, then list order. */
	public static function matching( array $sets, array $place ) {
		$found = array();
		foreach ( $sets as $i => $set ) {
			$score = self::applies( $set, $place );
			if ( $score ) {
				$found[] = array( $score, $i, $set );
			}
		}
		usort( $found, function ( $x, $y ) {
			return $x[0] === $y[0] ? $x[1] - $y[1] : $x[0] - $y[0];
		} );
		return array_column( $found, 2 );
	}

	/**
	 * The Global styles values as a place sees them: the default with every matching style laid over it.
	 *
	 * @param string $force The ID of a style to lay on top whatever its conditions say (the one open in the window).
	 */
	public static function resolve( array $values, array $place, $force = '' ) {
		$sets  = $values['sets'] ?? array();
		$layer = self::matching( $sets, $place );
		if ( '' !== $force ) {
			$layer = array_filter( $layer, function ( $set ) use ( $force ) {
				return $set['id'] !== $force;
			} );
			foreach ( $sets as $set ) {
				if ( $set['id'] === $force ) {
					$layer[] = $set;
				}
			}
		}
		foreach ( $layer as $set ) {
			foreach ( $set['blocks'] as $key => $fields ) {
				$base = $values['blocks'][ $key ] ?? array();
				$resp = $base['responsive'] ?? array();
				if ( isset( $fields['responsive'] ) && is_array( $fields['responsive'] ) ) {
					foreach ( $fields['responsive'] as $view_id => $v_fields ) {
						$resp[ $view_id ] = array_merge( $resp[ $view_id ] ?? array(), $v_fields );
					}
					unset( $fields['responsive'] );
				}
				$merged = array_merge( $base, $fields );
				if ( $resp ) {
					$merged['responsive'] = $resp;
				}
				$values['blocks'][ $key ] = $merged;
			}
			$values['typography']['headings'] = array_merge( $values['typography']['headings'], $set['typography']['headings'] );
		}
		return $values;
	}

	/* ------------------------------------------------------------------
	 * The window's choices
	 * ---------------------------------------------------------------- */

	/** The condition types with their labels and choices, for the conditions editor of the window. */
	public static function editor_data() {
		$types    = array();
		$archives = array(
			array( 'value' => 'author', 'label' => __( 'Author archives', 'snn' ) ),
			array( 'value' => 'date', 'label' => __( 'Date archives', 'snn' ) ),
		);
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$types[] = array( 'value' => $type->name, 'label' => $type->labels->name );
			if ( $type->has_archive ) {
				/* translators: %s: post type */
				$archives[] = array( 'value' => 'type:' . $type->name, 'label' => sprintf( __( '%s archive', 'snn' ), $type->labels->name ) );
			}
		}
		foreach ( self::taxonomies() as $tax ) {
			/* translators: %s: taxonomy */
			$archives[] = array( 'value' => 'tax:' . $tax->name, 'label' => sprintf( __( 'All %s', 'snn' ), $tax->labels->name ) );
		}
		return array(
			'searchUrl' => rest_url( 'snn/v1/style-sets/search' ),
			'max'       => self::MAX,
			'types'     => array(
				array( 'value' => 'any', 'label' => __( 'Entire site', 'snn' ) ),
				array( 'value' => 'front', 'label' => __( 'Front page', 'snn' ) ),
				array( 'value' => 'blog', 'label' => __( 'Blog page', 'snn' ) ),
				array( 'value' => 'ids', 'label' => __( 'Specific pages', 'snn' ), 'search' => 'post', 'children' => __( 'and their child pages', 'snn' ) ),
				array( 'value' => 'singular', 'label' => __( 'Single pages of type', 'snn' ), 'options' => $types, 'all' => __( 'None ticked: every single page.', 'snn' ) ),
				array( 'value' => 'terms', 'label' => __( 'Content with term', 'snn' ), 'search' => 'term', 'children' => __( 'and its child terms', 'snn' ) ),
				array( 'value' => 'archive', 'label' => __( 'Archives', 'snn' ), 'options' => $archives, 'all' => __( 'None ticked: every archive.', 'snn' ) ),
				array( 'value' => 'term_archive', 'label' => __( 'Archive of term', 'snn' ), 'search' => 'term', 'children' => __( 'and its child terms', 'snn' ) ),
				array( 'value' => 'search', 'label' => __( 'Search results', 'snn' ) ),
				array( 'value' => '404', 'label' => __( '404 page', 'snn' ) ),
			),
		);
	}

	private static function taxonomies() {
		return array_filter( get_taxonomies( array( 'public' => true ), 'objects' ), function ( $tax ) {
			return 'post_format' !== $tax->name;
		} );
	}

	public static function register_routes() {
		register_rest_route(
			'snn/v1',
			'/style-sets/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_search' ),
				'permission_callback' => array( 'SNN_Global_Styles', 'can_edit' ),
				'args'                => array(
					'kind'    => array( 'type' => 'string', 'enum' => array( 'post', 'term' ), 'required' => true ),
					'q'       => array( 'type' => 'string', 'default' => '' ),
					'include' => array( 'type' => 'string', 'default' => '' ),
				),
			)
		);
	}

	/** Posts or terms by name, or the labels of chosen ones (include, comma separated): { value, label, hint }. */
	public static function rest_search( WP_REST_Request $request ) {
		$q       = trim( (string) $request['q'] );
		$include = array_slice( array_filter( explode( ',', (string) $request['include'] ) ), 0, self::MAX_VALUES );
		$out     = array();
		if ( 'post' === $request['kind'] ) {
			$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
			$args  = array( 'post_type' => array_values( $types ), 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'posts_per_page' => 20, 'orderby' => 'modified', 'no_found_rows' => true );
			if ( $include ) {
				$args['post__in']       = array_map( 'absint', $include );
				$args['posts_per_page'] = self::MAX_VALUES;
			} elseif ( '' !== $q ) {
				$args['s']              = $q;
				$args['search_columns'] = array( 'post_title' );
			}
			foreach ( get_posts( $args ) as $post ) {
				if ( ! current_user_can( 'read_post', $post->ID ) ) {
					continue;
				}
				$type  = get_post_type_object( $post->post_type );
				$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
				$out[] = array( 'value' => (string) $post->ID, 'label' => '' !== $title ? $title : '#' . $post->ID, 'hint' => $type->labels->singular_name );
			}
			return rest_ensure_response( $out );
		}
		$args = array( 'taxonomy' => array_keys( self::taxonomies() ), 'hide_empty' => false, 'number' => 20 );
		if ( $include ) {
			$args['include'] = array_column( self::split_terms( array_filter( $include, function ( $v ) {
				return (bool) strpos( $v, ':' );
			} ) ), 1 );
			$args['number'] = self::MAX_VALUES;
		} elseif ( '' !== $q ) {
			$args['name__like'] = $q;
		}
		$terms = get_terms( $args );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$out[] = array( 'value' => $term->taxonomy . ':' . $term->term_id, 'label' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), 'hint' => get_taxonomy( $term->taxonomy )->labels->singular_name );
		}
		return rest_ensure_response( $out );
	}
}

SNN_Style_Sets::init();

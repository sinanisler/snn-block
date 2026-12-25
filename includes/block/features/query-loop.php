<?php
/**
 * Query loop: a block (section, container or div) with the query switched on repeats itself for
 * every post the query finds. The query settings are one attribute, "query", kept as one object.
 *
 * Fields that take a number or a list of IDs (per page, offset, child of, include, exclude, the
 * author lists and the term lists) accept dynamic tags and are resolved before the query runs, so
 * {post_id} in "Child of" means the post the outer loop is showing.
 *
 * Terms: one taxonomy, with term IDs to include and to exclude (tax_query). Meta query: rows of key,
 * compare, value and type, joined by AND or OR (meta_query). Both only filter posts.
 *
 * Source: "field" runs through an entry of a custom field instead of posts: rows, a gallery or related posts
 * (SNN_Fields::loop()). The other settings are for posts and are not used then.
 *
 * Not in this version: the Terms and Users query types (a loop over terms or users), the query
 * editor (PHP), query merge, and pagination. They are planned.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Query_Loop {

	/** Bricks-style labels in the editor, WordPress orderby values here. */
	const ORDER_BY = array(
		'date'          => 'date',
		'modified'      => 'modified',
		'title'         => 'title',
		'menu_order'    => 'menu_order',
		'rand'          => 'rand',
		'ID'            => 'ID',
		'comment_count' => 'comment_count',
		'name'          => 'name',
		'field'         => 'meta_value',
	);

	/** The compare operators a meta row may use, and the value types. */
	const META_COMPARE = array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'EXISTS', 'NOT EXISTS' );
	const META_TYPE    = array( 'CHAR', 'NUMERIC', 'DECIMAL', 'SIGNED', 'UNSIGNED', 'DATE', 'DATETIME' );
	const META_MAX     = 10;

	/** The default query. Per page 10, newest first, like the Bricks defaults. */
	public static function defaults() {
		return array(
			'enabled'        => false,
			'source'         => '',
			'field'          => '',
			'postType'       => 'post',
			'orderBy'        => 'date',
			'orderField'     => '',
			'order'          => 'DESC',
			'perPage'        => '10',
			'offset'         => '0',
			'parent'         => '',
			'ignoreSticky'   => false,
			'include'        => '',
			'exclude'        => '',
			'excludeCurrent' => false,
			'includeAuthors' => '',
			'excludeAuthors' => '',
			'taxonomy'       => '',
			'termsInclude'   => '',
			'termsExclude'   => '',
			'metaRelation'   => 'AND',
			'metaQuery'      => array(),
			'isMain'         => false,
		);
	}

	/** Clean a stored query. Unknown keys go; text fields keep their braces for dynamic tags. */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$out['enabled']      = ! empty( $input['enabled'] );
		$out['isMain']       = ! empty( $input['isMain'] );
		$out['ignoreSticky'] = ! empty( $input['ignoreSticky'] );

		$post_type         = isset( $input['postType'] ) && is_string( $input['postType'] ) ? sanitize_key( $input['postType'] ) : 'post';
		$out['postType']   = self::allowed_post_type( $post_type ) ? $post_type : 'post';
		$order_by          = $input['orderBy'] ?? 'date';
		$out['orderBy']    = is_string( $order_by ) && array_key_exists( $order_by, self::ORDER_BY ) ? $order_by : 'date';
		$out['orderField'] = isset( $input['orderField'] ) && is_string( $input['orderField'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', $input['orderField'] ) : '';
		$out['source']     = 'field' === ( $input['source'] ?? '' ) ? 'field' : '';
		$out['field']      = isset( $input['field'] ) && is_string( $input['field'] ) && preg_match( '/^(post|option|term|author|back):[a-z0-9_-]+$/', $input['field'] ) ? $input['field'] : '';
		$order             = isset( $input['order'] ) && is_string( $input['order'] ) ? strtoupper( $input['order'] ) : 'DESC';
		$out['order']      = 'ASC' === $order ? 'ASC' : 'DESC';

		foreach ( array( 'perPage', 'offset', 'parent', 'include', 'exclude', 'includeAuthors', 'excludeAuthors', 'termsInclude', 'termsExclude' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				$out[ $key ] = mb_substr( trim( wp_strip_all_tags( (string) $input[ $key ] ) ), 0, 500 );
			}
		}

		$out['excludeCurrent'] = ! empty( $input['excludeCurrent'] );
		$out['taxonomy']       = isset( $input['taxonomy'] ) && is_string( $input['taxonomy'] ) ? sanitize_key( $input['taxonomy'] ) : '';
		$relation              = isset( $input['metaRelation'] ) && is_string( $input['metaRelation'] ) ? strtoupper( $input['metaRelation'] ) : 'AND';
		$out['metaRelation']   = 'OR' === $relation ? 'OR' : 'AND';

		$out['metaQuery'] = array();
		$rows             = isset( $input['metaQuery'] ) && is_array( $input['metaQuery'] ) ? array_slice( array_values( $input['metaQuery'] ), 0, self::META_MAX ) : array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['key'] ) || ! is_scalar( $row['key'] ) ) {
				continue;
			}
			$key = mb_substr( trim( wp_strip_all_tags( (string) $row['key'] ) ), 0, 200 );
			if ( '' === $key ) {
				continue;
			}
			$compare = isset( $row['compare'] ) && is_string( $row['compare'] ) ? strtoupper( $row['compare'] ) : '=';
			$type    = isset( $row['type'] ) && is_string( $row['type'] ) ? strtoupper( $row['type'] ) : 'CHAR';
			$value   = isset( $row['value'] ) && is_scalar( $row['value'] ) ? mb_substr( trim( wp_strip_all_tags( (string) $row['value'] ) ), 0, 500 ) : '';

			$out['metaQuery'][] = array(
				'key'     => $key,
				'compare' => in_array( $compare, self::META_COMPARE, true ) ? $compare : '=',
				'value'   => $value,
				'type'    => in_array( $type, self::META_TYPE, true ) ? $type : 'CHAR',
			);
		}
		return $out;
	}

	/** The taxonomies the Taxonomy field offers: the public ones (the field also has None). */
	public static function taxonomy_options() {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $tax ) {
			$out[] = array(
				'value' => $name,
				'label' => $tax->labels->singular_name,
			);
		}
		return $out;
	}

	/** The post types the Post type field offers: public ones, attachments left out. */
	public static function post_type_options() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' === $name ) {
				continue;
			}
			$out[] = array(
				'value' => $name,
				'label' => $type->labels->singular_name,
			);
		}
		return $out;
	}

	/**
	 * True when a loop may list this post type: one that visitors can view (is_post_type_viewable: public, or publicly
	 * queryable). The site's own private types (code snippets, logs, agent history) are never listed, whatever a block
	 * stores. The filter snn/query_loop/allowed_post_type can open another type.
	 */
	public static function allowed_post_type( $post_type ) {
		$ok = is_string( $post_type ) && post_type_exists( $post_type ) && is_post_type_viewable( $post_type );
		return (bool) apply_filters( 'snn/query_loop/allowed_post_type', $ok, $post_type );
	}

	/** The Order by field's options, in the editor's labels. */
	public static function order_by_options() {
		return array(
			array( 'value' => 'date', 'label' => __( 'Date', 'snn' ) ),
			array( 'value' => 'modified', 'label' => __( 'Modified date', 'snn' ) ),
			array( 'value' => 'title', 'label' => __( 'Title', 'snn' ) ),
			array( 'value' => 'menu_order', 'label' => __( 'Menu order', 'snn' ) ),
			array( 'value' => 'rand', 'label' => __( 'Random', 'snn' ) ),
			array( 'value' => 'ID', 'label' => __( 'ID', 'snn' ) ),
			array( 'value' => 'comment_count', 'label' => __( 'Comment count', 'snn' ) ),
			array( 'value' => 'name', 'label' => __( 'Slug', 'snn' ) ),
			array( 'value' => 'field', 'label' => __( 'Custom field', 'snn' ) ),
		);
	}

	/**
	 * The posts a loop shows, in order, and the total the query found.
	 *
	 * @return array{posts: WP_Post[], found: int}, or rows in place of posts for a field with rows or pictures.
	 */
	public static function posts( array $query, array $ctx = array() ) {
		if ( 'field' === ( $query['source'] ?? '' ) ) {
			if ( ! class_exists( 'SNN_Fields' ) ) {
				return array( 'posts' => array(), 'found' => 0 );
			}
			$ctx = SNN_Dynamic_Data::context( $ctx );
			return SNN_Fields::loop( $query['field'] ?? '', $ctx['post_id'], $ctx['term'] );
		}
		if ( ! empty( $query['isMain'] ) ) {
			global $wp_query;
			if ( ! $wp_query instanceof WP_Query ) {
				return array( 'posts' => array(), 'found' => 0 );
			}
			return array(
				'posts' => array_values( $wp_query->posts ),
				'found' => (int) $wp_query->found_posts,
			);
		}
		$result = new WP_Query( self::args( $query, $ctx ) );
		return array(
			'posts' => array_values( $result->posts ),
			'found' => (int) $result->found_posts,
		);
	}

	/** The WP_Query arguments for a stored query. Dynamic tags are resolved here. */
	public static function args( array $query, array $ctx = array() ) {
		$text = function ( $value ) use ( $ctx ) {
			return trim( SNN_Dynamic_Data::render( (string) $value, $ctx, 'plain' ) );
		};

		$post_type = isset( $query['postType'] ) ? sanitize_key( $query['postType'] ) : 'post';
		if ( ! self::allowed_post_type( $post_type ) ) {
			$post_type = 'post';
		}

		$per_page = $text( $query['perPage'] ?? '' );
		$per_page = ctype_digit( $per_page ) ? (int) $per_page : 10;
		$per_page = min( 100, max( 1, $per_page ) );

		$offset = $text( $query['offset'] ?? '' );
		$offset = ctype_digit( $offset ) ? (int) $offset : 0;

		$order_by = $query['orderBy'] ?? 'date';
		$args     = array(
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'offset'              => $offset,
			'orderby'             => self::ORDER_BY[ $order_by ] ?? 'date',
			'order'               => 'ASC' === ( $query['order'] ?? 'DESC' ) ? 'ASC' : 'DESC',
			'ignore_sticky_posts' => ! empty( $query['ignoreSticky'] ),
		);

		// By a custom field: posts without a value are left out. Numbers are compared as numbers.
		if ( 'field' === $order_by ) {
			$key = (string) ( $query['orderField'] ?? '' );
			if ( '' === $key ) {
				$args['orderby'] = 'date';
			} else {
				$field            = class_exists( 'SNN_Fields' ) ? SNN_Fields::find( 'post', $key, $post_type ) : null;
				$args['meta_key'] = $key;
				$args['orderby']  = $field && 'number' === $field['type'] ? 'meta_value_num' : 'meta_value';
			}
		}

		$parent = $text( $query['parent'] ?? '' );
		if ( ctype_digit( $parent ) && (int) $parent > 0 ) {
			$args['post_parent'] = (int) $parent;
		}

		// WordPress ignores post__not_in when post__in is set, so excluded IDs are taken out of
		// the include list instead. An include list that ends up empty matches nothing (post 0).
		$include = self::ids( $text( $query['include'] ?? '' ) );
		$exclude = self::ids( $text( $query['exclude'] ?? '' ) );
		if ( ! empty( $query['excludeCurrent'] ) && get_queried_object_id() ) {
			$exclude = array_values( array_unique( array_merge( $exclude, array( (int) get_queried_object_id() ) ) ) );
		}
		if ( $include ) {
			$include          = array_values( array_diff( $include, $exclude ) );
			$args['post__in'] = $include ? $include : array( 0 );
		} elseif ( $exclude ) {
			$args['post__not_in'] = $exclude;
		}
		$authors = self::ids( $text( $query['includeAuthors'] ?? '' ) );
		if ( $authors ) {
			$args['author__in'] = $authors;
		}
		$not_authors = self::ids( $text( $query['excludeAuthors'] ?? '' ) );
		if ( $not_authors ) {
			$args['author__not_in'] = $not_authors;
		}

		// Terms: the chosen taxonomy, with the term IDs to include and to exclude. Only a taxonomy the post type has.
		$taxonomy = isset( $query['taxonomy'] ) ? sanitize_key( $query['taxonomy'] ) : '';
		if ( $taxonomy && taxonomy_exists( $taxonomy ) && in_array( $taxonomy, get_object_taxonomies( $post_type ), true ) ) {
			$terms_in  = self::ids( $text( $query['termsInclude'] ?? '' ) );
			$terms_out = self::ids( $text( $query['termsExclude'] ?? '' ) );
			$clauses   = array();
			if ( $terms_in ) {
				$clauses[] = array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $terms_in, 'operator' => 'IN' );
			}
			if ( $terms_out ) {
				$clauses[] = array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $terms_out, 'operator' => 'NOT IN' );
			}
			if ( $clauses ) {
				$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $clauses );
			}
		}

		// Meta: rows of key, compare, value and type. EXISTS and NOT EXISTS take no value.
		$meta = array();
		$rows = isset( $query['metaQuery'] ) && is_array( $query['metaQuery'] ) ? array_slice( array_values( $query['metaQuery'] ), 0, self::META_MAX ) : array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['key'] ) ) {
				continue;
			}
			$compare = isset( $row['compare'] ) ? strtoupper( (string) $row['compare'] ) : '=';
			$compare = in_array( $compare, self::META_COMPARE, true ) ? $compare : '=';
			$type    = isset( $row['type'] ) ? strtoupper( (string) $row['type'] ) : 'CHAR';
			$type    = in_array( $type, self::META_TYPE, true ) ? $type : 'CHAR';
			$key     = $text( $row['key'] );
			if ( '' === $key ) {
				continue;
			}
			$clause = array(
				'key'     => $key,
				'compare' => $compare,
				'type'    => $type,
			);
			if ( ! in_array( $compare, array( 'EXISTS', 'NOT EXISTS' ), true ) ) {
				$clause['value'] = $text( $row['value'] ?? '' );
			}
			$meta[] = $clause;
		}
		if ( $meta ) {
			$relation        = 'OR' === strtoupper( (string) ( $query['metaRelation'] ?? 'AND' ) ) ? 'OR' : 'AND';
			$args['meta_query'] = array_merge( array( 'relation' => $relation ), $meta );
		}

		return $args;
	}

	/** "12, 45 67" becomes array( 12, 45, 67 ). Zero and words are dropped. */
	public static function ids( $string ) {
		$parts = preg_split( '/[\s,]+/', (string) $string, -1, PREG_SPLIT_NO_EMPTY );
		$ids   = array_filter( array_map( 'absint', $parts ) );
		return array_values( array_unique( $ids ) );
	}
}

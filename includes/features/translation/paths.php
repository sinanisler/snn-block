<?php
/**
 * Translated addresses: /about/ is /de/ueber-uns/ in German.
 *
 * A translator gives a page, a category or the first part of an address (product, category) a word of its own. From all
 * published ones a map is made for each language: path of the source => path in the language. front.php asks it in both
 * directions, so WordPress itself only ever sees the source's address. A path below a known one follows it
 * (shop/page/2). When a word changes, the old address leads to the new one.
 *
 * Option snn_tr_paths: language => array( to: source path => path, old: former path => source path ). Paths are decoded
 * and have no slash at the ends.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Paths {

	const OPTION = 'snn_tr_paths';
	/** Post meta: the published word of a page. */
	const META   = '_snn_trg_';
	const OLD    = 1000;

	private static $data  = null;
	private static $back  = array();
	private static $stale = false;

	public static function init() {
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'edited_term', 'created_term', 'delete_term', 'permalink_structure_changed', 'update_option_' . SNN_TR_Languages::OPTION, 'update_option_page_on_front' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'later' ), 99, 0 );
		}
		foreach ( array( 'snn_translation_published', 'snn_translation_unpublished' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'published' ), 5, 2 );
		}
	}

	/* Asking */

	private static function data( $lang ) {
		if ( null === self::$data ) {
			$data       = get_option( self::OPTION );
			self::$data = is_array( $data ) ? $data : array();
			self::$back = array();
		}
		return ( self::$data[ $lang ] ?? array() ) + array( 'to' => array(), 'old' => array() );
	}

	/** Replaces the longest known beginning of a path. $path: '/a/b/' as in an address. */
	private static function swap( $path, array $map ) {
		$parts = explode( '/', trim( $path, '/' ) );
		if ( ! $map || '' === $parts[0] ) {
			return $path;
		}
		$known = array_map( 'rawurldecode', $parts );
		for ( $n = count( $parts ); $n > 0; $n-- ) {
			$key = implode( '/', array_slice( $known, 0, $n ) );
			if ( isset( $map[ $key ] ) ) {
				$new = array_map( array( __CLASS__, 'encode' ), explode( '/', $map[ $key ] ) );
				return '/' . implode( '/', array_merge( $new, array_slice( $parts, $n ) ) ) . ( str_ends_with( $path, '/' ) ? '/' : '' );
			}
		}
		return $path;
	}

	/** As WordPress writes addresses: %c3%bc, in small letters. */
	private static function encode( $word ) {
		return strtolower( rawurlencode( $word ) );
	}

	/** The path of a source path in a language. */
	public static function to( $path, $lang ) {
		return self::swap( $path, self::data( $lang )['to'] );
	}

	/** The source path of a path in a language, also of a former one. */
	public static function from( $path, $lang ) {
		$data = self::data( $lang );
		if ( ! isset( self::$back[ $lang ] ) ) {
			self::$back[ $lang ] = array_flip( $data['to'] ) + $data['old'];
		}
		return self::swap( $path, self::$back[ $lang ] );
	}

	/* What can have a word of its own */

	/** The fixed first parts of addresses: product, product-category, category … */
	public static function bases() {
		global $wp_rewrite;
		$out    = array();
		$names  = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $o ) {
			$names[ $name ] = $o->labels->name;
		}
		foreach ( SNN_TR_Lists::taxonomies() as $name => $o ) {
			$names[ $name ] = $o->public ? $o->labels->name : '';
		}
		$known = array( __( 'Posts', 'snn' ) => (string) get_option( 'permalink_structure' ) );
		foreach ( array_filter( $names ) as $name => $label ) {
			$known[ $label ] = (string) $wp_rewrite->get_extra_permastruct( $name );
		}
		foreach ( $known as $label => $structure ) {
			$base = trim( (string) strstr( $structure, '%', true ), '/' );
			if ( '' !== $base && 'index.php' !== $base && ! isset( $out[ $base ] ) ) {
				$out[ $base ] = $label;
			}
		}
		return $out;
	}

	/** A post whose address can be translated. */
	public static function has_path( WP_Post $post ) {
		return '' !== $post->post_name && get_option( 'permalink_structure' ) && is_post_type_viewable( $post->post_type )
			&& ! ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID );
	}

	/** The path of an address of this website. */
	private static function path( $url ) {
		if ( ! is_string( $url ) || strpos( $url, '?' ) ) {
			return '';
		}
		$url = '' !== SNN_TR_Front::lang() ? SNN_TR_Front::url( $url, '' ) : $url;
		return rawurldecode( trim( substr( (string) wp_parse_url( $url, PHP_URL_PATH ), strlen( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ) ) ), '/' ) );
	}

	/**
	 * The path of a post or term in a language. $words: post ID or 'term:ID' => word; $bases: base => word.
	 * $chain: the item and its parents, nearest first.
	 */
	private static function build( $source, array $chain, array $words, array $bases ) {
		$parts = explode( '/', $source );
		foreach ( $chain as $up => $id ) {
			$at = count( $parts ) - 1 - $up;
			if ( isset( $words[ $id ] ) && $at >= 0 ) {
				$parts[ $at ] = $words[ $id ];
			}
		}
		$new = implode( '/', $parts );
		$at  = '';
		foreach ( array_keys( $bases ) as $base ) {
			if ( strlen( $base ) > strlen( $at ) && 0 === strpos( $source, $base . '/' ) && 0 === strpos( $new, $base . '/' ) ) {
				$at = $base;
			}
		}
		return '' !== $at ? $bases[ $at ] . substr( $new, strlen( $at ) ) : $new;
	}

	private static function chain( $id, $kind ) {
		return 'post' === $kind ? array_merge( array( $id ), get_post_ancestors( $id ) ) : array_map(
			function ( $t ) {
				return 'term:' . $t;
			},
			array_merge( array( $id ), get_ancestors( $id, '', 'taxonomy' ) )
		);
	}

	/** The published words of a language: array( posts, terms, bases ). */
	private static function words( $lang ) {
		global $wpdb;
		$words = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status = 'publish'", self::META . $lang ) ) as $row ) {
			$words[ (int) $row->post_id ] = $row->meta_value;
		}
		$bases = array();
		foreach ( SNN_TR_Store::read( 'terms', $lang, true ) as $key => $word ) {
			if ( preg_match( '/^term:(\d+)\|slug$/', $key, $m ) ) {
				$words[ 'term:' . $m[1] ] = $word;
			} elseif ( preg_match( '/^base:(.+)\|slug$/', $key, $m ) ) {
				$bases[ $m[1] ] = $word;
			}
		}
		return array( $words, $bases );
	}

	/** Pages below a page, all levels. */
	private static function below( array $ids ) {
		global $wpdb;
		$all = array();
		while ( $ids ) {
			$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('attachment','revision','product_variation') AND post_parent IN (" . implode( ',', array_map( 'intval', $ids ) ) . ')' ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- numbers.
			$ids = array_diff( $ids, $all );
			$all = array_merge( $all, $ids );
		}
		return $all;
	}

	/** source path => array( path in the language, post ID or 'term:ID' ). */
	private static function all( $lang ) {
		list( $words, $bases ) = self::words( $lang );
		$out   = array();
		foreach ( $bases as $base => $word ) {
			$out[ $base ] = array( $word, 'base' );
		}
		$posts = array_filter( array_keys( $words ), 'is_int' );
		$posts = array_unique( array_merge( $posts, self::below( $posts ) ) );
		_prime_post_caches( $posts, false, false );
		foreach ( $posts as $id ) {
			$post = get_post( $id );
			$path = $post && self::has_path( $post ) ? self::path( get_permalink( $post ) ) : '';
			if ( '' !== $path ) {
				$out[ $path ] = array( self::build( $path, self::chain( $id, 'post' ), $words, $bases ), $id );
			}
		}
		$terms = array();
		foreach ( array_keys( $words ) as $key ) {
			$term = is_int( $key ) ? null : get_term( (int) substr( $key, 5 ) );
			if ( $term instanceof WP_Term ) {
				$terms[ $term->term_id ] = $term;
				foreach ( get_term_children( $term->term_id, $term->taxonomy ) as $child ) {
					$terms[ $child ] = get_term( $child );
				}
			}
		}
		foreach ( $terms as $id => $term ) {
			$path = self::path( get_term_link( $term ) );
			if ( '' !== $path ) {
				$out[ $path ] = array( self::build( $path, self::chain( $id, 'term' ), $words, $bases ), 'term:' . $id );
			}
		}
		return $out;
	}

	/** Another page that has this path in the source language, or 0. */
	private static function owner( $path ) {
		$name = sanitize_title( basename( $path ) );
		foreach ( get_posts( array( 'name' => $name, 'post_type' => array_values( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ) ), 'post_status' => 'publish', 'numberposts' => 20, 'suppress_filters' => true ) ) as $post ) {
			if ( self::path( get_permalink( $post ) ) === $path ) {
				return $post->ID;
			}
		}
		return 0;
	}

	/** Those of many paths that pages of the source language have: path => post ID. One question for all of them. */
	private static function owners( array $paths ) {
		global $wpdb;
		$names = array();
		foreach ( $paths as $path ) {
			$names[ sanitize_title( basename( (string) $path ) ) ][] = (string) $path;
		}
		$out = array();
		foreach ( array_chunk( array_map( 'strval', array_keys( $names ) ), 1000 ) as $some ) {
			$in = implode( ',', array_fill( 0, count( $some ), '%s' ) );
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_name IN ($in)", $some ) ) as $name ) { // phpcs:ignore WordPress.DB.PreparedSQL -- placeholders only.
				foreach ( $names[ $name ] ?? array() as $path ) {
					$id = self::owner( $path );
					if ( $id ) {
						$out[ $path ] = $id;
					}
				}
			}
		}
		return $out;
	}

	/* Writing */

	/** What a translator typed as the word of an address. '' or a WP_Error like SNN_TR_Text::clean_target(). */
	public static function clean( $doc, $key, $target, $lang ) {
		if ( '' === trim( (string) $target ) ) {
			return '';
		}
		$word = self::word( (string) $target, $lang );
		if ( '' === $word ) {
			return new WP_Error( 'snn_tr_slug', __( 'This cannot be an address. Use letters and numbers.', 'snn' ) );
		}
		$all  = self::all( $lang );
		$mine = '';
		$new  = $word;
		list( $words, $bases ) = self::words( $lang );
		if ( is_numeric( $doc ) ) {
			$post = get_post( (int) $doc );
			if ( ! $post || 'publish' !== $post->post_status ) {
				return $word; // It has no address yet: checked when the map is made.
			}
			$mine                      = self::path( get_permalink( $post ) );
			$words[ (int) $doc ]       = $word;
			$new                       = self::build( $mine, self::chain( (int) $doc, 'post' ), $words, $bases );
		} elseif ( preg_match( '/^term:(\d+)\|/', $key, $m ) ) {
			$term = get_term( (int) $m[1] );
			if ( $term instanceof WP_Term ) {
				$mine                    = self::path( get_term_link( $term ) );
				$words[ 'term:' . $m[1] ] = $word;
				$new                     = self::build( $mine, self::chain( (int) $m[1], 'term' ), $words, $bases );
			}
		} elseif ( preg_match( '/^base:(.+)\|/', $key, $m ) ) {
			$mine = $m[1];
		}
		$owner = $new === $mine ? 0 : self::owner( $new );
		$taken = $owner && (string) $owner !== (string) $doc ? get_the_title( $owner ) : '';
		foreach ( $all as $source => $row ) {
			if ( $row[0] === $new && $source !== $mine ) {
				$taken = is_int( $row[1] ) ? get_the_title( $row[1] ) : $source;
			}
		}
		/* translators: 1: address, 2: page */
		return '' !== $taken ? new WP_Error( 'snn_tr_slug_taken', sprintf( __( 'The address %1$s belongs to "%2$s" already. Choose another word.', 'snn' ), '/' . $lang . '/' . $new . '/', wp_strip_all_tags( $taken ) ) ) : $word;
	}

	/**
	 * The words made by themselves when a translation is published: from the translated title or name, once, as WordPress
	 * does with a new page. A later title does not change the address, and a word a person typed stays. key => word.
	 */
	public static function auto( $doc, $lang, array $merged ) {
		$todo = array();
		foreach ( $merged as $key => $seg ) {
			$from = 'post:slug' === $key ? 'post:title' : ( preg_match( '/^term:\d+\|slug$/', $key ) ? substr( $key, 0, -4 ) . 'name' : '' );
			$name = '' !== $from ? ( $merged[ $from ] ?? null ) : null;
			// The same name in both languages (a brand) keeps its address.
			if ( $name && 'slug' === $seg['type'] && '' === $seg['target'] && '' !== $name['target'] && $name['target'] !== $name['value'] ) {
				$todo[ $key ] = $name['target'];
			}
		}
		if ( ! $todo ) {
			return array();
		}
		list( $words, $bases ) = self::words( $lang );
		$used = array();
		foreach ( self::all( $lang ) as $source => $row ) {
			$used[ $row[0] ] = $source;
		}
		$out = array();
		foreach ( $todo as $key => $title ) {
			$word = self::word( $title, $lang );
			$term = is_numeric( $doc ) ? 0 : (int) substr( $key, 5 );
			$id   = $term ? 'term:' . $term : (int) $doc;
			$link = $term ? get_term_link( $term ) : ( 'publish' === get_post_status( (int) $doc ) ? get_permalink( (int) $doc ) : '' );
			$mine = self::path( $link );
			if ( '' === $word ) {
				continue;
			}
			for ( $n = 1; '' !== $mine && $n < 100; $n++ ) {
				$words[ $id ] = $word . ( $n > 1 ? '-' . $n : '' );
				$new          = self::build( $mine, self::chain( $term ? $term : (int) $doc, $term ? 'term' : 'post' ), $words, $bases );
				$owner        = $new === $mine ? 0 : self::owner( $new );
				if ( ( ! isset( $used[ $new ] ) || $used[ $new ] === $mine ) && ( ! $owner || $owner === $id ) ) {
					$used[ $new ] = $mine;
					break;
				}
			}
			$out[ $key ] = $words[ $id ] ?? $word;
		}
		return $out;
	}

	/** True when a finished translation still gets its address with the next publish. */
	public static function waits( array $merged ) {
		$title = $merged['post:title'] ?? null;
		return $title && isset( $merged['post:slug'] ) && '' === $merged['post:slug']['target'] && '' !== $title['target'] && $title['target'] !== $title['value'];
	}

	private static function word( $text, $lang ) {
		return rawurldecode( sanitize_title( remove_accents( wp_strip_all_tags( str_replace( '/', '-', $text ) ), SNN_TR_Languages::catalog()[ $lang ][1] ) ) );
	}

	public static function later() {
		if ( ! self::$stale ) {
			self::$stale = true;
			add_action( 'shutdown', array( __CLASS__, 'rebuild' ), 5 );
		}
	}

	/** A translation went live or offline: its word at once, so that the next visitor gets the right address. */
	public static function published( $doc, $lang ) {
		if ( is_numeric( $doc ) ) {
			$word = SNN_TR_Store::read( $doc, $lang, true )['post:slug'] ?? '';
			$old  = (string) get_post_meta( (int) $doc, self::META . $lang, true );
			if ( $word === $old ) {
				return;
			}
			'' === $word ? delete_post_meta( (int) $doc, self::META . $lang ) : update_post_meta( (int) $doc, self::META . $lang, wp_slash( $word ) );
		} elseif ( 'terms' !== $doc ) {
			return;
		}
		self::rebuild( true );
	}

	/** Makes the maps again. Without $force only when there are translated addresses at all. */
	public static function rebuild( $force = false ) {
		self::$data = null;
		$before     = get_option( self::OPTION );
		$before     = is_array( $before ) ? $before : array();
		self::$stale = false;
		if ( true !== $force && ! $before ) {
			return;
		}
		$after = array();
		foreach ( array_keys( SNN_TR_Languages::targets() ) as $lang ) {
			$to   = array();
			$used = array();
			$all    = self::all( $lang );
			$owners = self::owners( array_column( $all, 0 ) );
			foreach ( $all as $source => $row ) {
				if ( $row[0] === $source || isset( $used[ $row[0] ] ) ) {
					continue;
				}
				// A page of the source language that came later has this address: it keeps it.
				$owner = 'base' === $row[1] ? 0 : ( $owners[ $row[0] ] ?? 0 );
				if ( $owner && $owner !== $row[1] ) {
					continue;
				}
				$to[ $source ]     = $row[0];
				$used[ $row[0] ] = true;
			}
			$old = $before[ $lang ]['old'] ?? array();
			foreach ( $before[ $lang ]['to'] ?? array() as $source => $path ) {
				if ( ( $to[ $source ] ?? '' ) !== $path ) {
					$old[ $path ] = $source;
				}
			}
			$old = array_slice( array_diff_key( $old, $used ), -self::OLD, null, true );
			$old = array_diff_key( $old, self::owners( array_keys( $old ) ) );
			if ( $to || $old ) {
				$after[ $lang ] = array( 'to' => $to, 'old' => $old );
			}
		}
		// The words of a language that is switched off for now are kept.
		$after += array_diff_key( $before, SNN_TR_Languages::targets() );
		if ( $after !== $before ) {
			update_option( self::OPTION, $after, false );
		}
		self::$data = null;
	}
}

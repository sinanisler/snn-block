<?php
/**
 * The way to a page: Home › Shop › Lamps › Desk lamp. One trail for the visible breadcrumbs ({breadcrumbs} in any text
 * block, or [snn_breadcrumbs]) and for the structured data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Breadcrumbs {

	public static function init() {
		add_shortcode( 'snn_breadcrumbs', array( __CLASS__, 'html' ) );
	}

	/** List of array( label, url ), from the home page to the current page. */
	public static function trail() {
		$home  = SNN_SEO_Settings::get( 'breadcrumbs_home' );
		$trail = array( array( '' !== $home ? $home : __( 'Home', 'snn' ), home_url( '/' ) ) );
		if ( is_front_page() ) {
			return $trail;
		}
		$object = get_queried_object();
		if ( is_singular() && $object instanceof WP_Post ) {
			self::archive( $trail, $object->post_type );
			foreach ( array_reverse( get_post_ancestors( $object ) ) as $id ) {
				$trail[] = array( get_the_title( $id ), get_permalink( $id ) );
			}
			$taxonomy = 'post' === $object->post_type ? 'category' : ( 'product' === $object->post_type ? 'product_cat' : '' );
			$taxonomy = (string) apply_filters( 'snn_seo_breadcrumb_taxonomy', $taxonomy, $object );
			$term     = '' !== $taxonomy ? self::deepest( $object, $taxonomy ) : null;
			if ( $term ) {
				self::term( $trail, $term );
			}
			$trail[] = array( get_the_title( $object ), get_permalink( $object ) );
		} elseif ( $object instanceof WP_Term ) {
			$types = get_taxonomy( $object->taxonomy )->object_type;
			if ( 1 === count( $types ) ) {
				self::archive( $trail, $types[0] );
			}
			self::term( $trail, $object );
		} elseif ( is_home() || is_post_type_archive() ) {
			self::archive( $trail, is_home() ? 'post' : (string) ( is_array( get_query_var( 'post_type' ) ) ? current( get_query_var( 'post_type' ) ) : get_query_var( 'post_type' ) ) );
		} elseif ( is_author() && $object instanceof WP_User ) {
			$trail[] = array( $object->display_name, get_author_posts_url( $object->ID ) );
		} elseif ( is_search() ) {
			/* translators: %s: search words */
			$trail[] = array( sprintf( __( 'Search: %s', 'snn' ), get_search_query( false ) ), '' );
		} elseif ( is_404() ) {
			$trail[] = array( __( 'Page not found', 'snn' ), '' );
		} elseif ( is_date() ) {
			$trail[] = array( wp_strip_all_tags( get_the_archive_title() ), '' );
		}
		return (array) apply_filters( 'snn_seo_breadcrumbs', $trail );
	}

	private static function archive( array &$trail, $type ) {
		if ( 'post' === $type ) {
			$page = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_for_posts' ) : 0;
			if ( $page ) {
				$trail[] = array( get_the_title( $page ), get_permalink( $page ) );
			}
			return;
		}
		$about = get_post_type_object( $type );
		$link  = $about && $about->has_archive ? get_post_type_archive_link( $type ) : '';
		if ( ! $link ) {
			return;
		}
		$shop = 'product' === $type && function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		if ( $shop > 0 && (int) get_option( 'page_on_front' ) === $shop ) {
			return;
		}
		$trail[] = array( $shop > 0 ? get_the_title( $shop ) : $about->labels->name, $link );
	}

	private static function term( array &$trail, WP_Term $term ) {
		foreach ( array_merge( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ), array( $term->term_id ) ) as $id ) {
			$t    = get_term( $id, $term->taxonomy );
			$link = $t instanceof WP_Term ? get_term_link( $t ) : '';
			if ( $link && ! is_wp_error( $link ) ) {
				$trail[] = array( $t->name, $link );
			}
		}
	}

	private static function deepest( WP_Post $post, $taxonomy ) {
		$terms = get_the_terms( $post, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return null;
		}
		$skip = (int) get_option( 'product_cat' === $taxonomy ? 'default_product_cat' : 'default_category' );
		$best = null;
		$deep = -1;
		foreach ( $terms as $term ) {
			$level = $skip === $term->term_id ? -1 : count( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) );
			if ( $level > $deep ) {
				$best = $term;
				$deep = $level;
			}
		}
		return $best;
	}

	public static function html() {
		$trail = self::trail();
		if ( count( $trail ) < 2 ) {
			return '';
		}
		$out  = '';
		$last = count( $trail ) - 1;
		foreach ( $trail as $i => $step ) {
			$label = esc_html( SNN_SEO_Text::plain( $step[0] ) );
			$out  .= $i === $last ? '<span aria-current="page">' . $label . '</span>' : '<a href="' . esc_url( $step[1] ) . '">' . $label . '</a> <span aria-hidden="true">›</span> ';
		}
		return '<nav class="snn-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'snn' ) . '">' . $out . '</nav>';
	}
}

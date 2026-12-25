<?php
/**
 * Short names of post types and taxonomies: which ones may be used, and what has to move along when one changes.
 * Used by post-types-settings.php and taxonomy-settings.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Names WordPress uses itself: as a type, as a taxonomy or in addresses. */
const SNN_RESERVED_NAMES = array( 'post', 'posts', 'page', 'pages', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_font_family', 'wp_font_face', 'action', 'author', 'order', 'theme', 'category', 'categories', 'tag', 'tags', 'post_tag', 'nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category', 'type', 'taxonomy', 'term', 'terms', 'year', 'month', 'day', 'hour', 'minute', 'second', 'name', 'title', 'search', 'feed', 'paged', 'orderby', 'post_type', 'post_status', 'status', 'preview', 'error', 'format', 'custom', 'field', 'include', 'exclude', 'm', 'p', 's', 'w' );

/**
 * Why a short name cannot be used, or ''.
 *
 * @param string   $slug  The name.
 * @param int      $max   Longest length.
 * @param string[] $taken Names of the rows before it.
 * @param string[] $own   Names saved here before: they are registered already, by us.
 * @param callable $exists post_type_exists or taxonomy_exists.
 */
function snn_name_problem( $slug, $max, array $taken, array $own, $exists ) {
	if ( '' === $slug ) {
		return __( 'The short name is missing.', 'snn' );
	}
	if ( strlen( $slug ) > $max ) {
		/* translators: 1: short name, 2: number of letters */
		return sprintf( __( '“%1$s” is too long. The limit is %2$d letters.', 'snn' ), $slug, $max );
	}
	if ( in_array( $slug, $taken, true ) ) {
		/* translators: %s: short name */
		return sprintf( __( '“%s” is used twice.', 'snn' ), $slug );
	}
	if ( in_array( $slug, SNN_RESERVED_NAMES, true ) || ( $exists( $slug ) && ! in_array( $slug, $own, true ) ) ) {
		/* translators: %s: short name */
		return sprintf( __( '“%s” is already used by WordPress or a plugin. Choose another short name.', 'snn' ), $slug );
	}
	return '';
}

/** A post type got a new short name: its entries, its taxonomies and its field groups move along. */
function snn_rename_post_type( $from, $to ) {
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_type' => $to ), array( 'post_type' => $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$swap = fn( $list ) => array_map( fn( $x ) => $x === $from ? $to : $x, (array) $list );
	$tax  = get_option( 'snn_taxonomies', array() );
	foreach ( is_array( $tax ) ? $tax : array() as $i => $t ) {
		$tax[ $i ]['post_types'] = $swap( $t['post_types'] ?? array() );
	}
	$tax && update_option( 'snn_taxonomies', $tax );
	$groups = get_option( 'snn_field_groups' );
	if ( is_array( $groups ) ) {
		array_walk_recursive( $groups, function ( &$v, $k ) use ( $from, $to ) {
			if ( 'target' === $k && $v === $from ) {
				$v = $to;
			}
		} );
		foreach ( $groups as $i => $g ) {
			if ( isset( $g['places']['types'] ) ) {
				$groups[ $i ]['places']['types'] = $swap( $g['places']['types'] );
			}
		}
		update_option( 'snn_field_groups', $groups );
	}
	wp_cache_flush();
}

/** A taxonomy got a new short name: its terms and field groups move along. */
function snn_rename_taxonomy( $from, $to ) {
	global $wpdb;
	$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => $to ), array( 'taxonomy' => $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$groups = get_option( 'snn_field_groups' );
	if ( is_array( $groups ) ) {
		foreach ( $groups as $i => $g ) {
			if ( isset( $g['places']['taxes'] ) ) {
				$groups[ $i ]['places']['taxes'] = array_map( fn( $x ) => $x === $from ? $to : $x, (array) $g['places']['taxes'] );
			}
		}
		update_option( 'snn_field_groups', $groups );
	}
	delete_option( $from . '_children' );
	wp_cache_flush();
}

/** The message after saving: what was not taken over, and why. */
function snn_names_notice( array $problems, $done ) {
	echo '<div class="notice notice-success"><p>' . esc_html( $done ) . '</p></div>';
	foreach ( $problems as $text ) {
		echo '<div class="notice notice-error"><p>' . esc_html( $text ) . ' ' . esc_html__( 'This row was not changed.', 'snn' ) . '</p></div>';
	}
}

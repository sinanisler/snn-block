<?php
/**
 * SNN Settings → Custom Fields: the screen (assets/admin.js) and its route snn/v1/fields. Groups, import and export.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Fields_Admin {

	const PAGE   = 'snn-custom-fields';
	const BEFORE = 'snn_field_groups_before';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Custom Fields', 'snn' ), __( 'Custom Fields', 'snn' ), 'manage_options', self::PAGE, function () {
				echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Custom Fields', 'snn' ) . '</h1>';
				SNN_Settings_History::button( 'content', array( 'field_groups' ) );
				echo '<div id="snn-cf"></div></div>';
			} );
		} );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/fields', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
	}

	public static function assets() {
		if ( self::PAGE !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$url = SNN_URL . 'includes/features/fields/assets/';
		wp_enqueue_style( 'snn-fields-admin', $url . 'admin.css', array( 'dashicons' ), (string) filemtime( __DIR__ . '/assets/admin.css' ) );
		wp_enqueue_script( 'snn-fields-admin', $url . 'admin.js', array( 'wp-i18n', 'wp-api-fetch' ), (string) filemtime( __DIR__ . '/assets/admin.js' ), true );
		wp_set_script_translations( 'snn-fields-admin', 'snn', SNN_PATH . 'languages' );
		SNN_Settings_History::assets( SNN_Content_History::labels() );
		$formats = array( 'date' => SNN_Fields::formats( 'date' ), 'time' => SNN_Fields::formats( 'time' ), 'datetime' => SNN_Fields::formats( 'datetime' ) );
		wp_add_inline_script( 'snn-fields-admin', 'window.snnFieldsData = ' . wp_json_encode( self::state() + array(
			'types'    => self::types(),
			'taxes'    => self::taxes(),
			'icons'    => self::icons(),
			'formats'  => $formats,
			'host'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'today'    => wp_date( 'Y-m-d' ),
			'oldTypes' => SNN_Fields::OLD_TYPES,
		) ) . ';', 'before' );
	}

	private static function types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $t ) {
			$out[ $name ] = $t->labels->name;
		}
		foreach ( (array) get_option( 'snn_custom_post_types', array() ) as $t ) {
			if ( ! empty( $t['slug'] ) && post_type_exists( $t['slug'] ) ) {
				$out[ $t['slug'] ] = $t['name'];
			}
		}
		return $out;
	}

	private static function taxes() {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true, 'show_ui' => true ), 'objects' ) as $name => $t ) {
			$out[ $name ] = $t->labels->name;
		}
		return $out;
	}

	/** Every icon WordPress brings, read from its own style sheet. */
	private static function icons() {
		$css = (string) file_get_contents( ABSPATH . WPINC . '/css/dashicons.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a file of WordPress.
		preg_match_all( '/\.dashicons-([a-z0-9-]+)::?before/', $css, $m );
		return array_values( array_diff( array_unique( $m[1] ), array( 'before' ) ) );
	}

	private static function state() {
		return array( 'groups' => SNN_Fields::groups(), 'undo' => is_array( get_option( self::BEFORE ) ) );
	}

	public static function route( WP_REST_Request $r ) {
		// Sent as one text: a long list never meets a limit of the server.
		$groups = json_decode( (string) $r['groups'], true );
		switch ( (string) $r['do'] ) {
			case 'save':
				$done = is_array( $groups ) ? SNN_Fields::save_groups( $groups ) : new WP_Error( 'snn_fields', __( 'Nothing arrived. Please try again.', 'snn' ), array( 'status' => 400 ) );
				return is_wp_error( $done ) ? $done : self::state();
			case 'export':
				return self::export( (array) $r['ids'], ! empty( $r['content'] ) );
			case 'import':
				$before = SNN_Fields::groups();
				$done   = is_array( $groups ) ? SNN_Fields::save_groups( $groups ) : new WP_Error( 'snn_fields', __( 'Nothing arrived. Please try again.', 'snn' ), array( 'status' => 400 ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$more = json_decode( (string) $r['more'], true );
				$more = is_array( $more ) ? $more : array();
				update_option( self::BEFORE, array( 'groups' => $before, 'made' => self::make_types( $more ), 'options' => self::take_options( (array) ( $more['options'] ?? array() ) ) ), false );
				return self::state() + array( 'reload' => ! empty( get_option( self::BEFORE )['made'] ) );
			case 'undo':
				$old = get_option( self::BEFORE );
				if ( is_array( $old ) ) {
					update_option( SNN_Fields::OPTION, $old['groups'] );
					foreach ( $old['options'] as $name => $v ) {
						null === $v ? delete_option( 'snn_opt_' . $name ) : update_option( 'snn_opt_' . $name, $v );
					}
					foreach ( $old['made'] as $option => $slugs ) {
						update_option( $option, array_values( array_filter( (array) get_option( $option, array() ), fn( $t ) => ! in_array( $t['slug'] ?? '', $slugs, true ) ) ) );
					}
					delete_option( self::BEFORE );
				}
				return self::state() + array( 'reload' => ! empty( $old['made'] ) );
		}
		return new WP_Error( 'snn_fields', 'Unknown.', array( 'status' => 400 ) );
	}

	/** The file: groups, the post types and taxonomies they need when they were made here, and the content of options pages. */
	private static function export( array $ids, $content ) {
		$groups = array_values( array_filter( SNN_Fields::groups(), fn( $g ) => in_array( $g['id'], $ids, true ) ) );
		$types  = array_merge( array(), ...array_map( fn( $g ) => array_merge( $g['places']['types'], array_column( $g['fields'], 'target' ) ), $groups ) );
		$taxes  = array_merge( array(), ...array_map( fn( $g ) => $g['places']['taxes'], $groups ) );
		$pick   = fn( $option, $names ) => array_values( array_filter( (array) get_option( $option, array() ), fn( $t ) => in_array( $t['slug'] ?? '', $names, true ) ) );
		$out    = array( 'snn_fields' => 1, 'from' => home_url(), 'date' => wp_date( 'Y-m-d' ), 'groups' => $groups, 'post_types' => $pick( 'snn_custom_post_types', $types ), 'taxonomies' => $pick( 'snn_taxonomies', $taxes ) );
		if ( $content ) {
			$out['options'] = array();
			foreach ( $groups as $g ) {
				foreach ( $g['places']['options'] ? $g['fields'] : array() as $f ) {
					// Pictures and posts have other numbers on another website.
					if ( ! in_array( $f['type'], array( 'note', 'image', 'gallery', 'file', 'related' ), true ) ) {
						$out['options'][ $f['name'] ] = SNN_Fields::get( 'option', 0, $f );
					}
				}
			}
		}
		return $out;
	}

	/** Adds post types and taxonomies of the file that do not exist here. Returns what was made: option => slugs. */
	private static function make_types( array $more ) {
		$made = array();
		foreach ( array( 'post_types' => array( 'snn_custom_post_types', 'post_type_exists', 20 ), 'taxonomies' => array( 'snn_taxonomies', 'taxonomy_exists', 32 ) ) as $part => list( $option, $exists, $max ) ) {
			$list = (array) get_option( $option, array() );
			foreach ( (array) ( $more[ $part ] ?? array() ) as $t ) {
				$slug = is_array( $t ) && is_string( $t['slug'] ?? null ) ? substr( sanitize_title( $t['slug'] ), 0, $max ) : '';
				if ( '' === $slug || $exists( $slug ) || in_array( $slug, array_column( $list, 'slug' ), true ) ) {
					continue;
				}
				$new = array( 'name' => sanitize_text_field( (string) ( $t['name'] ?? $slug ) ), 'slug' => $slug );
				foreach ( 'post_types' === $part ? array( 'private', 'show_in_menu', 'show_ui', 'show_in_nav_menus', 'show_order', 'has_archive', 'show_in_rest', 'hierarchical' ) : array( 'hierarchical', 'add_columns' ) as $k ) {
					$new[ $k ] = empty( $t[ $k ] ) ? 0 : 1;
				}
				foreach ( array( 'singular', 'rewrite', 'active', 'public', 'show_in_rest' ) as $k ) { // Only files of newer versions have them.
					if ( isset( $t[ $k ] ) && is_scalar( $t[ $k ] ) && ! isset( $new[ $k ] ) ) {
						$new[ $k ] = in_array( $k, array( 'singular', 'rewrite' ), true ) ? sanitize_text_field( (string) $t[ $k ] ) : (int) (bool) $t[ $k ];
					}
				}
				if ( 'post_types' === $part ) {
					$new['dashicon'] = sanitize_html_class( (string) ( $t['dashicon'] ?? '' ), 'dashicons-admin-page' );
					$new['supports'] = array_values( array_map( 'sanitize_key', (array) ( $t['supports'] ?? array( 'title', 'editor' ) ) ) );
				} else {
					$new['post_types'] = array_values( array_map( 'sanitize_key', (array) ( $t['post_types'] ?? array( 'post' ) ) ) );
				}
				$list[]            = $new;
				$made[ $option ][] = $slug;
			}
			if ( ! empty( $made[ $option ] ) ) {
				update_option( $option, $list );
				delete_option( 'rewrite_rules' ); // WordPress builds the addresses again on the next page.
			}
		}
		return $made;
	}

	/** Content for options pages, only for fields that exist. Returns what was there before. */
	private static function take_options( array $values ) {
		$before = array();
		foreach ( $values as $name => $v ) {
			if ( SNN_Fields::find( 'option', (string) $name ) ) {
				$before[ $name ] = get_option( 'snn_opt_' . $name, null );
			}
		}
		if ( $before ) {
			SNN_Fields::save( 'option', 0, '', array_intersect_key( $values, $before ) );
		}
		return $before;
	}
}

SNN_Fields_Admin::init();

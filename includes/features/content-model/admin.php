<?php
/**
 * SNN Settings → Post Types & Taxonomies: the screen (assets/admin.js) and its route snn/v1/content-model.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Content_Admin {

	const PAGE = 'snn-custom-post-types';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Post Types & Taxonomies', 'snn' ), __( 'Post Types & Taxonomies', 'snn' ), 'manage_options', self::PAGE, function () {
				echo '<div class="wrap" id="snn-cm"><h1 class="wp-heading-inline">' . esc_html__( 'Post Types & Taxonomies', 'snn' ) . '</h1> <button type="button" class="page-title-action" id="cm-add">' . esc_html__( 'Add New', 'snn' ) . '</button>';
				SNN_Settings_History::button( 'content', array( 'post_types', 'taxonomies' ) );
				echo '<div id="cm-app"></div></div>';
			} );
		} );
		// Taxonomies had a page of its own.
		add_action( 'admin_menu', function () {
			if ( 'snn-taxonomies' === ( $_GET['page'] ?? '' ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
				exit;
			}
		}, 1 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/content-model', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
	}

	public static function assets() {
		if ( self::PAGE !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$url = SNN_URL . 'includes/features/content-model/assets/';
		wp_enqueue_style( 'snn-content-model', $url . 'admin.css', array( 'dashicons' ), (string) filemtime( __DIR__ . '/assets/admin.css' ) );
		wp_enqueue_script( 'snn-content-model', $url . 'admin.js', array( 'wp-i18n', 'wp-api-fetch' ), (string) filemtime( __DIR__ . '/assets/admin.js' ), true );
		wp_set_script_translations( 'snn-content-model', 'snn', SNN_PATH . 'languages' );
		wp_add_inline_script( 'snn-content-model', 'window.snnContentModel = ' . wp_json_encode( self::state() ) . ';', 'before' );
		SNN_Settings_History::assets( SNN_Content_History::labels() );
	}

	private static function state() {
		global $wpdb;
		$types = SNN_Content_Model::types();
		$taxes = SNN_Content_Model::taxes();
		$posts = SNN_Content_Model::counts( 'types' );
		$terms = SNN_Content_Model::counts( 'taxes' );
		$own   = array_column( $types, 'slug' );
		$mine  = array_column( $taxes, 'slug' );
		$other = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) + get_post_types( array( 'show_ui' => true, '_builtin' => false ), 'objects' ) as $name => $t ) {
			if ( ! in_array( $name, $own, true ) ) {
				$icon    = is_string( $t->menu_icon ) && 0 === strpos( $t->menu_icon, 'dashicons-' ) ? substr( $t->menu_icon, 10 ) : ( array( 'post' => 'admin-post', 'page' => 'admin-page', 'attachment' => 'admin-media', 'product' => 'products' )[ $name ] ?? 'admin-generic' );
				$other[] = array( 'slug' => $name, 'plural' => $t->labels->name, 'singular' => $t->labels->singular_name, 'icon' => $icon, 'public' => (bool) $t->public, 'core' => (bool) $t->_builtin, 'count' => $posts[ $name ] ?? 0, 'ui' => (bool) $t->show_ui );
			}
		}
		$foreign = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $name => $t ) {
			if ( ! in_array( $name, $mine, true ) ) {
				$foreign[] = array( 'slug' => $name, 'plural' => $t->labels->name, 'singular' => $t->labels->singular_name, 'post_types' => array_values( $t->object_type ), 'hierarchical' => (bool) $t->hierarchical, 'count' => $terms[ $name ] ?? 0 );
			}
		}
		$groups = null;
		if ( class_exists( 'SNN_Fields' ) ) {
			$groups = array_map( fn( $g ) => array( 'id' => $g['id'], 'title' => $g['title'], 'types' => $g['places']['types'], 'fields' => array_column( $g['fields'], 'label' ) ), SNN_Fields::groups() );
		}
		$known = array_map( 'strval', array_merge( SNN_RESERVED_NAMES, array_keys( get_post_types() ) ) );
		$pages = $wpdb->get_results( "SELECT post_name AS s, post_title AS t FROM $wpdb->posts WHERE post_type = 'page' AND post_status = 'publish' AND post_parent = 0 LIMIT 1000" ); // phpcs:ignore WordPress.DB
		return array(
			'types'     => array_map( fn( $t ) => $t + array( 'count' => $posts[ $t['slug'] ] ?? 0 ), $types ),
			'taxes'     => array_map( fn( $t ) => $t + array( 'count' => $terms[ $t['slug'] ] ?? 0, 'names' => self::term_names( $t['slug'] ) ), $taxes ),
			'other'     => $other,
			'foreign'   => $foreign,
			'groups'    => $groups,
			'presets'   => SNN_Content_Model::presets(),
			'taken'     => array( 'types' => array_values( array_diff( $known, $own ) ), 'taxes' => array_values( array_diff( array_map( 'strval', array_merge( SNN_RESERVED_NAMES, array_keys( get_taxonomies() ) ) ), $mine ) ) ),
			'pages'     => (object) array_column( $pages, 't', 's' ),
			'templates' => (object) self::templates( $types ),
			'forward'   => class_exists( 'SNN_Redirects' ) && SNN_Redirects::settings()['auto'],
			'icons'     => self::icons(),
			'digest'    => SNN_Content_Model::digest(),
			'home'      => preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ),
			'admin'     => admin_url(),
			'new'       => array( 'supports' => SNN_Content_Model::NEW_SUPPORTS, 'type' => array_map( 'current', SNN_Content_Model::TYPE_ARGS ), 'tax' => array_map( 'current', SNN_Content_Model::TAX_ARGS ) ),
		);
	}

	private static function term_names( $tax ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT t.name FROM $wpdb->terms t JOIN $wpdb->term_taxonomy x ON x.term_id = t.term_id WHERE x.taxonomy = %s ORDER BY t.name LIMIT 12", $tax ) );
	}

	/** Every icon WordPress brings, read from its own style sheet. */
	private static function icons() {
		$css = (string) file_get_contents( ABSPATH . WPINC . '/css/dashicons.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a file of WordPress.
		preg_match_all( '/\.dashicons-([a-z0-9-]+)::?before/', $css, $m );
		return array_values( array_diff( array_unique( $m[1] ), array( 'before' ) ) );
	}

	private static function template_url( $id ) {
		return admin_url( 'site-editor.php?p=' . rawurlencode( '/wp_template/' . $id ) . '&canvas=edit' );
	}

	/** The own templates of post types: slug => address in the Site Editor. */
	private static function templates( array $types ) {
		$slugs = array_merge( array(), ...array_map( fn( $t ) => array( 'single-' . $t['slug'], 'archive-' . $t['slug'] ), $types ) );
		$out   = array();
		foreach ( $slugs ? get_block_templates( array( 'slug__in' => $slugs ) ) : array() as $t ) {
			$out[ $t->slug ] = self::template_url( $t->id );
		}
		return $out;
	}

	public static function route( WP_REST_Request $r ) {
		if ( 'template' === $r['do'] ) {
			return self::make_template( (string) $r['slug'] );
		}
		if ( (string) $r['digest'] !== SNN_Content_Model::digest() ) {
			return new WP_Error( 'snn_content_model', __( 'The post types were changed elsewhere since you opened this page. Reload it and make your changes again.', 'snn' ), array( 'status' => 409 ) );
		}
		$data = json_decode( (string) $r['data'], true );
		if ( ! is_array( $data['types'] ?? null ) || ! is_array( $data['taxes'] ?? null ) ) {
			return new WP_Error( 'snn_content_model', __( 'Nothing arrived. Please try again.', 'snn' ), array( 'status' => 400 ) );
		}
		$done = SNN_Content_Model::save( $data['types'], $data['taxes'], array( 'convert' => $data['convert'] ?? array(), 'presets' => $data['presets'] ?? array() ) );
		return is_wp_error( $done ) ? $done : array( 'saved' => true );
	}

	/** A template of its own for a post type, with the content that is used for it now. */
	private static function make_template( $slug ) {
		list( $kind, $type ) = array_pad( explode( '-', $slug, 2 ), 2, '' );
		if ( ! in_array( $kind, array( 'single', 'archive' ), true ) || ! in_array( $type, array_column( SNN_Content_Model::types(), 'slug' ), true ) || ! post_type_exists( $type ) ) {
			return new WP_Error( 'snn_content_model', 'Unknown.', array( 'status' => 400 ) );
		}
		$theme = get_stylesheet();
		$found = get_block_template( $theme . '//' . $slug );
		if ( ! $found ) {
			$base = null;
			foreach ( 'single' === $kind ? array( 'single', 'singular', 'index' ) : array( 'archive', 'index' ) as $name ) {
				$base = $base ? $base : get_block_template( $theme . '//' . $name );
			}
			$label = get_post_type_object( $type )->labels;
			$id    = wp_insert_post( wp_slash( array(
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				/* translators: %s: name of a post type */
				'post_title'   => sprintf( 'single' === $kind ? __( 'Single: %s', 'snn' ) : __( 'Archive: %s', 'snn' ), 'single' === $kind ? $label->singular_name : $label->name ),
				'post_content' => $base ? $base->content : '',
			) ), true );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			wp_set_object_terms( $id, $theme, 'wp_theme' );
		}
		return array( 'url' => self::template_url( $theme . '//' . $slug ) );
	}
}

SNN_Content_Model::init();
SNN_Content_Admin::init();

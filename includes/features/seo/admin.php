<?php
/**
 * SNN Settings → SEO: one screen with tabs (assets/admin.js). The older screens for 301 redirects and 404 logs lead here.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Admin {

	const PAGE = 'snn-seo-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'forward' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function url( $tab = '' ) {
		return admin_url( 'admin.php?page=' . self::PAGE ) . ( '' !== $tab ? '#' . $tab : '' );
	}

	public static function forward() {
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		if ( 'snn-404-logs' === $page || 'snn-301-redirects' === $page ) {
			wp_safe_redirect( self::url( 'redirects' ) );
			exit;
		}
	}

	public static function menu() {
		add_submenu_page( 'snn-settings', __( 'SEO', 'snn' ), __( 'SEO', 'snn' ), 'manage_options', self::PAGE, function () {
			echo '<div class="wrap snn-seo" id="snn-seo"><h1>' . esc_html__( 'SEO', 'snn' ) . '</h1></div>';
		} );
	}

	public static function assets() {
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		$url = SNN_URL . 'includes/features/seo/assets/';
		wp_enqueue_media();
		wp_enqueue_style( 'snn-seo-admin', $url . 'admin.css', array(), SNN_SEO::version( 'assets/admin.css' ) );
		wp_enqueue_script( 'snn-seo-admin', $url . 'admin.js', array( 'wp-element', 'wp-api-fetch', 'wp-i18n', 'media-editor' ), SNN_SEO::version( 'assets/admin.js' ), true );
		wp_set_script_translations( 'snn-seo-admin', 'snn', SNN_PATH . 'languages' );
		wp_add_inline_script( 'snn-seo-admin', 'window.snnSeo = ' . wp_json_encode( self::data(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	private static function data() {
		$types = array();
		foreach ( SNN_SEO_Settings::post_types() as $name ) {
			$type    = get_post_type_object( $name );
			$last    = get_posts( array( 'post_type' => $name, 'posts_per_page' => 1 ) );
			$types[] = array(
				'name'    => $name,
				'label'   => $type->labels->name,
				'archive' => 'post' === $name ? ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_for_posts' ) ? 1 : 0 ) : (int) (bool) $type->has_archive,
				'set'     => SNN_SEO_Settings::type( $name ),
				'sample'  => $last ? array( 'the_title' => SNN_SEO_Text::plain( get_the_title( $last[0] ) ), 'the_excerpt' => SNN_SEO_Text::excerpt( $last[0] ), 'the_archive_title' => $type->labels->name ) : array( 'the_title' => $type->labels->singular_name, 'the_archive_title' => $type->labels->name ),
			);
		}
		$taxes = array();
		foreach ( SNN_SEO_Settings::taxonomies() as $name ) {
			$tax     = get_taxonomy( $name );
			$first   = get_terms( array( 'taxonomy' => $name, 'number' => 1, 'hide_empty' => false, 'orderby' => 'count', 'order' => 'DESC' ) );
			$taxes[] = array(
				'name'   => $name,
				'label'  => $tax->labels->name,
				'set'    => SNN_SEO_Settings::tax( $name ),
				'sample' => is_array( $first ) && $first ? array( 'term_name' => $first[0]->name, 'term_description' => SNN_SEO_Text::plain( $first[0]->description ) ) : array( 'term_name' => $tax->labels->singular_name ),
			);
		}
		$image    = (int) SNN_SEO_Settings::get( 'image' );
		$logo     = (int) SNN_SEO_Settings::get( 'business' )['logo'];
		$pictures = array();
		foreach ( array_filter( array( $image, $logo ) ) as $id ) {
			$pictures[ $id ] = array( 'url' => (string) wp_get_attachment_image_url( $id, 'medium' ), 'name' => wp_basename( (string) get_attached_file( $id ) ) );
		}
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		return array(
			'settings'  => SNN_SEO_Settings::all(),
			'types'     => $types,
			'taxes'     => $taxes,
			'pictures'  => (object) $pictures,
			'local'     => SNN_SEO_Schema::local_types(),
			'site'      => array( 'site_title' => get_bloginfo( 'name' ), 'site_tagline' => get_bloginfo( 'description' ) ),
			'host'      => wp_parse_url( home_url(), PHP_URL_HOST ),
			'home'      => home_url( '/' ),
			'front'     => $front ? (string) get_edit_post_link( $front, 'raw' ) : '',
			'seo'       => snn_feature_enabled( 'snn-seo-settings' ),
			'redirects' => SNN_SEO_Redirects::rules_on(),
			'missing'   => SNN_SEO_Redirects::missing_on(),
			'other'     => SNN_SEO::other_plugin(),
			'ai'        => SNN_SEO_AI::available(),
			'aiReady'   => 'yes' === get_option( 'snn_ai_enabled' ),
			'aiUrl'     => admin_url( 'admin.php?page=snn-ai-settings' ),
			'imports'   => (object) SNN_SEO_Import::found(),
			'sitemap'   => SNN_SEO_Sitemap::url(),
			'robots'    => home_url( '/robots.txt' ),
			'folder'    => untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ),
			'llms'      => home_url( '/llms.txt' ),
		);
	}
}

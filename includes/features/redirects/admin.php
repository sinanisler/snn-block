<?php
/**
 * SNN Settings → Redirects: the screen (assets/admin.js) and its route snn/v1/redirects.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Redirects_Admin {

	const PAGE = 'snn-301-redirects';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'forward' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** The older 404 screen is part of this one. */
	public static function forward() {
		if ( isset( $_GET['page'] ) && 'snn-404-logs' === $_GET['page'] ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		}
	}

	public static function menu() {
		add_submenu_page( 'snn-settings', __( 'Redirects', 'snn' ), __( 'Redirects', 'snn' ), 'manage_options', self::PAGE, function () {
			echo '<div class="wrap snn-seo" id="snn-redirects"><h1>' . esc_html__( 'Redirects', 'snn' ) . '</h1></div>';
		} );
	}

	public static function assets() {
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		// The look is shared with the SEO screen: only its stylesheet, no SEO code.
		$css = 'includes/features/seo/assets/admin.css';
		$js  = 'includes/features/redirects/assets/admin.js';
		wp_enqueue_style( 'snn-redirects', SNN_URL . $css, array(), (string) filemtime( SNN_PATH . $css ) );
		wp_enqueue_script( 'snn-redirects', SNN_URL . $js, array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ), (string) filemtime( SNN_PATH . $js ), true );
		wp_set_script_translations( 'snn-redirects', 'snn', SNN_PATH . 'languages' );
	}

	public static function routes() {
		register_rest_route( 'snn/v1', '/redirects', array( 'methods' => 'GET,POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => function () {
			return current_user_can( 'manage_options' );
		} ) );
	}

	public static function route( WP_REST_Request $r ) {
		$result = array();
		if ( 'POST' === $r->get_method() ) {
			switch ( (string) $r['do'] ) {
				case 'save':
					$id = SNN_Redirects::save( $r['from'], $r['to'], (int) $r['code'], (int) $r['id'] );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					break;
				case 'delete':
					SNN_Redirects::delete( (int) $r['id'] );
					break;
				case 'forget':
					SNN_Redirects::forget( (string) $r['path'] );
					break;
				case 'clear':
					SNN_Redirects::clear_missing();
					break;
				case 'settings':
					SNN_Redirects::save_settings( (array) $r['settings'] );
					break;
				case 'import':
					$result = array( 'added' => 0, 'errors' => array() );
					foreach ( array_slice( (array) $r['rows'], 0, 2000 ) as $row ) {
						$done = SNN_Redirects::save( (string) ( $row['from'] ?? '' ), (string) ( $row['to'] ?? '' ), (int) ( $row['code'] ?? 301 ) );
						if ( is_wp_error( $done ) ) {
							$result['errors'][] = ( $row['from'] ?? '' ) . ': ' . $done->get_error_message();
						} else {
							++$result['added'];
						}
					}
					$result['errors'] = array_slice( $result['errors'], 0, 20 );
			}
		}
		return $result + array( 'rules' => SNN_Redirects::all(), 'missing' => SNN_Redirects::missing(), 'settings' => SNN_Redirects::settings() );
	}
}

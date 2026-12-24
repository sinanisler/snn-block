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
		$url = fn( $file ) => array( SNN_URL . $file, (string) filemtime( SNN_PATH . $file ) );
		$css = $url( 'includes/features/seo/assets/admin.css' );
		$own = $url( 'includes/features/redirects/assets/admin.css' );
		$js  = $url( 'includes/features/redirects/assets/admin.js' );
		wp_enqueue_style( 'snn-redirects-shared', $css[0], array(), $css[1] );
		wp_enqueue_style( 'snn-redirects', $own[0], array( 'snn-redirects-shared' ), $own[1] );
		wp_enqueue_script( 'snn-redirects', $js[0], array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ), $js[1], true );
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
					// The target is a redirect itself: visitors go straight to its end.
					$end = 410 === (int) $r['code'] ? null : SNN_Redirects::chain( (string) get_post_meta( $id, 'redirect_to', true ) );
					if ( $end && '' !== $end[0] && SNN_Redirects::shorten( array( $id ) ) ) {
						$result['straight'] = $end[0];
					}
					break;
				case 'delete':
					array_map( fn( $id ) => SNN_Redirects::delete( (int) $id ), (array) ( $r['ids'] ?? $r['id'] ) );
					break;
				case 'shorten':
					$result['shortened'] = SNN_Redirects::shorten( (array) $r['ids'] );
					break;
				case 'forget':
					array_map( fn( $path ) => SNN_Redirects::forget( (string) $path ), (array) ( $r['paths'] ?? $r['path'] ) );
					break;
				case 'ignore':
					SNN_Redirects::ignore( array_map( 'strval', (array) $r['paths'] ) );
					break;
				case 'unignore':
					SNN_Redirects::unignore( (string) $r['path'] );
					break;
				case 'clear':
					SNN_Redirects::clear_missing();
					break;
				case 'settings':
					SNN_Redirects::save_settings( (array) $r['settings'] );
					break;
				case 'trace':
					return SNN_Redirects::trace( (string) $r['address'] );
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
					if ( $r['more'] ) {
						return $result; // A long file comes in parts: the lists follow with the last one.
					}
			}
		}
		$rules = array_map( function ( $rule ) {
			$rule['chain'] = 410 === $rule['code'] ? null : SNN_Redirects::chain( $rule['to'] );
			return $rule;
		}, SNN_Redirects::all() );
		return $result + array(
			'rules'    => $rules,
			'missing'  => SNN_Redirects::missing(),
			'ignored'  => SNN_Redirects::ignored(),
			'settings' => SNN_Redirects::settings(),
			'home'     => untrailingslashit( home_url() ),
			'mail'     => (string) get_option( 'admin_email' ),
			'edit404'  => current_user_can( 'edit_theme_options' ) ? admin_url( 'site-editor.php?postType=wp_template&postId=' . rawurlencode( get_stylesheet() . '//404' ) . '&canvas=edit' ) : '',
		);
	}
}

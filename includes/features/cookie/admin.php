<?php
/**
 * SNN Settings → Cookie Settings: the screen (assets/admin.js), its route snn/v1/cookies, the preview, and the list of
 * services for the privacy policy ({cookie_list} in SNN blocks, [snn_cookie_list] elsewhere).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Admin {

	const PAGE = 'snn-cookie-settings';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Cookie Settings', 'snn' ), __( 'Cookie Settings', 'snn' ), 'manage_options', self::PAGE, function () {
				echo '<div class="wrap snn-seo snn-ck"><h1>' . esc_html__( 'Cookie Settings', 'snn' ) . '</h1><hr class="wp-header-end"><div id="snn-cookies"><p class="snn-seo-soft">' . esc_html__( 'Loading…', 'snn' ) . '</p></div></div>';
			} );
		} );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/cookies', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
		add_shortcode( 'snn_cookie_list', array( __CLASS__, 'list_html' ) );
	}

	public static function assets() {
		if ( self::PAGE !== ( $_GET['page'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		// The look is shared with the SEO screen: only its stylesheet, no SEO code.
		$url = fn( $file ) => array( SNN_URL . 'includes/features/' . $file, (string) filemtime( SNN_PATH . 'includes/features/' . $file ) );
		$css = $url( 'seo/assets/admin.css' );
		$own = $url( 'cookie/assets/admin.css' );
		$js  = $url( 'cookie/assets/admin.js' );
		wp_enqueue_style( 'snn-cookies-shared', $css[0], array(), $css[1] );
		wp_enqueue_style( 'snn-cookies', $own[0], array( 'snn-cookies-shared' ), $own[1] );
		wp_enqueue_script( 'snn-cookies', $js[0], array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ), $js[1], true );
		wp_set_script_translations( 'snn-cookies', 'snn', SNN_PATH . 'languages' );
		wp_add_inline_script( 'snn-cookies', 'window.snnCookies = ' . wp_json_encode( self::state(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		SNN_Cookie_Scan::seen_news();
	}

	/** Everything the screen needs. */
	public static function state() {
		$s     = SNN_Cookie_Settings::raw();
		$legal = SNN_Cookie_Look::legal_pages( array( 'imprint' => 0, 'privacy' => 0 ) + $s );
		$ready = array();
		foreach ( array_keys( SNN_Cookie_Services::all() ) as $key ) {
			$one = SNN_Cookie_Services::get( $key );
			unset( $one['code'], $one['cookies'] );
			$ready[ $key ] = $one;
		}
		$looks = array();
		foreach ( SNN_Cookie_Settings::presets() as $key => $p ) {
			$looks[ $key ] = $p + array( 'soft' => SNN_Cookie_Look::soft( $p['values'] ) );
		}
		$texts = array();
		foreach ( array( 'title', 'accept', 'deny', 'choose', 'save', 'link' ) as $name ) {
			$texts[ $name ] = SNN_Cookie_Look::text( array( 'texts' => array() ), $name );
		}
		return array(
			'settings' => $s,
			'ready'    => $ready,
			'read'     => date_i18n( get_option( 'date_format' ), strtotime( SNN_Cookie_Services::READ ) ),
			'kinds'    => SNN_Cookie_Settings::kinds(),
			'layouts'  => SNN_Cookie_Settings::layouts(),
			'looks'    => $looks,
			'texts'    => $texts,
			'pages'    => array_map( fn( $p ) => array( $p->ID, $p->post_title ), get_pages( array( 'post_status' => 'publish', 'sort_column' => 'post_title' ) ) ),
			'legal'    => array_map( fn( $id ) => $id > 0 ? get_the_title( $id ) : '', $legal ),
			'found'    => SNN_Cookie_Scan::state(),
			'scan'     => wp_create_nonce( 'snn-cookie-scan' ),
			'days'     => array_slice( SNN_Cookie_Count::days(), 0, 90, true ),
			'history'  => array_map( fn( $h ) => array( 'when' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $h['time'] ) ) + $h, (array) get_option( SNN_Cookie_Settings::HISTORY, array() ) ),
			'home'     => home_url( '/' ),
			'mail'     => (string) get_option( 'admin_email' ),
			'fonts'    => admin_url( 'admin.php?page=snn-global-styles' ),
		);
	}

	public static function route( WP_REST_Request $r ) {
		switch ( (string) $r['do'] ) {
			case 'save':
				SNN_Cookie_Settings::save( (array) $r['settings'] );
				break;
			case 'preview':
				return array( 'html' => self::preview( SNN_Cookie_Settings::clean( (array) $r['settings'], SNN_Cookie_Settings::raw() ), 'choose' === $r['view'] ? 'choose' : ( 'cover' === $r['view'] ? 'cover' : 'first' ) ) );
			case 'again':
				SNN_Cookie_Settings::ask_again();
				break;
			case 'pages':
				return SNN_Cookie_Scan::pages();
			case 'found':
				SNN_Cookie_Scan::keep( (array) $r['seen'] );
				return array( 'found' => SNN_Cookie_Scan::state() );
			case 'ignore':
				SNN_Cookie_Scan::ignore( sanitize_text_field( (string) $r['key'] ), rest_sanitize_boolean( $r['yes'] ) );
				return array( 'found' => SNN_Cookie_Scan::state() );
		}
		return self::state();
	}

	/** A page with the real banner on it: the same HTML, CSS and script as on the website, but nothing runs or is stored. */
	private static function preview( array $s, $view ) {
		$look  = $s['look'];
		$video = '<iframe title="' . esc_attr__( 'A morning in the bakery', 'snn' ) . '" width="640" height="360" data-snn-consent="preview" data-snn-src="about:blank"></iframe>';
		$items = SNN_Cookie_Consent::items( $s );
		$css   = 'html{height:100%}body{margin:0;min-height:100%;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#23262f;background:#fff}
			.top{display:flex;gap:22px;align-items:center;padding:18px 5vw;border-bottom:1px solid #e9ebf0}.top b{margin-right:auto;font-size:18px}.top i,.a i{display:block;height:9px;width:52px;border-radius:5px;background:#d9dce4}
			.hero{display:grid;align-content:end;min-height:250px;padding:5vw;color:#fff;background:linear-gradient(180deg,transparent 30%,rgba(20,14,10,.62)),radial-gradient(circle at 78% 24%,#ffd9a0 0 9%,transparent 34%),linear-gradient(160deg,#f1a15f,#c65d3b 48%,#5f2f3d)}.hero h1{margin:0;font-size:clamp(26px,5vw,46px);line-height:1.1}
			.a{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:26px;padding:5vw}.a div{display:grid;gap:11px}.a div:before{content:"";height:112px;border-radius:8px;background:linear-gradient(135deg,#f3dfc7,#e2b88f)}.a div+div:before{background:linear-gradient(135deg,#dfe6d3,#a8b98d)}.a div+div+div:before{background:linear-gradient(135deg,#e9dcea,#b99bc0)}.a i{width:100%}.a i+i{width:70%}
			.v{padding:5vw;display:grid;justify-content:center}.v .snn-frame-cover{width:min(640px,90vw)}.v .snn-frame-cover{background-image:radial-gradient(circle at 74% 26%,#ffd9a0 0 8%,transparent 36%),linear-gradient(160deg,#f1a15f,#c65d3b 48%,#5f2f3d)}';
		$cover = 'cover' === $view;
		$more  = array( 'preview' => true, 'view' => $view );
		$body  = '<div class="top"><b>' . esc_html( get_bloginfo( 'name' ) ) . '</b><i></i><i></i><i></i></div>' . ( $cover ? '<div class="v">' . $video . '</div>' : '<div class="hero"><h1>' . esc_html__( 'Bread that takes its time', 'snn' ) . '</h1></div><div class="a"><div><i></i><i></i></div><div><i></i><i></i></div><div><i></i><i></i></div></div>' );
		$first = $cover ? '' : SNN_Cookie_Look::banner( $s, $items );
		$start = '';
		if ( $cover ) {
			// The cover of the first video service, or of an example.
			$one = current( array_filter( $items, fn( $i ) => 'video' === $i['cover'] ) );
			$one = $one ? $one : array( 'name' => 'YouTube' );
			$s   = array( 'services' => array( array( 'id' => 'preview', 'kind' => 'functional', 'name' => $one['name'], 'urls' => array( 'https://preview.invalid/' ) ) ) ) + $s;
			$start = '<script>document.addEventListener("DOMContentLoaded",function(){snnConsent.cover(document.querySelector("iframe"),"video")})</script>';
		}
		$own = '' !== $s['css'] ? '<style>' . $s['css'] . '</style>' : '';
		// Chrome mirrors what is blurred inside a frame that is shown smaller: no blur behind the window here.
		return '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>' . $css . '</style>' . SNN_Cookie_Consent::script( $s, $more ) . $start . '</head><body>' . $body . '<style>' . wp_strip_all_tags( SNN_Cookie_Look::css( $look ) ) . '</style>' . $own . '<style>.snn-cookie-overlay{-webkit-backdrop-filter:none!important;backdrop-filter:none!important}</style>' . $first . '</body></html>';
	}

	/** All services with purpose, provider, storage and country, for the privacy policy: always as in the banner. */
	public static function list_html() {
		$s = SNN_Cookie_Settings::get();
		if ( ! $s['on'] ) {
			return '';
		}
		$by  = array();
		$out = '';
		foreach ( SNN_Cookie_Consent::items( $s ) as $item ) {
			$by[ $item['kind'] ][] = $item;
		}
		/* translators: %d: months */
		$time = sprintf( _n( 'Up to %d month (snn_consent)', 'Up to %d months (snn_consent)', max( $s['yes'], $s['no'] ), 'snn' ), max( $s['yes'], $s['no'] ) );
		$by   = array( 'necessary' => array_merge( array( array( 'name' => __( 'This website', 'snn' ), 'text' => __( 'Remembers your choice about cookies.', 'snn' ), 'provider' => get_bloginfo( 'name' ), 'storage' => $time, 'country' => '', 'policy' => '' ) ), $by['necessary'] ?? array() ) ) + $by;
		foreach ( SNN_Cookie_Settings::kinds() as $kind => $label ) {
			if ( empty( $by[ $kind ] ) ) {
				continue;
			}
			$out .= '<h3>' . esc_html( $label ) . '</h3><ul>';
			foreach ( $by[ $kind ] as $i ) {
				$facts = array_filter( array( $i['text'], $i['provider'] ? __( 'Provider', 'snn' ) . ': ' . $i['provider'] . ( $i['country'] ? ' (' . $i['country'] . ')' : '' ) : '', $i['storage'] ? __( 'Stored', 'snn' ) . ': ' . $i['storage'] : '' ) );
				$out  .= '<li><strong>' . esc_html( $i['name'] ) . '</strong><br>' . implode( '<br>', array_map( 'esc_html', $facts ) ) . ( $i['policy'] ? '<br><a href="' . esc_url( $i['policy'] ) . '" rel="noopener noreferrer">' . esc_html( sprintf( /* translators: %s: name of a service */ __( 'Privacy policy: %s', 'snn' ), $i['name'] ) ) . '</a>' : '' ) . '</li>';
			}
			$out .= '</ul>';
		}
		return $out . '<p><a href="#" class="snn-cookie-change">' . esc_html__( 'Change my choice', 'snn' ) . '</a></p>';
	}
}

SNN_Cookie_Admin::init();

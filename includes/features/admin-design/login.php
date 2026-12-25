<?php
/**
 * The look of the login page. What protects it (robots check, limit, hidden address, redirect) is in ../login/ and on the
 * Security page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_Login {

	public static function init() {
		add_action( 'login_head', array( __CLASS__, 'head' ), 99 ); // After WordPress's own styles.
		add_filter( 'login_headerurl', fn() => '' !== self::s()['link'] ? self::s()['link'] : home_url( '/' ) );
		add_filter( 'login_headertext', fn( $v ) => SNN_Admin_Design::get( 'brand' )['logo'] || '' !== SNN_Admin_Design::get( 'brand' )['name'] ? SNN_Admin_Design::name() : $v );
		add_filter( 'login_display_language_dropdown', fn( $v ) => $v && self::s()['lang'] );
		add_action( 'login_footer', array( __CLASS__, 'parts' ) );
		add_filter( 'authenticate', array( __CLASS__, 'preview' ), 100 );
	}

	private static function s() {
		return SNN_Admin_Design::get( 'login' );
	}

	public static function head() {
		echo '<style id="snn-login-css">' . self::css( SNN_Admin_Design::get() ) . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- checked colours and addresses.
	}

	public static function parts() {
		echo '<div class="snn-login-text">' . wp_kses_post( wpautop( self::s()['text'] ) ) . '</div><div class="snn-login-picture" aria-hidden="true"></div>';
	}

	/** An address inside url("…"). */
	private static function link( $url ) {
		return 'url("' . str_replace( array( '"', '\\', '<', "\n" ), array( '%22', '%5C', '%3C', '' ), esc_url_raw( $url ) ) . '")';
	}

	public static function css( array $all ) {
		$b     = $all['brand'];
		$l     = $all['login'];
		$color = $l['color'] ? $l['color'] : '#f0f0f1';
		$on    = SNN_Admin_Design::on( $color );
		$split = 'center' !== $l['layout'];
		$css   = "body.login{background:{$color};min-height:100vh;height:auto;display:flex;flex-direction:column;align-items:center;justify-content:center;box-sizing:border-box;padding:32px 0;position:relative}"
			. '#login{width:320px;max-width:calc(100% - 32px);margin:0;padding:0;position:relative;z-index:1}.login form{border-radius:0}'
			. '.snn-login-text{width:320px;max-width:calc(100% - 32px);margin:18px 0 0;text-align:center;font-size:13px;line-height:1.5;position:relative;z-index:1;overflow-wrap:anywhere}.snn-login-text:empty,.snn-login-picture{display:none}.snn-login-text p{margin:0 0 8px}'
			. ".login #nav,.login #backtoblog{text-align:center;padding:0}.login :is(#nav,#backtoblog,.privacy-policy-page-link) a,.snn-login-text,.snn-login-text a{color:{$on}}.login .language-switcher{position:relative;z-index:1}"
			. ( $l['back'] ? '' : '#backtoblog{display:none}' );
		if ( $b['logo'] ) {
			$css .= '.login h1 a{background:' . self::link( $b['logo'] ) . ' center/contain no-repeat;width:100%;height:90px;margin:0 auto 18px}';
		} elseif ( '' !== $b['name'] ) {
			$css .= ".login h1 a{background:none;text-indent:0;width:auto;height:auto;font-size:24px;font-weight:600;line-height:1.3;overflow:visible;overflow-wrap:anywhere;color:{$on}}";
		}
		if ( $b['active'] ) {
			$a    = $b['active'];
			$text = SNN_Admin_Design::on( $a );
			$dark = SNN_Admin_Design::darker( $a, .12 );
			$css .= "body.login{--wp-admin-theme-color:{$a}}.login .button-primary{background:{$a};border-color:{$a};color:{$text}}.login .button-primary:is(:hover,:focus){background:{$dark};border-color:{$dark};color:{$text}}";
		}
		if ( $l['image'] ) {
			$pic = self::link( $l['image'] );
			if ( $split ) {
				$side = 'left' === $l['layout'] ? 'right' : 'left';
				$css .= "@media(min-width:981px){body.login{padding-{$side}:50%}.snn-login-picture{display:block;position:absolute;top:0;bottom:0;{$side}:0;width:50%;background:{$pic} center/cover no-repeat}}";
			} else {
				// Text on a picture needs a ground of its own.
				$css .= "body.login{background:{$color} {$pic} center/cover no-repeat}.login #nav,.login #backtoblog,.snn-login-text,.login .language-switcher{background:rgba(255,255,255,.92);padding:8px 12px;box-sizing:border-box}.login :is(#nav,#backtoblog) a,.snn-login-text,.snn-login-text a{color:#1e1e1e}" . ( $b['logo'] || '' === $b['name'] ? '' : '.login h1 a{background:rgba(255,255,255,.92);color:#1e1e1e;padding:8px 12px}' );
			}
		}
		return $css;
	}

	/** The picture of the login page on its screen: shown to an administrator who is logged in, without logging out. */
	public static function preview( $user ) {
		if ( is_wp_error( $user ) || ! isset( $_GET['snn_login_preview'] ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return $user;
		}
		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			return $user;
		}
		// WordPress shows these two without a message on a page that was only opened.
		$empty = new WP_Error( 'empty_username', '' );
		$empty->add( 'empty_password', '' );
		return $empty;
	}
}

SNN_Design_Login::init();

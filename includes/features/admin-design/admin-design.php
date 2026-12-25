<?php
/**
 * SNN Settings → Admin Design: name, logo and colours, the admin menu, the top bar, the login page and the dashboard.
 * Everything is one option, snn_admin_design. What is not set stays exactly as WordPress makes it.
 *
 * menu.php       order, names, icons, sizes, who sees what
 * look.php       colours, footer, browser title, top bar, admin area by role
 * login.php      the login page (its protection is in ../login/)
 * dashboard.php  welcome, buttons, own content, boxes
 * admin.php      the screen and its route snn/v1/admin-design
 *
 * Emergency: wp-admin/?snn_design=off shows an administrator the plain admin area for one hour. Docs: docs/admin-design.md
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Admin_Design {

	const OPTION = 'snn_admin_design';
	/** WordPress's own menu: width, entry padding, text, icon, space left, submenu padding, space between groups. */
	const SIZE   = array( 'w' => 160, 'py' => 8, 'fs' => 14, 'is' => 20, 'px' => 8, 'sp' => 5, 'g' => 11 );
	const LIMITS = array( 'w' => array( 160, 320 ), 'py' => array( 0, 16 ), 'fs' => array( 12, 18 ), 'is' => array( 14, 26 ), 'px' => array( 4, 28 ), 'sp' => array( 0, 12 ), 'g' => array( 0, 30 ) );

	private static $cache = null;

	public static function defaults() {
		return array(
			'brand' => array( 'name' => '', 'logo' => '', 'in_menu' => false, 'menu' => '', 'active' => '', 'sub' => '', 'footer' => '', 'plain' => false ),
			'menu'  => array( 'size' => self::SIZE, 'icons_only' => false, 'subs' => 'active', 'titles' => false, 'counters' => true, 'tree' => array(), 'known' => array(), 'items' => array(), 'links' => array() ),
			'bar'   => array( 'hide' => array(), 'links' => array(), 'toggle' => false, 'mega' => false, 'no_bar' => array(), 'no_admin' => array() ),
			'login' => array( 'layout' => 'center', 'image' => '', 'color' => '', 'text' => '', 'link' => '', 'back' => false, 'lang' => false ),
			'dash'  => array( 'welcome' => '', 'buttons' => array(), 'title' => '', 'text' => '', 'text_roles' => array(), 'mode' => 'all', 'boxes' => array(), 'new' => true ),
		);
	}

	public static function get( $part = null ) {
		if ( null === self::$cache ) {
			$saved = get_option( self::OPTION );
			$all   = self::defaults();
			foreach ( is_array( $saved ) ? $saved : array() as $k => $v ) {
				if ( isset( $all[ $k ] ) && is_array( $v ) ) {
					$all[ $k ] = array_merge( $all[ $k ], $v );
				}
			}
			$all['menu']['size'] = array_merge( self::SIZE, (array) $all['menu']['size'] );
			self::$cache         = $all;
		}
		return $part ? self::$cache[ $part ] : self::$cache;
	}

	public static function save( array $in ) {
		update_option( self::OPTION, self::clean( $in ), true );
		self::$cache = null;
	}

	/** The name of the brand: the one set here, else the name of the website. */
	public static function name() {
		$name = self::get( 'brand' )['name'];
		return '' !== $name ? $name : get_bloginfo( 'name', 'display' );
	}

	/** Black or white, whichever is easier to read on this colour. */
	public static function on( $hex ) {
		$l = 0;
		foreach ( array( 1 => .2126, 3 => .7152, 5 => .0722 ) as $i => $w ) {
			$c  = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$l += $w * ( $c <= .03928 ? $c / 12.92 : pow( ( $c + .055 ) / 1.055, 2.4 ) );
		}
		return 1.05 / ( $l + .05 ) >= ( $l + .05 ) / .05 ? '#ffffff' : '#000000';
	}

	/** Darker by a part: .1 is ten percent. */
	public static function darker( $hex, $part ) {
		$out = '#';
		foreach ( array( 1, 3, 5 ) as $i ) {
			$out .= sprintf( '%02x', (int) round( hexdec( substr( $hex, $i, 2 ) ) * ( 1 - $part ) ) );
		}
		return $out;
	}

	/** The rescue: an administrator asked for the plain admin area (for himself, one hour). */
	public static function paused() {
		return is_user_logged_in() && current_user_can( 'manage_options' ) && (int) get_user_meta( get_current_user_id(), 'snn_design_off', true ) > time();
	}

	public static function rescue() {
		$to = $_GET['snn_design'] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification -- changes only what this administrator sees, for one hour.
		if ( in_array( $to, array( 'off', 'on' ), true ) && current_user_can( 'manage_options' ) ) {
			'off' === $to ? update_user_meta( get_current_user_id(), 'snn_design_off', time() + HOUR_IN_SECONDS ) : delete_user_meta( get_current_user_id(), 'snn_design_off' );
		}
	}

	/* ---------- cleaning ---------- */

	private static function color( $v ) {
		return is_string( $v ) && preg_match( '/^#[0-9a-f]{6}$/i', $v ) ? strtolower( $v ) : '';
	}

	/** An address: outside, on this website (/…), or in the admin area (edit.php…). */
	public static function url( $v ) {
		return esc_url_raw( trim( (string) $v ), array( 'http', 'https', 'mailto', 'tel' ) );
	}

	private static function roles( $v ) {
		return array_values( array_intersect( array_map( 'strval', (array) $v ), array_keys( wp_roles()->roles ) ) );
	}

	/** Keys of menu entries hold addresses such as edit.php?post_type=page: kept as they are, without markup. */
	private static function key( $v ) {
		return mb_substr( trim( wp_strip_all_tags( (string) $v ) ), 0, 300 );
	}

	private static function icon( $v ) {
		return preg_match( '/^[a-z0-9-]{1,60}$/', (string) $v ) ? (string) $v : '';
	}

	public static function clean( array $in ) {
		$d    = self::defaults();
		$get  = fn( $part, $k ) => $in[ $part ][ $k ] ?? $d[ $part ][ $k ];
		$line = fn( $v, $n = 200 ) => mb_substr( sanitize_text_field( (string) $v ), 0, $n );
		$html = fn( $v ) => current_user_can( 'unfiltered_html' ) ? (string) $v : wp_kses_post( (string) $v );
		$out  = $d;

		$out['brand'] = array(
			'name'    => $line( $get( 'brand', 'name' ), 80 ),
			'logo'    => esc_url_raw( (string) $get( 'brand', 'logo' ), array( 'http', 'https' ) ),
			'in_menu' => ! empty( $in['brand']['in_menu'] ),
			'menu'    => self::color( $get( 'brand', 'menu' ) ),
			'active'  => self::color( $get( 'brand', 'active' ) ),
			'sub'     => self::color( $get( 'brand', 'sub' ) ),
			'footer'  => wp_kses( (string) $get( 'brand', 'footer' ), array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'strong' => array(), 'em' => array(), 'br' => array() ) ),
			'plain'   => ! empty( $in['brand']['plain'] ),
		);

		$m = &$out['menu'];
		foreach ( self::LIMITS as $k => list( $min, $max ) ) {
			$v = $in['menu']['size'][ $k ] ?? self::SIZE[ $k ];
			$m['size'][ $k ] = is_numeric( $v ) ? round( min( $max, max( $min, (float) $v ) ), 1 ) : self::SIZE[ $k ];
		}
		$m['icons_only'] = ! empty( $in['menu']['icons_only'] );
		$m['subs']       = in_array( $get( 'menu', 'subs' ), array( 'active', 'all', 'none' ), true ) ? $get( 'menu', 'subs' ) : 'active';
		$m['titles']     = ! empty( $in['menu']['titles'] );
		$m['counters']   = ! isset( $in['menu']['counters'] ) || ! empty( $in['menu']['counters'] );
		$m['known']      = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'key' ), (array) $get( 'menu', 'known' ) ) ) ) );
		foreach ( (array) $get( 'menu', 'links' ) as $l ) {
			$id = 'link-' . preg_replace( '/[^a-z0-9]/', '', substr( (string) ( $l['id'] ?? '' ), 5 ) );
			if ( strlen( $id ) > 5 && '' !== $line( $l['name'] ?? '' ) ) {
				$m['links'][ $id ] = array( 'id' => $id, 'name' => $line( $l['name'], 80 ), 'url' => self::url( $l['url'] ?? '' ), 'icon' => self::icon( $l['icon'] ?? '' ), 'blank' => ! empty( $l['blank'] ) );
			}
		}
		$m['links'] = array_values( $m['links'] );
		foreach ( (array) $get( 'menu', 'tree' ) as $e ) {
			$k = self::key( $e['k'] ?? '' );
			if ( '' === $k ) {
				continue;
			}
			$m['tree'][] = ! empty( $e['div'] ) ? array( 'k' => $k, 'div' => 1, 't' => $line( $e['t'] ?? '', 60 ) ) : array( 'k' => $k, 's' => array_values( array_filter( array_map( array( __CLASS__, 'key' ), (array) ( $e['s'] ?? array() ) ) ) ) );
		}
		foreach ( (array) $get( 'menu', 'items' ) as $k => $e ) {
			$k    = self::key( $k );
			$item = array_filter( array( 'name' => $line( $e['name'] ?? '', 80 ), 'icon' => self::icon( $e['icon'] ?? '' ) ) );
			foreach ( (array) ( $e['hide'] ?? array() ) as $role => $how ) {
				// The administrator can tidy up his menu, but never lose this screen or be refused a page.
				if ( ! wp_roles()->is_role( $role ) || ( 'administrator' === $role && in_array( $k, array( 'snn-settings', 'snn-settings>snn-admin-design' ), true ) ) ) {
					continue;
				}
				$item['hide'][ $role ] = 'block' === $how && 'administrator' !== $role && 'index.php' !== $k ? 'block' : 'hide';
			}
			if ( '' !== $k && $item ) {
				$m['items'][ $k ] = $item;
			}
		}
		unset( $m );

		$out['bar']['hide'] = array_values( array_diff( array_unique( array_filter( array_map( fn( $v ) => preg_replace( '/[^\w-]/', '', (string) $v ), (array) $get( 'bar', 'hide' ) ) ) ), array( 'my-account', 'menu-toggle', 'top-secondary', 'root-default' ) ) );
		foreach ( (array) $get( 'bar', 'links' ) as $l ) {
			if ( '' !== $line( $l['name'] ?? '' ) ) {
				$out['bar']['links'][] = array( 'name' => $line( $l['name'], 60 ), 'url' => self::url( $l['url'] ?? '' ) );
			}
		}
		$out['bar']['toggle']   = ! empty( $in['bar']['toggle'] );
		$out['bar']['mega']     = ! empty( $in['bar']['mega'] );
		$out['bar']['no_bar']   = self::roles( $get( 'bar', 'no_bar' ) );
		$out['bar']['no_admin'] = array_values( array_diff( self::roles( $get( 'bar', 'no_admin' ) ), array( 'administrator' ) ) );

		$out['login'] = array(
			'layout' => in_array( $get( 'login', 'layout' ), array( 'center', 'left', 'right' ), true ) ? $get( 'login', 'layout' ) : 'center',
			'image'  => esc_url_raw( (string) $get( 'login', 'image' ), array( 'http', 'https' ) ),
			'color'  => self::color( $get( 'login', 'color' ) ),
			'text'   => wp_kses_post( (string) $get( 'login', 'text' ) ),
			'link'   => self::url( $get( 'login', 'link' ) ),
			'back'   => ! empty( $in['login']['back'] ),
			'lang'   => ! empty( $in['login']['lang'] ),
		);

		$out['dash']['welcome'] = $line( $get( 'dash', 'welcome' ) );
		foreach ( (array) $get( 'dash', 'buttons' ) as $b ) {
			if ( '' !== $line( $b['name'] ?? '' ) ) {
				$out['dash']['buttons'][] = array( 'name' => $line( $b['name'], 60 ), 'icon' => self::icon( $b['icon'] ?? '' ), 'to' => self::key( $b['to'] ?? '' ), 'url' => self::url( $b['url'] ?? '' ) );
			}
		}
		$out['dash']['title']      = $line( $get( 'dash', 'title' ), 100 );
		$out['dash']['text']       = $html( $get( 'dash', 'text' ) );
		$out['dash']['text_roles'] = self::roles( $get( 'dash', 'text_roles' ) );
		$out['dash']['mode']       = in_array( $get( 'dash', 'mode' ), array( 'all', 'none', 'own' ), true ) ? $get( 'dash', 'mode' ) : 'all';
		$out['dash']['new']        = ! isset( $in['dash']['new'] ) || ! empty( $in['dash']['new'] );
		foreach ( (array) $get( 'dash', 'boxes' ) as $id => $who ) {
			$id = preg_replace( '/[^\w:.-]/', '', (string) $id );
			if ( '' !== $id ) {
				$out['dash']['boxes'][ $id ] = is_array( $who ) ? self::roles( $who ) : ( 'none' === $who ? 'none' : 'all' );
			}
		}
		return $out;
	}

	/* ---------- the older settings, taken over once ---------- */

	public static function take_over() {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		$old   = array_filter( (array) get_option( 'snn_other_settings', array() ) );
		$logo  = (array) get_option( 'snn_settings', array() );
		$image = (string) get_option( 'ls_login_background_image_url', '' );
		$text  = (string) ( $old['dashboard_custom_metabox_content'] ?? '' );
		$new   = self::defaults();

		$new['brand']['logo'] = (string) ( $logo['login_logo_url'] ?? '' );
		$new['login']         = array( 'image' => $image, 'layout' => $image ? 'left' : 'center', 'text' => (string) get_option( 'ls_login_custom_text', '' ), 'link' => (string) ( $logo['custom_logo_url'] ?? '' ) ) + $new['login'];
		$new['bar']           = array( 'toggle' => ! empty( $old['enable_admin_bar_toggle'] ), 'mega' => ! empty( $old['enable_admin_mega_menu'] ), 'no_bar' => (array) ( $old['disable_admin_bar_roles'] ?? array() ), 'no_admin' => (array) ( $old['disable_dashboard_roles'] ?? array() ) ) + $new['bar'];
		$new['dash']          = array( 'title' => $text ? __( 'Welcome', 'snn' ) : '', 'text' => $text ) + $new['dash'];
		if ( ! empty( $old['disable_dashboard_widgets'] ) ) {
			$new['dash']['mode']  = 'own';
			$new['dash']['boxes'] = array_fill_keys( array( 'welcome_panel', 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_site_health' ), 'none' );
		}
		add_option( self::OPTION, $new, '', true );
		self::$cache = null;
	}
}

add_action( 'init', array( 'SNN_Admin_Design', 'take_over' ), 5 );
add_action( 'admin_init', array( 'SNN_Admin_Design', 'rescue' ), 1 );

foreach ( array( 'menu', 'look', 'login', 'dashboard', 'admin' ) as $snn_file ) {
	require_once __DIR__ . '/' . $snn_file . '.php';
}
unset( $snn_file );

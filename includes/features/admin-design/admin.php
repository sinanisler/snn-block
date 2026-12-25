<?php
/**
 * SNN Settings → Admin Design: the screen (assets/admin.js) and its route snn/v1/admin-design.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_Admin {

	const PAGE = 'snn-admin-design';

	public static function init() {
		add_action( 'admin_menu', function () {
			// Second in the menu, right after the start page.
			add_submenu_page( 'snn-settings', __( 'Admin Design', 'snn' ), __( 'Admin Design', 'snn' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ), 1 );
		}, 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'old_address' ), 1 );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/admin-design', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
	}

	/** The former page of the login settings leads to the new tab. */
	public static function old_address() {
		if ( 'snn-login-settings' === ( $_GET['page'] ?? '' ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '#login' ) );
			exit;
		}
	}

	public static function assets() {
		if ( self::PAGE !== ( $_GET['page'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$url = SNN_URL . 'includes/features/admin-design/assets/';
		wp_enqueue_media();
		wp_enqueue_editor();
		wp_enqueue_style( 'snn-admin-design', $url . 'admin.css', array( 'dashicons' ), (string) filemtime( __DIR__ . '/assets/admin.css' ) );
		wp_enqueue_script( 'snn-admin-design', $url . 'admin.js', array( 'jquery', 'wp-i18n', 'wp-api-fetch' ), (string) filemtime( __DIR__ . '/assets/admin.js' ), true );
		wp_set_script_translations( 'snn-admin-design', 'snn', SNN_PATH . 'languages' );
	}

	public static function page() {
		echo '<div class="wrap" id="snn-ad"><h1>' . esc_html__( 'Admin Design', 'snn' ) . '</h1><hr class="wp-header-end"><div id="snn-ad-app"><p>' . esc_html__( 'Loading…', 'snn' ) . '</p></div></div>';
		// Here the menu and the top bar are complete.
		wp_add_inline_script( 'snn-admin-design', 'window.snnDesign = ' . wp_json_encode( self::state(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/** Who sees an entry before anything is hidden: the roles that have the right for it. */
	private static function roles_for( $cap, array $people ) {
		return array_keys( array_filter( $people, fn( $u ) => $u->has_cap( $cap ) ) );
	}

	private static function state() {
		$roles  = array();
		$people = array();
		foreach ( wp_roles()->roles as $key => $r ) {
			$u          = new WP_User();
			$u->roles   = array( $key );
			$u->caps    = array( $key => true );
			$u->allcaps = array_filter( $r['capabilities'] ) + array( $key => true );
			if ( $u->has_cap( 'read' ) ) {
				$roles[ $key ]  = translate_user_role( $r['name'] );
				$people[ $key ] = $u;
			}
		}
		$entries = array();
		foreach ( SNN_Design_Menu::$all as $k => $e ) {
			if ( isset( $e['div'] ) ) {
				$entries[ $k ] = array( 'div' => 1 );
				continue;
			}
			if ( isset( $e['quiet'] ) ) {
				continue;
			}
			$raw           = $e['raw'];
			list( $n, $c ) = SNN_Design_Menu::split( $raw[0] );
			$icon          = (string) ( $raw[6] ?? '' );
			$entries[ $k ] = array( 'n' => html_entity_decode( $n, ENT_QUOTES ), 'c' => preg_match( '/\d[\d.,]*/', wp_strip_all_tags( str_replace( '<', ' <', $c ) ), $num ) ? $num[0] : '', 'r' => self::roles_for( $e['cap'], $people ), 'u' => $e['url'] );
			if ( ! isset( $e['from'] ) ) {
				$entries[ $k ]['id'] = preg_replace( '|[^a-zA-Z0-9_:.]|', '-', (string) ( $raw[5] ?? '' ) );
				$entries[ $k ]['i']  = str_starts_with( $icon, 'dashicons-' ) ? substr( $icon, 10 ) : ( str_starts_with( $icon, 'data:image/' ) || preg_match( '#^https?://#', $icon ) ? $icon : 'admin-generic' );
			}
		}
		$first = SNN_Design_Menu::$first;
		// People without the right to see users have Profile as an entry of its own. The administrator's menu does not show it.
		if ( isset( $first['users.php'] ) && ! isset( $entries['profile.php'] ) ) {
			$entries['profile.php'] = array( 'n' => __( 'Profile' ), 'c' => '', 'r' => array_values( array_diff( array_keys( $people ), self::roles_for( 'list_users', $people ) ) ), 'u' => 'profile.php', 'i' => 'admin-users' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
			$at                     = (int) array_search( 'users.php', array_keys( $first ), true ) + 1;
			$first                  = array_slice( $first, 0, $at, true ) + array( 'profile.php' => array() ) + array_slice( $first, $at, null, true );
		}
		$tree  = array_values( SNN_Design_Menu::tree() );
		$saved = SNN_Admin_Design::get();
		if ( ! in_array( 'profile.php', array_merge( array_column( $tree, 'k' ), ...array_column( $tree, 's' ) ), true ) && isset( $entries['profile.php'] ) ) {
			$at = array_search( 'users.php', array_column( $tree, 'k' ), true );
			array_splice( $tree, false === $at ? count( $tree ) : $at + 1, 0, array( array( 'k' => 'profile.php', 's' => array() ) ) );
		}
		return array(
			'settings' => $saved,
			'title'    => (string) get_option( 'snn_menu_title', __( 'SNN Settings', 'snn' ) ),
			'standard' => SNN_Admin_Design::defaults(),
			'limits'   => SNN_Admin_Design::LIMITS,
			'entries'  => $entries,
			'first'    => array_map( fn( $k ) => isset( $entries[ $k ]['div'] ) ? array( 'k' => $k, 'div' => 1, 't' => '' ) : array( 'k' => $k, 's' => $first[ $k ] ), array_keys( $first ) ),
			'tree'     => $tree,
			'new'      => $saved['menu']['known'] ? array_values( array_diff( array_keys( array_filter( $entries, fn( $e ) => empty( $e['div'] ) ) ), $saved['menu']['known'] ) ) : array(),
			'bar'      => self::bar_nodes(),
			'boxes'    => SNN_Design_Dashboard::known(),
			'roles'    => $roles,
			'site'     => get_bloginfo( 'name' ),
			'me'       => wp_get_current_user()->first_name ? wp_get_current_user()->first_name : wp_get_current_user()->display_name,
			'icons'    => self::icons(),
			'login'    => add_query_arg( 'snn_login_preview', '1', wp_login_url() ),
			'dash'     => admin_url( 'index.php' ),
			'admin'    => admin_url(),
			'home'     => home_url( '/' ),
			'security' => snn_feature_enabled( 'snn-security' ) ? admin_url( 'admin.php?page=snn-security' ) : '',
			'paused'   => SNN_Admin_Design::paused(),
			'rescue'   => admin_url( '?snn_design=off' ),
		);
	}

	/** Entries of the top bar that are hidden now are not in the bar any more: they keep their place in the list. */
	private static function bar_nodes() {
		$names = array( 'wp-logo' => __( 'WordPress logo', 'snn' ), 'site-name' => __( 'Name of the website', 'snn' ), 'comments' => __( 'Comments', 'snn' ), 'new-content' => __( 'New', 'snn' ), 'updates' => __( 'Updates', 'snn' ), 'command-palette' => __( 'Search', 'snn' ) );
		$names += SNN_Design_Look::$bar;
		foreach ( SNN_Admin_Design::get( 'bar' )['hide'] as $id ) {
			$names += array( $id => $id );
		}
		return $names;
	}

	/** Every icon WordPress brings, read from its own style sheet. */
	private static function icons() {
		preg_match_all( '/\.dashicons-([a-z0-9-]+)::?before/', (string) file_get_contents( ABSPATH . WPINC . '/css/dashicons.css' ), $m ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- a file of WordPress.
		return array_values( array_diff( array_unique( $m[1] ), array( 'before' ) ) );
	}

	public static function route( WP_REST_Request $r ) {
		// Sent as one text: a long menu never meets a limit of the server.
		$in = json_decode( (string) $r['settings'], true );
		switch ( (string) $r['do'] ) {
			case 'save':
				if ( ! is_array( $in ) ) {
					return new WP_Error( 'snn_design', __( 'Nothing arrived. Please try again.', 'snn' ), array( 'status' => 400 ) );
				}
				SNN_Admin_Design::save( $in );
				$title = sanitize_text_field( (string) $r['title'] );
				'' === $title ? delete_option( 'snn_menu_title' ) : ( get_option( 'snn_menu_title', __( 'SNN Settings', 'snn' ) ) !== $title && update_option( 'snn_menu_title', $title ) );
				return array( 'settings' => SNN_Admin_Design::get() );
			case 'login':
				$all = SNN_Admin_Design::clean( is_array( $in ) ? $in : array() );
				return array( 'css' => SNN_Design_Login::css( $all ), 'text' => wp_kses_post( wpautop( $all['login']['text'] ) ), 'name' => '' !== $all['brand']['name'] ? $all['brand']['name'] : get_bloginfo( 'name', 'display' ) );
			case 'boxes':
				return array( 'boxes' => SNN_Design_Dashboard::known() );
		}
		return new WP_Error( 'snn_design', 'Unknown.', array( 'status' => 400 ) );
	}
}

SNN_Design_Admin::init();

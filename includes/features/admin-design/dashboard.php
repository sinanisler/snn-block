<?php
/**
 * The dashboard: a welcome with large buttons, own content (rich text, shortcodes), and which boxes are there, all at once
 * or one by one and by role.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_Dashboard {

	/** All boxes seen so far: id => name. Plugins add theirs only on the dashboard itself. */
	const SEEN = 'snn_dashboard_boxes';

	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'boxes' ), 99999 );
		add_action( 'all_admin_notices', array( __CLASS__, 'welcome' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'frame' ), 0 );
	}

	/** The boxes of WordPress itself, for a website whose dashboard was not opened yet. */
	public static function known() {
		return array_merge(
			array(
				'welcome_panel'         => __( 'Welcome to WordPress', 'snn' ),
				'dashboard_right_now'   => __( 'At a Glance' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- the words of WordPress.
				'dashboard_activity'    => __( 'Activity' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
				'dashboard_quick_press' => __( 'Quick Draft' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
				'dashboard_primary'     => __( 'WordPress Events and News' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
				'dashboard_site_health' => __( 'Site Health Status' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
			),
			(array) get_option( self::SEEN, array() )
		);
	}

	/** Whether somebody sees a box. */
	public static function shows( $id ) {
		$d = SNN_Admin_Design::get( 'dash' );
		if ( 'all' === $d['mode'] ) {
			return true;
		}
		if ( 'none' === $d['mode'] ) {
			return false;
		}
		$who = $d['boxes'][ $id ] ?? ( $d['new'] || isset( self::core()[ $id ] ) ? 'all' : 'none' );
		return is_array( $who ) ? (bool) array_intersect( $who, (array) wp_get_current_user()->roles ) : 'all' === $who;
	}

	private static function core() {
		return array_flip( array( 'welcome_panel', 'dashboard_right_now', 'dashboard_activity', 'dashboard_quick_press', 'dashboard_primary', 'dashboard_site_health' ) );
	}

	public static function boxes() {
		global $wp_meta_boxes;
		$screen = get_current_screen();
		$all    = $screen ? ( $wp_meta_boxes[ $screen->id ] ?? array() ) : array();
		$seen   = array();
		foreach ( $all as $context => $levels ) {
			foreach ( $levels as $level => $list ) {
				foreach ( (array) $list as $id => $box ) {
					if ( ! $box ) {
						continue;
					}
					$seen[ $id ] = SNN_Design_Menu::split( $box['title'] ?? $id )[0];
					if ( ! self::shows( $id ) ) {
						remove_meta_box( $id, $screen, $context );
					}
				}
			}
		}
		if ( ! self::shows( 'welcome_panel' ) ) {
			remove_action( 'welcome_panel', 'wp_welcome_panel' );
		}
		// Browser and PHP warnings only appear now and then: they are remembered like every other box.
		$old = (array) get_option( self::SEEN, array() );
		if ( current_user_can( 'manage_options' ) && array_diff_assoc( $seen, $old ) ) {
			update_option( self::SEEN, array_merge( $old, array_filter( $seen, fn( $t ) => '' !== $t ) ), false );
		}
	}

	private static function fill( $text ) {
		$u = wp_get_current_user();
		return str_replace( array( '{first_name}', '{homepage_url}' ), array( esc_html( $u->first_name ? $u->first_name : $u->display_name ), esc_url( home_url( '/' ) ) ), $text );
	}

	/** Above the boxes: welcome, buttons, own content. */
	public static function welcome() {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id ) {
			return;
		}
		$d       = SNN_Admin_Design::get( 'dash' );
		$buttons = '';
		foreach ( $d['buttons'] as $b ) {
			$url = $b['url'];
			if ( '' !== $b['to'] ) {
				// A button to an entry of the menu is only there for people who may open it.
				$e   = SNN_Design_Menu::$all[ $b['to'] ] ?? null;
				$url = $e && current_user_can( $e['cap'] ) && '' === SNN_Design_Menu::hidden( $b['to'] ) ? $e['url'] : '';
			}
			if ( '' !== $url ) {
				$buttons .= '<a class="snn-dash-button" href="' . esc_url( $url ) . '">' . ( $b['icon'] ? '<span class="dashicons dashicons-' . esc_attr( $b['icon'] ) . '" aria-hidden="true"></span>' : '' ) . esc_html( $b['name'] ) . '</a>';
			}
		}
		$text = self::may_read();
		if ( '' === $d['welcome'] && '' === $buttons && ! $text ) {
			return;
		}
		$on = SNN_Admin_Design::get( 'brand' )['active'] ? SNN_Admin_Design::on( SNN_Admin_Design::get( 'brand' )['active'] ) : '#ffffff';
		echo '<style>.snn-dash{margin:22px 20px 4px 2px;clear:both}.snn-dash h2{font-size:23px;font-weight:400;line-height:1.3;margin:0 0 14px}.snn-dash-buttons{display:flex;flex-wrap:wrap;gap:10px}#wpbody-content .snn-dash-button{display:inline-flex;align-items:center;gap:8px;background:var(--wp-admin-theme-color,#3858e9);color:' . esc_attr( $on ) . '!important;padding:10px 16px;font-size:14px;line-height:1.4;text-decoration:none}#wpbody-content .snn-dash-button:hover{background:var(--wp-admin-theme-color-darker-10,#2145e6)}.snn-dash-button:focus-visible{outline:2px solid var(--wp-admin-theme-color,#3858e9);outline-offset:2px}.snn-dash-text{background:#fff;border:1px solid #dcdcde;padding:18px 20px;margin-top:16px;font-size:14px;line-height:1.6;overflow-wrap:anywhere}.snn-dash-text h3{margin-top:0}.snn-dash-text img{max-width:100%;height:auto}.snn-dash-text>:last-child{margin-bottom:0}@media(max-width:782px){.snn-dash{margin-right:12px}}</style><div class="snn-dash">';
		if ( '' !== $d['welcome'] ) {
			echo '<h2>' . self::fill( esc_html( $d['welcome'] ) ) . '</h2>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped here and in fill().
		}
		echo $buttons ? '<div class="snn-dash-buttons">' . $buttons . '</div>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		if ( $text ) {
			echo '<div class="snn-dash-text">' . ( '' !== $d['title'] ? '<h3>' . esc_html( $d['title'] ) . '</h3>' : '' );
			self::content( self::fill( $d['text'] ) );
			echo '</div>';
		}
		echo '</div>';
	}

	private static function may_read() {
		$d = SNN_Admin_Design::get( 'dash' );
		return '' !== trim( $d['text'] ) && ( ! $d['text_roles'] || array_intersect( $d['text_roles'], (array) wp_get_current_user()->roles ) );
	}

	private static function html( $text ) {
		return str_contains( $text, '<!-- wp:' ) ? do_blocks( $text ) : wpautop( $text );
	}

	/**
	 * Shortcodes may need the styles and scripts of the website. They are drawn by a small page of the website in a frame: so
	 * the website does not change the look of the admin area, and the other way round.
	 */
	private static function content( $text ) {
		$text = self::html( $text );
		if ( '' === self::first_shortcode( $text ) ) {
			echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- cleaned when an administrator saved it.
			return;
		}
		echo '<iframe class="snn-dash-frame" title="' . esc_attr__( 'Own content', 'snn' ) . '" src="' . esc_url( home_url( '/?snn_dashboard_content=1' ) ) . '" style="display:block;width:100%;border:0;height:200px"></iframe>'
			. '<script>(function(f){function fit(){var d=f.contentDocument,p=d&&d.getElementById("snn-dash-page");if(p)f.style.height=Math.ceil(p.getBoundingClientRect().height)+4+"px"}f.addEventListener("load",function(){fit();var p=f.contentDocument.getElementById("snn-dash-page");if(p&&window.ResizeObserver)new ResizeObserver(fit).observe(p)})})(document.querySelector(".snn-dash-frame"))</script>';
	}

	/** That page. Only for logged-in people who see the content on their dashboard. */
	public static function frame() {
		if ( ! isset( $_GET['snn_dashboard_content'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! is_user_logged_in() || ! self::may_read() ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		nocache_headers();
		add_filter( 'show_admin_bar', '__return_false', 9999 );
		status_header( 200 );
		$text = do_shortcode( shortcode_unautop( self::html( self::fill( SNN_Admin_Design::get( 'dash' )['text'] ) ) ) );
		echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><base target="_top">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_head();
		echo '<style>html,body{margin:0!important;padding:0!important;min-height:0!important;height:auto!important;background:transparent!important}#snn-dash-page{display:flow-root}.snn-cookie-banner,.snn-cookie-overlay,#snn-cookie-banner{display:none!important}</style></head><body><div id="snn-dash-page">' . $text . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- cleaned when an administrator saved it.
		wp_footer();
		echo '</body></html>';
		exit;
	}

	private static function first_shortcode( $text ) {
		return preg_match_all( '/\[([\w-]+)/', $text, $m ) ? (string) current( array_filter( $m[1], 'shortcode_exists' ) ) : '';
	}
}

SNN_Design_Dashboard::init();

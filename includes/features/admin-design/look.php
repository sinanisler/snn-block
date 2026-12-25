<?php
/**
 * Colours, logo above the menu, footer and browser title of the admin area; the top bar; the admin area by role.
 * The top bar is the same on the website. Colours are never needed: without one, WordPress keeps its own.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_Look {

	/** The entries of the top bar as WordPress and the plugins made them, for the screen: id => name. */
	public static $bar = array();

	public static function init() {
		add_action( 'admin_head', array( __CLASS__, 'css' ), 98 );
		add_action( 'adminmenu', array( __CLASS__, 'logo' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer' ), 99 );
		add_filter( 'update_footer', fn( $v ) => self::plain() ? '' : $v, 99 );
		add_filter( 'admin_title', array( __CLASS__, 'title' ), 99 );
		add_filter( 'login_title', array( __CLASS__, 'title' ), 99 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar_links' ), 90 );
		add_action( 'wp_before_admin_bar_render', array( __CLASS__, 'bar' ), 9999 );
		add_action( 'after_setup_theme', array( __CLASS__, 'no_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'no_admin' ) );
		require_once __DIR__ . '/bar-tools.php';
	}

	private static function plain() {
		return SNN_Admin_Design::get( 'brand' )['plain'];
	}

	public static function title( $title ) {
		return self::plain() ? preg_replace( '/\s*(?:&#8212;|&mdash;|—)\s*WordPress\s*$/u', '', $title ) : $title;
	}

	public static function footer( $text ) {
		$b = SNN_Admin_Design::get( 'brand' );
		return '' !== $b['footer'] ? $b['footer'] : ( $b['plain'] ? '' : $text );
	}

	/** The name or logo above the menu: drawn after the list and shown first. */
	public static function logo() {
		$b = SNN_Admin_Design::get( 'brand' );
		if ( ! $b['in_menu'] || SNN_Admin_Design::paused() ) {
			return;
		}
		$name = SNN_Admin_Design::name();
		echo '<li id="snn-menu-brand"><a href="' . esc_url( admin_url() ) . '">' . ( $b['logo'] ? '<img src="' . esc_url( $b['logo'] ) . '" alt="' . esc_attr( $name ) . '">' : esc_html( $name ) ) . '</a></li>';
	}

	public static function css() {
		$b   = SNN_Admin_Design::get( 'brand' );
		$css = '';
		if ( SNN_Admin_Design::paused() ) {
			return;
		}
		if ( $b['in_menu'] ) {
			$px   = SNN_Admin_Design::get( 'menu' )['size']['px'] + 2;
			$css .= "#adminmenu{display:flex;flex-direction:column}#adminmenu>li{flex:none}#adminmenu #snn-menu-brand{order:-1;margin:0 0 12px}#adminmenu #snn-menu-brand a{display:block;padding:0 {$px}px;font-size:16px;font-weight:600;line-height:1.35;overflow-wrap:anywhere;color:var(--snn-menu-on,#fff)}#snn-menu-brand img{display:block;max-width:100%;max-height:60px}.folded #snn-menu-brand{display:none}@media(max-width:960px){.auto-fold #snn-menu-brand{display:none}}";
		}
		if ( $b['menu'] ) {
			$on   = SNN_Admin_Design::on( $b['menu'] );
			$sub  = $b['sub'] ? $b['sub'] : SNN_Admin_Design::darker( $b['menu'], .25 );
			$css .= self::bar_css( $b['menu'], $on )
				. "body{--snn-menu-on:{$on}}#adminmenu,#adminmenuback,#adminmenuwrap{background:{$b['menu']}}#adminmenu a,#adminmenu div.wp-menu-image:before,#collapse-button,#collapse-button:hover{color:{$on}}"
				. "#adminmenu li.menu-top:hover,#adminmenu li.opensub>a.menu-top,#adminmenu li>a.menu-top:focus{background:color-mix(in srgb,{$on} 14%,{$b['menu']});color:{$on}}#adminmenu li.menu-top:hover div.wp-menu-image:before,#adminmenu li.opensub>a.menu-top div.wp-menu-image:before{color:{$on}}";
			$css .= self::sub_css( $sub );
		} elseif ( $b['sub'] ) {
			$css .= self::sub_css( $b['sub'] );
		}
		if ( $b['active'] ) {
			$a    = $b['active'];
			$on   = SNN_Admin_Design::on( $a );
			$rgb  = implode( ', ', array_map( fn( $i ) => hexdec( substr( $a, $i, 2 ) ), array( 1, 3, 5 ) ) );
			$dark = SNN_Admin_Design::darker( $a, .12 );
			$deep = SNN_Admin_Design::darker( $a, .24 );
			$css .= "#adminmenu li.current a.menu-top,#adminmenu li.wp-has-current-submenu a.wp-has-current-submenu,#adminmenu li.wp-has-current-submenu .wp-submenu .wp-submenu-head,.folded #adminmenu li.current.menu-top{background:{$a};color:{$on}}#adminmenu li.current a.menu-top div.wp-menu-image:before,#adminmenu li a.wp-has-current-submenu div.wp-menu-image:before,#adminmenu li.current:hover div.wp-menu-image:before,#adminmenu li.wp-has-current-submenu:hover div.wp-menu-image:before{color:{$on}}#adminmenu .awaiting-mod,#adminmenu .menu-counter,#adminmenu .update-plugins{background:{$a};color:{$on}}"
				// The variables of the classic screens, of the components, and the design tokens since WordPress 7.1 (block editor).
				. "html:root,html body,html .admin-color-modern{--wp-admin-theme-color:{$a};--wp-admin-theme-color--rgb:{$rgb};--wp-admin-theme-color-darker-10:{$dark};--wp-admin-theme-color-darker-20:{$deep};--wp-components-color-accent:{$a};--wp-components-color-accent-darker-10:{$dark};--wp-components-color-accent-darker-20:{$deep};--wp-components-color-accent-inverted:{$on};--wpds-color-background-interactive-brand-strong:{$a};--wpds-color-background-interactive-brand-strong-active:{$dark};--wpds-color-foreground-interactive-brand-strong:{$on};--wpds-color-foreground-interactive-brand-strong-active:{$on};--wpds-color-background-thumb-brand:{$a};--wpds-color-background-thumb-brand-active:{$a}}"
				// The editors write WordPress's own colours into style attributes of their frames.
				. "[style*='--wpds-color']{--wp-admin-theme-color:{$a}!important;--wp-admin-theme-color--rgb:{$rgb}!important;--wp-admin-theme-color-darker-10:{$dark}!important;--wp-admin-theme-color-darker-20:{$deep}!important;--wp-components-color-accent:{$a}!important;--wp-components-color-accent-darker-10:{$dark}!important;--wp-components-color-accent-darker-20:{$deep}!important;--wp-components-color-accent-inverted:{$on}!important;--wpds-color-background-interactive-brand-strong:{$a}!important;--wpds-color-background-interactive-brand-strong-active:{$dark}!important;--wpds-color-foreground-interactive-brand-strong:{$on}!important;--wpds-color-foreground-interactive-brand-strong-active:{$on}!important}"
				. ".wp-core-ui .button-primary{background:{$a};border-color:{$a};color:{$on}}.wp-core-ui .button-primary:is(:hover,:focus){background:{$dark};border-color:{$dark};color:{$on}}.wp-core-ui .button-primary:is(:disabled,.disabled,[disabled]){opacity:.6;color:{$on}!important;background:{$a}!important;border-color:{$a}!important}";
			if ( '#ffffff' === $on ) {
				// Links and outlined buttons stand on white: only a colour that can be read there. As weak as WordPress's own rule,
				// so boxes with their own colours keep them.
				$css .= "a,.wp-core-ui .button-link{color:{$a}}a:is(:hover,:active,:focus){color:{$deep}}.wp-core-ui .button:not(.button-primary):not(.button-link):not(.button-link-delete),.wrap .page-title-action{color:{$a};border-color:{$a}}";
			}
		}
		echo $css ? '<style id="snn-design-look">' . $css . "</style>\n" : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- checked colours and numbers.
	}

	private static function sub_css( $c ) {
		$on = SNN_Admin_Design::on( $c );
		return "#adminmenu .wp-submenu,#adminmenu .wp-has-current-submenu .wp-submenu{background:{$c}}#adminmenu .wp-submenu a,#adminmenu .wp-submenu li.current a{color:{$on}}#adminmenu .wp-submenu a:is(:hover,:focus){color:{$on};text-decoration:underline}#adminmenu li.wp-has-submenu.wp-not-current-submenu:hover:after,#adminmenu li.wp-has-submenu.wp-not-current-submenu:focus-within:after{border-right-color:{$c}}";
	}

	private static function bar_css( $c, $on ) {
		$hover = "color-mix(in srgb,{$on} 14%,{$c})";
		return "#wpadminbar{background:{$c};color:{$on}}#wpadminbar :is(.ab-item,a.ab-item,.ab-label,.ab-icon:before,.ab-item:before,.ab-item:after,#adminbarsearch:before),#wpadminbar>#wp-toolbar span{color:{$on}}#wpadminbar .ab-top-menu>li:is(:hover,.hover)>.ab-item,#wpadminbar .ab-top-menu>li>.ab-item:focus,#wpadminbar .menupop .ab-sub-wrapper,#wpadminbar .quicklinks .menupop ul.ab-sub-secondary{background:{$hover};color:{$on}}";
	}

	/* ---------- the top bar ---------- */

	public static function bar_links( $bar ) {
		foreach ( SNN_Admin_Design::paused() ? array() : SNN_Admin_Design::get( 'bar' )['links'] as $i => $l ) {
			$bar->add_node( array( 'id' => 'snn-own-' . $i, 'title' => esc_html( $l['name'] ), 'href' => $l['url'] ) );
		}
	}

	public static function bar() {
		global $wp_admin_bar;
		if ( ! $wp_admin_bar instanceof WP_Admin_Bar ) {
			return;
		}
		foreach ( (array) $wp_admin_bar->get_nodes() as $id => $n ) {
			if ( $n->group || ! in_array( $n->parent, array( false, '', 'root-default', 'top-secondary' ), true ) || in_array( $id, array( 'menu-toggle', 'my-account', 'top-secondary' ), true ) || str_starts_with( $id, 'snn-own-' ) ) {
				continue;
			}
			$text              = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $n->title ) ) );
			self::$bar[ $id ] = '' !== $text ? $text : ( '' !== (string) ( $n->meta['title'] ?? '' ) ? (string) $n->meta['title'] : $id );
		}
		if ( ! SNN_Admin_Design::paused() ) {
			foreach ( SNN_Admin_Design::get( 'bar' )['hide'] as $id ) {
				$wp_admin_bar->remove_node( $id );
			}
		}
		if ( ! is_admin() && SNN_Admin_Design::get( 'brand' )['menu'] ) {
			echo '<style>' . self::bar_css( SNN_Admin_Design::get( 'brand' )['menu'], SNN_Admin_Design::on( SNN_Admin_Design::get( 'brand' )['menu'] ) ) . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- a checked colour.
		}
	}

	/* ---------- by role ---------- */

	public static function no_bar() {
		if ( array_intersect( (array) wp_get_current_user()->roles, SNN_Admin_Design::get( 'bar' )['no_bar'] ) ) {
			show_admin_bar( false );
		}
	}

	/** Roles that never see the admin area go to the home page. Forms and requests of the website still arrive. */
	public static function no_admin() {
		$off   = SNN_Admin_Design::get( 'bar' )['no_admin'];
		$roles = (array) wp_get_current_user()->roles;
		if ( ! $off || wp_doing_ajax() || in_array( $GLOBALS['pagenow'] ?? '', array( 'admin-post.php', 'async-upload.php' ), true ) || in_array( 'administrator', $roles, true ) || ! array_intersect( $roles, $off ) ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}
}

SNN_Design_Look::init();

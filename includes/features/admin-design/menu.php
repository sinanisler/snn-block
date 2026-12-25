<?php
/**
 * The admin menu: order, names, icons, own links, dividers, sizes, and who sees what.
 *
 * WordPress decides by the first place of an entry whether somebody may open its page. So the menu is rebuilt late, in the
 * filter parent_file: the check is over by then, and the menu is not drawn yet. Moving an entry earlier (admin_menu) makes
 * its page answer "not found".
 *
 * Keys: a main entry is its slug (edit.php?post_type=page), a submenu entry is "parent>slug", an own link "link-…", a
 * divider "div-…" or the name of WordPress's separator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_Menu {

	/** The menu as WordPress and the plugins made it: key => entry. */
	public static $all = array();
	/** The main keys in their first order, with their submenu keys: key => array of keys. */
	public static $first = array();
	private static $current = null;

	public static function init() {
		add_action( 'current_screen', array( __CLASS__, 'refuse' ), 1 );
		add_filter( 'parent_file', array( __CLASS__, 'build' ), 99999 );
		add_filter( 'submenu_file', array( __CLASS__, 'mark' ), 99999 );
		add_action( 'admin_head', array( __CLASS__, 'css' ), 99 );
		add_action( 'admin_footer', array( __CLASS__, 'new_tabs' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body' ) );
	}

	/** One stable key for an address: decoded, without the way back that WordPress adds to the Customizer. */
	private static function slug( $slug ) {
		$slug = html_entity_decode( (string) $slug, ENT_QUOTES );
		return str_contains( $slug, 'return=' ) ? remove_query_arg( 'return', $slug ) : $slug;
	}

	/** The name of an entry without its counter, and the counter. */
	public static function split( $html ) {
		$at = strpos( (string) $html, '<span' );
		return false === $at ? array( trim( wp_strip_all_tags( $html ) ), '' ) : array( trim( wp_strip_all_tags( substr( $html, 0, $at ) ) ), substr( $html, $at ) );
	}

	/** Reads the menu before anything is changed. */
	private static function read() {
		global $menu, $submenu;
		if ( self::$all ) {
			return;
		}
		$list = (array) $menu;
		ksort( $list, SORT_NUMERIC );
		foreach ( $list as $m ) {
			$k = self::slug( $m[2] ?? '' );
			if ( '' === $k || isset( self::$all[ $k ] ) ) {
				continue;
			}
			if ( str_contains( (string) ( $m[4] ?? '' ), 'wp-menu-separator' ) ) {
				self::$all[ $k ]   = array( 'div' => 1, 'raw' => $m );
				self::$first[ $k ] = array();
				continue;
			}
			self::$all[ $k ]   = array( 'raw' => $m, 'url' => self::address( $m[2], 'admin.php' ), 'cap' => $m[1] );
			self::$first[ $k ] = array();
			foreach ( (array) ( $submenu[ $m[2] ] ?? array() ) as $s ) {
				$sk = $k . '>' . self::slug( $s[2] ?? '' );
				if ( ! isset( self::$all[ $sk ] ) ) {
					// Some plugins keep entries that nobody sees: they stay, but the screen does not offer them.
					$quiet               = '' === trim( wp_strip_all_tags( (string) ( $s[0] ?? '' ) ) ) || str_contains( (string) ( $s[4] ?? '' ), 'hide-if-js' );
					self::$all[ $sk ]    = array( 'raw' => $s, 'url' => self::address( $s[2], $m[2] ), 'cap' => $s[1], 'from' => $k ) + ( $quiet ? array( 'quiet' => 1 ) : array() );
					self::$first[ $k ][] = $sk;
				}
			}
		}
	}

	/** Where WordPress would lead from this place in the menu. */
	private static function address( $slug, $parent ) {
		$slug = html_entity_decode( (string) $slug, ENT_QUOTES );
		if ( ! get_plugin_page_hook( $slug, $parent ) ) {
			return $slug;
		}
		$file = strtok( (string) $parent, '?' );
		return add_query_arg( 'page', rawurlencode( $slug ), 'admin.php' !== $file && str_ends_with( $file, '.php' ) && file_exists( ABSPATH . 'wp-admin/' . $file ) ? html_entity_decode( $parent, ENT_QUOTES ) : 'admin.php' );
	}

	/** hide, block or '' for somebody: only when it holds for each of his roles. */
	public static function hidden( $key, $user = null ) {
		$hide  = SNN_Admin_Design::get( 'menu' )['items'][ $key ]['hide'] ?? array();
		$roles = (array) ( $user ? $user : wp_get_current_user() )->roles;
		if ( ! $hide || ! $roles || array_diff( $roles, array_keys( $hide ) ) ) {
			return '';
		}
		return array_diff( array_intersect_key( $hide, array_flip( $roles ) ), array( 'block' ) ) ? 'hide' : 'block';
	}

	/* ---------- hide and block ---------- */

	/** "Hide and block": the page itself says no. Loading files, forms and the REST API are other doors: see the docs. */
	public static function refuse( $screen ) {
		$items = SNN_Admin_Design::get( 'menu' )['items'];
		if ( ! $items || wp_doing_ajax() || in_array( $GLOBALS['pagenow'], array( 'admin-post.php', 'async-upload.php', 'index.php' ), true ) ) {
			return;
		}
		$blocked = array_filter( array_keys( $items ), fn( $k ) => 'block' === self::hidden( $k ) );
		if ( ! $blocked ) {
			return;
		}
		self::read();
		foreach ( $blocked as $k ) {
			// A main entry takes its submenu along, except what was moved elsewhere.
			$pages = array( $k );
			foreach ( self::$first[ $k ] ?? array() as $sk ) {
				if ( ! self::moved( $sk ) ) {
					$pages[] = $sk;
				}
			}
			$type = preg_match( '/^edit\.php(?:\?post_type=([\w-]+))?$/', $k, $t ) ? ( $t[1] ?? 'post' ) : ( 'upload.php' === $k ? 'attachment' : '' );
			$mine = $type && $screen->post_type === $type && in_array( $screen->base, array( 'edit', 'post', 'upload', 'media' ), true );
			foreach ( $pages as $p ) {
				$mine = $mine || ( isset( self::$all[ $p ] ) && self::here( self::$all[ $p ]['url'] ) );
			}
			if ( $mine ) {
				wp_die( esc_html__( 'This page is closed for your role.', 'snn' ) . ' <a href="' . esc_url( admin_url() ) . '">' . esc_html__( 'To the dashboard', 'snn' ) . '</a>', '', array( 'response' => 403 ) );
			}
		}
	}

	/** Whether an entry stands somewhere else than WordPress put it: a submenu entry on its own, or an entry under another one. */
	private static function moved( $sk ) {
		foreach ( SNN_Admin_Design::get( 'menu' )['tree'] as $e ) {
			if ( ( $e['k'] === $sk && isset( self::$all[ $sk ]['from'] ) ) || ( in_array( $sk, $e['s'] ?? array(), true ) && ! str_starts_with( $sk, $e['k'] . '>' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether this address is the page that is open now. */
	private static function here( $url ) {
		$file = strtok( $url, '?' );
		if ( $file !== $GLOBALS['pagenow'] ) {
			return false;
		}
		parse_str( (string) wp_parse_url( 'http://x/' . $url, PHP_URL_QUERY ), $want );
		foreach ( $want as $k => $v ) {
			if ( ( $_GET[ $k ] ?? null ) !== $v ) { // phpcs:ignore WordPress.Security.NonceVerification
				return false;
			}
		}
		// admin.php?page=x without page, or a list of another post type, is another page.
		foreach ( array( 'page', 'post_type', 'taxonomy' ) as $k ) {
			if ( isset( $_GET[ $k ] ) && ! isset( $want[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				return false;
			}
		}
		return true;
	}

	/* ---------- the new menu ---------- */

	/** The order that was saved, with everything that came later put beside its old neighbour. */
	public static function tree() {
		$m     = SNN_Admin_Design::get( 'menu' );
		$links = array_column( $m['links'], null, 'id' );
		$tree  = array();
		$used  = array();
		if ( ! $m['tree'] ) {
			foreach ( self::$first as $k => $s ) {
				$tree[ $k ] = isset( self::$all[ $k ]['div'] ) ? array( 'k' => $k, 'div' => 1, 't' => '' ) : array( 'k' => $k, 's' => $s );
			}
			foreach ( $links as $id => $l ) {
				$tree[ $id ] = array( 'k' => $id, 's' => array() );
			}
			return $tree;
		}
		foreach ( $m['tree'] as $e ) {
			$tree[ $e['k'] ] = $e;
			$used[ $e['k'] ] = $e['k'];
			foreach ( $e['s'] ?? array() as $sk ) {
				$used[ $sk ] = $e['k'];
			}
		}
		$before = null;
		foreach ( self::$first as $k => $subs ) {
			if ( ! isset( $used[ $k ] ) && ! isset( self::$all[ $k ]['div'] ) ) {
				$tree       = self::insert( $tree, $before, $k, array( 'k' => $k, 's' => array() ) );
				$used[ $k ] = $k;
			}
			if ( isset( $used[ $k ] ) && isset( $tree[ $used[ $k ] ] ) ) {
				$before = $used[ $k ];
			}
			$last = null;
			foreach ( $subs as $sk ) {
				if ( ! isset( $used[ $sk ] ) && isset( $used[ $k ] ) ) {
					$home = $used[ $k ];
					$list = $tree[ $home ]['s'] ?? array();
					$at   = null === $last ? ( $home === $k ? 0 : count( $list ) ) : (int) array_search( $last, $list, true ) + 1;
					array_splice( $list, $at, 0, array( $sk ) );
					$tree[ $home ]['s'] = $list;
					$used[ $sk ]        = $home;
				}
				if ( isset( $used[ $sk ] ) && in_array( $sk, $tree[ $used[ $sk ] ]['s'] ?? array(), true ) && $used[ $sk ] === ( $used[ $k ] ?? '' ) ) {
					$last = $sk;
				}
			}
		}
		foreach ( $links as $id => $l ) {
			if ( ! isset( $used[ $id ] ) ) {
				$tree[ $id ] = array( 'k' => $id, 's' => array() );
			}
		}
		return $tree;
	}

	private static function insert( array $tree, $after, $k, $e ) {
		$at = null === $after ? 0 : (int) array_search( $after, array_keys( $tree ), true ) + 1;
		return array_slice( $tree, 0, $at, true ) + array( $k => $e ) + array_slice( $tree, $at, null, true );
	}

	/** Whether anything differs from WordPress's own menu. */
	private static function touched() {
		$m = SNN_Admin_Design::get( 'menu' );
		return $m['tree'] || $m['items'] || $m['links'] || ! $m['counters'];
	}

	public static function build( $parent_file ) {
		global $menu, $submenu;
		self::read();
		if ( ! self::touched() || SNN_Admin_Design::paused() ) {
			return $parent_file;
		}
		$m       = SNN_Admin_Design::get( 'menu' );
		$links   = array_column( $m['links'], null, 'id' );
		$entry   = function ( $k, $top ) use ( $m, $links ) {
			if ( isset( $links[ $k ] ) ) {
				$l = $links[ $k ];
				return '' === $l['url'] ? null : ( ! $top ? array( esc_html( $l['name'] ), 'read', esc_url( $l['url'] ) ) : array( esc_html( $l['name'] ), 'read', esc_url( $l['url'] ), '', 'menu-top menu-icon-generic', 'snn-' . $k, 'dashicons-' . ( $l['icon'] ? $l['icon'] : 'admin-links' ) ) );
			}
			$e = self::$all[ $k ] ?? null;
			if ( ! $e || ! current_user_can( $e['cap'] ) ) {
				return null;
			}
			$raw                  = $e['raw'];
			list( $name, $count ) = self::split( $raw[0] );
			$own                  = $m['items'][ $k ] ?? array();
			$raw[0]               = ( isset( $own['name'] ) ? esc_html( $own['name'] ) : ( $count ? esc_html( html_entity_decode( $name, ENT_QUOTES ) ) : $raw[0] ) ) . ( $m['counters'] && $count ? ' ' . $count : '' );
			$was                  = isset( $e['from'] ) ? 'sub' : 'top';
			if ( $top && 'sub' === $was ) {
				$raw = array( $raw[0], $raw[1], esc_url( $e['url'] ), '', 'menu-top menu-icon-generic', 'snn-entry-' . md5( $k ), 'dashicons-' . ( $own['icon'] ?? 'admin-generic' ) );
			} elseif ( ! $top && ( 'top' === $was || self::moved( $k ) ) ) {
				$raw = array( $raw[0], $raw[1], esc_url( $e['url'] ), $raw[3] ?? '' );
			} elseif ( $top && isset( $own['icon'] ) ) {
				$raw[4] = preg_replace( '/\bmenu-icon-[\w-]+/', '', $raw[4] ?? '' ) . ' menu-icon-generic';
				$raw[6] = 'dashicons-' . $own['icon'];
			}
			return $raw;
		};
		$list    = array();
		$subs    = array();
		$divider = null;
		foreach ( self::tree() as $k => $e ) {
			if ( ! empty( $e['div'] ) ) {
				$divider = $e;
				continue;
			}
			$kids = array();
			foreach ( $e['s'] ?? array() as $sk ) {
				$raw = '' === self::hidden( $sk ) ? $entry( $sk, false ) : null;
				if ( $raw ) {
					$kids[ $sk ] = $raw;
				}
			}
			$top = '' === self::hidden( $k ) ? $entry( $k, true ) : null;
			if ( ! $top ) {
				continue;
			}
			if ( $kids && ! ( self::$first[ $k ] ?? array() ) ) {
				// It had no submenu before: its own page stays the first entry.
				$kids = array( $k => array( $top[0], $top[1], isset( self::$all[ $k ] ) ? esc_url( self::$all[ $k ]['url'] ) : $top[2] ) ) + $kids;
			}
			// A line only between two entries that are really there.
			if ( $divider && $list ) {
				$list[] = array( '', 'read', $divider['k'], '', 'wp-menu-separator', 'snn-divider-' . md5( $divider['k'] ) );
			}
			$divider = null;
			$list[]  = $top;
			if ( $kids ) {
				$subs[ $top[2] ] = array_values( $kids );
			}
			foreach ( array( $k => $top ) + $kids as $key => $raw ) {
				if ( isset( self::$all[ $key ] ) && self::moved( $key ) && ( self::here( self::$all[ $key ]['url'] ) || ( $key !== $k && self::slug( $parent_file ) === $key ) ) ) {
					self::$current = array( $top[2], $raw[2] );
				}
			}
		}
		$menu    = $list; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- this is the purpose of the class.
		$submenu = $subs; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		return self::$current ? self::$current[0] : $parent_file;
	}

	public static function mark( $submenu_file ) {
		return self::$current ? self::$current[1] : $submenu_file;
	}

	/* ---------- the look ---------- */

	public static function body( $classes ) {
		$m = SNN_Admin_Design::get( 'menu' );
		return SNN_Admin_Design::paused() ? $classes : $classes . ( $m['icons_only'] && ! str_contains( $classes, ' folded' ) && false === get_user_setting( 'mfold', false ) ? ' folded' : '' ) . ( 'active' !== $m['subs'] ? ' snn-subs-' . $m['subs'] : '' );
	}

	public static function css() {
		if ( SNN_Admin_Design::paused() ) {
			return;
		}
		$m   = SNN_Admin_Design::get( 'menu' );
		$z   = $m['size'];
		$std = SNN_Admin_Design::SIZE;
		$css = '';
		if ( $z != $std ) { // phpcs:ignore Universal.Operators.StrictComparisons -- 160 and 160.0 are the same size.
			$line = round( $z['fs'] * 1.3, 1 );
			$row  = $line + 2 * $z['py'];
			$left = $z['px'] - $std['px'];
			// Only on computers: on a phone low entries are hard to tap.
			$css .= "@media(min-width:783px){#adminmenu li.menu-top div.wp-menu-name{padding-top:{$z['py']}px;padding-bottom:{$z['py']}px;line-height:{$line}px}#adminmenu a.menu-top{font-size:{$z['fs']}px;line-height:{$line}px;min-height:0;height:auto}#adminmenu li.menu-top{min-height:0}"
				. "#adminmenu li.menu-top div.wp-menu-image{height:{$row}px;display:flex;align-items:center;justify-content:center}#adminmenu li.menu-top div.wp-menu-image:before{font-size:{$z['is']}px;width:{$z['is']}px;height:{$z['is']}px;line-height:{$z['is']}px;padding:0}#adminmenu li.menu-top div.wp-menu-image img{padding:0;max-width:{$z['is']}px;max-height:{$z['is']}px}#adminmenu li.menu-top div.wp-menu-image.svg{background-size:{$z['is']}px auto}#adminmenu div.wp-menu-image br{display:none}"
				. "#adminmenu li.menu-top .wp-submenu>li>a{padding-top:{$z['sp']}px;padding-bottom:{$z['sp']}px}#adminmenu li.wp-menu-separator{height:" . floor( $z['g'] / 2 ) . 'px;margin-bottom:' . ceil( $z['g'] / 2 ) . "px}#adminmenu div.separator{height:0}#collapse-button{height:{$row}px;min-height:0}}";
			$open = 'body:not(.folded)';
			$css .= "@media(min-width:961px){{$open} :is(#adminmenu,#adminmenuback,#adminmenuwrap,#adminmenu .wp-has-current-submenu .wp-submenu){width:{$z['w']}px}{$open} :is(#wpcontent,#wpfooter){margin-left:{$z['w']}px}{$open} #adminmenu .wp-not-current-submenu .wp-submenu{min-width:{$z['w']}px}{$open} #adminmenu .wp-not-current-submenu.wp-has-submenu .wp-submenu{left:{$z['w']}px}{$open}:not(.is-fullscreen-mode) .interface-interface-skeleton{left:{$z['w']}px}";
			if ( $left ) {
				$css .= "{$open} #adminmenu li.menu-top div.wp-menu-image{margin-left:{$left}px}{$open} #adminmenu li.menu-top div.wp-menu-name{padding-left:" . ( 36 + $left ) . "px}{$open} #adminmenu li.menu-top .wp-submenu>li>a{padding-left:" . ( 12 + $left ) . 'px}';
			}
			$css .= '}';
		}
		$w = $z['w'];
		if ( 'all' === $m['subs'] ) {
			$css .= '@media(min-width:961px){body:not(.folded) #adminmenu li.wp-has-submenu .wp-submenu{position:static!important;width:auto;min-width:0;border:0;box-shadow:none;padding:4px 0 6px}body:not(.folded) #adminmenu li.wp-has-submenu .wp-submenu-head{display:none}body:not(.folded) #adminmenu li.wp-has-submenu:not(.wp-has-current-submenu):after{display:none}}';
		} elseif ( 'none' === $m['subs'] ) {
			$css .= "@media(min-width:961px){body:not(.folded) #adminmenu li.wp-has-current-submenu .wp-submenu{position:absolute;top:-1000em;left:{$w}px;width:auto;min-width:160px;z-index:9999;box-shadow:0 3px 5px rgba(0,0,0,.2)}body:not(.folded) #adminmenu li.wp-has-current-submenu:is(:hover,:focus-within) .wp-submenu{top:0}}";
		}
		if ( $m['titles'] ) {
			foreach ( $m['tree'] as $e ) {
				if ( ! empty( $e['div'] ) && '' !== $e['t'] ) {
					$css .= '@media(min-width:961px){body:not(.folded) #snn-divider-' . md5( $e['k'] ) . '{height:auto;margin:' . max( 4, $z['g'] ) . 'px 0 3px}body:not(.folded) #snn-divider-' . md5( $e['k'] ) . ':before{content:"' . addcslashes( str_replace( array( '<', '>', "\n" ), '', $e['t'] ), '"\\' ) . '";display:block;padding:0 8px 0 ' . ( $z['px'] + 2 ) . 'px;font-size:11px;line-height:1.4;opacity:.75;color:var(--snn-menu-on,#f0f0f1)}}';
				}
			}
		}
		echo $css ? '<style id="snn-design-menu">' . $css . "</style>\n" : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- numbers and texts cleaned above.
	}

	public static function new_tabs() {
		$ids = array_column( array_filter( SNN_Admin_Design::get( 'menu' )['links'], fn( $l ) => $l['blank'] ), 'url' );
		if ( $ids && ! SNN_Admin_Design::paused() ) {
			echo '<script>(function(u){document.querySelectorAll("#adminmenu a").forEach(function(a){if(u.indexOf(a.getAttribute("href"))>-1){a.target="_blank";a.rel="noopener"}})})(' . wp_json_encode( $ids, JSON_HEX_TAG ) . ')</script>';
		}
	}
}

SNN_Design_Menu::init();

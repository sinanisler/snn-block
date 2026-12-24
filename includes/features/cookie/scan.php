<?php
/**
 * What the pages load from other servers. The settings page opens each page in a hidden frame of the owner's browser and
 * sends the addresses and cookies it saw; once a week the server reads a few pages itself. Both end up here: sorted into
 * services, with the pages they were seen on. Addresses are kept, never anything about a visitor.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Scan {

	const FOUND = 'snn_cookie_found';
	const HOOK  = 'snn_cookie_check';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'weekly' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		// The frames of the scanner are shown without the admin bar: its files are nothing a visitor gets.
		add_filter( 'show_admin_bar', fn( $show ) => SNN_Cookie_Consent::scanning() ? false : $show, 99 );
	}

	/** array( time, pages, seen: key => array( url, pages, new ), ignored: keys ) */
	public static function found() {
		return (array) get_option( self::FOUND, array() ) + array( 'time' => 0, 'pages' => 0, 'seen' => array(), 'ignored' => array() );
	}

	/** The addresses to look at: the home page, then the newest of every type, legal pages and lists. */
	public static function pages( $most = 150 ) {
		$out   = array( home_url( '/' ) => __( 'Home page', 'snn' ) );
		$types = array_values( array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) ) );
		foreach ( $types as $type ) {
			$list = get_post_type_archive_link( $type );
			if ( $list && 'post' !== $type ) {
				$out[ $list ] = get_post_type_object( $type )->labels->name;
			}
		}
		foreach ( get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => $most, 'orderby' => 'modified' ) ) as $post ) {
			$out[ get_permalink( $post ) ] = get_the_title( $post );
		}
		$out = array_slice( $out, 0, $most, true );
		return array_map( fn( $url, $title ) => array( 'url' => $url, 'title' => html_entity_decode( $title, ENT_QUOTES ) ), array_keys( $out ), $out );
	}

	private static function own( $host ) {
		$bare = fn( $h ) => preg_replace( '/^www\./', '', strtolower( (string) $h ) );
		return '' === (string) $host || $bare( $host ) === $bare( wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Sorts what was seen into services. $seen: list of array( page, urls, cookies ). Returns key => array( url, pages ):
	 * the key is a ready service, or "host:…" for a server we do not know, or "cookie:…" for a cookie nobody claims.
	 */
	public static function sort( array $seen ) {
		$out = array();
		$put = function ( $key, $url, $page ) use ( &$out ) {
			$out[ $key ]['url'] = $out[ $key ]['url'] ?? $url;
			if ( count( $out[ $key ]['pages'] ?? array() ) < 50 && ! in_array( $page, $out[ $key ]['pages'] ?? array(), true ) ) {
				$out[ $key ]['pages'][] = $page;
			}
		};
		foreach ( $seen as $one ) {
			$page = (string) ( $one['page'] ?? '' );
			foreach ( array_slice( (array) ( $one['urls'] ?? array() ), 0, 500 ) as $url ) {
				$url  = esc_url_raw( substr( (string) $url, 0, 500 ), array( 'http', 'https' ) );
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( '' === $url || self::own( $host ) ) {
					continue;
				}
				$key = SNN_Cookie_Services::of( $url );
				$put( '' !== $key ? $key : 'host:' . $host, $url, $page );
			}
			foreach ( array_slice( (array) ( $one['cookies'] ?? array() ), 0, 100 ) as $name ) {
				$name = substr( preg_replace( '/[^\w.-]/', '', (string) $name ), 0, 80 );
				$key  = SNN_Cookie_Services::of_cookie( $name );
				if ( '' !== $key ) {
					$put( $key, SNN_Cookie_Services::get( $key )['urls'][0] ?? '', $page );
				}
			}
		}
		// A script of a service may load another part of the same company from an address we do not list: no news.
		foreach ( array( 'host:www.google.com', 'host:www.gstatic.com', 'host:yt3.ggpht.com', 'host:www.googletagmanager.com' ) as $side ) {
			if ( isset( $out[ $side ] ) && array_intersect( array( 'youtube', 'google-maps', 'google-ads', 'google-analytics', 'recaptcha' ), array_keys( $out ) ) ) {
				unset( $out[ $side ] );
			}
		}
		return $out;
	}

	/** What stands in the settings already: ready keys, and addresses. */
	private static function handled( $key, $url, array $services ) {
		foreach ( $services as $s ) {
			if ( '' !== $s['ready'] && $s['ready'] === $key || SNN_Cookie_Services::in_code( $s['code'], $key ) || SNN_Cookie_Consent::match( $url, array( $s + array( 'k' => $s['id'] ) ), true ) ) {
				return $s['id'];
			}
		}
		return '';
	}

	/** The result for the screen: every service seen, whether it is handled, and on which pages. */
	public static function state() {
		$found    = self::found();
		$services = array_map( array( 'SNN_Cookie_Services', 'full' ), SNN_Cookie_Settings::raw()['services'] );
		$rows     = array();
		foreach ( $found['seen'] as $key => $row ) {
			$ready  = SNN_Cookie_Services::get( $key );
			$rows[] = array(
				'key'     => $key,
				'name'    => $ready ? $ready['name'] : preg_replace( '/^host:/', '', $key ),
				'known'   => (bool) $ready,
				'kind'    => $ready ? $ready['kind'] : 'functional',
				'text'    => $ready ? $ready['text'] : '',
				'hint'    => $ready ? $ready['hint'] : '',
				'url'     => $row['url'],
				'pages'   => $row['pages'],
				'new'     => ! empty( $row['new'] ),
				'service' => self::handled( $key, $row['url'], $services ),
				'ignored' => in_array( $key, $found['ignored'], true ),
			);
		}
		return array( 'time' => $found['time'], 'pages' => $found['pages'], 'rows' => $rows );
	}

	/** A complete check from the browser replaces the last one. */
	public static function keep( array $seen ) {
		$found = self::found();
		update_option( self::FOUND, array( 'time' => time(), 'pages' => count( $seen ), 'seen' => self::sort( $seen ), 'ignored' => $found['ignored'] ), false );
	}

	public static function ignore( $key, $yes ) {
		$found            = self::found();
		$found['ignored'] = array_values( $yes ? array_unique( array_merge( $found['ignored'], array( $key ) ) ) : array_diff( $found['ignored'], array( $key ) ) );
		update_option( self::FOUND, $found, false );
	}

	/* Once a week, on the server */

	public static function plan() {
		$s    = SNN_Cookie_Settings::raw();
		$next = wp_next_scheduled( self::HOOK );
		if ( $s['on'] && $s['check'] && ! $next ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', self::HOOK );
		} elseif ( $next && ( ! $s['on'] || ! $s['check'] ) ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/** Outside addresses in the HTML of a page. */
	public static function read( $html ) {
		$urls = array();
		$tags = new WP_HTML_Tag_Processor( (string) $html );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( ! in_array( $tag, array( 'SCRIPT', 'IFRAME', 'IMG', 'LINK' ), true ) || 'LINK' === $tag && false === stripos( (string) $tags->get_attribute( 'rel' ), 'stylesheet' ) ) {
				continue;
			}
			foreach ( 'LINK' === $tag ? array( 'href', 'data-snn-href' ) : array( 'src', 'data-snn-src', 'data-src', 'data-lazy-src' ) as $name ) {
				$url = $tags->get_attribute( $name );
				if ( is_string( $url ) && preg_match( '#^(https?:)?//#i', $url ) ) {
					$urls[] = 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
				}
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/** Looks at ten pages. Only what was never seen, handled or ignored is news. */
	public static function weekly() {
		$seen = array();
		foreach ( self::pages( 10 ) as $page ) {
			$answer = wp_remote_get( $page['url'], array( 'timeout' => 20 ) );
			if ( 200 === wp_remote_retrieve_response_code( $answer ) ) {
				$seen[] = array( 'page' => $page['url'], 'urls' => self::read( wp_remote_retrieve_body( $answer ) ) );
			}
		}
		$found    = self::found();
		$services = array_map( array( 'SNN_Cookie_Services', 'full' ), SNN_Cookie_Settings::raw()['services'] );
		$news     = array();
		foreach ( self::sort( $seen ) as $key => $row ) {
			if ( ! isset( $found['seen'][ $key ] ) && ! in_array( $key, $found['ignored'], true ) && '' === self::handled( $key, $row['url'], $services ) ) {
				$found['seen'][ $key ] = $row + array( 'new' => true );
				$ready                 = SNN_Cookie_Services::get( $key );
				$news[]                = ( $ready ? $ready['name'] : preg_replace( '/^host:/', '', $key ) ) . ': ' . $row['pages'][0];
			}
		}
		if ( ! $news ) {
			return array();
		}
		update_option( self::FOUND, $found, false );
		if ( SNN_Cookie_Settings::raw()['mail'] ) {
			wp_mail(
				get_option( 'admin_email' ),
				/* translators: %s: name of the website */
				sprintf( __( '%s: a new outside service was found', 'snn' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				__( 'These are not in the cookie banner yet. They load without asking the visitor:', 'snn' ) . "\n\n" . implode( "\n", $news ) . "\n\n" . admin_url( 'admin.php?page=snn-cookie-settings' )
			);
		}
		return $news;
	}

	/** On the dashboard, until the settings were opened. */
	public static function notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'dashboard' !== $screen->id || ! current_user_can( 'manage_options' ) || ! snn_is_cookie_banner_enabled() ) {
			return;
		}
		$new = array_filter( self::state()['rows'], fn( $r ) => $r['new'] && ! $r['service'] && ! $r['ignored'] );
		if ( $new ) {
			/* translators: %s: names of services */
			printf( '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>', esc_html( sprintf( __( 'Not in the cookie banner yet: %s.', 'snn' ), implode( ', ', array_column( $new, 'name' ) ) ) ), esc_url( admin_url( 'admin.php?page=snn-cookie-settings' ) ), esc_html__( 'Open Cookie Settings', 'snn' ) );
		}
	}

	public static function seen_news() {
		$found = self::found();
		foreach ( $found['seen'] as &$row ) {
			unset( $row['new'] );
		}
		update_option( self::FOUND, $found, false );
	}
}

SNN_Cookie_Scan::init();

<?php
/**
 * Cookie consent on the website: listed scripts, frames, style sheets and pictures leave the server switched off, the
 * banner, and consent.js, which switches on what the visitor allows. Settings: settings.php and admin.php; look: look.php;
 * ready services: services.php. Docs: docs/cookies.md.
 *
 * Rule: nothing in the HTML depends on the visitor's choice, so a page cache can keep the page for everybody.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Consent {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'buffer' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), -100 );
		add_action( 'wp_footer', array( __CLASS__, 'banner' ) );
		add_action( 'wp_footer', array( __CLASS__, 'custom_css' ), 999 );
		// Other plugins ask the WP Consent API. "optin": without an answer, or after "Deny", they hear no.
		add_filter( 'wp_get_consent_type', fn( $type ) => snn_is_cookie_banner_enabled() ? 'optin' : $type, 20 );
		// Owner's rule (24 Dec 2026): the banner never touches WooCommerce, its cookies count as necessary. So its order
		// source works as on a site without the Consent API.
		add_action( 'init', array( __CLASS__, 'leave_woocommerce' ), 30 );
	}

	public static function leave_woocommerce() {
		if ( ! snn_is_cookie_banner_enabled() || ! class_exists( 'WP_CONSENT_API' ) ) {
			return;
		}
		add_filter( 'wc_order_attribution_allow_tracking', '__return_true', 20 );
		add_action( 'wp_enqueue_scripts', fn() => wp_dequeue_script( 'wp-consent-api-integration' ), 100 );
	}

	public static function kinds() {
		return SNN_Cookie_Settings::kinds();
	}

	/**
	 * Every service of the banner with its texts: k (the key its choice is stored under), kind, name, text, provider,
	 * storage, country, policy, urls (addresses that wait), code and pos (what runs after a yes), cookies, cover.
	 */
	public static function items( $s = null ) {
		$s      = $s ? $s : SNN_Cookie_Settings::get();
		$silent = $s['still'] && is_user_logged_in() && ! self::scanning();
		$items  = array();
		foreach ( $s['services'] as $row ) {
			$row = SNN_Cookie_Services::full( $row );
			if ( $silent ) {
				$row['code'] = '';
			}
			$row['k'] = $row['id'];
			$items[]  = $row;
		}
		// Google, Clarity or plugins that ask the WP Consent API, with nothing listed here: the visitor decides about the two kinds.
		if ( ! $silent && ! array_filter( $items, fn( $i ) => 'necessary' !== $i['kind'] ) && ( $s['google'] || $s['clarity'] || class_exists( 'WP_CONSENT_API' ) ) ) {
			foreach ( array( 'statistics', 'marketing' ) as $kind ) {
				$items[] = array( 'k' => $kind, 'kind' => $kind, 'name' => self::kinds()[ $kind ] ) + SNN_Cookie_Services::full( array() );
			}
		}
		return $items;
	}

	/** The scanner opens a page as the owner: everything runs, no banner, nothing is stored. */
	public static function scanning() {
		static $on = null;
		if ( null === $on ) {
			$on = isset( $_GET['snn-cookie-scan'] ) && current_user_can( 'manage_options' ) && wp_verify_nonce( sanitize_key( $_GET['snn-cookie-scan'] ), 'snn-cookie-scan' );
		}
		return $on;
	}

	/** The text of the first view: the owner's, or one that names the purposes and the services in use. */
	public static function first_text( $s, $items = null ) {
		if ( '' !== $s['texts']['text'] ) {
			return $s['texts']['text'];
		}
		$items = null === $items ? self::items( $s ) : $items;
		$uses  = array( 'statistics' => __( 'statistics', 'snn' ), 'functional' => __( 'content from outside', 'snn' ), 'marketing' => __( 'advertising', 'snn' ) );
		$parts = array();
		$usa   = false;
		foreach ( $uses as $kind => $use ) {
			$rows = array_filter( $items, fn( $i ) => $kind === $i['kind'] );
			if ( ! $rows ) {
				continue;
			}
			$names = array_values( array_unique( array_diff( array_column( $rows, 'name' ), array( '', self::kinds()[ $kind ] ) ) ) );
			$more  = count( $names ) > 4;
			$names = $more ? array_merge( array_slice( $names, 0, 3 ), array( __( 'others', 'snn' ) ) ) : $names;
			$parts[] = $names ? $use . ' (' . implode( ', ', $names ) . ')' : $use;
			foreach ( $rows as $row ) {
				$usa = $usa || false !== strpos( $row['country'], __( 'USA', 'snn' ) );
			}
		}
		if ( ! $parts ) {
			return esc_html__( 'This website uses only cookies it needs to work.', 'snn' );
		}
		$last = array_pop( $parts );
		/* translators: 1: a list, 2: its last part */
		$list = $parts ? sprintf( __( '%1$s and %2$s', 'snn' ), implode( ', ', $parts ), $last ) : $last;
		return esc_html(
			/* translators: %s: statistics (Google Analytics) and content from outside (YouTube) */
			sprintf( __( 'We ask for your permission for %s.', 'snn' ), $list ) . ' '
			. ( $usa ? __( 'The providers then receive your IP address, some of them in the USA.', 'snn' ) : __( 'The providers then receive your IP address.', 'snn' ) ) . ' '
			. __( 'You can change your choice at any time.', 'snn' )
		);
	}

	/** Whether this page is the imprint or the privacy policy. */
	private static function on_legal_page( array $s ) {
		$id = is_page() ? get_queried_object_id() : 0;
		return $id && in_array( $id, SNN_Cookie_Look::legal_pages( $s ), true );
	}

	/* Switched off on the server */

	public static function buffer() {
		if ( is_feed() || is_robots() || is_trackback() || ! snn_is_cookie_banner_enabled() || self::scanning() ) {
			return;
		}
		$listed = array_values( array_filter( self::items(), fn( $i ) => $i['urls'] && 'necessary' !== $i['kind'] ) );
		if ( $listed ) {
			ob_start( fn( $html ) => self::switch_off( $html, $listed ) );
		}
	}

	/** Listed scripts become text/plain; frames, style sheets and pictures lose their address: the browser asks nobody for them. */
	public static function switch_off( $html, array $listed ) {
		if ( ! is_string( $html ) || ! preg_match( '/<(script|iframe|link|img)\b/i', $html ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( 'LINK' === $tag ) {
				$rel = (string) $tags->get_attribute( 'rel' );
				if ( preg_match( '/stylesheet/i', $rel ) ) {
					$href = $tags->get_attribute( 'href' );
					$keys = self::match( $href, $listed );
					if ( $keys ) {
						$tags->set_attribute( 'data-snn-consent', implode( ' ', $keys ) );
						$tags->set_attribute( 'data-snn-href', $href );
						$tags->remove_attribute( 'href' );
					}
				} elseif ( preg_match( '/preload|prefetch|preconnect/i', $rel ) && self::match( $tags->get_attribute( 'href' ), $listed, true ) ) {
					$tags->remove_attribute( 'href' );
				}
				continue;
			}
			if ( 'IMG' === $tag ) {
				self::switch_off_picture( $tags, $listed );
				continue;
			}
			if ( 'SCRIPT' !== $tag && 'IFRAME' !== $tag ) {
				continue;
			}
			foreach ( array( 'src', 'data-src', 'data-lazy-src', 'data-litespeed-src' ) as $name ) {
				$src  = $tags->get_attribute( $name );
				$keys = self::match( $src, $listed );
				if ( ! $keys ) {
					continue;
				}
				$tags->set_attribute( 'data-snn-consent', implode( ' ', $keys ) );
				if ( 'SCRIPT' === $tag ) {
					$tags->set_attribute( 'data-snn-type', (string) $tags->get_attribute( 'type' ) );
					$tags->set_attribute( 'type', 'text/plain' );
					$tags->set_attribute( 'src', $src );
				} else {
					$tags->set_attribute( 'data-snn-src', $src );
					$tags->remove_attribute( 'src' );
					$picture = SNN_Cookie_Covers::url( $src );
					if ( '' !== $picture ) {
						$tags->set_attribute( 'data-snn-cover', $picture );
					}
				}
				if ( 'src' !== $name ) {
					$tags->remove_attribute( $name );
				}
				break;
			}
		}
		return $tags->get_updated_html();
	}

	/** A listed picture (often an invisible tracking pixel) keeps its place and loses its addresses, also those of lazy loading. */
	private static function switch_off_picture( WP_HTML_Tag_Processor $tags, array $listed ) {
		$names = array( 'src', 'srcset', 'data-src', 'data-srcset', 'data-lazy-src', 'data-lazy-srcset' );
		$keys  = array();
		foreach ( $names as $name ) {
			$value = $tags->get_attribute( $name );
			if ( is_string( $value ) && '' !== $value ) {
				// In a srcset the first address speaks for all: they are sizes of one picture.
				$keys = $keys ? $keys : self::match( false !== strpos( $name, 'srcset' ) ? preg_split( '/\s+/', trim( $value ) )[0] : $value, $listed );
			}
		}
		if ( ! $keys ) {
			return;
		}
		$tags->set_attribute( 'data-snn-consent', implode( ' ', $keys ) );
		foreach ( $names as $name ) {
			$value = $tags->get_attribute( $name );
			if ( is_string( $value ) && '' !== $value ) {
				$tags->set_attribute( 'data-snn-' . $name, $value );
				$tags->remove_attribute( $name );
			}
		}
	}

	/** Servers that belong to a listed one: Google's font files come from another address than their style sheet. */
	private static function owner_of( $host ) {
		return 'fonts.gstatic.com' === strtolower( (string) $host ) ? 'fonts.googleapis.com' : '';
	}

	/**
	 * The keys of the listed services an address belongs to. The whole address first (gtag/js?id=A and ?id=B are two
	 * services), then without what follows the "?". $host: the same server is enough (preconnect).
	 */
	public static function match( $url, array $listed, $host = false ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return array();
		}
		if ( '/' === $url[0] && '/' !== ( $url[1] ?? '' ) ) {
			$home = wp_parse_url( home_url() );
			$url  = '//' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $url;
		}
		$plain = fn( $u ) => preg_replace( '~^(https?:)?//(www\.)?~i', '', html_entity_decode( $u ) );
		$path  = fn( $u ) => preg_split( '/[?#]/', $u )[0];
		$full  = $plain( $url );
		$owner = self::owner_of( preg_split( '~[/?#]~', $full )[0] );
		$exact = array();
		$loose = array();
		foreach ( $listed as $item ) {
			foreach ( $item['urls'] as $want ) {
				$want = $plain( $want );
				if ( 0 === strpos( $full, $want ) ) {
					$exact[] = $item['k'];
				} elseif ( '' !== $owner && 0 === stripos( $want, $owner ) || 0 === strpos( $path( $full ), $path( $want ) ) || ( $host && rtrim( $full, '/' ) === strtok( $want, '/' ) ) ) {
					$loose[] = $item['k'];
				}
			}
		}
		return array_values( array_unique( $exact ? $exact : $loose ) );
	}

	/* In the head: the settings and consent.js, before any other script */

	public static function head() {
		if ( ! snn_is_cookie_banner_enabled() ) {
			return;
		}
		$s = SNN_Cookie_Settings::get();
		echo self::script( $s, self::scanning() ? array( 'scan' => true ) : array() ); // phpcs:ignore
	}

	/** consent.js with what it needs to know. */
	public static function script( array $s, array $more = array() ) {
		$items = array();
		foreach ( self::items( $s ) as $i ) {
			$items[] = array_filter( array( 'k' => $i['k'], 'kind' => $i['kind'], 'name' => $i['name'], 'urls' => $i['urls'], 'code' => $i['code'], 'pos' => $i['pos'], 'cover' => $i['cover'], 'cookies' => $i['cookies'] ) );
		}
		$data = $more + array(
			'items'   => $items,
			'google'  => $s['google'],
			'clarity' => $s['clarity'],
			'path'    => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
			'rev'     => $s['rev'],
			'yes'     => $s['yes'],
			'no'      => $s['no'],
			'count'   => $s['count'] ? rest_url( 'snn/v1/cookie-count' ) : '',
			'text'    => array(
				'cover'   => $s['texts']['cover'],
				/* translators: %s: name of a service, such as YouTube */
				'why'     => __( 'If you open it, %s receives your IP address.', 'snn' ),
				'video'   => __( 'Play video', 'snn' ),
				'map'     => __( 'Show map', 'snn' ),
				'audio'   => __( 'Play', 'snn' ),
				'content' => __( 'Show content', 'snn' ),
				/* translators: %s: name of a service, such as YouTube */
				'always'  => __( 'Always allow %s', 'snn' ),
				/* translators: %s: name of a service, such as YouTube */
				'from'    => __( 'Content from %s', 'snn' ),
			),
		);
		return '<script id="snn-consent">window.snnConsentData=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ";\n" . file_get_contents( __DIR__ . '/consent.js' ) . "</script>\n"; // phpcs:ignore
	}

	/* The banner */

	public static function banner() {
		if ( ! snn_is_cookie_banner_enabled() || self::scanning() ) {
			return;
		}
		$s = SNN_Cookie_Settings::get();
		echo '<style id="snn-dynamic-styles">' . wp_strip_all_tags( SNN_Cookie_Look::css( $s['look'] ) ) . '</style>'; // phpcs:ignore
		if ( ! ( is_user_logged_in() && $s['hide_users'] ) ) {
			echo SNN_Cookie_Look::banner( $s, self::items( $s ), self::on_legal_page( $s ) ); // phpcs:ignore -- escaped there
		}
	}

	public static function custom_css() {
		$css = snn_is_cookie_banner_enabled() ? SNN_Cookie_Settings::get()['css'] : '';
		if ( '' !== $css ) {
			echo "<style id='snn-custom-css'>" . $css . '</style>'; // phpcs:ignore -- written by an administrator
		}
	}
}

SNN_Cookie_Consent::init();

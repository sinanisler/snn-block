<?php
/**
 * The keys of Google Search Console and Bing Webmaster Tools. They are encrypted in the database (the same way as the
 * mail passwords) or come from wp-config.php (SNN_GOOGLE_KEY: the JSON or a path outside the web folder; SNN_BING_KEY).
 * They never leave the server: the screen only learns that there is one. Not part of the settings file or of snn_seo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once SNN_PATH . 'includes/features/mail/crypt.php';

class SNN_SEO_Connect {

	const OPTION = 'snn_seo_connect';

	private static function all() {
		$saved = get_option( self::OPTION );
		return ( is_array( $saved ) ? $saved : array() ) + array( 'google' => '', 'google_site' => '', 'bing' => '', 'bing_site' => '' );
	}

	public static function put( array $patch ) {
		update_option( self::OPTION, array_intersect_key( $patch, array( 'google' => 1, 'google_site' => 1, 'bing' => 1, 'bing_site' => 1 ) ) + self::all(), false );
	}

	public static function site( $service ) {
		return (string) self::all()[ $service . '_site' ];
	}

	/** Google's key file as an array, or null. */
	public static function google() {
		if ( defined( 'SNN_GOOGLE_KEY' ) ) {
			$text = (string) SNN_GOOGLE_KEY;
			$text = '{' === ( ltrim( $text )[0] ?? '' ) ? $text : ( is_readable( $text ) ? (string) file_get_contents( $text ) : '' ); // phpcs:ignore
		} else {
			$text = (string) SNN_Mail_Crypt::open( self::all()['google'] );
		}
		return self::read_key( $text );
	}

	/** The two parts of a key file we use; null when it is not one. */
	public static function read_key( $text ) {
		$key = json_decode( (string) $text, true );
		if ( ! is_array( $key ) || 'service_account' !== ( $key['type'] ?? '' ) || ! is_email( $key['client_email'] ?? '' ) || ! is_string( $key['private_key'] ?? null ) || ! @openssl_pkey_get_private( $key['private_key'] ) ) { // phpcs:ignore
			return null;
		}
		return array( 'type' => 'service_account', 'client_email' => $key['client_email'], 'private_key' => $key['private_key'] );
	}

	public static function bing() {
		return defined( 'SNN_BING_KEY' ) ? (string) SNN_BING_KEY : (string) SNN_Mail_Crypt::open( self::all()['bing'] );
	}

	/** For the screen: what is connected, never a key. */
	public static function status() {
		$all    = self::all();
		$google = self::google();
		return array(
			'google' => array( 'on' => (bool) $google, 'email' => $google ? $google['client_email'] : '', 'site' => $all['google_site'], 'fixed' => defined( 'SNN_GOOGLE_KEY' ), 'lost' => ! $google && '' !== $all['google'] ),
			'bing'   => array( 'on' => '' !== self::bing(), 'site' => $all['bing_site'], 'fixed' => defined( 'SNN_BING_KEY' ), 'lost' => '' === self::bing() && '' !== $all['bing'] ),
		);
	}

	/** Of the sites an account knows, the one this website is; '' when there is none. */
	public static function pick( array $sites ) {
		$home = home_url( '/' );
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$best = '';
		foreach ( $sites as $site ) {
			if ( 0 === strpos( $site, 'sc-domain:' ) ) {
				$domain = substr( $site, 10 );
				$fits   = $host === $domain || str_ends_with( $host, '.' . $domain );
				$best   = $fits && '' === $best ? $site : $best;
			} elseif ( 0 === strpos( $home, trailingslashit( $site ) ) && ( 0 === strpos( $best, 'sc-domain:' ) || strlen( $site ) > strlen( $best ) ) ) {
				$best = $site;
			}
		}
		return $best;
	}
}

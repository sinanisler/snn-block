<?php
/**
 * Google Fonts catalogue: every family name, with its category, weights, italics and character sets,
 * so the font library can offer a search instead of a blank name field.
 *
 * - Source: https://fonts.google.com/metadata/fonts (public, no API key). The server fetches it, never
 *   the visitor's browser, so no Google request comes from the page or the editor (GDPR).
 * - The compact list is cached for a week (option, not autoloaded). A copy ships with the theme
 *   (includes/block/fonts/google-fonts.json) and is used when the site is offline or Google fails.
 * - REST: GET snn/v1/global-styles/fonts/catalog (edit_theme_options). ?refresh=1 fetches again now.
 * - Regenerate the shipped copy: wp eval 'SNN_Font_Catalog::write_snapshot();'
 *
 * Compact row: [ family, category, weights "400,700", italic weights "400", subsets "latin,latin-ext", popularity ].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Font_Catalog {

	const SOURCE   = 'https://fonts.google.com/metadata/fonts';
	const OPTION   = 'snn_google_fonts_catalog';
	const MAX_AGE  = WEEK_IN_SECONDS;
	const SNAPSHOT = '/includes/block/fonts/google-fonts.json';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			'snn/v1',
			'/global-styles/fonts/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_catalog' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_theme_options' );
				},
			)
		);
	}

	public static function rest_catalog( WP_REST_Request $request ) {
		return rest_ensure_response( self::get( (bool) $request->get_param( 'refresh' ) ) );
	}

	/**
	 * The catalogue: the cached copy while it is fresh, otherwise a new fetch; the shipped copy when
	 * the fetch fails. Returns { updated, source: google|cache|snapshot, fonts: rows }.
	 */
	public static function get( $refresh = false ) {
		$cached = get_option( self::OPTION );
		if ( ! $refresh && is_array( $cached ) && ! empty( $cached['fonts'] ) && time() - (int) $cached['fetched'] < self::MAX_AGE ) {
			return array( 'updated' => $cached['updated'], 'source' => 'cache', 'fonts' => $cached['fonts'] );
		}
		$fresh = self::fetch();
		if ( is_array( $fresh ) ) {
			update_option( self::OPTION, $fresh, false );
			return array( 'updated' => $fresh['updated'], 'source' => 'google', 'fonts' => $fresh['fonts'] );
		}
		if ( is_array( $cached ) && ! empty( $cached['fonts'] ) ) {
			return array( 'updated' => $cached['updated'], 'source' => 'cache', 'fonts' => $cached['fonts'] );
		}
		$snapshot = self::snapshot();
		return array( 'updated' => $snapshot['updated'] ?? '', 'source' => 'snapshot', 'fonts' => $snapshot['fonts'] ?? array() );
	}

	/** The copy that ships with the theme. */
	public static function snapshot() {
		$file = get_template_directory() . self::SNAPSHOT;
		$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
		return is_array( $data ) ? $data : array( 'updated' => '', 'fonts' => array() );
	}

	/** Fetch Google's metadata and make the compact list. Null on any failure. */
	public static function fetch() {
		$response = wp_remote_get( self::SOURCE, array( 'timeout' => 20 ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body  = (string) wp_remote_retrieve_body( $response );
		$start = strpos( $body, '{' ); // The response can start with a )]}' guard.
		$data  = false === $start ? null : json_decode( substr( $body, $start ), true );
		if ( ! is_array( $data ) || empty( $data['familyMetadataList'] ) ) {
			return null;
		}
		$fonts = array();
		foreach ( $data['familyMetadataList'] as $f ) {
			$row = self::row( $f );
			if ( $row ) {
				$fonts[] = $row;
			}
		}
		if ( count( $fonts ) < 500 ) {
			return null; // Something is wrong with the answer; keep what we have.
		}
		usort( $fonts, function ( $a, $b ) {
			return $a[5] <=> $b[5];
		} );
		return array( 'updated' => gmdate( 'Y-m-d' ), 'fetched' => time(), 'fonts' => $fonts );
	}

	/** One family as a compact row, or null (closed or brand fonts, or no weights). */
	private static function row( $f ) {
		if ( ! is_array( $f ) || empty( $f['family'] ) || empty( $f['fonts'] ) || ( isset( $f['isOpenSource'] ) && ! $f['isOpenSource'] ) || ! empty( $f['isBrandFont'] ) ) {
			return null;
		}
		$weights = array();
		$italics = array();
		foreach ( array_keys( $f['fonts'] ) as $key ) {
			if ( preg_match( '/^([1-9]00)(i?)$/', (string) $key, $m ) ) {
				if ( 'i' === $m[2] ) {
					$italics[] = $m[1];
				} else {
					$weights[] = $m[1];
				}
			}
		}
		if ( ! $weights ) {
			return null;
		}
		sort( $weights );
		sort( $italics );
		$subsets = array_values( array_intersect( (array) ( $f['subsets'] ?? array() ), SNN_Global_Styles::SUBSETS ) );
		return array(
			(string) $f['family'],
			(string) ( $f['category'] ?? '' ),
			implode( ',', $weights ),
			implode( ',', $italics ),
			implode( ',', $subsets ),
			(int) ( $f['popularity'] ?? 99999 ),
		);
	}

	/** Write the shipped copy from a fresh fetch (development). */
	public static function write_snapshot() {
		$fresh = self::fetch();
		if ( ! $fresh ) {
			return false;
		}
		unset( $fresh['fetched'] );
		$file = get_template_directory() . self::SNAPSHOT;
		wp_mkdir_p( dirname( $file ) );
		return false !== file_put_contents( $file, wp_json_encode( $fresh, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}

SNN_Font_Catalog::init();

<?php
/**
 * Google Search Console through its documented API, with a service account: no login and no app to be reviewed. Reading
 * uses the read-only permission; only handing in the sitemap asks for more. The addresses are fixed here, never read
 * from the key file.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Google {

	const TOKEN = 'https://oauth2.googleapis.com/token';
	const API   = 'https://www.googleapis.com/webmasters/v3/';
	const PAGE  = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
	const READ  = 'https://www.googleapis.com/auth/webmasters.readonly';
	const WRITE = 'https://www.googleapis.com/auth/webmasters';

	private static function fail( $text, $status = 502 ) {
		return new WP_Error( 'snn_seo_google', $text, array( 'status' => $status ) );
	}

	private static function part( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/** The signed request for a token. */
	public static function claim( array $key, $scope, $now ) {
		$body = self::part( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . self::part( wp_json_encode( array( 'iss' => $key['client_email'], 'scope' => $scope, 'aud' => self::TOKEN, 'iat' => $now, 'exp' => $now + 3600 ), JSON_UNESCAPED_SLASHES ) );
		return openssl_sign( $body, $sign, $key['private_key'], OPENSSL_ALGO_SHA256 ) ? $body . '.' . self::part( $sign ) : '';
	}

	private static function token( $scope ) {
		$key = SNN_SEO_Connect::google();
		if ( ! $key ) {
			return self::fail( __( 'Google is not connected.', 'snn' ), 400 );
		}
		$name = 'snn_seo_gt_' . md5( $scope . $key['client_email'] . $key['private_key'] );
		$kept = SNN_Mail_Crypt::open( get_transient( $name ) );
		if ( $kept ) {
			return $kept;
		}
		$answer = wp_remote_post( self::TOKEN, array( 'timeout' => 15, 'body' => array( 'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => self::claim( $key, $scope, time() ) ) ) );
		if ( is_wp_error( $answer ) ) {
			return self::fail( __( 'Google could not be reached.', 'snn' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $answer ), true );
		if ( empty( $data['access_token'] ) ) {
			return self::fail( __( 'Google does not accept the key. It may have been deleted; create a new one.', 'snn' ) . ' ' . sanitize_text_field( (string) ( $data['error_description'] ?? '' ) ), 400 );
		}
		set_transient( $name, SNN_Mail_Crypt::close( $data['access_token'] ), 50 * MINUTE_IN_SECONDS );
		return $data['access_token'];
	}

	private static function call( $method, $url, $body = null, $scope = self::READ ) {
		$token = self::token( $scope );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$answer = wp_remote_request( $url, array( 'method' => $method, 'timeout' => 30, 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ), 'body' => null === $body ? null : wp_json_encode( $body ) ) );
		if ( is_wp_error( $answer ) ) {
			return self::fail( __( 'Google could not be reached.', 'snn' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $answer );
		$data = json_decode( wp_remote_retrieve_body( $answer ), true );
		if ( $code >= 300 ) {
			$said = sanitize_text_field( (string) ( $data['error']['message'] ?? '' ) );
			if ( false !== stripos( $said, 'has not been used' ) || false !== stripos( $said, 'disabled' ) ) {
				$text = __( 'Switch on the "Google Search Console API" in the Google Cloud project of this key, then try again in a few minutes.', 'snn' );
			} elseif ( 403 === $code ) {
				$text = self::WRITE === $scope ? __( 'The account may only read. Give it "Full" permission in Search Console to hand in the sitemap.', 'snn' ) : __( 'The account may not see this website. Add its address as a user in Search Console.', 'snn' );
			} elseif ( 429 === $code ) {
				$text = __( 'Google asks to slow down. Try again later.', 'snn' );
			} else {
				/* translators: %d: HTTP status code */
				$text = sprintf( __( 'Google answered with error %d.', 'snn' ), $code ) . ' ' . mb_substr( $said, 0, 200 );
			}
			return self::fail( $text, 403 === $code ? 400 : 502 );
		}
		return is_array( $data ) ? $data : array();
	}

	/** The websites the account may see. */
	public static function sites() {
		$data = self::call( 'GET', self::API . 'sites' );
		return is_wp_error( $data ) ? $data : array_values( array_column( array_filter( $data['siteEntry'] ?? array(), function ( $s ) {
			return 'siteUnverifiedUser' !== ( $s['permissionLevel'] ?? '' );
		} ), 'siteUrl' ) );
	}

	private static function site_url( $rest ) {
		return self::API . 'sites/' . rawurlencode( SNN_SEO_Connect::site( 'google' ) ) . '/' . $rest;
	}

	/** Rows of the search report. $more adds to the request (dimensions, rowLimit, scope). */
	public static function query( $from, $to, array $more = array() ) {
		$filters = array( array( 'dimension' => 'page', 'operator' => 'contains', 'expression' => home_url( '/' ) ) );
		if ( isset( $more['filters'] ) ) {
			$filters = array_merge( $filters, $more['filters'] );
			unset( $more['filters'] );
		}
		$data = self::call( 'POST', self::site_url( 'searchAnalytics/query' ), $more + array( 'startDate' => $from, 'endDate' => $to, 'type' => 'web', 'dimensionFilterGroups' => array( array( 'groupType' => 'and', 'filters' => $filters ) ) ) );
		return is_wp_error( $data ) ? $data : (array) ( $data['rows'] ?? array() );
	}

	/** What Google knows about one page. */
	public static function inspect( $url ) {
		$data = self::call( 'POST', self::PAGE, array( 'inspectionUrl' => $url, 'siteUrl' => SNN_SEO_Connect::site( 'google' ), 'languageCode' => str_replace( '_', '-', substr( get_user_locale(), 0, 5 ) ) ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$r = $data['inspectionResult']['indexStatusResult'] ?? array();
		return array(
			'found'     => 'PASS' === ( $r['verdict'] ?? '' ),
			'state'     => sanitize_text_field( (string) ( $r['coverageState'] ?? '' ) ),
			'crawled'   => sanitize_text_field( (string) ( $r['lastCrawlTime'] ?? '' ) ),
			'canonical' => esc_url_raw( (string) ( $r['googleCanonical'] ?? '' ) ),
			'robots'    => sanitize_text_field( (string) ( $r['robotsTxtState'] ?? '' ) ),
			'rich'      => array_map( 'sanitize_text_field', array_column( $data['inspectionResult']['richResultsResult']['detectedItems'] ?? array(), 'richResultType' ) ),
			'link'      => esc_url_raw( (string) ( $data['inspectionResult']['inspectionResultLink'] ?? '' ) ),
		);
	}

	/** Our sitemap at Google: null (not handed in), or array( time, errors, warnings ). */
	public static function sitemap() {
		$data = self::call( 'GET', self::site_url( 'sitemaps' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		foreach ( $data['sitemap'] ?? array() as $map ) {
			if ( SNN_SEO_Sitemap::url() === ( $map['path'] ?? '' ) ) {
				return array( 'time' => sanitize_text_field( (string) ( $map['lastDownloaded'] ?? '' ) ), 'errors' => (int) ( $map['errors'] ?? 0 ), 'warnings' => (int) ( $map['warnings'] ?? 0 ) );
			}
		}
		return null;
	}

	public static function submit() {
		return self::call( 'PUT', self::site_url( 'sitemaps/' . rawurlencode( SNN_SEO_Sitemap::url() ) ), null, self::WRITE );
	}
}

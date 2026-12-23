<?php
/**
 * Bing Webmaster Tools through its API with a key. The key is part of the address there, so an address is never shown
 * or logged.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Bing {

	const API = 'https://ssl.bing.com/webmaster/api.svc/json/';

	private static function call( $name, array $args = array(), $post = null ) {
		$fail = function ( $text ) {
			return new WP_Error( 'snn_seo_bing', $text, array( 'status' => 400 ) );
		};
		$key = SNN_SEO_Connect::bing();
		if ( '' === $key ) {
			return $fail( __( 'Bing is not connected.', 'snn' ) );
		}
		$url    = self::API . $name . '?' . http_build_query( $args + array( 'apikey' => $key ) );
		$answer = wp_remote_request( $url, array( 'method' => null === $post ? 'GET' : 'POST', 'timeout' => 30, 'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ), 'body' => null === $post ? null : wp_json_encode( $post ) ) );
		if ( is_wp_error( $answer ) ) {
			return $fail( __( 'Bing could not be reached.', 'snn' ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $answer ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $answer ) || isset( $data['ErrorCode'] ) ) {
			$said = sanitize_text_field( (string) ( $data['Message'] ?? '' ) );
			return $fail( false !== stripos( $said, 'InvalidApiKey' ) ? __( 'Bing does not accept this key.', 'snn' ) : __( 'Bing answered with an error.', 'snn' ) . ' ' . str_replace( $key, '…', mb_substr( $said, 0, 200 ) ) );
		}
		return $data['d'] ?? array();
	}

	public static function sites() {
		$data = self::call( 'GetUserSites' );
		return is_wp_error( $data ) ? $data : array_values( array_filter( array_column( array_filter( (array) $data, function ( $s ) {
			return ! empty( $s['IsVerified'] );
		} ), 'Url' ) ) );
	}

	/** "/Date(1399100400000-0700)/" as a day. */
	public static function day( $date ) {
		return preg_match( '/(\d{9,})/', (string) $date, $m ) ? gmdate( 'Y-m-d', (int) ( $m[1] / 1000 ) ) : '';
	}

	/** Rows summed by address or search words since a day: list of array( key, clicks, impressions, position ). */
	private static function sum( $rows, $since ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			$key = (string) ( $row['Query'] ?? '' );
			if ( '' === $key || self::day( $row['Date'] ?? '' ) < $since ) {
				continue;
			}
			$seen        = (int) ( $row['Impressions'] ?? 0 );
			$o           = $out[ $key ] ?? array( 'key' => $key, 'clicks' => 0, 'impressions' => 0, 'position' => 0 );
			$o['position']    += $seen * (float) ( $row['AvgImpressionPosition'] ?? 0 );
			$o['clicks']      += (int) ( $row['Clicks'] ?? 0 );
			$o['impressions'] += $seen;
			$out[ $key ]       = $o;
		}
		foreach ( $out as &$o ) {
			$o['position'] = $o['impressions'] ? round( $o['position'] / $o['impressions'], 1 ) : 0;
		}
		usort( $out, function ( $a, $b ) {
			return array( $b['clicks'], $b['impressions'] ) <=> array( $a['clicks'], $a['impressions'] );
		} );
		return $out;
	}

	/** The last 28 days: array( clicks, impressions, pages, words ). */
	public static function report() {
		$site  = array( 'siteUrl' => SNN_SEO_Connect::site( 'bing' ) );
		$since = gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS );
		$days  = self::call( 'GetRankAndTrafficStats', $site );
		if ( is_wp_error( $days ) ) {
			return $days;
		}
		$out = array( 'clicks' => 0, 'impressions' => 0 );
		foreach ( (array) $days as $d ) {
			if ( self::day( $d['Date'] ?? '' ) >= $since ) {
				$out['clicks']      += (int) ( $d['Clicks'] ?? 0 );
				$out['impressions'] += (int) ( $d['Impressions'] ?? 0 );
			}
		}
		foreach ( array( 'pages' => 'GetPageStats', 'words' => 'GetQueryStats' ) as $name => $method ) {
			$rows         = self::call( $method, $site );
			$out[ $name ] = is_wp_error( $rows ) ? array() : array_slice( self::sum( $rows, $since ), 0, 50 );
		}
		return $out;
	}

	public static function submit() {
		return self::call( 'SubmitFeed', array(), array( 'siteUrl' => SNN_SEO_Connect::site( 'bing' ), 'feedUrl' => SNN_SEO_Sitemap::url() ) );
	}
}

<?php
/**
 * What the pages bring: the numbers of Google and Bing, fetched once a day and kept (option snn_seo_results). Google's
 * numbers are two to three days behind, so the 28 days end three days ago.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_SEO_Results {

	const OPTION = 'snn_seo_results';
	const DAYS   = 28;

	public static function init() {
		add_action( 'snn_seo_daily', array( __CLASS__, 'daily' ), 30 );
	}

	public static function daily() {
		if ( SNN_SEO::on() ) {
			self::fetch();
		}
	}

	public static function kept() {
		$data = get_option( self::OPTION );
		return is_array( $data ) ? $data : array();
	}

	private static function row( array $r, $key = 0 ) {
		return array( 'key' => (string) ( $r['keys'][ $key ] ?? '' ), 'clicks' => (int) round( $r['clicks'] ?? 0 ), 'impressions' => (int) round( $r['impressions'] ?? 0 ), 'position' => round( (float) ( $r['position'] ?? 0 ), 1 ) );
	}

	private static function total( $rows ) {
		$r = self::row( (array) ( is_array( $rows ) ? ( $rows[0] ?? array() ) : array() ) );
		unset( $r['key'] );
		return $r;
	}

	/** Gets new numbers from every connected service. Returns what is kept; a service that fails keeps its old ones. */
	public static function fetch() {
		$data = self::kept();
		if ( SNN_SEO_Connect::google() && '' !== SNN_SEO_Connect::site( 'google' ) ) {
			$google = self::google();
			if ( is_wp_error( $google ) ) {
				$data['google_error'] = $google->get_error_message();
			} else {
				$data['google'] = $google;
				unset( $data['google_error'] );
			}
		}
		if ( '' !== SNN_SEO_Connect::bing() && '' !== SNN_SEO_Connect::site( 'bing' ) ) {
			$bing = SNN_SEO_Bing::report();
			if ( is_wp_error( $bing ) ) {
				$data['bing_error'] = $bing->get_error_message();
			} else {
				$data['bing'] = $bing + array( 'time' => time() );
				unset( $data['bing_error'] );
			}
		}
		update_option( self::OPTION, $data, false );
		return $data;
	}

	private static function google() {
		$day  = function ( $back ) {
			return wp_date( 'Y-m-d', time() - $back * DAY_IN_SECONDS, new DateTimeZone( 'America/Los_Angeles' ) );
		};
		$to   = $day( 3 );
		$from = $day( 2 + self::DAYS );
		$old  = array( $day( 2 + 2 * self::DAYS ), $day( 3 + self::DAYS ) );
		$now  = SNN_SEO_Google::query( $from, $to );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$list = function ( $rows ) {
			return is_wp_error( $rows ) ? array() : array_map( array( __CLASS__, 'row' ), $rows );
		};
		$pages  = $list( SNN_SEO_Google::query( $from, $to, array( 'dimensions' => array( 'page' ), 'rowLimit' => 1000 ) ) );
		$before = array_column( $list( SNN_SEO_Google::query( $old[0], $old[1], array( 'dimensions' => array( 'page' ), 'rowLimit' => 1000 ) ) ), 'clicks', 'key' );
		$ai     = array_column( $list( SNN_SEO_Google::query( $from, $to, array( 'dimensions' => array( 'page' ), 'rowLimit' => 1000, 'scope' => 'generativeAi' ) ) ), 'clicks', 'key' );
		$words  = array();
		foreach ( (array) ( SNN_SEO_Google::query( $from, $to, array( 'dimensions' => array( 'page', 'query' ), 'rowLimit' => 5000 ) ) ) as $r ) {
			if ( isset( $r['keys'][1] ) && count( $words[ $r['keys'][0] ] ?? array() ) < 5 ) {
				$words[ $r['keys'][0] ][] = $r['keys'][1];
			}
		}
		foreach ( $pages as &$p ) {
			$p += array( 'before' => (int) ( $before[ $p['key'] ] ?? 0 ), 'ai' => (int) ( $ai[ $p['key'] ] ?? 0 ), 'words' => $words[ $p['key'] ] ?? array() );
			unset( $before[ $p['key'] ] );
		}
		unset( $p );
		foreach ( $before as $url => $clicks ) { // Pages nobody sees any more.
			if ( $clicks >= 10 ) {
				$pages[] = array( 'key' => $url, 'clicks' => 0, 'impressions' => 0, 'position' => 0, 'before' => $clicks, 'ai' => 0, 'words' => array() );
			}
		}
		$total_ai = SNN_SEO_Google::query( $from, $to, array( 'scope' => 'generativeAi' ) );
		return array(
			'time'   => time(),
			'from'   => $from,
			'to'     => $to,
			'now'    => self::total( $now ),
			'before' => self::total( SNN_SEO_Google::query( $old[0], $old[1] ) ),
			'ai'     => is_wp_error( $total_ai ) ? null : self::total( $total_ai ),
			'days'   => $list( SNN_SEO_Google::query( $from, $to, array( 'dimensions' => array( 'date' ), 'rowLimit' => 40 ) ) ),
			'words'  => $list( SNN_SEO_Google::query( $from, $to, array( 'dimensions' => array( 'query' ), 'rowLimit' => 100 ) ) ),
			'pages'  => $pages,
		);
	}

	/** Seen often on the first two pages, clicked less than this site's average: most missed clicks first. */
	public static function chances( array $google ) {
		$rate = $google['now']['impressions'] ? $google['now']['clicks'] / $google['now']['impressions'] : 0;
		$out  = array();
		foreach ( $google['pages'] as $p ) {
			if ( $p['impressions'] >= 50 && $p['position'] > 0 && $p['position'] <= 20 && $p['clicks'] / $p['impressions'] < $rate ) {
				$out[] = $p + array( 'missed' => (int) round( $p['impressions'] * $rate - $p['clicks'] ) );
			}
		}
		$out = array_values( array_filter( $out, function ( $p ) {
			return $p['missed'] > 0;
		} ) );
		usort( $out, function ( $a, $b ) {
			return $b['missed'] <=> $a['missed'];
		} );
		return $out;
	}

	/** At least 10 clicks before, and a third of them gone. */
	public static function losing( array $google ) {
		$out = array_values( array_filter( $google['pages'], function ( $p ) {
			return $p['before'] >= 10 && $p['clicks'] <= $p['before'] * 0.67;
		} ) );
		usort( $out, function ( $a, $b ) {
			return ( $b['before'] - $b['clicks'] ) <=> ( $a['before'] - $a['clicks'] );
		} );
		return $out;
	}

	/** A row with the page of this website it belongs to. */
	private static function known( array $row ) {
		$id = url_to_postid( $row['key'] );
		return $row + array( 'id' => $id, 'path' => rawurldecode( (string) wp_parse_url( $row['key'], PHP_URL_PATH ) ), 'edit' => $id && current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '' );
	}

	/** For the screen and for AI assistants. */
	public static function report( $limit = 20 ) {
		$data = self::kept();
		$out  = array( 'connect' => SNN_SEO_Connect::status(), 'google' => null, 'bing' => $data['bing'] ?? null, 'errors' => array_values( array_filter( array( $data['google_error'] ?? '', $data['bing_error'] ?? '' ) ) ) );
		$g    = $data['google'] ?? null;
		if ( $g ) {
			$known         = array( __CLASS__, 'known' );
			$out['google'] = array(
				'chances' => array_map( $known, array_slice( self::chances( $g ), 0, $limit ) ),
				'losing'  => array_map( $known, array_slice( self::losing( $g ), 0, $limit ) ),
				'pages'   => array_map( $known, array_slice( $g['pages'], 0, $limit ) ),
				'words'   => array_slice( $g['words'], 0, $limit ),
			) + array_diff_key( $g, array( 'pages' => 1, 'words' => 1 ) );
		}
		if ( $out['bing'] ) {
			$out['bing']['pages'] = array_slice( $out['bing']['pages'], 0, $limit );
			$out['bing']['words'] = array_slice( $out['bing']['words'], 0, $limit );
		}
		return $out;
	}
}

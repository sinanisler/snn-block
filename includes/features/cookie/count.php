<?php
/**
 * Daily totals of the banner: accepted, denied, chosen. Three numbers a day and nothing else: no visitor, no address, no
 * page. Written with one SQL statement, so two visitors at the same moment both count.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Cookie_Count {

	const OPTION = 'snn_cookie_totals';
	const DAY    = 'snn_cookie_day_';
	const PARTS  = array( 'all', 'none', 'some' );
	const KEEP   = 400;

	public static function init() {
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/cookie-count', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'add' ), 'permission_callback' => '__return_true' ) );
		} );
	}

	public static function add( WP_REST_Request $r ) {
		$answer = (string) $r['a'];
		if ( in_array( $answer, self::PARTS, true ) && snn_is_cookie_banner_enabled() && SNN_Cookie_Settings::get()['count'] ) {
			global $wpdb;
			$name = self::DAY . current_time( 'Ymd' ) . '_' . $answer;
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $name ) );
		}
		return new WP_REST_Response( null, 204 );
	}

	/** day (Y-m-d) => array( all, none, some ), newest first. Days that are over move into one option. */
	public static function days() {
		global $wpdb;
		$kept  = (array) get_option( self::OPTION, array() );
		$today = current_time( 'Ymd' );
		$now   = array();
		$over  = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::DAY ) . '%' ) ) as $row ) {
			if ( ! preg_match( '/_(\d{4})(\d\d)(\d\d)_(all|none|some)$/', $row->option_name, $m ) ) {
				continue;
			}
			$day                = "$m[1]-$m[2]-$m[3]";
			$part               = array_search( $m[4], self::PARTS, true );
			$now[ $day ]        = $now[ $day ] ?? ( $kept[ $day ] ?? array( 0, 0, 0 ) );
			$now[ $day ][ $part ] += (int) $row->option_value;
			if ( $m[1] . $m[2] . $m[3] !== $today ) {
				$over[]       = $row->option_name;
				$kept[ $day ] = $now[ $day ];
			}
		}
		if ( $over ) {
			krsort( $kept );
			update_option( self::OPTION, array_slice( $kept, 0, self::KEEP, true ), false );
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name IN ('" . implode( "','", array_map( 'esc_sql', $over ) ) . "')" ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		$out = $now + $kept;
		krsort( $out );
		return $out;
	}
}

SNN_Cookie_Count::init();

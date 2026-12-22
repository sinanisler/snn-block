<?php
/**
 * The editor's routes (snn/v1): save one translation, translate a batch with AI, confirm AI drafts, publish a document
 * and take it off the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		foreach ( array( 'save' => false, 'ai' => false, 'approve' => false, 'publish' => true, 'unpublish' => true ) as $route => $publish ) {
			register_rest_route(
				'snn/v1',
				'/translation/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $route ),
					'permission_callback' => function ( WP_REST_Request $r ) use ( $publish ) {
						$doc = (string) $r['doc'];
						return SNN_TR_Store::exists( $doc ) && isset( SNN_TR_Languages::targets()[ (string) $r['lang'] ] ) && SNN_TR_Store::can( $doc, $publish );
					},
				)
			);
		}
	}

	public static function save( WP_REST_Request $r ) {
		return SNN_TR_Store::save( (string) $r['doc'], (string) $r['lang'], (string) $r['key'], (string) $r['target'], (string) $r['hash'], (bool) $r['draft'] );
	}

	public static function ai( WP_REST_Request $r ) {
		$keys = array_filter( (array) $r['keys'], 'is_string' );
		return SNN_TR_AI::translate( (string) $r['doc'], (string) $r['lang'], $keys, (bool) $r['replace'] );
	}

	public static function approve( WP_REST_Request $r ) {
		$done = SNN_TR_Store::approve( (string) $r['doc'], (string) $r['lang'], array_filter( (array) $r['keys'], 'is_string' ) );
		return is_wp_error( $done ) ? $done : array( 'approved' => $done );
	}

	public static function unpublish( WP_REST_Request $r ) {
		SNN_TR_Store::unpublish( (string) $r['doc'], (string) $r['lang'] );
		return array( 'published' => false );
	}

	public static function publish( WP_REST_Request $r ) {
		SNN_TR_Store::publish( (string) $r['doc'], (string) $r['lang'] );
		return array( 'published' => true );
	}
}

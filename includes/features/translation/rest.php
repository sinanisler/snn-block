<?php
/**
 * The routes (snn/v1/translation/…). The editor: save one translation, translate a batch with AI, confirm AI drafts,
 * publish a document and take it off the site, import a .po file. The screens: count, scan, search, packs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_TR_Rest {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		foreach ( array( 'save' => false, 'ai' => false, 'approve' => false, 'import' => false, 'memory' => false, 'ask' => false, 'note' => true, 'back' => true, 'publish' => true, 'unpublish' => true ) as $route => $publish ) {
			register_rest_route(
				'snn/v1',
				'/translation/' . $route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $route ),
					'permission_callback' => function ( WP_REST_Request $r ) use ( $publish ) {
						$doc = (string) $r['doc'];
						return SNN_TR_Store::exists( $doc ) && isset( self::languages( $doc )[ (string) $r['lang'] ] ) && SNN_TR_Store::can( $doc, $publish );
					},
				)
			);
		}
		register_rest_route(
			'snn/v1',
			'/translation/status',
			array(
				'methods'             => 'GET',
				'callback'            => function ( WP_REST_Request $r ) {
					return SNN_TR_Bar::rows( (string) $r['doc'] );
				},
				'permission_callback' => function ( WP_REST_Request $r ) {
					return SNN_TR_Store::exists( (string) $r['doc'] ) && SNN_TR_Store::can( (string) $r['doc'] );
				},
			)
		);
		$admin = array( 'SNN_TR_Bundles', 'can' );
		$edit  = array( 'SNN_TR_Review', 'may' );
		$all   = function () {
			return current_user_can( 'manage_options' );
		};
		foreach ( array( 'count' => array( 'POST', $edit ), 'scan' => array( 'POST', $admin ), 'packs' => array( 'POST', $admin ), 'search' => array( 'GET', $admin ), 'forget' => array( 'POST', $all ) ) as $route => $how ) {
			register_rest_route( 'snn/v1', '/translation/' . $route, array( 'methods' => $how[0], 'callback' => array( __CLASS__, $route ), 'permission_callback' => $how[1] ) );
		}
	}

	/** The languages the current user can translate a document into. */
	public static function languages( $doc ) {
		return SNN_TR_Bundles::is( $doc ) ? SNN_TR_Languages::for_plugins() : SNN_TR_Review::mine( SNN_TR_Languages::targets() );
	}

	public static function count() {
		return SNN_TR_Counts::step();
	}

	public static function scan( WP_REST_Request $r ) {
		return SNN_TR_Bundles::scan( (string) $r['doc'], (int) $r['from'], (int) $r['id'] );
	}

	public static function packs() {
		$done = SNN_TR_Bundles::get_packs();
		return is_wp_error( $done ) ? $done : array( 'installed' => $done );
	}

	public static function search( WP_REST_Request $r ) {
		$lang = (string) $r['lang'];
		if ( ! isset( SNN_TR_Languages::for_plugins()[ $lang ] ) ) {
			return new WP_Error( 'snn_tr_lang', __( 'Unknown language.', 'snn' ), array( 'status' => 400 ) );
		}
		$out = array();
		foreach ( SNN_TR_Bundles::search( sanitize_text_field( (string) $r['s'] ), $lang ) as $seg ) {
			$out[] = array_intersect_key( $seg, array_flip( array( 'name', 'shown', 'target', 'label', 'note', 'pack', 'mine', 'ai' ) ) ) + array( 'url' => SNN_TR_Admin::link( array( 'doc' => $seg['doc'], 'lang' => $lang, 'text' => $seg['key'] ) ) );
		}
		return $out;
	}

	public static function import( WP_REST_Request $r ) {
		$file = $r->get_file_params()['file'] ?? null;
		if ( ! SNN_TR_Bundles::is( (string) $r['doc'] ) || ! $file || UPLOAD_ERR_OK !== $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'snn_tr_po', __( 'The file did not arrive. Choose a .po file.', 'snn' ), array( 'status' => 400 ) );
		}
		return SNN_TR_Bundles::import( (string) $r['doc'], (string) $r['lang'], $file['tmp_name'] );
	}

	public static function save( WP_REST_Request $r ) {
		return SNN_TR_Store::save( (string) $r['doc'], (string) $r['lang'], (string) $r['key'], (string) $r['target'], (string) $r['hash'], min( 3, max( 0, (int) $r['draft'] ) ) );
	}

	/** What the memory offers for the text "key"; or, with "keys", fills in the texts whose very sentence it knows. */
	public static function memory( WP_REST_Request $r ) {
		$doc    = (string) $r['doc'];
		$lang   = (string) $r['lang'];
		$merged = SNN_TR_Memory::fits( $doc ) ? SNN_TR_Store::merged( $doc, $lang ) : array();
		if ( ! is_array( $r['keys'] ) ) {
			$seg = $merged[ (string) $r['key'] ] ?? null;
			return array( 'offers' => $seg ? SNN_TR_Memory::offers( $seg, $lang ) : array() );
		}
		$items = array_intersect_key( SNN_TR_Memory::known( $merged, $lang ), array_flip( array_filter( $r['keys'], 'is_string' ) ) );
		$done  = $items ? SNN_TR_Store::save_many( $doc, $lang, $items, 2, false ) : array( 'saved' => array() );
		return is_wp_error( $done ) ? $done : array( 'saved' => (object) $done['saved'] );
	}

	/** Administrators: one sentence (id), or the whole memory (all). */
	public static function forget( WP_REST_Request $r ) {
		if ( $r['all'] ) {
			SNN_TR_Memory::clear();
			return array( 'left' => 0 );
		}
		return array( 'gone' => SNN_TR_Memory::forget( (int) $r['id'] ) );
	}

	public static function ask( WP_REST_Request $r ) {
		return SNN_TR_Bundles::is( (string) $r['doc'] ) ? new WP_Error( 'snn_tr_ask', '', array( 'status' => 400 ) ) : SNN_TR_Review::ask( (string) $r['doc'], (string) $r['lang'] );
	}

	public static function back( WP_REST_Request $r ) {
		return SNN_TR_Review::back( (string) $r['doc'], (string) $r['lang'] );
	}

	public static function note( WP_REST_Request $r ) {
		$done = SNN_TR_Bundles::is( (string) $r['doc'] ) ? new WP_Error( 'snn_tr_ask', '', array( 'status' => 400 ) ) : SNN_TR_Store::note( (string) $r['doc'], (string) $r['lang'], (string) $r['key'], (string) $r['text'] );
		return is_wp_error( $done ) ? $done : array( 'note' => true );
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
		$done = SNN_TR_Store::publish( (string) $r['doc'], (string) $r['lang'] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		// The addresses that were made from the titles, for the editor.
		$words = array();
		foreach ( SNN_TR_Bundles::is( (string) $r['doc'] ) ? array() : SNN_TR_Store::merged( (string) $r['doc'], (string) $r['lang'] ) as $key => $seg ) {
			if ( 'slug' === $seg['type'] && '' !== $seg['target'] ) {
				$words[ $key ] = $seg['target'];
			}
		}
		$post = SNN_TR_Store::post( (string) $r['doc'] );
		return array( 'published' => true, 'addresses' => (object) $words, 'view' => $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? SNN_TR_Front::url( get_permalink( $post ), (string) $r['lang'] ) : '' );
	}
}

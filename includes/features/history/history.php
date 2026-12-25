<?php
/**
 * Settings history: earlier versions of important settings, with restore. docs/settings-history.md
 *
 * An area is a set of options that belong together, because they name each other (post types, taxonomies, field groups).
 * Whoever changes one of them (the page, an import, an AI over MCP, WP-CLI) makes a version: a full copy, the last MAX are
 * kept, in a table of its own. Changes outside the options (posts that got another post type, field values under another
 * name) are written down as moves, so a restore takes them back too.
 *
 * An area of the registry (../settings/) has load() and plan() instead: its state is what load() says, without keys and
 * passwords, and it is written through the cleaning of its page. Its rows may be posts (redirects, snippets): touch().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Settings_History {

	const MAX     = 100;
	const VERSION = '1';

	/** area => array( options: part => option name, diff: callable, undo: callable, warn: callable ). */
	private static $areas  = array();
	/** What this request changed so far: area => array( option => value before ). */
	private static $before = array();
	private static $moves  = array();
	private static $restoring = 0;

	public static function init() {
		add_action( 'shutdown', array( __CLASS__, 'record_all' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'on_page' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/settings-history', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
	}

	public static function add( $area, array $set ) {
		self::$areas[ $area ] = $set;
		if ( isset( $set['load'] ) ) {
			// Before the change, as the state is read as a whole.
			foreach ( $set['options'] as $option ) {
				add_filter( 'pre_update_option_' . $option, function ( $value ) use ( $area ) {
					self::touch( $area );
					return $value;
				}, 1 );
			}
			$mine = fn( $name ) => in_array( $name, $set['options'], true ) && self::touch( $area );
			add_action( 'add_option', $mine );
			add_action( 'delete_option', $mine );
			return;
		}
		foreach ( $set['options'] as $option ) {
			$touch = function ( $old ) use ( $area, $option ) {
				if ( ! array_key_exists( $option, self::$before[ $area ] ?? array() ) ) {
					self::$before[ $area ][ $option ] = $old;
				}
			};
			add_action( 'update_option_' . $option, $touch );
			add_action( 'add_option_' . $option, fn() => $touch( null ) );
			add_action( 'delete_option', fn( $name ) => $name === $option && $touch( get_option( $option, null ) ) );
		}
	}

	/** Something of this area is about to change: remembers what is there. */
	public static function touch( $area ) {
		if ( isset( self::$areas[ $area ] ) && ! array_key_exists( $area, self::$before ) ) {
			self::$before[ $area ] = array(); // Reading may itself save something older.
			self::$before[ $area ] = call_user_func( self::$areas[ $area ]['load'] );
		}
	}

	public static function has( $area ) {
		return isset( self::$areas[ $area ] ) && current_user_can( 'manage_options' ) && current_user_can( self::$areas[ $area ]['cap'] ?? 'manage_options' );
	}

	/** Changes of an area in words. */
	public static function say( $area, array $changes ) {
		return array_map( fn( $c ) => call_user_func( self::$areas[ $area ]['text'], $c ), $changes );
	}

	/** Writes down a change outside the options. */
	public static function move( $area, array $move ) {
		self::$moves[ $area ][] = $move;
	}

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'snn_settings_history';
	}

	private static function ready() {
		global $wpdb;
		if ( self::VERSION === get_option( 'snn_settings_history_version' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				area varchar(40) NOT NULL DEFAULT '',
				time datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source varchar(20) NOT NULL DEFAULT '',
				agent varchar(100) NOT NULL DEFAULT '',
				restored bigint(20) unsigned NOT NULL DEFAULT 0,
				hash char(40) NOT NULL DEFAULT '',
				summary longtext NOT NULL,
				moves longtext NOT NULL,
				data longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY area (area,id)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'snn_settings_history_version', self::VERSION, true );
	}

	/** The options of an area: part => value, null when the option is not there. */
	public static function state( $area, array $with = array() ) {
		if ( isset( self::$areas[ $area ]['load'] ) ) {
			return $with ? $with : call_user_func( self::$areas[ $area ]['load'] );
		}
		$out = array();
		foreach ( self::$areas[ $area ]['options'] as $part => $option ) {
			$out[ $part ] = array_key_exists( $option, $with ) ? $with[ $option ] : get_option( $option, null );
		}
		return $out;
	}

	private static function pack( $data ) {
		return base64_encode( gzcompress( (string) wp_json_encode( $data ), 6 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function unpack( $text ) {
		$json = '' === (string) $text ? false : @gzuncompress( (string) base64_decode( (string) $text, true ) ); // phpcs:ignore WordPress.PHP
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $data ) ? $data : array();
	}

	private static function hash( array $state ) {
		return sha1( (string) wp_json_encode( $state ) );
	}

	private static function last( $area ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id, hash FROM ' . self::table() . ' WHERE area = %s ORDER BY id DESC LIMIT 1', $area ) ); // phpcs:ignore WordPress.DB
	}

	public static function record_all() {
		foreach ( array_keys( self::$before ) as $area ) {
			self::record( $area );
		}
	}

	/**
	 * Records what this request changed so far.
	 *
	 * @return int The version before the change (restore it to undo), 0 when nothing changed.
	 */
	public static function record( $area ) {
		if ( empty( self::$before[ $area ] ) ) {
			return 0;
		}
		$before = self::state( $area, self::$before[ $area ] );
		$after  = self::state( $area );
		$moves  = self::$moves[ $area ] ?? array();
		unset( self::$before[ $area ], self::$moves[ $area ] );
		if ( self::hash( $before ) === self::hash( $after ) ) {
			return 0;
		}
		// 16 and 16.0, or the same in another order.
		if ( isset( self::$areas[ $area ]['load'] ) && ! call_user_func( self::$areas[ $area ]['diff'], $before, $after ) ) {
			return 0;
		}
		self::ready();
		$last = self::last( $area );
		if ( ! $last || $last->hash !== self::hash( $before ) ) {
			// The first change ever, or one made past WordPress (a database import): keep what was there.
			self::insert( $area, $before, 'before', array(), array() );
			$last = self::last( $area );
		}
		if ( ! $last ) {
			return 0; // The table cannot be written. The change itself is saved.
		}
		$source = function_exists( 'snn_mcp_is_request' ) && snn_mcp_is_request() ? 'mcp' : ( defined( 'WP_CLI' ) && WP_CLI ? 'cli' : 'admin' );
		self::insert( $area, $after, $source, call_user_func( self::$areas[ $area ]['diff'], $before, $after, $moves ), $moves );
		global $wpdb;
		$old = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE area = %s ORDER BY id DESC LIMIT %d, 1', $area, self::MAX ) ); // phpcs:ignore WordPress.DB
		if ( $old ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE area = %s AND id <= %d', $area, $old ) ); // phpcs:ignore WordPress.DB
		}
		return (int) $last->id;
	}

	private static function insert( $area, array $state, $source, array $summary, array $moves ) {
		global $wpdb;
		$wpdb->insert( self::table(), array(
			'area'     => $area,
			'time'     => gmdate( 'Y-m-d H:i:s' ),
			'user_id'  => 'before' === $source ? 0 : get_current_user_id(),
			'source'   => $source,
			'agent'    => 'mcp' === $source && function_exists( 'snn_mcp_token_name' ) ? mb_substr( snn_mcp_token_name(), 0, 100 ) : '',
			'restored' => self::$restoring,
			'hash'     => self::hash( $state ),
			'summary'  => (string) wp_json_encode( $summary ),
			'moves'    => $moves ? self::pack( $moves ) : '',
			'data'     => self::pack( $state ),
		) );
	}

	/** The versions, newest first. */
	public static function versions( $area, $limit = self::MAX ) {
		global $wpdb;
		self::ready();
		self::record( $area );
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, time, user_id, source, agent, restored, summary FROM ' . self::table() . ' WHERE area = %s ORDER BY id DESC LIMIT %d', $area, $limit ) ) as $i => $r ) { // phpcs:ignore WordPress.DB
			$user  = $r->user_id ? get_userdata( (int) $r->user_id ) : null;
			$out[] = array(
				'version'  => (int) $r->id,
				'time'     => mysql_to_rfc3339( $r->time ) . 'Z',
				'user'     => $user ? $user->display_name : '',
				'source'   => $r->source,
				'agent'    => $r->agent,
				'restored' => (int) $r->restored,
				'current'  => 0 === $i,
				'changes'  => (array) json_decode( $r->summary, true ),
			);
		}
		return $out;
	}

	/** One version: its state, and the moves of every version after it, oldest first. Null when it is gone. */
	private static function get( $area, $id ) {
		global $wpdb;
		self::ready();
		self::record( $area );
		$data = $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM ' . self::table() . ' WHERE area = %s AND id = %d', $area, $id ) ); // phpcs:ignore WordPress.DB
		if ( null === $data ) {
			return null;
		}
		$moves = $wpdb->get_col( $wpdb->prepare( 'SELECT moves FROM ' . self::table() . " WHERE area = %s AND id > %d AND moves <> '' ORDER BY id", $area, $id ) ); // phpcs:ignore WordPress.DB
		return array( self::unpack( $data ), array_merge( array(), ...array_map( array( __CLASS__, 'unpack' ), $moves ) ) );
	}

	/** What a restore would change: part => array( changes, warnings ), or an error. */
	public static function preview( $area, $id, array $parts = array() ) {
		$version = self::get( $area, $id );
		if ( ! $version ) {
			return new WP_Error( 'snn_history', __( 'This version no longer exists.', 'snn' ), array( 'status' => 404 ) );
		}
		list( $state, $moves ) = $version;
		$set   = self::$areas[ $area ];
		if ( isset( $set['plan'] ) ) {
			return call_user_func( $set['plan'], $state );
		}
		$parts = self::parts( $area, $parts );
		$now   = self::state( $area );
		$to    = call_user_func( $set['fit'], $state, $moves, $parts );
		$to    = array_intersect_key( $to, array_flip( $parts ) ) + $now;
		$back  = array_map( fn( $m ) => call_user_func( $set['invert'], $m ), array_reverse( $moves ) );
		return array( 'changes' => call_user_func( $set['diff'], $now, $to, $back ), 'warnings' => call_user_func( $set['warn'], $now, $to, $back ), 'state' => $to, 'back' => $back );
	}

	private static function parts( $area, array $parts ) {
		$all = array_keys( self::$areas[ $area ]['options'] );
		return $parts ? array_values( array_intersect( $all, $parts ) ) : $all;
	}

	/** Puts a version back, whole or some parts. Returns the version to restore for an undo, or an error. */
	public static function restore( $area, $id, array $parts = array() ) {
		$plan = self::preview( $area, $id, $parts );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( ! $plan['changes'] ) {
			return 0;
		}
		$set = self::$areas[ $area ];
		if ( isset( $set['plan'] ) ) {
			self::$restoring = (int) $id;
			$done            = SNN_Settings::store( $area, $plan['to'] );
			$undo            = self::record( $area );
			self::$restoring = 0;
			return is_wp_error( $done ) ? $done : $undo;
		}
		$parts = self::parts( $area, $parts );
		$now   = self::state( $area );
		self::$restoring = (int) $id;
		call_user_func( $set['undo'], self::get( $area, $id )[1], $parts );
		foreach ( $parts as $part ) {
			$option = $set['options'][ $part ];
			null === $plan['state'][ $part ] ? delete_option( $option ) : update_option( $option, $plan['state'][ $part ] );
		}
		if ( isset( $set['done'] ) ) {
			call_user_func( $set['done'], $now, $plan['back'] );
		}
		$undo = self::record( $area );
		self::$restoring = 0;
		return $undo;
	}

	public static function route( WP_REST_Request $r ) {
		$area = sanitize_key( $r['area'] );
		if ( ! self::has( $area ) ) {
			return new WP_Error( 'snn_history', 'Unknown.', array( 'status' => 400 ) );
		}
		$parts = array_map( 'sanitize_key', (array) $r['parts'] );
		$text  = fn( $changes ) => array_map( fn( $c ) => array( 'part' => $c['part'], 'text' => call_user_func( self::$areas[ $area ]['text'], $c ) ), $changes );
		switch ( (string) $r['do'] ) {
			case 'preview':
				$plan = self::preview( $area, (int) $r['version'], $parts );
				return is_wp_error( $plan ) ? $plan : array( 'changes' => $text( $plan['changes'] ), 'warnings' => $plan['warnings'] );
			case 'restore':
				$done = self::restore( $area, (int) $r['version'], $parts );
				return is_wp_error( $done ) ? $done : array( 'undo' => $done );
		}
		return array( 'versions' => array_map( fn( $v ) => array( 'changes' => $text( $v['changes'] ) ) + $v, self::versions( $area ) ) );
	}

	/** The button beside the title of a settings page, and what it needs. */
	public static function button( $area, array $parts ) {
		echo ' <button type="button" class="page-title-action" id="snn-history" data-area="' . esc_attr( $area ) . '" data-parts="' . esc_attr( implode( ' ', $parts ) ) . '">' . esc_html__( 'History', 'snn' ) . '</button><hr class="wp-header-end">';
	}

	/** The button on the page of an area of the registry: history.js puts it beside the title. */
	public static function on_page() {
		$page = (string) ( $_GET['page'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( '' === $page ? array() : SNN_Settings::all() as $id => $a ) {
			if ( $a['history'] && in_array( $page, (array) $a['page'], true ) && self::has( $id ) ) {
				self::assets( array( 'settings' => $a['label'] ) );
				wp_add_inline_script( 'snn-settings-history', 'window.snnHistoryArea = ' . wp_json_encode( $id ) . ';', 'before' );
			}
		}
	}

	public static function assets( array $labels ) {
		$url = SNN_URL . 'includes/features/history/';
		wp_enqueue_style( 'snn-settings-history', $url . 'history.css', array(), (string) filemtime( __DIR__ . '/history.css' ) );
		wp_enqueue_script( 'snn-settings-history', $url . 'history.js', array( 'wp-i18n', 'wp-api-fetch' ), (string) filemtime( __DIR__ . '/history.js' ), true );
		wp_set_script_translations( 'snn-settings-history', 'snn', SNN_PATH . 'languages' );
		wp_add_inline_script( 'snn-settings-history', 'window.snnHistoryParts = ' . wp_json_encode( $labels ) . ';', 'before' );
	}
}

SNN_Settings_History::init();

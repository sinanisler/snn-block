<?php
/**
 * The activity log: a table of its own (<prefix>snn_activity), one line for each thing that happened. No IP address, no
 * browser. The same thing done again within ten minutes counts up instead of making a new line. Screen: SNN Settings →
 * Activity Logs (assets/admin.js). Hooks: ../activity-logs.php. Docs: docs/logs.md.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** All kinds of entries, in groups. */
function snn_get_logging_options() {
    return array(
        'user_activities' => array(
            'user_login'            => __( 'User Login', 'snn' ),
            'user_logout'           => __( 'User Logout', 'snn' ),
            'user_register'         => __( 'User Registration', 'snn' ),
            'user_profile_update'   => __( 'User Profile Updates', 'snn' ),
            'user_deleted'          => __( 'User Deletion', 'snn' ),
            'user_role_change'      => __( 'User Role Changes', 'snn' ),
            'user_capability_change'=> __( 'User Capability Changes', 'snn' ),
            'password_reset'        => __( 'Password Reset Requests', 'snn' ),
            'password_changed'      => __( 'Password Changes', 'snn' ),
            'failed_login'          => __( 'Failed Login Attempts', 'snn' ),
            'email_changed'         => __( 'Email Address Changes', 'snn' ),
            'session_destroyed'     => __( 'Session Terminations', 'snn' ),
        ),
        'content_activities' => array(
            'post_created'          => __( 'Post/Page Creation', 'snn' ),
            'post_updated'          => __( 'Post/Page Updates', 'snn' ),
            'post_deleted'          => __( 'Post/Page Deletion', 'snn' ),
            'post_trashed'          => __( 'Post/Page Trashed', 'snn' ),
            'post_restored'         => __( 'Post/Page Restored', 'snn' ),
            'post_status_change'    => __( 'Post Status Changes', 'snn' ),
            'revision_restored'     => __( 'Revision Restored', 'snn' ),
            'bulk_action'           => __( 'Bulk Actions', 'snn' ),
            'attachment_uploaded'   => __( 'Media Uploads', 'snn' ),
            'attachment_deleted'    => __( 'Media Deletion', 'snn' ),
            'attachment_updated'    => __( 'Media Updates', 'snn' ),
            'featured_image_changed'=> __( 'Featured Image Changes', 'snn' ),
            'reusable_block_updated'=> __( 'Reusable Block Changes', 'snn' ),
            'custom_field_updated'  => __( 'Custom Field Updates', 'snn' ),
            'custom_field_added'    => __( 'Custom Field Added', 'snn' ),
            'custom_field_deleted'  => __( 'Custom Field Deleted', 'snn' ),
        ),
        'comment_activities' => array(
            'comment_posted'        => __( 'Comment Posted', 'snn' ),
            'comment_approved'      => __( 'Comment Approved', 'snn' ),
            'comment_unapproved'    => __( 'Comment Unapproved', 'snn' ),
            'comment_trashed'       => __( 'Comment Trashed', 'snn' ),
            'comment_spammed'       => __( 'Comment Marked as Spam', 'snn' ),
            'comment_deleted'       => __( 'Comment Deleted', 'snn' ),
        ),
        'system_activities' => array(
            'plugin_installed'      => __( 'Plugin Installation', 'snn' ),
            'plugin_activated'      => __( 'Plugin Activation', 'snn' ),
            'plugin_deactivated'    => __( 'Plugin Deactivation', 'snn' ),
            'plugin_updated'        => __( 'Plugin Updates', 'snn' ),
            'plugin_deleted'        => __( 'Plugin Deletion', 'snn' ),
            'theme_installed'       => __( 'Theme Installation', 'snn' ),
            'theme_switched'        => __( 'Theme Switch', 'snn' ),
            'theme_updated'         => __( 'Theme Updates', 'snn' ),
            'theme_deleted'         => __( 'Theme Deletion', 'snn' ),
            'core_updated'          => __( 'WordPress Core Updates', 'snn' ),
            'widget_updated'        => __( 'Widget Changes', 'snn' ),
            'menu_updated'          => __( 'Menu Updates', 'snn' ),
            'permalink_changed'     => __( 'Permalink Structure Changes', 'snn' ),
            'customizer_saved'      => __( 'Customizer Changes', 'snn' ),
            'export_performed'      => __( 'Data Exports', 'snn' ),
            'cron_executed'         => __( 'Scheduled Tasks (Cron)', 'snn' ),
        ),
        'security_activities' => array(
            'file_edited'           => __( 'Theme/Plugin File Edits', 'snn' ),
            'privacy_request'       => __( 'Privacy Data Requests', 'snn' ),
            'privacy_erase'         => __( 'Privacy Data Erasure', 'snn' ),
            'application_password'  => __( 'Application Password Events', 'snn' ),
            'xmlrpc_access'         => __( 'XML-RPC Access', 'snn' ),
            'rest_api_auth'         => __( 'REST API Authentication Failures', 'snn' ),
            'rest_api_get'          => __( 'REST API GET Requests', 'snn' ),
            'rest_api_post'         => __( 'REST API POST Requests', 'snn' ),
            'rest_api_put'          => __( 'REST API PUT Requests', 'snn' ),
            'rest_api_patch'        => __( 'REST API PATCH Requests', 'snn' ),
            'rest_api_delete'       => __( 'REST API DELETE Requests', 'snn' ),
            'site_url_changed'      => __( 'Site URL Changes', 'snn' ),
            'admin_email_changed'   => __( 'Admin Email Changes', 'snn' ),
        ),
        'taxonomy_activities' => array(
            'term_created' => __( 'Category/Tag Creation', 'snn' ),
            'term_edited'  => __( 'Category/Tag Updates', 'snn' ),
            'term_deleted' => __( 'Category/Tag Deletion', 'snn' ),
        ),
        'database_activities' => array(
            'db_query_error'  => __( 'Database Query Errors', 'snn' ),
            'db_optimization' => __( 'Database Optimization', 'snn' ),
        ),
        'options_activities' => array(
            'option_updated' => __( 'WordPress Options/Settings Changed', 'snn' ),
            'transient_doing_cron_updated' => __( 'Transient Doing Cron Updates', 'snn' ),
        ),
    );
}

/** Kinds that are on until somebody saves the settings: what helps after a break-in or a mistake, without the noise. */
function snn_get_log_type_default( $log_type ) {
	if ( in_array( $log_type, SNN_Activity::GOOD, true ) ) {
		return true;
	}
	foreach ( snn_get_logging_options() as $options ) {
		if ( isset( $options[ $log_type ] ) ) {
			return false;
		}
	}
	return true; // Kinds without a switch, such as those of assistants (MCP).
}

function snn_is_log_type_enabled( $log_type ) {
	return (bool) get_option( 'snn_log_' . $log_type, snn_get_log_type_default( $log_type ) );
}

/**
 * Writes an entry.
 *
 * @param string $action    What happened, such as "User Logged In".
 * @param string $object    To what: a name or a title; further lines are details.
 * @param int    $object_id Its ID.
 * @param string $log_type  The kind, for the switches and the filter.
 */
function snn_log_user_activity( $action, $object = '', $object_id = 0, $log_type = '' ) {
	if ( '' === trim( $action ) || ! get_option( 'snn_activity_log_enable', 1 ) || ( '' !== $log_type && ! snn_is_log_type_enabled( $log_type ) ) ) {
		return;
	}
	SNN_Activity::write( $action, $object, $object_id, $log_type );
}

class SNN_Activity {

	const VERSION = 1;
	const PAGE    = 'snn-activity-log';

	/** Serious: red. Important: yellow. All others have no mark. */
	const RED    = array( 'admin_email_changed', 'application_password', 'core_updated', 'email_changed', 'failed_login', 'file_edited', 'password_changed', 'plugin_activated', 'plugin_deactivated', 'plugin_deleted', 'plugin_installed', 'privacy_erase', 'rest_api_auth', 'rest_api_delete', 'site_url_changed', 'theme_installed', 'user_capability_change', 'user_deleted', 'user_role_change', 'xmlrpc_access' );
	const YELLOW = array( 'attachment_deleted', 'bulk_action', 'comment_deleted', 'customizer_saved', 'export_performed', 'option_updated', 'password_reset', 'permalink_changed', 'plugin_updated', 'post_deleted', 'post_restored', 'post_trashed', 'privacy_request', 'rest_api_patch', 'rest_api_post', 'rest_api_put', 'revision_restored', 'session_destroyed', 'term_deleted', 'theme_deleted', 'theme_switched', 'user_login', 'user_register' );

	const GOOD = array( 'user_login', 'failed_login', 'user_register', 'user_deleted', 'user_role_change', 'user_capability_change', 'password_changed', 'password_reset', 'email_changed', 'application_password', 'post_created', 'post_updated', 'post_deleted', 'post_trashed', 'post_status_change', 'plugin_installed', 'plugin_activated', 'plugin_deactivated', 'plugin_updated', 'plugin_deleted', 'theme_installed', 'theme_switched', 'theme_deleted', 'core_updated', 'file_edited', 'permalink_changed', 'site_url_changed', 'admin_email_changed', 'export_performed', 'privacy_request', 'privacy_erase' );

	public static function init() {
		// The post type of the first version: only until its entries are moved.
		add_action( 'init', function () {
			if ( ! get_option( 'snn_activity_moved' ) ) {
				register_post_type( 'snn_activity_log', array( 'public' => false, 'show_ui' => false, 'rewrite' => false, 'supports' => array( 'title', 'editor' ) ) );
			}
		} );
		add_action( 'admin_init', array( __CLASS__, 'ready' ), 1 );
		add_action( 'admin_menu', function () {
			add_submenu_page( 'snn-settings', __( 'Activity Logs', 'snn' ), __( 'Activity Logs', 'snn' ), 'manage_options', self::PAGE, function () {
				echo '<div class="wrap snn-seo snn-logs"><h1>' . esc_html__( 'Activity Logs', 'snn' ) . '</h1><hr class="wp-header-end"><div id="snn-activity"><p class="snn-seo-soft">' . esc_html__( 'Loading…', 'snn' ) . '</p></div></div>';
			} );
		} );
		add_action( 'admin_enqueue_scripts', function () {
			if ( self::PAGE === ( $_GET['page'] ?? '' ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				snn_logs_assets( 'snnActivity', self::state() + self::entries( array() ) );
			}
		} );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'snn/v1', '/activity', array( 'methods' => 'GET,POST', 'callback' => array( __CLASS__, 'route' ), 'permission_callback' => fn() => current_user_can( 'manage_options' ) ) );
		} );
		add_action( 'admin_post_snn_activity_csv', array( __CLASS__, 'csv' ) );
		add_action( 'wp_scheduled_delete', array( __CLASS__, 'trim' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'snn_activity';
	}

	/** Makes the table, and moves what the first version kept as posts: without IP addresses, browsers and setting values. */
	public static function ready() {
		if ( (int) get_option( 'snn_activity_db' ) < self::VERSION ) {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( 'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				time datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user varchar(60) NOT NULL DEFAULT '',
				type varchar(40) NOT NULL DEFAULT '',
				action varchar(250) NOT NULL DEFAULT '',
				object varchar(250) NOT NULL DEFAULT '',
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				details longtext NOT NULL,
				n int(10) unsigned NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				KEY time (time),
				KEY type (type),
				KEY user_id (user_id)
			) " . $wpdb->get_charset_collate() . ';' );
			update_option( 'snn_activity_db', self::VERSION, true );
		}
		if ( ! get_option( 'snn_activity_moved' ) ) {
			self::move();
		}
	}

	public static function move() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT ID, post_title, post_content, post_date_gmt FROM {$wpdb->posts} WHERE post_type = 'snn_activity_log' ORDER BY ID LIMIT 1000" );
		foreach ( $rows as $row ) {
			list( $who, $action ) = array_pad( explode( ' || ', $row->post_title, 2 ), 2, '' );
			$text                 = preg_replace( '/\n(IP Address|User Agent): [^\n]*/', '', $row->post_content );
			$text                 = preg_replace( '/\nOld Value: .*?(?=\nObject ID: |$)/s', '', $text );
			preg_match( '/\nObject ID: (\d+)/', $text, $id );
			$object = trim( preg_replace( array( '/^Object: /', '/\nObject ID: .*$/s' ), '', $text ) );
			preg_match( '/^(.*) \(ID: (\d+)\)$/', $who, $user );
			self::insert( $row->post_date_gmt, (int) ( $user[2] ?? 0 ), $user[1] ?? ( 'system' === $who ? '' : $who ), (string) get_post_meta( $row->ID, 'log_type', true ), $action, $object, (int) ( $id[1] ?? 0 ) );
		}
		$ids = implode( ',', array_map( 'intval', array_column( $rows, 'ID' ) ) );
		if ( $ids ) {
			$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($ids)" ); // phpcs:ignore WordPress.DB
			$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE ID IN ($ids)" ); // phpcs:ignore WordPress.DB
		}
		if ( count( $rows ) < 1000 ) {
			update_option( 'snn_activity_moved', 1, true );
		}
	}

	private static function insert( $time, $user_id, $user, $type, $action, $object, $object_id ) {
		global $wpdb;
		$lines = explode( "\n", trim( (string) $object ), 2 );
		return $wpdb->insert( self::table(), array(
			'time'      => $time,
			'user_id'   => $user_id,
			'user'      => mb_substr( $user, 0, 60 ),
			'type'      => substr( $type, 0, 40 ),
			'action'    => mb_substr( wp_strip_all_tags( $action ), 0, 250 ),
			'object'    => mb_substr( wp_strip_all_tags( $lines[0] ), 0, 250 ),
			'object_id' => $object_id,
			'details'   => mb_substr( trim( $lines[1] ?? '' ), 0, 20000 ),
		) );
	}

	public static function write( $action, $object, $object_id, $type ) {
		static $busy = false;
		if ( $busy ) {
			return; // Something our own writing set off.
		}
		if ( ! get_option( 'snn_activity_db' ) ) {
			self::ready();
		}
		$busy = true;
		global $wpdb;
		$user = wp_get_current_user();
		$last = $wpdb->get_row( $wpdb->prepare( 'SELECT id, time, action, object, object_id, user_id, details FROM ' . self::table() . ' WHERE type = %s AND user_id = %d ORDER BY id DESC LIMIT 1', $type, $user->ID ) ); // phpcs:ignore WordPress.DB
		$line = explode( "\n", trim( (string) $object ), 2 );
		$same = $last && $last->action === mb_substr( wp_strip_all_tags( $action ), 0, 250 ) && $last->object === mb_substr( wp_strip_all_tags( $line[0] ), 0, 250 ) && (int) $last->object_id === (int) $object_id && trim( $line[1] ?? '' ) === $last->details && strtotime( $last->time . ' UTC' ) > time() - 10 * MINUTE_IN_SECONDS;
		if ( $same ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET n = n + 1, time = %s WHERE id = %d', gmdate( 'Y-m-d H:i:s' ), $last->id ) ); // phpcs:ignore WordPress.DB
		} else {
			self::insert( gmdate( 'Y-m-d H:i:s' ), $user->ID, $user->ID ? $user->user_login : '', $type, $action, $object, (int) $object_id );
			if ( 0 === $wpdb->insert_id % 50 ) {
				self::trim();
			}
		}
		$busy = false;
	}

	public static function days() {
		return max( 1, (int) get_option( 'snn_activity_log_days', 90 ) );
	}

	/** At most this many, whatever the days say. */
	public static function most() {
		return max( 10, (int) get_option( 'snn_activity_log_limit', 10000 ) );
	}

	public static function trim() {
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE time < %s", gmdate( 'Y-m-d H:i:s', time() - self::days() * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t ORDER BY id DESC LIMIT 1 OFFSET %d", self::most() - 1 ) ); // phpcs:ignore WordPress.DB
		if ( $id ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE id < %d", $id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/* Reading */

	/** find, person (user ID, or 0 for nobody logged in), group or type, from, to (days), mark (red). */
	private static function where( array $q ) {
		global $wpdb;
		$and = array( '1=1' );
		if ( '' !== trim( (string) ( $q['find'] ?? '' ) ) ) {
			$like  = '%' . $wpdb->esc_like( trim( $q['find'] ) ) . '%';
			$and[] = $wpdb->prepare( '(action LIKE %s OR object LIKE %s OR user LIKE %s OR details LIKE %s)', $like, $like, $like, $like );
		}
		if ( '' !== (string) ( $q['person'] ?? '' ) ) {
			$and[] = $wpdb->prepare( 'user_id = %d', $q['person'] );
		}
		$kind = (string) ( $q['kind'] ?? '' );
		if ( '' !== $kind ) {
			$types = 'red' === $kind ? self::RED : array_keys( snn_get_logging_options()[ $kind ] ?? array( $kind => 1 ) );
			$and[] = "type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "')";
		}
		foreach ( array( 'from' => array( '>=', ' 00:00:00' ), 'to' => array( '<=', ' 23:59:59' ) ) as $side => $how ) {
			$day = (string) ( $q[ $side ] ?? '' );
			if ( preg_match( '/^\d{4}-\d\d-\d\d$/', $day ) ) {
				$and[] = $wpdb->prepare( "time $how[0] %s", get_gmt_from_date( $day . $how[1] ) ); // phpcs:ignore WordPress.DB
			}
		}
		return implode( ' AND ', $and );
	}

	/** One page of entries, newest first: 100 before the entry "before". */
	public static function entries( array $q, $most = 100 ) {
		global $wpdb;
		$t     = self::table();
		$where = self::where( $q );
		$all   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore WordPress.DB
		$page  = max( 0, (int) ( $q['skip'] ?? 0 ) );
		$out   = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $where ORDER BY time DESC, id DESC LIMIT %d OFFSET %d", $most, $page ) ) as $r ) { // phpcs:ignore WordPress.DB
			$out[] = array(
				'id'      => (int) $r->id,
				'day'     => get_date_from_gmt( $r->time, 'Y-m-d' ),
				'time'    => get_date_from_gmt( $r->time, get_option( 'time_format' ) ),
				'user'    => $r->user,
				'action'  => $r->action,
				'object'  => $r->object,
				'link'    => self::link( $r ),
				'details' => $r->details,
				'n'       => (int) $r->n,
				'mark'    => in_array( $r->type, self::RED, true ) ? 'red' : ( in_array( $r->type, self::YELLOW, true ) ? 'yellow' : '' ),
			);
		}
		return array( 'entries' => $out, 'all' => $all );
	}

	private static function link( $r ) {
		if ( ! $r->object_id ) {
			return '';
		}
		if ( preg_match( '/^(post|attachment|revision|featured|custom_field|reusable)_/', $r->type ) ) {
			return 'trash' !== get_post_status( (int) $r->object_id ) ? (string) get_edit_post_link( (int) $r->object_id, 'raw' ) : '';
		}
		return preg_match( '/^(user|password|email|failed|application)_/', $r->type ) && get_userdata( (int) $r->object_id ) ? (string) get_edit_user_link( (int) $r->object_id ) : '';
	}

	/** People, kinds and settings for the screen. */
	public static function state() {
		global $wpdb;
		$labels = array( 'user_activities' => __( 'People and logins', 'snn' ), 'content_activities' => __( 'Content', 'snn' ), 'comment_activities' => __( 'Comments', 'snn' ), 'system_activities' => __( 'Plugins, themes, WordPress', 'snn' ), 'security_activities' => __( 'Security', 'snn' ), 'taxonomy_activities' => __( 'Categories and tags', 'snn' ), 'database_activities' => __( 'Database', 'snn' ), 'options_activities' => __( 'Settings', 'snn' ) );
		$groups = array();
		foreach ( snn_get_logging_options() as $group => $types ) {
			foreach ( $types as $type => $label ) {
				$groups[ $group ]['types'][] = array( $type, $label, snn_is_log_type_enabled( $type ), in_array( $type, self::RED, true ) ? 'red' : ( in_array( $type, self::YELLOW, true ) ? 'yellow' : '' ) );
			}
			$groups[ $group ]['label'] = $labels[ $group ] ?? $group;
		}
		return array(
			'on'     => (bool) get_option( 'snn_activity_log_enable', 1 ),
			'days'   => self::days(),
			'most'   => self::most(),
			'groups' => $groups,
			'good'   => self::GOOD,
			'people' => array_map( fn( $r ) => array( (int) $r->user_id, $r->user_id ? $r->user : __( 'Nobody logged in', 'snn' ) ), $wpdb->get_results( 'SELECT user_id, MAX(user) AS user FROM ' . self::table() . ' GROUP BY user_id ORDER BY user' ) ), // phpcs:ignore WordPress.DB
			'csv'    => admin_url( 'admin-post.php?action=snn_activity_csv&_wpnonce=' . wp_create_nonce( 'snn_activity_csv' ) ),
		);
	}

	public static function route( WP_REST_Request $r ) {
		self::ready();
		if ( 'POST' === $r->get_method() ) {
			if ( 'clear' === $r['do'] ) {
				global $wpdb;
				$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB
			} elseif ( 'save' === $r['do'] ) {
				update_option( 'snn_activity_log_enable', rest_sanitize_boolean( $r['on'] ) ? 1 : 0 );
				update_option( 'snn_activity_log_days', min( 3650, max( 1, (int) $r['days'] ) ) );
				update_option( 'snn_activity_log_limit', min( 100000, max( 10, (int) $r['most'] ) ) );
				$on = array_map( 'strval', (array) $r['types'] );
				foreach ( snn_get_logging_options() as $types ) {
					foreach ( array_keys( $types ) as $type ) {
						update_option( 'snn_log_' . $type, in_array( $type, $on, true ) ? 1 : 0 );
					}
				}
				self::trim();
			}
			return self::state() + self::entries( array() );
		}
		return self::entries( $r->get_params() );
	}

	public static function csv() {
		check_admin_referer( 'snn_activity_csv' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '', '', 403 );
		}
		global $wpdb;
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=activity-' . wp_date( 'Y-m-d' ) . '.csv' );
		$out  = fopen( 'php://output', 'w' );
		// A spreadsheet must not take a text for a formula.
		$cell = fn( $v ) => preg_match( '/^[=+\-@\t]/', (string) $v ) ? "'" . $v : $v;
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Date', 'User', 'Action', 'Object', 'Object ID', 'Details', 'Times' ), ',', '"', '' );
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' WHERE ' . self::where( wp_unslash( $_GET ) ) . ' ORDER BY time DESC, id DESC LIMIT 100000' ) as $r ) { // phpcs:ignore WordPress.DB
			fputcsv( $out, array_map( $cell, array( get_date_from_gmt( $r->time ), $r->user, $r->action, $r->object, $r->object_id, $r->details, $r->n ) ), ',', '"', '' );
		}
		exit;
	}
}

/** Style and script of both log screens. */
function snn_logs_assets( $name, array $data ) {
	$url = fn( $file ) => array( SNN_URL . 'includes/features/' . $file, (string) filemtime( SNN_PATH . 'includes/features/' . $file ) );
	$css = $url( 'seo/assets/admin.css' );
	$own = $url( 'logs/assets/admin.css' );
	$js  = $url( 'logs/assets/admin.js' );
	wp_enqueue_style( 'snn-logs-shared', $css[0], array(), $css[1] );
	wp_enqueue_style( 'snn-logs', $own[0], array( 'snn-logs-shared' ), $own[1] );
	wp_enqueue_script( 'snn-logs', $js[0], array( 'wp-element', 'wp-api-fetch', 'wp-i18n', 'wp-url' ), $js[1], true );
	wp_set_script_translations( 'snn-logs', 'snn', SNN_PATH . 'languages' );
	wp_add_inline_script( 'snn-logs', 'window.' . $name . ' = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
}

SNN_Activity::init();

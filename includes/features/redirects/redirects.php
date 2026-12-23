<?php
/**
 * Redirects, and the addresses visitors did not find. A feature of its own: it needs nothing of SEO. Screen: SNN
 * Settings → Redirects (admin.php). A rule: from (a path; /old/* takes everything below; ~pattern is a regular
 * expression), to, and a code: 301 moved, 302 or 307 for now, 410 gone. Only counts are kept: no IP address, no browser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Redirects {

	const RULE    = 'snn_301_redirects';
	const MISSING = 'snn_404_logs';
	const CACHE   = 'snn_all_redirects_cache';
	const CODES   = array( 301, 302, 307, 410 );
	/** The most not-found addresses kept. */
	const KEEP = 300;

	private static $before = array();

	const OPTION = 'snn_redirects';

	/** auto: a page that moves redirects its old address. count: addresses not found are counted. */
	public static function settings() {
		$saved = get_option( self::OPTION );
		if ( ! is_array( $saved ) ) {
			// Not saved yet: what the older switches said.
			$log   = get_option( 'snn_404_logging_enabled', null );
			$saved = array( 'count' => ! in_array( 'snn-404-logs', snn_get_disabled_features(), true ) && ( null === $log || '1' === $log ) );
			$seo   = get_option( 'snn_seo' );
			if ( is_array( $seo ) ) {
				$saved['auto']  = $seo['auto_redirect'] ?? true;
				$saved['count'] = $saved['count'] && ( $seo['log_404'] ?? true );
			}
		}
		return array( 'auto' => (bool) ( $saved['auto'] ?? true ), 'count' => (bool) ( $saved['count'] ?? true ) );
	}

	public static function save_settings( array $patch ) {
		$next = array_map( 'rest_sanitize_boolean', array_intersect_key( $patch, array( 'auto' => 1, 'count' => 1 ) ) ) + self::settings();
		update_option( self::OPTION, $next );
	}

	/** Post types with pages of their own. */
	private static function post_types() {
		return array_values( array_diff( array_filter( get_post_types( array( 'public' => true ) ), 'is_post_type_viewable' ), array( 'attachment' ) ) );
	}

	/** An address in the language of this request (SNN Translate). */
	private static function localize( $url ) {
		return class_exists( 'SNN_TR_Front' ) && '' !== SNN_TR_Front::lang() ? SNN_TR_Front::url( $url, SNN_TR_Front::lang() ) : $url;
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'types' ) );
		add_action( 'template_redirect', array( __CLASS__, 'run' ), 0 );
		add_action( 'pre_post_update', array( __CLASS__, 'remember' ) );
		add_action( 'post_updated', array( __CLASS__, 'moved' ), 20, 3 );
		// Also when a rule is changed or deleted by something else than our own page.
		foreach ( array( 'save_post_' . self::RULE, 'deleted_post_' . self::RULE ) as $hook ) {
			add_action( $hook, function () {
				delete_transient( self::CACHE );
			} );
		}
		add_action( 'template_redirect', array( __CLASS__, 'note_missing' ), 99 );
		// Rows of the older per-visit logs hold IP addresses: they run out after their 30 days.
		add_action( 'snn_cleanup_redirect_logs_cron', array( __CLASS__, 'drop_old_logs' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule' ) );
	}

	public static function types() {
		foreach ( array( self::RULE, self::MISSING ) as $type ) {
			register_post_type( $type, array( 'public' => false, 'show_ui' => false, 'rewrite' => false, 'supports' => array( 'title' ), 'can_export' => self::RULE === $type ) );
		}
	}

	/* Rules */

	/** An address as a rule's path: no domain, no folder of the site, decoded, lower case, no slash at the end. */
	public static function path( $url ) {
		$url  = trim( (string) $url );
		$url  = preg_replace( '#^https?://[^/]+#i', '', $url );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home && ( $url === $home || 0 === strpos( $url, $home . '/' ) ) ) {
			$url = substr( $url, strlen( $home ) );
		}
		$url = '/' . ltrim( rawurldecode( $url ), '/' );
		return mb_strtolower( '/' === $url ? $url : rtrim( $url, '/' ), 'UTF-8' );
	}

	/** All rules, newest first: list of array( id, from, to, code, hits, last ). */
	public static function all() {
		$out = array();
		foreach ( get_posts( array( 'post_type' => self::RULE, 'posts_per_page' => -1, 'post_status' => 'publish', 'orderby' => 'ID' ) ) as $post ) {
			$code  = (int) get_post_meta( $post->ID, 'redirect_code', true );
			$out[] = array(
				'id'   => $post->ID,
				'from' => (string) get_post_meta( $post->ID, 'redirect_from', true ),
				'to'   => (string) get_post_meta( $post->ID, 'redirect_to', true ),
				'code' => $code ? $code : 301,
				'hits' => (int) get_post_meta( $post->ID, 'redirect_clicks', true ),
				'last' => (string) get_post_meta( $post->ID, 'last_used', true ),
			);
		}
		return $out;
	}

	private static function flush() {
		delete_transient( self::CACHE );
	}

	/** What a request needs: exact paths, folders (longest first) and patterns. */
	private static function table() {
		$table = get_transient( self::CACHE );
		if ( ! is_array( $table ) || ! isset( $table['exact'] ) ) {
			$table = array( 'exact' => array(), 'folder' => array(), 'pattern' => array() );
			foreach ( self::all() as $r ) {
				$row = array( $r['id'], $r['to'], $r['code'] );
				if ( '~' === ( $r['from'][0] ?? '' ) ) {
					$table['pattern'][ substr( $r['from'], 1 ) ] = $row;
				} elseif ( '/*' === substr( $r['from'], -2 ) ) {
					$table['folder'][ self::path( substr( $r['from'], 0, -2 ) ) ] = $row;
				} else {
					$table['exact'][ self::path( $r['from'] ) ] = $row;
				}
			}
			uksort( $table['folder'], function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			} );
			set_transient( self::CACHE, $table, 12 * HOUR_IN_SECONDS );
		}
		return $table;
	}

	/** The rule for a path (with or without a query): array( id, target, code ) or null. */
	public static function match( $uri ) {
		$table = self::table();
		$parts = explode( '?', (string) $uri, 2 );
		$path  = self::path( $parts[0] );
		$query = $parts[1] ?? '';
		if ( '' !== $query && isset( $table['exact'][ $path . '?' . $query ] ) ) {
			return $table['exact'][ $path . '?' . $query ];
		}
		$row = $table['exact'][ $path ] ?? null;
		if ( ! $row ) {
			foreach ( $table['folder'] as $from => $rule ) {
				if ( $path !== $from && 0 !== strpos( $path, '/' === $from ? '/' : $from . '/' ) ) {
					continue;
				}
				$rest = ltrim( substr( $path, strlen( $from ) ), '/' );
				if ( false !== strpos( $rest, '..' ) ) {
					continue;
				}
				// Only a target with /* keeps the rest of the address... and so did every older rule.
				$rule[1] = rtrim( preg_replace( '#/\*$#', '', $rule[1] ), '/' ) . ( '' !== $rest ? '/' . $rest : '/' );
				$row     = $rule;
				break;
			}
		}
		if ( ! $row ) {
			foreach ( $table['pattern'] as $pattern => $rule ) {
				$regex = '~' . str_replace( '~', '\~', $pattern ) . '~iu';
				if ( @preg_match( $regex, $path, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- the owner's pattern.
					$rule[1] = preg_replace_callback( '/\$(\d)/', function ( $n ) use ( $m ) {
						return $m[ (int) $n[1] ] ?? '';
					}, $rule[1] );
					$row = $rule;
					break;
				}
			}
		}
		if ( $row && '' !== $query && 410 !== $row[2] ) {
			$row[1] .= ( false !== strpos( $row[1], '?' ) ? '&' : '?' ) . $query;
		}
		return $row;
	}

	/** A target as a full address: paths belong to this site. */
	private static function target( $to ) {
		return preg_match( '#^https?://#i', $to ) ? $to : self::localize( home_url( '/' . ltrim( $to, '/' ) ) );
	}

	public static function run() {
		if ( is_admin() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri = wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$row = self::match( $uri );
		if ( ! $row ) {
			return;
		}
		list( $id, $to, $code ) = $row;
		if ( 410 !== $code ) {
			$url = self::target( $to );
			if ( self::path( strtok( $url, '?' ) ) === self::path( strtok( $uri, '?' ) ) && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				return; // Onto itself: never.
			}
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = 'redirect_clicks'", $id ) );
		if ( current_time( 'Y-m-d' ) !== get_post_meta( $id, 'last_used', true ) ) {
			update_post_meta( $id, 'last_used', current_time( 'Y-m-d' ) );
		}
		if ( 410 === $code ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 410 );
			nocache_headers();
			return;
		}
		header( 'Cache-Control: max-age=' . ( 301 === $code ? HOUR_IN_SECONDS : 0 ) );
		wp_redirect( $url, $code, 'SNN' ); // phpcs:ignore WordPress.Security.SafeRedirect -- targets are the owner's.
		exit;
	}

	/** Adds or changes a rule. Returns the rule's id or a WP_Error that says what is wrong. */
	public static function save( $from, $to, $code = 301, $id = 0 ) {
		$code    = in_array( (int) $code, self::CODES, true ) ? (int) $code : 301;
		$from    = trim( sanitize_text_field( rawurldecode( (string) $from ) ) );
		$to      = 410 === $code ? '' : trim( esc_url_raw( trim( (string) $to ) ) );
		$pattern = '~' === ( $from[0] ?? '' );
		$fail    = function ( $text ) {
			return new WP_Error( 'snn_redirect', $text, array( 'status' => 400 ) );
		};
		if ( '' === $from || '~' === $from ) {
			return $fail( __( 'Enter the old address.', 'snn' ) );
		}
		if ( $pattern ) {
			if ( false === @preg_match( '~' . str_replace( '~', '\~', substr( $from, 1 ) ) . '~iu', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return $fail( __( 'This pattern cannot be read. Check the brackets.', 'snn' ) );
			}
		} else {
			$from = '/*' === substr( $from, -2 ) ? rtrim( self::path( substr( $from, 0, -2 ) ), '/' ) . '/*' : self::path( $from );
			if ( '/' === $from || '/*' === $from ) {
				return $fail( __( 'The home page cannot be redirected here.', 'snn' ) );
			}
		}
		if ( 410 !== $code ) {
			if ( '' === $to || ! preg_match( '#^(https?://|/)#i', $to ) ) {
				return $fail( __( 'Enter the new address: a path such as /new/, or a full address.', 'snn' ) );
			}
			$home = home_url( '/' );
			$to   = 0 === strpos( $to, $home ) ? '/' . substr( $to, strlen( $home ) ) : $to;
		}
		foreach ( self::all() as $r ) {
			if ( $r['from'] === $from && $r['id'] !== (int) $id ) {
				return $fail( __( 'There is already a redirect for this address.', 'snn' ) );
			}
		}
		if ( ! $pattern && 410 !== $code && self::loops( $from, $to, (int) $id ) ) {
			return $fail( __( 'This would send visitors in a circle.', 'snn' ) );
		}
		if ( $id ) {
			if ( self::RULE !== get_post_type( $id ) ) {
				return $fail( __( 'This redirect no longer exists.', 'snn' ) );
			}
			wp_update_post( array( 'ID' => $id, 'post_title' => $from ) );
		} else {
			$id = wp_insert_post( array( 'post_type' => self::RULE, 'post_status' => 'publish', 'post_title' => $from ) );
			update_post_meta( $id, 'redirect_clicks', 0 );
			update_post_meta( $id, 'created_date', current_time( 'mysql' ) );
		}
		update_post_meta( $id, 'redirect_from', wp_slash( $from ) );
		update_post_meta( $id, 'redirect_to', wp_slash( $to ) );
		update_post_meta( $id, 'redirect_code', $code );
		self::flush();
		self::forget( $from );
		return (int) $id;
	}

	/** Would the rule come back to its own address, through the other rules? */
	private static function loops( $from, $to, $id ) {
		$map = array();
		foreach ( self::all() as $r ) {
			if ( $r['id'] !== $id && 410 !== $r['code'] ) {
				$map[ $r['from'] ] = $r['to'];
			}
		}
		$home   = wp_parse_url( home_url(), PHP_URL_HOST );
		$folder = '/*' === substr( $from, -2 ) ? substr( $from, 0, -1 ) : '';
		for ( $i = 0; $i < 10; $i++ ) {
			$host = wp_parse_url( $to, PHP_URL_HOST );
			if ( $host && $host !== $home ) {
				return false;
			}
			$path = self::path( strtok( $to, '?' ) );
			if ( $path === $from || ( '' !== $folder && 0 === strpos( $path . '/', $folder ) ) ) {
				return true;
			}
			if ( ! isset( $map[ $path ] ) ) {
				return false;
			}
			$to = $map[ $path ];
		}
		return true;
	}

	public static function delete( $id ) {
		if ( self::RULE === get_post_type( $id ) ) {
			wp_delete_post( $id, true );
			self::flush();
		}
	}

	/* A page got another address: the old one leads to it. */

	public static function remember( $id ) {
		if ( 'publish' === get_post_status( $id ) && in_array( get_post_type( $id ), self::post_types(), true ) ) {
			self::$before[ $id ] = get_permalink( $id );
		}
	}

	public static function moved( $id, $after, $before ) {
		$old = self::$before[ $id ] ?? '';
		unset( self::$before[ $id ] );
		if ( '' === $old || ! self::settings()['auto'] || 'publish' !== $after->post_status || wp_is_post_revision( $id ) ) {
			return;
		}
		$new = get_permalink( $id );
		if ( $new === $old || false !== strpos( $old . $new, '?' ) || self::path( $new ) === self::path( $old ) || ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $id ) ) {
			return;
		}
		$from = self::path( $old );
		$to   = self::path( $new );
		$path = user_trailingslashit( $to );
		foreach ( self::all() as $r ) {
			if ( $r['from'] === $to || $r['from'] === $from || ( $r['from'] === $to . '/*' ) ) {
				self::delete( $r['id'] ); // The new address is a page again.
			} elseif ( ! preg_match( '#^https?://#i', $r['to'] ) && '' !== $r['to'] && self::path( $r['to'] ) === $from ) {
				update_post_meta( $r['id'], 'redirect_to', wp_slash( $path ) ); // No chain of redirects.
			}
		}
		self::flush();
		self::save( $from, $path );
		if ( is_post_type_hierarchical( $after->post_type ) && get_children( array( 'post_parent' => $id, 'post_type' => $after->post_type, 'numberposts' => 1 ) ) ) {
			self::save( $from . '/*', $to . '/*' );
		}
	}

	/* Not found */

	/** Probes of robots looking for weak spots are no lost visitors. */
	private static function is_probe( $path ) {
		return (bool) preg_match( '#\.(php\d?|asp|aspx|jsp|cgi|env|git|sql|bak|zip|gz|rar|ini|log|ya?ml|sh|exe|map|well-known)\b|/(wp-(admin|includes|content/plugins)|\.|cgi-bin|vendor|xmlrpc|autodiscover)#i', $path );
	}

	public static function note_missing() {
		if ( ! is_404() || ! self::settings()['count'] || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || is_user_logged_in() && isset( $_GET['preview'] ) || 410 === http_response_code() ) {
			return;
		}
		$path = self::path( strtok( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), '?' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( strlen( $path ) > 300 || self::is_probe( $path ) || ! mb_check_encoding( $path, 'UTF-8' ) ) {
			return;
		}
		$path = sanitize_text_field( $path );
		$row  = self::find_missing( $path );
		if ( ! $row ) {
			self::trim_missing( self::KEEP - 1 );
			$row = wp_insert_post( array( 'post_type' => self::MISSING, 'post_status' => 'private', 'post_title' => wp_slash( $path ), 'post_name' => 'm' . md5( $path ) ) );
			if ( ! $row ) {
				return;
			}
			update_post_meta( $row, 'hits', 0 );
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = 'hits'", $row ) );
		wp_cache_delete( $row, 'post_meta' );
		update_post_meta( $row, 'last', current_time( 'Y-m-d' ) );
		$from = strtok( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ), '?' );
		if ( $from ) {
			update_post_meta( $row, 'referrer', wp_slash( $from ) );
		}
	}

	private static function find_missing( $path ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s LIMIT 1", self::MISSING, 'm' . md5( $path ) ) );
	}

	/** Makes room: the entries not asked for the longest go first. */
	private static function trim_missing( $keep ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'last' WHERE p.post_type = %s ORDER BY m.meta_value DESC, p.ID DESC LIMIT %d, 500", self::MISSING, $keep ) );
		foreach ( $ids as $id ) {
			self::delete_missing( $id );
		}
	}

	private static function delete_missing( $id ) {
		if ( self::MISSING === get_post_type( $id ) ) {
			wp_delete_post( $id, true );
		}
	}

	public static function forget( $path ) {
		$id = self::find_missing( self::path( $path ) );
		if ( $id ) {
			self::delete_missing( $id );
		}
	}

	public static function clear_missing() {
		self::trim_missing( 0 );
	}

	/** The list, most asked for first, each with the page it probably meant. */
	public static function missing( $limit = 100 ) {
		$out = array();
		foreach ( get_posts( array( 'post_type' => self::MISSING, 'post_status' => 'private', 'posts_per_page' => self::KEEP, 'name__like' => '' ) ) as $post ) {
			$hits = (int) get_post_meta( $post->ID, 'hits', true );
			if ( $hits ) {
				$out[] = array( 'path' => $post->post_title, 'hits' => $hits, 'last' => (string) get_post_meta( $post->ID, 'last', true ), 'referrer' => (string) get_post_meta( $post->ID, 'referrer', true ) );
			}
		}
		usort( $out, function ( $a, $b ) {
			return $b['hits'] <=> $a['hits'];
		} );
		$out = array_slice( $out, 0, $limit );
		foreach ( $out as &$row ) {
			$row['suggest'] = self::suggest( $row['path'] );
		}
		return $out;
	}

	/** The published page whose address is most alike, or ''. */
	public static function suggest( $path ) {
		static $pages = null;
		if ( null === $pages ) {
			global $wpdb;
			$types = self::post_types();
			$pages = $types ? $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ') ORDER BY post_modified DESC LIMIT 3000', $types ) ) : array(); // phpcs:ignore WordPress.DB
		}
		$slug = sanitize_title( basename( $path ) );
		$best = 0;
		$id   = 0;
		if ( strlen( $slug ) > 2 ) {
			foreach ( $pages as $page ) {
				similar_text( $slug, $page->post_name, $score );
				// "orbit-landing" for "orbit": one address begins with the other, at a word.
				if ( strlen( $page->post_name ) > 3 && strlen( $slug ) > 3 && ( 0 === strpos( $slug . '-', $page->post_name . '-' ) || 0 === strpos( $page->post_name . '-', $slug . '-' ) ) ) {
					$score = max( $score, 75 );
				}
				if ( $score > $best ) {
					$best = $score;
					$id   = (int) $page->ID;
				}
			}
		}
		return $best >= 70 ? user_trailingslashit( self::path( get_permalink( $id ) ) ) : '';
	}

	/** The same for the page being asked for, as a full address: the 404 template's "Did you mean". */
	public static function suggested_page() {
		static $url = null;
		if ( null === $url ) {
			$path = self::path( strtok( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), '?' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$to   = strlen( $path ) > 300 || self::is_probe( $path ) || 410 === http_response_code() ? '' : self::suggest( $path );
			$url  = '' === $to ? '' : self::target( $to );
		}
		return $url;
	}

	/* The older logs */

	private static function old_logs() {
		global $wpdb;
		return $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'snn_redirect_logs' OR ( p.post_type = '" . self::MISSING . "' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = 'ip_address' ) ) LIMIT 2000" );
	}

	public static function schedule() {
		$hook = 'snn_cleanup_redirect_logs_cron';
		if ( get_option( 'snn_seo_old_logs_gone' ) ) {
			wp_clear_scheduled_hook( $hook );
		} elseif ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time(), 'daily', $hook );
		}
	}

	public static function drop_old_logs() {
		global $wpdb;
		$ids = self::old_logs();
		if ( ! $ids ) {
			update_option( 'snn_seo_old_logs_gone', 1, false );
			return;
		}
		$limit = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * max( 1, (int) get_option( 'snn_days_to_keep_logs', 30 ) ) );
		foreach ( $ids as $id ) {
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE ID = %d AND post_date_gmt < %s AND post_type IN ('snn_redirect_logs', 'snn_404_logs')", $id, $limit ) );
			if ( $deleted ) {
				$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $id ) );
				clean_post_cache( (int) $id );
			}
		}
	}
}

require_once __DIR__ . '/admin.php';
SNN_Redirects::init();
SNN_Redirects_Admin::init();

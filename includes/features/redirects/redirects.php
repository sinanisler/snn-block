<?php
/**
 * Redirects, and the addresses visitors did not find. A feature of its own: it needs nothing of SEO. Screen: SNN
 * Settings → Redirects (admin.php). A rule: from (a path; /old/* takes everything below; ~pattern is a regular
 * expression), to, and a code: 301 moved, 302 or 307 for now, 410 gone. Only counts are kept: no IP address, no browser.
 * Docs: docs/redirects.md.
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
	/** Addresses that are never listed again (option, list of paths). */
	const IGNORED = 'snn_redirects_ignored';
	const WEEKLY  = 'snn_redirects_weekly';
	/** The weekly mail names an address that people missed more often than this. */
	const OFTEN = 10;

	/** All rules of this request: read once, forgotten after every change. */
	private static $all   = null;
	private static $table = null;

	private static $before = array();

	const OPTION = 'snn_redirects';

	/** auto: a page that moves redirects its old address. count: addresses not found are counted. mail: the weekly mail. */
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
		return array( 'auto' => (bool) ( $saved['auto'] ?? true ), 'count' => (bool) ( $saved['count'] ?? true ), 'mail' => (bool) ( $saved['mail'] ?? false ) );
	}

	public static function save_settings( array $patch ) {
		$next = array_map( 'rest_sanitize_boolean', array_intersect_key( $patch, array( 'auto' => 1, 'count' => 1, 'mail' => 1 ) ) ) + self::settings();
		update_option( self::OPTION, $next );
		self::plan_mail();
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
		add_action( 'wp_after_insert_post', array( __CLASS__, 'solved' ), 10, 2 );
		add_action( self::WEEKLY, array( __CLASS__, 'mail' ) );
		// Also when a rule is changed or deleted by something else than our own page.
		foreach ( array( 'save_post_' . self::RULE, 'deleted_post_' . self::RULE ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ) );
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

	/** An address with its query, as rules are compared: the query in any case too, and with or without a slash before it. */
	public static function key( $url ) {
		$parts = explode( '?', trim( (string) $url ), 2 );
		return self::path( $parts[0] ) . ( isset( $parts[1] ) && '' !== $parts[1] ? '?' . mb_strtolower( rawurldecode( $parts[1] ), 'UTF-8' ) : '' );
	}

	/** All rules, newest first: list of array( id, from, to, code, hits, last ). */
	public static function all() {
		if ( null !== self::$all ) {
			return self::$all;
		}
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
		self::$all = $out;
		return $out;
	}

	public static function flush() {
		self::$all   = null;
		self::$table = null;
		delete_transient( self::CACHE );
	}

	/** What a request needs: exact paths, folders (longest first) and patterns. */
	private static function table() {
		if ( null !== self::$table ) {
			return self::$table;
		}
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
					$table['exact'][ self::key( $r['from'] ) ] = $row;
				}
			}
			uksort( $table['folder'], function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			} );
			set_transient( self::CACHE, $table, 12 * HOUR_IN_SECONDS );
		}
		self::$table = $table;
		return $table;
	}

	/** The rule for a path (with or without a query): array( id, target, code ) or null. */
	public static function match( $uri ) {
		$table = self::table();
		$parts = explode( '?', (string) $uri, 2 );
		$path  = self::path( $parts[0] );
		$query = $parts[1] ?? '';
		$whole = self::key( $uri );
		if ( $whole !== $path && isset( $table['exact'][ $whole ] ) ) {
			return $table['exact'][ $whole ];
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

	/** The Redirects screen asks whether an address works: no visit. Cloudflare turns its HEAD into GET for files, so the source counts too. */
	private static function is_check() {
		return 'HEAD' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 0 === strpos( (string) wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ), admin_url() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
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
			if ( self::key( $url ) === self::key( $uri ) && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				return; // Onto itself: never.
			}
		}
		if ( ! self::is_check() ) {
			global $wpdb;
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = 'redirect_clicks'", $id ) );
			if ( current_time( 'Y-m-d' ) !== get_post_meta( $id, 'last_used', true ) ) {
				update_post_meta( $id, 'last_used', current_time( 'Y-m-d' ) );
			}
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
			$parts = explode( '?', $from, 2 );
			$from  = '/*' === substr( $from, -2 ) ? rtrim( self::path( substr( $from, 0, -2 ) ), '/' ) . '/*' : self::path( $parts[0] ) . ( '' !== ( $parts[1] ?? '' ) ? '?' . $parts[1] : '' );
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
		$same = $pattern ? $from : self::key( $from );
		foreach ( self::all() as $r ) {
			if ( $r['id'] !== (int) $id && ( $r['from'] === $from || ( '~' !== ( $r['from'][0] ?? '' ) && self::key( $r['from'] ) === $same ) ) ) {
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
			update_post_meta( $id, 'redirect_from', wp_slash( $from ) );
			update_post_meta( $id, 'redirect_to', wp_slash( $to ) );
			update_post_meta( $id, 'redirect_code', $code );
			self::flush();
		} else {
			$known = self::all();
			$id    = wp_insert_post( array(
				'post_type'   => self::RULE,
				'post_status' => 'publish',
				'post_title'  => wp_slash( $from ),
				'meta_input'  => array( 'redirect_clicks' => 0, 'created_date' => current_time( 'mysql' ), 'redirect_from' => wp_slash( $from ), 'redirect_to' => wp_slash( $to ), 'redirect_code' => $code ),
			) );
			self::flush();
			// The list is still right with the new one on top: an import does not read it again for every line.
			array_unshift( $known, array( 'id' => (int) $id, 'from' => $from, 'to' => $to, 'code' => $code, 'hits' => 0, 'last' => '' ) );
			self::$all = $known;
		}
		self::forget( $from );
		return (int) $id;
	}

	/**
	 * Where a rule's target leads when other rules take over from there: array( the last address, how many more steps ),
	 * or null when the target is no redirect itself. The last address is '' when it ends at "gone" (410).
	 */
	public static function chain( $to ) {
		if ( '' === $to || preg_match( '#/\*$|\$\d#', $to ) ) {
			return null; // Folders and patterns lead to many addresses.
		}
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		$steps = 0;
		while ( $steps < 10 ) {
			$host = wp_parse_url( $to, PHP_URL_HOST );
			$row  = $host && $host !== $home ? null : self::match( $to );
			// A redirect "for now" may end tomorrow: nobody should pass it by.
			if ( ! $row || in_array( $row[2], array( 302, 307 ), true ) || self::key( $row[1] ) === self::key( $to ) && 410 !== $row[2] ) {
				break;
			}
			++$steps;
			$to = 410 === $row[2] ? '' : $row[1];
			if ( '' === $to ) {
				break;
			}
		}
		return $steps ? array( $to, $steps ) : null;
	}

	/** Lets rules lead straight to the last address of their chain. Returns how many were changed. */
	public static function shorten( array $ids ) {
		$done = 0;
		foreach ( self::all() as $r ) {
			$end = in_array( $r['id'], array_map( 'intval', $ids ), true ) && 410 !== $r['code'] ? self::chain( $r['to'] ) : null;
			if ( $end && '' !== $end[0] ) {
				update_post_meta( $r['id'], 'redirect_to', wp_slash( $end[0] ) );
				++$done;
			}
		}
		self::flush();
		return $done;
	}

	/** What an address does: array( rule or null, the last address, steps ). */
	public static function trace( $address ) {
		$home = wp_parse_url( home_url() );
		$host = wp_parse_url( $address, PHP_URL_HOST );
		if ( $host && $host !== $home['host'] ) {
			return array( 'rule' => null, 'to' => '', 'steps' => 0, 'elsewhere' => true );
		}
		$row  = self::match( $address );
		$rule = $row ? current( array_filter( self::all(), fn( $r ) => $r['id'] === $row[0] ) ) : null;
		$end  = $row && 410 !== $row[2] ? self::chain( $row[1] ) : null;
		return array( 'rule' => $rule ? $rule : null, 'to' => $row ? ( $end ? $end[0] : ( 410 === $row[2] ? '' : $row[1] ) ) : '', 'steps' => $row ? 1 + ( $end ? $end[1] : 0 ) : 0 );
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
		if ( ! is_404() || ! self::settings()['count'] || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || self::is_check() || is_user_logged_in() && isset( $_GET['preview'] ) || 410 === http_response_code() ) {
			return;
		}
		$path = self::path( strtok( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), '?' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( strlen( $path ) > 300 || self::is_probe( $path ) || ! mb_check_encoding( $path, 'UTF-8' ) ) {
			return;
		}
		$path = sanitize_text_field( $path );
		if ( in_array( $path, self::ignored(), true ) ) {
			return;
		}
		$row = self::find_missing( $path );
		if ( ! $row ) {
			self::trim_missing( self::KEEP - 1 );
			$row = wp_insert_post( array( 'post_type' => self::MISSING, 'post_status' => 'private', 'post_title' => wp_slash( $path ), 'post_name' => 'm' . md5( $path ) ) );
			if ( ! $row ) {
				return;
			}
			update_post_meta( $row, 'hits', 0 );
			update_post_meta( $row, 'bots', 0 );
		}
		// Search engines and other robots are counted apart. Which one it was is not kept.
		$robot = self::is_robot( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $robot ) {
			add_post_meta( $row, 'bots', 0, true ); // Entries from before had no such count.
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = %s", $row, $robot ? 'bots' : 'hits' ) );
		wp_cache_delete( $row, 'post_meta' );
		update_post_meta( $row, 'last', current_time( 'Y-m-d' ) );
		$from = strtok( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ), '?' );
		// A link on the own website is the fault to repair: a source elsewhere does not push it aside.
		if ( $from && ( self::is_own( $from ) || ! self::is_own( (string) get_post_meta( $row, 'referrer', true ) ) ) ) {
			update_post_meta( $row, 'referrer', wp_slash( $from ) );
		}
	}

	private static function is_own( $url ) {
		return '' !== $url && 0 === stripos( $url, home_url( '/' ) );
	}

	/** A robot by what it calls itself. No name at all is a robot too. */
	public static function is_robot( $agent ) {
		return '' === trim( $agent ) || (bool) preg_match( '~(?<!cu)bot\b|bot[/;_-]|crawl|spider|slurp|facebookexternalhit|bingpreview|curl|wget|python|java/|okhttp|go-http|headlesschrome|lighthouse|monitor|uptime|feedfetcher|scrapy|httpclient|libwww|axios|node-fetch~i', $agent );
	}

	/** Files browsers and robots ask for by themselves, and files in general: hardly ever a lost visitor. */
	private static function is_file( $path ) {
		return (bool) preg_match( '#/(apple-touch-icon|favicon|browserconfig|robots\.txt|site\.webmanifest|manifest\.json)|\.(jpe?g|png|gif|webp|avif|svg|ico|css|js|json|xml|txt|woff2?|ttf|mp4|webm|mp3)$#i', $path );
	}

	/* Addresses to leave out */

	public static function ignored() {
		return array_values( array_filter( (array) get_option( self::IGNORED, array() ), 'is_string' ) );
	}

	/** Never list these again. The newest 1,000 are kept. */
	public static function ignore( array $paths ) {
		$paths = array_map( fn( $p ) => sanitize_text_field( self::path( $p ) ), $paths );
		update_option( self::IGNORED, array_slice( array_values( array_unique( array_merge( $paths, self::ignored() ) ) ), 0, 1000 ), false );
		array_map( array( __CLASS__, 'forget' ), $paths );
	}

	public static function unignore( $path ) {
		update_option( self::IGNORED, array_values( array_diff( self::ignored(), array( $path ) ) ), false );
	}

	/** A published page answers under its address: it is not missing any more. */
	public static function solved( $id, $post ) {
		if ( 'publish' === $post->post_status && ! wp_is_post_revision( $id ) && in_array( $post->post_type, self::post_types(), true ) ) {
			self::forget( (string) get_permalink( $id ) );
		}
	}

	/* The weekly mail */

	private static function plan_mail() {
		$next = wp_next_scheduled( self::WEEKLY );
		if ( self::settings()['mail'] && ! $next ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', self::WEEKLY );
		} elseif ( ! self::settings()['mail'] && $next ) {
			wp_clear_scheduled_hook( self::WEEKLY );
		}
	}

	/** Names the addresses people missed more than OFTEN times since the last mail. Nothing to tell: no mail. */
	public static function mail() {
		if ( ! self::settings()['mail'] || ! self::settings()['count'] ) {
			return false;
		}
		$lines = array();
		foreach ( self::missing() as $m ) {
			$new = $m['hits'] - (int) get_post_meta( $m['id'], 'told', true );
			update_post_meta( $m['id'], 'told', $m['hits'] );
			if ( 'bots' !== $m['group'] && $new > self::OFTEN ) {
				/* translators: 1: address, 2: number of visits */
				$lines[] = sprintf( _n( '%1$s: %2$d visit', '%1$s: %2$d visits', $new, 'snn' ), $m['path'], $new ) . ( $m['suggest'] ? ' (' . sprintf( /* translators: %s: address */ __( 'probably meant: %s', 'snn' ), $m['suggest'] ) . ')' : '' );
			}
		}
		if ( ! $lines ) {
			return false;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return wp_mail(
			get_option( 'admin_email' ),
			/* translators: %s: name of the website */
			sprintf( __( '%s: pages that visitors did not find', 'snn' ), $site ),
			__( 'These addresses were asked for often since the last mail, but do not exist:', 'snn' ) . "\n\n" . implode( "\n", $lines ) . "\n\n" . __( 'Make a redirect for them:', 'snn' ) . ' ' . admin_url( 'admin.php?page=snn-301-redirects' )
		);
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

	/** The page a link stands on: array( title, edit link, view link ). */
	private static function source( $url ) {
		$id = self::path( $url ) === self::path( home_url( '/' ) ) ? (int) get_option( 'page_on_front' ) : url_to_postid( $url );
		return array( 'title' => $id ? get_the_title( $id ) : self::path( $url ), 'edit' => $id ? (string) get_edit_post_link( $id, 'raw' ) : '', 'url' => $url );
	}

	/**
	 * The list, most asked for first. group: "own" (a link on this website), "people", or "bots" (robots only, and files).
	 * Each with the page it probably meant.
	 */
	public static function missing( $limit = self::KEEP ) {
		$out = array();
		foreach ( get_posts( array( 'post_type' => self::MISSING, 'post_status' => 'private', 'posts_per_page' => self::KEEP, 'name__like' => '' ) ) as $post ) {
			$hits = (int) get_post_meta( $post->ID, 'hits', true );
			$bots = (int) get_post_meta( $post->ID, 'bots', true );
			if ( $hits + $bots ) {
				$from  = (string) get_post_meta( $post->ID, 'referrer', true );
				$own   = self::is_own( $from );
				$path  = $post->post_title;
				$group = $own && ! preg_match( '#/(apple-touch-icon|favicon)#', $path ) ? 'own' : ( ! $hits || self::is_file( $path ) ? 'bots' : 'people' );
				$out[] = array( 'id' => $post->ID, 'path' => $path, 'hits' => $hits, 'bots' => $bots, 'last' => (string) get_post_meta( $post->ID, 'last', true ), 'referrer' => $from, 'group' => $group, 'source' => 'own' === $group ? self::source( $from ) : null );
			}
		}
		usort( $out, function ( $a, $b ) {
			return array( $b['hits'], $b['bots'], $b['last'] ) <=> array( $a['hits'], $a['bots'], $a['last'] );
		} );
		$out = array_slice( $out, 0, $limit );
		foreach ( $out as &$row ) {
			$row['suggest'] = 'bots' === $row['group'] ? '' : self::suggest( $row['path'] );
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
				// Too different in length to reach 70: not worth comparing.
				if ( min( strlen( $slug ), strlen( $page->post_name ) ) < 0.35 * ( strlen( $slug ) + strlen( $page->post_name ) ) && 0 !== strpos( $slug . '-', $page->post_name . '-' ) && 0 !== strpos( $page->post_name . '-', $slug . '-' ) ) {
					continue;
				}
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

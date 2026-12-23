<?php
/**
 * Too many wrong passwords from one address: no login from there for some hours, whatever form or way is used
 * (wp-login.php, WooCommerce, XML-RPC). Addresses are kept only as long as they count: option snn_login_limit.
 * Emergency: define( 'SNN_DISABLE_LOGIN_LIMIT', true ) in wp-config.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Login_Limit {

	const OPTION = 'snn_login_limit';
	const MOST   = 1000;

	/** Cloudflare's servers (cloudflare.com/ips, 23 Dec 2026). */
	const CLOUDFLARE = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );

	public static function init() {
		add_filter( 'authenticate', array( __CLASS__, 'gate' ), 99, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'failed' ), 10, 2 );
		add_action( 'wp_login', array( __CLASS__, 'forget_visitor' ) );
		add_action( 'after_password_reset', array( __CLASS__, 'forget_visitor' ) );
		add_filter( 'login_errors', array( __CLASS__, 'tries_left' ) );
		add_action( 'wp_scheduled_delete', array( __CLASS__, 'clean' ) );
		add_action( 'admin_post_snn_unblock', array( __CLASS__, 'unblock' ) );
	}

	private static function options() {
		$o = get_option( 'snn_security_options' );
		return is_array( $o ) ? $o : array();
	}

	public static function on() {
		return ! empty( self::options()['enable_limit_login'] ) && ! ( defined( 'SNN_DISABLE_LOGIN_LIMIT' ) && SNN_DISABLE_LOGIN_LIMIT );
	}

	public static function tries() {
		return max( 1, (int) ( self::options()['max_login_attempts'] ?? 0 ) ? (int) self::options()['max_login_attempts'] : 5 );
	}

	public static function hours() {
		return max( 1, (int) ( self::options()['login_reset_time'] ?? 0 ) ? (int) self::options()['login_reset_time'] : 24 );
	}

	/* Whose address */

	private static function inside( $ip, $range ) {
		list( $net, $bits ) = explode( '/', $range );
		$a = inet_pton( $ip );
		$b = inet_pton( $net );
		if ( strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bytes = intdiv( (int) $bits, 8 );
		$rest  = (int) $bits % 8;
		return 0 === strncmp( $a, $b, $bytes ) && ( ! $rest || ( ord( $a[ $bytes ] ) >> ( 8 - $rest ) ) === ( ord( $b[ $bytes ] ) >> ( 8 - $rest ) ) );
	}

	private static function is_cloudflare( $ip ) {
		foreach ( self::CLOUDFLARE as $range ) {
			if ( self::inside( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The visitor's own address. Headers can be made up, so they count only when the connection comes from a server that
	 * writes them itself: a proxy on this machine or in its private network, and Cloudflare.
	 */
	public static function client_ip() {
		$valid = function ( $ip ) {
			$ip = trim( (string) $ip );
			$ip = 0 === stripos( $ip, '::ffff:' ) && strpos( $ip, '.' ) ? substr( $ip, 7 ) : $ip;
			return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		};
		$ip    = $valid( $_SERVER['REMOTE_ADDR'] ?? '' );
		if ( '' !== $ip && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			// The proxy beside us added the last entry.
			$list = explode( ',', (string) ( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) );
			$last = $valid( end( $list ) );
			$ip   = '' !== $last ? $last : $ip;
		}
		if ( '' !== $ip && self::is_cloudflare( $ip ) ) {
			$real = $valid( $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '' );
			$ip   = '' !== $real ? $real : $ip;
		}
		return (string) apply_filters( 'snn_client_ip', $ip );
	}

	/** What is counted: an IPv4 address, or the first half of an IPv6 address (one connection has all of the rest). */
	private static function id( $ip ) {
		$raw = '' === $ip ? false : inet_pton( $ip );
		return false === $raw ? '' : ( 16 === strlen( $raw ) ? inet_ntop( substr( $raw, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64' : $ip );
	}

	/* The list: address => array( n: wrong passwords, t: last one, b: blocked until, or 0 ) */

	private static function pruned( $list ) {
		$old  = time() - self::hours() * HOUR_IN_SECONDS;
		$list = array_filter( is_array( $list ) ? $list : array(), function ( $r ) use ( $old ) {
			return $r['b'] ? $r['b'] > time() : $r['t'] > $old;
		} );
		if ( count( $list ) > self::MOST ) {
			uasort( $list, function ( $a, $b ) {
				return array( $b['b'], $b['t'] ) <=> array( $a['b'], $a['t'] );
			} );
			$list = array_slice( $list, 0, self::MOST, true );
		}
		return $list;
	}

	/** One change at a time: robots try many passwords at once, and each must count. */
	private static function change( callable $do ) {
		global $wpdb;
		$lock = 'snn_login_' . md5( DB_NAME . $wpdb->prefix );
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) );
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		update_option( self::OPTION, $do( self::pruned( get_option( self::OPTION ) ) ), false );
		if ( $got ) {
			$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function blocked() {
		return array_filter( self::pruned( get_option( self::OPTION ) ), function ( $r ) {
			return $r['b'] > 0;
		} );
	}

	private static function row( $ip = null ) {
		return self::pruned( get_option( self::OPTION ) )[ self::id( $ip ?? self::client_ip() ) ] ?? null;
	}

	/* Hooks */

	/** Last word on every login: also a right password does not help, and nothing tells that it was right. */
	public static function gate( $user, $username, $password ) {
		if ( ! self::on() || '' === (string) $username || '' === (string) $password ) {
			return $user;
		}
		$row = self::row();
		if ( ! $row || ! $row['b'] ) {
			return $user;
		}
		/* translators: %s: a time such as "3 hours" */
		$text = sprintf( __( 'Too many wrong passwords. Login is possible again in %s. A new password (Lost your password?) lets you in at once.', 'snn' ), human_time_diff( time(), $row['b'] ) );
		return new WP_Error( 'snn_blocked', '<strong>' . esc_html__( 'Error:', 'snn' ) . '</strong> ' . esc_html( $text ) );
	}

	public static function failed( $username, $error = null ) {
		$codes = is_wp_error( $error ) ? $error->get_error_codes() : array();
		$id    = self::id( self::client_ip() );
		if ( ! self::on() || '' === $id || array_intersect( $codes, array( 'snn_captcha', 'snn_blocked' ) ) ) {
			return;
		}
		self::change( function ( $list ) use ( $id ) {
			$n           = ( $list[ $id ]['n'] ?? 0 ) + 1;
			$list[ $id ] = array( 'n' => $n, 't' => time(), 'b' => $n >= self::tries() ? time() + self::hours() * HOUR_IN_SECONDS : 0 );
			return $list;
		} );
		if ( self::row()['b'] ?? 0 ) {
			do_action( 'snn_ip_blocked', self::client_ip(), $username );
		}
	}

	public static function tries_left( $html ) {
		$row  = self::on() ? self::row() : null;
		$left = $row && ! $row['b'] ? self::tries() - $row['n'] : 0;
		if ( $left < 1 || $left > 2 || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return $html;
		}
		/* translators: %d: number of tries */
		return $html . '<p>' . esc_html( sprintf( _n( '%d more try before login is blocked.', '%d more tries before login is blocked.', $left, 'snn' ), $left ) ) . '</p>';
	}

	public static function forget( $id ) {
		if ( isset( self::pruned( get_option( self::OPTION ) )[ $id ] ) ) {
			self::change( function ( $list ) use ( $id ) {
				unset( $list[ $id ] );
				return $list;
			} );
		}
	}

	public static function forget_visitor() {
		self::forget( self::id( self::client_ip() ) );
	}

	public static function clean() {
		if ( get_option( self::OPTION ) ) {
			self::change( function ( $list ) {
				return $list;
			} );
		}
	}

	/** Unblock and Unblock all on the Security screen. */
	public static function unblock() {
		check_admin_referer( 'snn_unblock' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '', '', 403 );
		}
		$id = sanitize_text_field( wp_unslash( $_GET['address'] ?? '' ) );
		'' === $id ? delete_option( self::OPTION ) : self::forget( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=snn-security#snn-limit' ) );
		exit;
	}
}

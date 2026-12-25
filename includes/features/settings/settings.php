<?php
/**
 * All settings of SNN Settings in one form, for MCP, the history, export and import. docs/settings.md
 *
 * An area is the settings of one page (areas.php). It is read as one array without keys and passwords, and written through
 * the same cleaning as its page. Three rules hold for everything that is not the page itself (assistant, restore, import):
 * keys and passwords are never shown, stored or sent on; a saved key never goes to another server; PHP never starts by itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Settings {

	private static $areas = array();
	private static $busy  = false;

	/**
	 * @param string $id  Name of the area.
	 * @param array  $set label, page, feature; load(): the settings; clean( all ): the same made valid, or WP_Error;
	 *                    store( all ): saves; options: what a change is noticed by; warn( now, to ): sentences;
	 *                    keys(): name => saved or not; records: part => fn( row, id ): name; locked: path pattern => why an
	 *                    assistant may not; local: paths that only mean something on this website; loose: pattern of paths
	 *                    the cleaning may fill in; notes: pattern => why a value was not taken; cap; about: for the assistant.
	 */
	public static function add( $id, array $set ) {
		$set += array( 'cap' => 'manage_options', 'options' => array(), 'records' => array(), 'locked' => array(), 'local' => array(), 'loose' => '', 'notes' => array(), 'about' => '', 'warn' => null, 'keys' => null, 'history' => true, 'mcp' => true );
		self::$areas[ $id ] = $set;
		if ( $set['history'] ) {
			SNN_Settings_History::add( $id, array(
				'options' => $set['options'],
				'load'    => fn() => array( 'settings' => self::load( $id ) ),
				'cap'     => $set['cap'],
				'diff'    => fn( $a, $b ) => self::diff( $id, (array) $a['settings'], (array) $b['settings'] ),
				'text'    => fn( $c ) => self::text( $c, $id ),
				'plan'    => fn( $state ) => self::plan( $id, (array) $state['settings'] + self::load( $id ) ),
			) );
		}
	}

	public static function all() {
		return self::$areas;
	}

	public static function get( $id ) {
		return self::$areas[ $id ] ?? null;
	}

	public static function load( $id ) {
		return call_user_func( self::$areas[ $id ]['load'] );
	}

	/* ---------- changing ---------- */

	/** A list, or an object? Empty ones are both. */
	private static function is_map( $v ) {
		return is_array( $v ) && $v && ! array_is_list( $v );
	}

	/** The settings with a change: objects are merged, null removes a key, everything else is replaced. */
	public static function merge( $now, $patch ) {
		if ( ! is_array( $patch ) || ! ( self::is_map( $now ) || self::is_map( $patch ) ) ) {
			return $patch;
		}
		if ( array() === $patch ) {
			return $now;
		}
		$now = is_array( $now ) ? $now : array();
		foreach ( $patch as $k => $v ) {
			if ( null === $v ) {
				unset( $now[ $k ] );
			} else {
				$now[ $k ] = self::merge( $now[ $k ] ?? null, $v );
			}
		}
		return $now;
	}

	/** The first path where a list or object stands instead of a value, or the other way round; '' when there is none. */
	private static function misfit( $now, $want, $path = '' ) {
		foreach ( is_array( $now ) && is_array( $want ) ? $want : array() as $k => $v ) {
			if ( ! isset( $now[ $k ] ) || null === $v ) {
				continue;
			}
			$at = '' === $path ? (string) $k : $path . '.' . $k;
			if ( is_array( $now[ $k ] ) !== is_array( $v ) ) {
				return $at;
			}
			$in = self::is_map( $now[ $k ] ) ? self::misfit( $now[ $k ], $v, $at ) : '';
			if ( '' !== $in ) {
				return $in;
			}
		}
		return '';
	}

	/** What saving $want would do: array( to, changes, warnings ), or an error. Saves nothing. */
	public static function plan( $id, array $want ) {
		$a   = self::$areas[ $id ];
		$now = self::load( $id );
		$bad = self::misfit( $now, $want );
		if ( '' !== $bad ) {
			/* translators: %s: name of a setting */
			return new WP_Error( 'snn_settings', sprintf( __( 'The value of %s has the wrong form.', 'snn' ), $bad ), array( 'status' => 400 ) );
		}
		$to  = call_user_func( $a['clean'], $want );
		if ( is_wp_error( $to ) ) {
			return $to;
		}
		return array(
			'to'       => $to,
			'changes'  => self::diff( $id, $now, $to ),
			'warnings' => $a['warn'] ? array_values( array_unique( array_filter( call_user_func( $a['warn'], $now, $to, $want ) ) ) ) : array(),
		);
	}

	/** Saves a plan. When it fails half way, what was there comes back. */
	public static function store( $id, array $to ) {
		$now        = self::load( $id );
		self::$busy = true;
		$done       = call_user_func( self::$areas[ $id ]['store'], $to );
		if ( is_wp_error( $done ) ) {
			call_user_func( self::$areas[ $id ]['store'], $now );
		}
		self::$busy = false;
		return is_wp_error( $done ) ? $done : true;
	}

	/** True while something else than the page itself saves. */
	public static function busy() {
		return self::$busy;
	}

	/** Paths of $sent that did not arrive in $got: path => what it became (null: there is no such setting). */
	public static function lost( $sent, $got, $loose = '', $path = '' ) {
		if ( '' !== $loose && preg_match( $loose, $path ) ) {
			return array();
		}
		if ( ! is_array( $sent ) ) {
			$say = fn( $v ) => is_bool( $v ) || null === $v ? ( $v ? '1' : '' ) : ( is_numeric( $v ) ? (string) (float) $v : ( is_scalar( $v ) ? trim( str_replace( "\r\n", "\n", (string) $v ) ) : null ) );
			if ( is_bool( $sent ) || is_bool( $got ) ) {
				return ! is_array( $got ) && (bool) $got === ( 'false' === $sent ? false : (bool) $sent ) ? array() : array( $path => $got );
			}
			return ! is_array( $got ) && $say( $sent ) === $say( $got ) ? array() : array( $path => $got );
		}
		if ( ! is_array( $got ) ) {
			return array( $path => $got );
		}
		if ( array_is_list( $sent ) ) {
			if ( ! array_filter( $sent, 'is_array' ) ) {
				$gone = array_diff( array_map( 'strval', $sent ), array_map( 'strval', array_filter( $got, 'is_scalar' ) ) );
				return $gone ? array( $path => $got ) : array(); // More than was sent is fine: a role can always read.
			}
			if ( count( $sent ) !== count( $got ) ) {
				return array( $path => $got );
			}
		}
		$out = array();
		foreach ( $sent as $k => $v ) {
			$at = '' === $path ? (string) $k : $path . '.' . $k;
			if ( null === $v ) {
				continue;
			}
			$out += array_key_exists( $k, $got ) ? self::lost( $v, $got[ $k ], $loose, $at ) : array( $at => null );
		}
		return $out;
	}

	/* ---------- telling what is different ---------- */

	private static function short( $v ) {
		if ( is_array( $v ) ) {
			return array_slice( array_map( fn( $x ) => mb_substr( (string) $x, 0, 80 ), array_values( $v ) ), 0, 40 );
		}
		return is_string( $v ) && ( mb_strlen( $v ) > 80 || str_contains( $v, "\n" ) ) ? null : $v;
	}

	/** Changes from one state to another: list of array( part, op, path, from, to, name ). At most 60, then how many more. */
	public static function diff( $id, array $a, array $b ) {
		$out     = array();
		$records = self::$areas[ $id ]['records'];
		$walk    = function ( $a, $b, $path ) use ( &$walk, &$out, $records ) {
			$at = implode( '.', $path );
			if ( isset( $records[ $at ] ) ) {
				foreach ( (array) $a + (array) $b as $k => $row ) {
					$one = $a[ $k ] ?? null;
					$two = $b[ $k ] ?? null;
					if ( $one !== $two ) {
						$out[] = array( 'part' => 'settings', 'op' => null === $one ? 'add' : ( null === $two ? 'remove' : 'change' ), 'path' => $at, 'name' => mb_substr( (string) call_user_func( $records[ $at ], null === $two ? $one : $two, $k ), 0, 160 ), 'more' => null !== $one && null !== $two ? array_values( array_keys( array_filter( array_merge( $one, $two ), fn( $k ) => ( $one[ $k ] ?? null ) !== ( $two[ $k ] ?? null ), ARRAY_FILTER_USE_KEY ) ) ) : array() );
					}
				}
				return;
			}
			if ( self::is_map( $a ) || self::is_map( $b ) ) {
				if ( ( null === $a || is_array( $a ) ) && ( null === $b || is_array( $b ) ) ) {
					foreach ( array_keys( (array) $a + (array) $b ) as $k ) {
						$walk( $a[ $k ] ?? null, $b[ $k ] ?? null, array_merge( $path, array( (string) $k ) ) );
					}
					return;
				}
			}
			$empty = fn( $v ) => null === $v || array() === $v || '' === $v;
			if ( $a !== $b && ! ( $empty( $a ) && $empty( $b ) ) && ! ( is_numeric( $a ) && is_numeric( $b ) && (float) $a === (float) $b ) ) {
				$rows  = is_array( $a ) && array_filter( $a, 'is_array' ) || is_array( $b ) && array_filter( $b, 'is_array' );
				$out[] = $rows ? array( 'part' => 'settings', 'op' => 'rows', 'path' => $at, 'from' => count( (array) $a ), 'to' => count( (array) $b ) ) : array( 'part' => 'settings', 'op' => 'set', 'path' => $at, 'from' => self::short( $a ), 'to' => self::short( $b ) );
			}
		};
		$walk( $a, $b, array() );
		if ( count( $out ) > 60 ) {
			$more  = count( $out ) - 60;
			$out   = array_slice( $out, 0, 60 );
			$out[] = array( 'part' => 'settings', 'op' => 'more', 'path' => '', 'to' => $more );
		}
		return $out;
	}

	/** Names of settings as their pages say them. What is missing is shown by its own name. */
	private static function names() {
		static $names = null;
		return $names = $names ?? array(
			'enable_limit_login' => __( 'Limit wrong passwords', 'snn' ), 'max_login_attempts' => __( 'Wrong passwords', 'snn' ), 'login_reset_time' => __( 'Hours', 'snn' ), 'hide_user_names' => __( 'Hide user names', 'snn' ), 'disable_xmlrpc' => __( 'Close XML-RPC', 'snn' ),
			'disable_file_edit' => __( 'Block file editing in the admin area', 'snn' ), 'security_headers' => __( 'Send security headers', 'snn' ), 'disable_bundled_theme_install' => __( 'Skip new default themes with updates', 'snn' ), 'disable_gravatar' => __( 'Block pictures from Gravatar', 'snn' ),
			'disable_wp_emojicons' => __( 'Remove the emoji script', 'snn' ), 'remove_rss' => __( 'Remove feed links from the page', 'snn' ), 'enable_custom_login_url' => __( 'Hidden login address', 'snn' ), 'custom_login_slug' => __( 'Hidden login address', 'snn' ), 'captcha_type' => __( 'Check against robots', 'snn' ),
			'rules' => __( 'Redirects', 'snn' ), 'fields' => __( 'Field Groups', 'snn' ), 'snippets' => __( 'Code Snippets', 'snn' ), 'roles' => __( 'Roles', 'snn' ), 'taxes' => __( 'Taxonomies', 'snn' ), 'title' => __( 'Title', 'snn' ), 'desc' => __( 'Description', 'snn' ),
			'brand' => __( 'Brand', 'snn' ), 'menu' => __( 'Menu', 'snn' ), 'bar' => __( 'Top bar', 'snn' ), 'login' => __( 'Login', 'snn' ), 'dash' => __( 'Dashboard', 'snn' ), 'name' => __( 'Name', 'snn' ), 'logo' => __( 'Logo', 'snn' ), 'footer' => __( 'Footer', 'snn' ), 'services' => __( 'Services', 'snn' ), 'look' => __( 'Look', 'snn' ), 'texts' => __( 'Texts', 'snn' ),
			'from_email' => __( 'Sender address', 'snn' ), 'from_name' => __( 'Sender name', 'snn' ), 'provider' => __( 'Provider', 'snn' ), 'on' => __( 'Active', 'snn' ), 'enabled' => __( 'Active', 'snn' ), 'languages' => __( 'Languages', 'snn' ), 'off' => __( 'Features switched off', 'snn' ),
		);
	}

	/** One change in words. */
	public static function text( array $c, $id = '' ) {
		$names = ( self::$areas[ $id ]['names'] ?? array() ) + self::names();
		if ( 'more' === $c['op'] ) {
			/* translators: %d: number of changes */
			return sprintf( _n( 'and %d more change', 'and %d more changes', $c['to'], 'snn' ), $c['to'] );
		}
		$path = implode( ' › ', array_map( fn( $k ) => $names[ $k ] ?? $k, explode( '.', $c['path'] ) ) );
		if ( 'rows' === $c['op'] ) {
			return $path . ' ' . __( 'changed', 'snn' ) . ( $c['from'] === $c['to'] ? '' : ' (' . $c['from'] . ' → ' . $c['to'] . ')' );
		}
		if ( 'set' !== $c['op'] ) {
			if ( 'change' === $c['op'] ) {
				return $path . ': ' . $c['name'] . ' ' . __( 'changed', 'snn' ) . ( $c['more'] ? ' (' . implode( ', ', array_map( fn( $k ) => $names[ $k ] ?? $k, $c['more'] ) ) . ')' : '' );
			}
			/* translators: %s: name of a redirect, snippet or role */
			return $path . ': ' . sprintf( 'add' === $c['op'] ? __( '%s added', 'snn' ) : __( '%s deleted', 'snn' ), $c['name'] );
		}
		$a = $c['from'];
		$b = $c['to'];
		if ( is_array( $a ) || is_array( $b ) ) {
			$plus  = array_map( fn( $x ) => '+' . $x, array_diff( (array) $b, (array) $a ) );
			$minus = array_map( fn( $x ) => '−' . $x, array_diff( (array) $a, (array) $b ) );
			return $path . ': ' . ( $plus || $minus ? implode( ', ', array_merge( $plus, $minus ) ) : __( 'Order changed', 'snn' ) );
		}
		// Older pages keep a switch as 0 or 1.
		$old  = preg_match( '/(^|\.)(enable|enqueue|redirect_media|media_categories|force_|lenis_(autoRaf|smoothWheel|syncTouch|infinite|overscroll)$)/', $c['path'] );
		$flag = fn( $v ) => null === $v || is_bool( $v ) || ( $old && ( 0 === $v || 1 === $v ) );
		if ( ( null !== $a || null !== $b ) && $flag( $a ) && $flag( $b ) ) {
			return $path . ': ' . ( $b ? __( 'on', 'snn' ) : __( 'off', 'snn' ) );
		}
		$say = fn( $v ) => '' === (string) $v ? '–' : (string) $v;
		return null === $a && null === $b || $say( $a ) === $say( $b ) ? $path . ' ' . __( 'changed', 'snn' ) : $path . ': ' . $say( $a ) . ' → ' . $say( $b );
	}

	/* ---------- export and import ---------- */

	const FORMAT = 'snn-settings';

	/** The settings of some areas as one file. */
	public static function export( array $ids ) {
		$out = array( 'format' => self::FORMAT, 'version' => 1, 'site' => home_url( '/' ), 'time' => gmdate( 'c' ), 'areas' => array() );
		foreach ( self::$areas as $id => $a ) {
			if ( in_array( $id, $ids, true ) && current_user_can( $a['cap'] ) ) {
				$out['areas'][ $id ] = self::load( $id );
			}
		}
		return $out;
	}

	private static function without( array $all, array $paths, &$cut = false ) {
		foreach ( $paths as $path ) {
			$at   = &$all;
			$keys = explode( '.', $path );
			$last = array_pop( $keys );
			foreach ( $keys as $k ) {
				if ( ! isset( $at[ $k ] ) || ! is_array( $at[ $k ] ) ) {
					continue 2;
				}
				$at = &$at[ $k ];
			}
			$cut = $cut || ! empty( $at[ $last ] );
			unset( $at[ $last ] );
			unset( $at );
		}
		return $all;
	}

	private static function whole( array $s ) {
		return array_map( fn( $v ) => is_array( $v ) ? self::whole( $v ) : $v, array_filter( $s, fn( $v ) => null !== $v ) );
	}

	/** What importing one area of a file would do: a plan, or an error. Rows that are only here stay; settings the file has are taken from it. */
	public static function import( $id, array $file ) {
		$a = self::get( $id );
		$s = $file['areas'][ $id ] ?? null;
		if ( ! $a || ! is_array( $s ) || ! current_user_can( $a['cap'] ) ) {
			return new WP_Error( 'snn_settings', __( 'These settings are not in the file, or their feature is switched off here.', 'snn' ), array( 'status' => 400 ) );
		}
		$note = array();
		if ( untrailingslashit( (string) ( $file['site'] ?? '' ) ) !== untrailingslashit( home_url() ) ) {
			$cut = false;
			$s   = self::without( $s, $a['local'], $cut );
			if ( $cut ) {
				$note[] = __( 'Pictures, pages and folders of the other website are left out. Choose them here.', 'snn' );
			}
		}
		$now  = self::load( $id );
		$s    = self::whole( $s ); // null would remove something.
		$s    = isset( $a['import'] ) ? call_user_func( $a['import'], $s, $now ) : $s;
		$plan = self::plan( $id, self::merge( $now, $s ) );
		if ( ! is_wp_error( $plan ) ) {
			$plan['warnings'] = array_merge( $plan['changes'] ? $note : array(), $plan['warnings'] );
		}
		return $plan;
	}
}

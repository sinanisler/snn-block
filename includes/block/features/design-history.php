<?php
/**
 * Design history: earlier versions of the Global styles, the global classes and the global CSS, kept together, because
 * they use each other (a class points to a color). Docs: docs/design-history.md.
 *
 * Every change of one of the three options is recorded, whoever makes it: the editor, wp-admin, an import, an AI over MCP,
 * WP-CLI. One request makes one step. Steps of the same person or assistant close together are one version in the list (an
 * assistant saves many times in a row); the single steps stay for an hour, for a precise undo, then only the last is kept.
 * A version is a full copy, so any one can go without breaking another. The newest MAX versions stay; a named version
 * stays until somebody removes its name.
 *
 * Kept in a table of its own (<prefix>snn_design_history), read only by the history, never by a page.
 *
 * Fonts: removing a font leaves its files while a version still names them (SNN_Global_Styles::remove_font()). They are
 * deleted here, when the last version with them goes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SNN_Design_History {

	const MAX        = 100;
	const MAX_NAMED  = 50;
	const VERSION    = '1';
	const REST_ROUTE = '/design-history';

	/** Seconds in which steps of one person or assistant are one version. */
	const TOGETHER = array( 'mcp' => 600, 'other' => 60 );

	/** Seconds the single steps inside a version are kept. */
	const STEPS_FOR = 3600;

	/** What can be put back on its own, and the keys of the Global styles in each. classes and css are options of their own. */
	const PARTS = array(
		'colors'      => array( 'colors', 'dark_mode' ),
		'variables'   => array( 'variables', 'categories' ),
		'fonts'       => array( 'fonts' ),
		'typography'  => array( 'typography', 'fluid' ),
		'blocks'      => array( 'blocks' ),
		'sets'        => array( 'sets' ),
		'breakpoints' => array( 'breakpoints' ),
		'classes'     => array(),
		'css'         => array(),
	);

	/** The options as they were before this request changed them: option => value. Empty: nothing changed. */
	private static $before = array();

	/** Set while a version is being put back: its id. */
	private static $restoring = 0;

	public static function init() {
		foreach ( self::options() as $option ) {
			add_action( 'update_option_' . $option, function ( $old ) use ( $option ) {
				self::touched( $option, $old );
			} );
			add_action( 'add_option_' . $option, function () use ( $option ) {
				self::touched( $option, null );
			} );
			// The value is gone when delete_option_<name> runs, so it is read just before.
			add_action( 'delete_option', function ( $name ) use ( $option ) {
				if ( $name === $option ) {
					self::touched( $option, get_option( $option, null ) );
				}
			} );
		}
		add_action( 'shutdown', array( __CLASS__, 'record' ), 5 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	private static function options() {
		return array( SNN_Global_Styles::OPTION, SNN_Global_Classes::OPTION, SNN_Custom_Css::OPTION );
	}

	private static function touched( $option, $old ) {
		if ( ! array_key_exists( $option, self::$before ) ) {
			self::$before[ $option ] = $old;
		}
	}

	/* ------------------------------------------------------------------
	 * The table
	 * ---------------------------------------------------------------- */

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'snn_design_history';
	}

	/** Makes the table once. */
	public static function ready() {
		global $wpdb;
		static $done = false;
		if ( $done || self::VERSION === get_option( 'snn_design_history_version' ) ) {
			$done = true;
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				grp bigint(20) unsigned NOT NULL DEFAULT 0,
				time datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source varchar(20) NOT NULL DEFAULT '',
				agent varchar(100) NOT NULL DEFAULT '',
				name varchar(100) NOT NULL DEFAULT '',
				restored bigint(20) unsigned NOT NULL DEFAULT 0,
				hash char(40) NOT NULL DEFAULT '',
				summary text NOT NULL,
				fonts text NOT NULL,
				data longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY grp (grp)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'snn_design_history_version', self::VERSION, true );
		$done = true;
	}

	/** The design as it is, or as it was before this request ($with: option => value). */
	private static function state( array $with = array() ) {
		$read    = function ( $option ) use ( $with ) {
			return array_key_exists( $option, $with ) ? $with[ $option ] : get_option( $option, null );
		};
		$styles  = $read( SNN_Global_Styles::OPTION );
		$classes = $read( SNN_Global_Classes::OPTION );
		$css     = $read( SNN_Custom_Css::OPTION );
		return array(
			'styles'  => is_array( $styles ) ? $styles : array(),
			// The trash and the change log of the classes are not design: they stay as they are.
			'classes' => array(
				'classes'    => is_array( $classes['classes'] ?? null ) ? array_values( $classes['classes'] ) : array(),
				'categories' => is_array( $classes['categories'] ?? null ) ? array_values( $classes['categories'] ) : array(),
			),
			'css'     => is_string( $css ) ? $css : '',
		);
	}

	private static function hash( array $state ) {
		return sha1( (string) wp_json_encode( $state ) );
	}

	private static function pack( array $state ) {
		return base64_encode( gzcompress( (string) wp_json_encode( $state ), 6 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function unpack( $data ) {
		$json  = @gzuncompress( (string) base64_decode( (string) $data, true ) ); // phpcs:ignore WordPress.PHP
		$state = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $state ) && isset( $state['styles'], $state['classes'], $state['css'] ) ? $state : null;
	}

	private static function last() {
		global $wpdb;
		return $wpdb->get_row( 'SELECT id, grp, time, user_id, source, agent, name, restored, hash FROM ' . self::table() . ' ORDER BY id DESC LIMIT 1' ); // phpcs:ignore WordPress.DB
	}

	/** One version or step, with its design. Null when there is none, or it cannot be read. */
	public static function get( $id ) {
		global $wpdb;
		self::ready();
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return null;
		}
		$row->state = self::unpack( $row->data );
		unset( $row->data );
		return $row->state ? $row : null;
	}

	/* ------------------------------------------------------------------
	 * Recording
	 * ---------------------------------------------------------------- */

	/**
	 * Records what this request changed so far. Runs at the end of every request; a caller that wants to tell how to undo its
	 * change calls it itself.
	 *
	 * @return int The id of the state before the change (what to restore for an undo), 0 when nothing changed.
	 */
	public static function record() {
		if ( ! self::$before ) {
			return 0;
		}
		$before       = self::state( self::$before );
		$after        = self::state();
		self::$before = array();
		$hash         = self::hash( $after );
		if ( self::hash( $before ) === $hash ) {
			return 0;
		}
		self::ready();
		$last = self::last();
		if ( ! $last || $last->hash !== self::hash( $before ) ) {
			// The first change ever, or the design was changed past WordPress (a database import): keep what was there.
			self::insert( $before, 'before', array(), 0 );
			$last = self::last();
		}
		if ( ! $last ) {
			return 0; // The table cannot be written. The change itself is saved.
		}
		$undo = (int) $last->id;
		self::insert( $after, self::$restoring ? 'restore' : self::source(), self::brief( self::diff( $before, $after ) ), self::$restoring );
		self::prune();
		return $undo;
	}

	private static function source() {
		if ( function_exists( 'snn_mcp_is_request' ) && snn_mcp_is_request() ) {
			return 'mcp';
		}
		return defined( 'WP_CLI' ) && WP_CLI ? 'cli' : 'editor';
	}

	private static function insert( array $state, $source, array $brief, $restored ) {
		global $wpdb;
		$user  = get_current_user_id();
		$agent = 'mcp' === $source && function_exists( 'snn_mcp_token_name' ) ? mb_substr( snn_mcp_token_name(), 0, 100 ) : '';
		$last  = self::last();
		$grp   = 0;
		if ( $last && $last->source === $source && (int) $last->user_id === $user && $last->agent === $agent && '' === $last->name && in_array( $source, array( 'mcp', 'editor', 'cli' ), true ) ) {
			$start  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(time) FROM ' . self::table() . ' WHERE grp = %d', $last->grp ) ); // phpcs:ignore WordPress.DB
			$window = self::TOGETHER[ $source ] ?? self::TOGETHER['other'];
			if ( time() - strtotime( $start . ' UTC' ) <= $window ) {
				$grp = (int) $last->grp;
				// The list shows what the whole version changed, not only its last step.
				$from = $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM ' . self::table() . ' WHERE id < %d ORDER BY id DESC LIMIT 1', (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM ' . self::table() . ' WHERE grp = %d', $grp ) ) ) ); // phpcs:ignore WordPress.DB
				$from = null === $from ? null : self::unpack( $from );
				if ( $from ) {
					$brief = self::brief( self::diff( $from, $state ) );
				}
			}
		}
		$fonts = array();
		foreach ( (array) ( $state['styles']['fonts'] ?? array() ) as $font ) {
			foreach ( (array) ( $font['faces'] ?? array() ) as $face ) {
				$fonts[] = (string) ( $face['src'] ?? '' );
			}
		}
		$ok = $wpdb->insert(
			self::table(),
			array(
				'grp'      => $grp,
				'time'     => gmdate( 'Y-m-d H:i:s' ),
				'user_id'  => $user,
				'source'   => $source,
				'agent'    => $agent,
				'restored' => (int) $restored,
				'hash'     => self::hash( $state ),
				'summary'  => (string) wp_json_encode( $brief ),
				'fonts'    => (string) wp_json_encode( array_values( array_unique( array_filter( $fonts ) ) ) ),
				'data'     => self::pack( $state ),
			)
		);
		$id = $ok ? (int) $wpdb->insert_id : 0;
		if ( $id && ! $grp ) {
			$wpdb->update( self::table(), array( 'grp' => $id ), array( 'id' => $id ) );
		}
		return $id;
	}

	/** Old steps inside a version, then the versions over the limit. Named ones stay. */
	private static function prune() {
		global $wpdb;
		$t    = self::table();
		$gone = $wpdb->get_col( $wpdb->prepare( "SELECT s.id FROM $t s JOIN (SELECT grp, MAX(id) AS last FROM $t GROUP BY grp) g ON g.grp = s.grp WHERE s.id < g.last AND s.name = '' AND s.time < %s", gmdate( 'Y-m-d H:i:s', time() - self::STEPS_FOR ) ) ); // phpcs:ignore WordPress.DB
		$grps = $wpdb->get_col( $wpdb->prepare( "SELECT grp FROM $t GROUP BY grp HAVING MAX(name) = '' ORDER BY MAX(id) DESC LIMIT %d, 100000", self::MAX ) ); // phpcs:ignore WordPress.DB
		if ( $grps ) {
			$gone = array_merge( $gone, $wpdb->get_col( "SELECT id FROM $t WHERE grp IN (" . implode( ',', array_map( 'intval', $grps ) ) . ')' ) ); // phpcs:ignore WordPress.DB
		}
		self::remove( $gone );
	}

	/** Removes rows, and the font files nothing names any more. */
	private static function remove( array $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return;
		}
		$t     = self::table();
		$in    = implode( ',', $ids );
		$fonts = self::font_urls( $wpdb->get_col( "SELECT DISTINCT fonts FROM $t WHERE id IN ($in)" ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( "DELETE FROM $t WHERE id IN ($in)" ); // phpcs:ignore WordPress.DB
		if ( $fonts ) {
			SNN_Global_Styles::delete_unused_font_files( array_diff( $fonts, self::kept_fonts() ) );
		}
	}

	/** The newest id, for forget_after(). */
	public static function newest() {
		self::ready();
		self::record();
		$last = self::last();
		return $last ? (int) $last->id : 0;
	}

	/** Forgets everything newer than an id: for tests that change the design of a site and put it back. */
	public static function forget_after( $id ) {
		global $wpdb;
		self::record();
		self::remove( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE id > %d', $id ) ) ); // phpcs:ignore WordPress.DB
	}

	private static function font_urls( array $lists ) {
		$out = array();
		foreach ( $lists as $list ) {
			$out = array_merge( $out, (array) json_decode( (string) $list, true ) );
		}
		return array_values( array_unique( array_filter( $out, 'is_string' ) ) );
	}

	/** The addresses of the font files some version names. */
	public static function kept_fonts() {
		global $wpdb;
		self::ready();
		return self::font_urls( $wpdb->get_col( 'SELECT DISTINCT fonts FROM ' . self::table() ) ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------------
	 * Differences
	 * ---------------------------------------------------------------- */

	public static function part_labels() {
		return array(
			'colors'      => __( 'Colors', 'snn' ),
			'variables'   => __( 'Variables', 'snn' ),
			'fonts'       => __( 'Fonts', 'snn' ),
			'typography'  => __( 'Heading sizes', 'snn' ),
			'blocks'      => __( 'Block styles', 'snn' ),
			'sets'        => __( 'Conditional styles', 'snn' ),
			'breakpoints' => __( 'Breakpoints', 'snn' ),
			'classes'     => __( 'Classes', 'snn' ),
			'css'         => __( 'Global CSS', 'snn' ),
		);
	}

	/**
	 * What is different in $b, seen from $a: a list of { part, what: added | changed | removed, name, from, to }.
	 */
	public static function diff( array $a, array $b ) {
		$out  = array();
		$sa   = $a['styles'] ? $a['styles'] : SNN_Global_Styles::defaults();
		$sb   = $b['styles'] ? $b['styles'] : SNN_Global_Styles::defaults();
		$maps = array(
			'colors'      => function ( $s ) {
				$m = array();
				foreach ( (array) ( $s['colors'] ?? array() ) as $c ) {
					$m[ $c['slug'] ] = $c['color'] . ( empty( $c['dark'] ) ? '' : ' / ' . $c['dark'] ) . ( empty( $c['shades'] ) ? '' : ' + ' . __( 'shades', 'snn' ) );
				}
				return $m + array( __( 'Dark mode', 'snn' ) => (string) ( $s['dark_mode'] ?? 'off' ) );
			},
			'variables'   => function ( $s ) {
				$m = array();
				foreach ( (array) ( $s['variables'] ?? array() ) as $v ) {
					$m[ '--' . $v['name'] ] = $v['value'];
				}
				return $m;
			},
			'fonts'       => function ( $s ) {
				$m = array();
				foreach ( (array) ( $s['fonts'] ?? array() ) as $f ) {
					$m[ $f['name'] ] = implode( ', ', array_unique( array_map( function ( $x ) {
						return $x['weight'] . ( 'italic' === ( $x['style'] ?? '' ) ? ' italic' : '' );
					}, $f['faces'] ) ) );
				}
				return $m;
			},
			'typography'  => function ( $s ) {
				return (array) ( $s['typography']['headings'] ?? array() );
			},
			'blocks'      => function ( $s ) {
				return self::flat( (array) ( $s['blocks'] ?? array() ) );
			},
			'breakpoints' => function ( $s ) {
				$m = array();
				foreach ( (array) ( $s['breakpoints'] ?? array() ) as $k => $v ) {
					if ( is_scalar( $v ) ) {
						$m[ $k ] = $v . 'px';
					} else {
						foreach ( (array) $v as $x ) {
							$m[ (string) ( $x['name'] ?? $x['id'] ?? '' ) ] = ( $x['width'] ?? '' ) . 'px';
						}
					}
				}
				return $m;
			},
		);
		foreach ( $maps as $part => $map ) {
			self::compare( $out, $part, $map( $sa ), $map( $sb ) );
		}
		// The order of colors and variables, and the categories, have no value to show.
		foreach ( array( 'colors' => 'slug', 'variables' => 'name' ) as $part => $key ) {
			$plain = array( $part => 1 ) + ( 'variables' === $part ? array( 'categories' => 1 ) : array() );
			if ( ! in_array( $part, array_column( $out, 'part' ), true ) && wp_json_encode( array_intersect_key( $sa, $plain ) ) !== wp_json_encode( array_intersect_key( $sb, $plain ) ) ) {
				$out[] = array( 'part' => $part, 'what' => 'changed', 'name' => 'colors' === $part ? __( 'Order', 'snn' ) : __( 'Order and categories', 'snn' ), 'from' => '', 'to' => '' );
			}
		}

		$sets = function ( $s ) {
			$m = array();
			foreach ( (array) ( $s['sets'] ?? array() ) as $x ) {
				$m[ (string) ( $x['id'] ?? '' ) ] = $x;
			}
			return $m;
		};
		self::compare_things( $out, 'sets', $sets( $sa ), $sets( $sb ), '', function () {
			return '';
		} );
		$classes = function ( $s ) {
			$m = array();
			foreach ( $s['classes']['classes'] as $c ) {
				$m[ (string) $c['id'] ] = $c;
			}
			return $m;
		};
		self::compare_things( $out, 'classes', $classes( $a ), $classes( $b ), '.', function ( $x, $y ) {
			$parts = SNN_Global_Classes::style_diff( (array) ( $x['style'] ?? array() ), (array) ( $y['style'] ?? array() ) );
			return ( $x['name'] !== $y['name'] ? '.' . $x['name'] . ' → .' . $y['name'] . ( $parts ? ', ' : '' ) : '' ) . implode( ', ', $parts );
		} );
		if ( $a['css'] !== $b['css'] ) {
			$count = function ( $css ) {
				/* translators: %d: number of characters */
				return '' === $css ? __( 'empty', 'snn' ) : sprintf( _n( '%d character', '%d characters', mb_strlen( $css ), 'snn' ), mb_strlen( $css ) );
			};
			$out[] = array( 'part' => 'css', 'what' => '' === $a['css'] ? 'added' : ( '' === $b['css'] ? 'removed' : 'changed' ), 'name' => __( 'Global CSS', 'snn' ), 'from' => $count( $a['css'] ), 'to' => $count( $b['css'] ) );
		}
		return $out;
	}

	private static function compare( array &$out, $part, array $x, array $y ) {
		foreach ( array_unique( array_merge( array_keys( $x ), array_keys( $y ) ) ) as $k ) {
			$from = (string) ( $x[ $k ] ?? '' );
			$to   = (string) ( $y[ $k ] ?? '' );
			if ( $from !== $to ) {
				$out[] = array( 'part' => $part, 'what' => '' === $from ? 'added' : ( '' === $to ? 'removed' : 'changed' ), 'name' => (string) $k, 'from' => $from, 'to' => $to );
			}
		}
	}

	private static function compare_things( array &$out, $part, array $x, array $y, $mark, callable $detail ) {
		foreach ( $y as $id => $thing ) {
			$name = $mark . ( $thing['name'] ?? $id );
			if ( ! isset( $x[ $id ] ) ) {
				$out[] = array( 'part' => $part, 'what' => 'added', 'name' => $name, 'from' => '', 'to' => '' );
			} elseif ( wp_json_encode( $x[ $id ] ) !== wp_json_encode( $thing ) ) {
				$out[] = array( 'part' => $part, 'what' => 'changed', 'name' => $name, 'from' => '', 'to' => $detail( $x[ $id ], $thing ) );
			}
		}
		foreach ( array_diff_key( $x, $y ) as $id => $thing ) {
			$out[] = array( 'part' => $part, 'what' => 'removed', 'name' => $mark . ( $thing['name'] ?? $id ), 'from' => '', 'to' => '' );
		}
	}

	/** Nested values as "heading font" => value; the values of a screen as "heading font (mobile)". */
	private static function flat( array $blocks ) {
		$out = array();
		foreach ( $blocks as $key => $fields ) {
			foreach ( (array) $fields as $field => $value ) {
				if ( 'responsive' === $field ) {
					foreach ( (array) $value as $view => $own ) {
						foreach ( (array) $own as $f => $v ) {
							$out[ $key . ' ' . $f . ' (' . $view . ')' ] = is_scalar( $v ) ? (string) $v : (string) wp_json_encode( $v );
						}
					}
				} else {
					$out[ $key . ' ' . $field ] = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
				}
			}
		}
		return $out;
	}

	/** The differences for the list: part => up to four names, and how many more. */
	private static function brief( array $diff ) {
		$out = array();
		foreach ( $diff as $d ) {
			$out[ $d['part'] ]['names'][] = mb_substr( $d['name'], 0, 60 );
		}
		foreach ( $out as $part => $x ) {
			$out[ $part ] = array( 'names' => array_slice( $x['names'], 0, 4 ), 'more' => max( 0, count( $x['names'] ) - 4 ) );
		}
		return $out;
	}

	/** A brief as text: "Colors: crust, ink. Classes: .btn". */
	private static function text( $row ) {
		if ( 'before' === $row->source ) {
			return __( 'The design before the first recorded change', 'snn' );
		}
		$labels = self::part_labels();
		$out    = array();
		foreach ( (array) json_decode( (string) $row->summary, true ) as $part => $x ) {
			$out[] = ( $labels[ $part ] ?? $part ) . ': ' . implode( ', ', (array) ( $x['names'] ?? array() ) ) . ( empty( $x['more'] ) ? '' : ' +' . (int) $x['more'] );
		}
		return implode( '. ', $out );
	}

	/* ------------------------------------------------------------------
	 * The list
	 * ---------------------------------------------------------------- */

	/** The versions, newest first. $steps: the single steps too. */
	public static function items( $limit = 200, $steps = false ) {
		global $wpdb;
		self::ready();
		self::record();
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.id, s.grp, s.time, s.user_id, s.source, s.agent, s.name, s.restored, s.hash, s.summary, g.last, g.steps FROM $t s JOIN (SELECT grp, MAX(id) AS last, COUNT(*) AS steps FROM $t GROUP BY grp) g ON g.grp = s.grp" . ( $steps ? '' : ' WHERE s.id = g.last' ) . ' ORDER BY s.id DESC LIMIT %d', $limit ) ); // phpcs:ignore WordPress.DB
		$now  = self::hash( self::state() );
		$out  = array();
		$seen = false;
		foreach ( $rows as $row ) {
			$user  = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
			$is    = ! $seen && $row->hash === $now;
			$seen  = $seen || $is;
			$out[] = array(
				'id'       => (int) $row->id,
				'time'     => str_replace( ' ', 'T', $row->time ) . 'Z',
				'by'       => '' !== $row->agent ? $row->agent : ( $user ? $user->display_name : ( 'cli' === $row->source ? 'WP-CLI' : '' ) ),
				'source'   => $row->source,
				'name'     => $row->name,
				'text'     => self::text( $row ),
				'restored' => (int) $row->restored,
				'now'      => $is,
			) + ( $steps ? array( 'version' => (int) $row->last ) : array( 'steps' => (int) $row->steps ) );
		}
		return $out;
	}

	/** Names a version (it stays then), or takes its name away with ''. */
	public static function name( $id, $name ) {
		global $wpdb;
		$row  = self::get( $id );
		$name = mb_substr( trim( sanitize_text_field( (string) $name ) ), 0, 100 );
		if ( ! $row ) {
			return self::missing();
		}
		if ( '' !== $name && '' === $row->name && (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE name <> ''" ) >= self::MAX_NAMED ) { // phpcs:ignore WordPress.DB
			/* translators: %d: number of versions */
			return new WP_Error( 'snn_history_named', sprintf( __( 'There are %d named versions already. Remove a name first.', 'snn' ), self::MAX_NAMED ), array( 'status' => 400 ) );
		}
		$wpdb->update( self::table(), array( 'name' => $name ), array( 'id' => (int) $id ) );
		return true;
	}

	/** Names the design as it is now. Makes a version when the newest one is not the design of now. */
	public static function name_now( $name ) {
		self::ready();
		self::record();
		$last = self::last();
		$now  = self::state();
		$id   = $last && self::hash( $now ) === $last->hash ? (int) $last->id : self::insert( $now, $last ? self::source() : 'before', array(), 0 );
		if ( ! $id ) {
			return new WP_Error( 'snn_history_write', __( 'The version could not be saved.', 'snn' ), array( 'status' => 500 ) );
		}
		$ok = self::name( $id, $name );
		return is_wp_error( $ok ) ? $ok : $id;
	}

	private static function missing() {
		return new WP_Error( 'snn_history_missing', __( 'This version is not in the history any more.', 'snn' ), array( 'status' => 404 ) );
	}

	/* ------------------------------------------------------------------
	 * Putting a version back
	 * ---------------------------------------------------------------- */

	/** The design with some parts (all without $parts) taken from a version, cleaned as a save cleans it. */
	private static function mixed( array $from, array $parts ) {
		$now    = self::state();
		$styles = $now['styles'] ? $now['styles'] : SNN_Global_Styles::get_values();
		$old    = $from['styles'] ? $from['styles'] : SNN_Global_Styles::defaults();
		foreach ( $parts as $part ) {
			foreach ( self::PARTS[ $part ] as $key ) {
				if ( array_key_exists( $key, $old ) ) {
					$styles[ $key ] = $old[ $key ];
				} else {
					unset( $styles[ $key ] );
				}
			}
		}
		unset( $styles['sizes'] ); // A copy of the variables, written again by the cleaning.
		$lost = array();
		if ( in_array( 'fonts', $parts, true ) ) {
			list( $styles['fonts'], $lost ) = SNN_Global_Styles::fonts_with_files( (array) ( $styles['fonts'] ?? array() ) );
		}
		return array(
			array(
				'styles'  => SNN_Global_Styles::sanitize( $styles, true ),
				'classes' => in_array( 'classes', $parts, true ) ? $from['classes'] : $now['classes'],
				'css'     => in_array( 'css', $parts, true ) ? $from['css'] : $now['css'],
			),
			$lost,
		);
	}

	/** The parts asked for, or every part. */
	private static function parts( $parts ) {
		$parts = array_values( array_intersect( array_keys( self::PARTS ), (array) $parts ) );
		return $parts ? $parts : array_keys( self::PARTS );
	}

	/**
	 * What putting a version back would do: the differences from now, and what would stop working.
	 *
	 * @return array|WP_Error { changes, warnings }
	 */
	public static function preview( $id, $parts = array() ) {
		self::record();
		$row = self::get( $id );
		if ( ! $row ) {
			return self::missing();
		}
		$now                  = self::state();
		list( $then, $fonts ) = self::mixed( $row->state, self::parts( $parts ) );
		return array(
			'changes'  => self::diff( $now, $then ),
			'warnings' => array_merge( self::warnings( $now, $then ), array_map( function ( $name ) {
				/* translators: %s: font name */
				return sprintf( __( 'The files of the font %s are gone. Install it again after this.', 'snn' ), $name );
			}, $fonts ) ),
		);
	}

	/** The names a design defines: var(--name) works for each. */
	private static function names( array $state ) {
		$s = $state['styles'];
		return array_merge(
			SNN_Global_Styles::colour_slugs( (array) ( $s['colors'] ?? array() ) ),
			array_column( (array) ( $s['variables'] ?? array() ), 'name' ),
			array_map( function ( $f ) {
				return 'font-' . $f['slug'];
			}, (array) ( $s['fonts'] ?? array() ) )
		);
	}

	/** Colors, variables, fonts and classes that are in use and would be gone. */
	private static function warnings( array $now, array $then ) {
		global $wpdb;
		$out     = array();
		$gone    = array_values( array_unique( array_diff( self::names( $now ), self::names( $then ) ) ) );
		$inside  = (string) wp_json_encode( array( $then['classes'], $then['styles'], $then['css'] ), JSON_UNESCAPED_SLASHES );
		$checked = 0;
		foreach ( $gone as $name ) {
			if ( ++$checked > 60 ) {
				break;
			}
			$places = array();
			if ( preg_match( '/--' . preg_quote( $name, '/' ) . '(?![A-Za-z0-9_-])/', $inside ) ) {
				$places[] = __( 'classes or styles', 'snn' );
			}
			// Block markup writes -- as \u002d\u002d.
			$pages = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status NOT IN ('trash','auto-draft','inherit') AND post_type <> 'revision' AND (post_content LIKE %s OR post_content LIKE %s)", '%' . $wpdb->esc_like( '\\u002d\\u002d' . $name . ')' ) . '%', '%' . $wpdb->esc_like( '--' . $name . ')' ) . '%' ) ); // phpcs:ignore WordPress.DB
			if ( $pages ) {
				/* translators: %d: number of pages */
				$places[] = sprintf( _n( '%d page', '%d pages', $pages, 'snn' ), $pages );
			}
			if ( $places ) {
				/* translators: 1: variable name, 2: where it is used */
				$out[] = sprintf( __( '--%1$s would be gone, but is used in: %2$s.', 'snn' ), $name, implode( ', ', $places ) );
			}
		}
		$keep = array_column( $then['classes']['classes'], 'id' );
		$lost = array_filter( $now['classes']['classes'], function ( $c ) use ( $keep ) {
			return ! in_array( $c['id'], $keep, true );
		} );
		if ( $lost ) {
			$usage = SNN_Global_Classes::usage();
			foreach ( $lost as $c ) {
				$pages = count( $usage[ $c['id'] ] ?? array() );
				if ( $pages ) {
					/* translators: 1: class name, 2: number of pages */
					$out[] = sprintf( _n( 'The class .%1$s goes to the trash, but is used on %2$d page.', 'The class .%1$s goes to the trash, but is used on %2$d pages.', $pages, 'snn' ), $c['name'], $pages );
				}
			}
		}
		return $out;
	}

	/**
	 * Puts a version back, whole or some parts of it. The design of now stays in the history, so this can be undone too.
	 *
	 * @return array|WP_Error { restored, undo, changes, warnings }
	 */
	public static function restore( $id, $parts = array() ) {
		if ( ! SNN_Global_Styles::can_edit() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return new WP_Error( 'snn_history_rights', __( 'You may not change the design of this site.', 'snn' ), array( 'status' => 403 ) );
		}
		$plan = self::preview( $id, $parts );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( ! $plan['changes'] ) {
			return array( 'restored' => false, 'undo' => 0 ) + $plan;
		}
		$row          = self::get( $id );
		$parts        = self::parts( $parts );
		list( $then ) = self::mixed( $row->state, $parts );

		self::$restoring = (int) $id;
		SNN_Global_Styles::restore( $then['styles'] );
		if ( in_array( 'classes', $parts, true ) ) {
			// Classes made since then go to the trash, not away; one that is in the trash comes back from it.
			$store = SNN_Global_Classes::get();
			$ids   = array_column( $then['classes']['classes'], 'id' );
			$trash = array_values( array_filter( $store['trash'], function ( $x ) use ( $ids ) {
				return ! in_array( $x['class']['id'], $ids, true );
			} ) );
			foreach ( $store['classes'] as $class ) {
				if ( ! in_array( $class['id'], $ids, true ) ) {
					$trash[] = array( 'class' => $class, 'deleted' => time(), 'user' => get_current_user_id() );
				}
			}
			SNN_Global_Classes::save( array( 'trash' => $trash ) + $then['classes'] + $store );
		}
		if ( in_array( 'css', $parts, true ) ) {
			update_option( SNN_Custom_Css::OPTION, $then['css'] );
		}
		$undo            = self::record();
		self::$restoring = 0;
		return array( 'restored' => $undo > 0, 'undo' => $undo ) + $plan;
	}

	/* ------------------------------------------------------------------
	 * REST: the History button of the Global styles window (editor/design-history.js)
	 * ---------------------------------------------------------------- */

	public static function register_routes() {
		$can  = array( 'SNN_Global_Styles', 'can_edit' );
		$back = function ( $result ) {
			return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
		};
		register_rest_route(
			SNN_Global_Styles::REST_NS,
			self::REST_ROUTE,
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => function () {
						return rest_ensure_response( array( 'versions' => self::items(), 'max' => self::MAX, 'parts' => self::part_labels() ) );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'args'                => array( 'name' => array( 'type' => 'string', 'required' => true, 'minLength' => 1 ) ),
					'callback'            => function ( WP_REST_Request $r ) use ( $back ) {
						$id = self::name_now( $r['name'] );
						return $back( is_wp_error( $id ) ? $id : array( 'id' => $id, 'versions' => self::items() ) );
					},
				),
			)
		);
		$parts = array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'string', 'enum' => array_keys( self::PARTS ) ) );
		register_rest_route(
			SNN_Global_Styles::REST_NS,
			self::REST_ROUTE . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'args'                => array( 'parts' => $parts ),
					'callback'            => function ( WP_REST_Request $r ) use ( $back ) {
						return $back( self::preview( (int) $r['id'], $r['parts'] ) );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'args'                => array( 'name' => array( 'type' => 'string', 'required' => true ) ),
					'callback'            => function ( WP_REST_Request $r ) use ( $back ) {
						$ok = self::name( (int) $r['id'], $r['name'] );
						return $back( is_wp_error( $ok ) ? $ok : array( 'versions' => self::items() ) );
					},
				),
			)
		);
		register_rest_route(
			SNN_Global_Styles::REST_NS,
			self::REST_ROUTE . '/(?P<id>\d+)/restore',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'args'                => array( 'parts' => $parts ),
				'callback'            => function ( WP_REST_Request $r ) use ( $back ) {
					return $back( self::restore( (int) $r['id'], $r['parts'] ) );
				},
			)
		);
	}
}

SNN_Design_History::init();
